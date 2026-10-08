#!/usr/bin/env bash
# Remove a local test site made by install-local-site.sh: its folder, database, DB user and Apache vhost.
#   bash scripts/setup/remove-local-site.sh --yes
# Back it up first if you want to keep anything (scripts/db/backup.sh). Never touches any other site.
. "$(dirname "$0")/../lib.sh"
[ "${1:-}" = --yes ] || { echo "This deletes $WP_PATH, database $DB_NAME and user $DB_USER. Re-run with --yes." >&2; exit 1; }
case "$WP_PATH" in /var/www/html|/var/www/html/|/|/var/www|/workspace*) echo "Refusing WP_PATH=$WP_PATH" >&2; exit 1;; esac
CONF=dirs-$SITE_SLUG
if [ -f "/etc/apache2/sites-available/$CONF.conf" ]; then
  sudo a2dissite "$CONF" >/dev/null 2>&1 || true
  sudo rm -f "/etc/apache2/sites-available/$CONF.conf"
  sudo service apache2 reload >/dev/null 2>&1 || true
fi
sudo mariadb -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; DROP USER IF EXISTS '$DB_USER'@'localhost'; FLUSH PRIVILEGES;"
sudo rm -rf "$WP_PATH"
log "Removed $WP_PATH, database $DB_NAME, user $DB_USER and vhost $CONF."
