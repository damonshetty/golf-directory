<?php
/**
 * Shared static error page for the wp-content drop-ins (db-error.php, php-error.php, maintenance.php). 0.3.28, 18 Oct 2026.
 * Plain PHP only: no database, no WordPress functions, so it still works when the database or a plugin is broken.
 * Look: the cartoon brand (bold golf-ball crest, sky-to-fairway wash, Baloo 2 + Nunito, green pill buttons) like the 404.
 * Change the name in ONE place: define( 'DIRS_SITE_NAME', '...' ) in wp-config.php (placeholder below until it is chosen).
 * Asset URLs are static theme files (served by the web server without PHP); DIRS_STATIC_ASSETS overrides the base.
 * Source of truth: repo wp-content-dropins/ (copied in by scripts/setup/install-local-site.sh, also on --theme-only).
 */
// Bold golf-ball crest (owner's pick, 9 Oct 2026), 84 px webp inlined so the page needs no image request.
if ( ! defined( 'DIRS_ERR_CREST' ) ) {
	define( 'DIRS_ERR_CREST', 'UklGRrIOAABXRUJQVlA4WAoAAAAQAAAAUwAARgAAQUxQSHEEAAABoHZtmyFJXtDzxhuNtW3btm3btm3btm17bM/atr3bJ954nw+l7I6KiAlA5YK9p4FAAmKMURvGGDUEQYkBQMDru4TOAKyxGioUVZU+1okgGjs+HQ6ge6HPLt75hAuuu/nhJ554/I7rLz15ny1XmmMy1I0qfSZg/+0BYIqfePrFr7zzLyv855P+tx2xziwAEGLoE9KpS6Vjp1ztxFfdWZvdUrKGKVlm/V+HXrXtHABEpbckApjpY37OWjPLztbds5llkvz11aMWAaChkai0FBSIG93zg2W6GXvbc8ok/+930CxA0DoBQGhOIjDbsRNYm9lH3YzkjzevCEgAIiZbe1pIU8A8l/1MZnP2aTcj7bkNgKBYaSI/WkJCI5E5Lv2NtMwC3Ui+tAZwyH/s4VPQRgFPk+Ys1TL/X+wmMvdwOEIzL6XEks1+Yc7G3zYXbaR4hFYUyWzk6wtD0DjiLqbCPPG/kwUBTd1UWnaOXB4S0NxFtKKcvLgLiuYjTi3L/e2NAEWLikPKMt6NKGht59IGaEAFa9JLSrwPsbWAxXvoBRkvr0Iwyy+FHQetouND5qJ2rgKCV2kFOVerRHELUznOv+dDqCDiGFo5mZ92QypQbEwvqR8EFQbM8w+9mMQbEKsAOt9lLsa4f0WKh2nFuK+AUEmUfZlKcX4zNaSSgEtopRhfRkCVijWZWWri6YgVPchUjHNNaBWCrk+YS8n8agpINXP8Ri/FeB8UVQYs+n85mTtWJJjnj2KcP88EqWja74tJvAexKpnIXIj753sAoQpEuZ6pkNr7podWEATn04px4/vLILYU0HVDziw48bctoS0EzDSIzqKNtgNiUwFzv8PEwrOnraFNBEz3FhOLz/7XEgj1RDsne5GJbdD45jQdKoAqAHyWczvI/t0kAFSBrmUOvfcXejtw/vHIMStOBux/5/tssx/fd/DJZDbztmGWydOxyZ80ttHMnu3QgTV/oLWPzL82RUTEMt8wtQvjb+sgAohY6GPm9uD8bkVE1CrmGe3eDtw/XAYR9Tuwked2YDwAHWgYYj+2hcw3Jw1ST7ElM9ui8UBovRBH0dpD9o8mkzqK7ZnZJo0HQgGI6Ghvwd1SslrvBatNydyby/5Olwig2JiZdT2bpZTZrFWVnU1mS2bZ69C4AxQIeJFGt2Rs6F/2u/PcY/fZbYeLemhehRt504677XXU2be9/mViQ0vmNA4UQcASPSk5a/94p98dZ+yz2UpToOHy/Ujzlox8exM0nGLp9fc49eZX3/6TtW4prQBVXEaS3/W/ct9VZ+1GfdGotcCBX5LWXM7897zJobUxCup3zbrKXpe99jVJXg/FdD/++MxJa86IukE1ahA0DILpL/+fbo2ykU8vBSgaStCoGlB32pWOevzrn2cCZt58WgAQjUEErSuwxENktpps5LitgChoWSREDQAwxQazojZEFVQuCqz+Isnsmfzo4A6EgMolxIBaUUEvhwCs/0Im+eFRkwOKXhYV9E0NwEaDvjp2GkAFfREAVlA4IBoKAACQJwCdASpUAEcAPpE4lUgloyIhMj0s6LASCWwAv2yrj0Si7O/gt+RNtC+24HmA/Yf1qPR//wPSM/s3WyegB5bXsufuz6Xl4D/ZvBfxOespL9LX/A8tv9H4I/EDUC9b/6rwj9p9Yb0AvZv6v/weMv7AewBwKfnvsAfzD++f872Yf6H/4f5zzs/mn+Q/8P+m+Af+bf17/jf4D2rvY3+0vst/s84hYdryl2pEYOFfOK4B/Usk3gyHkSZvvT37d/mu6havgw/HUa8lhLamt65iCrN2NOf271ByBGZINDjl0z6w1GYWTmpRaWFAX57O8ZMFzmLQVL5djR+5XEfAMNaVv8+b+X6zaRC28BAe/5GMg/9NGLBvRDk5Fa8NAzY125N/1yTvVng1+q2p5p85rHbJ+Wiw+ViDgjIpRABo8G8gcBj42qDPDXIIAP7/fIDBvU+Dk0iFnRJ98Qxhc6K6qD+95gDn7Tz+6MC/Exsam/Xdtor0Cp1amnSbbrmHnKmb57UZzAlDLRQeJrz9Gd0pZuXnOPw566fj/kl6wG6z2zIZihQ7+kRuL3v7yWM4Po5Zqjru8CcFlZMQhMAYjHZzyvRFw2i+6rb4FNC1NKITdn7AcLWH5wfYBswYgAHNPBsZaEp/nQI469J36r4WiipEu1kaW94AMBSuojrOKe8Qii0Mzld4E+V8dtMkMxjgTzN6WEJX6Wj7KToUyH/KlyPa47RbaIflTHxDyrkqcQRsR2XMTCWx8ay0H5IoKoXLrLcRNVaS5aJhN3m21/djciLar6ztWHsDeely0dpN/Vrg5uRVkNt5cmHMC6kmwtQ9caI3ZqKNaRdrw0IbKrxQGEW3S1ye78E68KLCrkajwD4gMcdWvvFrKqye0YNjzKKnYdvhFrDLcGvSjYX4839WW34rL/hQDtCbtFoCibVWEJK1g1C5lRzDK9B0p/+faAnEP/bcoGeH3zcam0EewvM0x5J86L0R9ZitRdeYrcBwYfHCu1pvwuUVpl+AxfSoGUPYjFlAAG1wsfOpbKoutHR9c6BPWUCNoTsxrlm1t9nTmsg2YqHQq6LAvEOASrxq1swfoGYciYxhqb+Gdq+owFFtrDD71u9nKsw0NeqPmJlLBH9/4xVZc6AF3hscz+hw5aACpCFPW5/vK1gjFGe+BOLqd/04zjswzBIF4Z1bsxV1CygEzD+q1lUCHQF3A69P/tQfGwPtzR0i5malAXCUh0SMn9oWQlT+Y8Ij7n9W2DpAKXGGjU4ROyucliRIl6jP/ykFYlx0P5nTz8qL5mmp6/9EqHZKVopzaO6IdRl4L4E2ykwFz7r9BUTGggq3Nna/jI4y3nGz3dgplqHiyZguDzrai3XykjzZRNwMN7LIN/MX+11aTPtPfFdjKmtB9+WWGLRP8CUPG1Aq25W/j80E7YmZnQ5T7zP/33PWHRZSvkazLW1t1Q8sHr3cUFm/wE/OjwDtSmmEBvpXZy7zYSJZrJu8TITILsyu+c3+EuczsmoyQGGH4Djb/2qcfnX9n1usxpjB6XPdP+Z9GjjcXwhE27fAayQp2qTHDVFlfVie1rGZ25o1R3BiAYzQB/u4oJ14oEGvFOU5Eu6KfKxbXtDpMsWoe8aev/wkWqC9aoVI/I3cRFBeZ0Re/rEdLnyVun7lZ9UnD+GJXjI0dEisya6lAjErz4UL8IamScC3Ovl5RgPwfD2GcK4u4/LHxDYxiu2/tr7SaE4jQd573txyIg3K7+HV0FZ+2LdG1dqwcmwsCNGgvdGEq+vUuaB1PXAboJ68nRbayuraHpjynkhwj8HGWwbHVP87yvtM5Tkk1jg4lrYCMhjahvS9wDpLcDoCd/zc1Jm/JmRu1tu3MkbkioN7mUtKqnnQJmuvGkC0xOlWJTX1OcO1/q9A/CjsYPIpHo6eKpmTO+WVjXgIF1Ay127zBK56QG81QZS7A0lQcgHfiIU1Xjgi9zRFA38a1eUjh20M4onFktC9WulpUlitgSEXVLW+I5iXZJPNYX3wCnZIsk8NPnXNMhPiPNaMTjPMKOGgrGO1BVHfWVHiGU71kq0acVSnxU6n31DJhcBOSannRhyywaZHpSM5hP6Gba0v6Hd/VO/Evtje4qBgLLq3oobXnAHhxW8dhDZepBZi0BKhqtlPm+Qlt+cgmKxPJkdvJCMvvpQ23Aw5FlwuvDBUKn2GZ+rZjgICbpvkl9nOL2AhEDSLdxgkv1zY/5J5MD6l8ziG9C+q/lDtv3L4nwPpLYlEA28IAsK+qR85HR3+dn78GbLmcy6D/ORZ+XEUJ/sNyJOTPQf+jIBTGXLKQXT8l88mmdO+x6yYWGJTkyNc8n8nuBsxzdV0ez7he0vsWNTmTDTA3l5jk/pWCRviyhpl5EEJkUHvBQnzicXV58J9FnV2Vnx59X+PiHI/qaSjFo/e8+GDuGOVxkqtkTqQM1wD2qGI8eUz31kWjvj2ywYMDVYBp+Tqz7x3ueDyNX+o5ZBJyEDuie0jwCRg2c3i1k7qVcrrkGp2BKZGZSDuY3kgnZ8KrBJXN/FTWwGlHzOke9DikFgkZMfkmQb3CvPPWS5KAbAuFFYSWEhNL6xH9HNXEGXCokStm03pPxkEAYYn20GPJrCdHlyFYnlACBazd+WrfEOhykhweIT9gOA/4mskIwbaPFkBivYSruC7jfLJPNcA3xq8V3/pEbPc7i6jS/uHJQVHLLtZ6SCwOSIyPLTxHgCvHgHQKT+SBzEsdbGggHmGr87cdmy//h644xFLXBNDp6IgxodEEgLRHOApV5oMg2FtsvKwEbCJxOIrTkUDLgIrHKzriB0iXDvvbqr9OhqAn436R9vf9hEwvcqNEX9KRdNgkuKeN+TdJKDbBdzTjJTN0cSM4LVbf+VTgas3AmQcV7uXm1tj2ZiqpLcJCwBQVf6/BsLSd1TSNUm/3DBoAONYd7hGOSoEQTNWsly28iHwlGYqIPu11o6Rv+6Uj+3keB/7rvnWIoZcR05KnZ1X6oZrp2h+hUdzU2RkOtcY//6vl+fOHfdDkRf0ExDPA3rsubqkVnqrHoiAqqz0pspvwYJGJSpsg18qbc0tH+96GAPuHNfCTMQT3Tdam/5RP92BAGY2Rw21h0Tfj2zMRs0tgWOiDZbIMeyhhHE+SEATrhhuv2vVLrbrUK/PBiTMR18EuerESPzFwe+uFU0ffl6CzGBfQMIv0QsdCehrFcYaMDsU/W2dtk3vnh2Zq5opgSxQ4v9MUqWwaEmqO1j/mbXsIWgei+/ty3PbWufoedU19bK7JRSFQ3220LgfLkHdxymPsb6/a4u2+kn5q0e+jQjpuUIoWOYsGYeuc/c9+lNnW6dtQlkRjEA0xAZLpAcNDInJU6fmHWBfV4d3tjvPAFr0obf6k0EhchJpTg+l4P4VeHSod/XjDREhN4gzUIYrFpyGbKFSDzClJRK+R3N/KOsndXngAiOAIvoAAAA=' );
}
if ( ! function_exists( 'dirs_static_page' ) ) {
	function dirs_static_page( $code, $title, $lead, $retry_after = 0 ) {
		while ( ob_get_level() > 0 ) {
			@ob_end_clean(); // drop any half-printed page (fatal errors), so only this page is sent
		}
		if ( ! headers_sent() ) {
			header_remove( 'X-Powered-By' );
			$txt = array( 500 => 'Internal Server Error', 503 => 'Service Unavailable' );
			header( ( $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1' ) . ' ' . (int) $code . ' ' . ( $txt[ $code ] ?? '' ), true, (int) $code );
			header( 'Content-Type: text/html; charset=utf-8' );
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
			header( 'X-Robots-Tag: noindex, nofollow' );
			if ( $retry_after > 0 ) {
				header( 'Retry-After: ' . (int) $retry_after );
			}
		}
		$name = defined( 'DIRS_SITE_NAME' ) ? (string) DIRS_SITE_NAME : 'Golf Gazetteer'; // placeholder: name not chosen yet
		$a    = defined( 'DIRS_STATIC_ASSETS' ) ? (string) DIRS_STATIC_ASSETS : '/wp-content/themes/dir-starter-child/assets/';
		$e    = function ( $s ) {
			return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
		};
		$uri  = (string) ( $_SERVER['REQUEST_URI'] ?? '/' );
		$here = ( '' !== $uri && '/' === $uri[0] && false === strpos( $uri, '//' ) && false === strpos( $uri, '\\' ) ) ? $uri : '/'; // same-site path only
		?><!doctype html>
<html lang="en-GB"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#9ed8fa">
<title><?php echo $e( $title . ' – ' . $name ); ?></title>
<style>
@font-face{font-family:"Baloo 2";src:url(<?php echo $e( $a ); ?>fonts/baloo2-800.woff2) format("woff2");font-weight:800;font-display:swap}
@font-face{font-family:"Nunito";src:url(<?php echo $e( $a ); ?>fonts/nunito-400-900.woff2) format("woff2");font-weight:400 900;font-display:swap}
*{box-sizing:border-box}html,body{margin:0;min-height:100%}
body{font:17px/1.55 "Nunito",Arial,sans-serif;color:#1d3a2f;background:linear-gradient(180deg,#9ed8fa 0,#cdecfd 45%,#eaf7f0 100%);min-height:100vh;display:flex;flex-direction:column}
.hd{display:flex;align-items:center;gap:10px;padding:14px 20px;font:800 24px/1 "Baloo 2","Nunito",sans-serif;color:#1d3a2f;text-decoration:none}
.hd img{width:52px;height:44px}
main{flex:1;display:flex;align-items:center;justify-content:center;padding:60px 16px 0}
.card{position:relative;z-index:1;max-width:560px;width:100%;background:#fff;border:3px solid #1d3a2f;border-radius:24px;box-shadow:0 6px 0 #1d3a2f;padding:28px 26px 26px;text-align:center}
.ball{display:block;margin:-62px auto 8px;width:76px;height:76px}
h1{font:800 34px/1.1 "Baloo 2","Nunito",sans-serif;margin:0 0 10px}
p{margin:0 0 18px;color:#3d5449}
.btns{display:flex;flex-wrap:wrap;gap:10px;justify-content:center}
.btn{display:inline-block;padding:11px 22px;border-radius:999px;border:2px solid #1d3a2f;font-weight:800;text-decoration:none;color:#1d3a2f;background:#fff;box-shadow:0 3px 0 #1d3a2f}
.btn.g{background:#2f8a5f;color:#fff}.btn:hover{transform:translateY(-1px)}.btn:focus-visible{outline:3px solid #ffb86b;outline-offset:3px}
.hills{display:block;width:100%;height:130px;margin-top:24px}
.cl{position:absolute;fill:#fff;opacity:.9}.c1{top:70px;left:6%;width:130px}.c2{top:150px;right:7%;width:96px}
body{position:relative;overflow-x:hidden}
footer{background:#1d4d38;color:#e6f3ea;font-size:14px;padding:14px 20px;text-align:center}
@media(max-width:480px){h1{font-size:28px}.card{padding:24px 18px 20px}.hd{font-size:21px}}
</style></head><body>
<a class="hd" href="/"><img src="data:image/webp;base64,<?php echo DIRS_ERR_CREST; ?>" width="52" height="44" alt=""><?php echo $e( $name ); ?></a>
<svg class="cl c1" viewBox="0 0 130 50" aria-hidden="true"><path d="M20 46a18 18 0 0 1 4-35 24 24 0 0 1 44-4 20 20 0 0 1 36 10 15 15 0 0 1 6 29z"/></svg><svg class="cl c2" viewBox="0 0 130 50" aria-hidden="true"><path d="M20 46a18 18 0 0 1 4-35 24 24 0 0 1 44-4 20 20 0 0 1 36 10 15 15 0 0 1 6 29z"/></svg>
<main><div class="card">
<svg class="ball" viewBox="0 0 76 76" aria-hidden="true"><circle cx="38" cy="38" r="34" fill="#fff" stroke="#1d3a2f" stroke-width="4"/><g fill="#d9dfe0"><circle cx="26" cy="26" r="4"/><circle cx="40" cy="20" r="4"/><circle cx="52" cy="30" r="4"/><circle cx="30" cy="40" r="4"/><circle cx="46" cy="44" r="4"/><circle cx="36" cy="56" r="4"/><circle cx="56" cy="50" r="3"/><circle cx="20" cy="50" r="3"/></g></svg>
<h1><?php echo $e( $title ); ?></h1>
<p><?php echo $e( $lead ); ?></p>
<div class="btns"><a class="btn g" href="<?php echo $e( $here ); ?>">Try again</a> <a class="btn" href="/">Home</a></div>
</div></main>
<svg class="hills" viewBox="0 0 1440 120" preserveAspectRatio="xMidYMax slice" aria-hidden="true"><path d="M0 70Q240 10 520 60T1040 50T1440 40V120H0z" fill="#8fd6a2" stroke="#1d3a2f" stroke-width="3"/><path d="M0 96Q360 56 760 92T1440 80V120H0z" fill="#5fbf7e" stroke="#1d3a2f" stroke-width="3"/><g stroke="#1d3a2f" stroke-width="2.5"><path d="M150 62v18"/><circle cx="150" cy="52" r="16" fill="#3bb15f"/><path d="M196 58v18"/><circle cx="196" cy="50" r="12" fill="#2f9e55"/><path d="M1320 52v16"/><circle cx="1320" cy="42" r="14" fill="#3bb15f"/></g><path d="M1180 58V18" stroke="#1d3a2f" stroke-width="4"/><path d="M1182 18l26 9-26 9z" fill="#ff8f7a" stroke="#1d3a2f" stroke-width="2.5"/></svg>
<footer><?php echo $e( $name ); ?>: golf courses, ranges and pitch and putt across the UK.</footer>
</body></html>
<?php
	}
}
