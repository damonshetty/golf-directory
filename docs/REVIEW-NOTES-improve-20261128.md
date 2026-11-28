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
