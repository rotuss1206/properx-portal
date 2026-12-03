<?php
/**
 * Checks that the form's Stripe and User Registration feeds point to fields the form has, of a kind that
 * gives the value the feed needs, and that an individual application ("Just me") fills. The plugin never
 * changes a feed: this only reports, on the setup checklist and in the form changes' preview (where a
 * change that would break a mapping is refused).
 *
 * Why: the Stripe add-on sends a value that is not text as the word "false" (customer name "false" in
 * Stripe), and an empty one as nothing at all. Both happen without an error anywhere.
 */

defined( 'ABSPATH' ) || exit;

/**
 * The mappings checked, per add-on: feed setting => [screen name, field types that fit (empty: any), required].
 *
 * @return array<string, array<string, array{0: string, 1: list<string>, 2: bool}>>
 */
function properx_portal_feed_mapping_settings() {
	$address = array( 'address' );

	return array(
		'gravityformsstripe'           => array(
			'customerInformation_name'           => array( 'Customer Information > Name', array( 'name', 'text' ), true ),
			'customerInformation_email'          => array( 'Customer Information > Email', array( 'email', 'hidden' ), true ),
			'customerInformation_description'    => array( 'Customer Information > Description', array(), false ),
			'billingInformation_address_line1'   => array( 'Billing Information > Address', $address, false ),
			'billingInformation_address_line2'   => array( 'Billing Information > Address 2', $address, false ),
			'billingInformation_address_city'    => array( 'Billing Information > City', $address, false ),
			'billingInformation_address_state'   => array( 'Billing Information > State', $address, false ),
			'billingInformation_address_zip'     => array( 'Billing Information > Zip', $address, false ),
			'billingInformation_address_country' => array( 'Billing Information > Country', $address, false ),
			'setupFee_product'                   => array( 'Setup Fee', array( 'product' ), false ),
		),
		'gravityformsuserregistration' => array(
			'username'   => array( 'Username', array( 'email', 'text' ), true ),
			'first_name' => array( 'First Name', array( 'name', 'text' ), true ),
			'last_name'  => array( 'Last Name', array( 'name', 'text' ), true ),
			'email'      => array( 'Email Address', array( 'email' ), true ),
		),
	);
}

/**
 * A field of the form (arrays, as exported) by id, or null.
 *
 * @param array<string, mixed> $form
 * @return array<string, mixed>|null
 */
function properx_portal_feed_check_field( array $form, $field_id ) {
	foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
		$field = is_object( $field ) ? json_decode( wp_json_encode( $field ), true ) : $field;

		if ( (string) ( $field['id'] ?? '' ) === (string) $field_id ) {
			return $field;
		}
	}

	return null;
}

/**
 * Whether the field is shown only for "My agency" (so it is empty on every individual application).
 *
 * @param array<string, mixed> $form
 * @param array<string, mixed> $field
 */
function properx_portal_feed_check_agency_only( array $form, array $field ) {
	$joining = null;

	foreach ( (array) ( $form['fields'] ?? array() ) as $candidate ) {
		$candidate = is_object( $candidate ) ? json_decode( wp_json_encode( $candidate ), true ) : $candidate;

		if ( 'ppx_joining' === (string) ( $candidate['adminLabel'] ?? '' ) ) {
			$joining = (string) $candidate['id'];
		}
	}

	$logic = $field['conditionalLogic'] ?? null;

	if ( null === $joining || ! is_array( $logic ) || 'show' !== ( $logic['actionType'] ?? '' ) ) {
		return false;
	}

	foreach ( (array) ( $logic['rules'] ?? array() ) as $rule ) {
		if ( (string) ( $rule['fieldId'] ?? '' ) === $joining && 'is' === ( $rule['operator'] ?? '' ) && PROPERX_PORTAL_JOINING_AGENCY === (string) ( $rule['value'] ?? '' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * What is wrong with the feeds' mappings on this form. Field labels and ids only, never values.
 *
 * @param array<string, mixed>       $form  The form (arrays, as exported).
 * @param list<array<string, mixed>> $feeds Gravity Forms feeds of the form (any add-on; others are skipped).
 * @return list<string>
 */
function properx_portal_feed_mapping_problems( array $form, array $feeds ) {
	$problems = array();
	$settings = properx_portal_feed_mapping_settings();
	$addons   = array( 'gravityformsstripe' => 'Stripe', 'gravityformsuserregistration' => 'User Registration' );

	foreach ( $feeds as $feed ) {
		$slug = (string) ( $feed['addon_slug'] ?? '' );

		if ( ! isset( $settings[ $slug ] ) || ( isset( $feed['is_active'] ) && ! $feed['is_active'] ) ) {
			continue;
		}

		$meta = (array) ( $feed['meta'] ?? array() );
		$name = sprintf( '%s feed "%s"', $addons[ $slug ], (string) ( $meta['feedName'] ?? $meta['feed_name'] ?? $feed['id'] ?? '' ) );

		foreach ( $settings[ $slug ] as $key => list( $label, $types, $required ) ) {
			if ( 'setupFee_product' === $key && empty( $meta['setupFee_enabled'] ) ) {
				continue;
			}

			if ( 'gravityformsstripe' === $slug && 'subscription' !== ( $meta['transactionType'] ?? 'subscription' ) && 0 === strpos( $key, 'customerInformation_' ) ) {
				continue;
			}

			$value = $meta[ $key ] ?? '';

			if ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
				if ( $required ) {
					$problems[] = sprintf( '%s: %s is not mapped to any field.', $name, $label );
				}

				continue;
			}

			$value = (string) $value;

			// Entry properties (entry ID, date, form title …) and Gravity Forms' own choices.
			if ( ! preg_match( '/^\d+(\.\w+)?$/', $value ) ) {
				if ( in_array( $value, array( 'form_total', 'gf_custom', 'nickname', 'firstname', 'lastname', 'firstlast', 'lastfirst', 'username' ), true ) ) {
					continue;
				}

				if ( $types ) {
					$problems[] = sprintf( '%s: %s is set to "%s", not to a field of the form.', $name, $label, $value );
				}

				continue;
			}

			$field_id = (string) (int) $value;
			$field    = properx_portal_feed_check_field( $form, $field_id );

			if ( null === $field ) {
				$problems[] = sprintf( '%s: %s points to field %s, which the form no longer has.', $name, $label, $value );

				continue;
			}

			$title = sprintf( 'field %s "%s"', $value, wp_strip_all_tags( (string) ( $field['label'] ?? '' ) ) );

			if ( $value !== $field_id ) {
				$inputs = array_map( fn ( $input ) => (string) ( $input['id'] ?? '' ), (array) ( $field['inputs'] ?? array() ) );

				if ( ! in_array( $value, $inputs, true ) ) {
					$problems[] = sprintf( '%s: %s points to %s, a part the field no longer has.', $name, $label, $title );

					continue;
				}
			}

			if ( $types && ! in_array( (string) ( $field['type'] ?? '' ), $types, true ) ) {
				$problems[] = sprintf( '%s: %s points to %s, a %s field (expected: %s).', $name, $label, $title, (string) ( $field['type'] ?? '?' ), implode( ' or ', $types ) );

				continue;
			}

			if ( 'administrative' === ( $field['visibility'] ?? '' ) && 'hidden' !== ( $field['type'] ?? '' ) ) {
				$problems[] = sprintf( '%s: %s points to %s, which is hidden from the page, so it is empty on new applications.', $name, $label, $title );

				continue;
			}

			if ( properx_portal_feed_check_agency_only( $form, $field ) ) {
				$problems[] = sprintf( '%s: %s points to %s, which is shown only for "My agency", so it is empty on every individual application.', $name, $label, $title );
			}
		}
	}

	return $problems;
}

/**
 * The form's feeds (Stripe and User Registration), as arrays.
 *
 * @return list<array<string, mixed>>
 */
function properx_portal_form_feeds( $form_id ) {
	if ( ! class_exists( 'GFAPI' ) || $form_id <= 0 ) {
		return array();
	}

	$feeds = GFAPI::get_feeds( null, (int) $form_id, null, null );

	return is_array( $feeds ) ? array_values( $feeds ) : array();
}
