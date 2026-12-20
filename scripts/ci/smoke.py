"""Loopback-only smoke test for a disposable CI Compose installation."""
import argparse
from functools import lru_cache
from html import escape
from http.cookiejar import CookieJar
from html.parser import HTMLParser
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import sys
import time
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode, urljoin, urlsplit, parse_qs
from urllib.request import build_opener, HTTPRedirectHandler, HTTPCookieProcessor, Request


class Failure(Exception):
    pass


def require(condition, message):
    if not condition:
        raise Failure(message)


@lru_cache(maxsize=1)
def product_identity():
    result = subprocess.run(
        ["docker", "compose", "exec", "-T", "web", "php", "-r",
         "echo json_encode(require '/var/www/html/system/config/product.php');"],
        capture_output=True, text=True)
    require(result.returncode == 0, "Could not read release product identity.")
    data = json.loads(result.stdout)
    return escape(data["name"]), escape(data["version"])


def read_env():
    values = {}
    for line in Path(".env").read_text(encoding="utf-8").splitlines():
        if line and not line.startswith("#"):
            key, sep, value = line.partition("=")
            if sep:
                values[key] = os.environ.get(key, value)
    return values


class FormParser(HTMLParser):
    def __init__(self, html):
        super().__init__(convert_charrefs=True)
        self.inputs = {}
        self.forms = {}
        self.ids = set()
        self.feed(html)

    def handle_starttag(self, tag, attributes):
        attrs = dict(attributes)
        if "id" in attrs:
            self.ids.add(attrs["id"])
        if tag == "input" and "name" in attrs:
            self.inputs[attrs["name"]] = attrs.get("value", "")
        if tag == "form" and "id" in attrs:
            self.forms[attrs["id"]] = attrs.get("action", "")


class LocalRedirect(HTTPRedirectHandler):
    def __init__(self, base):
        self.origin = urlsplit(base).netloc
        super().__init__()

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        check_local(newurl, self.origin)
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def check_local(url, origin):
    parts = urlsplit(url)
    require(parts.scheme == "http" and parts.netloc == origin,
            "Unexpected non-local HTTP destination.")


class Client:
    def __init__(self, base):
        self.base = base
        self.origin = urlsplit(base).netloc
        self.opener = build_opener(LocalRedirect(base), HTTPCookieProcessor(CookieJar()))

    def request(self, path, form=None, expected=200):
        url = urljoin(self.base, path)
        check_local(url, self.origin)
        body = urlencode(form).encode("utf-8") if form is not None else None
        req = Request(url, data=body, headers={"User-Agent": "CommerceModule-CI",
                                             "X-Requested-With": "XMLHttpRequest"})
        try:
            with self.opener.open(req, timeout=90) as response:
                status = response.status
                html = response.read().decode("utf-8", errors="replace")
        except HTTPError as error:
            status = error.code
            with error:
                html = error.read().decode("utf-8", errors="replace")
        require(status == expected, f"Unexpected HTTP status {status}; expected {expected}.")
        require("Fatal error:" not in html and "Could not make a database link" not in html,
                "Application returned a PHP/DB error.")
        return html

    def json_post(self, path, form, label):
        try:
            result = json.loads(self.request(path, form))
        except ValueError:
            raise Failure(f"{label}: non-JSON response.") from None
        require(isinstance(result, dict) and not result.get("error") and result.get("redirect"),
                f"{label}: success redirect missing or error returned.")
        redirect = urljoin(self.base, result["redirect"])
        check_local(redirect, self.origin)
        return redirect

    def wait(self, path):
        for _ in range(30):
            try:
                return self.request(path)
            except (URLError, Failure, TimeoutError):
                time.sleep(2)
        raise Failure("Web service did not become ready.")


def scalar(sql):
    # SQL strings are internal constants. Use the application's DB account.
    result = subprocess.run(
        ["docker", "compose", "exec", "-T", "db", "sh", "-ec",
         'MYSQL_PWD="$MARIADB_PASSWORD" mariadb -u "$MARIADB_USER" '
         '-D "$MARIADB_DATABASE" -N -B -e "$1"', "smoke", sql],
        capture_output=True, text=True)
    require(result.returncode == 0, "Application DB query failed.")
    try:
        return int(result.stdout.strip())
    except ValueError:
        raise Failure("Unexpected DB query result.") from None



def require_updater_disabled(client, path, form=None):
    method = "POST" if form is not None else "GET"
    # Only report the route, never the full URL, query token or response.
    params = parse_qs(urlsplit(path).query)
    label = params.get("route", ["malformed route"])[0]
    try:
        result = json.loads(client.request(path, form=form, expected=403))
    except Failure as error:
        raise Failure(f"{method} {label}: {error}") from None
    except ValueError:
        raise Failure(f"{method} {label}: updater refusal was not JSON.") from None
    require(isinstance(result, dict) and result.get("code") == "updater_disabled"
            and result.get("error") and not result.get("next") and not result.get("redirect"),
            "Updater did not return the explicit disabled response.")


def check_legacy_install_routes(client):
    # No version, archive, credentials, or migration parameters are passed.
    # The test requires a deliberate PHP refusal, not merely an Apache lock.
    routes = ["upgrade/upgrade"] + [f"upgrade/upgrade_{step}" for step in range(1, 13)]
    routes += ["upgrade/upgrade_1.index", "upgrade/upgrade_12.index", "upgrade/upgrade1",
               "upgrade!/upgrade_1"]
    for route in routes:
        path = "/install/index.php?" + urlencode({"route": route, "language": "en-gb"})
        require_updater_disabled(client, path)
        require_updater_disabled(client, path, form={})
    require_updater_disabled(client, "/install/index.php?route%5B%5D=upgrade%2Fupgrade_1&language=en-gb")
    print("All legacy installer upgrade routes rejected for GET and POST.")


def updater_snapshot():
    # Never emit config contents, diffs, or directory names.
    return (
        tuple(Path(path).read_bytes() for path in ("upload/config.php", "upload/admin/config.php")),
        subprocess.check_output(["git", "diff", "--binary", "--", "upload"]),
        tuple(sorted(p.name for p in Path("upload/system/storage/download").iterdir())),
        scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()"),
        scalar("SELECT COUNT(*) FROM oc_user WHERE username='ci-admin'"),
    )


def check_admin_updater(client, user_token):
    query = {"route": "tool/upgrade", "user_token": user_token}
    path = "/admin/index.php?" + urlencode(query)
    snapshot = updater_snapshot()
    status = client.request(path)
    markers = FormParser(status)
    require("commerce-updater-status" in markers.ids and "button-upgrade" not in markers.ids
            and product_identity()[0] in status, "Local update status page missing or legacy action exposed.")
    require(product_identity()[1] in status and "legal-notices.html" in status
            and "view/image/logo.png" not in status
            and 'href="https://www.opencart.com"' not in status,
            "System updates product identity or legal notice link missing.")
    require("tool/upgrade.download" not in status and "tool/upgrade.install" not in status,
            "Legacy upgrade action present in status page HTML.")

    for method in ("download", "install"):
        query["route"] = "tool/upgrade." + method
        path = "/admin/index.php?" + urlencode(query)
        require_updater_disabled(client, path)
        require_updater_disabled(client, path, form={})

    require(updater_snapshot() == snapshot, "Updater refusal changed tracked files, config, download list or DB counts.")
    print("Read-only update status and privileged GET/POST updater refusals OK; snapshots unchanged.")
    check_external_services(client, user_token)


def check_external_services(client, user_token):
    def path(route, **params):
        return "/admin/index.php?" + urlencode({"route": route, "user_token": user_token, **params})

    guest = Client(client.base)
    for route in ("marketplace/marketplace", "marketplace/api"):
        page = FormParser(guest.request("/admin/index.php?" + urlencode({"route": route})))
        require("form-login" in page.forms, "Unauthenticated legacy service did not require login.")

    snapshot = updater_snapshot()
    settings = scalar("SELECT COUNT(*) FROM oc_setting WHERE code='opencart'")
    downloads = scalar("SELECT COUNT(*) FROM oc_extension_install")
    routes = (
        "marketplace/marketplace", "marketplace/marketplace.info",
        "marketplace/marketplace.extension", "marketplace/marketplace.purchase",
        "marketplace/marketplace.download", "marketplace/marketplace.addcomment",
        "marketplace/marketplace.comment", "marketplace/marketplace.reply",
        "marketplace/api", "marketplace/api.save",
    )
    for route in routes:
        for form in (None, {"opencart_username": "ci-not-an-account", "opencart_secret": "ci-not-a-secret"}):
            try:
                result = json.loads(client.request(path(route), form=form, expected=403))
            except (Failure, ValueError):
                raise Failure(f"Legacy service {route} did not return a 403 JSON refusal.") from None
            require(result.get("code") == "external_service_disabled" and result.get("error"),
                    f"Unexpected legacy service response: {route}.")

    require(updater_snapshot() == snapshot, "Legacy service refusal changed tracked state.")
    require(scalar("SELECT COUNT(*) FROM oc_setting WHERE code='opencart'") == settings
            and scalar("SELECT COUNT(*) FROM oc_extension_install") == downloads,
            "Legacy service refusal changed account settings or installed extensions.")
    dashboard = client.request(path("common/dashboard"))
    require("route=marketplace/marketplace" not in dashboard and "route=marketplace/api" not in dashboard,
            "Legacy marketplace remains in the dashboard menu.")
    require("button-upload" in FormParser(client.request(path("marketplace/installer"))).ids,
            "Local ZIP installer page missing.")
    extensions = client.request(path("marketplace/extension", type="module"))
    require("input-type" in FormParser(extensions).ids and 'id="recommended"' not in extensions,
            "Local extension manager missing or remote promotion still displayed.")
    settings_page = client.request(path("setting/setting"))
    require(not re.search(r'<img[^>]+src="[^"]*opencart-logo[^"]*"', settings_page, re.I)
            and not re.search(r'<img[^>]+src="[^"]*opencart[^"]*\\.ico[^"]*"', settings_page, re.I),
            "Legacy demo image is still shown in store settings.")
    print("External service routes denied; local ZIP installer, extensions, and branding previews OK.")


def check_store(client):
    store_html = client.wait("/")
    require("legal-notices.html" in store_html and "catalog/opencart-logo.png" not in store_html,
            "Default storefront branding or legal notice link incorrect.")
    page = FormParser(store_html)
    require("common-home" in page.ids, "Storefront home marker missing.")
    client.request("/install/", expected=403)
    client.request("/system/storage/", expected=403)
    client.request("/config.php", expected=403)
    login_html = client.request("/admin/")
    require(product_identity()[0] in login_html and "legal-notices.html" in login_html
            and "view/image/logo.png" not in login_html, "Admin login branding missing.")
    login = FormParser(login_html)
    require("form-login" in login.forms, "Admin login form missing.")
    print("Store, admin login form and protected paths OK.")


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--verify-existing", action="store_true")
    args = parser.parse_args()
    env = read_env()
    project = env.get("COMPOSE_PROJECT_NAME", "")
    require(re.fullmatch(r"commerce_module_ci_[a-z0-9_]+", project),
            "Only a dedicated commerce_module_ci_* test project is allowed.")
    require(env.get("DB_USERNAME") == "commerce" and env.get("DB_DATABASE") == "commerce_module",
            "Expected isolated CI application database/account.")
    require(env.get("DB_PASSWORD") and env["DB_PASSWORD"] != env.get("DB_ROOT_PASSWORD"),
            "Separate test passwords are required.")
    port = int(env["DEV_HTTP_PORT"])
    require(1024 <= port <= 65535, "Invalid local test port.")
    client = Client(f"http://127.0.0.1:{port}/")
    if args.verify_existing:
        require(Path("upload/install.lock").is_file(), "Installer lock missing.")
        require(scalar("SELECT COUNT(*) FROM oc_user WHERE username='ci-admin'") == 1,
                "Test admin did not persist.")
        check_store(client)
        print("DB persistence after Compose recreation OK.")
        return

    for config in ("upload/config.php", "upload/admin/config.php"):
        require(Path(config).is_file() and Path(config).stat().st_size == 0,
                "Refusing install: config is missing or already configured.")
    require(not Path("upload/install.lock").exists(), "Refusing install: lock already exists.")
    require(scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()") == 0,
            "Refusing install: database is not empty.")

    install = "/install/index.php?route=install/step_3&language=en-gb"
    html = client.wait(install)
    inputs = FormParser(html).inputs
    for key, expected in {
        "db_hostname": "db", "db_username": env["DB_USERNAME"],
        "db_database": env["DB_DATABASE"], "db_port": "3306",
        "db_prefix": "oc_", "db_password": "",
    }.items():
        require(inputs.get(key) == expected, f"Unexpected installer default: {key}.")
    require(env["DB_PASSWORD"] not in html and env["DB_ROOT_PASSWORD"] not in html,
            "Database secret appeared in installer HTML.")
    print("Installer defaults and blank secret field OK.")
    check_legacy_install_routes(client)
    require(scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()") == 0,
            "Rejected legacy routes changed the empty database.")
    password = secrets.token_hex(8)
    redirect = client.json_post(
        "/install/index.php?route=install/step_3.save&language=en-gb",
        {"db_driver": "mysqli", "db_hostname": "db", "db_username": env["DB_USERNAME"],
         "db_password": env["DB_PASSWORD"], "db_database": env["DB_DATABASE"],
         "db_port": "3306", "db_prefix": "oc_", "db_ssl_key": "", "db_ssl_cert": "",
         "db_ssl_ca": "", "username": "ci-admin", "password": password,
         "email": "admin@example.test"}, "Install")
    require(parse_qs(urlsplit(redirect).query).get("route") == ["install/step_4"],
            "Unexpected installer completion route.")
    require(scalar("SELECT COUNT(*) FROM oc_user WHERE username='ci-admin'") == 1,
            "Test admin was not created.")
    require(all(Path(p).stat().st_size > 0 for p in
                ("upload/config.php", "upload/admin/config.php")), "Install configs missing.")
    # Test the PHP guard with real config/DB but before the Apache installer lock.
    snapshot = updater_snapshot()
    check_legacy_install_routes(client)
    require_updater_disabled(client, "/install/index.php?route=install/step_3&language=en-gb")
    require_updater_disabled(client, "/install/index.php?route=install/step_3.save&language=en-gb", form={})
    require(updater_snapshot() == snapshot, "Rejected installer requests changed files or DB counts.")
    print("Configured installer cannot re-run setup or legacy upgrades; snapshots unchanged.")
    completion = client.request(redirect)
    require('href="../admin/"' in completion, "Install completion screen missing admin link.")
    require(product_identity()[0] in completion and "legal-notices.html" in completion
            and "view/image/logo.png" not in completion
            and "newsletter.opencart.com" not in completion
            and "route=marketplace/extension" not in completion
            and "view/image/admin.jpg" not in completion,
            "Installer completion contains obsolete product branding.")
    legal = client.request("/legal-notices.html")
    require("OpenCart 4.1.0.4" in legal and "legal/LICENSE.txt" in legal,
            "Accessible legal attribution missing.")
    require("GNU GENERAL PUBLIC LICENSE" in client.request("/legal/LICENSE.txt"),
            "Public licence copy missing.")
    Path("upload/install.lock").touch(exist_ok=False)
    print("Clean web install using application DB account OK.")
    check_store(client)

    login = FormParser(client.request("/admin/"))
    action = login.forms["form-login"]
    require(action, "Admin form action missing.")
    redirect = client.json_post(urljoin(client.base + "admin/", action),
                                {"username": "ci-admin", "password": password}, "Admin login")
    query = parse_qs(urlsplit(redirect).query)
    require(query.get("route") == ["common/dashboard"] and query.get("user_token"),
            "Authenticated dashboard redirect missing.")
    dashboard = FormParser(client.request(redirect))
    require("button-setting" in dashboard.ids and "form-login" not in dashboard.forms,
            "Authenticated dashboard marker missing.")
    print("Admin authentication and dashboard OK.")
    guest = Client(client.base)
    for route in ("tool/upgrade", "tool/upgrade.download", "tool/upgrade.install"):
        page = FormParser(guest.request("/admin/index.php?" + urlencode({"route": route})))
        require("form-login" in page.forms, "Unauthenticated updater request did not require login.")
    check_admin_updater(client, query["user_token"][0])


if __name__ == "__main__":
    try:
        main()
    except (Failure, OSError, ValueError, KeyError, URLError) as error:
        # Never print response bodies, token URLs, or DB credentials.
        message = str(error) if isinstance(error, Failure) else type(error).__name__
        print(f"Smoke test failed: {message}", file=sys.stderr)
        sys.exit(1)
