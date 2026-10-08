# Design directions: UK golf directory

**Prepared:** 8 October 2026, Europe/London. These are mock-ups on the local site only (http://localhost:8081). Nothing has been pushed live, bought or sent.
**For:** Carp Directory to review before anything goes to Damon.
**Companion doc:** `branding-shortlist.md` (names, domains, trademark notes).

## 1. Plan summary (short version for the plan)

We built three switchable design directions on the local site. A is "Clubhouse Editorial": serif headlines, deep course green and brass. B is "Scorecard": system fonts, ink and signal green, a yellow Book button. C is "Links Contour": sand and sea blue, with a map-contour motif. All three use the same templates and data. None uses stock photos; each draws on our own contour-line artwork. Every text colour pair passes WCAG AA.

**Speed.** A skinned page is 129–194 KB over 12–16 requests, with 17 KB of JavaScript and no third-party hosts. That will fall to roughly 75–140 KB once we drop the old Nunito/Baloo preload for whichever direction we adopt. The rivals we measured on the same mobile test are much heavier:

| Site | Weight | Requests | Third-party hosts | Layout shift |
|---|---|---|---|---|
| Golfshake | 3.1–3.5 MB | 230–337 | 106–121 | — |
| GolfNow | 1.5–2.1 MB | — | — | CLS up to 1.34 |
| Top 100 | 2.1–2.3 MB | — | — | — |
| The Stimp | 0.9 MB | — | — | — |

The Stimp is the cleanest rival and the closest to our idea.

**Step count.** "Pay-and-play near X under £40, then the booking page" takes about 3–4 taps for us, against 5–8 or more on rivals. One honest caveat: our fee bands are under £30 and £30–60, so an exact "under £40" needs a new band. That's a small config change.

**Recommendation.** Go with **A, Clubhouse Editorial**, and borrow B's high-contrast Book button and B's fee-panel clarity. Wait for Damon's yes before changing anything for real.

## 2. How to view and switch

| What | How |
|---|---|
| Preview any page | Add `?design=a`, `?design=b` or `?design=c`. Off production, the choice is remembered in a 1-day cookie (`ds_design`) so you can click around. Use `?design=default` to clear it. |
| Site-wide choice | Set the option `dirs_design` to `a`, `b` or `c`. Empty means the current look (the default). |
| Turn the preview off | Previews are off automatically on production, or set `define('DIRS_DESIGN_PREVIEW', false);`. **Turn preview off before page caching goes on**, because cookie-varied HTML must not be cached. |
| Files | `inc/design.php` (one `require` line in functions.php), `assets/css/design-{a,b,c}.css` plus `.min.css`, `assets/fonts/{fraunces-500-700,inter-400-750,manrope-400-800}.woff2` plus OFL licences, and `assets/img/brand/{a,b,c}-mark.svg` and `contour-{a,b,c}.svg`. |
| Default look | Unchanged. The default templates aren't edited. Everything happens through CSS loaded after dirs.css, the `dirs_config` filter (wording, chips, theme colour), a front-end-only `option_blogname` filter (mock name), and an output buffer that only runs when a design is active. |

A skin changes these things:
- The logo, fonts and wording.
- Seven quick chips: Visitors welcome, Pay and play, Under £30, £30–£60, Links, Driving ranges, Crazy golf.
- A "How we check" strip on the home page.
- Listing pages: the "Key facts" box becomes **"Green fees and visiting"** for courses, or **"Prices and opening times"** for non-golf venues. Price units are set in small type, and the club booking button is the primary action.
- The live weather box is replaced by a clearly labelled placeholder: *"Placeholder: a 3-day forecast will show here once we choose a weather service licensed for commercial use. Not live data."* (Open-Meteo's free tier is non-commercial; the current default theme still calls it.)

Skins don't touch data, search or SEO output.

## 3. The three directions

### A: Clubhouse Editorial (recommended)
**Idea.** It reads like a well-made golf annual or a good newspaper's travel section. The headlines are serif, there's lots of air, fine brass rules sit under headings, and the deep course green carries the topographic contour artwork instead of a photo. It looks premium without being stuffy.

**Palette** (all AA; ratios in `evidence/contrast.md`):

| Role | Hex | Check |
|---|---|---|
| Deep green (header, hero, fee panel) | `#14432f` | White on it 11.21:1 |
| Fairway (buttons, links) | `#1f6f4a` | White 6.12:1; on white 6.12:1 |
| Brass (accents, rules) | `#c9a24a` | On deep green 4.67:1; dark text #1b1608 on brass 7.51:1 |
| Brass text | `#7a5a1c` | On white 6.35:1 |
| Paper | `#f6f3ea` | Ink #17201b on paper 15.03:1 |
| Muted text | `#55605a` | 5.90:1 on paper |

**Fonts.**
- Fraunces 500–700 is the display font. It's a static instance at opsz 96, SOFT 30, WONK 0, subset to Latin plus £, en and em dashes, and curly quotes: 30 KB woff2.
- Inter 400–750 is the body font: 26 KB.
- Both are self-hosted, preloaded with `font-display: swap`, OFL licensed, and nothing comes from the Google CDN.

**Logo.** `logos/a-mark.svg` and `a-lockup.svg`: a flag on a contour-ring green, in a rounded square that still reads at 16 px. The wordmark is set in Fraunces. Working name on the mock: "Golf Gazetteer". Tagline: "UK GOLF, CHECKED AT SOURCE".

**Tone.** Calm, expert, plain English.
- H1: **"Where to play golf in the UK"**
- Intro: "Green fees, visitor rules and tee-time links for golf courses, driving ranges and crazy golf across the UK, taken from each club's own website and dated."
- Search placeholder: "Town, postcode or club". Buttons: "Search", "Book with the club", "Club website".

### B: Scorecard
**Idea.** It looks like a printed scorecard or an OS map key: bold ink, a strict grid, monospace numbers and 3 px ink top rules. Faces like this one are aimed at golfers who want facts fast. It's the most utilitarian and the fastest of the three.

**Palette:**

| Role | Hex | Check |
|---|---|---|
| Ink (header, panel head) | `#0e1a16` | On white 17.83:1 |
| Signal green (buttons, links) | `#0b6b3a` | White 6.61:1 |
| Flag yellow (Book button) | `#f2c230` | Ink on yellow 10.64:1 |
| Page | `#f3f5f3` | Ink 16.27:1 |
| Muted | `#4b5852` | 7.46:1 |

**Fonts.** The system UI stack plus the system monospace for prices: 0 KB of font downloads.

**Logo.** `logos/b-mark.svg`: a pin with a flag, ink on yellow. Mock name "UK Golf Map". Tagline "COURSES · RANGES · CRAZY GOLF" (changed from "EVERY COURSE …", because "every" is a coverage claim we can't make yet).

**Tone.** Direct, imperative.
- H1: **"Find a round. See the fee. Book with the club."**
- Intro: "UK golf courses, driving ranges, par 3s and crazy golf venues, with prices and visitor rules checked against the club's own website."
- Search example: "Try 'under £30 near Bristol' or 'links in Fife'".

### C: Links Contour
**Idea.** Seaside links: sand, links green and sea blue, with the contour motif behind the hero and the listing page. It's the warmest and most "leisure" of the three, so it suits a mixed audience (families, crazy golf, ranges).

**Palette:**

| Role | Hex | Check |
|---|---|---|
| Links green (header, Search) | `#2c5a45` | White 7.91:1 |
| Hero headline green | `#22473a` | On sand 8.70:1 |
| Sea blue (fee panel, Book) | `#1e4f6e` | White 8.75:1 |
| Sand | `#f1ebdd` | Ink #1b2622 13.12:1 |
| Flag red (decorative and map pins only) | `#c4472f` | 4.12:1 on sand, so not used for text; white on red 4.90:1 |

**Fonts.** Manrope 400–800 handles headings and body: 22 KB woff2, self-hosted.

**Logo.** `logos/c-mark.svg`: a tee and flag on sand rings. Mock name "Visitor Golf". Tagline "WHERE YOU CAN PLAY, AND WHAT IT COSTS".

**Tone.** Friendly and inclusive.
- H1: **"Golf near you, from links to crazy golf"**
- Intro: "Courses, ranges, par 3s, footgolf and crazy golf across England, Scotland, Wales and Northern Ireland. Fees and visitor rules from each venue's own website."

### Shared crafted details (all three)
- **Contour-line artwork.** Generated topographic rings (`assets/img/brand/contour-*.svg`, 4–6 KB gzipped) stand in for stock photography. They're unique to us and cost almost nothing to load.
- **Fee panel first.** On a course page, the first thing in the side panel (or second on mobile) is "Green fees and visiting":
  - prices set in tabular numerals, with units in small type;
  - visitor rules (days, handicap certificate, dress code);
  - the primary **Book with the club** button, with the club website button outlined beside it.
- **Hairlines, not shadows.** Borders are 1 px, cards are flat and the icons are monoline in the skin colour. This is what stops it looking like a template.
- **Trust strip** on the home page, "How we check", with four points: From the club's own website / Dated, so you know it's current / Visitor rules up front / Book with the club.
- **Mobile.** Chips scroll sideways with 44 px tap targets. The fee panel moves up to just under the title. Contact comes after the main facts, and the weather placeholder comes last.

## 4. Layouts

**Home:**
1. Hero (H1, intro, search with example).
2. Quick chips: Visitors welcome, Pay and play, Under £30, £30–£60, Links, Driving ranges, Crazy golf. They sit where the green fee bands go: the theme's bands are under £30, £30–60, £60–100 and £100+.
3. Counts.
4. "How we check" trust strip.
5. Venue-type tiles (golf courses, driving ranges, par 3 and pitch and putt, footgolf, crazy golf).
6. Featured counties and nations.
7. A "what to play" row of cards.
8. Footer.

**Course page:**
1. Title and place, with the "Info last checked" pill.
2. A fact strip: holes, par, yardage, slope and course rating.
3. **Green fees and visiting panel** with the booking link up front.
4. About the course, then the scorecard facts.
5. Facilities.
6. Visitor rules in full.
7. Map and directions.
8. Weather placeholder (clearly labelled, no live API).

Non-golf venues (ranges, crazy golf) use the same layout with "Prices and opening times".

## 5. Screenshots

All are in `/workspace/golf/branding/screens/`: 48 PNGs, 31 MB. Each name follows `{default|a|b|c}-{home|course|range-crazy}-{390|1440}[-fold].png`:
- `-fold` is the first screen; files without it are the full page.
- `course` is a full golf course page. `range-crazy` is a combined driving range and adventure golf venue.
- The `default-*` files prove the current look is unchanged.

Start with `a-home-1440-fold.png`, `a-course-390.png`, `b-course-390.png` and `c-home-1440-fold.png`.

The brand sheet is `/workspace/golf/branding/brand-preview.png` (1800×1900). It shows the logos, reverse lockups on the header colour, the favicon at 16–64 px, palettes with contrast ratios, type specimens and the current theme colours.

These screenshots were taken with clearly labelled TEST listings ("… (TEST design)", example.com websites, Ofcom drama phone numbers). The listings have since been deleted (section 10).

**Small copy changes since the screenshots:**
- A's and B's intros no longer say "every course" (a coverage claim we can't make yet).
- B's search example now says "under £30" (the search understands "under 30", not "under 40").

**Base-theme quirks visible in the shots** (not caused by the skins; for the theme job):
- Course and slope rating print with a trailing full stop ("71.2.", "128.").
- Opening hours lose their line breaks.
- My test yardage was text in a numeric field.
- Default-look TEST pages fetched live Open-Meteo forecasts (existing behaviour).

## 6. Rival look-and-feel review

**How this was done:**
- Measured on 8 Oct 2026 with headless Chrome at 390×844 (DPR 2), cache off, one load each.
- I checked robots.txt first, and fetched no disallowed paths: Golfshake disallows /course/teetimes/, /golf/, /course/search/teetimes/ and /course/review/.
- I took no copying and no assets; screenshots are kept only as evidence in `evidence/rival-*-390.png`.
- Raw data is in `evidence/measure-rivals.json` and `measure-rivals2.json`.
- Our pages were measured on localhost. Their LCP is therefore not directly comparable to the rivals' (no network latency). Page weight, request counts, JS, layout shift (CLS) and third parties are comparable.

**Measurements:**

| Page (mobile) | Requests | Transfer | JS | LCP | CLS | DOM nodes | 3rd-party hosts | Ad/tracker hosts |
|---|---|---|---|---|---|---|---|---|
| **Ours, A home** | 14 | 188 KB | 14 KB | 372 ms* | 0 | 477 | 0 | 0 |
| **Ours, A course** | 16 | 194 KB | 17 KB | 224 ms* | 0 | 660 | 0 | 0 |
| **Ours, B home / course** | 12 / 13 | 133 / 129 KB | 14 / 17 KB | 344 / 504 ms* | 0 | 475 / 658 | 0 | 0 |
| **Ours, C home / course** | 13 / 16 | 159 / 175 KB | 14 / 17 KB | 308 / 212 ms* | 0 | 476 / 659 | 0 | 0 |
| Ours, current look home / course | 10 / 12 | 117 / 124 KB | 14 / 17 KB | 260 / 244 ms* | 0 | 457 / 674 | 0 | 0 |
| Golfshake home | 230 | 3,083 KB | 1,851 KB | 372 ms | 0.106 | 663 | 106 | 34 |
| Golfshake course (Braid Hills) | 337 | 3,458 KB | 2,393 KB | 648 ms | 0.289 | 1,280 | 121 | 36 |
| GolfNow UK home | 181 | 1,492 KB | 816 KB | 1,720 ms | **1.337** | 1,651 | 6 | 4 |
| GolfNow course (Craigmillar Park) | 193 | 2,121 KB | 1,721 KB | 1,612 ms | 0.451 | 2,583 | 31 | 7 |
| Top 100 home | 96 | 2,105 KB | 1,187 KB | 1,084 ms | 0 | 921 | 12 | 3 |
| Top 100 course (Braid Hills) | 98 | 2,332 KB | 1,236 KB | 1,252 ms | 0 | 804 | 14 | 3 |
| The Stimp home | 24 | 895 KB | 333 KB | 888 ms | 0 | 259 | 1 | 0 |
| Golfed home | 17 | 1,685 KB | 1,259 KB | 1,788 ms | 0 | 665 | 3 | 2 |
| Golf Course Near Me home | 193 | 2,551 KB | 1,451 KB | 1,824 ms | 0.001 | 1,627 | 3 | 3 |
| golfvenues.co.uk home | 24 | 2,792 KB | 589 KB | 860 ms | 0 | 696 | 3 | 4 |
| geogolfcourse.co.uk home | 6 | 275 KB | 157 KB | 808 ms | 0 | 484 | 0 | 2 |
| Michelin Guide, Edinburgh list (non-golf) | 138 | 4,671 KB | 3,980 KB | 2,536 ms | 0.351 | 5,623 | 39 | 17 |

\* Our LCP is measured on localhost. A real host adds latency, but with roughly 130–190 KB and no third parties, it should stay well under the 2.5 s "good" line.

Once a direction is adopted and the unused Nunito/Baloo preloads (~54 KB) go, the skins drop to roughly 75–140 KB.

**What each rival does well and badly** (first screen on mobile, see `evidence/rival-*-390.png`):
- **Golfshake.** It's a big community with reviews and a strong brand. The course page, though, opens with an ad block, a star rating and "Write a Review". There are no fees and no booking above the fold. It has 121 third-party hosts and 36 ad and tracker hosts, and the layout shifts as ads load.
- **GolfNow.** It's a booking engine and works well for its partner tee times. The first screen is an app-install banner plus a consent wall ("1029 vendors" on the UK home). The CLS of 1.34 is very poor, so the page jumps a lot. It only covers GolfNow-bookable courses, and the price you see is GolfNow's, not the club's.
- **Top 100 Golf Courses.** It's beautiful editorial photography and the best "aspirational" look. The cost is that the whole first screen is a hero photo plus a cookie modal, with no fees or visitor info up front. It's built around rankings, not "where can I play today".
- **The Stimp** (thestimp.co.uk) is the closest to our idea and the best of the rivals.
  - **Strengths.** It's light (895 KB, 1 third party) and tracks 2,463 clubs. Its near-town pages show weekday and weekend fees, have a visitor-day filter and sort by cheapest.
  - **Weaknesses we saw on /near/leeds:**
    - Data-scraping notes are published verbatim. One says: *"No usable content retrieved from club website or Facebook page … All fields null due to lack of data"*.
    - Some prices are 2024 rates marked "may be out of date".
    - It shows Google star ratings.
    - It links only to "Website", not to a booking page.
    - It covers golf clubs only.
    - Its stock-style photo hero looks fairly generic.
- **Golfed and Golf Course Near Me.** These are generic directory templates: a photo hero, "UK's premier golf directory" badges, AdSense, and in Golf Course Near Me's case a cookie wall and a stack of city buttons.
- **golfvenues.co.uk and geogolfcourse.co.uk** are map-first and functional, but plain. golfvenues weighs 2.8 MB for a home page.
- **Michelin Guide (the non-golf benchmark).** It has great typography and restraint, and shows how editorial confidence sells quality. It's also heavy (4.7 MB, 5,623 DOM nodes, CLS 0.35). We take the editorial confidence and leave the weight.

## 7. Benchmark: how we compare and how we beat each one

Ratings are out of 5 and are my judgement from the pages above:
- **Design:** visual quality and craft.
- **Usability:** speed, clarity, first-screen usefulness and mobile.
- **Value:** facts a visiting golfer needs, such as fees, visitor rules and a booking route, and how trustworthy they are.

| Site | Design | Usability | Value | Main shortfall | How we beat it |
|---|---|---|---|---|---|
| Golfshake | 2.5 | 2 | 3 | Ads and a 3.5 MB page; fees not up front | Fee panel and booking first, roughly 1/20th the weight, no ads |
| GolfNow | 3 | 2 | 3 (partners only) | Consent wall, app banner, CLS 1.34; only bookable partners | Every venue type, the club's own booking page, stable layout |
| Top 100 | 4.5 | 3 | 2.5 | A photo hero fills the screen; rankings, not where to play | Editorial feel without the weight; fees and visitor rules first |
| The Stimp | 3.5 | 4 | 3.5 | Leaked "all fields null" notes, stale 2024 prices, website link only, golf only | Dated facts, unknowns hidden (never "null"), club booking link, ranges and crazy golf too |
| Golfed / Golf Course Near Me | 2 | 2.5 | 2 | Template look, AdSense, cookie walls | Distinct identity, no ads, no tracker consent wall needed |
| **Ours (A)** | **4.5** | **4.5** | **4** (once listings are verified) | Coverage is still being built; no exact under-£40 band | — |

**Our edge, in one line:** the only UK golf directory that puts the club's own fee, visitor rules and booking link first, dates every fact, covers every type of golf venue, and loads in under 200 KB with no ads or trackers.

**Honest caveats:**
- Our value score depends on the verified data actually being there. Until then, the design promises more than the database holds.
- The Stimp already has 2,463 clubs with fees.
- Golfshake's community and reviews are a moat we won't match (and reviews are off on our site for now).

### Step count: "find a pay-and-play course near X under £40 and get to its booking page"

These are estimated walkthroughs of the public pages as seen on 8 Oct 2026, mobile, counting taps and typed searches. They aren't timed user tests, and I didn't follow robots-disallowed paths (Golfshake tee-time and search paths).

| Site | Steps (estimated) | Route | Where you end up |
|---|---|---|---|
| **Ours** | **3 to 4** | 1. Type "pay and play near Leeds" (or tap the Pay and play chip and enter a town). 2. Tap £30–£60 or Under £30, then scan the "from £" prices. 3. Tap the venue. 4. Tap **Book with the club** (first button in the fee panel). | The club's own booking page |
| The Stimp | 5 to 6 | Dismiss nothing (no consent wall). 1. Search or tap a town. 2. Sort by "Cheapest weekday". 3. Read the fee rows (there's no pay-and-play filter, only visitor days). 4. Tap the club. 5. Tap "Website". 6. Find booking on the club site. | The club's home page, not booking |
| GolfNow | 5 to 7 | 1. Dismiss the consent wall and app banner. 2. Enter a location and date. 3. Set the price filter. 4. Pick a course and a tee time. 5. Go through the GolfNow checkout steps. | GolfNow checkout (partner courses only; GolfNow terms, not the club's) |
| Golfshake | 6 to 8 | 1. Dismiss consent. 2. Search the area. 3. Open a course (no fee or pay-and-play filter seen on public pages). 4. Scroll past the ad and reviews to fees. 5. Find "Book" or the website link. 6+. Book via Golfshake tee times or the club site. | Varies |
| Top 100 | 7 or more | No price or pay-and-play filter. Browse the region, open each course, read the green fee text, then go to the club website and find booking. | The club website |

**Fix to make ours a clean 3:** add an "Under £40" fee band or chip (or a max-price option). The bands are in `directory-config.php` (`filters.fee` / `search.chips`) plus the typed intent `under 40`. That's for the theme job and needs Damon's yes; I haven't changed it.

## 8. Recommendation

**A, Clubhouse Editorial**, with two things borrowed from B:
- B's very high-contrast primary booking button: keep A's deep green, but make it a full-width solid button with a white label and an arrow on mobile.
- B's 2-column fee table with the rule lines.

**Why A:**
- **It stands out.** Next to Golfshake's ad-heavy pages, GolfNow's booking-engine look, Top 100's photo heroes and The Stimp's dark photo with a gold button, A is the only one with an editorial serif plus our own contour artwork and no photo.
- **It signals quality and trust,** which suits the factual, checked-at-source promise.
- **It's still light:** 194 KB for a course page, 0 third parties.

B is the fallback if Damon prefers speed and utility over warmth, since it needs no font downloads. C is the friendliest for crazy golf, families and ranges, but the least "premium".

One overlap to be aware of: The Stimp also pairs dark green with gold. A's brass is used as thin rules, not as button fills, and the contour artwork carries the identity, so the two don't look alike side by side. If Carp or Damon feel it's too close, B's ink and yellow or C's sea blue avoid the overlap entirely.

**To adopt a direction later (all needs Damon's yes):**
1. Set the `dirs_design` option, or fold the skin CSS into dirs.css.
2. Remove the Nunito/Baloo preloads.
3. Swap `assets/img/logo.svg` and the favicon for the chosen mark.
4. Update `site.theme_color`.
5. Set `DIRS_DESIGN_PREVIEW` false before caching.
6. Pick a weather service licensed for commercial use, or drop weather.
7. Rerun the 282 tests.

## 9. Accessibility notes
- Every text and background pair in each palette passes WCAG 2.2 AA (4.5:1 normal, 3:1 large and UI). See `evidence/contrast.md`.
- C's flag red is decorative only.
- Tap targets are at least 44 px on mobile chips and buttons. Focus outlines are kept (skins don't remove `:focus-visible`).
- CLS was 0 on every skinned page measured.
- Fonts use `font-display: swap` and are preloaded, so text is visible immediately.

## 10. Test data and database status
- **Pre-test backup:** `/workspace/golf/export/golf_dir-20261008-074426.sql.gz` (56K, 25 tables).
- **TEST listings.** I added 8 listings, IDs 327–334, every title ending "(TEST design)", with example.com sites and 01632 960xxx drama numbers. I screenshotted them, then deleted them. I also deleted the temporary mu-plugin that allowlisted a fake booking URL.
- **Clean-up after delete:**
  - Location Manager had added 19 location cache rows to `wp_geodir_term_meta` (and changed row 2's counts). I restored that table's rows to the pre-test values.
  - I removed the theme's new transients: `dirs_search_index` and `dirs_sp_vocab`, which still contained "TEST design", plus 8 `dirs_wx_*` weather caches. I put back the 6 cache transients that existed before.
- **Check against the pre-test dump.** I loaded the dump into a temporary database and compared every table by row count plus a content checksum, ignoring only option_id and autoload. **All 25 tables matched.** The temporary database was then dropped.
- **Post-test backup:** `/workspace/golf/export/golf_dir-20261008-080135.sql.gz` (56K, 25 tables, sha256 4a5a8bfcd8e739f1…).
- **Theme test suite run afterwards:** 233/233 for the six course sets plus 49/49 for the kinds set, so **282/282 passed**. The suite creates and deletes its own "(TEST)" fixtures, and the DB was compared again against the post-test backup afterwards. The only difference was one WordPress core cache timeout (`_site_transient_timeout_wp_theme_files_patterns-…`), which refreshes itself. A full dump grep finds no "(TEST" or "(TEST design)" text.
- **Second run after 0.3.2 landed** (c39308a, 08:12–08:14 BST), with a fresh pre-run backup at `/workspace/golf/export/golf_dir-20261008-081147.sql.gz`:
  - Search tests: 233/233, kinds 49/49, ai-032 26/26.
  - `ai-search-check.py`: 2,248 checks, 0 failed. This was run without the theme job's `--guide N` / `--extra` arguments, which is why it's below their 2,462.
  - Guides and TEST data were deleted afterwards. All non-transient table data matches the pre-run backup. The theme's own cache transients were cleared by the delete script and rebuild on demand. No "(TEST…)" text is left in the DB.
- **Commit:** `64c0630` in /workspace/golf/repo (branding files only, nothing pushed; there's no remote). The two docs and brand-preview.png are also in `docs/branding/`.
- **If a skin is adopted:** `ai-search-check.py` expects the text "Key facts" in listing HTML, but the skins rename it ("Green fees and visiting" / "Prices and opening times"). Update the check at the same time.
- Note: post IDs 327–334 (and the suite's IDs) are used up, because the auto-increment moved on. That's normal and harmless.
