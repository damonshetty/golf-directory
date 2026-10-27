#!/usr/bin/env python3
"""0.3.25 counts-consistency check (Carp lesson: counts must agree everywhere they appear).
Every count link on the home page must match the count on the page it opens (the results line, <p id="ds-count">, or
the <h1>/<title>); the site total must match the database (published listings), /places/, the four nations added up
and /llms.txt. Exit 1 on any mismatch.  Usage: counts-check.py [--base http://localhost:8083]
"""
import re, sys, html, subprocess, urllib.request
base = sys.argv[sys.argv.index('--base') + 1] if '--base' in sys.argv else 'http://localhost:8083'
def get(u):
    return urllib.request.urlopen(urllib.request.Request(u if u.startswith('http') else base + u, headers={'User-Agent': 'dirs-qa-counts'}), timeout=60).read().decode('utf-8', 'replace')
def txt(s): return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', s))).strip()
def num(s): return int(s.replace(',', ''))
def page_count(b):
    m = re.search(r'id="ds-count"[^>]*>(.*?)</p>', b, re.S)
    for src in ([txt(m.group(1))] if m else []) + [txt((re.search(r'<h1[^>]*>(.*?)</h1>', b, re.S) or [None, ''])[1]), txt((re.search(r'<title>(.*?)</title>', b, re.S) or [None, ''])[1]), html.unescape((re.search(r'<meta name="description" content="([^"]*)"', b) or [None, ''])[1])]:
        n = re.search(r'(\d[\d,]*)\s+(?:places|courses|driving|crazy|golf|venues)', src)
        if n: return num(n.group(1))
    return None
fails, rows = [], []
db = int(subprocess.run(['sudo', '-u', 'www-data', 'wp', '--path=/var/www/golf', 'db', 'query', "SELECT COUNT(*) FROM wp_posts WHERE post_type='gd_place' AND post_status='publish'", '--skip-column-names'], capture_output=True, text=True).stdout.strip() or 0)
home = get('/')
ht = txt(home)
tot = re.search(r'(\d[\d,]*) places to play in total', ht) or re.search(r'(\d[\d,]*) places to play', ht)
pl = page_count(get('/places/'))
llms = re.search(r'(\d[\d,]*) places to play in total', get('/llms.txt'))
nat = 0
seen = set()
for m in re.finditer(r'<a[^>]+href="([^"]+)"[^>]*>(.*?)</a>', home, re.S):
    u, t = html.unescape(m.group(1)), txt(m.group(2))
    c = re.search(r'(\d[\d,]*) (places to play|golf and par 3 courses|golf courses|courses|driving ranges|crazy golf)', t)
    if not c or not u.startswith(base) or (u, c.group(1)) in seen: continue
    seen.add((u, c.group(1)))
    got = page_count(get(u))
    ok = got == num(c.group(1))
    rows.append((t[:60], num(c.group(1)), got, ok, u.replace(base, '')))
    if '/location/' in u and u.rstrip('/').count('/') == 4: nat += num(c.group(1))
    if not ok: fails.append('home "%s" says %s, page says %s (%s)' % (t[:40], c.group(1), got, u.replace(base, '')))
checks = [('database published', db), ('home total', num(tot.group(1)) if tot else None), ('/places/', pl), ('nations added up', nat), ('/llms.txt', num(llms.group(1)) if llms else None)]
for n, v in checks:
    if v != db: fails.append('%s = %s, database = %s' % (n, v, db))
labels = {}
for t, n, g, ok, u in rows:
    lab = re.sub(r'^.*?\d[\d,]* ', '', t).split(' ')[0:2]
    labels.setdefault(' '.join(lab), set()).add(n)
# The same words must not stand for two different numbers ("1,877 golf courses" vs "Golf courses ... 1,826").
by = {}
for t, n, g, ok, u in rows:
    k = re.sub(r'\s+', ' ', re.sub(r'[\d,]+', '', t)).strip().lower()
    for word in ('golf courses', 'driving ranges', 'crazy golf'):
        if k.startswith(word): by.setdefault(word, set()).add(n)
for word, vals in by.items():
    if len(vals) > 1: fails.append('"%s" is shown with different numbers on the home page: %s' % (word, sorted(vals)))
print('Totals:', ', '.join('%s %s' % c for c in checks))
for r in rows: print(('OK  ' if r[3] else 'BAD ') + '%-60s home %-6s page %-6s %s' % (r[0], r[1], r[2], r[4]))
print('\n%d mismatches' % len(fails)); [print(' -', f) for f in fails]
sys.exit(1 if fails else 0)
