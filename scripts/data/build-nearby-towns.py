#!/usr/bin/env python3
"""0.3.25 Nearby towns (Carp lesson: people search by the town they associate with a venue, not its postal town).
For every published venue with a pin: up to 6 towns of 5,000+ people within 8 miles, from GeoNames cities5000
(CC BY 4.0, https://download.geonames.org/export/dump/cities5000.zip; credited in the site footer).
Ranked by distance / population^0.3 (a big town a little further beats a hamlet-sized town next door), PPLX suburb rows
skipped when others exist, towns already in the venue's town/street left out, never across the Irish Sea (NI <-> GB).
Usage: build-nearby-towns.py cities5000.txt venues.tsv out.sql   (venues.tsv: post_id, latitude, longitude, city, street, region)
"""
import csv, math, re, sys
R = 3958.8
def mi(a, b, c, d):
    p1, p2 = math.radians(a), math.radians(c)
    return 2 * R * math.asin(math.sqrt(math.sin((p2 - p1) / 2) ** 2 + math.cos(p1) * math.cos(p2) * math.sin(math.radians(d - b) / 2) ** 2))
def norm(s): return ' '.join(('st' if w == 'saint' else w) for w in re.sub(r'[^a-z0-9 ]', '', re.sub(r"[-'’.]", ' ', (s or '').lower())).split())
towns = [(r[1], float(r[4]), float(r[5]), int(r[14] or 0), r[7], r[10]) for r in csv.reader(open(sys.argv[1]), delimiter='\t', quoting=csv.QUOTE_NONE)
         if r[8] == 'GB' and int(r[14] or 0) >= 5000]
rows = list(csv.DictReader(open(sys.argv[2]), delimiter='\t'))
out = open(sys.argv[3], 'w'); st = dict(venues=len(rows), filled=0, none=0, nopin=0)
for v in rows:
    try: lat, lon = float(v['latitude']), float(v['longitude'])
    except ValueError: lat = lon = 0
    if not lat or not lon: st['nopin'] += 1; continue
    ni = lat < 55.4 and lat > 54 and lon < -5.4
    addr = ' ' + norm(v['city']) + ' | ' + norm(v['street']) + ' '
    c = []
    for n, a, b, p, fc, a1 in towns:
        if abs(a - lat) > 0.2 or abs(b - lon) > 0.35 or (a1 == 'NIR') != ni: continue
        d = mi(lat, lon, a, b)
        if d > 8 or ' ' + norm(n) + ' ' in addr: continue
        c.append((d, n, p, fc))
    c = [x for x in c if x[3] != 'PPLX'] or c
    c.sort(key=lambda x: x[0] / (x[2] ** 0.3))
    seen = []
    for x in c:
        if x[1] not in seen: seen.append(x[1])
        if len(seen) == 6: break
    st['filled' if seen else 'none'] += 1
    val = ', '.join(seen).replace('\\', '').replace("'", "''")
    out.write("UPDATE wp_geodir_gd_place_detail SET nearby_towns=%s WHERE post_id=%d;\n" % (("'" + val + "'") if seen else 'NULL', int(v['post_id'])))
print(st)
