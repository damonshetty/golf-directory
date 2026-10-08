#!/usr/bin/env python3
"""Search test runner: run every query in a CSV against the site's search and compare the result count.

  python3 scripts/qa/search-test.py scripts/qa/search-tests.csv [--base http://localhost:8081] [--out results.csv]

CSV columns (header row required):
  query            what a visitor types (empty = no keyword)
  near             optional "near" text (postcode or town) as the separate near box would send it
  expect           exact count expected, or a range "3-10", ">=1", "<=5", or "0" for a no-results page
  expect_text      optional text that must appear on the page (e.g. a listing name, "Did you mean")
  notes            free text, ignored
Exit code 1 when any row fails, so it can gate a change. Reads the count from <p id="ds-count"> (the theme's
results line), so it measures exactly what a visitor sees.
"""
import csv, html, re, sys, time, argparse, urllib.parse, urllib.request, urllib.error, os

def load_env_base():
    env = os.environ.get('DIRS_ENV') or os.path.join(os.path.dirname(__file__), '..', 'dirs.env')
    try:
        for line in open(env):
            m = re.match(r'\s*SITE_URL=(\S+)', line)
            if m:
                return m.group(1).strip('"\'')
    except OSError:
        pass
    return 'http://localhost'

def fetch(url):
    t = time.time()
    req = urllib.request.Request(url, headers={'User-Agent': 'dirs-qa-search'})
    try:
        r = urllib.request.urlopen(req, timeout=60)
        return r.status, r.read().decode('utf-8', 'replace'), time.time() - t
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode('utf-8', 'replace'), time.time() - t

def page_count(b):
    m = re.search(r'id="ds-count"[^>]*>(.*?)</p>', b, re.S)
    if not m:
        return None, ''
    txt = html.unescape(re.sub(r'<[^>]+>', '', m.group(1))).strip()
    n = re.search(r'([\d,]+)', txt)
    return (int(n.group(1).replace(',', '')) if n else 0), txt

def ok(expect, n):
    e = (expect or '').strip().replace(' ', '')
    if e == '':
        return True
    if n is None:
        n = 0
    if re.fullmatch(r'\d+', e):
        return n == int(e)
    m = re.fullmatch(r'(\d+)-(\d+)', e)
    if m:
        return int(m.group(1)) <= n <= int(m.group(2))
    m = re.fullmatch(r'(>=|<=|>|<)(\d+)', e)
    if m:
        v = int(m.group(2))
        return {'>=': n >= v, '<=': n <= v, '>': n > v, '<': n < v}[m.group(1)]
    raise ValueError('bad expect value: ' + expect)

def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('csv')
    ap.add_argument('--base', default=load_env_base())
    ap.add_argument('--out', default='')
    a = ap.parse_args()
    rows, fails = [], 0
    for r in csv.DictReader(open(a.csv, newline='', encoding='utf-8')):
        q = (r.get('query') or '').strip()
        p = {'geodir_search': 1, 'stype': 'gd_place', 's': q, 'snear': (r.get('near') or '').strip(), 'sgeo_lat': '', 'sgeo_lon': ''}
        url = a.base.rstrip('/') + '/search/?' + urllib.parse.urlencode(p)
        st, b, secs = fetch(url)
        n, txt = page_count(b)
        nores = 'ds-nores' in b
        if n is None and nores:
            n = 0
        good = st == 200 and ok(r.get('expect'), n)
        et = (r.get('expect_text') or '').strip()
        if et and et.lower() not in html.unescape(re.sub(r'<[^>]+>', ' ', b)).lower():
            good = False
        php_err = bool(re.search(r'(Warning|Notice|Fatal error|Deprecated)</b>:|on line <b>\d', b))
        good = good and not php_err
        fails += 0 if good else 1
        row = dict(query=q, near=r.get('near', ''), expect=r.get('expect', ''), got=n, count_line=txt, no_results=nores,
                   status=st, secs=round(secs, 2), php_error=php_err, result='PASS' if good else 'FAIL')
        rows.append(row)
        print(f"{row['result']:4} {q!r:32} expect {row['expect']:>6} got {str(n):>5}  {secs:5.2f}s  {txt[:70]}")
    if a.out and rows:
        w = csv.DictWriter(open(a.out, 'w', newline=''), fieldnames=list(rows[0]))
        w.writeheader(); w.writerows(rows)
    print(f"\n{len(rows) - fails}/{len(rows)} passed")
    sys.exit(1 if fails else 0)

if __name__ == '__main__':
    main()
