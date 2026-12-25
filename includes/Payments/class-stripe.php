<?php
/**
 * Stripe Checkout + webhooks (no SDK).
 *
 * @package RentByHosting
 */

namespace RentByHosting\Payments;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Booking\Engine as BookingEngine;
use RentByHosting\Booking\Store;
use RentByHosting\Settings;

/**
 * Class Stripe
 */
class Stripe {

	public const FEE_NAME = 'Stripe transaction fee';

	/**
	 * Register return-page handler.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'handle_return' ) );
	}

	/**
	 * Configured Stripe transaction fee percent.
	 *
	 * @return float
	 */
	public static function fee_percent(): float {
		return max( 0, min( 100, round( (float) Settings::get( 'stripe_fee_percent', 3 ), 4 ) ) );
	}

	/**
	 * Whether the reservation already includes the Stripe fee line.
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
	 * Add the Stripe transaction fee to a pending reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return array
	 */
	public static function apply_fee( array $reservation ): array {
		$reservation = PayPal::remove_fee( $reservation );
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
	 * Remove the Stripe transaction fee from a pending reservation.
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
	 * Create a Checkout Session.
	 *
	 * @param array $reservation Reservation.
	 * @return array|\WP_Error
	 */
	public static function create_session( array $reservation ) {
		$secret = (string) Settings::get( 'stripe_sk', '' );
		if ( ! Settings::get( 'stripe_enabled' ) || '' === $secret ) {
			return new \WP_Error( 'rh_stripe', __( 'Stripe is not configured.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$reservation = self::apply_fee( $reservation );
		$amount      = max( 0.5, (float) $reservation['amount_due'] );
		$currency = strtolower( (string) $reservation['currency'] );
		$success  = add_query_arg(
			array(
				'rh_confirmation' => '1',
				'rh_pay'          => 'stripe',
				'rh_code'         => $reservation['code'],
				'rh_token'        => $reservation['hold_token'],
			),
			home_url( '/' )
		);
		$cancel = add_query_arg( 'rh_cancel', $reservation['code'], wp_get_referer() ?: home_url( '/' ) );

		$body = array(
			'mode'                             => 'payment',
			'success_url'                      => $success,
			'cancel_url'                       => $cancel,
			'client_reference_id'              => $reservation['code'],
			'customer_email'                   => $reservation['guest_email'],
			'metadata[reservation_id]'         => (string) $reservation['id'],
			'metadata[code]'                   => $reservation['code'],
			'line_items[0][quantity]'          => 1,
			'line_items[0][price_data][currency]' => $currency,
			'line_items[0][price_data][unit_amount]' => (int) round( $amount * 100 ),
			'line_items[0][price_data][product_data][name]' => sprintf(
				/* translators: 1: accommodation, 2: booking code */
				__( 'Reservation %2$s — %1$s', 'rentbyhosting' ),
				$reservation['accommodation_title'],
				$reservation['code']
			),
		);

		$response = wp_remote_post(
			'https://api.stripe.com/v1/checkout/sessions',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $secret,
				),
				'body'    => $body,
				'timeout' => 20,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $data['url'] ) ) {
			$message = $data['error']['message'] ?? __( 'Stripe session could not be created.', 'rentbyhosting' );
			return new \WP_Error( 'rh_stripe', $message, array( 'status' => 502 ) );
		}

		Store::update_gateway( (int) $reservation['id'], 'stripe', (string) $data['id'] );

		return array(
			'redirect' => $data['url'],
			'session'  => $data['id'],
		);
	}

	/**
	 * Stripe webhook receiver.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function webhook( \WP_REST_Request $request ) {
		$payload   = $request->get_body();
		$sig_header = $request->get_header( 'stripe-signature' );
		$secret    = (string) Settings::get( 'stripe_whsec', '' );

		if ( $secret && $sig_header && ! self::verify_signature( $payload, $sig_header, $secret ) ) {
			return new \WP_Error( 'rh_sig', __( 'Invalid Stripe signature.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$event = json_decode( $payload, true );
		$type  = $event['type'] ?? '';
		$obj   = $event['data']['object'] ?? array();

		if ( 'checkout.session.completed' === $type || 'payment_intent.succeeded' === $type ) {
			$code = $obj['client_reference_id'] ?? ( $obj['metadata']['code'] ?? '' );
			$row  = $code ? Store::get_by_code( sanitize_text_field( $code ) ) : null;
			if ( ! $row && ! empty( $obj['id'] ) ) {
				$row = Store::get_by_gateway_ref( sanitize_text_field( $obj['id'] ) );
			}
			if ( $row && 'confirmed' !== $row['status'] ) {
				$paid = isset( $obj['amount_total'] ) ? ( (int) $obj['amount_total'] ) / 100 : (float) $row['amount_due'];
				BookingEngine::confirm( (int) $row['id'], 'stripe', sanitize_text_field( $obj['id'] ?? '' ), $paid );
			}
		}

		return rest_ensure_response( array( 'received' => true ) );
	}

	/**
	 * Browser return from Stripe Checkout.
	 */
	public static function handle_return(): void {
		if ( empty( $_GET['rh_pay'] ) || 'stripe' !== sanitize_key( wp_unslash( $_GET['rh_pay'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$code = sanitize_text_field( wp_unslash( $_GET['rh_code'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$row  = $code ? Store::get_by_code( $code ) : null;
		if ( $row && 'pending' === $row['status'] ) {
			BookingEngine::confirm( (int) $row['id'], 'stripe', (string) $row['gateway_ref'] );
		}
	}

	/**
	 * Verify Stripe-Signature header.
	 *
	 * @param string $payload   Raw body.
	 * @param string $header    Signature header.
	 * @param string $secret    Webhook secret.
	 * @return bool
	 */
	private static function verify_signature( string $payload, string $header, string $secret ): bool {
		$parts = array();
		foreach ( explode( ',', $header ) as $item ) {
			$kv = explode( '=', trim( $item ), 2 );
			if ( 2 === count( $kv ) ) {
				$parts[ $kv[0] ][] = $kv[1];
			}
		}
		$timestamp = $parts['t'][0] ?? '';
		$v1        = $parts['v1'][0] ?? '';
		if ( '' === $timestamp || '' === $v1 ) {
			return false;
		}
		if ( abs( time() - (int) $timestamp ) > 300 ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		return hash_equals( $expected, $v1 );
	}
}
