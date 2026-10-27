#!/usr/bin/env python3
"""0.3.2 AI-search / structured-data checks (no browser, no JavaScript: what a crawler gets from plain HTTP).

  python3 scripts/qa/ai-search-check.py --base http://localhost:8083 [--wp "sudo -u www-data wp --path=/var/www/golf"]
         [--extra /location/england/west-yorkshire/leeds/ ...] [--guide slug=N ...] [--guide-missing slug ...]

Checks
  every page fetched: each <script type="application/ld+json"> parses, has @context https://schema.org and known types;
                      no review / rating markup anywhere (aggregateRating, review, ratingValue)
  listing pages:      exactly ONE JSON-LD block = @graph [ venue (GolfCourse | SportsActivityLocation | LocalBusiness),
                      BreadcrumbList ]; name = <h1>; url = the page; telephone / email / postcode / street / sameAs /
                      priceRange amounts / description / breadcrumb names are all visible on the page; geo only with a
                      Directions link; summary line, "Checked on <date> on ..." with a link, and the Key facts box
                      (data-ds="key-facts", so skins may rename its heading) in the raw HTML; ratings without a trailing full
                      stop; no live weather service (Open-Meteo) while weather is off; any weather link goes to the Met Office
  county / town hubs: FAQPage JSON-LD only together with the visible Q&A section, every question and answer text
                      visible verbatim; listing cards in the raw HTML
  robots.txt:         search engines + AI search bots allowed, AI training + SEO scrapers blocked (urllib.robotparser),
                      Sitemap line last; home page still meta robots noindex (pre-launch)
  /llms.txt:          200 text/plain with the expected sections
  guides:             --guide slug=N  -> 200, N cards, ItemList numberOfItems N;  --guide-missing slug -> 404
Exit code 1 when anything fails.
"""
import argparse, html, json, re, subprocess, sys, urllib.error, urllib.request, urllib.robotparser
from urllib.parse import urljoin, urlparse

UA = 'dirs-qa-search'
ARGS = None
VENUE_TYPES = {'GolfCourse', 'SportsActivityLocation', 'LocalBusiness'}
KNOWN_TYPES = VENUE_TYPES | {'BreadcrumbList', 'ListItem', 'PostalAddress', 'GeoCoordinates', 'ItemList', 'WebSite', 'SearchAction',
                             'EntryPoint', 'Place', 'FAQPage', 'Question', 'Answer', 'OpeningHoursSpecification'}
FORBIDDEN = {'aggregateRating', 'review', 'reviews', 'ratingValue', 'reviewRating'}
ALLOWED_BOTS = ['Googlebot', 'Bingbot', 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'DuckDuckBot', 'Applebot']
BLOCKED_BOTS = ['GPTBot', 'CCBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'Bytespider', 'AhrefsBot', 'SemrushBot', 'MJ12bot', 'DotBot']

fails, passes = [], 0


def check(cond, msg):
    global passes
    if cond:
        passes += 1
    else:
        fails.append(msg)
    return cond


def fetch(url):
    req = urllib.request.Request(url, headers={'User-Agent': UA})
    try:
        r = urllib.request.urlopen(req, timeout=60)
        return r.status, r.headers, r.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as e:
        return e.code, e.headers, e.read().decode('utf-8', 'replace')


def norm(s):
    return re.sub(r'\s+', ' ', html.unescape(s or '')).strip()


def visible_text(b):
    b = re.sub(r'<(script|style|noscript|template)\b.*?</\1>', ' ', b, flags=re.S | re.I)
    b = re.sub(r'<head\b.*?</head>', ' ', b, flags=re.S | re.I)
    b = re.sub(r'<br\s*/?>|</(p|div|li|h\d|dt|dd|tr|td|th)>', ' ', b, flags=re.I)
    return norm(re.sub(r'<[^>]+>', ' ', b))


def ld_blocks(b):
    return re.findall(r'<script type="application/ld\+json">(.*?)</script>', b, re.S)


def walk(o):
    if isinstance(o, dict):
        yield o
        for v in o.values():
            yield from walk(v)
    elif isinstance(o, list):
        for v in o:
            yield from walk(v)


def check_ld_generic(url, b):
    out = []
    for i, raw in enumerate(ld_blocks(b)):
        try:
            d = json.loads(raw)
        except ValueError as e:
            check(False, f'{url}: JSON-LD block {i + 1} does not parse ({e})')
            continue
        passes_ctx = d.get('@context') == 'https://schema.org'
        check(passes_ctx, f'{url}: JSON-LD block {i + 1} @context is {d.get("@context")!r}')
        for n in walk(d):
            t = n.get('@type')
            for tt in (t if isinstance(t, list) else [t]):
                if tt is not None:
                    check(tt in KNOWN_TYPES, f'{url}: unexpected schema type {tt!r}')
            bad = FORBIDDEN & set(n.keys())
            check(not bad, f'{url}: review / rating markup {sorted(bad)}')
        out.append(d)
    return out


def digits(s):
    return re.sub(r'\D', '', s or '')


def check_listing(url, b):
    lds = check_ld_generic(url, b)
    if not check(len(lds) == 1, f'{url}: {len(lds)} JSON-LD blocks (want exactly 1)'):
        return
    d = lds[0]
    g = d.get('@graph')
    if not check(isinstance(g, list), f'{url}: JSON-LD has no @graph'):
        return
    venues = [n for n in g if n.get('@type') in VENUE_TYPES]
    crumbs = [n for n in g if n.get('@type') == 'BreadcrumbList']
    check(len(venues) == 1 and len(crumbs) == 1 and len(g) == 2, f'{url}: @graph should be [venue, BreadcrumbList], got {[n.get("@type") for n in g]}')
    if not venues:
        return
    v = venues[0]
    vis = visible_text(b)
    vis_digits = digits(vis)
    h1 = re.search(r'<h1[^>]*>(.*?)</h1>', b, re.S)
    check(h1 and norm(re.sub(r'<[^>]+>', '', h1.group(1))) == v.get('name'), f'{url}: schema name {v.get("name")!r} != h1')
    check(v.get('url') == url, f'{url}: schema url {v.get("url")!r} is not the page')
    check('address' in v, f'{url}: no address')
    a = v.get('address', {})
    for k in ('streetAddress', 'postalCode', 'addressLocality'):
        if k in a:
            check(norm(a[k]) in vis, f'{url}: address {k} {a[k]!r} not visible')
    if 'telephone' in v:
        check(digits(v['telephone']) in vis_digits, f'{url}: telephone not visible')
    if 'email' in v:
        check(v['email'] in vis, f'{url}: email not visible')
    for s in v.get('sameAs', []):
        check(f'href="{html.escape(s)}"' in b or f'href="{s}"' in b, f'{url}: sameAs {s} not linked on the page')
    if 'priceRange' in v:
        for amt in re.findall(r'£[\d.,]+', v['priceRange']):
            check(amt in vis, f'{url}: priceRange amount {amt} not visible')
    if 'description' in v:
        check(norm(v['description']) in vis, f'{url}: description not visible verbatim')
    if 'geo' in v:
        check('google.com/maps/dir/' in b, f'{url}: geo given for a pin without Directions (approximate pin)')
    if 'openingHours' in v:
        check('Open times' in vis, f'{url}: openingHours but no Open times on the page')
    items = crumbs[0].get('itemListElement', []) if crumbs else []
    check([i.get('position') for i in items] == list(range(1, len(items) + 1)), f'{url}: breadcrumb positions not 1..n')
    nav = re.search(r'<nav class="ds-crumb"[^>]*>(.*?)</nav>', b, re.S)
    navt = norm(re.sub(r'<[^>]+>', ' ', nav.group(1))) if nav else ''
    for i in items:
        check(norm(i.get('name')) in navt, f'{url}: breadcrumb {i.get("name")!r} not in the visible breadcrumb')
    # Readable without JavaScript: the main content is in the raw HTML.
    check('class="ds-summary"' in b, f'{url}: no summary line')
    m = re.search(r'<p class="ds-trust"><span>(.*?)</span></p>', b, re.S)
    if check(m is not None, f'{url}: no "Checked on" line'):
        t = norm(re.sub(r'<[^>]+>', '', m.group(1)))
        check(re.match(r'(Checked on|Confirmed in writing by the \w+ on) \d{1,2} [A-Z][a-z]+ 20\d\d', t), f'{url}: checked line reads {t!r}')
        if t.startswith('Checked on'):
            check('<a href="http' in m.group(1), f'{url}: checked line does not link its source')
    check('data-ds="key-facts"' in b, f'{url}: Key facts box (data-ds="key-facts") missing from raw HTML')
    for lab, val in re.findall(r'((?:Course|Slope) rating)</dt><dd>([^<]*)</dd>', b):
        check(not val.strip().endswith('.'), f'{url}: {lab} printed as {val!r}')
    if not ARGS.weather_live:
        check('open-meteo' not in b.lower(), f'{url}: calls / credits Open-Meteo while live weather is off')
    for wl in re.findall(r'data-ds="weather-link".*?href="([^"]+)"', b, re.S):
        # 0.3.6: 9-character geohash for a shown pin; 5 (a ~5 km area) for a hidden, unchecked Northern Ireland pin
        check(re.match(r'https://weather\.metoffice\.gov\.uk/forecast/[0-9b-hjkmnp-z]{9}$', wl) or ('ds-nopin' in b and re.match(r'https://weather\.metoffice\.gov\.uk/forecast/[0-9b-hjkmnp-z]{5}$', wl)), f'{url}: weather link {wl!r}')


def check_hub(url, b, min_listings):
    lds = check_ld_generic(url, b)
    faqs = [d for d in lds if d.get('@type') == 'FAQPage']
    section = 'class="ds-faq"' in b
    check(len(faqs) <= 1, f'{url}: {len(faqs)} FAQPage blocks')
    check(bool(faqs) == section, f'{url}: FAQPage JSON-LD and visible Q&A section disagree (json {bool(faqs)}, html {section})')
    cards = b.count('class="ds-row"')
    cm = re.search(r'id="ds-loc-count"[^>]*><b>([\d,]+)', b)
    total = int(cm.group(1).replace(',', '')) if cm else cards
    if total < min_listings:
        check(not faqs and not section, f'{url}: thin page ({total} listings) has FAQs')
    if total:
        check(cards > 0, f'{url}: no listing cards in the raw HTML')
    if faqs:
        vis = visible_text(b)
        for q in faqs[0].get('mainEntity', []):
            check(norm(q.get('name')) in vis, f'{url}: FAQ question not visible: {q.get("name")!r}')
            check(norm(q.get('acceptedAnswer', {}).get('text')) in vis, f'{url}: FAQ answer not visible: {q.get("acceptedAnswer", {}).get("text")!r}')
    return bool(faqs)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--base', default='http://localhost:8083')
    ap.add_argument('--wp', default='', help='wp-cli command to list listing URLs (else crawl /places/)')
    ap.add_argument('--extra', nargs='*', default=[], help='extra county / town hub paths')
    ap.add_argument('--guide', nargs='*', default=[], help='slug=N: guide must be live with N listings')
    ap.add_argument('--guide-missing', nargs='*', default=[], help='slug: guide must 404')
    ap.add_argument('--expect-faq', nargs='*', default=[], help='hub paths that must have FAQs')
    ap.add_argument('--thin-min', type=int, default=3)
    ap.add_argument('--weather-live', action='store_true', help='live weather approved and on (skip the Open-Meteo check)')
    a = ap.parse_args()
    global ARGS
    ARGS = a
    base = a.base.rstrip('/')

    # Listing URLs
    urls = []
    if a.wp:
        out = subprocess.run(a.wp + ' post list --post_type=gd_place --post_status=publish --field=url', shell=True, capture_output=True, text=True).stdout
        urls = [u.strip() for u in out.split() if u.startswith('http')]
    else:
        seen, todo = set(), [base + '/places/']
        while todo:
            p = todo.pop()
            if p in seen:
                continue
            seen.add(p)
            _, _, b = fetch(p)
            urls += re.findall(r'class="ds-rlink" href="([^"]+)"', b)
            todo += [u for u in re.findall(r'href="(' + re.escape(base) + r'/places/page/\d+/)"', b) if u not in seen]
    urls = sorted(set(urls))
    print(f'{len(urls)} listing pages')
    for u in urls:
        st, _, b = fetch(u)
        if check(st == 200, f'{u}: HTTP {st}'):
            check_listing(u, b)

    # Hubs: every county of every nation + extras
    hubs = set(base + p if p.startswith('/') else p for p in a.extra)
    for c in ('england', 'wales', 'scotland', 'northern-ireland'):
        st, _, b = fetch(f'{base}/location/{c}/')
        check_ld_generic(f'{base}/location/{c}/', b)
        hubs |= set(re.findall(r'href="(' + re.escape(base) + r'/location/' + c + r'/[^/"]+/)"', b))
    nfaq = 0
    for h in sorted(hubs):
        st, _, b = fetch(h)
        if check(st == 200, f'{h}: HTTP {st}'):
            nfaq += check_hub(h, b, a.thin_min)
    for p in a.expect_faq:
        st, _, b = fetch(base + p)
        check('class="ds-faq"' in b, f'{p}: expected questions and answers')
    print(f'{len(hubs)} county / town pages, {nfaq} with FAQs')

    # Other pages: JSON-LD sanity only
    for p in ('/', '/places/', '/places/category/golf-courses/', '/places/category/driving-ranges/', '/places/category/crazy-mini-adventure-golf/'):
        st, _, b = fetch(base + p)
        check_ld_generic(base + p, b)
        if p == '/':
            check(re.search(r"<meta name=.robots. content=.[^>]*noindex", b) is not None, 'home page is not noindex (site must stay noindex until launch)')

    # robots.txt
    st, hd, rb = fetch(base + '/robots.txt')
    check(st == 200 and 'text/plain' in (hd.get('Content-Type') or ''), f'robots.txt HTTP {st} {hd.get("Content-Type")}')
    rp = urllib.robotparser.RobotFileParser()
    rp.parse(rb.splitlines())
    for bot in ALLOWED_BOTS:
        check(rp.can_fetch(bot, base + '/places/'), f'robots.txt blocks {bot}')
        check(not rp.can_fetch(bot, base + '/wp-admin/'), f'robots.txt lets {bot} into /wp-admin/')
    for bot in BLOCKED_BOTS:
        check(not rp.can_fetch(bot, base + '/places/'), f'robots.txt allows {bot}')
    check(rp.can_fetch('SomeOtherBot', base + '/places/'), 'robots.txt blocks other bots (should only block the listed ones)')
    lines = [l for l in rb.strip().splitlines() if l.strip()]
    check(lines and lines[-1].startswith('Sitemap: '), 'robots.txt: Sitemap line is not last')

    # llms.txt
    st, hd, lb = fetch(base + '/llms.txt')
    check(st == 200 and 'text/plain' in (hd.get('Content-Type') or ''), f'llms.txt HTTP {st} {hd.get("Content-Type")}')
    for s in ('# ', '## How facts are checked', '## Data sources and licences', '## Main pages', 'Checked on'):
        check(s in lb, f'llms.txt has no {s!r}')

    # Guides
    for g in a.guide:
        slug, n = g.split('=')
        st, _, b = fetch(f'{base}/guides/{slug}/')
        if check(st == 200, f'guide {slug}: HTTP {st}'):
            cards = b.count('class="ds-row"')
            check(cards == int(n), f'guide {slug}: {cards} cards, want {n}')
            lds = check_ld_generic(f'guide {slug}', b)
            il = [x for d in lds for x in walk(d) if x.get('@type') == 'ItemList']
            check(il and il[0].get('numberOfItems') == int(n), f'guide {slug}: ItemList numberOfItems != {n}')
    for slug in a.guide_missing:
        st, _, b = fetch(f'{base}/guides/{slug}/')
        check(st == 404, f'guide {slug}: HTTP {st}, want 404 (not enough verified listings)')

    print(f'{passes} checks passed, {len(fails)} failed')
    for f in fails[:200]:
        print('FAIL', f)
    sys.exit(1 if fails else 0)


if __name__ == '__main__':
    main()
