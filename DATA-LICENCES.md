# Data, licences and credits

Everything a new directory inherits from this starter, what licence it is under, the credit the site must show, and how
to rebuild it. The footer credit line (`directory-config.php` → `credits`) and the Privacy page draft already carry
these credits. Keep them when you change the design.

| What | Where in the repo | Licence | Credit to show |
|---|---|---|---|
| GB postcode district and sector centres | `theme/dir-starter-child/inc/data/uk-postcode-centroids.php` | Open Government Licence v3.0 (ONS Postcode Directory; OS and Royal Mail data) | "Contains OS data © Crown copyright and database right; contains Royal Mail data © Royal Mail copyright and database right; contains National Statistics data © Crown copyright and database right" |
| Northern Ireland (BT) postcodes | **not shipped**; optional `inc/data/ni-postcode-centroids.php` (git-ignored) | Land & Property Services (LPS) Intellectual Property – **not OGL**. Commercial use needs an LPS licence | As the LPS licence says |
| Wales / Scotland / NI place names, aliases and centres | `theme/dir-starter-child/inc/data/uk-places-nations.php` | © OpenStreetMap contributors, ODbL 1.0 | "© OpenStreetMap contributors" with a link to https://www.openstreetmap.org/copyright |
| Northern Ireland towns and villages (place search) | `theme/dir-starter-child/inc/data/ni-places-osni.php` | Open Government Licence v3.0 (OSNI Open Data – Gazetteer Place Names and county boundaries, via OpenDataNI) | "Contains public sector information licensed under the Open Government Licence v3.0" (© Crown copyright, OSNI) – in `credits.places` |
| Map tiles and the map itself | runtime (Leaflet + OSM tiles) | ODbL data; tiles under the OSM Tile Usage Policy | Leaflet adds the attribution; keep it visible |
| Weather box | runtime (Open-Meteo API, cached 3 h on the server) | CC BY 4.0; **free tier is non-commercial only** | "Weather data by Open-Meteo.com" (shown in the box and footer) |
| Place-name geocoding fallback | runtime (postcodes.io, only for a typed place name in a no-JS search or shared link; cached 30 days). Postcodes never go there: they use the local table | OGL (GB) | Covered by the OGL credit |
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
England places come from the listings themselves (Location Manager), so they need no file.

## Rules for listing data (all directories)
- Facts on listings come **only from official sources**: the venue's own website / PDF / official social page, the
  owning or governing body, or the owner. See `docs/skills/directory-listing-fact-check/SKILL.md`.
- Other directories, aggregators, review sites and booking platforms are **leads only** (`trackers/leads.csv`). Never
  copy their text, photos, prices or reviews.
- No personal data in listings: business contact details only (no private names, home addresses, personal numbers).
