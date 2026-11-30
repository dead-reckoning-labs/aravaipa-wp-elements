<?php
/**
 * Runs scripts/wp-eval/stats-overrides-check.php under stubbed WordPress,
 * with real filter semantics for get_option and update_option, to prove it
 * shows OVERRIDE SURVIVES REFRESH and writes nothing.
 *
 *   php scripts/test/stats-overrides-cli-test.php
 *
 * Test only, never shipped.
 */
define( 'ABSPATH', true );
define( 'ARV_ELEMENTS_PATH', dirname( __DIR__, 2 ) . '/' );
$GLOBALS['ARV_OPTIONS'] = array();
$GLOBALS['FILTERS']     = array();
$GLOBALS['WRITES']      = 0;
function add_filter( $tag, $cb, $p = 10, $n = 1 ) { $GLOBALS['FILTERS'][ $tag ][] = array( $cb, $n ); return true; }
function remove_filter( $tag, $cb, $p = 10 ) {
	foreach ( isset( $GLOBALS['FILTERS'][ $tag ] ) ? $GLOBALS['FILTERS'][ $tag ] : array() as $i => $f ) {
		if ( $f[0] === $cb ) {
			unset( $GLOBALS['FILTERS'][ $tag ][ $i ] );
			return true;
		}
	}
	return false;
}
function apply_filters( $tag, $v, ...$rest ) {
	foreach ( isset( $GLOBALS['FILTERS'][ $tag ] ) ? $GLOBALS['FILTERS'][ $tag ] : array() as $f ) {
		$v = call_user_func_array( $f[0], array_slice( array_merge( array( $v ), $rest ), 0, $f[1] ) );
	}
	return $v;
}
function add_action( ...$a ) {}
function get_option( $k, $d = false ) {
	$pre = apply_filters( 'pre_option_' . $k, false, $k, $d );
	if ( false !== $pre ) {
		return $pre;
	}
	return array_key_exists( $k, $GLOBALS['ARV_OPTIONS'] ) ? $GLOBALS['ARV_OPTIONS'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) {
	$old = get_option( $k );
	$v   = apply_filters( 'pre_update_option_' . $k, $v, $old, $k );
	if ( $v === $old ) {
		return false;
	}
	++$GLOBALS['WRITES'];
	$GLOBALS['ARV_OPTIONS'][ $k ] = $v;
	return true;
}
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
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

// Live-shaped store: Kilkenny Ridge 2025, 25 Mile men Shane Skiff 4:23:16,
// plus one archive edition.
arv_stats_store_set(
	array(
		array( 'slug' => 'kilkenny_ridge-2025', 'finishers' => 120, 'winners' => array( array( 'distance' => '25 Mile', 'men' => array( 'name' => 'Shane Skiff', 'time' => '4:23:16' ), 'women' => array( 'name' => 'W One', 'time' => '5:00:00' ) ) ) ),
		array( 'slug' => 'other-2025', 'finishers' => 5 ),
	)
);
arv_archive_stats_store_set(
	array( array( 'name' => 'Mesquite Canyon Trail Runs', 'iso' => '2010-03-20', 'finishers' => 62, 'winners' => array( array( 'distance' => '50K', 'men' => array( 'name' => 'Jason Griffiths', 'time' => '4:10:00' ) ) ) ) )
);
$GLOBALS['WRITES'] = 0;
$snapshot          = $GLOBALS['ARV_OPTIONS'];

function run_check( $args ) {
	ob_start();
	include ARV_ELEMENTS_PATH . 'scripts/wp-eval/stats-overrides-check.php';
	return ob_get_clean();
}

// 1. No saved correction, no args: nothing to check, no false pass.
$out = run_check( array() );
t( 'none_saved', false !== strpos( $out, 'Nothing to check' ) && false === strpos( $out, 'OVERRIDE SURVIVES REFRESH' ) );

// 2. Args with no saved correction: a temporary in-memory one is used.
$out = run_check( array( 'kilkenny_ridge-2025', '25 Mile', 'men' ) );
echo $out;
t( 'temporary_survives', false !== strpos( $out, 'OVERRIDE SURVIVES REFRESH' ) && false !== strpos( $out, '0:00:01' ) && false !== strpos( $out, 'Shane Skiff' ) );
t( 'nothing_written', 0 === $GLOBALS['WRITES'] && $snapshot === $GLOBALS['ARV_OPTIONS'] && empty( array_filter( $GLOBALS['FILTERS'] ) ) );

// 3. Two saved corrections, one board and one archive: no args walks both.
arv_stats_override_set( 'kilkenny_ridge-2025', '25 Mile', 'men', array( 'time' => '3:59:59', 'note' => 'test' ) );
arv_stats_override_set( 'mesquite canyon trail runs|2010-03-20', '50K', 'men', array( 'name' => 'Jason Griffith', 'note' => 'spelling' ) );
$snapshot          = $GLOBALS['ARV_OPTIONS'];
$GLOBALS['WRITES'] = 0;
$out               = run_check( array() );
echo $out;
t(
	'board_override_survives',
	false !== strpos( $out, 'OVERRIDE SURVIVES REFRESH kilkenny_ridge-2025 / 25 Mile / men' ) && false !== strpos( $out, '3:59:59' ) && false !== strpos( $out, '"Shane Skiff","time":"4:23:16"' )
);
t(
	'archive_override_survives',
	false !== strpos( $out, 'OVERRIDE SURVIVES REFRESH mesquite canyon trail runs|2010-03-20 / 50K / men' ) && false !== strpos( $out, 'Jason Griffiths' ) && false !== strpos( $out, '"Jason Griffith"' )
);
t( 'walk_nothing_written', 0 === $GLOBALS['WRITES'] && $snapshot === $GLOBALS['ARV_OPTIONS'] && false !== strpos( $out, 'ALL OK' ) && false === strpos( $out, 'FAIL' ) && empty( array_filter( $GLOBALS['FILTERS'] ) ) );

// 4. A correction for an edition that no store has reports FAIL.
arv_stats_override_set( 'nope-2025', '10K', 'men', array( 'time' => '0:40:00', 'note' => 'x' ) );
$out = run_check( array() );
t( 'unknown_fails', false !== strpos( $out, 'FAIL nope-2025' ) && false === strpos( $out, 'ALL OK' ) && ! empty( $GLOBALS['ARV_CHECK_FAILED'] ) );

if ( $failed ) {
	echo "$failed FAILED\n";
	exit( 1 );
}
echo "ALL PASS\n";
