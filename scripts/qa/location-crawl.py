#!/usr/bin/env python3
"""Location page crawler: every Location Manager URL in the site's sitemaps (country, county/region, town), checked
against the database.

  python3 scripts/qa/location-crawl.py [--base URL] [--db NAME] [--prefix wp_] [--thin 2] [--out location-crawl.csv]

Per page: HTTP 200 and no redirect; no PHP error text; H1 present and naming the place; "N listings" count equal to
the published listings in that place in the DB; listing ids in the list (all pages) and the map data equal to the DB
set; BreadcrumbList JSON-LD; robots: thin pages (fewer than --thin listings) must be noindex; while the whole site is
hidden (blog_public=0) every page must be noindex. Then every internal link seen on those pages is fetched once.
Reads the DB with `sudo mariadb` (read-only SELECTs). Writes a CSV plus a -summary.json next to it.
"""
import argparse, csv, html, json, os, re, statistics, subprocess, sys, time, urllib.error, urllib.request
from collections import defaultdict
from concurrent.futures import ThreadPoolExecutor

def env(key, default=''):
    f = os.environ.get('DIRS_ENV') or os.path.join(os.path.dirname(__file__), '..', 'dirs.env')
    try:
        for line in open(f):
            m = re.match(r'\s*' + key + r'=(\S*)', line)
            if m:
                return m.group(1).strip('"\'') or default
    except OSError:
        pass
    return default

ap = argparse.ArgumentParser()
ap.add_argument('--base', default=env('SITE_URL', 'http://localhost'))
ap.add_argument('--db', default=env('DB_NAME'))
ap.add_argument('--prefix', default='wp_')
ap.add_argument('--thin', type=int, default=2, help='pages with fewer listings than this must be noindex (config places.thin_page_min)')
ap.add_argument('--out', default='location-crawl.csv')
ap.add_argument('--workers', type=int, default=4)
a = ap.parse_args()
B = a.base.rstrip('/')
P = a.prefix

def q(sql):
    r = subprocess.run(['sudo', 'mariadb', '-N', '-B', a.db, '-e', sql], capture_output=True, text=True, check=True).stdout
    return [l.split('\t') for l in r.splitlines() if l]

V = {}
for i, c, r, ci in q(f"SELECT p.ID, d.country, d.region, d.city FROM {P}posts p JOIN {P}geodir_gd_place_detail d ON d.post_id = p.ID WHERE p.post_type = 'gd_place' AND p.post_status = 'publish'"):
    V[int(i)] = (c, r, ci)
LM = {}
for c, cs, r, rs, ci, cis in q(f"SELECT country, country_slug, region, region_slug, city, city_slug FROM {P}geodir_post_locations"):
    LM[(cs, rs, cis)] = (c, r, ci)
CS = {k[0]: v[0] for k, v in LM.items()}
REG = {(k[0], k[1]): v[1] for k, v in LM.items()}
hidden = q(f"SELECT option_value FROM {P}options WHERE option_name = 'blog_public'")
hidden = bool(hidden) and hidden[0][0] == '0'

def dbset(cs, rs=None, cis=None):
    c = CS.get(cs)
    if rs is None:
        return {i for i, v in V.items() if v[0] == c}
    rn = REG.get((cs, rs))
    if cis is None:
        return {i for i, v in V.items() if v[0] == c and v[1] == rn}
    t = LM.get((cs, rs, cis))
    return {i for i, v in V.items() if t and v[0] == c and v[1] == t[1] and v[2] == t[2]}

def get(u):
    t = time.time()
    try:
        r = urllib.request.urlopen(urllib.request.Request(u, headers={'User-Agent': 'dirs-qa-crawl'}), timeout=90)
        return r.status, r.read().decode('utf-8', 'replace'), time.time() - t, r.geturl()
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode('utf-8', 'replace'), time.time() - t, u
    except Exception as e:
        return 0, str(e), time.time() - t, u

urls = []
for lvl in ('country', 'region', 'city'):
    s, b, _, _ = get(f'{B}/wp-sitemap-geodirlocations-{lvl}-1.xml')
    urls += [(lvl, x) for x in re.findall(r'<loc>([^<]+)</loc>', b)]
if not urls:
    print('No location URLs in the sitemaps (is Location Manager active and the sitemap enabled?)'); sys.exit(1)
links = defaultdict(set)

def crawl(item):
    lvl, u = item
    parts = u.replace(B, '').strip('/').split('/')[1:]
    cs = parts[0]; rs = parts[1] if len(parts) > 1 else None; cis = parts[2] if len(parts) > 2 else None
    s, b, secs, fu = get(u)
    iss = []
    if s != 200: iss.append(f'status {s}')
    if fu.rstrip('/') != u.rstrip('/'): iss.append(f'redirected to {fu}')
    if re.search(r'(Warning|Notice|Fatal error|Parse error|Deprecated)(</b>)?:\s', b) and re.search(r'on line\s*(<b>)?\d', b): iss.append('PHP error text on page')
    h1 = re.search(r'<h1[^>]*>(.*?)</h1>', b, re.S); h1 = html.unescape(re.sub('<[^>]+>', '', h1.group(1))).strip() if h1 else ''
    name = CS.get(cs, '?') if lvl == 'country' else (REG.get((cs, rs), '?') if lvl == 'region' else LM.get((cs, rs, cis), ('', '', '?'))[2])
    if not h1: iss.append('no H1')
    elif name.lower() not in h1.lower(): iss.append(f'H1 "{h1}" does not name {name}')
    cnt = re.search(r'id="ds-loc-count">(?:<b>)?([\d,]+)', b); shown = int(cnt.group(1).replace(',', '')) if cnt else -1
    db = dbset(cs, rs, cis); dbn = len(db)
    if shown != dbn: iss.append(f'count shown {shown} != DB {dbn}')
    if lvl != 'country':
        listed = {int(x) for x in re.findall(r'data-id="(\d+)"', b)}
        pages = [int(x) for x in re.findall(r'[?&](?:amp;)?pg=(\d+)', b)]
        for pg in range(2, (max(pages) if pages else 1) + 1):
            s2, b2, _, _ = get(u + ('&' if '?' in u else '?') + f'pg={pg}')
            if s2 != 200: iss.append(f'page {pg} status {s2}')
            listed |= {int(x) for x in re.findall(r'data-id="(\d+)"', b2)}
        if listed != db: iss.append(f'list differs from DB (missing {sorted(db - listed)[:5]}, extra {sorted(listed - db)[:5]})')
        md = re.search(r'id="ds-mapdata">(.*?)</script>', b, re.S)
        if md:
            try:
                ids = {int(x) for x in json.loads(md.group(1)).get('ids', [])}
                if ids and ids != db: iss.append('map pins differ from DB set')
            except Exception:
                iss.append('map data unreadable')
        elif dbn: iss.append('no map data')
    bc = None
    for m in re.findall(r'<script type="application/ld\+json">(.*?)</script>', b, re.S):
        try: d = json.loads(m)
        except Exception: continue
        if isinstance(d, dict) and d.get('@type') == 'BreadcrumbList': bc = d
    if not bc: iss.append('no BreadcrumbList JSON-LD')
    rob = re.search(r"<meta name=['\"]robots['\"] content=['\"]([^'\"]+)", b); rob = rob.group(1) if rob else ''
    if lvl != 'country' and dbn < a.thin and 'noindex' not in rob: iss.append(f'thin page ({dbn}) is not noindex')
    if hidden and 'noindex' not in rob: iss.append('site is hidden (blog_public=0) but page is not noindex')
    for h in set(re.findall(r'href="(' + re.escape(B) + r'/[^"#]*)"', b)):
        links[h].add(u)
    return dict(url=u, level=lvl, place=name, status=s, secs=round(secs, 3), shown=shown, db=dbn, robots=rob, h1=h1, issues='; '.join(iss))

with ThreadPoolExecutor(a.workers) as ex:
    res = list(ex.map(crawl, urls))
skip = re.compile(r'wp-json|\.xml$|\.(css|js|webp|png|jpg|svg|woff2?)(\?|$)|/feed/|wp-content|xmlrpc|\?|wp-login|logout')
todo = [h for h in links if not skip.search(h)]
def chk(h):
    s, _, _, _ = get(h); return h, s
with ThreadPoolExecutor(a.workers) as ex:
    st = dict(ex.map(chk, todo))
by = {r['url']: r for r in res}
for h, s in st.items():
    if s != 200:
        for u in links[h]:
            by[u]['issues'] = (by[u]['issues'] + '; ' if by[u]['issues'] else '') + f'broken link {h} ({s})'
w = csv.DictWriter(open(a.out, 'w', newline=''), fieldnames=list(res[0]))
w.writeheader(); w.writerows(sorted(res, key=lambda r: ({'country': 0, 'region': 1, 'city': 2}[r['level']], r['url'])))
summ = {'pages': len(res), 'by_level': {l: sum(1 for r in res if r['level'] == l) for l in ('country', 'region', 'city')},
        'status_200': sum(1 for r in res if r['status'] == 200), 'with_issues': sum(1 for r in res if r['issues']),
        'internal_links_checked': len(todo), 'broken_links': sum(1 for s in st.values() if s != 200), 'site_hidden': hidden,
        'median_secs': round(statistics.median([r['secs'] for r in res]), 3), 'max_secs': max(r['secs'] for r in res)}
json.dump(summ, open(re.sub(r'\.csv$', '', a.out) + '-summary.json', 'w'), indent=1)
print(json.dumps(summ, indent=1))
for r in res:
    if r['issues']: print(r['url'], '|', r['issues'][:300])
sys.exit(1 if summ['with_issues'] else 0)
