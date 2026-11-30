<?php
/**
 * Tools > Results corrections.
 *
 * Lets anyone who can edit pages fix a race winner's name or time without
 * code. The timing board's value is shown next to the correction, every
 * correction carries a note saying why, and the race's results pages are
 * purged from the page cache on save so the fix shows on the next load.
 *
 * Storage and the read-time merge live in includes/stats-overrides.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ARV_STATS_OVERRIDES_PAGE', 'arv-results-corrections' );
define( 'ARV_STATS_OVERRIDES_CAP', 'edit_pages' );
define( 'ARV_STATS_OVERRIDES_NONCE', 'arv_results_correction' );

function arv_stats_overrides_admin_menu() {
	add_management_page(
		__( 'Results corrections', 'aravaipa-elements' ),
		__( 'Results corrections', 'aravaipa-elements' ),
		ARV_STATS_OVERRIDES_CAP,
		ARV_STATS_OVERRIDES_PAGE,
		'arv_stats_overrides_admin_screen'
	);
}
add_action( 'admin_menu', 'arv_stats_overrides_admin_menu' );

/**
 * Every edition that has winners to correct, keyed by stats key.
 *
 * Resolved the same way the results pages resolve a row (board first, the
 * archive store as fallback), so the key a correction is saved under is the
 * key the page reads. Board events no results row links to are listed too,
 * named from their slug.
 *
 * @return array<string, array> key => {key, name, year, names[], source, entry}
 */
function arv_stats_overrides_editions() {
	$out   = array();
	$board = arv_stats_store_get();
	$arch  = arv_archive_stats_store_get();
	$rows  = function_exists( 'arv_results_store_get' ) ? arv_results_store_get() : array();

	foreach ( $rows as $row ) {
		$name  = isset( $row['name'] ) ? (string) $row['name'] : '';
		$iso   = isset( $row['iso'] ) ? (string) $row['iso'] : '';
		$live  = isset( $row['live'] ) ? (string) $row['live'] : '';
		$key   = '';
		$entry = null;
		$src   = '';

		if ( '' !== $live ) {
			$slug = arv_live_store_slug( $live );
			if ( '' !== $slug && isset( $board[ $slug ] ) && ( ! empty( $board[ $slug ]['finishers'] ) || ! empty( $board[ $slug ]['winners'] ) ) ) {
				$key   = $slug;
				$entry = $board[ $slug ];
				$src   = 'board';
			}
		}

		if ( '' === $key ) {
			$akey = arv_archive_stats_key( $name, $iso );
			if ( '' !== $akey && isset( $arch[ $akey ] ) ) {
				$key   = $akey;
				$entry = $arch[ $akey ];
				$src   = 'archive';
			}
		}

		if ( '' === $key || empty( $entry['winners'] ) ) {
			continue;
		}

		if ( isset( $out[ $key ] ) ) {
			if ( ! in_array( $name, $out[ $key ]['names'], true ) ) {
				$out[ $key ]['names'][] = $name;
			}
			continue;
		}

		$out[ $key ] = array(
			'key'    => $key,
			'name'   => $name,
			'year'   => substr( $iso, 0, 4 ),
			'names'  => array( $name ),
			'source' => $src,
			'entry'  => $entry,
		);
	}

	foreach ( $board as $slug => $entry ) {
		if ( isset( $out[ $slug ] ) || empty( $entry['winners'] ) ) {
			continue;
		}

		$year  = preg_match( '/-(\d{4})$/', (string) $slug, $m ) ? $m[1] : '';
		$label = ucwords( str_replace( '_', ' ', preg_replace( '/-\d{4}$/', '', (string) $slug ) ) );

		$out[ $slug ] = array(
			'key'    => (string) $slug,
			'name'   => $label,
			'year'   => $year,
			'names'  => array(),
			'source' => 'board',
			'entry'  => $entry,
		);
	}

	uasort(
		$out,
		function ( $a, $b ) {
			$c = strcmp( $b['year'], $a['year'] );
			return 0 !== $c ? $c : strcasecmp( $a['name'], $b['name'] );
		}
	);

	return $out;
}

/**
 * Editions whose race name, year or key contain the search text.
 *
 * @param array  $editions
 * @param string $search
 * @return array
 */
function arv_stats_overrides_search( $editions, $search ) {
	$search = strtolower( trim( (string) $search ) );

	if ( '' === $search ) {
		return $editions;
	}

	$terms = preg_split( '/\s+/', $search );

	return array_filter(
		$editions,
		function ( $e ) use ( $terms ) {
			$hay = strtolower( $e['name'] . ' ' . implode( ' ', $e['names'] ) . ' ' . $e['year'] . ' ' . $e['key'] );
			foreach ( $terms as $t ) {
				if ( false === strpos( $hay, $t ) ) {
					return false;
				}
			}
			return true;
		}
	);
}

/**
 * The pages that show an edition's winners: the race's own results page
 * (under every name it has run as), the results archive and the year page.
 *
 * @param array|null $edition
 * @param string     $key
 * @return array<int, string>
 */
function arv_stats_overrides_purge_urls( $edition, $key ) {
	$urls = array();
	$home = function_exists( 'home_url' ) ? rtrim( (string) home_url( '/' ), '/' ) : '';

	if ( is_array( $edition ) ) {
		foreach ( $edition['names'] as $name ) {
			if ( function_exists( 'arv_results_race_url' ) ) {
				$urls[] = arv_results_race_url( $name );
			} elseif ( function_exists( 'arv_results_race_slug' ) ) {
				$urls[] = $home . '/race-results/' . arv_results_race_slug( $name ) . '/';
			}
		}
		$year = $edition['year'];
	} else {
		$year = preg_match( '/(\d{4})$/', (string) $key, $m ) ? $m[1] : '';
	}

	// The race's branded live results page reads arv_stats_store_find() for
	// its winners, so it shows the correction too. Board slugs map to it
	// through the live page meta (see includes/live-autopages.php); archive
	// keys have no board slug and no live page.
	$is_board = is_array( $edition ) ? ( 'board' === $edition['source'] ) : ( false === strpos( (string) $key, '|' ) );
	if ( $is_board && function_exists( 'arv_live_page_for_slug' ) ) {
		$live_page = (string) arv_live_page_for_slug( (string) $key );
		if ( '' !== $live_page ) {
			$urls[] = $live_page;
		}
	}

	$urls[] = $home . '/results/';

	if ( preg_match( '/^\d{4}$/', (string) $year ) ) {
		$urls[] = $home . '/results-' . $year . '/';
	}

	return array_values( array_unique( $urls ) );
}

/**
 * Purge WP Rocket's copy of an edition's pages.
 *
 * /race-results/<race>/ is a rewrite onto the results page (one post for
 * every race), so purging the post alone misses it: the race URLs go to
 * rocket_clean_files by URL, and the results post is purged too. A site
 * without WP Rocket skips this quietly; the render cache fingerprint covers
 * the corrections option either way.
 *
 * @param string $key
 * @return array{urls: array, rocket: bool, varnish: array}
 */
function arv_stats_overrides_purge( $key ) {
	$editions = arv_stats_overrides_editions();
	$edition  = isset( $editions[ $key ] ) ? $editions[ $key ] : null;
	$urls     = arv_stats_overrides_purge_urls( $edition, $key );
	$rocket   = false;

	if ( function_exists( 'rocket_clean_files' ) ) {
		rocket_clean_files( $urls );
		$rocket = true;
	}

	if ( function_exists( 'rocket_clean_post' ) && function_exists( 'url_to_postid' ) ) {
		foreach ( $urls as $url ) {
			$id = (int) url_to_postid( $url );
			if ( $id > 0 ) {
				rocket_clean_post( $id );
				$rocket = true;
			}
		}
	}

	// Varnish sits in front of WP Rocket on the host (about a day's TTL), so
	// a purged Rocket copy would still be served from it. Purge each path on
	// the origin with the site's Host header, the same way
	// scripts/aravaipa-cache-reset.sh does; without the Host header Varnish
	// answers 405 and purges nothing. Non-blocking, short timeout, and a
	// site with no Varnish just refuses the connection.
	$varnish = array();

	if ( function_exists( 'wp_remote_request' ) && apply_filters( 'arv_stats_overrides_purge_varnish', true ) ) {
		foreach ( $urls as $url ) {
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );

			if ( '' === $host || '' === $path ) {
				continue;
			}

			wp_remote_request(
				'http://127.0.0.1' . $path,
				array(
					'method'   => 'PURGE',
					'headers'  => array( 'Host' => $host ),
					'timeout'  => 2,
					'blocking' => false,
				)
			);
			$varnish[] = $path;
		}
	}

	return array(
		'urls'    => $urls,
		'rocket'  => $rocket,
		'varnish' => $varnish,
	);
}

/**
 * Plain sentence naming the pages refreshed by arv_stats_overrides_purge().
 *
 * @param array $purged Return value of arv_stats_overrides_purge().
 * @return string
 */
function arv_stats_overrides_purge_notice( $purged ) {
	$paths = array();

	foreach ( (array) ( isset( $purged['urls'] ) ? $purged['urls'] : array() ) as $url ) {
		$path    = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url, PHP_URL_PATH ) : parse_url( $url, PHP_URL_PATH );
		$paths[] = ( is_string( $path ) && '' !== $path ) ? $path : (string) $url;
	}

	if ( empty( $paths ) ) {
		return __( 'No results pages needed refreshing.', 'aravaipa-elements' );
	}

	$list = implode( ', ', $paths );

	if ( empty( $purged['rocket'] ) ) {
		/* translators: %s: comma separated page paths */
		return sprintf( __( 'WP Rocket is not active, so there was no page cache to clear. Pages that show it: %s.', 'aravaipa-elements' ), $list );
	}

	/* translators: %s: comma separated page paths */
	return sprintf( __( 'Refreshed: %s.', 'aravaipa-elements' ), $list );
}

/**
 * Handle a save or remove post. Returns a notice, or null when the request
 * was not a corrections post.
 *
 * @param array $post Raw $_POST.
 * @return array{type: string, message: string}|null
 */
function arv_stats_overrides_admin_handle( $post ) {
	if ( empty( $post['arv_rc_action'] ) ) {
		return null;
	}

	if ( ! current_user_can( ARV_STATS_OVERRIDES_CAP ) ) {
		return array( 'type' => 'error', 'message' => __( 'You do not have permission to change results.', 'aravaipa-elements' ) );
	}

	if ( ! check_admin_referer( ARV_STATS_OVERRIDES_NONCE, '_arv_rc_nonce' ) ) {
		return array( 'type' => 'error', 'message' => __( 'This form expired. Reload the page and try again.', 'aravaipa-elements' ) );
	}

	$post     = wp_unslash( $post );
	$action   = sanitize_key( $post['arv_rc_action'] );
	$key      = isset( $post['arv_rc_key'] ) ? sanitize_text_field( $post['arv_rc_key'] ) : '';
	$distance = isset( $post['arv_rc_distance'] ) ? sanitize_text_field( $post['arv_rc_distance'] ) : '';
	$division = isset( $post['arv_rc_division'] ) ? sanitize_key( $post['arv_rc_division'] ) : '';

	$editions = arv_stats_overrides_editions();

	if ( ! isset( $editions[ $key ] ) ) {
		return array( 'type' => 'error', 'message' => __( 'That race edition was not found.', 'aravaipa-elements' ) );
	}

	$board_row = null;
	foreach ( $editions[ $key ]['entry']['winners'] as $row ) {
		if ( arv_stats_override_distance_norm( $row['distance'] ) === arv_stats_override_distance_norm( $distance ) ) {
			$board_row = $row;
			break;
		}
	}

	if ( null === $board_row ) {
		return array( 'type' => 'error', 'message' => __( 'That distance is not in this race edition.', 'aravaipa-elements' ) );
	}

	if ( 'remove' === $action ) {
		$ok = arv_stats_override_remove( $key, $distance, $division );
		if ( ! $ok ) {
			return array( 'type' => 'error', 'message' => __( 'There was no correction to remove.', 'aravaipa-elements' ) );
		}
		$purged = arv_stats_overrides_purge( $key );
		return array( 'type' => 'success', 'message' => __( 'Correction removed. The timing board value shows again.', 'aravaipa-elements' ) . ' ' . arv_stats_overrides_purge_notice( $purged ) );
	}

	if ( 'save' !== $action ) {
		return null;
	}

	$user  = wp_get_current_user();
	$board = isset( $board_row[ $division ] ) && is_array( $board_row[ $division ] ) ? $board_row[ $division ] : array();

	$result = arv_stats_override_set(
		$key,
		$board_row['distance'],
		$division,
		array(
			'name'       => isset( $post['arv_rc_name'] ) ? sanitize_text_field( $post['arv_rc_name'] ) : '',
			'time'       => isset( $post['arv_rc_time'] ) ? sanitize_text_field( $post['arv_rc_time'] ) : '',
			'note'       => isset( $post['arv_rc_note'] ) ? sanitize_text_field( $post['arv_rc_note'] ) : '',
			'user_id'    => isset( $user->ID ) ? (int) $user->ID : 0,
			'user_login' => isset( $user->user_login ) ? (string) $user->user_login : '',
			'at'         => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'board_name' => isset( $board['name'] ) ? (string) $board['name'] : '',
			'board_time' => isset( $board['time'] ) ? (string) $board['time'] : '',
		)
	);

	if ( true !== $result ) {
		return array( 'type' => 'error', 'message' => $result );
	}

	$purged = arv_stats_overrides_purge( $key );

	return array( 'type' => 'success', 'message' => __( 'Correction saved.', 'aravaipa-elements' ) . ' ' . arv_stats_overrides_purge_notice( $purged ) );
}

/**
 * The screen's URL, with optional query args.
 *
 * @param array $args
 * @return string
 */
function arv_stats_overrides_admin_url( $args = array() ) {
	$url = admin_url( 'tools.php?page=' . ARV_STATS_OVERRIDES_PAGE );

	foreach ( $args as $k => $v ) {
		$url .= '&' . rawurlencode( $k ) . '=' . rawurlencode( (string) $v );
	}

	return $url;
}

/**
 * The screen's HTML.
 *
 * @param array      $get    Raw $_GET.
 * @param array|null $notice From arv_stats_overrides_admin_handle().
 * @return string
 */
function arv_stats_overrides_admin_render( $get, $notice = null ) {
	$get      = wp_unslash( (array) $get );
	$search   = isset( $get['s'] ) ? sanitize_text_field( $get['s'] ) : '';
	$key      = isset( $get['edition'] ) ? sanitize_text_field( $get['edition'] ) : '';
	$editions = arv_stats_overrides_editions();

	$h  = '<div class="wrap arv-rc">';
	$h .= '<h1>' . esc_html__( 'Results corrections', 'aravaipa-elements' ) . '</h1>';
	$h .= '<p>' . esc_html__( 'Fix a race winner\'s name or time when the timing board has it wrong. Corrections sit on top of the timing data, so the nightly refresh never undoes them. Every correction needs a short note saying why and where the right value came from.', 'aravaipa-elements' ) . '</p>';

	if ( is_array( $notice ) ) {
		$h .= '<div class="notice notice-' . ( 'success' === $notice['type'] ? 'success' : 'error' ) . '" style="border-left-width:1px"><p>' . esc_html( $notice['message'] ) . '</p></div>';
	}

	if ( '' !== $key && isset( $editions[ $key ] ) ) {
		return $h . arv_stats_overrides_render_edition( $editions[ $key ], $search ) . '</div>';
	}

	if ( '' !== $key ) {
		$h .= '<div class="notice notice-error" style="border-left-width:1px"><p>' . esc_html__( 'That race edition was not found.', 'aravaipa-elements' ) . '</p></div>';
	}

	$h .= '<form method="get" action="' . esc_url( admin_url( 'tools.php' ) ) . '">';
	$h .= '<input type="hidden" name="page" value="' . esc_attr( ARV_STATS_OVERRIDES_PAGE ) . '">';
	$h .= '<p class="search-box"><label for="arv-rc-search">' . esc_html__( 'Find a race', 'aravaipa-elements' ) . '</label> ';
	$h .= '<input type="search" id="arv-rc-search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Race name or year, for example kilkenny 2025', 'aravaipa-elements' ) . '"> ';
	$h .= '<button type="submit" class="button">' . esc_html__( 'Search', 'aravaipa-elements' ) . '</button></p>';
	$h .= '</form>';

	$found = arv_stats_overrides_search( $editions, $search );
	$all   = arv_stats_overrides_get();

	if ( '' === $search ) {
		// Corrected editions first, then the newest few, so the list opens on
		// something useful rather than every race since 2005.
		$fixed = array_intersect_key( $found, $all );
		$found = $fixed + array_slice( $found, 0, 40, true );
	}

	if ( empty( $found ) ) {
		return $h . '<p>' . esc_html__( 'No race matches that search.', 'aravaipa-elements' ) . '</p></div>';
	}

	$h .= '<table class="widefat striped arv-rc-list"><thead><tr>';
	$h .= '<th>' . esc_html__( 'Race', 'aravaipa-elements' ) . '</th>';
	$h .= '<th>' . esc_html__( 'Year', 'aravaipa-elements' ) . '</th>';
	$h .= '<th>' . esc_html__( 'Corrections', 'aravaipa-elements' ) . '</th>';
	$h .= '<th></th></tr></thead><tbody>';

	foreach ( $found as $e ) {
		$count = 0;
		foreach ( isset( $all[ $e['key'] ] ) ? (array) $all[ $e['key'] ] : array() as $divs ) {
			$count += count( (array) $divs );
		}

		$h .= '<tr>';
		$h .= '<td><strong>' . esc_html( $e['name'] ) . '</strong></td>';
		$h .= '<td>' . esc_html( $e['year'] ) . '</td>';
		$h .= '<td>' . ( $count ? esc_html( (string) $count ) : '' ) . '</td>';
		$h .= '<td><a class="button" href="' . esc_url( arv_stats_overrides_admin_url( array( 'edition' => $e['key'], 's' => $search ) ) ) . '">' . esc_html__( 'Open winners', 'aravaipa-elements' ) . '</a></td>';
		$h .= '</tr>';
	}

	return $h . '</tbody></table></div>';
}

/**
 * One edition's winners: board value and correction side by side, with an
 * edit form on every row.
 *
 * @param array  $e
 * @param string $search
 * @return string
 */
function arv_stats_overrides_render_edition( $e, $search ) {
	$labels = array(
		'men'       => __( 'Men', 'aravaipa-elements' ),
		'women'     => __( 'Women', 'aravaipa-elements' ),
		'nonbinary' => __( 'Nonbinary', 'aravaipa-elements' ),
	);

	$h  = '<p><a href="' . esc_url( arv_stats_overrides_admin_url( '' !== $search ? array( 's' => $search ) : array() ) ) . '">' . esc_html__( 'Back to all races', 'aravaipa-elements' ) . '</a></p>';
	$h .= '<h2>' . esc_html( $e['name'] . ' ' . $e['year'] ) . '</h2>';

	$urls = arv_stats_overrides_purge_urls( $e, $e['key'] );
	if ( ! empty( $e['names'] ) ) {
		$h .= '<p>' . esc_html__( 'Shows on', 'aravaipa-elements' ) . ' <a href="' . esc_url( $urls[0] ) . '" target="_blank" rel="noopener">' . esc_html( $urls[0] ) . '</a></p>';
	}

	$h .= '<table class="widefat striped arv-rc-winners"><thead><tr>';
	$h .= '<th>' . esc_html__( 'Distance', 'aravaipa-elements' ) . '</th>';
	$h .= '<th>' . esc_html__( 'Division', 'aravaipa-elements' ) . '</th>';
	$h .= '<th>' . esc_html__( 'Timing board', 'aravaipa-elements' ) . '</th>';
	$h .= '<th>' . esc_html__( 'Correction', 'aravaipa-elements' ) . '</th>';
	$h .= '<th>' . esc_html__( 'Edit', 'aravaipa-elements' ) . '</th>';
	$h .= '</tr></thead><tbody>';

	foreach ( $e['entry']['winners'] as $row ) {
		$distance = (string) $row['distance'];

		foreach ( arv_stats_divisions() as $division ) {
			$board = isset( $row[ $division ] ) && is_array( $row[ $division ] ) ? $row[ $division ] : null;
			$o     = arv_stats_override_find( $e['key'], $distance, $division );

			// Nonbinary only where it was scored or corrected; men and women
			// always, so a missing winner can be added.
			if ( 'nonbinary' === $division && null === $board && null === $o ) {
				continue;
			}

			$h .= '<tr>';
			$h .= '<td>' . esc_html( $distance ) . '</td>';
			$h .= '<td>' . esc_html( $labels[ $division ] ) . '</td>';
			$h .= '<td class="arv-rc-board">' . ( $board ? esc_html( $board['name'] ) . '<br>' . esc_html( $board['time'] ) : '<em>' . esc_html__( 'No winner on the board', 'aravaipa-elements' ) . '</em>' ) . '</td>';

			$h .= '<td class="arv-rc-override">';
			if ( $o ) {
				$h .= '<strong>' . esc_html( isset( $o['name'] ) ? $o['name'] : ( $board ? $board['name'] : '' ) ) . '</strong><br>';
				$h .= '<strong>' . esc_html( isset( $o['time'] ) ? $o['time'] : ( $board ? $board['time'] : '' ) ) . '</strong><br>';
				$h .= '<small>' . esc_html( $o['note'] ) . '<br>';
				$h .= esc_html( sprintf( /* translators: 1: user, 2: date */ __( 'By %1$s, %2$s', 'aravaipa-elements' ), isset( $o['user_login'] ) ? $o['user_login'] : '', isset( $o['at'] ) ? $o['at'] : '' ) ) . '</small>';
			}
			$h .= '</td>';

			$h .= '<td>';
			$h .= '<form method="post" action="' . esc_url( arv_stats_overrides_admin_url( array( 'edition' => $e['key'], 's' => $search ) ) ) . '">';
			$h .= wp_nonce_field( ARV_STATS_OVERRIDES_NONCE, '_arv_rc_nonce', true, false );
			$h .= '<input type="hidden" name="arv_rc_key" value="' . esc_attr( $e['key'] ) . '">';
			$h .= '<input type="hidden" name="arv_rc_distance" value="' . esc_attr( $distance ) . '">';
			$h .= '<input type="hidden" name="arv_rc_division" value="' . esc_attr( $division ) . '">';
			$h .= '<input type="text" name="arv_rc_name" placeholder="' . esc_attr__( 'Name', 'aravaipa-elements' ) . '" value="' . esc_attr( $o && isset( $o['name'] ) ? $o['name'] : '' ) . '"> ';
			$h .= '<input type="text" name="arv_rc_time" size="9" pattern="\d{1,3}:[0-5]\d:[0-5]\d" title="' . esc_attr__( 'H:MM:SS, for example 4:23:16', 'aravaipa-elements' ) . '" placeholder="H:MM:SS" value="' . esc_attr( $o && isset( $o['time'] ) ? $o['time'] : '' ) . '"> ';
			$h .= '<input type="text" name="arv_rc_note" required maxlength="' . (int) ARV_STATS_OVERRIDES_NOTE_MAX . '" placeholder="' . esc_attr__( 'Why, and the source', 'aravaipa-elements' ) . '" value="' . esc_attr( $o ? $o['note'] : '' ) . '"> ';
			$h .= '<button type="submit" class="button button-primary" name="arv_rc_action" value="save">' . esc_html__( 'Save', 'aravaipa-elements' ) . '</button>';
			if ( $o ) {
				$h .= ' <button type="submit" class="button" name="arv_rc_action" value="remove" formnovalidate>' . esc_html__( 'Remove', 'aravaipa-elements' ) . '</button>';
			}
			$h .= '</form></td>';
			$h .= '</tr>';
		}
	}

	$h .= '</tbody></table>';
	$h .= '<p class="description">' . esc_html__( 'Leave name or time blank to keep the timing board value. Remove brings the board value back.', 'aravaipa-elements' ) . '</p>';

	return $h;
}

function arv_stats_overrides_admin_screen() {
	if ( ! current_user_can( ARV_STATS_OVERRIDES_CAP ) ) {
		wp_die( esc_html__( 'You do not have permission to change results.', 'aravaipa-elements' ) );
	}

	$notice = null;

	if ( 'POST' === ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : '' ) ) {
		$notice = arv_stats_overrides_admin_handle( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- checked inside.
	}

	echo arv_stats_overrides_admin_render( $_GET, $notice ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped while built.
}
