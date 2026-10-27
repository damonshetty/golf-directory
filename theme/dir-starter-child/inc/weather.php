<?php
/**
 * Listing weather box. Open-Meteo forecast, cached server-side 3 hours per 0.1° cell (no cookies, no client API key).
 * Attribution: Open-Meteo.com (CC BY 4.0). The free Open-Meteo API is for NON-COMMERCIAL use: a site that carries ads,
 * paid listings or affiliate links needs an Open-Meteo API subscription (or switch the box off: config weather.enabled).
 * Optional barometric pressure line with a 3-hour Rising / Falling / Steady trend (±1 hPa): config weather.show_pressure.
 */
defined( 'ABSPATH' ) || exit;

/** WMO weathercode → short plain label. */
function dirs_weather_label( $code ) {
	$code = (int) $code;
	$map  = array(
		0 => 'Clear', 1 => 'Mainly clear', 2 => 'Partly cloudy', 3 => 'Overcast',
		45 => 'Fog', 48 => 'Fog',
		51 => 'Light drizzle', 53 => 'Drizzle', 55 => 'Heavy drizzle',
		61 => 'Light rain', 63 => 'Rain', 65 => 'Heavy rain',
		71 => 'Light snow', 73 => 'Snow', 75 => 'Heavy snow',
		80 => 'Rain showers', 81 => 'Rain showers', 82 => 'Heavy showers',
		95 => 'Thunderstorm', 96 => 'Thunderstorm', 99 => 'Thunderstorm',
	);
	return $map[ $code ] ?? 'Mixed';
}

/**
 * 3-day daily forecast for lat/lon. Cached 3 hours per 0.05° cell.
 * @return array{days:array,fetched:string}|null
 */
function dirs_weather_forecast( $lat, $lon ) {
	$lat = (float) $lat;
	$lon = (float) $lon;
	if ( ! $lat && ! $lon ) {
		return null;
	}
	$cell = round( $lat, 1 ) . '_' . round( $lon, 1 ); // ~11 km cells
	$key  = 'dirs_wx_' . md5( $cell );
	$hit  = get_transient( $key );
	if ( is_array( $hit ) && ! empty( $hit['days'] ) && array_key_exists( 'pressure', $hit ) ) {
		return $hit;
	}
	$url = add_query_arg(
		array(
			'latitude'                   => round( $lat, 3 ),
			'longitude'                  => round( $lon, 3 ),
			'daily'                      => 'weathercode,temperature_2m_max,temperature_2m_min,precipitation_probability_max,windspeed_10m_max',
			'hourly'                     => 'pressure_msl',
			'past_hours'                 => 4,
			'forecast_hours'             => 1,
			'current'                    => 'pressure_msl',
			'forecast_days'              => 3,
			'timezone'                   => wp_timezone_string() ?: 'Europe/London',
		),
		'https://api.open-meteo.com/v1/forecast'
	);
	$res = wp_remote_get( $url, array( 'timeout' => 4, 'user-agent' => dirs_user_agent() ) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return is_array( $hit ) ? $hit : null; // keep stale if any
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( empty( $j['daily']['time'] ) || ! is_array( $j['daily']['time'] ) ) {
		return null;
	}
	$d    = $j['daily'];
	$days = array();
	foreach ( $d['time'] as $i => $day ) {
		$days[] = array(
			'date'  => $day,
			'code'  => (int) ( $d['weathercode'][ $i ] ?? 0 ),
			'label' => dirs_weather_label( $d['weathercode'][ $i ] ?? 0 ),
			'tmax'  => isset( $d['temperature_2m_max'][ $i ] ) ? round( (float) $d['temperature_2m_max'][ $i ] ) : null,
			'tmin'  => isset( $d['temperature_2m_min'][ $i ] ) ? round( (float) $d['temperature_2m_min'][ $i ] ) : null,
			'rain'  => isset( $d['precipitation_probability_max'][ $i ] ) ? (int) $d['precipitation_probability_max'][ $i ] : null,
			'wind'  => isset( $d['windspeed_10m_max'][ $i ] ) ? round( (float) $d['windspeed_10m_max'][ $i ] ) : null,
		);
	}
	$out = array( 'days' => $days, 'pressure' => dirs_weather_pressure( $j ), 'fetched' => gmdate( 'c' ) );
	set_transient( $key, $out, 3 * HOUR_IN_SECONDS );
	return $out;
}

/**
 * Current MSL pressure + 3-hour trend from Open-Meteo response. Null if missing.
 * @return array{hpa:int,change:float|null,trend:string|null}|null
 */
function dirs_weather_pressure( $j ) {
	$now = isset( $j['current']['pressure_msl'] ) && is_numeric( $j['current']['pressure_msl'] ) ? (float) $j['current']['pressure_msl'] : null;
	$vals = array();
	$times = $j['hourly']['time'] ?? array();
	foreach ( (array) ( $j['hourly']['pressure_msl'] ?? array() ) as $i => $v ) {
		if ( is_numeric( $v ) && isset( $times[ $i ] ) ) {
			$vals[ $times[ $i ] ] = (float) $v;
		}
	}
	if ( null === $now && $vals ) {
		$now = end( $vals );
	}
	if ( null === $now ) {
		return null;
	}
	$change = null;
	$trend  = null;
	$ct = $j['current']['time'] ?? '';
	if ( $vals && $ct ) {
		// Hourly value nearest to 3 hours before the current reading.
		$target = strtotime( $ct ) - 3 * HOUR_IN_SECONDS;
		$best = null; $bd = PHP_INT_MAX;
		foreach ( $vals as $t => $v ) {
			$d = abs( strtotime( $t ) - $target );
			if ( $d < $bd ) { $bd = $d; $best = $v; }
		}
		if ( null !== $best && $bd <= 45 * MINUTE_IN_SECONDS ) {
			$change = round( $now - $best, 1 );
			$trend  = $change >= 1 ? 'Rising' : ( $change <= -1 ? 'Falling' : 'Steady' );
		}
	}
	return array( 'hpa' => (int) round( $now ), 'change' => $change, 'trend' => $trend );
}

/** HTML weather box for a venue row, or '' if no coords / fetch failed. */
function dirs_weather_box( $r ) {
	if ( ! is_numeric( $r['latitude'] ?? '' ) || ! is_numeric( $r['longitude'] ?? '' ) ) {
		return '';
	}
	if ( ! dirs_cfg( 'weather.enabled', false ) ) { // 0.3.3: off by default (no outside call); optional Met Office link
		return dirs_weather_link_box( $r );
	}
	$lat = (float) $r['latitude'];
	$lon = (float) $r['longitude'];
	// Guard empty / null-island pins (no useful forecast).
	if ( abs( $lat ) < 0.01 && abs( $lon ) < 0.01 ) {
		return '';
	}
	$mo = 'metoffice' === dirs_cfg( 'weather.provider', 'openmeteo' );
	$fx = $mo ? dirs_weather_metoffice( $lat, $lon ) : dirs_weather_forecast( $lat, $lon );
	if ( ! $fx || empty( $fx['days'] ) ) {
		return '';
	}
	$lis = '';
	foreach ( $fx['days'] as $i => $d ) {
		$ts  = strtotime( $d['date'] . ' 12:00:00' );
		$lab = 0 === $i ? 'Today' : ( 1 === $i ? 'Tomorrow' : gmdate( 'D j M', $ts ) );
		$tmp = ( null !== $d['tmin'] && null !== $d['tmax'] ) ? esc_html( $d['tmin'] . '–' . $d['tmax'] . '°C' ) : '';
		$rain = null !== $d['rain'] ? esc_html( $d['rain'] . '% rain' ) : '';
		$wind = null !== $d['wind'] && dirs_cfg( 'weather.show_wind', true ) ? esc_html( $d['wind'] . ' km/h wind' ) : '';
		$meta = implode( ' · ', array_filter( array( $tmp, $rain, $wind ) ) );
		$lis .= '<li><span class="ds-wx-day">' . esc_html( $lab ) . '</span><span class="ds-wx-lab">' . esc_html( $d['label'] ) . '</span><span class="ds-wx-meta">' . $meta . '</span></li>';
	}
	return '<section class="ds-box ds-wx" aria-labelledby="ds-wx-h">'
		. '<h2 id="ds-wx-h">' . ( function_exists( 'dirs_icon' ) ? dirs_icon( 'clock' ) : '' ) . esc_html( (string) dirs_cfg( 'weather.heading', 'Weather' ) ) . '</h2>'
		. ( dirs_cfg( 'weather.show_pressure', false ) ? dirs_weather_pressure_html( $fx['pressure'] ?? null ) : '' )
		. '<ul class="ds-wx-days">' . $lis . '</ul>'
		. ( $mo
			? '<p class="ds-meta">Powered by <a href="https://www.metoffice.gov.uk/services/data" rel="noopener" target="_blank">Met Office data<span class="ds-sr"> (opens in a new tab)</span></a>. 3-day forecast, cached on our server. Check conditions before you travel.</p>'
			: '<p class="ds-meta">3-day forecast from <a href="https://open-meteo.com/" rel="noopener" target="_blank">Open-Meteo<span class="ds-sr"> (opens in a new tab)</span></a>, cached on our server. Check conditions before you travel.</p>' )
		. '</section>';
}

/** Geohash of a point (Met Office forecast URLs take one and open the nearest forecast site). */
function dirs_geohash( $lat, $lon, $len = 9 ) {
	$b32 = '0123456789bcdefghjkmnpqrstuvwxyz';
	$la  = array( -90.0, 90.0 );
	$lo  = array( -180.0, 180.0 );
	$out = '';
	$bit = 0;
	$ch  = 0;
	$even = true;
	while ( strlen( $out ) < $len ) {
		if ( $even ) {
			$mid = ( $lo[0] + $lo[1] ) / 2;
			if ( $lon > $mid ) { $ch = ( $ch << 1 ) | 1; $lo[0] = $mid; } else { $ch <<= 1; $lo[1] = $mid; }
		} else {
			$mid = ( $la[0] + $la[1] ) / 2;
			if ( $lat > $mid ) { $ch = ( $ch << 1 ) | 1; $la[0] = $mid; } else { $ch <<= 1; $la[1] = $mid; }
		}
		$even = ! $even;
		if ( 5 === ++$bit ) {
			$out .= $b32[ $ch ];
			$bit  = 0;
			$ch   = 0;
		}
	}
	return $out;
}

/**
 * 0.3.3: while live weather is off, a plain link to the Met Office forecast for the listing's pin (no data fetched,
 * nothing loaded from the Met Office). Config weather.fallback = '' shows nothing.
 */
function dirs_weather_link_box( $r ) {
	$lat = (float) $r['latitude'];
	$lon = (float) $r['longitude'];
	if ( 'metoffice' !== dirs_cfg( 'weather.fallback', '' ) || ( abs( $lat ) < 0.01 && abs( $lon ) < 0.01 ) ) {
		return '';
	}
	$town = function_exists( 'dirs_row_town' ) ? (string) dirs_row_town( $r ) : '';
	$town = '' !== $town ? $town : html_entity_decode( (string) ( $r['title'] ?? '' ), ENT_QUOTES );
	// 0.3.6: a hidden (unchecked NI) pin only gives a ~5 km area, so the link never reveals the unchecked point
	$url  = 'https://weather.metoffice.gov.uk/forecast/' . dirs_geohash( $lat, $lon, ( ! function_exists( 'dirs_pin_shown' ) || dirs_pin_shown( $r ) ) ? 9 : 5 );
	$txt  = sprintf( (string) dirs_cfg( 'weather.fallback_text', 'Met Office forecast near %s' ), $town );
	return '<section class="ds-box ds-wx ds-wx-link" data-ds="weather-link" aria-labelledby="ds-wx-h">'
		. '<h2 id="ds-wx-h">' . ( function_exists( 'dirs_icon' ) ? dirs_icon( 'clock' ) : '' ) . 'Weather</h2>'
		. '<p><a href="' . esc_url( $url ) . '" rel="noopener" target="_blank">' . esc_html( $txt ) . '<span class="ds-sr"> (opens in a new tab)</span></a></p>'
		. '</section>';
}

/** Pressure line HTML, or '' when no data. */
function dirs_weather_pressure_html( $p ) {
	if ( ! is_array( $p ) || ! isset( $p['hpa'] ) ) {
		return '';
	}
	$arrow = array( 'Rising' => '↑', 'Falling' => '↓', 'Steady' => '→' );
	$tr = '';
	if ( ! empty( $p['trend'] ) ) {
		$sign = $p['change'] > 0 ? '+' : ( $p['change'] < 0 ? '−' : '±' );
		$tr = ' <span class="ds-wx-trend ds-wx-' . esc_attr( strtolower( $p['trend'] ) ) . '"><span aria-hidden="true">' . $arrow[ $p['trend'] ] . '</span> ' . esc_html( $p['trend'] ) . ' <span class="ds-wx-chg">(' . esc_html( $sign . number_format( abs( $p['change'] ), 1 ) ) . ' hPa in 3 hours)</span></span>';
	}
	return '<p class="ds-wx-press"><span class="ds-wx-plab">Air pressure now:</span> <strong>' . esc_html( $p['hpa'] ) . ' hPa</strong> <abbr title="millibars" class="ds-wx-mb">(mb)</abbr>' . $tr . '</p>'
		. ( '' !== (string) dirs_cfg( 'weather.pressure_note', '' ) ? '<p class="ds-meta ds-wx-note">' . esc_html( (string) dirs_cfg( 'weather.pressure_note' ) ) . '</p>' : '' );
}

/**
 * Status badge from stored fields only (never invented): a closure found in the text wins, else the access field's value
 * looked up in config 'status' (value => array( modifier, label, title )). Returns array{slug,label,title}|null.
 */
function dirs_status_badge( $r ) {
	$chk = dirs_checked_label( (int) ( $r['post_id'] ?? 0 ) );
	$chk = $chk ? ' · Checked in ' . $chk : '';
	$ci  = dirs_closure_info( $r );
	if ( $ci ) {
		return array( 'slug' => 'full' === $ci['scope'] ? 'closed' : 'partial', 'label' => $ci['chip'], 'title' => $ci['sentences'][0] . $chk );
	}
	$v = dirs_v( $r, 'access' );
	$m = (array) dirs_cfg( 'status', array() );
	if ( '' === $v || ! isset( $m[ $v ] ) ) {
		return null;
	}
	return array( 'slug' => (string) $m[ $v ][0], 'label' => (string) $m[ $v ][1], 'title' => (string) ( $m[ $v ][2] ?? $m[ $v ][1] ) . $chk );
}

/** HTML status badge chip, or ''. */
function dirs_status_badge_html( $r ) {
	$b = dirs_status_badge( $r );
	// 0.3.25 (Carp lesson: badges from two code paths): a closure already has its chip from dirs_closure_chip(), printed
	// next to this one on the venue header, nearby cards and result cards, so the status badge never repeats it.
	if ( ! $b || ( function_exists( 'dirs_closure_info' ) && dirs_closure_info( $r ) ) ) {
		return '';
	}
	$cls = array(
		'closed'  => 'x',
		'partial' => 'x',
		'members' => 'y',
		'book'    => 'y',
		'open'    => 'g',
	)[ $b['slug'] ] ?? 'g';
	return '<span class="ds-chip ds-status ds-status-' . esc_attr( $b['slug'] ) . ' ' . esc_attr( $cls ) . '" title="' . esc_attr( $b['title'] ) . '">' . esc_html( $b['label'] ) . '</span>';
}

/**
 * 0.3.45 Met Office Weather DataHub provider (Site-specific "daily" point forecast). Off unless config
 * weather.enabled=true AND weather.provider='metoffice' AND the key is defined in wp-config.php as DIRS_METOFFICE_KEY
 * (never in git or config). Free tier: 360 calls/day, so the cache is 6 hours per ~11 km cell; a quota guard stops
 * outside calls at weather.mo_daily_cap (default 300) per UTC day and serves stale or the Met Office link box.
 * Attribution required: "Powered by Met Office data".
 * @return array{days:array,pressure:null,fetched:string}|null
 */
function dirs_weather_metoffice( $lat, $lon ) {
	$key = defined( 'DIRS_METOFFICE_KEY' ) ? (string) DIRS_METOFFICE_KEY : '';
	$tk  = 'dirs_wxmo_' . md5( round( $lat, 1 ) . '_' . round( $lon, 1 ) );
	$hit = get_transient( $tk );
	if ( is_array( $hit ) && ! empty( $hit['days'] ) ) {
		return $hit;
	}
	$qk = 'dirs_wxmo_q_' . gmdate( 'Ymd' );
	$n  = (int) get_transient( $qk );
	if ( '' === $key || $n >= (int) dirs_cfg( 'weather.mo_daily_cap', 300 ) ) {
		return null;
	}
	set_transient( $qk, $n + 1, DAY_IN_SECONDS );
	$url = add_query_arg( array( 'latitude' => round( $lat, 3 ), 'longitude' => round( $lon, 3 ), 'excludeParameterMetadata' => 'true', 'includeLocationName' => 'false' ), 'https://data.hub.api.metoffice.gov.uk/sitespecific/v0/point/daily' );
	$res = wp_remote_get( $url, array( 'timeout' => 4, 'user-agent' => dirs_user_agent(), 'headers' => array( 'apikey' => $key, 'accept' => 'application/json' ) ) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return null;
	}
	$out = dirs_weather_metoffice_parse( json_decode( wp_remote_retrieve_body( $res ), true ) );
	if ( $out ) {
		set_transient( $tk, $out, 6 * HOUR_IN_SECONDS );
	}
	return $out;
}
/** Parse a DataHub daily GeoJSON body into the same shape as dirs_weather_forecast(). Today onwards, 3 days. */
function dirs_weather_metoffice_parse( $j ) {
	$ts = $j['features'][0]['properties']['timeSeries'] ?? null;
	if ( ! is_array( $ts ) ) {
		return null;
	}
	$today = wp_date( 'Y-m-d' );
	$days  = array();
	foreach ( $ts as $t ) {
		$d = substr( (string) ( $t['time'] ?? '' ), 0, 10 );
		if ( $d < $today || count( $days ) >= 3 ) {
			continue;
		}
		$code = $t['daySignificantWeatherCode'] ?? ( $t['nightSignificantWeatherCode'] ?? null );
		$wind = $t['midday10MWindSpeed'] ?? null; // m/s
		$days[] = array(
			'date'  => $d,
			'code'  => (int) $code,
			'label' => dirs_weather_mo_label( $code ),
			'tmax'  => isset( $t['dayMaxScreenTemperature'] ) ? round( (float) $t['dayMaxScreenTemperature'] ) : null,
			'tmin'  => isset( $t['nightMinScreenTemperature'] ) ? round( (float) $t['nightMinScreenTemperature'] ) : null,
			'rain'  => isset( $t['dayProbabilityOfPrecipitation'] ) ? (int) $t['dayProbabilityOfPrecipitation'] : null,
			'wind'  => null !== $wind ? round( (float) $wind * 3.6 ) : null,
		);
	}
	return $days ? array( 'days' => $days, 'pressure' => null, 'fetched' => gmdate( 'c' ) ) : null;
}
/** Met Office significant weather code -> short label. */
function dirs_weather_mo_label( $c ) {
	if ( null === $c || ! is_numeric( $c ) ) {
		return 'Mixed';
	}
	$m = array( 0 => 'Clear', 1 => 'Sunny', 2 => 'Partly cloudy', 3 => 'Partly cloudy', 5 => 'Mist', 6 => 'Fog', 7 => 'Cloudy', 8 => 'Overcast',
		9 => 'Light showers', 10 => 'Light showers', 11 => 'Drizzle', 12 => 'Light rain', 13 => 'Heavy showers', 14 => 'Heavy showers', 15 => 'Heavy rain',
		16 => 'Sleet showers', 17 => 'Sleet showers', 18 => 'Sleet', 19 => 'Hail showers', 20 => 'Hail showers', 21 => 'Hail',
		22 => 'Light snow showers', 23 => 'Light snow showers', 24 => 'Light snow', 25 => 'Heavy snow showers', 26 => 'Heavy snow showers', 27 => 'Heavy snow',
		28 => 'Thunder showers', 29 => 'Thunder showers', 30 => 'Thunderstorm' );
	return $m[ (int) $c ] ?? 'Mixed';
}
