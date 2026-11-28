# Improvement round 28 Nov 2026 (box test copy only, nothing live, nothing pushed)

Brief: Grok Bot relay of Fishing Site Reviewer's verdict. Evidence: `/workspace/golf/qa/improve-20261128/`.

## (a) 0.4.2 — the 7 must-fixes from Fishing Site Reviewer's 18 Nov review (theme 0.3.74)

Re-checked every item against theme 0.4.1 first (before shots in `before/`, overlap and decoration scripts
`overlap.py`, `deco.py`). Most were already fixed in 0.3.75/0.3.76; what was still wrong is fixed here.

| # | Must-fix | State at 0.4.1 | 0.4.2 |
|---|---|---|---|
| 1 | Brand (Fairway Friends) | Fixed in 0.3.75: 0 hits on 13 sampled URLs, title/header/OG say UK Golf Map | Old working name "Golf Gazetteer" removed from the two unused skins (`inc/design.php`) and two logo SVG `aria-label`s |
| 2 | Empty course maps | Fixed: map lazy-loads on scroll (Leaflet + OSM), pin + numbered nearby | — (screenshot `after-a/map-scrolled.png`) |
| 3 | Yardage "6, 800" | Fixed: "Green 6,800; Yellow 6,300; Black 5,900 yards" | — |
| 4 | Contradictory prices | Marsden fixed in 0.3.75. Still wrong: 9-hole courses whose 9-hole visitor fee sat only in the notes, so "Cheapest visitor green fee" showed the dearer 18-hole fee (Lightcliffe £22.50 vs 9 holes £17.50). Fulneck full price details led with 18 holes | DB: `green_fee_9` set for 7 nine-hole courses from today's read of each club's own fee page (log `research/fees-1128/change-log.tsv`, page text saved beside it). Fulneck notes reordered (9 holes first, same facts). Knutsford's list changed on 27 Nov: queued for a manual recheck (`research/fees-1128/manual-recheck.csv`), not edited |
| 5 | Town twice in address | Fixed in 0.3.75 | — |
| 6 | Mobile chrome covers content | New regression: the Ask Golf Assist launcher sat on top of the course page's Call/Directions/Website bar and on the list pages' Map button (9 overlaps); trip planner was 434px wide on a 390px phone | Launcher stacks above the bar/Map/Compare buttons, footer keeps room (mu-plugin CSS 0.2.4). Trip planner base-town field stacks under its label. `overlap.py`: 9 issues → 0 |
| 7 | Decoration over text | Fixed (scribble removed); `deco.py`: 0 decorative elements over h1/intro/breadcrumb at 390 and 1280 | — |

Breadcrumb (should-fix 5, and Grok Bot's steer): item 2 already pointed at `/golf/` since 0.3.75, but was labelled with
the generic plural "Courses" while that page's H1 is "Golf courses", and course pages skipped the country that county
pages show. Now site-wide (visible + JSON-LD, course, county, town and club pages):
Home › Golf courses › England › West Yorkshire › Pudsey › Fulneck Golf Club (`copy.crumb_root`, `dirs_crumb_root()`).

## (b) Listing data checker (Golf Assist repo, `DirectoryKit.ListingCheck`, commit in /workspace/golf/golf-assist)

Site-neutral .NET 10 console + library with a JSON profile per site; xUnit tests; `.github/workflows/listing-check.yml`
runs it against the committed export `data/listing-check/launch92.json` and proves a seeded-bug fixture fails.
First run on the 92 found 15 errors. Fixed from official sources (DB backup `golf_dir-20261128-2145-pre-improve-b`):
Tee Time Golf Centre `green_fee_9` £6 (same list as its £10 from price). Accepted exception: Gotts Park has no street
or postcode on its own site (hidden, not guessed). Moving duplicated towns out of the street field was tried and
reverted (it changed the rendered order); that is now a warning, and the RENDERED address line (exported with the
theme's own `dirs_addr_join`) is what errors if a part shows twice. Result: 92 listings, 0 errors, 12 warnings.

## (d) Phone-size screenshot checks

`scripts/qa/visual/visual-check.py`: 9 shots at 390x844 (home, directory, county, two courses, compare, trip planner,
and course/county scrolled to the map), maps and the chat launcher masked, animations frozen, per-page pixel diff
against `scripts/qa/visual/baseline/`, exit 1 over 0.5%. `.github/workflows/visual-check.yml` runs it on demand
against a given URL (the test site is not public). Re-run on an unchanged site: 0.000% on all 9; a deliberately
broken baseline fails with 14.3% (`qa/improve-20261128/visual-fail-demo/`).

## 0.4.3 — "Ask about this course" (Golf Assist `DirectoryKit.Answers`, commit in /workspace/golf/golf-assist)

- Engine: site-neutral .NET library `src/DirectoryKit.Answers` (Carp could adopt it: topics and wording are a JSON
  profile). Answers ONLY from one listing's exported facts, every answer lists the official page + checked date,
  "the listing doesn't say …" when a fact is missing, refusal for instruction-injection / prompt-leak, out-of-scope for
  other venues (by name or comparison) and off-topic. Optional IChatClient phrasing behind `FactGuard` (every £, number
  and URL must be in the cited facts); not wired in the API, so no model is ever called (AzureLive stays false).
- API: `POST /api/listings/{id}/ask` in GolfAssist.Api. Facts: `tools/listing-check/export-facts.php` ->
  `data/listing-facts/launch92.json` (re-export after any listing change).
- Gate: `eval/listing-ask/cases.json` (11 golden, 16 red-team, 4 controls) run by `GolfAssist.Eval --listing-ask`,
  added to `ci.yml` beside the existing eval and red-team gates. 31/31, citation correctness 1.0. The gate caught two
  real bugs while being written ("Tee Time Golf Centre" matched "book a tee time"; "charge" was not a fee word).
- Site: theme filter `dirs_venue_ask_box` after Location; mu-plugin `ukgm-golf-assist` 0.3.0 adds the box, a REST proxy
  `/wp-json/ukgm/v1/listing-ask` (nonce, 400-char cap, per-IP hourly limit, token server-side), and JS that renders
  text only. Off unless `GOLF_ASSIST_LISTING_URL` is set; the box test site points it at a local API on 127.0.0.1:5077
  (not the Azure Container App). Screenshots: `qa/improve-20261128/ask/`.

## 0.4.4 — WCAG 2.2 AA pass, breadcrumb, structured data

Tools (in `scripts/qa/a11y/`, `AXE_JS=` path to axe-core 4.x): `axe-run.py` (wcag2a/aa, 2.1, 2.2, best-practice on
9 pages x 390/1280), `contrast-px.py` (pixel contrast for text axe can't decide: gradients / pseudo backgrounds),
`focus-check.py` (tab through: visible focus, focus hidden by fixed bars), `crumb-check.py` (visible crumb vs
BreadcrumbList).

- axe: 0 violations on all 16 page/width runs before and after. Remaining "incomplete": Leaflet zoom +/− (symbol
  label, fine).
- Fixed: county / town / clubs crumb item 2 "Golf courses" linked back to the current county (GeoDirectory rewrites
  the archive link with the current location) in the visible crumb AND BreadcrumbList. New `dirs_crumb_root_url()`
  (always /golf/) used everywhere item 2 is built. crumb-check: every course / county / town / country page now
  reads Home › Golf courses (/golf/) › country › … and the JSON-LD matches the visible names.
- Fixed: "Towns in …" counts #6b7466 measured 4.30:1 on the cream card -> #555d4f (> 5.5:1).
- Fixed: list map `div` had aria-label with no role -> role="region".
- Fixed (2.4.11): focus could land under the floating Golf Assist launcher on the home page -> scroll-padding-bottom.
- Checked, not changed: search box focus ring is on the wrapper (`.ds-search:focus-within`, 3px outline); map pin
  numbers white on #2a7d56 = 5.04:1 (tool false positive); home has WebSite + Organization; course pages have one
  @graph (WebPage, GolfCourse with address, sameAs official site, priceRange only from checked fees, geo only for a
  confirmed pin — Royal Liverpool's pin is approximate so it has no geo, by design). Nothing duplicated.
- Ask script now inline (2 KB) so the course page stays at 20 requests.
- Lighthouse mobile 0.4.4: home 99/100/100/100 LCP 2.1s (21 req, unchanged from 0.4.1); county 99/100/100/69 LCP 2.0s;
  course 99/100/100/69 LCP 2.1s. SEO 69 = test-site noindex.

## 0.4.5 — /compare/ (existing page improved, not replaced)

- Phones (< 600px): one card per course, stacked; each fact is a label/value row in the same order as the table
  (replaces the stacked-by-fact view). Under each name: "Checked on the club's website 18 Nov 2026" (exact day,
  new `dirs_day_label()`); the table header shows "Checked <date>" too, and the "Info last checked" row is a day.
- Gaps read "Not stated" (was "Not listed"); the lead says it means we haven't found it on the club's own website.
  Note: the fact-check skill hides unknowns on listing pages; a comparison needs a value in every cell, so this page
  is the one place a gap is shown (in italics), as the brief asked.
- Filled comparisons stay noindex (unchanged); bare /compare/ stays indexable. No new requests.
- Tests: axe 0 violations (390/1280, 1 and 3 courses), pixel contrast 0 fails, no sideways scroll at 390
  (scrollWidth 390), new visual baseline `compare-three`. Lighthouse compare (3 courses): 99/100/100/61 (noindex)
  LCP 2.0s, 17 requests. Screenshots: qa/improve-20261128/compare/{before,after}-{390,1280}[-full].png.
- Seen, not changed: Sandiway's "from £120" is a Summer 2026 rate marked "season ended" in the note (it is labelled;
  belongs to the next fee recheck).

## 0.4.6 — /trip-planner/ backed by the .NET trip API (golf-assist `DirectoryKit.Trips`)

- `GET /api/trips/plan?lat&lon&r&days&budget&base` in GolfAssist.Api (no model, no network). The page still
  geocodes the base itself, then asks the API when `DIRS_TRIP_API` is defined (test box: local 127.0.0.1:5077).
- Ranking rule (shown on the page): ranked ONLY on green fees a person checked on the club's own price list
  (`prices_checked` dated), cheapest first, ties A to Z. Distance only decides what's in range; approximate pins,
  undated / auto-read fees, 9-hole-only "from" prices, visitor notes and booking links never move a course.
  The old PHP score (distance minus bonuses for visitor notes, any fee, booking link) is gone.
- Every planned course has "Why it's on your plan": distance (straight line, your limit), visitor access with the
  check date, its rank and the fee it ranks on with the price-list check date, budget fit; cautions for approximate
  pin, price-list season, visitor days not listed, "can't say if it's within £30".
- "Also in range, not ranked" (A to Z, with the reason) and "Left out: N members only …; N hand-checked green fee over
  £30" lines. With a budget, only hand-checked fees can count as within budget (API and the fallback).
- API down / not configured: same courses A to Z, no ranking, and the page says so
  (qa/improve-20261128/trip/fallback-no-api-leeds-low-390-full.png).
- Tests: DirectoryKit 45 (8 new trips: order ignores distance, unranked A-Z never "within budget", short-round
  fee, exclusions, approximate pin, and launch data from 5 bases ranks only hand-checked fees); GolfAssist 394
  (TripPlanApiTests). axe 0 violations on two plans at 390/1280; Lighthouse trip plan 99/100/100/69 LCP 2.0s 18 req.
  Pixel-contrast flagged `.tp-rule` only where the floating launcher sits in the full-page capture (false positive).

## Change watcher (golf-assist `DirectoryKit.Watch`, no theme change)

- Site-neutral, flag-only .NET worker (`change-watch`, Azure-Functions timer shape, runs locally). Fetches official
  fee / visitor pages, hashes the normalised fee/visitor lines, appends "to recheck" rows to a tracker CSV. Never
  edits listings. RFC 9309 robots.txt, honest UA `UKGolfMapChangeWatcher/0.1 (+https://ukgolfmap.co.uk/report-a-change/; …)`,
  >= 10 s between any two requests, one at a time, 5-site dry-run cap.
- Dry run 28 Nov 22:37–22:39 UTC on 5 official sites (Fulneck, Lightcliffe, Queensbury, Cheadle, Knutsford; 7 pages
  + 5 robots.txt = 12 requests, every gap 10.0 s): fees pages seeded from the copies saved earlier today all
  "Unchanged" (stable hashing on real pages), 2 visitor pages baselined, 0 tracker rows. Report:
  qa/improve-20261128/watch/watch-20261128-223753.md.
- Before scheduled use: publish a contact / "about our checker" page (live /contact/ is 404) and point the UA at it.
- Carp alignment: golf-assist docs/DIRECTORYKIT-CARP-ALIGNMENT.md (Carp code read only, nothing changed there).
