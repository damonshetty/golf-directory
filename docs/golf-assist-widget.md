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

Use a one-time runner (same pattern as the theme runner): upload only `mu-plugins/ukgm-golf-assist.php` and the `ukgm-golf-assist/` assets (no local helpers), add the three constants to **live** `wp-config.php` only (never git), start with `GOLF_ASSIST_ENABLED` false, back up `wp-config.php` first, create `/ask/` with `[ukgm_golf_assist]` and noindex (launch policy: `blog_public=0`), then enable and smoke-test. No nav link and no DNS change. The widget calls the WordPress origin, which calls the existing private Azure URL.

The `/ask/` page is also marked noindex in the mu-plugin (`_ukgm_noindex` plus a `wp_robots` filter) so it stays out of the index if the rest of the site is later opened.

The live page is **https://ukgolfmap.co.uk/ask/** (no header/nav link yet). It is noindex while launch indexing stays off.
