#!/usr/bin/env python3
"""Build theme/dir-starter-child/inc/data/ni-places-osni.php: Northern Ireland towns and villages for place search.

Source: OSNI Open Data - Gazetteer - Place Names (OpenDataNI, OGL v3), Irish Grid (TM75) X/Y, converted to WGS84.
County of each place: point-in-polygon on OSNI Open Data county boundaries (OGL v3).
Skips: names already in uk-places-nations.php (towns, districts and their aliases), and names that are also a GB
city, town, village or suburb in OS Open Names (OGL v3), so "Acton" or "Milford" never jumps to Northern Ireland.

  python3 scripts/data/build-ni-places.py --places osni-placenames.csv --counties osni-counties-50k.geojson \
      --opname /path/to/os/opname/Data [--existing theme/.../uk-places-nations.php] [--out theme/.../ni-places-osni.php]
"""
import argparse, csv, glob, json, re, sys
from pyproj import Transformer
from shapely.geometry import shape, Point

ap = argparse.ArgumentParser()
ap.add_argument('--places', required=True)
ap.add_argument('--counties', required=True)
ap.add_argument('--opname', required=True, help='OS Open Names Data/ folder (CSV tiles)')
ap.add_argument('--existing', default='theme/dir-starter-child/inc/data/uk-places-nations.php')
ap.add_argument('--out', default='theme/dir-starter-child/inc/data/ni-places-osni.php')
ap.add_argument('--snapshot', default='8 Oct 2026')
ap.add_argument('--report', default='')
a = ap.parse_args()

def norm(s):
    s = s.lower().replace('&', ' and ')
    s = re.sub(r"[’']", '', s)
    return ' '.join(re.sub(r'[^a-z0-9]+', ' ', s).split())

SMALL = {'and', 'of', 'the', 'on', 'upon', 'by'}
def title(n):
    out = []
    for i, w in enumerate(re.split(r'(\s+|-)', n.strip().lower())):
        if not w or w.isspace() or w == '-':
            out.append(w)
            continue
        if i and w in SMALL:
            out.append(w)
        elif w.startswith('mc') and len(w) > 2:
            out.append('Mc' + w[2:].capitalize())
        elif "'" in w:
            out.append(w.capitalize())  # "helen's" -> "Helen's" 
        else:
            out.append(w.capitalize())
    return ''.join(out)

COUNTY = {'ANTRIM': 'County Antrim', 'ARMAGH': 'County Armagh', 'DOWN': 'County Down', 'FERMANAGH': 'County Fermanagh',
          'LONDONDERRY': 'County Derry / Londonderry', 'TYRONE': 'County Tyrone'}
polys = [(COUNTY[f['properties']['CountyName'].upper()], shape(f['geometry'])) for f in json.load(open(a.counties))['features']]

existing = set()
src = open(a.existing, encoding='utf-8').read()
for m in re.finditer(r"array\( '((?:[^'\\]|\\.)*)', '(\w+)', '((?:[^'\\]|\\.)*)', '([^']*)', [-\d.]+, [-\d.]+, array\(([^)]*)\)", src):
    existing.add(norm(m.group(1).replace("\\'", "'")))
    for al in re.findall(r"'((?:[^'\\]|\\.)*)'", m.group(5)):
        existing.add(norm(al.replace("\\'", "'")))

gb = {}
for f in glob.glob(a.opname.rstrip('/') + '/*.csv'):
    for r in csv.reader(open(f, encoding='utf-8')):
        if len(r) > 7 and r[6] == 'populatedPlace' and r[7] in ('City', 'Town', 'Village', 'Suburban Area'):
            for n in (r[2], r[4]):
                if n:
                    gb.setdefault(norm(n), set()).add(r[7])

# Names that are ordinary words or golf words ("Eden" course, "The Spa", "Garrison") or street-like: never a bare place.
GENERIC = {norm(x) for x in ('Eden', 'Garrison', 'Lack', 'Craigs', 'The Spa', 'The Temple', 'The Diamond', 'The Drones',
           'The Dry Arch', 'Scotch Street', 'Six Road End', 'New Buildings', 'Bishops Court', 'Victoria Bridge', 'Burren', 'Glynn')}

def lev1(x, y):  # edit distance <= 1
    if abs(len(x) - len(y)) > 1:
        return False
    if len(x) > len(y):
        x, y = y, x
    i = j = d = 0
    while i < len(x) and j < len(y):
        if x[i] == y[j]:
            i += 1; j += 1; continue
        d += 1
        if d > 1:
            return False
        if len(x) == len(y):
            i += 1
        j += 1
    return d + (len(y) - j) + (len(x) - i) <= 1

gbtown = [n for n, t in gb.items() if t & {'City', 'Town'}]
tr = Transformer.from_crs('EPSG:29903', 'EPSG:4326', always_xy=True)
rows, skipped = [], []
for r in csv.DictReader(open(a.places, encoding='utf-8-sig')):
    raw = r['PLACENAME'].strip().strip('"').strip()
    aliases = []
    if raw.upper() == 'KELLS CONNOR':  # two neighbouring villages in one gazetteer entry
        raw, aliases = 'KELLS', ['Connor', 'Kells Connor', 'Kells-Connor']
    name = title(raw)
    k = norm(name)
    lon, lat = tr.transform(float(r['X']), float(r['Y']))
    cty = next((c for c, p in polys if p.contains(Point(lon, lat))), '')
    if not cty:  # on the coast / a lough shore: nearest county
        cty = min(polys, key=lambda cp: cp[1].distance(Point(lon, lat)))[0]
    if k in existing:
        skipped.append((name, 'already in uk-places-nations.php'))
        continue
    if k in gb:
        skipped.append((name, 'also a GB ' + '/'.join(sorted(gb[k]))))
        continue
    if k in GENERIC:
        skipped.append((name, 'ordinary or golf word'))
        continue
    near = next((g for g in gbtown if len(k) >= 5 and lev1(k, g)), '')
    if near:
        skipped.append((name, 'one letter from GB town ' + near))
        continue
    rows.append((name, cty, round(lat, 4), round(lon, 4), aliases))
rows.sort(key=lambda x: (x[1], x[0]))

def q(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"
with open(a.out, 'w', encoding='utf-8') as o:
    o.write("<?php\n/**\n * Northern Ireland towns and villages for place search (no listings needed), loaded with uk-places-nations.php.\n")
    o.write(" * Rows: as uk-places-nations.php: array( name, 'town', county, country, lat, lon, aliases, search radius miles ).\n")
    o.write(" * Source: OSNI Open Data - Gazetteer - Place Names (OpenDataNI, snapshot " + a.snapshot + "), Irish Grid converted to WGS84;\n")
    o.write(" * county from OSNI Open Data county boundaries. Contains public sector information licensed under the Open Government\n")
    o.write(" * Licence v3.0 (© Crown copyright, OSNI). Built by scripts/data/build-ni-places.py: names already in\n")
    o.write(" * uk-places-nations.php and names that are also a GB city, town, village or suburb (OS Open Names, OGL), one letter from a GB town, or an ordinary / golf word are left out.\n */\n")
    o.write("defined( 'ABSPATH' ) || exit;\nreturn array(\n")
    for n, c, la, lo, al in rows:
        als = ', '.join(q(x) for x in al)
        o.write(f"\tarray( {q(n)}, 'town', {q(c)}, 'Northern Ireland', {la}, {lo}, array({' ' + als + ' ' if al else ''}), 25 ),\n")
    o.write(");\n")
print(f'{len(rows)} places written to {a.out}; {len(skipped)} skipped', file=sys.stderr)
if a.report:
    with open(a.report, 'w') as f:
        w = csv.writer(f)
        w.writerow(['name', 'reason'])
        w.writerows(skipped)
