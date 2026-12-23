<?php
/**
 * Event options form (includes/event-options.php), without WordPress or the
 * network: what the confirmation email repeats, and the hourly limits.
 *
 * Run: php scripts/test/event-options-test.php
 *
 * @package Aravaipa_Elements
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['t_trans'] = array();
$GLOBALS['t_mail']  = array();
$GLOBALS['t_posts'] = array();
$GLOBALS['t_ip']    = '203.0.113.1';

function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function add_shortcode( ...$a ) {}
function get_transient( $k ) { return $GLOBALS['t_trans'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['t_trans'][ $k ] = $v; }
function wp_salt( $s ) { return 'salt'; }
function arv_rt_apply_rr_request_ip() { return $GLOBALS['t_ip']; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $s ) ); }
function sanitize_text_field( $s ) { return trim( $s ); }
function sanitize_textarea_field( $s ) { return trim( $s ); }
function sanitize_email( $s ) { return trim( $s ); }
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function wp_unslash( $s ) { return $s; }
function esc_url_raw( $s ) { return $s; }
function remove_accents( $s ) { return $s; }
function wp_verify_nonce( $n, $a ) { return true; }
function add_query_arg( $k, $v, $u ) { return $u . '?' . $k . '=' . $v; }
function wp_insert_post( $p ) { $GLOBALS['t_posts'][] = $p; }
function wp_mail( $to, $subject, $body, $headers ) { $GLOBALS['t_mail'][] = compact( 'to', 'subject', 'body' ); }
function wp_safe_redirect( $u ) { throw new Exception( $u ); } // The handler exits after each redirect.

require __DIR__ . '/../../includes/event-options.php';

$fails = 0;
function check( $label, $ok ) {
	global $fails;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	$fails += $ok ? 0 : 1;
}

// Louisville's window has closed, so test the handler against an open copy of it.
$src = file_get_contents( __DIR__ . '/../../includes/event-options.php' );
preg_match( '/function arv_event_options_handle\(\) \{.*?\n\}\n/s', $src, $m );
eval( str_replace( array( 'arv_event_options_handle()', 'arv_event_options_closed( $ev )' ), array( 't_handle()', 'false' ), $m[0] ) );

$GLOBALS['t_trans'][ 'arv_evopt_roster_' . md5( 'louisville_trail_race-2026' ) ] = array( 'ada runner' );

function submit( $name, $email ) {
	$_POST = array(
		'event'        => 'louisville-2026',
		'back'         => 'https://example.test/louisville/',
		'_arv_evopt'   => 'n',
		'runner_name'  => $name,
		'runner_email' => $email,
		'distance'     => '10K',
		'choice'       => 'stay',
		'note'         => 'Visit spam.example now',
	);
	try {
		t_handle();
	} catch ( Exception $e ) {
		return $e->getMessage();
	}
}

submit( 'Ada Runner', 'ada@example.test' );
$mail = $GLOBALS['t_mail'][0];
check( 'a registered runner is greeted by name', 0 === strpos( $mail['body'], "Hi Ada Runner,\n" ) && false !== strpos( $mail['body'], 'Name: Ada Runner' ) );
check( 'the note is not in the email', false === strpos( $mail['body'], 'spam.example' ) );
check( 'the note is kept on the request', 'Visit spam.example now' === $GLOBALS['t_posts'][0]['meta_input']['_evopt_note'] );

submit( 'Win big at spam.example', 'stranger@example.test' );
$mail = $GLOBALS['t_mail'][1];
check( 'a name that is not on the roster is not in the email', 0 === strpos( $mail['body'], "Hi,\n" ) && false === strpos( $mail['body'], 'spam.example' ) );

$GLOBALS['t_trans'] = array_slice( $GLOBALS['t_trans'], 0, 1 );
$GLOBALS['t_mail']  = array();
for ( $i = 1; $i <= 6; $i++ ) {
	$GLOBALS['t_ip'] = '203.0.113.' . ( 10 + $i );
	$to              = submit( 'Ada Runner', 'ADA@example.test' );
}
check( 'one address gets 5 emails an hour from many visitors', 5 === count( $GLOBALS['t_mail'] ) && false !== strpos( $to, 'arv_evopt=many' ) );

$GLOBALS['t_mail']  = array();
$GLOBALS['t_posts'] = array();
$GLOBALS['t_ip']    = '203.0.113.99';
for ( $i = 1; $i <= 6; $i++ ) {
	$to = submit( 'Ada Runner', "r{$i}@example.test" );
}
check( 'one visitor reaches 5 addresses an hour', 5 === count( $GLOBALS['t_mail'] ) && 5 === count( $GLOBALS['t_posts'] ) && false !== strpos( $to, 'arv_evopt=many' ) );

echo $fails ? "\n{$fails} failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
