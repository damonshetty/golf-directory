#!/usr/bin/env bash
# Speed check: server time for key pages (curl, 5 runs each, median) and, with --lighthouse, a Lighthouse mobile run.
#   bash scripts/qa/speed-check.sh                     # pages: home, /golf/, a search, one listing, one location page
#   PAGES="/ /golf/ /golf/england/" bash scripts/qa/speed-check.sh
#   bash scripts/qa/speed-check.sh --lighthouse        # also Lighthouse (needs Chrome + npx; 3 runs, median LCP)
# Target on a local box: under ~0.3 s server time per page (cached transients warm); investigate anything over 1 s.
. "$(dirname "$0")/../lib.sh"
LH=0; [ "${1:-}" = --lighthouse ] && LH=1
if [ -z "${PAGES:-}" ]; then
  ONE=$(sudo mariadb -N -B "$DB_NAME" -e "SELECT post_name FROM wp_posts WHERE post_type='gd_place' AND post_status='publish' ORDER BY ID LIMIT 1" 2>/dev/null || true)
  LOC=$(sudo mariadb -N -B "$DB_NAME" -e "SELECT CONCAT(country_slug,'/',region_slug,'/') FROM wp_geodir_post_locations LIMIT 1" 2>/dev/null || true)
  PAGES="/ /golf/ /search/?geodir_search=1&stype=gd_place&s=golf"
  [ -n "$ONE" ] && PAGES="$PAGES /golf/$ONE/"
  [ -n "$LOC" ] && PAGES="$PAGES /golf/$LOC"
fi
printf '%-60s %8s %8s %8s %9s\n' page median_s min_s max_s bytes
for p in $PAGES; do
  curl -s -o /dev/null "$SITE_URL$p" || true   # warm caches
  ts=(); bytes=0
  for i in 1 2 3 4 5; do
    read -r t b < <(curl -s -o /dev/null -w '%{time_total} %{size_download}\n' "$SITE_URL$p"); ts+=("$t"); bytes=$b
  done
  sorted=($(printf '%s\n' "${ts[@]}" | sort -n))
  printf '%-60s %8s %8s %8s %9s\n' "${p:0:60}" "${sorted[2]}" "${sorted[0]}" "${sorted[4]}" "$bytes"
done
if [ "$LH" = 1 ]; then
  OUT=${LH_OUT:-/tmp/dirs-lighthouse}; mkdir -p "$OUT"
  for p in $PAGES; do
    for n in 1 2 3; do
      npx --yes lighthouse@12 "$SITE_URL$p" --quiet --only-categories=performance,accessibility \
        --chrome-flags="--headless=new --no-sandbox" --extra-headers="{\"X-UKGM-Check\":\"1\"}" --output=json --output-path="$OUT/run-$n.json" >/dev/null 2>&1 || { echo "Lighthouse failed for $p"; continue 2; }
    done
    node -e '
      const fs=require("fs"),d=process.argv[1];const r=[1,2,3].map(n=>JSON.parse(fs.readFileSync(d+"/run-"+n+".json")));
      r.sort((a,b)=>a.audits["largest-contentful-paint"].numericValue-b.audits["largest-contentful-paint"].numericValue);
      const m=r[1],A=m.audits;console.log(process.argv[2].padEnd(40),"LCP",Math.round(A["largest-contentful-paint"].numericValue)+"ms","CLS",A["cumulative-layout-shift"].numericValue.toFixed(3),"TBT",Math.round(A["total-blocking-time"].numericValue)+"ms","perf",Math.round(m.categories.performance.score*100),"a11y",Math.round(m.categories.accessibility.score*100));' "$OUT" "$p"
  done
fi
