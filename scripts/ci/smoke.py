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
    require_updater_disabled(client, "/install/index.php?route=upgrade%2Fupgrade&language=tr-tr")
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



def check_multilingual_seed(default_code):
    require(default_code in ("tr-tr", "en-gb", "fr-fr"), "Unexpected test locale.")
    require(scalar("SELECT COUNT(*) FROM oc_language WHERE status=1 AND "
                   "((language_id=1 AND code='en-gb') OR (language_id=2 AND code='tr-tr') "
                   "OR (language_id=3 AND code='fr-fr'))") == 3,
            "Expected all three built-in languages with stable IDs.")
    require(scalar("SELECT COUNT(*) FROM oc_language") == 3, "Unexpected language records.")
    require(scalar("SELECT COUNT(*) FROM oc_setting WHERE store_id=0 AND code='config' "
                   "AND `key` IN ('config_language_catalog','config_language_admin') "
                   "AND value='" + default_code + "'") == 2,
            "Selected default did not reach catalog and admin settings.")
    # Each English seed record must have the same logical identifier in all locales.
    keys = {
        "attribute_description": ["attribute_id"],
        "attribute_group_description": ["attribute_group_id"],
        "banner_image": ["banner_id", "image", "sort_order"],
        "category_description": ["category_id"],
        "country_description": ["country_id"],
        "customer_group_description": ["customer_group_id"],
        "custom_field_description": ["custom_field_id"],
        "custom_field_value_description": ["custom_field_value_id", "custom_field_id"],
        "information_description": ["information_id"],
        "length_class_description": ["length_class_id"],
        "option_description": ["option_id"],
        "option_value_description": ["option_value_id", "option_id"],
        "order_status": ["order_status_id"],
        "product_attribute": ["product_id", "attribute_id"],
        "product_description": ["product_id"],
        "return_action": ["return_action_id"],
        "return_reason": ["return_reason_id"],
        "return_status": ["return_status_id"],
        "stock_status": ["stock_status_id"],
        "subscription_plan_description": ["subscription_plan_id"],
        "subscription_status": ["subscription_status_id"],
        "weight_class_description": ["weight_class_id"],
        "zone_description": ["zone_id"],
    }
    problems = []
    for table, columns in keys.items():
        match = " AND ".join(f"b.`{col}`=a.`{col}`" for col in columns)
        problems.append(f"(SELECT COUNT(*) FROM oc_{table} a CROSS JOIN oc_language l "
                        f"WHERE a.language_id=1 AND NOT EXISTS (SELECT 1 FROM oc_{table} b "
                        f"WHERE b.language_id=l.language_id AND {match}))")
        problems.append(f"(SELECT IF(COUNT(*)=0,1,0) FROM oc_{table} WHERE language_id=1)")
    require(scalar("SELECT " + " + ".join(problems)) == 0,
            "A localized seed record is missing or has different identifiers.")
    require(scalar("SELECT COUNT(*) FROM oc_seo_url a CROSS JOIN oc_language l "
                   "WHERE a.language_id=1 AND a.`key`<>'language' AND NOT EXISTS "
                   "(SELECT 1 FROM oc_seo_url b WHERE b.language_id=l.language_id "
                   "AND b.store_id=a.store_id AND b.`key`=a.`key` AND b.value=a.value "
                   "AND b.sort_order=a.sort_order)") == 0, "Localized SEO routes missing.")
    require(scalar("SELECT COUNT(*) FROM oc_seo_url s JOIN oc_language l ON s.value=l.code "
                   "WHERE s.`key`='language' AND s.keyword=l.code") == 9,
            "SEO language routes do not match their locale.")
    require(scalar("SELECT COUNT(*) FROM oc_country_description WHERE country_id=215 "
                   "AND language_id=2 AND name='Türkiye'") == 1, "Turkish country name missing.")
    require(scalar("SELECT COUNT(*) FROM oc_zone_description d JOIN oc_zone z USING(zone_id) "
                   "WHERE z.country_id=215 AND d.language_id=2") == 81, "Turkish provinces missing.")
    require(scalar("SELECT COUNT(*) FROM oc_order_status WHERE language_id=2 AND order_status_id=1 "
                   "AND name='Bekliyor'") == 1, "Turkish order status missing.")
    print("All three locales, shared entity IDs, SEO, defaults and Turkish seed data OK.")


def check_language_switch(client, user_token, default_code):
    # Storefront language form uses its real AJAX route, not a mocked config.
    for code, lang, category in (("tr-tr", "tr", "Masaüstü Bilgisayarlar"),
                                 ("en-gb", "en", "Desktops"),
                                 ("fr-fr", "fr", None)):
        page_html = client.request("/index.php?route=common/home&language=" + code)
        require(f'lang="{lang}"' in page_html, "Storefront explicit locale not rendered.")
        form = FormParser(page_html)
        require("form-language" in form.forms and "data-code=\"tr-tr\"" in page_html
                and "data-code=\"en-gb\"" in page_html, "Storefront language selector missing.")
        if category:
            require(category in page_html, "Localized catalog category missing.")
        detail = client.request("/index.php?route=product/product&language=" + code + "&product_id=43")
        require("MacBook" in detail and f'lang="{lang}"' in detail,
                "Product not accessible in the requested language.")
    front = FormParser(client.request("/index.php?route=common/home&language=tr-tr"))
    redirect = client.json_post(front.forms["form-language"],
                                {"code": "en-gb", "redirect": client.base + "index.php?route=common/home"},
                                "Store locale switch")
    require('lang="en"' in client.request(redirect), "Store selector failed to switch to English.")

    # With SEO enabled, switching away from the current locale must still
    # generate the target locale's URL and resolve the same product.
    require(scalar("UPDATE oc_setting SET value='1' WHERE store_id=0 AND code='config' "
                   "AND `key`='config_seo_url'; SELECT ROW_COUNT()") == 1,
            "Could not enable SEO for the isolated test.")
    try:
        seo_form = FormParser(client.request("/index.php?route=common/home&language=tr-tr"))
        seo_redirect = client.json_post(seo_form.forms["form-language"],
                                        {"code": "en-gb", "redirect": client.base +
                                         "index.php?route=product/product&product_id=43"},
                                        "SEO store locale switch")
        require("/en-gb/" in urlsplit(seo_redirect).path,
                "SEO redirect did not include the target language.")
        detail = client.request(seo_redirect)
        require('lang="en"' in detail and "MacBook" in detail, "SEO language redirect failed.")
        require('lang="tr"' in client.request("/tr-tr/product/macbook"),
                "Turkish pretty URL did not resolve.")
    finally:
        scalar("UPDATE oc_setting SET value='0' WHERE store_id=0 AND code='config' "
               "AND `key`='config_seo_url'; SELECT 1")

    admin = "/admin/index.php?" + urlencode({"route": "common/dashboard", "user_token": user_token})
    switch = "/admin/index.php?" + urlencode({"route": "common/language.save", "user_token": user_token})
    for code, lang, heading in (("en-gb", "en", "Dashboard"), ("tr-tr", "tr", "Kontrol Paneli")):
        redirect = client.json_post(switch, {"code": code, "redirect": client.base.rstrip("/") + admin},
                                    "Admin locale switch")
        html = client.request(redirect)
        require(f'lang="{lang}"' in html and heading in html, "Admin language cookie not applied.")
    client.json_post(switch, {"code": default_code, "redirect": client.base.rstrip("/") + admin},
                     "Restore admin locale")
    print("Store and admin selectors, localized category and product pages OK.")



def cli_install(env, client, password, mode, invalid=False):
    # Credentials are generated only in the disposable environment. Never echo subprocess output.
    command = ["docker", "compose", "exec", "-T"]
    if mode == "cloud":
        for key, value in {
            "DB_DRIVER": "mysqli", "DB_HOSTNAME": "db", "DB_USERNAME": env["DB_USERNAME"],
            "DB_PASSWORD": env["DB_PASSWORD"], "DB_DATABASE": env["DB_DATABASE"],
            "DB_PORT": "3306", "DB_PREFIX": "oc_", "DB_SSL_KEY": "",
            "DB_SSL_CERT": "", "DB_SSL_CA": "",
        }.items():
            command += ["-e", key + "=" + value]
        # Cloud path expects a password hash, not the cleartext password.
        command += ["web", "php", "/var/www/html/install/cli_cloud.php", "install",
                    "--username", "ci-admin", "--email", "admin@example.test", "--password",
                    "$2y$10$k0bM9kD8OQMQ9mpAG1oR8u0gWgDMuz.4yJ.d8.UOsH.JcFS6GG72O",
                    "--language", "../en-gb" if invalid else "fr-fr"]
    else:
        command += ["web", "php", "/var/www/html/install/cli_install.php", "install",
                    "--username", "ci-admin", "--email", "admin@example.test",
                    "--password", password, "--http_server", client.base,
                    "--db_driver", "mysqli", "--db_hostname", "db",
                    "--db_username", env["DB_USERNAME"], "--db_password", env["DB_PASSWORD"],
                    "--db_database", env["DB_DATABASE"], "--db_port", "3306", "--db_prefix", "oc_"]
        if invalid:
            command += ["--language", "../en-gb"]
    result = subprocess.run(command, capture_output=True, text=True, timeout=120)
    return result.returncode == 0 and "SUCCESS!" in result.stdout


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--verify-existing", action="store_true")
    parser.add_argument("--mode", choices=("web-tr", "web-en", "cli", "cloud"), default="web-tr")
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
    default_code = {"web-tr": "tr-tr", "web-en": "en-gb", "cli": "tr-tr", "cloud": "fr-fr"}[args.mode]
    if args.verify_existing:
        require(Path("upload/install.lock").is_file(), "Installer lock missing.")
        require(scalar("SELECT COUNT(*) FROM oc_user WHERE username='ci-admin'") == 1,
                "Test admin did not persist.")
        check_multilingual_seed(default_code)
        if args.mode != "cloud":
            check_store(client)
        print("DB persistence after Compose recreation OK.")
        return

    for config in ("upload/config.php", "upload/admin/config.php"):
        require(Path(config).is_file() and Path(config).stat().st_size == 0,
                "Refusing install: config is missing or already configured.")
    require(not Path("upload/install.lock").exists(), "Refusing install: lock already exists.")
    require(scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()") == 0,
            "Refusing install: database is not empty.")

    install = "/install/index.php?route=install/step_3"
    html = client.wait(install)
    require('lang="tr-tr"' in html and "Yapılandırma" in html, "Turkish installer default incorrect.")
    for locale in ("../fr-fr", "unknown"):
        preview = client.wait(install + "&" + urlencode({"language": locale}))
        require('lang="tr-tr"' in preview, "Unavailable locale did not fall back safely.")
    preview = client.wait(install + "&language%5B%5D=fr-fr")
    require('lang="tr-tr"' in preview, "Array locale did not fall back safely.")
    for locale in ("en-gb", "fr-fr"):
        preview = client.wait(install + "&language=" + locale)
        require(f'lang="{locale}"' in preview, "Existing installer locale failed.")
    require("language/tr-tr/tr-tr.png" in html and "language/en-gb/en-gb.png" in html,
            "Built-in locale selector missing.")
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
    if args.mode in ("cli", "cloud"):
        require(not cli_install(env, client, password, args.mode, invalid=True),
                "CLI accepted an invalid locale.")
        require(scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()") == 0,
                "Invalid CLI locale modified the empty database.")
        require(cli_install(env, client, password, args.mode), "CLI clean installation failed.")
        require(scalar("SELECT COUNT(*) FROM oc_user WHERE username='ci-admin'") == 1, "CLI admin missing.")
        check_multilingual_seed(default_code)
        before = scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")
        require(not cli_install(env, client, password, args.mode), "CLI permitted reinstallation.")
        require(scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()") == before
                and scalar("SELECT COUNT(*) FROM oc_user WHERE username='ci-admin'") == 1,
                "CLI reinstall refusal changed the database.")
        if args.mode == "cloud":
            Path("upload/install.lock").touch(exist_ok=False)
            print("Cloud CLI multilingual seed and reinstall refusal OK.")
            return
        redirect = "/install/index.php?route=install/step_4"
    else:
        install_save = "/install/index.php?route=install/step_3.save" + (
            "&language=en-gb" if args.mode == "web-en" else "")
        install_form = {"db_driver": "mysqli", "db_hostname": "db",
                        "db_username": env["DB_USERNAME"], "db_password": env["DB_PASSWORD"],
                        "db_database": env["DB_DATABASE"], "db_port": "3306", "db_prefix": "oc_",
                        "db_ssl_key": "", "db_ssl_cert": "", "db_ssl_ca": "",
                        "username": "ci-admin", "password": password, "email": "admin@example.test"}
        # A disposable marker table simulates an already populated application database.
        require(scalar("CREATE TABLE oc_user (probe INT); INSERT INTO oc_user VALUES (91); "
                       "SELECT COUNT(*) FROM oc_user") == 1, "Could not create install safety marker.")
        refused = json.loads(client.request(install_save, install_form))
        require(refused.get("error") and not refused.get("redirect"), "Existing tables did not block web setup.")
        require(scalar("SELECT probe FROM oc_user") == 91 and
                scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()") == 1,
                "Web install changed existing tables.")
        require(scalar("DROP TABLE oc_user; SELECT COUNT(*) FROM information_schema.tables "
                       "WHERE table_schema=DATABASE()") == 0, "Could not clear disposable safety marker.")
        redirect = client.json_post(install_save, install_form, "Install")
        require(parse_qs(urlsplit(redirect).query).get("route") == ["install/step_4"],
                "Unexpected installer completion route.")
    require(scalar("SELECT COUNT(*) FROM oc_user WHERE username='ci-admin'") == 1,
            "Test admin was not created.")
    check_multilingual_seed(default_code)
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
    print("Clean installation using application DB account OK.")
    check_store(client)
    home = client.request("/")
    require(f'lang="{default_code[:2]}"' in home, "Default storefront language incorrect.")
    require(f'lang="{default_code[:2]}"' in client.request("/admin/"), "Default admin language incorrect.")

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
    check_language_switch(client, query["user_token"][0], default_code)


if __name__ == "__main__":
    try:
        main()
    except (Failure, OSError, ValueError, KeyError, URLError) as error:
        # Never print response bodies, token URLs, or DB credentials.
        message = str(error) if isinstance(error, Failure) else type(error).__name__
        print(f"Smoke test failed: {message}", file=sys.stderr)
        sys.exit(1)
