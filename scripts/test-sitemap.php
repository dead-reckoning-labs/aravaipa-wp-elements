<?php
/**
 * Tests for includes/sitemap.php with stubbed WordPress.
 *
 *   php scripts/test-sitemap.php
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['t_filters'] = array();
$GLOBALS['t_meta']    = array();
$GLOBALS['t_options'] = array();

function add_filter( $h, $cb, $p = 10, $a = 1 ) {
	$GLOBALS['t_filters'][ $h ][] = array( $cb, $a );
	return true;
}
function add_action( $h, $cb, $p = 10, $a = 1 ) {
	return add_filter( $h, $cb, $p, $a );
}
function apply_filters( $h, $v, ...$args ) {
	foreach ( $GLOBALS['t_filters'][ $h ] ?? array() as $f ) {
		$v = call_user_func_array( $f[0], array_slice( array_merge( array( $v ), $args ), 0, max( 1, $f[1] ) ) );
	}
	return $v;
}
function get_option( $k, $d = false ) {
	return $GLOBALS['t_options'][ $k ] ?? $d;
}
function get_post_meta( $id, $k, $s = false ) {
	return $GLOBALS['t_meta'][ $id ][ $k ] ?? '';
}
function wp_unslash( $v ) {
	return $v;
}
function esc_url( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_XML1, 'UTF-8' );
}
function get_permalink( $p ) {
	return 'https://www.aravaiparunning.com/' . ( $p->post_type === 'post' ? '2026/01/01/' : '' ) . $p->post_name . '/';
}
function mkp( $id, $name, $type = 'page', $mod = '2026-11-02 17:04:05', $extra = array() ) {
	return (object) array_merge(
		array(
			'ID'                => $id,
			'post_name'         => $name,
			'post_type'         => $type,
			'post_status'       => 'publish',
			'post_password'     => '',
			'post_parent'       => 0,
			'post_modified_gmt' => $mod,
		),
		$extra
	);
}
$GLOBALS['t_posts'] = array(
	mkp( 10, 'javelina-jundred', 'page', '2026-11-30 01:02:03' ),
	mkp( 11, 'javelina-jundred-2024', 'page', '2024-11-01 00:00:00', array( 'post_parent' => 500 ) ), // live-results child
	mkp( 12, 'share-only-draft' ),
	mkp( 13, 'secret', 'page', '2026-01-01 00:00:00', array( 'post_password' => 'x' ) ),
	mkp( 14, 'raised-by-rams-2024', 'page', '2024-05-01 00:00:00' ),
	mkp( 15, 'raised-by-rams' ),
	mkp( 16, 'results-2024', 'page', '2025-01-03 00:00:00' ),
	mkp( 17, 'results' ),
	mkp( 18, 'sonoran-cup-2026' ),
	mkp( 19, 'sonoran-cup' ),
	mkp( 20, 'madeline-island-marathon-joins-aravaipa', 'post', '2026-10-05 20:00:00' ),
	mkp( 21, 'adventure-landing' ),
	mkp( 22, 'oldrace-2023', 'page', '2023-01-01 00:00:00' ), // no base page: kept
);
function get_posts( $args ) {
	return $GLOBALS['t_posts'];
}
$GLOBALS['t_meta'][11]['_arv_live_slug'] = 'javelina-jundred';
$GLOBALS['t_options']['vaip_noindex_page_ids'] = array( 12 );
// Like arv-adventures-temp-noindex.php: hides page 21 through the core sitemap filter.
add_filter(
	'wp_sitemaps_posts_query_args',
	function ( $a, $pt ) {
		if ( 'page' === $pt ) {
			$a['post__not_in'] = array_merge( $a['post__not_in'] ?? array(), array( 21 ) );
		}
		return $a;
	},
	10,
	2
);

require dirname( __DIR__ ) . '/includes/sitemap.php';

$fails = 0;
$count = 0;
function ok( $c, $m ) {
	global $fails, $count;
	$count++;
	if ( ! $c ) {
		$fails++;
		echo "FAIL: $m\n";
	}
}

$rows = arv_sitemap_entries( 2026 );
$urls = array_column( $rows, 'lastmod', 'url' );
$has  = function ( $slug ) use ( $urls ) {
	foreach ( array_keys( $urls ) as $u ) {
		if ( false !== strpos( $u, '/' . $slug . '/' ) ) {
			return true;
		}
	}
	return false;
};
ok( $has( 'javelina-jundred' ), 'live race page stays' );
ok( '2026-11-30T01:02:03Z' === $urls['https://www.aravaiparunning.com/javelina-jundred/'], 'lastmod is the real post_modified_gmt' );
ok( ! $has( 'javelina-jundred-2024' ), 'redirected live-results page is excluded' );
ok( ! $has( 'share-only-draft' ), 'noindex (vaip_noindex_page_ids) page is excluded' );
ok( ! $has( 'adventure-landing' ), 'page hidden by a wp_sitemaps_posts_query_args filter is excluded' );
ok( ! $has( 'secret' ), 'password page is excluded' );
ok( ! $has( 'raised-by-rams-2024' ) && $has( 'raised-by-rams' ), 'dead-season page dropped, current edition page kept' );
ok( $has( 'results-2024' ), 'results-<year> archive kept' );
ok( $has( 'sonoran-cup-2026' ), 'current year page never dropped (rollover rule)' );
ok( $has( 'oldrace-2023' ), 'year page without a current base page kept' );
ok( $has( 'madeline-island-marathon-joins-aravaipa' ), 'posts stay' );
ok( 8 === count( $rows ), 'row count ' . count( $rows ) );

$GLOBALS['t_meta'][11]['_arv_live_slug'] = 'javelina-jundred';
add_filter( 'arv_prefer_live_board', '__return_false_t' );
function __return_false_t() {
	return false;
}
ok( in_array( 'https://www.aravaiparunning.com/javelina-jundred-2024/', array_column( arv_sitemap_entries( 2026 ), 'url' ), true ), 'live page comes back when the board redirect is off' );
$GLOBALS['t_filters']['arv_prefer_live_board'] = array();

add_filter(
	'arv_sitemap_exclude',
	function ( $why, $p ) {
		return 19 === (int) $p->ID ? 'test' : $why;
	},
	10,
	2
);
ok( ! in_array( 'https://www.aravaiparunning.com/sonoran-cup/', array_column( arv_sitemap_entries( 2026 ), 'url' ), true ), 'arv_sitemap_exclude filter extends exclusions' );

$xml = arv_sitemap_xml( $rows );
libxml_use_internal_errors( true );
$doc = simplexml_load_string( $xml );
ok( false !== $doc && 8 === count( $doc->url ), 'output parses as XML with 8 urls' );
ok( false === strpos( $xml, '<priority>' ) && false === strpos( $xml, '<changefreq>' ), 'no priority or changefreq padding' );
ok( 0 === preg_match( '/\x{2014}/u', file_get_contents( dirname( __DIR__ ) . '/includes/sitemap.php' ) ), 'no em dash in sitemap.php' );

$_SERVER['REQUEST_URI'] = '/sitemap.xml?x=1';
ok( arv_sitemap_is_request(), '/sitemap.xml matches' );
$_SERVER['REQUEST_URI'] = '/race-results-sitemap.xml';
ok( ! arv_sitemap_is_request(), 'race-results sitemap is left alone' );

echo "$count checks, $fails failed\n";
exit( $fails ? 1 : 0 );
