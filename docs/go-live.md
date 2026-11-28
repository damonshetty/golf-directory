# Go-live (0.3.71) — test-site prep, nothing live yet

Target: hide the site from Google on first deploy, review it, then turn on wave 1 only when Damon says. Public name, domain, hosting and legal contact are still waiting on him. Do not spend money or deploy live from this note.

A fuller checklist, including open items and the decisions still needed, is at `/workspace/golf/launch/checklist.md`.

## Launch defaults already set in the theme

- **Weather off.** `weather.enabled` is false and `weather.fallback` is empty. Listings and the trip planner show no weather box, link or placeholder. Add Met Office later only after a DataHub key is in wp-config as `DIRS_METOFFICE_KEY` and Damon says to flip the switch.
- **Maps.** Local default is `maps.mode = osm-test` (OpenStreetMap tiles). Leave `maps.stadia_key` empty. A Stadia key, if bought, goes in wp-config as `DIRS_STADIA_KEY`, never in git. **On the live host set `maps.mode` to `hidden` unless Damon has bought a tile licence.** Hidden mode removes every map canvas and keeps the address plus a directions link on listing pages.
- **Reports.** Report-a-change goes to the admin list only. No email alerts.
- **Brand.** One-place launch change: the `brand` block in `theme/dir-starter-child/directory-config.php` (`name`, `domain`, `signoff`, `contact`, `privacy`). Leave the TBC placeholders until Damon sets them. Forms, badges, legal-page tokens and (once the name no longer contains TBC) the visible site name all read from it.
- **Indexing.** `seo.index_gate.enabled` stays **false**. WordPress `blog_public` stays **0**. Do not run the wave-1 procedure below until Damon says, after he has reviewed the live site.

## Deploy plan (first time, hidden from Google)

**25 Nov 2026:** the first deploy is the 92-course launch package; follow `deploy/INSTALL-IONOS.md` (IONOS, no SSH, one-time installer runner). The older outline below still applies. In short:

1. Point DNS at the host once the domain is bought. HTTPS on, http → https.
2. Import the packaged database and run the search-replace from `https://__GOLF_SITE_HOST__` to the real `https` origin.
3. Deploy the theme zip (and later updates via the one-time runner).
4. Confirm `blog_public=0` and `seo.index_gate.enabled=false`.
5. Activate the GeoDirectory / Location Manager licence **on the live domain only**, reading the key from `GOLF_GD_LICENCE_KEY`. Never print or commit it. Do not activate it on the test site (it would use up one of the five site slots).
6. Set `maps.mode` to `hidden` unless a Stadia (or other) licence is in place.
7. Leave weather off.
8. Damon (and a reviewer) check the live site on a phone and a desktop. Still hidden from Google.

## Home page only (0.4.1, 28 Nov 2026, Damon)

Only the front page is indexable; every other URL stays `noindex`. No database change: `blog_public` stays **0** (core keeps its `X-Robots-Tag: noindex` on feeds and wp-json), and `inc/index-gate.php` replaces the meta robots value (`seo.index_gate.home_only` = true). The sitemap (`/wp-sitemap.xml`) lists only the home URL. robots.txt does not disallow `/`.
- Off switch (back to everything noindex): `define('DIRS_INDEX_HOME_ONLY', false);` in wp-config.php, or option `dirs_index_home_only` = 0. Or redeploy 0.4.0.
- Check: `bash scripts/qa/home-only-check.sh https://ukgolfmap.co.uk`
- Later: the wave-1 procedure below replaces this (set `home_only` false, `enabled` true, and flip `blog_public`).

## Wave 1 on (one procedure — stays off until Damon says)

Do these three things together, only after a live review and Damon's explicit yes. Do not run this on the test site as a “go live”.

1. **Gate on.** In `directory-config.php` set `seo.index_gate.enabled` to `true`. Deploy that theme version (zip + runner). The allowlist is `inc/data/wave1.csv` (400 published courses). Hubs need at least `hub_min` (5) allowlisted courses. Utility, filter, sort, search and “next page” URLs stay noindex either way.
2. **`blog_public=1`.** On the live host only: `wp option update blog_public 1`. Check `/robots.txt` (it should allow crawlers) and that every page not in wave 1 still has `noindex`.
3. **Submit the sitemap.** In Google Search Console (and Bing Webmaster Tools) submit the one sitemap, `/wp-sitemap.xml`. The sitemap must list only 200, self-canonical, indexable URLs. Check a sample of filter URLs are absent and noindex.

To roll back: set `blog_public=0` first, then set the gate back to false and deploy. The site is hidden again.

## Checks before a push or a deploy

- `bash scripts/qa/version-check.sh "/workspace/golf/stack/wp" /workspace/golf/stack/www/wp-content/themes/dir-starter-child`
- `/workspace/golf/stack/wp eval-file scripts/qa/launch-switches-check.php`
- `/workspace/golf/stack/wp eval-file scripts/qa/index-gate-check.php`
- `python3 scripts/qa/title-sitemap-audit.py http://localhost:8083 /tmp/audit-0371.csv`
