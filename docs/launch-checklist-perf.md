# Launch checklist: performance / headers (0.3.39)
Needs Damon's OK before any live change.
1. Back up the live /.htaccess.
2. Paste config/htaccess-browser-cache.txt above "# BEGIN WordPress" (1 year css/js/woff2, 30 days images, gzip for SVG/JSON/manifest, brotli if the host has mod_brotli).
3. Brotli depends on the host: shared hosting (IONOS) usually has mod_deflate only; the <IfModule> wrappers make the block safe either way.
4. Check with: curl -sI -H 'Accept-Encoding: br,gzip' <site>/wp-content/themes/dir-starter-child/assets/css/dirs.min.css (expect max-age=31536000).
5. Run bash scripts/qa/lighthouse.sh <outdir> https://<live-host> (budgets: perf >=95, LCP <=2.5 s, TBT <=100 ms, <=20 requests, <=250 KB).

## Before go-live: remove local QA helpers
- [ ] Delete `wp-content/mu-plugins/qa-robots-preview.php` (local robots preview for the "X-Dirs-QA: 1" header; added 27 Oct for the canonical audit). It must never reach the live host.

## Deploy and launch rules (0.3.47, lessons from Carp Directory / everythingcarp.co.uk)

Nothing here is done yet: the golf site has no domain or host. Each item needs Damon's yes at the time.

### Every deploy
- [ ] **Check the GitHub token first** (`git ls-remote origin` from /workspace/golf/repo). Carp's token expired and blocked a deploy.
- [ ] **Push to GitHub before deploying**, so the live code always matches a commit.
- [ ] **Back up the live database before every deploy.** Copy it to Damon's PC (<owner-PC-downloads-folder>\ — a golf folder, not the Carp `UKFD-backup` one), then check the copy with `Get-FileHash <file> -Algorithm SHA256` against the box's `sha256sum`. Make sure it landed in the right folder.
- [ ] **Deploy code only** (theme zip + one-time runner). Never replace or re-import the live database; never import a partial dump that starts with DROP TABLE.
- [ ] **Batch the host (IONOS) uploads** so Damon signs in once: IONOS sessions expire after a few hours.
- [ ] **Split verify scripts** into parts that each finish in under ~100 s (Carp's single runner hit a 504 at 180 s on shared hosting).
- [ ] **Delete one-time runners straight after use** and confirm each URL now returns 404.
- [ ] Never print tokens or keys in logs, chat or git.

### Before launch (one-off)
- [ ] **Weather:** Met Office DataHub (free tier) account in Damon's name, key in wp-config as `DIRS_METOFFICE_KEY`, switch on (0.3.45 provider). Damon: needed before deploy.
- [ ] **Map tiles:** switch from OpenStreetMap's free tiles (not allowed for heavy commercial use) to a paid tile service such as Stadia Maps. Key kept out of git. Damon has not bought this yet.
- [ ] **GeoDirectory licence:** activate `GOLF_GD_LICENCE_KEY` (in /workspace/golf/export/secrets-golf.txt) on the live domain only, so the test copy does not use one of the 5 site activations.
- [ ] **Remove `qa-robots-preview.php`** (mu-plugin, local QA only) and confirm the robots meta on live is the real one.
- [ ] Rename the `admin` login: create a new administrator with a unique login, then remove user 1.
- [ ] Inline the critical CSS (see above).
- [ ] Legal pages (privacy, terms, about, contact) and ICO details filled in by Damon.

### If a visit counter is ever added
- [ ] Test and verify browsers use a user agent containing `bot` (our QA scripts send `dirs-qa-bot`), and the counter never counts them on live. Carp's own checks once put a fake 2,606 visits on one day.
- [ ] Per-IP throttle on the hit endpoint: 100 hits per 10 minutes (30 was too tight for real visitors).
- [ ] Cross-check with a second tracker (e.g. Independent Analytics).

### SEO checks before and after launch
- [ ] `python3 scripts/qa/title-sitemap-audit.py <base> out.csv`: every sitemap URL 200, no redirects, no page-level noindex, titles unique and under 60 characters, canonical = own URL. (Local 1 Nov: 3,005 URLs, all pass, longest title 59.)
- [ ] Sitemap lists only real pages (checked venues, no "(TEST)" titles).
