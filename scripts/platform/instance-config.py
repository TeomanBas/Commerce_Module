#!/usr/bin/env python3
"""Generate new-instance PHP configuration in a private staging directory; no live writes."""
import argparse
import getpass
import os
from pathlib import Path
import re
import shutil
import stat
import sys
from urllib.parse import urlsplit


def php(value):
    if not isinstance(value, str) or any(ord(ch) < 32 or ord(ch) == 127 for ch in value):
        raise ValueError("Invalid configuration value")
    return "'" + value.replace("\\", "\\\\").replace("'", "\\'") + "'"


def absolute(value):
    p = Path(value)
    if not p.is_absolute() or ".." in p.parts:
        raise ValueError("Use absolute target paths")
    return str(p).rstrip("/") + "/"


def url(value):
    parts = urlsplit(value)
    if (parts.scheme not in ("https", "http") or not parts.hostname or parts.username or parts.password
            or parts.query or parts.fragment or not value.endswith("/")
            or any(ch.isspace() for ch in value) or "\\" in value):
        raise ValueError("Use an HTTP(S) base URL ending in a slash")
    # Validate port while parsing; reject invalid control characters before PHP generation.
    _ = parts.port
    php(value)
    return value


def password(path):
    if path is None:
        return getpass.getpass("Target database password: ")
    st = path.lstat()
    if not stat.S_ISREG(st.st_mode) or st.st_uid != os.getuid() or st.st_mode & 0o077:
        raise ValueError("Password file must be owner-only")
    return path.read_text().removesuffix("\n")


def configuration(args, secret, admin):
    root = absolute(args.web_root)
    storage = absolute(args.storage)
    base = url(args.url)
    application = "admin/" if admin else "catalog/"
    values = {
        "APPLICATION": "Admin" if admin else "Catalog",
        "HTTP_SERVER": base + ("admin/" if admin else ""),
        "DIR_OPENCART": root, "DIR_APPLICATION": root + application,
        "DIR_EXTENSION": root + "extension/", "DIR_IMAGE": root + "image/",
        "DIR_SYSTEM": root + "system/", "DIR_STORAGE": storage,
        "DIR_LANGUAGE": root + application + "language/",
        "DIR_TEMPLATE": root + application + "view/template/",
        "DIR_CONFIG": root + "system/config/", "DIR_CACHE": storage + "cache/",
        "DIR_DOWNLOAD": storage + "download/", "DIR_LOGS": storage + "logs/",
        "DIR_SESSION": storage + "session/", "DIR_UPLOAD": storage + "upload/",
        "DB_DRIVER": "mysqli", "DB_HOSTNAME": args.db_host, "DB_USERNAME": args.db_user,
        "DB_PASSWORD": secret, "DB_DATABASE": args.db_name, "DB_PORT": str(args.db_port),
        "DB_PREFIX": args.db_prefix, "DB_SSL_KEY": args.ssl_key, "DB_SSL_CERT": args.ssl_cert,
        "DB_SSL_CA": args.ssl_ca, "CACHE_ENGINE": "file"
    }
    if admin:
        values.update(HTTP_CATALOG=base, DIR_CATALOG=root + "catalog/",
                      OPENCART_SERVER="https://www.opencart.com/")
    return "<?php\n" + "".join(f"define('{key}', {php(value)});\n" for key, value in values.items())


def main():
    os.umask(0o077)
    cli = argparse.ArgumentParser(description=__doc__)
    for field in ("web-root", "storage", "url", "db-host", "db-user", "db-name", "db-prefix"):
        cli.add_argument("--" + field, required=True)
    cli.add_argument("--db-port", type=int, default=3306)
    cli.add_argument("--db-password-file", type=Path)
    for field in ("ssl-key", "ssl-cert", "ssl-ca"):
        cli.add_argument("--" + field, default="")
    cli.add_argument("--output", required=True, type=Path)
    args = cli.parse_args()
    try:
        if not re.fullmatch(r"[a-z0-9_]{0,48}", args.db_prefix) or not 1 <= args.db_port <= 65535:
            raise ValueError("Invalid prefix or port")
        if not re.fullmatch(r"[a-zA-Z0-9_]{1,64}", args.db_name) or not args.db_user or not args.db_host:
            raise ValueError("Invalid database connection parameters")
        secret = password(args.db_password_file)
        if not secret:
            raise ValueError("A non-empty database password is required")
        files = {"catalog-config.php": configuration(args, secret, False),
                 "admin-config.php": configuration(args, secret, True)}
        args.output.mkdir(mode=0o700)
        try:
            for name, content in files.items():
                with (args.output / name).open("x", encoding="utf-8") as out:
                    out.write(content)
        except BaseException:
            shutil.rmtree(args.output)
            raise
        print("Private target configuration created. No existing installation was modified.")
    except (OSError, ValueError):
        print("Configuration refused or failed; inspect target parameters and permissions.", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
