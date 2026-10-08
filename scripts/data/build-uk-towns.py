#!/usr/bin/env python3
"""0.3.4: UK cities, towns and villages for the 'near' place search, from OpenStreetMap place nodes (ODbL 1.0).

Input: Overpass CSV exports (tab separated, written by scripts/data/overpass-uk-places.sh): for each county / council area
an `area` line (its name) followed by the place=city|town|village|suburb nodes inside it.
  England: ceremonial counties (boundary=ceremonial), plus admin_level 6 for the few counties without a ceremonial relation
  and Greater Manchester (type=boundary); Wales and Scotland: principal / council areas (admin_level 6); Northern
  Ireland: the six counties (type=boundary relations named "County ...").
Output: JSON rows [name, place, county, country, lat, lon, [aliases], osm_node_id] for scripts/data/build-uk-towns.php,
which writes theme/dir-starter-child/inc/data/uk-towns-osm.php (with the search keys made by the theme's own normaliser).
Suburbs are dropped (they are parts of towns, and "Newport" the Barnstaple suburb is not what anyone means).
Usage: python3 scripts/data/build-uk-towns.py --eng eng.tsv engmiss.tsv gm.tsv --wls wls.tsv --sct sct.tsv --nir nir.tsv -o towns.json
"""
import argparse, csv, json, sys
FIX = {'Shropshire (Ceremonial)': 'Shropshire', 'Ynys Môn / Isle of Anglesey': 'Isle of Anglesey', 'Sir Gaerfyrddin': 'Carmarthenshire',
       'Bedford': 'Bedfordshire', 'Central Bedfordshire': 'Bedfordshire', 'Luton': 'Bedfordshire', 'City of London': 'Greater London', 'County Londonderry': 'County Derry / Londonderry'}
SKIP = {'Wales': {'City of Bristol'}, 'Northern Ireland': set(), 'Scotland': set(), 'England': set()}
RANK = {'city': 4, 'town': 3, 'village': 2}
def read(files, country, seen, out):
    for f in files:
        county = None
        for r in csv.reader(open(f, encoding='utf-8'), delimiter='\t', quoting=csv.QUOTE_NONE):
            if not r or r[0] == '@type':
                continue
            if r[0] == 'area':
                county = FIX.get(r[4], r[4]).strip()
                if county in SKIP[country]:
                    county = None
                continue
            if r[0] != 'node' or county is None:
                continue
            nid, lat, lon, name, place = r[1], r[2], r[3], r[4].strip(), r[5]
            if place not in RANK or not name or nid in seen:
                continue
            seen.add(nid)
            al = []
            for a in (r[6], r[7]):  # name:cy, name:gd
                a = a.strip()
                if a and a != name and a not in al:
                    al.append(a)
            out.append([name, place, county, country, round(float(lat), 4), round(float(lon), 4), al, int(nid)])
def main():
    ap = argparse.ArgumentParser()
    for k in ('eng', 'wls', 'sct', 'nir'):
        ap.add_argument('--' + k, nargs='*', default=[])
    ap.add_argument('-o', required=True)
    a = ap.parse_args()
    seen, out = set(), []
    read(a.eng, 'England', seen, out); read(a.wls, 'Wales', seen, out); read(a.sct, 'Scotland', seen, out); read(a.nir, 'Northern Ireland', seen, out)
    out.sort(key=lambda r: (r[3], r[2], r[0]))
    json.dump(out, open(a.o, 'w'), ensure_ascii=False)
    from collections import Counter
    print(len(out), 'places', dict(Counter((r[3], r[1]) for r in out)))
main()
