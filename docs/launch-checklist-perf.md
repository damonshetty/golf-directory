# Launch checklist: performance / headers (0.3.39)
Needs Damon's OK before any live change.
1. Back up the live /.htaccess.
2. Paste config/htaccess-browser-cache.txt above "# BEGIN WordPress" (1 year css/js/woff2, 30 days images, gzip for SVG/JSON/manifest, brotli if the host has mod_brotli).
3. Brotli depends on the host: shared hosting (IONOS) usually has mod_deflate only; the <IfModule> wrappers make the block safe either way.
4. Check with: curl -sI -H 'Accept-Encoding: br,gzip' <site>/wp-content/themes/dir-starter-child/assets/css/dirs.min.css (expect max-age=31536000).
5. Run bash scripts/qa/lighthouse.sh <outdir> https://<live-host> (budgets: perf >=95, LCP <=2.5 s, TBT <=100 ms, <=20 requests, <=250 KB).

## Before go-live: remove local QA helpers
- [ ] Delete `wp-content/mu-plugins/qa-robots-preview.php` (local robots preview for the "X-Dirs-QA: 1" header; added 27 Oct for the canonical audit). It must never reach the live host.
