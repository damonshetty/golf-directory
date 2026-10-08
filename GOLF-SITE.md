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
- Rebuild everything from the newest export (after a box wipe): `bash scripts/rebuild-golf-site.sh --yes`
- Theme edits: `bash scripts/setup/install-local-site.sh --theme-only`
- Search tests (need listings; the full sets need the TEST courses):
  `sudo -u www-data wp --path=/var/www/golf eval-file scripts/qa/search-test-courses.php` (23 fake "(TEST)" courses, 2 of them closed, in all
  four nations), then `python3 scripts/qa/search-test.py scripts/qa/search-tests-golf-full.csv --base http://localhost:8081`
  and the same for `search-tests-carp-parity.csv` / `search-tests-golf-012.csv` / `search-tests-golf.csv`, then `... search-test-courses.php delete`
  (removes posts, detail rows, attachments, reviews, unused location rows and search caches). The test CSVs take the optional
  columns expect_text / reject_text (several joined by ` && `), expect_title and url.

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
