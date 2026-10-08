#!/usr/bin/env python3
"""0.3.4 XSS check: user text (search, near, filters, sort, compare, saved, guides, reports, design, 404) must never come
back as live HTML or break out of an inline script. Run with TEST data loaded:
    python3 scripts/qa/xss-check.py --base http://localhost:8081 [--design aplus]
Fails on: a raw payload tag (<script>alert, <img src=x, <svg onload, <iframe), an attribute break-out ("><img / '><svg),
or, inside any <script> block, a raw '<' from a payload or an unescaped '</script'. Also checks every inline JSON block
still parses."""
import argparse, json, re, sys, urllib.parse, urllib.request, html
P = ['</script><script>alert(1)</script>', '"><img src=x onerror=alert(1)>', "'><svg onload=alert(1)>",
     '<!--<script>alert(1)//', 'golf near "><img src=x onerror=alert(1)>', 'Bangor</script><script>alert(1)</script>',
     'Leeds\'"><iframe src=javascript:alert(1)>', '%3Cscript%3Ealert(1)%3C/script%3E', 'BT1 <img src=x onerror=alert(1)>',
     'Enniskilen"><img src=x onerror=alert(1)>', '\u2028</script>', 'x" autofocus onfocus="alert(1)',
     "x' onmouseover='alert(1)", 'Newport Wales" onfocus="alert(1)']
BAD = ['<script>alert', '<img src=x', '<svg onload', '<iframe src=javascript', '<!--<script>', '" autofocus onfocus="alert(1)',
       "' onmouseover='alert(1)", '" onfocus="alert(1)']
def routes(p, d):
    q = urllib.parse.quote
    s = '/search/?geodir_search=1&stype=gd_place'
    r = [s + '&s=' + q(p) + '&snear=', s + '&s=&snear=' + q(p), s + '&s=golf+' + q(p) + '&snear=' + q(p),
         s + '&s=links&snear=Leeds&sgeo_lat=' + q(p) + '&sgeo_lon=' + q(p) + '&dist=' + q(p),
         s + '&s=&snear=Leeds&sort_by=' + q(p), s + '&s=' + q(p) + '&type=' + q(p) + '&fac=' + q(p) + '&price=' + q(p),
         '/places/?type=' + q(p) + '&fac=' + q(p) + '&town=' + q(p) + '&county=' + q(p) + '&nation=' + q(p) + '&holes=' + q(p),
         '/places/?snear=' + q(p), '/places/?s=' + q(p), '/?s=' + q(p), '/compare/?v=' + q(p), '/compare/?v=1,' + q(p),
         '/saved/?x=' + q(p), '/guides/?g=' + q(p), '/guides/' + q(p) + '/', '/' + q(p) + '/', '/location/england/?x=' + q(p),
         '/?design=' + q(p), '/report-a-change/?venue=' + q(p) + '&field=' + q(p), '/places/?paged=' + q(p) + '&kind=' + q(p),
         '/places/?' + q(p) + '=1', s + '&s=&snear=Leeds&' + q(p) + '=1', s + '&s=&snear=Bangor&type=links&' + q(p) + '=' + q(p),
         s + '&s=&snear=Enniskilen&holes=' + q(p), s + '&s=&snear=BT74&fac=' + q(p), s + '&s=' + q(p) + '+Wales&snear=']
    if d:
        r = [u + ('&' if '?' in u else '?') + 'design=' + d for u in r]
    return r
def check(body):
    errs = []
    for b in BAD:
        for m in re.finditer(re.escape(b), body, re.I):
            errs.append('raw ' + b + ': ' + body[max(0, m.start() - 80):m.end() + 40].replace('\n', ' '))
    for m in re.finditer(r'<script\b([^>]*)>(.*?)</script>', body, re.S | re.I):
        a, js = m.group(1), m.group(2)
        if re.search(r'alert\(1\)', js) and re.search(r'<(script|img|svg|iframe|!--)', js, re.I):
            errs.append('payload markup inside <script>: ' + js[:160])
        if 'json' in a:
            # 0.3.4: every inline JSON block is printed with JSON_HEX_TAG|AMP|APOS|QUOT (DIRS_JSON_SCRIPT), so a raw
            # < > & or ' inside one means an output that skipped the hardening (latent </script> break-out).
            for ch in '<>&\'':
                if ch in js:
                    i = js.index(ch)
                    errs.append('raw %r inside inline JSON (not hex-escaped): %s' % (ch, js[max(0, i - 60):i + 40]))
                    break
            try:
                json.loads(js)
            except Exception as e:
                errs.append('inline JSON no longer parses (%s): %s' % (e, js[:120]))
    return errs
def selftest():
    assert check('<p>x <img src=x onerror=alert(1)></p>'), 'tag'
    assert check('<input value="x" autofocus onfocus="alert(1)">'), 'attribute'
    assert check('<script type="application/json">{"a":"<img src=x onerror=alert(1)>"}</script>'), 'json'
    assert check('<script type="application/json">{"a":"</script><script>alert(1)</script>"}</script>'), 'breakout'
    assert not check('<input value="x&quot; autofocus onfocus=&quot;alert(1)">'), 'escaped attribute'
    assert not check('<script type="application/json">{"a":"\\u003Cimg src=x onerror=alert(1)\\u003E"}</script>'), 'hex json'
    assert check('<script type="application/ld+json">{"name":"Results for \u201cx\'y\u201d"}</script>'), 'raw apostrophe in JSON'
def main():
    selftest()
    ap = argparse.ArgumentParser(); ap.add_argument('--base', default='http://localhost:8081'); ap.add_argument('--design', default='')
    a = ap.parse_args(); n = 0; fails = []
    for p in P:
        for u in routes(p, a.design):
            n += 1
            try:
                r = urllib.request.urlopen(urllib.request.Request(a.base + u, headers={'User-Agent': 'xss-check'}), timeout=60); body = r.read().decode('utf-8', 'replace')
            except urllib.error.HTTPError as e:
                body = e.read().decode('utf-8', 'replace')
            for e in check(body):
                fails.append((u, e))
    # every page kind with inline JSON, no payload: no raw < > & ' inside any JSON block (all outputs hardened)
    for u in ['/', '/places/', '/location/england/', '/location/england/kent/', '/location/northern-ireland/county-down/',
              '/places/carnalea-golf-club-test/', '/guides/', '/compare/', '/search/?geodir_search=1&stype=gd_place&s=&snear=Leeds']:
        u = u + (('&' if '?' in u else '?') + 'design=' + a.design if a.design else '')
        n += 1
        try:
            body = urllib.request.urlopen(urllib.request.Request(a.base + u, headers={'User-Agent': 'xss-check'}), timeout=60).read().decode('utf-8', 'replace')
        except urllib.error.HTTPError as e:
            body = e.read().decode('utf-8', 'replace')
        for e in check(body):
            fails.append((u, e))
    for u, e in fails[:60]:
        print('FAIL', u, '\n    ', e[:300])
    print('%d requests, %d payloads, %d problems' % (n, len(P), len(fails)))
    sys.exit(1 if fails else 0)
if __name__ == '__main__':
    main()
