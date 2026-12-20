#!/usr/bin/env bash
# Destructive reset of a single local Commerce_Module development installation.
set -euo pipefail
umask 077

fail() { printf 'Reset refused: %s\n' "$*" >&2; exit 1; }

[[ $# == 0 ]] || fail 'Run without arguments. Confirmation is required interactively.'
[[ $(id -u) != 0 && $(id -g) != 0 ]] || fail 'Run as your normal WSL/Linux user, not root.'
cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.."
root=$(pwd -P)
[[ -f docker-compose.yml && ! -L docker-compose.yml && -f .env && ! -L .env ]] ||
    fail 'Local docker-compose.yml and .env are required; run prepare.sh first.'
[[ $(git rev-parse --show-toplevel) == "$root" ]] || fail 'Expected the repository root.'
[[ -d upload && ! -L upload && -d upload/admin && ! -L upload/admin ]] ||
    fail 'Expected regular application directories.'
[[ -w upload && -w upload/admin ]] || fail 'Application directories are not writable.'
for file in upload/config.php upload/admin/config.php upload/install.lock; do
    [[ ! -L "$file" ]] || fail "Symlink: $file"
    if [[ -e "$file" ]]; then
        [[ -f "$file" && -w "$file" && $(stat -c %h -- "$file") == 1 ]] ||
            fail "Expected a writable, unshared regular file: $file"
    fi
done
[[ -z $(git ls-files -- upload/config.php upload/admin/config.php upload/install.lock) ]] ||
    fail 'Refusing to touch tracked configuration or lock files.'

# No SSH/TCP Docker endpoints. Explicit local sockets are supported by WSL/Linux.
context=$(docker context show)
endpoint=$(docker context inspect "$context" --format '{{.Endpoints.docker.Host}}')
if [[ -n ${DOCKER_HOST:-} ]]; then
    [[ "$DOCKER_HOST" == unix://* ]] || fail 'Remote Docker endpoints are not allowed.'
fi
[[ "$endpoint" == unix://* ]] || fail 'Expected a local Unix-socket Docker context.'
[[ $(docker info --format '{{.OSType}}') == linux ]] || fail 'Expected a Linux Docker engine.'

compose=(docker compose --project-directory "$root" --env-file "$root/.env" -f "$root/docker-compose.yml")
# Validate the effective Compose model without exposing its database passwords.
target=$("${compose[@]}" config --format json | python3 -c '
import json, re, sys
from pathlib import Path
config = json.load(sys.stdin)
project = config.get("name", "")
services = config.get("services", {})
volumes = config.get("volumes", {})
volume = volumes.get("db_data", {})
web = services.get("web", {})
db = services.get("db", {})
web_mounts = web.get("volumes", [])
db_mounts = db.get("volumes", [])
ports = web.get("ports", [])
worker = services.get("rates", {})
worker_mounts = worker.get("volumes", [])
valid = (
    re.fullmatch(r"commerce_module_[a-z0-9_-]+", project)
    and set(services) == {"web", "db", "rates"}
    and set(volumes) == {"db_data"} and not volume.get("external")
    and volume.get("name") == project + "_db_data"
    and len(web_mounts) == 1 and web_mounts[0].get("type") == "bind"
    and Path(web_mounts[0].get("source", "")).resolve() == Path(sys.argv[1], "upload").resolve()
    and web_mounts[0].get("target") == "/var/www/html"
    and len(db_mounts) == 1 and db_mounts[0].get("type") == "volume"
    and db_mounts[0].get("source") == "db_data" and db_mounts[0].get("target") == "/var/lib/mysql"
    and len(worker_mounts) == 1 and worker_mounts[0].get("type") == "bind"
    and Path(worker_mounts[0].get("source", "")).resolve() == Path(sys.argv[1], "upload").resolve()
    and worker_mounts[0].get("target") == "/var/www/html" and not worker.get("ports")
    and not db.get("ports")
    and len(ports) == 1 and ports[0].get("host_ip") == "127.0.0.1"
    and ports[0].get("target") == 80
)
if not valid:
    sys.exit("Reset refused: unexpected local Compose model.")
print(project, volume["name"])
' "$root") || fail 'Could not validate the effective local development project.'
read -r project volume <<< "$target"
compose+=(--project-name "$project")

check_container() {
    local container="$1" labels
    labels=$(docker inspect --format '{{index .Config.Labels "com.docker.compose.project"}}|{{index .Config.Labels "com.docker.compose.project.working_dir"}}|{{index .Config.Labels "com.docker.compose.project.config_files"}}' "$container")
    [[ "$labels" == "$project|$root|$root/docker-compose.yml" ]] ||
        fail 'A container with the selected project/volume belongs to another directory or configuration.'
}

check_target() {
    local ids container names labels
    ids=$(docker ps -aq --filter "label=com.docker.compose.project=$project")
    for container in $ids; do
        check_container "$container"
    done
    names=$(docker volume ls --format '{{.Name}}')
    volume_exists=false
    if grep -Fxq -- "$volume" <<< "$names"; then
        volume_exists=true
        labels=$(docker volume inspect --format '{{index .Labels "com.docker.compose.project"}}|{{index .Labels "com.docker.compose.volume"}}' "$volume")
        [[ "$labels" == "$project|db_data" ]] || fail 'Database volume is not owned by this Compose project.'
        ids=$(docker ps -aq --filter "volume=$volume")
        for container in $ids; do
            check_container "$container"
        done
    fi
}

check_target
printf 'LOCAL DEVELOPMENT ONLY — ALL DATABASE DATA IN THIS VOLUME WILL BE LOST.\n'
printf 'Directory: %s\nCompose project: %s\nDatabase volume: %s\n' "$root" "$project" "$volume"
printf 'The two config.php files will be emptied, and install.lock removed. .env, source and storage/media files will be preserved.\n'
printf 'Back up any data you need first. Type RESET %s to continue: ' "$project"
if ! IFS= read -r answer || [[ "$answer" != "RESET $project" ]]; then
    printf '\nReset cancelled; no changes made.\n' >&2
    exit 1
fi

# Recheck after the confirmation; never prune or remove another project's volumes.
check_target
"${compose[@]}" down
if [[ "$volume_exists" == true ]]; then
    docker volume rm "$volume"
fi
: > upload/config.php
: > upload/admin/config.php
rm -f -- upload/install.lock

printf 'Reset complete. Start the local environment with: docker compose up -d --build\n'
printf 'Open the configured local HTTP address to perform a clean installation.\n'
