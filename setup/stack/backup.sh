#!/bin/sh
# usage: ./backup.sh label  -> /workspace/golf/export/golf_dir-YYYYMMDD-HHMM-label.sql.gz
f=/workspace/golf/export/golf_dir-$(date +%Y%m%d-%H%M)-$1.sql.gz
/workspace/golf/stack/mariadb/bin/mariadb-dump --no-defaults -S /workspace/golf/stack/run/mysql.sock -uroot --single-transaction golf_dir | gzip > $f && echo $f
