<?php
/**
 * DIRECTORY CONFIG: the one file to edit for a new directory.
 *
 * Everything that is specific to one directory (site name, the noun for a listing, the GeoDirectory field names,
 * filters, labels, page copy, status badges, booking providers, search words) lives here. The rest of the theme reads
 * it through dirs_cfg( 'section' ) / dirs_cfg( 'section.key' ) and has no topic-specific wording of its own.
 *
 * This copy is the WORKED EXAMPLE for a UK golf course directory. Field names below match
 * setup/fields-golf.json (scripts/setup/install-local-site.sh creates them via scripts/setup/make-fields.php). To start another directory:
 *   1. copy this file, change 'site', 'nouns', 'copy';
 *   2. write your own fields JSON (same format) and set 'fields' / 'prices' / 'filters' / 'venue' to its columns;
 *   3. set 'types' to your GeoDirectory categories (slug => labels);
 *   4. set 'search' words (intent phrases, synonyms) so typed searches like "cheap links golf in kent" become filters.
 * A column named here that does not exist in the detail table is skipped (no SQL error), so you can add fields later.
 *
 * Rules that are NOT config (see README): facts only from official sources; new/changed listings stay noindex until the
 * owner reviews them; nothing is pushed, bought or sent without the owner's yes.
 */
defined( 'ABSPATH' ) || exit;

return array(

	/* ---------------------------------------------------------------- site */
	'site'    => array(
		'name'          => 'UK Golf Map',               // 0.3.75 brand (Damon, Nov 2026); used when Settings > General > Site title is empty
		'short_name'    => 'UK Golf Map',            // web app manifest / favicon title
		'tagline'       => 'Golf courses, driving ranges and crazy golf across the UK, checked against each venue’s own website',
		'user_agent'    => 'DirectoryStarter/0.1',      // sent to Open-Meteo / postcodes.io (home URL is appended)
		'currency'      => '£',
		'country_code'  => 'GB',
		'theme_color'   => '#1f6f43',
		// report-a-change mail: define( 'DIRS_REPORT_EMAIL', '...' ) in wp-config.php (kept out of git); else the admin email
		'post_type'     => 'gd_place',                  // GeoDirectory post type the theme renders
		'logo_text'     => 'UK Golf Map',            // header wordmark when there is no logo image (assets/img/logo.svg)
	),

	/* ---------------------------------------------------------------- 0.3.71 brand (launch-day, one-place change) */
	// Public name, domain, sign-off, contact email and privacy-notice text. Leave the TBC placeholders until
	// Damon sets them. Filling these is the one edit that updates forms, badges, legal-page tokens and (once
	// name no longer contains TBC) the visible site name. Do not put a real personal email here.
	'brand'   => array(
		// 0.3.75: filled with the name and address the trust-page drafts use (UK Golf Map, hello@ukgolfmap.co.uk).
		'name'     => 'UK Golf Map',
		'domain'   => 'ukgolfmap.co.uk',       // host only, e.g. example.co.uk — no scheme
		'signoff'  => 'The UK Golf Map team',
		'contact'  => 'hello@ukgolfmap.co.uk', // role address from the trust-page drafts (forwarding not set up yet)
		'privacy'  => 'UK Golf Map uses these details only to check and update the directory',
	),

	/* ---------------------------------------------------------------- nouns */
	// How a listing is named in headings, counts and buttons. 'all' is the base phrase for listing headings
	// ("Golf courses in Kent"); 'activity' starts "near" headings ("Golf near Leeds").
	'nouns'   => array(
		'one'      => 'course',
		'many'     => 'courses',
		'all'      => 'golf courses',
		'activity' => 'golf',
		// 0.3.1: a count or list that mixes golf courses with ranges / footgolf / crazy golf ("Golf near Leeds: 5 places to play").
		'mixed'    => array( 'place to play', 'places to play' ),
		'mixed_all'=> 'golf in the UK',                // heading of the unfiltered list when it is mixed
		'subunit'  => array( 'course', 'courses' ),    // named parts of a listing (a club's "Championship" and "Academy" courses)
		'group'    => array( 'club', 'clubs' ),        // what owns several listings (group hub pages)
	),

	/* ---------------------------------------------------------------- copy */
	'copy'    => array(
		'home_h1'            => 'Find a golf course near you',
		'place_title'        => 'Golf in %s',          // location page <title> and H1 (%s = place)
		'place_detail'       => 'Green fees, visitor rules and contact details where each course publishes them.',
		'map_caption'        => 'Map of golf courses in %s',
		'country_notes'      => array(),               // country => extra sentence on its location pages (permits, rules...)
		'no_results'         => 'Nothing found. Try a different spelling or widen your filters.',
		'home_lead'          => 'Golf courses, driving ranges, pitch and putt, footgolf and crazy golf: prices and opening times from each venue’s own website.',
		'home_description'   => 'Find golf across the UK: golf courses, driving ranges, par 3 and pitch and putt, footgolf and crazy golf, with green fees, prices, visitor rules and opening times checked against each venue’s own website.',
		'search_placeholder' => 'Course, town or postcode',
		'search_example'     => 'Try “links in Fife”, “driving range near Leeds”, “crazy golf Cornwall” or a postcode',
		'add_listing'        => 'Add a course',
		'add_intro'          => 'Tell us about a course that is missing. We check every detail against the club’s own website before it goes live.',
		'about_heading'      => 'About this course',
		'source_line'        => 'Details come from each club’s own website and are checked by hand. Always confirm prices and visitor times with the club before you travel.',
		'crumb_root'         => 'Golf courses', // 0.4.2: breadcrumb item 2 = the /golf/ page's own H1 (was the generic plural "Courses")
		'no_price'           => 'See the club’s website for green fees', // 0.2.0: a pointer, not an "unknown" label (decision 8 Oct: unknowns hidden)
		'no_price_other'     => 'See the venue’s website for prices',   // 0.3.0: the same pointer for ranges, pitch and putt, footgolf, crazy golf
		'empty_area'         => 'No courses listed here yet.',
		'hero_alt'           => '',                     // alt text for assets/img/hero.webp ('' = decorative)
		// 0.3.2: who publishes a listing's facts, by main kind ("Checked on … on the club’s website"); '' = any other kind
		'owner_words'        => array( 'golf' => 'club', '' => 'venue' ),
	),

	/* ---------------------------------------------------------------- field roles */
	// Theme role => GeoDirectory field (column in {prefix}geodir_gd_place_detail). Leave '' to switch a feature off.
	'fields'  => array(
		'access'        => 'access_type',        // drives the status badge and the "Visitors" chips
		'status'        => 'course_status',      // open / temporarily_closed / permanently_closed; a closure here wins over 'closures'
		'subunits'      => 'course_names',        // one per line or comma separated: "Championship (18 holes)"
		'subunit_count' => 'course_count',
		'group'         => 'club_or_owner',       // group hub pages + "Also run by this club"
		'website'       => 'website',
		'phone'         => 'phone',
		'email'         => 'email',
		'booking_url'   => 'booking_url',         // shown as "Book online" only when in 'booking.allowlist'
		'prices_url'    => 'prices_url',          // the club's own prices page ("Prices and booking" link; same domain as website)
		'price_notes'   => 'price_notes',
		'open_hours'    => 'open_hours',
		'rules'         => 'visitor_rules',
		'source_url'    => 'source_url',
		'last_checked'  => 'last_checked',        // YYYY-MM-DD of the last OFFICIAL-source check (never the edit date)
		'prices_checked'=> 'prices_checked',      // YYYY-MM-DD the green fees were read on the club's own price list
		'price_season'  => 'price_season',        // the club's own label for the price period ("2026 summer rates")
		'links_wording' => 'links_wording',       // 0.3.5: the club's own words calling the course a links (admin field; links guides)
		'fee_covers'    => 'green_fee_from_covers', // 0.3.4: what green_fee_from buys ("weekday, 18 holes"); empty = the club does not say
		'pin_source'    => 'pin_source',          // directions link only when this is one of 'venue.pin_confirmed'
		'research'      => 'research_notes',      // admin only, never printed
	),

	/* ---------------------------------------------------------------- kinds (venue categories, 0.3.0) */
	// What a visitor goes to play. Each kind is a GeoDirectory category (top level), so it has its own page
	// (/golf/category/driving-ranges/, also per place: /golf/category/driving-ranges/england/west-yorkshire/leeds/).
	// Decision 8 Oct 2026: a multi-activity venue is ONE listing tagged into every kind it offers (golf + range + footgolf);
	// the courses of a golf club stay as course rows under the club (fields.subunits). Order here = order on the site.
	//   label / slug / plural (headings: "Driving ranges in Leeds") / icon / chip (one listing) / one + many (counts on a
	//   page of this kind only) / rank (main activity of a multi-activity venue, lowest first) / schema (schema.org type) /
	//   marker (map pin colour key) / price + unit (from-price column and "what it buys" column; golf uses 'prices')
	//   / golf_fallback (no own price: show the golf green fee instead) / sub (home tile line).
	// A listing saved with none of these is a golf course. 0.3.1 (decided 8 Oct, Damon may object): a club is tagged into
	// range / par 3 / footgolf / crazy golf on save ONLY when the facility field says it is open to the public or visitors
	// per the club's official site (practice = range_bays, par3_course / footgolf / adventure_golf = yes; inc/kinds.php
	// dirs_kinds_sync()). Members-only ranges / academy courses use 'range_members' / 'members' and never tag.
	// Nothing ever removes a kind on save. 'old_slugs' 301 to the current slug (0.3.1 renames). 'stat' = home stats label.
	// Golf courses and par 3 / pitch and putt are "courses"; ranges, footgolf and crazy golf are never called courses.
	'kinds'   => array(
		'golf'     => array( 'label' => 'Golf courses', 'slug' => 'golf-courses', 'plural' => 'golf courses', 'icon' => 'flag', 'chip' => 'Golf course', 'title' => 'Golf Course', 'one' => 'course', 'many' => 'courses', 'rank' => 1, 'schema' => 'GolfCourse', 'marker' => 'g', 'sub' => '9 and 18-hole courses' ),
		'range'    => array( 'label' => 'Driving ranges', 'slug' => 'driving-ranges', 'plural' => 'driving ranges', 'icon' => 'range', 'chip' => 'Driving range', 'title' => 'Driving Range', 'one' => 'driving range', 'many' => 'driving ranges', 'stat' => 'driving ranges', 'rank' => 3, 'schema' => 'SportsActivityLocation', 'marker' => 'r', 'price' => 'range_price_from', 'unit' => 'range_price_unit', 'sub' => 'Bays and practice ranges' ),
		'pitch'    => array( 'label' => 'Par 3 / pitch and putt', 'slug' => 'par-3', 'plural' => 'par 3 and pitch and putt courses', 'icon' => 'putt', 'chip' => 'Par 3 / pitch and putt', 'title' => 'Par 3 / Pitch and Putt', 'one' => 'course', 'many' => 'courses', 'rank' => 2, 'schema' => 'GolfCourse', 'marker' => 'p', 'price' => 'pitch_price_from', 'unit' => 'pitch_price_unit', 'golf_fallback' => true, 'sub' => 'Short courses' ),
		'footgolf' => array( 'label' => 'Footgolf', 'slug' => 'footgolf', 'old_slugs' => array( 'footgolf-adventure-golf' ), 'plural' => 'footgolf venues', 'icon' => 'football', 'chip' => 'Footgolf', 'title' => 'Footgolf', 'one' => 'footgolf venue', 'many' => 'footgolf venues', 'stat' => 'footgolf', 'rank' => 4, 'schema' => 'SportsActivityLocation', 'marker' => 'f', 'price' => 'footgolf_price_from', 'unit' => 'footgolf_price_unit', 'sub' => 'Football meets golf' ),
		'crazy'    => array( 'label' => 'Crazy, mini and adventure golf', 'slug' => 'crazy-mini-adventure-golf', 'old_slugs' => array( 'crazy-mini-golf' ), 'plural' => 'crazy, mini and adventure golf venues', 'icon' => 'windmill', 'chip' => 'Crazy, mini and adventure golf', 'title' => 'Crazy & Adventure Golf', 'one' => 'crazy golf venue', 'many' => 'crazy golf venues', 'stat' => 'crazy golf', 'rank' => 5, 'schema' => 'SportsActivityLocation', 'marker' => 'c', 'price' => 'crazy_price_from', 'unit' => 'crazy_price_unit', 'sub' => 'Fun for all ages' ),
	),
	// Two or more kinds at once (sorted keys joined with ','): one heading phrase instead of "x and y".
	// 0.3.1: adventure golf is themed crazy / mini golf (not footgolf); "adventure golf" searches go to crazy golf only.
	'kind_combos' => array(
		'crazy,footgolf' => 'footgolf and crazy golf venues',
	),
	// Kind => yes/practice field values that tag it on save (dirs_kinds_sync()). field => values ('yes' for yes/no fields).
	'kind_sync' => array(
		'range'    => array( 'practice' => array( 'range_bays' ) ),    // range bays open to visitors ('range_members' never tags)
		'pitch'    => array( 'par3_course' => array( 'yes' ) ),        // 'yes' = open to visitors; 'members' never tags
		'footgolf' => array( 'footgolf' => array( 'yes' ) ),
		'crazy'    => array( 'adventure_golf' => array( 'yes' ) ),     // 0.3.1: adventure golf is crazy / mini golf
	),

	/* ---------------------------------------------------------------- types (GeoDirectory categories) */
	// Golf course types. URL key => array( label, category slug, plural phrase for headings, icon ). ?type=links or ?type=links,parkland
	// 0.3.0: "Par 3 / pitch and putt" is a kind now (?type=pitch still works: it is read as ?kind=pitch).
	'types'   => array(
		'parkland'  => array( 'Parkland', 'parkland', 'parkland courses', 'tree' ),
		'links'     => array( 'Links', 'links', 'links courses', 'wave' ),
		'heathland' => array( 'Heathland', 'heathland', 'heathland courses', 'leaf' ),
		'moorland'  => array( 'Moorland', 'moorland', 'moorland courses', 'hill' ),
		'downland'  => array( 'Downland', 'downland', 'downland courses', 'hill' ),
		'clifftop'  => array( 'Clifftop', 'clifftop', 'clifftop courses', 'wave' ),
	),

	/* ---------------------------------------------------------------- prices */
	// Price fields hold a plain number (45 or 45.00). 'headline' fields make "From £45" and the cheapest-first sort.
	'prices'  => array(
		'groups'      => array(
			'Visitor green fees' => array(
				// 0.2.0 (decision 8 Oct 2026): the researched figure is green_fee_from = the cheapest CURRENT-season PUBLIC
				// visitor green fee, shown as "from £X" with price_season and prices_checked. Members-only fees never go here.
				// Weekday / weekend / 9-hole / twilight / junior figures are no longer researched (they go in price_notes);
				// the columns stay so older rows, the twilight filter and the tests keep working.
				// 0.3.4: label of the "from" fee in the venue fee table; cards and descriptions show what it covers
				// (fields.fee_covers, "weekday, 18 holes") instead of repeating this label.
				'green_fee_from'     => 'Cheapest visitor green fee',
				'green_fee_weekday'  => '18 holes, weekday',
				'green_fee_weekend'  => '18 holes, weekend',
				'green_fee_9'        => '9 holes',
				'green_fee_twilight' => 'Twilight',
				'green_fee_junior'   => 'Junior',
			),
		),
		'headline'    => array( 'green_fee_from', 'green_fee_weekday', 'green_fee_weekend', 'green_fee_9' ),
		// 0.2.0: each course at a multi-course venue has its own price. One line per course: "Course name | 95 | season"
		// (season optional). Shown as a "By course" table; the venue's own green_fee_from is the cheapest of them.
		'subunit_field' => 'course_fees',
		'subunit_group' => 'By course (from)',
		'from_label'  => 'Green fee from',
		'sort_label'  => 'Cheapest green fee',
		// 0.3.0: non-golf kinds (config kinds.*.price / unit): "From £6 (50 balls)" on cards, own group on the venue page.
		'kind_group'      => 'Activity prices (from)',
		'kind_from_label' => 'From',
		'kind_sort_label' => 'Cheapest first',
		'max_sane'    => 1000,                     // values above this are treated as typos and ignored
	),

	/* ---------------------------------------------------------------- filters */
	// URL parameter => definition. 'ui': select | toggle | checks. 'rule' is one of:
	//   category (uses 'types'), equals, in (option => list of stored values), findinset, like, nonempty,
	//   yes (option key = column, stored 'yes'), price_band (headline min between [min, max]), price_max, booking.
	// 'qual' is the heading phrase ("golf courses with a driving range"); options can carry their own qual.
	// 'indexable' => true lets a page with ONLY this one filter (plus a place) be indexed; everything else is noindex.
	// 0.3.0: 'kinds' => list of kind keys the filter applies to. On a page of other kinds only (a crazy golf page) the
	// filter is not offered (an active value still applies and shows as a removable chip). No 'kinds' = every kind.
	'filters' => array(
		'kind'     => array( 'label' => 'What to play', 'ui' => 'checks', 'rule' => 'category', 'set' => 'kinds', 'indexable' => true ),
		'type'     => array( 'label' => 'Course type', 'ui' => 'checks', 'rule' => 'category', 'indexable' => true, 'kinds' => array( 'golf' ) ),
		'access'   => array(
			'label' => 'Visitors', 'ui' => 'select', 'rule' => 'in', 'field' => 'access_type', 'any' => 'Any',
			'options' => array(
				'welcome' => array( 'Visitors welcome', array( 'visitors_welcome', 'pay_and_play' ), 'that welcome visitors' ),
				'payplay' => array( 'Pay and play', array( 'pay_and_play' ), 'with pay and play' ),
			),
			'indexable' => true,
			'kinds'     => array( 'golf', 'pitch' ),
		),
		'holes'    => array(
			'label' => 'Holes', 'ui' => 'select', 'rule' => 'findinset', 'field' => 'holes', 'any' => 'Any',
			'options' => array( '9' => array( '9 holes', null, 'with 9 holes' ), '18' => array( '18 holes', null, 'with 18 holes' ) ),
			'indexable' => true,
			'kinds'     => array( 'golf', 'pitch', 'footgolf' ), // 0.3.2: not on crazy golf pages (hole counts there are not 9 / 18)
		),
		'fee'      => array(
			'label' => 'Green fee', 'ui' => 'select', 'rule' => 'price_band', 'any' => 'Any price',
			'options' => array(
				'u30'   => array( 'Under £30', array( 0, 29.99 ), 'with green fees under £30' ),
				'30-60' => array( '£30 to £60', array( 30, 60 ), 'with green fees of £30 to £60' ),
				'60-100'=> array( '£60 to £100', array( 60.01, 100 ), 'with green fees of £60 to £100' ),
				'100p'  => array( 'Over £100', array( 100.01, 99999 ), 'with green fees over £100' ),
			),
			'kinds' => array( 'golf' ),
		),
		'nocert'   => array( 'label' => 'No handicap certificate needed', 'ui' => 'toggle', 'rule' => 'in', 'field' => 'handicap_certificate', 'values' => array( 'not_required' ), 'qual' => 'with no handicap certificate needed', 'chip' => 'No handicap certificate', 'kinds' => array( 'golf' ) ),
		'twilight' => array( 'label' => 'Twilight rates', 'ui' => 'toggle', 'rule' => 'nonempty', 'field' => 'green_fee_twilight', 'qual' => 'with twilight rates', 'chip' => 'Twilight rates', 'kinds' => array( 'golf' ) ),
		// 0.3.2: society / group packages published by the club (society_deals not empty). Winter rates: no own field yet
		// (they live in price_notes / price_season text), so no filter until a structured field exists.
		'society'  => array( 'label' => 'Society deals', 'ui' => 'toggle', 'rule' => 'nonempty', 'field' => 'society_deals', 'qual' => 'with society deals', 'chip' => 'Society deals', 'kinds' => array( 'golf', 'pitch' ) ),
		'book'     => array( 'label' => 'Book online', 'ui' => 'toggle', 'rule' => 'booking', 'qual' => 'you can book online', 'chip' => 'Book online' ),
		'fac'      => array(
			'label' => 'Facilities', 'ui' => 'checks', 'rule' => 'yes',
			'options' => array(
				// 0.2.0: index 3 = array( merged multiselect column, values ) - hire and practice are single fields now
				// (decision 8 Oct 2026). The option keys (URLs, typed searches) are unchanged. An old yes/no column of the
				// same name still counts if a site has one.
				'driving_range' => array( 'Driving range', null, 'driving range', array( 'practice', array( 'range_bays' ) ) ),
				'buggy_hire'    => array( 'Buggy hire', null, 'buggy hire', array( 'hire', array( 'buggies', 'buggies_conditions' ) ) ),
				'club_hire'     => array( 'Club hire', null, 'club hire', array( 'hire', array( 'clubs' ) ) ),
				'practice_area' => array( 'Practice area', null, 'practice area', array( 'practice', array( 'practice_ground', 'short_game' ) ) ),
				'pro_shop'      => array( 'Pro shop', null, 'pro shop' ),
				'lessons'       => array( 'Lessons', null, 'lessons' ),
				'bar_food'      => array( 'Bar / food', null, 'bar and food' ),
				// 0.3.32: kept so old ?fac=accommodation links still work ("any place to stay": the old yes field OR any
				// stays tag). Its tick box is not shown any more; the 'stay' group below replaces it.
				'accommodation' => array( 'Places to stay', null, 'places to stay', array( 'stays', array( 'hotel', 'lodges', 'stayplay', 'spa' ) ) ),
				'par3_course'   => array( 'Par 3 / academy course', null, 'a par 3 or academy course' ),
				// 0.3.2: these two point at the venue kinds (index 3 '@kind'), so "golf courses with footgolf / crazy golf too"
				// matches every listing tagged into that kind, as well as a 'yes' in the old facility column.
				'footgolf'      => array( 'Footgolf', null, 'footgolf', array( '@kind', 'footgolf' ) ),
				'adventure_golf'=> array( 'Crazy, mini or adventure golf', null, 'crazy or mini golf', array( '@kind', 'crazy' ) ),
				'simulators'    => array( 'Golf simulators', null, 'golf simulators' ),
			),
			'indexable' => true,
			'kinds'     => array( 'golf', 'pitch', 'range' ),
			'hide_options' => array( 'accommodation' ), // 0.3.32: URL-only option (see 'stay')
		),
		// 0.3.32 (Carp stays lesson, approved by Damon 21 Oct 2026): places to stay ON SITE, from the club's own site only
		// (field 'stays'). Never nearby / partner hotels or group-wide copy. Options with no venue in the current list
		// are hidden ('counts'); the group is hidden when every option is 0.
		'stay'     => array(
			'label' => 'Places to stay', 'ui' => 'checks', 'rule' => 'yes', 'counts' => true,
			'options' => array(
				'hotel'    => array( 'On-site hotel', null, 'an on-site hotel', array( 'stays', array( 'hotel' ) ) ),
				'lodges'   => array( 'Lodges & cottages', null, 'lodges or cottages', array( 'stays', array( 'lodges' ) ) ),
				'stayplay' => array( 'Stay & play', null, 'stay and play', array( 'stays', array( 'stayplay' ) ) ),
				'spa'      => array( 'Spa', null, 'a spa', array( 'stays', array( 'spa' ) ) ),
			),
			'note'      => 'On site only, as the club says. Nearby or partner hotels don’t count.',
			'indexable' => true,
			'kinds'     => array( 'golf', 'pitch', 'range' ),
		),
	),

	/* ---------------------------------------------------------------- status badge */
	// access field value => array( css modifier, short label, longer title ). Modifiers: open | book | partial | members | closed
	// A closure found in the text ('closures' below) always wins and shows "Closed" / "Partly closed".
	'status'  => array(
		'visitors_welcome'   => array( 'open', 'Visitors welcome', 'Visitors welcome: check tee times with the club' ),
		'pay_and_play'       => array( 'open', 'Pay and play', 'Pay and play: no membership needed' ),
		'visitors_some_days' => array( 'partial', 'Visitors some days', 'Visitors on set days or times only' ),
		'members_guests'     => array( 'members', 'Members and guests', 'Members and their guests only' ),
		'members_only'       => array( 'members', 'Members only', 'Members only: the club does not publish visitor access' ),
		// 0.2.0 (decision 8 Oct 2026): golf open only to the hotel's or holiday park's own guests
		'guests_only'        => array( 'members', 'Guests only', 'Hotel or holiday-park guests only' ),
	),
	// Explicit closures from the course_status field (fields.status): value => array( chip, sentence shown on the page ).
	'course_status' => array(
		'temporarily_closed' => array( 'Temporarily closed', 'The club says the course is temporarily closed.' ),
		'permanently_closed' => array( 'Permanently closed', 'The course has closed permanently.' ),
	),
	'closures' => array(
		// Regex (case-insensitive) on the description, price notes and opening hours that means "closed now".
		'full'    => 'permanently closed|closed (until further notice|for the (winter|season))|course (is )?closed\b',
		'partial' => '(\d+|front|back) (nine|holes?) closed|(course|holes?) (temporarily )?closed for',
		// 0.3.9 (9 Oct 2026): a timed or recurring closure in a price note or opening hours is a schedule, not a closure:
		// "Course closed on racedays", "closed Sundays 8am-11.30am", "course closed for competitions Wed 10am-2pm".
		// Sentences matching this are ignored, unless they also say permanently / until further notice / for the season.
		'schedule' => 'closed\s+(on\s+)?(race ?days|race meetings|match ?days|event days|competition days|(mon|tues|wednes|thurs|fri|satur|sun)days?\b|(mon|tue|tues|wed|thu|thur|thurs|fri|sat|sun)\b|week ?ends|bank holidays|christmas day|boxing day|mornings?|afternoons?|evenings?)|closed\s+(for|during)\s+(member(s\'?)?\s+|club\s+|the\s+)?(competitions?|matches|match play|events?|tournaments?|race ?days|race meetings|shotgun starts?|society days)|closed\s+(from\s+|between\s+)?\d{1,2}([:.]\d\d)?\s*(am|pm)',
		// 0.3.9: a named part of the venue closed ("9-hole Fun Course closed until further notice") is a partial closure,
		// checked before 'full' so the main course stays open.
		'subunit' => '(\d+[- ]hole|fun|par[- ]?3|short|academy|pitch and putt|practice|adventure|crazy|mini|foot ?golf) (course|golf|area|range)s? (is |are )?(temporarily )?closed',
	),

	/* ---------------------------------------------------------------- venue page */
	'venue'   => array(
		'jsonld_type'   => 'GolfCourse',              // schema.org type (SportsActivityLocation for most others)
		// pin_source values that unlock the Directions button. 0.2.1 (decided 8 Oct 2026, Damon may object): 'os_access_point'
		// (OS Open Greenspace vehicle entrance, cross-checked against the club's official postcode) unlocks it too.
		// 0.3.6 (decided 8 Oct 2026, Damon may object): 'sportni_checked' (Sport NI Active Places NI point, OGL, checked
		// against the club's official address and OSNI Open Data) is HIGH confidence too, for Northern Ireland only.
		'pin_confirmed' => array( 'official_site', 'official_map', 'owner', 'os_access_point', 'sportni_checked' ),
		// Sources that only count in some countries (a Sport NI point outside Northern Ireland, or an OS Great Britain
		// access point in Northern Ireland, is a data error and is treated as unchecked there).
		'pin_country_only' => array(
			'sportni_checked' => array( 'Northern Ireland' ),
			'os_access_point' => array( 'England', 'Scotland', 'Wales' ),
		),
		// 0.3.6: in these countries a pin is shown at all (maps, nearby map, Directions) only when it is confirmed above;
		// medium / low / unchecked pins stay hidden. Elsewhere an approximate pin shows with "Pin position is approximate".
		'pin_strict_countries' => array( 'Northern Ireland' ),
		// 0.3.7 (decided 8 Oct 2026, Damon may object): what a confirmed pin says, per pin_source. Approximate pins say
		// "Pin position is approximate, so we don’t give map directions."
		'pin_notes'     => array(
			'official_site'   => 'Pin checked against the club’s address.',
			'official_map'    => 'Pin taken from the club’s own map.',
			'owner'           => 'Pin position confirmed by the club.',
			'os_access_point' => 'Pin at the course entrance (Ordnance Survey open data).',
			'sportni_checked' => 'Pin from Sport NI open data, checked against the club’s address.',
		),
		// 0.3.7: "Nearby" stays on the same landmass (inc/landmass.php: NI, GB mainland, each island group) and within
		// this many miles (straight line); fewer than nearby_min left = a "More in <county>" link instead of padding.
		'nearby_max_miles' => 30,
		'nearby_count'     => 8, // 0.3.74: closest courses shown on a course page (two rows of four)
		'nearby_min'       => 3,
		'strip'         => array(                     // short facts under the title: field => format ('%s' = value)
			'holes'  => '%s holes',
			'par'    => 'Par %s',
		),
		'chips'         => array(                     // field => value => array( label, colour g|y|n|bk )
			'handicap_certificate' => array(
				'not_required' => array( 'No handicap certificate needed', 'g' ),
				'required'     => array( 'Handicap certificate needed', 'y' ),
				'weekends'     => array( 'Handicap certificate at weekends', 'y' ),
			),
		),
		'facts'         => array(                     // "Key facts" list: field => array( label, icon[, short format] )
			'holes'       => array( 'Holes', 'flag', '%s' ),
			'par'         => array( 'Par', 'flag', '%s' ),
			'yardage'     => array( 'Length', 'ruler', '%s yards' ),
			'handicap_limit' => array( 'Maximum handicap', 'card', '%s' ),
			'dress_code'  => array( 'Dress code', 'shirt' ),
			'visitor_times' => array( 'Visitor times', 'clock' ),
			// 0.3.1: from the club's own scorecard / course page only (several tees: "71.2 (white), 69.8 (yellow)").
			'course_rating' => array( 'Course rating', 'flag', '%s' ), // 0.3.3: short value (no sentence full stop)
			'slope_rating'  => array( 'Slope rating', 'flag', '%s' ),
			'society_deals' => array( 'Societies and groups', 'club' ), // in the club's words, with its date
		),
		'onsite'        => array(                     // "On site" yes/no rows: field => label (value 'yes' / 'no' / '' unknown; 'members' = members only)
			'pro_shop'      => 'Pro shop',
			'lessons'       => 'Lessons',
			'bar_food'      => 'Bar / food',
			'accommodation' => 'Places to stay', // 0.3.32: hidden when the 'stays' field has tags (shown there instead)
			'disabled_access' => 'Disabled access',
			'par3_course'   => 'Par 3 / academy course',
			'footgolf'      => 'Footgolf',
			'adventure_golf'=> 'Crazy, mini or adventure golf', // 0.3.2: adventure golf = themed crazy / mini golf
			'simulators'    => 'Golf simulators',
		),
		// 0.2.0: merged multiselect fields shown in "On site": field => value => label, or array( label, notes field ).
		// Hire = buggies / trolleys / clubs in one field; practice = range bays / practice ground / short-game area.
		'onsite_multi'  => array(
			// 0.3.32: on-site stays (official site only); the source URL and date live in stays_source (admin).
			'stays'    => array(
				'hotel'    => 'On-site hotel',
				'lodges'   => 'Lodges & cottages',
				'stayplay' => 'Stay & play',
				'spa'      => 'Spa',
			),
			'hire'     => array(
				'buggies'            => 'Buggy hire',
				'buggies_conditions' => array( 'Buggy hire, with conditions', 'hire_notes' ), // medical certificate, permit, member driver
				'trolleys'           => 'Trolley hire',
				'clubs'              => 'Club hire',
			),
			'practice' => array(
				'range_bays'      => 'Driving range',
				'range_members'   => 'Driving range (members only)', // 0.3.1: shown, never tags the range kind
				'practice_ground' => 'Practice ground',
				'short_game'      => 'Short-game area',
			),
		),
		// 0.3.0: golf-only fields (Key facts, strip, chips, Compare): shown only when the listing is a golf course (kind
		// 'golf'), never on a range / pitch and putt / footgolf / crazy golf listing.
		'golf_only'     => array( 'par', 'yardage', 'handicap_limit', 'handicap_certificate', 'dress_code', 'visitor_times', 'course_rating', 'slope_rating' ),
		'rules_heading' => 'Visitor rules',
		// 0.2.0 (decision 8 Oct 2026, skill rule 10): unknown facts are simply hidden. No "not published yet" / "not yet
		// listed" line. Set true only to bring back the old list of missing fields (not recommended).
		'show_gaps'     => false,
	),

	/* ---------------------------------------------------------------- compare page */
	// Rows on /compare/: label => field, or a special key: '@price' (headline price), '@status', '@book', '@onsite'.
	'compare' => array(
		'Visitors'           => '@status',
		'Green fee from'     => '@price',
		'Weekday green fee'  => '@fee:green_fee_weekday',
		'Weekend green fee'  => '@fee:green_fee_weekend',
		'Twilight green fee' => '@fee:green_fee_twilight',
		'Visitor times'      => 'visitor_times',
		'Holes'              => 'holes',
		'Handicap certificate' => 'handicap_certificate',
		'Maximum handicap'   => 'handicap_limit',
		'Facilities'         => '@onsite',
		'Book online'        => '@book',
		'Places to stay'     => '@stays',
	),
	// 0.3.42: example links on the empty /compare/ page (post IDs, checked venues). Filled in below by ID.
	'compare_examples' => array(
		// 0.3.74 launch-set examples (first); the ones below come back on their own as their courses are published.
		'Lytham links: Royal Lytham & St Annes vs St Annes Old Links' => array( 19392, 19395 ),
		'Leeds: Moortown, Sand Moor, Cookridge Hall'                  => array( 20367, 19268, 20365 ),
		'Cheshire: Delamere Forest, Sandiway, Helsby'                 => array( 19474, 20198, 19476 ),
		'Merseyside links: Formby vs Royal Liverpool'                 => array( 20761, 19442 ),
		'St Andrews Links vs The Castle Course'                     => array( 20757, 20758 ),
		'Surrey heathland: West Hill, Worplesdon, Camberley Heath'   => array( 19058, 20520, 20500 ),
		'Kent: Wildernesse, Mid Kent, Knole Park'                    => array( 19035, 19020, 20836 ),
		'Hertfordshire: Moor Park, Porters Park, Ashridge'           => array( 18899, 18901, 20324 ),
	),

	/* ---------------------------------------------------------------- booking */
	// "Book online" shows ONLY for listings in 'allowlist' (post ID => exact URL that must also equal the booking_url
	// field). Add a row only after checking on the club's own website that the link is theirs. Ships empty.
	'booking' => array(
		'label'     => 'Book a tee time',
		'allowlist' => array(
			// 123 => 'https://www.example-golf-club.co.uk/visitors/book/',
		),
		// 0.2.0 (decision 8 Oct 2026): booking systems / hosts seen on clubs' OWN sites in the pilot
		// (/workspace/golf/pilot/booking-allowlist-suggested.csv). A host here is necessary, not sufficient: the button
		// still needs the exact URL found on the club's own site in 'allowlist' above. Host rules: 'example.com' matches
		// that host and its subdomains. A booking URL on the club's own website domain is always an allowed host.
		'hosts'     => array(
			// shared booking systems
			'brsgolf.com', 'intelligentgolf.co.uk', 'clubv1.com', 'chronogolf.com', 'golfmanager.com', 'teeitup.com',
			'gladstonego.cloud', 'bookedit.online', 'book.squareup.com',
			// venues' own booking engines (pilot)
			'book.thebelfry.com', 'book.forestofardenhotel.com', 'members.manningsheath.com', 'topgolf.com',
			'booking.carnoustie.com', 'book.celtic-collection.com', 'lundinladiesgolfclub.co.uk', 'castlerockgc.co.uk',
			// 0.3.9: moved here from the retired local mu-plugin dirs-local-preview.php. Plan decision 18:
			'e-s-p.com', 'yourgolfbooking.com', 'clubnet.golfgraffix.com', 'golf.chesfielddownsgolf.co.uk', 'book.mysimpleerb.com',
			'teetimes4you.com', 'masterscoreboard.co.uk',
			// plan decision 32:
			'windleshamgolf.clubhouseonline-e3.com', 'meongolf.theelitevenueselection.co.uk', 'golf.charthampark.com',
			// GolfNow is never a booking host (decisions 16, 32).
		),
		// 0.3.9: checked booking links written by the importer (scripts/data/import-listings.php): option holding
		// post ID => exact URL from the club's own site. Merged under 'allowlist' (config wins). GolfNow URLs are dropped.
		'vetted_option' => 'dirs_preview_booking_vetted',
		'providers' => array(                         // host fragment => note under the button
			'brsgolf.com'      => 'Booking is through BRS Golf, the club’s booking system.',
			'intelligentgolf'  => 'Booking is through intelligentgolf, the club’s booking system.',
			'clubv1.com'       => 'Booking is through ClubV1, the club’s booking system.',
			'chronogolf.com'   => 'Booking is through Chronogolf, the club’s booking system.',
			'golfmanager.com'  => 'Booking is through Golfmanager, the club’s booking system.',
			'teeitup.com'      => 'Booking is through TeeItUp, the club’s booking system.',
			'gladstonego.cloud'=> 'Booking is through the operator’s booking system.',
			'bookedit.online'  => 'Booking is through Bookedit, the venue’s booking system.',
			'squareup.com'     => 'Booking is through Square, the venue’s booking system.',
			'golfnow.co.uk'    => 'Booking is through GolfNow.',
		),
		'prices_label' => 'Prices and booking on the club’s website',
	),

	/* ---------------------------------------------------------------- affiliate / partner links (OFF) */
	// 0.2.0: built but switched OFF at launch (Damon: club-friendly booking, club's own link always first). When on, the
	// admin-only field 'partner_links' (one per line: "Partner name | URL | price seen | date seen") shows under the
	// club's own booking button as "Also bookable on", tagged Ad, rel="sponsored". Only hosts listed here are shown.
	// Partner prices are never used as green fees, in "from" prices or in filters. Turning this on needs Damon's yes,
	// the paid weather/map plans, and updated privacy/cookie pages (see research/booking-affiliates-brainstorm.md).
	'affiliate' => array(
		'enabled'  => false,
		'field'    => 'partner_links',
		'heading'  => 'Also bookable on',
		'ad_label' => 'Ad',
		'hosts'    => array(),                          // e.g. 'booking.com', 'expedia.co.uk' once a programme is joined
	),

	/* ---------------------------------------------------------------- weather */
	// 0.3.71: OFF for launch (Damon: launch without weather; Met Office can be added later). When enabled is
	// false, no forecast is fetched and no weather box, link or placeholder is shown on listings or the trip
	// planner (no dead UI). 'fallback' => 'metoffice' would show a plain Met Office forecast link while live
	// data is off; leave it '' so nothing is shown.
	// 0.3.41 trip planner. events stays false until Damon approves an official organiser source.
	'trip' => array( 'events' => false ),
	// 0.3.45: provider 'metoffice' = Met Office Weather DataHub (free 360 calls/day, commercial use OK, credit
	// "Powered by Met Office data"). Needs Damon's DataHub key in wp-config.php: define( 'DIRS_METOFFICE_KEY', '...' ).
	// Flip 'enabled' => true only once the key is in place and Damon says so. 'openmeteo' is non-commercial only.
	'weather' => array(
		'enabled'        => false,
		'provider'       => 'metoffice',
		'mo_daily_cap'   => 300,                      // stop outside calls below the 360/day free quota
		'fallback'       => '',
		'fallback_text'  => 'Met Office forecast near %s',
		'heading'        => 'Weather this week',
		'show_pressure'  => false,                    // barometric trend (useful for some outdoor activities)
		'show_wind'      => true,
		'pressure_note'  => '',
		'credit'         => 'Powered by Met Office data',
	),

	/* ---------------------------------------------------------------- maps (0.3.71) */
	// mode: 'osm-test' = OpenStreetMap's own tile server (fine for the local test site, not for a busy live site);
	//       'stadia'   = Stadia Maps (needs a key: define( 'DIRS_STADIA_KEY', '...' ) in wp-config.php, never commit it;
	//                    maps.stadia_key stays empty). If the mode is stadia but no key is set, the maps are hidden.
	//       'hidden'   = no map canvases; listing pages still show the address and a directions link.
	// Local default is osm-test. On launch, set this to 'hidden' unless Damon has bought a tile licence.
	'maps' => array(
		'mode'       => 'osm-test',
		'stadia_key' => '',
		'stadia_style' => 'osm_bright',           // tiles.stadiamaps.com style slug
		// 0.3.75: Stadia's free plan can authenticate by domain instead of a key (the domain is added in Stadia's
		// dashboard by Damon). true = 'stadia' mode works without DIRS_STADIA_KEY. Leave false until that is done.
		'stadia_domain_auth' => false,
	),

	/* ---------------------------------------------------------------- search */
	'search'  => array(
		// Typed phrase => array( filter, value ). "links golf near leeds" -> ?type=links + near Leeds.
		'intent'    => array(
			'links'            => array( 'type', 'links' ),
			'seaside'          => array( 'type', 'links' ),
			'parkland'         => array( 'type', 'parkland' ),
			'heathland'        => array( 'type', 'heathland' ),
			'moorland'         => array( 'type', 'moorland' ),
			'downland'         => array( 'type', 'downland' ),
			// 0.3.0: venue kinds (?kind=), with the usual spellings and slips (dirs_fz_norm: "&" = "and", "-" = space)
			'golf course'      => array( 'kind', 'golf' ),
			'golf courses'     => array( 'kind', 'golf' ),
			'par 3'            => array( 'kind', 'pitch' ),
			'par 3s'           => array( 'kind', 'pitch' ),
			'par3'             => array( 'kind', 'pitch' ),
			'par three'        => array( 'kind', 'pitch' ),
			'pitch and putt'   => array( 'kind', 'pitch' ),
			'pitch n putt'     => array( 'kind', 'pitch' ),
			'pitch an putt'    => array( 'kind', 'pitch' ),
			'pitch putt'       => array( 'kind', 'pitch' ),
			'pitchnputt'       => array( 'kind', 'pitch' ),
			'pitch and put'    => array( 'kind', 'pitch' ),
			'pitch n put'      => array( 'kind', 'pitch' ),
			'pich and putt'    => array( 'kind', 'pitch' ),
			'pitch and putts'  => array( 'kind', 'pitch' ),
			'par 3 course'     => array( 'kind', 'pitch' ),
			'par 3 courses'    => array( 'kind', 'pitch' ),
			'driving range'    => array( 'kind', 'range' ),
			'driving ranges'   => array( 'kind', 'range' ),
			'range'            => array( 'kind', 'range' ),
			'ranges'           => array( 'kind', 'range' ),
			'golf range'       => array( 'kind', 'range' ),
			'golf ranges'      => array( 'kind', 'range' ),
			'golf driving range' => array( 'kind', 'range' ),
			'practice range'   => array( 'kind', 'range' ),
			'drivingrange'     => array( 'kind', 'range' ),
			'drving range'     => array( 'kind', 'range' ),
			'drivng range'     => array( 'kind', 'range' ),
			'drivin range'     => array( 'kind', 'range' ),
			'driveing range'   => array( 'kind', 'range' ),
			'driving rang'     => array( 'kind', 'range' ),
			'driving renge'    => array( 'kind', 'range' ),
			'golf driving ranges' => array( 'kind', 'range' ),
			'driving rage'     => array( 'kind', 'range' ),
			'driving rnage'    => array( 'kind', 'range' ),
			'driving ragne'    => array( 'kind', 'range' ),
			'diving range'     => array( 'kind', 'range' ),
			'footgolf'         => array( 'kind', 'footgolf' ),
			'foot golf'        => array( 'kind', 'footgolf' ),
			'football golf'    => array( 'kind', 'footgolf' ),
			'footgolf course'  => array( 'kind', 'footgolf' ),
			'footgof'          => array( 'kind', 'footgolf' ),
			'fotgolf'          => array( 'kind', 'footgolf' ),
			'foot gold'        => array( 'kind', 'footgolf' ),
			'adventure golf'   => array( 'kind', 'crazy' ), // 0.3.1: adventure golf = themed crazy golf
			'adventure gold'   => array( 'kind', 'crazy' ),
			'adventure mini golf' => array( 'kind', 'crazy' ),
			'crazy golf'       => array( 'kind', 'crazy' ),
			'crazygolf'        => array( 'kind', 'crazy' ),
			'crazy gold'       => array( 'kind', 'crazy' ),
			'crazy golfs'      => array( 'kind', 'crazy' ),
			'crazey golf'      => array( 'kind', 'crazy' ),
			'crazy glof'       => array( 'kind', 'crazy' ),
			'mini golf'        => array( 'kind', 'crazy' ),
			'minigolf'         => array( 'kind', 'crazy' ),
			'mini gold'        => array( 'kind', 'crazy' ),
			'mini glof'        => array( 'kind', 'crazy' ),
			'miniature golf'   => array( 'kind', 'crazy' ),
			'minature golf'    => array( 'kind', 'crazy' ),
			'miniture golf'    => array( 'kind', 'crazy' ),
			'putt putt'        => array( 'kind', 'crazy' ),
			'putting course'   => array( 'kind', 'crazy' ),
			'pay and play'     => array( 'access', 'payplay' ),
			'visitors'         => array( 'access', 'welcome' ),
			'9 hole'           => array( 'holes', '9' ),
			'9 holes'          => array( 'holes', '9' ),
			'18 hole'          => array( 'holes', '18' ),
			'18 holes'         => array( 'holes', '18' ),
			'cheap'            => array( 'fee', 'u30' ),
			'no handicap'      => array( 'nocert', 'yes' ),
			'twilight'         => array( 'twilight', 'yes' ),
			'buggy'            => array( 'fac', 'buggy_hire' ),
			'buggies'          => array( 'fac', 'buggy_hire' ),
			'lessons'          => array( 'fac', 'lessons' ),
			'clifftop'         => array( 'type', 'clifftop' ),
			'simulator'        => array( 'fac', 'simulators' ),
			// 0.1.1: more of the ways people type the same filters (carp 1.5.50 intent coverage, golf words)
			'visitors welcome' => array( 'access', 'welcome' ),
			'visitors allowed' => array( 'access', 'welcome' ),
			'open to visitors' => array( 'access', 'welcome' ),
			'non members'      => array( 'access', 'welcome' ),
			'pay as you play'  => array( 'access', 'payplay' ),
			'no membership'    => array( 'access', 'payplay' ),
			'no membership needed' => array( 'access', 'payplay' ),
			'nine hole'        => array( 'holes', '9' ),
			'nine holes'       => array( 'holes', '9' ),
			'9 holer'          => array( 'holes', '9' ),
			'eighteen holes'   => array( 'holes', '18' ),
			'cheapest'         => array( 'fee', 'u30' ),
			'budget'           => array( 'fee', 'u30' ),
			'under 30'         => array( 'fee', 'u30' ),         // "under £30" (the £ sign is dropped when a query is read)
			'under 30 pounds'  => array( 'fee', 'u30' ),
			'less than 30'     => array( 'fee', 'u30' ),
			'30 or less'       => array( 'fee', 'u30' ),
			'30 or under'      => array( 'fee', 'u30' ),
			'no handicap certificate' => array( 'nocert', 'yes' ),
			'no handicap needed' => array( 'nocert', 'yes' ),
			'no certificate'   => array( 'nocert', 'yes' ),
			'twilight golf'    => array( 'twilight', 'yes' ),
			'twilight rates'   => array( 'twilight', 'yes' ),
			'book online'      => array( 'book', 'yes' ),
			'online booking'   => array( 'book', 'yes' ),
			'booking online'   => array( 'book', 'yes' ),
			'buggy hire'       => array( 'fac', 'buggy_hire' ),
			'club hire'        => array( 'fac', 'club_hire' ),
			'hire clubs'       => array( 'fac', 'club_hire' ),
			'pro shop'         => array( 'fac', 'pro_shop' ),
			'golf shop'        => array( 'fac', 'pro_shop' ),
			'lesson'           => array( 'fac', 'lessons' ),
			'golf lessons'     => array( 'fac', 'lessons' ),
			'coaching'         => array( 'fac', 'lessons' ),
			'practice area'    => array( 'fac', 'practice_area' ),
			'practice ground'  => array( 'fac', 'practice_area' ),
			'food'             => array( 'fac', 'bar_food' ),
			'restaurant'       => array( 'fac', 'bar_food' ),
			'cafe'             => array( 'fac', 'bar_food' ),
			'accommodation'    => array( 'fac', 'accommodation' ),
			'places to stay'   => array( 'fac', 'accommodation' ),
			'stay and play'    => array( 'stay', 'stayplay' ), // 0.3.32
			'stay & play'      => array( 'stay', 'stayplay' ),
			'golf breaks'      => array( 'stay', 'stayplay' ),
			'golf hotel'       => array( 'stay', 'hotel' ),
			'golf hotels'      => array( 'stay', 'hotel' ),
			'golf lodges'      => array( 'stay', 'lodges' ),
			'golf and spa'     => array( 'stay', 'spa' ),
			'spa hotel'        => array( 'stay', 'spa' ),
			'academy course'   => array( 'fac', 'par3_course' ),
			'simulators'       => array( 'fac', 'simulators' ),
			'golf simulator'   => array( 'fac', 'simulators' ),
			'indoor golf'      => array( 'fac', 'simulators' ),
			// 0.3.2: society / group deals (society_deals field)
			'society golf'     => array( 'society', 'yes' ),
			'golf society'     => array( 'society', 'yes' ),
			'golf societies'   => array( 'society', 'yes' ),
			'golf society deals' => array( 'society', 'yes' ),
			'society deals'    => array( 'society', 'yes' ),
			'society days'     => array( 'society', 'yes' ),
			'society day'      => array( 'society', 'yes' ),
			'society packages' => array( 'society', 'yes' ),
			'society'          => array( 'society', 'yes' ),
			'societies'        => array( 'society', 'yes' ),
		),
		// Words with no verified field to filter on: dropped from a typed search, never guessed (carp 'ign').
		'ignore'    => array( 'kids', 'kid', 'children', 'child', 'family', 'families', 'junior', 'juniors', 'ladies', 'seniors', 'beginner', 'beginners', 'free', 'dog friendly' ),
		// Words dropped from a typed search after the intent is read ("golf courses near me").
		'filler'    => array( 'golf', 'golfing', 'course', 'courses', 'club', 'clubs', 'gc', 'in', 'at', 'the', 'a', 'and', 'with', 'for', 'best', 'top', 'uk', 'venue', 'venues', 'spots', 'spot', 'united kingdom', 'britain', 'great britain', 'where to play', 'play', 'round of golf' ),
		// Extra words the typo corrector knows (besides listing names and places).
		'vocab'     => array( 'golf', 'links', 'parkland', 'heathland', 'moorland', 'downland', 'twilight', 'buggy', 'range', 'handicap', 'visitors', 'clifftop', 'footgolf', 'adventure', 'simulator', 'driving', 'pitch', 'putt', 'crazy', 'mini', 'minigolf', 'society' ),
		// Generic words in sub-unit names that must not match on their own ("Old Course" should not match every "Course").
		// 0.3.25 (Carp lesson): words that cannot bring in results on their own in a search of more than one word
		// ("haydock park golf club" = Haydock Park, not every park, golf or club). A query of only these words is left alone.
		'kw_generic'      => array( 'golf', 'club', 'clubs', 'course', 'courses', 'centre', 'center', 'park', 'range', 'ranges', 'driving', 'links', 'country', 'the', 'gc', 'g', 'c', 'and', 'of', 'at', 'in', 'near', 'resort', 'hotel', 'spa', 'academy', 'practice', 'municipal', 'public', 'pay', 'play', 'putting', 'pitch', 'putt', 'crazy', 'adventure', 'mini', 'footgolf', 'par', 'holes', 'hole', 'ltd', 'limited', 'royal', 'new', 'old', 'st', 'saint' ),
		'subunit_generic' => array( 'course', 'old', 'new', 'east', 'west', 'north', 'south', 'championship', 'academy', 'the', 'nine', 'holes' ),
		// Quick chips under the search box: array( label, query args )
		'chips'     => array(
			array( 'Visitors welcome', array( 'access' => 'welcome' ) ),
			array( 'Pay and play', array( 'access' => 'payplay' ) ),
			array( 'Under £30', array( 'fee' => 'u30' ) ),
			array( 'Links', array( 'type' => 'links' ) ),
			array( 'Driving ranges', array( 'kind' => array( 'range' ) ) ),
			array( 'Crazy golf', array( 'kind' => array( 'crazy' ) ) ),
		),
	),

	/* ---------------------------------------------------------------- home page */
	'home'    => array(
		// 0.3.74: "Featured areas" on the home page (county slug paths, launch counties); each also lists its
		// featured_towns strongest towns. A county with no published course is skipped.
		'featured_areas' => array( 'england/west-yorkshire', 'england/lancashire', 'england/greater-manchester', 'england/cheshire' ),
		// 0.3.75 (review: the flagship courses were only reachable by URL or search): a small "Famous courses" row under
		// Featured areas. Post IDs; a course that is not published is left out.
		'famous_courses' => array( 20757, 19442, 19392, 20861, 20761, 18918, 20367 ),
		'featured_towns' => 3,
		// Header pills after "Find a <noun>": array( label, query args ). Keep it to 2-3 on a phone.
		'nav'   => array(
			array( 'Visitors welcome', array( 'access' => 'welcome' ) ),
			array( 'Links', array( 'type' => 'links' ) ),
		),
		// Tiles: array( title, sub-line, query args, icon ). Counts are live (same SQL as the filters).
		'tiles' => array(
			array( 'Visitors welcome', 'Turn up or book a tee time', array( 'access' => 'welcome' ), 'flag' ),
			array( 'Links courses', 'Seaside golf', array( 'type' => 'links' ), 'wave' ),
			array( 'Under £30', 'Green fees under £30', array( 'fee' => 'u30' ), 'pound' ),
		),
		// 0.3.0: the venue kinds get their own row of tiles above these ("What do you want to play?", config 'kinds').
		'kinds_heading' => 'What do you want to play?',
		'kinds_sub'     => 'Live counts: a venue with several activities is counted under each one',
		// Stats line: array( label, query args ). 0.3.1 (decided 8 Oct, Damon may object): say what each count is; the total
		// ("places to play") shows first only when the site lists more than golf courses. Zero counts are left out.
		'stats' => array(
			array( 'golf and par 3 courses', array( 'kind' => array( 'golf', 'pitch' ) ) ), // 0.3.25: not "golf courses" (that card shows golf only)
			array( 'driving ranges', array( 'kind' => array( 'range' ) ) ),
			array( 'crazy golf', array( 'kind' => array( 'crazy' ) ) ),
		),
		'stats_total' => 'places to play',
	),

	/* ---------------------------------------------------------------- reviews */
	// 0.3.0 (Damon, 8 Oct 2026): reviews, ratings and visitor comments are UNDECIDED and must not be on the site.
	// false = no review form, no stars, comments closed everywhere (inc/reviews.php + scripts/setup/reviews-off.php).
	'reviews' => array(
		'enabled' => false,
	),

	/* ---------------------------------------------------------------- seo */
	'seo'     => array(
		'home_title' => '%s – UK golf courses, ranges, par 3 and more', // 0.3.25: one 'golf' only (the name), < 60 chars (0.3.47: 57)
		'title_max'  => 59, // 0.3.47 (Carp lesson 8): strictly under 60
		'desc_max'   => 150,
		'noindex_unreviewed' => true, // listings stay noindex (and out of the sitemap) until "Owner reviewed" is ticked
		// 0.3.26 (Carp lessons 18 Oct): the ONE sitemap (WordPress core, inc/indexing.php). robots.txt gets a single
		// "Sitemap:" line built from the current home URL + this path, so it follows the live domain after the switch-on.
		'sitemap_path' => '/wp-sitemap.xml',
		// 0.3.72: default Open Graph / Twitter share image (1200x630 PNG, built from our own crest).
		'og_image'     => 'assets/img/og-share.png',
		// 0.3.69: launch index gate (research/index-waves). OFF = every page noindex, as now. ON = wave-1
		// allowlist + home/country/county hubs with at least hub_min allowlisted courses + guides that already
		// pass guides.min. The QA script uses a localhost-only override; the committed switch stays false.
		// 0.3.71 launch: keep enabled=false and blog_public=0 until Damon says. The one-step "wave 1 on"
		// procedure (gate on + blog_public=1 + sitemap submit) is in /workspace/golf/launch/checklist.md
		// and docs/go-live.md; do not run it on this test site.
		// 0.3.74: the allowlist is the launch set (only those courses are published at all, see 'launch' below);
		// inc/data/wave1.csv (the earlier 400-course wave 1) is kept for reference.
		'index_gate' => array(
			'enabled'   => false,
			'home_only' => true, // 0.4.1 (Damon 28 Nov): only the home page is indexable; every other URL stays noindex (inc/index-gate.php)
			'wave_file' => 'inc/data/launch-set.csv',
			'hub_min'   => 5,
		),
	),

	/* ---------------------------------------------------------------- launch waves (0.3.74) */
	// Only the courses in set_file are published. Everything else is a draft marked _dirs_launch_hidden, so it is
	// out of every page, search, map, count, sitemap and REST response, and its URL is a 404. Apply / restore with
	// scripts/launch/launch-set.php (wp eval-file ... apply | restore-all | status); /workspace/golf/plan/launch-waves.md.
	'launch' => array(
		'set_file' => 'inc/data/launch-set.csv',
	),

	/* ---------------------------------------------------------------- AI search readiness (0.3.2) */
	// County / town pages: factual questions and answers from our own data (inc/ai-search.php), with FAQPage JSON-LD that
	// matches the visible text. None on thin pages (fewer than places.thin_page_min listings or fewer than min_questions).
	// 0.3.53: fee freshness report (scripts/qa/fee-freshness.php, report only, never changes a listing). A fee is "stale"
	// when its prices_checked date is older than stale_days. 183 days (about one season) is a PLACEHOLDER, not a decision: Damon to set it.
	'fees'    => array(
		'stale_days' => 183,
	),
	'faq'     => array(
		'enabled'       => true,
		'min_questions' => 2,
	),
	// Guide pages /guides/ and /guides/{slug}/ (inc/guides.php; rules from the carp write-up, /workspace/handover/guides.md).
	// A guide is a fixed rule on verified fields, using the same SQL as the /places/ filters; never AI-written prose.
	// Published only with at least 'min' qualifying listings (dated official-source check, open, not members / guests
	// only, a published price; 404 and left out of the index, sitemap and llms.txt otherwise). Never "best" in a title
	// (titles with it are refused). Every card shows the price and the month it was checked; every page has a short
	// factual intro and a "How this list is made" box with the rules and the order.
	// 'items': one-off guides, slug => array( title, args (filters), sort az|price|fact|dist, fact, near, claim, limit, min ).
	// 'templates': one guide per county / nation / big city (key => definition; {area} is replaced). 0.3.4.
	// 'live' => false keeps every TEMPLATE guide unpublished until real checked data is imported (decision 8 Oct 2026):
	// switch to true then. Tests preview them with the option dirs_guides_preview (scripts/qa/guides-test.php).
	'guides'  => array(
		'path'           => 'guides',
		'min'            => 5,
		'live'           => true, // 0.3.64 TEST site only: Damon's go-ahead via MR, 3 Nov 00:02 GMT (site stays noindex)
		'live_templates' => array( 'nine', 'cheapest' ), // only 9-hole pages and county cheapest guides
		'nine_index_min' => 25, // 0.3.65 (MR round 8): /9-hole-golf/ index only once 25+ county 9-hole pages are live
		'items'          => array(),
		'exclude_access' => array( 'members_only', 'members_guests', 'guests_only' ), // never in a guide
		'near_miles'     => 25,  // city guides: straight line from the town centre (OSM place node) to exact pins only
		'near_limit'     => 15,  // ... and the nearest 15
		// Big cities for the "near" guides. Centres come from inc/near.php (OpenStreetMap place nodes).
		'cities'         => array( 'London', 'Birmingham', 'Manchester', 'Leeds', 'Liverpool', 'Sheffield', 'Bristol', 'Newcastle upon Tyne', 'Nottingham', 'Leicester', 'Southampton', 'Brighton', 'Glasgow', 'Edinburgh', 'Aberdeen', 'Cardiff', 'Swansea', 'Belfast' ),
		'templates'      => array(
			'visitors' => array( 'per' => 'county', 'slug' => 'golf-courses-that-welcome-visitors-{area}', 'title' => 'Golf courses that welcome visitors in {area}', 'args' => array( 'kind' => array( 'golf' ), 'access' => 'welcome' ), 'sort' => 'price' ),
			'payplay'  => array( 'per' => 'county', 'slug' => 'pay-and-play-golf-{area}', 'title' => 'Pay and play golf in {area}', 'args' => array( 'kind' => array( 'golf' ), 'access' => 'payplay' ), 'sort' => 'price' ),
			'twilight' => array( 'per' => 'county', 'slug' => 'twilight-green-fees-{area}', 'title' => 'Twilight green fees in {area}', 'args' => array( 'kind' => array( 'golf' ) ), 'sort' => 'fact', 'fact' => 'green_fee_twilight', 'source_link' => true ), // 0.3.58: only twilight rates read on the club's own price list
			'under30'  => array( 'per' => 'county', 'slug' => 'green-fees-under-30-{area}', 'title' => 'Green fees under £30 in {area}', 'args' => array( 'kind' => array( 'golf' ), 'fee' => 'u30' ), 'sort' => 'price' ),
			// links (0.3.5, decided 8 Oct, Damon may object): the links course type AND fields.links_wording filled from the
			// club's own site with the word "links". A name / description match only puts a club on the review list
			// (scripts/qa/links-review.php), never in a guide.
			'links'    => array( 'per' => 'nation', 'slug' => 'links-golf-courses-{area}', 'title' => 'Links golf courses in {area}', 'args' => array( 'type' => 'links' ), 'sort' => 'price', 'claim' => 'links' ),
			// 0.3.54 (MR brief feature 2): filter landing pages for casual / beginner golfers, same rules as above
			// (guides.min listings, each with a dated official check and a published price; never live until guides.live).
			'nine'     => array( 'per' => 'county', 'slug' => '9-hole-golf-courses-{area}', 'title' => '9-hole golf courses in {area}', 'args' => array( 'kind' => array( 'golf' ), 'holes' => '9' ), 'sort' => 'az' ), // 0.3.64: A to Z, not price order (no 9-hole fee basis is re-checked, so nothing is ranked)
			'pitch'    => array( 'per' => 'county', 'slug' => 'par-3-pitch-and-putt-{area}', 'title' => 'Par 3 and pitch and putt in {area}', 'args' => array( 'kind' => array( 'pitch' ) ), 'sort' => 'price' ),
			// 0.3.58 (MR round 2): footgolf guides OFF (no county reaches the minimum; keep off until Damon says).
			// 'footgolf' => array( 'per' => 'county', 'slug' => 'footgolf-{area}', 'title' => 'Footgolf in {area}', 'args' => array( 'kind' => array( 'footgolf' ) ), 'sort' => 'price' ),
			// 0.3.55 (MR brief feature 3): county price guide, a DRAFT for Damon (off until guides.live, site noindex).
			// Only dated green fees read on the club's own price list; every row links that price page.
			'cheapest' => array( 'per' => 'county', 'slug' => 'cheapest-visitor-golf-{area}', 'title' => 'Cheapest visitor golf in {area}', 'args' => array( 'kind' => array( 'golf' ) ), 'sort' => 'fact', 'fact' => 'green_fee_from', 'source_link' => true, 'basis' => 'adult_weekday_18' ),
			'under20'  => array( 'per' => 'uk', 'slug' => 'golf-under-20', 'title' => 'Golf under £20', 'args' => array( 'kind' => array( 'golf' ) ), 'sort' => 'fact', 'fact' => 'green_fee_from', 'fact_max' => 19.99, 'source_link' => true, 'basis' => 'adult_weekday_18' ), // 0.3.58: national; dated fees read on the club's own price list only
			'beginner' => array( 'per' => 'county', 'slug' => 'beginner-friendly-golf-{area}', 'title' => 'Beginner-friendly golf in {area}', 'args' => array(), 'sort' => 'az', // MR round 3: official facts only
				'any'   => array( 'Pay and play (no membership needed), on the club’s own website' => array( 'kind' => array( 'golf' ), 'access' => 'payplay' ), 'No handicap certificate needed, on the club’s own website' => array( 'kind' => array( 'golf' ), 'nocert' => 'yes' ), 'Driving range open to visitors' => array( 'kind' => array( 'range' ) ) ),
				'rules' => array( 'A venue is listed if its own website shows at least one of: pay and play golf (no membership needed), no handicap certificate needed, or a driving range open to visitors.', 'Each fact comes from the venue’s own website and is dated on its listing.', 'Listed A to Z; no ratings or opinions. At least 5 venues are needed for a guide.' ) ),
			'golfnear' => array( 'per' => 'city', 'slug' => 'golf-courses-near-{area}', 'title' => 'Golf courses near {area}', 'args' => array( 'kind' => array( 'golf' ) ), 'sort' => 'dist' ),
			'rangenear'=> array( 'per' => 'city', 'slug' => 'driving-ranges-near-{area}', 'title' => 'Driving ranges near {area}', 'args' => array( 'kind' => array( 'range' ) ), 'sort' => 'dist' ),
			'crazynear'=> array( 'per' => 'city', 'slug' => 'crazy-golf-near-{area}', 'title' => 'Crazy golf near {area}', 'args' => array( 'kind' => array( 'crazy' ) ), 'sort' => 'dist' ),
		),
	),

	/* ---------------------------------------------------------------- groups */
	// Group hubs (inc/clubs.php): listings sharing fields.group + official website host, 2+ listings => /club/{slug}/.
	// Fill the review lists by hand only (each entry needs a reason you checked on an official source).
	'groups'  => array(
		'skip_posts'       => array(),   // post_id => reason it is left out of its group
		'skip_groups'      => array(),   // "host|normalised name" => reason (e.g. each course sold separately)
		'aliases'          => array(),   // normalised name => canonical normalised name (same group, two spellings)
		'exclude_owner'    => '~consortium|controlled by|leased|jointly~i', // owners never grouped
		'type_words'       => array( 'golf', 'country', 'g', 'c', 'cc', 'gc', 'gcc', 'resort', 'hotel', 'spa', 'links', 'course', 'courses', 'centre' ),
		'generic_words'    => array( 'hall', 'manor', 'house', 'castle', 'forest', 'heath', 'hill', 'hills', 'golf' ),
		'type_abbrevs'     => array( 'gc', 'gcc', 'cc', 'g&cc', 'gandcc', 'glc' ),
		'official_abbrevs' => array(),   // hub slug => array( 'abbr' ), only abbreviations the group uses on its own site
	),

	/* ---------------------------------------------------------------- places */
	// Country names as stored by GeoDirectory => slug, plus what a second-level area is called there.
	'places'  => array(
		'countries'       => array(
			'England'          => array( 'england', 'counties' ),
			'Wales'            => array( 'wales', 'counties' ),
			'Scotland'         => array( 'scotland', 'council areas' ),
			'Northern Ireland' => array( 'northern-ireland', 'counties' ),
		),
		'category_min'    => 5,                       // 0.3.58 (MR round 2): category archives (/golf/category/x/[place/]) need 5 open venues to be indexed / in the sitemap
		'thin_page_min'   => 3,                       // county / filter pages with fewer listings than this are noindex
		'town_index_min'  => 2,                       // 0.3.26 (Carp rule): town pages with fewer of their own venues are noindex, follow
		'tag_place_min'   => 5,                       // 0.3.26 (Carp rule): tag or category x county/town pages under this are noindex + out of the sitemap
		'town_near_miles' => 10,                      // 0.3.10 (0.3.34: 10, Carp lesson 2): town pages also list venues filed under other towns within this many miles
		'town_near_max'   => 0,                       // 0.3.34: 0 = count them all (intro)
		'town_near_show'  => 24,                      // 0.3.34: cards shown in the Near section (nearest first)
		'places_path'     => 'golf',                  // GeoDirectory archive slug (/golf/)
		'group_path'      => 'club',                  // group hub base (/club/{slug}/)
	),

	/* ---------------------------------------------------------------- reports (report a change) */
	'reports' => array(
		'types' => array(
			'prices'   => 'Green fees or prices',
			'visitors' => 'Visitor times or rules',
			'closed'   => 'Closed or temporarily closed',
			'contact'  => 'Website, phone or email',
			'location' => 'Map pin or address',
			'other'    => 'Something else',
		),
	),

	/* ---------------------------------------------------------------- data credits and legal */
	// 0.3.7: the LPS / OSNI line is LPS's required statement, with no year: three OSNI datasets were used (Gazetteer Place
	// Names, Gazetteer Streetnames, Largescale Boundaries Townlands; resources dated Oct-Nov 2025, townland file 2024), so no
	// single "(year)" can be stated (DATA-LICENCES.md).
	'credits' => array(
		'map'      => 'Map data © <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors (ODbL)',
		'postcode' => 'Contains OS data © Crown copyright and database right; contains Royal Mail data © Royal Mail copyright and database right; source: Office for National Statistics licensed under the <a href="https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/">Open Government Licence v3.0</a>',
		'places'   => 'Place names and town centres © OpenStreetMap contributors (ODbL); Northern Ireland place names and address checks (OSNI Open Data): Contains LPS Intellectual Property © Crown copyright and database right. This information is licensed under the terms of the Open Government Licence (<a href="https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/">OGL v3.0</a>)',
		'pins_ni'  => 'Northern Ireland map pins: contains Sport Northern Ireland Active Places NI data, licensed under the Open Government Licence (<a href="https://www.nationalarchives.gov.uk/doc/open-government-licence/version/3/">OGL v3.0</a>)',
		'nearby'   => 'Nearby towns from <a href="https://www.geonames.org/">GeoNames</a> (CC BY 4.0)', // 0.3.25 search field nearby_towns
		'weather'  => 'Powered by <a href="https://www.metoffice.gov.uk/services/data">Met Office data</a>', // 0.3.45 provider metoffice (shown only when weather is on)
	),
	'legal'   => array(
		// Footer links show only when the page exists AND is published. Placeholders in templates/ say "draft".
		'pages' => array( 'about' => 'About', 'contact' => 'Contact', 'privacy-policy' => 'Privacy', 'cookie-policy' => 'Cookie policy', 'terms-and-conditions' => 'Terms' ), // 0.4.9: cookie policy (test copy)
	),

	/* ---------------------------------------------------------------- 0.3.57 supply side (Venue Growth builder-ideas.md) */
	// 0.3.71: name, contact, sign-off and privacy wording live in the brand block above (one-place launch change).
	// Forms, badges and legal-page tokens read dirs_brand_*(). Photo licence text still uses the [GOLF NAME TBC]
	// token, which is replaced with brand.name when rendered.
	'supply'  => array(
		// Claim / suggest / photo emails are NEVER sent: they are appended to this log (outside the web root).
		'mail_log' => dirname( ABSPATH ) . '/mail/supply-mail.log',
		'claim_hours' => 48,         // verification link lifetime
		'photos'   => false,         // photo upload OFF by default (Damon: licence wording + whether clubs may upload pre-launch)
		'photo_max_mb' => 5,
		'photo_licence' => 'I confirm the club owns this photo or has the photographer\'s permission, and I give [GOLF NAME TBC] a free, non-exclusive licence to show it on the club\'s listing, credited as below. The club can ask for it to be removed at any time. [LICENCE WORDING TBC]',
		'free_mail' => array( 'gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.co.uk', 'outlook.com', 'live.com', 'live.co.uk', 'yahoo.com', 'yahoo.co.uk', 'icloud.com', 'me.com', 'aol.com', 'btinternet.com', 'sky.com', 'talktalk.net', 'virginmedia.com', 'gmx.com', 'protonmail.com', 'proton.me' ),
	),
);
