<?php
/**
 * GET /sitemap.xml, owned by the plugin (0.107.4, job t2cf72).
 *
 * Until now /sitemap.xml came from a WPCode snippet that listed every published post and
 * page. That sent Google 80 /live-results/<race>-<year>/ pages that 302 to the live board,
 * noindexed share-only pages, and lastmod values that were not what changed. This answers
 * the same URL first (init priority -1, the snippet runs at 0) and lists only pages a
 * crawler should index:
 *
 * - published posts and pages, no password
 * - not a per-race live page that forwards to the board (arv_live_forward_to_board)
 * - not excluded by any wp_sitemaps_posts_query_args filter (the noindex mu-plugins add
 *   their ids there) or the vaip_noindex_page_ids option
 * - not a dead-season page: a top-level page slugged <base>-<year> for a past year whose <base>
 *   page is also published (the current edition lives there). Current and future years are
 *   never dropped (race year rollover rule), nor results-<year> and photos-<year> archives.
 *
 * lastmod is the post's real post_modified_gmt. No priority or changefreq.
 * Turn it off with add_filter( 'arv_sitemap_enabled', '__return_false' ); extend the
 * exclusions with the arv_sitemap_exclude filter.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slugs whose <slug>-<year> children are archives, never dead-season pages.
 *
 * @return string[]
 */
function arv_sitemap_archive_bases() {
	return array( 'results', 'photos', 'live-results' );
}

/**
 * Ids excluded by the core sitemap filters and the noindex option.
 *
 * @param string $type post or page.
 * @return int[]
 */
function arv_sitemap_filtered_out( $type ) {
	$args = apply_filters( 'wp_sitemaps_posts_query_args', array( 'post_type' => $type, 'post__not_in' => array() ), $type );
	$ids  = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
	$ids  = array_merge( $ids, (array) get_option( 'vaip_noindex_page_ids', array() ) );
	return array_values( array_unique( array_map( 'intval', $ids ) ) );
}

/**
 * Why a post is left out, or '' when it stays.
 *
 * @param WP_Post|object $p       Post.
 * @param int[]          $out     Filtered-out ids.
 * @param array          $by_slug Published page ids keyed by slug (top level).
 * @param int            $year    Current year.
 * @return string
 */
function arv_sitemap_reason( $p, $out, $by_slug, $year ) {
	if ( 'publish' !== $p->post_status ) {
		return 'not published';
	}
	if ( '' !== (string) $p->post_password ) {
		return 'password';
	}
	if ( in_array( (int) $p->ID, $out, true ) ) {
		return 'noindex';
	}
	if ( 'page' === $p->post_type ) {
		$live = trim( (string) get_post_meta( $p->ID, '_arv_live_slug', true ) );
		if ( '' !== $live && (bool) apply_filters( 'arv_prefer_live_board', true, array( 'post_id' => (int) $p->ID ) ) ) {
			return 'redirects to the live board';
		}
		if ( 0 === (int) $p->post_parent && preg_match( '/^(.+)-(20\d\d)$/', (string) $p->post_name, $m ) && (int) $m[2] < $year
			&& ! in_array( $m[1], arv_sitemap_archive_bases(), true ) && isset( $by_slug[ $m[1] ] ) ) {
			return 'dead season';
		}
	}
	return '';
}

/**
 * Sitemap rows: url and lastmod (W3C), for every post and page that stays.
 *
 * @param int|null $year Current year (tests pass one).
 * @return array
 */
function arv_sitemap_entries( $year = null ) {
	$year  = $year ? (int) $year : (int) gmdate( 'Y' );
	$posts = get_posts(
		array(
			'post_type'        => array( 'page', 'post' ),
			'post_status'      => 'publish',
			'numberposts'      => -1,
			'orderby'          => 'modified',
			'order'            => 'DESC',
			'suppress_filters' => false,
		)
	);
	$by_slug = array();
	foreach ( $posts as $p ) {
		if ( 'page' === $p->post_type && 0 === (int) $p->post_parent ) {
			$by_slug[ $p->post_name ] = (int) $p->ID;
		}
	}
	$out  = array( 'page' => arv_sitemap_filtered_out( 'page' ), 'post' => arv_sitemap_filtered_out( 'post' ) );
	$rows = array();
	foreach ( $posts as $p ) {
		$why = arv_sitemap_reason( $p, $out[ $p->post_type ] ?? array(), $by_slug, $year );
		$why = (string) apply_filters( 'arv_sitemap_exclude', $why, $p );
		if ( '' !== $why ) {
			continue;
		}
		$gmt    = (string) $p->post_modified_gmt;
		$rows[] = array(
			'url'     => get_permalink( $p ),
			'lastmod' => ( '' !== $gmt && '0000-00-00 00:00:00' !== $gmt ) ? gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $gmt . ' UTC' ) ) : '',
		);
	}
	return $rows;
}

/**
 * The XML, as a string (testable; the route below exits).
 *
 * @param array $rows From arv_sitemap_entries().
 * @return string
 */
function arv_sitemap_xml( $rows ) {
	$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
	foreach ( $rows as $r ) {
		$xml .= "\t<url>\n\t\t<loc>" . esc_url( $r['url'] ) . "</loc>\n";
		if ( '' !== $r['lastmod'] ) {
			$xml .= "\t\t<lastmod>" . esc_html( $r['lastmod'] ) . "</lastmod>\n";
		}
		$xml .= "\t</url>\n";
	}
	return $xml . '</urlset>';
}

/**
 * Is this request /sitemap.xml?
 *
 * @return bool
 */
function arv_sitemap_is_request() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	$path = (string) parse_url( $uri, PHP_URL_PATH );
	return '/sitemap.xml' === $path;
}

function arv_sitemap_serve() {
	if ( ! arv_sitemap_is_request() || ! (bool) apply_filters( 'arv_sitemap_enabled', true ) ) {
		return;
	}
	if ( ! headers_sent() ) {
		header( 'Content-Type: application/xml; charset=UTF-8' );
	}
	echo arv_sitemap_xml( arv_sitemap_entries() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped per field.
	exit;
}
add_action( 'init', 'arv_sitemap_serve', -1 );
