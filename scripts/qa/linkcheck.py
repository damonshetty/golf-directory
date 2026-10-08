#!/usr/bin/env python3
"""Full link check: every page in the site's sitemaps (+ home, /places/, /search/), every internal link on them, and
every outbound link found on them.

  python3 scripts/qa/linkcheck.py [--base URL] [--external] [--max-pages 0] [--out linkcheck.csv]

- Internal links: fetched once each; anything but 200 (after redirects) is reported with the pages that link to it.
- Outbound links: always checked for FORMAT with the same simple rule as the theme's dirs_url_ok() (http/https, a host
  with a dot, no spaces) – NOT WordPress wp_http_validate_url(), which does a DNS lookup and hid every link on a box
  where hosts resolve to reserved IPs. With --external they are also requested (HEAD, then GET when HEAD is refused),
  one request per host at a time with a 1 s gap, our own User-Agent, no retries. Use it before launch and after big
  imports; a dead official link means the listing needs a re-check against the official source, never a guess.
Writes a CSV of problems and prints a summary. Exit 1 when anything internal is broken.
"""
import argparse, csv, html, os, re, sys, time, threading, urllib.error, urllib.parse, urllib.request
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
ap.add_argument('--external', action='store_true')
ap.add_argument('--max-pages', type=int, default=0, help='0 = all pages in the sitemaps')
ap.add_argument('--out', default='linkcheck.csv')
ap.add_argument('--workers', type=int, default=4)
a = ap.parse_args()
B = a.base.rstrip('/')
UA = 'dirs-linkcheck/0.1 (+' + B + ')'

def get(u, method='GET'):
    try:
        r = urllib.request.urlopen(urllib.request.Request(u, method=method, headers={'User-Agent': UA}), timeout=30)
        body = r.read().decode('utf-8', 'replace') if method == 'GET' else ''
        return r.status, body, r.geturl()
    except urllib.error.HTTPError as e:
        return e.code, '', u
    except Exception as e:
        return 0, type(e).__name__ + ': ' + str(e)[:80], u

def url_ok(u):  # same rule as dirs_url_ok() in inc/venue.php
    u = (u or '').strip()
    if not u or re.search(r'\s', u): return False
    p = urllib.parse.urlparse(u)
    return p.scheme in ('http', 'https') and '.' in (p.hostname or '') and not (p.hostname or '').endswith('.')

def sitemap_urls():
    out, seen, todo = [], set(), [B + '/wp-sitemap.xml']
    while todo:
        sm = todo.pop()
        if sm in seen: continue
        seen.add(sm)
        s, b, _ = get(sm)
        for loc in re.findall(r'<loc>([^<]+)</loc>', b):
            loc = html.unescape(loc)
            (todo if loc.endswith('.xml') else out).append(loc)
    # Location Manager sitemaps are listed in the index when LM is active
    return out

pages = list(dict.fromkeys([B + '/', B + '/places/', B + '/search/?geodir_search=1&stype=gd_place&s='] + sitemap_urls()))
if a.max_pages: pages = pages[:a.max_pages]
internal, external = defaultdict(set), defaultdict(set)
problems = []

def crawl(u):
    s, b, fu = get(u)
    if s != 200:
        problems.append(dict(kind='page', url=u, status=s, linked_from='(sitemap)', note=''))
        return
    for h in re.findall(r'<a\s[^>]*href="([^"#]+)', b):
        h = html.unescape(h).strip()
        if h.startswith(('mailto:', 'tel:', 'javascript:', 'sms:', 'whatsapp:')): continue
        full = urllib.parse.urljoin(u, h)
        if full.startswith(B):
            internal[full].add(u)
        elif full.startswith(('http://', 'https://')) or not url_ok(full):
            external[full].add(u)

with ThreadPoolExecutor(a.workers) as ex:
    list(ex.map(crawl, pages))
skip = re.compile(r'wp-login|logout|/feed/|xmlrpc|wp-admin|[?&]_wpnonce')
todo = [h for h in internal if not skip.search(h) and h not in pages]
def chk(h):
    s, _, fu = get(h); return h, s, fu
with ThreadPoolExecutor(a.workers) as ex:
    for h, s, fu in ex.map(chk, todo):
        if s != 200:
            problems.append(dict(kind='internal', url=h, status=s, linked_from=' '.join(sorted(internal[h])[:3]), note=''))
for h, srcs in external.items():
    if not url_ok(h):
        problems.append(dict(kind='external-format', url=h, status='', linked_from=' '.join(sorted(srcs)[:3]), note='fails the simple format check'))
ext_checked = 0
if a.external:
    by_host = defaultdict(list)
    for h in external:
        if url_ok(h): by_host[urllib.parse.urlparse(h).hostname].append(h)
    lock = threading.Lock()
    def host_run(host):
        global ext_checked
        for h in by_host[host]:
            s, body, fu = get(h, 'HEAD')
            if s in (0, 403, 405, 501): s, body, fu = get(h)
            with lock:
                ext_checked += 1
                if s >= 400 or s == 0:
                    problems.append(dict(kind='external', url=h, status=s, linked_from=' '.join(sorted(external[h])[:3]), note=body if s == 0 else ''))
            time.sleep(1)
    with ThreadPoolExecutor(a.workers) as ex:
        list(ex.map(host_run, list(by_host)))
w = csv.DictWriter(open(a.out, 'w', newline=''), fieldnames=['kind', 'url', 'status', 'linked_from', 'note'])
w.writeheader(); w.writerows(problems)
broken_int = sum(1 for p in problems if p['kind'] in ('page', 'internal'))
print(f'pages crawled {len(pages)}, internal links {len(todo)}, outbound links {len(external)}'
      f'{", outbound requested " + str(ext_checked) if a.external else " (format only; --external to request them)"}')
print(f'problems: {len(problems)} (internal {broken_int}) -> {a.out}')
for p in problems[:30]: print(p['kind'], p['status'], p['url'], '<-', p['linked_from'][:100])
sys.exit(1 if broken_int else 0)
