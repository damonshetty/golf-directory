# Golf Directory launch checklist

Target: live as a portfolio piece by **Monday 23 November 2026**, hidden from Google at first. Wave 1 is indexed only after Damon's live review and his explicit yes. Nothing in this file is permission to spend money, go live, or contact anyone.

Prepared 16 November 2026 (Europe/London). Theme version **0.3.71**. Test site: `http://localhost:8083` (ports 8083 / 3307 only). Private repo: `damonshetty/golf-directory`. Host-agnostic package: `/workspace/golf/deploy/` (not uploaded). A cleaned public-copy of the code, not pushed, is in `/workspace/golf/public-repo/`. Versioned summary: `docs/go-live.md` in the repo.

Defaults already agreed (Damon, 16 Nov, via Grok Bot: go with the recommended defaults):

- Launch **without weather**.
- A **cleaned public copy** of the repo for employers (scan the history first). Damon still picks the licence and whether that copy goes on GitHub.
- Launch **hidden from Google**, with **wave 1** indexed only after his live review.
- Report-a-change goes to the **admin list only** (no email alerts).

Still waiting on Damon: **name and domain**, **hosting**, **a maps licence or a hidden map**, and the **legal name and contact**.

---

## 1. Already done on the test site (0.3.71)

- [x] Weather hidden behind `weather.enabled = false`. No forecast call, no Met Office link box, no design-skin placeholder, nothing on the trip planner.
- [x] One `brand` block in `directory-config.php` for name, domain, sign-off, contact email and privacy-notice text. Every `[GOLF NAME TBC]`, `[SIGN-OFF TBC]`, `[CONTACT EMAIL TBC]` and `[PRIVACY NOTICE TBC]` reads from it. Real values have not been filled in.
- [x] Maps switch: `osm-test` (local default) / `stadia` (key in `DIRS_STADIA_KEY`, left empty) / `hidden` (no canvases; address + directions stay). Launch default will be `hidden` unless a licence is bought.
- [x] Index gate stays `enabled = false`. `blog_public = 0`. Wave-1-on procedure documented below and in `docs/go-live.md`.
- [x] Filter, sort, search and “next page” URLs are always noindex, follow, with a canonical to the main page, and are kept out of the sitemap (0.3.70).
- [x] Report-a-change is an admin queue only (0.3.70). No emails.
- [x] Deploy package built under `/workspace/golf/deploy/` (theme zip, DB export with URL placeholders, runner, WP-CLI steps). GeoDirectory licence activation is a documented step that references `GOLF_GD_LICENCE_KEY` and never prints it. Nothing uploaded.
- [x] Cleaned single-commit public copy under `/workspace/golf/public-repo/`, history scanned, not pushed.

---

## 2. Day-1 pages and indexing rules (Venue Growth and MR lessons)

- [ ] **About**, **How we check** and **Terms** published on day 1, with Damon's approved wording. About and Terms exist as drafts with TBC tokens; there is not yet a “How we check” page (the cartoon skin already shows a “How we check” strip on the home page). Privacy and Contact should be published with the same wording pass.
- [ ] **Claim** pages and the **Visitors welcome badge** stay **noindex** (and out of the sitemap). Check `/claim-listing/`, `/club-badge/`, and any claim-success URL after go-live.
- [ ] **Freeze titles and templates** once the site is live. Keep a dated change log (start from `trackers/changes.csv`) of any later title or template change, so rankings are not unsettled by casual edits.
- [ ] The **sitemap lists only 200, self-canonical, indexable pages**. After wave 1 is on, run `python3 scripts/qa/title-sitemap-audit.py https://<domain> out.csv` and confirm every row is 200, not noindex, canonical = its own URL, title unique and under 60 characters.
- [ ] **Filter, sort, search and paged URLs stay noindex**, with a canonical to the clean main page, and never appear in the sitemap (already built; re-check on the live host).
- [ ] One sitemap only: `/wp-sitemap.xml` (`/sitemap.xml` and `/sitemap_index.xml` 301 to it). One `Sitemap:` line in `/robots.txt`, built from the live home URL.
- [ ] Listings stay noindex until “Owner reviewed” is ticked, and the launch gate still limits the first indexable set to the wave-1 allowlist.

---

## 3. Wave 1 on (one procedure — off until Damon says)

Do these three things together, only after the live site has been reviewed and Damon has said yes. Do **not** run this against the test site as a launch.

1. **Gate on.** Set `seo.index_gate.enabled` to `true` in `directory-config.php` and deploy that theme (zip + runner). Allowlist: `inc/data/wave1.csv`. County and country hubs need at least 5 allowlisted courses. Town pages stay noindex.
2. **`blog_public=1`.** On the live host only: `wp option update blog_public 1`. Check `/robots.txt` and a sample of non-wave pages (they must still be noindex).
3. **Submit the sitemap** in Google Search Console and Bing Webmaster Tools: `/wp-sitemap.xml`.

Rollback: `wp option update blog_public 0`, then set the gate back to false and deploy.

Until that yes: **`blog_public=0`**, **gate `enabled=false`**. Every page noindex.

---

## 4. Hosting, domain, maps, weather, licence

- [ ] **Name and domain.** Pick the public name and buy a fresh `.co.uk`. Then fill `brand.name` and `brand.domain` (and the WordPress site title, if you want it to match before the name is detected as “set”).
- [ ] **Hosting.** Damon's IONOS account if the plan allows a second site, or a new plan. HTTPS, http → https, `siteurl` / `home` set to the https origin.
- [ ] **Maps.** Buy a Stadia (or other) tile licence and put the key in wp-config as `DIRS_STADIA_KEY`, then set `maps.mode` to `stadia`; **or** launch with `maps.mode = hidden` (recommended if no licence yet). Do not use OpenStreetMap's own tile server on a busy live site.
- [ ] **Weather later.** Met Office DataHub account in Damon's name, key as `DIRS_METOFFICE_KEY`, then `weather.enabled = true` only when he says. Not needed for launch.
- [ ] **GeoDirectory / Location Manager licence.** Activate on the **live domain only**, using `GOLF_GD_LICENCE_KEY` (in the secrets file, never in git or in a report). Do not activate it on the test site.
- [ ] Rename the `admin` login (new administrator with a unique name, then remove user 1).
- [ ] Remove local QA helpers before they can reach the host (`mu-plugins/qa-robots-preview.php`, `mu-plugins/dirs-local-mail-log.php`). Set up real transactional email later if needed; report-a-change still does not send mail.
- [ ] Browser cache headers: `config/htaccess-browser-cache.txt` above `# BEGIN WordPress` if the host is Apache.
- [ ] Error drop-ins from `wp-content-dropins/` deployed; `WP_DEBUG_DISPLAY` false on the host.

---

## 5. Legal and privacy (waiting on Damon)

- [ ] Legal / trading **name** and **contact email** (a role address, not a personal one) — also a non-home postal address if he wants one on the Contact page.
- [ ] **Privacy wording** (`brand.privacy` and the Privacy page). The report form currently shows the `[PRIVACY NOTICE TBC]` placeholder; this must be real text before the site is public.
- [ ] Sign-off name (`brand.signoff`).
- [ ] Photo licence wording (`supply.photo_licence` still has `[LICENCE WORDING TBC]`; photo upload stays off).
- [ ] ICO data-protection fee self-assessment; pay only if needed; put the registration number (or “not required”) on the Privacy page.
- [ ] Publish About, How we check, Terms, Privacy and Contact once the wording is approved.
- [ ] Data credits on the Privacy page: OpenStreetMap (ODbL), ONS/OS/Royal Mail (OGL v3). Weather credit only if weather is later turned on. Stadia credit if that licence is used.

---

## 6. Still to finish or confirm (not blocking the hidden launch if Damon is content to defer them)

- [ ] **5 browser checks** in `research/r8c/browser-check.csv` (MR will pick these up later): hole-count / official-site checks that could not be finished in the browser at the time.
- [ ] **Cawdor Castle** marked temporarily closed until 24 April 2027 (official site). Prices hidden; it should come back automatically on that date and be queued for a fee re-check. Confirm temporary (not permanent) closure is right.
- [ ] **East Horton** has an admin-only unclear (holes) flag and is kept out of rankings until checked.
- [ ] **Fee rules still to confirm:** blended ranking basis, excluding set-hour rates, the season-expiry rule and its label, and `fees.stale_days` (placeholder 183).
- [ ] Hand fee checks: `research/damon-fee-checks.csv`, the 9 unclear clubs, and whether to draft confirmation emails (not send) to clubs whose pages show no season year.
- [ ] Whether to add a phone call-back to claim verification.
- [ ] Portfolio: after a secrets scan, make the private repo public, **or** share the cleaned copy in `/workspace/golf/public-repo/` (recommended). Damon picks the licence (`LICENSE` in that copy is a placeholder).
- [ ] Admin login URL name.

---

## 7. Decisions still waiting on Damon

1. Public **name**.
2. **Domain** (fresh `.co.uk`).
3. **Hosting** (existing IONOS plan vs a new plan) — any spend needs his yes.
4. **Maps:** buy a tile licence (e.g. Stadia) or launch with the map hidden.
5. Legal **name** (trading / own name as it should appear).
6. Legal **contact email** (role address) and, if he wants it published, a non-home postal address.
7. Privacy notice wording, sign-off, photo licence wording, and ICO registration.
8. Whether the cleaned public repo copy should be pushed to a new GitHub repo, and which licence to put on it.
9. When to run **wave 1 on** (after he has reviewed the hidden live site).

Already decided, and already built: no weather at launch; no report emails; start hidden from Google; cleaned public copy rather than opening the private repo as-is.

---

## 8. Checks on the test site, then again on the live host

- [ ] `scripts/qa/launch-switches-check.php`
- [ ] `scripts/qa/index-gate-check.php` (does not turn on the committed gate)
- [ ] `python3 scripts/qa/title-sitemap-audit.py <base> out.csv`
- [ ] `scripts/qa/version-check.sh`
- [ ] Phone (~390px) and desktop pass of home, a listing, a county, a 9-hole guide, report-a-change, trip planner. No weather boxes, no empty map holes when maps are hidden, no £0 prices, claim/badge noindex.
- [ ] Fresh database backup copied to Damon's PC, hash checked, before every live deploy.
