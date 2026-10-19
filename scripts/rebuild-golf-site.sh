#!/usr/bin/env bash
# Rebuild the local golf test site from this repo + the newest DB export (after a box wipe, or to undo a bad change).
#   bash scripts/rebuild-golf-site.sh --yes                     # newest $BACKUP_DIR/$DB_NAME-*.sql.gz
#   bash scripts/rebuild-golf-site.sh /path/to/dump.sql.gz --yes
#   bash scripts/rebuild-golf-site.sh [dump] --dry-run           # show the dump, core/plugin sources and checks; changes nothing
# Sources are golf-only (19 Oct 2026): WordPress core from wordpress.org (WP_VERSION) + the golf plugin bundle
# ($BACKUP_DIR/golf-plugins-*.tar.gz). Never the carp site's files.
# Steps: install-local-site.sh (--force only if this site's own folder/DB exist) -> restore.sh <dump> -> newest
# uploads tarball if there is one -> admin password synced to the new secrets file -> theme sync -> reviews/comments off.
# Only ever touches THIS site (scripts/dirs.env). Refuses port 80, /var/www/html and the fishing_dir database.
set -euo pipefail
REPO="$(cd "$(dirname "$0")/.." && pwd)"; cd "$REPO"
[ -f scripts/dirs.env ] || cp scripts/dirs.golf.env scripts/dirs.env
set -a; . scripts/dirs.env; set +a
case "$PORT|$WP_PATH|$DB_NAME" in 80\|*|*\|/var/www/html*|*\|fishing_dir) echo "Refusing: these settings point at the carp site." >&2; exit 1;; esac
YES=0; DRY=0; DUMP=""
for a in "$@"; do case "$a" in --yes) YES=1;; --dry-run) DRY=1;; *) DUMP="$a";; esac; done
for v in WP_SOURCE_DIR LM_ZIP PLUGIN_BUNDLE; do
  case "${!v:-}" in /var/www/html*|/workspace/launch*|/workspace/repo-staging*) echo "Refusing $v=${!v} (carp path). Fix scripts/dirs.env from scripts/dirs.golf.env." >&2; exit 1;; esac
done
[ -n "$DUMP" ] || DUMP=$(ls -1t "$BACKUP_DIR/$DB_NAME"-*.sql.gz 2>/dev/null | head -1 || true)
[ -n "$DUMP" ] && [ -f "$DUMP" ] || { echo "No DB export found in $BACKUP_DIR" >&2; exit 1; }
if [ "$DRY" = 1 ]; then
  echo "Dry run: would rebuild $SITE_URL ($WP_PATH, database $DB_NAME) from $DUMP"
  gunzip -c "$DUMP" | tail -c 300 | grep -q "Dump completed" && echo "  dump ends with 'Dump completed' (not partial)" || echo "  WARNING: dump has no 'Dump completed' line"
  echo "  uploads tar: $(ls -1t "$BACKUP_DIR/$SITE_SLUG"-files-*.tar.gz 2>/dev/null | head -1 || echo none)"
  bash scripts/setup/install-local-site.sh --dry-run; exit 0
fi
[ "$YES" = 1 ] || { echo "This rebuilds $SITE_URL ($WP_PATH, database $DB_NAME) from $DUMP. Re-run with --yes." >&2; exit 1; }
SAFE="$BACKUP_DIR/rebuild-source-$(date +%Y%m%d-%H%M%S).sql.gz"; cp -p "$DUMP" "$SAFE"   # rotation can never remove it
F=""
if sudo test -e "$WP_PATH" || [ "$(sudo mariadb -N -B -e "SHOW DATABASES LIKE '$DB_NAME'" | wc -l)" != 0 ]; then F=--force; fi
bash scripts/setup/install-local-site.sh $F
bash scripts/db/restore.sh "$SAFE" --yes
TAR=$(ls -1t "$BACKUP_DIR/$SITE_SLUG"-files-*.tar.gz 2>/dev/null | head -1 || true)
if [ -n "$TAR" ]; then sudo tar -C "$WP_PATH/wp-content" -xzf "$TAR" uploads 2>/dev/null || true; sudo chown -R www-data:www-data "$WP_PATH/wp-content/uploads"; echo "Uploads restored from $TAR"; fi
grep '^ADMIN_PASS=' "$BACKUP_DIR/secrets-$SITE_SLUG.txt" | cut -d= -f2- | \
  timeout 120 sudo -u www-data HOME=/tmp AU="$ADMIN_USER" wp --path="$WP_PATH" eval '$u = get_user_by( "login", getenv( "AU" ) ); if ( $u ) { wp_set_password( trim( fgets( STDIN ) ), $u->ID ); echo "Admin password matches the secrets file\n"; }'
bash scripts/setup/install-local-site.sh --theme-only
# 0.3.0: an older dump may still have reviews / comments on: switch them off again (undecided, Damon 8 Oct 2026)
timeout 120 sudo -u www-data HOME=/tmp wp --path="$WP_PATH" eval-file scripts/setup/reviews-off.php
# 0.3.1: kind category renames and no WordPress sample content, for dumps older than 0.3.1
timeout 120 sudo -u www-data HOME=/tmp wp --path="$WP_PATH" eval-file scripts/setup/kind-terms.php
timeout 120 sudo -u www-data HOME=/tmp wp --path="$WP_PATH" eval-file scripts/setup/remove-sample-content.php
timeout 120 sudo -u www-data HOME=/tmp wp --path="$WP_PATH" option get blog_public | grep -qx 0 && echo "Still hidden from search engines (blog_public 0)"
curl -s -o /dev/null -w "Home: %{http_code} %{time_total}s\n" "$SITE_URL/"
