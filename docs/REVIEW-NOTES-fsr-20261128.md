# FSR retest (PASS WITH CHANGES), 28 November 2026: what changed

This work is on the box test copy only (WordPress at localhost:8083, golf_dir; Golf Assist API at 127.0.0.1:5077, with Azure set to mock).
- No push, nothing live, no IONOS, and no indexing changes. The test site stays noindex, and index-gate-check passes.
- gitleaks was clean before every commit.
- Every DB change was backed up first and logged in `/workspace/golf/research/fees-1128/change-log.tsv`.

## MUST
1. **The price note no longer contradicts the From price** (Marsden plus the others like it).
   - The notes now open with the fee that green_fee_from buys. When the page's From price is a different fee, the note names that fee by its amount.
   - The Ask facts lead with the page's From fee.
   - New ListingCheck rule: `price-from-text-holes`.
2. **Out-of-date official fees** show only with a dated note, for example "Summer 2026 rate (1 April – 31 October 2026), now ended. Check the current price on the club’s website before you go." Delamere shows "2025 prices (May – September 2025), not this year’s."
   - These fees are kept out of the title, og:title, meta description, JSON-LD and the trip budget.
   - The trip API lists them under "not ranked" with the reason.
   - New ListingCheck rules: `price-season-ended`, `price-out-of-date-in-seo` and `price-out-of-date`. Porthcawl now has a season end of 2026-12-31, so the check fails from 1 January 2027.
3. **On phones, the Ask button stays hidden until the cookie banner has been answered** (theme 0.4.8).

## Add-on: legal pages, test copy only (theme 0.4.9 and 0.4.11)
- Cookie policy (page 23062, new), Privacy (page 3) and Contact (page 19) are published on :8083 only. The page sources are in `docs/legal-pages-20261128/`; see its README.
- Every operator detail is a **[TO CONFIRM BY DAMON: …]** placeholder. Nothing was invented.
- There are no mailto links and no email form. Contact shows the placeholder plus the /report-a-change/ link.
- The footer now has a "Cookie policy" link. "Cookie settings" reopens the banner, and its href is the real Cookie policy page; the banner's own link points there too.
- These pages now use the lean asset set: perf went from 94 to 99, requests from 22 to 17, and size from 302 KB to 154 KB. Each page got a meta description.

## POLISH
- "Standard visitor green fee" is shown when the club has a cheaper twilight fee.
- **Ask:**
  - Partial-coverage answers ("Dogs? The club's listing doesn't say. Check with the club.").
  - Fee figures are taken from the price details (Royal Liverpool, Delamere).
  - No raw scraped text: 54 `price_season` values were rewritten in plain words with the same facts.
  - 42 of 42 eval cases pass.
- **Trip planner:**
  - Prices dated as "seen on the club's site on …" now rank as checked (Fulneck, City of Wakefield).
  - Day limits are shown, e.g. "From £15 (Mondays only)". Bradley Park ranks #1 on its Mondays-only fee, and the reason says so.
- The "undated" jargon is gone, as is the repeated "9 holes" chip.
- Pins use #c2410c (contrast 4.5:1 or better).
- **Course page:** the floating button reads "Ask about UK golf" wherever the page has its own "Ask about this course" box (mu-plugin 0.3.2).
- **Tap targets of at least 24px:** compare course links (21.6 → 25.6px) and trip radios (22 → 24px).
- Meta descriptions end at a whole sentence, and titles keep ": Golf Course".
- **Porthcawl address:** left unchanged. The official site's footer says "Rest Bay, Porthcawl, Mid Glamorgan CF36 3UW".
- **The Village:** fees were rechecked on the official page on 28 Nov; "From £15" is the 9-hole weekday fee.
- The heading now reads "Nearby courses".

## Still open (SKIP or Damon)
- Live trust and legal pages, and the logo clash.
- Operator details for Privacy, Cookie policy and Contact (names, postal address, ICO number, retention, contact email forwarding).
- Whether to change the Porthcawl address to "Bridgend" even though the club's own site says "Mid Glamorgan".
- Lighthouse home page: 21 requests against a budget of 20. This was already the case before this round.
