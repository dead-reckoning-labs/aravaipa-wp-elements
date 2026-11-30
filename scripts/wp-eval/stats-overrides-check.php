<?php
/**
 * Read-only check that every winner correction survives a timing refresh.
 *
 * Not in the plugin zip (build.sh ships only what WordPress runs). Copy it
 * to the server and run it from the WordPress root with the plugin active:
 *
 *   wp eval-file /tmp/stats-overrides-check.php
 *   wp eval-file /tmp/stats-overrides-check.php kilkenny_ridge-2025 "25 Mile" men
 *
 * With no args it walks every saved correction (board slugs like
 * kilkenny_ridge-2025 and archive keys like "mesquite canyon trail runs|2010-03-20")
 * and prints, for each one, the board value and the value the results pages
 * show now. With args it checks that one edition, distance and division; if
 * nothing is saved there, a temporary correction is served from memory.
 *
 * Nothing is written. The refresh is real code (arv_stats_store_set() and
 * arv_archive_stats_store_set() with fresh copies of the current data) but
 * runs once against in-memory copies: pre_update_option_* hands the old
 * value back so WordPress skips the write, and pre_option_* serves the
 * captured value to readers for the rest of this script. Every filter is
 * removed before exit.
 *
 * Prints OVERRIDE SURVIVES REFRESH or FAIL per correction, then ALL OK and
 * exits 0, or exits 1 when any correction fails or stored data changed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arv_check_args = isset( $args ) && is_array( $args ) ? $args : array();

/**
 * The check itself, in a function so nothing leaks into WP-CLI's scope.
 *
 * @param array $args Optional key, distance, division.
 * @return bool Whether every correction survived.
 */
$arv_check = function ( $args ) {
	$board_raw   = arv_stats_store_get();
	$archive_raw = arv_archive_stats_store_get();
	$saved_all   = arv_stats_overrides_get();
	$temporary   = null;

	// Which corrections to check: [key, distance, division, override].
	$checks = array();

	if ( ! empty( $args ) ) {
		$key      = (string) $args[0];
		$distance = isset( $args[1] ) ? (string) $args[1] : '25 Mile';
		$division = isset( $args[2] ) ? (string) $args[2] : 'men';
		$saved    = arv_stats_override_find( $key, $distance, $division );

		if ( null === $saved ) {
			$saved     = array( 'time' => '0:00:01', 'note' => 'stats-overrides-check temporary, never saved' );
			$temporary = array( $key, $distance, $division, $saved );
		}
		$checks[] = array( $key, $distance, $division, $saved );
	} else {
		foreach ( $saved_all as $key => $distances ) {
			foreach ( (array) $distances as $distance => $divisions ) {
				foreach ( (array) $divisions as $division => $override ) {
					$checks[] = array( (string) $key, (string) $distance, (string) $division, (array) $override );
				}
			}
		}
	}

	if ( empty( $checks ) ) {
		echo "No corrections saved. Nothing to check.\n";
		return true;
	}

	$before_board   = get_option( ARV_STATS_OPTION, array() );
	$before_archive = get_option( ARV_ARCHIVE_STATS_OPTION, array() );

	// The value a reader sees for one correction, applied or raw.
	$read = function ( $key, $distance, $division, $apply ) use ( $archive_raw ) {
		$is_archive = false !== strpos( $key, '|' );

		if ( $is_archive ) {
			if ( $apply ) {
				$a     = isset( $archive_raw[ $key ] ) ? $archive_raw[ $key ] : array();
				$entry = arv_stats_for_row(
					array(
						'name' => isset( $a['name'] ) ? $a['name'] : '',
						'iso'  => isset( $a['iso'] ) ? $a['iso'] : '',
					)
				);
			} else {
				$arch  = arv_archive_stats_store_get();
				$entry = isset( $arch[ $key ] ) ? $arch[ $key ] : null;
			}
		} else {
			$entry = arv_stats_store_find( 'https://live.aravaiparunning.com/#/' . $key, $apply );
		}

		if ( ! is_array( $entry ) ) {
			return array( false, null );
		}

		foreach ( (array) ( isset( $entry['winners'] ) ? $entry['winners'] : array() ) as $row ) {
			if ( arv_stats_override_distance_norm( $row['distance'] ) === arv_stats_override_distance_norm( $distance ) ) {
				return array( true, isset( $row[ $division ] ) ? $row[ $division ] : null );
			}
		}

		return array( true, null );
	};

	// Serve a temporary correction from memory, never from the database.
	$serve_override = null;
	if ( null !== $temporary ) {
		$serve_override = function ( $pre ) use ( $saved_all, $temporary ) {
			$all = $saved_all;
			$all[ $temporary[0] ][ $temporary[1] ][ $temporary[2] ] = $temporary[3];
			return $all;
		};
		add_filter( 'pre_option_' . ARV_STATS_OVERRIDES_OPTION, $serve_override );
	}

	foreach ( $checks as $c ) {
		list( , $board_now ) = $read( $c[0], $c[1], $c[2], false );
		list( , $shown_now ) = $read( $c[0], $c[1], $c[2], true );
		echo 'Correction: ' . $c[0] . ' / ' . $c[1] . ' / ' . $c[2] . ( null !== $temporary ? ' (temporary in memory)' : '' ) . "\n";
		echo '  Board value: ' . wp_json_encode( $board_now ) . "\n";
		echo '  Shown now:   ' . wp_json_encode( $shown_now ) . "\n";
	}

	// One refresh of both stores, in memory.
	$captured = array();
	$filters  = array();
	foreach ( array( ARV_STATS_OPTION, ARV_ARCHIVE_STATS_OPTION ) as $opt ) {
		$filters[ $opt ] = array(
			'capture' => function ( $new, $old ) use ( &$captured, $opt ) {
				$captured[ $opt ] = $new;
				return $old; // Same value back: WordPress skips the write.
			},
			'serve'   => function ( $pre ) use ( &$captured, $opt ) {
				return array_key_exists( $opt, $captured ) ? $captured[ $opt ] : $pre;
			},
		);
		add_filter( 'pre_update_option_' . $opt, $filters[ $opt ]['capture'], 10, 2 );
		add_filter( 'pre_option_' . $opt, $filters[ $opt ]['serve'] );
	}

	$n_board   = arv_stats_store_set( array_values( $board_raw ) );
	$n_archive = arv_archive_stats_store_set( array_values( $archive_raw ) );
	echo 'Refresh ran in memory over ' . (int) $n_board . ' board and ' . (int) $n_archive . " archive editions\n";

	$all_ok = true;
	foreach ( $checks as $c ) {
		list( $found, $winner ) = $read( $c[0], $c[1], $c[2], true );
		$o  = $c[3];
		$ok = $found && is_array( $winner )
			&& ( ! isset( $o['name'] ) || $o['name'] === $winner['name'] )
			&& ( ! isset( $o['time'] ) || $o['time'] === $winner['time'] );

		echo '  After refresh ' . $c[0] . ' / ' . $c[1] . ' / ' . $c[2] . ': ' . wp_json_encode( $winner ) . "\n";
		if ( $ok ) {
			echo '  OVERRIDE SURVIVES REFRESH ' . $c[0] . ' / ' . $c[1] . ' / ' . $c[2] . "\n";
		} else {
			echo '  FAIL ' . $c[0] . ' / ' . $c[1] . ' / ' . $c[2] . ( $found ? ' correction not shown after refresh' : ' edition not found in the board or archive stats' ) . "\n";
		}
		$all_ok = $all_ok && $ok;
	}

	foreach ( $filters as $opt => $f ) {
		remove_filter( 'pre_option_' . $opt, $f['serve'] );
		remove_filter( 'pre_update_option_' . $opt, $f['capture'], 10 );
	}
	if ( null !== $serve_override ) {
		remove_filter( 'pre_option_' . ARV_STATS_OVERRIDES_OPTION, $serve_override );
	}

	$untouched = get_option( ARV_STATS_OPTION, array() ) === $before_board
		&& get_option( ARV_ARCHIVE_STATS_OPTION, array() ) === $before_archive;
	echo $untouched ? "Stored stats untouched\n" : "WARNING stored stats changed\n";

	$ok = $all_ok && $untouched;
	echo $ok ? "ALL OK\n" : "FAIL\n";

	return $ok;
};

if ( ! $arv_check( $arv_check_args ) ) {
	if ( class_exists( 'WP_CLI' ) ) {
		WP_CLI::halt( 1 );
	}
	$GLOBALS['ARV_CHECK_FAILED'] = true;
}
