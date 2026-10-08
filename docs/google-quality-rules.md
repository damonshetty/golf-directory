# Google-safe content rules (golf directory)

Written 8 Oct 2026 at Damon's request, merged with Carp Directory's points from Everything Carp. Based on Google Search Essentials and its spam policies (scaled content abuse, scraped content, doorway pages, thin content, structured data rules). Goal: every page is genuinely useful, factual and original, so the site earns rankings and never gets a manual action or a quality demotion.

## Facts (already in the fact-check skill)
1. Every visible fact comes from the club's or operator's own site (or official body), with the source link and date checked stored.
2. Nothing copied from rival directories (Golfshake, Top 100, GolfNow, etc.). They are leads only, logged in the leads CSV. No copied text, photos, descriptions or reviews.
3. Unknown facts are hidden, never guessed, padded or filled with "not published yet" boilerplate.
4. Prices keep their date and season; old lists are flagged; closed courses are labelled Closed.

## Writing
5. No mass-produced filler. No AI-written "about this course" blurbs that just rephrase the facts or say generic things ("a great day out for golfers of all abilities"). Descriptions are short, factual and specific, or left out.
6. Don't rewrite the club's own description and pass it off as ours. Short factual summaries in our own words only.
7a. Plain factual wording: no marketing hype, no keyword stuffing, no fake reviews. Coverage claims are honest ("UK-wide" only where we really have venues).
7. Location and category intros must say something real about that place (number of courses, pay-and-play options, links vs parkland, notable courses), not a template with the town name swapped in.

## Pages
8. No doorway pages: no "golf in <town>" page for a place with no or very few courses. Thin location pages (under places.thin_page_min listings) are noindex,follow; empty towns are pruned (theme inc/location.php). Search aliases (e.g. the 265 NI towns) are for search only and must not create indexable pages.
9. Listings stay noindex until checked (seo.noindex_unreviewed). Only checked, complete listings go in the sitemap.
10. One page per club (courses listed underneath); no duplicate pages for the same venue; canonical URLs; aliases 301 to the real page.
11. Whole site stays noindex until Damon says launch; then submit the sitemap in Search Console.

## Structured data (schema)
12. Schema (GolfCourse / SportsActivityLocation, LocalBusiness fields) must match what is visible on the page: same name, address, phone, prices, opening hours. Nothing marked up that isn't shown.
13. No review or star-rating schema on listings. Reviews are undecided, and self-serving review markup isn't allowed anyway.
14. Closed venues are marked closed in the page and the schema.

## Links and ads
15. Affiliate links (when switched on later) are clearly labelled and use rel="sponsored"; the club's own booking link comes first. User-submitted links get rel="ugc nofollow".
16. No buying links, link swaps or hidden text. Backlinks come from honest outreach (e.g. a "Find us on" badge for clubs), drafts only, sent by Damon.

## Trust (E-E-A-T)
17. Clear About, contact, how-we-check, corrections ("Report a change") and privacy pages, with a real owner once Damon confirms names.
18. Every listing shows "Checked on <date> from the club's website" and a link to the source.
19. Recheck routine (twice monthly for closures, prices, links) keeps facts current; stale facts are re-dated or hidden.

## Speed, technical and credits
20. Fast, mobile-first pages (Core Web Vitals), equally good on desktop; HTTPS; accessible.
21. Correct canonicals; XML sitemap of indexable pages only; old tag pages removed; /location/uk/ style duplicates 301 to one canonical page.
22. No broken links: run scripts/qa/linkcheck.py before launch and after big imports.
23. Open data credited as each licence requires (OGL, ODbL, OSNI/LPS) on the data credits page.

## Pre-launch checks
- [ ] Sample 50 indexable pages: every fact has a source and date; no filler text.
- [ ] No indexable thin or empty location pages; sitemap contains only checked listings and real location pages.
- [ ] Rich Results Test passes on a course, club and location page; schema matches visible text.
- [ ] Affiliate/sponsored rel attributes correct (when enabled).
