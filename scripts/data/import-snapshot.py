#!/usr/bin/env python3
"""Build a read-only import snapshot of the fact-checked golf listings (pilot + batches 01-25) for the LOCAL test site.

Reads (never writes) /workspace/golf/pilot, /workspace/golf/batches/batch-NN and /workspace/golf/master.
Writes /workspace/golf/import/snapshot-<YYYYmmdd-HHMM>/:
  source/    copies of the reference files that decide what is listed (master, redirects, allowlists, review queues,
             GolfNow flags, per-venue outcome index) - with sha256 in MANIFEST.txt
  listings-checked.csv   only the listing rows that passed review and are merged (checked_in) in the master
  venues.jsonl           one WordPress listing per venue (club), ready for scripts/data/import-listings.php
  skipped.csv            every listing row / venue left out, with the reason
  SUMMARY.md
Rules (plan decisions): outcome-only / kept-for-review / merged (id-redirects) / not checked_in / possible or confirmed
closure / compromised sites (39) / unresolved duplicate or wrong-website review rows are skipped. Booking links only
for approved hosts (config booking.hosts + decisions 18/32 + the club's own domain), present in the batch allowlist
file, never GolfNow (16/32). NI pins: sportni_checked only for HIGH NI rows (52); other NI pins stay hidden (theme
strict rule). OSM (ODbL) coordinates are never used: such rows get the OS Code-Point Open centre of the official GB
postcode (pin_source 'postcode'), or are skipped when there is none.
  python3 scripts/data/import-snapshot.py [--out DIR]
"""
import argparse, csv, glob, hashlib, json, os, re, shutil, sys, time, collections

G = '/workspace/golf'
ap = argparse.ArgumentParser()
ap.add_argument('--out', default='')
ap.add_argument('--batches', default='1-25')
a = ap.parse_args()
lo, hi = map(int, a.batches.split('-'))
stamp = time.strftime('%Y%m%d-%H%M')
OUT = a.out or f'{G}/import/snapshot-{stamp}'
if os.path.exists(OUT):
    sys.exit(f'exists: {OUT}')
SRC = f'{OUT}/source'
os.makedirs(SRC)
csv.field_size_limit(10**8)

def copy(p, name=None):
    """Copy a reference file into the snapshot (stable read: size+mtime unchanged around the copy)."""
    for _ in range(5):
        st = os.stat(p)
        d = f'{SRC}/{name or os.path.basename(p)}'
        shutil.copyfile(p, d)
        st2 = os.stat(p)
        if (st.st_size, st.st_mtime) == (st2.st_size, st2.st_mtime):
            return d
        time.sleep(2)
    sys.exit(f'{p} keeps changing; try again later')

def rd(p):
    return list(csv.DictReader(open(p, newline='', encoding='utf-8')))

# ---- master (copied first, then read from the copy) ----
M = {r['master_id']: r for r in rd(copy(f'{G}/master/master-courses.csv'))}
RED = {r['dropped_id']: r['kept_id'] for r in rd(copy(f'{G}/master/id-redirects.csv'))}

# ---- config hosts (theme) + decisions 18 / 32 ----
cfg = open(f'{G}/repo/theme/dir-starter-child/directory-config.php', encoding='utf-8').read()
m = re.search(r"'hosts'\s*=>\s*array\((.*?)\),", cfg, re.S)
HOSTS = set(re.findall(r"'([a-z0-9.\-]+)'", m.group(1))) if m else set()
# 0.3.9: decisions 18 / 32 hosts now live in directory-config.php booking.hosts (the local mu-plugin is retired).
if not {'e-s-p.com', 'golf.charthampark.com'} <= HOSTS:
    sys.exit('booking.hosts in directory-config.php is missing the decision 18/32 hosts')
# Compromised / taken-over sites named in the batch reports (decision 39): nothing from them is ever listed.
# Newport (Isle of Wight) is matched by its taken-over domain only, so Newport Golf Club in Gwent (own clean site,
# newportgolfclub.org.uk, batch 27) is not caught by the name.
HACKED = ['renishaw', 'charnock richard', 'sawdon pines', 'weston turville', 'newportgolfclub.co.uk', 'cullen links',
          'sapey', 'millport', "dragon's tooth", 'dragons tooth', 'strathpeffer', 'brecon golf', 'rhosgoch',
          'bright castle', 'rusper', 'archerfield']
BLOCK = re.compile(r'clos|duplicate|dup\b|site integrity|website not official|website not venue|belongs to another|'
                   r'wrong website|website placeholder|website parked|no golf on official|^private', re.I)

def host(u):
    h = re.sub(r'^www\.', '', (re.sub(r'^[a-z]+://', '', (u or '').strip().lower()).split('/')[0]).split(':')[0])
    return h
def host_ok(h, site):
    if not h or 'golfnow' in h:
        return False
    wd = host(site)
    if wd and (h == wd or h.endswith('.' + wd)):
        return True
    return any(h == x or h.endswith('.' + x) for x in HOSTS)

# ---- batch + pilot inputs ----
rows, outcome, allow, rq, gnow, files = [], {}, {}, collections.defaultdict(list), set(), []
for n in range(lo, hi + 1):
    b = f'{G}/batches/batch-{n:02d}'
    bn = f'batch-{n:02d}'
    if not os.path.exists(f'{b}/{bn}-listings.csv'):
        continue                      # 0.3.11: a retry batch with no listings (e.g. batch-24)
    L = rd(f'{b}/{bn}-listings.csv'); files.append(f'{b}/{bn}-listings.csv')
    for r in L:
        r['_batch'] = bn
    if os.path.exists(f'{b}/CORRECTIONS'):
        # 0.3.11 correction batch: its rows replace earlier rows with the same listing_id, and earlier outcome-only
        # records for those ids no longer apply (the official site has now been read).
        ids = {r['listing_id'] for r in L}
        rows = [r for r in rows if r['listing_id'] not in ids]
        # 0.3.12: also the club_id (group id): an earlier outcome-only record can be keyed by the venue group
        for i in ids | {r['master_id'] for r in L} | {r['club_id'] for r in L if r.get('club_id')}:
            outcome.pop(i, None)
    rows += L
    for f in glob.glob(f'{b}/records/*.json'):
        d = json.load(open(f))
        if 'outcome' in d:
            outcome[d['id']] = 'outcome-only / kept for review: ' + str(d['outcome'])[:160]
        elif 'merge_into' in d:
            outcome[d['id']] = 'merged into ' + str(d['merge_into'])
    for q in rd(copy(f'{b}/review-queue.csv', f'{bn}-review-queue.csv')):
        rq[q['master_id']].append(q['issue'].strip())
    if os.path.exists(f'{b}/review-resolved.csv'):
        # 0.3.11: review rows answered later (master_id + issue text), with the resolution kept in the file
        for x in rd(copy(f'{b}/review-resolved.csv', f'{bn}-review-resolved.csv')):
            rq[x['master_id']] = [i for i in rq[x['master_id']] if x['issue_contains'].lower() not in i.lower()]
    for x in rd(copy(f'{b}/booking-allowlist-{bn}.csv')):
        allow[(x['master_id'], x['booking_url'].strip())] = x
    if os.path.exists(f'{b}/golfnow-flags.csv'):
        for x in rd(copy(f'{b}/golfnow-flags.csv', f'{bn}-golfnow-flags.csv')):
            gnow.add(x['master_id'])
# pilot: older column layout, mapped to the batch layout
P = rd(f'{G}/pilot/pilot-listings.csv'); files.append(f'{G}/pilot/pilot-listings.csv')
for x in rd(copy(f'{G}/pilot/booking-allowlist-suggested.csv', 'pilot-booking-allowlist-suggested.csv')):
    allow[(x['master_id'], x['booking_url'].strip())] = x
# 0.3.9 links backfill for batches 1-9 (built before the links_wording column): the club's own words from the saved
# official pages, checked by hand (/workspace/golf/batches/links-backfill/). Only fills a blank links_wording.
LB = f'{G}/batches/links-backfill/links-backfill-b01-09.csv'
if os.path.exists(LB):
    lbm = {x['master_id']: x['links_wording'] for x in rd(copy(LB))}
    for r in rows:
        if not r.get('links_wording') and r['master_id'] in lbm:
            r['links_wording'] = lbm[r['master_id']]
TYPES = ['parkland', 'heathland', 'moorland', 'downland', 'clifftop']
def tidy_covers(c, season=''):
    """0.3.9: tidy a green_fee_from_covers note without changing its meaning: one space, no repeated comma piece (or a
    piece already inside an earlier one), no quoted 'From £40' echo of the price. When the note is still longer than the
    theme shows (60 chars), pieces that repeat the price_season label are dropped (the season is printed beside it)."""
    c = re.sub(r'\s+', ' ', (c or '')).strip().strip(',;').strip()
    if not c:
        return ''
    key = lambda x: re.sub(r'[^a-z0-9£]+', ' ', x.lower()).strip()
    out = []
    for x in [x.strip() for x in c.split(',')]:
        k = key(x)
        if not k or re.fullmatch(r"from £\s*[\d.]+", k) or any(k == key(o) or (len(k) > 3 and k in key(o)) for o in out):
            continue
        out = [o for o in out if not (len(key(o)) > 3 and key(o) in k)]   # a later piece that contains an earlier one wins
        out.append(x)
    t = ', '.join(out)
    if len(t) > 60 and season:
        sk = key(season)
        keep = [x for x in out if not (key(x) and key(x) in sk)]
        if keep:
            t = ', '.join(keep)
    return t

def links_ok(w):
    w = (w or '').lower()
    return 'links' in w and not re.search(r'links[- ]?(like|style)|inland links', w)
for p in P:
    r = {k: p.get(k, '') for k in rows[0].keys()}
    r.update(listing_id=p['listing_id'], master_id=p['master_id'], _batch='pilot', club_id=M.get(p['master_id'], {}).get('club_id', ''))
    pm = p['pin_method']
    r['pin_source'] = ('sportni_checked' if pm.startswith('sportni_checked') else
                       'os_access_point' if pm.startswith('os_access_point (OGL), checked') else
                       'postcode' if pm == 'postcode' else 'manual_review' if pm in ('manual_review', 'activeplaces_ni (OGL)') else 'master_pin')
    r['green_fee_weekday'], r['green_fee_weekend'] = p['gf_weekday'], p['gf_weekend']
    r['green_fee_twilight'], r['green_fee_9'], r['green_fee_junior'] = p['gf_twilight'], p['gf_9'], p['gf_junior']
    r['prices_checked'] = p['price_date']
    r['hire'] = ','.join(k for k, f in (('buggies', 'buggy_hire'), ('trolleys', 'trolley_hire'), ('clubs', 'club_hire')) if p[f] == 'yes')
    r['practice'] = ','.join(([('range_bays')] if p['driving_range'] == 'yes' else []) + (['practice_ground'] if p['practice_area'] == 'yes' else []))
    r['simulators'] = p['simulators']; r['disabled_access'] = p['disabled_access']
    r['visitor_rules'] = p['handicap_wording']
    r['links_wording'] = p['course_type_words'] if links_ok(p['course_type_words']) else ''
    r['_types'] = ','.join(t for t in TYPES if re.search(r'\b' + t + r'\b', p['course_type_words'].lower()))
    r['course_status'] = p['course_status']
    rows.append(r)
for f in files:
    pass

# ---- Code-Point Open (OGL, GB) for postcode pins ----
CP = {}
need = {re.sub(r'\s', '', r['postcode'].upper()) for r in rows if r.get('postcode')}
try:
    from pyproj import Transformer
    tr = Transformer.from_crs('EPSG:27700', 'EPSG:4326', always_xy=True)
    for f in glob.glob(f'{G}/master/sources/os/codepo/Data/CSV/*.csv'):
        for c in csv.reader(open(f)):
            k = c[0].replace(' ', '')
            if k in need and c[2] not in ('0', ''):
                lon_, lat_ = tr.transform(float(c[2]), float(c[3]))
                CP[k] = (round(lat_, 6), round(lon_, 6))
except Exception as e:  # noqa
    print('Code-Point lookup unavailable:', e)

# ---- filter ----
skipped, keep = [], []
# ---- 0.3.10 venue town: the town in the club's own address line, not the OS nearest settlement ----
# Rule (decided 9 Oct, Damon may object): read the checked address from the end, skip postcode / county / nation parts,
# and take the first part that is a town or village in the theme's place list (inc/data/uk-towns-osm.php, same nation)
# with a centre within TOWN_MI miles of the venue pin. That is the town the club itself gives (normally its post town:
# Haydock Park "..., Newton-le-Willows" -> Newton-le-Willows, not Golborne; Alder Root "..., Winwick, Warrington" ->
# Warrington). No such part -> the old nearest-settlement name. Royal Mail post towns (PAF) are not open data, so the
# postcode's post town is not used.
TOWN_MI = 12
TOWN_ALIAS = {'thornton cleveleys': 'cleveleys', 'wootton bassett': 'royal wootton bassett'}
def tnorm(x):
    x = re.sub(r"[\u2019'.]", '', (x or '').lower()).replace('&', ' and ')
    x = re.sub(r'[^a-z0-9]+', ' ', x).strip()
    x = re.sub(r'^saint ', 'st ', x)
    return TOWN_ALIAS.get(x, x)
def load_towns():
    import subprocess
    php = ('define("ABSPATH","/"); $t = include "' + os.path.dirname(os.path.abspath(__file__)) +
           '/../../theme/dir-starter-child/inc/data/uk-towns-osm.php"; echo json_encode($t["p"]);')
    rows = json.loads(subprocess.check_output(['php', '-r', php]))
    by = collections.defaultdict(list); cty = set()
    for r in rows:
        by[(r[3], tnorm(r[0]))].append(r); cty.add(tnorm(r[2]))
    return by, cty
TOWNS, TOWN_CTY = load_towns()
# 0.3.31 (Damon, 19 Oct 2026): island venues show their Royal Mail post town, not a mainland town. On the Scottish
# islands the post town is the island itself ("Lamlash, Isle of Arran KA27 8JU" -> Isle of Arran), so an "Isle of X" /
# "Isles of X" part in the club's own address line wins. Islands that are their own council area keep their real towns
# (Isle of Wight: Cowes, Ryde; Anglesey: Holyhead), and "Isle of" places that are not post towns (Purbeck, Wedmore,
# Seil -> Oban, Sheppey) are not used: only the island post towns below. Per-venue answers (no island in the address)
# come from master/overrides/venue-town-overrides.csv (club_id, town, source, date, note), which win over both.
ISLAND_POST_TOWNS = {'isle of arran', 'isle of bute', 'isle of cumbrae', 'isle of mull', 'isle of iona', 'isle of tiree',
                     'isle of coll', 'isle of colonsay', 'isle of islay', 'isle of jura', 'isle of gigha', 'isle of skye',
                     'isle of raasay', 'isle of eigg', 'isle of rum', 'isle of canna', 'isle of muck', 'isle of lewis',
                     'isle of harris', 'isle of scalpay', 'isle of north uist', 'isle of benbecula', 'isle of south uist',
                     'isle of barra', 'isles of scilly'}
def island_town(addr):
    for part in reversed([x.strip() for x in (addr or '').split(',') if x.strip()]):
        part = re.sub(r'\s+[A-Za-z]{1,2}\d[A-Za-z\d]?\s*\d[A-Za-z]{2}$', '', part).strip()  # "Isle of Arran KA27 8DY"
        mm = re.fullmatch(r'(?i)(isles?) of ([a-z][a-z \'-]*)', part)
        if mm and tnorm(part) in ISLAND_POST_TOWNS:
            return mm.group(1).capitalize() + ' of ' + ' '.join(w[:1].upper() + w[1:] for w in mm.group(2).split()), part
    return '', ''
TOWN_OVR = {}
if os.path.exists(f'{G}/master/overrides/venue-town-overrides.csv'):
    TOWN_OVR = {r['club_id']: r['town'] for r in csv.DictReader(open(f'{G}/master/overrides/venue-town-overrides.csv', encoding='utf-8')) if r.get('town')}
NATION_WORDS = {'uk', 'united kingdom', 'great britain', 'gb', 'england', 'scotland', 'wales', 'northern ireland', 'n ireland', 'ni'}
def mi(a1, o1, a2, o2):
    import math
    r = math.pi / 180
    h = math.sin((a2 - a1) * r / 2) ** 2 + math.cos(a1 * r) * math.cos(a2 * r) * math.sin((o2 - o1) * r / 2) ** 2
    return 3958.8 * 2 * math.asin(min(1, math.sqrt(h)))
def address_town(addr, nation, county, lat, lon):
    """(town name, address part) from the club's address line, or ('', '')."""
    if lat in (None, '') or lon in (None, ''):
        return '', ''
    lat, lon = float(lat), float(lon)
    skip_ = NATION_WORDS  # a county part that is also a town near the pin ("..., Brancepeth, Durham") is that town
    # the last part is the council area's own name ("..., Penmaenmawr, Conwy"): an earlier town (not village) wins
    cnames = {tnorm(x) for x in re.split(r' - |/', county or '')} | {tnorm(re.sub(r'^(County|City of) ', '', county or ''))}
    found = []
    for part in reversed([x.strip() for x in (addr or '').split(',') if x.strip()]):
        n = tnorm(part)
        if not n or re.fullmatch(r'[a-z]{1,2}\d[a-z\d]?( ?\d[a-z]{2})?', n.replace(' ', '')) or n in skip_:
            continue
        n2 = re.sub(r'^(co|county) ', '', n)
        if n2 != n and n2 in TOWN_CTY:
            continue
        best = None
        for r in TOWNS.get((nation, n), []):
            d = mi(lat, lon, r[4], r[5])
            if d <= TOWN_MI and (best is None or d < best[0]):
                best = (d, r[0], r[1])
        if best:
            found.append((best[1], part, best[2], n in cnames))
            if not found[0][3]:
                break
        if n in TOWN_CTY:
            continue
    if found:
        if found[0][3]:
            for f in found[1:]:
                if f[2] >= 3:
                    return f[0], f[1]
        return found[0][0], found[0][1]
    return '', ''
town_changes = []

def skip(r, why):
    skipped.append({'batch': r['_batch'], 'listing_id': r['listing_id'], 'master_id': r['master_id'], 'club_id': r.get('club_id', ''),
                    'name': (r.get('club_name') or M.get(r['master_id'], {}).get('name_working', ''))[:80], 'course': r.get('course_name', ''), 'reason': why})
seen = set()
for r in rows:
    mid = r['master_id']; m = M.get(mid)
    cid = (m or {}).get('club_id') or r.get('club_id') or mid
    r['club_id'] = RED.get(cid, cid)
    if r['listing_id'] in seen:
        skip(r, 'listing row repeated in a later file'); continue
    if mid in RED:
        skip(r, f'merged duplicate (id-redirects -> {RED[mid]})'); continue
    if not m:
        skip(r, 'not in the master'); continue
    if not m['checked_in']:
        skip(r, 'not confirmed in the master (checked_in blank)'); continue
    oc = outcome.get(mid) or outcome.get(r['club_id'])
    if oc:
        skip(r, oc); continue
    if not r.get('club_name'):
        skip(r, 'no confirmed name (set aside for review, decision 49)'); continue
    st = (r.get('course_status') or '').lower()
    if 'closed' in st and not st.startswith('open'):
        skip(r, 'closed (official site)'); continue
    if 'possible_closure' in m['needs_manual'] or re.search(r'closed', m['status_hint']) and not m['status_hint'].startswith('open'):
        skip(r, 'possible closure: hidden pending review (decision 35)'); continue
    nm = (r['club_name'] + ' ' + r.get('website', '')).lower()
    if any(h in nm for h in HACKED):
        skip(r, 'compromised site (decision 39)'); continue
    bl = [i for i in rq.get(mid, []) + (rq.get(r['club_id'], []) if r['club_id'] != mid else []) if BLOCK.search(i)]
    if bl:
        skip(r, 'review queue: ' + '; '.join(sorted(set(bl)))[:150]); continue
    seen.add(r['listing_id'])
    keep.append(r)

# ---- venues ----
def num(v):
    v = re.sub(r'[£,\s]', '', v or '')
    return v if re.fullmatch(r'\d+(\.\d+)?', v) and 0 < float(v) < 1000 else ''
KIND = {'golf course': 'golf-courses', 'par 3 / pitch and putt': 'par-3', 'driving range only': 'driving-ranges',
        'footgolf': 'footgolf', 'adventure golf': 'crazy-mini-adventure-golf', 'crazy / mini golf': 'crazy-mini-adventure-golf'}
PRICE = {'driving-ranges': 'range', 'footgolf': 'footgolf', 'crazy-mini-adventure-golf': 'crazy'}
ACC = {'visitors_welcome': 'visitors_welcome', 'pay_and_play': 'pay_and_play', 'visitors_some_days': 'visitors_some_days',
       'members_guests_only': 'members_guests', 'members_guests': 'members_guests', 'members_only': 'members_only', 'guests_only': 'guests_only'}
HCP = {'yes': 'required', 'required': 'required', 'not required': 'not_required', 'not_required': 'not_required', 'no': 'not_required', 'weekends': 'weekends'}
by = collections.OrderedDict()
for r in keep:
    by.setdefault(r['club_id'], []).append(r)
venues, vskip = [], []
for cid, rs in by.items():
    rs.sort(key=lambda r: (r['listing_id'] != cid, r['master_id'] != cid, r['listing_id']))
    p = rs[0]; m = M[p['master_id']]
    nation = m['nation']; ni = nation == 'Northern Ireland'
    vt = m['venue_type']
    cats = []
    for r in rs:
        c = KIND.get(M[r['master_id']]['venue_type'])
        if c and c not in cats:
            cats.append(c)
    if not cats:
        if any(r.get('holes') for r in rs):
            cats = ['golf-courses']
        else:
            for r in rs: skip(r, f'venue type unknown ({vt or "blank"}) and no holes confirmed')
            continue
    lw = next((r.get('links_wording') for r in rs if links_ok(r.get('links_wording'))), '')
    if lw and 'links' not in cats:
        cats.append('links')
    for t in (p.get('_types') or '').split(','):
        if t and t not in cats:
            cats.append(t)
    # pin
    ps, lat, lon, note = p.get('pin_source', ''), p.get('lat', ''), p.get('lon', ''), ''
    mps = m['pin_source']
    pc = re.sub(r'\s', '', (p.get('postcode') or '').upper())
    if ps == 'sportni_checked' and not (ni and (p.get('pin_confidence') == 'HIGH' or m['pin_confidence'] == 'HIGH')):
        ps = 'manual_review'
    if ps == 'os_access_point' and ni:
        ps = 'manual_review'
    if ps in ('sportni_checked', 'os_access_point') and lat:
        pin = ps
    elif ps == 'postcode' and lat:
        pin = 'postcode'
    elif lat and not mps.startswith('OSM') and (ps in ('master_pin', 'manual_review', '') ):
        pin = ''                             # OS / Sport NI open-data pin, not checked: approximate (hidden in NI)
    else:
        lat = lon = ''
        pin = ''
    if not lat:
        if pc in CP and not ni:
            lat, lon = CP[pc]; pin = 'postcode'; note = 'pin from OS Code-Point Open (official postcode centre)'
        elif ni and not mps.startswith('OSM') and m['lat']:
            lat, lon, pin = m['lat'], m['lon'], ''     # Sport NI / OSNI open data, hidden by the strict NI rule
        else:
            for r in rs: skip(r, 'no lawful pin (only an OSM lead and no GB official postcode)')
            continue
    # courses
    courses = []
    for r in rs:
        nm = r.get('course_name') or ''
        courses.append({'name': nm, 'holes': re.sub(r'\D', '', r.get('holes') or ''), 'par': r.get('par', ''), 'yardage': r.get('yardage', ''),
                        'fee': num(r.get('green_fee_from'))})
    holes = []
    for c in courses:
        if c['holes'] and c['holes'] not in holes:
            holes.append(c['holes'])
    cn = [c['name'] for c in courses if c['name']]
    pcn = [x.strip() for x in (p.get('course_names') or '').split(';') if x.strip()]
    names = pcn if len(pcn) > len(cn) else cn
    cf = []
    for line in re.split(r';\s*(?=[^|;]+\|)', p.get('course_fees') or ''):
        q = [x.strip() for x in line.split('|')]
        if len(q) >= 2 and num(q[1].replace('from', '')):
            cf.append(' | '.join([q[0], num(q[1].replace('from', ''))] + ([q[2]] if len(q) > 2 and q[2] else [])))
    if len(rs) > 1 and not cf:
        cf = [f"{c['name'] or 'Main course'} | {c['fee']}" + (f" | {p.get('price_season')}" if p.get('price_season') else '') for c in courses if c['fee'] and c['name']]
    fees = [float(c['fee']) for c in courses if c['fee']]
    gff = num(p.get('green_fee_from')) or (('%g' % min(fees)) if fees else '')
    f = {
        'access_type': ACC.get(p.get('access_type', ''), ''),
        'course_status': 'open',
        'county': m['county'], 'club_or_owner': p.get('club_or_owner', ''),
        'holes': ','.join(holes), 'course_count': str(max(len(names), len(rs))) if (len(names) > 1 or len(rs) > 1) else (p.get('course_count') or ''),
        'course_names': '\n'.join(names) if len(names) > 1 else '',
        'par': courses[0]['par'] if len(rs) == 1 else '', 'yardage': courses[0]['yardage'] if len(rs) == 1 else '',
        'links_wording': lw,
        'handicap_certificate': HCP.get((p.get('handicap_certificate') or '').lower(), ''),
        'handicap_limit': p.get('handicap_limit', ''), 'dress_code': p.get('dress_code', ''),
        'visitor_times': p.get('visitor_times', ''), 'visitor_rules': p.get('visitor_rules', ''),
        'green_fee_from': gff, 'green_fee_from_covers': tidy_covers(p.get('green_fee_from_covers', ''), p.get('price_season', '')) if gff else '',
        'course_fees': '\n'.join(cf) if len(rs) > 1 or len(names) > 1 else '',
        'green_fee_weekday': num(p.get('green_fee_weekday')), 'green_fee_weekend': num(p.get('green_fee_weekend')),
        'green_fee_9': num(p.get('green_fee_9')), 'green_fee_twilight': num(p.get('green_fee_twilight')),
        'green_fee_junior': num(p.get('green_fee_junior')),
        'price_notes': p.get('price_notes', ''), 'price_season': p.get('price_season', ''), 'prices_checked': p.get('prices_checked', ''),
        'hire': ','.join(dict.fromkeys(x for x in ('trolleys' if 'trolley' in h else h for h in (p.get('hire') or '').replace(' ', '').split(',')) if x in ('buggies', 'buggies_conditions', 'trolleys', 'clubs'))),
        'hire_notes': p.get('hire_notes', ''),
        'practice': ','.join(x for x in (p.get('practice') or '').split(',') if x in ('range_bays', 'range_members', 'practice_ground', 'short_game')),
        'simulators': 'yes' if 'simulator' in (p.get('practice') or '') or p.get('simulators') == 'yes' else '',
        'pro_shop': 'yes' if p.get('pro_shop') == 'yes' else '', 'lessons': 'yes' if p.get('lessons') == 'yes' else '',
        'bar_food': 'yes' if p.get('bar_food') == 'yes' else '', 'accommodation': 'yes' if p.get('accommodation') == 'yes' else '',
        'disabled_access': 'yes' if p.get('disabled_access') == 'yes' else '',
        'par3_course': 'yes' if any(r.get('par3_course') == 'yes' for r in rs) else '',
        'footgolf': 'yes' if p.get('footgolf') == 'yes' else '', 'adventure_golf': 'yes' if p.get('adventure_golf') == 'yes' else '',
        'phone': p.get('phone', ''), 'email': p.get('email', ''), 'website': p.get('website', ''),
        'prices_url': p.get('prices_url', ''), 'open_hours': p.get('open_hours', ''), 'last_checked': p.get('last_checked', ''),
        'source_url': p.get('source_url') or p.get('website', ''), 'source_type': p.get('source_type') or 'official_site',
        'pin_source': pin,
        'research_notes': ' | '.join(x for x in [f"import {stamp} from {p['_batch']} ({', '.join(r['listing_id'] for r in rs)})", p.get('pin_note', ''), note, p.get('research_notes', '')] if x)[:3000],
    }
    if 'open (seasonal' in (p.get('course_status') or ''):
        f['open_hours'] = (f['open_hours'] + ' ' if f['open_hours'] else '') + p['course_status'][6:-1].capitalize() + '.'
    # non-golf venues: the "from" price is the activity price (config kinds.*.price)
    k0 = cats[0]
    if k0 in PRICE and gff:
        f[PRICE[k0] + '_price_from'] = gff; f[PRICE[k0] + '_price_unit'] = f['green_fee_from_covers']
        f['green_fee_from'] = f['green_fee_from_covers'] = ''
    # booking (decisions 16, 18, 32)
    bu = (p.get('booking_url') or '').strip(); book = ''
    if bu:
        if host_ok(host(bu), f['website']) and any((r['master_id'], bu) in allow for r in rs) and p['master_id'] not in gnow:
            book = bu
        else:
            skipped.append({'batch': p['_batch'], 'listing_id': p['listing_id'], 'master_id': p['master_id'], 'club_id': cid, 'name': p['club_name'],
                            'course': '', 'reason': f'booking link dropped (host {host(bu)} not approved or not in the batch allowlist); listing imported'})
    f['booking_url'] = book
    town0 = m['nearest_town'] or m['locality'] or m['council_area']
    # 0.3.11 (decided 9 Oct, Damon may object): on islands and in remote areas the OS 'nearest town' can be over 30 km
    # away and across the sea (Askernish -> Tobermory, Barra -> Tobermory, Gairloch -> Stornoway). Then the OS locality
    # within 5 km is used instead when the address gives no town.
    try:
        if float(m['nearest_town_m'] or 0) > 30000 and m['locality'] and float(m['locality_m'] or 1e9) <= 5000:
            town0 = m['locality']
    except ValueError:
        pass
    town, tpart = island_town(p.get('address'))
    if not town:
        town, tpart = address_town(p.get('address'), nation, m['county'], lat, lon)
    if cid in TOWN_OVR:
        town = TOWN_OVR[cid]
    if not town:
        town = town0
    elif tnorm(town) != tnorm(town0):
        town_changes.append({'club_id': cid, 'name': p['club_name'].strip(), 'old_town': town0, 'new_town': town, 'address': (p.get('address') or '').strip(), 'postcode': (p.get('postcode') or '').strip()})
    venues.append({'club_id': cid, 'batch': p['_batch'], 'master_ids': [r['master_id'] for r in rs], 'title': p['club_name'].strip(),
                   'nation': nation, 'region': m['county'], 'city': town, 'street': (p.get('address') or '').strip(), 'zip': (p.get('postcode') or '').strip(),
                   'lat': lat, 'lon': lon, 'cats': cats, 'venue_type': vt, 'fields': {k: v for k, v in f.items() if v not in (None, '')}})

# ---- write ----
cols = list(rows[0].keys())
with open(f'{OUT}/listings-checked.csv', 'w', newline='') as fh:
    w = csv.DictWriter(fh, cols, extrasaction='ignore', lineterminator='\n'); w.writeheader(); w.writerows(keep)
with open(f'{OUT}/venues.jsonl', 'w') as fh:
    for v in venues:
        fh.write(json.dumps(v, ensure_ascii=False) + '\n')
with open(f'{OUT}/skipped.csv', 'w', newline='') as fh:
    w = csv.DictWriter(fh, ['batch', 'listing_id', 'master_id', 'club_id', 'name', 'course', 'reason'], lineterminator='\n'); w.writeheader(); w.writerows(skipped)
with open(f'{OUT}/town-changes.csv', 'w', newline='') as fh:
    w = csv.DictWriter(fh, ['club_id', 'name', 'old_town', 'new_town', 'address', 'postcode'], lineterminator='\n'); w.writeheader(); w.writerows(town_changes)
print(f'venue towns from the address line differ from the nearest settlement for {len(town_changes)} venues (town-changes.csv)')
with open(f'{OUT}/MANIFEST.txt', 'w') as fh:
    for p in sorted(files + glob.glob(f'{SRC}/*')):
        fh.write(f"{hashlib.sha256(open(p, 'rb').read()).hexdigest()}  {p}\n")
rc = collections.Counter(re.sub(r'(:|\().*', '', s['reason']).strip() for s in skipped)
nc = collections.Counter(v['nation'] for v in venues)
cc = collections.Counter(c for v in venues for c in v['cats'])
pc_ = collections.Counter(v['fields'].get('pin_source', '(approximate)') for v in venues)
with open(f'{OUT}/SUMMARY.md', 'w') as fh:
    fh.write(f"# Import snapshot {stamp}\n\nSources: pilot + batches {lo:02d}-{hi:02d} (read only), master copied at {time.strftime('%H:%M')}.\n\n"
             f"- listing rows read: {len(rows)}; kept: {len(keep)}; venues: {len(venues)}\n- by nation: {dict(nc)}\n- categories: {dict(cc)}\n"
             f"- pins: {dict(pc_)}\n- booking links kept: {sum(1 for v in venues if v['fields'].get('booking_url'))}\n- skipped (rows / notes): {dict(rc)}\n")
for root, ds, fs in os.walk(OUT):
    for x in fs:
        os.chmod(os.path.join(root, x), 0o444)
print(open(f'{OUT}/SUMMARY.md').read()); print(OUT)
