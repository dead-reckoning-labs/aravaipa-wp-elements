<?php
/**
 * Tests for the Rides editor (storage, validation, draft/publish, revisions) with a stubbed WordPress.
 *
 *   php rides/tests/editor.php
 *
 * Prints one line per tagged check: "PASS <tag>" or "FAIL <tag>" (plus detail lines), and exits
 * non-zero if any check failed.
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['rides_options'] = array();
$GLOBALS['rides_hooks']   = array();

function add_filter( $hook, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['rides_hooks'][ $hook ][] = $cb;
	return true;
}
function add_action( $hook, $cb, $prio = 10, $args = 1 ) {
	return add_filter( $hook, $cb, $prio, $args );
}
function get_option( $k, $d = false ) {
	return array_key_exists( $k, $GLOBALS['rides_options'] ) ? $GLOBALS['rides_options'][ $k ] : $d;
}
function update_option( $k, $v, $autoload = null ) {
	$GLOBALS['rides_options'][ $k ]          = $v;
	$GLOBALS['rides_autoload'][ $k ]         = $autoload;
	return true;
}
function delete_option( $k ) {
	unset( $GLOBALS['rides_options'][ $k ] );
	return true;
}
function wp_unslash( $v ) {
	return $v;
}
function esc_attr( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function plugins_url( $path, $file ) {
	return 'https://aravaiparides.com/wp-content/plugins/aravaipa-rides/' . ltrim( $path, '/' );
}

// Roles, users, nonces, HTTP and cache stubs.
class Rides_Test_Role {
	public $caps = array();
	public function has_cap( $c ) {
		return ! empty( $this->caps[ $c ] );
	}
	public function add_cap( $c ) {
		$this->caps[ $c ] = true;
	}
}
$GLOBALS['rides_roles'] = array(
	'administrator' => new Rides_Test_Role(),
	'editor'        => new Rides_Test_Role(),
	'author'        => new Rides_Test_Role(),
	'subscriber'    => new Rides_Test_Role(),
);
$GLOBALS['rides_user'] = (object) array( 'ID' => 7, 'display_name' => 'Matthew Van Loan', 'role' => 'editor' );
function get_role( $r ) {
	return $GLOBALS['rides_roles'][ $r ] ?? null;
}
function wp_get_current_user() {
	return $GLOBALS['rides_user'];
}
function current_user_can( $cap ) {
	$role = get_role( $GLOBALS['rides_user']->role );
	return $role && $role->has_cap( $cap );
}
function wp_create_nonce( $action ) {
	return substr( md5( 'n|' . $action . '|' . $GLOBALS['rides_user']->ID ), 0, 10 );
}
function wp_verify_nonce( $n, $action ) {
	return is_string( $n ) && hash_equals( wp_create_nonce( $action ), $n ) ? 1 : false;
}
$GLOBALS['rides_purges']      = array();
$GLOBALS['rides_cache_flush'] = 0;
$GLOBALS['rides_http_fail']   = false;
$GLOBALS['rides_errlog']      = array();
function wp_cache_flush() {
	$GLOBALS['rides_cache_flush']++;
	return true;
}
function wp_remote_request( $url, $args ) {
	$GLOBALS['rides_purges'][] = array( $url, $args );
	if ( 'throw' === $GLOBALS['rides_http_fail'] ) {
		throw new RuntimeException( 'boom' );
	}
	return $GLOBALS['rides_http_fail'] ? array( 'error' => true ) : array( 200, '' );
}
function is_wp_error( $r ) {
	return is_array( $r ) && ! empty( $r['error'] );
}
function wp_remote_retrieve_response_code( $r ) {
	return $r[0] ?? 0;
}
function has_action( $h ) {
	return ! empty( $GLOBALS['rides_hooks'][ $h ] );
}
function do_action( $h ) {
	foreach ( $GLOBALS['rides_hooks'][ $h ] ?? array() as $cb ) {
		$cb();
	}
}

// Admin stubs.
$GLOBALS['rides_menu'] = array();
function add_menu_page( $title, $menu, $cap, $slug, $cb, $icon = '', $pos = null ) {
	$GLOBALS['rides_menu'][] = array( 'top', $title, $cap, $slug, $cb, $icon );
}
function add_submenu_page( $parent, $title, $menu, $cap, $slug, $cb ) {
	$GLOBALS['rides_menu'][] = array( 'sub', $title, $cap, $slug, $cb, $parent );
}
function admin_url( $p = '' ) {
	return 'https://aravaiparides.com/wp-admin/' . $p;
}
function sanitize_key( $k ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) );
}
function get_current_user_id() {
	return $GLOBALS['rides_user']->ID;
}
function set_transient( $k, $v, $t ) {
	$GLOBALS['rides_transients'][ $k ] = $v;
	return true;
}
function get_transient( $k ) {
	return $GLOBALS['rides_transients'][ $k ] ?? false;
}
function delete_transient( $k ) {
	unset( $GLOBALS['rides_transients'][ $k ] );
	return true;
}

require dirname( __DIR__ ) . '/aravaipa-rides.php';
require_once RIDES_DIR . '/includes/admin.php';

$GLOBALS['rides_fails'] = 0;

/**
 * Report one tagged check.
 *
 * @param string $tag    Tag.
 * @param bool   $cond   Passed.
 * @param string $detail Detail on failure.
 */
function check( $tag, $cond, $detail = '' ) {
	if ( $cond ) {
		echo "PASS $tag\n";
		return;
	}
	$GLOBALS['rides_fails']++;
	echo "FAIL $tag\n";
	if ( '' !== $detail ) {
		echo "  $detail\n";
	}
}

/** Reset options and the rides_data cache. */
function fresh() {
	$GLOBALS['rides_options'] = array();
	rides_data_flush();
}

/** Shipped file, decoded. */
function shipped( $name ) {
	return json_decode( (string) file_get_contents( RIDES_DIR . '/data/' . $name . '.json' ), true );
}

/** Slugs of the 12 shipped events. */
function shipped_slugs() {
	return array_map(
		function ( $f ) {
			return basename( $f, '.json' );
		},
		glob( RIDES_DIR . '/data/events/*.json' )
	);
}

/** Store a published record directly in the options (storage layer only). */
function put_record( $slug, $event, $row ) {
	$GLOBALS['rides_options'][ RIDES_OPT_EVENT . $slug ] = wp_json_encode_stub(
		array( 'event' => $event, 'row' => $row, 'modified' => 1, 'user' => 'test' )
	);
	$s   = $GLOBALS['rides_options'][ RIDES_OPT_SLUGS ] ?? array();
	$s[] = $slug;
	$GLOBALS['rides_options'][ RIDES_OPT_SLUGS ] = array_values( array_unique( $s ) );
	rides_data_flush();
}
function wp_json_encode_stub( $v ) {
	return json_encode( $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}
function row_for( $slug ) {
	foreach ( shipped( 'rides' )['events'] as $r ) {
		if ( $r['slug'] === $slug ) {
			return $r;
		}
	}
	return null;
}
function slugs_of( $rides ) {
	return array_column( $rides['events'], 'slug' );
}

/**
 * Post a rendered form the way a browser would: successful controls only (checked boxes,
 * selected options, no <template> content), then pack them like admin.js does.
 */
function form_post( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>' );
	libxml_clear_errors();
	$pairs = array();
	$xp    = new DOMXPath( $doc );
	foreach ( $xp->query( '//input | //textarea | //select' ) as $el ) {
		for ( $p = $el->parentNode; $p; $p = $p->parentNode ) {
			if ( 'template' === $p->nodeName ) {
				continue 2;
			}
		}
		$name = $el->getAttribute( 'name' );
		if ( '' === $name ) {
			continue;
		}
		if ( 'input' === $el->nodeName ) {
			$type = strtolower( $el->getAttribute( 'type' ) );
			if ( 'checkbox' === $type && ! $el->hasAttribute( 'checked' ) ) {
				continue;
			}
			$val = $el->getAttribute( 'value' );
		} elseif ( 'textarea' === $el->nodeName ) {
			$val = $el->textContent;
		} else {
			$val = '';
			foreach ( $el->getElementsByTagName( 'option' ) as $o ) {
				if ( $o->hasAttribute( 'selected' ) ) {
					$val = $o->getAttribute( 'value' );
				}
			}
		}
		$pairs[] = array( $name, $val );
	}
	// Build the nested array (later value wins, like PHP).
	$out = array();
	foreach ( $pairs as $pv ) {
		preg_match_all( '/\[([^\]]*)\]/', $pv[0], $m );
		$base  = strstr( $pv[0], '[', true );
		$base  = false === $base ? $pv[0] : $base;
		$ref   = &$out[ $base ];
		foreach ( $m[1] as $seg ) {
			if ( ! is_array( $ref ) ) {
				$ref = array();
			}
			$ref = &$ref[ $seg ];
		}
		$ref = $pv[1];
		unset( $ref );
	}
	return $out;
}

// ---------------------------------------------------------------- store.fallback
fresh();
$bad   = array();
$slugs = shipped_slugs();
foreach ( $slugs as $slug ) {
	if ( rides_data( 'events/' . $slug ) !== shipped( 'events/' . $slug ) ) {
		$bad[] = $slug;
	}
}
if ( rides_data( 'rides' ) !== shipped( 'rides' ) ) {
	$bad[] = 'rides.json';
}
check( 'store.fallback', 12 === count( $slugs ) && ! $bad, 'mismatch: ' . implode( ', ', $bad ) . ' (events: ' . count( $slugs ) . ')' );

// ---------------------------------------------------------------- store.read_stored
fresh();
$ev             = shipped( 'events/tonto' );
$ev['headline'] = 'Edited headline';
put_record( 'tonto', $ev, row_for( 'tonto' ) );
$got = rides_data( 'events/tonto' );
check(
	'store.read_stored',
	isset( $got['headline'] ) && 'Edited headline' === $got['headline'] && rides_data( 'events/sinister' ) === shipped( 'events/sinister' ),
	'stored event did not win, or another event changed'
);

// ---------------------------------------------------------------- store.row_merge
fresh();
$row         = row_for( 'sinister' );
$row['name'] = 'Sinister Edited';
put_record( 'sinister', shipped( 'events/sinister' ), $row );
$new_row = array( 'slug' => 'new-ride', 'name' => 'New Ride', 'status' => 'upcoming', 'year' => 2027 );
put_record( 'new-ride', array( 'name' => 'New Ride' ), $new_row );
$r    = rides_data( 'rides' );
$ship = shipped( 'rides' );
$ok   = count( $r['events'] ) === count( $ship['events'] ) + 1 && end( $r['events'] ) === $new_row && $r['source'] === $ship['source'];
foreach ( $ship['events'] as $i => $srow ) {
	$want = 'sinister' === $srow['slug'] ? $row : $srow;
	$ok   = $ok && $r['events'][ $i ] === $want;
}
check( 'store.row_merge', $ok, 'stored row must replace only its slug, new slugs appended' );

// ---------------------------------------------------------------- store.order
fresh();
$want_first = array( 'tonto', 'adrenaline' );
$GLOBALS['rides_options'][ RIDES_OPT_ORDER ] = $want_first;
rides_data_flush();
$got    = slugs_of( rides_data( 'rides' ) );
$rest   = array_values( array_diff( slugs_of( shipped( 'rides' ) ), $want_first ) );
check( 'store.order', $got === array_merge( $want_first, $rest ), 'got ' . implode( ',', $got ) );

// ---------------------------------------------------------------- validate.shipped_ok
$errs = array();
foreach ( shipped_slugs() as $slug ) {
	$e = rides_validate_event( shipped( 'events/' . $slug ), row_for( $slug ) );
	if ( $e ) {
		$errs[ $slug ] = $e;
	}
}
check( 'validate.shipped_ok', ! $errs, json_encode( $errs ) );

// ---------------------------------------------------------------- validate.rejects_bad
$base_e = shipped( 'events/sinister' );
$base_r = row_for( 'sinister' );
$cases  = array(
	'bad date'       => array( $base_e, array( 'date' => '2027-13-40' ) + $base_r, 'row.date' ),
	'bad end date'   => array( $base_e, array( 'date' => '2027-03-14', 'end_date' => '2027-03-13' ) + $base_r, 'row.end_date' ),
	'bad status'     => array( $base_e, array( 'status' => 'live' ) + $base_r, 'row.status' ),
	'missing name'   => array( $base_e, array( 'name' => '  ' ) + $base_r, 'row.name' ),
	'wrong type'     => array( array( 'faq' => 'not a list' ) + $base_e, $base_r, 'event.faq' ),
	'year type'      => array( $base_e, array( 'year' => '2027' ) + $base_r, 'row.year' ),
	'bad slug'       => array( $base_e, array( 'slug' => 'Bad Slug!' ) + $base_r, 'row.slug' ),
	'data uri'       => array( array( 'sponsors' => array( array( 'name' => 'X', 'logo' => 'data:image/png;base64,AAAA' ) ) ) + $base_e, $base_r, 'event.sponsors.0.logo' ),
	'base64 in text' => array( array( 'kicker' => 'x;base64,AAAA' ) + $base_e, $base_r, 'event.kicker' ),
	'javascript url' => array( array( 'live' => array( 'href' => 'javascript:alert(1)', 'label' => 'x' ) ) + $base_e, $base_r, 'event.live.href' ),
	'js register'    => array( $base_e, array( 'register' => array( 'JavaScript:alert(1)' ) ) + $base_r, 'row.register.0' ),
);
$missed = array();
foreach ( $cases as $label => $c ) {
	$e = rides_validate_event( $c[0], $c[1] );
	if ( ! isset( $e[ $c[2] ] ) ) {
		$missed[] = "$label (" . json_encode( $e ) . ')';
	}
}
check( 'validate.rejects_bad', ! $missed, 'not rejected: ' . implode( '; ', $missed ) );

// ---------------------------------------------------------------- validate.never_stores
fresh();
put_record( 'sinister', $base_e, $base_r );
$before = $GLOBALS['rides_options'];
$all_rejected = true;
foreach ( $cases as $label => $c ) {
	$all_rejected = $all_rejected && (bool) rides_store_save_draft( 'sinister', $c[0], $c[1], array( 'id' => 1, 'name' => 'T' ) );
}
$untouched = $GLOBALS['rides_options'] === $before;
$good      = ! rides_store_save_draft( 'sinister', $base_e, $base_r, array( 'id' => 1, 'name' => 'T' ) )
	&& isset( $GLOBALS['rides_options'][ RIDES_OPT_DRAFT . 'sinister' ] );
check( 'validate.never_stores', $all_rejected && $untouched && $good, "rejected=$all_rejected untouched=$untouched good_saves=$good" );

/** Set preview state for the next rides_data() reads. */
function as_preview( $on ) {
	$GLOBALS['rides_state'] = array();
	$GLOBALS['rides_options']['rides_preview_token'] = 'tok-0123456789abcdef';
	$_GET = $on ? array( 'rides_preview' => 'tok-0123456789abcdef' ) : array();
	rides_data_flush();
}
$who = array( 'id' => 7, 'name' => 'Matthew Van Loan' );

// ---------------------------------------------------------------- flow.*
fresh();
as_preview( false );
$ev             = shipped( 'events/tonto' );
$rw             = row_for( 'tonto' );
$ev['headline'] = 'Draft headline';
$rw['name']     = 'Tonto Draft';
$saved          = ! rides_store_save_draft( 'tonto', $ev, $rw, $who );
as_preview( false );
check( 'flow.draft_not_live', $saved && rides_data( 'events/tonto' ) === shipped( 'events/tonto' ) && rides_data( 'rides' ) === shipped( 'rides' ) && ! isset( $GLOBALS['rides_options'][ RIDES_OPT_EVENT . 'tonto' ] ) );
as_preview( true );
$p_ev  = rides_data( 'events/tonto' );
$p_row = array_values( array_filter( rides_data( 'rides' )['events'], fn( $r ) => 'tonto' === $r['slug'] ) )[0];
$_GET['rides_preview'] = 'wrong-token-value-xx';
$GLOBALS['rides_state'] = array();
rides_data_flush();
check( 'flow.preview_shows_draft', 'Draft headline' === ( $p_ev['headline'] ?? '' ) && 'Tonto Draft' === $p_row['name'] && rides_data( 'events/tonto' ) === shipped( 'events/tonto' ) );
as_preview( false );
$pub_err = rides_store_publish( 'tonto', $who );
as_preview( false );
check( 'flow.publish', ! $pub_err && 'Draft headline' === rides_data( 'events/tonto' )['headline'] && null === rides_store_draft( 'tonto' ) && false === ( $GLOBALS['rides_autoload'][ RIDES_OPT_EVENT . 'tonto' ] ?? null ) );
$live = rides_store_published( 'tonto' );
check( 'flow.last_edited', $live && 7 === $live['user_id'] && 'Matthew Van Loan' === $live['user'] && abs( time() - $live['modified'] ) < 5 );

// ---------------------------------------------------------------- rev.*
fresh();
as_preview( false );
$ev = shipped( 'events/stunner' );
$rw = row_for( 'stunner' );
for ( $i = 1; $i <= 12; $i++ ) {
	$ev['kicker'] = "Edit $i";
	rides_store_save_draft( 'stunner', $ev, $rw, array( 'id' => $i, 'name' => "User $i" ) );
	rides_store_publish( 'stunner', array( 'id' => $i, 'name' => "User $i" ) );
}
$revs = rides_store_revisions( 'stunner' );
check( 'rev.cap10', 10 === count( $revs ) && 'Edit 11' === $revs[0]['event']['kicker'] && 'Edit 2' === $revs[9]['event']['kicker'], 'count ' . count( $revs ) );
check( 'rev.who_when', 11 === $revs[0]['user_id'] && 'User 11' === $revs[0]['user'] && $revs[0]['modified'] > 0 && 'User 12' === $revs[0]['replaced_by'] && $revs[0]['replaced_at'] > 0 );
$r_err = rides_store_restore( 'stunner', 4, $who ); // Edit 7.
$revs2 = rides_store_revisions( 'stunner' );
check( 'rev.restore', ! $r_err && 'Edit 7' === rides_data( 'events/stunner' )['kicker'] && 'Edit 12' === $revs2[0]['event']['kicker'] && 10 === count( $revs2 ) && 7 === rides_store_published( 'stunner' )['user_id'] );
$v_err = rides_store_revert_shipped( 'stunner', $who );
check( 'rev.revert_shipped', ! $v_err && rides_data( 'events/stunner' ) === shipped( 'events/stunner' ) && rides_data( 'rides' ) === shipped( 'rides' ) && 'Edit 7' === rides_store_revisions( 'stunner' )[0]['event']['kicker'] && ! in_array( 'stunner', rides_store_slugs(), true ) );

// ---------------------------------------------------------------- cap.*
fresh();
rides_editor_maybe_upgrade();
check( 'cap.roles', get_role( 'administrator' )->has_cap( 'edit_rides' ) && get_role( 'editor' )->has_cap( 'edit_rides' ) && ! get_role( 'author' )->has_cap( 'edit_rides' ) && ! get_role( 'subscriber' )->has_cap( 'edit_rides' ) && RIDES_VERSION === get_option( 'rides_caps_version' ) && in_array( 'rides_editor_maybe_upgrade', $GLOBALS['rides_hooks']['admin_init'] ?? array(), true ) );

function post_for( $slug, $event, $row, $nonce = null ) {
	return array(
		'slug'             => $slug,
		'_wpnonce'         => null === $nonce ? wp_create_nonce( 'rides_edit_' . $slug ) : $nonce,
		'rides_event_json' => json_encode( $event ),
		'rides_row_json'   => json_encode( $row ),
	);
}
$ev           = shipped( 'events/adrenaline' );
$rw           = row_for( 'adrenaline' );
$ev['kicker'] = 'Cap test';
$snap         = $GLOBALS['rides_options'];
$GLOBALS['rides_user'] = (object) array( 'ID' => 9, 'display_name' => 'Some Author', 'role' => 'author' );
$denied = true;
foreach ( array( 'save', 'save_publish', 'publish', 'restore', 'revert', 'discard' ) as $a ) {
	$res    = rides_editor_handle( $a, post_for( 'adrenaline', $ev, $rw ) );
	$denied = $denied && ! $res['ok'] && isset( $res['errors']['access'] );
}
check( 'cap.denied', $denied && $GLOBALS['rides_options'] === $snap );
$GLOBALS['rides_user'] = (object) array( 'ID' => 7, 'display_name' => 'Matthew Van Loan', 'role' => 'editor' );
$bad1 = rides_editor_handle( 'save_publish', post_for( 'adrenaline', $ev, $rw, 'nope' ) );
$bad2 = rides_editor_handle( 'save_publish', array( 'rides_event_json' => json_encode( $ev ), 'rides_row_json' => json_encode( $rw ), 'slug' => 'adrenaline' ) );
$bad3 = rides_editor_handle( 'save_publish', post_for( 'adrenaline', $ev, $rw, wp_create_nonce( 'rides_edit_tonto' ) ) );
$unchanged = $GLOBALS['rides_options'] === $snap;
$good = rides_editor_handle( 'save_publish', post_for( 'adrenaline', $ev, $rw ) );
check( 'cap.nonce', ! $bad1['ok'] && isset( $bad1['errors']['nonce'] ) && ! $bad2['ok'] && ! $bad3['ok'] && $unchanged && $good['ok'] && 'Cap test' === rides_data( 'events/adrenaline' )['kicker'] );

// ---------------------------------------------------------------- cache.*
fresh();
$GLOBALS['rides_purges']      = array();
$GLOBALS['rides_cache_flush'] = 0;
$breeze = 0;
add_action( 'breeze_clear_all_cache', function () use ( &$breeze ) { $breeze++; } );
$ev['kicker'] = 'Purge test';
rides_editor_handle( 'save', post_for( 'adrenaline', $ev, $rw ) );
$after_save = count( $GLOBALS['rides_purges'] );
rides_editor_handle( 'publish', post_for( 'adrenaline', $ev, $rw ) );
$hosts = array_map( fn( $p ) => $p[1]['headers']['Host'] ?? '', $GLOBALS['rides_purges'] );
$ok    = 0 === $after_save && 1 === $GLOBALS['rides_cache_flush'] && 1 === $breeze
	&& array( 'aravaiparides.com', 'www.aravaiparides.com' ) === $hosts;
foreach ( $GLOBALS['rides_purges'] as $p ) {
	$ok = $ok && 'http://127.0.0.1/.*' === $p[0] && 'PURGE' === $p[1]['method'] && 'regex' === $p[1]['headers']['X-Purge-Method'];
}
$n = count( $GLOBALS['rides_purges'] );
rides_editor_handle( 'restore', post_for( 'adrenaline', $ev, $rw ) + array( 'rev' => 0 ) );
$n2 = count( $GLOBALS['rides_purges'] );
rides_editor_handle( 'revert', post_for( 'adrenaline', $ev, $rw ) );
$ok = $ok && $n2 === $n + 2 && count( $GLOBALS['rides_purges'] ) === $n2 + 2;
check( 'cache.purged_on_publish', $ok, json_encode( $hosts ) . " save=$after_save flush={$GLOBALS['rides_cache_flush']} breeze=$breeze" );

$prev_log = ini_set( 'error_log', '/dev/null' );
$GLOBALS['rides_http_fail'] = true;
$ev['kicker'] = 'Fail 1';
$r1 = rides_editor_handle( 'save_publish', post_for( 'adrenaline', $ev, $rw ) );
$GLOBALS['rides_http_fail'] = 'throw';
$ev['kicker'] = 'Fail 2';
$r2 = rides_editor_handle( 'save_publish', post_for( 'adrenaline', $ev, $rw ) );
$GLOBALS['rides_http_fail'] = false;
ini_set( 'error_log', (string) $prev_log );
check( 'cache.purge_failure_safe', $r1['ok'] && $r2['ok'] && 'Fail 2' === rides_data( 'events/adrenaline' )['kicker'] );

// ---------------------------------------------------------------- admin.*
fresh();
$GLOBALS['rides_menu'] = array();
rides_admin_menu();
$top = $GLOBALS['rides_menu'][0] ?? array();
$caps_ok = true;
foreach ( $GLOBALS['rides_menu'] as $m ) {
	$caps_ok = $caps_ok && 'edit_rides' === $m[2];
}
check( 'admin.menu', 'top' === ( $top[0] ?? '' ) && 'Rides' === $top[1] && 'rides' === $top[3] && 0 === strpos( (string) $top[5], 'dashicons-' ) && $caps_ok && in_array( 'rides_admin_menu', $GLOBALS['rides_hooks']['admin_menu'] ?? array(), true ) );

$html    = rides_admin_render_list();
$missing = array();
foreach ( shipped( 'rides' )['events'] as $r ) {
	if ( false === strpos( $html, esc_html( $r['name'] ) ) || false === strpos( $html, 'edit=' . $r['slug'] ) ) {
		$missing[] = $r['slug'];
	}
}
check( 'admin.list_rows', 12 === count( shipped_slugs() ) && ! $missing && 12 <= substr_count( $html, '<tr data-slug=' ) && false !== strpos( $html, 'Original version' ) && false !== strpos( $html, 'never moved automatically' ), 'missing: ' . implode( ',', $missing ) );

$add = function ( $name ) {
	return rides_admin_handle_list( 'add', array( 'name' => $name, '_wpnonce' => wp_create_nonce( 'rides_add' ) ) );
};
$a1 = $add( 'Tonto' );          // Collides with a shipped slug.
$a2 = $add( 'Tonto' );          // Collides with the first draft.
$a3 = $add( 'Desert <b>Dash</b> 2027' );
$bad = rides_admin_handle_list( 'add', array( 'name' => 'Nope', '_wpnonce' => 'x' ) );
$d1  = rides_store_draft( $a1['slug'] );
$html = rides_admin_render_list();
check(
	'admin.add_event',
	$a1['ok'] && 'tonto-2' === $a1['slug'] && $a2['ok'] && 'tonto-3' === $a2['slug'] && $a3['ok'] && 'desert-b-dash-b-2027' === $a3['slug']
		&& $d1 && ! rides_validate_event( $d1['event'], $d1['row'] ) && null === rides_store_published( 'tonto-2' )
		&& ! $bad['ok'] && null === rides_store_draft( 'nope' )
		&& false !== strpos( $html, 'Not published yet' ) && false === strpos( $html, '<b>Dash' ),
	json_encode( array( $a1, $a2, $a3 ) )
);

// Move: tonto up one place, stored as the order.
fresh();
$before = array_column( rides_admin_rows(), 'slug' );
$ti     = array_search( 'tonto', $before, true );
$mv     = rides_admin_handle_list( 'move', array( 'slug' => 'tonto', 'dir' => 'up', '_wpnonce' => wp_create_nonce( 'rides_order' ) ) );
$after  = array_column( rides_admin_rows(), 'slug' );
check( 'admin.reorder', $mv['ok'] && $ti > 0 && 'tonto' === $after[ $ti - 1 ] && $before[ $ti - 1 ] === $after[ $ti ] && count( $after ) === count( $before ) );

// ---------------------------------------------------------------- edit.*
fresh();
$bad = array();
foreach ( shipped_slugs() as $slug ) {
	$ev   = shipped( 'events/' . $slug );
	$rw   = row_for( $slug );
	$post = form_post( rides_form_fields( $ev, $rw ) );
	list( $e2, $r2 ) = rides_form_collect( $post );
	list( $e3, $r3 ) = rides_form_collect( array( 'rides_json' => json_encode( $post['rides'] ) ) );
	if ( $e2 !== $ev || $r2 !== $rw || $e3 !== $ev || $r3 !== $rw ) {
		$bad[] = $slug;
	}
}
check( 'edit.roundtrip_all', 12 === count( shipped_slugs() ) && ! $bad, 'not lossless: ' . implode( ',', $bad ) );

$ev   = shipped( 'events/sinister' );
$rw   = row_for( 'sinister' );
$post = form_post( rides_form_fields( $ev, $rw ) );
$faq  = &$post['rides']['event']['keys']['faq']['items'];
$n    = count( $faq );
$faq[0]['__pos'] = $n + 5;                                      // Move the first question to the end.
$faq[1]['__del'] = '1';                                          // Remove the second.
$faq['new1'] = array( '__pos' => '-1', '__t' => 'o', 'keys' => array( 'q' => array( '__t' => 's', 'v' => 'New question' ), 'a' => array( '__t' => 'l', 'items' => array( array( '__pos' => 0, '__t' => 's', 'v' => 'New answer' ) ) ) ) ); // Add at the top.
unset( $faq );
list( $e2 ) = rides_form_collect( $post );
$want = $ev['faq'];
$first = array_shift( $want );
array_shift( $want );
$want = array_merge( array( array( 'q' => 'New question', 'a' => array( 'New answer' ) ) ), $want, array( $first ) );
check( 'edit.repeater_ops', $n >= 3 && $e2['faq'] === $want && ! rides_validate_event( $e2, $rw ) );

// Empty sponsors list still offers a template row with name, logo and link.
$html_sp = rides_form_fields( array( 'name' => 'X', 'sponsors' => array() ), array( 'slug' => 'x', 'name' => 'X', 'status' => 'upcoming' ) );
$post = form_post( rides_form_fields( $ev, $rw ) );
$sp   = $post['rides']['event']['keys']['sponsors']['items'] ?? null;
$mp_ok = false !== strpos( $html_sp, 'rides-media-pick' ) && false !== strpos( $html_sp, '[keys][logo][v]' );
if ( is_array( $sp ) && $sp ) {
	$first_key = array_key_first( $sp );
	$sp[ $first_key ]['keys']['logo']['v'] = 'https://aravaiparides.com/wp-content/uploads/2026/12/sponsor.png';
	$post['rides']['event']['keys']['sponsors']['items'] = $sp;
	list( $e2, $r2 ) = rides_form_collect( $post );
	$url_ok = 'https://aravaiparides.com/wp-content/uploads/2026/12/sponsor.png' === $e2['sponsors'][0]['logo'] && ! rides_validate_event( $e2, $r2 );
	$sp[ $first_key ]['keys']['logo']['v'] = 'data:image/png;base64,iVBORw0KGgo=';
	$post['rides']['event']['keys']['sponsors']['items'] = $sp;
	list( $e3, $r3 ) = rides_form_collect( $post );
	$data_rejected = isset( rides_validate_event( $e3, $r3 )['event.sponsors.0.logo'] );
} else {
	$url_ok = $data_rejected = false;
}
check( 'edit.media_url', $mp_ok && $url_ok && $data_rejected, "picker=$mp_ok url=$url_ok data_rejected=$data_rejected" );

$xss = rides_form_fields( array( 'name' => '<script>alert(1)</script>', 'kicker' => '"><img src=x onerror=1>' ), array( 'slug' => 'x', 'name' => '<script>x</script>', 'status' => 'upcoming' ) );
check( 'edit.escaped', false === stripos( $xss, '<script' ) && false === stripos( $xss, '<img src=x' ) && false !== strpos( $xss, '&lt;script&gt;' ) );

// Edit screen renders with the actions and the rollover note.
fresh();
$GLOBALS['rides_options']['rides_preview_token'] = 'tok-0123456789abcdef';
rides_store_save_draft( 'sinister', shipped( 'events/sinister' ), row_for( 'sinister' ), $who );
$page = rides_admin_render_edit( 'sinister' );
check( 'edit.screen', false !== strpos( $page, 'Save draft' ) && false !== strpos( $page, '>Publish<' ) && false !== strpos( $page, 'rides_preview=tok-0123456789abcdef' ) && false !== strpos( $page, 'never moved automatically' ) && false !== strpos( $page, 'Sponsors' ) && false !== strpos( $page, 'Choose from Media Library' ), json_encode( array( strpos( $page, 'Save draft' ), strpos( $page, '>Publish<' ), strpos( $page, 'rides_preview=' ), strpos( $page, 'never moved' ), strpos( $page, 'Sponsors' ), strpos( $page, 'Choose from' ), substr( $page, 0, 300 ) ) ) );

// ---------------------------------------------------------------- rollover.*
fresh();
$ev = shipped( 'events/frenzy-hills' );
$rw = row_for( 'frenzy-hills' );
$rw['date']       = '2026-01-10';
$rw['year']       = 2026;
$rw['date_label'] = 'January 10, 2026';
$rw['status']     = 'past';
$ev['date_label'] = 'January 10, 2026';
rides_editor_handle( 'save_publish', post_for( 'frenzy-hills', $ev, $rw ) );
$live_row = array_values( array_filter( rides_data( 'rides' )['events'], fn( $r ) => 'frenzy-hills' === $r['slug'] ) )[0];
$listed   = array_values( array_filter( rides_events( '2026-12-07', true ), fn( $r ) => 'frenzy-hills' === $r['slug'] ) )[0];
check( 'rollover.past_stays_past', $live_row === $rw && 'January 10, 2026' === rides_data( 'events/frenzy-hills' )['date_label'] && $listed['is_past'] && 'past' === $listed['status'] && '2026-01-10' === $listed['date'] && 2026 === $listed['year'] );

// An upcoming row whose date has gone by keeps its stored status and date: only the display treats it as past.
fresh();
$rw2           = row_for( 'insomniac' );
$rw2['date']   = '2025-05-01';
$rw2['year']   = 2025;
$rw2['status'] = 'upcoming';
rides_editor_handle( 'save_publish', post_for( 'insomniac', shipped( 'events/insomniac' ), $rw2 ) );
rides_data_flush();
$stored   = rides_store_published( 'insomniac' )['row'];
$src      = '';
foreach ( glob( RIDES_DIR . '/includes/*.php' ) as $f ) {
	$src .= file_get_contents( $f );
}
$no_math = ! preg_match( '/strtotime\(\s*[\'"]\+\s*1\s*year|modify\(\s*[\'"]\+\s*1\s*year|year[\'"]?\]?\s*\+\s*1\b|\+\s*YEAR_IN_SECONDS/i', $src );
check( 'rollover.no_auto_dates', $stored === $rw2 && $no_math && false !== strpos( (string) @file_get_contents( RIDES_DIR . '/includes/admin.php' ), 'never moved automatically' ) );

exit( $GLOBALS['rides_fails'] ? 1 : 0 );
