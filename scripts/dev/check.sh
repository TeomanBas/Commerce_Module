#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.."
docker compose config -q
docker compose exec -T web php -v
docker compose exec -T web apache2ctl configtest
docker compose exec -T web php -r '
$missing = [];
foreach (["mysqli", "pdo_mysql", "gd", "curl", "openssl", "zlib", "zip", "mbstring", "iconv"] as $extension) {
    if (!extension_loaded($extension)) {
        $missing[] = $extension;
    }
}
if ($missing) {
    fwrite(STDERR, "Missing PHP extensions: " . implode(", ", $missing) . PHP_EOL);
    exit(1);
}
echo "Required PHP extensions OK", PHP_EOL;
'
docker compose exec -T db healthcheck.sh --connect --innodb_initialized
docker compose exec -T --user www-data web sh -ec '
for path in config.php admin/config.php image/cache image/catalog system/storage/cache system/storage/logs system/storage/session system/storage/upload system/storage/download system/storage/backup system/storage/marketplace extension; do
    test -w "/var/www/html/$path" || { echo "Not writable: $path" >&2; exit 1; }
done
'
docker compose exec -T web php -l /var/www/html/index.php
docker compose exec -T web php -l /var/www/html/admin/index.php
docker compose exec -T web php -r 'require "/var/www/html/system/storage/vendor/autoload.php"; echo "Composer autoload OK", PHP_EOL;'
docker compose ps
printf '%s\n' 'Infrastructure checks passed; browser installation and login still require verification.'
