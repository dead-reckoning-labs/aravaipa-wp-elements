<?php
/**
 * [app_badges app="obsession"] and [app_badges app="racegoat"]: the official
 * "Download on the App Store" and "Get it on Google Play" badges, linked to
 * the store listings, placed next to where a page talks about one of our apps.
 *
 * Artwork is byte for byte what Apple and Google serve (assets/app-badges/
 * SOURCES.md has the sources, sha256 and the rules this follows). Apple's
 * badge is shown 40px tall with a quarter of its height as clear space;
 * Google's PNG carries its own clear space as transparent padding, so it is
 * shown 60px tall, which puts its visible artwork at the same 40px.
 *
 * Plain inline row on purpose: no card, border, background, shadow or
 * accent bar. Nothing here recolors or filters the artwork.
 *
 * Store URLs live in one array, filterable with arv_app_badges_stores. A
 * platform without a URL is left out, so the RaceGoat App Store badge turns
 * on by adding its URL once the listing is public (it was not on 2026-12-08).
 *
 * @package aravaipa-elements
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store listing URLs per app. Checked 200 on 2026-12-08.
 *
 * @return array<string, array{name: string, ios: string, android: string}>
 */
function arv_app_badges_stores() {
	$stores = array(
		'obsession' => array(
			'name'    => 'Obsession',
			'ios'     => 'https://apps.apple.com/us/app/obsession-running/id6807565141',
			'android' => 'https://play.google.com/store/apps/details?id=run.obsession.app',
		),
		'racegoat'  => array(
			'name'    => 'RaceGoat',
			// No public App Store listing yet: iTunes lookup for
			// com.racegoat.app returned 0 results on 2026-12-08.
			'ios'     => '',
			'android' => 'https://play.google.com/store/apps/details?id=com.racegoat.app',
		),
	);
	return apply_filters( 'arv_app_badges_stores', $stores );
}

/**
 * Render the badge row for one app.
 *
 * @param array|string $atts Shortcode attributes: app, align (left|center),
 *                           label (optional plain text line above the badges,
 *                           for pages that do not name the app nearby).
 * @return string
 */
function arv_app_badges_render( $atts ) {
	$atts   = shortcode_atts(
		array(
			'app'   => '',
			'align' => 'left',
			'label' => '',
		),
		is_array( $atts ) ? $atts : array(),
		'app_badges'
	);
	$app    = strtolower( trim( (string) $atts['app'] ) );
	$stores = arv_app_badges_stores();
	if ( '' === $app || ! isset( $stores[ $app ] ) || ! is_array( $stores[ $app ] ) ) {
		return '';
	}
	$store = $stores[ $app ];
	$name  = isset( $store['name'] ) ? (string) $store['name'] : $app;
	$base  = ARV_ELEMENTS_URL . 'assets/app-badges/';
	$ver   = '?ver=' . ARV_ELEMENTS_VERSION;
	$items = array();

	if ( ! empty( $store['ios'] ) ) {
		// 40px tall plus 10px clear space (a quarter of the height).
		$items[] = '<a class="arv-app-badges__link arv-app-badges__link--ios" href="' . esc_url( $store['ios'] ) . '" target="_blank" rel="noopener" style="display:inline-block;line-height:0;margin:10px;">'
			. '<img src="' . esc_url( $base . 'app-store-badge-black-en-us.svg' . $ver ) . '" alt="' . esc_attr( 'Download on the App Store' ) . '" width="120" height="40" loading="lazy" decoding="async" style="display:block;width:120px;height:40px;max-width:none;" />'
			. '</a>';
	}
	if ( ! empty( $store['android'] ) ) {
		// The PNG's transparent padding is its clear space; 60px tall puts
		// the visible badge at 40px, matching the Apple badge.
		$items[] = '<a class="arv-app-badges__link arv-app-badges__link--android" href="' . esc_url( $store['android'] ) . '" target="_blank" rel="noopener" style="display:inline-block;line-height:0;">'
			. '<img src="' . esc_url( $base . 'google-play-badge-en.png' . $ver ) . '" alt="' . esc_attr( 'Get it on Google Play' ) . '" width="155" height="60" loading="lazy" decoding="async" style="display:block;width:155px;height:60px;max-width:none;" />'
			. '</a>';
	}
	if ( ! $items ) {
		return '';
	}

	$center  = 'center' === strtolower( (string) $atts['align'] );
	$justify = $center ? 'center' : 'flex-start';
	$row     = '<div class="arv-app-badges arv-app-badges--' . esc_attr( $app ) . '" role="group" aria-label="' . esc_attr( 'Get the ' . $name . ' app' ) . '" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:' . $justify . ';margin:0 -10px;">'
		. implode( '', $items )
		. '</div>';
	$label   = trim( wp_strip_all_tags( (string) $atts['label'] ) );
	if ( '' === $label ) {
		return $row;
	}
	return '<div class="arv-app-badges-wrap">'
		. '<p class="arv-app-badges__label" style="margin:0;font-weight:600;text-align:' . ( $center ? 'center' : 'left' ) . ';">' . esc_html( $label ) . '</p>'
		. $row
		. '</div>';
}

add_shortcode( 'app_badges', 'arv_app_badges_render' );
