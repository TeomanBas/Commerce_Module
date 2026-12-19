"""Loopback-only smoke test for a disposable CI Compose installation."""
import argparse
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
            html = ""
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


def check_store(client):
    page = FormParser(client.wait("/"))
    require("common-home" in page.ids, "Storefront home marker missing.")
    client.request("/install/", expected=403)
    client.request("/system/storage/", expected=403)
    client.request("/config.php", expected=403)
    login = FormParser(client.request("/admin/"))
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


if __name__ == "__main__":
    try:
        main()
    except (Failure, OSError, ValueError, KeyError, URLError) as error:
        # Never print response bodies, token URLs, or DB credentials.
        message = str(error) if isinstance(error, Failure) else type(error).__name__
        print(f"Smoke test failed: {message}", file=sys.stderr)
        sys.exit(1)
