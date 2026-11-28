#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
tag="${1:?Pass an official PrestaShop image tag}"
port="${2:-18096}"
project="muchat-compat-$(date +%s)-$$"
db="$project-db"
shop="$project-shop"
tempdir="$(mktemp -d)"
cleanup() {
  docker rm -fv "$shop" "$db" >/dev/null 2>&1 || true
  docker network rm "$project" >/dev/null 2>&1 || true
  rm -r "$tempdir"
}
trap cleanup EXIT
docker network create "$project" >/dev/null
password="$(openssl rand -hex 16)"
docker run -d --name "$db" --network "$project" -e MARIADB_DATABASE=prestashop -e MARIADB_USER=prestashop -e MARIADB_PASSWORD="$password" -e MARIADB_ROOT_PASSWORD="$password" mariadb:11.4 >/dev/null
auto=1
if [[ "$tag" == 9.* ]]; then auto=0; fi
docker run -d --name "$shop" --network "$project" -p "127.0.0.1:$port:80" -e DB_SERVER="$db" -e DB_NAME=prestashop -e DB_USER=prestashop -e DB_PASSWD="$password" -e PS_INSTALL_AUTO="$auto" -e PS_FOLDER_ADMIN=admin-dev -e PS_DOMAIN="localhost:$port" -e ADMIN_MAIL=ci@example.test -e ADMIN_PASSWD="$password" "prestashop/prestashop:$tag" >/dev/null
if [[ "$auto" == 0 ]]; then
  # On 9.2 the native installer already removes install/. Run it once outside the image auto-install wrapper.
  for _ in $(seq 1 90); do
    if curl --fail --silent --max-time 2 "http://127.0.0.1:$port/install/" >/dev/null && docker exec "$shop" test -f /var/www/html/admin-dev/index.php && docker exec "$db" healthcheck.sh --connect --innodb_initialized; then break; fi
    sleep 2
  done
  docker exec -u www-data "$shop" sh -ec 'php -d memory_limit=-1 install/index_cli.php --domain="$PS_DOMAIN" --db_server="$DB_SERVER" --db_name="$DB_NAME" --db_user="$DB_USER" --db_password="$DB_PASSWD" --email="$ADMIN_MAIL" --password="$ADMIN_PASSWD" --language=en --country=us --newsletter=0 --send_email=0'
fi
ready=false
for _ in $(seq 1 180); do
  if [[ "$(docker inspect -f '{{.State.Running}}' "$shop")" != true ]]; then break; fi
  if curl --fail --max-time 2 -s "http://127.0.0.1:$port/" >/dev/null; then ready=true; break; fi
  sleep 3
done
if [[ "$ready" != true ]]; then docker logs "$shop" 2>&1 | tail -18 | sed "s/$password/[redacted]/g" >&2; echo "Disposable shop failed to start" >&2; exit 1; fi
python3 scripts/build-module.py --output "$tempdir"
docker cp "$tempdir"/muchat-prestashop-*.zip "$shop:/tmp/muchat.zip"
docker exec "$shop" sh -ec 'cd /var/www/html; unzip -oq /tmp/muchat.zip -d modules; chown -R www-data:www-data modules/muchat var/cache var/logs'
cli() { docker exec -u www-data "$shop" php bin/console prestashop:module "$@" --env=prod --no-interaction; }
cli install muchat
docker exec -i -u www-data "$shop" php < tests/widget-visibility.php
docker exec -i -u www-data "$shop" php < tests/shipments.php
docker exec -i -u www-data "$shop" php < tests/cms-pages.php
docker exec -i -u www-data "$shop" php < tests/order-notes.php
docker cp tests/fixtures/muchatqaprovider "$shop:/var/www/html/modules/"
cli install muchatqaprovider
docker exec -i -u www-data "$shop" php < tests/customer-provider.php
cli uninstall muchatqaprovider
python3 tests/widget-storefront.py "$shop" "$port"
python3 - "$shop" "$port" <<'PY'
import runpy,sys
runpy.run_path("tests/module-smoke.py")["exercise"](sys.argv[1],int(sys.argv[2]))
PY
docker exec -u www-data "$shop" php -r 'require "config/config.inc.php"; require_once "modules/muchat/muchat.php"; MuchatStore::mark(1,10101); Db::getInstance()->update("module",["version"=>"0.9.9"],"name=\"muchat\"");'
cli upgrade muchat
docker exec -u www-data "$shop" php -r 'require "config/config.inc.php"; exit((int) Db::getInstance()->getValue("SELECT revision FROM "._DB_PREFIX_."muchat_queue WHERE id_product=10101")===1 ? 0 : 1);'
docker exec -i -u www-data "$shop" php < tests/attribute-hook.php
cli uninstall muchat
cli install muchat
python3 tests/multishop-local.py "$shop" "$port"
docker exec "$shop" php -v | head -n1
