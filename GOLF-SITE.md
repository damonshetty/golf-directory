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
- Search tests: `python3 scripts/qa/search-test.py scripts/qa/search-tests-golf.csv --base http://localhost:8081`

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
