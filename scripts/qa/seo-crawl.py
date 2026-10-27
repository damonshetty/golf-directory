#!/usr/bin/env python3
"""0.3.26 SEO crawl (Carp lessons 18 Oct): redirect chains, canonicals, robots, duplicate titles.
  python3 scripts/qa/seo-crawl.py --out dir [--base http://localhost:8083] [--sitemap]
Sends "X-Dirs-QA: 1" so a local box with the temporary QA mu-plugin shows the robots tag the site will print once public
(without it every page is noindex, nofollow pre-launch and robots checks are meaningless).
Checks: every sample URL (and with --sitemap every sitemap URL) ends 200 within ONE redirect hop; indexable pages carry
exactly one canonical, which returns 200 directly and is self-canonical; noindex pages say follow; no two indexable
pages share a title; every sitemap URL is indexable and self-canonical.
"""
import argparse, collections, csv, html, re, sys, urllib.parse, urllib.request, http.client
from concurrent.futures import ThreadPoolExecutor

class NoRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None
OP = urllib.request.build_opener(NoRedir)

def get(u):
    req = urllib.request.Request(u, headers={'User-Agent': 'dirs-qa-seo', 'X-Dirs-QA': '1'})
    try:
        r = OP.open(req, timeout=60); return r.status, r.headers.get('Location', ''), r.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as e:
        return e.code, e.headers.get('Location', ''), e.read().decode('utf-8', 'replace')

def page(base, path):
    u = urllib.parse.urljoin(base, path); hops = []
    for _ in range(5):
        st, loc, body = get(u)
        if st in (301, 302, 307, 308) and loc:
            hops.append((st, loc)); u = urllib.parse.urljoin(u, loc); continue
        break
    head = body.split('</head>')[0]
    rob = re.findall(r"<meta name=['\"]robots['\"] content=['\"]([^'\"]*)", head)
    can = re.findall(r'<link rel=["\']canonical["\'] href=["\']([^"\']*)', head)
    t = re.search(r'<title>(.*?)</title>', head, re.S)
    return dict(path=path, final=u, status=st, hops=len(hops), chain=' > '.join(f'{s} {l}' for s, l in hops),
                robots=';'.join(rob), canon=';'.join(can), title=html.unescape(t.group(1).strip()) if t else '',
                ctype='xml' if body.lstrip().startswith('<?xml') else 'html')

def sitemap_urls(base):
    out = []
    st, _, idx = get(urllib.parse.urljoin(base, '/wp-sitemap.xml'))
    for sm in re.findall(r'<loc>([^<]+)</loc>', idx):
        _, _, b = get(html.unescape(sm)); out += [html.unescape(x) for x in re.findall(r'<loc>([^<]+)</loc>', b)]
    return out

def main():
    ap = argparse.ArgumentParser(); ap.add_argument('--base', default='http://localhost:8083'); ap.add_argument('--out', required=True)
    ap.add_argument('--sitemap', action='store_true'); ap.add_argument('--paths', default='')
    a = ap.parse_args(); base = a.base.rstrip('/') + '/'
    paths = [l.strip() for l in open(a.paths) if l.strip() and not l.startswith('#')] if a.paths else []
    sm = sitemap_urls(base) if a.sitemap else []
    allp = list(dict.fromkeys(paths + [urllib.parse.urlparse(u).path for u in sm]))
    with ThreadPoolExecutor(4) as ex: rows = list(ex.map(lambda p: page(base, p), allp))
    smset = {urllib.parse.urlparse(u).path for u in sm}
    probs = []
    canon_cache = {}
    for r in rows:
        if r['ctype'] == 'xml': continue
        idx = 'noindex' not in r['robots']
        r['indexable'] = idx; r['in_sitemap'] = r['path'] in smset
        if r['hops'] > 1: probs.append(('chain', r['path'], r['chain']))
        if r['status'] != 200 and r['path'] in smset: probs.append(('sitemap-not-200', r['path'], r['status']))
        if 'noindex' in r['robots'] and 'nofollow' in r['robots']: probs.append(('noindex-nofollow', r['path'], r['robots']))
        if r['status'] == 200 and idx:
            cs = [c for c in r['canon'].split(';') if c]
            if len(cs) != 1: probs.append(('canonical-count', r['path'], r['canon'])); continue
            cp = urllib.parse.urlparse(cs[0]).path + (('?' + urllib.parse.urlparse(cs[0]).query) if urllib.parse.urlparse(cs[0]).query else '')
            if cp not in canon_cache: canon_cache[cp] = page(base, cp)
            cr = canon_cache[cp]
            if cr['status'] != 200 or cr['hops']: probs.append(('canonical-target-not-200', r['path'], cp))
            elif urllib.parse.urlparse(cr['canon'].split(';')[0]).path != urllib.parse.urlparse(cs[0]).path: probs.append(('canonical-not-self-at-target', r['path'], cp))
            elif 'noindex' in cr['robots']: probs.append(('canonical-target-noindex', r['path'], cp))
            pq = lambda x: (urllib.parse.urlparse(x).path, urllib.parse.urlparse(x).query)
            r['self_canonical'] = (pq(cs[0]) == pq(r['final']))
        if r['path'] in smset and (not idx or not r.get('self_canonical')): probs.append(('sitemap-url-not-indexable-self', r['path'], r['robots'] + ' ' + r['canon']))
    titles = collections.defaultdict(set)
    for r in rows:  # one entry per final URL (a redirect to a page is not a second page)
        if r.get('indexable') and r.get('self_canonical') and r['status'] == 200: titles[r['title']].add(urllib.parse.urlparse(r['final']).path + ('?' + urllib.parse.urlparse(r['final']).query if urllib.parse.urlparse(r['final']).query else ''))
    for t, ps in titles.items():
        if len(ps) > 1: probs.append(('duplicate-title', t, ' | '.join(sorted(ps))))
    import os; os.makedirs(a.out, exist_ok=True)
    keys = ['path', 'status', 'hops', 'chain', 'final', 'robots', 'canon', 'title', 'indexable', 'in_sitemap', 'self_canonical']
    with open(os.path.join(a.out, 'seo-crawl.csv'), 'w', newline='') as f:
        w = csv.DictWriter(f, keys, extrasaction='ignore'); w.writeheader(); [w.writerow(r) for r in rows]
    with open(os.path.join(a.out, 'seo-problems.csv'), 'w', newline='') as f:
        w = csv.writer(f); w.writerow(['problem', 'where', 'detail']); w.writerows(probs)
    c = collections.Counter(p[0] for p in probs)
    print(f'{len(rows)} URLs crawled, sitemap URLs {len(sm)}, max hops {max([r["hops"] for r in rows] or [0])}, problems {len(probs)} {dict(c)}')

if __name__ == '__main__': main()
