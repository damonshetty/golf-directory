# Deploy tooling (UK Golf Map)

- `INSTALL-IONOS.md` - first install on IONOS Web Hosting Plus without SSH (runner recommended; SFTP + phpMyAdmin fallback) and the TBC list.
- `wave1-launch92.csv` - `research/index-waves/wave1.csv` columns, cut to the 92 launch courses (36 rows from wave1, 56 from `all-scored.csv`, 6 Nov scores).
- `../scripts/deploy/slim-db.php` - turns a scratch copy (`*_slim` DB only) into the launch-92 database.
- `../scripts/deploy/build-package.sh` - dumps the slim DB and builds the package, runners, sums and token.
- `../scripts/deploy/ukgm-install.tpl.php`, `golf-theme-runner.tpl.php`, `ukgm-install-config.sample.php` - runner templates.

Rebuild (local only):

    /workspace/golf/stack/backup.sh pre-deploy-slim-92
    mariadb ... -e "CREATE DATABASE golf_dir_slim"; zcat <that backup> | mariadb ... golf_dir_slim
    # temp WP copy of /workspace/golf/stack/www whose wp-config points at golf_dir_slim (never at golf_dir), then:
    wp eval-file scripts/deploy/slim-db.php
    wp search-replace 'http://localhost:8083' 'https://__GOLF_SITE_HOST__' --all-tables --precise
    wp search-replace 'http://localhost:8081' 'https://__GOLF_SITE_HOST__' wp_posts --include-columns=guid
    scripts/deploy/build-package.sh golf_dir_slim

Packages, SQL dumps and `token.txt` live in `/workspace/golf/deploy/` (not in git). Never commit them.
