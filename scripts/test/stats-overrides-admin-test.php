<?php
/**
 * Tools > Results corrections (includes/stats-overrides-admin.php).
 *
 *   php scripts/test/stats-overrides-admin-test.php
 *
 * WordPress is stubbed in memory, nothing is written anywhere. The
 * purge_without_rocket case reruns this file with ARV_NO_ROCKET=1, because
 * a PHP function cannot be undefined once declared. Test only, never shipped.
 */
define( 'ABSPATH', true );
define( 'ARV_ELEMENTS_PATH', dirname( __DIR__, 2 ) . '/' );
$GLOBALS['ARV_OPTIONS'] = array();
$GLOBALS['CAN']         = true;
$GLOBALS['NONCE_OK']    = true;
$GLOBALS['PURGED']      = array();
$GLOBALS['PURGED_POST'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['ARV_OPTIONS'] ) ? $GLOBALS['ARV_OPTIONS'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['ARV_OPTIONS'][ $k ] = $v; return true; }
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function __( $s, $d = '' ) { return $s; }
function esc_html__( $s, $d = '' ) { return esc_html( $s ); }
function esc_attr__( $s, $d = '' ) { return esc_attr( $s ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : stripslashes( (string) $v ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function current_user_can( $cap ) { $GLOBALS['CAP_ASKED'] = $cap; return $GLOBALS['CAN']; }
function check_admin_referer( $action, $field ) { return $GLOBALS['NONCE_OK'] && 'arv_results_correction' === $action; }
function wp_nonce_field( $a, $n, $r = true, $echo = true ) { return '<input type="hidden" name="' . $n . '" value="nonce-' . $a . '">'; }
function wp_get_current_user() { return (object) array( 'ID' => 12, 'user_login' => 'bryce' ); }
function admin_url( $p = '' ) { return 'https://www.aravaiparunning.com/wp-admin/' . $p; }
function home_url( $p = '' ) { return 'https://www.aravaiparunning.com' . $p; }
function add_management_page( ...$a ) { $GLOBALS['MENU'] = $a; }
function arv_results_race_slug( $name ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( trim( (string) $name ) ) ), '-' ); }
function arv_results_store_get() { return $GLOBALS['RESULTS']; }
function apply_filters( $tag, $v ) { return $v; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function arv_live_page_for_slug( $slug ) { return 'kilkenny_ridge-2025' === $slug ? 'https://www.aravaiparunning.com/live-results/kilkenny-ridge/' : ''; }
$GLOBALS['VARNISH'] = array();
function wp_remote_request( $url, $args ) { $GLOBALS['VARNISH'][] = array( $url, $args ); return array(); }
if ( ! getenv( 'ARV_NO_ROCKET' ) ) {
	function rocket_clean_files( $urls ) { $GLOBALS['PURGED'] = array_merge( $GLOBALS['PURGED'], (array) $urls ); }
	function rocket_clean_post( $id ) { $GLOBALS['PURGED_POST'][] = $id; }
	function url_to_postid( $url ) { return false !== strpos( $url, '/results/' ) || false !== strpos( $url, '/race-results/' ) ? 84107 : 0; }
}
require_once ARV_ELEMENTS_PATH . 'includes/live-store.php';
require_once ARV_ELEMENTS_PATH . 'includes/stats-store.php';
require_once ARV_ELEMENTS_PATH . 'includes/stats-overrides.php';
require_once ARV_ELEMENTS_PATH . 'includes/stats-overrides-admin.php';

$GLOBALS['RESULTS'] = array(
	array( 'name' => 'Kilkenny Ridge', 'iso' => '2025-06-07', 'live' => 'https://live.aravaiparunning.com/#/kilkenny_ridge-2025' ),
	array( 'name' => 'Other Race', 'iso' => '2024-03-01', 'live' => 'https://live.aravaiparunning.com/#/other_race-2024' ),
	array( 'name' => 'Mesquite Canyon Trail Runs', 'iso' => '2010-03-20', 'live' => '' ),
);
arv_stats_store_set(
	array(
		array(
			'slug'      => 'kilkenny_ridge-2025',
			'finishers' => 120,
			'winners'   => array(
				array(
					'distance' => '25 Mile',
					'men'      => array( 'name' => 'Shane Skiff', 'time' => '4:23:16' ),
					'women'    => array( 'name' => 'Jane <b>Board</b>', 'time' => '5:01:02' ),
				),
			),
		),
		array(
			'slug'      => 'other_race-2024',
			'finishers' => 9,
			'winners'   => array( array( 'distance' => '10K', 'men' => array( 'name' => 'Other Man', 'time' => '0:40:00' ) ) ),
		),
	)
);
arv_archive_stats_store_set(
	array( array( 'name' => 'Mesquite Canyon Trail Runs', 'iso' => '2010-03-20', 'finishers' => 62, 'winners' => array( array( 'distance' => '50K', 'men' => array( 'name' => 'Jason Griffiths', 'time' => '4:10:00' ) ) ) ) )
);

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
function post( $extra ) {
	return array_merge(
		array(
			'arv_rc_action'   => 'save',
			'arv_rc_key'      => 'kilkenny_ridge-2025',
			'arv_rc_distance' => '25 Mile',
			'arv_rc_division' => 'men',
			'arv_rc_name'     => '',
			'arv_rc_time'     => '3:59:59',
			'arv_rc_note'     => 'Bryce: chip time per the finish line sheet',
			'_arv_rc_nonce'   => 'x',
		),
		$extra
	);
}

if ( getenv( 'ARV_NO_ROCKET' ) ) {
	$r = arv_stats_overrides_admin_handle( post( array() ) );
	$p = arv_stats_overrides_purge( 'kilkenny_ridge-2025' );
	echo ( 'success' === $r['type'] && false === $p['rocket'] && ! empty( $p['urls'] ) && false !== strpos( $r['message'], 'WP Rocket is not active' ) && false !== strpos( $r['message'], '/race-results/kilkenny-ridge/' ) ) ? "NOROCKET OK\n" : "NOROCKET BAD\n";
	exit( 0 );
}

arv_stats_overrides_admin_menu();
$menu_ok = 'Results corrections' === $GLOBALS['MENU'][0] && 'edit_pages' === $GLOBALS['MENU'][2];

// list_searchable
$h = arv_stats_overrides_admin_render( array( 's' => 'kilkenny 2025' ) );
$all = arv_stats_overrides_admin_render( array() );
t( 'list_searchable', $menu_ok && false !== strpos( $h, 'Kilkenny Ridge' ) && false === strpos( $h, 'Other Race' ) && false !== strpos( $all, 'Mesquite Canyon Trail Runs' ) && false !== strpos( $all, 'Other Race' ) && false !== strpos( $h, 'edition=kilkenny_ridge-2025' ) );

// bad_nonce_refused
$GLOBALS['NONCE_OK'] = false;
$r = arv_stats_overrides_admin_handle( post( array() ) );
t( 'bad_nonce_refused', 'error' === $r['type'] && array() === arv_stats_overrides_get() );
$GLOBALS['NONCE_OK'] = true;

// no_cap_refused
$GLOBALS['CAN'] = false;
$r = arv_stats_overrides_admin_handle( post( array() ) );
t( 'no_cap_refused', 'error' === $r['type'] && 'edit_pages' === $GLOBALS['CAP_ASKED'] && array() === arv_stats_overrides_get() );
$GLOBALS['CAN'] = true;

// bad_time_rejected
$bad = true;
foreach ( array( '4:23', '4:60:00', 'abc', '4:23:16pm', '1:2:3' ) as $time ) {
	$r   = arv_stats_overrides_admin_handle( post( array( 'arv_rc_time' => $time ) ) );
	$bad = $bad && 'error' === $r['type'];
}
t( 'bad_time_rejected', $bad && array() === arv_stats_overrides_get() );

// note_required
$r = arv_stats_overrides_admin_handle( post( array( 'arv_rc_note' => '   ' ) ) );
t( 'note_required', 'error' === $r['type'] && array() === arv_stats_overrides_get() );

// note_too_long: over 200 characters is refused, and the input says so.
$r    = arv_stats_overrides_admin_handle( post( array( 'arv_rc_note' => str_repeat( 'a', 201 ) ) ) );
$r200 = arv_stats_override_set( 'kilkenny_ridge-2025', '25 Mile', 'women', array( 'time' => '5:00:00', 'note' => str_repeat( 'b', 200 ) ) );
arv_stats_override_remove( 'kilkenny_ridge-2025', '25 Mile', 'women' );
$hn   = arv_stats_overrides_admin_render( array( 'edition' => 'kilkenny_ridge-2025' ) );
t( 'note_too_long', 'error' === $r['type'] && false !== strpos( $r['message'], '200 characters' ) && true === $r200 && array() === arv_stats_overrides_get() && (bool) preg_match( '#name="arv_rc_note"[^>]*maxlength="200"#', $hn ), json_encode( $r ) );

// save_records_who_when_note
$GLOBALS['PURGED'] = array();
$r = arv_stats_overrides_admin_handle( post( array() ) );
$o = arv_stats_override_find( 'kilkenny_ridge-2025', '25 Mile', 'men' );
t(
	'save_records_who_when_note',
	'success' === $r['type'] && '3:59:59' === $o['time'] && ! isset( $o['name'] ) && 12 === $o['user_id'] && 'bryce' === $o['user_login']
		&& preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $o['at'] ) && 'Bryce: chip time per the finish line sheet' === $o['note']
		&& 'Shane Skiff' === $o['board_name'] && '4:23:16' === $o['board_time']
		&& '3:59:59' === arv_stats_store_find( 'https://live.aravaiparunning.com/#/kilkenny_ridge-2025' )['winners'][0]['men']['time'],
	json_encode( $o )
);

// purge_race_url, plus the live page and a notice that names every page.
t(
	'purge_race_url',
	in_array( 'https://www.aravaiparunning.com/race-results/kilkenny-ridge/', $GLOBALS['PURGED'], true )
		&& in_array( 'https://www.aravaiparunning.com/live-results/kilkenny-ridge/', $GLOBALS['PURGED'], true )
		&& in_array( 'http://127.0.0.1/live-results/kilkenny-ridge/', array_column( $GLOBALS['VARNISH'], 0 ), true )
		&& in_array( 'https://www.aravaiparunning.com/results/', $GLOBALS['PURGED'], true )
		&& in_array( 'https://www.aravaiparunning.com/results-2025/', $GLOBALS['PURGED'], true )
		&& in_array( 84107, $GLOBALS['PURGED_POST'], true )
		&& in_array( array( 'http://127.0.0.1/race-results/kilkenny-ridge/', array( 'method' => 'PURGE', 'headers' => array( 'Host' => 'www.aravaiparunning.com' ), 'timeout' => 2, 'blocking' => false ) ), $GLOBALS['VARNISH'], true ),
	json_encode( array( $GLOBALS['PURGED'], $GLOBALS['VARNISH'] ) )
);

// purge_notice: the success notice lists the refreshed pages.
t(
	'purge_notice',
	false !== strpos( $r['message'], '/race-results/kilkenny-ridge/' ) && false !== strpos( $r['message'], '/results/' )
		&& false !== strpos( $r['message'], '/results-2025/' ) && false !== strpos( $r['message'], '/live-results/kilkenny-ridge/' ) && 0 === strpos( $r['message'], 'Correction saved. Refreshed: ' ),
	$r['message']
);

// side_by_side
$h = arv_stats_overrides_admin_render( array( 'edition' => 'kilkenny_ridge-2025' ), $r );
t(
	'side_by_side',
	(bool) preg_match( '#<td class="arv-rc-board">Shane Skiff<br>4:23:16</td><td class="arv-rc-override"><strong>Shane Skiff</strong><br><strong>3:59:59</strong>#', $h )
		&& false !== strpos( $h, 'notice-success' ) && false !== strpos( $h, 'name="_arv_rc_nonce"' ) && false !== strpos( $h, 'value="remove"' ),
	substr( $h, 0, 400 )
);

// purge_archive: an archive (name|iso) edition purges its race page, archive and year page.
$GLOBALS['PURGED'] = array();
$r = arv_stats_overrides_admin_handle( post( array( 'arv_rc_key' => 'mesquite canyon trail runs|2010-03-20', 'arv_rc_distance' => '50k', 'arv_rc_name' => 'Jason Griffith', 'arv_rc_time' => '' ) ) );
$row = arv_stats_for_row( array( 'name' => 'Mesquite Canyon Trail Runs', 'iso' => '2010-03-20' ) );
t(
	'purge_archive',
	'success' === $r['type'] && 'Jason Griffith' === $row['winners'][0]['men']['name']
		&& in_array( 'https://www.aravaiparunning.com/race-results/mesquite-canyon-trail-runs/', $GLOBALS['PURGED'], true )
		&& in_array( 'https://www.aravaiparunning.com/results-2010/', $GLOBALS['PURGED'], true ),
	json_encode( $GLOBALS['PURGED'] )
);

// remove
$GLOBALS['PURGED'] = array();
$r  = arv_stats_overrides_admin_handle( post( array( 'arv_rc_action' => 'remove', 'arv_rc_note' => '' ) ) );
$r2 = arv_stats_overrides_admin_handle( post( array( 'arv_rc_action' => 'remove' ) ) );
t( 'remove', 'success' === $r['type'] && 'error' === $r2['type'] && null === arv_stats_override_find( 'kilkenny_ridge-2025', '25 Mile', 'men' ) && '4:23:16' === arv_stats_store_find( 'https://live.aravaiparunning.com/#/kilkenny_ridge-2025' )['winners'][0]['men']['time'] && ! empty( $GLOBALS['PURGED'] ) );

// escaped_output: board and correction values and the search text are escaped.
arv_stats_overrides_admin_handle( post( array( 'arv_rc_division' => 'women', 'arv_rc_name' => 'Jane "Q" O\'Hara', 'arv_rc_time' => '' ) ) );
$h  = arv_stats_overrides_admin_render( array( 'edition' => 'kilkenny_ridge-2025', 's' => '"><script>x</script>' ) );
$h2 = arv_stats_overrides_admin_render( array( 's' => '"><img onerror=x>' ) );
t(
	'escaped_output',
	false === strpos( $h, '<b>Board</b>' ) && false !== strpos( $h, 'Jane &lt;b&gt;Board&lt;/b&gt;' ) && false === strpos( $h, '<script>' )
		&& false !== strpos( $h, 'Jane &quot;Q&quot; O&#039;Hara' ) && false === strpos( $h2, '<img onerror' )
);

// no_em_dash in source and rendered copy.
$src = file_get_contents( ARV_ELEMENTS_PATH . 'includes/stats-overrides-admin.php' ) . file_get_contents( ARV_ELEMENTS_PATH . 'includes/stats-overrides.php' );
t( 'no_em_dash', false === strpos( $src, "\u{2014}" ) && false === strpos( $h . $all, "\u{2014}" ) && false === strpos( $h . $all, '&mdash;' ) );

// purge_without_rocket
$out = shell_exec( 'ARV_NO_ROCKET=1 ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1' );
t( 'purge_without_rocket', false !== strpos( (string) $out, 'NOROCKET OK' ), trim( (string) $out ) );

if ( $failed ) {
	echo "$failed FAILED\n";
	exit( 1 );
}
echo "ALL PASS\n";
