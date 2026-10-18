#!/usr/bin/env bash
# Build (or rebuild) a local test site for a new directory: WordPress + GeoDirectory + Location Manager + BlockStrap
# + this repo's child theme, mu-plugins, custom fields, categories and starter pages. Local only; pushes nothing.
#
#   cp scripts/dirs.env.example scripts/dirs.env   # edit it first
#   bash scripts/setup/install-local-site.sh            # fresh install (refuses to overwrite an existing WP_PATH/DB)
#   bash scripts/setup/install-local-site.sh --force    # wipe WP_PATH and DB_NAME first (only ever this site's own)
#   bash scripts/setup/install-local-site.sh --theme-only   # just re-sync theme + mu-plugins and flush caches
#
# Needs: Apache 2.4 + PHP 8.x (mysqli, gd, curl, mbstring, xml, zip, intl), MariaDB, WP-CLI, rsync, sudo.
# INSTALL_PACKAGES=1 installs them with apt (Debian/Ubuntu).
# Never prints passwords. The DB password and admin password are generated when empty and saved (mode 600) to
# $BACKUP_DIR/secrets-$SITE_SLUG.txt, which is outside the repo and git-ignored.
. "$(dirname "$0")/../lib.sh"
FORCE=0; THEME_ONLY=0
for a in "$@"; do case "$a" in --force) FORCE=1;; --theme-only) THEME_ONLY=1;; *) echo "Unknown option $a" >&2; exit 2;; esac; done
THEME_SLUG=${THEME_SLUG:-dir-starter-child}
PORT=${PORT:-80}

sync_theme() {
  log "Theme + mu-plugins -> $WP_PATH"
  sudo mkdir -p "$WP_PATH/wp-content/themes/$THEME_SLUG" "$WP_PATH/wp-content/mu-plugins"
  sudo rsync -a --delete "$DIRS_REPO/theme/dir-starter-child/" "$WP_PATH/wp-content/themes/$THEME_SLUG/"
  sudo rsync -a "$DIRS_REPO/mu-plugins/" "$WP_PATH/wp-content/mu-plugins/"
  sudo chown -R www-data:www-data "$WP_PATH/wp-content/themes/$THEME_SLUG" "$WP_PATH/wp-content/mu-plugins"
  # 0.3.28 branded error drop-ins (db-error.php, php-error.php, maintenance.php + shared dirs-error-page.php): no DB, no WP
  for f in "$DIRS_REPO"/wp-content-dropins/*.php; do
    [ -f "$f" ] || continue; php -l "$f" >/dev/null && sudo install -o www-data -g www-data -m 644 "$f" "$WP_PATH/wp-content/$(basename "$f")"
  done
  find "$DIRS_REPO/theme/dir-starter-child" -name '*.php' -print0 | xargs -0 -n1 php -l | grep -v '^No syntax' || true
}
flush() { wpt eval 'if ( function_exists( "dirs_flush_cache" ) ) { dirs_flush_cache(); } wp_cache_flush();' >/dev/null 2>&1 || true; }

if [ "$THEME_ONLY" = 1 ]; then sync_theme; flush; log "Done (theme only)."; exit 0; fi

# 1. packages
if [ "${INSTALL_PACKAGES:-0}" = 1 ]; then
  log "Installing packages (apt)"
  sudo apt-get update -qq
  sudo DEBIAN_FRONTEND=noninteractive apt-get install -y -qq apache2 libapache2-mod-php php php-cli php-mysql php-gd \
    php-curl php-mbstring php-xml php-zip php-intl mariadb-server unzip curl rsync >/tmp/dirs-apt.log 2>&1
  command -v wp >/dev/null || { sudo curl -sSL -o /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar; sudo chmod +x /usr/local/bin/wp; }
fi
for c in php wp mariadb rsync; do command -v $c >/dev/null || { echo "Missing $c (INSTALL_PACKAGES=1 to install)" >&2; exit 1; }; done
sudo sh -c 'command -v apache2ctl' >/dev/null || { echo "Missing Apache (apache2ctl) (INSTALL_PACKAGES=1 to install)" >&2; exit 1; }
sudo service mariadb start >/dev/null 2>&1 || true

# 2. safety: never touch another site's folder or database
case "$WP_PATH" in /var/www/html|/var/www/html/|/|/var/www|/workspace*) echo "Refusing WP_PATH=$WP_PATH (pick a folder of its own, e.g. /var/www/$SITE_SLUG)" >&2; exit 1;; esac
DB_EXISTS=$(sudo mariadb -N -B -e "SHOW DATABASES LIKE '$DB_NAME'" | wc -l)
if [ -e "$WP_PATH" ] || [ "$DB_EXISTS" != 0 ]; then
  [ "$FORCE" = 1 ] || { echo "$WP_PATH or database $DB_NAME already exists. Re-run with --force to wipe THIS site and rebuild it." >&2; exit 1; }
  log "--force: removing $WP_PATH and database $DB_NAME"
  sudo rm -rf "$WP_PATH"; sudo mariadb -e "DROP DATABASE IF EXISTS \`$DB_NAME\`"
fi

# 3. secrets (generated, never printed)
mkdir -p "$BACKUP_DIR"; chmod 700 "$BACKUP_DIR"
SECRETS="$BACKUP_DIR/secrets-$SITE_SLUG.txt"
gen() { openssl rand -base64 24 | tr -dc 'A-Za-z0-9' | head -c 24; }
[ -n "${DB_PASS:-}" ] || DB_PASS=$(gen)
[ -n "${ADMIN_PASS:-}" ] || ADMIN_PASS=$(gen)
( umask 077; printf 'DB_NAME=%s\nDB_USER=%s\nDB_PASS=%s\nADMIN_USER=%s\nADMIN_PASS=%s\n' "$DB_NAME" "$DB_USER" "$DB_PASS" "$ADMIN_USER" "$ADMIN_PASS" > "$SECRETS" )
log "Passwords saved to $SECRETS (mode 600; not printed)"

# 4. database + user
sudo mariadb -e "CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
 CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS'; ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
 GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost'; FLUSH PRIVILEGES;"

# 5. files
sudo mkdir -p "$WP_PATH"; sudo chown www-data:www-data "$WP_PATH"
if [ -n "${WP_SOURCE_DIR:-}" ]; then
  log "Copying WordPress core + plugins from $WP_SOURCE_DIR (read-only)"
  # core files only: wp-admin, wp-includes and the root *.php files (no wp-config, no site icons, no uploads)
  sudo rsync -a --exclude='/wp-config.php' --include='/wp-admin/***' --include='/wp-includes/***' --include='/*.php' \
    --include='/license.txt' --include='/readme.html' --exclude='*' "$WP_SOURCE_DIR/" "$WP_PATH/"
  sudo mkdir -p "$WP_PATH/wp-content/plugins" "$WP_PATH/wp-content/themes" "$WP_PATH/wp-content/uploads"
  for p in geodirectory blockstrap-page-builder-blocks geodir_location_manager; do
    [ -d "$WP_SOURCE_DIR/wp-content/plugins/$p" ] && sudo rsync -a "$WP_SOURCE_DIR/wp-content/plugins/$p" "$WP_PATH/wp-content/plugins/"
  done
  sudo rsync -a "$WP_SOURCE_DIR/wp-content/themes/blockstrap" "$WP_PATH/wp-content/themes/"
  sudo chown -R www-data:www-data "$WP_PATH"
else
  log "Downloading WordPress"
  wpt core download --locale=en_GB >/dev/null
fi
wpt config create --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PASS" --dbhost=localhost --skip-check --quiet \
  --extra-php <<'PHP'
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
define( 'DISALLOW_FILE_EDIT', true );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
PHP
sudo chmod 640 "$WP_PATH/wp-config.php"
wpt core install --url="$SITE_URL" --title="$SITE_TITLE" --admin_user="$ADMIN_USER" --admin_password="$ADMIN_PASS" \
  --admin_email="$ADMIN_EMAIL" --skip-email --quiet
unset DB_PASS ADMIN_PASS

# 6. plugins + theme
if [ -z "${WP_SOURCE_DIR:-}" ]; then
  wpt plugin install geodirectory blockstrap-page-builder-blocks --quiet
  wpt theme install blockstrap --quiet
fi
wpt plugin activate geodirectory blockstrap-page-builder-blocks --quiet
if [ ! -d "$WP_PATH/wp-content/plugins/geodir_location_manager" ]; then
  if [ -n "${LM_ZIP:-}" ] && [ -f "$LM_ZIP" ]; then wpt plugin install "$LM_ZIP" --quiet
  else log "WARNING: no Location Manager (set LM_ZIP). Location pages (/location/...) will not work without it."; fi
fi
[ -d "$WP_PATH/wp-content/plugins/geodir_location_manager" ] && wpt plugin activate geodir_location_manager --quiet
sync_theme
wpt theme activate "$THEME_SLUG" --quiet

# 7. settings: hidden from search engines until the owner says so, pretty permalinks, UK, OSM maps
wpt option update blog_public 0 --quiet
wpt option update timezone_string Europe/London --quiet
wpt option update date_format 'j F Y' --quiet
wpt rewrite structure '/%postname%/' --quiet
wpt eval '
foreach ( array( "maps_api" => "osm", "split_uk" => 1, "location_country" => "United Kingdom", "default_location_timezone_string" => "Europe/London",
  "location_sitemaps_locations" => array( "country", "region", "city" ), "lm_default_country" => "multi",
  "lm_default_region" => "multi", "lm_default_city" => "multi", "lm_url_filter_archives_on_single" => "city" ) as $k => $v ) {
	geodir_update_option( $k, $v );
}
echo "GD settings OK\n";'
# default location (GeoDirectory ships with Philadelphia, US): DEFAULT_CITY/REGION/COUNTRY/LAT/LON in dirs.env
wpt eval-file - "${DEFAULT_CITY:-Derby}" "${DEFAULT_REGION:-Derbyshire}" "${DEFAULT_COUNTRY:-England}" "${DEFAULT_LAT:-52.9225}" "${DEFAULT_LON:--1.4746}" <<'PHP'
<?php
global $wpdb;
list( $city, $region, $country, $lat, $lon ) = $args;
foreach ( array( 'city' => $city, 'region' => $region, 'country' => $country, 'latitude' => $lat, 'longitude' => $lon ) as $k => $v ) {
	geodir_update_option( 'default_location_' . $k, $v );
}
$t = $wpdb->prefix . 'geodir_post_locations';
if ( $wpdb->get_var( "SHOW TABLES LIKE '$t'" ) === $t ) {
	$wpdb->update( $t, array( 'country' => $country, 'region' => $region, 'city' => $city, 'country_slug' => sanitize_title( $country ),
		'region_slug' => sanitize_title( $region ), 'city_slug' => sanitize_title( $city ), 'latitude' => $lat, 'longitude' => $lon ), array( 'is_default' => 1 ) );
}
echo "Default location: $city, $region, $country\n";
PHP

# 8. fields, categories, pages
wpt eval-file "$DIRS_REPO/scripts/setup/make-fields.php" "$DIRS_REPO/${FIELDS_JSON:-setup/fields-golf.json}"
# 0.3.1: rename venue-kind categories still on an old slug first (so make-categories does not add duplicates)
wpt eval-file "$DIRS_REPO/scripts/setup/kind-terms.php"
wpt eval-file "$DIRS_REPO/scripts/setup/make-categories.php" "$DIRS_REPO/${CATEGORIES_CSV:-setup/categories-golf.csv}"
wpt eval-file "$DIRS_REPO/scripts/setup/make-pages.php" "$DIRS_REPO/setup/content" fresh
# 0.3.0: reviews, ratings and comments off while undecided (Damon, 8 Oct 2026)
wpt eval-file "$DIRS_REPO/scripts/setup/reviews-off.php"
# 0.3.1: no WordPress sample post / comment / page (Damon, 8 Oct 2026)
wpt eval-file "$DIRS_REPO/scripts/setup/remove-sample-content.php"
# WP-CLI can't detect mod_rewrite, so write the standard WordPress .htaccess ourselves
printf '# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule .* - [E=HTTP_AUTHORIZATION:%%{HTTP:Authorization}]\nRewriteBase /\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %%{REQUEST_FILENAME} !-f\nRewriteCond %%{REQUEST_FILENAME} !-d\nRewriteRule . /index.php [L]\n</IfModule>\n# END WordPress\n' \
  | sudo -u www-data tee "$WP_PATH/.htaccess" >/dev/null
wpt rewrite flush --quiet || true

# 9. Apache: own port + vhost (port 80 uses the default site's config; only add a vhost for other ports)
if [ "$PORT" != 80 ]; then
  CONF=/etc/apache2/sites-available/dirs-$SITE_SLUG.conf
  log "Apache vhost on port $PORT ($CONF)"
  printf 'Listen %s\n<VirtualHost *:%s>\n\tDocumentRoot %s\n\t<Directory %s>\n\t\tAllowOverride All\n\t\tRequire all granted\n\t</Directory>\n\tErrorLog ${APACHE_LOG_DIR}/dirs-%s-error.log\n\tCustomLog ${APACHE_LOG_DIR}/dirs-%s-access.log combined\n</VirtualHost>\n' \
    "$PORT" "$PORT" "$WP_PATH" "$WP_PATH" "$SITE_SLUG" "$SITE_SLUG" | sudo tee "$CONF" >/dev/null
  sudo a2enmod rewrite >/dev/null; sudo a2ensite "dirs-$SITE_SLUG" >/dev/null
  sudo apache2ctl configtest 2>&1 | grep -v 'Syntax OK' || true
  sudo service apache2 reload >/dev/null 2>&1 || sudo service apache2 restart
fi
sudo mkdir -p /var/www/dirs-mail && sudo chown www-data:www-data /var/www/dirs-mail
flush

# 10. quick check
log "Checks"
wpt core version
for u in / /places/ /location/ ; do printf '%-12s %s\n' "$u" "$(curl -s -o /dev/null -w '%{http_code} %{time_total}s' "$SITE_URL$u")"; done
log "Done. Admin: $SITE_URL/wp-admin/ (user $ADMIN_USER; password in $SECRETS). The site is noindex (Settings > Reading)."
