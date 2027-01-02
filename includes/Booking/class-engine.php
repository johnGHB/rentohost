<?php
/**
 * Atomic booking engine.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Booking;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Availability\GapOverrides;
use RentByHosting\Availability\Ledger;
use RentByHosting\Database\Schema;
use RentByHosting\Frontend\Accounts;
use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Pricing\Engine as PricingEngine;
use RentByHosting\Settings;
use RentByHosting\Support\Dates;

/**
 * Class Engine
 */
class Engine {

	/**
	 * Handle PayPal and Stripe cancel returns.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'handle_payment_cancel' ) );
	}

	/**
	 * Cancel URL used when the guest leaves PayPal or Stripe Checkout.
	 *
	 * @param array $reservation Reservation.
	 * @return string
	 */
	public static function payment_cancel_url( array $reservation ): string {
		return add_query_arg(
			array(
				'rh_cancel' => (string) ( $reservation['code'] ?? '' ),
				'rh_token'  => (string) ( $reservation['hold_token'] ?? '' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Cancel the unpaid reservation after a PayPal or Stripe cancel return.
	 */
	public static function handle_payment_cancel(): void {
		if ( empty( $_GET['rh_cancel'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$code  = sanitize_text_field( wp_unslash( $_GET['rh_cancel'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = sanitize_text_field( wp_unslash( $_GET['rh_token'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		self::cancel_returned_payment( $code, $token );

		wp_safe_redirect( remove_query_arg( array( 'rh_cancel', 'rh_token' ) ) );
		exit;
	}

	/**
	 * Cancel a pending reservation after a cancelled gateway payment.
	 *
	 * @param string $code  Reservation code.
	 * @param string $token Hold token from the cancel URL.
	 * @return array|true|\WP_Error
	 */
	public static function cancel_returned_payment( string $code, string $token ) {
		$row = $code ? Store::get_by_code( $code ) : null;
		if ( ! $row ) {
			return true;
		}
		if ( 'pending' !== ( $row['status'] ?? '' ) ) {
			return new \WP_Error( 'rh_keep', __( 'This reservation cannot be discarded.', 'rentbyhosting' ) );
		}

		$expected = (string) ( $row['hold_token'] ?? '' );
		if ( '' === $expected || ! hash_equals( $expected, $token ) ) {
			return new \WP_Error( 'rh_keep', __( 'This reservation cannot be discarded.', 'rentbyhosting' ) );
		}

		return self::cancel_unpaid( (int) $row['id'] );
	}

	/**
	 * Mark an unpaid reservation cancelled after the guest leaves PayPal, Stripe, or Venmo.
	 *
	 * @param int $reservation_id Reservation ID.
	 * @return array|true|\WP_Error
	 */
	public static function cancel_unpaid( int $reservation_id ) {
		$row = Store::get( $reservation_id );
		if ( ! $row || 'cancelled' === ( $row['status'] ?? '' ) ) {
			return true;
		}
		$gateways = array(
			'paypal' => 'PayPal',
			'stripe' => 'Stripe',
			'venmo'  => 'Venmo',
		);
		$gateway  = (string) ( $row['gateway'] ?? '' );
		if ( 'pending' !== ( $row['status'] ?? '' ) || ! isset( $gateways[ $gateway ] ) || (float) ( $row['amount_paid'] ?? 0 ) > 0 || self::is_reopened( $row ) ) {
			return new \WP_Error( 'rh_keep', __( 'This reservation cannot be cancelled.', 'rentbyhosting' ) );
		}

		Store::mark_cancelled(
			$reservation_id,
			array(
				'cancelled_at' => current_time( 'mysql' ),
				'cancelled_by' => Cancellation::PAYMENT_ACTOR,
			)
		);
		Ledger::release_reservation( $reservation_id );

		$updated = Store::get( $reservation_id );
		if ( $updated ) {
			/* translators: %s: payment provider name */
			do_action( 'rh_reservation_cancelled', $updated, sprintf( __( 'Payment was cancelled on %s.', 'rentbyhosting' ), $gateways[ $gateway ] ) );
		}
		return $updated ? $updated : true;
	}

	/**
	 * Create a pending reservation and lock the condo unit.
	 *
	 * @param array $payload Checkout payload.
	 * @return array|\WP_Error
	 */
	public static function checkout( array $payload ) {
		$accommodation_id = (int) ( $payload['accommodation_id'] ?? 0 );
		$check_in         = sanitize_text_field( $payload['check_in'] ?? '' );
		$check_out        = sanitize_text_field( $payload['check_out'] ?? '' );
		$adults           = max( 1, (int) ( $payload['adults'] ?? 1 ) );
		$children         = max( 0, (int) ( $payload['children'] ?? 0 ) );
		$fee_ids          = array_map( 'intval', (array) ( $payload['fee_ids'] ?? array() ) );
		$guest            = is_array( $payload['guest'] ?? null ) ? $payload['guest'] : array();
		$method           = sanitize_key( $payload['payment_method'] ?? '' );

		$type = get_post( $accommodation_id );
		if ( ! $type || CondoUnit::SLUG !== $type->post_type || 'publish' !== $type->post_status ) {
			return new \WP_Error( 'rh_invalid_type', __( 'Unknown condo unit.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$occupancy_error = CondoUnit::occupancy_error( $accommodation_id, $adults, $children );
		if ( $occupancy_error ) {
			return new \WP_Error( 'rh_occupancy', $occupancy_error, array( 'status' => 400 ) );
		}

		$min   = GapOverrides::effective_min_nights( $accommodation_id, $check_in, $check_out, CondoUnit::min_nights( $accommodation_id ) );
		$max   = max( 0, (int) Settings::get( 'max_nights', 180 ) );
		$valid = Dates::validate_stay( $check_in, $check_out, $min, $max, Settings::max_reservation_date() );
		if ( is_wp_error( $valid ) ) {
			$valid->add_data( array( 'status' => 400 ) );
			return $valid;
		}

		$profile = Accounts::current_profile();
		if ( $profile ) {
			$first = sanitize_text_field( $profile['first_name'] );
			$last  = sanitize_text_field( $profile['last_name'] );
			$name  = sanitize_text_field( $profile['name'] );
			$email = sanitize_email( $profile['email'] );
			$phone = sanitize_text_field( $profile['phone'] );
		} else {
			$first = sanitize_text_field( $guest['first_name'] ?? '' );
			$last  = sanitize_text_field( $guest['last_name'] ?? '' );
			$name  = Accounts::full_name( $first, $last );
			$email = sanitize_email( $guest['email'] ?? '' );
			$phone = sanitize_text_field( $guest['phone'] ?? '' );
		}
		if ( $profile ) {
			if ( '' === $name || ! is_email( $email ) ) {
				return new \WP_Error( 'rh_guest', __( 'A valid guest name and email are required.', 'rentbyhosting' ), array( 'status' => 400 ) );
			}
		} elseif ( '' === $first || '' === $last || ! is_email( $email ) ) {
			return new \WP_Error( 'rh_guest', __( 'A valid first name, last name, and email are required.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$quote = PricingEngine::quote(
			$accommodation_id,
			$check_in,
			$check_out,
			$adults,
			$children,
			$fee_ids,
			sanitize_text_field( $payload['coupon_code'] ?? '' )
		);
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}

		$nights = Dates::nights( $check_in, $check_out );
		$policy = (string) Settings::get( 'payment_policy', 'full' );
		$hold   = wp_generate_password( 32, false, false );
		$mins   = max( 5, (int) Settings::get( 'hold_minutes', 15 ) );
		$exp    = gmdate( 'Y-m-d H:i:s', time() + ( $mins * MINUTE_IN_SECONDS ) );
		$exp_lt = get_date_from_gmt( $exp );

		$assigned = self::assign_unit_atomically( $accommodation_id, $nights, $hold, $exp_lt );
		if ( is_wp_error( $assigned ) ) {
			return $assigned;
		}

		$user_id = $profile ? (int) $profile['id'] : Accounts::create_or_link( $first, $last, $email );
		if ( $user_id ) {
			Accounts::claim_reservations( $user_id, $email );
			Accounts::save_phone( $user_id, $phone );
		}

		$reservation_id = Store::insert(
			array(
				'status'           => 'pending',
				'accommodation_id' => $accommodation_id,
				'unit_id'          => $assigned['unit_id'],
				'check_in'         => $check_in,
				'check_out'        => $check_out,
				'nights'           => count( $nights ),
				'adults'           => $adults,
				'children'         => $children,
				'user_id'          => $user_id,
				'guest_name'       => $name,
				'guest_email'      => $email,
				'guest_phone'      => $phone,
				'guest_notes'      => sanitize_textarea_field( $guest['notes'] ?? '' ),
				'subtotal'         => $quote['subtotal'],
				'coupon_code'         => $quote['coupon_code'] ?? '',
				'coupon_discount'     => $quote['coupon_discount'] ?? 0,
				'promotion_percent'   => $quote['promotion_percent'] ?? 0,
				'promotion_discount'  => $quote['promotion_discount'] ?? 0,
				'fees_total'       => $quote['fees_total'],
				'tax_total'        => $quote['tax_total'],
				'tax_base'         => self::tax_amount( $quote, 'base' ),
				'tax_state'        => self::tax_amount( $quote, 'state' ),
				'tax_county'       => self::tax_amount( $quote, 'county' ),
				'tax_city'         => self::tax_amount( $quote, 'city' ),
				'tax_property'     => self::tax_amount( $quote, 'property' ),
				'tax_lodging'      => self::tax_amount( $quote, 'lodging' ),
				'tax_base_rate'    => self::tax_rate( $quote, 'base' ),
				'tax_state_rate'   => self::tax_rate( $quote, 'state' ),
				'tax_county_rate'  => self::tax_rate( $quote, 'county' ),
				'tax_city_rate'    => self::tax_rate( $quote, 'city' ),
				'tax_property_rate'=> self::tax_rate( $quote, 'property' ),
				'tax_lodging_rate' => self::tax_rate( $quote, 'lodging' ),
				'grand_total'      => $quote['grand_total'],
				'amount_due'       => $quote['amount_due'],
				'amount_paid'      => 0,
				'payment_method'   => $method,
				'payment_policy'   => $policy,
				'hold_token'       => $hold,
				'currency'         => $quote['currency'],
			),
			$quote['fees']
		);

		if ( ! $reservation_id ) {
			Ledger::release_reservation( 0 );
			self::release_hold_by_token( $hold );
			return new \WP_Error( 'rh_save_failed', __( 'Could not save the reservation.', 'rentbyhosting' ), array( 'status' => 500 ) );
		}

		self::attach_hold_to_reservation( $assigned['unit_id'], $nights, $reservation_id, $hold );

		$reservation = Store::get( $reservation_id );
		if ( ! $reservation ) {
			self::delete( $reservation_id );
			return new \WP_Error( 'rh_save_failed', __( 'Could not save the reservation.', 'rentbyhosting' ), array( 'status' => 500 ) );
		}

		if ( $quote['amount_due'] <= 0 ) {
			$confirmed = self::confirm( $reservation_id, 'settled', 'no-balance' );
		} elseif ( 'arrival' === $policy ) {
			$confirmed = self::confirm( $reservation_id, 'arrival', 'pay-on-arrival' );
		}
		if ( isset( $confirmed ) ) {
			if ( is_wp_error( $confirmed ) ) {
				self::delete( $reservation_id );
				return $confirmed;
			}
			$reservation = Store::get( $reservation_id );
		}

		if ( $reservation ) {
			Accounts::finish_checkout_account( $user_id, $reservation );
		}

		/**
		 * Fires after a checkout attempt is stored.
		 *
		 * @param array $reservation Reservation row.
		 */
		do_action( 'rh_reservation_created', $reservation );

		return array(
			'reservation' => $reservation,
			'quote'       => $quote,
			'hold_until'  => $exp_lt,
		);
	}

	/**
	 * Confirm payment and convert the hold into a booked ledger.
	 *
	 * @param int    $reservation_id Reservation ID.
	 * @param string $gateway        Gateway id.
	 * @param string $gateway_ref    External reference.
	 * @param float  $amount_paid    Amount captured.
	 * @return array|\WP_Error
	 */
	public static function confirm( int $reservation_id, string $gateway = '', string $gateway_ref = '', float $amount_paid = -1 ) {
		return self::confirm_booking( $reservation_id, $gateway, $gateway_ref, $amount_paid, false );
	}

	/**
	 * Whether no payment has been recorded for this reservation yet.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function awaits_payment( array $reservation ): bool {
		return 'confirmed' !== ( $reservation['status'] ?? '' ) && (float) ( $reservation['amount_paid'] ?? 0 ) <= 0;
	}

	/**
	 * Whether a payment was received but the reservation still needs admin review.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function in_payment_review( array $reservation ): bool {
		return 'pending' === ( $reservation['status'] ?? '' ) && (float) ( $reservation['amount_paid'] ?? 0 ) > 0;
	}

	/**
	 * Confirm a reservation from a payment verified with Stripe or PayPal.
	 *
	 * A payment that arrives after the hold lapsed or after the guest appeared to
	 * cancel still confirms the stay when the dates are free. Otherwise the payment
	 * is recorded and the admin is alerted.
	 *
	 * @param array  $reservation Reservation.
	 * @param string $gateway     Gateway id.
	 * @param string $gateway_ref External reference.
	 * @param float  $amount      Amount captured.
	 * @param string $currency    Currency captured.
	 * @param float  $expected    Amount the guest was asked to pay. Zero uses the amount due.
	 */
	public static function confirm_verified_payment( array $reservation, string $gateway, string $gateway_ref, float $amount, string $currency, float $expected = 0.0 ): void {
		$id     = (int) $reservation['id'];
		$amount = round( $amount, 2 );
		if ( ! self::awaits_payment( $reservation ) || $amount <= 0 ) {
			return;
		}

		$expected = $expected > 0 ? $expected : (float) $reservation['amount_due'];
		if ( 0 !== strcasecmp( trim( $currency ), trim( (string) $reservation['currency'] ) ) || $amount + 0.005 < round( $expected, 2 ) ) {
			self::hold_payment_for_review(
				$reservation,
				$gateway,
				$gateway_ref,
				$amount,
				sprintf(
					/* translators: 1: amount received, 2: currency received, 3: amount expected, 4: currency expected */
					__( 'The payment received (%1$s %2$s) does not match the amount due (%3$s %4$s).', 'rentbyhosting' ),
					number_format( $amount, 2, '.', '' ),
					strtoupper( $currency ),
					number_format( $expected, 2, '.', '' ),
					strtoupper( (string) $reservation['currency'] )
				)
			);
			return;
		}

		$result = self::confirm_booking( $id, $gateway, $gateway_ref, $amount, true );
		if ( is_wp_error( $result ) ) {
			$current = Store::get( $id );
			if ( ! $current ) {
				return;
			}
			$reason = 'rh_cancelled' === $result->get_error_code()
				? __( 'The payment arrived after this reservation was cancelled.', 'rentbyhosting' )
				: __( 'The payment arrived after the hold on these dates ended, and the dates are no longer available.', 'rentbyhosting' );
			self::hold_payment_for_review( $current, $gateway, $gateway_ref, $amount, $reason );
		}
	}

	/**
	 * Record a received payment that could not confirm its reservation.
	 *
	 * @param array  $reservation Reservation.
	 * @param string $gateway     Gateway id.
	 * @param string $gateway_ref External reference.
	 * @param float  $amount      Amount captured.
	 * @param string $reason      Explanation for the admin.
	 */
	private static function hold_payment_for_review( array $reservation, string $gateway, string $gateway_ref, float $amount, string $reason ): void {
		global $wpdb;

		$id    = (int) $reservation['id'];
		$table = Schema::table( 'reservations' );
		$saved = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET amount_paid = %f, gateway = %s, gateway_ref = %s, updated_at = %s WHERE id = %d AND amount_paid <= 0 AND status <> 'confirmed'",
				$amount,
				sanitize_key( $gateway ),
				sanitize_text_field( $gateway_ref ),
				current_time( 'mysql' ),
				$id
			)
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $saved ) {
			return;
		}

		if ( 'cancelled' !== $reservation['status'] || Cancellation::is_payment_cancel( $reservation ) ) {
			$wpdb->update(
				$table,
				array_merge( array( 'status' => 'pending' ), self::cleared_cancellation() ),
				array( 'id' => $id )
			);
			if ( 0 === self::hold_count( $id ) && is_wp_error( self::restore_hold( $reservation, current_time( 'mysql' ) ) ) ) {
				Ledger::release_reservation( $id );
			}
			Ledger::keep_hold( $id );
			Accounts::mark_confirmed( (int) ( $reservation['user_id'] ?? 0 ) );
		}

		$updated = Store::get( $id );
		if ( $updated ) {
			do_action( 'rh_payment_review', $updated, $reason );
		}
	}

	/**
	 * Empty cancellation fields for a reinstated reservation.
	 *
	 * @return array<string, mixed>
	 */
	private static function cleared_cancellation(): array {
		return array(
			'cancelled_at'    => null,
			'cancelled_by'    => '',
			'cancel_percent'  => 0,
			'cancel_base'     => 0,
			'cancel_refund'   => 0,
			'cancel_override' => 0,
		);
	}

	/**
	 * Book every night of a stay and mark the reservation confirmed.
	 *
	 * @param int    $reservation_id Reservation ID.
	 * @param string $gateway        Gateway id.
	 * @param string $gateway_ref    External reference.
	 * @param float  $amount_paid    Amount captured.
	 * @param bool   $verified       Whether a verified payment may reinstate a cancelled payment.
	 * @return array|\WP_Error
	 */
	private static function confirm_booking( int $reservation_id, string $gateway, string $gateway_ref, float $amount_paid, bool $verified ) {
		global $wpdb;

		$row = Store::get( $reservation_id );
		if ( ! $row ) {
			return new \WP_Error( 'rh_missing', __( 'Reservation not found.', 'rentbyhosting' ) );
		}
		if ( 'cancelled' === $row['status'] && ! ( $verified && Cancellation::is_payment_cancel( $row ) ) ) {
			return new \WP_Error( 'rh_cancelled', __( 'Reservation is cancelled.', 'rentbyhosting' ) );
		}
		if ( 'confirmed' === $row['status'] ) {
			return $row;
		}

		$table = Schema::table( 'reservations' );
		$now   = current_time( 'mysql' );
		$paid  = $amount_paid < 0 ? (float) $row['amount_due'] : $amount_paid;
		$prior = 'manual' === $gateway ? (string) ( $row['gateway'] ?? '' ) : '';
		if ( $amount_paid < 0 && (float) ( $row['amount_paid'] ?? 0 ) > 0 ) {
			$paid        = (float) $row['amount_paid'];
			$gateway     = (string) $row['gateway'];
			$gateway_ref = (string) $row['gateway_ref'];
		} elseif ( 'manual' === $gateway && 'venmo' === (string) ( $row['gateway'] ?? '' ) ) {
			$sender      = (string) ( $row['venmo_sender'] ?? '' );
			$gateway     = 'venmo';
			$gateway_ref = '' !== $sender ? \RentByHosting\Payments\Venmo::format_identity( $sender ) : (string) $row['code'];
		}

		$wpdb->query( 'START TRANSACTION' );

		$locked = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d FOR UPDATE",
				$reservation_id
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! $locked ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'rh_missing', __( 'Reservation not found.', 'rentbyhosting' ) );
		}
		if ( 'confirmed' === $locked['status'] ) {
			$wpdb->query( 'ROLLBACK' );
			return Store::get( $reservation_id );
		}
		if ( 'cancelled' === $locked['status'] && ! ( $verified && Cancellation::is_payment_cancel( $locked ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'rh_cancelled', __( 'Reservation is cancelled.', 'rentbyhosting' ) );
		}

		$nights = Dates::nights( (string) $locked['check_in'], (string) $locked['check_out'] );
		if ( ! Ledger::book_stay( (int) $locked['unit_id'], $nights, $reservation_id, (string) $locked['hold_token'] ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'rh_sold_out', __( 'This reservation could not be confirmed because some of its dates are no longer available.', 'rentbyhosting' ), array( 'status' => 409 ) );
		}

		$data = array(
			'status'      => 'confirmed',
			'amount_paid' => $paid,
			'gateway'     => sanitize_key( $gateway ),
			'gateway_ref'   => sanitize_text_field( $gateway_ref ),
			'updated_at'    => $now,
			'prior_gateway' => sanitize_key( $prior ),
			'reopened_at'   => null,
		);
		if ( 'cancelled' === $locked['status'] ) {
			$data = array_merge( $data, self::cleared_cancellation() );
		}
		$wpdb->update( $table, $data, array( 'id' => $reservation_id ) );

		$wpdb->query( 'COMMIT' );

		$updated = Store::get( $reservation_id );
		if ( $updated && 'arrival' !== sanitize_key( $gateway ) ) {
			Accounts::mark_confirmed( (int) ( $updated['user_id'] ?? 0 ) );
		}
		// A late payment is still a first confirmation, so the admin email is sent.
		$row['status'] = 'pending';
		do_action( 'rh_reservation_confirmed', $updated, $row );
		return $updated;
	}

	/**
	 * Whether an admin can return this reservation to pending.
	 * Payments collected through Stripe or PayPal are excluded.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function can_reopen( array $reservation ): bool {
		return 'confirmed' === ( $reservation['status'] ?? '' ) && in_array( (string) ( $reservation['gateway'] ?? '' ), array( 'manual', 'venmo' ), true );
	}

	/**
	 * Whether an admin returned this reservation to pending.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function is_reopened( array $reservation ): bool {
		return 'pending' === ( $reservation['status'] ?? '' ) && ! empty( $reservation['reopened_at'] );
	}

	/**
	 * Return a manually confirmed reservation to pending and keep its dates held.
	 *
	 * @param int $reservation_id Reservation ID.
	 * @return array|\WP_Error
	 */
	public static function reopen( int $reservation_id ) {
		global $wpdb;

		$table = Schema::table( 'reservations' );
		$wpdb->query( 'START TRANSACTION' );
		$locked = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d FOR UPDATE", $reservation_id ),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! $locked || ! self::can_reopen( $locked ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'rh_reopen', __( 'Only manually confirmed reservations can be returned to pending.', 'rentbyhosting' ) );
		}

		$gateway = 'venmo' === $locked['gateway'] ? 'venmo' : (string) ( $locked['prior_gateway'] ?? '' );
		if ( ! in_array( $gateway, array( 'venmo', 'zelle' ), true ) ) {
			$gateway = '';
		}

		Ledger::hold_stay( (int) $locked['unit_id'], Dates::nights( (string) $locked['check_in'], (string) $locked['check_out'] ), $reservation_id, (string) $locked['hold_token'] );

		$now = current_time( 'mysql' );
		$saved = $wpdb->update(
			$table,
			array(
				'status'         => 'pending',
				'amount_paid'    => 0,
				'gateway'        => $gateway,
				'gateway_ref'    => '' === $gateway ? '' : (string) $locked['code'],
				'prior_gateway'  => '',
				'venmo_deadline' => null,
				'reopened_at'    => $now,
				'updated_at'     => $now,
			),
			array( 'id' => $reservation_id )
		);
		if ( false === $saved ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'rh_reopen_failed', __( 'This reservation could not be returned to pending. Please try again.', 'rentbyhosting' ) );
		}
		$wpdb->query( 'COMMIT' );

		return Store::get( $reservation_id );
	}

	/**
	 * Reason a guest cannot start another payment for this pending reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return \WP_Error|null
	 */
	public static function payment_block( array $reservation ): ?\WP_Error {
		if ( self::in_payment_review( $reservation ) ) {
			return self::payment_review_error();
		}
		if ( self::is_reopened( $reservation ) ) {
			return new \WP_Error( 'rh_payment_review', __( 'We are reviewing this reservation. Please contact us with any questions about payment.', 'rentbyhosting' ), array( 'status' => 409 ) );
		}
		if ( \RentByHosting\Payments\Venmo::is_reported( $reservation ) ) {
			return \RentByHosting\Payments\Venmo::reported_error();
		}
		return null;
	}

	/**
	 * Cancel a reservation and free inventory.
	 *
	 * @param int        $reservation_id Reservation ID.
	 * @param string     $reason         Optional reason.
	 * @param float|null $percent        Optional admin override percent.
	 * @param string     $actor          guest|admin.
	 * @return array|\WP_Error
	 */
	public static function cancel( int $reservation_id, string $reason = '', $percent = null, string $actor = 'admin' ) {
		$row = Store::get( $reservation_id );
		if ( ! $row ) {
			return new \WP_Error( 'rh_missing', __( 'Reservation not found.', 'rentbyhosting' ) );
		}
		if ( 'cancelled' === $row['status'] ) {
			return $row;
		}
		if ( 'guest' === $actor && ! Cancellation::is_cancellable( $row ) ) {
			return new \WP_Error( 'rh_cancel', __( 'This reservation can no longer be cancelled.', 'rentbyhosting' ) );
		}

		$quote = Cancellation::quote( $row, null, $percent );
		Store::mark_cancelled(
			$reservation_id,
			array(
				'cancelled_at'    => current_time( 'mysql' ),
				'cancelled_by'    => sanitize_key( $actor ),
				'cancel_percent'  => $quote['percent'],
				'cancel_base'     => $quote['base'],
				'cancel_refund'   => $quote['refund'],
				'cancel_override' => ! empty( $quote['override'] ),
			)
		);
		Ledger::release_reservation( $reservation_id );

		$updated = Store::get( $reservation_id );
		do_action( 'rh_reservation_cancelled', $updated, $reason );
		return $updated;
	}

	/**
	 * Override the stored cancellation return percent.
	 *
	 * @param int   $reservation_id Reservation ID.
	 * @param float $percent        Return percent.
	 * @return array|\WP_Error
	 */
	public static function override_cancellation( int $reservation_id, float $percent ) {
		$row = Store::get( $reservation_id );
		if ( ! $row ) {
			return new \WP_Error( 'rh_missing', __( 'Reservation not found.', 'rentbyhosting' ) );
		}
		if ( 'cancelled' !== $row['status'] ) {
			return new \WP_Error( 'rh_cancel', __( 'Only cancelled reservations can have the return percent overridden.', 'rentbyhosting' ) );
		}

		$when  = ! empty( $row['cancelled_at'] ) ? \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', (string) $row['cancelled_at'], wp_timezone() ) : null;
		$quote = Cancellation::quote( $row, $when ?: null, $percent );
		Store::update_cancellation(
			$reservation_id,
			array(
				'cancel_percent'  => $quote['percent'],
				'cancel_base'     => $quote['base'],
				'cancel_refund'   => $quote['refund'],
				'cancel_override' => 1,
			)
		);

		return Store::get( $reservation_id );
	}

	/**
	 * Record a manual refund amount and description, then notify the guest and admins.
	 *
	 * @param int    $reservation_id Reservation ID.
	 * @param float  $amount         Refund amount.
	 * @param string $note           Refund description.
	 * @return array|\WP_Error
	 */
	public static function refund( int $reservation_id, float $amount, string $note ) {
		$row = Store::get( $reservation_id );
		if ( ! $row ) {
			return new \WP_Error( 'rh_missing', __( 'Reservation not found.', 'rentbyhosting' ) );
		}

		$amount = round( max( 0, $amount ), 2 );
		$note   = sanitize_textarea_field( $note );
		if ( $amount <= 0 || '' === $note ) {
			return new \WP_Error( 'rh_refund', __( 'Enter a refund amount and description.', 'rentbyhosting' ) );
		}

		Store::save_refund( $reservation_id, $amount, $note );
		$updated = Store::get( $reservation_id );
		do_action( 'rh_reservation_refunded', $updated, $amount, $note );
		return $updated;
	}

	/**
	 * Restore a pending reservation hold so checkout payment can continue.
	 *
	 * @param array $reservation Reservation.
	 * @return array|\WP_Error
	 */
	public static function resume_pending( array $reservation ) {
		if ( 'pending' !== ( $reservation['status'] ?? '' ) ) {
			return new \WP_Error( 'rh_pay', __( 'This reservation cannot be paid.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}
		$blocked = self::payment_block( $reservation );
		if ( $blocked ) {
			return $blocked;
		}
		$reservation = \RentByHosting\Payments\Venmo::expire_if_overdue( $reservation );
		if ( 'pending' !== ( $reservation['status'] ?? '' ) ) {
			return new \WP_Error( 'rh_pay', __( 'The Venmo payment deadline for this reservation has passed.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		Ledger::expire_holds();

		$reservation_id = (int) $reservation['id'];
		$expires_at     = self::hold_expiry();
		$hold_count     = self::hold_count( $reservation_id );

		if ( $hold_count > 0 ) {
			self::extend_hold( $reservation_id, $expires_at );
		} else {
			$restored = self::restore_hold( $reservation, $expires_at );
			if ( is_wp_error( $restored ) ) {
				Ledger::release_reservation( $reservation_id );
				return $restored;
			}
			if ( in_array( (string) ( $reservation['gateway'] ?? '' ), array( 'zelle', 'venmo' ), true ) ) {
				Ledger::keep_hold( $reservation_id );
			}
		}

		Store::touch( $reservation_id );
		$updated = Store::get( $reservation_id );
		return $updated ? $updated : $reservation;
	}

	/**
	 * Error shown when a guest tries to pay for a reservation under review.
	 *
	 * @return \WP_Error
	 */
	public static function payment_review_error(): \WP_Error {
		return new \WP_Error( 'rh_payment_review', __( 'We received your payment and are reviewing this reservation. Please do not pay again.', 'rentbyhosting' ), array( 'status' => 409 ) );
	}

	/**
	 * Local expiry for a new or extended hold.
	 *
	 * @return string
	 */
	private static function hold_expiry(): string {
		$mins = max( 5, (int) Settings::get( 'hold_minutes', 15 ) );
		return get_date_from_gmt( gmdate( 'Y-m-d H:i:s', time() + ( $mins * MINUTE_IN_SECONDS ) ) );
	}

	/**
	 * Put an indefinite hold back on the standard hold timer.
	 *
	 * @param int $reservation_id Reservation ID.
	 */
	public static function time_hold( int $reservation_id ): void {
		global $wpdb;

		$wpdb->update(
			Schema::table( 'ledger' ),
			array( 'expires_at' => self::hold_expiry() ),
			array(
				'reservation_id' => $reservation_id,
				'status'         => 'hold',
			),
			array( '%s' ),
			array( '%d', '%s' )
		);
	}

	/**
	 * Count active hold rows for a reservation.
	 *
	 * @param int $reservation_id Reservation ID.
	 * @return int
	 */
	private static function hold_count( int $reservation_id ): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . Schema::table( 'ledger' ) . ' WHERE reservation_id = %d AND status = %s',
				$reservation_id,
				'hold'
			)
		);
	}

	/**
	 * Extend an existing pending hold.
	 *
	 * @param int    $reservation_id Reservation ID.
	 * @param string $expires_at     Local expiry.
	 */
	private static function extend_hold( int $reservation_id, string $expires_at ): void {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . Schema::table( 'ledger' ) . ' SET expires_at = %s WHERE reservation_id = %d AND status = %s AND expires_at IS NOT NULL',
				$expires_at,
				$reservation_id,
				'hold'
			)
		);
	}

	/**
	 * Recreate a hold for a pending reservation when the earlier hold expired.
	 *
	 * @param array  $reservation Reservation.
	 * @param string $expires_at  Local expiry.
	 * @return true|\WP_Error
	 */
	private static function restore_hold( array $reservation, string $expires_at ) {
		global $wpdb;

		$unit_id = (int) ( $reservation['unit_id'] ?? 0 );
		$nights  = Dates::nights( (string) $reservation['check_in'], (string) $reservation['check_out'] );
		$token   = (string) ( $reservation['hold_token'] ?? '' );
		if ( '' === $token ) {
			$token = wp_generate_password( 32, false, false );
			$wpdb->update(
				Schema::table( 'reservations' ),
				array( 'hold_token' => $token ),
				array( 'id' => (int) $reservation['id'] ),
				array( '%s' ),
				array( '%d' )
			);
		}

		if ( $unit_id <= 0 || empty( $nights ) || self::unit_nights_taken( $unit_id, $nights, (int) $reservation['id'] ) ) {
			return new \WP_Error( 'rh_sold_out', __( 'That stay is no longer available. Please search again.', 'rentbyhosting' ), array( 'status' => 409 ) );
		}

		$ok = Ledger::insert_nights( $unit_id, $nights, 'hold', 'direct', (int) $reservation['id'], $expires_at, $token );
		if ( ! $ok ) {
			return new \WP_Error( 'rh_lock_failed', __( 'Could not lock inventory. Please try again.', 'rentbyhosting' ), array( 'status' => 409 ) );
		}

		return true;
	}

	/**
	 * Whether another booking already occupies any night on this unit.
	 *
	 * @param int      $unit_id         Unit ID.
	 * @param string[] $nights          Night dates.
	 * @param int      $reservation_id  Reservation being restored.
	 * @return bool
	 */
	private static function unit_nights_taken( int $unit_id, array $nights, int $reservation_id ): bool {
		global $wpdb;

		$ledger   = Schema::table( 'ledger' );
		$now      = current_time( 'mysql' );
		$night_ph = implode( ',', array_fill( 0, count( $nights ), '%s' ) );
		$sql      = $wpdb->prepare(
			"SELECT COUNT(*) FROM {$ledger}
			WHERE unit_id = %d
			AND stay_date IN ({$night_ph})
			AND (reservation_id IS NULL OR reservation_id <> %d)
			AND status IN ('booked','hold','blocked')
			AND (status <> 'hold' OR expires_at IS NULL OR expires_at > %s)",
			array_merge( array( $unit_id ), $nights, array( $reservation_id, $now ) )
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return (int) $wpdb->get_var( $sql ) > 0; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Drop an unpaid pending reservation after a checkout payment error.
	 *
	 * @param int $reservation_id Reservation ID.
	 * @return true|\WP_Error
	 */
	public static function discard_unpaid( int $reservation_id ) {
		$row = Store::get( $reservation_id );
		if ( ! $row ) {
			return true;
		}
		if ( 'pending' !== $row['status'] || (float) ( $row['amount_paid'] ?? 0 ) > 0 || self::is_reopened( $row ) ) {
			return new \WP_Error( 'rh_keep', __( 'This reservation cannot be discarded.', 'rentbyhosting' ) );
		}

		return self::delete( $reservation_id );
	}

	/**
	 * Permanently delete a reservation and free its inventory.
	 *
	 * @param int $reservation_id Reservation ID.
	 * @return true|\WP_Error
	 */
	public static function delete( int $reservation_id ) {
		$row = Store::get( $reservation_id );
		if ( ! $row ) {
			return new \WP_Error( 'rh_missing', __( 'Reservation not found.', 'rentbyhosting' ) );
		}

		Ledger::release_reservation( $reservation_id );
		if ( ! Store::delete( $reservation_id ) ) {
			return new \WP_Error( 'rh_delete_failed', __( 'Could not delete the reservation.', 'rentbyhosting' ) );
		}

		return true;
	}

	/**
	 * Assign the condo unit under a transaction lock.
	 *
	 * @param int      $accommodation_id Condo ID.
	 * @param string[] $nights           Nights.
	 * @param string   $hold_token       Token.
	 * @param string   $expires_at       Local expiry.
	 * @return array|\WP_Error
	 */
	private static function assign_unit_atomically( int $accommodation_id, array $nights, string $hold_token, string $expires_at ) {
		global $wpdb;

		$unit_ids = CondoUnit::inventory_ids( $accommodation_id, true );
		if ( empty( $unit_ids ) ) {
			return new \WP_Error( 'rh_no_units', __( 'This condo unit is not available for booking.', 'rentbyhosting' ), array( 'status' => 409 ) );
		}

		$ledger = Schema::table( 'ledger' );
		$now    = current_time( 'mysql' );
		$night_ph = implode( ',', array_fill( 0, count( $nights ), '%s' ) );

		$wpdb->query( 'START TRANSACTION' );

		$occupied = array();
		$unit_in  = implode( ',', array_map( 'intval', $unit_ids ) );
		$sql      = $wpdb->prepare(
			"SELECT DISTINCT unit_id FROM {$ledger}
			WHERE unit_id IN ({$unit_in})
			AND stay_date IN ({$night_ph})
			AND status IN ('booked','hold','blocked')
			AND (status <> 'hold' OR expires_at IS NULL OR expires_at > %s)
			FOR UPDATE",
			array_merge( $nights, array( $now ) )
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$occupied = array_map( 'intval', (array) $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$free     = array_values( array_diff( $unit_ids, $occupied ) );

		if ( empty( $free ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'rh_sold_out', __( 'That stay is no longer available. Please search again.', 'rentbyhosting' ), array( 'status' => 409 ) );
		}

		$unit_id = (int) $free[0];
		$ok      = Ledger::insert_nights( $unit_id, $nights, 'hold', 'direct', null, $expires_at, $hold_token );

		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return new \WP_Error( 'rh_lock_failed', __( 'Could not lock inventory. Please try again.', 'rentbyhosting' ), array( 'status' => 409 ) );
		}

		$wpdb->query( 'COMMIT' );

		return array(
			'unit_id' => $unit_id,
		);
	}

	/**
	 * Stamp reservation ID onto hold rows.
	 *
	 * @param int      $unit_id         Unit.
	 * @param string[] $nights          Nights.
	 * @param int      $reservation_id  Reservation.
	 * @param string   $token           Hold token stored as external_uid during insert.
	 */
	private static function attach_hold_to_reservation( int $unit_id, array $nights, int $reservation_id, string $token ): void {
		global $wpdb;
		$table = Schema::table( 'ledger' );
		foreach ( $nights as $night ) {
			$wpdb->update(
				$table,
				array(
					'reservation_id' => $reservation_id,
					'external_uid'   => $token,
				),
				array(
					'unit_id'   => $unit_id,
					'stay_date' => $night,
					'status'    => 'hold',
				),
				array( '%d', '%s' ),
				array( '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Release a hold by token if reservation insert failed.
	 *
	 * @param string $token Token.
	 */
	private static function release_hold_by_token( string $token ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'ledger' ), array( 'external_uid' => $token ), array( '%s' ) );
	}

	/**
	 * Tax amount for a quote line.
	 *
	 * @param array  $quote Quote.
	 * @param string $key   base|state|county|city.
	 * @return float
	 */
	private static function tax_amount( array $quote, string $key ): float {
		foreach ( (array) ( $quote['taxes'] ?? array() ) as $line ) {
			if ( ( $line['key'] ?? '' ) === $key ) {
				return (float) ( $line['amount'] ?? 0 );
			}
		}
		return 0.0;
	}

	/**
	 * Tax rate for a quote line.
	 *
	 * @param array  $quote Quote.
	 * @param string $key   base|state|county|city.
	 * @return float
	 */
	private static function tax_rate( array $quote, string $key ): float {
		foreach ( (array) ( $quote['taxes'] ?? array() ) as $line ) {
			if ( ( $line['key'] ?? '' ) === $key ) {
				return (float) ( $line['rate'] ?? 0 );
			}
		}
		return 0.0;
	}
}
