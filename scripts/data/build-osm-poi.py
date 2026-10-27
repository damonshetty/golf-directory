#!/usr/bin/env python3
"""0.3.41 trip planner: named leisure/food/attraction POIs from local Geofabrik extracts (no Overpass).
Two passes per file (tagged ways' node refs, then node coords), so memory stays small.
Data © OpenStreetMap contributors, ODbL 1.0. Output: TSV cat, name, lat, lon, osm id, website."""
import osmium, sys, csv
CATS = {
 ('amenity','pub'):'pub', ('amenity','bar'):'pub', ('amenity','restaurant'):'food', ('amenity','cafe'):'cafe',
 ('amenity','cinema'):'leisure', ('amenity','theatre'):'leisure', ('leisure','bowling_alley'):'leisure',
 ('leisure','water_park'):'leisure', ('leisure','sports_centre'):'leisure', ('leisure','swimming_pool'):'leisure',
 ('tourism','attraction'):'attraction', ('tourism','museum'):'attraction', ('tourism','zoo'):'attraction',
 ('tourism','theme_park'):'attraction', ('tourism','aquarium'):'attraction', ('tourism','gallery'):'attraction',
 ('tourism','viewpoint'):'attraction', ('historic','castle'):'attraction',
}
def cat(t):
    for (k,v),c in CATS.items():
        if t.get(k)==v:
            if c=='leisure' and v=='swimming_pool' and t.get('access') not in ('yes','public','customers'): return None
            if c=='leisure' and v=='sports_centre' and t.get('access') in ('private','no'): return None
            return c
    return None
class P1(osmium.SimpleHandler):
    def __init__(s,w):
        super().__init__(); s.w=w; s.ways={}; s.need=set()
    def node(s,n):
        t=n.tags
        if 'name' in t and (c:=cat(t)) and n.location.valid():
            s.w.writerow([c,t['name'],round(n.location.lat,5),round(n.location.lon,5),'n%d'%n.id,t.get('website','')])
    def way(s,w):
        t=w.tags
        if 'name' in t and (c:=cat(t)):
            refs=[r.ref for r in w.nodes][:8]; s.ways[w.id]=(c,t['name'],refs,t.get('website','')); s.need.update(refs)
class P2(osmium.SimpleHandler):
    def __init__(s,need):
        super().__init__(); s.need=need; s.loc={}
    def node(s,n):
        if n.id in s.need: s.loc[n.id]=(n.location.lat,n.location.lon)
out=csv.writer(open(sys.argv[1],'w',newline=''),delimiter='\t')
for f in sys.argv[2:]:
    a=P1(out); a.apply_file(f)
    b=P2(a.need); b.apply_file(f)
    for wid,(c,nm,refs,web) in a.ways.items():
        pts=[b.loc[r] for r in refs if r in b.loc]
        if pts: out.writerow([c,nm,round(sum(p[0] for p in pts)/len(pts),5),round(sum(p[1] for p in pts)/len(pts),5),'w%d'%wid,web])
    print(f,'done',file=sys.stderr)
