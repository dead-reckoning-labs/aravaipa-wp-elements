<?php
/**
 * [app_badges] without WordPress: which badges render per app, lazy loading,
 * alt text and sizes, escaping, no card styling, and that the store URLs in
 * the config are the ones checked live.
 *
 * Run: php scripts/test-app-badges.php [stores.json]
 *
 * @package Aravaipa_Elements
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARV_ELEMENTS_URL', 'https://www.aravaiparunning.com/wp-content/plugins/aravaipa-elements/' );
define( 'ARV_ELEMENTS_VERSION', 'test' );
define( 'ARV_ELEMENTS_PATH', dirname( __DIR__ ) . '/' );

$GLOBALS['t_shortcodes'] = array();
$GLOBALS['t_filters']    = array();

function add_shortcode( $tag, $cb ) {
	$GLOBALS['t_shortcodes'][ $tag ] = $cb;
}
function apply_filters( $hook, $value ) {
	if ( isset( $GLOBALS['t_filters'][ $hook ] ) ) {
		return call_user_func( $GLOBALS['t_filters'][ $hook ], $value );
	}
	return $value;
}
function shortcode_atts( $pairs, $atts ) {
	$out = array();
	foreach ( $pairs as $k => $v ) {
		$out[ $k ] = array_key_exists( $k, $atts ) ? $atts[ $k ] : $v;
	}
	return $out;
}
function esc_attr( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES );
}
function wp_strip_all_tags( $s ) {
	return trim( strip_tags( preg_replace( '#<(script|style)[^>]*?>.*?</\\1>#si', '', (string) $s ) ) );
}
function esc_url( $s ) {
	$s = (string) $s;
	if ( ! preg_match( '#^https?://#i', $s ) ) {
		return '';
	}
	return htmlspecialchars( $s, ENT_QUOTES );
}

require ARV_ELEMENTS_PATH . 'includes/app-badges.php';

$fails = 0;
function check( $tag, $ok ) {
	global $fails;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $tag . "\n";
	if ( ! $ok ) {
		++$fails;
	}
}

$sc  = $GLOBALS['t_shortcodes']['app_badges'] ?? null;
$obs = $sc ? call_user_func( $sc, array( 'app' => 'obsession' ) ) : '';
$rg  = $sc ? call_user_func( $sc, array( 'app' => 'racegoat' ) ) : '';

$ios_obs  = 'https://apps.apple.com/us/app/obsession-running/id6807565141';
$play_obs = 'https://play.google.com/store/apps/details?id=run.obsession.app';
$play_rg  = 'https://play.google.com/store/apps/details?id=com.racegoat.app';

$p_ios  = strpos( $obs, 'href="' . $ios_obs . '"' );
$p_play = strpos( $obs, 'href="' . htmlspecialchars( $play_obs, ENT_QUOTES ) . '"' );
check(
	'render.obsession_both',
	false !== $p_ios && false !== $p_play && $p_ios < $p_play
		&& 1 === substr_count( $obs, 'app-store-badge-black-en-us.svg' )
		&& 1 === substr_count( $obs, 'google-play-badge-en.png' )
);

check(
	'render.racegoat_play_only',
	false !== strpos( $rg, 'href="' . htmlspecialchars( $play_rg, ENT_QUOTES ) . '"' )
		&& false === strpos( $rg, 'apps.apple.com' )
		&& false === strpos( $rg, 'app-store-badge' )
		&& 1 === substr_count( $rg, 'google-play-badge-en.png' )
);

check(
	'render.unknown_empty',
	'' === call_user_func( $sc, array( 'app' => 'strava' ) )
		&& '' === call_user_func( $sc, array() )
		&& '' === call_user_func( $sc, '' )
);

$imgs_ok = 2 === preg_match_all( '#<img [^>]*>#', $obs, $m );
foreach ( $m[0] as $img ) {
	$imgs_ok = $imgs_ok
		&& false !== strpos( $img, 'loading="lazy"' )
		&& false !== strpos( $img, 'decoding="async"' )
		&& preg_match( '#width="\d+"#', $img )
		&& preg_match( '#height="\d+"#', $img );
}
$links_ok = 2 === preg_match_all( '#<a [^>]*>#', $obs, $a );
foreach ( $a[0] as $link ) {
	$links_ok = $links_ok && false !== strpos( $link, 'target="_blank"' ) && false !== strpos( $link, 'rel="noopener"' );
}
check(
	'render.lazy_alt_size',
	$imgs_ok && $links_ok
		&& false !== strpos( $obs, 'alt="Download on the App Store"' )
		&& false !== strpos( $obs, 'alt="Get it on Google Play"' )
		&& false !== strpos( $obs, 'width="120" height="40"' )
		&& false !== strpos( $obs, 'width="155" height="60"' )
);

// Hostile config through the filter: quotes and markup must be escaped and a
// javascript: URL must not survive.
$GLOBALS['t_filters']['arv_app_badges_stores'] = function ( $s ) {
	$s['evil'] = array(
		'name'    => '"><script>alert(1)</script>',
		'ios'     => 'javascript:alert(1)',
		'android' => 'https://example.com/?a="><script>x</script>',
	);
	return $s;
};
$evil = call_user_func( $sc, array( 'app' => 'evil', 'align' => '"><b>' ) );
unset( $GLOBALS['t_filters']['arv_app_badges_stores'] );
check(
	'render.escaped',
	'' !== $evil && false === strpos( $evil, '<script' ) && false === stripos( $evil, 'javascript:' ) && false === strpos( $evil, '<b>' )
);

$lab = call_user_func( $sc, array( 'app' => 'obsession', 'label' => 'Get the <b>Obsession</b> app' ) );
check(
	'render.label',
	false !== strpos( $lab, '>Get the Obsession app</p>' )
		&& false === strpos( $lab, '<b>' )
		&& false === strpos( $obs, 'arv-app-badges__label' )
);

$all = $obs . $rg . $lab . call_user_func( $sc, array( 'app' => 'obsession', 'align' => 'center' ) );
check(
	'render.no_card_styles',
	! preg_match( '#border(-left|-right|-top|-bottom)?\s*:|box-shadow|background|outline\s*:|filter\s*:|border-radius|<style#i', $all )
		&& false !== strpos( $all, 'justify-content:center' )
);

// Optional: path to a stores.json from a live check ({app: {ios|android: {url}}}).
$stores_json = $argv[1] ?? '';
$cfg         = arv_app_badges_stores();
$ok          = $cfg['obsession']['ios'] === $ios_obs
	&& $cfg['obsession']['android'] === $play_obs
	&& $cfg['racegoat']['android'] === $play_rg
	&& '' === $cfg['racegoat']['ios'];
if ( '' !== $stores_json ) {
	$ok = $ok && is_readable( $stores_json );
}
if ( '' !== $stores_json && is_readable( $stores_json ) ) {
	$d  = json_decode( (string) file_get_contents( $stores_json ), true );
	$ok = $ok
		&& $d['obsession']['ios']['url'] === $cfg['obsession']['ios']
		&& $d['obsession']['android']['url'] === $cfg['obsession']['android']
		&& $d['racegoat']['android']['url'] === $cfg['racegoat']['android']
		&& ( null === $d['racegoat']['ios'] ? '' === $cfg['racegoat']['ios'] : $d['racegoat']['ios']['url'] === $cfg['racegoat']['ios'] );
}
check( 'config.matches_stores', $ok );

exit( $fails ? 1 : 0 );
