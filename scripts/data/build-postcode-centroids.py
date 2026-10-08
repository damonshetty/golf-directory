#!/usr/bin/env python3
"""Rebuild theme/dir-starter-child/inc/data/uk-postcode-centroids.php (GB postcode district + sector centres).

Source (pick one; both are Open Government Licence v3.0 for Great Britain):
  A) ONS Postcode Directory (ONSPD) full CSV, from the ONS Open Geography Portal (search "ONSPD"). Columns used:
     pcds (postcode), lat, long, doterm (empty = live). Centres are the mean of live postcodes in each sector/district.
       python3 scripts/data/build-postcode-centroids.py --onspd ONSPD_AUG_2026_UK.csv
  B) Doogal's ready-made "postcode districts" and "postcode sectors" CSVs (https://www.doogal.co.uk/), built from ONSPD.
       python3 scripts/data/build-postcode-centroids.py --districts districts.csv --sectors sectors.csv

Northern Ireland (BT) postcodes are LEFT OUT by default: they are LPS data, not OGL, and commercial use needs a
licence from Land & Property Services. Only with the owner's yes AND an LPS licence (or a clearly non-commercial site):
  --include-ni   writes BT rows to a separate inc/data/ni-postcode-centroids.php (the theme loads it when present)
Output: about 3,000 districts and 11,000 sectors (~360 KB of PHP; opcache keeps it compiled).
"""
import argparse, csv, os, re, sys
from collections import defaultdict

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
DATA = os.path.join(ROOT, 'theme', 'dir-starter-child', 'inc', 'data')

def norm(pc):
    return re.sub(r'\s+', '', (pc or '').upper())

def split_pc(pc):
    """'OX29 7XX' -> ('OX29', 'OX297'); outward-only or bad -> (outward or '', '')."""
    z = norm(pc)
    m = re.fullmatch(r'([A-Z]{1,2}\d[A-Z\d]?)(\d)([A-Z]{2})?', z)
    if m:
        return m.group(1), m.group(1) + m.group(2)
    m = re.fullmatch(r'[A-Z]{1,2}\d[A-Z\d]?', z)
    return (z, '') if m else ('', '')

def col(row, *names):
    low = {k.lower().strip(): k for k in row}
    for n in names:
        if n in low:
            return row[low[n]]
    return ''

def from_onspd(path):
    acc_d, acc_s = defaultdict(lambda: [0.0, 0.0, 0]), defaultdict(lambda: [0.0, 0.0, 0])
    with open(path, newline='', encoding='utf-8-sig') as f:
        for r in csv.DictReader(f):
            if col(r, 'doterm').strip():
                continue  # terminated postcode
            try:
                la, lo = float(col(r, 'lat')), float(col(r, 'long'))
            except ValueError:
                continue
            if la > 90 or la == 0:  # ONSPD uses 99.999999 for "no grid reference"
                continue
            d, s = split_pc(col(r, 'pcds', 'pcd'))
            for key, acc in ((d, acc_d), (s, acc_s)):
                if key:
                    a = acc[key]; a[0] += la; a[1] += lo; a[2] += 1
    mk = lambda acc: {k: (round(v[0] / v[2], 4), round(v[1] / v[2], 4)) for k, v in acc.items() if v[2]}
    return mk(acc_d), mk(acc_s)

def from_doogal(dpath, spath):
    out = []
    for path in (dpath, spath):
        res = {}
        with open(path, newline='', encoding='utf-8-sig') as f:
            for r in csv.DictReader(f):
                key = norm(col(r, 'postcode', 'district', 'sector', 'postcode district', 'postcode sector'))
                if col(r, 'active').strip().lower() in ('no', 'false', '0'):
                    continue
                try:
                    res[key] = (round(float(col(r, 'latitude')), 4), round(float(col(r, 'longitude')), 4))
                except ValueError:
                    pass
        out.append(res)
    return out[0], out[1]

HEAD_GB = """<?php
/**
 * Great Britain postcode district and sector centres, for postcode search without calling an outside service.
 * Source: {src}.
 * Contains OS data © Crown copyright and database right; contains Royal Mail data © Royal Mail copyright and database right;
 * contains National Statistics data © Crown copyright and database right. Open Government Licence v3.0
 * (https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/).
 * Northern Ireland (BT) postcodes are deliberately NOT included: they are not under the OGL (LPS Intellectual Property;
 * commercial use needs a separate licence from Land & Property Services). See DATA-LICENCES.md at the repo root.
 * Built by scripts/data/build-postcode-centroids.py.
 * d = district (outward code) => [lat, lon]; s = sector (outward code + first inward digit, no space; active sectors only).
 * Loaded only when a postcode is searched (opcache keeps it compiled).
 */
defined( 'ABSPATH' ) || exit;
"""
HEAD_NI = """<?php
/**
 * Northern Ireland (BT) postcode district and sector centres. Source: {src}.
 * Contains LPS Intellectual Property © Crown copyright and database right. NOT Open Government Licence: commercial use
 * needs a licence from Land & Property Services (LPS). Only ship this file with that licence (or on a non-commercial
 * site) and with the owner's yes. Credit it on the Privacy page.
 */
defined( 'ABSPATH' ) || exit;
"""

def write(path, head, d, s):
    enc = lambda m: ','.join(f"'{k}'=>[{v[0]},{v[1]}]" for k, v in sorted(m.items()))
    with open(path, 'w', encoding='utf-8') as f:
        f.write(head + "return array( 'd' => array( " + enc(d) + " ), 's' => array( " + enc(s) + " ) );\n")
    print(f'wrote {path}: {len(d)} districts, {len(s)} sectors')

ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
ap.add_argument('--onspd'); ap.add_argument('--districts'); ap.add_argument('--sectors')
ap.add_argument('--include-ni', action='store_true')
ap.add_argument('--source-note', default='')
a = ap.parse_args()
if a.onspd:
    d, s = from_onspd(a.onspd); src = a.source_note or 'ONS Postcode Directory (' + os.path.basename(a.onspd) + ')'
elif a.districts and a.sectors:
    d, s = from_doogal(a.districts, a.sectors); src = a.source_note or 'Doogal postcode district / sector CSVs, built from the ONS Postcode Directory'
else:
    ap.error('give --onspd FILE, or --districts FILE --sectors FILE')
gb = lambda m: {k: v for k, v in m.items() if not k.startswith('BT')}
ni = lambda m: {k: v for k, v in m.items() if k.startswith('BT')}
write(os.path.join(DATA, 'uk-postcode-centroids.php'), HEAD_GB.format(src=src), gb(d), gb(s))
if a.include_ni:
    write(os.path.join(DATA, 'ni-postcode-centroids.php'), HEAD_NI.format(src=src), ni(d), ni(s))
else:
    print(f'left out {len(ni(d))} BT districts / {len(ni(s))} BT sectors (LPS licence; --include-ni only with a licence and the owner\'s yes)')
