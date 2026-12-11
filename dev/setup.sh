#!/usr/bin/env bash
#
# One-shot setup for the local stack: WordPress + WooCommerce + WCPOS Free + this add-on.
#
# Expects WCPOS Free cloned at ../woocommerce-pos relative to the plugin root, which is
# where dev/docker-compose.yml mounts it from. Nothing in that checkout is ever written.
#
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"
ROOT="$(cd .. && pwd)"
FREE="$(cd ../.. && pwd)/woocommerce-pos"

if [[ ! -d "$FREE" ]]; then
  echo "error: WCPOS Free not found at $FREE" >&2
  echo "       git clone https://github.com/wcpos/woocommerce-pos.git \"$FREE\"" >&2
  exit 1
fi

echo "==> starting the stack"
docker compose up -d

echo "==> installing WordPress (no-op when already installed)"
docker compose exec -T cli wp core is-installed 2>/dev/null \
  || docker compose exec -T cli wp core install \
       --url=http://localhost:8899 --title="WCPOS Dev" \
       --admin_user=admin --admin_password=admin \
       --admin_email=admin@example.org --skip-email

echo "==> installing WooCommerce"
docker compose exec -T cli wp plugin is-installed woocommerce 2>/dev/null \
  || docker compose exec -T cli wp plugin install woocommerce --version=11.2.2 --activate --force

echo "==> activating WCPOS Free, then this add-on (Free must load first)"
docker compose exec -T cli wp plugin activate woocommerce-pos
docker compose exec -T cli wp plugin activate wcpos-extend

echo "==> turning off force_ssl (the POS 302s to https otherwise)"
docker compose exec -T cli php -d memory_limit=1024M /usr/local/bin/wp eval '
  $g = get_option( "woocommerce_pos_settings_general", array() );
  $g["force_ssl"] = false;
  update_option( "woocommerce_pos_settings_general", $g );
' --allow-root

echo "==> seam health"
docker compose exec -T cli php -d memory_limit=1024M /usr/local/bin/wp wcpos-extend seams --allow-root

echo
echo "ready: http://localhost:8899/pos  (admin / admin)"
