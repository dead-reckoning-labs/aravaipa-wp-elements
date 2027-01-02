<?php
/**
 * The plugin asks UltraSignup nothing by itself (2026-10-28).
 *
 * Run: php scripts/test/ultrasignup-timers-off-test.php
 */
define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MONTH_IN_SECONDS', 2592000 );
define( 'ARV_ATHLETE_POST_TYPE', 'athlete' );
define( 'ARV_ELEMENTS_PATH', '' );
$GLOBALS['actions'] = array();
$GLOBALS['asked']   = 0;
$GLOBALS['opt']     = array();
// As an older version left them.
$GLOBALS['cron'] = array( 'arv_athlete_results_cron' => 1, 'arv_athlete_upcoming_cron' => 1, 'arv_photos_warm_covers_cron' => 1 );

function add_action( $h, $f ) { $GLOBALS['actions'][ $h ][] = $f; }
function register_deactivation_hook() {}
function wp_next_scheduled( $h ) { return isset( $GLOBALS['cron'][ $h ] ) ? 1 : false; }
function wp_schedule_event( $t, $r, $h ) { $GLOBALS['cron'][ $h ] = 1; }
function wp_clear_scheduled_hook( $h ) { unset( $GLOBALS['cron'][ $h ] ); }
function wp_remote_get() { $GLOBALS['asked']++; return array(); }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function current_time( $f ) { return gmdate( $f, strtotime( '2027-01-16T20:00:00Z' ) ); }
function current_user_can() { return true; }
function check_admin_referer() { return true; }
function wp_nonce_field() {}
function submit_button() { echo 'BUTTON'; }
function get_posts() { return array(); }
function update_option() { $GLOBALS['asked']++; }
function get_the_title() { return 'Test Runner'; }
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_html__( $s ) { return $s; }

require dirname( __DIR__, 2 ) . '/includes/athlete-results-sync.php';
require dirname( __DIR__, 2 ) . '/includes/athlete-upcoming.php';

$fails = 0;
function ok( $what, $is, $want ) {
	global $fails;
	if ( $is !== $want ) {
		$fails++;
		echo "FAIL $what\n  is   " . var_export( $is, true ) . "\n  want " . var_export( $want, true ) . "\n";
		return;
	}
	echo "ok   $what\n";
}

foreach ( $GLOBALS['actions']['init'] as $f ) { $f(); }
foreach ( $GLOBALS['actions']['init'] as $f ) { $f(); }
ok( 'both daily runs of older versions are taken off, others stay', array_keys( $GLOBALS['cron'] ), array( 'arv_photos_warm_covers_cron' ) );
ok( 'nothing answers a run that is still queued', array_intersect( array( 'arv_athlete_results_cron', 'arv_athlete_upcoming_cron' ), array_keys( $GLOBALS['actions'] ) ), array() );

$_POST['arv_rebuild'] = '1';
foreach ( array( 'arv_athlete_results_admin_screen', 'arv_athlete_upcoming_admin_screen' ) as $screen ) {
	ob_start();
	$screen();
	$html = ob_get_clean();
	ok( "$screen has no button and rebuilds nothing", array( strpos( $html, 'BUTTON' ), $GLOBALS['asked'] ), array( false, 0 ) );
}

$GLOBALS['opt']['arv_athlete_upcoming'] = array( 7 => array(
	array( 'race' => 'Over', 'iso' => '2027-01-15', 'url' => '' ),
	array( 'race' => 'Today', 'iso' => '2027-01-16', 'url' => '' ),
	array( 'race' => 'Later', 'iso' => '2027-02-06', 'url' => '' ),
), 8 => array( array( 'race' => 'Over', 'iso' => '2027-01-15', 'url' => '' ) ) );
ok( 'a race that is over leaves the profile', array_column( arv_athlete_upcoming_races( 7 ), 'race' ), array( 'Today', 'Later' ) );
ok( 'nothing left, no heading', arv_athlete_profile_upcoming_markup( array( 'id' => 8 ) ), '' );

exit( $fails ? 1 : 0 );
