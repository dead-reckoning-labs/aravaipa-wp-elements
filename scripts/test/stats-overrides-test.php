<?php
/**
 * Staff winner corrections (includes/stats-overrides.php).
 *
 *   php scripts/test/stats-overrides-test.php
 *
 * Proves a correction is laid over the stats at read time and so survives
 * arv_stats_store_set() with fresh board data, for board and archive keys.
 * WordPress is stubbed in memory; nothing is written anywhere. Test only,
 * never shipped.
 */
define( 'ABSPATH', true );
define( 'ARV_ELEMENTS_PATH', dirname( __DIR__, 2 ) . '/' );
$GLOBALS['ARV_OPTIONS'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['ARV_OPTIONS'] ) ? $GLOBALS['ARV_OPTIONS'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) {
	$GLOBALS['ARV_OPTIONS'][ $k ]  = $v;
	$GLOBALS['ARV_AUTOLOAD'][ $k ] = $a;
	return true;
}
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
require_once ARV_ELEMENTS_PATH . 'includes/live-store.php';
require_once ARV_ELEMENTS_PATH . 'includes/stats-store.php';
require_once ARV_ELEMENTS_PATH . 'includes/stats-overrides.php';

$failed = 0;
function t( $name, $cond, $detail = '' ) {
	global $failed;
	if ( $cond ) {
		echo "PASS $name\n";
	} else {
		++$failed;
		echo "FAIL $name" . ( '' !== $detail ? " ($detail)" : '' ) . "\n";
	}
}

$url = 'https://live.aravaiparunning.com/#/kilkenny_ridge-2025';

/** Board data shaped like the live store for Kilkenny Ridge 2025. */
function board( $men_time = '4:23:16' ) {
	return array(
		array(
			'slug'      => 'kilkenny_ridge-2025',
			'finishers' => 120,
			'starters'  => 131,
			'rows'      => 70,
			'headline'  => true,
			'winners'   => array(
				array(
					'distance' => '25 Mile',
					'men'      => array( 'name' => 'Shane Skiff', 'time' => $men_time ),
					'women'    => array( 'name' => 'Jane Board', 'time' => '5:01:02' ),
				),
				array(
					'distance' => '10 Mile',
					'men'      => array( 'name' => 'Ten Man', 'time' => '1:20:00' ),
				),
			),
		),
		array(
			'slug'      => 'other_race-2025',
			'finishers' => 10,
			'winners'   => array(
				array(
					'distance' => '25 Mile',
					'men'      => array( 'name' => 'Other Man', 'time' => '3:00:00' ),
				),
			),
		),
	);
}

function who( $extra ) {
	return array_merge(
		array( 'note' => 'Bryce, timing sheet', 'user_id' => 7, 'user_login' => 'bryce', 'at' => '2026-11-30T19:00:00Z', 'board_name' => 'Shane Skiff', 'board_time' => '4:23:16' ),
		$extra
	);
}

arv_stats_store_set( board() );

// survives_refresh: set, then a fresh board write, then read back.
$r = arv_stats_override_set( 'kilkenny_ridge-2025', '25 Mile', 'men', who( array( 'time' => '3:59:59' ) ) );
arv_stats_store_set( board( '4:23:16' ) );
$e = arv_stats_store_find( $url );
t(
	'survives_refresh',
	true === $r
		&& '3:59:59' === $e['winners'][0]['men']['time']
		&& 'Shane Skiff' === $e['winners'][0]['men']['name']
		&& '4:23:16' === arv_stats_store_get()['kilkenny_ridge-2025']['winners'][0]['men']['time']
		&& '4:23:16' === arv_stats_store_find( $url, false )['winners'][0]['men']['time']
		&& 120 === $e['finishers'] && 131 === $e['starters']
		&& false === $GLOBALS['ARV_AUTOLOAD']['arv_race_stats_overrides'],
	json_encode( $e['winners'][0] )
);

// name_only: name fixed, board time kept.
arv_stats_override_set( 'kilkenny_ridge-2025', '25 mile ', 'women', who( array( 'name' => 'Jane Fixed' ) ) );
$e = arv_stats_store_find( $url );
t( 'name_only', 'Jane Fixed' === $e['winners'][0]['women']['name'] && '5:01:02' === $e['winners'][0]['women']['time'] );

// time_only: already covered for men, check the stored row has no name.
$o = arv_stats_override_find( 'kilkenny_ridge-2025', '25 Mile', 'men' );
t( 'time_only', is_array( $o ) && ! isset( $o['name'] ) && '3:59:59' === $o['time'] && 'Bryce, timing sheet' === $o['note'] && 'bryce' === $o['user_login'] );

// adds_division: women on 10 Mile with both halves is added; nonbinary with a name only is not.
arv_stats_override_set( 'kilkenny_ridge-2025', '10 Mile', 'women', who( array( 'name' => 'Ten Woman', 'time' => '1:30:00' ) ) );
arv_stats_override_set( 'kilkenny_ridge-2025', '10 Mile', 'nonbinary', who( array( 'name' => 'Half Only' ) ) );
arv_stats_override_set( 'kilkenny_ridge-2025', '50 Mile', 'men', who( array( 'name' => 'No Such', 'time' => '9:00:00' ) ) );
$e = arv_stats_store_find( $url );
t(
	'adds_division',
	'Ten Woman' === $e['winners'][1]['women']['name'] && ! isset( $e['winners'][1]['nonbinary'] )
		&& 2 === count( $e['winners'] )
		&& array( 'men', 'women' ) === arv_stats_divisions_present( $e['winners'] )
);

// remove_restores
$removed = arv_stats_override_remove( 'kilkenny_ridge-2025', '25 MILE', 'men' );
$e       = arv_stats_store_find( $url );
t( 'remove_restores', $removed && '4:23:16' === $e['winners'][0]['men']['time'] && 'Jane Fixed' === $e['winners'][0]['women']['name'] && ! arv_stats_override_remove( 'kilkenny_ridge-2025', '25 Mile', 'men' ) );

// archive_store: name|iso key through arv_stats_for_row's archive branch, survives an archive refresh.
$archive = array( array( 'name' => 'Mesquite Canyon Trail Runs', 'iso' => '2010-03-20', 'finishers' => 62, 'winners' => array( array( 'distance' => '50K', 'men' => array( 'name' => 'Jason Griffiths', 'time' => '4:10:00' ) ) ) ) );
arv_archive_stats_store_set( $archive );
$akey = arv_archive_stats_key( 'Mesquite Canyon Trail Runs', '2010-03-20' );
arv_stats_override_set( $akey, '50K', 'men', who( array( 'name' => 'Jason Griffith' ) ) );
arv_archive_stats_store_set( $archive );
$row = arv_stats_for_row( array( 'name' => 'Mesquite Canyon Trail Runs', 'iso' => '2010-03-20' ) );
t( 'archive_store', 'Jason Griffith' === $row['winners'][0]['men']['name'] && '4:10:00' === $row['winners'][0]['men']['time'] && 62 === $row['finishers'] );

// live_find: the board branch of arv_stats_for_row and a deep-linked live URL both see the correction.
arv_stats_override_set( 'kilkenny_ridge-2025', '25 Mile', 'men', who( array( 'time' => '3:59:59' ) ) );
$row = arv_stats_for_row( array( 'live' => $url . '?raceId=3', 'name' => 'Kilkenny Ridge', 'iso' => '2025-06-07' ) );
t( 'live_find', '3:59:59' === $row['winners'][0]['men']['time'] && '3:59:59' === arv_stats_store_find( $url . '?raceId=3' )['winners'][0]['men']['time'] );

// unknown_ignored: other keys untouched, unknown key harmless, bad input refused.
$other = arv_stats_store_find( 'https://live.aravaiparunning.com/#/other_race-2025' );
t(
	'unknown_ignored',
	'3:00:00' === $other['winners'][0]['men']['time']
		&& null === arv_stats_store_find( 'https://live.aravaiparunning.com/#/nope-2025' )
		&& null === arv_stats_apply_overrides( 'nope', null )
		&& true !== arv_stats_override_set( 'kilkenny_ridge-2025', '25 Mile', 'men', who( array( 'time' => '4:23' ) ) )
		&& true !== arv_stats_override_set( 'kilkenny_ridge-2025', '25 Mile', 'men', array( 'time' => '4:23:00' ) )
		&& true !== arv_stats_override_set( 'kilkenny_ridge-2025', '25 Mile', 'kids', who( array( 'time' => '4:23:00' ) ) )
		&& true !== arv_stats_override_set( 'kilkenny_ridge-2025', '25 Mile', 'men', who( array() ) )
		&& '3:59:59' === arv_stats_override_find( 'kilkenny_ridge-2025', '25 Mile', 'men' )['time']
);

if ( $failed ) {
	echo "$failed FAILED\n";
	exit( 1 );
}
echo "ALL PASS\n";
