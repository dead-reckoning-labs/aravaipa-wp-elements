<?php
/**
 * Rides editor screens in wp-admin: the Rides menu, the event list, add event and reorder.
 * The per-event form is in includes/admin-form.php. Writes go through rides_editor_handle()
 * (includes/editor-actions.php), which checks edit_rides and a nonce.
 *
 * Dates are never moved automatically: a past event stays past until staff change it.
 */

if ( ! defined( 'RIDES_DIR' ) ) {
	exit;
}

if ( is_readable( RIDES_DIR . '/includes/admin-form.php' ) ) {
	require_once RIDES_DIR . '/includes/admin-form.php';
}

add_action( 'admin_menu', 'rides_admin_menu' );
add_action( 'admin_post_rides_action', 'rides_admin_post' );
add_action( 'admin_enqueue_scripts', 'rides_admin_assets' );

/** Register the Rides menu. */
function rides_admin_menu() {
	add_menu_page( 'Rides', 'Rides', RIDES_CAP, 'rides', 'rides_admin_page', 'dashicons-location-alt', 21 );
	add_submenu_page( 'rides', 'All rides', 'All rides', RIDES_CAP, 'rides', 'rides_admin_page' );
	add_submenu_page( 'rides', 'Add ride', 'Add ride', RIDES_CAP, 'rides-add', 'rides_admin_add_page' );
}

/**
 * Admin URL for a Rides screen.
 *
 * @param array $args Query args.
 * @return string
 */
function rides_admin_url( $args = array() ) {
	return admin_url( 'admin.php?' . http_build_query( array_merge( array( 'page' => 'rides' ), $args ) ) );
}

/** Load admin JS/CSS (and the Media Library) on the Rides screens only. */
function rides_admin_assets( $hook = '' ) {
	if ( false === strpos( (string) $hook, 'rides' ) ) {
		return;
	}
	if ( function_exists( 'wp_enqueue_media' ) ) {
		wp_enqueue_media();
	}
	wp_enqueue_style( 'rides-admin', plugins_url( 'assets/admin.css', RIDES_DIR . '/aravaipa-rides.php' ), array(), RIDES_VERSION );
	wp_enqueue_script( 'rides-media-url', plugins_url( 'assets/media-url.js', RIDES_DIR . '/aravaipa-rides.php' ), array(), RIDES_VERSION, true );
	wp_enqueue_script( 'rides-admin', plugins_url( 'assets/admin.js', RIDES_DIR . '/aravaipa-rides.php' ), array( 'jquery', 'rides-media-url' ), RIDES_VERSION, true );
}

/**
 * Every event in listing order, with editor status, for the list screen.
 *
 * @return array[] { slug, name, date_label, date, status, unlisted, draft, edited }
 */
function rides_admin_rows() {
	$raw  = rides_data( 'rides' );
	$rows = isset( $raw['events'] ) ? $raw['events'] : $raw;
	$seen = array();
	$out  = array();
	foreach ( $rows as $r ) {
		if ( ! is_array( $r ) || empty( $r['slug'] ) ) {
			continue;
		}
		$seen[ $r['slug'] ] = true;
		$out[]              = rides_admin_row_info( $r['slug'], $r );
	}
	foreach ( rides_store_draft_slugs() as $slug ) { // New events that only have a draft so far.
		if ( ! isset( $seen[ $slug ] ) ) {
			$d = rides_store_draft( $slug );
			if ( $d ) {
				$out[] = rides_admin_row_info( $slug, $d['row'] );
			}
		}
	}
	return $out;
}

/**
 * List info for one event.
 *
 * @param string $slug Slug.
 * @param array  $row  Row.
 * @return array
 */
function rides_admin_row_info( $slug, $row ) {
	$pub = rides_store_published( $slug );
	return array(
		'slug'       => $slug,
		'name'       => (string) ( $row['name'] ?? $slug ),
		'date_label' => (string) ( $row['date_label'] ?? '' ),
		'date'       => (string) ( $row['date'] ?? '' ),
		'status'     => (string) ( $row['status'] ?? '' ),
		'unlisted'   => ! empty( $row['unlisted'] ),
		'url'        => (string) ( $row['url'] ?? '' ),
		'draft'      => null !== rides_store_draft( $slug ),
		'live'       => null !== $pub || null !== rides_store_shipped_record( $slug ),
		'edited'     => $pub ? array( 'user' => (string) $pub['user'], 'time' => (int) $pub['modified'] ) : null,
	);
}

/**
 * Format a time for staff (site time zone when WordPress is loaded).
 *
 * @param int $ts Unix time.
 * @return string
 */
function rides_admin_time( $ts ) {
	if ( function_exists( 'wp_date' ) ) {
		return (string) wp_date( 'M j, Y g:i a', $ts );
	}
	return gmdate( 'M j, Y g:i a', $ts );
}

/** Notice from the last action (set by rides_admin_post). */
function rides_admin_notice() {
	$msg = isset( $_GET['rides_msg'] ) ? sanitize_key( wp_unslash( $_GET['rides_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$map = array(
		'saved'     => array( 'success', 'Draft saved. Use Preview to check it, then Publish to make it live.' ),
		'published' => array( 'success', 'Published. The page shows the new version now.' ),
		'restored'  => array( 'success', 'That version is live again. The one it replaced is in the history.' ),
		'reverted'  => array( 'success', 'Back to the original version. Your edits are kept in the history.' ),
		'discarded' => array( 'success', 'Draft thrown away. The live page did not change.' ),
		'added'     => array( 'success', 'New ride added as a draft. Fill it in, then Publish.' ),
		'ordered'   => array( 'success', 'Order saved.' ),
		'error'     => array( 'error', 'Nothing was saved. Fix the fields marked below and try again.' ),
		'denied'    => array( 'error', 'That did not work: the form expired or you do not have permission. Reload and try again.' ),
	);
	if ( isset( $map[ $msg ] ) ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $map[ $msg ][0] ), esc_html( $map[ $msg ][1] ) );
	}
}

/** The Rides page: list, or the edit screen when ?edit=<slug>. */
function rides_admin_page() {
	if ( ! current_user_can( RIDES_CAP ) ) {
		wp_die( 'You do not have permission to edit rides.' );
	}
	$slug = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( $slug && function_exists( 'rides_admin_render_edit' ) ) {
		echo rides_admin_render_edit( $slug ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		return;
	}
	echo rides_admin_render_list(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
}

/**
 * Hidden fields every Rides form carries.
 *
 * @param string $action Editor action.
 * @param string $nonce  Nonce action.
 * @return string
 */
function rides_admin_hidden( $action, $nonce ) {
	return '<input type="hidden" name="action" value="rides_action">'
		. '<input type="hidden" name="rides_action" value="' . esc_attr( $action ) . '">'
		. '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $nonce ) ) . '">';
}

/**
 * The event list screen.
 *
 * @return string HTML.
 */
function rides_admin_render_list() {
	$post = esc_url( admin_url( 'admin-post.php' ) );
	ob_start();
	rides_admin_notice();
	$notice = ob_get_clean();
	$h      = '<div class="wrap rides-admin"><h1 class="wp-heading-inline">Rides</h1> '
		. '<a href="' . esc_url( rides_admin_url( array( 'page' => 'rides-add' ) ) ) . '" class="page-title-action">Add ride</a>'
		. '<hr class="wp-header-end">' . $notice
		. '<p class="description">Each ride page is built from the fields here. Edit a ride, save a draft, preview it, then publish. Dates are never moved automatically: a past ride stays past until you change it.</p>'
		. '<table class="wp-list-table widefat fixed striped rides-list"><thead><tr>'
		. '<th scope="col" class="column-order">Order</th><th scope="col" class="column-primary">Ride</th><th scope="col">Status</th><th scope="col">Date</th><th scope="col">Last edited</th>'
		. '</tr></thead><tbody>';
	$rows  = rides_admin_rows();
	$count = count( $rows );
	foreach ( $rows as $i => $r ) {
		$edit   = rides_admin_url( array( 'edit' => $r['slug'] ) );
		$status = array( 'past' === $r['status'] ? 'Past' : ( 'upcoming' === $r['status'] ? 'Upcoming' : ucfirst( $r['status'] ) ) );
		if ( $r['unlisted'] ) {
			$status[] = 'Unlisted';
		}
		if ( ! $r['live'] ) {
			$status[] = 'Not published yet';
		} elseif ( $r['draft'] ) {
			$status[] = 'Unpublished draft';
		}
		$edited = $r['edited']
			? esc_html( $r['edited']['user'] ? $r['edited']['user'] : 'Someone' ) . '<br><span class="description">' . esc_html( rides_admin_time( $r['edited']['time'] ) ) . '</span>'
			: '<span class="description">Original version</span>';
		$move   = '';
		foreach ( array( 'up' => array( 'Move up', '&uarr;', 0 === $i ), 'down' => array( 'Move down', '&darr;', $i === $count - 1 ) ) as $dir => $b ) {
			$move .= '<form method="post" action="' . $post . '" class="rides-move">' . rides_admin_hidden( 'move', 'rides_order' )
				. '<input type="hidden" name="slug" value="' . esc_attr( $r['slug'] ) . '"><input type="hidden" name="dir" value="' . $dir . '">'
				. '<button type="submit" class="button button-small" aria-label="' . esc_attr( $b[0] . ' ' . $r['name'] ) . '"' . ( $b[2] ? ' disabled' : '' ) . '>' . $b[1] . '</button></form>';
		}
		$h .= '<tr data-slug="' . esc_attr( $r['slug'] ) . '"><td class="column-order">' . $move . '</td>'
			. '<td class="column-primary"><strong><a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( $r['name'] ) . '</a></strong>'
			. '<div class="row-actions"><span class="edit"><a href="' . esc_url( $edit ) . '">Edit</a></span>'
			. ( $r['url'] && $r['live'] ? ' | <span class="view"><a href="' . esc_url( $r['url'] ) . '" target="_blank" rel="noopener">View page</a></span>' : '' )
			. '</div></td>'
			. '<td>' . esc_html( implode( ', ', $status ) ) . '</td>'
			. '<td>' . esc_html( $r['date_label'] ? $r['date_label'] : ( $r['date'] ? $r['date'] : 'Not set' ) ) . '</td>'
			. '<td>' . $edited . '</td></tr>';
	}
	$h .= '</tbody></table></div>';
	return $h;
}

/** Add ride screen. */
function rides_admin_add_page() {
	if ( ! current_user_can( RIDES_CAP ) ) {
		wp_die( 'You do not have permission to edit rides.' );
	}
	ob_start();
	rides_admin_notice();
	echo '<div class="wrap rides-admin"><h1>Add ride</h1>' . ob_get_clean() // phpcs:ignore WordPress.Security.EscapeOutput
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . rides_admin_hidden( 'add', 'rides_add' ) // phpcs:ignore WordPress.Security.EscapeOutput
		. '<table class="form-table" role="presentation"><tr><th scope="row"><label for="rides-new-name">Ride name</label></th>'
		. '<td><input type="text" id="rides-new-name" name="name" class="regular-text" required></td></tr></table>'
		. '<p class="description">The ride starts as a draft. Nothing shows on the site until you publish it.</p>'
		. '<p class="submit"><button type="submit" class="button button-primary">Add ride</button></p></form></div>';
}

/**
 * A slug for a new ride that does not collide with any shipped, stored or draft event.
 *
 * @param string $name Ride name.
 * @return string
 */
function rides_admin_unique_slug( $name ) {
	$base = strtolower( trim( (string) preg_replace( '/[^a-z0-9]+/i', '-', $name ), '-' ) );
	$base = substr( '' !== $base ? $base : 'ride', 0, 60 );
	$base = trim( $base, '-' );
	$used = array_merge( rides_store_slugs(), rides_store_draft_slugs() );
	$raw  = rides_data_file( 'rides' );
	foreach ( ( $raw['events'] ?? $raw ) as $r ) {
		$used[] = $r['slug'] ?? '';
	}
	$slug = $base;
	for ( $n = 2; in_array( $slug, $used, true ) || is_readable( RIDES_DIR . '/data/events/' . $slug . '.json' ); $n++ ) {
		$slug = $base . '-' . $n;
	}
	return $slug;
}

/**
 * List-level actions: add a ride, move a ride up or down.
 *
 * @param string $action add|move.
 * @param array  $post   Posted data (unslashed).
 * @return array { ok, errors, slug }
 */
function rides_admin_handle_list( $action, $post ) {
	$res = array( 'ok' => false, 'errors' => array(), 'slug' => '' );
	if ( ! current_user_can( RIDES_CAP ) ) {
		$res['errors']['access'] = 'You do not have permission to edit rides.';
		return $res;
	}
	$nonce = (string) ( $post['_wpnonce'] ?? '' );
	if ( ! wp_verify_nonce( $nonce, 'add' === $action ? 'rides_add' : 'rides_order' ) ) {
		$res['errors']['nonce'] = 'This form expired. Reload the page and try again.';
		return $res;
	}
	if ( 'add' === $action ) {
		$name = trim( (string) ( $post['name'] ?? '' ) );
		if ( '' === $name ) {
			$res['errors']['row.name'] = 'name is required';
			return $res;
		}
		$slug          = rides_admin_unique_slug( $name );
		$row           = array(
			'slug'       => $slug,
			'name'       => $name,
			'date_label' => '',
			'date'       => '',
			'status'     => 'upcoming',
			'url'        => '',
			'register'   => array(),
			'distances'  => array(),
		);
		$event         = array( 'slug' => $slug, 'name' => $name );
		$res['slug']   = $slug;
		$res['errors'] = rides_store_save_draft( $slug, $event, $row, rides_editor_who() );
		$res['ok']     = ! $res['errors'];
		return $res;
	}
	if ( 'move' === $action ) {
		$slug  = (string) ( $post['slug'] ?? '' );
		$order = array_column( rides_admin_rows(), 'slug' );
		$i     = array_search( $slug, $order, true );
		$j     = false === $i ? false : $i + ( 'up' === ( $post['dir'] ?? '' ) ? -1 : 1 );
		if ( false === $i || $j < 0 || $j >= count( $order ) ) {
			$res['errors']['order'] = 'That ride cannot move further.';
			return $res;
		}
		list( $order[ $i ], $order[ $j ] ) = array( $order[ $j ], $order[ $i ] );
		update_option( RIDES_OPT_ORDER, array_values( $order ), false );
		rides_store_changed( $slug );
		$res['ok']   = true;
		$res['slug'] = $slug;
	}
	return $res;
}

/** admin-post.php handler for every Rides form: run the action, then redirect with a notice. */
function rides_admin_post() {
	$post   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification -- checked in the handlers.
	$action = sanitize_key( (string) ( $post['rides_action'] ?? '' ) );
	if ( in_array( $action, array( 'add', 'move' ), true ) ) {
		$res = rides_admin_handle_list( $action, $post );
	} else {
		$res = rides_editor_handle( $action, $post );
	}
	$ok_msg = array(
		'save'         => 'saved',
		'save_publish' => 'published',
		'publish'      => 'published',
		'restore'      => 'restored',
		'revert'       => 'reverted',
		'discard'      => 'discarded',
		'add'          => 'added',
		'move'         => 'ordered',
	);
	if ( $res['ok'] ) {
		$args = array( 'rides_msg' => $ok_msg[ $action ] ?? 'saved' );
		if ( $res['slug'] && 'move' !== $action ) {
			$args['edit'] = $res['slug'];
		}
		if ( 'save' === $action && ! empty( $post['rides_then_preview'] ) ) {
			$args['rides_open_preview'] = 1;
		}
	} else {
		$denied = isset( $res['errors']['access'] ) || isset( $res['errors']['nonce'] );
		$args   = array( 'rides_msg' => $denied ? 'denied' : 'error' );
		if ( ! $denied && $res['slug'] ) {
			$args['edit'] = $res['slug'];
			if ( function_exists( 'rides_form_collect' ) && ( isset( $post['rides'] ) || ! empty( $post['rides_json'] ) ) ) { // Keep what was typed so nothing is lost.
				list( $event, $row ) = rides_editor_collect( $post );
				set_transient( 'rides_form_' . get_current_user_id() . '_' . $res['slug'], array( 'event' => $event, 'row' => $row, 'errors' => $res['errors'] ), 600 );
			}
		}
		if ( 'add' === $action && ! $denied ) {
			$args['page'] = 'rides-add';
		}
	}
	wp_safe_redirect( rides_admin_url( $args ) );
	exit;
}
