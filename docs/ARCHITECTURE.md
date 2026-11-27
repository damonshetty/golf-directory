# Architecture — [GOLF NAME TBC]

Technical map of the UK golf directory test site. The public brand name is still to be decided. This note uses only facts from the repository, the child theme, and the `research/` files. It does not describe a live public launch.

## Purpose

[GOLF NAME TBC] is a WordPress + GeoDirectory directory of UK places to play golf. Visitors search and filter; each listing is meant to show facts checked on the club's official site, with a date. Rankings of green fees use only fees that have been re-checked by hand, after a spot-check found a 30% error rate on auto-read winter fees (6 of 20, 2 November 2026; `research/r5/decisions-pending.md`).

The site is developed on a local test stack. Indexing is off. Going live needs an explicit yes from the owner.

## Stack

Everything for the test site lives under the golf workspace and is started with `stack/start.sh`. It is self-contained: no system PHP or MariaDB, and no shared ports with other sites on the same machine (those use 3306, 8081 and 8092).

```
stack/
  mariadb/          portable MariaDB 11.4.4, port 3307, bind 127.0.0.1
  data/             MariaDB datadir (database golf_dir)
  run/mysql.sock    local socket
  php + php.ini     PHP 8.3.14 static CLI
  www/              WordPress 7.1.4 (en_GB) + plugins + uploaded files
  router.php        pretty permalinks and static gzip/cache for the built-in server
  wp                WP-CLI wrapper (same PHP binary, --path=www)
  start.sh          start MariaDB 3307 and PHP 127.0.0.1:8083
  backup.sh         gzipped SQL dump to export/golf_dir-YYYYMMDD-HHMM-<label>.sql.gz
  deploy-theme.sh   copy repo theme/dir-starter-child into www and flush caches
```

The built-in PHP server (six workers) stands in for Apache. `config/htaccess-browser-cache.txt` is the equivalent rule set for a later host.

## Repository layout

```
repo/
  theme/dir-starter-child/   BlockStrap child theme (GPLv2 or later)
    directory-config.php     the one file for names, fields, filters, copy, SEO, guides
    inc/                     feature modules (search, listings, location, SEO, guides, fees…)
    inc/data/                open-data tables and the wave-1 allowlist (wave1.csv)
    assets/                  CSS/JS (minified by scripts/build-assets.sh), Leaflet, fonts
  mu-plugins/                local mail log; OSM HTTPS tiles; cookieless visitor stats (ukgm-stats.php; mail log is not for a live host)
  setup/                     fields-golf.json, categories-golf.csv, legal page drafts
  scripts/qa/                automated checks (search, canonicals, sitemaps, fees, the index gate)
  scripts/db/                backup / restore helpers used by the original install path
  docs/                      this file, quality rules, launch-perf checklist, fact-check skill
  GOLF-SITE.md               version-by-version build log for this golf site
  DATA-LICENCES.md           every dataset, its licence, the credit, and how to rebuild it
```

WordPress credentials and `wp-config.php` stay outside git (see `.gitignore`). Do not commit or print them.

## Child theme

The parent is BlockStrap. Custom output is server-rendered (`dirs/*` blocks and `inc/*.php`). Site-specific wording is not hard-coded in the modules: they call `dirs_cfg( 'section.key' )` from `inc/config.php`.

The theme version must agree in two places:

- `style.css` header `Version`
- `functions.php` constant `DIRS_VER`

`scripts/qa/version-check.sh` compares the repo copy, the deployed copy under `stack/www`, and the version WordPress reports. This document describes 0.3.70, which adds utility-URL noindex hardening and the report-a-change admin queue (no email).

Important modules:

| File | Role |
|---|---|
| `inc/data.php` | Listing queries, open/closed SQL, cache flush |
| `inc/search.php`, `search-plus.php`, `search-guard.php`, `near.php`, `landmass.php` | Typo-tolerant search, intent words, islands / nations so "nearby" does not cross the sea |
| `inc/filters.php`, `inc/listings.php` | Filter SQL and listing pages, including when a list is thin enough to be noindex |
| `inc/location.php`, `inc/indexing.php` | Country / county / town hubs, canonical `/golf/` county URLs, `/golf/{country}/` country hubs |
| `inc/venue.php` | Listing detail, prices, status, schema |
| `inc/seo.php`, `inc/canonical.php`, `inc/sitemap.php` | Titles, robots, canonicals, the WordPress core sitemap (`/wp-sitemap.xml`) |
| `inc/index-gate.php` | Launch noindex gate (0.3.69); utility/faceted URLs always noindex (0.3.70) |
| `inc/guides.php` | Rule-based guides; a guide 404s and stays out of the sitemap unless it has at least `guides.min` (5) qualifying listings |
| `inc/season.php`, `inc/fee-queue.php` | Season end dates; admin re-check queue |
| `inc/privacy.php`, `inc/hardening.php` | No non-essential cookies; lock down user and GeoDirectory REST |
| `mu-plugins/ukgm-stats.php` | Cookieless daily visitor totals (Dashboard → Visitor stats) |
| `mu-plugins/ukgm-golf-assist.php` | Ask Golf Assist widget + `/wp-json/ukgm/v1/ask` proxy (off unless `GOLF_ASSIST_ENABLED`; token only in wp-config) |
| `inc/reviews.php` | Reviews and comments off |
| `inc/quizzes.php`, `inc/learn.php`, `inc/played.php` | Quizzes, lessons, "played it" — progress on the device only |

There is a single XML sitemap (WordPress core). `/sitemap.xml` and the usual aliases 301 to `/wp-sitemap.xml`. `robots.txt` has one `Sitemap:` line, built from `home_url()` and `seo.sitemap_path`, plus a bot policy (search and citing AI search allowed; AI-training and SEO scrapers disallowed). That file is honour-only; it does not replace the meta robots noindex.

## Data model and fact-check pipeline

Listings are `gd_place` posts. Venue fields live in the GeoDirectory detail table (names in `setup/fields-golf.json` and `directory-config.php`). Hand re-checks and admin-only flags use post meta, for example:

- `_dirs_cur_fee` — re-checked adult visitor 18-hole fee, with a dated club-site source
- `_dirs_fee9` / `_dirs_fee9_recheck` — the same idea for a 9-hole visitor fee
- `_dirs_unclear` — admin-only flag; the listing stays out of rankings until it is checked
- Re-open dates for a temporary closure, which hide the price and queue a re-check when the club's stated date arrives

The research rules for adding or changing a listing are in `docs/skills/directory-listing-fact-check/SKILL.md`. Official-source facts (fees, visitor rules, holes, opening status) are taken from the club's own site. Open data is used for leads and geography and is credited in `DATA-LICENCES.md` (OS Open Greenspace, OpenStreetMap / ODbL, GeoNames, OSNI / LPS under OGL, postcode centroids, Met Office where weather is on).

Price-guard code (`inc/price-guard.php`) stores empty or zero prices as NULL so a missing fee is not shown as £0.

## Fee ranking

Guide and "cheapest first" rankings do not use auto-read fees. A 2 November 2026 spot-check of 20 auto-read winter fees found 6 wrong (30%) and 1 unverifiable. The matcher was tightened, but auto-reads still do not rank. The listing can show an auto-read fee with its basis and the date it was read from the club's notes. A ranked fee needs a hand re-check on the club's own current-season page.

9-hole county pages are listed A to Z, not as a price ranking. A 9-hole card may only show a re-checked 9-hole visitor fee, never the 18-hole headline or a season-ended rate.

## Indexing waves and the noindex gate

Until launch, two controls keep the site out of Google:

1. WordPress `blog_public = 0`, which prints `noindex, nofollow` on every page.
2. The theme launch gate, `seo.index_gate.enabled`, which is committed **false**. While it is off, `inc/index-gate.php` also forces noindex on every front-end page, even if `blog_public` were later set to 1.

When the gate is switched on (and only then):

- **Courses** in the wave-1 allowlist (`inc/data/wave1.csv`) may be indexed, if they are still published, have a checked date, and are not a `(TEST)` fixture. Other listings stay `noindex` and stay searchable on the site.
- **Hubs**: the home page; country hubs (`/golf/{country}/`) and county lists (`/golf/{country}/{county}/`) that have at least `seo.index_gate.hub_min` (5) allowlisted courses. Town pages stay noindex.
- **Guides** that already pass `guides.min` (5), plus the guides index when any of those exist. The `/9-hole-golf/` index stays behind its own 25-county gate.
- **The sitemap** lists only those indexable URLs. Categories, tags, tools, legal pages and the `/golf/` archive are omitted while the gate is on.

The allowlist and the "indexable listing" rule were drafted on 6 November 2026 (`research/index-waves/README.md`). The rule requires an official website, a dated club-site check, and three fact kinds (fee or visitor policy; holes or a specific course type; facilities). On that snapshot, 1,214 of 2,287 published listings passed. Wave 1 takes about 400 of the strongest, with nation floors (that run: England 260, Scotland 80, Wales 40, Northern Ireland 20). 34 counties had fewer than 5 passing courses and would stay noindex under the hub rule.

Canonical URLs are not rewritten by the gate. Country hubs stay self-canonical on `/golf/{country}/`; county pages stay on `/golf/{country}/{county}/`. The QA script compares canonical hrefs with the gate off and on.

A localhost-only override (`dirs_index_gate_override` or `DIRS_INDEX_GATE`, honoured only when `home_url()` is `localhost` or `127.0.0.1`) lets `scripts/qa/index-gate-check.php` exercise both states without flipping the committed switch. The script always deletes the override when it finishes.

## QA, backups and versioning

`scripts/qa/` holds the automated suite used on this test site, including:

- `search-test.py` and the golf CSV fixtures
- `canonical-audit.py`, `title-sitemap-audit.py`, `seo-crawl.py`
- `guides-check.php`, `fee-freshness.php`, `closure-test.php`, `landmass-check.php`
- `lighthouse.sh`, `speed-check.sh`, `version-check.sh`
- `index-gate-check.php` (0.3.70) — off: sampled pages noindex, sitemap restored exactly; on: wave-1 indexable, non-wave noindex, sitemap exact, canonicals of main pages unchanged; utility/faceted URLs noindex with a clean canonical and absent from the sitemap, gate on or off

On 1 November 2026, Lighthouse mobile scored performance 99 and accessibility 100 on six page types (`research/session-1101-notes.md`, `research/ideas-1101.md`, `research/lh/check-1101-0347`). Quote those as the figures from that run.

Back up the test database with `stack/backup.sh` before and after a change. Theme versions follow the `0.3.x` line in `style.css` and `DIRS_VER`. Git stays local; the branch may be ahead of `origin/main`. Do not push, and do not copy this stack onto a public host, without the owner's yes.

## Child safety, privacy and hardening

- Junior and age rules are quoted from the club's own policy, never as statute (`research/age-rules-1027.md`).
- Reviews and comments are off (`inc/reviews.php`, `reviews.enabled` is false).
- Quiz, learn and "played it" progress is kept in the browser, not as a server-side profile.
- `inc/privacy.php` removes GeoDirectory's `gd_recently_viewed` localStorage write and the guest-author cookie, so those non-essential stores are not used.
- `inc/hardening.php` returns 401 for public `/wp/v2/users` and for GeoDirectory's public data API except the map endpoints it needs; signed-out `?author=` and author archives 404, so login names are not leaked.
- A cookieless visitor counter (`mu-plugins/ukgm-stats.php`) stores daily totals only (no cookies, no IPs, no user agents) and can be switched off from the Privacy page. The Privacy draft describes it; trust pages stay unpublished until the owner says so. Legal page copy, the ICO details and the public names/address are still for the owner to confirm.

## What this document is not

It is not a launch checklist (see `docs/launch-checklist-perf.md` and `docs/google-quality-rules.md`) and it is not a substitute for `GOLF-SITE.md`. It does not approve going live, a domain, or a change to the committed index-gate switch.
