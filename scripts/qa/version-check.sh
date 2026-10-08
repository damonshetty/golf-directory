#!/usr/bin/env bash
# 0.3.3: theme version must agree in the repo and the deployed copy (style.css Version, functions.php DIRS_VER) and in what
# WordPress reports for the active theme. (Asset ?ver= is the file time, for cache busting, not the version.)
#   bash scripts/qa/version-check.sh ["wp-cli command"] [deployed theme dir]
set -u
cd "$(dirname "$0")/../.."
WP="${1:-sudo -u www-data wp --path=/var/www/golf}"
DEP="${2:-/var/www/golf/wp-content/themes/dir-starter-child}"
T=theme/dir-starter-child
v() { sed -n 's/^Version: *//p' "$1/style.css" | head -1; }
d() { sed -n "s/^define( 'DIRS_VER', '\([^']*\)' );/\1/p" "$1/functions.php" | head -1; }
RS=$(v $T); RD=$(d $T); DS=$(v "$DEP"); DD=$(d "$DEP")
SV=$($WP theme get dir-starter-child --field=version 2>/dev/null)
echo "repo style.css $RS, repo DIRS_VER $RD, deployed style.css $DS, deployed DIRS_VER $DD, WordPress $SV"
if [ "$RS" = "$RD" ] && [ "$RS" = "$DS" ] && [ "$RS" = "$DD" ] && [ "$RS" = "$SV" ]; then echo "PASS version $RS"; else echo "FAIL versions differ"; exit 1; fi
