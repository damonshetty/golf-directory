#!/usr/bin/env python3
"""Search test runner: run every query in a CSV against the site's search and compare the result count.

  python3 scripts/qa/search-test.py scripts/qa/search-tests.csv [--base http://localhost:8081] [--out results.csv]

CSV columns (header row required):
  query            what a visitor types (empty = no keyword)
  near             optional "near" text (postcode or town) as the separate near box would send it
  expect           exact count expected, or a range "3-10", ">=1", "<=5", or "0" for a no-results page
  expect_text      optional text that must appear on the page (e.g. a listing name, "Did you mean"); several with " && "
  reject_text      optional text that must NOT appear in the results area (e.g. an English listing for "Down"); " && "
  expect_title     optional text the <title> must contain (e.g. "in County Down")
  expect_first     optional text the FIRST result card must contain (ranking checks)
  reject_text may also be "Card name>>text": that text must not be on the card of that listing (e.g. "Old Harlech>>Green fee from")
  url              optional path + query to fetch instead of a /search/ query (filter pages: /places/?access=payplay)
  expect_page      optional raw-HTML / JSON text that must appear anywhere in the response (class names, JSON); " && "
  reject_page      optional raw-HTML text that must NOT appear anywhere in the response (e.g. "commentform"); " && "
  expect_status    optional HTTP status (default 200), e.g. 404 for a guide that must not exist
  notes            free text, ignored
Optional columns may be left out of the CSV entirely.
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
        if (r.get('url') or '').strip():
            url = a.base.rstrip('/') + '/' + r['url'].strip().lstrip('/')
            q = q or r['url'].strip()
        st, b, secs = fetch(url)
        n, txt = page_count(b)
        nores = 'ds-nores' in b
        if n is None and nores:
            n = 0
        good = st == int((r.get('expect_status') or '200').strip()) and ok(r.get('expect'), n)  # 0.3.4: expect_status (404 guides)
        plain = re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', b))).lower()
        why = []
        for et in [x.strip() for x in (r.get('expect_text') or '').split('&&') if x.strip()]:
            if et.lower() not in plain:
                good = False; why.append('missing: ' + et)
        # reject_text is checked in the results list only (not the search box, suggestions or "Popular" blocks)
        res = re.search(r'<ol[^>]*class="[^"]*ds-list[^"]*"[^>]*>(.*?)</ol>', b, re.S) or re.search(r'id="ds-results"(.*?)(?:ds-nores|</main>)', b, re.S)
        rplain = re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', res.group(1)))).lower() if res else ''
        cards = [re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', c))).lower()
                 for c in re.findall(r'<li class="ds-row".*?</li>', res.group(1) if res else '', re.S)]
        for rt in [x.strip() for x in (r.get('reject_text') or '').split('&&') if x.strip()]:
            if '>>' in rt:  # "Card name>>text": text must not be on that listing's card
                cn, tx = [y.strip().lower() for y in rt.split('>>', 1)]
                if any(cn in c and tx in c for c in cards):
                    good = False; why.append('unexpected on card: ' + rt)
            elif rt.lower() in rplain:
                good = False; why.append('unexpected: ' + rt)
        lb = b.lower()  # 0.3.0: whole-response checks (markup, JSON), case-insensitive
        for ep in [x.strip() for x in (r.get('expect_page') or '').split('&&') if x.strip()]:
            if ep.lower() not in lb:
                good = False; why.append('page missing: ' + ep)
        for rp in [x.strip() for x in (r.get('reject_page') or '').split('&&') if x.strip()]:
            if rp.lower() in lb:
                good = False; why.append('page has: ' + rp)
        ef = (r.get('expect_first') or '').strip()
        if ef and not (cards and ef.lower() in cards[0]):
            good = False; why.append('first: ' + (cards[0][:50] if cards else 'none'))
        tm = re.search(r'<title>(.*?)</title>', b, re.S)
        title = html.unescape(tm.group(1)).strip() if tm else ''
        tt = (r.get('expect_title') or '').strip()
        if tt and tt.lower() not in title.lower():
            good = False; why.append('title: ' + title[:60])
        php_err = bool(re.search(r'(Warning|Notice|Fatal error|Deprecated)</b>:|on line <b>\d', b))
        good = good and not php_err
        fails += 0 if good else 1
        if not ok(r.get('expect'), n):
            why.append('count')
        if php_err:
            why.append('PHP notice/warning')
        row = dict(query=q, near=r.get('near', ''), expect=r.get('expect', ''), got=n, count_line=txt, no_results=nores,
                   status=st, secs=round(secs, 3), php_error=php_err, title=title, result='PASS' if good else 'FAIL',
                   why='; '.join(why), notes=r.get('notes', ''))
        rows.append(row)
        print(f"{row['result']:4} {q!r:34} expect {row['expect']:>6} got {str(n):>5}  {secs:5.2f}s  {title[:60]}" + (f"  <-- {row['why']}" if not good else ''))
    if a.out and rows:
        w = csv.DictWriter(open(a.out, 'w', newline=''), fieldnames=list(rows[0]))
        w.writeheader(); w.writerows(rows)
    print(f"\n{len(rows) - fails}/{len(rows)} passed")
    sys.exit(1 if fails else 0)

if __name__ == '__main__':
    main()
