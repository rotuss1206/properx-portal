<?php
/**
 * Sets the name of an application's Stripe customer when Stripe has none or the word "false" (the Stripe
 * add-on sends a mapped value that is boolean false as that word). A customer with any other name is never
 * changed, and no field other than the name is sent.
 *
 * - For new applications: right after the Stripe add-on created the customer
 *   (gform_stripe_customer_after_create), and once more when the subscription started, which also covers a
 *   customer the add-on was given instead of creating one.
 * - For existing customers: "Fix these names in Stripe" under the "Stripe customer names" report.
 *
 * Through the Stripe add-on's own API client, so it works with Stripe Connect. Notes hold no names.
 */

defined( 'ABSPATH' ) || exit;

/** At most this many customers are changed by one press of "Fix these names in Stripe". */
const PROPERX_PORTAL_STRIPE_NAMES_FIX_LIMIT = 50;

/** Stripe's limit for a customer's name. */
const PROPERX_PORTAL_STRIPE_NAME_MAX = 256;

/** Whether the customer has no usable name: none, blank, or the word "false". */
function properx_portal_stripe_name_is_missing( $name ) {
	return in_array( strtolower( trim( (string) $name ) ), array( '', 'false' ), true );
}

/**
 * The add-on's API client for the feed: its own Stripe account when the feed has one, otherwise the site's.
 *
 * @param array<string, mixed>|null $feed
 */
function properx_portal_stripe_api( $feed = null ) {
	$addon = gf_stripe();

	if ( properx_portal_feed_has_stripe_account( $feed ) ) {
		return $addon->include_stripe_api( $addon->get_api_mode( $feed['meta'], $feed['id'] ), $feed['meta'] );
	}

	return $addon->include_stripe_api();
}

function properx_portal_feed_has_stripe_account( $feed ) {
	return is_array( $feed ) && ! empty( $feed['id'] ) && method_exists( gf_stripe(), 'is_feed_stripe_connect_enabled' ) && gf_stripe()->is_feed_stripe_connect_enabled( $feed['id'] );
}

/** The Stripe mode the feed's payments use. */
function properx_portal_stripe_mode( $feed = null ) {
	$addon = gf_stripe();

	return (string) ( properx_portal_feed_has_stripe_account( $feed ) ? $addon->get_api_mode( $feed['meta'], $feed['id'] ) : $addon->get_api_mode( $addon->get_plugin_settings() ) );
}

/**
 * The form's Stripe feed (the active one first), or null.
 *
 * @return array<string, mixed>|null
 */
function properx_portal_form_stripe_feed( $form_id ) {
	$feeds = array_filter( properx_portal_form_feeds( $form_id ), fn ( $feed ) => 'gravityformsstripe' === ( $feed['addon_slug'] ?? '' ) );

	usort( $feeds, fn ( $a, $b ) => (int) ! empty( $b['is_active'] ) <=> (int) ! empty( $a['is_active'] ) );

	return $feeds[0] ?? null;
}

/**
 * Sets the name if it is missing, with a note on the entry when something was done or should have been.
 *
 * @param object               $api          The add-on's API client.
 * @param string               $customer_id
 * @param mixed                $current_name The name Stripe has now.
 * @param array<string, mixed> $entry
 * @param string               $name         The name on the entry.
 * @return array{status: string, reason: string} status: fixed, kept, no_name or failed.
 */
function properx_portal_repair_stripe_name( $api, $customer_id, $current_name, array $entry, $name ) {
	if ( ! properx_portal_stripe_name_is_missing( $current_name ) ) {
		return array( 'status' => 'kept', 'reason' => '' );
	}

	$was  = '' === trim( (string) $current_name ) ? 'had no name' : 'was named "false"';
	$name = mb_substr( trim( (string) $name ), 0, PROPERX_PORTAL_STRIPE_NAME_MAX );

	if ( properx_portal_stripe_name_is_missing( $name ) ) {
		properx_portal_note( (int) $entry['id'], 'Stripe customer ' . $was . ', and the entry has no name to set.', false );

		return array( 'status' => 'no_name', 'reason' => '' );
	}

	$result = $api->update_customer( $customer_id, array( 'name' => $name ) );

	if ( is_wp_error( $result ) || ! $result ) {
		// The code only: Stripe's text may quote what was sent.
		$code = is_wp_error( $result ) ? (string) $result->get_error_code() : 'no answer';
		properx_portal_note( (int) $entry['id'], 'Stripe customer ' . $was . '; it could not be corrected (' . $code . '). Use "Stripe customer names" in the ProPerX Portal settings.', false );

		return array( 'status' => 'failed', 'reason' => $code );
	}

	properx_portal_note( (int) $entry['id'], 'Stripe customer ' . $was . '; set to the name on this entry.', true );

	return array( 'status' => 'fixed', 'reason' => '' );
}

add_action( 'gform_stripe_customer_after_create', 'properx_portal_check_created_customer', 20, 4 );

/**
 * During the payment, before the subscription exists: nothing here may stop it.
 */
function properx_portal_check_created_customer( $customer, $feed = array(), $entry = array(), $form = array() ) {
	if ( ! is_array( $entry ) || ! is_array( $form ) || (int) rgar( $entry, 'form_id' ) !== properx_portal_form_id() || ! is_object( $customer ) || is_wp_error( $customer ) || empty( $customer->id ) ) {
		return;
	}

	try {
		if ( properx_portal_stripe_name_is_missing( $customer->name ?? null ) ) {
			$feed = is_array( $feed ) ? $feed : null;

			properx_portal_repair_stripe_name( properx_portal_stripe_api( $feed ), (string) $customer->id, $customer->name ?? null, $entry, properx_portal_entry_customer_name( $form, $entry, $feed ) );
		}
	} catch ( Throwable $e ) {
		error_log( 'ProPerX Portal: Stripe customer name check failed for entry ' . (int) $entry['id'] . ' (' . get_class( $e ) . ')' );
	}
}

add_action( 'gform_post_subscription_started', 'properx_portal_check_subscription_customer', 30, 2 );

/**
 * After the payment: the customer as Stripe has it now.
 */
function properx_portal_check_subscription_customer( $entry, $subscription = array() ) {
	if ( ! is_array( $entry ) || (int) rgar( $entry, 'form_id' ) !== properx_portal_form_id() || ! function_exists( 'gf_stripe' ) ) {
		return;
	}

	try {
		$customer_id = (string) gform_get_meta( $entry['id'], 'stripe_customer_id' );
		$form        = GFAPI::get_form( (int) $entry['form_id'] );

		if ( ! is_array( $form ) || ! preg_match( '/^cus_[A-Za-z0-9]+$/', $customer_id ) ) {
			return;
		}

		$feed     = properx_portal_form_stripe_feed( (int) $entry['form_id'] );
		$api      = properx_portal_stripe_api( $feed );
		$customer = $api->make_request( 'customers/' . $customer_id, array(), 'GET', 200 );

		if ( is_array( $customer ) && empty( $customer['deleted'] ) ) {
			properx_portal_repair_stripe_name( $api, $customer_id, $customer['name'] ?? null, $entry, properx_portal_entry_customer_name( $form, $entry, $feed ) );
		}
	} catch ( Throwable $e ) {
		error_log( 'ProPerX Portal: Stripe customer name check failed for entry ' . (int) $entry['id'] . ' (' . get_class( $e ) . ')' );
	}
}

/** Whether "Fix these names in Stripe" may change the report's row. */
function properx_portal_stripe_name_row_is_fixable( array $row ) {
	return in_array( $row['state'], array( 'false', 'empty' ), true ) && ! properx_portal_stripe_name_is_missing( $row['entry_name'] );
}

/**
 * Corrects the previewed entries one by one. Each customer is read again first, so one that got a name
 * since the preview stays as it is.
 *
 * @param list<int>                 $entry_ids
 * @param array<string, mixed>      $form
 * @param array<string, mixed>|null $feed
 * @return list<array{entry_id: int, customer_id: string, status: string, message: string}>
 */
function properx_portal_fix_stripe_names( array $entry_ids, array $form, $feed, $api ) {
	$results  = array();
	$messages = array(
		'fixed'   => 'Name set',
		'kept'    => 'Not changed: the customer already has a name',
		'no_name' => 'Not changed: the entry has no name',
		'failed'  => 'Stripe refused the change',
	);

	foreach ( array_slice( array_values( array_unique( $entry_ids ) ), 0, PROPERX_PORTAL_STRIPE_NAMES_FIX_LIMIT ) as $entry_id ) {
		$entry       = GFAPI::get_entry( (int) $entry_id );
		$customer_id = is_wp_error( $entry ) ? '' : (string) gform_get_meta( (int) $entry_id, 'stripe_customer_id' );
		$row         = array( 'entry_id' => (int) $entry_id, 'customer_id' => $customer_id, 'status' => 'skipped', 'message' => 'Not changed: not an active application with a Stripe customer' );

		if ( ! is_wp_error( $entry ) && 'active' === rgar( $entry, 'status' ) && (int) rgar( $entry, 'form_id' ) === (int) $form['id'] && preg_match( '/^cus_[A-Za-z0-9]+$/', $customer_id ) ) {
			try {
				$customer = $api->make_request( 'customers/' . $customer_id, array(), 'GET', 200 );

				if ( ! is_array( $customer ) || ! empty( $customer['deleted'] ) ) {
					$row['status']  = 'failed';
					$row['message'] = 'Not changed: Stripe did not return this customer';
				} else {
					$result         = properx_portal_repair_stripe_name( $api, $customer_id, $customer['name'] ?? null, $entry, properx_portal_entry_customer_name( $form, $entry, $feed ) );
					$row['status']  = $result['status'];
					$row['message'] = $messages[ $result['status'] ] . ( 'failed' === $result['status'] ? ' (' . $result['reason'] . ')' : '' );
				}
			} catch ( Throwable $e ) {
				$row['status']  = 'failed';
				$row['message'] = 'Error (' . get_class( $e ) . '); list the names again to see the customer';
			}
		}

		$results[] = $row;
	}

	return $results;
}

/**
 * The button under the report (the report is the dry run).
 *
 * @param array{rows: list<array<string, mixed>>, mode: string} $report
 */
function properx_portal_print_stripe_name_fix_form( array $report, $since ) {
	$fixable = array_slice( array_values( array_filter( $report['rows'], 'properx_portal_stripe_name_row_is_fixable' ) ), 0, PROPERX_PORTAL_STRIPE_NAMES_FIX_LIMIT );

	if ( array() === $fixable ) {
		echo '<p>None of these can be corrected here: only customers named "false" or without a name are changed, to the name on the entry.</p>';

		return;
	}

	echo '<form method="post">';
	wp_nonce_field( 'properx_portal_fix_stripe_names' );
	printf( '<input type="hidden" name="since" value="%s"><input type="hidden" name="mode" value="%s">', esc_attr( $since ), esc_attr( $report['mode'] ) );

	foreach ( $fixable as $row ) {
		printf( '<input type="hidden" name="entries[]" value="%d">', (int) $row['entry_id'] );
	}

	printf( '<label class="ppx-switch"><input type="checkbox" name="confirm" value="1"> Change the name of %d customer(s) in Stripe (%s mode) as in "Will be set to". Nothing else is changed.</label>', count( $fixable ), esc_html( $report['mode'] ) );
	echo '<p class="ppx-test-row"><button type="submit" name="properx_portal_fix_stripe_names" value="1" class="button primary">Fix these names in Stripe</button></p></form>';
}

/**
 * Handles the button: the results, or why nothing was done.
 *
 * @return array{error: string, results: list<array<string, mixed>>}
 */
function properx_portal_handle_stripe_name_fix() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return array( 'error' => 'Only an administrator can do this.', 'results' => array() );
	}

	check_admin_referer( 'properx_portal_fix_stripe_names' );

	if ( empty( $_POST['confirm'] ) ) {
		return array( 'error' => 'Nothing changed: tick the confirmation first (list the names again).', 'results' => array() );
	}

	$form_id = properx_portal_form_id();
	$form    = properx_portal_form_as_array( $form_id );

	if ( null === $form || ! function_exists( 'gf_stripe' ) || ! gf_stripe() ) {
		return array( 'error' => 'Nothing changed: the form or the Gravity Forms Stripe add-on is not available.', 'results' => array() );
	}

	$feed = properx_portal_form_stripe_feed( $form_id );

	if ( properx_portal_stripe_mode( $feed ) !== (string) wp_unslash( $_POST['mode'] ?? '' ) ) {
		return array( 'error' => 'Nothing changed: the Stripe mode changed since the list was made. List the names again.', 'results' => array() );
	}

	$ids = array_filter( array_map( 'absint', (array) wp_unslash( $_POST['entries'] ?? array() ) ) );

	return array( 'error' => '', 'results' => properx_portal_fix_stripe_names( $ids, $form, $feed, properx_portal_stripe_api( $feed ) ) );
}

function properx_portal_print_stripe_name_results( array $outcome ) {
	if ( '' !== $outcome['error'] ) {
		echo '<div class="alert warning inline" role="status"><p>' . esc_html( $outcome['error'] ) . '</p></div>';

		return;
	}

	$fixed = count( array_filter( $outcome['results'], fn ( $row ) => 'fixed' === $row['status'] ) );

	printf( '<div class="alert %s inline" role="status"><p>%d of %d name(s) set in Stripe. Each change is noted on its entry.</p></div>', $fixed === count( $outcome['results'] ) ? 'success' : 'warning', (int) $fixed, count( $outcome['results'] ) );
	echo '<table class="widefat striped"><thead><tr><th>Entry</th><th>Stripe customer</th><th>Result</th></tr></thead><tbody>';

	foreach ( $outcome['results'] as $row ) {
		printf( '<tr><td>%d</td><td><code>%s</code></td><td>%s</td></tr>', (int) $row['entry_id'], esc_html( $row['customer_id'] ), esc_html( $row['message'] ) );
	}

	echo '</tbody></table>';
}
