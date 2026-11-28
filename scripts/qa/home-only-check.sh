#!/usr/bin/env bash
# 0.4.1 home-only indexing check. Usage: bash scripts/qa/home-only-check.sh https://ukgolfmap.co.uk [course-path] [county-path]
# Sends X-UKGM-Check so the visitor counter is not inflated. Home must be indexable; everything else noindex.
B=${1:-http://localhost:8083}; COURSE=${2:-/golf/accrington-district-golf-club/}; COUNTY=${3:-/golf/england/cheshire/}
fail=0
chk() { # path want(index|noindex)
  local u="$B$1" h b code meta hdr v
  h=$(mktemp); b=$(mktemp)
  code=$(curl -s -D "$h" -H 'X-UKGM-Check: 1' "$u" -o "$b" -w '%{http_code}')
  meta=$(grep -o "<meta name='robots'[^>]*>" "$b" | head -1); hdr=$(grep -i '^x-robots-tag' "$h" | tr -d '\r')
  if echo "$meta $hdr" | grep -qi noindex; then v=noindex; else v=index; fi
  if [ "$v" = "$2" ]; then echo "PASS $1 -> $code $v"; else echo "FAIL $1 -> $code $v (wanted $2) $meta $hdr"; fail=1; fi
  rm -f "$h" "$b"
}
chk / index
for p in /golf/ "$COURSE" "$COUNTY" /sign-in/ /privacy-policy/ '/?s=test' '/?utm_source=x' /quizzes/ /wp-json/ /feed/ /nope-xyz-404/ /author/admin/ /llms.txt; do chk "$p" noindex; done
echo "--- sitemap"; curl -s -H 'X-UKGM-Check: 1' "$B/wp-sitemap.xml" | grep -o '<loc>[^<]*</loc>'
curl -s -H 'X-UKGM-Check: 1' "$B/wp-sitemap-posts-page-1.xml" | grep -o '<loc>[^<]*</loc>'
echo "--- robots.txt Disallow: / for *?"; curl -s -H 'X-UKGM-Check: 1' "$B/robots.txt" | awk '/^User-agent: \*/{s=1;next} /^User-agent:/{s=0} s&&/^Disallow: \/$/{print "BLOCKED"; f=1} END{if(!f)print "ok: no Disallow: / for *"}'
exit $fail
