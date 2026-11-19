#!/usr/bin/env bash
# 0.3.39 Lighthouse budget check (mobile, local). Usage: bash scripts/qa/lighthouse.sh [outdir] [base]
# EXTRA="name|/path ..." adds pages (0.3.41). Budgets: Perf >=95, LCP <=2.5 s, TBT <=100 ms, <=20 requests, <=250 KB transferred. Exit 1 if any page fails.
set -u
OUT="${1:-/workspace/golf/research/lh/check-$(date +%m%d-%H%M)}"; BASE="${2:-http://localhost:8083}"
LH="${LH:-$(command -v lighthouse || echo /home/box/.local/bin/lighthouse)}"
mkdir -p "$OUT"; fail=0
for pair in "home|/" "town|/golf/england/kent/gravesend/" "venue|/golf/royal-st-davids-golf-club/" "learn|/learn/" ${EXTRA:-}; do
  n="${pair%%|*}"; u="$BASE${pair#*|}"
  CHROME_PATH="${CHROME_PATH:-/usr/bin/google-chrome}" "$LH" "$u" --quiet --chrome-flags="--headless=new --no-sandbox" \
    --extra-headers="{\"X-UKGM-Check\":\"1\"}" \
    --output=json --output-path="$OUT/$n.json" --only-categories=performance,accessibility,best-practices,seo || { echo "$n: lighthouse failed"; fail=1; continue; }
  python3 - "$OUT/$n.json" "$n" <<'PY' || fail=1
import json,sys
j=json.load(open(sys.argv[1]));a=j['audits'];c=j['categories']
p=round(c['performance']['score']*100);lcp=a['largest-contentful-paint']['numericValue']/1000;tbt=a['total-blocking-time']['numericValue']
rq=len(a['network-requests']['details']['items']);kb=a['total-byte-weight']['numericValue']/1024
s={k:round(v['score']*100) for k,v in c.items()}
bad=[x for x,ok in [('perf',p>=95),('lcp',lcp<=2.5),('tbt',tbt<=100),('requests',rq<=20),('kb',kb<=250)] if not ok]
print(f"{sys.argv[2]:6} perf {s['performance']} a11y {s['accessibility']} bp {s['best-practices']} seo {s['seo']} LCP {lcp:.1f}s TBT {tbt:.0f}ms req {rq} {kb:.0f}KB {'OK' if not bad else 'FAIL '+','.join(bad)}")
sys.exit(1 if bad else 0)
PY
done
exit $fail
