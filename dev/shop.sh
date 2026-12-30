#!/usr/bin/env bash
# dev/shop.sh up VERSION | down | bin ARGS...: a Mage-OS shop with this module on the host network, for dev/e2e.mjs.
#
# VERSION is a Mage-OS version, for example 4.2.0 (Magento 2.4.9). The settings are environment variables:
# SHOP_DIR (work folder), SHOP_PORT (shop, the next ports are for MariaDB and OpenSearch), SDK_DIR (optional folder of
# turmite/sdk), SEARCH_DIR (optional folder of an unpacked OpenSearch, instead of its image), and TURMITE_URL,
# TURMITE_API_KEY and TURMITE_IPN_SECRET of a Turmite server in demo mode.
set -euo pipefail

module=$(cd "$(dirname "$0")/.." && pwd)
work=${SHOP_DIR:-/tmp/turmite-magento-shop} port=${SHOP_PORT:-18310} image=${SHOP_IMAGE:-turmite-magento-php:8.3}
name=turmite-magento-shop url=http://localhost:$port/
cache=${COMPOSER_CACHE:-$HOME/.cache/composer}

php() {
  docker run --rm --label fleet=1 --network host --user "$(id -u):$(id -g)" -v "$work:$work" -v "$module:$module:ro" ${SDK_DIR:+-v "$SDK_DIR:$SDK_DIR:ro"} \
    -v "$cache:/cache" -e COMPOSER_CACHE_DIR=/cache -e COMPOSER_HOME=/tmp/composer -e HOME=/tmp -w "$work/shop" "$image" "$@"
}
magento() { php php bin/magento "$@"; }

case ${1:-} in
up)
  version=${2:?Mage-OS version}
  mkdir -p "$work/shop" "$cache"
  # Magento 2.4.7 refuses a newer MariaDB.
  database=mariadb:11.4
  [[ $version != 1.* ]] || database=mariadb:10.6
  docker rm -fv $name-db $name-search $name-web >/dev/null 2>&1 || true
  docker run -d --label fleet=1 --name $name-db --network host -e MARIADB_ROOT_PASSWORD=shop -e MARIADB_DATABASE=shop $database \
    --port=$((port + 1)) --bind-address=127.0.0.1 --log-bin-trust-function-creators=1 >/dev/null
  docker run -d --label fleet=1 --name $name-search --network host -e DISABLE_SECURITY_PLUGIN=true \
    -e DISABLE_INSTALL_DEMO_CONFIG=true -e OPENSEARCH_JAVA_OPTS='-Xms512m -Xmx512m' \
    ${SEARCH_DIR:+--user "$(id -u):$(id -g)" -v "$SEARCH_DIR:/usr/share/opensearch" -w /usr/share/opensearch} \
    "$([ -n "${SEARCH_DIR:-}" ] && echo debian:13 || echo opensearchproject/opensearch:2)" ${SEARCH_DIR:+bin/}opensearch \
    -Ehttp.port=$((port + 2)) -Etransport.port=$((port + 3)) -Enetwork.host=127.0.0.1 -Ediscovery.type=single-node >/dev/null
  [ -f "$work/shop/composer.json" ] || php composer create-project --no-install --no-interaction --repository-url=https://repo.mage-os.org/ \
    mage-os/project-community-edition . "$version"
  php composer config --no-plugins allow-plugins true
  # An older Mage-OS version needs libraries with known advisories. This shop runs only on this host.
  php composer config audit.block-insecure false
  php composer config repositories.turmite "{\"type\":\"path\",\"url\":\"$module\",\"options\":{\"symlink\":false}}"
  [ -z "${SDK_DIR:-}" ] || php composer config repositories.sdk "{\"type\":\"path\",\"url\":\"$SDK_DIR\",\"options\":{\"symlink\":false,\"versions\":{\"turmite/sdk\":\"1.0.0\"}}}"
  php composer require --no-interaction --no-progress turmite/magento2-payment:1.0.0
  for _ in $(seq 60); do docker exec $name-db mariadb -h127.0.0.1 -P$((port + 1)) -uroot -pshop -e 'select 1' >/dev/null 2>&1 && break; sleep 1; done
  for _ in $(seq 90); do curl -fs "http://127.0.0.1:$((port + 2))" >/dev/null && break; sleep 1; done
  magento setup:install --base-url="$url" --backend-frontname=admin --db-host="127.0.0.1:$((port + 1))" --db-name=shop --db-user=root --db-password=shop \
    --admin-firstname=Test --admin-lastname=Admin --admin-email=admin@example.com --admin-user=admin --admin-password=turmite-shop-1 \
    --search-engine=opensearch --opensearch-host=127.0.0.1 --opensearch-port=$((port + 2)) --cleanup-database --no-interaction | tail -3
  magento module:disable --force Magento_TwoFactorAuth | tail -1
  magento config:set payment/turmite/api_url "$TURMITE_URL"
  magento config:set payment/turmite/api_key "$TURMITE_API_KEY"
  magento config:set payment/turmite/ipn_secret "$TURMITE_IPN_SECRET"
  magento config:set payment/turmite/active 1
  magento config:set carriers/flatrate/active 1
  magento setup:upgrade --no-interaction | tail -1
  magento deploy:mode:set developer
  magento cache:flush | tail -1
  docker run -d --label fleet=1 --name $name-web --network host --user "$(id -u):$(id -g)" -v "$work:$work" -w "$work/shop" \
    -e PHP_CLI_SERVER_WORKERS=12 "$image" php -S "127.0.0.1:$port" -t pub phpserver/router.php >/dev/null
  sleep 2
  token=$(curl -fsS "${url}rest/V1/integration/admin/token" -H 'content-type: application/json' -d '{"username":"admin","password":"turmite-shop-1"}' | tr -d '"')
  curl -fsS -o /dev/null "${url}rest/V1/products" -H "authorization: Bearer $token" -H 'content-type: application/json' -d '{"product":{"sku":"notebook","name":"Notebook",
    "price":24.95,"status":1,"visibility":4,"type_id":"simple","attribute_set_id":4,"weight":1,"extension_attributes":{"website_ids":[1],"stock_item":{"qty":1000,"is_in_stock":true}}}}'
  magento indexer:reindex cataloginventory_stock inventory catalog_product_price
  echo "$url is up"
  ;;
bin) shift; magento "$@" ;;
php) shift; php "$@" ;;
down) docker rm -fv $name-web $name-db $name-search >/dev/null 2>&1 || true ;;
*) sed -n '2,8p' "$0"; exit 2 ;;
esac
