#!/bin/bash
# Build the UK Golf Map first-deploy package (local only; uploads nothing).
#   scripts/deploy/build-package.sh <slim-db-name> [out-root]
# Inputs: a slim scratch DB already made with slim-db.php + placeholder search-replace, the local test site files
# (WordPress core + plugins), this repo's theme / mu-plugins / drop-ins, research/index-waves/wave1-launch92.csv.
# Token: $OUT_ROOT/token.txt (mode 600, never in git). Re-used if younger than 7 days, else regenerated.
set -euo pipefail
DB=${1:?slim db name}
OUT_ROOT=${2:-/workspace/golf/deploy}
REPO=$(cd "$(dirname "$0")/../.." && pwd)
WWW=/workspace/golf/stack/www
MDB=/workspace/golf/stack/mariadb/bin
SOCK=/workspace/golf/stack/run/mysql.sock
PHP="/workspace/golf/stack/php -c /workspace/golf/stack/php.ini"
TTL_DAYS=7
case "$DB" in *_slim) ;; *) echo "refusing: db must end in _slim" >&2; exit 1;; esac

TV=$(sed -n 's/^Version:[[:space:]]*//p' "$REPO/theme/dir-starter-child/style.css" | head -1)
SV=$(sed -n 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*//p' "$REPO/mu-plugins/ukgm-stats.php" | head -1)
DAY=$(date +%Y%m%d)
TAG="ukgm-${TV}-stats${SV}-launch92-${DAY}"
OUT="$OUT_ROOT/$TAG"
STAGE=$(mktemp -d /workspace/golf/tmp-pkg-stage.XXXX)
trap 'rm -rf "$STAGE"' EXIT
# zip helper (no zip binary needed): pyzip OUT.zip BASE-DIR ENTRY... (entries relative to BASE-DIR, fixed timestamps)
pyzip() {
  python3 - "$@" <<'PY'
import os, sys, zipfile
out, base, items = sys.argv[1], sys.argv[2], sys.argv[3:]
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
    for it in items:
        root = os.path.join(base, it)
        paths = [root] if os.path.isfile(root) else []
        for d, dirs, files in os.walk(root):
            dirs.sort()
            for f in sorted(files):
                paths.append(os.path.join(d, f))
        for p in paths:
            arc = os.path.relpath(p, base)
            zi = zipfile.ZipInfo(arc, (2026, 11, 25, 0, 0, 0))
            zi.compress_type = zipfile.ZIP_DEFLATED
            zi.external_attr = (0o644 & 0xFFFF) << 16
            with open(p, 'rb') as fh:
                z.writestr(zi, fh.read())
PY
}
mkdir -p "$OUT"
echo "tag $TAG -> $OUT"

# ---- token (kept out of git; 7-day window)
TOK="$OUT_ROOT/token.txt"
if [ ! -s "$TOK" ] || [ $(( $(date +%s) - $(stat -c %Y "$TOK") )) -gt $(( TTL_DAYS * 86400 )) ]; then
  umask 077; python3 -c 'import secrets;print(secrets.token_urlsafe(32))' > "$TOK"; chmod 600 "$TOK"; echo "fresh token written"
else
  echo "token reused (younger than $TTL_DAYS days)"
fi
TOKEN_SHA=$(tr -d '\n' < "$TOK" | sha256sum | cut -d' ' -f1)
PACKED=$(stat -c %Y "$TOK")

# ---- slim SQL (MySQL 8 / MariaDB friendly: drop MariaDB sandbox line, no definers)
SQL="golf_dir-ukgm-launch92-placeholder-${DAY}.sql.gz"
"$MDB/mariadb-dump" --no-defaults -S "$SOCK" -uroot --single-transaction --skip-dump-date --skip-triggers --no-tablespaces "$DB" \
  | sed '1{/^\/\*M!999999/d}' | gzip -9 -n > "$OUT/$SQL"

# ---- theme (launch overlay: maps hidden until a Stadia licence / domain auth exists; gate stays off)
mkdir -p "$STAGE/theme"
cp -a "$REPO/theme/dir-starter-child" "$STAGE/theme/"
CFG="$STAGE/theme/dir-starter-child/directory-config.php"
sed -i "s/'mode'       => 'osm-test',/'mode'       => 'hidden',     \/\/ deploy overlay ($TAG): hidden on live until Damon has a tile licence/" "$CFG"
grep -q "'mode'       => 'hidden'" "$CFG"
grep -A1 "'index_gate' => array" "$CFG" | grep -q "'enabled'   => false"
rm -f "$STAGE/theme/dir-starter-child/inc/data/ni-postcode-centroids.php"
THEME_ZIP="dir-starter-child-${TV}.zip"
pyzip "$OUT/$THEME_ZIP" "$STAGE/theme" dir-starter-child

# ---- mu-plugins (no local-only ones)
MU_ZIP="ukgm-mu-plugins-${DAY}.zip"
mkdir -p "$STAGE/mu/mu-plugins"
cp "$REPO/mu-plugins/ukgm-stats.php" "$REPO/mu-plugins/dirs-osm-https.php" "$STAGE/mu/mu-plugins/"
pyzip "$OUT/$MU_ZIP" "$STAGE/mu" mu-plugins

# ---- full site files for the installer: WP core + plugins + themes + mu-plugins + drop-ins + .htaccess
S="$STAGE/site"
mkdir -p "$S"
tar -C "$WWW" --exclude=./wp-config.php --exclude=./wp-content -cf - . | tar -C "$S" -xf -
mkdir -p "$S/wp-content/themes" "$S/wp-content/mu-plugins" "$S/wp-content/uploads" "$S/wp-content/plugins"
cp "$WWW/wp-content/index.php" "$S/wp-content/"
cp -a "$WWW/wp-content/plugins/." "$S/wp-content/plugins/"
cp -a "$WWW/wp-content/themes/blockstrap" "$S/wp-content/themes/"
cp -a "$STAGE/theme/dir-starter-child" "$S/wp-content/themes/"
cp -a "$WWW/wp-content/uploads/." "$S/wp-content/uploads/"
cp "$STAGE/mu/mu-plugins/"*.php "$S/wp-content/mu-plugins/"
[ -f "$WWW/wp-content/mu-plugins/geodir-fast-ajax.php" ] && cp "$WWW/wp-content/mu-plugins/geodir-fast-ajax.php" "$S/wp-content/mu-plugins/"
cp "$REPO/wp-content-dropins/"*.php "$S/wp-content/"
rm -f "$S/readme.html" "$S/license.txt"
{
  echo "# UK Golf Map .htaccess ($TAG)"
  echo "# HTTPS + one host (no www). Remove the www block if the live host is www.ukgolfmap.co.uk or a test domain."
  echo "<IfModule mod_rewrite.c>"
  echo "RewriteEngine On"
  echo "RewriteCond %{HTTPS} !=on"
  echo "RewriteCond %{HTTP:X-Forwarded-Proto} !https"
  echo "RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]"
  echo "RewriteCond %{HTTP_HOST} ^www\.ukgolfmap\.co\.uk\$ [NC]"
  echo "RewriteRule ^ https://ukgolfmap.co.uk%{REQUEST_URI} [L,R=301]"
  echo "</IfModule>"
  echo "<FilesMatch \"^(wp-config\.php|\.ukgm-install-state\.php|ukgm-install-config.*\.php|SHA256SUMS\.txt|token\.txt|.*\.sql\.gz)\$\">"
  echo "  Require all denied"
  echo "</FilesMatch>"
  echo "Options -Indexes"
  sed '/^#/d' "$REPO/config/htaccess-browser-cache.txt"
  cat <<'WP'
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
WP
} > "$S/.htaccess"
SITE_ZIP="ukgm-site-files-${DAY}.zip"
pyzip "$OUT/$SITE_ZIP" "$S" $(cd "$S" && ls -A)

# ---- runners
pins="		'$SITE_ZIP' => '$(sha256sum "$OUT/$SITE_ZIP" | cut -d' ' -f1)',
		'$SQL' => '$(sha256sum "$OUT/$SQL" | cut -d' ' -f1)',"
render() { # template out
  python3 - "$1" "$2" <<PY
import sys
s=open(sys.argv[1]).read()
rep={'{{TAG}}':'$TAG','{{TOKEN_SHA}}':'$TOKEN_SHA','{{PACKED}}':'$PACKED','{{TTL_DAYS}}':'$TTL_DAYS','{{SITE_ZIP}}':'$SITE_ZIP',
'{{SQL_GZ}}':'$SQL','{{THEME_ZIP}}':'$THEME_ZIP','{{THEME_VERSION}}':'$TV','{{THEME_ZIP_SHA}}':'$(sha256sum "$OUT/$THEME_ZIP" | cut -d' ' -f1)'}
rep['{{PINS}}']='''$pins'''
for k,v in rep.items(): s=s.replace(k,v)
assert '{{' not in s, 'unrendered placeholder'
open(sys.argv[2],'w').write(s)
PY
  $PHP -l "$2" >/dev/null
}
render "$REPO/scripts/deploy/ukgm-install.tpl.php" "$OUT/ukgm-install.php"
render "$REPO/scripts/deploy/golf-theme-runner.tpl.php" "$OUT/golf-theme-runner.php"
cp "$REPO/scripts/deploy/ukgm-install-config.sample.php" "$OUT/"
cp /workspace/golf/research/index-waves/wave1-launch92.csv "$OUT/"
cp "$REPO/deploy/INSTALL-IONOS.md" "$OUT/INSTALL-IONOS.md"

# ---- info + sums
{
  echo "tag            $TAG"
  echo "built          $(date '+%Y-%m-%d %H:%M %Z')"
  echo "runner expires $(date -d "@$((PACKED + TTL_DAYS*86400))" '+%Y-%m-%d %H:%M %Z')"
  echo "theme          dir-starter-child $TV (deploy overlay: maps.mode hidden; index gate off)"
  echo "mu-plugin      ukgm-stats $SV, dirs-osm-https"
  echo "wordpress      $(sed -n "s/^\$wp_version = '\(.*\)';/\1/p" "$WWW/wp-includes/version.php")"
  echo "plugins        $(for p in "$WWW"/wp-content/plugins/*/; do n=$(basename "$p"); v=$(grep -h -m1 -i '^[ *]*Version:' "$p"*.php 2>/dev/null | head -1 | sed 's/.*Version:[[:space:]]*//'); echo -n "$n $v; "; done)"
  echo "repo commit    $(git -C "$REPO" rev-parse --short HEAD) (tooling commit is the next one)"
  echo "source db      $DB (scratch copy of golf_dir; host placeholder https://__GOLF_SITE_HOST__)"
} > "$OUT/BUILD-INFO.txt"
(cd "$OUT" && sha256sum "$SITE_ZIP" "$SQL" "$THEME_ZIP" "$MU_ZIP" ukgm-install.php golf-theme-runner.php ukgm-install-config.sample.php wave1-launch92.csv INSTALL-IONOS.md BUILD-INFO.txt > SHA256SUMS.txt)
ls -la "$OUT"
