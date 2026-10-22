#!/usr/bin/env bash
# Restore a dump made by backup.sh into THIS site's database (scripts/dirs.env), replacing what is there.
#   bash scripts/db/restore.sh /path/to/db-YYYYmmdd-HHMM.sql.gz --yes
# Makes a safety dump of the current DB first. Never touches any other database.
. "$(dirname "$0")/../lib.sh"
IN=${1:?dump file}; [ "${2:-}" = --yes ] || { echo "This replaces database $DB_NAME. Re-run with --yes." >&2; exit 1; }
[ -f "$IN" ] || { echo "No file $IN" >&2; exit 1; }
# 0.3.25 (Carp lesson): refuse a partial dump (e.g. a few tables starting with DROP TABLE): it must hold the core tables
# and end with mysqldump's "Dump completed" line.
RD() { case "$IN" in *.gz) zcat "$IN" ;; *) cat "$IN" ;; esac; }
for t in options posts postmeta geodir_gd_place_detail; do
  RD | grep "CREATE TABLE \`[a-z0-9_]*_$t\`" >/dev/null || { echo "Refusing: $IN has no CREATE TABLE for *_$t (partial dump?)" >&2; exit 1; }
done
RD | tail -n 3 | grep -q "Dump completed" || { echo "Refusing: $IN does not end with 'Dump completed' (cut short?)" >&2; exit 1; }
bash "$(dirname "$0")/backup.sh" >/dev/null && log "Safety dump of the current $DB_NAME made in $BACKUP_DIR"
sudo mariadb -e "DROP DATABASE IF EXISTS \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
case "$IN" in *.gz) zcat "$IN" ;; *) cat "$IN" ;; esac | sudo mariadb --default-character-set=utf8mb4 "$DB_NAME"
sudo mariadb -e "GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost'; FLUSH PRIVILEGES;"
wpt eval 'if ( function_exists( "dirs_flush_cache" ) ) { dirs_flush_cache(); } wp_cache_flush(); echo "caches flushed\n";' || true
log "Restored $IN into $DB_NAME."
