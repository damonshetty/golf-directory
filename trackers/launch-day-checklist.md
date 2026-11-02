# Launch day checklist (template)

Copy this for each directory and tick items off. Every item marked **(owner)** needs the owner's explicit yes; the bot
prepares, drafts and checks, but never spends money, switches on indexing, pushes, or contacts anyone by itself.

## Before deploy
- [ ] All listings checked against official sources (Directory listing fact check skill); `trackers/manual-add-tracker.csv` up to date.
- [ ] Each listing reviewed by the owner → "Owner reviewed" ticked (listings stay noindex and out of the sitemap until then).
- [ ] `scripts/qa/search-test.py`, `location-crawl.py`, `linkcheck.py` and `speed-check.sh` all pass on the local site; screenshots at 390 px and desktop.
- [ ] `php -l` clean, `debug.log` clean after a crawl.
- [ ] Fresh DB backup (`scripts/db/backup.sh --files`) copied off the box.
- [ ] Booking allowlist (`directory-config.php` → `booking.allowlist`) only holds exact URLs found on each club's own site.
- [ ] Website health pass run within the last month (`scripts/qa/site-health.py`, then `site-health-apply.php`): no "bad" site still linked; every "suspect" row checked by a person. Hacked sites never go on the owner's to-do list.
- [ ] `scripts/qa/counts-check.py` passes (every count agrees: home, /places/, nation pages, llms.txt, database).
- [ ] No page shows £0 (price guard 0.3.25) and no listing shows two status badges.
- [ ] Independent reviewer pass done on the last batch of changes (a fresh agent or person, not the one who made them).
- [ ] **Live** DB backed up too: phpMyAdmin quick export (SQL, gzip) downloaded to the owner's PC, sha256 checked against the file on the box/host, before every deploy.
- [ ] Deploy only through the `wordpress-theme-deploy-via-upload-runner` skill: push to GitHub, back up, upload zip + one-time token runner, check, data dry run then apply, deploy, check live. Theme code only, never the live DB.
- [ ] Never import a partial SQL dump that starts with `DROP TABLE` (it wipes the tables it names). Restore only full exports with `scripts/db/restore.sh`.

## Legal and info pages (owner)
- [ ] Fill About, Contact, Privacy, Terms placeholders (`setup/content/legal/`): owner or trading name, non-home postal address, role email, reply time, retention periods. (owner)
- [ ] UK: run the ICO data protection fee self-assessment; pay if needed; put the registration number in Privacy. (owner)
- [ ] Data credits on the Privacy page and in the footer: OpenStreetMap (ODbL), ONS/OS/Royal Mail (OGL v3), Open-Meteo (CC BY 4.0). NI postcodes only with an LPS licence.
- [ ] Publish the legal pages (they then appear in the footer automatically).

## Hosting and security
- [ ] Hosting chosen and paid. (owner)
- [ ] HTTPS on, http → https redirect, `siteurl`/`home` updated, search-replace of the local URL.
- [ ] Remove `mu-plugins/dirs-local-mail-log.php`; set up real email sending (SMTP / transactional service); set `DIRS_REPORT_EMAIL` in wp-config.php and send a test report.
- [ ] Spam: Cloudflare Turnstile keys (`DIRS_TURNSTILE_SITE` / `DIRS_TURNSTILE_SECRET`) for sign-up and Report a change; protect wp-login.
- [ ] robots.txt bot policy (built in theme 0.3.2, inc/sitemap.php; Damon to review before launch): fully allow Googlebot and Bingbot plus AI search bots that link back (OAI-SearchBot, ChatGPT-User, PerplexityBot); block AI-training bots (GPTBot, CCBot, ClaudeBot, Google-Extended, Bytespider and others) and SEO scrapers (AhrefsBot, SemrushBot, MJ12bot, DotBot and others). Use the shared snippet in /workspace/handover/robots-bot-policy.md (carp 1.5.66). robots.txt is honour-only, so also switch on Cloudflare free bot protection or host rate limiting. (owner)
- [ ] Error pages (0.3.28): check `wp-content/db-error.php`, `php-error.php`, `maintenance.php` and `dirs-error-page.php` were deployed (they live in the repo's `wp-content-dropins/`, outside the theme zip). Set `define( 'DIRS_SITE_NAME', '<chosen name>' );` in wp-config.php once the name is picked (placeholder "Golf Gazetteer"). In the host panel also set the host-level 500 / 502 / 503 error pages (they show when PHP or Apache itself is down, before WordPress runs); a plain HTML copy of the db-error page works there. Check live: a bad URL gives 404, a gone venue 410, and no error page shows paths or SQL.
- [ ] Turn off on-screen PHP errors on the host (`WP_DEBUG_DISPLAY` false, `display_errors` off) and point the recovery-mode email (`RECOVERY_MODE_EMAIL`) at a real inbox, so a fatal error emails the owner instead of showing anything to visitors.
- [ ] Map tiles: OpenStreetMap's own tile server is not for busy sites – pick a tile provider or self-host before traffic grows.
- [ ] Weather: Open-Meteo's free tier is non-commercial only. If the site will carry ads, paid listings or affiliate links, switch plan or source first (or set `weather.enabled` false). (owner)

## Go live hidden, then index (owner)
- [ ] Deploy with "Discourage search engines" still on (blog_public = 0).
- [ ] Owner (and an independent reviewer) check the live site on phone and desktop. (owner)
- [ ] Only after the owner says so: untick "Discourage search engines", check /robots.txt and /wp-sitemap.xml. (owner)
- [ ] Add the domain to Google Search Console and submit the ONE sitemap, /wp-sitemap.xml (0.3.26: /sitemap.xml and /sitemap_index.xml 301 to it; robots.txt has one Sitemap line). (owner)
- [ ] Bing Webmaster Tools submission at launch: add the site (it can import from Search Console), submit /wp-sitemap.xml, check /robots.txt and /llms.txt load. Bing's index also feeds ChatGPT search and others. Only after Damon has reviewed the sitemap. (owner)

- [ ] Domain in sitemap / canonicals (0.3.58 check): every sitemap, canonical, hreflang-free og:url and JSON-LD URL is built from `home_url()` (the WordPress Site Address), nothing hard-codes localhost (only inc/sitemap.php's test-host check names it). After setting Site Address + WordPress Address to the real https domain, run `wp search-replace` for the old test URL, then spot-check /wp-sitemap.xml, a venue and a county page: canonical and every <loc> must be on the real domain. (owner approves the domain)
- [ ] Guides switch: set `guides.live` true only when Damon approves; that alone adds the /guides/ pages to the sitemap and the "Guides for {county}" links on county pages. Delete any `dirs_guides_preview` option first. (owner)

## Right after launch
- [ ] Clear any test analytics / stats data.
- [ ] Set a recurring check of official pages for closures and price changes (twice a month works well).
- [ ] Social accounts are set up by the owner; the bot drafts posts for approval only. (owner)
- [ ] Run the pre-launch checks in docs/google-quality-rules.md (facts sourced and dated, no thin/doorway pages, schema matches page, sponsored links labelled).
