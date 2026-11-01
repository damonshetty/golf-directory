#!/bin/sh
# Start the self-contained golf test stack (MariaDB 3307 + PHP 8083). Never touches 3306/8081/8092/80.
S=/workspace/golf/stack; cd $S
[ -S run/mysql.sock ] && ./mariadb/bin/mariadb-admin --no-defaults -S run/mysql.sock -uroot ping >/dev/null 2>&1 || \
  nohup ./mariadb/bin/mariadbd --no-defaults --basedir=$S/mariadb --datadir=$S/data --socket=$S/run/mysql.sock --port=3307 --bind-address=127.0.0.1 --skip-log-bin --innodb-buffer-pool-size=512M >> logs/mariadb.log 2>&1 &
sleep 3
pgrep -f "php.ini -S 127.0.0.1:8083" >/dev/null || PHP_CLI_SERVER_WORKERS=6 nohup ./php -c $S/php.ini -S 127.0.0.1:8083 -t $S/www $S/router.php >> logs/php.log 2>&1 &
