#!/usr/bin/env bash
# Synthetic schemas only, inside the ephemeral Commerce CI Docker project.
set -euo pipefail
umask 077
[[ ${GITHUB_ACTIONS:-} == true && ${COMPOSE_PROJECT_NAME:-} == commerce_module_ci_* ]] || {
    echo 'CI-only database transfer fixture' >&2
    exit 1
}
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
# No app/production credentials leave the container. These are scoped fixture accounts.
docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot' <<'SQL'
CREATE DATABASE cm_source_fixture;
CREATE DATABASE cm_restore_fixture;
CREATE USER 'cm_fixture_source'@'localhost' IDENTIFIED BY 'fixture-only-source';
CREATE USER 'cm_fixture_target'@'localhost' IDENTIFIED BY 'fixture-only-target';
GRANT ALL ON cm_source_fixture.* TO 'cm_fixture_source'@'localhost';
GRANT ALL ON cm_restore_fixture.* TO 'cm_fixture_target'@'localhost';
USE cm_source_fixture;
CREATE TABLE cm_setting (store_id INT, `key` VARCHAR(64), value TEXT) ENGINE=InnoDB;
INSERT INTO cm_setting VALUES (0,'config_url','https://old.example.invalid/');
CREATE TABLE cm_product (product_id INT, model VARCHAR(64)) ENGINE=InnoDB;
INSERT INTO cm_product VALUES (17,'FIXTURE');
CREATE TABLE cm_order (order_id INT) ENGINE=InnoDB;
INSERT INTO cm_order VALUES (19);
CREATE TABLE cm_session (session_id INT) ENGINE=InnoDB;
INSERT INTO cm_session VALUES (1);
CREATE TABLE cm_user_authorize (token_id INT) ENGINE=InnoDB;
INSERT INTO cm_user_authorize VALUES (1);
CREATE TABLE cm_customer_token (token_id INT) ENGINE=InnoDB;
INSERT INTO cm_customer_token VALUES (1);
CREATE TABLE cm_store (store_id INT) ENGINE=InnoDB;
SQL
mkdir "$tmp/bin" "$tmp/media"
printf '[client]\nuser=cm_fixture_source\npassword=fixture-only-source\n' > "$tmp/source.cnf"
printf '[client]\nuser=cm_fixture_target\npassword=fixture-only-target\n' > "$tmp/target.cnf"
docker compose exec -T db mkdir -m 700 -p "$tmp"
docker compose cp "$tmp/source.cnf" "db:$tmp/source.cnf"
docker compose cp "$tmp/target.cnf" "db:$tmp/target.cnf"
for tool in mariadb mariadb-dump; do
    printf '#!/usr/bin/env bash\nexec docker compose exec -T db %s "$@"\n' "$tool" > "$tmp/bin/$tool"
    chmod 700 "$tmp/bin/$tool"
done
export PATH="$tmp/bin:$PATH"
python3 scripts/platform/database-transfer.py --client-options "$tmp/source.cnf" dump --database cm_source_fixture --output "$tmp/source.sql"
python3 scripts/dev/portable-backup.py create --database "$tmp/source.sql" --media "$tmp/media" --version 0.1.0-dev --db-prefix cm_ --output "$tmp/backup.zip"
python3 scripts/dev/portable-backup.py restore-stage "$tmp/backup.zip" --destination "$tmp/stage" --version 0.1.0-dev --db-prefix cm_
restore=(python3 scripts/platform/database-transfer.py --client-options "$tmp/target.cnf" restore --database cm_restore_fixture --stage "$tmp/stage" --version 0.1.0-dev --db-prefix cm_ --confirm-empty-target cm_restore_fixture --new-url https://new.example.invalid/)
"${restore[@]}"
if "${restore[@]}"; then
    echo 'Non-empty restore incorrectly accepted' >&2
    exit 1
fi
query() { mariadb --defaults-file="$tmp/target.cnf" --batch --skip-column-names cm_restore_fixture --execute="$1"; }
[[ $(query 'SELECT model FROM cm_product WHERE product_id=17') == FIXTURE ]]
[[ $(query 'SELECT COUNT(*) FROM cm_order WHERE order_id=19') == 1 ]]
[[ $(query 'SELECT COUNT(*) FROM cm_session') == 0 ]]
[[ $(query 'SELECT COUNT(*) FROM cm_user_authorize') == 0 ]]
[[ $(query 'SELECT COUNT(*) FROM cm_customer_token') == 0 ]]
[[ $(query "SELECT value FROM cm_setting WHERE \`key\`='config_url'") == https://new.example.invalid/ ]]
echo 'MariaDB isolated restoration, data, rebind and token invalidation passed.'
