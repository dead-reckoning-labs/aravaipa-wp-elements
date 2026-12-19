<?php
/**
 * Tests for the live results hub (includes/live-page.php) with stubbed
 * WordPress and a fixed clock: 2026-12-18, noon in Phoenix.
 *
 *   php scripts/test-live-index.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARV_ELEMENTS_URL', './' );
define( 'ARV_ELEMENTS_VERSION', '0.0.0-test' );
define( 'ARV_ELEMENTS_PATH', dirname( __DIR__ ) . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );

// Fixed "now": 2026-12-18 12:00 America/Phoenix (UTC-7, no DST).
$GLOBALS['t_now_ts']  = strtotime( '2026-12-18T19:00:00Z' );
$GLOBALS['t_options'] = array();
$GLOBALS['t_races']   = array();
$GLOBALS['t_get']     = array();

function current_time( $f, $gmt = false ) {
	if ( 'timestamp' === $f ) {
		return $GLOBALS['t_now_ts'];
	}
	return gmdate( $f, $GLOBALS['t_now_ts'] - 7 * 3600 );
}
function __( $s, $d = '' ) {
	return $s;
}
function esc_attr__( $s, $d = '' ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_html__( $s, $d = '' ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function _n( $a, $b, $n, $d = '' ) {
	return 1 === $n ? $a : $b;
}
function _x( $s, $c, $d = '' ) {
	return $s;
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( $s ) {
	return (string) $s;
}
function sanitize_text_field( $s ) {
	return trim( (string) $s );
}
function wp_json_encode( $d, $f = 0 ) {
	return json_encode( $d, $f );
}
function wp_unslash( $v ) {
	return $v;
}
function wp_parse_url( $u, $c = -1 ) {
	return parse_url( $u, $c );
}
function add_action( ...$a ) {
}
function add_filter( ...$a ) {
}
function add_shortcode( ...$a ) {
}
function apply_filters( $t, $v, ...$a ) {
	return $v;
}
function get_option( $k, $d = false ) {
	return array_key_exists( $k, $GLOBALS['t_options'] ) ? $GLOBALS['t_options'][ $k ] : $d;
}
function update_option( $k, $v, $a = null ) {
	$GLOBALS['t_options'][ $k ] = $v;
	return true;
}
$GLOBALS['t_pages'] = array();
function get_posts( $a = array() ) {
	return isset( $a['meta_key'] ) ? array_keys( $GLOBALS['t_pages'] ) : array();
}
function get_post_meta( $id, $k = '', $single = false ) {
	return isset( $GLOBALS['t_pages'][ $id ] ) ? $GLOBALS['t_pages'][ $id ]['slug'] : '';
}
function get_permalink( $id = 0 ) {
	return isset( $GLOBALS['t_pages'][ $id ] ) ? $GLOBALS['t_pages'][ $id ]['url'] : 'https://www.aravaiparunning.com/live-results/';
}
function add_query_arg( $k, $v = '', $url = '' ) {
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $k . '=' . rawurlencode( $v );
}
function remove_query_arg( $k, $url = '' ) {
	return $url;
}
function home_url( $p = '' ) {
	return 'https://www.aravaiparunning.com' . $p;
}
function wp_enqueue_style( ...$a ) {
}
function wp_enqueue_script( ...$a ) {
}
function cs_register_element( $n, $c ) {
}
function cs_value( $d, $x = 'markup', $p = false ) {
	return $d;
}
function cs_compose_values( $v, ...$p ) {
	return $v;
}
function cs_compose_controls( $c, ...$p ) {
	return $c;
}
function cs_partial_controls( $n ) {
	return array();
}

// The race store is a CPT; its getter is replaced by the fixture list so the
// test owns every calendar date.
function arv_race_store_get( $args = array() ) {
	return $GLOBALS['t_races'];
}

$d = ARV_ELEMENTS_PATH;
require_once $d . 'includes/helpers.php';
require_once $d . 'includes/live-store.php';
require_once $d . 'includes/stats-store.php';
require_once $d . 'includes/results-store.php';
require_once $d . 'includes/elements/results.php';
require_once $d . 'includes/live-page.php';

$pass = 0;
$fail = 0;
function t( $name, $cond ) {
	global $pass, $fail;
	if ( $cond ) {
		$pass++;
		echo "  ok   $name\n";
	} else {
		$fail++;
		echo "  FAIL $name\n";
	}
}

// Fixtures, shaped like the live stores on 2026-12-18.
function race( $name, $iso, $slug ) {
	return array(
		'name'    => $name,
		'iso'     => $iso,
		'display' => gmdate( 'F j', strtotime( $iso ) ),
		'live'    => ARV_LIVE_BASE . $slug,
	);
}
function result( $name, $iso, $slug ) {
	return array(
		'name'    => $name,
		'iso'     => $iso,
		'display' => gmdate( 'F j', strtotime( $iso ) ),
		'live'    => ARV_LIVE_BASE . $slug,
	);
}
function page( $slug ) {
	return array(
		'id'   => crc32( $slug ),
		'slug' => $slug,
		'url'  => 'https://www.aravaiparunning.com/live-results/' . $slug . '/',
	);
}
function fixture() {
	$GLOBALS['t_races'] = array(
		race( 'Snow Mountain Ranch Trail Running Festival', '2027-09-18', 'snow_mountain_ranch-2026' ),
		race( 'Javelina Jundred', '2027-10-30', 'javelina_jundred-2026' ),
		race( 'Desert Solstice Track Invitational', '2026-12-19', 'desert_solstice-2026' ),
		race( 'Far Out Race', '2026-12-23', 'far_out-2026' ),
	);
	$GLOBALS['t_options'][ ARV_RESULTS_OPTION ] = array(
		result( 'Snow Mountain Ranch', '2026-09-12', 'snow_mountain_ranch-2026' ),
		result( 'Snow Mountain Ranch Trail Running Festival', '2025-09-13', 'snow_mountain_ranch-2025' ),
		result( 'Javelina Jundred', '2026-10-31', 'javelina_jundred-2026' ),
		result( 'Javelina Jundred', '2025-10-25', 'javelina_jundred-2025' ),
		result( 'Desert Solstice Track Invitational', '2025-12-13', 'desert_solstice-2025' ),
	);
	$GLOBALS['t_options'][ ARV_LIVE_OPTION ] = array(
		'snow_mountain_ranch-2026' => array(
			'start'  => '2026-09-12T12:30:00.000Z',
			'cutoff' => '',
		),
	);
	return array(
		page( 'snow_mountain_ranch-2026' ),
		page( 'snow_mountain_ranch-2025' ),
		page( 'javelina_jundred-2026' ),
		page( 'javelina_jundred-2025' ),
		page( 'desert_solstice-2026' ),
		page( 'desert_solstice-2025' ),
		page( 'far_out-2026' ),
	);
}
function rows( $pages ) {
	return array_values( array_filter( array_map( 'arv_live_index_row', $pages ) ) );
}

echo "harness:\n";
$pages = fixture();
$rows  = rows( $pages );
t( 'clock is 2026-12-18 in Phoenix', '2026-12-18' === current_time( 'Y-m-d' ) );
t( 'every fixture page resolves to a row', count( $rows ) === count( $pages ) );
t( 'javelina 2026 row keeps its 2026 date', '2026-10-31' === rows( array( page( 'javelina_jundred-2026' ) ) )[0]['iso'] );

echo "default season:\n";
$pages = fixture();
$rows  = rows( $pages );
$years = arv_live_index_years( $rows );
t( 'default season is 2026 on 2026-12-18', '2026' === arv_live_index_season( $years, array(), $rows ) );
$future = array(
	array( 'iso' => '2027-03-01' ),
	array( 'iso' => '2026-10-31' ),
);
t( 'default season skips a 2027 with only future rows', '2026' === arv_live_index_season( array( '2027', '2026' ), array(), $future ) );
t( 'default season: shortcode season still wins', '2025' === arv_live_index_season( $years, array( 'season' => '2025' ), $rows ) );
$_GET[ ARV_LIVE_SEASON_VAR ] = '2025';
t( 'default season: ?season= still wins', '2025' === arv_live_index_season( $years, array( 'season' => '2026' ), $rows ) );
unset( $_GET[ ARV_LIVE_SEASON_VAR ] );
t( 'default season: no rows falls back to newest', '2027' === arv_live_index_season( array( '2027', '2026' ), array() ) );

echo "snow mountain wrong year:\n";
$pages = fixture();
$snow  = rows( array( page( 'snow_mountain_ranch-2026' ) ) )[0];
t( 'snow mountain 2026 board lands in 2026', '2026' === substr( $snow['iso'], 0, 4 ) );
t( 'snow mountain 2026 keeps its race day', '2026-09-12' === $snow['iso'] );
t( 'snow mountain 2026 shows its own day, not next year\'s', 'September 12' === $snow['edition']['display'] );
t( 'snow mountain calendar date unchanged', '2027-09-18' === arv_live_race_meta( 'Snow Mountain Ranch Trail Running Festival' )['iso'] );
t( 'snow mountain 2025 still 2025', '2025-09-13' === rows( array( page( 'snow_mountain_ranch-2025' ) ) )[0]['iso'] );
$GLOBALS['t_options'][ ARV_LIVE_OPTION ] = array();
$snow = rows( array( page( 'snow_mountain_ranch-2026' ) ) )[0];
t( 'snow mountain with no board clock never shows 2027', '2027' !== substr( $snow['iso'], 0, 4 ) );
$pages = fixture();
$rows  = rows( $pages );
$today = current_time( 'Y-m-d' );
$bad   = array();
foreach ( $rows as $row ) {
	$y = arv_live_year_from_slug( str_replace( '_', '-', basename( $row['url'] ) ) );
	if ( '' !== $y && substr( $row['iso'], 0, 4 ) !== $y ) {
		$bad[] = $row['url'];
	}
}
t( 'no row listed under a year its board slug does not name', empty( $bad ) );
t( 'no 2027 season on 2026-12-18 fixture', ! in_array( '2027', arv_live_index_years( $rows ), true ) );
t( 'race calendar dates untouched', '2027-10-30' === $GLOBALS['t_races'][1]['iso'] );

echo "live this weekend:\n";
$pages = fixture();
$GLOBALS['t_races'][] = race( 'Old Pueblo', '2026-12-17', 'old_pueblo-2026' );
$GLOBALS['t_races'][] = race( 'Edge Day Race', '2026-12-21', 'edge_day-2026' );
$pages[]              = page( 'old_pueblo-2026' );
$pages[]              = page( 'edge_day-2026' );
$rows                 = rows( $pages );
$names                = array_map(
	function ( $r ) {
		return $r['name'];
	},
	arv_live_index_this_weekend( $rows )
);
t( 'Desert Solstice 2026-12-19 is live this weekend', in_array( 'Desert Solstice Track Invitational', $names, true ) );
t( 'a race 3 days out (2026-12-21) is included', in_array( 'Edge Day Race', $names, true ) );
t( 'a race 4+ days out (2026-12-23) is excluded', ! in_array( 'Far Out Race', $names, true ) );
t( 'a past race (2026-12-17) is excluded', ! in_array( 'Old Pueblo', $names, true ) );
$html = arv_live_index_weekend( $rows );
t( 'weekend block says Live this weekend', false !== strpos( $html, 'Live this weekend' ) );
t( 'solstice button goes to its board', false !== strpos( $html, 'href="https://live.aravaiparunning.com/#/desert_solstice-2026"' ) );
t( 'weekend block has no em dash', false === strpos( $html, "\u{2014}" ) );
t( 'empty weekend renders nothing', '' === arv_live_index_weekend( rows( array( page( 'javelina_jundred-2026' ) ) ) ) );

echo "render:\n";
$GLOBALS['t_pages'] = array();
foreach ( fixture() as $pg ) {
	$GLOBALS['t_pages'][ $pg['id'] ] = $pg;
}
$html = arv_live_index_render( array() );
$wk   = strpos( $html, 'Live this weekend' );
$sw   = strpos( $html, 'arv-live-index__seasons' );
t( 'render: weekend block sits above the season switcher', false !== $wk && false !== $sw && $wk < $sw );
t( 'render: 2026 is the current season', false !== strpos( $html, 'is-current" aria-current="page">2026<' ) );
t( 'render: snow mountain listed in 2026', false !== strpos( $html, 'snow_mountain_ranch-2026' ) );
t( 'render: no 2027 season button', false === strpos( $html, '>2027<' ) );
file_put_contents( sys_get_temp_dir() . '/arv-live-index.html', $html );

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
