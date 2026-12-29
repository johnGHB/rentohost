<?php
/**
 * PayPal Standard (HTML redirect + IPN).
 *
 * @package RentByHosting
 */

namespace RentByHosting\Payments;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Booking\Engine as BookingEngine;
use RentByHosting\Booking\Store;
use RentByHosting\Settings;

/**
 * Class PayPal
 */
class PayPal {

	public const FEE_NAME = 'PayPal transaction fee';

	/**
	 * Register return handler.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'handle_return' ) );
	}

	/**
	 * Configured PayPal transaction fee percent.
	 *
	 * @return float
	 */
	public static function fee_percent(): float {
		return max( 0, min( 100, round( (float) Settings::get( 'paypal_fee_percent', 3 ), 4 ) ) );
	}

	/**
	 * Whether the reservation already includes the PayPal fee line.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function has_fee( array $reservation ): bool {
		foreach ( (array) ( $reservation['items'] ?? array() ) as $item ) {
			if ( self::FEE_NAME === (string) ( $item['name'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Add the PayPal transaction fee to a pending reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return array
	 */
	public static function apply_fee( array $reservation ): array {
		$reservation = Venmo::remove_fee( Stripe::remove_fee( $reservation ) );
		if ( self::has_fee( $reservation ) ) {
			return $reservation;
		}

		$percent = self::fee_percent();
		$fee     = round( (float) $reservation['amount_due'] * ( $percent / 100 ), 2 );
		if ( $percent <= 0 || $fee <= 0 ) {
			return $reservation;
		}

		Store::add_item(
			(int) $reservation['id'],
			array(
				'fee_id' => 0,
				'name'   => self::FEE_NAME,
				'amount' => $fee,
				'qty'    => 1,
			)
		);
		Store::update_totals(
			(int) $reservation['id'],
			array(
				'fees_total'  => round( (float) $reservation['fees_total'] + $fee, 2 ),
				'grand_total' => round( (float) $reservation['grand_total'] + $fee, 2 ),
				'amount_due'  => round( (float) $reservation['amount_due'] + $fee, 2 ),
			)
		);

		$updated = Store::get( (int) $reservation['id'] );
		return $updated ? $updated : $reservation;
	}

	/**
	 * Remove the PayPal transaction fee from a pending reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return array
	 */
	public static function remove_fee( array $reservation ): array {
		if ( ! self::has_fee( $reservation ) ) {
			return $reservation;
		}

		$fee = Store::remove_item_named( (int) $reservation['id'], self::FEE_NAME );
		Store::update_totals(
			(int) $reservation['id'],
			array(
				'fees_total'  => max( 0, round( (float) $reservation['fees_total'] - $fee, 2 ) ),
				'grand_total' => max( 0, round( (float) $reservation['grand_total'] - $fee, 2 ) ),
				'amount_due'  => max( 0, round( (float) $reservation['amount_due'] - $fee, 2 ) ),
			)
		);

		$updated = Store::get( (int) $reservation['id'] );
		return $updated ? $updated : $reservation;
	}

	/**
	 * Quote totals for checkout after a PayPal fee change.
	 *
	 * @param array $reservation Reservation.
	 * @return array<string, mixed>
	 */
	public static function quote_from_reservation( array $reservation ): array {
		$fees = array();
		foreach ( (array) ( $reservation['items'] ?? array() ) as $item ) {
			$name   = (string) ( $item['name'] ?? '' );
			$fees[] = array(
				'name'        => $name,
				'amount'      => (float) ( $item['amount'] ?? 0 ),
				'required'    => true,
				'calculation' => 'fixed',
				'paypal_fee'  => self::FEE_NAME === $name,
				'stripe_fee'  => Stripe::FEE_NAME === $name,
				'venmo_fee'   => Venmo::FEE_NAME === $name,
			);
		}

		return array(
			'subtotal'        => (float) $reservation['subtotal'],
			'coupon_code'         => (string) ( $reservation['coupon_code'] ?? '' ),
			'coupon_discount'     => (float) ( $reservation['coupon_discount'] ?? 0 ),
			'promotion_percent'   => (float) ( $reservation['promotion_percent'] ?? 0 ),
			'promotion_discount'  => (float) ( $reservation['promotion_discount'] ?? 0 ),
			'fees'            => $fees,
			'fees_total'      => (float) $reservation['fees_total'],
			'taxes'           => $reservation['taxes'] ?? array(),
			'tax_total'       => (float) $reservation['tax_total'],
			'grand_total'     => (float) $reservation['grand_total'],
			'amount_due'      => (float) $reservation['amount_due'],
		);
	}

	/**
	 * Build a PayPal Standard redirect URL / form payload.
	 *
	 * @param array $reservation Reservation.
	 * @return array|\WP_Error
	 */
	public static function create_order( array $reservation ) {
		$email = (string) Settings::get( 'paypal_email', '' );
		if ( ! Settings::get( 'paypal_enabled' ) || ! is_email( $email ) ) {
			return new \WP_Error( 'rh_paypal', __( 'PayPal is not configured.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$host = Settings::get( 'paypal_sandbox' ) ? 'https://www.sandbox.paypal.com/cgi-bin/webscr' : 'https://www.paypal.com/cgi-bin/webscr';
		$notify = rest_url( 'rentbyhosting/v1/webhooks/paypal' );
		$return = add_query_arg(
			array(
				'rh_confirmation' => '1',
				'rh_pay'          => 'paypal',
				'rh_code'         => $reservation['code'],
			),
			home_url( '/' )
		);
		$cancel = BookingEngine::payment_cancel_url( $reservation );

		$reservation = self::apply_fee( $reservation );
		Store::update_gateway( (int) $reservation['id'], 'paypal', $reservation['code'] );

		$fields = array(
			'cmd'           => '_xclick',
			'business'      => $email,
			'item_name'     => sprintf(
				/* translators: 1: accommodation, 2: code */
				__( 'Reservation %2$s — %1$s', 'rentbyhosting' ),
				$reservation['accommodation_title'],
				$reservation['code']
			),
			'amount'        => number_format( (float) $reservation['amount_due'], 2, '.', '' ),
			'currency_code' => $reservation['currency'],
			'invoice'       => $reservation['code'],
			'custom'        => (string) $reservation['id'],
			'notify_url'    => $notify,
			'return'        => $return,
			'cancel_return' => $cancel,
			'no_shipping'   => 1,
			'rm'            => 2,
		);
		$fields = array_merge( $fields, self::guest_fields( $reservation ) );

		return array(
			'redirect' => $host . '?' . http_build_query( $fields ),
			'action'   => $host,
			'fields'   => $fields,
		);
	}

	/**
	 * Prefill PayPal Checkout with the reservation guest details.
	 *
	 * PayPal Standard has no Customers API. These fields send the name, email,
	 * and phone already collected on the reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return array<string, string>
	 */
	public static function guest_fields( array $reservation ): array {
		$fields = array();
		$name   = trim( sanitize_text_field( (string) ( $reservation['guest_name'] ?? '' ) ) );
		$parts  = preg_split( '/\s+/', $name, 2 ) ?: array();
		$first  = substr( (string) ( $parts[0] ?? '' ), 0, 32 );
		$last   = substr( (string) ( $parts[1] ?? $first ), 0, 64 );
		if ( '' !== $first ) {
			$fields['first_name'] = $first;
		}
		if ( '' !== $last ) {
			$fields['last_name'] = $last;
		}

		$email = sanitize_email( (string) ( $reservation['guest_email'] ?? '' ) );
		if ( is_email( $email ) ) {
			$fields['email'] = $email;
		}

		return array_merge( $fields, self::phone_fields( (string) ( $reservation['guest_phone'] ?? '' ) ) );
	}

	/**
	 * Split a guest phone into PayPal Standard night_phone fields.
	 *
	 * @param string $phone Guest phone.
	 * @return array<string, string>
	 */
	private static function phone_fields( string $phone ): array {
		$digits = preg_replace( '/\D+/', '', $phone ) ?: '';
		if ( '' === $digits ) {
			return array();
		}
		if ( 11 === strlen( $digits ) && '1' === $digits[0] ) {
			$digits = substr( $digits, 1 );
		}
		if ( 10 === strlen( $digits ) ) {
			return array(
				'night_phone_a' => substr( $digits, 0, 3 ),
				'night_phone_b' => substr( $digits, 3, 3 ),
				'night_phone_c' => substr( $digits, 6, 4 ),
			);
		}
		if ( 7 === strlen( $digits ) ) {
			return array(
				'night_phone_b' => substr( $digits, 0, 3 ),
				'night_phone_c' => substr( $digits, 3, 4 ),
			);
		}

		return array(
			'night_phone_b' => substr( $digits, 0, 25 ),
		);
	}

	/**
	 * Instant Payment Notification listener.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function ipn( \WP_REST_Request $request ) {
		$params = $request->get_body_params();
		if ( empty( $params ) ) {
			$params = $request->get_json_params();
		}
		if ( empty( $params ) ) {
			parse_str( $request->get_body(), $params );
		}

		$verified = self::verify_ipn( $params );
		if ( ! $verified ) {
			return new \WP_Error( 'rh_ipn', __( 'PayPal IPN verification failed.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$status  = strtolower( sanitize_text_field( $params['payment_status'] ?? '' ) );
		$code    = sanitize_text_field( $params['invoice'] ?? '' );
		$id      = (int) ( $params['custom'] ?? 0 );
		$txn     = sanitize_text_field( $params['txn_id'] ?? '' );
		$receiver = sanitize_email( $params['receiver_email'] ?? '' );
		$expected = (string) Settings::get( 'paypal_email', '' );

		if ( $expected && strcasecmp( $receiver, $expected ) !== 0 ) {
			return new \WP_Error( 'rh_ipn_email', __( 'PayPal receiver mismatch.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$row = $id ? Store::get( $id ) : ( $code ? Store::get_by_code( $code ) : null );
		if ( ! $row ) {
			return rest_ensure_response( array( 'ignored' => true ) );
		}

		if ( in_array( $status, array( 'completed', 'processed' ), true ) ) {
			$paid = isset( $params['mc_gross'] ) ? (float) $params['mc_gross'] : (float) $row['amount_due'];
			BookingEngine::confirm( (int) $row['id'], 'paypal', $txn, $paid );
		}

		return rest_ensure_response( array( 'received' => true ) );
	}

	/**
	 * Browser return from PayPal.
	 */
	public static function handle_return(): void {
		if ( empty( $_GET['rh_pay'] ) || 'paypal' !== sanitize_key( wp_unslash( $_GET['rh_pay'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$code = sanitize_text_field( wp_unslash( $_GET['rh_code'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$row  = $code ? Store::get_by_code( $code ) : null;
		if ( $row && 'pending' === $row['status'] ) {
			BookingEngine::confirm( (int) $row['id'], 'paypal', (string) $row['gateway_ref'] );
		}
	}

	/**
	 * Post IPN payload back to PayPal for verification.
	 *
	 * @param array $params IPN params.
	 * @return bool
	 */
	private static function verify_ipn( array $params ): bool {
		if ( empty( $params ) ) {
			return false;
		}
		$host = Settings::get( 'paypal_sandbox' ) ? 'https://ipnpb.sandbox.paypal.com/cgi-bin/webscr' : 'https://ipnpb.paypal.com/cgi-bin/webscr';
		$body = array_merge( array( 'cmd' => '_notify-validate' ), $params );
		$res  = wp_remote_post(
			$host,
			array(
				'body'      => $body,
				'timeout'   => 20,
				'sslverify' => true,
			)
		);
		if ( is_wp_error( $res ) ) {
			return false;
		}
		return 'VERIFIED' === strtoupper( trim( (string) wp_remote_retrieve_body( $res ) ) );
	}
}
