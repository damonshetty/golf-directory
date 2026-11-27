# Ask Golf Assist (WordPress widget)

A shortcode / block that asks the private Golf Assist API through a **server-side** WordPress REST proxy (`POST /wp-json/ukgm/v1/ask`). The access token never reaches the browser, page source, or git.

The feature is **off unless you turn it on** in `wp-config.php`. Leave it off on live ukgolfmap.co.uk until Damon says yes to a deploy.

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

## What a live deploy would involve (separate yes required)

1. Copy `mu-plugins/ukgm-golf-assist.php` and the `mu-plugins/ukgm-golf-assist/` assets folder onto the IONOS host (same path under `wp-content/mu-plugins/`). Do not upload `dirs-local-mail-log.php` or other local-only helpers.
2. Add the three constants to **live** `wp-config.php` only (never to git). Keep `GOLF_ASSIST_ENABLED` false until the files are in place and you are ready, then set it true.
3. Create or edit a page (for example `/ask/`) that contains `[ukgm_golf_assist]`, set noindex if that is still the launch policy, and add a header/nav link only if wanted.
4. Smoke-test `/wp-json/ukgm/v1/ask` and the page on a preview or shortly after go-live; confirm the token is not in the page source.
5. Optional later: rebuild and deploy a new Golf Assist image if you want the “unspecified fee” wording fix and default token prices in Azure (see the Golf Assist commit). Until then you can set `GolfAssist__Ai__PriceGbpPer1MInput=0.3007` and `GolfAssist__Ai__PriceGbpPer1MOutput=1.2030` on the Container App without a new image.

No DNS change is required. The widget calls the WordPress origin, which calls the existing private Azure URL.
