#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.."
if [[ $(id -u) == 0 || $(id -g) == 0 ]]; then
    printf '%s\n' 'Run as your normal Linux/WSL user, not root.' >&2
    exit 1
fi

# The real .env is created only once and never printed.
umask 077
random_hex() {
    od -An -N24 -tx1 /dev/urandom | tr -d ' \n'
}

if [[ ! -e .env && ! -L .env ]]; then
    (
        set -o noclobber
        cat > .env <<ENV
COMPOSE_PROJECT_NAME=commerce_module_dev
DEV_HTTP_PORT=8085
DEV_UID=$(id -u)
DEV_GID=$(id -g)
DB_DATABASE=commerce_module
DB_USERNAME=commerce
DB_PASSWORD=$(random_hex)
DB_ROOT_PASSWORD=$(random_hex)
ENV
    )
    printf '%s\n' 'Created local .env.'
else
    printf '%s\n' 'Existing .env preserved.'
fi

for config in upload/config.php upload/admin/config.php; do
    if [[ -L "$config" ]]; then
        printf 'Refusing symlink: %s\n' "$config" >&2
        exit 1
    fi
    if [[ ! -e "$config" ]]; then
        (set -o noclobber; cat "${config%.php}-dist.php" > "$config")
        printf 'Created %s\n' "$config"
    else
        printf 'Preserved %s\n' "$config"
    fi
done

printf '%s\n' 'Next: docker compose build --pull && docker compose up --pull always -d'
