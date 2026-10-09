#!/usr/bin/env python3
"""Town search sweep: type every name in a list into the search box and flag the ones a visitor would see as broken.
  python3 scripts/qa/town-sweep.py names.txt [--base http://localhost:8081] [--out sweep.csv] [--workers 4]
Status: ok (a near search with results), ambig (choice cards), zero (0 results), fallback ("All golf courses" / couldn't find).
"""
import argparse, csv, html, re, sys, urllib.parse, urllib.request
from concurrent.futures import ThreadPoolExecutor

def one(base, q):
    u = base.rstrip('/') + '/search/?' + urllib.parse.urlencode({'geodir_search': 1, 'stype': 'gd_place', 's': q, 'snear': '', 'sgeo_lat': '', 'sgeo_lon': ''})
    try:
        b = urllib.request.urlopen(urllib.request.Request(u, headers={'User-Agent': 'dirs-qa-search'}), timeout=60).read().decode('utf-8', 'replace')
    except Exception as e:
        return q, 'error', '', str(e)
    t = html.unescape(re.sub(r'<[^>]+>', '', (re.search(r'<h1>(.*?)</h1>', b, re.S) or [None, ''])[1])).strip()
    m = re.search(r'id="ds-count"[^>]*>(.*?)</p>', b, re.S)
    cl = html.unescape(re.sub(r'<[^>]+>', '', m.group(1))).strip() if m else ''
    n = re.search(r'([\d,]+)', cl)
    n = int(n.group(1).replace(',', '')) if n else 0
    if 'ds-nearopt' in b:
        st = 'ambig'
    elif t.startswith('All ') or 'couldn’t find' in b:
        st = 'fallback'
    elif n == 0:
        st = 'zero'
    else:
        st = 'ok'
    return q, st, n, t

a = argparse.ArgumentParser(); a.add_argument('names'); a.add_argument('--base', default='http://localhost:8081'); a.add_argument('--out', default='town-sweep.csv'); a.add_argument('--workers', type=int, default=4)
a = a.parse_args()
names = [l.strip() for l in open(a.names, encoding='utf-8') if l.strip()]
with ThreadPoolExecutor(a.workers) as ex:
    rows = list(ex.map(lambda q: one(a.base, q), names))
with open(a.out, 'w', newline='') as f:
    w = csv.writer(f); w.writerow(['query', 'status', 'count', 'heading']); w.writerows(rows)
from collections import Counter
print(Counter(r[1] for r in rows))
bad = [r for r in rows if r[1] in ('zero', 'fallback', 'error')]
for r in bad:
    print(r)
sys.exit(1 if bad else 0)
