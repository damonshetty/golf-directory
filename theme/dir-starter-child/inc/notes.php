<?php
/**
 * Price / rules note formatter (rules R1–R6 + SAFETY below).
 * Turns stored note text into readable sentences or bullets WITHOUT adding facts.
 * Returns array( formatted, warnings ). When warnings is non-empty the caller shows the text as stored.
 */
defined( 'ABSPATH' ) || exit;

function dirs_fn_re() {
	static $r = null;
	if ( $r ) {
		return $r;
	}
	$dur   = '(?:24\s?hrs?|48\s?hrs?|72\s?hrs?|12\s?hrs?|24h|48h|72h|12h|24 hours?|48 hours?|night|nights|day|half[- ]day|overnight|week|weekend|session)';
	$label = '(?:visitors?|weekdays?|weekends?|twilight|green fees?|rounds?|9 holes|18 holes|adults?|juniors?|child(?:ren)?|seniors?|over[- ]?6[05]s?|disabled|concessions?|OAPs?|guests?|members?|non[- ]members?|family|season|annual|membership|tickets?|permits?|day tickets?|night tickets?|evening|full|off[- ]peak|joining fee|fee)';
	$num   = '((?!(?:19|20)\d\d\b)\d{1,4}(?:\.\d{2})?)'; // 1.5.6: a bare year (2026) is never treated as a price
	// Not a price when followed by an age ("15 and under") or a count of things ("1 or 2 rods", "4 fish": patterns kept from the first directory; harmless elsewhere).
	$stop  = '(?![\d+%:.]\d|\+|\/|\s*\/|-[A-Za-z]|\s+(?:and|or)\s+(?:under|over|above|below|younger|older)\b|\s+(?:or|and|\/)\s+\d+\s*(?:rods?|holes?)\b|\s*(?:fish|C&R|kill)\b|-?\s?(?:days?|nights?|weeks?|months?|seasons?)\b|\s+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\b|\s*(?:am|pm|a\.m|p\.m|lb|lbs|kg|%|pegs?|lakes?|acres?|miles?|yards?|yds|hrs?|hours?|h\b|rods?|years?|yrs?|\+|–|-\s*\d|to \d|metres?|m\b|ft\b|in\b|oz|holes?\b|rounds?\b|balls?\b|players?\b|people\b|persons?\b|tee[- ]times?\b|times?\b|£\s?\d)|\s+(?:to|until|till)\s+(?:dusk|dark|sunset|close|closing)\b)';
	// 0.3.74: a fee word anywhere in the clause; needed before "8 a day", "10 off", "5 per session" become prices.
	$feectx = '/\b(?:fees?|prices?|costs?|costing|charges?|charged|pay|paid|payable|rates?|hire|hired|tickets?|tariffs?|discount|reduced|reduction|concessions?|subscription|membership)\b|£/iu';
	$phone = '(?:\+44\s?|0)\d[\d ]{8,12}\d';
	$r     = compact( 'dur', 'label', 'num', 'stop', 'phone', 'feectx' );
	return $r;
}

function dirs_fn_split( $text ) {
	$out   = array();
	$depth = 0;
	$cur   = '';
	$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
	$n     = count( $chars );
	for ( $i = 0; $i < $n; $i++ ) {
		$ch = $chars[ $i ];
		if ( '(' === $ch ) {
			$depth++;
		}
		if ( ')' === $ch ) {
			$depth = max( 0, $depth - 1 );
		}
		if ( 0 === $depth && ';' === $ch ) {
			$out[] = $cur;
			$cur   = '';
			continue;
		}
		if ( 0 === $depth && '.' === $ch && preg_match( '/^\.\s+[A-Z£]/u', implode( '', array_slice( $chars, $i, 4 ) ) ) && ! preg_match( '/\b(?:approx|inc|e\.g|i\.e|St|no)$/i', $cur ) ) {
			$out[] = $cur;
			$cur   = '';
			continue;
		}
		$cur .= $ch;
	}
	$out[] = $cur;
	$res   = array();
	foreach ( $out as $c ) {
		if ( '' === trim( trim( $c ), '.' ) ) {
			continue;
		}
		$res[] = trim( rtrim( trim( $c ), '.' ) );
	}
	return $res;
}

function dirs_fn_money( $c ) {
	extract( dirs_fn_re() ); // phpcs:ignore
	$phones = array();
	$c      = preg_replace_callback( "/$phone/u", function ( $m ) use ( &$phones ) {
		$phones[] = $m[0];
		return "\x00" . ( count( $phones ) - 1 ) . "\x00";
	}, $c );
	$c = preg_replace( '/(\((?:up to |max(?:imum)? )?\d rods?\))\s+' . $num . '\b' . $stop . '/iu', '$1 £$2', $c );
	$c = preg_replace( '/(?<!£)\b(\d rods?)\s+' . $num . '\b' . $stop . '/iu', '$1 £$2', $c );
	$c = preg_replace( '/(?<![£\w])(' . $dur . ')\s+' . $num . '\b' . $stop . '/iu', '$1 £$2', $c );
	$c = preg_replace( '/(?<![£\w-])(' . $label . '(?:\s*\([^)]*\))?)\s+' . $num . '\b' . $stop . '/iu', '$1 £$2', $c );
	// 0.3.74: "pa", "per annum/year/person" always mean money; "a day", "per day", "off" and the like only in a clause
	// that talks about a fee ("tee times limited to 8 a day", "6816 off the blues" stay plain numbers).
	$c = preg_replace( '/(?<![£\d.,\w–\/-])' . $num . '\s+(pa\b|per (?:annum|year|person))/iu', '£$1 $2', $c );
	if ( preg_match( $feectx, $c ) ) {
		$c = preg_replace( '/(?<![£\d.,\w–\/-])' . $num . '\s+(per (?:day|night|rod|session|visit)\b|each visit|off\b(?!\s+(?:the|a|an|from|at|for|on|to)\s+(?!(?:green |visitor |normal |standard |usual )?(?:fees?|prices?|rates?|costs?|round|tickets?)\b))|a day\b|a night\b)/iu', '£$1 $2', $c );
	}
	// A number after "day ticket" etc. is the price, so the number before is a count ("1 day ticket £35").
	$c = preg_replace( '/(?<![£\d.,\w–-])' . $num . '\s+(concessions?\b|joining fee|guest tickets?|day tickets?|night tickets?)(?!\s*[:=–-]?\s*£?\d)/iu', '£$1 $2', $c );
	$c = preg_replace_callback( "/\x00(\d+)\x00/", function ( $m ) use ( $phones ) {
		return $phones[ (int) $m[1] ];
	}, $c );
	return $c;
}

function dirs_fn_clause( $c ) {
	extract( dirs_fn_re() ); // phpcs:ignore
	if ( preg_match( '/^(.+?) must be booked in advance \((' . $phone . ')\)$/iu', $c, $m ) ) {
		return 'Book ' . mb_strtolower( mb_substr( $m[1], 0, 1 ) ) . mb_substr( $m[1], 1 ) . ' in advance on ' . $m[2];
	}
	if ( preg_match( '/^(' . $dur . ')\s+£?' . $num . '$/iu', $c, $m ) ) {
		$exp = array( '24h' => '24 hours', '48h' => '48 hours', '72h' => '72 hours', '12h' => '12 hours', '24hr' => '24 hours', '24hrs' => '24 hours', '48hr' => '48 hours', '48hrs' => '48 hours', '12hr' => '12 hours' );
		$d   = $exp[ str_replace( ' ', '', strtolower( $m[1] ) ) ] ?? $m[1];
		return $d . ' costs £' . $m[2];
	}
	$c = dirs_fn_money( $c );
	$c = preg_replace( '/(?<![\/\w])([a-z]{3,})\/([a-z]{3,})(?![\/\w])/u', '$1 or $2', $c );
	return trim( preg_replace( '/\s+/u', ' ', $c ) );
}

function dirs_fn_warn( $c, $ctx = '', $strict = false ) {
	extract( dirs_fn_re() ); // phpcs:ignore
	$s = preg_replace( '/£\d[\d.,]*/u', '', $c );
	$s = preg_replace( "/$phone/u", '', $s );
	// 1.5.6: numbers that are never prices – seasons ("2026/27"), ages ("12 and under", "aged 14", "juniors up to 12"),
	// and counts before words such as members, nights or minutes ("limited to 70 members", "max 3 nights", "20 minutes"); not "guests", which often follows a price ("15 guests").
	$s = preg_replace( '/\b(?:19|20)\d\d\s*\/\s*(?:(?:19|20)\d\d|\d\d)\b/u', '', $s );
	$s = preg_replace( '/(?<!under )(?<!over )(?<!under-)(?<!over-)\b\d{1,2}\s+(?:years?\s+)?(?:and|or)\s+(?:under|over|above|below|younger|older)\b|\b(?:aged?|ages)\s+\d{1,2}\b(?:\s*(?:to|-|–)\s*\d{1,2}\b)?|\b(?:juniors?|child(?:ren)?|kids|youths?)\s*\(\s*(?:up\s+)?to\s+\d{1,2}\s*\)/iu', '', $s );
	if ( preg_match( '/\b(?:juniors?|child(?:ren)?|kids|youths?|free)\b/iu', $c ) ) {
		$s = preg_replace( '/\bup to \d{1,2}\b(?=\s*\)|\s+free\b|\s*£)/iu', '', $s ); // "juniors up to 12 free", "(up to 18) £15"; not "up to 5 (senior)"
	}
	$s = preg_replace( '/\b\d+\s+(?:(?:paying|full|adult|junior|senior|new|fishing|non-fishing|existing)\s+)?(?:members|nights|minutes|mins|permits|places|spaces|bivvies)\b/iu', '', $s );
	$s = preg_replace( '/\d+\s*[–-]\s*\d+|(?:over|under)[- ]?\d+/iu', '', $s );
	// 0.3.74: counts and times that dirs_fn_money now leaves without a £ are explained numbers, not unsafe money.
	$s = preg_replace( '/\b\d+\s*(?:holes?|rounds?|balls?|players?|tee[- ]times?)\b|\b\d{1,2}[.:]\d{2}\s+(?:to|until|till)\b|\b\d+\s+(?:day|night|guest) tickets?\s*[:=–-]?\s*(?=£)/iu', '', $s );
	if ( ! preg_match( $feectx, $c ) ) {
		$s = preg_replace( '/\b\d+\s+(?:a|per)\s+(?:day|night|week|session|visit)\b|\b\d+\s+off\b/iu', '', $s );
	}
	$s = preg_replace( '/\d+(?:[:.]\d+)?\s*(?:am|pm)|\d+\+|\d+\s*-?\s*(?:lb|lbs|kg|%|pegs?|lakes?|acres?|miles?|yards?|hrs?|hours?|h\b|rods?|years?|yrs?|m\b|metres?|anglers?|fish\b|days?|weeks?|months?|people|persons?|swims?|visits?|times)|\d+\s*[–-]\s*\d+|\b(?:19|20)\d\d\b|\b(?<!own )(?<!adult )(?<!per )(?<!a )(?:lakes?|pool|swims?|pegs?|lake|no\.?|number|section|zone|junction|(?-i:J|A|M|B))\s*\d+|\d+(?:st|nd|rd|th)\b|\d+\s+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*/iu', '', $s );
	preg_match_all( '/(?<![\w£])\d+(?:\.\d+)?\b/u', $s, $m );
	$mw = '/ticket|price|rods?\b|membership|member|fee|session|cost|charge|pay|permit|annual|adult|junior|senior|concession|per angler|green fee|round|twilight|visitor|£/iu';
	return ( $m[0] && ( $strict || preg_match( $mw, $c ) || preg_match( $mw, $ctx ) ) ) ? $m[0] : array();
}

function dirs_format_notes( $text, $mode = 'sentences', $strict = false ) {
	$text = trim( (string) $text );
	if ( '' === $text ) {
		return array( 'sentences' === $mode ? '' : array(), array() );
	}
	$clauses = array();
	foreach ( dirs_fn_split( $text ) as $c ) {
		$c = dirs_fn_clause( $c );
		if ( '' !== $c ) {
			$clauses[] = mb_strtoupper( mb_substr( $c, 0, 1 ) ) . mb_substr( $c, 1 );
		}
	}
	$warns = array();
	foreach ( $clauses as $c ) {
		if ( dirs_fn_warn( $c, $text . ' ' . implode( ' ', $clauses ), $strict ) ) { // context includes the £ added to other clauses
			$warns[] = $c;
		}
	}
	if ( 'bullets' === $mode ) {
		return array( $clauses, $warns );
	}
	$out = array();
	foreach ( $clauses as $c ) {
		$out[] = preg_match( '/[.!?]$/u', $c ) ? $c : $c . '.';
	}
	return array( implode( ' ', $out ), $warns );
}

/**
 * Research wording left in stored notes by the data checks ("not captured", "per club page",
 * "not stated on the official pages read" ...) is removed on output. Clauses that only report that a
 * price was not found become "Prices: see venue website". Stored data is not changed.
 */
function dirs_clean_research( $text ) {
	$t = trim( (string) $text );
	if ( '' === $t ) {
		return '';
	}
	$rp  = '(?:not captured|not stated|not published|not shown|not on the (?:official|site|page|club)|not listed|pages? read|at time of check|per (?:the )?club(?: page)?|per (?:the )?official|per description|captcha|official page noted|gives what3words only|prices? page 404|shown as images)';
	$pw  = '/\b(?:price|prices|fee|fees|amount|amounts|cost|costs|rates?|subscription)\b/iu';
	// 1. Parentheses that only hold research wording.
	$t = preg_replace( '/\s*\((?=[^()]*' . $rp . ')[^()]*\)/iu', '', $t );
	// 2. Attribution tails: "... per club page", "... per the club", "(per official page at time of check)".
	$t = preg_replace( '/\s*\bper (?:the )?(?:club|official)(?: page| site| pages)?(?: at time of check)?\b/iu', '', $t );
	$t = preg_replace( '/\s*\bper description\b/iu', '', $t );
	// 3. Clause by clause (original separators kept): drop or neutralise clauses that are research notes.
	$parts = preg_split( '/((?<=[;.])\s+|\s+[—–]\s+|\s+-\s+(?=[a-z]))/u', $t, -1, PREG_SPLIT_DELIM_CAPTURE );
	$out   = '';
	$seenp = false;
	for ( $i = 0; $i < count( $parts ); $i += 2 ) {
		$c   = trim( $parts[ $i ] );
		$sep = $parts[ $i + 1 ] ?? '';
		if ( '' === $c ) {
			continue;
		}
		if ( preg_match( '/' . $rp . '|\bnot (?:stated|published|shown|captured)\b|\bnot on the\b/iu', $c ) ) {
			if ( ! preg_match( $pw, $c ) || $seenp ) {
				continue; // research-only clause (e.g. "exact location not stated on the club page")
			}
			$end   = substr( rtrim( $c ), -1 );
			$c     = preg_replace( '/^(.*?)[,:]?\s*\b(?:(?:the |exact |current |pleasure |\d{4} )?(?:day[- ]ticket |day |junior |session |coarse day |subscription |membership |ticket |cash )*(?:price|prices|fee|fees|amount|amounts|cost)\b.*)$/iu', '$1', rtrim( $c, ';.' ) );
			$c     = trim( preg_replace( '/\s*\b(?:but|and|with|or|\d{4})\s*$/iu', '', trim( $c, " ,;:.\t" ) ), " ,;:.\t" );
			$c     = ( str_word_count( $c ) < 2 ) ? '' : $c;
			$c     = ( '' !== $c && ! preg_match( '/' . $rp . '|\bnot\b/iu', $c ) ) ? $c . ( '; prices: see ' . dirs_n( 'one' ) . ' website' ) : ( 'Prices: see ' . dirs_n( 'one' ) . ' website' );
			$c    .= ( ';' === $end || '.' === $end ) ? $end : '';
			$seenp = true;
		}
		$out .= $c . $sep;
	}
	$t = rtrim( trim( $out ), ';' );
	$t = preg_replace( '/\s{2,}/u', ' ', $t );
	return trim( $t );
}

/** Formatted note, or '' when it is unsafe (ambiguous money) – callers then point to the venue website. */
function dirs_note_safe( $text ) {
	return dirs_note_safe_parts( $text )[0];
}
/**
 * 1.5.6: price notes keep their safe sentences; only sentences with an unexplained number are left out (strict, as for the
 * other price-type notes). Returns array( text, dropped ) where dropped is true when any sentence was left out.
 */
function dirs_note_safe_parts( $text ) {
	$text = dirs_clean_research( $text );
	if ( '' === $text ) {
		return array( '', false );
	}
	list( $out, $w ) = dirs_format_notes( $text, 'sentences', true );
	if ( ! $w ) {
		return array( $out, false );
	}
	list( $clauses, $warns ) = dirs_format_notes( $text, 'bullets', true );
	$keep = array_values( array_diff( $clauses, $warns ) );
	$keep = array_map( function ( $c ) { return preg_match( '/[.!?]$/u', $c ) ? $c : $c . '.'; }, $keep );
	return array( trim( implode( ' ', $keep ) ), true );
}
/** Readable sentences. Never returns ambiguous money text as stored: unsafe clauses are left out. */
function dirs_note_text( $text, $strict = false ) {
	$text = dirs_clean_research( $text );
	list( $out, $w ) = dirs_format_notes( $text, 'sentences', $strict );
	if ( ! $w ) {
		return $out;
	}
	list( $clauses, $warns ) = dirs_format_notes( $text, 'bullets', $strict );
	$keep = array_values( array_diff( $clauses, $warns ) );
	$keep = array_map( function ( $c ) { return preg_match( '/[.!?]$/u', $c ) ? $c : $c . '.'; }, $keep );
	$joined = implode( ' ', $keep );
	return false === stripos( $joined, ( 'see ' . dirs_n( 'one' ) . ' website' ) ) ? trim( $joined . ( ' Full details: see ' . dirs_n( 'one' ) . ' website.' ) ) : $joined;
}
/** Bullet list items; unsafe clauses are replaced by one "see venue website" line. */
function dirs_note_bullets( $text ) {
	$text = dirs_clean_research( $text );
	list( $b, $w ) = dirs_format_notes( $text, 'bullets' );
	if ( $w ) {
		$b = array_values( array_diff( $b, $w ) );
		if ( false === stripos( implode( ' ', $b ), ( 'see ' . dirs_n( 'one' ) . ' website' ) ) ) {
			$b[] = ( 'Full details: see ' . dirs_n( 'one' ) . ' website' );
		}
	}
	return $b;
}
