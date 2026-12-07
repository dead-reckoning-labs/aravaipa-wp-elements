<?php
/**
 * Rides editor: the per-event form and the code that turns the posted form back into data.
 *
 * Every value in the event file and its rides.json row is rendered as a field, so nothing is ever
 * dropped. Each node carries a small type marker (__t: s text, i number, f decimal, b yes/no,
 * n empty-or-text, l list, o group) and lists carry __pos (order) and __del (remove), which is how
 * the repeater buttons add, remove and reorder rows. Known keys get friendly labels, sections and
 * Media Library buttons; any other key still shows (under Other fields) and round-trips.
 *
 * On submit, admin.js packs the fields into one JSON field (rides_json) so big events never hit
 * the server's max_input_vars limit; without JavaScript the plain fields post as usual.
 */

if ( ! defined( 'RIDES_DIR' ) ) {
	exit;
}

/** Sections, in screen order: title => list of 'row.key' or 'event.key'. */
function rides_form_sections() {
	return array(
		'Basics and dates'            => array( 'row.name', 'row.status', 'row.date', 'row.end_date', 'row.date_label', 'row.year', 'row.unlisted', 'row.url', 'event.name', 'event.date_label', 'event.kicker', 'event.headline', 'event.description', 'event.intro', 'event.theme' ),
		'Registration and prices'     => array( 'row.register', 'row.register_label', 'row.events_register', 'event.register', 'event.register_headline', 'event.register_note', 'event.mail_in' ),
		'Distances and categories'    => array( 'row.distances', 'event.distances', 'event.distance_note', 'event.stats' ),
		'Schedule'                    => array( 'event.schedule', 'event.bib_pickup' ),
		'Location and venue'          => array( 'row.location', 'event.place', 'event.location' ),
		'Course'                      => array( 'event.courses', 'event.course_map', 'event.records' ),
		'Info and aid'                => array( 'event.info', 'event.aid', 'event.volunteer' ),
		'FAQ'                         => array( 'event.faq', 'event.faq_link' ),
		'Sponsors'                    => array( 'event.sponsors', 'event.sponsor_note' ),
		'Photos and media'            => array( 'row.logo', 'row.hero', 'row.logo_plate', 'event.intro_photo', 'event.existing_logo' ),
		'Results and links'           => array( 'event.live', 'event.series', 'event.trail_run' ),
	);
}

/** Friendly labels for keys (any depth). */
function rides_form_labels() {
	return array(
		'row.name'          => 'Name in lists and tiles',
		'row.status'        => 'Status',
		'row.date'          => 'Start date',
		'row.end_date'      => 'End date',
		'row.date_label'    => 'Date as shown on tiles',
		'row.year'          => 'Year',
		'row.unlisted'      => 'Hide from lists and slider',
		'row.url'           => 'Page address',
		'row.register'      => 'Registration links (tiles)',
		'row.register_label' => 'Register button text',
		'row.events_register' => 'Events page register link',
		'row.distances'     => 'Distances shown on tiles',
		'row.location'      => 'Location on tiles',
		'row.logo'          => 'Logo',
		'row.hero'          => 'Hero image',
		'row.logo_plate'    => 'Logo background (light or dark)',
		'event.name'        => 'Page title',
		'event.date_label'  => 'Date as shown on the page',
		'event.kicker'      => 'Small line above the title',
		'event.headline'    => 'Headline',
		'event.description' => 'Description',
		'event.intro'       => 'Intro paragraphs',
		'event.register'    => 'Registration buttons',
		'event.register_headline' => 'Registration heading',
		'event.register_note' => 'Registration note',
		'event.mail_in'     => 'Mail-in entry link',
		'event.distances'   => 'Distance details on the page',
		'event.distance_note' => 'Note under distances',
		'event.stats'       => 'Quick stats',
		'event.schedule'    => 'Schedule tables',
		'event.bib_pickup'  => 'Bib pickup',
		'event.place'       => 'Place',
		'event.location'    => 'Start and finish',
		'event.courses'     => 'Course descriptions',
		'event.course_map'  => 'Course map link',
		'event.records'     => 'Course records',
		'event.info'        => 'Race info',
		'event.aid'         => 'Aid stations',
		'event.volunteer'   => 'Volunteer link',
		'event.faq'         => 'Questions and answers',
		'event.faq_link'    => 'Full FAQ link',
		'event.sponsors'    => 'Sponsors',
		'event.sponsor_note' => 'Sponsor note',
		'event.intro_photo' => 'Intro photo',
		'event.existing_logo' => 'Old logo',
		'event.live'        => 'Live results or tracking link',
		'event.series'      => 'Series events',
		'event.trail_run'   => 'Trail run section',
		'q'                 => 'Question',
		'a'                 => 'Answer paragraphs',
		'href'              => 'Link',
		'label'             => 'Link text',
		'text'              => 'Text',
		'name'              => 'Name',
		'paras'             => 'Paragraphs',
		'caption'           => 'Table title',
		'rows'              => 'Rows',
		'facts'             => 'Facts (label and value)',
		'map'               => 'Map link',
		'sport'             => 'Category',
		'logo'              => 'Logo',
		'src'               => 'Image',
		'alt'               => 'Image description',
		'venue'             => 'Venue',
		'city'              => 'City',
		'value'             => 'Value',
		'start_lines'       => 'Start lines',
	);
}

/** Keys whose text value is an image: they get a Media Library button. */
function rides_form_media_keys() {
	return array( 'logo', 'hero', 'src', 'photo', 'image' );
}

/** Keys rendered as a multi-line box. */
function rides_form_long_keys() {
	return array( 'description', 'intro', 'paras', 'a', 'text', 'note', 'register_note', 'lead', 'tba_note', 'sponsor_note', 'distance_note' );
}

/**
 * A blank item for a list, from the validation rules, so an empty list (no sponsors yet) can add rows.
 *
 * @param string $which event|row.
 * @param string $key   Top-level key.
 * @return mixed|null
 */
function rides_form_blank_for( $which, $key ) {
	$rules = rides_validate_rules();
	$rule  = $rules[ $which ][ $key ] ?? null;
	if ( 'strs' === $rule ) {
		return '';
	}
	if ( 'pairs' === $rule ) {
		return array( '', '' );
	}
	if ( is_array( $rule ) && isset( $rule['list'] ) ) {
		return rides_form_blank_from_rule( $rule['list'] );
	}
	return null;
}

/**
 * Blank value for a rule.
 *
 * @param mixed $rule Rule.
 * @return mixed
 */
function rides_form_blank_from_rule( $rule ) {
	if ( is_array( $rule ) && isset( $rule['obj'] ) ) {
		$o = array();
		foreach ( $rule['obj'] as $k => $r ) {
			if ( 'req' !== $k ) {
				$o[ $k ] = rides_form_blank_from_rule( $r );
			}
		}
		return $o;
	}
	if ( is_array( $rule ) && isset( $rule['list'] ) ) {
		return array();
	}
	if ( 'strs' === $rule ) {
		return array( '' );
	}
	if ( 'pairs' === $rule ) {
		return array( array( '', '' ) );
	}
	return 'int' === $rule ? 0 : ( 'bool' === $rule ? false : '' );
}

/**
 * Blank copy of a value (same shape, empty text), used as the template for a new repeater row.
 *
 * @param mixed $v Value.
 * @return mixed
 */
function rides_form_blank_like( $v ) {
	if ( is_array( $v ) ) {
		if ( array_is_list( $v ) ) {
			return $v ? array( rides_form_blank_like( $v[0] ) ) : array();
		}
		$o = array();
		foreach ( $v as $k => $x ) {
			$o[ $k ] = rides_form_blank_like( $x );
		}
		return $o;
	}
	if ( is_bool( $v ) ) {
		return false;
	}
	if ( is_int( $v ) || is_float( $v ) ) {
		return 0;
	}
	return '';
}

/**
 * Label for a key.
 *
 * @param string $path Top-level path like event.faq, or '' for nested.
 * @param string $key  Key.
 * @return string
 */
function rides_form_label( $path, $key ) {
	$l = rides_form_labels();
	if ( $path && isset( $l[ $path ] ) ) {
		return $l[ $path ];
	}
	if ( isset( $l[ $key ] ) ) {
		return $l[ $key ];
	}
	return ucfirst( str_replace( '_', ' ', (string) $key ) );
}

/**
 * Render one value as fields.
 *
 * @param mixed  $v     Value.
 * @param string $name  Field name prefix, like rides[event][faq].
 * @param string $key   Key of this value (for labels and widget choice).
 * @param string $id    Unique id seed.
 * @return string HTML.
 */
function rides_form_node( $v, $name, $key, $id ) {
	$k = (string) $key;
	if ( is_array( $v ) && ( ! $v || array_is_list( $v ) ) && ! ( $v === array() && 'o' === rides_form_empty_kind( $k ) ) ) {
		return rides_form_list( $v, $name, $k, $id, null );
	}
	if ( is_array( $v ) ) {
		$h = '<input type="hidden" name="' . esc_attr( $name . '[__t]' ) . '" value="o"><div class="rides-group">';
		foreach ( $v as $ck => $cv ) {
			$h .= rides_form_field( $cv, $name . '[keys][' . $ck . ']', (string) $ck, $id . '-' . $ck, rides_form_label( '', (string) $ck ) );
		}
		return $h . '</div>';
	}
	return rides_form_scalar( $v, $name, $k, $id );
}

/** Empty arrays are lists unless known otherwise. */
function rides_form_empty_kind( $key ) {
	return 'l';
}

/**
 * One labelled field.
 *
 * @param mixed  $v     Value.
 * @param string $name  Name prefix.
 * @param string $key   Key.
 * @param string $id    Id seed.
 * @param string $label Label.
 * @return string
 */
function rides_form_field( $v, $name, $key, $id, $label ) {
	$fid = 'rides-' . preg_replace( '/[^a-z0-9-]/i', '-', $id );
	if ( is_array( $v ) ) {
		return '<fieldset class="rides-field rides-field-set"><legend>' . esc_html( $label ) . '</legend>' . rides_form_node( $v, $name, $key, $id ) . '</fieldset>';
	}
	return '<div class="rides-field"><label for="' . esc_attr( $fid ) . '">' . esc_html( $label ) . '</label>' . rides_form_scalar( $v, $name, $key, $id ) . '</div>';
}

/**
 * A text, number, yes/no or date input.
 *
 * @param mixed  $v    Value.
 * @param string $name Name prefix.
 * @param string $key  Key.
 * @param string $id   Id seed.
 * @return string
 */
function rides_form_scalar( $v, $name, $key, $id ) {
	$fid = 'rides-' . preg_replace( '/[^a-z0-9-]/i', '-', $id );
	$n   = esc_attr( $name . '[v]' );
	if ( is_bool( $v ) ) {
		return '<input type="hidden" name="' . esc_attr( $name . '[__t]' ) . '" value="b"><input type="hidden" name="' . $n . '" value="0">'
			. '<input type="checkbox" id="' . esc_attr( $fid ) . '" name="' . $n . '" value="1"' . ( $v ? ' checked' : '' ) . '>';
	}
	if ( is_int( $v ) || is_float( $v ) ) {
		$t = is_int( $v ) ? 'i' : 'f';
		return '<input type="hidden" name="' . esc_attr( $name . '[__t]' ) . '" value="' . $t . '"><input type="number" class="small-text" id="' . esc_attr( $fid ) . '" name="' . $n . '" value="' . esc_attr( (string) $v ) . '"' . ( 'f' === $t ? ' step="any"' : '' ) . '>';
	}
	$t = null === $v ? 'n' : 's';
	$s = (string) $v;
	$h = '<input type="hidden" name="' . esc_attr( $name . '[__t]' ) . '" value="' . $t . '">';
	if ( 'status' === $key ) {
		$opts = array( 'upcoming' => 'Upcoming', 'past' => 'Past' );
		if ( ! isset( $opts[ $s ] ) ) {
			$opts[ $s ] = $s;
		}
		$h .= '<select id="' . esc_attr( $fid ) . '" name="' . $n . '">';
		foreach ( $opts as $ov => $ol ) {
			$h .= '<option value="' . esc_attr( $ov ) . '"' . ( $ov === $s ? ' selected' : '' ) . '>' . esc_html( $ol ) . '</option>';
		}
		return $h . '</select>';
	}
	if ( in_array( $key, array( 'date', 'end_date' ), true ) ) {
		return $h . '<input type="date" id="' . esc_attr( $fid ) . '" name="' . $n . '" value="' . esc_attr( $s ) . '">';
	}
	if ( in_array( $key, rides_form_media_keys(), true ) ) {
		return $h . '<span class="rides-media"><input type="text" class="regular-text rides-media-url" id="' . esc_attr( $fid ) . '" name="' . $n . '" value="' . esc_attr( $s ) . '">'
			. ' <button type="button" class="button rides-media-pick">Choose from Media Library</button>'
			. '<span class="rides-media-preview">' . ( '' !== $s ? '<img src="' . esc_url( rides_form_media_src( $s ) ) . '" alt="">' : '' ) . '</span></span>';
	}
	if ( in_array( $key, rides_form_long_keys(), true ) || strlen( $s ) > 90 || false !== strpos( $s, "\n" ) ) {
		return $h . '<textarea class="large-text" rows="3" id="' . esc_attr( $fid ) . '" name="' . $n . '">' . esc_html( $s ) . '</textarea>';
	}
	return $h . '<input type="text" class="regular-text" id="' . esc_attr( $fid ) . '" name="' . $n . '" value="' . esc_attr( $s ) . '">';
}

/**
 * Image preview source: plugin asset paths become full URLs.
 *
 * @param string $s Value.
 * @return string
 */
function rides_form_media_src( $s ) {
	if ( 0 === strpos( $s, 'assets/' ) && function_exists( 'plugins_url' ) ) {
		return plugins_url( $s, RIDES_DIR . '/aravaipa-rides.php' );
	}
	return $s;
}

/**
 * A repeater: list of items with move up, move down, remove, and an add button.
 *
 * @param array  $items Items.
 * @param string $name  Name prefix.
 * @param string $key   Key.
 * @param string $id    Id seed.
 * @param mixed  $blank Template item (null = copy the first item's shape).
 * @return string
 */
function rides_form_list( $items, $name, $key, $id, $blank ) {
	if ( null === $blank ) {
		$blank = $items ? rides_form_blank_like( $items[0] ) : '';
	}
	$h = '<input type="hidden" name="' . esc_attr( $name . '[__t]' ) . '" value="l"><div class="rides-repeater" data-name="' . esc_attr( $name ) . '">'
		. '<ol class="rides-items">';
	foreach ( $items as $i => $item ) {
		$h .= rides_form_list_item( $item, $name . '[items][' . $i . ']', $key, $id . '-' . $i, $i );
	}
	$h .= '</ol><template class="rides-item-template">' . rides_form_list_item( $blank, $name . '[items][__i__]', $key, $id . '-__i__', '__i__' ) . '</template>'
		. '<button type="button" class="button rides-add-row">Add row</button></div>';
	return $h;
}

/**
 * One repeater row.
 *
 * @param mixed      $item Item.
 * @param string     $name Name prefix.
 * @param string     $key  Parent key.
 * @param string     $id   Id seed.
 * @param int|string $pos  Position.
 * @return string
 */
function rides_form_list_item( $item, $name, $key, $id, $pos ) {
	if ( rides_form_is_cells( $item ) ) { // A table row like [ label, value ]: cells side by side.
		$cells = '<input type="hidden" name="' . esc_attr( $name . '[__t]' ) . '" value="l"><div class="rides-cells">';
		foreach ( $item as $j => $cell ) {
			$cn     = $name . '[items][' . $j . ']';
			$cells .= '<input type="hidden" name="' . esc_attr( $cn . '[__pos]' ) . '" value="' . (int) $j . '">'
				. '<input type="hidden" name="' . esc_attr( $cn . '[__t]' ) . '" value="s">'
				. '<input type="text" class="rides-cell" aria-label="' . esc_attr( 0 === $j ? 'Label' : 'Value' ) . '" name="' . esc_attr( $cn . '[v]' ) . '" value="' . esc_attr( $cell ) . '">';
		}
		$cells .= '</div>';
		return '<li class="rides-item"><input type="hidden" class="rides-pos" name="' . esc_attr( $name . '[__pos]' ) . '" value="' . esc_attr( (string) $pos ) . '">'
			. '<input type="hidden" class="rides-del" name="' . esc_attr( $name . '[__del]' ) . '" value="0">'
			. '<div class="rides-item-body">' . $cells . '</div>'
			. '<div class="rides-item-tools"><button type="button" class="button button-small rides-up" aria-label="Move up">&uarr;</button>'
			. '<button type="button" class="button button-small rides-down" aria-label="Move down">&darr;</button>'
			. '<button type="button" class="button button-small button-link-delete rides-remove">Remove</button></div></li>';
	}
	return '<li class="rides-item"><input type="hidden" class="rides-pos" name="' . esc_attr( $name . '[__pos]' ) . '" value="' . esc_attr( (string) $pos ) . '">'
		. '<input type="hidden" class="rides-del" name="' . esc_attr( $name . '[__del]' ) . '" value="0">'
		. '<div class="rides-item-body">' . rides_form_node( $item, $name, 'paras' === $key || 'a' === $key || 'intro' === $key ? $key : '', $id ) . '</div>'
		. '<div class="rides-item-tools"><button type="button" class="button button-small rides-up" aria-label="Move up">&uarr;</button>'
		. '<button type="button" class="button button-small rides-down" aria-label="Move down">&darr;</button>'
		. '<button type="button" class="button button-small button-link-delete rides-remove">Remove</button></div></li>';
}

/**
 * Render the fields for one side (event or row) of the data, grouped into sections.
 *
 * @param array $event Event data.
 * @param array $row   Row.
 * @return string HTML.
 */
function rides_form_fields( $event, $row ) {
	$data   = array( 'event' => $event, 'row' => $row );
	$done   = array();
	$h      = '';
	foreach ( array( 'event', 'row' ) as $w ) {
		$h .= '<input type="hidden" name="' . esc_attr( "rides[$w][__order]" ) . '" value="' . esc_attr( implode( ',', array_keys( $data[ $w ] ) ) ) . '">';
	}
	$sections                 = rides_form_sections();
	$sections['Other fields'] = array();
	foreach ( array( 'row', 'event' ) as $w ) {
		foreach ( array_keys( $data[ $w ] ) as $k ) {
			$p     = "$w.$k";
			$known = false;
			foreach ( $sections as $list ) {
				$known = $known || in_array( $p, $list, true );
			}
			if ( ! $known && 'slug' !== $k ) {
				$sections['Other fields'][] = $p;
			}
		}
	}
	foreach ( $sections as $title => $paths ) {
		$body = '';
		foreach ( $paths as $p ) {
			list( $w, $k ) = explode( '.', $p, 2 );
			if ( ! array_key_exists( $k, $data[ $w ] ) ) {
				continue;
			}
			$done[ $p ] = true;
			$v          = $data[ $w ][ $k ];
			$name       = "rides[$w][keys][$k]";
			if ( is_array( $v ) && ( ! $v || array_is_list( $v ) ) ) {
				$blank = rides_form_blank_for( $w, $k );
				$body .= '<fieldset class="rides-field rides-field-set"><legend>' . esc_html( rides_form_label( $p, $k ) ) . '</legend>'
					. rides_form_list( $v, $name, $k, "$w-$k", null !== $blank ? $blank : ( $v ? rides_form_blank_like( $v[0] ) : '' ) ) . '</fieldset>';
			} else {
				$body .= rides_form_field( $v, $name, $k, "$w-$k", rides_form_label( $p, $k ) );
			}
		}
		if ( '' !== $body ) {
			$h .= '<div class="postbox rides-section"><h2 class="hndle">' . esc_html( $title ) . '</h2><div class="inside">' . $body . '</div></div>';
		}
	}
	foreach ( array( 'row', 'event' ) as $w ) { // Slugs are fixed: they name the page and the stored copy.
		if ( array_key_exists( 'slug', $data[ $w ] ) ) {
			$h .= '<input type="hidden" name="' . esc_attr( "rides[$w][keys][slug][__t]" ) . '" value="s"><input type="hidden" name="' . esc_attr( "rides[$w][keys][slug][v]" ) . '" value="' . esc_attr( (string) $data[ $w ]['slug'] ) . '">';
		}
	}
	return $h;
}

/**
 * Turn a posted node back into a value.
 *
 * @param mixed $node Posted node.
 * @return mixed
 */
function rides_form_value( $node ) {
	if ( ! is_array( $node ) ) {
		return is_string( $node ) ? $node : '';
	}
	$t = isset( $node['__t'] ) ? (string) $node['__t'] : 's';
	$v = $node['v'] ?? '';
	if ( is_array( $v ) ) { // Checkbox posts hidden 0 then 1: PHP keeps the last, JSON packing keeps an array.
		$v = end( $v );
	}
	switch ( $t ) {
		case 'b':
			return '1' === (string) $v;
		case 'i':
			return '' === trim( (string) $v ) ? 0 : (int) $v;
		case 'f':
			return (float) $v;
		case 'n':
			return '' === (string) $v ? null : rides_form_clean_text( (string) $v );
		case 'l':
			$items = array();
			foreach ( (array) ( $node['items'] ?? array() ) as $i => $item ) {
				if ( ! is_array( $item ) || '1' === (string) ( $item['__del'] ?? '0' ) ) {
					continue;
				}
				$pos     = isset( $item['__pos'] ) && is_numeric( $item['__pos'] ) ? (float) $item['__pos'] : (float) $i;
				$items[] = array( $pos, count( $items ), rides_form_value( $item ) );
			}
			usort(
				$items,
				function ( $a, $b ) {
					return $a[0] <=> $b[0] ?: $a[1] <=> $b[1];
				}
			);
			return array_column( $items, 2 );
		case 'o':
			$o = array();
			foreach ( (array) ( $node['keys'] ?? array() ) as $k => $child ) {
				$o[ (string) $k ] = rides_form_value( $child );
			}
			return $o;
		default:
			return rides_form_clean_text( (string) $v );
	}
}

/**
 * Normalize typed text: line endings only, so values round-trip exactly.
 *
 * @param string $s Text.
 * @return string
 */
function rides_form_clean_text( $s ) {
	return str_replace( "\r\n", "\n", $s );
}

/**
 * Rebuild one side (event or row) in its original key order.
 *
 * @param array $side Posted rides[event] or rides[row].
 * @return array
 */
function rides_form_side( $side ) {
	$keys  = (array) ( $side['keys'] ?? array() );
	$order = array_filter( explode( ',', (string) ( $side['__order'] ?? '' ) ), 'strlen' );
	$out   = array();
	foreach ( $order as $k ) {
		if ( array_key_exists( $k, $keys ) ) {
			$out[ $k ] = rides_form_value( $keys[ $k ] );
		}
	}
	foreach ( $keys as $k => $node ) {
		if ( ! array_key_exists( (string) $k, $out ) ) {
			$out[ (string) $k ] = rides_form_value( $node );
		}
	}
	return $out;
}

/**
 * Posted form to array( event, row ). Accepts the packed rides_json field or plain fields.
 *
 * @param array $post Posted data (unslashed).
 * @return array array( event|null, row|null )
 */
function rides_form_collect( $post ) {
	$rides = $post['rides'] ?? null;
	if ( isset( $post['rides_json'] ) && is_string( $post['rides_json'] ) && '' !== $post['rides_json'] ) {
		$packed = json_decode( $post['rides_json'], true );
		if ( is_array( $packed ) ) {
			$rides = $packed;
		}
	}
	if ( ! is_array( $rides ) || ! isset( $rides['event'], $rides['row'] ) || ! is_array( $rides['event'] ) || ! is_array( $rides['row'] ) ) {
		return array( null, null );
	}
	return array( rides_form_side( $rides['event'] ), rides_form_side( $rides['row'] ) );
}

/**
 * Preview link for an event: its page address with the preview token. Only built for edit_rides users.
 *
 * @param string $url Page address.
 * @return string '' when there is no address or token.
 */
function rides_admin_preview_url( $url ) {
	if ( ! current_user_can( RIDES_CAP ) || '' === (string) $url ) {
		return '';
	}
	$token = (string) get_option( 'rides_preview_token', '' );
	if ( strlen( $token ) < 16 ) {
		return '';
	}
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'rides_preview=' . rawurlencode( $token );
}

/**
 * The edit screen for one event.
 *
 * @param string $slug Slug.
 * @return string HTML.
 */
function rides_admin_render_edit( $slug ) {
	if ( ! current_user_can( RIDES_CAP ) ) {
		return '';
	}
	$draft = rides_store_draft( $slug );
	$live  = rides_store_live( $slug );
	$rec   = $draft ? $draft : $live;
	if ( ! $rec ) {
		return '<div class="wrap"><h1>Rides</h1><p>That ride was not found. <a href="' . esc_url( rides_admin_url() ) . '">Back to all rides</a></p></div>';
	}
	$errors = array();
	$kept   = function_exists( 'get_transient' ) ? get_transient( 'rides_form_' . get_current_user_id() . '_' . $slug ) : false;
	if ( is_array( $kept ) && is_array( $kept['event'] ?? null ) && is_array( $kept['row'] ?? null ) ) { // What was typed before a failed save.
		$rec['event'] = $kept['event'];
		$rec['row']   = $kept['row'];
		$errors       = (array) ( $kept['errors'] ?? array() );
		delete_transient( 'rides_form_' . get_current_user_id() . '_' . $slug );
	}
	$post  = esc_url( admin_url( 'admin-post.php' ) );
	$name  = (string) ( $rec['row']['name'] ?? $slug );
	$prev  = rides_admin_preview_url( (string) ( $rec['row']['url'] ?? '' ) );
	ob_start();
	rides_admin_notice();
	$h  = '<div class="wrap rides-admin rides-edit"><h1 class="wp-heading-inline">Edit ride: ' . esc_html( $name ) . '</h1> '
		. '<a href="' . esc_url( rides_admin_url() ) . '" class="page-title-action">All rides</a><hr class="wp-header-end">' . ob_get_clean();
	if ( $errors ) {
		$h .= '<div class="notice notice-error"><p>Please fix these fields:</p><ul class="ul-disc">';
		foreach ( $errors as $field => $msg ) {
			$h .= '<li><code>' . esc_html( (string) $field ) . '</code> ' . esc_html( (string) $msg ) . '</li>';
		}
		$h .= '</ul></div>';
	}
	$state = $draft ? 'You are editing an unpublished draft. The live page still shows the last published version.' : 'You are editing the live version. Saving makes a draft first; nothing changes on the site until you publish.';
	$h    .= '<p class="description">' . esc_html( $state ) . ' Dates are never moved automatically: a past ride stays past until you change it.</p>';
	if ( isset( $_GET['rides_open_preview'] ) && $prev ) { // phpcs:ignore WordPress.Security.NonceVerification
		$h .= '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( $prev ) . '">Open the preview</a></p>';
	}
	$h .= '<div id="poststuff"><div id="post-body" class="metabox-holder columns-2"><div id="post-body-content">'
		. '<form method="post" action="' . $post . '" id="rides-edit-form" class="rides-form">'
		. rides_admin_hidden( 'save', rides_editor_nonce_action( $slug ) )
		. '<input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><input type="hidden" name="rides_json" value="">'
		. rides_form_fields( $rec['event'], $rec['row'] )
		. '</form></div><div id="postbox-container-1" class="postbox-container">';

	// Publish box.
	$h .= '<div class="postbox rides-publish"><h2 class="hndle">Publish</h2><div class="inside">'
		. '<p><button type="submit" form="rides-edit-form" class="button" name="rides_action" value="save">Save draft</button></p>'
		. ( $prev ? '<p><button type="submit" form="rides-edit-form" class="button" name="rides_then_preview" value="1">Save draft and preview</button></p>' : '<p class="description">Preview needs a page address and the preview key.</p>' )
		. ( $draft && $prev ? '<p><a class="button-link" target="_blank" rel="noopener" href="' . esc_url( $prev ) . '">Preview the saved draft</a></p>' : '' )
		. '<p><button type="submit" form="rides-edit-form" class="button button-primary" name="rides_action" value="save_publish">Publish</button></p>'
		. '<p class="description">' . ( $live && ! empty( $live['modified'] ) ? esc_html( 'Last published by ' . ( $live['user'] ? $live['user'] : 'someone' ) . ', ' . rides_admin_time( (int) $live['modified'] ) ) : 'Showing the original version.' ) . '</p>';
	if ( $draft ) {
		$h .= '<form method="post" action="' . $post . '">' . rides_admin_hidden( 'discard', rides_editor_nonce_action( $slug ) )
			. '<input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><button type="submit" class="button-link button-link-delete">Throw away this draft</button></form>';
	}
	$h .= '</div></div>';

	// History box.
	$revs = rides_store_revisions( $slug );
	$h   .= '<div class="postbox rides-history"><h2 class="hndle">History</h2><div class="inside">';
	if ( ! $revs ) {
		$h .= '<p class="description">Earlier versions show here after the first publish. The last 10 are kept.</p>';
	} else {
		$h .= '<ol class="rides-revs">';
		foreach ( $revs as $i => $r ) {
			$who = ! empty( $r['shipped'] ) ? 'Original version' : ( ( $r['user'] ? $r['user'] : 'Someone' ) . ', ' . rides_admin_time( (int) $r['modified'] ) );
			$h  .= '<li><span>' . esc_html( $who ) . '</span><form method="post" action="' . $post . '">' . rides_admin_hidden( 'restore', rides_editor_nonce_action( $slug ) )
				. '<input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><input type="hidden" name="rev" value="' . (int) $i . '">'
				. '<button type="submit" class="button button-small">Restore</button></form></li>';
		}
		$h .= '</ol>';
	}
	if ( rides_store_published( $slug ) && rides_store_shipped_record( $slug ) ) {
		$h .= '<form method="post" action="' . $post . '">' . rides_admin_hidden( 'revert', rides_editor_nonce_action( $slug ) )
			. '<input type="hidden" name="slug" value="' . esc_attr( $slug ) . '"><button type="submit" class="button-link">Go back to the original version</button></form>';
	}
	$h .= '</div></div></div></div></div></div>';
	return $h;
}

/**
 * Is a value a short row of text cells (a [label, value] pair or similar)?
 *
 * @param mixed $v Value.
 * @return bool
 */
function rides_form_is_cells( $v ) {
	if ( ! is_array( $v ) || ! $v || ! array_is_list( $v ) || count( $v ) > 4 ) {
		return false;
	}
	foreach ( $v as $c ) {
		if ( ! is_string( $c ) || strlen( $c ) > 200 ) {
			return false;
		}
	}
	return true;
}
