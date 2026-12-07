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
const RIDES_OPT_REVS   = 'rides_revs_';
const RIDES_REVS_KEEP  = 10;
const RIDES_OPT_DRAFTS = 'rides_draft_slugs';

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
		$slugs   = rides_store_slugs();
		if ( function_exists( 'rides_is_preview' ) && rides_is_preview() ) {
			$slugs = array_values( array_unique( array_merge( $slugs, rides_store_draft_slugs() ) ) );
		}
		foreach ( $slugs as $slug ) {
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
	$drafts = rides_store_draft_slugs();
	if ( ! in_array( $slug, $drafts, true ) ) {
		$drafts[] = $slug;
		update_option( RIDES_OPT_DRAFTS, $drafts, false );
	}
	return array();
}

/**
 * The saved draft for one event, or null.
 *
 * @param string $slug Slug.
 * @return array|null
 */
function rides_store_draft( $slug ) {
	if ( ! rides_valid_slug( $slug ) ) {
		return null;
	}
	$rec = rides_store_decode( rides_store_get_option( RIDES_OPT_DRAFT . $slug, null ) );
	return ( $rec && isset( $rec['event'], $rec['row'] ) && is_array( $rec['event'] ) && is_array( $rec['row'] ) ) ? $rec : null;
}

/**
 * On a request with a valid preview token, the draft replaces the published copy.
 *
 * @param string $slug Slug.
 * @return array|null
 */
function rides_store_preview_record( $slug ) {
	if ( ! function_exists( 'rides_is_preview' ) || ! rides_is_preview() ) {
		return null;
	}
	return rides_store_draft( $slug );
}

/**
 * The shipped copy of one event as a record, or null when the event has no shipped file.
 *
 * @param string $slug Slug.
 * @return array|null
 */
function rides_store_shipped_record( $slug ) {
	if ( ! rides_valid_slug( $slug ) || ! is_readable( RIDES_DIR . '/data/events/' . $slug . '.json' ) ) {
		return null;
	}
	$row     = array();
	$shipped = rides_data_file( 'rides' );
	foreach ( ( $shipped['events'] ?? $shipped ) as $r ) {
		if ( is_array( $r ) && ( $r['slug'] ?? '' ) === $slug ) {
			$row = $r;
		}
	}
	return array(
		'event'    => rides_data_file( 'events/' . $slug ),
		'row'      => $row,
		'modified' => 0,
		'user_id'  => 0,
		'user'     => 'Original version',
		'shipped'  => true,
	);
}

/**
 * Current live record: the stored copy, else the shipped one.
 *
 * @param string $slug Slug.
 * @return array|null
 */
function rides_store_live( $slug ) {
	$rec = rides_store_published( $slug );
	return $rec ? $rec : rides_store_shipped_record( $slug );
}

/**
 * Revisions for one event, newest first.
 *
 * @param string $slug Slug.
 * @return array[] Each { event, row, modified, user_id, user, replaced_at, replaced_by }.
 */
function rides_store_revisions( $slug ) {
	if ( ! rides_valid_slug( $slug ) ) {
		return array();
	}
	$revs = rides_store_decode( rides_store_get_option( RIDES_OPT_REVS . $slug, null ) );
	return is_array( $revs ) ? array_values( array_filter( $revs, 'is_array' ) ) : array();
}

/**
 * Push the current live copy onto the revisions list (newest first, capped).
 *
 * @param string $slug Slug.
 * @param array  $who  { id, name } of the person replacing it.
 */
function rides_store_push_revision( $slug, $who ) {
	$live = rides_store_live( $slug );
	if ( ! $live ) {
		return;
	}
	$live['replaced_at'] = time();
	$live['replaced_by'] = (string) ( $who['name'] ?? '' );
	$revs                = rides_store_revisions( $slug );
	array_unshift( $revs, $live );
	update_option( RIDES_OPT_REVS . $slug, rides_store_encode( array_slice( $revs, 0, RIDES_REVS_KEEP ) ), false );
}

/**
 * Make a record live for one event (the previous live copy becomes a revision).
 *
 * @param string $slug  Slug.
 * @param array  $event Event data.
 * @param array  $row   Row.
 * @param array  $who   { id, name }.
 * @return array Errors; empty on success.
 */
function rides_store_make_live( $slug, $event, $row, $who ) {
	$errors = rides_validate_event( $event, $row );
	if ( ! $errors && ( ! rides_valid_slug( $slug ) || ( $row['slug'] ?? '' ) !== $slug ) ) {
		$errors['row.slug'] = 'does not match the event being edited';
	}
	if ( $errors ) {
		return $errors;
	}
	rides_store_push_revision( $slug, $who );
	$rec = array(
		'event'    => $event,
		'row'      => $row,
		'modified' => time(),
		'user_id'  => (int) ( $who['id'] ?? 0 ),
		'user'     => (string) ( $who['name'] ?? '' ),
	);
	update_option( RIDES_OPT_EVENT . $slug, rides_store_encode( $rec ), false );
	$slugs = rides_store_slugs();
	if ( ! in_array( $slug, $slugs, true ) ) {
		$slugs[] = $slug;
		update_option( RIDES_OPT_SLUGS, $slugs, false );
	}
	rides_store_changed( $slug );
	return array();
}

/**
 * Publish the saved draft: it goes live exactly as entered (dates and status are never changed
 * here), last edited is stamped, the draft is cleared.
 *
 * @param string $slug Slug.
 * @param array  $who  { id, name }.
 * @return array Errors; empty on success.
 */
function rides_store_publish( $slug, $who ) {
	$draft = rides_store_draft( $slug );
	if ( ! $draft ) {
		return array( 'draft' => 'there is no saved draft to publish' );
	}
	$errors = rides_store_make_live( $slug, $draft['event'], $draft['row'], $who );
	if ( ! $errors ) {
		rides_store_discard_draft( $slug );
	}
	return $errors;
}

/**
 * Make one revision live again. The copy it replaces becomes a revision itself.
 *
 * @param string $slug  Slug.
 * @param int    $index Revision index (0 = newest).
 * @param array  $who   { id, name }.
 * @return array Errors; empty on success.
 */
function rides_store_restore( $slug, $index, $who ) {
	$revs = rides_store_revisions( $slug );
	if ( ! isset( $revs[ $index ] ) ) {
		return array( 'revision' => 'that version no longer exists' );
	}
	return rides_store_make_live( $slug, $revs[ $index ]['event'], $revs[ $index ]['row'], $who );
}

/**
 * Drop the stored copy so the shipped file shows again (the stored copy becomes a revision).
 *
 * @param string $slug Slug.
 * @param array  $who  { id, name }.
 * @return array Errors; empty on success.
 */
function rides_store_revert_shipped( $slug, $who ) {
	if ( ! rides_store_shipped_record( $slug ) ) {
		return array( 'revert' => 'this event has no original version to go back to' );
	}
	if ( ! rides_store_published( $slug ) ) {
		return array();
	}
	rides_store_push_revision( $slug, $who );
	delete_option( RIDES_OPT_EVENT . $slug );
	update_option( RIDES_OPT_SLUGS, array_values( array_diff( rides_store_slugs(), array( $slug ) ) ), false );
	rides_store_changed( $slug );
	return array();
}

/**
 * After live data changed: forget cached data and purge page caches.
 *
 * @param string $slug Slug.
 */
function rides_store_changed( $slug ) {
	if ( function_exists( 'rides_data_flush' ) ) {
		rides_data_flush();
	}
	if ( function_exists( 'rides_cache_purge' ) ) {
		rides_cache_purge( $slug );
	}
}

/**
 * Slugs that have a saved draft.
 *
 * @return string[]
 */
function rides_store_draft_slugs() {
	$s = rides_store_get_option( RIDES_OPT_DRAFTS, array() );
	$s = is_array( $s ) ? $s : array();
	return array_values( array_unique( array_filter( $s, 'rides_valid_slug' ) ) );
}

/**
 * Throw away the saved draft for one event.
 *
 * @param string $slug Slug.
 */
function rides_store_discard_draft( $slug ) {
	delete_option( RIDES_OPT_DRAFT . $slug );
	update_option( RIDES_OPT_DRAFTS, array_values( array_diff( rides_store_draft_slugs(), array( $slug ) ) ), false );
}
