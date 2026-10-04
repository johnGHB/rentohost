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

	/**
	 * Register return handler.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'handle_return' ) );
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
		$cancel = add_query_arg( 'rh_cancel', $reservation['code'], wp_get_referer() ?: home_url( '/' ) );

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

		return array(
			'redirect' => $host . '?' . http_build_query( $fields ),
			'action'   => $host,
			'fields'   => $fields,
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
