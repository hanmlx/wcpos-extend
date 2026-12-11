#!/usr/bin/env bash
#
# One-shot setup for the local stack: WordPress + WooCommerce + WCPOS Free + this add-on.
#
# Expects WCPOS Free cloned at ../../woocommerce-pos relative to dev/, which is where
# dev/docker-compose.yml mounts it from. Nothing in that checkout is ever written.
#
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"
FREE="$(cd ../.. && pwd)/woocommerce-pos"

if [[ ! -d "$FREE" ]]; then
  echo "error: WCPOS Free not found at $FREE" >&2
  echo "       git clone https://github.com/wcpos/woocommerce-pos.git \"$FREE\"" >&2
  exit 1
fi

compose() { docker compose -f docker-compose.yml "$@"; }
# wp-cli runs with a raised memory limit: the full plugin set does not fit in the image default.
wp() { compose exec -T cli php -d memory_limit=1024M /usr/local/bin/wp --allow-root "$@"; }

echo "==> starting the stack"
compose up -d

# The wordpress image writes wp-config.php on the first HTTP request, and wp-cli refuses to run
# without it. Hit the site and poll, rather than guessing at a sleep: on a cold volume the first
# request is what creates the file, and on a warm one it is already there.
echo "==> waiting for wp-config.php"
for _ in $(seq 1 90); do
  if compose exec -T cli test -f /var/www/html/wp-config.php 2>/dev/null; then
    break
  fi
  curl -s -o /dev/null "http://localhost:8899/" || true
  sleep 2
done
if ! compose exec -T cli test -f /var/www/html/wp-config.php 2>/dev/null; then
  echo "error: wp-config.php never appeared" >&2
  exit 1
fi

echo "==> installing WordPress"
if ! wp core is-installed 2>/dev/null; then
  wp core install \
    --url=http://localhost:8899 --title="WCPOS Dev" \
    --admin_user=admin --admin_password=admin \
    --admin_email=admin@example.org --skip-email
fi

echo "==> installing WooCommerce"
if ! wp plugin is-installed woocommerce 2>/dev/null; then
  wp plugin install woocommerce --version=11.2.2 --activate --force
fi
wp plugin is-active woocommerce || wp plugin activate woocommerce

# Free must be active before this add-on: it declares Free in Requires Plugins, and WordPress
# refuses the activation outright while the dependency is inactive. The plugin list is briefly
# unsettled right after a WooCommerce install, so retry instead of assuming one call lands.
echo "==> activating WCPOS Free"
for _ in 1 2 3; do
  wp plugin is-active woocommerce-pos && break
  wp plugin activate woocommerce-pos || true
  sleep 2
done
wp plugin is-active woocommerce-pos || {
  echo "error: could not activate woocommerce-pos" >&2
  wp plugin list
  exit 1
}

echo "==> activating this add-on"
for _ in 1 2 3; do
  wp plugin is-active wcpos-extend && break
  wp plugin activate wcpos-extend || true
  sleep 2
done
wp plugin is-active wcpos-extend || {
  echo "error: could not activate wcpos-extend" >&2
  wp plugin list
  exit 1
}

# Pretty permalinks, so /wp-json/ and /pos resolve without ?rest_route=. The wordpress image
# leaves the structure empty, which makes every REST URL a query string and 404s the POS page.
echo "==> setting permalinks"
wp rewrite structure '/%postname%/' --hard >/dev/null 2>&1 || true
wp rewrite flush --hard >/dev/null 2>&1 || true

# The POS 302s to https://localhost:8899 when force_ssl is on, which no local browser can serve.
echo "==> turning off force_ssl"
wp eval '
  $g = get_option( "woocommerce_pos_settings_general", array() );
  $g["force_ssl"] = false;
  update_option( "woocommerce_pos_settings_general", $g );
'

echo "==> seam health"
wp wcpos-extend seams

echo
echo "ready: http://localhost:8899/pos  (admin / admin)"
