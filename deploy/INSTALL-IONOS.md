# UK Golf Map: first install on IONOS Web Hosting Plus (no SSH)

Package: `/workspace/golf/deploy/ukgm-0.3.76-stats1.0.0-launch92-20261125/` (built locally, uploaded nowhere).
Built by `scripts/deploy/slim-db.php` + `scripts/deploy/build-package.sh`. This file is copied into the package.

**Brand block:** name **UK Golf Map**, domain **ukgolfmap.co.uk** (`brand` in `directory-config.php`, already set in 0.3.76).

**What goes live:** only the 92 launch courses (`inc/data/launch-set.csv`). The other 2,198 listings are **not in the
database at all** (deleted from the slim copy, not hidden), so their URLs are plain 404s. Hubs exist only for areas
with a launch course. The site stays **hidden from Google**: `blog_public = 0`, index gate **off**, every page noindex.

## Files

| File | What it is |
|---|---|
| `ukgm-site-files-20261125.zip` | WordPress 7.1.4 core + GeoDirectory, Location Manager (licensed add-on: this package only, never git), BlockStrap blocks, BlockStrap parent theme, `dir-starter-child` 0.3.76 (maps hidden), mu-plugins `ukgm-stats` + `dirs-osm-https` + GD fast-AJAX, error-page drop-ins, `.htaccess` (HTTPS, no-www, cache headers, WordPress rules) |
| `golf_dir-ukgm-launch92-placeholder-20261125.sql.gz` | slim database. Every URL is `https://__GOLF_SITE_HOST__`. Admin user has **no password** (no hash, no sessions); the installer sets one |
| `ukgm-install.php` | one-time installer runner (token, 7-day expiry, sha256 pins, deletes itself) |
| `ukgm-install-config.sample.php` | fill in, rename to `ukgm-install-config.php` |
| `dir-starter-child-0.3.76.zip`, `ukgm-mu-plugins-20261125.zip` | theme and mu-plugins on their own (manual route / later updates) |
| `golf-theme-runner.php` | later theme updates only (not for the first install) |
| `wave1-launch92.csv` | wave-1 list cut to the same 92 courses (reference; the live gate reads `inc/data/launch-set.csv`) |
| `SHA256SUMS.txt`, `BUILD-INFO.txt` | hashes and versions |

The runner token is in `/workspace/golf/deploy/token.txt` (mode 600). **Never** put it in git, chat, screenshots or
reports. Only the browser step that opens the runner URL uses it. It expires 7 days after the build (see
`BUILD-INFO.txt`); after that, rebuild (`build-package.sh` makes a fresh token).

## Recommended route: the one-time installer runner

Why: no SSH means no WP-CLI. phpMyAdmin can import the SQL but **cannot do the serialised-safe host replace**; a
plain find-and-replace in a SQL file breaks PHP-serialised settings (GeoDirectory and theme options). The runner does
the import and the replace safely, checks every hash, and removes itself.

### 0. In the IONOS control panel (Grok Bot / Damon)
1. **Hosting > Databases > Create** a MySQL 8 database. Note host name, database name, user name; set a strong
   password and save it in the password vault (never in chat).
2. **PHP version:** 8.3 for the web space (8.1+ works).
3. **Domain / SSL:** attach `ukgolfmap.co.uk` to the web space folder when ready and turn on the SSL certificate.
   Until the domain is attached you can install on the IONOS test address and replace again later (see "Moving host").
   No DNS changes are part of this package.

### 1. Prepare locally
1. Copy `ukgm-install-config.sample.php` to `ukgm-install-config.php` and fill: `db_host`, `db_name`, `db_user`,
   `db_password`, `host` (`ukgolfmap.co.uk`, no `https://`), `admin_email` (TBC by Damon).
2. Check `sha256sum -c SHA256SUMS.txt` passes.

### 2. Upload by SFTP (binary mode) into the EMPTY web root
`ukgm-site-files-20261125.zip`, `golf_dir-ukgm-launch92-placeholder-20261125.sql.gz`, `ukgm-install.php`,
`ukgm-install-config.php`, `SHA256SUMS.txt`. Do **not** upload `token.txt`.

### 3. Run the steps in a browser (`https://HOST/ukgm-install.php?t=TOKEN&step=...`)
Each prints `OK` or `FAIL` plus details. Stop at any FAIL.

| Step | Does | Expect |
|---|---|---|
| `check` | PHP + extensions, HTTPS, sha256 of zip and SQL, config, DB login, table count | `OK`, 0 `wp_` tables |
| `extract` | unzips the site files into the web root, deletes the zip | `OK`, ~4,000 entries |
| `config` | writes `wp-config.php` (DB login, **fresh salts**, production, `FORCE_SSL_ADMIN`, `DISALLOW_FILE_EDIT`), mode 600, then **deletes `ukgm-install-config.php`** | `OK` |
| `import` | imports the slim SQL (refuses if `wp_` tables exist), deletes the SQL file | `OK`, `published courses 92` |
| `replace` | replaces `__GOLF_SITE_HOST__` with `host` in every table, serialised-safe | `OK`, `left (__GOLF_SITE_HOST__) 0`, `home = https://ukgolfmap.co.uk` |
| `admin` | sets the admin e-mail and a random 24-char password, **shown once** | save it straight into the vault; never paste it in chat |
| `finish` | `blog_public=0`, clears transients/caches, flushes rewrites, then **deletes the runner** and every remaining upload | `OK`, `blog_public 0`, `index gate off`, `maps.mode hidden`, `published courses 92`, `... deleted` lines |

`&step=cleanup` aborts at any point and deletes the runner, config and uploads.

How it removes itself: `finish` and `cleanup` `unlink()` `ukgm-install.php`, `ukgm-install-config.php`, the zip, the
SQL, `SHA256SUMS.txt` and its own state file. If a line says `STILL PRESENT`, delete that file by SFTP. Then confirm
`https://HOST/ukgm-install.php` returns 404. Even if a copy were left, it refuses after 7 days or without the token.

### 4. After the runner
1. Log in at `https://HOST/sign-in/` (`/wp-login.php` redirects there) with the admin login and vault password. Settings > Reading: "Discourage
   search engines" stays **ticked**. Settings > Permalinks: just press Save once.
2. GeoDirectory / Location Manager licence: activate on the live domain only (AyeCode screen, owner logged in). Key
   goes in wp-config as `GOLF_GD_LICENCE_KEY` if needed; never in git or chat.
3. Check: home, a launch course (`/golf/ghyll-golf-club/`), a county hub (`/golf/england/lancashire/`), a removed course
   URL gives 404 (e.g. `/golf/cleveland-golf-club/`), `/robots.txt`, page source
   shows `noindex`. Desktop and phone (about 390px). Damon reviews before anything else.
4. Back up the live DB from phpMyAdmin (Export, gzip) and keep it off the box per the usual backup rule.

## Fallback route: SFTP + phpMyAdmin (only if the runner cannot run, e.g. no ZipArchive)
1. Unzip `ukgm-site-files-20261125.zip` locally and upload the folder contents (including `.htaccess`) by SFTP.
2. phpMyAdmin > the new database > Import the `.sql.gz` (MySQL 8 compatible, utf8mb4_unicode_520_ci).
3. Upload `ukgm-install.php`, `SHA256SUMS.txt` and the filled `ukgm-install-config.php`, then run only
   `step=config` (writes wp-config.php with fresh salts and deletes the config file), `step=replace`, `step=admin`,
   `step=finish`. Never find-and-replace the host in the SQL text by hand.

## Moving host (temporary IONOS address -> ukgolfmap.co.uk)
If you install on a temporary address first, later upload `ukgm-install.php` again (rebuild the package if the token
has expired) and run `step=replace&from=OLD-TEMP-HOST&host=ukgolfmap.co.uk`, then `step=finish`. It uses the same
serialised-safe replace and reports `left 0` when done. Simplest is still to wait for the domain and install once.

## Keep noindex on
Do **not** untick "Discourage search engines", do not set `seo.index_gate.enabled` true and do not submit a sitemap
until Damon says. Wave-1 switch-on is in `docs/go-live.md` / `/workspace/golf/launch/checklist.md`.

## HTTPS
Turn on the IONOS SSL certificate before step `check` (it reports `https NO` otherwise). The `.htaccess` sends http
to https and `www.` to the bare domain; `FORCE_SSL_ADMIN` keeps wp-admin on https. All stored URLs are `https://`.

## Still TBC for Damon (do not invent; the package does not fill them)
- Partners' full legal names or trading name for About / Contact / Privacy / Terms.
- Geographic postal address (PO box / virtual office is fine).
- ICO registration number, or a decision that it is not needed (as for Carp on 16 Oct 2026).
- Named data controller beyond "UK Golf Map" + hello@ukgolfmap.co.uk.
- `hello@ukgolfmap.co.uk` forwarding (not set up) and the admin e-mail for the installer.
- `DIRS_REPORT_EMAIL` for report-a-change mail (else admin e-mail), and whether outbound mail (SMTP/Brevo) is wanted.
- Hosting provider, server location and log retention wording in Privacy (IONOS once confirmed).
- Retention period for reports, suggestions and e-mails; reply window (draft says 5 working days).
- Who has admin access; two-step sign-in on or off.
- Maps: Stadia Maps domain allowlist for ukgolfmap.co.uk (Damon in Stadia's dashboard), then `maps.stadia_domain_auth`
  true and `maps.mode` `stadia` in a later theme release. Until then maps are **hidden** (address + directions link shown).
  Privacy/Terms must name the live tile host before they are published.
- Legal pages are still drafts (About, Contact, Privacy, Terms, How we check): publish only after the above, remove the
  draft-note box, add `how-we-check` to `legal.pages`.
- Registration form "I am 18 or over" tick (gap noted in the legal review).
- GeoDirectory / Location Manager licence activation on the live domain.

## Local smoke test of this package (25 Nov 2026)
Run end to end with the real runner on a throwaway local web root (php -S on 127.0.0.1:8095, HTTPS flag on, empty DB
`golf_dir_smoke`, host `ukgm-smoke.test`): wrong token -> `ERROR forbidden`; check / extract (5,003 entries) / config /
import (264 statements, 92 courses) / replace (117 cells, 0 placeholder left) / admin / finish all `OK`; a second import
refused; runner URL 404 after finish, only WordPress files left. Home, course, county and town hubs 200 and `noindex`;
removed courses, Derbyshire / Kent / Northern Ireland hubs 404; maps hidden; sitemap (preview flag only for the test)
153 URLs, all 200: 92 courses, 1 country, 4 county and 18 town hubs, 3 categories, 35 pages. Temp site and DB deleted.
