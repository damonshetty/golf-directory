> This is the original Directory Starter README, kept here when the repo root README was rewritten as a portfolio note for [GOLF NAME TBC]. See also `docs/ARCHITECTURE.md`.

# Directory Starter

A tested starting point for a UK listings directory on WordPress + GeoDirectory, generalised from the first finished
directory (a UK fishing-venue site). It ships **no listing data and no personal data**: just the theme, one config
file, setup and QA scripts, open data files with their credits, tracker templates and the house rules.

The worked example throughout is a **UK golf course directory**. Another topic (campsites, gyms, climbing walls...)
changes the config, the fields JSON and the categories CSV; the code stays the same.

```
directory-starter/
├── theme/dir-starter-child/      child theme of BlockStrap (GPL). directory-config.php is the ONE file to edit
│   ├── directory-config.php      site name, nouns, field roles, filters, labels, copy, search words, badges, booking...
│   ├── inc/                      search, filters, listings, location pages, SEO, reports, accounts, weather, groups
│   ├── inc/data/                 GB postcode centres (OGL) + Wales/Scotland/NI places (ODbL)
│   └── assets/                   CSS/JS (+ .min built by scripts/build-assets.sh), Leaflet, fonts, logo.svg
├── mu-plugins/                   OSM https tiles fix; local mail log (remove on a live server)
├── setup/                        fields-golf.json, categories-golf.csv, home page blocks, legal page DRAFTS
├── scripts/
│   ├── dirs.env.example          copy to scripts/dirs.env (git-ignored) and edit
│   ├── setup/                    install-local-site.sh, remove-local-site.sh, make-fields/categories/pages.php
│   ├── db/                       backup.sh, restore.sh
│   ├── qa/                       search-test.py (+ example CSV), location-crawl.py, linkcheck.py, speed-check.sh,
│   │                             sample-listings.php (clearly FAKE listings for a throwaway test site)
│   ├── data/                     build-postcode-centroids.py
│   └── build-assets.sh           minify CSS/JS (npx csso-cli, esbuild)
├── trackers/                     manual-add tracker, leads, changes log, launch-day checklist, post-launch ideas
├── docs/skills/directory-listing-fact-check/SKILL.md   the research rules for every listing
├── DATA-LICENCES.md              every dataset, its licence, the credit and how to rebuild it
└── README.md
```

## What you get (all tested on the first directory, then again here)
- **Search that forgives typos**: fuzzy names (client + server use the same matcher), aliases (Welsh/Gaelic place
  names, "Ynys Môn" → Isle of Anglesey), postcode district/sector search from a local table (no outside call),
  "near me", sub-unit names ("Academy course" finds the club), and intent words: "cheap links golf near Leeds" turns
  into place + type + price filters. All the words live in `directory-config.php` → `search`.
- **Filters** from config: category, equals, in, find-in-set (multiselect), like, non-empty, yes/no facilities, price
  bands, max price, bookable. Pages with more than one filter are noindex; one "indexable" filter + a place can index.
- **Location pages** (country / county / town, via Location Manager) with titles, intro, map, breadcrumbs from config.
  **Thin pages** (fewer than `places.thin_page_min` listings) are `noindex, follow`.
- **Listing page**: key facts, prices table, on-site yes/no list, visitor rules, status badge (from the access field, a
  closure regex wins), Open-Meteo 3-day weather (cached 3 h), directions only when the pin is confirmed, report a change.
- **Status badges**: Visitors welcome / Pay and play / Some days / Members and guests / Closed.
- **Booking**: "Book online" shows only for listings in `booking.allowlist` (exact URL checked on the club's own site),
  otherwise the club's own prices/website link.
- **Links are checked with the simple `dirs_url_ok()` rule** (scheme + host format). Do **not** switch it to
  `wp_http_validate_url()`: that does a DNS lookup and rejects good URLs when DNS is slow or blocked.
- **Save (favourites) and Compare (up to 3)** in the visitor's browser (no cookie, no account). Compare rows from config.
- **Group hubs** (`/club/{slug}/`): listings sharing an owner name + official website host get a hub page. Review lists
  (`groups.skip_posts`, `aliases`...) ship empty and are filled by hand only.
- **Report a change** form (honeypot + time trap, optional Turnstile), stored as a private post and emailed.
- **Accounts**: register / sign in / account pages (email confirmation, password rules).
- **Speed, accessibility, mobile**: small deferred JS, lean AUI CSS, minified assets, lazy-loaded map, cached queries,
  skip link, real labels, 44 px targets, visible focus, tested at 390 px. Typical local server time ~0.07 s per page.
- **SEO**: owner-review noindex (below), sitemaps for listings + location levels, JSON-LD (`venue.jsonld_type`),
  canonical URLs, clean titles from config.
- **Legal placeholders**: About, Contact, Privacy (with the data credits), Terms, created as **drafts** with
  `[bracketed]` fields. They appear in the footer only once published. Footer data credits come from config `credits`.

## Start a new directory (local, on the box)
1. Copy the repo: `cp -a directory-starter my-dir && cd my-dir` (or clone it). Never push it anywhere without the
   owner's yes.
2. `cp scripts/dirs.env.example scripts/dirs.env` and edit: `SITE_SLUG`, `SITE_TITLE`, `PORT` (one port per site, e.g.
   8081), `WP_PATH` (e.g. `/var/www/golfdir`, never `/var/www/html` – the installer refuses it), `DB_NAME`, `DB_USER`,
   `WP_VERSION`/`WP_LOCALE` (core from wordpress.org) plus `PLUGIN_BUNDLE` (a site-owned tar of plugins/, mu-plugins/,
   themes/blockstrap), or `LM_ZIP` / `WP_SOURCE_DIR` (never another site's folder: the installer refuses /var/www/html),
   `DEFAULT_*` location. Leave the passwords empty: they are generated and saved to `$BACKUP_DIR/secrets-<slug>.txt`
   (mode 600, never printed, never committed).
3. Edit `theme/dir-starter-child/directory-config.php` (site, nouns, copy, fields, types, prices, filters, status,
   venue, compare, search words, home tiles), `setup/fields-<topic>.json` and `setup/categories-<topic>.csv`.
4. `bash scripts/setup/install-local-site.sh` – creates the DB and user, WordPress, plugins, theme, GeoDirectory
   settings (OSM maps, UK split into nations, multi-location), fields, categories, pages, an Apache vhost on `PORT`,
   and leaves the site **hidden from search engines**. `--force` rebuilds it from scratch; `--theme-only` just syncs
   the theme and mu-plugins after edits. `bash scripts/setup/remove-local-site.sh --yes` deletes the site again.
5. Optional: `sudo -u www-data wp --path=$WP_PATH eval-file scripts/qa/sample-listings.php` adds 5 clearly FAKE "(TEST)" listings to see the layout
   (`... delete` removes them). Never on a real site.
6. Add real listings one at a time with the fact-check skill (below). Back up first: `bash scripts/db/backup.sh`.
6b. Bulk preview import (local only): `python3 scripts/data/import-snapshot.py` builds a read-only snapshot of the checked
   batch rows in `/workspace/golf/import/snapshot-<time>/` (with `skipped.csv` and the reasons), then
   `sudo -u www-data wp --path=$WP_PATH eval-file scripts/data/import-listings.php <snapshot>/venues.jsonl` loads it
   (`... import-listings.php delete` removes exactly those posts). Booking links go to option `dirs_preview_booking_vetted`, read by the theme (config `booking.vetted_option`; approved hosts in `booking.hosts`). The old local mu-plugin `dirs-local-preview.php` is retired (0.3.9).
7. After any theme change: `bash scripts/build-assets.sh`, `--theme-only` sync, then the QA scripts.

### QA scripts (all read-only against the site; run them after every batch of changes)
| Command | What it checks |
|---|---|
| `python3 scripts/qa/search-test.py my-tests.csv --base $SITE_URL` | CSV `query,near,expect,expect_text,notes`; expect is `N`, `>=N`, `<=N`; exits 1 on any fail. Start from `search-tests.example.csv`; add every search a real visitor got wrong. |
| `python3 scripts/qa/location-crawl.py --base $SITE_URL --db $DB_NAME` | every Location Manager sitemap URL vs the DB: status, counts, thin-page noindex, broken internal links |
| `python3 scripts/qa/linkcheck.py --base $SITE_URL [--external]` | crawl the sitemaps; internal links; outbound URL format with the same rule as `dirs_url_ok()`; `--external` makes polite real requests |
| `bash scripts/qa/speed-check.sh [--lighthouse]` | median of 5 server times per key page; optional Lighthouse mobile runs |
| `bash scripts/db/backup.sh [--files]` / `restore.sh <file> --yes` | gzip dump (mode 600, rotation); restore takes a safety dump first |

## Worked example: a UK golf directory
Fields (`setup/fields-golf.json`, 39 fields; create more with the same JSON):
- **Green fee bands**: `green_fee_weekday`, `green_fee_weekend`, `green_fee_9`, `green_fee_twilight`, `green_fee_junior`
  (numbers, £) + `price_notes`. Filter `fee`: under £30 / £30–60 / £60–100 / over £100 on the cheapest headline fee.
- **Visitors welcome**: `access_type` = visitors_welcome / pay_and_play / visitors_some_days / members_guests →
  status badge + filter `access=welcome|payplay`; `visitor_times`, `visitor_rules`, `dress_code`.
- **Handicap certificate**: `handicap_certificate` = not_required / required / weekends → chip + filter `nocert=yes`.
- **Holes 9/18**: `holes` (multiselect "9,18") + `par`, `yardage`, `course_count`, `course_names` (sub-units:
  "Championship; Academy") → filter `holes=9|18`.
- **Course type**: GeoDirectory categories parkland, links, heathland, moorland, downland, par-3 → `type=links,...`.
- **Driving range, buggy hire** and 8 more yes/no facilities → filter `fac[]=driving_range&fac[]=buggy_hire`.
- **Twilight**: `green_fee_twilight` non-empty → filter `twilight=yes`.
- Contact + provenance: `website`, `booking_url`, `prices_url`, `phone`, `email`, `open_hours`, `last_checked`,
  `source_url`, `source_type` (official_site / official_pdf / official_body / owner), `pin_source`, `research_notes`
  (admin only).
Search words in config: "links", "seaside", "pay and play", "9 hole", "cheap", "twilight", "driving range", "buggy",
"no handicap", "near me"... Each maps to a filter, so "cheap links golf in Fife" is a filtered location search.

## The rules (non-negotiable, for every directory)
1. **Official sources only.** Every visible fact comes from the venue's own website/PDF/official page, its owning or
   governing body, or the owner – checked with the **'Directory listing fact check'** skill
   (`docs/skills/directory-listing-fact-check/SKILL.md`). Other directories, aggregators, review and booking sites are
   leads only (`trackers/leads.csv`); never copy their text, photos, prices or reviews. Unknown = blank, never guessed.
   `last_checked` is the date of the official-source check, not the edit date.
2. **Noindex until the owner reviews.** New listings stay `noindex` and out of the sitemap until the owner
   ticks **Owner reviewed** in the listing's sidebar (`_dirs_owner_reviewed`, config `seo.noindex_unreviewed`); untick it
   while a big change waits for review. The
   whole site stays "Discourage search engines" until the owner says go.
3. **Never push, spend or contact anyone without the owner's yes.** No git push, no purchases or sign-ups, no emails,
   social posts, messages or calls to venues/people. Draft them and ask. Keep secrets out of git and out of chat.
4. No personal data in listings or trackers (business contacts only). The legal pages stay drafts until the owner
   fills them in.

## Gotchas (learnt the hard way)
- **`wp_http_validate_url()` does DNS lookups**: on a box with slow/blocked DNS it rejects valid sites. Keep `dirs_url_ok()`.
- **The box can be moved or rebuilt**: `/var/www`, Apache config and MariaDB can be wiped. Keep this repo, the env file
  and regular `backup.sh --files` dumps under `/workspace` (and off the box). Re-install with the installer + restore.
- **WP-CLI can hang** on a loaded box: the scripts wrap it in `timeout`. If it still hangs, read/write with
  `sudo mariadb` directly (read-only on anything that is not yours), and be patient.
- **Location Manager is paid**: not in the repo, never redistribute the zip. Without it `/location/` pages don't exist.
- **Northern Ireland postcodes are not OGL** (LPS). The GB table excludes BT; add NI only with a licence (DATA-LICENCES.md).
- **Open-Meteo free tier is non-commercial.** Ads, paid listings or affiliate links = paid plan or another source
  (or `weather.enabled` false). Keep the CC BY credit.
- **OSM tiles**: the public tile server is not for heavy traffic; choose a tile provider before launch. Keep attribution.
- **`county` is a custom text field** (GeoDirectory's `region` is the county/council area). Fill both the same way.
- **GeoDirectory option values** are `value : Label` lines; multiselect stores `9,18`. Prices are FLOAT text fields.
- WordPress (`privacy-policy`) and GeoDirectory (`terms-and-conditions`) create their own pages on install: the
  installer replaces them with the drafts (only on a fresh install).
- GeoDirectory's default location is Philadelphia, US: the installer sets `DEFAULT_*` from `dirs.env`.
- WP-CLI can't detect mod_rewrite, so the installer writes `.htaccess` itself.
- `blog_public = 0` adds `nofollow` to every page; that is expected while hidden.
- A harmless GeoDirectory core notice ("Undefined array key snear") can appear in debug.log for `?near=` URLs.
- Search index and vocab are cached (transients). After bulk edits: `wp transient delete --all`.
- Remove `mu-plugins/dirs-local-mail-log.php` on a real server and set `DIRS_REPORT_EMAIL` in wp-config.php.

## Licences
Theme code: GPLv2 or later. Data: GB postcodes OGL v3 (ONS/OS/Royal Mail); places and maps © OpenStreetMap contributors
(ODbL); weather Open-Meteo (CC BY 4.0, non-commercial free tier); NI postcodes LPS (not shipped). Leaflet BSD-2,
markercluster MIT, fonts SIL OFL. Full details, credits and rebuild steps: **DATA-LICENCES.md**.
