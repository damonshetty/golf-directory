# UK Golf Directory (working name) – local test site

Built from the Directory Starter (Carp Directory's template, commit 80b6897) on 8 Oct 2026. Local only: no remote,
nothing pushed. Everything Carp (port 80, `fishing_dir`, `/var/www/html`) is never touched by these scripts.

| | |
|---|---|
| URL | http://localhost:8081/ (admin: /wp-admin/, user `admin`, password in `/workspace/golf/export/secrets-golf.txt`) |
| Web root | `/var/www/golf` (Apache vhost `/etc/apache2/sites-available/dirs-golf.conf`) |
| Database / user | `golf_dir` / `golf_dir` |
| Settings | `scripts/dirs.env` (git-ignored); committed copy `scripts/dirs.golf.env` |
| Versions | WordPress 7.1.3, GeoDirectory 2.8.189, Location Manager 2.3.39, BlockStrap 0.1.14 + blocks 0.1.60 (copied read-only from the carp site so they match the tested set) |
| Hidden | `blog_public` 0, every page `noindex, nofollow`; listings also noindex until "Owner reviewed" |
| Exports | `/workspace/golf/export/` (`golf_dir-*.sql.gz`, `golf-files-*.tar.gz`, mode 600) |

## Rebuild / backup
- Back up: `bash scripts/db/backup.sh --files`
- Rebuild everything from the newest export (after a box wipe): `bash scripts/rebuild-golf-site.sh --yes` (see "Rebuild after a box reset"; `--dry-run` first)
- Theme edits: `bash scripts/setup/install-local-site.sh --theme-only`
- Search tests (need listings; the full sets need the TEST courses):
  `sudo -u www-data wp --path=/var/www/golf eval-file scripts/qa/search-test-courses.php` (23 fake "(TEST)" courses, 2 of them closed, in all
  four nations), then `python3 scripts/qa/search-test.py scripts/qa/search-tests-golf-full.csv --base http://localhost:8081`
  and the same for `search-tests-carp-parity.csv` / `search-tests-golf-012.csv` / `search-tests-golf.csv`, then `... search-test-courses.php delete`
  (removes posts, detail rows, attachments, reviews, unused location rows and search caches). The test CSVs take the optional
  columns expect_text / reject_text (several joined by ` && `), expect_title and url.
- Venue-kind tests (0.3.0): after the TEST courses also run `... eval-file scripts/qa/search-test-venues.php`, then
  `search-tests-kinds-030.csv` (run the six older sets BEFORE adding the venues: their counts assume courses only).
- Reviews/comments off (re-apply any time): `sudo -u www-data wp --path=/var/www/golf eval-file scripts/setup/reviews-off.php`
- Kind category renames / WordPress sample removal (idempotent): `... eval-file scripts/setup/kind-terms.php`, `... eval-file scripts/setup/remove-sample-content.php`

## Rebuild after a box reset (golf-only sources, 19 Oct 2026)
Nothing is copied from the carp site (/var/www/html, /workspace/launch, carp databases). Sources: WordPress core from
wordpress.org (`WP_VERSION=7.1.3`, `WP_LOCALE=en_GB` in scripts/dirs.golf.env) and the golf-owned plugin bundle
`/workspace/golf/export/golf-plugins-YYYYMMDD.tar.gz`. The bundle holds plugins/ (GeoDirectory 2.8.189, Location
Manager 2.3.39, BlockStrap blocks 0.1.60), mu-plugins/, themes/blockstrap (0.1.14) and GOLF-PLUGINS-MANIFEST.txt; it is
outside the repo and never committed. Make a new bundle after any plugin update:
`sudo tar -czf /workspace/golf/export/golf-plugins-$(date +%Y%m%d).tar.gz -C /var/www/golf/wp-content plugins mu-plugins themes/blockstrap`
(add a manifest from `wp plugin list`). The installer refuses WP_SOURCE_DIR / LM_ZIP / PLUGIN_BUNDLE under carp paths.

**Check first (changes nothing):** `bash scripts/rebuild-golf-site.sh --dry-run`. It shows the dump, checks that it ends with
"Dump completed", and lists the uploads tar, the bundle and its manifest, the wordpress.org URL (HTTP 200) and whether the
secrets file is reused.

**Scripted rebuild:** `cp scripts/dirs.golf.env scripts/dirs.env` (if it is missing), then
`bash scripts/rebuild-golf-site.sh /workspace/golf/backups/<dump>.sql.gz --yes`. This runs install-local-site.sh (core
from wordpress.org with checksums, plugins from the bundle, existing secrets reused, `Listen 80` commented out, vhost on
8081), restores the dump and the uploads, syncs the admin password, theme, reviews-off, kind-terms and sample removal.

**Manual steps used on 19 Oct 2026** (the same order; use them if the script fails part-way):
1. Packages: `sudo apt-get install apache2 libapache2-mod-php8.4 php8.4-zip` (plus mariadb-server and PHP extensions if
   missing). `/usr/sbin/policy-rc.d` (exit 101) stops apt from starting Apache on port 80. Comment out `Listen 80` in
   /etc/apache2/ports.conf, `sudo a2dissite 000-default`, `sudo a2enmod rewrite`.
2. WP-CLI: official phar from github.com/wp-cli/builds into /usr/local/bin/wp. Always run it as
   `sudo -u www-data HOME=/tmp wp --path=/var/www/golf` (without HOME=/tmp it fails on a fresh box).
3. Core: `wp core download --version=7.1.3 --locale=en_GB` into /var/www/golf (check md5/checksums). Delete the default
   plugins and themes.
4. Plugins: extract the bundle into /var/www/golf/wp-content (`plugins mu-plugins themes/blockstrap`). On 19 Oct they came
   from export/golf-files-20261009-034141.tar.gz, before the bundle existed.
5. Database: check the dump is complete (core CREATE TABLEs, last line "Dump completed"; never a partial dump starting with
   DROP TABLE). Create golf_dir and user golf_dir with the password from export/secrets-golf.txt (never print it), then
   restore. 19 Oct: backups/golf_dir-20261019-051542-pre-island-towns.sql.gz.
6. wp-config: `wp config create` with the secrets plus WP_DEBUG true, WP_DEBUG_LOG true, WP_DEBUG_DISPLAY false,
   DISALLOW_FILE_EDIT, WP_ENVIRONMENT_TYPE local; chmod 640. .htaccess: the standard WordPress block.
7. Apache: /etc/apache2/sites-available/dirs-golf.conf (`Listen 8081`, DocumentRoot /var/www/golf, AllowOverride All),
   `sudo a2ensite dirs-golf`, `sudo apache2ctl start` ("service" is blocked by policy-rc.d). Check: `ss -ltn` shows only
   *:8081 for golf, never :80. `sudo mkdir -p /var/www/dirs-mail` (owned by www-data).
8. Theme: `DIRS_ENV=scripts/dirs.golf.env bash scripts/setup/install-local-site.sh --theme-only` (theme, mu-plugins, drop-ins
   from the repo working tree). Admin password synced to the secrets file. Run reviews-off, kind-terms and
   remove-sample-content. Check blog_public 0 and the noindex meta.
9. Re-apply any data change made after the dump (19 Oct: health/island-towns/apply.php plus nearby-towns for its 20 posts).
10. Verify: counts per nation (2,290: England 1,643, Scotland 432, Wales 136, NI 79), the full QA
    (`bash scripts/qa/run-all-search.sh /workspace/golf/qa-runs/<name>`, then compare-runs.py against the last good run: 0
    `old PASS -> new FAIL`), closure-test, landmass-check, counts-check, xss-check. Take a backup afterwards.
11. Not restored automatically: the GeoDirectory licence key (not stored in the DB; re-enter it) and the QA clone on 8082
    (database golf_qa).

## Process rules (0.3.25, Carp lessons, 16 Oct 2026)

- **Back up before and after** every batch (`bash scripts/db/backup.sh`, sha256 printed). Before any live deploy also back
  up the **live** DB: phpMyAdmin quick export (SQL, gzip) downloaded to Damon's PC (`<golf-backups-folder-on-owner-PC>`),
  sha256 compared with the host copy. Local copies alone are not a backup of the live site.
- **Never import a partial SQL dump that starts with `DROP TABLE`** (it wiped Everything Carp's local test site on 15 Oct).
  Restore only full exports with `scripts/db/restore.sh`.
- **Deploy only via the `wordpress-theme-deploy-via-upload-runner` skill**: push to GitHub, back up, upload the zip plus a
  one-time token runner, run check, data dry run then apply, deploy, check live. Theme code only, never the live DB.
  Nothing goes live without Damon's yes; the site stays noindex until he says so.
- **Independent reviewer pass after each batch**: a fresh agent (or person) who didn't make the changes reads the diff and
  checks the pages before the batch counts as done.
- **Counts must agree everywhere**: `python3 scripts/qa/counts-check.py` (home links vs the pages they open, total vs
  database, /places/, nations added up, /llms.txt). Run it after every data or wording change.
- **Website health pass** monthly and before launch: `python3 scripts/qa/site-health.py sites.tsv report.csv` (robots.txt
  respected, UA golf-directory-research, max 4 at once, no CAPTCHA bypass), then
  `wp eval-file scripts/qa/site-health-apply.php report.csv [dry]`. "bad" hosts go into option `dirs_bad_hosts` (website,
  booking and prices links hidden; listing stays) and the listing gets post meta `_dirs_review_flag` (re-check phone,
  prices, hours). "suspect" rows are checked by a person in a browser. Hacked sites are **never** put on Damon's to-do list.
- **After any wp-admin edit**, check the public page (GeoDirectory number fields used to save empty as 0.00).

## Changes from the starter (golf must-haves from /workspace/golf/research/listing-fields.csv)
- `access_type`: added `members_only` ("Members only" badge). Restricted = `visitors_some_days` / `members_guests`.
- `course_status` (new): open / temporarily_closed / permanently_closed. A closure here wins over the text regex
  (theme: `dirs_closure_info()`; labels in config `course_status`).
- `handicap_limit` (new): visitor handicap limit in the club's words, shown in Key facts and Compare.
- `price_season` + `prices_checked` (new): shown under the green fee table ("Green fees checked 8 October 2026 · 2026
  summer rates"). `last_checked` stays the whole-listing check date.
- `holes`: added 12. Strip/cards now read "9 and 18 holes" instead of "9,18 holes".
- Yes/no facilities (new): `par3_course`, `footgolf`, `adventure_golf`, `simulators` (On site rows + Facilities filter
  + search words footgolf / foot golf / adventure golf / crazy golf / mini golf / simulator).
- Course type: added `clifftop` category (only when the club uses the word).
- Fixes: `sample-listings.php delete` now also removes GeoDirectory detail rows; `backup.sh` names dumps to the second.

## 0.1.1 (8 Oct 2026): search parity with Everything Carp 1.5.64
The search code (typos, country / county / council area / town / postcode search, aliases, two-Bangor cards, no-results
suggestions, filters) was already carp 1.5.64's. This release fixes what differed and what testing showed:
- Site setting `location_country` was "United States"; now "United Kingdom" (also in `install-local-site.sh`).
- NI county names are stored the carp way on save: "County Londonderry" / "Co. Derry" etc. -> "County Derry / Londonderry"
  (page slug `county-londonderry`, as carp), "Co. Armagh" -> "County Armagh" (`dirs_canonical_region()`, inc/location.php).
- Town / county typos that tied a county alias with the town ("Edinbrugh", "Cardif") gave 0 results: now the town/county.
  (The same bug is in carp 1.5.64: "Cardif" gives 0 there.)
- A bare county name beats course names: "Armagh" -> County Armagh even with "Armagh City Golf Club"; "Down" -> County Down
  (not Downham Market, not only Royal County Down). A bare town still yields to a course name, as on carp
  ("Sevenoaks" with a "Sevenoaks ..." club = name search).
- NI postcodes (BT): no centroid table (needs an LPS licence), so a BT postcode now lists Northern Ireland's courses with a
  note instead of every UK course.
- Typed filters: more phrases (visitors welcome, pay as you play, nine hole, under £30 / cheapest, no handicap certificate,
  twilight golf, book online, club hire, pro shop, lessons, food, accommodation, practice area, simulators...) and
  `search.ignore` words (junior, society, kids, ladies, free...) dropped from a search instead of turning it into a name
  search, as carp's 'ign' list. More filler words (venue, britain, where to play...).
- CSS colour for the `clifftop` type pill.

## 0.1.2 (8 Oct 2026): town + club names, closed courses, NI towns
- **Town also in course names** ("St Andrews", "Sevenoaks", "Portrush"): the town search runs with those courses first
  (wherever they are, even 50+ miles away), then every course within 25 miles; the intro says why. A word in more than
  12 names stays a name search. Exact course names ("Royal Portrush", "Sevenoaks Heath") are still name searches.
- **Closed courses** (course_status temporarily / permanently closed, or a full closure in the text, i.e. the red
  "Closed" chip): left out of browse, filtered, town / county / nation and Near me results, maps, home and location
  counts, area-card counts and nearby lists (`dirs_closed_ids()`, `dirs_join()`, `dirs_open_sql()`). A name search with
  no filters still finds them, with the chip. Their cards show no "Green fee from" and no "Book online". As-you-type
  suggestions show them only when their name is typed, tagged "Closed"; never for a town. A closed course named after
  a town never goes to the top of that town's search. Club pages still list every course.
- **NI towns and villages**: `inc/data/ni-places-osni.php` (265 places from the OSNI gazetteer, OGL; built by
  `scripts/data/build-ni-places.py`), so "Newry", "Ballycastle", "Crossmaglen" find the place and the courses within
  25 miles with no course there. Left out on purpose: names that are also a GB town / village / suburb (e.g. Holywood,
  Moira, Crumlin, Dundonald, Acton), one letter from a GB town (Dunbarton, Seaforde, Tobermore) or ordinary / golf
  words (Eden, The Spa, Garrison); the build script's `--report` lists them.
- BT postcode fallback unchanged. Search index format v7 (closed flag on each row).

## 0.2.0 (8 Oct 2026): field set locked after the Phase 3 pilot
Decisions of 8 Oct 2026 (Damon may object; see /workspace/golf/plan/golf-directory-plan.md "Decisions"):
- **Unknowns hidden.** The "Not yet listed: …" / "Not published by the club yet" line is gone (config `venue.show_gaps`
  false; the old `gaps_line` text is removed). A course with no prices shows "See the club’s website for green fees".
- **Prices.** New `green_fee_from` (FLOAT) = cheapest current-season public visitor green fee, shown "Green fee from £X"
  with `price_season` + `prices_checked`; first in `prices.headline`. New `course_fees` (textarea, "Course | fee | season"
  per line) = per-course "from" prices at multi-course venues ("By course (from)" table; lines naming members are
  skipped). Weekday / weekend / 9-hole / junior fee columns stay (legacy, not researched); twilight stays for its filter.
- **Hire and practice merged.** `hire` multiselect (buggies, buggies_conditions, trolleys, clubs) + `hire_notes`;
  `practice` multiselect (range_bays, practice_ground, short_game). The old yes/no fields `driving_range`,
  `practice_area`, `buggy_hire`, `trolley_hire`, `club_hire` were dropped from the test site (0 listings held them).
  Filter keys / URLs / typed searches are unchanged: `fac=buggy_hire` now matches hire = buggies or buggies with
  conditions (filter option index 3 maps a key to values in a merged column); `fac=driving_range` = range bays.
  "On site" shows "Buggy hire, with conditions" with the hire note.
- **Access badge** `guests_only` ("Guests only": hotel or holiday-park guests only).
- **Pin source** `os_access_point` (OS Open Greenspace entrance, checked against the official postcode). Not in
  `venue.pin_confirmed`, so it does not unlock Directions until Damon says so.
- **Booking hosts.** `booking.hosts` = booking systems / venue engines seen on clubs' own sites in the pilot. A Book
  button now needs the exact vetted URL (per-post allowlist, unchanged) AND an approved host or the club's own domain
  (`dirs_booking_host_ok()`). GolfNow is not an approved host.
- **Affiliate links built, OFF.** Config `affiliate` (enabled false) + admin-only field `partner_links`
  ("Partner | URL | price seen | date seen"); `dirs_partner_links_html()` prints nothing while off, and when on only
  lists approved hosts under the club's own button, tagged Ad, rel="sponsored". Never used as a price or in filters.
- **Field descriptions** now say what is researched: must-haves / optional-when-published / not researched for golf
  courses (dogs, accessibility, opening hours, extras). Opening hours stay for ranges, footgolf/adventure, crazy/mini.
- `make-fields.php` takes `update` (refresh options/descriptions of existing fields) and `drop=a,b` (remove fields
  that left the JSON). Applied here with:
  `... make-fields.php setup/fields-golf.json update drop=driving_range,practice_area,buggy_hire,trolley_hire,club_hire`
- Tests: TEST courses use the merged fields; new `scripts/qa/search-tests-golf-020.csv` (8). All 231 pass.

## 0.2.1 (8 Oct 2026): OS access point pins unlock Directions
- `venue.pin_confirmed` now includes `os_access_point` (OS Open Greenspace vehicle entrance checked against the club's official postcode). Decided 8 Oct 2026, Damon may object.
- Test fixture Harlech Links uses `pin_source = os_access_point`; new `scripts/qa/search-tests-golf-021.csv` (Directions shown for it, still hidden for a postcode pin). All sets pass: 80 + 82 + 42 + 19 + 8 + 2 = 233.

## 0.3.0 (8 Oct 2026): venue kinds (driving ranges, pitch and putt, footgolf, crazy golf) + reviews off
- **Kinds** (config `kinds`, code `inc/kinds.php`): five top-level categories: Golf courses (`golf-courses`), Driving ranges
  (`driving-ranges`), Par 3 / pitch and putt (`par-3`, the old type), Footgolf / adventure golf (`footgolf-adventure-golf`),
  Crazy / mini golf (`crazy-mini-golf`). A multi-activity venue is ONE listing tagged into every kind it offers; golf courses
  stay as course rows under the club. Kind pages are the GD category archives (`/places/category/driving-ranges/`, plus
  country/county/town: `/places/category/driving-ranges/england/west-yorkshire/leeds/`). `?kind=range,crazy` filters
  ("What to play"); a single `?kind=` or old `?type=pitch` 301s to the kind page.
- **Auto-tagging** (`dirs_kinds_sync`, on every GD save): practice = range bays → Driving ranges; par3_course → Par 3; footgolf /
  adventure_golf → Footgolf; a listing with no kind → Golf courses. It only adds, never removes.
- **New fields** (`setup/fields-golf.json`, applied): `range_/pitch_/footgolf_/crazy_price_from` (number) + `_price_unit`
  ("50 balls", "per round", "adult, 18 holes"). Shown as "From £6 (50 balls)" with "Prices checked {date}"; no price → "See the
  venue's website for prices". Opening hours show when published.
- **Golf-only facts** (config `venue.golf_only`: par, yardage, handicap limit/certificate, dress code, visitor times) are hidden for
  non-golf venues (pitch and putt keeps par/holes). Golf-only filters (handicap, holes, fee bands…) hidden on non-golf kind pages.
- Search: kind phrases and misspellings in config `search.intent` ("driving range near Leeds", "crazy golf Cornwall", "pitch & putt",
  "pich and putt", "minigolf", "fotgolf", "adventure golf" = footgolf + crazy golf). Pure filter words now also apply when the
  separate location box is filled ("driving range" + near "Leeds").
- Home: "What do you want to play?" kind tiles with live counts; location pages: "What's here in {place}" tiles; map pins/dots
  coloured per kind (points JSON item 6: g/r/p/f/c) with a legend; breadcrumbs Home › Driving ranges › England › … ; titles
  "Driving ranges in Leeds: 3 driving ranges"; JSON-LD SportsActivityLocation for non-golf venues.
- Wording: site-wide nouns stay "course/courses" (tests assert them); kind pages use the kind's noun; range/footgolf venue pages
  say "venue". Cards say "View course ›" / "View driving range ›" per listing.
- **Reviews, ratings and comments OFF** (undecided, must not be on the site): config `reviews.enabled = false`, `inc/reviews.php`
  closes comments/pings, refuses REST comments, hides any stored comments; `scripts/setup/reviews-off.php` (idempotent; run by
  `install-local-site.sh` and `rebuild-golf-site.sh`) sets GD `disable_reviews` = 1 on every post type, default comment/ping
  status closed and closes comments on all posts. Existing comments are kept (hidden), not deleted. Venue pages no longer load
  jQuery / geodirectory.min.js while reviews are off.
- Mobile: the long site name now wraps on phones (the saved heart and menu button were off screen at 390px); the "Prices" label
  before "See the club's website…" is screen-reader only; card footers wrap.
- Tests: TEST venues `scripts/qa/search-test-venues.php` (11 "(TEST)" venues: ranges, pitch and putt, crazy/mini golf, footgolf,
  a multi-activity golf centre, one closed); new `scripts/qa/search-tests-kinds-030.csv` (42, incl. "no review form / stars"
  rows) runs with TEST courses + TEST venues; the six older sets (233) run with TEST courses only. `search-test.py` takes
  optional `expect_page` / `reject_page` (raw HTML/JSON). Delete both with `... search-test-courses.php delete` (also resets the
  Location Manager count cache). All pass: 233 + 42 = 275.

## 0.3.1 (8 Oct 2026): wording, adventure golf, members-only facilities, golf feature fields
Decided 8 Oct, Damon may object (plan items 26-31).
- **Wording:** "course" only for golf courses (and par 3 / pitch and putt). Kind nouns: driving range(s), footgolf venue(s),
  crazy golf venue(s). Home stats: "N golf courses" (golf + par 3), "N driving ranges", "N crazy golf", plus "N places to play"
  first when the site lists more than golf courses (config `home.stats`, `home.stats_total`). A result list that mixes courses
  with ranges / footgolf / crazy golf says "places to play" ("Golf near Leeds: 6 places to play", "Golf in the UK: 32 places
  to play"; config `nouns.mixed`, `nouns.mixed_all`; `dirs_query_has_noncourse()` re-runs the main query without LIMIT). Home
  and location pages use "places to play" once any non-course listing exists; golf course-type tiles always say courses.
  The header always says "Find a course". Titles / meta descriptions no longer repeat the count.
- **Adventure golf = crazy / mini golf.** Kinds renamed: "Footgolf" (`footgolf`) and "Crazy, mini and adventure golf"
  (`crazy-mini-adventure-golf`); old slugs 301 (config `old_slugs`). `adventure_golf` = yes now tags crazy golf.
  `scripts/setup/kind-terms.php` renames the terms (idempotent; run by install before make-categories and by rebuild).
- **Auto-tagging only for public facilities:** `practice` gets `range_members` ("Driving range (members only)");
  `par3_course` / `footgolf` / `adventure_golf` get `members` ("Members only"). Only range_bays / yes tag a kind.
- **New fields (hidden when empty):** `course_rating`, `slope_rating` (golf only, from the club's scorecard),
  `society_deals` (club's words with date; goes through the money-safety note filter), `photo_permission` (admin only).
- **Home chips:** 6 (Pay and play back): 2 x 3 grid on phones, one line on desktop from 1100px.
- **Card place line:** the county is left out when it is just the town again ("Cardiff, Wales", "Glasgow, Scotland",
  "Edinburgh, Scotland"; `dirs_county_repeats_town()`). "Belfast, County Antrim" stays (a real county).
- **WordPress samples removed:** `scripts/setup/remove-sample-content.php` (Hello world post, sample comment, Sample Page;
  run by install and rebuild).
- Map check: result maps fit all listed results (pins verified inside the map at 390 and 1440); the desktop map is taller
  than the first screen, so the first screenshot only shows its top.
- Tests: TEST venues now 12 (Alwoodley Members: members-only range / academy course); `search-tests-kinds-030.csv` 49 rows;
  older sets 233 (home row now "21 golf courses"). All pass: 233 + 49 = 282.

## 0.3.2 (8 Oct 2026): filters, AI search readiness, guide pages
Decided 8 Oct, Damon may object (plan: "Filters and AI search readiness", "Visitor growth").
- **Filters:** new "Society deals" toggle (`society` = `society_deals` not empty; golf + par 3 pages). Typed phrases
  "society golf", "golf society (deals)", "society days", "societies" etc. now apply it (intent `society`; no longer ignored).
  Facilities "Adventure golf" is now "Crazy, mini or adventure golf" and also matches the crazy kind; "Footgolf" also matches
  the footgolf kind (filters.php: option index 3 `array('@kind', slug)`). The holes filter is hidden on crazy golf pages.
  Not added: "Winter rates" (no field; would need a new field), and filters for rarely published fields (visitor times, dress
  code): add when the fill rate is good.
- **One JSON-LD block per listing:** `@graph` with the venue (GolfCourse for golf, SportsActivityLocation otherwise) and
  BreadcrumbList (`dirs_venue_jsonld_graph()`); GeoDirectory's own schema stays removed. Only visible facts; no review / rating
  markup; `geo` only when the pin is confirmed.
- **Summary** (`dirs_venue_summary()`, inc/ai-search.php): plain sentences under the H1 from verified fields only (kind, holes,
  town, access, dated from-price, booking link); closed listings only say so. Hidden facts never used.
- **Checked line** on every listing: "Checked on <date> on the club's website (domain)" with a link to the source
  (owner / official PDF / official body wording too). Key facts shows "Last checked" + "Report a change".
- **FAQs on county and town pages** (`dirs_location_faqs()`): how many courses (par 3s and other kinds), cheapest green fee with
  its date (only if the cheapest fee is dated), pay and play, links, driving ranges. Skipped below `thin_page_min` (3) listings
  or under 2 questions (config `faq`). FAQPage JSON-LD built from the same text.
- **/llms.txt** (site, data sources, how facts are checked; X-Robots-Tag noindex while the site is noindex).
- **robots.txt bot policy** (from the carp handover snippet): allows Googlebot, Bingbot, OAI-SearchBot, ChatGPT-User,
  PerplexityBot; blocks training bots and SEO scrapers (`dirs_robots_allowed_bots` / `dirs_robots_blocked_bots`). The whole
  site is still noindex. Launch checklist: "Bing Webmaster Tools submission at launch".
- Everything above is in the HTML (checked with curl and JS-off screenshots).
- **Guide pages** (inc/guides.php): `/guides/{slug}/` from config `guides.items` (none yet). A guide is live only with at least
  `guides.min` (5, or its own `min`) qualifying listings: dated check, official / owner source, open, matching filters (and a
  dated price for price-fact guides). Otherwise 404, and it is not linked or put in the sitemap. Live guides: ItemList +
  BreadcrumbList JSON-LD and a method note. No guide content until real data is imported.
- **QA clone** (because the branding job's "(TEST design)" listings are in golf_dir): database `golf_qa` served by
  `php -S 127.0.0.1:8082` with `/workspace/golf/qa-clone/router.php`; WP-CLI with
  `--require=/workspace/golf/qa-clone/qa-consts.php`. Nothing in /var/www/golf changes for it.
- Tests: `scripts/qa/search-tests-ai-032.csv` (26) and `scripts/qa/ai-search-check.py` (parses every JSON-LD block, checks
  one block per listing, schema.org types, FAQ text = visible text, summaries, checked line, llms.txt, robots.txt, guide
  live / 404). `scripts/qa/guides-test.php` adds TEST guides (`delete` removes them). All pass on the clone: older sets
  233, kinds-030 49, ai-032 26, ai-search-check 2462 checks.

## 0.3.3 (8 Oct 2026): small fixes found by the branding job
- **Ratings:** course and slope ratings print as short values with their decimals ("71.2", "132"), no sentence full stop
  (config `venue.facts` format `%s`; `dirs_decimals()`).
- **Opening hours** keep their line breaks: each stored line is cleaned and escaped, joined with `<br>` (`dirs_hours_lines()`);
  the strip shows the first line; closure sentences and schema `openingHours` treat a line break as a separator.
- **Version:** style.css and DIRS_VER now 0.3.3 in the repo and the deployed theme; check with `bash scripts/qa/version-check.sh`
  (repo, deployed copy and WordPress must agree; asset `?ver=` is the file time, not the version).
- **Weather:** live forecasts are OFF by default (`weather.enabled` false; Open-Meteo's free API is non-commercial). Turn on
  only after Damon approves a paid / commercial plan. While off, nothing is fetched and the listing shows a plain link to the
  Met Office forecast for the pin (`weather.fallback` = 'metoffice', geohash URL; '' shows nothing). The design skins keep
  their own placeholder only (one line in inc/design.php sets `fallback` to '').
- **Checker:** the Key facts box has `data-ds="key-facts"`; `ai-search-check.py` keys off that (skins rename the heading),
  and also checks ratings, no Open-Meteo while weather is off (`--weather-live` skips that), and the Met Office link form.
- Tests: `scripts/qa/search-tests-fix-033.csv` (5; run with TEST courses + venues). TEST venues fixture now gives Aireborough
  ratings and two-line hours. All pass on the golf_qa copy: 233 + 49 + 26 + 5, ai-search-check 2537 checks.

## 0.3.4 (8 Oct 2026): near place search, XSS hardening, guide templates, fee wording
- **Near search** (`inc/near.php`, ported from carp's fix, `/workspace/launch/near-ni-20261008/RESULTS.md`): a typed place
  is looked up in our own tables first (all four nations: county / council area / nation names, `uk-places-nations.php`,
  `ni-places-osni.php`, Location Manager towns and the new `inc/data/uk-towns-osm.php`: 16,915 OSM cities, towns and
  villages), then postcodes.io exact names (GB), then close spellings with a "Closest match to “X”" note. Nation and
  county hints work ("Bangor NI", "Newport Wales", "Richmond, North Yorkshire", "Moira Co Down"). A name that is more than
  one place (Bangor, Newport, Newcastle, Moira, Richmond, Holywood, Ashford…) is never guessed: choice cards with county
  and nation (near box: all listings below until one is picked; search box: cards only). Distances use the OSM town
  centre, not the first listing's pin. A typed county or nation opens its area page (302) on a plain search; with other
  filters it becomes the area filter. "Edinbrugh" / "Glasgo" go to the city, not the "City of …" council area.
  NI postcodes: unchanged rule (no LPS licence): Northern Ireland A–Z, the "not available yet" message, no distances.
  Data, licences and rebuild steps: `DATA-LICENCES.md`; credit line `credits.places` now says "Place names and town centres".
- **Security:** every JSON printed inside a `<script>` (JSON-LD, map data) now uses `DIRS_JSON_SCRIPT` /
  `dirs_json_script()` (JSON_HEX_TAG|AMP|APOS|QUOT). Found: the search BreadcrumbList JSON-LD had no HEX flags at all and
  the ItemList "Results for …" name carried raw visitor apostrophes (a latent `</script>` break-out guarded only by
  sanitize_text_field); map data (`ds-mapdata`, which includes the query) had no flags. No live injection found: HTML and
  attributes were already escaped. New `scripts/qa/xss-check.py` (14 payloads × 26 routes + 9 plain pages, default and
  `--design aplus`; also fails on any raw `< > & '` inside inline JSON).
- **Guides** (`inc/guides.php`, carp rules from `/workspace/handover/guides.md`): `/guides/` index, breadcrumb Home ›
  Guides › guide, short factual intro, "How this list is made" box generated from the rule (filters, verification,
  exclusions, order, minimum), "Details checked {month}" plus the card price on every card, members / guests only and
  closed venues always out, a published price required, 5+ listings or 404, "best" refused in titles, ItemList +
  BreadcrumbList + Open Graph, sitemap with lastmod = latest check, one llms.txt line when any guide is live, transient
  `dirs_guides_v1`. Templates (`guides.templates`): visitors welcome / pay and play / twilight / under £30 per county,
  links per nation (the club must say "links" itself: name or description), golf courses / driving ranges / crazy golf
  near 18 big cities (25 miles straight line to exact pins only, nearest 15). `guides.live` is **false**: none publish
  until real checked data is imported (tests use the option `dirs_guides_preview`).
- **Fees:** new field `green_fee_from_covers` (`setup/fields-golf.json`, applied with make-fields.php; config
  `fields.fee_covers`); an import CSV takes it as a column of that name. Cards, venue strip and meta descriptions now say
  "Green fee from £90 (weekday, 18 holes)" or "Green fee from £35 (Summer 2026)" instead of "(Visitor green fee, from)";
  the fee table row is "Cheapest visitor green fee (weekday, 18 holes)".
- Default look keeps Sign in / Register / Add a course (Damon to decide).
- **Tests:** older sets 233, kinds 49, ai-032 26, fix-033 5, new `search-tests-near-034.csv` 53 (run with courses +
  venues), ai-search-check 2322; guides: `guides-test.php` then `search-tests-guides-034.csv` 13, `guides-check.php` 26,
  ai-search-check `--guide …` 2433; xss-check 373 requests × 2 designs, 0 problems; browser check: payloads in both boxes
  fire no dialog. `search-test.py` takes an optional `expect_status` column. golf-012 "Holywood" now expects both choice
  cards (was: left out). Version 0.3.4 (style.css + DIRS_VER, repo and deployed).

## 0.3.5 (8 Oct 2026): choice cards, place URL validation, links wording
Each item below: **decided 8 Oct, Damon may object.**
- **Choice cards** (`inc/near.php` `dirs_near_resolve`): cities and towns always count; a village counts only if a
  published listing is within 10 miles (`dirs_near_has_listing`). Max 5 cards, ordered by OSM place rank (city, town,
  village; we have no population figures), then the exact name before longer names ("Newport" before "Newport-on-Tay"),
  then A–Z. The "add the county" hint stays. If only one place is left after the village rule it is used, with a note
  naming the others: "Showing courses near Moira, County Down… Also called Moira: Moira, Leicestershire, England (or add the
  county…)". If every candidate is a village with no listing near, the old top-rank cards are shown. Same-name places
  within 10 miles in one nation stay merged (as 0.3.4).
- **/places/?town= and ?county=** (`inc/filters.php` `dirs_place_known` + a `template_redirect`): only a town or county
  that is in our place list (listing towns/counties first, then the OSM/OSNI place tables) filters the page, always
  shown in our own spelling ("leeds" → "Leeds", "Co Down" → "County Down"). Anything else never reaches a heading,
  title or breadcrumb: if the near resolver can place it (typo, ambiguous name) it 302s to the search page's near flow
  ("Closest match to …" / choice cards, other safe filters kept); otherwise a real 404 (status 404, the 404 template).
  Markup that sanitises to nothing, or an array (`town[]=`), is also a 404, not the unfiltered list. An empty `?town=` is
  simply no filter.
- **Typed county** on the search box: still jumps to the county page (no change).
- **Links guide** (`inc/guides.php`): new admin field `links_wording` ("Links, in the club's words", `setup/fields-golf.json`,
  config `fields.links_wording`): the club's exact words from its official site, e.g. "championship links course". A
  club counts for a links guide only when that field contains the word "links". The name/description match is now only
  a review queue: `wp eval-file scripts/qa/links-review.php > links-review.csv` lists clubs with "links" in the name or
  description and an empty `links_wording` (someone checks the official site and fills the field, or leaves it empty).
  Guide rules box: "Only courses whose own website calls them a “links” course; we record the club’s exact words."
- **OSM credit wording** unchanged; the OSM town list (`inc/data/uk-towns-osm.php`) stays separate from listings data.
- **Tests:** older sets 233 (golf-012 Holywood: Co Down town plus the "Also called" note), kinds 49, ai-032 26, fix-033 5,
  near-034 53 (Moira and Holywood now a single place plus the note), new `search-tests-fix-035.csv` 15 (Ashton/Addington/
  Newport/Newcastle cards, unknown town/county 404s, markup and array 404s, Leeds/Co Down canonical, typo redirect),
  ai-search-check 2322; guides 13 (Wales links guide: Harlech only), guides-check +2 asserts (review list has Rhosneigr,
  not Harlech; links rows are Harlech only), ai-search-check with guides 2431; xss-check 373 requests × 2 designs, 0
  problems; screenshots at 390 and 1440 px (`/workspace/golf/qa-shots/fix-035/`, no sideways scroll, no dialogs fired).
  Version 0.3.5.

## 0.3.6 (8 Oct 2026): Sport NI pins, strict Northern Ireland pin rule
- New `pin_source` value **`sportni_checked`**: the Sport NI Active Places NI point (OpenDataNI, OGL), checked against
  the club's official address and OSNI Open Data. HIGH confidence like `os_access_point`: map pin, Directions, schema
  geo (`venue.pin_confirmed`; field option in `setup/fields-golf.json`, applied with make-fields.php `update`).
- **Northern Ireland pins** (`venue.pin_strict_countries`): an NI listing's pin appears only when it is confirmed.
  Medium / low / unchecked NI pins show no map, no Directions, no coordinates anywhere: venue page (the Location box says
  "We don’t show a map pin for this course yet: its position has not been checked against the official address" and
  links the club website), nearby lists/maps (`dirs_venue_nearby`), list and club maps (`dirs/v1/points`), guides
  (`dirs_pin_confirmed_sql`), and GeoDirectory's own REST output (`geodir/v2/markers`, `geodir/v2/places`). Helpers:
  `dirs_pin_shown()`, `dirs_pin_shown_sql()`, `dirs_pin_confirmed_sql()` in `inc/venue-tools.php`.
  Great Britain is unchanged (approximate pins show with "Pin position is approximate").
- Decided 8 Oct, Damon may object:
  - `venue.pin_country_only`: `sportni_checked` counts only in Northern Ireland and `os_access_point` (OS Great Britain
    data) only in England, Scotland and Wales; anywhere else it is treated as unchecked.
  - A hidden NI pin's Met Office link uses a 5-character geohash (about 5 km) so it never gives away the unchecked point.
  - Nearby lists leave out NI listings with hidden pins (their distance would come from the unchecked point). With few
    checked NI pins, an NI page's "nearby" can be across the sea until more pins are checked.
- **Credits** (`credits.places`, new `credits.pins_ni`, `DATA-LICENCES.md`): LPS's own statement "Contains LPS
  Intellectual Property © Crown copyright and database right 2025 … Open Government Licence" (2025 = the OSNI release
  used) and "Contains Sport Northern Ireland Active Places NI data, licensed under the Open Government Licence (OGL v3.0)".
  Link text is short ("OGL v3.0") so the footer wraps cleanly on phones.
- **Tests:** new `search-tests-pins-036.csv` (12, run with courses + venues): Royal County Down fixture =
  `sportni_checked` (map, Directions, geo); Belfast Parkland (postcode), Armagh (`os_access_point` in NI), Enniskillen
  (`osm_approximate`) hidden; Sevenoaks (`sportni_checked` in England) approximate, no Directions; Harlech still unlocked;
  points feed, County Down feed, GeoDirectory markers and places API; footer credits. `ai-search-check.py` accepts the
  5-character Met Office link only on a hidden-pin page. All sets: older 233, kinds 49, ai-032 26, fix-033 5, near 53,
  fix-035 15, pins 12, ai-search-check 2325; guides 13, guides-check, ai-search-check with guides 2434; xss-check 373 × 2
  designs, 0 problems. Screenshots 390 / 1440 px: `/workspace/golf/qa-shots/pins-036/` (no sideways scroll).
  Version 0.3.6.

## 0.3.7 (8 Oct 2026): honest pin wording, nearby never crosses the sea, OSNI credit
Each item below: **decided 8 Oct, Damon may object.**
- **Pin wording** (`venue.pin_notes`): a confirmed pin says where it came from: official_site "Pin checked against the
  club’s address."; official_map "Pin taken from the club’s own map."; owner "Pin position confirmed by the club.";
  os_access_point (GB only) "Pin at the course entrance (Ordnance Survey open data)."; sportni_checked (NI only) "Pin from
  Sport NI open data, checked against the club’s address." Only genuinely approximate pins (postcode, OSM, or a source
  outside its country) keep "Pin position is approximate, so we don’t give map directions."
- **Nearby** (`dirs_venue_nearby`, new `inc/landmass.php`): only venues on the same landmass and within
  `venue.nearby_max_miles` (30, straight line). Landmasses: Northern Ireland (and any non-GB country) on its own; GB
  mainland (bridged islands such as Anglesey, Skye, Seil, Eriska, Hayling count as mainland); and each ferry island
  group: Isle of Wight, Scilly, Isle of Man, Orkney, Shetland, Western Isles, Arran, Great Cumbrae, Bute, Gigha, Colonsay,
  Iona, Coll, Tiree, Islay and Jura, Mull. Whole-island counties decide by county; the others by an outline drawn in the
  sea, guarded by council area (Morvern is Highland, so never Mull; Kintyre is Argyll and Bute, so never Arran). Checked
  by `scripts/qa/landmass-check.php` (106 known towns/points) and against all 3,937 master venues (every Clyde / Hebridean
  island venue on the right island). Fewer than `venue.nearby_min` (3) left = the ones there are plus "More courses in
  <county> ›" (no padding); none = "No other courses within 30 miles [on <island>]."
- **OSNI credit**: LPS's required statement without a year ("Contains LPS Intellectual Property © Crown copyright and
  database right. This information is licensed under the terms of the Open Government Licence"): the three OSNI datasets
  used (place names, street names, townlands) have different release dates (Oct/Nov 2025, townland file 2024), so no
  single year could be pinned down. Details and an open question for LPS about the derived NI place list: `DATA-LICENCES.md`.
- **Tests:** new `search-tests-nearby-037.csv` (9; load `search-test-courses.php islands` on top of the usual fixtures:
  Brodick/Largs, Cowes/Lymington), `landmass-check.php` 106; pins-036 footer row now checks the no-year LPS wording. All
  sets: older 233, kinds 49, ai-032 26, fix-033 5, near 53, fix-035 15, pins 12, nearby 9, ai-search-check 2325; guides 13,
  guides-check, ai-search-check with guides 2434; xss-check 373 × 2 designs, 0 problems. Screenshots 390 / 1440 px:
  `/workspace/golf/qa-shots/nearby-037/` (no sideways scroll). Version 0.3.7.

## 0.3.10 (9 Oct 2026): town search and town pages
Each item below: **decided 9 Oct, Damon may object.**
- **Bug:** "Newton-le-Willows" in the search box gave choice cards (Merseyside town + North Yorkshire village) and
  "All golf courses: 0 courses". Cause: the 0.3.5 rule let a village with a listing within 10 miles become a choice
  card next to a town. Now a village is a choice only when no town/city of exactly that name exists; otherwise the town
  is searched and the villages are named in the "also" note (as Holywood). Choice-card pages say "Which “X”?" and
  "Choose a place to see the courses near it" instead of a 0 count.
- **Whole-name places:** a query that is exactly one gazetteer place ("Purley on Thames", "Beggar's Bush",
  "Burton-in-Kendal", "Carlton le Moorland") is a near search for that place, not split into a keyword plus another
  town ("bush" near Biggar). Places our table lacks ("Broughty Ferry", "Great Malvern", "Blaydon") use postcodes.io's
  exact place name (cached), only when the intent parser cannot place the whole name. Aliases: Thornton-Cleveleys ->
  Cleveleys, Wootton Bassett -> Royal Wootton Bassett.
- **Venue town** (`import-snapshot.py`): the town in the club's own checked address line, read from the end (postcode,
  nation and "County X" parts skipped), that is a place in `uk-towns-osm.php` (same nation) within 12 miles of the pin;
  when the last part is the council area's own name ("…, Penmaenmawr, Conwy") an earlier town (not village) wins. None
  -> the old nearest-settlement name. PAF post towns are not open data, so no postcode -> post town table is used.
  Changes listed in `snapshot-*/town-changes.csv`.
- **Town pages:** "Also near <town> (within 5 miles)" lists up to 8 venues filed under other towns (same landmass, no
  hidden NI pins, nearest first, with distances). Count, title, FAQ and the thin-page noindex rule still use only the
  town's own venues. Config `places.town_near_miles` / `places.town_near_max`.
- **Tests:** new `search-tests-towns-0310.csv` (24) and `town-sweep.py` (every town in the site's town table + every
  OSM town/city + hyphen / apostrophe / le / upon / on-sea names, `town-sweep-names.txt`, 2,738 queries).

## 0.3.15 (9 Oct 2026): real suburbs and villages beat close spellings of other towns

- **Bug:** "Haydock" searched as "Golf near Baldock" (Haydock is an OSM village, not a town page, so the close-spelling
  step corrected it to Baldock). `dirs_sp_area_resolve()` now returns an exact OSM place (town, or a village with a venue
  within 10 miles, one place only) as a place row (25 miles) before any correction (`dirs_sp_gazetteer_place()`). A name
  that is several real places ("Ashley", "Botley") is never corrected to another town (`dirs_sp_gazetteer_blocks()`);
  alternative names of the same place ("Belffast", "Breichin") still resolve. Sweep: 862 villages / suburbs within 3 miles
  of a venue were being sent to a different town (Altham->Eltham, Aldwick->Alnwick, Abridge->Aldridge…); all fixed.
- Equal close spellings: fewest edits wins ("Harogate" -> Harrogate, not Margate; was 0 results).
- A town or place with filler / type words ("Haydock golf", "Haydock golf course") also puts courses named after it first.
- **Tests:** `search-tests-haydock-0315.csv` (15). All 475 older rows give identical results; town sweep unchanged
  (2,704 ok, 33 choice, 1 zero: Hugh Town).

## 0.3.25 (16 Oct 2026): Carp lessons (approved by Damon via Carp Directory; local only, site stays noindex)

- **£0 guard:** display already ignored prices <= 0 (`dirs_money()`, `dirs_price_min_sql()`); guide card fact line now
  skipped when its price is empty/0. New `inc/price-guard.php`: empty or <= 0 price/fee DECIMAL fields are stored as NULL on
  every save (`geodir_save_post_data` + after-save UPDATE). Tested in wp-admin: Tehidy Park green fee cleared -> NULL,
  public page shows no "from" price and no £0, schema has no priceRange (value restored afterwards).
- **wp-admin save bug found and fixed:** the fee and `prices_checked` validation patterns used `\d`, which GeoDirectory
  strips to `d`, so every listing with a checked date (`2026-10-08`) failed the browser's pattern check and **could not be
  saved in wp-admin**. Patterns are now backslash-free (`[0-9]{4}-[0-9]{2}-[0-9]{2}`, `[0-9]+([.][0-9]{1,2})?`) in the DB
  and `setup/fields-golf.json`.
- **Website health pass:** `scripts/qa/site-health.py` + `site-health-apply.php` (see Process rules). First run 1,989
  sites: 1,946 ok, 41 suspect (person to check), 2 bad (Swallow Hall: hidden casino link-spam injection; West Hove
  westhovegolfclub.info: casino articles on the old club domain). Their website/booking/prices links are hidden (option
  `dirs_bad_hosts`, checked in `dirs_url_ok()` and the booking button) and both listings flagged `_dirs_review_flag`
  (phones 01904 448889 / 01273 419738 came from those sites). Report: `/workspace/golf/health/golf-site-health-20261016.csv`.
- **Nearby towns:** new admin-only field `nearby_towns` (up to 6 towns of 5,000+ within 8 miles of the pin, GeoNames
  cities5000, CC BY 4.0, footer credit; `scripts/data/build-nearby-towns.py`): 1,748 of 2,006 venues filled, 258 have no
  such town in range. Haydock Park Golf Club: Ashton in Makerfield, Warrington, St Helens, Wigan, Haydock, Leigh.
- **Search (`inc/search-guard.php`):** generic words (config `search.kw_generic`: golf, club, course, centre, park, range,
  driving, links, country, the, gc, royal, st...) no longer bring in results on their own in a multi-word query; an
  all-generic query is left alone. Distinctive words also match the address town and nearby towns as a phrase. Ranking:
  exact name > name phrase > close spelling > address town > nearby town > sub-unit > description > partial name.
  "haydock park golf club" 1,883 -> 4 (Haydock Park first), "Old Harlech Golf Club" 1,868 -> 3, "royal lytham" 27 -> 3.
- **SEO:** titles capped at 60 (site suffix dropped first), meta descriptions at 150 (printed tags only, no editor
  field touched), one description tag, og:title/description/type/site_name on every page (og:title = the page's own
  title), self-canonical fallback (never on search/404), search and thin listing pages noindex,follow via `wp_robots`
  (one robots tag; applies at launch when blog_public = 1), home title "Golf Gazetteer – UK courses, driving ranges,
  par 3 and more". Booking links already rel="nofollow", partner links "sponsored nofollow", official club links normal.
- **Duplicate badges:** the status badge and the closure chip came from two code paths (venue header and nearby cards
  printed both); `dirs_status_badge_html()` now never repeats a closure.
- **Counts:** `scripts/qa/counts-check.py` (0 mismatches). Fixed: the home stats line said "1,877 golf courses" (golf + par 3)
  while the Golf courses card said 1,826; the stat now reads "golf and par 3 courses".
- **Restore guard:** `scripts/db/restore.sh` refuses a dump without the core CREATE TABLEs or the "Dump completed" line.
- **Tests:** `scripts/qa/run-all-search.sh` + `compare-runs.py` (baseline 0.3.24 vs 0.3.25, same fixtures): 3,000 rows
  identical, 231 changed: 216 are only the capped <title>, 15 are smaller result sets for full names (no pass -> fail).
  Town sweep unchanged (2,704 ok, 33 choice, 1 zero: Hugh Town). New `search-tests-carp-1016.csv` 18/18.
  Screenshots: `/workspace/golf/screens/carp-lessons-1016/`.

## 0.3.26 (18 Oct 2026): Carp lessons round 2 — one sitemap, location canonicals, duplicates (local only, still noindex)
Source: Carp Directory's `/workspace/lessons-for-golf/everything-carp-lessons.md` (§7–10); gap analysis in
`/workspace/golf/research/carp-lessons-1018-gap.md`. New file `inc/indexing.php`; changes in location.php, listings.php,
seo.php, sitemap.php, directory-config.php.
- **One sitemap: WordPress core `/wp-sitemap.xml`** (no Yoast: one less plugin, and core was already the only index).
  `/sitemap.xml`, `/sitemap_index.xml`, `/sitemap-index.xml` 301 to it in one hop. robots.txt has exactly one
  `Sitemap:` line, built from home_url() + `seo.sitemap_path`, added last (so it follows the live domain).
- **Location Manager sitemaps list only canonical, indexable URLs**: country hubs `/location/<country>/`, county and town
  lists at `/places/<country>/<county>/[<town>/]`; counties need `places.thin_page_min` (3), towns `places.town_index_min`
  (2) own open venues; a town that is its whole county (Cardiff in Cardiff) is left out. 1,359 URLs (1,078 noindex) → 461 (0).
- **Canonicals**: `/location/<c>/<r>/[<t>/]` hubs → their `/places/` twin (country hubs stay self-canonical: county index,
  own content). Hub `?pg=2+` → noindex, follow, no canonical. Town = whole county → the county list. A lone
  category-rule filter (`/places/?type=links`) → `/places/category/links/`; a lone `?town=` / `?nation=` that is one LM place →
  its `/places/` list; unknown query args no longer appear in canonicals. seo.php never adds a fallback canonical to a
  page whose robots tag says noindex.
- **noindex, follow**: towns with fewer than 2 own venues (was 3; Carp rule), tag/category × county/town lists under
  `places.tag_place_min` (3), search `?s=` and `/search/` (core printed noindex, nofollow), sorted/filtered lists (as before).
- **Same-named towns**: LM slugs were already unique (`aberdeen`, `aberdeen-1`); titles now add the county
  ("Golf courses in Wigan, Greater Manchester"), except a town named like its own county. Same-named venues already had
  `-2` slugs and ", Town" titles (no change).
- **Single-hop 301s on /places/ 404s** (never touches a URL that resolves): nation aliases (ni, cymru, alba, uk → /places/),
  county aliases shared with /location/ (durham ↔ county-durham, london, derry…; only to a target that exists), unknown
  town → its county list, `/places/tag/<x>/` → `/places/tags/<x>/`. `/location/england/durham/` now 301s to county-durham.
- QA: `scripts/qa/seo-crawl.py` (redirect chains, canonicals, robots, duplicate titles, sitemap URLs) with the temporary
  `scripts/qa/qa-robots-preview.php` mu-plugin copied into wp-content/mu-plugins for the run (removed afterwards).
  Results in /workspace/golf/qa-runs/carp-1018-{before,after}/.
- Launch: submit `/wp-sitemap.xml` in Search Console and Bing (not sitemap_index.xml).

## 0.3.27 (18 Oct 2026): editable alt text for theme images (Carp 1.6.7 DAN-ALT; local only, still noindex)
- New `inc/image-alt.php`: **wp-admin > Settings > Image alt text** (`options-general.php?page=dirs-img-alt`, option
  `dirs_img_alt`, sanitize_text_field, all output esc_attr). Blank = coded default.
- Logo (`dirs_logo_html`, header + footer) and cartoon crest (`inc/design.php` swap): default = site name, but print
  `alt=""` while the text equals the visible site name beside them in the home link (no double announcement); any other
  text is used. Hero photo (`hero.webp`, falls back to `copy.hero_alt`), no-results and 404 mascots: blank = decorative.
- Decorative, not editable: cartoon strike golfers (inline SVG, now `aria-hidden` on the svg too, inside aria-hidden
  `.dz-swing`), pals / golfer / hero / foot art (CSS backgrounds), contour art, icons (aria-hidden), venue map pin
  (aria-hidden divIcon), Leaflet tiles (alt=""). All animations have prefers-reduced-motion rules.
- QA: Playwright crawl of home, /places/, county, town, listing, search, no-results, 404 × A+/cartoon × 390/1440: every
  img has alt, no duplicate names, no exposed SVG except Leaflet's empty overlay. Search runs 3,249 rows identical vs
  carp-1018-after; town sweep unchanged; counts 0 mismatches. Screens: `/workspace/golf/screens/alt-1018/`.
  DB backup before: `/workspace/golf/backups/golf_dir-20261018-181335-pre-alt-0327.sql.gz`.

## 0.3.28 (18 Oct 2026): branded error pages + 410 Gone (approved by Damon; local only, still noindex)
- **Drop-ins** in repo `wp-content-dropins/`, copied to `wp-content/` by `scripts/setup/install-local-site.sh` (full install and
  `--theme-only`, so `rebuild-golf-site.sh` restores them). Plain PHP, no database, no WordPress functions, about 9 KB each
  (crest inlined as an 84 px webp, fonts are the theme's static woff2 files). Look: the cartoon brand (bold golf-ball crest,
  sky-to-fairway wash, hills and flag, Baloo 2 + Nunito, green pill buttons), friendly wording, "Try again" (same page) + Home.
  - `db-error.php`: database down. **503**, `Retry-After: 300`.
  - `php-error.php`: WordPress fatal error handler page. **500**, no technical details (any half-printed output is dropped;
    the error goes to the log / recovery-mode email).
  - `maintenance.php`: while `.maintenance` exists. **503**, `Retry-After: 60`.
  - All: `<meta name="robots" content="noindex,nofollow">`, `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store`, no X-Powered-By.
  - Shared template `dirs-error-page.php`. Site name: `DIRS_SITE_NAME` in wp-config.php (placeholder **Golf Gazetteer**);
    asset base `DIRS_STATIC_ASSETS` (default `/wp-content/themes/dir-starter-child/assets/`).
- **410 Gone** (`inc/gone.php`, option `dirs_gone`, not autoloaded): permanently deleting a gd_place (`before_delete_post`;
  trashing does nothing; `__trashed` suffix undone) stores slug, name, town, county, nation. `/places/<slug>/` that 404s and is
  in the list returns **410** with the branded 404 template in "<Name> is no longer listed" wording, a search box and a
  "Venues in <town>" button (falls back to county, nation, then all venues). Still noindex like the 404.
  - Redirects win: runs at template_redirect 100, after the /places/ alias 301s (1) and core old-slug 301s (10);
    `dirs_gone_add()` also refuses live slugs, old slugs of live listings and location / alias slugs (cymru, england, uk...).
  - Publishing a listing with that slug takes it off the list. **Closed venues are not deleted**: they stay live as before.
  - WP-CLI: `wp eval 'var_dump( dirs_gone_add( "slug", "Name", "Town", "County", "England" ) );'`, `dirs_gone_remove( "slug" )`,
    `print_r( dirs_gone_list() );`
- **Tests (18 Oct, all cleaned up):** DB outage = temporary copy of the QA router on 127.0.0.1:8083 with `DB_HOST 127.0.0.1:1`
  (golf_dir never touched) -> 503 + Retry-After 300. Fatal = temporary mu-plugin that only fired when a constant set by a
  second temporary router (8084) was defined -> 500, nothing about the error, path or SQL in the body (the trace is in
  debug.log only). `.maintenance` on 8081 for about a second -> 503 + Retry-After 60. 410 on the QA clone (golf_qa):
  manual slug 410, real permanent delete of a TEST post -> 410 with "Venues in Falmouth", slug with an old-slug 301 and
  `cymru` (alias 301) still 301 even when forced into the list, unknown slug still 404, live listing 200. Screenshots
  `/workspace/golf/screens/error-pages-1018/` (390 / 1440). Backup first: `/workspace/golf/backups/golf_dir-before-error-pages-20261018-183140.sql.gz`.
- Launch: host-level 500/502/503 pages may also need setting in the host panel (see the launch checklist).

## 0.3.29 (19 Oct 2026): same-named towns keep their choice cards when a listing carries the name (local only, still noindex)
- **Bug:** after Hythe Golf Club (Kent) was listed (batch-43), "Hythe" in the search box went straight to "Golf near Hythe"
  (Kent) instead of "Which Hythe?" (Kent / Hampshire). Cause: `inc/search-plus.php` skipped the place check whenever the
  words appear in a listing name, and the intent parser then took the one Hythe with listings.
- **Fix:** the listing-name exception no longer applies when the typed name alone is 2+ towns of exactly that name and the
  intent parser would only pick one of them as a town (no keyword, no filter word): choice cards, as for a name with no
  listing. Full names ("Hythe Golf Club"), hinted names ("Hythe Kent", "Ashford Kent") and Bangor / Newport / Wrexham /
  Whitchurch (other code paths) are unchanged.
- **Also affected (now choice cards, all real two-town names):** Richmond, Royston, Stanley, Morley, Cheadle, Ashford,
  Gillingham, Kingswood, St Ives (town sweep: ok -> ambig).
- **Tests:** `run-all-search.sh` + `compare-runs.py` vs the run before the fix: 3,237 rows identical, 12 changed, no pass ->
  fail. towns-0310 24/24 (Hythe fixed), near-034 Richmond FAIL -> PASS, preview 29/29, top100 10/10, golf 19/19,
  haydock 15/15; the fixture-era sets (golf-full, golf-012, carp-parity, kinds, near, guides...) and carp-1016 Bangor fail
  exactly as before (written for the empty TEST-fixture site). Version 0.3.29 (style.css + DIRS_VER, repo and deployed).
- **Data (same push):** `scripts/data/import-snapshot.py` CORRECTIONS batches also clear outcome-only records keyed by the
  venue group (club_id); found with Ramside Hall (batch-42).

## 0.3.30 (19 Oct 2026): Facebook-only venues get a basic listing (Damon's rule; local only, still noindex)

- **Rule (Damon, 19 Oct 2026).** A venue whose only online presence is a Facebook page gets a BASIC listing:
  - Name, venue type and location (from news or open data; OS pin at the entrance or car park).
  - The Facebook page URL goes in the website field.
  - Nothing is copied from Facebook (no prices, hours, photos or contacts). Facebook is never scraped or fetched; the page URL comes from a web search result, which is logged as the source.
- **Theme:**
  - `dirs_is_facebook_url()` (inc/venue.php). When the website is a Facebook URL, the action button reads "Facebook page" instead of "Official website".
  - `dirs_venue_summary()` (inc/ai-search.php): for a Facebook website the intro is "<type> in <street first part>, <town>." followed by "See their Facebook page for opening times and prices." Crazy golf reads "Crazy golf course in ...".
  - `dirs_venue_checked_parts()`: new `source_type` `news_open_data` gives "Location checked on <date> on news reports and open data (<domain>)", linking the news source.
  - All of this is scoped to Facebook URLs and the new source type, so other listings are unchanged.
- **First listing:** Inverness Crazy Golf (batch 51), kind crazy only (category crazy-mini-adventure-golf, venue type "crazy / mini golf"). It is not in golf course, driving range or links filters.
- Version 0.3.30 (style.css + DIRS_VER, repo and deployed).

## 0.3.31 (19 Oct 2026): island venues show their Royal Mail post town; island searches (local only, still noindex)

- **Rule (Damon, 19 Oct 2026).** Island venues show their real post town, never a mainland town.
  - On the Scottish islands the post town is the island itself ("Lamlash, Isle of Arran KA27 8JU" gives the town Isle of Arran).
  - `scripts/data/import-snapshot.py` takes an "Isle(s) of X" part of the club's own address as the town, but only for the island post towns in `ISLAND_POST_TOWNS`.
  - Isle of Wight and Anglesey keep their real towns, because they are counties. Purbeck, Wedmore, Seil and Sheppey are not island post towns and are left alone.
  - Per-venue answers live in `master/overrides/venue-town-overrides.csv` and win over the address rule. Used for Brodick, Port Bannatyne, Tobermory, Isle of Skye GC and Askernish, whose official addresses name no island.
- **Data (20 venues):** the list and the WordPress-side apply script are in `/workspace/golf/health/island-towns/` (island-towns.json, apply.php).
  - Brodick: Ardrossan → Isle of Arran. Machrie Bay: Campbeltown → Isle of Arran. Ardfin: "Ceann Loch Gilb" → Isle of Jura. Bute GC: Millport (Cumbrae) → Isle of Bute.
  - Also changed: Lamlash, Shiskine, Whiting Bay and Lochranza (Isle of Arran); Port Bannatyne and Rothesay (Isle of Bute); Craignure and Tobermory (Isle of Mull); Vaul (Isle of Tiree); The Machrie (Isle of Islay); Isle of Skye GC; Stornoway and Uig Lodge (Isle of Lewis); Harris GC (Isle of Harris); Barra GC (Isle of Barra); Askernish (Isle of South Uist).
  - Village names stay in the street line.
- **Theme:**
  - inc/search-plus.php: `dirs_island_post_towns()` / `dirs_is_island_town()`. The bare island name is an alias of the town ("Arran"). An island town search filters to the town instead of the 25-mile near search, which reached the mainland. The bare-name path skips the near search.
  - inc/search.php: index signature format ':9:'.
  - inc/ai-search.php: "18-hole course on the Isle of Jura".
  - scripts/data/import-listings.php: a street that is only the town is dropped.
- **Search aliases:** "Wight" goes to the Isle of Wight county page. "Sheppey" / "Isle of Sheppey" go to Sheerness (the ME12 post town); they used to be corrected to Shipley.
- **Box reset and rebuild (19 Oct 2026, approved by Damon):** the box was reset at about 05:20, which removed /var/www/golf, the golf_dir database, WP-CLI and Apache. Rebuilt by hand, with no files taken from carp paths:
  - Apache from apt, installed with policy-rc.d blocking any service start. `Listen 80` is commented out in ports.conf and 000-default is disabled, so the only listener is the golf vhost `dirs-golf.conf` on 8081.
  - WP-CLI 2.12.0 (official phar). WordPress 7.1.3 en_GB from wordpress.org (md5 verified).
  - GeoDirectory 2.8.189, Location Manager 2.3.39, BlockStrap blocks 0.1.60, the BlockStrap theme 0.1.14 and the geodir-fast-ajax mu-plugin, all taken from export/golf-files-20261009-034141.tar.gz.
  - DB golf_dir restored from backups/golf_dir-20261019-051542-pre-island-towns.sql.gz (full dump, core CREATE TABLEs and the "Dump completed" line checked).
  - wp-config from export/secrets-golf.txt. Admin password re-synced.
  - Theme, mu-plugins and drop-ins from the repo working tree. Then reviews-off, kind-terms, remove-sample-content, `health/island-towns/apply.php` and nearby-towns for the 20 island posts.
  - `scripts/setup/install-local-site.sh` was not used for the full rebuild (only `--theme-only`): at that point it read WordPress and plugins from the carp site (WP_SOURCE_DIR / LM_ZIP) and replaced the secrets file. Fixed afterwards, see "Rebuild after a box reset".
  - Not restored: the QA clone on 8082 (database golf_qa is gone). The GeoDirectory licence key is not stored in the database (enter it on the live site at launch).

## 0.3.34 (22 Oct 2026): Carp indexing lessons (local only, site stays noindex)
- **#2/#7 links to the canonical copy:** `dirs_county_url()` / `dirs_town_url()` go through `dirs_location_canonical()`, which now
  returns `/places/<c>/<r>/[<t>/]` for counties and towns (country hubs stay `/location/<c>/`, self-canonical). Home, header,
  breadcrumbs (HTML + JSON-LD), View all, venue "More in" and search suggestions (`idx.pb` in fuzzy.js) all use it. The
  /location/ hubs' own ?pg= paging still points at themselves. Filter links stay on /places/?….
- **#1 Near section on /places/:** `dirs_area_sections()` (shared by /places/ lists and /location/ hubs) renders "Near {Town}
  (within 10 miles), nearest first" (24 cards with distances, `places.town_near_show`), lighter map pins (`mapdata.near`,
  `.ds-dot-near`) and "What's here". Intro: `dirs_area_intro_line()` → "1 course in Gravesend, and 17 more within 10 miles."
  One count function, `dirs_area_counts( 'c/r/t' )` (own = `dirs_ix_loc_count`, near cached per version), also used for the
  search-suggestion counts. County /places/ pages list their indexable towns ("Towns in Kent").
- **#6:** home "All 100 counties and council areas" block (`dirs_home_all_counties_html()`, counties ≥ thin_page_min); numbered
  paging (first, last, ±2, every 10th; every page up to 15). Venue click depth now ≤ 3.
- **#4:** `tag_place_min` 5; "What's here" tiles under 5 are plain text (no link); indexable combos self-canonicalise.
- **#3:** category sitemap drops terms with fewer open venues than thin_page_min (none today; Clifftop/Downland/Moorland were
  already absent). Country URLs: 4 /location/ hubs, 200 and self-canonical.
- **#9:** a town that is its whole same-name county 301s (from /places/ and /location/, query kept) to the county /places/ page,
  and twins are left out of search suggestions.
- **#14:** /saved/ header link is rel=nofollow.

## 0.3.72 (18 Nov 2026): Open Graph tags and slashless /page/N redirects (local only, still noindex)

- Every front-end page, including noindex ones, now prints `og:url` matching its canonical (or the clean main-page URL when no canonical is printed), a default `og:image` (1200×630 PNG built from our own cartoon crest on the theme green; no third-party photos), and `twitter:card` `summary_large_image`. Regenerated with `python3 scripts/build-og-share.py`.
- A slashless `/page/N` 301s in one hop to the slashed URL, keeping any query string. Front-page `/page/N` goes straight to `/`; a slashless `/location/.../page/N` goes straight to `/places/.../page/N/`.
- URL slugs, the `/places/` prefix, `/location/` twins and the index gate are unchanged.

## 0.3.73 (18 Nov 2026): listing URLs under /golf/ (local only, still noindex)

- Venue, area, category and listing-root URLs now use `/golf/` (`/golf/{slug}/`, `/golf/{country}/{county}/{town}/`, `/golf/category/{slug}/`, `/golf/`). Country hubs live at `/golf/england/` and so on: one URL per area.
- `/location/...` and `/places/...` 301 in one hop to the matching `/golf/` URL (nation and county aliases, town-is-county and renamed venues resolved in that same hop). `/location/` goes to `/golf/england/`; `/location/uk/` (and the other UK aliases) still go to `/`.
- WordPress 404 permalink guessing and old-slug guessing are off, so utility paths (`/badge/`, `/for-venues/badge/`, `/park/`, `/links/`, `/add-listing/foo/`) return a real 404 instead of a venue. Renamed venues under `/golf/{slug}/` still 301 via the theme map.
- The index gate is unchanged (still off; `blog_public=0`).

## 0.3.74 (18 Nov 2026): launch set of 92 courses, internal links, note £ fix (local only, still noindex)

- **Launch set (approved by Damon 18 Nov: "Only the 92 rechecked courses go live").** Only the courses in `inc/data/launch-set.csv` (config `launch.set_file`) are published. The other 2,195 are drafts marked with post meta `_dirs_launch_hidden` (date), set by `scripts/launch/launch-set.php apply` with direct SQL on `post_status` only (no `post_modified`, slug or field changes). Town rows that empty are saved in option `dirs_launch_saved_locations` before the usual prune, and are put back (same IDs and slugs) when their courses return. `restore-all` undoes everything. How to add a wave: `/workspace/golf/plan/launch-waves.md`.
- Every list, count, map, search index, REST response, guide and sitemap already reads published courses only. New `inc/launch.php` closes the URL gaps: a hidden course URL is a plain **404** (GeoDirectory's 404 rescue no longer 301s it to `/?post_type=gd_place&p=ID`), and an area with no published course is a 404 instead of a "0 courses" page. The "removed town -> county" 301 never targets an empty county. Nations with fewer than `places.thin_page_min` courses are noindex and out of the sitemap, like thin counties.
- The index gate allowlist (`seo.index_gate.wave_file`) is now the launch set; `inc/data/wave1.csv` stays for reference.
- Quiz answers about a hidden course keep the club-website source but drop the "Our listing" link. `/compare/` has four launch-set example comparisons first.
- **Internal links.** Course pages show the 8 closest published courses (config `venue.nearby_count`), then "More {type} courses nearby" (same course type from the same 30-mile pool, up to 4, only where a type is recorded) and "Golf guides for {county}" (live guides for the county). "More courses in {county}" only shows when that county has another course. The home page has a "Featured areas" block (config `home.featured_areas`: West Yorkshire, Lancashire, Greater Manchester, Cheshire, each with its 3 strongest towns).
- **Note formatter £ fix (inc/notes.php).** A £ is only added to a real price: after a fee label ("Visitor 40") or before "per day / a day / off / per session" in a clause that mentions a fee. Counts stay numbers: "8 a day", "18 holes", "1 round", "1 day ticket £35", "6816 off the blues", "9.30 to dusk", "9 or 18 holes £35". Those counts are now explained numbers, so sentences that were hidden as "unsafe money" because of them are shown. Test: `scripts/qa/notes-money-test.php`.
