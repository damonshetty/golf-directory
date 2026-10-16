#!/usr/bin/env python3
"""Compare two run-all-search.sh output dirs row by row (result, count, title). Usage: compare-runs.py old new"""
import csv, sys, os, glob
a, b = sys.argv[1], sys.argv[2]; diff = 0; same = 0
for f in sorted(glob.glob(os.path.join(a, '*.csv'))):
    n = os.path.join(b, os.path.basename(f))
    if not os.path.exists(n): continue
    A, B = list(csv.DictReader(open(f))), list(csv.DictReader(open(n)))
    key = 'status' if 'town-sweep' in f and 'result' not in (A[0] if A else {}) else 'result'
    for x, y in zip(A, B):
        kx = [x.get(k) for k in ('result', 'got', 'title', 'status')]
        ky = [y.get(k) for k in ('result', 'got', 'title', 'status')]
        if kx != ky:
            diff += 1
            print('%s | %s | old %s %s "%s" -> new %s %s "%s"' % (os.path.basename(f), x.get('query') or x.get('name') or list(x.values())[0], x.get('result', x.get('status')), x.get('got', ''), (x.get('title') or '')[:60], y.get('result', y.get('status')), y.get('got', ''), (y.get('title') or '')[:60]))
        else: same += 1
print('\n%d rows identical, %d changed' % (same, diff))
