<?php
/**
 * Stored copies of event data, written by the Rides editor in wp-admin.
 *
 * Each event saved in the editor lives in its own option (autoload off):
 *   rides_event_<slug>  JSON string: {"event": {...events/<slug>.json...}, "row": {...rides.json row...},
 *                       "modified": unix time, "user": display name}
 * Plus two small index options:
 *   rides_stored_slugs  list of slugs that have a stored copy (so new events can be appended).
 *   rides_order         optional list of slugs giving the listing order.
 *
 * rides_data() asks rides_store_lookup() first. With no options saved, everything comes from the
 * shipped JSON files exactly as in 0.1.12.
 */

if ( ! defined( 'RIDES_DIR' ) ) {
	exit;
}

const RIDES_OPT_EVENT  = 'rides_event_';
const RIDES_OPT_SLUGS  = 'rides_stored_slugs';
const RIDES_OPT_ORDER  = 'rides_order';
const RIDES_OPT_DRAFT  = 'rides_draft_';

/**
 * Is a slug safe to use in a file name and an option name.
 *
 * @param mixed $slug Slug.
 * @return bool
 */
function rides_valid_slug( $slug ) {
	return is_string( $slug ) && (bool) preg_match( '/^[a-z0-9][a-z0-9-]{0,80}$/', $slug );
}

/**
 * Read a raw option, or a default when WordPress is not loaded (harness).
 *
 * @param string $key     Option name.
 * @param mixed  $default Default.
 * @return mixed
 */
function rides_store_get_option( $key, $default = null ) {
	if ( ! function_exists( 'get_option' ) ) {
		return $default;
	}
	return get_option( $key, $default );
}

/**
 * Decode a stored JSON option value into an array, or null.
 *
 * @param mixed $raw Option value.
 * @return array|null
 */
function rides_store_decode( $raw ) {
	if ( is_array( $raw ) ) {
		return $raw;
	}
	if ( ! is_string( $raw ) || '' === $raw ) {
		return null;
	}
	$d = json_decode( $raw, true );
	return is_array( $d ) ? $d : null;
}

/**
 * The published stored record for one event, or null.
 *
 * @param string $slug Event slug.
 * @return array|null { event: array, row: array, modified: int, user: string }
 */
function rides_store_published( $slug ) {
	if ( ! rides_valid_slug( $slug ) ) {
		return null;
	}
	$rec = rides_store_decode( rides_store_get_option( RIDES_OPT_EVENT . $slug, null ) );
	if ( ! $rec || ! isset( $rec['event'] ) || ! is_array( $rec['event'] ) ) {
		return null;
	}
	if ( ! isset( $rec['row'] ) || ! is_array( $rec['row'] ) ) {
		$rec['row'] = array();
	}
	return $rec;
}

/**
 * Slugs that have a stored copy.
 *
 * @return string[]
 */
function rides_store_slugs() {
	$s = rides_store_get_option( RIDES_OPT_SLUGS, array() );
	$s = is_array( $s ) ? $s : ( rides_store_decode( $s ) ?? array() );
	return array_values( array_unique( array_filter( $s, 'rides_valid_slug' ) ) );
}

/**
 * Optional listing order (list of slugs).
 *
 * @return string[]
 */
function rides_store_order() {
	$s = rides_store_get_option( RIDES_OPT_ORDER, array() );
	$s = is_array( $s ) ? $s : ( rides_store_decode( $s ) ?? array() );
	return array_values( array_unique( array_filter( $s, 'rides_valid_slug' ) ) );
}

/**
 * Read a shipped JSON file from rides/data.
 *
 * @param string $name File name without .json.
 * @return array
 */
function rides_data_file( $name ) {
	$file = RIDES_DIR . '/data/' . $name . '.json';
	if ( preg_match( '#^[a-z0-9/_-]+$#', $name ) && is_readable( $file ) ) {
		$decoded = json_decode( (string) file_get_contents( $file ), true );
		return is_array( $decoded ) ? $decoded : array();
	}
	return array();
}

/**
 * Merge stored rides.json rows into the shipped list.
 * A stored row replaces only the row with its slug; stored slugs not in the list are appended;
 * a stored order (if any) sorts listed slugs first, the rest keep their relative order.
 *
 * @param array $shipped Shipped rides.json.
 * @param array $records slug => stored record.
 * @param array $order   Slug order.
 * @return array
 */
function rides_store_merge_rows( $shipped, $records, $order ) {
	$has_wrap = isset( $shipped['events'] ) && is_array( $shipped['events'] );
	$rows     = $has_wrap ? $shipped['events'] : $shipped;
	$seen     = array();
	foreach ( $rows as $i => $row ) {
		$slug = is_array( $row ) && isset( $row['slug'] ) ? $row['slug'] : null;
		if ( null !== $slug && isset( $records[ $slug ] ) && ! empty( $records[ $slug ]['row'] ) ) {
			$rows[ $i ] = $records[ $slug ]['row'];
		}
		if ( null !== $slug ) {
			$seen[ $slug ] = true;
		}
	}
	foreach ( $records as $slug => $rec ) {
		if ( ! isset( $seen[ $slug ] ) && ! empty( $rec['row'] ) ) {
			$rows[] = $rec['row'];
		}
	}
	if ( $order ) {
		$rank = array_flip( $order );
		$keyed = array();
		foreach ( array_values( $rows ) as $i => $row ) {
			$slug    = is_array( $row ) && isset( $row['slug'] ) ? $row['slug'] : '';
			$keyed[] = array( isset( $rank[ $slug ] ) ? $rank[ $slug ] : PHP_INT_MAX, $i, $row );
		}
		usort(
			$keyed,
			function ( $a, $b ) {
				return $a[0] <=> $b[0] ?: $a[1] <=> $b[1];
			}
		);
		$rows = array_map(
			function ( $k ) {
				return $k[2];
			},
			$keyed
		);
	}
	$rows = array_values( $rows );
	if ( $has_wrap ) {
		$shipped['events'] = $rows;
		return $shipped;
	}
	return $rows;
}

/**
 * Stored data for a rides_data() name, or null to use the shipped file.
 *
 * @param string $name 'rides' or 'events/<slug>'.
 * @return array|null
 */
function rides_store_lookup( $name ) {
	if ( ! function_exists( 'get_option' ) ) {
		return null;
	}
	if ( 'rides' === $name ) {
		$records = array();
		foreach ( rides_store_slugs() as $slug ) {
			$rec = rides_store_record_for_read( $slug );
			if ( $rec ) {
				$records[ $slug ] = $rec;
			}
		}
		$order = rides_store_order();
		if ( ! $records && ! $order ) {
			return null;
		}
		return rides_store_merge_rows( rides_data_file( 'rides' ), $records, $order );
	}
	if ( 0 === strpos( $name, 'events/' ) ) {
		$rec = rides_store_record_for_read( substr( $name, 7 ) );
		return $rec ? $rec['event'] : null;
	}
	return null;
}

/**
 * The record a page view should see for a slug. Filterable so preview can swap in the draft.
 *
 * @param string $slug Slug.
 * @return array|null
 */
function rides_store_record_for_read( $slug ) {
	$rec = rides_store_published( $slug );
	if ( function_exists( 'rides_store_preview_record' ) ) {
		$preview = rides_store_preview_record( $slug );
		if ( $preview ) {
			$rec = $preview;
		}
	}
	return $rec;
}

/**
 * Encode a record for storage.
 *
 * @param array $rec Record.
 * @return string
 */
function rides_store_encode( $rec ) {
	return (string) json_encode( $rec, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}

/**
 * Save a draft for one event after validation. Invalid input is never stored.
 *
 * @param string $slug  Slug the editor opened (must match the row slug).
 * @param mixed  $event Event data.
 * @param mixed  $row   rides.json row.
 * @param array  $who   { id: int, name: string }.
 * @return array Errors (field => message); empty on success.
 */
function rides_store_save_draft( $slug, $event, $row, $who = array() ) {
	$errors = rides_validate_event( $event, $row );
	if ( ! $errors && ( ! rides_valid_slug( $slug ) || ( $row['slug'] ?? '' ) !== $slug ) ) {
		$errors['row.slug'] = 'does not match the event being edited';
	}
	if ( $errors ) {
		return $errors;
	}
	$rec = array(
		'event'    => $event,
		'row'      => $row,
		'modified' => time(),
		'user_id'  => (int) ( $who['id'] ?? 0 ),
		'user'     => (string) ( $who['name'] ?? '' ),
	);
	update_option( RIDES_OPT_DRAFT . $slug, rides_store_encode( $rec ), false );
	return array();
}
