<?php
/**
 * Hand corrections to a race winner's name or time.
 *
 * The stats stores are replaced wholesale by their scrapers, so a fix typed
 * straight into arv_race_stats is gone on the next refresh. Corrections live
 * here instead, in their own option, and are laid over the stored stats every
 * time something reads them. A refresh rewrites the board's copy and never
 * touches this one, so a correction holds until a person removes it.
 *
 * Shape: stats key (board slug such as kilkenny_ridge-2025, or the archive
 * store's name|iso key) => distance label => division (men, women,
 * nonbinary) => array(
 *     name?, time?, note, user_id, user_login, at, board_name, board_time
 * ).
 *
 * Name and time are each optional, so a correction can fix just one half.
 * Finisher and starter counts are never touched.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARV_STATS_OVERRIDES_OPTION', 'arv_race_stats_overrides' );
define( 'ARV_STATS_OVERRIDES_NOTE_MAX', 200 );

/**
 * Every correction, keyed as above.
 *
 * @return array<string, array>
 */
function arv_stats_overrides_get() {
	$stored = get_option( ARV_STATS_OVERRIDES_OPTION, array() );

	return is_array( $stored ) ? $stored : array();
}

/**
 * The corrections for one stats key.
 *
 * @param string $key
 * @return array<string, array>
 */
function arv_stats_overrides_for( $key ) {
	$all = arv_stats_overrides_get();
	$key = (string) $key;

	return ( '' !== $key && isset( $all[ $key ] ) && is_array( $all[ $key ] ) ) ? $all[ $key ] : array();
}

/**
 * How distance labels are compared: trimmed and case-blind, so "25 Mile"
 * and "25 mile " are the same row.
 *
 * @param string $distance
 * @return string
 */
function arv_stats_override_distance_norm( $distance ) {
	return strtolower( trim( (string) $distance ) );
}

/**
 * Whether a time reads as H:MM:SS (hours may run past 9, as in 27:14:05).
 *
 * @param string $time
 * @return bool
 */
function arv_stats_override_valid_time( $time ) {
	return 1 === preg_match( '/^\d{1,3}:[0-5]\d:[0-5]\d$/', trim( (string) $time ) );
}

/**
 * The one correction for a key, distance and division, if there is one.
 *
 * @param string $key
 * @param string $distance
 * @param string $division
 * @return array|null
 */
function arv_stats_override_find( $key, $distance, $division ) {
	$want = arv_stats_override_distance_norm( $distance );

	foreach ( arv_stats_overrides_for( $key ) as $label => $divisions ) {
		if ( arv_stats_override_distance_norm( $label ) !== $want || ! is_array( $divisions ) ) {
			continue;
		}

		if ( isset( $divisions[ $division ] ) && is_array( $divisions[ $division ] ) ) {
			return $divisions[ $division ];
		}
	}

	return null;
}

/**
 * Save one correction.
 *
 * Callers check the user and nonce; this checks the shape. At least one of
 * name or time, a valid time if given, a note always, a known division.
 *
 * @param string $key
 * @param string $distance
 * @param string $division
 * @param array  $fields name, time, note, user_id, user_login, at, board_name, board_time.
 * @return true|string True, or a plain sentence saying what is wrong.
 */
function arv_stats_override_set( $key, $distance, $division, $fields ) {
	$key      = trim( (string) $key );
	$distance = trim( (string) $distance );
	$division = (string) $division;
	$fields   = (array) $fields;

	if ( '' === $key || '' === $distance ) {
		return 'Pick a race and a distance.';
	}

	if ( ! in_array( $division, arv_stats_divisions(), true ) ) {
		return 'Pick men, women or nonbinary.';
	}

	$name = isset( $fields['name'] ) ? trim( (string) $fields['name'] ) : '';
	$time = isset( $fields['time'] ) ? trim( (string) $fields['time'] ) : '';
	$note = isset( $fields['note'] ) ? trim( (string) $fields['note'] ) : '';

	if ( '' === $name && '' === $time ) {
		return 'Enter a corrected name, a corrected time, or both.';
	}

	if ( '' !== $time && ! arv_stats_override_valid_time( $time ) ) {
		return 'Time must look like H:MM:SS, for example 4:23:16.';
	}

	if ( '' === $note ) {
		return 'Add a short note saying why and where the correct value came from.';
	}

	$note_len = function_exists( 'mb_strlen' ) ? mb_strlen( $note ) : strlen( $note );
	if ( $note_len > ARV_STATS_OVERRIDES_NOTE_MAX ) {
		return 'Keep the note to ' . ARV_STATS_OVERRIDES_NOTE_MAX . ' characters or fewer.';
	}

	$row = array( 'note' => $note );

	if ( '' !== $name ) {
		$row['name'] = $name;
	}

	if ( '' !== $time ) {
		$row['time'] = $time;
	}

	$row['user_id']    = isset( $fields['user_id'] ) ? (int) $fields['user_id'] : 0;
	$row['user_login'] = isset( $fields['user_login'] ) ? (string) $fields['user_login'] : '';
	$row['at']         = isset( $fields['at'] ) ? (string) $fields['at'] : gmdate( 'c' );
	$row['board_name'] = isset( $fields['board_name'] ) ? (string) $fields['board_name'] : '';
	$row['board_time'] = isset( $fields['board_time'] ) ? (string) $fields['board_time'] : '';

	$all = arv_stats_overrides_get();

	if ( ! isset( $all[ $key ] ) || ! is_array( $all[ $key ] ) ) {
		$all[ $key ] = array();
	}

	// Reuse an existing label that differs only in case or spacing, so the
	// same distance never ends up under two keys.
	$label = $distance;
	foreach ( array_keys( $all[ $key ] ) as $existing ) {
		if ( arv_stats_override_distance_norm( $existing ) === arv_stats_override_distance_norm( $distance ) ) {
			$label = $existing;
			break;
		}
	}

	if ( ! isset( $all[ $key ][ $label ] ) || ! is_array( $all[ $key ][ $label ] ) ) {
		$all[ $key ][ $label ] = array();
	}

	$all[ $key ][ $label ][ $division ] = $row;

	update_option( ARV_STATS_OVERRIDES_OPTION, $all, false );

	return true;
}

/**
 * Remove one correction. The board's own value shows again on next read.
 *
 * @param string $key
 * @param string $distance
 * @param string $division
 * @return bool Whether anything was removed.
 */
function arv_stats_override_remove( $key, $distance, $division ) {
	$key  = (string) $key;
	$all  = arv_stats_overrides_get();
	$want = arv_stats_override_distance_norm( $distance );
	$hit  = false;

	if ( ! isset( $all[ $key ] ) || ! is_array( $all[ $key ] ) ) {
		return false;
	}

	foreach ( $all[ $key ] as $label => $divisions ) {
		if ( arv_stats_override_distance_norm( $label ) !== $want || ! isset( $divisions[ $division ] ) ) {
			continue;
		}

		unset( $all[ $key ][ $label ][ $division ] );
		$hit = true;

		if ( empty( $all[ $key ][ $label ] ) ) {
			unset( $all[ $key ][ $label ] );
		}
	}

	if ( empty( $all[ $key ] ) ) {
		unset( $all[ $key ] );
	}

	if ( $hit ) {
		update_option( ARV_STATS_OVERRIDES_OPTION, $all, false );
	}

	return $hit;
}

/**
 * Lay the corrections for one key over one stored entry.
 *
 * Name and time are merged onto the matching winners row. A division the
 * board did not report is added only when the correction carries both a
 * name and a time, the same both-halves rule the stores apply. Distances
 * the board does not have are not invented, and counts are left alone.
 *
 * @param string     $key
 * @param array|null $entry
 * @return array|null
 */
function arv_stats_apply_overrides( $key, $entry ) {
	if ( ! is_array( $entry ) || empty( $entry['winners'] ) || ! is_array( $entry['winners'] ) ) {
		return $entry;
	}

	$overrides = arv_stats_overrides_for( $key );

	if ( empty( $overrides ) ) {
		return $entry;
	}

	foreach ( $entry['winners'] as $i => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}

		$distance = isset( $row['distance'] ) ? $row['distance'] : '';

		foreach ( arv_stats_divisions() as $division ) {
			$o = arv_stats_override_find( $key, $distance, $division );

			if ( null === $o ) {
				continue;
			}

			$name = isset( $o['name'] ) ? trim( (string) $o['name'] ) : '';
			$time = isset( $o['time'] ) ? trim( (string) $o['time'] ) : '';

			if ( isset( $row[ $division ] ) && is_array( $row[ $division ] ) ) {
				if ( '' !== $name ) {
					$entry['winners'][ $i ][ $division ]['name'] = $name;
				}
				if ( '' !== $time ) {
					$entry['winners'][ $i ][ $division ]['time'] = $time;
				}
			} elseif ( '' !== $name && '' !== $time ) {
				$entry['winners'][ $i ][ $division ] = array(
					'name' => $name,
					'time' => $time,
				);
			}
		}
	}

	return $entry;
}
