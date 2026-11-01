# Golf test stack (self-contained, local only)

Rebuilt 1 Nov 2026 after the box lost /var/www, system PHP/MariaDB and WP-CLI. Everything lives here; nothing is a
system service and nothing listens on 3306, 80, 8081 or 8092 (the carp stack's MariaDB 3306 and PHP 8092 are separate).

- MariaDB 11.4.4 portable tarball: `mariadb/`, data `data/`, socket `run/mysql.sock`, port **3307** (127.0.0.1)
- PHP 8.3.14 static CLI build (static-php-cli): `./php`, ini `php.ini` (CA bundle, gzip, 512M)
- WordPress 7.1.4 core: `www/` (symlinked from /var/www/golf), `www/wp-config.php` (chmod 600; DB creds from
  /workspace/golf/export/secrets-golf.txt; DB_HOST 127.0.0.1:3307)
- Web: PHP built-in server on **127.0.0.1:8083**, docroot `www/`, `router.php` = pretty permalinks + gzip/cache for
  static files (stands in for Apache .htaccess)

## Start (after a box restart)
    /workspace/golf/stack/start.sh

## Stop
    pkill -f "php.ini -S 127.0.0.1:8083"
    /workspace/golf/stack/mariadb/bin/mariadb-admin --no-defaults -S /workspace/golf/stack/run/mysql.sock -uroot shutdown

## WP-CLI
    /workspace/golf/stack/wp <command>          # wrapper: static PHP + wp-cli.phar --path=www, mariadb/bin on PATH

## Backup
    /workspace/golf/stack/backup.sh <label>     # -> /workspace/golf/export/golf_dir-YYYYMMDD-HHMM-<label>.sql.gz

## Theme deploy from repo
    rm -rf www/wp-content/themes/dir-starter-child && cp -a /workspace/golf/repo/theme/dir-starter-child www/wp-content/themes/ && ./wp cache flush

## Restore source used on 1 Nov 2026
golf_dir-20261101-0242-pre-fees-b8.sql.gz + golf-files-20261019-055608.tar.gz + golf-plugins-20261019.tar.gz,
theme 0.3.51 from the repo, fees batch 8 re-applied (research/fees-1101/b8.json, log b8-reapply-1101.csv).

## Theme deploy shortcut
    /workspace/golf/stack/deploy-theme.sh       # copy repo theme into www, flush cache + transients
