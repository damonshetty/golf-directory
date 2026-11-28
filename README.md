# UK Golf Map

A UK golf course directory for people who want to visit a club and play: visitor welcome, green fees, course type, and the practical facts, taken from each club's own official site.

The site is **UK Golf Map**, to launch at [ukgolfmap.co.uk](https://ukgolfmap.co.uk). The name, domain, sign-off, contact email and privacy notice live in the `brand` block of `theme/dir-starter-child/directory-config.php`, so they're a one-place change. The site is built and reviewed on a local test stack. Nothing is opened to search engines until the owner says so.

This write-up is for a portfolio: the work sits behind a senior C# / .NET background and is aimed at HMCTS Forward Deployed Software Engineer roles. It is a production-shaped directory with an official-source data pipeline, cautious indexing, automated QA, and a self-contained stack that can be started, backed up and restored without touching any other site on the same machine.

## The problem and the users

The UK has a large, uneven set of places to play: 18-hole and 9-hole clubs, parkland and links, driving ranges, par-3 and crazy golf. A visitor needs a current weekday fee, whether visitors are welcome, and how to reach the club's own booking or prices page. Directory sites often mix stale prices, guessed hole counts and unofficial write-ups.

UK Golf Map is built so that:

- **Visitors** can search and filter by place, course type, facilities and price, then open a listing that shows what was checked on the club's site and when.
- **Clubs** are represented from their own official pages, not from a scraped or rewritten summary. Booking links are only shown when the exact URL has been checked on the club's site.
- **The operator** can keep the public index small and accurate, and can turn indexing off in one place.

Reviews, ratings and visitor comments are switched off (undecided) and are not on the site.

## The self-contained stack

The test site is a portable stack in `stack/`. It does not use system PHP or MariaDB, and it does not share ports or data with any other directory on the machine.

| Piece | What it is |
|---|---|
| MariaDB 11.4.4 | Portable server on **127.0.0.1:3307**, socket `stack/run/mysql.sock` |
| PHP 8.3.14 | Static CLI build, built-in server on **127.0.0.1:8083** with `router.php` for pretty permalinks |
| WordPress 7.1.4 | English (UK) core in `stack/www/` |
| GeoDirectory | Listings, Location Manager (country / county / town), categories and tags |
| Child theme | `theme/dir-starter-child`, a BlockStrap child. Site-specific names, fields, filters and copy live in one file: `directory-config.php` |

Start it with `stack/start.sh`. Deploy a theme change with `stack/deploy-theme.sh` (copies the repo theme into `www`, then flushes caches and transients). WP-CLI is `stack/wp`. The carp site's ports (3306, 8081, 8092) are never used.

The older starter-template notes (how to stand up a new topic directory from this theme) are in `docs/directory-starter.md`. Operational history for this golf build is in `GOLF-SITE.md`. Dataset licences are in `DATA-LICENCES.md`.

## Official-source fact-check pipeline

Visible facts on a listing have to come from the venue's own official source. The working rules are in `docs/skills/directory-listing-fact-check/SKILL.md`. In short:

- The club's official website (or another official page it publishes) is the source of record.
- Each listing carries a checked date (`last_checked`, and a dated `prices_checked` note when a fee has been seen on the club's site).
- Open-data sets (OS Open Greenspace, OpenStreetMap, GeoNames, OSNI / LPS, postcode centroids) are used as leads or for geography, with credits in `DATA-LICENCES.md`. They are not treated as a substitute for the club's own page.
- Closed and temporarily closed clubs are marked from the club's own wording, with a stated re-open date where the club gives one.
- Contradictions (a closed club that still looks bookable, a members-only course with a visitor price, a hole-count that does not match the official site) are flagged and kept out of rankings until they are checked.

New or thin listings can stay on the site for search, but they do not have to enter the public index (see the noindex gate below).

## Fee ranking rules

Price rankings (the cheapest-golf county guides, and any other "cheapest first" list) use **only fees that have been re-checked by hand on the club's own site**.

A 2 November 2026 spot-check of 20 auto-read winter fees found **6 wrong (a 30% error rate)** and 1 unverifiable PDF. The failures were last winter's list read as current, a par-3 price taken for the main course, the wrong column of a two-column season table, and a price the club had raised after the notes were taken (`research/r5/decisions-pending.md`).

Because of that:

- Auto-read fees may still be shown on a listing, clearly labelled as a reading of the club's price notes, with the date they were read.
- They do **not** enter a ranking. A ranked fee needs a dated official-site re-check (stored as post meta such as `_dirs_cur_fee` / `_dirs_fee9` with the re-check date and the club-site URL).
- A 9-hole card never shows an 18-hole headline price or a fee whose season has ended. If there is no checked 9-hole fee, the card says to check with the club and links to the club's own page.

## The noindex gate and the indexing waves

The whole test site stays `noindex` until the owner switches indexing on (`blog_public` remains 0, and the theme also forces noindex while the launch gate is off).

The launch gate (`inc/index-gate.php`, theme 0.3.70) is a second, stricter control. Its master switch, `seo.index_gate.enabled`, is **committed off**. A localhost-only override exists so QA can turn the gate on without changing that setting. From 0.3.70, filter, sort, search, paged and other utility URLs are noindex, follow, with a canonical to the clean main page, and are left out of the sitemap, whether the gate is on or off.

The indexable-listing rule (drafted 6 November 2026 in `research/index-waves/README.md`) says a published course counts as indexable only when it has an official website, a dated club-site check, and at least three fact kinds from that check (a fee or visitor policy; holes or a specific course type; and a facilities fact), and is not a `(TEST)` fixture. On that snapshot: **1,214 of 2,287** published listings passed (887 England, 215 Scotland, 69 Wales, 43 Northern Ireland). The usual miss was a missing fee or visitor policy.

Wave 1 is the first public slice: the home page, country hubs, county pages that have at least **5** indexable courses, guides that already meet the 5-course minimum, and about **400** of the strongest passing courses (nation floors so the slice is not England-only). The allowlist is stored in the theme as `inc/data/wave1.csv`. Thin courses stay searchable on the site but are `noindex` and out of the sitemap. Town pages, category archives, tools and the rest stay `noindex` while the gate is on. The sitemap lists only the indexable URLs.

A later wave can add the next strength band, or promote a listing once a fee or visitor fact has been filled from the club's site. Going live, and flipping the master switch, still needs the owner's yes.

## QA

Automated checks live in `scripts/qa/`. They include search tests, location crawls, link checks, canonical and title/sitemap audits, guide and fee-freshness checks, a robots preview, Lighthouse, and `index-gate-check.php`, which runs the launch gate with the switch both off and on (localhost override only) and checks:

- Off: sampled pages are noindex, and the sitemap is restored exactly afterwards.
- On: wave-1 courses are indexable, a sample of non-wave courses are noindex, the sitemap matches the expected set exactly, and canonical hrefs are unchanged.

On 1 November 2026, Lighthouse mobile scored **performance 99** and **accessibility 100** on six page types (`research/session-1101-notes.md`, `research/ideas-1101.md`, results in `research/lh/check-1101-0347`). Those figures are from that run, not a claim about every later theme version.

## Backups and versioning

- Database backups: `stack/backup.sh <label>` writes `export/golf_dir-YYYYMMDD-HHMM-<label>.sql.gz`. A backup is taken before and after a theme or data change on the test site.
- The child theme version is kept in agreement in `style.css` (`Version`) and `functions.php` (`DIRS_VER`). `scripts/qa/version-check.sh` checks the repo copy, the deployed copy and WordPress.
- Changes are committed locally on `main`. Nothing is pushed, and the test site is not copied to a public host, until the owner says so.

## Child safety and privacy

Choices already in the theme and research, not slogans:

- Age rules are the club's, not "the law". Listings link to the club's own junior policy where we have one (`research/age-rules-1027.md`).
- Reviews and visitor comments are off, so the site is not running a user-to-user comments board.
- Quiz, daily game and `/learn/` progress stay on the device; they are not stored as an account profile (`inc/quizzes.php`, `inc/learn.php`, `inc/played.php`).
- Non-essential cookies and "recently viewed" browser storage are removed, so a cookie banner is not required for those features (`inc/privacy.php`). GeoDirectory's guest-author cookie is not set, because guests cannot submit listings.
- A cookieless visitor counter (`mu-plugins/ukgm-stats.php`) records daily totals only: no cookies, no IP addresses, no user agents. It can be switched off from the Privacy page once that draft is published. We do not use Independent Analytics.
- Google Analytics 4 (`G-5NZRRLP5PY`, theme 0.4.0, `inc/consent.php`) runs only after a visitor presses Accept on the cookie banner (Consent Mode v2: all four signals denied by default, only `analytics_storage` granted on Accept). Before Accept, and after Reject, nothing is sent to Google and gtag.js is not downloaded. Our own QA traffic (`X-UKGM-Check` header or `ukgm_check` cookie) gets no banner and no GA. Switch it off with `define('DIRS_GA_ENABLED', false)` in wp-config.php or `wp option update dirs_ga_enabled 0`; change the ID with `DIRS_GA_ID` or the `dirs_ga_id` option.
- Public REST access to WordPress usernames and to GeoDirectory's full data API is blocked; author archives 404 when signed out (`inc/hardening.php`).
- Legal page wording, the ICO fee and the public site name remain for the owner to confirm.

## Licence and credits

The child theme is GPLv2 or later. Open-data credits and rebuild steps are in `DATA-LICENCES.md`. This repository does not ship live secrets, personal contact details, or a paid-plugin bundle.
