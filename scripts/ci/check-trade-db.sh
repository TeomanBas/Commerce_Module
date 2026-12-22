#!/usr/bin/env bash
set -euo pipefail
script=scripts/ci/check-trade-db.php
fixture=$(docker compose exec -T -e CM_TRADE_MODE=setup web php < "$script")
tmp=$(mktemp -d)
cleanup() {
    docker compose exec -T -e CM_TRADE_MODE=cleanup -e CM_TRADE_FIXTURE="$fixture" web php < "$script"
    rm -rf "$tmp"
}
trap cleanup EXIT
for i in 1 2; do
    docker compose exec -T -e CM_TRADE_MODE=consume -e CM_TRADE_ORDER="$i" -e CM_TRADE_FIXTURE="$fixture" web php < "$script" > "$tmp/$i" &
    pids[$i]=$!
done
wait "${pids[1]}"
wait "${pids[2]}"
test "$(cat "$tmp/1" "$tmp/2" | sort)" = "$(printf 'consumed\nrejected')"
docker compose exec -T -e CM_TRADE_MODE=verify -e CM_TRADE_FIXTURE="$fixture" web php < "$script"
