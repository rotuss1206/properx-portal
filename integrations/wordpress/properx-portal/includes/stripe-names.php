<?php
/**
 * "Stripe customer names" (Forms > Settings > ProPerX Portal; wp properx-portal stripe-names): a list
 * of the application form's entries whose Stripe customer has the name "false", no name, or a name
 * other than the one on the entry. This file only reads from Stripe (GET customers/{id}); the list is also
 * the preview of "Fix these names in Stripe" (stripe-name-fix.php).
 */

defined( 'ABSPATH' ) || exit;

/** At most this many entries are looked up in one run (one Stripe request each). */
const PROPERX_PORTAL_STRIPE_NAMES_LIMIT = 300;

/**
 * The name the Stripe customer should have, from the entry: the Stripe feed's Name mapping when it gives
 * a name, otherwise the form's first Name field.
 *
 * @param array<string, mixed>      $form  As exported (arrays).
 * @param array<string, mixed>      $entry
 * @param array<string, mixed>|null $feed  The form's Stripe feed.
 */
function properx_portal_entry_customer_name( array $form, array $entry, $feed = null ) {
	$candidates = array();
	$mapped     = is_array( $feed ) ? (string) ( $feed['meta']['customerInformation_name'] ?? '' ) : '';

	if ( '' !== $mapped ) {
		$candidates[] = $mapped;
	}

	foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
		$field = is_object( $field ) ? json_decode( wp_json_encode( $field ), true ) : $field;

		if ( 'name' === ( $field['type'] ?? '' ) ) {
			$candidates[] = (string) $field['id'];
		}
	}

	foreach ( $candidates as $id ) {
		$field = properx_portal_feed_check_field( $form, (int) $id );

		if ( null === $field ) {
			continue;
		}

		if ( 'name' === ( $field['type'] ?? '' ) && (string) (int) $id === (string) $id ) {
			$parts = array();

			foreach ( array( '.2', '.3', '.4', '.6', '.8' ) as $suffix ) {
				$part = trim( (string) ( $entry[ $id . $suffix ] ?? '' ) );

				if ( '' !== $part ) {
					$parts[] = $part;
				}
			}

			$name = implode( ' ', $parts );
		} else {
			$name = trim( (string) ( $entry[ (string) $id ] ?? '' ) );
		}

		if ( '' !== $name ) {
			return $name;
		}
	}

	return '';
}

/**
 * How the Stripe name compares with the entry's: false, empty, differs or ok.
 */
function properx_portal_stripe_name_state( $stripe_name, $entry_name ) {
	$stripe_name = null === $stripe_name ? '' : trim( (string) $stripe_name );

	if ( 'false' === strtolower( $stripe_name ) ) {
		return 'false';
	}

	if ( '' === $stripe_name ) {
		return 'empty';
	}

	$normal = fn ( $name ) => strtolower( preg_replace( '/\s+/', ' ', trim( (string) $name ) ) );

	return '' !== $entry_name && $normal( $stripe_name ) !== $normal( $entry_name ) ? 'differs' : 'ok';
}

/**
 * The rows of the report. $fetch( customer id ) returns the customer as an array, or null when Stripe does
 * not know it (or does not answer).
 *
 * @param list<array<string, mixed>> $entries Entries of the form, newest first.
 * @param array<string, mixed>       $form
 * @param array<string, mixed>|null  $feed
 * @return list<array{entry_id: int, date: string, customer_id: string, stripe_name: string, entry_name: string, state: string}>
 */
function properx_portal_stripe_name_rows( array $entries, array $form, $feed, callable $fetch, $all = false ) {
	$rows = array();

	foreach ( array_slice( $entries, 0, PROPERX_PORTAL_STRIPE_NAMES_LIMIT ) as $entry ) {
		$customer_id = (string) ( $entry['stripe_customer_id'] ?? '' );

		if ( ! preg_match( '/^cus_[A-Za-z0-9]+$/', $customer_id ) ) {
			continue;
		}

		$customer   = $fetch( $customer_id );
		$entry_name = properx_portal_entry_customer_name( $form, $entry, $feed );

		if ( ! is_array( $customer ) || ! empty( $customer['deleted'] ) ) {
			$state       = 'not found';
			$stripe_name = '';
		} else {
			$stripe_name = (string) ( $customer['name'] ?? '' );
			$state       = properx_portal_stripe_name_state( $customer['name'] ?? null, $entry_name );
		}

		if ( $all || 'ok' !== $state ) {
			$rows[] = array(
				'entry_id'    => (int) $entry['id'],
				'date'        => (string) ( $entry['date_created'] ?? '' ),
				'customer_id' => $customer_id,
				'stripe_name' => $stripe_name,
				'entry_name'  => $entry_name,
				'state'       => $state,
			);
		}
	}

	return $rows;
}

/**
 * The report for the configured form, read from this site and Stripe.
 *
 * @return array{rows: list<array<string, mixed>>, mode: string, error: string}
 */
function properx_portal_stripe_name_report( $since, $all = false ) {
	$form_id = properx_portal_form_id();
	$form    = $form_id > 0 && class_exists( 'GFAPI' ) ? properx_portal_form_as_array( $form_id ) : null;

	if ( null === $form || ! function_exists( 'gf_stripe' ) || ! gf_stripe() ) {
		return array( 'rows' => array(), 'mode' => '', 'error' => 'The form or the Gravity Forms Stripe add-on is not available.' );
	}

	$feed = properx_portal_form_stripe_feed( $form_id );
	$api  = properx_portal_stripe_api( $feed );

	if ( ! $api ) {
		return array( 'rows' => array(), 'mode' => '', 'error' => 'Stripe is not connected (Forms > Settings > Stripe).' );
	}

	$criteria = array( 'status' => 'active' );

	if ( '' !== $since ) {
		$criteria['start_date'] = $since . ' 00:00:00';
	}

	$entries = GFAPI::get_entries( $form_id, $criteria, array( 'key' => 'id', 'direction' => 'DESC', 'is_numeric' => true ), array( 'offset' => 0, 'page_size' => PROPERX_PORTAL_STRIPE_NAMES_LIMIT ) );
	$entries = is_array( $entries ) ? $entries : array();

	foreach ( $entries as $i => $entry ) {
		$entries[ $i ]['stripe_customer_id'] = (string) gform_get_meta( $entry['id'], 'stripe_customer_id' );
	}

	$fetch = function ( $customer_id ) use ( $api ) {
		$customer = $api->make_request( 'customers/' . rawurlencode( $customer_id ), array(), 'GET', 200 );

		return is_wp_error( $customer ) ? null : (array) $customer;
	};

	return array(
		'rows'  => properx_portal_stripe_name_rows( $entries, $form, $feed, $fetch, $all ),
		'mode'  => properx_portal_stripe_mode( $feed ),
		'error' => '',
	);
}

/** The date the report starts from, from the request (YYYY-MM-DD), or 2026-11-01. */
function properx_portal_stripe_names_since( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';

	return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '2026-11-01';
}

/**
 * The section on the settings page.
 */
function properx_portal_print_stripe_names() {
	$since = properx_portal_stripe_names_since( wp_unslash( $_POST['since'] ?? '' ) );

	echo '<h3>Stripe customer names</h3><p class="ppx-hint">Lists the application form\'s entries whose Stripe customer is named "false", has no name, or has another name than the entry. Listing changes nothing; below the list, the names that are "false" or missing can be set to the entry\'s. Other names are never changed.</p>';

	if ( ! empty( $_POST['properx_portal_fix_stripe_names'] ) ) {
		properx_portal_print_stripe_name_results( properx_portal_handle_stripe_name_fix() );
	}

	echo '<form method="post">';
	wp_nonce_field( 'properx_portal_stripe_names' );
	printf( '<label class="ppx-label" for="ppx-names-since">Entries from</label><input type="date" id="ppx-names-since" name="since" value="%s">', esc_attr( $since ) );
	echo '<p class="ppx-test-row"><button type="submit" name="properx_portal_stripe_names" value="1" class="button">List Stripe customer names</button></p></form>';

	if ( ! current_user_can( 'manage_options' ) || empty( $_POST['properx_portal_stripe_names'] ) ) {
		return;
	}

	check_admin_referer( 'properx_portal_stripe_names' );

	$report = properx_portal_stripe_name_report( $since );

	if ( '' !== $report['error'] ) {
		echo '<div class="alert error inline" role="alert"><p>' . esc_html( $report['error'] ) . '</p></div>';

		return;
	}

	if ( array() === $report['rows'] ) {
		printf( '<p><strong>Every Stripe customer of entries from %s has the entry\'s name (Stripe %s mode).</strong></p>', esc_html( $since ), esc_html( $report['mode'] ) );

		return;
	}

	printf( '<p><strong>%d customer(s) to look at (Stripe %s mode).</strong> Nothing has been changed.</p>', count( $report['rows'] ), esc_html( $report['mode'] ) );
	echo '<table class="widefat striped"><thead><tr><th>Entry</th><th>Date</th><th>Stripe customer</th><th>Name in Stripe</th><th>Name on the entry</th><th>Will be set to</th></tr></thead><tbody>';

	foreach ( $report['rows'] as $row ) {
		printf(
			'<tr><td><a href="%s">%d</a></td><td>%s</td><td><code>%s</code></td><td>%s</td><td>%s</td><td>%s</td></tr>',
			esc_url( admin_url( 'admin.php?page=gf_entries&view=entry&id=' . properx_portal_form_id() . '&lid=' . (int) $row['entry_id'] ) ),
			(int) $row['entry_id'],
			esc_html( $row['date'] ),
			esc_html( $row['customer_id'] ),
			esc_html( 'not found' === $row['state'] ? '(not found in this Stripe mode, or Stripe did not answer)' : ( '' === $row['stripe_name'] ? '(none)' : $row['stripe_name'] ) ),
			esc_html( '' === $row['entry_name'] ? '(none on the entry)' : $row['entry_name'] ),
			esc_html( properx_portal_stripe_name_row_is_fixable( $row ) ? $row['entry_name'] : '(not changed)' )
		);
	}

	echo '</tbody></table>';

	properx_portal_print_stripe_name_fix_form( $report, $since );
}
