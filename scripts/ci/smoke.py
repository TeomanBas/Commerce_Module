"""Loopback-only smoke test for a disposable CI Compose installation."""
import argparse
import base64
import hashlib
from functools import lru_cache
from html import escape, unescape
from http.cookiejar import CookieJar
from html.parser import HTMLParser
import io
import json
import os
from pathlib import Path
import re
import secrets
import subprocess
import sys
import time
import zipfile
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
        self.links = {}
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
        if tag == "a" and "id" in attrs:
            self.links[attrs["id"]] = attrs.get("href", "")

 
class SettingsForm(HTMLParser):
    """Serialize successful fields of the actual settings form, including all locales."""
    def __init__(self, html):
        super().__init__(convert_charrefs=True)
        self.active = False
        self.fields = []
        self.select = None
        self.textarea = None
        self.feed(html)

    def handle_starttag(self, tag, attributes):
        a = dict(attributes)
        if tag == "form":
            self.active = a.get("id") == "form-setting"
        if not self.active:
            return
        if tag == "input" and "name" in a and "disabled" not in a:
            kind = a.get("type", "text")
            if kind not in ("button", "submit", "file") and (kind not in ("checkbox", "radio") or "checked" in a):
                self.fields.append((a["name"], a.get("value", "")))
        elif tag == "select" and "name" in a and "disabled" not in a:
            self.select = (a["name"], "multiple" in a, [])
        elif tag == "option" and self.select and "disabled" not in a:
            self.select[2].append((a.get("value", ""), "selected" in a))
        elif tag == "textarea" and "name" in a and "disabled" not in a:
            self.textarea = [a["name"], ""]

    def handle_data(self, data):
        if self.textarea:
            self.textarea[1] += data

    def handle_endtag(self, tag):
        if tag == "textarea" and self.textarea:
            self.fields.append(tuple(self.textarea))
            self.textarea = None
        if tag == "select" and self.select:
            name, multiple, options = self.select
            selected = [value for value, checked in options if checked]
            if not selected and options and not multiple:
                selected = [options[0][0]]
            self.fields.extend((name, value) for value in selected)
            self.select = None
        if tag == "form":
            self.active = False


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
        scalar("SELECT COUNT(*) FROM cm_user WHERE username='ci-admin'"),
    )


def check_admin_updater(client, user_token):
    query = {"route": "tool/upgrade", "user_token": user_token}
    path = "/admin/index.php?" + urlencode(query)
    snapshot = updater_snapshot()
    status = client.request(path)
    markers = FormParser(status)
    require("commerce-updater-status" in markers.ids and "button-upgrade" not in markers.ids
            and product_identity()[0] in status, "Local update status page missing or legacy action exposed.")
    require(product_identity()[1] in status and "legal-notices.html" not in status
            and "view/image/logo.png" not in status
            and 'href="https://www.opencart.com"' not in status,
            "System updates product identity or unexpected legal notice link.")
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
    settings = scalar("SELECT COUNT(*) FROM cm_setting WHERE code='opencart'")
    downloads = scalar("SELECT COUNT(*) FROM cm_extension_install")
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
    require(scalar("SELECT COUNT(*) FROM cm_setting WHERE code='opencart'") == settings
            and scalar("SELECT COUNT(*) FROM cm_extension_install") == downloads,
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
            and not re.search(r'<img[^>]+src="[^"]*opencart[^"]*\\.ico[^"]*"', settings_page, re.I)
            and "theme-thumb" not in settings_page,
            "Legacy demo image is still shown in store settings.")
    installer = client.request(path("marketplace/installer"))
    require(".cmext.zip" in installer and ".ocmod.zip" not in installer
            and "OpenCart Default Extensions" not in installer and 'value="opencart"' not in installer,
            "Native package or bundled extension label incorrect.")
    media = client.request(path("common/filemanager"))
    require("opencart-logo.png" not in media and "opencart.ico" not in media,
            "Old brand assets still offered in media manager.")
    category = client.request(path("catalog/category"))
    require("no_image" in category, "Category placeholder missing.")
    require("John Doe" not in dashboard and "Mağaza" in dashboard, "Admin profile default incorrect.")
    require("Your Store" not in dashboard, "Legacy store name still shown.")
    ck_config = client.request("/admin/view/javascript/ckeditor/config.js")
    require("commercemedia" in ck_config and "'OpenCart'" not in ck_config,
            "Editor still uses legacy media button.")
    plugin = client.request("/admin/view/javascript/ckeditor/plugins/commercemedia/plugin.js")
    require("CommerceMedia" in plugin and "common/filemanager" in plugin,
            "Media editor command missing.")
    for asset in ("upload/image/catalog/opencart-logo.png", "upload/image/catalog/opencart.ico",
                  "upload/admin/view/javascript/ckeditor/plugins/opencart/images/icon.png"):
        require(not Path(asset).exists(), "Legacy bundled branding asset remains.")
    print("External service routes denied; local installer, previews, media and editor branding OK.")
    check_theme_profiles(client, user_token)
    check_theme_workspace(client, user_token)
    check_native_package(client, user_token)


def check_theme_profiles(client, user_token):
    def path(action=""):
        return "/admin/index.php?" + urlencode({
            "route": "extension/opencart/theme/basic" + action, "user_token": user_token, "store_id": 0
        })

    page = client.request(path())
    require("input-profile" in page and 'value="modern"' in page, "Theme profile manager unavailable.")
    storefront = Client(client.base)
    initial = storefront.request("/")
    require('data-cm-theme="classic"' in initial, "Incorrect initial theme.")
    form = {"theme_basic_status": "1", "theme_basic_profile": "modern",
            "theme_basic_options[modern][accent]": "#135790",
            "theme_basic_options[modern][density]": "compact"}
    result = json.loads(client.request(path(".save"), form=form))
    require(result.get("success") and not result.get("error"), "Modern theme activation failed.")
    modern = storefront.request("/")
    require('data-cm-theme="modern"' in modern and 'data-cm-template="modern-home"' in modern
            and "#135790" in modern, "Modern Twig template or customization did not render.")
    blocked = json.loads(client.request(path(".save"), form=dict(form, theme_basic_layout="focus,focus")))
    require(blocked.get("error"), "Duplicate block accepted.")
    changed = json.loads(client.request(path(".save"), form=dict(form, theme_basic_layout="bottom,focus,top")))
    reordered = storefront.request("/")
    require(changed.get("success") and reordered.index("cm-modern-home-bottom") < reordered.index("cm-showcase")
            < reordered.index("cm-modern-home-top"), "Block order did not persist.")
    invalid = dict(form, **{"theme_basic_options[modern][accent]": "red;display:none"})
    result = json.loads(client.request(path(".save"), form=invalid))
    require(result.get("error") and not result.get("success"), "Invalid accent accepted.")
    require("#135790" in storefront.request("/"), "Invalid request changed live settings.")
    classic = json.loads(client.request(path(".save"), form={"theme_basic_status": "1", "theme_basic_profile": "classic"}))
    require(classic.get("success") and 'data-cm-theme="classic"' in storefront.request("/"), "Classic restoration failed.")
    restored = json.loads(client.request(path(".save"), form={"theme_basic_status": "1", "theme_basic_profile": "modern"}))
    require(restored.get("success") and "#135790" in storefront.request("/"), "Theme customization lost on switch.")
    classic = json.loads(client.request(path(".save"), form={"theme_basic_status": "1", "theme_basic_profile": "classic"}))
    require(classic.get("success") and 'data-cm-theme="classic"' in storefront.request("/"), "Final classic restoration failed.")
    print("Independent theme rendering, safe customization, invalid save and switch-back passed.")


def check_theme_workspace(client, user_token):
    def url(path="", profile="classic", route="design/theme.workspace"):
        return "/admin/index.php?" + urlencode(dict(route=route, user_token=user_token, path=path, profile=profile))

    page = client.request(url(route="design/theme"))
    require("cm-theme-studio" in page and "cm-mode-toggle" in page and "cm-menu-collapse" in page,
            "Theme editor or admin shell missing.")
    require('id="cm-profile"' not in page and "design/theme.manager" in page, "Profile picker leaked into editor.")
    def activate(profile):
        return json.loads(client.request(url(route="design/theme.activate"), form={"profile": profile}))
    manager = client.request(url(route="design/theme.manager"))
    require('value="modern"' in manager and "cm-theme-archive" in manager, "Separate theme manager missing.")
    require(json.loads(client.request(url(route="design/theme.activate"))).get("error"), "GET activation accepted.")
    result = json.loads(client.request(url()))
    require(result.get("active") == "classic", "Workspace did not bind to the active theme.")
    files = result.get("files", {})
    require(all(p in files for p in ("templates/common/home.twig", "templates/product/product.twig",
                                     "templates/checkout/checkout.twig", "templates/account/login.twig", "assets/storefront.js",
                                     "assets/custom.scss", "assets/custom.js", "config.json", "data.json")), "Theme file tree missing sources.")
    storefront = Client(client.base)
    def read(path, profile="classic"):
        result = json.loads(client.request(url(path, profile)))
        require("file" in result, "Could not read theme source.")
        return result["file"]

    def write(path, file, source, action="save", profile="classic"):
        return json.loads(client.request(url(path, profile), form={
            "source64": base64.b64encode(source.encode()).decode(),
            "revision": file["revision"], "action": action}))

    path = "templates/common/home.twig"
    original = read(path)
    require("{{ header }}" in original["source"], "Native Twig missing.")
    def draft_request(file_path, form=None, route="design/theme.draft"):
        return json.loads(client.request(url(file_path, route=route), form=form))
    snapshot = draft_request(path)["file"]
    draft_saved = draft_request(path, {"action":"save", "source64":base64.b64encode((original["source"] + "\n<!-- cm-draft-smoke -->").encode()).decode(),
                                      "draft_revision":snapshot["draft_revision"], "live_revision":snapshot["live_revision"]})["file"]
    require(draft_saved["draft_exists"] and "cm-draft-smoke" not in storefront.request("/"), "Draft leaked into published page.")
    require(draft_request(path, {"action":"save","source64":"", "draft_revision":"", "live_revision":snapshot["live_revision"]}).get("error"), "Stale draft write accepted.")
    published = draft_request(path, {"draft_revision":draft_saved["draft_revision"]}, "design/theme.publish")
    require(published.get("file") and not published["file"]["draft_exists"] and "cm-draft-smoke" in storefront.request("/"), "Explicit draft publish failed.")
    require(write(path, read(path), "", "restore").get("file"), "Published draft restoration failed.")
    snapshot = draft_request(path)["file"]
    invalid_draft = draft_request(path, {"action":"save","source64":base64.b64encode(b"{% if broken %}").decode(), "draft_revision":snapshot["draft_revision"], "live_revision":snapshot["live_revision"]})["file"]
    require(draft_request(path, {"draft_revision":invalid_draft["draft_revision"]}, "design/theme.publish").get("error"), "Invalid draft published.")
    require(draft_request(path, {"action":"discard", "draft_revision":invalid_draft["draft_revision"]}).get("file"), "Discard draft failed.")
    def save_draft(file_path, source):
        before = draft_request(file_path)["file"]
        return draft_request(file_path, {"action":"save", "source64":base64.b64encode(source.encode()).decode(),
                                         "draft_revision":before["draft_revision"], "live_revision":before["live_revision"]})["file"]

    batch_path = "templates/sections/ci-batch.twig"
    live_home = read(path)["source"]
    save_draft(path, live_home + "\n{% include 'sections/ci-batch.twig' %}")
    save_draft(batch_path, "{% if broken %}")
    first_batch = draft_request("")["batch"]
    require(set(first_batch["paths"]) == {path, batch_path}, "Batch did not enumerate exact draft files.")
    require(draft_request("", {"revision":first_batch["revision"]}, "design/theme.publishAll").get("error"),
            "Invalid batch published.")
    require(read(path)["source"] == live_home and not read(batch_path)["exists"], "Batch failed after partial publication.")
    save_draft(batch_path, "<p>cm-atomic-batch</p>")
    require(draft_request("", {"revision":first_batch["revision"]}, "design/theme.publishAll").get("error"),
            "Stale set of drafts was published.")
    current_batch = draft_request("")["batch"]
    require("cm-atomic-batch" not in storefront.request("/"), "Batch draft leaked.")
    require(draft_request("", route="design/theme.publishAll").get("error"), "GET batch publication accepted.")
    batch_result = draft_request("", {"revision":current_batch["revision"]}, "design/theme.publishAll")
    require(batch_result.get("published") == 2 and not batch_result.get("cleanup_pending"), "Batch publication failed.")
    require("cm-atomic-batch" in storefront.request("/") and not draft_request("")["batch"]["paths"],
            "Both published files did not render or drafts remain.")
    require(write(path, read(path), "", "restore").get("file"), "Batch home restore failed.")
    require(write(batch_path, read(batch_path), "", "restore").get("file"), "Batch partial restore failed.")
    # A live edit made after draft creation conflicts with the entire batch.
    save_draft(path, live_home + "<!-- cm-batch-stale -->")
    save_draft(batch_path, "cm-batch-other")
    require(write(path, read(path), live_home + "<!-- cm-live-concurrent -->").get("file"), "Concurrent live fixture failed.")
    stale = draft_request("")["batch"]
    require(draft_request("", {"revision":stale["revision"]}, "design/theme.publishAll").get("error")
            and not read(batch_path)["exists"] and "cm-live-concurrent" in storefront.request("/"),
            "Conflicting batch changed live sources.")
    for file_path in (path, batch_path):
        entry = draft_request(file_path)["file"]
        require(draft_request(file_path, {"action":"discard", "draft_revision":entry["draft_revision"]}).get("file"),
                "Batch conflict cleanup failed.")
    require(write(path, read(path), "", "restore").get("file"), "Concurrent fixture restore failed.")
    original = read(path)
    updated = write(path, original, original["source"] + "\n<!-- cm-workspace-smoke -->\n")
    require(updated.get("file", {}).get("modified"), "Could not publish workspace Twig.")
    require("cm-workspace-smoke" in storefront.request("/"), "Twig edit was not rendered.")
    require(json.loads(client.request(url(path, "modern"))).get("error"), "Inactive theme read accepted.")
    require(write(path, updated["file"], "not active", profile="modern").get("error"), "Inactive theme write accepted.")
    require(write(path, original, "stale").get("error"), "Stale edit accepted.")
    invalid = write(path, updated["file"], "{% if broken %}")
    require(invalid.get("error") and "cm-workspace-smoke" in storefront.request("/"), "Invalid Twig replaced live source.")
    forbidden = write(path, updated["file"], "{{ constant('DB_PASSWORD') }}")
    require(forbidden.get("error"), "Twig forbidden function accepted.")
    bad_path = json.loads(client.request(url("templates/../config.php")))
    require(bad_path.get("error"), "Workspace traversal accepted.")
    require(write(path, updated["file"], "", "restore").get("file"), "Restore default failed.")
    require("cm-workspace-smoke" not in storefront.request("/"), "Restored source not visible.")
    restored = read(path)
    require(write(path, restored, "", "undo").get("file"), "Undo failed.")
    require("cm-workspace-smoke" in storefront.request("/"), "Undo not visible.")
    require(write(path, read(path), "", "restore").get("file"), "Final restore failed.")
    nested = "templates/sections/marketing/badge.twig"
    fresh = read(nested)
    require(not fresh["exists"] and fresh["source"] == "", "New Twig did not start blank.")
    saved = write(nested, fresh, "<span>cm-nested-partial</span>")
    require(saved.get("file", {}).get("exists"), "New Twig in nested folder failed.")
    base = read(path)
    included = write(path, base, base["source"] + "\n{% include 'sections/marketing/badge.twig' %}")
    require(included.get("file") and "cm-nested-partial" in storefront.request("/"), "Nested Twig include did not render.")
    require(activate("modern").get("success"), "Manager activation failed.")
    require("cm-nested-partial" not in storefront.request("/"), "Custom source leaked to another theme.")
    require(json.loads(client.request(url(path))).get("error"), "Old editor remained writable after switch.")
    require(activate("classic").get("success") and "cm-nested-partial" in storefront.request("/"), "Switch-back lost sources.")
    require(write(path, read(path), "", "restore").get("file"), "Nested include cleanup failed.")
    require(write(nested, read(nested), "", "restore").get("file"), "Custom file removal failed.")
    require(nested not in json.loads(client.request(url()))["files"], "Removed file still in tree.")
    empty = write(path, read(path), "")
    require(empty.get("file", {}).get("modified") and not storefront.request("/").strip(), "Blank live template rejected.")
    require(write(path, read(path), "", "undo").get("file") and "{{ header }}" in read(path)["source"], "Blank template recovery failed.")

    asset = "assets/custom.scss"
    before = read(asset)
    failed = write(asset, before, '@import "/etc/passwd";')
    require(failed.get("error"), "SCSS filesystem import accepted.")
    style = write(asset, before, "$tone: #123456; .cm-ci-sass { color: $tone; }")
    require(style.get("file", {}).get("modified"), "SCSS compilation failed.")
    link = "/index.php?" + urlencode(dict(route="common/theme_asset", language="tr-tr", asset="custom.scss"))
    require(".cm-ci-sass" in storefront.request(link) and "#123456" in storefront.request(link), "Compiled CSS unavailable.")
    require("custom.scss" in storefront.request("/"), "Custom stylesheet not linked.")
    require(write(asset, style["file"], "", "restore").get("file"), "SCSS restore failed.")
    storefront.request(link, expected=404)
    script = "assets/custom.js"
    code = write(script, read(script), "/* cm-workspace-js */")
    require(code.get("file", {}).get("modified"), "JavaScript save failed.")
    js = "/index.php?" + urlencode(dict(route="common/theme_asset", language="tr-tr", asset="custom.js"))
    require("cm-workspace-js" in storefront.request(js), "Custom JS not served.")
    require(write(script, code["file"], "", "restore").get("file"), "JS restore failed.")
    nested_asset = "assets/custom/scripts/menu/site.js"
    new_script = write(nested_asset, read(nested_asset), "/* cm-nested-js */")
    require(new_script.get("file", {}).get("exists"), "Nested JS not created.")
    nested_link = "/index.php?" + urlencode(dict(route="common/theme_asset", language="tr-tr", asset=nested_asset[7:]))
    require("cm-nested-js" in storefront.request(nested_link) and "site.js" in storefront.request("/"), "Nested JS not linked.")
    require(write(nested_asset, read(nested_asset), "", "restore").get("file"), "Nested JS removal failed.")
    storefront.request(nested_link, expected=404)

    # Native presentation-only ZIP import: no activation, no overwrites, no arbitrary extraction.
    # Local DB resets intentionally preserve the private upload workspace. Use a fresh ID
    # on each smoke invocation, while retaining the duplicate-ID refusal within this test.
    theme_id = "ci-workspace-" + secrets.token_hex(8)
    media_path = "media/banner.png"
    pixel = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGMQMgkDAAD4AJ3MaiF4AAAAAElFTkSuQmCC")
    def upload_theme(extra=None, directories=False, extra_entries=(), payload=None, media=pixel):
        archive = io.BytesIO()
        with zipfile.ZipFile(archive, "w", zipfile.ZIP_DEFLATED) as z:
            if directories:
                for folder in ("templates/", "templates/common/", "templates/sections/", "templates/checkout/",
                               "assets/", "assets/custom/", "assets/custom/scripts/", "media/"):
                    z.writestr(folder, "")
            manifest = {"schema_version": 2, "core_api": 1, "id": theme_id,
                        "name": "CI Workspace", "version": "1.0.0", "stylesheet": "",
                        "templates": ["common/home", "sections/promo", "checkout/cart"],
                        "assets": ["assets/custom/scripts/example.js"], "config": "config.json", "data": "data.json", "media": [media_path]}
            z.writestr("theme.json", json.dumps(manifest))
            z.writestr("templates/common/home.twig", "{{ header }}{% include 'sections/promo.twig' %}{{ footer }}")
            z.writestr("templates/sections/promo.twig", "<p>cm-uploaded-theme {{ cm_theme_data.headline|e }} {{ cm_theme_config.accent|e }}</p><img src=\"{{ cm_theme_media['media/banner.png']|e('html_attr') }}\" alt=\"\">")
            z.writestr(media_path, media)
            z.writestr("config.json", '{"accent":"cm-ci-blue"}')
            z.writestr("data.json", '{"headline":"cm-ci-headline"}')
            z.writestr("templates/checkout/cart.twig", "{{ header }}<p>cm-custom-cart</p>{{ footer }}")
            z.writestr("assets/custom/scripts/example.js", "/* cm-uploaded-js */")
            if extra:
                z.writestr(extra, "invalid")
            for entry, content in extra_entries:
                z.writestr(entry, content)
        boundary = "CM" + secrets.token_hex(12)
        body = (("--" + boundary + "\r\nContent-Disposition: form-data; name=\"theme\"; filename=\"theme.zip\"\r\n"
                 + "Content-Type: application/zip\r\n\r\n").encode("ascii") + (payload if payload is not None else archive.getvalue())
                + ("\r\n--" + boundary + "--\r\n").encode("ascii"))
        req = Request(urljoin(client.base, url(route="design/theme.upload")), data=body,
                      headers={"Content-Type": "multipart/form-data; boundary=" + boundary,
                               "X-Requested-With": "XMLHttpRequest", "User-Agent": "CommerceModule-CI"})
        with client.opener.open(req, timeout=90) as response:
            return json.loads(response.read().decode("utf-8"))

    require(upload_theme("../unsafe.php").get("error"), "Theme traversal ZIP accepted.")
    require(upload_theme("arbitrary.php").get("error"), "Server code ZIP accepted.")
    require(upload_theme(media=b"<svg></svg>").get("error"), "Invalid raster accepted.")
    require(upload_theme(extra_entries=[("templates/../", "")]).get("error"), "Directory traversal ZIP accepted.")
    require(upload_theme(extra_entries=[("templates/unlisted/", "")]).get("error"), "Undeclared directory accepted.")
    require(upload_theme(extra_entries=[("templates/common/", "payload")]).get("error"), "Directory payload accepted.")
    symlink = zipfile.ZipInfo("templates/common/")
    symlink.create_system = 3
    symlink.external_attr = 0o120777 << 16
    require(upload_theme(extra_entries=[(symlink, "")]).get("error"), "Directory symlink accepted.")
    require(upload_theme(directories=True).get("success"), "Valid v2 storefront package with directory entries could not install.")
    require(upload_theme().get("error"), "Duplicate theme replaced installed package.")
    require(theme_id in client.request(url(route="design/theme.manager")), "Installed theme absent from manager.")
    require("cm-uploaded-theme" not in storefront.request("/"), "Upload activated a theme automatically.")
    require(activate(theme_id).get("success"), "Installed theme activation failed.")
    require("cm-uploaded-theme cm-ci-headline cm-ci-blue" in storefront.request("/"), "Installed theme JSON or include failed.")
    require(write("data.json", read("data.json", theme_id), '{"secret":"no"}', profile=theme_id).get("error"),
            "Secret-like key accepted in theme data.")
    require(write("data.json", read("data.json", theme_id), '{"headline":"cm-exported-headline"}', profile=theme_id).get("file"),
            "Theme data could not be edited.")
    require(write("assets/custom.scss", read("assets/custom.scss", theme_id), "$tone: #123456; .cm-portable-sass { color: $tone; }", profile=theme_id).get("file"), "SCSS source fixture failed.")
    def check_media():
        link = "/index.php?" + urlencode(dict(route="common/theme_media", language="tr-tr", asset=media_path))
        with storefront.opener.open(urljoin(storefront.base, link), timeout=90) as response:
            require(response.headers.get_content_type() == "image/png" and response.read() == pixel, "Theme media not served intact.")
        storefront.request("/index.php?" + urlencode(dict(route="common/theme_media", asset="../config.php")), expected=404)
    check_media()
    req = Request(urljoin(client.base, url(profile=theme_id, route="design/theme.export")), headers={"User-Agent":"CommerceModule-CI"})
    with client.opener.open(req, timeout=90) as response:
        require(response.headers.get_content_type() == "application/zip", "ZIP download headers missing.")
        exported = response.read()
    with zipfile.ZipFile(io.BytesIO(exported)) as archive:
        copied = json.loads(archive.read("theme.json"))["id"]
        require(copied != theme_id and json.loads(archive.read("data.json"))["headline"] == "cm-exported-headline",
                "Theme export snapshot lost edited data.")
        require(not any(name.startswith("system/") for name in archive.namelist()), "Private files exported.")
        compiled = "compiled/" + hashlib.sha256(b"assets/custom.scss").hexdigest() + ".css"
        require(archive.read(media_path) == pixel and b"$tone" in archive.read("assets/custom.scss")
                and b".cm-portable-sass" in archive.read(compiled), "Media or Sass lost in export.")
    require(upload_theme(payload=exported).get("success"), "Export/import round trip failed.")
    require(activate(copied).get("success") and "cm-exported-headline" in storefront.request("/"), "Imported copy lost edited theme.")
    check_media()
    require("cm-portable-sass" in storefront.request(link) and "$tone" not in storefront.request(link),
            "Imported Sass did not serve compiled CSS.")
    require("$tone" in read("assets/custom.scss", copied)["source"], "Imported Sass source missing.")
    require(activate(theme_id).get("success"), "Original theme restoration failed.")
    require("cm-uploaded-js" in storefront.request("/index.php?" + urlencode(dict(route="common/theme_asset", language="tr-tr", asset="custom/scripts/example.js"))), "Installed JS missing.")
    installed = json.loads(client.request(url(profile=theme_id)))["files"]
    require("templates/sections/promo.twig" in installed and "templates/checkout/cart.twig" in installed, "Installed package sources absent.")
    # Retirement is reversible, cannot touch built-ins or any selected theme,
    # and must preserve live overrides and pending draft revisions.
    def lifecycle(action, profile, post=True):
        return json.loads(client.request(url(profile=profile, route="design/theme." + action),
                                         form={"profile": profile} if post else None))
    require(lifecycle("archive", theme_id).get("error"), "Active theme archived.")
    require(lifecycle("archive", "classic").get("error"), "Built-in theme archived.")
    require(lifecycle("archive", "../config.php").get("error"), "Invalid lifecycle path accepted.")
    require(lifecycle("archive", copied, post=False).get("error"), "GET archive accepted.")
    draft_url = url("data.json", theme_id, "design/theme.draft")
    initial = json.loads(client.request(draft_url))["file"]
    pending = json.loads(client.request(draft_url, form={
        "action": "save", "source64": base64.b64encode(b'{"headline":"cm-archived-draft"}').decode(),
        "draft_revision": initial["draft_revision"], "live_revision": initial["live_revision"]
    }))["file"]
    require(activate("classic").get("success"), "Could not switch before archiving.")
    require(lifecycle("archive", theme_id).get("success"), "Inactive private theme not archived.")
    require(lifecycle("archive", theme_id).get("error"), "Repeated archive accepted.")
    require(activate(theme_id).get("error"), "Archived theme activated.")
    legacy = "/admin/index.php?" + urlencode(dict(route="extension/opencart/theme/basic.save", user_token=user_token, store_id=0))
    require(json.loads(client.request(legacy, form={"theme_basic_profile": theme_id})).get("error"),
            "Legacy theme settings activated archived package.")
    require(upload_theme().get("error"), "Archived package replaced by duplicate ZIP.")
    manager = client.request(url(route="design/theme.manager"))
    require("cm-restore-theme" in manager and theme_id in manager, "Archived theme restoration not offered.")
    require("cm-uploaded-theme" not in storefront.request("/"), "Archive changed the active storefront.")
    require(lifecycle("restore", theme_id, post=False).get("error"), "GET restore accepted.")
    require(lifecycle("restore", theme_id).get("success"), "Archived theme not restored.")
    require("cm-uploaded-theme" not in storefront.request("/"), "Restoration auto-activated theme.")
    require(activate(theme_id).get("success") and "cm-exported-headline" in storefront.request("/"),
            "Restored theme lost live override.")
    check_media()
    unchanged = json.loads(client.request(draft_url))["file"]
    require(unchanged["draft_revision"] == pending["draft_revision"] and "cm-archived-draft" in unchanged["source"],
            "Archive/restore lost pending draft.")
    require(json.loads(client.request(draft_url, form={"action":"discard", "draft_revision":unchanged["draft_revision"]})).get("file"),
            "Archived draft cleanup failed.")
    require(activate("studio").get("success"), "Studio Market activation failed.")
    require('data-cm-template="studio-home"' in storefront.request("/") and "cm-studio-lead" in storefront.request("/"),
            "Built-in Studio home dynamic catalogue unavailable.")
    req = Request(urljoin(client.base, url(profile="studio", route="design/theme.export")), headers={"User-Agent":"CommerceModule-CI"})
    with client.opener.open(req, timeout=90) as response:
        studio_zip = response.read()
    with zipfile.ZipFile(io.BytesIO(studio_zip)) as archive:
        studio_copy = json.loads(archive.read("theme.json"))["id"]
        require("assets/theme.css" in archive.namelist() and "collection_tr" in json.loads(archive.read("data.json")),
                "Studio archive lost its stylesheet or theme data.")
    require(upload_theme(payload=studio_zip).get("success"), "Studio export import failed.")
    require(activate(studio_copy).get("success") and 'data-cm-template="studio-home"' in storefront.request("/")
            and "cm-studio-lead" in storefront.request("/"), "Imported Studio copy lost live catalogue context.")
    require(activate("classic").get("success"), "Final classic restoration failed.")
    print("Theme workspace: active-only editing, full nested tree, package isolation, conflicts, syntax, traversal, CSS/JS, upload and rollback OK.")


def check_native_package(client, user_token):
    base = "/admin/index.php?"
    def route(action, **params):
        return base + urlencode({"route": "marketplace/installer." + action,
                                 "user_token": user_token, **params})

    archive = io.BytesIO()
    with zipfile.ZipFile(archive, "w", zipfile.ZIP_DEFLATED) as z:
        z.writestr("install.json", json.dumps({"name": "CI package", "description": "Isolated test",
                                              "version": "1.0", "author": "CI", "link": ""}))
        z.writestr("readme.txt", "Disposable smoke fixture")
        z.writestr("modifications/ci_smoke_mod.cm.xml",
                   "<modification><name>CI smoke</name><code>ci_smoke_mod</code>"
                   "<version>1.0</version><author>CI</author><link></link></modification>")

    def upload(filename):
        boundary = "CM" + secrets.token_hex(12)
        body = (("--" + boundary + "\r\nContent-Disposition: form-data; name=\"file\"; filename=\""
                 + filename + "\"\r\nContent-Type: application/zip\r\n\r\n").encode("ascii")
                + archive.getvalue() + ("\r\n--" + boundary + "--\r\n").encode("ascii"))
        url = urljoin(client.base, route("upload"))
        check_local(url, client.origin)
        req = Request(url, data=body, headers={"Content-Type": "multipart/form-data; boundary=" + boundary,
                                              "User-Agent": "CommerceModule-CI",
                                              "X-Requested-With": "XMLHttpRequest"})
        with client.opener.open(req, timeout=90) as response:
            require(response.status == 200, "Native package upload HTTP failure.")
            try:
                return json.loads(response.read().decode("utf-8"))
            except ValueError:
                raise Failure("Native package upload response not JSON.") from None

    rejected = upload("ci_smoke.ocmod.zip")
    require(rejected.get("error") and not rejected.get("success"), "Legacy suffix accepted for new upload.")
    result = upload("ci_smoke.cmext.zip")
    require(result.get("success") and not result.get("error"), "Native package upload rejected.")
    require(Path("upload/system/storage/marketplace/ci_smoke.cmext.zip").is_file(),
            "Uploaded native archive missing.")
    ident = scalar("SELECT extension_install_id FROM cm_extension_install WHERE code='ci_smoke'")
    result = json.loads(client.request(route("install", extension_install_id=ident)))
    require(not result.get("error") and result.get("next"), "Native package install did not advance.")
    result = json.loads(client.request(unescape(result["next"])))
    require(result.get("success") and not result.get("error"), "Native modification import failed.")
    require(scalar("SELECT COUNT(*) FROM cm_modification WHERE code='ci_smoke_mod' AND status=0") == 1,
            "Native modification was not registered inactive.")
    require(Path("upload/extension/ci_smoke/readme.txt").is_file(), "Native package contents missing.")
    result = json.loads(client.request(route("uninstall", extension_install_id=ident)))
    require(result.get("success") and not result.get("error"), "Native package uninstall failed.")
    require(scalar("SELECT COUNT(*) FROM cm_modification WHERE code='ci_smoke_mod'") == 0,
            "Native package modification not removed.")
    result = json.loads(client.request(route("delete", extension_install_id=ident)))
    require(result.get("success") and not result.get("error"), "Native package delete failed.")
    require(scalar("SELECT COUNT(*) FROM cm_extension_install WHERE code='ci_smoke'") == 0
            and not Path("upload/system/storage/marketplace/ci_smoke.cmext.zip").exists()
            and not Path("upload/extension/ci_smoke").exists(), "Native package files or record remained.")
    print("Native package upload, install, XML registration, uninstall and deletion OK.")



def check_store(client):
    store_html = client.wait("/")
    require("legal-notices.html" not in store_html and "catalog/opencart-logo.png" not in store_html,
            "Default storefront branding or unexpected legal notice link.")
    page = FormParser(store_html)
    require("common-home" in page.ids, "Storefront home marker missing.")
    client.request("/install/", expected=403)
    client.request("/system/storage/", expected=403)
    client.request("/config.php", expected=403)
    login_html = client.request("/admin/")
    require(product_identity()[0] in login_html and "legal-notices.html" not in login_html
            and "view/image/logo.png" not in login_html, "Admin login branding missing.")
    login = FormParser(login_html)
    require("form-login" in login.forms, "Admin login form missing.")
    print("Store, admin login form and protected paths OK.")



def check_turkey_market():
    for key, value in {
        "config_country_id": "215", "config_zone_id": "0",
        "config_timezone": "Europe/Istanbul", "config_currency": "TRY",
        "config_currency_auto": "1", "config_length_class_id": "1",
        "config_weight_class_id": "1", "config_address_format_id": "2",
        "config_logo": "", "config_icon": "", "config_name": "Mağazam",
        "config_currency_engine": "tcmb",
    }.items():
        require(scalar("SELECT COUNT(*) FROM cm_setting WHERE store_id=0 AND code='config' "
                       "AND `key`='" + key + "' AND value='" + value + "'") == 1,
                f"Wrong Turkey market default: {key}")
    require(scalar("SELECT COUNT(*) FROM cm_currency WHERE code='TRY' AND status=1 AND value=1 AND cm_rate_base=1 "
                   "AND decimal_place=2 AND symbol_right=' ₺'") == 1, "TRY base currency missing.")
    require(scalar("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() "
                   "AND table_name IN ('cm_product','cm_order_product') AND column_name LIKE 'cm_price_%'") == 6,
            "Commerce source price schema missing.")
    require(scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() "
                   "AND table_name='cm_commerce_rate_history'") == 1, "Rate history schema missing.")
    require(scalar("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() "
                   "AND table_name='cm_currency' AND column_name LIKE 'cm_rate_%'") == 3,
            "Rate configuration schema missing.")
    require(scalar("SELECT COUNT(*) FROM cm_currency WHERE code IN ('USD','EUR') AND value=0 AND status=0") == 2,
            "Currencies without confirmed rates must be inactive.")
    require(scalar("SELECT COUNT(*) FROM cm_country WHERE country_id=215 AND address_format_id=2 "
                   "AND postcode_required=1") == 1, "Turkey address format missing.")
    require(scalar("SELECT COUNT(*) FROM cm_zone_to_geo_zone WHERE country_id=215 AND zone_id=0") == 2,
            "Turkey shipping or tax zone missing.")
    require(scalar("SELECT COUNT(*) FROM cm_tax_rate WHERE type='P' AND rate IN (1,10,20)") == 3,
            "KDV templates missing.")
    require(scalar("SELECT COUNT(*) FROM cm_tax_rate WHERE type='F'") == 0,
            "Old fixed tax still present.")
    require(scalar("SELECT COUNT(*) FROM cm_product WHERE tax_class_id<>0") == 0,
            "Demo products were assigned real tax classes.")
    require(scalar("SELECT COUNT(*) FROM cm_user WHERE user_id=1 AND firstname='Mağaza' "
                   "AND lastname='Yöneticisi'") == 1, "Default admin name incorrect.")
    require(scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() "
                   "AND LEFT(table_name,3)='oc_'") == 0, "Legacy table prefix present.")
    print("Turkey market defaults, TRY, address, KDV templates and cm_ prefix OK.")


def check_multilingual_seed(default_code):
    check_turkey_market()
    require(default_code in ("tr-tr", "en-gb", "fr-fr"), "Unexpected test locale.")
    require(scalar("SELECT COUNT(*) FROM cm_language WHERE status=1 AND "
                   "((language_id=1 AND code='en-gb') OR (language_id=2 AND code='tr-tr') "
                   "OR (language_id=3 AND code='fr-fr'))") == 3,
            "Expected all three built-in languages with stable IDs.")
    require(scalar("SELECT COUNT(*) FROM cm_language") == 3, "Unexpected language records.")
    require(scalar("SELECT COUNT(*) FROM cm_setting WHERE store_id=0 AND code='config' "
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
        problems.append(f"(SELECT COUNT(*) FROM cm_{table} a CROSS JOIN cm_language l "
                        f"WHERE a.language_id=1 AND NOT EXISTS (SELECT 1 FROM cm_{table} b "
                        f"WHERE b.language_id=l.language_id AND {match}))")
        problems.append(f"(SELECT IF(COUNT(*)=0,1,0) FROM cm_{table} WHERE language_id=1)")
    require(scalar("SELECT " + " + ".join(problems)) == 0,
            "A localized seed record is missing or has different identifiers.")
    require(scalar("SELECT COUNT(*) FROM cm_seo_url a CROSS JOIN cm_language l "
                   "WHERE a.language_id=1 AND a.`key`<>'language' AND NOT EXISTS "
                   "(SELECT 1 FROM cm_seo_url b WHERE b.language_id=l.language_id "
                   "AND b.store_id=a.store_id AND b.`key`=a.`key` AND b.value=a.value "
                   "AND b.sort_order=a.sort_order)") == 0, "Localized SEO routes missing.")
    require(scalar("SELECT COUNT(*) FROM cm_seo_url s JOIN cm_language l ON s.value=l.code "
                   "WHERE s.`key`='language' AND s.keyword=l.code") == 9,
            "SEO language routes do not match their locale.")
    require(scalar("SELECT COUNT(*) FROM cm_country_description WHERE country_id=215 "
                   "AND language_id=2 AND name='Türkiye'") == 1, "Turkish country name missing.")
    require(scalar("SELECT COUNT(*) FROM cm_zone_description d JOIN cm_zone z USING(zone_id) "
                   "WHERE z.country_id=215 AND d.language_id=2") == 81, "Turkish provinces missing.")
    require(scalar("SELECT COUNT(*) FROM cm_order_status WHERE language_id=2 AND order_status_id=1 "
                   "AND name='Bekliyor'") == 1, "Turkish order status missing.")
    print("All three locales, shared entity IDs, SEO, defaults and Turkish seed data OK.")


def check_commerce_cart(client, user_token):
    def admin(route, **params):
        return "/admin/index.php?" + urlencode({"route": route, "user_token": user_token, **params})

    page = client.request(admin("catalog/product.form", product_id=43))
    require("cm-brand-name" not in page and "product-logo.png" in page and 'id="stats"' not in page
            and page.index('id="button-menu"') < page.index('class="navbar-brand product-brand'),
            "Responsive brand or menu order missing.")
    require("input-price-currency" in page and "input-tax-class" in page
            and "input-cm-foreign-price" not in page and "input-cm-inclusive" not in page,
            "Single amount/currency and original tax class form missing.")
    require("menu-commerce-finance" not in page and "localisation/currency" in unescape(page)
            and "localisation/tax_class" in unescape(page), "Original localization menus missing.")
    role = client.request(admin("user/user_permission.form"))
    require("input-cm-role" in role and "input-cm-actions" in role, "Role templates/action policy missing.")
    denied = json.loads(client.request(admin("user/user_permission.save"), {
        "name": "CI invalid role",
        "permission[access][]": "catalog/product",
        "permission[modify][]": "tool/upgrade"
    }))
    require(denied.get("error") and not denied.get("success"), "Modify permission without access was granted.")

    # Exercise real HTTP action restrictions using an isolated role/account.
    role_id = None
    user_id = None
    suffix = secrets.token_hex(4)
    username = "ci-acl-" + suffix
    password = "Acl-Fixture-9!" + suffix
    try:
        created = json.loads(client.request(admin("user/user_permission.save"), [
            ("name", "CI ACL " + suffix),
            ("permission[access][]", "catalog/product"),
            ("permission[modify][]", "catalog/product"),
            ("permission[access][]", "user/user_permission"),
            ("permission[modify][]", "user/user_permission"),
            ("permission[access][]", "design/theme"),
            ("permission[modify][]", "design/theme"),
            ("permission[access][]", "extension/opencart/theme/basic"),
            ("permission[modify][]", "extension/opencart/theme/basic"),
            ("cm_action_policy", "1"),
            ("cm_actions", "GET catalog/product.index\nPOST user/user_permission.save\n"
                           "GET design/theme.manager\nPOST extension/opencart/theme/basic.save"),
        ]))
        require(created.get("success") and created.get("user_group_id"), "Strict role creation failed.")
        role_id = int(created["user_group_id"])
        account = json.loads(client.request(admin("user/user.save"), {
            "user_group_id": role_id, "username": username, "firstname": "CI", "lastname": "ACL",
            "email": username + "@example.test", "password": password, "confirm": password, "status": "1"
        }))
        require(account.get("success") and account.get("user_id"), "Strict role account creation failed.")
        user_id = int(account["user_id"])
        operator = Client(client.base)
        form = FormParser(operator.request("/admin/"))
        redirect = operator.json_post(urljoin(operator.base + "admin/", form.forms["form-login"]),
                                      {"username": username, "password": password}, "ACL operator login")
        token = parse_qs(urlsplit(redirect).query)["user_token"][0]
        def restricted(route):
            return "/admin/index.php?" + urlencode({"route": route, "user_token": token})
        operator.request(restricted("catalog/product"))
        operator.request(restricted("catalog/product.form"), expected=401)
        operator.request(restricted("catalog/product.delete"), form={}, expected=401)
        operator.request(restricted("catalog/product"), form={}, expected=401)
        attempt = json.loads(operator.request(restricted("user/user_permission.save"), {"name":"CI blocked", "user_group_id":role_id}))
        require(attempt.get("error") and not attempt.get("success"), "Delegated role changed its own policy.")
        manager = operator.request(restricted("design/theme.manager"))
        require('id="cm-theme-archive"' not in manager and "cm-activate-theme" not in manager
                and "cm-archive-theme" not in manager and "cm-restore-theme" not in manager,
                "Theme manager offered unauthorized write actions.")
        current = scalar("SELECT COUNT(*) FROM cm_setting WHERE store_id=0 AND `key`='theme_basic_profile' AND value='modern'")
        alternate = "classic" if current else "modern"
        operator.request(restricted("design/theme.activate"), form={"profile": alternate}, expected=401)
        operator.request(restricted("design/theme.archive"), form={"profile": alternate}, expected=401)
        operator.request(restricted("design/theme.restore"), form={"profile": alternate}, expected=401)
        bypass = json.loads(operator.request(restricted("extension/opencart/theme/basic.save"),
                                              {"theme_basic_profile": alternate}))
        require(bypass.get("error") and not bypass.get("success"), "Legacy settings bypassed activation permission.")
        require(current == scalar("SELECT COUNT(*) FROM cm_setting WHERE store_id=0 AND `key`='theme_basic_profile' AND value='modern'"),
                "Denied activation changed the theme.")
    finally:
        if user_id:
            removed = json.loads(client.request(admin("user/user.delete"), [("selected[]", user_id)]))
            require(removed.get("success"), "ACL fixture user cleanup failed.")
        if role_id:
            removed = json.loads(client.request(admin("user/user_permission.delete"), [("selected[]", role_id)]))
            require(removed.get("success"), "ACL fixture role cleanup failed.")
    preview = json.loads(client.request(admin("extension/opencart/shipping/weight.preview"), {"rate":"5:0,10:25.5","weight":"5"}))
    require(preview.get("result", {}).get("covered") and preview["result"]["cost"] == 0, "Shipping tariff preview failed.")
    invalid_preview = json.loads(client.request(admin("extension/opencart/shipping/weight.preview"), {"rate":"5:0,4:2","weight":"1"}))
    require(invalid_preview.get("error"), "Invalid shipping tariff preview accepted.")
    currency_id = scalar("SELECT currency_id FROM cm_currency WHERE code='USD'")
    currency_page = client.request(admin("localisation/currency.form", currency_id=currency_id))
    require("input-rate-mode" in currency_page and "input-rate-provider" in currency_page and "tcmb_fx_sell" in currency_page and "tcmb_cash_sell" not in currency_page
            and "rate-preview-status" in currency_page and "localisation/currency.preview" in currency_page,
            "Currency source modes missing.")
    data = {"currency_id": currency_id, "code": "USD", "title": "US Dollar",
            "symbol_left": "$", "symbol_right": "", "decimal_place": 2,
            "value": "10", "cm_rate_mode": "manual", "status": 1}
    product_id = 0
    eur_product_id = 0
    try:
        saved = json.loads(client.request(admin("localisation/currency.save"), data))
        require(saved.get("success") and not saved.get("error"), "Manual currency rate save failed.")
        require(scalar("SELECT CAST(cm_rate_base AS SIGNED) FROM cm_currency WHERE code='USD'") == 10,
                "Wrong manual rate direction.")
        # Live provider availability is optional in CI; both verified and pending results
        # must ignore the manual field and preserve the last valid rate on failure.
        auto = dict(data, value="", cm_rate_mode="automatic", cm_rate_provider="tcmb_fx_sell", status=1)
        automatic = json.loads(client.request(admin("localisation/currency.save"), auto))
        require(automatic.get("success") and not automatic.get("error") and
                scalar("SELECT COUNT(*) FROM cm_currency WHERE code='USD' AND cm_rate_mode='tcmb_fx_sell' AND value>0") == 1,
                "Automatic mode could not save without a manual rate.")
        if automatic.get("pending"):
            require(scalar("SELECT COUNT(*) FROM cm_currency WHERE code='USD' AND cm_rate_base=10") == 1,
                    "Unavailable provider changed a known rate.")
        else:
            require(automatic.get("rate", 0) > 0 and scalar("SELECT COUNT(*) FROM cm_commerce_rate_history WHERE code='USD' AND provider='tcmb_fx_sell' AND base_code='TRY'") > 0,
                    "Provider rate was not persisted with its actual source.")
        print("Automatic provider save: " + ("pending; previous rate retained" if automatic.get("pending") else "verified provider quote stored"))
        saved = json.loads(client.request(admin("localisation/currency.save"), data))
        require(saved.get("success"), "Could not restore manual test quote.")
        eur_id = scalar("SELECT currency_id FROM cm_currency WHERE code='EUR'")
        cross = dict(data, currency_id=eur_id, code="EUR", title="Euro", symbol_left="€",
                     value="1.2", quote_currency="USD")
        saved = json.loads(client.request(admin("localisation/currency.save"), cross))
        require(saved.get("success") and scalar("SELECT COUNT(*) FROM cm_currency WHERE code='EUR' "
                "AND cm_rate_base=12") == 1, "Manual cross-currency quote failed.")
        require(saved.get("cross_rates", {}).get("USD") == "1.2" and saved.get("cross_rates", {}).get("TRY") == "12",
                "Saved cross-rate response contradicts stored reference rate.")
        form = {"model": "CM_CI_USD", "price": "100", "price_currency": "USD", "tax_class_id": 9,
                "quantity": 10, "minimum": 1, "status": 1, "shipping": 0, "subtract": 0,
                "date_available": "2020-01-01", "width": 0, "height": 0, "image": "",
                "product_store[]": 0}
        for lid in (1, 2, 3):
            for field, value in {"name": "CI USD product", "description": "", "tag": "",
                                 "meta_title": "CI USD product", "meta_description": "", "meta_keyword": ""}.items():
                form[f"product_description[{lid}][{field}]"] = value
            form[f"product_seo_url[0][{lid}]"] = "cm-ci-usd-" + str(lid)
        attribute_id = scalar("SELECT MIN(attribute_id) FROM cm_attribute")
        form["product_attribute[0][attribute_id]"] = attribute_id
        form["product_attribute[0][name]"] = "CI attribute"
        for lid in (1, 2, 3):
            form[f"product_attribute[0][product_attribute_description][{lid}][text]"] = "CI value " + str(lid)
        saved = json.loads(client.request(admin("catalog/product.save"), form))
        require(saved.get("success") and not saved.get("error") and saved.get("product_id"),
                "USD product save failed.")
        product_id = int(saved["product_id"])
        require(scalar(f"SELECT COUNT(*) FROM cm_product WHERE product_id={product_id} AND price=1000 "
                       "AND cm_price_currency='USD' AND cm_price_amount=100 AND cm_price_rate=10") == 1,
                "USD source was not projected to base currency.")
        unused = json.loads(client.request(admin("localisation/currency.save"),
                            dict(data, currency_id=0, code="XTS", title="CI test currency", value="0", status=0)))
        require(unused.get("success") and unused.get("currency_id"), "Unused currency fixture not created.")
        unused_id = int(unused["currency_id"])
        denied = json.loads(client.request(admin("localisation/currency.delete"),
                            [("selected[]", unused_id), ("selected[]", currency_id)]))
        require(denied.get("error") and scalar(f"SELECT COUNT(*) FROM cm_currency WHERE currency_id IN ({unused_id},{currency_id})") == 2,
                "Currency deletion did not protect a source-priced product or partial selection.")
        removed = json.loads(client.request(admin("localisation/currency.delete"), {"selected[]": unused_id}))
        require(removed.get("success") and scalar(f"SELECT COUNT(*) FROM cm_currency WHERE currency_id={unused_id}") == 0,
                "Unused currency could not be deleted.")
        # The settings form must support USD and EUR as actual accounting currencies,
        # not merely change how a numeric amount is labelled.
        def save_settings(**overrides):
            page = client.request(admin("setting/setting"))
            fields = SettingsForm(page).fields
            # The browser populates the zone dropdown asynchronously. The installed
            # fixture uses no selected province; preserve that submitted value.
            if not any(key == "config_zone_id" for key, _ in fields):
                fields.append(("config_zone_id", "0"))
            fields = [(key, value) for key, value in fields if key not in overrides]
            fields.extend(overrides.items())
            return json.loads(client.request(admin("setting/setting.save"), fields))

        require("attribute-language" in client.request(admin("catalog/product.form", product_id=product_id))
                and scalar(f"SELECT COUNT(*) FROM cm_product_attribute WHERE product_id={product_id}") == 3,
                "Attribute translations or compact selector missing.")
        cross = dict(cross, value="20", quote_currency="TRY")
        require(json.loads(client.request(admin("localisation/currency.save"), cross)).get("success"),
                "Could not set exact EUR test rate.")
        eur_product = dict(form, model="CM_CI_EUR", price_currency="EUR")
        for lid in (1, 2, 3):
            eur_product[f"product_description[{lid}][name]"] = "CI EUR product"
            eur_product[f"product_description[{lid}][meta_title]"] = "CI EUR product"
            eur_product[f"product_seo_url[0][{lid}]"] = "cm-ci-eur-" + str(lid)
        saved_eur = json.loads(client.request(admin("catalog/product.save"), eur_product))
        require(saved_eur.get("success") and saved_eur.get("product_id"), "EUR product save failed.")
        eur_product_id = int(saved_eur["product_id"])
        existing_session = Client(client.base)
        existing_session.request("/index.php?route=common/home&language=tr-tr")
        require("input-update-time" in client.request(admin("localisation/currency")), "Rate schedule UI missing.")
        for time, valid in (("25:00", False), ("17:45", True), ("18:30", True)):
            result = json.loads(client.request(admin("localisation/currency.schedule"), {"config_currency_update_time": time}))
            require(bool(result.get("success")) == valid, "Schedule validation failed.")
            if valid:
                require(scalar(f"SELECT COUNT(*) FROM cm_setting WHERE store_id=0 AND `key`='config_currency_update_time' AND value='{time}'") == 1,
                        "Schedule not persisted.")
        settings_page = client.request(admin("setting/setting"))
        require('id="input-currency-update-time"' in settings_page and 'Sabit hesaplama referansı:' not in settings_page,
                "Schedule missing from store settings or internal reference exposed.")
        require(save_settings(config_currency_update_time="25:00").get("error"), "Invalid setting schedule accepted.")
        schedule_save = save_settings(config_currency_update_time="17:45", config_address="CI test address", config_email="ci@example.invalid")
        require(schedule_save.get("success")
                and scalar("SELECT COUNT(*) FROM cm_setting WHERE store_id=0 AND `key`='config_currency_update_time' AND value='17:45'") == 1
                and 'value="17:45"' in client.request(admin("localisation/currency")),
                "Store settings schedule not shared with currency list.")
        require(save_settings(config_currency_update_time="18:30").get("success"), "Could not restore default time.")
        require(save_settings(config_currency="USD").get("error"), "Reference change was accepted.")
        require(save_settings(config_sale_currency="ZZZ").get("error"), "Invalid sale currency accepted.")
        result = save_settings(config_sale_currency="EUR", config_address="CI test address", config_email="ci@example.invalid")
        require(result.get("success"), "Could not set EUR sale currency: " + str(result.get("error", {})))
        try:
            added = json.loads(existing_session.request("/index.php?route=checkout/cart.add&language=tr-tr",
                                                        {"product_id": product_id, "quantity": 2}))
            require(added.get("success"), "Cart add failed.")
            for code, gross, tax, net, unit, symbol in (("EUR","120,00","20,00","100,00","60,00","€"), ("USD","240,00","40,00","200,00","120,00","$"), ("TRY","2.400,00","400,00","2.000,00","1.200,00","₺")):
                result = save_settings(config_sale_currency=code)
                require(result.get("success"), "Sale currency switch failed: " + code)
                require(scalar("SELECT COUNT(*) FROM cm_setting WHERE store_id=0 AND `key`='config_currency' AND value='TRY'") == 1
                        and scalar(f"SELECT COUNT(*) FROM cm_setting WHERE store_id=0 AND `key`='config_sale_currency' AND value='{code}'") == 1
                        and scalar(f"SELECT COUNT(*) FROM cm_product WHERE product_id={product_id} AND price=1000 AND cm_price_amount=100 AND cm_price_currency='USD' AND cm_price_rate=10") == 1,
                        "Sale switch changed stored product price or reference.")
                rates_page = client.request(admin("localisation/currency"))
                euro_form = client.request(admin("localisation/currency.form", currency_id=eur_id))
                require(f'data-sale-rate="USD">{ {"EUR":"0.5","USD":"1","TRY":"10"}[code] }</td>' in rates_page
                        and 'data-rate-code="USD">2</td>' in euro_form
                        and 'data-rate-code="TRY">20</td>' in euro_form,
                        "Currency list or cross-rate form does not match saved quotes: " + code)
                detail = existing_session.request(f"/index.php?route=product/product&language=tr-tr&product_id={product_id}")
                require(unit in detail and symbol in detail and "form-currency" not in detail, "Product currency did not change: " + code)
                if code == "USD":
                    # Set only the fixture mode, retaining its deterministic stored reference rate.
                    scalar("UPDATE cm_currency SET cm_rate_mode='tcmb_fx_sell', cm_rate_checked=DATE(DATE_ADD(UTC_TIMESTAMP(), INTERVAL 3 HOUR)) WHERE code='EUR'; SELECT 1")
                    try:
                        auto_form = client.request(admin("localisation/currency.form", currency_id=eur_id))
                        require('name="value" value="2" data-reference-rate="20"' in auto_form
                                and 'id="sale-quote-currency" class="input-group-text">USD</span>' in auto_form
                                and '#rate-schedule' in auto_form,
                                "Automatic quote field is not in the sale currency, or schedule link is missing.")
                    finally:
                        scalar("UPDATE cm_currency SET cm_rate_mode='manual', cm_rate_checked='' WHERE code='EUR'; SELECT 1")
                    reverse = existing_session.request(f"/index.php?route=product/product&language=tr-tr&product_id={eur_product_id}")
                    require("240,00" in reverse and "200,00" in reverse and "1 EUR = 2 USD" in unescape(reverse)
                            and scalar(f"SELECT COUNT(*) FROM cm_product WHERE product_id={eur_product_id} AND cm_price_currency='EUR' AND cm_price_amount=100 AND price=2000") == 1,
                            "EUR to USD storefront conversion differs from admin cross rate.")
                for route in ("checkout/cart.list", "checkout/confirm.confirm"):
                    html = existing_session.request("/index.php?route=" + route + "&language=tr-tr")
                    require(gross in html and net in html and tax in html and symbol in html, "Cart sale currency mismatch: " + code + " " + route)
        finally:
            save_settings(config_sale_currency="TRY")
            scalar(f"DELETE FROM cm_cart WHERE product_id={product_id}; SELECT 1")
        shop = Client(client.base)
        detail = shop.request(f"/index.php?route=product/product&language=tr-tr&product_id={product_id}")
        require("price-breakdown" in detail and "1 USD" in detail and "100 USD" in detail
                and "200,00" in detail and "1.200,00" in detail
                and "(%20) (20%)" not in unescape(detail), "Product rate and VAT breakdown missing or repeated.")
        euro_view = Client(client.base)
        switched = json.loads(euro_view.request("/index.php?route=common/currency.save&language=tr-tr",
                                               {"code": "EUR", "redirect": euro_view.base}))
        euro_detail = euro_view.request(f"/index.php?route=product/product&language=tr-tr&product_id={product_id}")
        require(switched.get("error") and "1.200,00" in euro_detail and "form-currency" not in euro_detail
                and scalar("SELECT COUNT(*) FROM cm_setting WHERE `key`='config_currency' AND value='TRY'") == 1,
                "Customer could override sale currency.")
        result = json.loads(shop.request("/index.php?route=checkout/cart.add&language=tr-tr",
                                         {"product_id": product_id, "quantity": 2}))
        require(result.get("success") and not result.get("error"), "Could not add quantity-tax fixture.")
        for route in ("checkout/cart.list", "checkout/confirm.confirm"):
            html = shop.request("/index.php?route=" + route + "&language=tr-tr")
            require("400,00" in html and "2.400,00" in html and "2.000,00" in html,
                    "Original quantity VAT totals missing in " + route)
        require(save_settings(config_currency="USD", cm_confirm_base="1").get("error"), "Reference change was accepted with live cart.")
        # Save compound and fixed charges through the existing tax-class form.
        tax_page = client.request(admin("localisation/tax_class.form", tax_class_id=9))
        require("cm_basis" in tax_page, "Tax basis selector missing.")
        scalar("INSERT INTO cm_tax_rate (tax_rate_id,geo_zone_id,name,rate,type) VALUES (9001,3,'CI fixed',10,'F'),(9002,3,'CI compound',5,'P'); INSERT INTO cm_tax_rate_to_customer_group VALUES (9001,1),(9002,1); SELECT 1")
        class_form = {"tax_class_id": 9, "title": "KDV %20", "description": "Ürün sınıfını işletme belirler"}
        for i, (rate, priority, basis) in enumerate(((86,1,"net"),(9001,2,"net"),(9002,3,"running"))):
            for key, val in {"tax_rate_id": rate, "based": "shipping", "priority": priority, "cm_basis": basis}.items():
                class_form[f"tax_rule[{i}][{key}]"] = val
        try:
            result = json.loads(client.request(admin("localisation/tax_class.save"), class_form))
            require(result.get("success") and scalar("SELECT COUNT(*) FROM cm_tax_rule WHERE tax_class_id=9 AND cm_basis='running'") == 1,
                    "Compound tax rule save failed.")
            for route in ("checkout/cart.list", "checkout/confirm.confirm"):
                html = shop.request("/index.php?route=" + route + "&language=tr-tr")
                require("121,00" in html and "20,00" in html and "2.541,00" in html,
                        "Compound or fixed quantity totals missing in " + route)
        finally:
            scalar("DELETE FROM cm_tax_rule WHERE tax_class_id=9 AND tax_rate_id IN (9001,9002); DELETE FROM cm_tax_rate_to_customer_group WHERE tax_rate_id IN (9001,9002); DELETE FROM cm_tax_rate WHERE tax_rate_id IN (9001,9002); SELECT 1")
        data["value"] = "12"
        saved = json.loads(client.request(admin("localisation/currency.save"), data))
        require(saved.get("success") and scalar(f"SELECT COUNT(*) FROM cm_product WHERE product_id={product_id} "
                    "AND price=1200 AND cm_price_amount=100") == 1, "Rate edit did not reprice USD product.")
        print("Single USD price, actual admin rate edits, native KDV totals and repricing OK.")
    finally:
        if eur_product_id:
            client.request(admin("catalog/product.delete"), {"selected[]": eur_product_id})
        if product_id:
            client.request(admin("catalog/product.delete"), {"selected[]": product_id})
        scalar("UPDATE cm_currency SET value=0, cm_rate_base=0, status=0, cm_rate_mode='manual', "
               "cm_rate_checked='' WHERE code IN ('USD','EUR'); DELETE FROM cm_commerce_rate_history WHERE code IN ('USD','EUR'); SELECT 1")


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
    require(scalar("UPDATE cm_setting SET value='1' WHERE store_id=0 AND code='config' "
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
        scalar("UPDATE cm_setting SET value='0' WHERE store_id=0 AND code='config' "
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
            "DB_PORT": "3306", "DB_SSL_KEY": "",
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
                    "--db_database", env["DB_DATABASE"], "--db_port", "3306"]
        if invalid:
            command += ["--language", "../en-gb"]
    command += ["--catalog", "legacy"]
    result = subprocess.run(command, capture_output=True, text=True, timeout=120)
    return result.returncode == 0 and "SUCCESS!" in result.stdout


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--catalog", choices=("legacy", "empty", "studio"), default="legacy")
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
        require(scalar("SELECT COUNT(*) FROM cm_user WHERE username='ci-admin'") == 1,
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

    # The default start screen is concise without removing the accessible legal page.
    for locale, label in (("tr-tr", "Kurulumu Başlat"), ("en-gb", "Start installation"),
                          ("fr-fr", "Démarrer l’installation")):
        start = client.wait("/install/index.php?route=install/step_1&language=" + locale)
        href = FormParser(start).links.get("button-start-installation", "")
        query = parse_qs(urlsplit(href).query)
        require(label in start and query.get("route") == ["install/step_2"]
                and query.get("language") == [locale] and "legal-notices.html" not in start,
                "Localized installer start or unexpected legal notice link.")
        require("GNU GENERAL PUBLIC LICENSE" not in start
                and "LICENCE PUBLIQUE GÉNÉRALE GNU" not in start,
                "Full license text is still rendered inline.")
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
        "db_prefix": "cm_", "db_password": "",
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
        require(scalar("SELECT COUNT(*) FROM cm_user WHERE username='ci-admin'") == 1, "CLI admin missing.")
        check_multilingual_seed(default_code)
        before = scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")
        require(not cli_install(env, client, password, args.mode), "CLI permitted reinstallation.")
        require(scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()") == before
                and scalar("SELECT COUNT(*) FROM cm_user WHERE username='ci-admin'") == 1,
                "CLI reinstall refusal changed the database.")
        if args.mode == "cloud":
            Path("upload/install.lock").touch(exist_ok=False)
            print("Cloud CLI multilingual seed and reinstall refusal OK.")
            return
        redirect = "/install/index.php?route=install/step_4"
    else:
        install_save = "/install/index.php?route=install/step_3.save" + (
            "&language=en-gb" if args.mode == "web-en" else "")
        install_form = {"catalog": "legacy", "db_driver": "mysqli", "db_hostname": "db",
                        "db_username": env["DB_USERNAME"], "db_password": env["DB_PASSWORD"],
                        "db_database": env["DB_DATABASE"], "db_port": "3306", "db_prefix": "cm_",
                        "db_ssl_key": "", "db_ssl_cert": "", "db_ssl_ca": "",
                        "username": "ci-admin", "password": password, "email": "admin@example.test"}
        if args.catalog == "empty":
            del install_form["catalog"]
        else:
            install_form["catalog"] = args.catalog
        # Verify both the new prefix and a legacy installation are protected.
        for marker in ("cm_user", "oc_user"):
            require(scalar(f"CREATE TABLE {marker} (probe INT); INSERT INTO {marker} VALUES (91); "
                           f"SELECT COUNT(*) FROM {marker}") == 1, "Could not create install safety marker.")
            refused = json.loads(client.request(install_save, install_form))
            require(refused.get("error") and not refused.get("redirect"), "Existing tables did not block web setup.")
            require(scalar(f"SELECT probe FROM {marker}") == 91 and
                    scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()") == 1,
                    "Web install changed existing tables.")
            require(scalar(f"DROP TABLE {marker}; SELECT COUNT(*) FROM information_schema.tables "
                           "WHERE table_schema=DATABASE()") == 0, "Could not clear disposable safety marker.")
        redirect = client.json_post(install_save, install_form, "Install")
        require(parse_qs(urlsplit(redirect).query).get("route") == ["install/step_4"],
                "Unexpected installer completion route.")
    require(scalar("SELECT COUNT(*) FROM cm_user WHERE username='ci-admin'") == 1,
            "Test admin was not created.")
    if args.catalog != "legacy":
        count = 4 if args.catalog == "studio" else 0
        require(scalar("SELECT COUNT(*) FROM cm_product") == count, "Unexpected starter product count.")
        require(scalar("SELECT COUNT(*) FROM cm_product_description") == 3*count, "Starter translations missing.")
        Path("upload/install.lock").touch(exist_ok=False)
        home = client.request("/")
        require('id="common-home"' in home, "Home missing.")
        if count:
            require("STUDIO-" not in home and 'data-cm-template="studio-home"' in home and "Luna" in home,
                    "Studio products did not render.")
            require(scalar("SELECT COUNT(*) FROM cm_category") == 2 and scalar("SELECT COUNT(*) FROM cm_product_to_category") == 4, "Studio category links missing.")
            require(scalar("SELECT COUNT(*) FROM cm_product WHERE image LIKE 'catalog/studio/%'") == 4, "New demo assets missing.")
            pid = scalar("SELECT MIN(product_id) FROM cm_product")
            product = client.request(f"/index.php?route=product/product&language=tr-tr&product_id={pid}")
            require("application/ld+json" in product, "Product metadata missing.")
            # Short-lived disposable account for the real browser admin check.
            if os.environ.get("RUNNER_TEMP"):
                auth = Path(os.environ["RUNNER_TEMP"]) / "cm-studio-auth.json"
                fd = os.open(auth, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
                with os.fdopen(fd, "w") as stream:
                    json.dump({"username": "ci-admin", "password": password}, stream)
        print("Starter profile OK", args.catalog)
        return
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
    require(product_identity()[0] in completion and "legal-notices.html" not in completion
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
    check_commerce_cart(client, query["user_token"][0])


if __name__ == "__main__":
    try:
        main()
    except (Failure, OSError, ValueError, KeyError, URLError) as error:
        # Never print response bodies, token URLs, or DB credentials.
        message = str(error) if isinstance(error, Failure) else type(error).__name__
        print(f"Smoke test failed: {message}", file=sys.stderr)
        sys.exit(1)
