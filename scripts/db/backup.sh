#!/usr/bin/env bash
# Database export + backup for the site in scripts/dirs.env.
#   bash scripts/db/backup.sh            # DB only:  $BACKUP_DIR/$DB_NAME-YYYYmmdd-HHMM.sql.gz
#   bash scripts/db/backup.sh --files    # + wp-content/uploads and the live theme copy as a .tar.gz
#   KEEP=20 bash scripts/db/backup.sh    # keep the newest 20 DB dumps (default 30), delete older ones of THIS DB only
# Dumps are mode 600, outside the repo (*.sql* is git-ignored anyway). Copy important ones off the box too: a box move
# can wipe /var/www and MariaDB (only /workspace and /home/box survive).
. "$(dirname "$0")/../lib.sh"
KEEP=${KEEP:-30}
mkdir -p "$BACKUP_DIR"; chmod 700 "$BACKUP_DIR"
TS=$(date +%Y%m%d-%H%M%S)   # seconds: two dumps in one minute must not overwrite each other
OUT="$BACKUP_DIR/$DB_NAME-$TS.sql.gz"
log "Dumping $DB_NAME -> $OUT"
( umask 077; sudo mariadb-dump --single-transaction --quick --default-character-set=utf8mb4 --routines "$DB_NAME" | gzip -6 > "$OUT" )
gzip -t "$OUT"
TABLES=$(zcat "$OUT" | grep -c '^CREATE TABLE' || true)
log "OK: $(du -h "$OUT" | cut -f1), $TABLES tables, sha256 $(sha256sum "$OUT" | cut -c1-16)…"
if [ "${1:-}" = --files ]; then
  F="$BACKUP_DIR/$SITE_SLUG-files-$TS.tar.gz"
  ( umask 077; sudo tar -C "$WP_PATH/wp-content" -czf "$F" uploads "themes/${THEME_SLUG:-dir-starter-child}" mu-plugins 2>/dev/null || true )
  log "Files: $F ($(du -h "$F" | cut -f1))"
fi
# rotate: newest $KEEP dumps of this DB
ls -1t "$BACKUP_DIR/$DB_NAME"-*.sql.gz 2>/dev/null | tail -n +$((KEEP+1)) | while read -r old; do rm -f -- "$old"; log "Rotated out $old"; done
