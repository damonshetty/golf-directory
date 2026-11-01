#!/bin/sh
S=/workspace/golf/stack; rm -rf $S/www/wp-content/themes/dir-starter-child && cp -a /workspace/golf/repo/theme/dir-starter-child $S/www/wp-content/themes/ && $S/wp cache flush >/dev/null && $S/wp transient delete --all >/dev/null && echo deployed $(grep -m1 Version: $S/www/wp-content/themes/dir-starter-child/style.css)
