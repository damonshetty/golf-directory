# Data, licences and credits

Everything a new directory inherits from this starter, what licence it is under, the credit the site must show, and how
to rebuild it. The footer credit line (`directory-config.php` → `credits`) and the Privacy page draft already carry
these credits. Keep them when you change the design.

| What | Where in the repo | Licence | Credit to show |
|---|---|---|---|
| GB postcode district and sector centres | `theme/dir-starter-child/inc/data/uk-postcode-centroids.php` | Open Government Licence v3.0 (ONS Postcode Directory; OS and Royal Mail data) | "Contains OS data © Crown copyright and database right; contains Royal Mail data © Royal Mail copyright and database right; contains National Statistics data © Crown copyright and database right" |
| Northern Ireland (BT) postcodes | **not shipped**; optional `inc/data/ni-postcode-centroids.php` (git-ignored) | Land & Property Services (LPS) Intellectual Property – **not OGL**. Commercial use needs an LPS licence | As the LPS licence says |
| Wales / Scotland / NI place names, aliases and centres | `theme/dir-starter-child/inc/data/uk-places-nations.php` | © OpenStreetMap contributors, ODbL 1.0 | "© OpenStreetMap contributors" with a link to https://www.openstreetmap.org/copyright |
| Northern Ireland towns and villages (place search) | `theme/dir-starter-child/inc/data/ni-places-osni.php` | Open Government Licence v3.0 (OSNI Open Data – Gazetteer Place Names and county boundaries, via OpenDataNI) | LPS's own required statement, without a year (0.3.7, see "OSNI credit" below): "Contains LPS Intellectual Property © Crown copyright and database right. This information is licensed under the terms of the Open Government Licence" with a link to the OGL – in `credits.places` |
| Northern Ireland map pins (0.3.6, `pin_source = sportni_checked`) | listing data (imported from `/workspace/golf/master`, not shipped in the theme): the facility point from **Sport NI Active Places NI – Sports Facilities Database** (OpenDataNI, 2017 release), kept only after it was checked against the club's official address and OSNI Open Data | Open Government Licence v3.0 (Sport Northern Ireland). The dataset gives no attribution statement of its own, so the OGL default applies | "Contains Sport Northern Ireland Active Places NI data, licensed under the Open Government Licence (OGL v3.0)" – in `credits.pins_ni` |
| OSNI Open Data used for the NI pin and address checks | not shipped (checks are done in the master pipeline) | Open Government Licence v3.0 (Land & Property Services, OSNI) | Same LPS statement as above (it is in `credits.places`). LPS also asks that any sub-licence carries the same acknowledgement and that we never suggest LPS endorses the site. Only datasets marked OGL may be used: other OSNI / LPS mapping (and BT postcodes) needs an LPS licence |
| UK cities, towns and villages with their centres (0.3.4 "near" search, city guides) | `theme/dir-starter-child/inc/data/uk-towns-osm.php` (16,915 places: OSM `place=city/town/village` nodes, Overpass export 8 Oct 2026) | © OpenStreetMap contributors, ODbL 1.0. The file is a derived database: if it (or a table made from it) is published or handed on, it stays under the ODbL. It is kept separate from the listings table; listings never take OSM pins | "© OpenStreetMap contributors" linked to https://www.openstreetmap.org/copyright – in `credits.places` |
| Map tiles and the map itself | runtime (Leaflet + OSM tiles) | ODbL data; tiles under the OSM Tile Usage Policy | Leaflet adds the attribution; keep it visible |
| Weather box | runtime (Open-Meteo API, cached 3 h on the server) | CC BY 4.0; **free tier is non-commercial only** | "Weather data by Open-Meteo.com" (shown in the box and footer) |
| Place-name geocoding fallback | runtime (postcodes.io `/places`, exact place names only, GB only; used for a typed place name our own tables do not have; cached 30 days in the option `dirs_geocode_cache`). Postcodes never go there: they use the local table | OGL (GB; OS Open Names) | Covered by the OGL credit |
| Leaflet 1.9 and Leaflet.markercluster | `theme/dir-starter-child/assets/vendor/` | BSD-2-Clause / MIT (licence files alongside) | none needed on the page |
| Fonts (Baloo 2, Nunito) | `theme/dir-starter-child/assets/fonts/` | SIL Open Font License 1.1 (Google Fonts) | none needed on the page |
| Theme code | `theme/dir-starter-child/` | GPLv2 or later (child of BlockStrap, for GeoDirectory) | – |

## Plugins (not in this repo)
- **GeoDirectory** and **BlockStrap** (theme + page builder blocks): free, from wordpress.org; the installer downloads them.
- **GeoDirectory Location Manager**: a paid add-on (GPL code, but sold with a licence key for updates/support).
  It is **not** in this repo and must not be redistributed or put in a public place. Each directory needs its own
  copy: buy it, or (on this box only) point `LM_ZIP` at the existing zip with the owner's agreement.
  Location pages (`/location/...`), the location sitemaps and the "near" search need it.

## Rebuilding the data files

### GB postcode centres (`uk-postcode-centroids.php`)
Refresh about once a year (new postcodes appear every quarter; most searches still work with an old table).
1. Download either the **ONS Postcode Directory (ONSPD)** full CSV from the ONS Open Geography Portal
   (search "ONSPD", OGL), or Doogal's ready-made *postcode districts* and *postcode sectors* CSVs
   (https://www.doogal.co.uk/, built from ONSPD).
2. Run one of:
   ```
   python3 scripts/data/build-postcode-centroids.py --onspd ONSPD_<MONTH>_<YEAR>_UK.csv
   python3 scripts/data/build-postcode-centroids.py --districts districts.csv --sectors sectors.csv
   ```
   BT (Northern Ireland) rows are always dropped from the GB file. Output: ~3,000 districts and ~11,000 sectors.
3. Update the "Snapshot downloaded" date in the file header and commit.

### Northern Ireland postcodes (optional)
Only with the owner's yes **and** either an LPS licence or a clearly non-commercial site:
`--include-ni` writes `inc/data/ni-postcode-centroids.php`, which the theme loads if present. It is git-ignored so it
is never copied into another directory by accident. Without it, a BT postcode search is not located: it lists
everything A–Z (no distance). Town names in Northern Ireland still work through `uk-places-nations.php`.

### Northern Ireland towns and villages (`ni-places-osni.php`)
From OpenDataNI (OGL): "OSNI Open Data - Gazetteer - Place Names" (CSV) and "OSNI Open Data - Largescale Boundaries -
County Boundaries" (GeoJSON), plus OS Open Names (OGL) to drop names that are also GB places:
```
python3 scripts/data/build-ni-places.py --places osni-placenames.csv --counties osni-counties-50k.geojson \
    --opname <OS Open Names>/Data --report /tmp/ni-skipped.csv
```
Needs python3 with pyproj and shapely. Names already in `uk-places-nations.php` are skipped.

### Wales / Scotland / NI places (`uk-places-nations.php`)
A hand-made list (principal areas, preserved counties, council areas, NI districts, main towns, Welsh/Gaelic aliases).
To refresh a centre, look the place up on OpenStreetMap Nominatim (https://nominatim.openstreetmap.org/, max 1 request
per second, with a real User-Agent; follow the Nominatim usage policy) and edit the row. Keep the ODbL credit.
England places used to come only from the listings (Location Manager); since 0.3.4 every UK city, town and village is in
`uk-towns-osm.php` (below), so "Brighton" or "Birmingham" resolves with no listing there.

### UK towns and town centres (`uk-towns-osm.php`, 0.3.4)
Used by the "near" place search (`inc/near.php`) and the city guides. Rebuild about once a year, or when a place is
reported missing:
1. `bash scripts/data/overpass-uk-places.sh /tmp/osm` (six Overpass queries, one at a time, with retries across three
   public Overpass servers; be kind to them: run rarely, never in a loop).
2. `python3 scripts/data/build-uk-towns.py --eng /tmp/osm/eng.tsv /tmp/osm/engmiss.tsv /tmp/osm/gm.tsv --wls /tmp/osm/wls.tsv --sct /tmp/osm/sct.tsv --nir /tmp/osm/nir.tsv -o /tmp/osm/towns.json`
   (drops suburbs and duplicate nodes; Welsh and Gaelic names become aliases; county names are tidied, e.g.
   "Sir Gaerfyrddin" → Carmarthenshire, "County Londonderry" → "County Derry / Londonderry").
3. `sudo -u www-data wp --path=$WP_PATH eval-file scripts/data/build-uk-towns.php /tmp/osm/towns.json theme/dir-starter-child/inc/data/uk-towns-osm.php "Overpass export <date>"`
   (search keys are made with the theme's own normaliser), then deploy; the search index rebuilds by itself (the file's
   date is part of its version).

### How a typed place is found (0.3.4 "near" search, `inc/near.php`)
1. Our own tables first, all four nations: county / council area / nation names (they open that area's page),
   `uk-places-nations.php`, `ni-places-osni.php`, the Location Manager towns and `uk-towns-osm.php`. A nation or county
   hint narrows it ("Bangor NI", "Newport Wales", "Richmond, North Yorkshire", "Moira Co Down").
2. Then postcodes.io for an exact place name we do not have (GB only).
3. Close spellings last, with a "Closest match to …" note ("Enniskilen" → Enniskillen).
4. A name that is more than one place (Bangor, Newport, Newcastle, Moira, Richmond, Holywood, Ashford…) is never
   guessed: the page shows a card for each, with its county and nation.
5. Distances are measured from the OSM town centre (the `place` node), never from the first listing's pin.

### Northern Ireland postcodes (the rule)
Code-Point Open and the ONSPD-based table are GB only; distances from a BT postcode need the LPS licence, which has
**not** been bought. So a BT postcode search is never located and never shows a distance: it lists Northern Ireland
A–Z with the message "Distances from Northern Ireland postcodes aren’t available yet…" and asks for a town name, which
does work (the town tables above).

## Rules for listing data (all directories)
- Facts on listings come **only from official sources**: the venue's own website / PDF / official social page, the
  owning or governing body, or the owner. See `docs/skills/directory-listing-fact-check/SKILL.md`.
- Other directories, aggregators, review sites and booking platforms are **leads only** (`trackers/leads.csv`). Never
  copy their text, photos, prices or reviews.
- No personal data in listings: business contact details only (no private names, home addresses, personal numbers).

### Northern Ireland pins (0.3.6)
- A listing in Northern Ireland shows a map pin (venue map, nearby map, list maps, the `dirs/v1/points` feed, GeoDirectory's
  own `geodir/v2/markers` and `geodir/v2/places` REST output) **only** when its `pin_source` is in `venue.pin_confirmed`:
  `sportni_checked`, `official_site`, `official_map` or `owner`. Medium / low / unchecked pins (`postcode`,
  `osm_approximate`, empty, or `os_access_point`, which is OS Great Britain data and cannot be right in NI) show no pin, no
  Directions and no coordinates; the page says the position has not been checked yet and links the club's own website.
  The Met Office link for such a listing uses a 5-character geohash (about a 5 km area) instead of the exact point.
- `sportni_checked` counts only in Northern Ireland (`venue.pin_country_only`); elsewhere it is treated as approximate.

### OSNI credit (0.3.7)
- Publisher's wording (LPS, on its OGL dataset pages, e.g. data.gov.uk "OSNI Open Data Largescale Boundaries"):
  "Contains LPS Intellectual Property © Crown copyright and database right (year) This information is licensed under the
  terms of the Open Government Licence (http://www.nationalarchives.gov.uk/doc/open-government-licence/version/3)". LPS
  also asks that sub-licences carry the same acknowledgement and that nothing suggests LPS endorses the site.
- OSNI datasets actually used (`/workspace/golf/batches/scripts/ni_pins.py`, `research/ni-pin-plan.csv`, batch-11 report;
  files in `/workspace/golf/master/sources/ni/`): **Gazetteer – Place Names** (OpenDataNI resource dated 14 Oct 2025),
  **Gazetteer – Streetnames** (15 Oct 2025) and **Largescale Boundaries – Townlands (2013)** (resource 14 Nov 2025; the
  shapefile inside is dated 27 Sep 2024, metadata 2018). The theme's own NI place list also uses the 50K county
  boundaries. No dataset page gives a dated statement and the three releases do not share one year, so the site uses the
  publisher's wording **without a year** rather than a guessed one. If Damon wants a year, ask LPS
  (copyright@finance-ni.gov.uk) which one to show.
- For Damon: LPS's Q&A ("LPS Open and derived data questions and answers", finance-ni.gov.uk) says any LPS OGL dataset
  can be published with the acknowledgement, but publishing *a dataset derived from* LPS data under the OGL "may be
  possible but you will need to make an application for permission". `inc/data/ni-places-osni.php` (NI place names and
  centres, ships with the theme) is arguably such a derived list. Worth a short question to LPS before launch (draft only;
  nobody contacted).

## GeoNames cities5000 (0.3.25, nearby towns)
- Source: https://download.geonames.org/export/dump/cities5000.zip (file dated 15 Oct 2026), GB rows with population >= 5,000.
- Licence: CC BY 4.0 (https://creativecommons.org/licenses/by/4.0/). Credit "Nearby towns from GeoNames (CC BY 4.0)" in the footer (config credits.nearby).
- Use: field `nearby_towns` (up to 6 towns within 8 miles of each pin), built by `scripts/data/build-nearby-towns.py`; search only.
