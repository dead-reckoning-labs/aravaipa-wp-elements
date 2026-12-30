<?php
/**
 * The season results on an athlete profile over New Year.
 *
 * Run: php scripts/test/athlete-results-new-year-test.php
 */
define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'ARV_ATHLETE_POST_TYPE', 'athlete' );
define( 'ARV_ELEMENTS_PATH', '' );
$GLOBALS['opt'] = array();
$GLOBALS['now'] = '2026-12-31T12:00:00-07:00';
$GLOBALS['feed'] = array();

function add_action() {}
function add_filter() {}
function register_activation_hook() {}
function register_deactivation_hook() {}
function get_transient() { return false; }
function set_transient() {}
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_parse_str( $s, &$out ) { parse_str( $s, $out ); }
function __( $s ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
// Site time, Phoenix, as the live site is set.
function current_time( $f ) { return gmdate( $f, strtotime( $GLOBALS['now'] ) - 7 * 3600 ); }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['opt'][ $k ] = $v; }
function get_posts() { return array( (object) array( 'ID' => 7, 'post_title' => 'Test Runner' ) ); }
function get_post_meta( $id, $k ) { return '_arv_ultrasignup_url' === $k ? 'https://ultrasignup.com/results_participant.aspx?fname=Test&lname=Runner' : '99'; }
function update_post_meta() {}
function is_wp_error() { return false; }
function wp_remote_get() { return array(); }
function wp_remote_retrieve_response_code() { return 200; }
function wp_remote_retrieve_body() { return json_encode( $GLOBALS['feed'] ); }

require dirname( __DIR__, 2 ) . '/includes/athlete-results-sync.php';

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
function run_row( $date, $name ) {
	return array( 'status' => 1, 'eventdate' => $date, 'eventname' => $name, 'place' => 2, 'formattime' => '5:00:00' );
}
function feed( $rows ) {
	$GLOBALS['feed'] = array( array( 'Id' => '99', 'FirstName' => 'Test', 'LastName' => 'Runner', 'Results' => $rows ) );
}
function read_block() {
	$html = arv_athlete_profile_season_results_markup( array( 'id' => 7 ) );
	preg_match( '/<h2>(.*?)<\/h2>/', $html, $h );
	preg_match_all( '/season-race">(.*?)</', $html, $r );
	return array( $h[1] ?? '', $r[1] );
}

$old = array( run_row( '10/3/2026', 'Fall Race' ), run_row( '3/7/2026', 'Spring Race' ), run_row( '5/1/2025', 'Old Race' ) );
feed( $old );
arv_athlete_results_rebuild();
ok( 'December 31', read_block(), array( '2026 Results', array( 'Fall Race', 'Spring Race' ) ) );

// 5 PM in Phoenix is already January 1 in UTC. A finish dated 2027 in the feed must not count yet.
$GLOBALS['now'] = '2026-12-31T17:00:00-07:00';
feed( array_merge( array( run_row( '1/1/2027', 'New Race' ) ), $old ) );
arv_athlete_results_rebuild();
ok( 'December 31, 5 PM Phoenix', read_block(), array( '2026 Results', array( 'Fall Race', 'Spring Race' ) ) );
feed( $old );

$GLOBALS['now'] = '2027-01-01T00:05:00-07:00';
ok( 'January 1, before the daily run', read_block(), array( '2026 Results', array( 'Fall Race', 'Spring Race' ) ) );
arv_athlete_results_rebuild();
ok( 'January 1, after the daily run', read_block(), array( '2026 Results', array( 'Fall Race', 'Spring Race' ) ) );

feed( array_merge( array( run_row( '1/9/2027', 'New Race' ) ), $old ) );
arv_athlete_results_rebuild();
ok( 'first finish of the new year', read_block(), array( '2027 Results', array( 'New Race' ) ) );

feed( array( run_row( '5/1/2025', 'Old Race' ) ) );
arv_athlete_results_rebuild();
ok( 'nothing older than last season', read_block(), array( '', array() ) );

feed( array( array( 'status' => -1, 'eventdate' => '3/6/2027', 'eventname' => 'Signed Up', 'place' => 0, 'formattime' => '0' ) ) );
arv_athlete_results_rebuild();
ok( 'signed up but no finish: no block', arv_athlete_profile_season_results_markup( array( 'id' => 7 ) ), '' );

feed( array() );
arv_athlete_results_rebuild();
ok( 'no history at all: no block', arv_athlete_profile_season_results_markup( array( 'id' => 7 ) ), '' );

feed( array( run_row( '5/1/2025', 'Old Race' ) ) );
arv_athlete_results_rebuild( 2025 );
ok( 'a year asked for is that year', read_block(), array( '2025 Results', array( 'Old Race' ) ) );

exit( $fails ? 1 : 0 );
