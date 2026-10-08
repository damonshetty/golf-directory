#!/usr/bin/env bash
# Build minified copies of the child theme's own CSS and JS.
#   bash scripts/build-assets.sh                 # theme/dir-starter-child in this repo
#   bash scripts/build-assets.sh /path/to/dir-starter-child
# Writes foo.min.css / foo.min.js next to each source file. The theme (inc/speed.php, dirs_asset()) serves the .min
# copy when it exists and is not older than its source, and the source itself when there is no .min file, the .min
# file is older (forgot to rebuild) or SCRIPT_DEBUG is true in wp-config.php. Commit the .min files with the sources.
# Tools run through npx (needs Node 18+; versions pinned): csso for CSS (safe mode, no rule restructuring),
# esbuild for JS (whitespace + identifier minify, syntax kept to ES2017 so older iPhones still run it).
set -euo pipefail
T=${1:-"$(cd "$(dirname "$0")/.." && pwd)/theme/dir-starter-child"}
[ -f "$T/style.css" ] || { echo "Not a theme folder: $T" >&2; exit 1; }
CSSO="npx --yes csso-cli@4.0.2"
ESB="npx --yes esbuild@0.24.0"
n=0
shopt -s nullglob
for f in "$T"/assets/css/*.css; do
  case "$f" in *.min.css) continue;; esac
  out="${f%.css}.min.css"
  $CSSO --no-restructure -i "$f" -o "$out"
  printf '%-28s %7d -> %7d bytes\n' "$(basename "$f")" "$(wc -c <"$f")" "$(wc -c <"$out")"; n=$((n+1))
done
for f in "$T"/assets/js/*.js; do
  case "$f" in *.min.js) continue;; esac
  out="${f%.js}.min.js"
  $ESB "$f" --minify --target=es2017 --log-level=warning --outfile="$out"
  printf '%-28s %7d -> %7d bytes\n' "$(basename "$f")" "$(wc -c <"$f")" "$(wc -c <"$out")"; n=$((n+1))
done
# sanity: every .min file must be non-empty and JS must parse
for f in "$T"/assets/css/*.min.css "$T"/assets/js/*.min.js; do [ -s "$f" ] || { echo "Empty output: $f" >&2; exit 1; }; done
for f in "$T"/assets/js/*.min.js; do node --check "$f"; done
echo "Built $n minified files in $T/assets"
