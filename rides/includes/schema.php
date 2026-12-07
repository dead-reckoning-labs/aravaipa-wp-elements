<?php
/**
 * schema.org Event JSON-LD for rides event pages (0.1.12, job t2cf72).
 *
 * The page whose permalink path matches an event "url" in data/rides.json gets one
 * <script type="application/ld+json"> in wp_head. This does not depend on the
 * _rides_v2_layout meta, so pages still on the old layout get it too. Events
 * without a date print nothing (startDate is required), and neither do pages that
 * are sent noindex or that match no event.
 */

if ( ! defined( 'RIDES_DIR' ) ) {
	exit;
}

/**
 * Normalize a URL or path to a comparable path: lowercase, one trailing slash.
 *
 * @param string $url URL or path.
 * @return string
 */
function rides_schema_path( $url ) {
	$path = (string) parse_url( (string) $url, PHP_URL_PATH );
	$path = '/' . trim( strtolower( $path ), '/' );
	return '/' === $path ? '/' : $path . '/';
}

/**
 * The rides.json event whose url path matches $path, or null.
 *
 * @param string $path Request or permalink path.
 * @return array|null
 */
function rides_schema_event_for_path( $path ) {
	$want = rides_schema_path( $path );
	if ( '/' === $want ) {
		return null;
	}
	foreach ( rides_events( null, true ) as $e ) {
		if ( ! empty( $e['url'] ) && rides_schema_path( $e['url'] ) === $want ) {
			return $e;
		}
	}
	return null;
}

/**
 * Build the Event array for one ride, or null when it has no start date.
 *
 * @param array  $e    Event row from rides.json.
 * @param string $base Plugin base URL with trailing slash (for the hero image).
 * @return array|null
 */
function rides_schema_event( $e, $base = '' ) {
	$start = isset( $e['date'] ) ? (string) $e['date'] : '';
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ) {
		return null;
	}
	$end = ( isset( $e['end_date'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $e['end_date'] ) ) ? $e['end_date'] : $start;

	$status = 'https://schema.org/EventScheduled';
	$st     = isset( $e['status'] ) ? strtolower( (string) $e['status'] ) : '';
	if ( 'cancelled' === $st || 'canceled' === $st || ! empty( $e['cancelled'] ) ) {
		$status = 'https://schema.org/EventCancelled';
	} elseif ( 'postponed' === $st || ! empty( $e['postponed'] ) ) {
		$status = 'https://schema.org/EventPostponed';
	}

	$loc     = isset( $e['location'] ) && is_array( $e['location'] ) ? $e['location'] : array();
	$city    = isset( $loc['city'] ) ? trim( (string) $loc['city'] ) : '';
	$address = array( '@type' => 'PostalAddress', 'addressCountry' => 'US' );
	if ( '' !== $city ) {
		$parts = array_map( 'trim', explode( ',', $city ) );
		$state = count( $parts ) > 1 ? array_pop( $parts ) : '';
		$address['addressLocality'] = implode( ', ', $parts );
		if ( '' !== $state ) {
			$address['addressRegion'] = $state;
		}
	}
	$venue = isset( $loc['venue'] ) && '' !== trim( (string) $loc['venue'] ) ? trim( (string) $loc['venue'] ) : $city;

	$data = array(
		'@context'            => 'https://schema.org',
		'@type'               => 'SportsEvent',
		'name'                => (string) ( $e['name'] ?? '' ),
		'sport'               => 'Mountain biking',
		'startDate'           => $start,
		'endDate'             => $end,
		'eventStatus'         => $status,
		'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
		'location'            => array(
			'@type'   => 'Place',
			'name'    => $venue,
			'address' => $address,
		),
		'url'                 => (string) ( $e['url'] ?? '' ),
		'organizer'           => array(
			'@type' => 'Organization',
			'name'  => 'Aravaipa Running',
			'url'   => 'https://aravaiparunning.com',
		),
	);
	if ( ! empty( $e['hero'] ) && '' !== $base ) {
		$data['image'] = rtrim( $base, '/' ) . '/' . ltrim( (string) $e['hero'], '/' );
	}
	$reg = rides_schema_register_url( $e );
	if ( '' !== $reg ) {
		$data['offers'] = array(
			'@type'        => 'Offer',
			'url'          => $reg,
			'availability' => 'https://schema.org/InStock',
		);
	}
	return $data;
}

/**
 * Registration URL for a ride: first register link, else events_register. A link back to
 * the ride's own page is not a registration URL.
 *
 * @param array $e Event row.
 * @return string
 */
function rides_schema_register_url( $e ) {
	$cands = array();
	if ( ! empty( $e['register'] ) && is_array( $e['register'] ) ) {
		foreach ( $e['register'] as $r ) {
			$cands[] = is_array( $r ) ? ( $r['href'] ?? '' ) : (string) $r;
		}
	}
	$cands[] = (string) ( $e['events_register'] ?? '' );
	$own     = isset( $e['url'] ) ? rides_schema_path( $e['url'] ) : '';
	foreach ( $cands as $c ) {
		if ( preg_match( '#^https://#', $c ) && ! ( 0 === strpos( $c, 'https://aravaiparides.com/' ) && rides_schema_path( $c ) === $own ) ) {
			return $c;
		}
	}
	return '';
}

/**
 * The full <script> tag for an Event array.
 *
 * @param array $data Event array.
 * @return string
 */
function rides_schema_script( $data ) {
	$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;
	$json  = function_exists( 'wp_json_encode' ) ? wp_json_encode( $data, $flags ) : json_encode( $data, $flags );
	return $json ? '<script type="application/ld+json">' . $json . '</script>' . "\n" : '';
}

/**
 * True when the current page is sent noindex (our cleanup mu-plugin or any wp_robots filter).
 *
 * @return bool
 */
function rides_schema_noindex() {
	$id = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
	if ( $id && function_exists( 'arides_cleanup_hidden_ids' ) && in_array( $id, array_map( 'intval', arides_cleanup_hidden_ids() ), true ) ) {
		return true;
	}
	if ( function_exists( 'apply_filters' ) ) {
		$robots = apply_filters( 'wp_robots', array() );
		if ( ! empty( $robots['noindex'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * JSON-LD for the current request, or ''.
 *
 * @return string
 */
function rides_schema_current() {
	if ( ! is_singular() || rides_schema_noindex() ) {
		return '';
	}
	$e = null;
	$id = get_queried_object_id();
	if ( $id ) {
		$e = rides_schema_event_for_path( (string) get_permalink( $id ) );
	}
	if ( ! $e && isset( $_SERVER['REQUEST_URI'] ) ) {
		$e = rides_schema_event_for_path( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) );
	}
	if ( ! $e ) {
		return '';
	}
	$data = rides_schema_event( $e, plugins_url( '/', RIDES_DIR . '/aravaipa-rides.php' ) );
	return $data ? rides_schema_script( $data ) : '';
}

if ( function_exists( 'add_action' ) ) {
	add_action(
		'wp_head',
		function () {
			echo rides_schema_current(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON from wp_json_encode with JSON_HEX_TAG.
		},
		3
	);
}
