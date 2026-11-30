<?php
/**
 * Read-only check that a winner correction survives a timing board refresh.
 *
 * Not in the plugin zip (build.sh ships only what WordPress runs). Copy it
 * to the server and run it from the WordPress root with the plugin active:
 *
 *   wp eval-file /tmp/stats-overrides-check.php
 *   wp eval-file /tmp/stats-overrides-check.php kilkenny_ridge-2025 "25 Mile" men
 *
 * Nothing is written. The refresh is real code (arv_stats_store_set() with
 * fresh board data for the edition) but runs against an in-memory copy:
 * pre_update_option_* hands the old value back so WordPress skips the write,
 * and pre_option_* serves the captured value to readers for the length of
 * this script. If the edition has no saved correction, a temporary one is
 * served from memory the same way. Every filter is removed before exit.
 *
 * Prints OVERRIDE SURVIVES REFRESH and exits 0 when the correction still
 * reads back after the refresh, OVERRIDE LOST and exits 1 when it does not.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$arv_check_args = isset( $args ) && is_array( $args ) ? $args : array();
$arv_check_key  = isset( $arv_check_args[0] ) ? (string) $arv_check_args[0] : 'kilkenny_ridge-2025';
$arv_check_dist = isset( $arv_check_args[1] ) ? (string) $arv_check_args[1] : '25 Mile';
$arv_check_div  = isset( $arv_check_args[2] ) ? (string) $arv_check_args[2] : 'men';

/**
 * The check itself, in a function so nothing leaks into WP-CLI's scope.
 *
 * @return bool Whether the correction survived.
 */
$arv_check = function ( $key, $distance, $division ) {
	$raw = arv_stats_store_get();

	if ( ! isset( $raw[ $key ] ) ) {
		echo "No board entry for $key\n";
		return false;
	}

	$before_option = get_option( ARV_STATS_OPTION, array() );
	$saved         = arv_stats_override_find( $key, $distance, $division );
	$temporary     = null === $saved;
	$override      = $temporary
		? array( 'time' => '0:00:01', 'note' => 'stats-overrides-check temporary, never saved' )
		: $saved;

	echo 'Edition: ' . $key . ' / ' . $distance . ' / ' . $division . "\n";
	echo 'Correction: ' . ( $temporary ? 'temporary in memory ' : 'saved ' ) . wp_json_encode( $override ) . "\n";

	// Serve the temporary correction from memory, never from the database.
	// Read before the filter goes on, so serving it cannot recurse.
	$all_saved      = arv_stats_overrides_get();
	$serve_override = function ( $pre ) use ( $all_saved, $key, $distance, $division, $override ) {
		$all = $all_saved;
		$all[ $key ][ $distance ][ $division ] = $override;
		return $all;
	};

	$captured = null;
	$capture  = function ( $new, $old ) use ( &$captured ) {
		$captured = $new;
		return $old; // Same value back: WordPress skips the write.
	};
	$serve    = function ( $pre ) use ( &$captured ) {
		return null === $captured ? $pre : $captured;
	};

	if ( $temporary ) {
		add_filter( 'pre_option_' . ARV_STATS_OVERRIDES_OPTION, $serve_override );
	}
	add_filter( 'pre_update_option_' . ARV_STATS_OPTION, $capture, 10, 2 );
	add_filter( 'pre_option_' . ARV_STATS_OPTION, $serve );

	// Fresh board data: every stored event as the fetcher would post it,
	// with this edition's winners exactly as the board reports them.
	$fresh = array_values( $raw );
	$count = arv_stats_store_set( $fresh );

	$found   = arv_stats_store_find( 'https://live.aravaiparunning.com/#/' . $key );
	$board   = arv_stats_store_find( 'https://live.aravaiparunning.com/#/' . $key, false );
	$winner  = null;
	$bwinner = null;

	foreach ( (array) ( isset( $found['winners'] ) ? $found['winners'] : array() ) as $i => $row ) {
		if ( arv_stats_override_distance_norm( $row['distance'] ) === arv_stats_override_distance_norm( $distance ) ) {
			$winner  = isset( $row[ $division ] ) ? $row[ $division ] : null;
			$bwinner = isset( $board['winners'][ $i ][ $division ] ) ? $board['winners'][ $i ][ $division ] : null;
		}
	}

	remove_filter( 'pre_option_' . ARV_STATS_OPTION, $serve );
	remove_filter( 'pre_update_option_' . ARV_STATS_OPTION, $capture, 10 );
	if ( $temporary ) {
		remove_filter( 'pre_option_' . ARV_STATS_OVERRIDES_OPTION, $serve_override );
	}

	echo 'Refresh ran in memory over ' . (int) $count . " events\n";
	echo 'Board value: ' . wp_json_encode( $bwinner ) . "\n";
	echo 'Read back:   ' . wp_json_encode( $winner ) . "\n";

	$ok = is_array( $winner )
		&& ( ! isset( $override['name'] ) || $override['name'] === $winner['name'] )
		&& ( ! isset( $override['time'] ) || $override['time'] === $winner['time'] );

	$untouched = get_option( ARV_STATS_OPTION, array() ) === $before_option;
	echo $untouched ? "Stored stats untouched\n" : "WARNING stored stats changed\n";

	echo ( $ok && $untouched ) ? "OVERRIDE SURVIVES REFRESH\n" : "OVERRIDE LOST\n";

	return $ok && $untouched;
};

if ( ! $arv_check( $arv_check_key, $arv_check_dist, $arv_check_div ) ) {
	if ( class_exists( 'WP_CLI' ) ) {
		WP_CLI::halt( 1 );
	}
	$GLOBALS['ARV_CHECK_FAILED'] = true;
}
