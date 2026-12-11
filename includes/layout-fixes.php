<?php
/**
 * Site-wide layout fixes for Cornerstone pages.
 *
 * Race pages use a layout column whose only content is a background photo,
 * beside the intro text. On desktop the row stretches it to the text's height;
 * once the row stacks (tablet, phone) the column has nothing inside to give it
 * height and collapses to a 50px strip of photo. Give those photo-only columns
 * a real height so the image reads as a photo again.
 *
 * @package Aravaipa_Elements
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Collapsed panels stay readable.
 *
 * The X theme hides a closed accordion panel and an inactive tab panel with
 * display:none (plus aria-hidden="true"), which drops them from the
 * accessibility tree. On a race page that is most of the useful content:
 * cutoffs, aid stations, drop bags, the schedule, the waitlist FAQ, and two
 * of the three distances' course details. Screen readers and AI agents that
 * read only the accessibility tree saw none of it.
 *
 * Swapped for the standard visually hidden clip, so a closed panel still
 * takes no space and shows nothing, but stays in the tree.
 * assets/aravaipa-a11y.js removes the aria-hidden and keeps links in a
 * closed panel out of the tab order. Scoped to the theme's own collapse
 * markers, so the open and animating states are untouched: the theme
 * measures a panel's height only after it has removed .x-collapsed.
 */
const ARV_LAYOUT_FIXES_CSS = '.x-col:has(> .x-bg):not(:has(> :not(.x-bg))){min-height:clamp(220px,45vw,420px)}'
	. '.x-acc-item>[data-x-toggle-collapse].x-collapsed,.x-tabs-panels>.x-tabs-panel:not(.x-active)'
	. '{display:block!important;position:absolute!important;width:1px!important;height:1px!important;'
	. 'margin:-1px!important;padding:0!important;border:0!important;overflow:hidden!important;'
	. 'clip:rect(0,0,0,0)!important;clip-path:inset(50%)!important}';

/*
 * Nothing shows above the sticky header.
 *
 * Safari 26 on macOS and iOS draws its toolbar translucent and lets the page
 * run underneath it, while the X theme's fixed navbar (.x-navbar-fixed-top,
 * added once the page scrolls) starts below the toolbar. Scrolled content,
 * like a price table row, then showed through in a strip above the header.
 * A white backdrop hangs 200px up from the fixed navbar's top edge to cover
 * that strip. It sits entirely above the navbar (bottom:100%), so the header
 * keeps its height, look and hit areas (pointer-events:none), and at scroll
 * 0 the navbar is not fixed, so nothing changes there. Below 980px the
 * theme keeps the class but puts the navbar back in the page flow
 * (position:relative), so the fill is scoped to the theme's own breakpoint
 * and never covers anything above a static navbar. A full-width fill, not
 * an accent stripe.
 */
const ARV_LAYOUT_FIXES_HEADER_FILL_CSS = '@media (min-width:980px){.x-navbar.x-navbar-fixed-top::before{content:"";'
	. 'display:block;position:absolute;left:0;right:0;bottom:100%;height:200px;background:#fff;pointer-events:none}}';

add_action(
	'wp_head',
	function () {
		echo '<style id="arv-layout-fixes">' . ARV_LAYOUT_FIXES_CSS . ARV_LAYOUT_FIXES_HEADER_FILL_CSS . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	},
	99
);

/*
 * Safari tints its toolbar to match the header.
 *
 * With a theme-color of white, Safari 26 paints the toolbar white instead of
 * blurring the page through it, the other half of the fix above. Nothing
 * else on the site prints one today; the arv_theme_color_meta filter lets a
 * plugin or the theme that adds its own stand this down, and the static flag
 * keeps a repeated wp_head from printing it twice.
 */
add_action(
	'wp_head',
	function () {
		static $printed = false;
		if ( $printed || ! apply_filters( 'arv_theme_color_meta', true ) ) {
			return;
		}
		$printed = true;
		echo '<meta name="theme-color" content="#ffffff">' . "\n";
	},
	1
);

/*
 * No more images named "Image".
 *
 * A Cornerstone image with no alt text of its own falls back to the media
 * library's alt, and when that is empty too, to the literal word "Image".
 * Screen readers and AI agents then read "Image" nineteen times down a race
 * page, which is worse than nothing: it says there is something there and
 * gives no way to know what. An empty alt marks the picture as decorative
 * instead. The fix for a picture that does carry information (a qualifier
 * badge, a register graphic) is real alt text in the media library, which
 * Cornerstone already prefers over this fallback.
 */
add_filter(
	'cs_apply_image_atts',
	function ( $atts ) {
		if ( is_array( $atts ) && ( ! isset( $atts['alt'] ) || 'Image' === $atts['alt'] ) ) {
			$atts['alt'] = '';
		}
		return $atts;
	}
);
