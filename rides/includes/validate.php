<?php
/**
 * Validation for event data saved from the Rides editor.
 *
 * includes/schema.php is the Event JSON-LD output, not a data schema, so these rules are derived
 * from the shape of the shipped files (rides.json rows and data/events/<slug>.json). Every shipped
 * event and row passes. Unknown keys are allowed (they round-trip), but every string anywhere is
 * checked for data: and javascript: URIs and base64 payloads.
 */

if ( ! defined( 'RIDES_DIR' ) ) {
	exit;
}

/**
 * Shape rules. 'str', 'int', 'bool', 'url' (http(s) or a plugin asset path), 'strs' (list of strings),
 * 'pairs' (list of lists of strings), array( 'list' => rule ), array( 'obj' => array( key => rule ) ),
 * array( 'req' => array( keys ) ) inside 'obj' for required keys.
 *
 * @return array
 */
function rides_validate_rules() {
	$link  = array( 'obj' => array( 'href' => 'url', 'label' => 'str', 'text' => 'str' ) );
	$paras = array( 'list' => array( 'obj' => array( 'name' => 'str', 'paras' => 'strs' ) ) );
	$table = array( 'list' => array( 'obj' => array( 'caption' => 'str', 'rows' => 'pairs' ) ) );
	return array(
		'event' => array(
			'slug'              => 'str',
			'name'              => 'str',
			'source'            => 'str',
			'date_label'        => 'str',
			'description'       => 'str',
			'distance_note'     => 'str',
			'headline'          => 'str',
			'kicker'            => 'str',
			'place'             => 'str',
			'register_headline' => 'str',
			'register_note'     => 'str',
			'sponsor_note'      => 'str',
			'theme'             => 'str',
			'intro'             => 'strs',
			'records'           => 'pairs',
			'aid'               => $paras,
			'courses'           => $paras,
			'info'              => $paras,
			'schedule'          => $table,
			'bib_pickup'        => $table,
			'course_map'        => $link,
			'faq_link'          => $link,
			'mail_in'           => $link,
			'live'              => $link,
			'volunteer'         => $link,
			'register'          => array( 'list' => $link ),
			'intro_photo'       => array( 'obj' => array( 'src' => 'url', 'alt' => 'str' ) ),
			'existing_logo'     => array( 'obj' => array( 'src' => 'url', 'note' => 'str' ) ),
			'faq'               => array( 'list' => array( 'obj' => array( 'q' => 'str', 'a' => 'strs', 'req' => array( 'q' ) ) ) ),
			'stats'             => array( 'list' => array( 'obj' => array( 'label' => 'str', 'value' => 'str' ) ) ),
			'sponsors'          => array( 'list' => array( 'obj' => array( 'name' => 'str', 'logo' => 'url', 'href' => 'url', 'req' => array( 'name' ) ) ) ),
			'distances'         => array(
				'list' => array(
					'obj' => array(
						'name'  => 'str',
						'sport' => 'str',
						'map'   => 'url',
						'facts' => 'pairs',
						'req'   => array( 'name' ),
					),
				),
			),
			'location'          => array(
				'obj' => array(
					'start_lines' => array(
						'list' => array(
							'obj' => array( 'name' => 'str', 'place' => 'str', 'text' => 'str', 'map' => 'url' ),
						),
					),
				),
			),
			'series'            => array(
				'list' => array(
					'obj' => array(
						'slug'       => 'str',
						'name'       => 'str',
						'title'      => 'str',
						'date_label' => 'str',
						'place'      => 'str',
						'url'        => 'url',
					),
				),
			),
		),
		'row'   => array(
			'slug'            => 'str',
			'name'            => 'str',
			'date_label'      => 'str',
			'year'            => 'int',
			'status'          => 'str',
			'unlisted'        => 'bool',
			'url'             => 'url',
			'hero'            => 'url',
			'logo'            => 'url',
			'logo_plate'      => 'str',
			'register_label'  => 'str',
			'events_register' => 'url',
			'distances'       => 'strs',
			'location'        => array( 'obj' => array( 'venue' => 'str', 'city' => 'str' ) ),
		),
	);
}

/**
 * Is a string an allowed link or image: http(s) URL, or a plugin asset path like assets/logos/x.png.
 *
 * @param string $s Value.
 * @return bool
 */
function rides_validate_url_ok( $s ) {
	if ( '' === $s ) {
		return true;
	}
	if ( preg_match( '#^https?://[^\s<>"]+$#i', $s ) ) {
		return true;
	}
	return (bool) preg_match( '#^assets/[a-z0-9/_.-]+$#i', $s ) && false === strpos( $s, '..' );
}

/**
 * Is a string a data:, javascript: or base64 payload (never allowed anywhere).
 *
 * @param string $s Value.
 * @return bool
 */
function rides_validate_is_blob( $s ) {
	$t = strtolower( preg_replace( '/[\s\x00-\x1f]+/', '', $s ) );
	return 0 === strpos( $t, 'data:' ) || 0 === strpos( $t, 'javascript:' ) || 0 === strpos( $t, 'vbscript:' )
		|| false !== strpos( $t, ';base64,' );
}

/**
 * Check one value against a rule, appending errors.
 *
 * @param mixed        $v      Value.
 * @param string|array $rule   Rule.
 * @param string       $path   Field path for messages.
 * @param array        $errors Errors (by reference).
 */
function rides_validate_value( $v, $rule, $path, &$errors ) {
	if ( is_string( $rule ) ) {
		switch ( $rule ) {
			case 'str':
				if ( ! is_string( $v ) ) {
					$errors[ $path ] = 'must be text';
				}
				return;
			case 'int':
				if ( ! is_int( $v ) ) {
					$errors[ $path ] = 'must be a whole number';
				}
				return;
			case 'bool':
				if ( ! is_bool( $v ) ) {
					$errors[ $path ] = 'must be yes or no';
				}
				return;
			case 'url':
				if ( ! is_string( $v ) ) {
					$errors[ $path ] = 'must be a link';
				} elseif ( ! rides_validate_url_ok( $v ) ) {
					$errors[ $path ] = 'must be a web address starting with https://';
				}
				return;
			case 'strs':
				if ( ! is_array( $v ) || ! array_is_list( $v ) ) {
					$errors[ $path ] = 'must be a list';
					return;
				}
				foreach ( $v as $i => $s ) {
					if ( ! is_string( $s ) ) {
						$errors[ "$path.$i" ] = 'must be text';
					}
				}
				return;
			case 'pairs':
				if ( ! is_array( $v ) || ! array_is_list( $v ) ) {
					$errors[ $path ] = 'must be a list';
					return;
				}
				foreach ( $v as $i => $pair ) {
					if ( ! is_array( $pair ) || ! array_is_list( $pair ) ) {
						$errors[ "$path.$i" ] = 'must be a row of text cells';
						continue;
					}
					foreach ( $pair as $j => $s ) {
						if ( ! is_string( $s ) ) {
							$errors[ "$path.$i.$j" ] = 'must be text';
						}
					}
				}
				return;
		}
		return;
	}
	if ( isset( $rule['list'] ) ) {
		if ( ! is_array( $v ) || ! array_is_list( $v ) ) {
			$errors[ $path ] = 'must be a list';
			return;
		}
		foreach ( $v as $i => $item ) {
			rides_validate_value( $item, $rule['list'], "$path.$i", $errors );
		}
		return;
	}
	if ( isset( $rule['obj'] ) ) {
		if ( ! is_array( $v ) || ( $v && array_is_list( $v ) ) ) {
			$errors[ $path ] = 'must be a group of fields';
			return;
		}
		foreach ( $rule['obj']['req'] ?? array() as $k ) {
			if ( ! isset( $v[ $k ] ) || '' === trim( (string) ( is_string( $v[ $k ] ) ? $v[ $k ] : 'x' ) ) ) {
				$errors[ "$path.$k" ] = 'is required';
			}
		}
		foreach ( $rule['obj'] as $k => $r ) {
			if ( 'req' !== $k && array_key_exists( $k, $v ) ) {
				rides_validate_value( $v[ $k ], $r, "$path.$k", $errors );
			}
		}
	}
}

/**
 * Walk every string in a value and flag data:, javascript: and base64 payloads.
 *
 * @param mixed  $v      Value.
 * @param string $path   Path.
 * @param array  $errors Errors (by reference).
 */
function rides_validate_no_blobs( $v, $path, &$errors ) {
	if ( is_array( $v ) ) {
		foreach ( $v as $k => $item ) {
			rides_validate_no_blobs( $item, '' === $path ? (string) $k : "$path.$k", $errors );
		}
	} elseif ( is_string( $v ) && rides_validate_is_blob( $v ) ) {
		$errors[ $path ] = 'embedded files and script links are not allowed; pick the image from the Media Library';
	} elseif ( ! is_string( $v ) && ! is_int( $v ) && ! is_float( $v ) && ! is_bool( $v ) && null !== $v ) {
		$errors[ $path ] = 'has an unsupported value';
	}
}

/**
 * Is a string a real calendar date in Y-m-d.
 *
 * @param string $s Value.
 * @return bool
 */
function rides_validate_ymd( $s ) {
	if ( ! is_string( $s ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m ) ) {
		return false;
	}
	return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
}

/**
 * Validate one event (events/<slug>.json data) and its rides.json row.
 *
 * @param mixed $event Event data.
 * @param mixed $row   rides.json row.
 * @return array field path => message; empty when valid.
 */
function rides_validate_event( $event, $row ) {
	$errors = array();
	if ( ! is_array( $event ) || ( $event && array_is_list( $event ) ) ) {
		return array( 'event' => 'event data must be a group of fields' );
	}
	if ( ! is_array( $row ) || ( $row && array_is_list( $row ) ) ) {
		return array( 'row' => 'listing data must be a group of fields' );
	}
	$rules = rides_validate_rules();
	foreach ( array( 'event' => $event, 'row' => $row ) as $which => $data ) {
		foreach ( $rules[ $which ] as $k => $rule ) {
			if ( array_key_exists( $k, $data ) ) {
				rides_validate_value( $data[ $k ], $rule, "$which.$k", $errors );
			}
		}
		rides_validate_no_blobs( $data, $which, $errors );
	}

	$slug = $row['slug'] ?? null;
	if ( ! is_string( $slug ) || ! preg_match( '/^[a-z0-9-]+$/', $slug ) || ! rides_valid_slug( $slug ) ) {
		$errors['row.slug'] = 'use lowercase letters, numbers and dashes';
	} elseif ( isset( $event['slug'] ) && $event['slug'] !== $slug ) {
		$errors['event.slug'] = 'must match the listing slug';
	}
	foreach ( array( 'row' => $row, 'event' => $event ) as $which => $data ) {
		if ( 'row' === $which || array_key_exists( 'name', $data ) ) {
			if ( ! isset( $data['name'] ) || ! is_string( $data['name'] ) || '' === trim( $data['name'] ) ) {
				$errors[ "$which.name" ] = 'name is required';
			}
		}
	}
	if ( isset( $row['date'] ) && '' !== $row['date'] && ! rides_validate_ymd( $row['date'] ) ) {
		$errors['row.date'] = 'use a date like 2027-03-14';
	}
	if ( isset( $row['end_date'] ) && '' !== $row['end_date'] ) {
		if ( ! rides_validate_ymd( $row['end_date'] ) ) {
			$errors['row.end_date'] = 'use a date like 2027-03-14';
		} elseif ( ! empty( $row['date'] ) && rides_validate_ymd( $row['date'] ) && $row['end_date'] < $row['date'] ) {
			$errors['row.end_date'] = 'must be on or after the start date';
		}
	}
	if ( ! isset( $row['status'] ) || ! in_array( $row['status'], array( 'upcoming', 'past' ), true ) ) {
		$errors['row.status'] = 'must be upcoming or past';
	}
	if ( array_key_exists( 'register', $row ) ) {
		$reg = $row['register'];
		if ( ! is_array( $reg ) || ! array_is_list( $reg ) ) {
			$errors['row.register'] = 'must be a list of links';
		} else {
			foreach ( $reg as $i => $u ) {
				if ( ! is_string( $u ) || ! rides_validate_url_ok( $u ) ) {
					$errors[ "row.register.$i" ] = 'must be a web address starting with https://';
				}
			}
		}
	}
	return $errors;
}
