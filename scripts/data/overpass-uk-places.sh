#!/usr/bin/env bash
# 0.3.4: one-off Overpass exports of UK place nodes (OpenStreetMap, ODbL 1.0) for build-uk-towns.py.
# Be kind to the public servers: run rarely, one query at a time; the script retries on "too busy".
# Usage: bash scripts/data/overpass-uk-places.sh OUTDIR
set -u; OUT=${1:?outdir}; mkdir -p "$OUT"; cd "$OUT"
q() { # q ISO filter outfile
cat > "q-$3.ql" <<Q
[out:csv(::type,::id,::lat,::lon,name,place,"name:cy","name:gd";true;"\t")][timeout:600];
area["ISO3166-2"="$1"]->.n;
rel(area.n)$2["name"];
map_to_area->.cs;
foreach.cs->.c(
  .c out;
  node(area.c)["place"~"^(city|town|village|suburb)$"]["name"];
  out;
);
Q
for i in 1 2 3 4 5 6; do
  for ep in https://overpass-api.de/api/interpreter https://maps.mail.ru/osm/tools/overpass/api/interpreter https://overpass.private.coffee/api/interpreter; do
    curl -s -m 900 -A "UK golf directory data build (one-off)" --data-urlencode "data@q-$3.ql" "$ep" -o "$3.tmp"
    if head -c 5 "$3.tmp" | grep -q '@type'; then mv "$3.tmp" "$3.tsv"; echo "OK $3 ($ep)"; return 0; fi
    sleep 30
  done
done
echo "FAILED $3"; return 1
}
# England: ceremonial counties; the counties the ceremonial query misses (admin_level 6 by name); Greater Manchester
# (its relation is type=boundary, admin_level 5). Wales / Scotland: principal and council areas (admin_level 6).
# Northern Ireland: the six counties are boundary relations named "County ..." (admin_level 6 returns nothing there).
q GB-ENG '["boundary"="ceremonial"]' eng
q GB-ENG '["boundary"="administrative"]["admin_level"="6"]["name"~"^(Norfolk|Suffolk|Hertfordshire|Northumberland|Warwickshire|Worcestershire|City of London|Bedford|Central Bedfordshire|Luton)$"]' engmiss
q GB-ENG '["type"="boundary"]["name"="Greater Manchester"]' gm
q GB-WLS '["boundary"="administrative"]["admin_level"="6"]' wls
q GB-SCT '["boundary"="administrative"]["admin_level"="6"]' sct
q GB-NIR '["type"="boundary"]["name"~"^County (Antrim|Armagh|Down|Fermanagh|Tyrone|Londonderry|Derry)"]' nir
echo "Next: python3 scripts/data/build-uk-towns.py --eng eng.tsv engmiss.tsv gm.tsv --wls wls.tsv --sct sct.tsv --nir nir.tsv -o towns.json"
