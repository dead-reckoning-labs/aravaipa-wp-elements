<?php
/**
 * Plugin Name: Aravaipa Rides
 * Description: Modern layout for aravaiparides.com: homepage hero slider, uniform event tiles, Events, Results, Photos and event pages. Pages opt in with the _rides_v2_layout post meta (and _rides_v2_look = blend for option B); nothing changes on a page without it.
 * Version: 0.1.12
 * Author: Aravaipa Running
 * Requires PHP: 8.0
 * Text Domain: aravaipa-rides
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'RIDES_HARNESS' ) ) {
	exit;
}

define( 'RIDES_VERSION', '0.1.12' );
define( 'RIDES_DIR', __DIR__ );

require_once RIDES_DIR . '/includes/store.php';
require_once RIDES_DIR . '/includes/validate.php';
require_once RIDES_DIR . '/includes/editor-actions.php';
require_once RIDES_DIR . '/includes/data.php';
require_once RIDES_DIR . '/includes/community.php';
require_once RIDES_DIR . '/includes/render.php';
require_once RIDES_DIR . '/includes/schema.php';

if ( function_exists( 'add_filter' ) ) {
	require_once RIDES_DIR . '/includes/wp.php';
	add_action( 'admin_init', 'rides_editor_maybe_upgrade' );
	if ( function_exists( 'is_admin' ) && is_admin() ) {
		require_once RIDES_DIR . '/includes/admin.php';
	}
	if ( function_exists( 'register_activation_hook' ) ) {
		register_activation_hook( __FILE__, 'rides_editor_grant_caps' );
	}
}
