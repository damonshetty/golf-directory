# Ask Golf Assist (WordPress widget)

A shortcode / block that asks the private Golf Assist API through a **server-side** WordPress REST proxy (`POST /wp-json/ukgm/v1/ask`). The access token never reaches the browser, page source, or git.

The feature is **off unless you turn it on** in `wp-config.php`.

## Switch it on (local / test only)

In the **local** `wp-config.php` (already mode 600, not in git), add:

```php
define( 'GOLF_ASSIST_ENABLED', true );
define( 'GOLF_ASSIST_URL', 'https://ca-golf-assist.wonderfultree-debc972e.uksouth.azurecontainerapps.io' );
define( 'GOLF_ASSIST_TOKEN', '…' ); // from the token file, never committed
```

`GOLF_ASSIST_ENABLED` defaults to off if the constant is missing. Environment variables of the same names are also honoured.

Copy the mu-plugin into the site:

```bash
/workspace/golf/stack/deploy-mu-plugins.sh
```

Place the widget with the shortcode `[ukgm_golf_assist]` or the “Ask Golf Assist” block. A local test page can be created with WP-CLI (do not add this to the live database).


## Site-wide chat popup

A floating “Ask Golf Assist” button can open a short chat panel on other pages (not on `/ask/` or wp-admin). It uses the same server-side proxy. History stays in `sessionStorage` only.

In `wp-config.php` (never git), after the feature is enabled:

```php
define( 'GOLF_ASSIST_POPUP', true );  // default is false; leave false to keep only the /ask/ page
```

The popup loads its CSS when the switch is on, and lazy-loads its JavaScript on first click or when the browser is idle, so listing pages do not pay for the script on first paint. The `/ask/` shortcode page is unchanged.

## Links in answers (0.3.4, 30 Nov 2026)

Answer text from Golf Assist can contain links (listing pages, the club's site, booking pages). All three front ends
(`/ask/` widget, popup, "Ask about this course") turn them into labelled links (course name, "Club website",
"Booking", "Green fees", or the site's host name) with DOM calls only (`textContent`, never `innerHTML`). Only
`http`/`https` links are made; outside links open in a new tab with `rel="noopener nofollow"`. No bare URL is
shown in the answer text. The source list under the answer is unchanged. Playwright check:
`python3 scripts/qa/golf-assist-links-check.py` (needs :8083, the local API on 127.0.0.1:5077 and, for the Formby popup step, a local demo API on 127.0.0.1:5078).


## Stale nonce / "Cookie check failed" (0.3.5)

WordPress core returns `rest_cookie_invalid_nonce` with the message **Cookie check failed** when the popup
sends a stale or mismatched `X-WP-Nonce`. That is not the analytics cookie banner. Accept or Reject in
Cookie settings does not change the chat check (consent is stored in `localStorage` as `dirs-consent` and
is never sent to `/wp-json/ukgm/v1/ask`).

The usual cause is a tab left open (or a restored tab) after the WordPress nonce lifetime of 12–24 hours.
Until this version is deployed, a hard refresh of the page gets a fresh token and the chat works again.

From 0.3.5 the widgets call `GET /wp-json/ukgm/v1/ask-boot` once after that error, swap in a fresh nonce,
and retry. If the retry still fails, they show "Please refresh the page and try again." instead of
"Cookie check failed".

## Tests

```bash
/workspace/golf/stack/wp eval-file /workspace/golf/repo/scripts/qa/golf-assist-widget-test.php
```

## Keep-awake ping (box crontab)

Azure Container Apps on the consumption plan **scale to zero after about 5 minutes of no traffic** (KEDA `cooldownPeriod` default 300 seconds). A cold start can take 15–40 seconds.

The box user crontab pings `/healthz` (no token) every 4 minutes from 07:00 to 22:59 Europe/London, so the app stays warm during the day and can still scale to zero overnight:

```
CRON_TZ=Europe/London
*/4 7-22 * * * /workspace/golf/scripts/keepawake-golf-assist.sh >/dev/null 2>&1
```

The script lives at `/workspace/golf/scripts/keepawake-golf-assist.sh` (copy in this repo: `scripts/ops/keepawake-golf-assist.sh`). It logs the last results to `/workspace/golf/keepawake.log` and trims that file when it grows past 64 KiB.

**If the box is replaced, this cron job and the script must be re-added.** The job is not part of Azure or the WordPress host. After a new box, copy the script back, `crontab -e` the two lines above, and confirm `pgrep cron` plus a line in `keepawake.log`.

## Live deploy (IONOS)

Use a one-time runner (same pattern as the theme runner): upload only `mu-plugins/ukgm-golf-assist.php` and the `ukgm-golf-assist/` assets (no local helpers), add the feature constants to **live** `wp-config.php` only (never git), start with `GOLF_ASSIST_ENABLED` false and `GOLF_ASSIST_POPUP` false, back up `wp-config.php` first, create `/ask/` with `[ukgm_golf_assist]` and noindex (launch policy: `blog_public=0`), then enable and smoke-test. No nav link and no DNS change. The widget calls the WordPress origin, which calls the existing private Azure URL.

The `/ask/` page is also marked noindex in the mu-plugin (`_ukgm_noindex` plus a `wp_robots` filter) so it stays out of the index if the rest of the site is later opened.

The live page is **https://ukgolfmap.co.uk/ask/** (no header/nav link yet). It is noindex while launch indexing stays off.
