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

require dirname( __DIR__ ) . '/aravaipa-rides.php';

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

exit( $GLOBALS['rides_fails'] ? 1 : 0 );
