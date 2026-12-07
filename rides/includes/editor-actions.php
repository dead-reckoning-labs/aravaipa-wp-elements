<?php
/**
 * Rides editor: capability, admin actions (save draft, publish, restore, revert, discard) and
 * cache purge. The screens live in includes/admin.php; this file is the part that writes.
 *
 * Every action checks current_user_can( 'edit_rides' ) and a nonce before anything is stored.
 */

if ( ! defined( 'RIDES_DIR' ) ) {
	exit;
}

const RIDES_CAP = 'edit_rides';

/** Roles that get edit_rides. */
function rides_editor_roles() {
	return array( 'administrator', 'editor' );
}

/**
 * Give edit_rides to administrator and editor. Safe to run more than once.
 */
function rides_editor_grant_caps() {
	if ( ! function_exists( 'get_role' ) ) {
		return;
	}
	foreach ( rides_editor_roles() as $name ) {
		$role = get_role( $name );
		if ( $role && ! $role->has_cap( RIDES_CAP ) ) {
			$role->add_cap( RIDES_CAP );
		}
	}
	update_option( 'rides_caps_version', RIDES_VERSION, false );
}

/**
 * Upgrade path: installing a zip over the plugin does not re-run activation, so grant the
 * capability once per plugin version.
 */
function rides_editor_maybe_upgrade() {
	if ( get_option( 'rides_caps_version', '' ) !== RIDES_VERSION ) {
		rides_editor_grant_caps();
	}
}

/**
 * The person doing the action, for last edited and revisions.
 *
 * @return array { id, name }
 */
function rides_editor_who() {
	$u = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
	return array(
		'id'   => $u ? (int) $u->ID : 0,
		'name' => $u ? (string) $u->display_name : '',
	);
}

/** Nonce action for one event. */
function rides_editor_nonce_action( $slug ) {
	return 'rides_edit_' . $slug;
}

/**
 * Read event data and row from a posted form. includes/admin-form.php turns friendly fields into
 * data when present; the JSON fields are the structured fallback.
 *
 * @param array $post Posted data (unslashed).
 * @return array array( event|null, row|null )
 */
function rides_editor_collect( $post ) {
	if ( function_exists( 'rides_form_collect' ) && ( ( isset( $post['rides'] ) && is_array( $post['rides'] ) ) || ! empty( $post['rides_json'] ) ) ) {
		return rides_form_collect( $post );
	}
	$event = isset( $post['rides_event_json'] ) ? json_decode( (string) $post['rides_event_json'], true ) : null;
	$row   = isset( $post['rides_row_json'] ) ? json_decode( (string) $post['rides_row_json'], true ) : null;
	return array( is_array( $event ) ? $event : null, is_array( $row ) ? $row : null );
}

/**
 * Run one editor action. Returns a result array instead of redirecting so it can be tested.
 *
 * @param string $action save|publish|save_publish|restore|revert|discard.
 * @param array  $post   Posted data (unslashed): slug, _wpnonce, fields.
 * @return array { ok: bool, errors: array, slug: string }
 */
function rides_editor_handle( $action, $post ) {
	$slug = isset( $post['slug'] ) ? (string) $post['slug'] : '';
	$res  = array( 'ok' => false, 'errors' => array(), 'slug' => $slug );
	if ( ! function_exists( 'current_user_can' ) || ! current_user_can( RIDES_CAP ) ) {
		$res['errors']['access'] = 'You do not have permission to edit rides.';
		return $res;
	}
	if ( ! rides_valid_slug( $slug ) ) {
		$res['errors']['slug'] = 'Unknown event.';
		return $res;
	}
	$nonce = isset( $post['_wpnonce'] ) ? (string) $post['_wpnonce'] : '';
	if ( ! wp_verify_nonce( $nonce, rides_editor_nonce_action( $slug ) ) ) {
		$res['errors']['nonce'] = 'This form expired. Reload the page and try again.';
		return $res;
	}
	$who = rides_editor_who();
	switch ( $action ) {
		case 'save':
		case 'save_publish':
			list( $event, $row ) = rides_editor_collect( $post );
			if ( null === $event || null === $row ) {
				$res['errors']['form'] = 'The form data could not be read.';
				return $res;
			}
			$res['errors'] = rides_store_save_draft( $slug, $event, $row, $who );
			if ( ! $res['errors'] && 'save_publish' === $action ) {
				$res['errors'] = rides_store_publish( $slug, $who );
			}
			break;
		case 'publish':
			$res['errors'] = rides_store_publish( $slug, $who );
			break;
		case 'restore':
			$res['errors'] = rides_store_restore( $slug, (int) ( $post['rev'] ?? -1 ), $who );
			break;
		case 'revert':
			$res['errors'] = rides_store_revert_shipped( $slug, $who );
			break;
		case 'discard':
			rides_store_discard_draft( $slug );
			break;
		default:
			$res['errors']['action'] = 'Unknown action.';
	}
	$res['ok'] = ! $res['errors'];
	return $res;
}

/**
 * Hosts whose pages Varnish caches.
 *
 * @return string[]
 */
function rides_cache_hosts() {
	return array( 'aravaiparides.com', 'www.aravaiparides.com' );
}

/**
 * Purge page caches after live data changed: object cache, Varnish (regex PURGE on the local
 * Varnish, same as rides-apply.sh) and Breeze if installed. Failures are logged, never fatal.
 *
 * @param string $slug Slug that changed (the whole site is purged: tiles and lists show every event).
 * @return array Log lines.
 */
function rides_cache_purge( $slug = '' ) {
	$log = array();
	if ( function_exists( 'wp_cache_flush' ) ) {
		wp_cache_flush();
		$log[] = 'object cache flushed';
	}
	if ( function_exists( 'wp_remote_request' ) ) {
		foreach ( rides_cache_hosts() as $host ) {
			try {
				$r = wp_remote_request(
					'http://127.0.0.1/.*',
					array(
						'method'  => 'PURGE',
						'timeout' => 3,
						'headers' => array(
							'Host'           => $host,
							'X-Purge-Method' => 'regex',
						),
					)
				);
				if ( function_exists( 'is_wp_error' ) && is_wp_error( $r ) ) {
					$log[] = "varnish purge $host failed";
				} else {
					$code  = function_exists( 'wp_remote_retrieve_response_code' ) ? wp_remote_retrieve_response_code( $r ) : 0;
					$log[] = "varnish purge $host: HTTP $code";
				}
			} catch ( \Throwable $e ) {
				$log[] = "varnish purge $host failed";
			}
		}
	}
	if ( function_exists( 'has_action' ) && has_action( 'breeze_clear_all_cache' ) ) {
		do_action( 'breeze_clear_all_cache' );
		$log[] = 'breeze purged';
	}
	foreach ( $log as $line ) {
		if ( false !== strpos( $line, 'failed' ) ) {
			error_log( 'aravaipa-rides: ' . $line . ( $slug ? " ($slug)" : '' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
	}
	return $log;
}
