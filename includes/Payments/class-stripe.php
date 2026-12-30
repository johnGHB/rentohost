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
		$reservation = Venmo::remove_fee( PayPal::remove_fee( $reservation ) );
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
		) . '&rh_session={CHECKOUT_SESSION_ID}';
		$cancel = BookingEngine::payment_cancel_url( $reservation );

		$customer_id = self::ensure_customer( $reservation );
		if ( is_wp_error( $customer_id ) ) {
			return $customer_id;
		}

		$body = array(
			'mode'                             => 'payment',
			'success_url'                      => $success,
			'cancel_url'                       => $cancel,
			'client_reference_id'              => $reservation['code'],
			'customer'                         => $customer_id,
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

		$data = self::request( 'POST', 'checkout/sessions', $body );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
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
	 * Stripe webhook receiver. Only signed events are accepted.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function webhook( \WP_REST_Request $request ) {
		$payload    = (string) $request->get_body();
		$sig_header = (string) $request->get_header( 'stripe-signature' );
		$secret     = trim( (string) Settings::get( 'stripe_whsec', '' ) );

		if ( '' === $secret || '' === $sig_header || ! self::verify_signature( $payload, $sig_header, $secret ) ) {
			return new \WP_Error( 'rh_sig', __( 'Invalid Stripe signature.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$event = json_decode( $payload, true );
		$type  = $event['type'] ?? '';
		$obj   = $event['data']['object'] ?? array();

		if ( in_array( $type, array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) && is_array( $obj ) ) {
			$code = sanitize_text_field( (string) ( $obj['client_reference_id'] ?? ( $obj['metadata']['code'] ?? '' ) ) );
			$row  = $code ? Store::get_by_code( $code ) : null;
			if ( $row ) {
				self::settle_session( $row, $obj );
			}
		}

		return rest_ensure_response( array( 'received' => true ) );
	}

	/**
	 * Browser return from Stripe Checkout. Confirms only after Stripe reports the session paid.
	 */
	public static function handle_return(): void {
		if ( empty( $_GET['rh_pay'] ) || 'stripe' !== sanitize_key( wp_unslash( $_GET['rh_pay'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$code = sanitize_text_field( wp_unslash( $_GET['rh_code'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$row  = $code ? Store::get_by_code( $code ) : null;
		if ( ! $row || ! BookingEngine::awaits_payment( $row ) ) {
			return;
		}

		$session_id = sanitize_text_field( wp_unslash( $_GET['rh_session'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $session_id && 'stripe' === (string) ( $row['gateway'] ?? '' ) ) {
			$session_id = (string) ( $row['gateway_ref'] ?? '' );
		}
		if ( ! preg_match( '/^cs_[A-Za-z0-9_]+$/', $session_id ) ) {
			return;
		}

		$session = self::request( 'GET', 'checkout/sessions/' . $session_id );
		if ( ! is_wp_error( $session ) ) {
			self::settle_session( $row, $session );
		}
	}

	/**
	 * Confirm a reservation when its Stripe Checkout session is paid.
	 *
	 * @param array $row     Reservation.
	 * @param array $session Stripe Checkout session.
	 */
	private static function settle_session( array $row, array $session ): void {
		$code = (string) ( $session['client_reference_id'] ?? ( $session['metadata']['code'] ?? '' ) );
		if ( (string) $row['code'] !== $code || 'paid' !== ( $session['payment_status'] ?? '' ) || ! BookingEngine::awaits_payment( $row ) ) {
			return;
		}

		$cents    = (int) ( $session['amount_total'] ?? 0 );
		$currency = (string) ( $session['currency'] ?? '' );
		$original = $session['currency_conversion'] ?? array();
		if ( ! empty( $original['source_currency'] ) && isset( $original['amount_total'] ) ) {
			$cents    = (int) $original['amount_total'];
			$currency = (string) $original['source_currency'];
		}
		if ( $cents <= 0 ) {
			return;
		}

		if ( PayPal::has_fee( $row ) || Venmo::has_fee( $row ) ) {
			$row = self::apply_fee( $row );
		}
		BookingEngine::confirm_verified_payment( $row, 'stripe', sanitize_text_field( (string) ( $session['id'] ?? '' ) ), $cents / 100, $currency, max( 0.5, (float) $row['amount_due'] ) );
	}

	/**
	 * Create or update a Stripe Customer from the reservation guest details.
	 *
	 * @param array $reservation Reservation.
	 * @return string|\WP_Error Customer ID.
	 */
	public static function ensure_customer( array $reservation ) {
		$email = sanitize_email( (string) ( $reservation['guest_email'] ?? '' ) );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'rh_stripe', __( 'A valid guest email is required for Stripe.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$name    = sanitize_text_field( (string) ( $reservation['guest_name'] ?? '' ) );
		$phone   = self::customer_phone( (string) ( $reservation['guest_phone'] ?? '' ) );
		$user_id = (int) ( $reservation['user_id'] ?? 0 );
		$fields  = array(
			'email' => $email,
		);
		if ( '' !== $name ) {
			$fields['name'] = $name;
		}
		if ( '' !== $phone ) {
			$fields['phone'] = $phone;
		}
		if ( $user_id > 0 ) {
			$fields['metadata[wordpress_user_id]'] = (string) $user_id;
		}
		if ( ! empty( $reservation['code'] ) ) {
			$fields['metadata[reservation_code]'] = sanitize_text_field( (string) $reservation['code'] );
		}

		$customer_id = self::existing_customer_id( $email, $user_id );
		if ( is_wp_error( $customer_id ) ) {
			return $customer_id;
		}

		$saved = $customer_id
			? self::request( 'POST', 'customers/' . rawurlencode( $customer_id ), $fields )
			: self::request( 'POST', 'customers', $fields );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if ( empty( $saved['id'] ) ) {
			return new \WP_Error( 'rh_stripe', __( 'Stripe customer could not be saved.', 'rentbyhosting' ), array( 'status' => 502 ) );
		}

		$customer_id = sanitize_text_field( (string) $saved['id'] );
		if ( $user_id > 0 ) {
			update_user_meta( $user_id, '_rh_stripe_customer_id', $customer_id );
		}

		return $customer_id;
	}

	/**
	 * Find a reusable Stripe Customer ID for this guest.
	 *
	 * @param string $email   Guest email.
	 * @param int    $user_id WordPress user ID.
	 * @return string|\WP_Error
	 */
	private static function existing_customer_id( string $email, int $user_id ) {
		if ( $user_id > 0 ) {
			$stored = sanitize_text_field( (string) get_user_meta( $user_id, '_rh_stripe_customer_id', true ) );
			if ( '' !== $stored ) {
				$existing = self::request( 'GET', 'customers/' . rawurlencode( $stored ) );
				if ( ! is_wp_error( $existing ) && empty( $existing['deleted'] ) && ! empty( $existing['id'] ) ) {
					return sanitize_text_field( (string) $existing['id'] );
				}
			}
		}

		$list = self::request(
			'GET',
			'customers',
			array(
				'email' => $email,
				'limit' => 1,
			)
		);
		if ( is_wp_error( $list ) ) {
			return $list;
		}

		return ! empty( $list['data'][0]['id'] ) ? sanitize_text_field( (string) $list['data'][0]['id'] ) : '';
	}

	/**
	 * Keep a Stripe customer phone within the API length limit.
	 *
	 * @param string $phone Guest phone.
	 * @return string
	 */
	private static function customer_phone( string $phone ): string {
		$phone = trim( sanitize_text_field( $phone ) );
		return substr( $phone, 0, 20 );
	}

	/**
	 * Call the Stripe API.
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Path after /v1/.
	 * @param array  $body   Form fields or query args.
	 * @return array|\WP_Error
	 */
	private static function request( string $method, string $path, array $body = array() ) {
		$secret = (string) Settings::get( 'stripe_sk', '' );
		if ( '' === $secret ) {
			return new \WP_Error( 'rh_stripe', __( 'Stripe is not configured.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$url  = 'https://api.stripe.com/v1/' . ltrim( $path, '/' );
		$args = array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $secret,
			),
			'timeout' => 20,
		);

		if ( 'GET' === $method ) {
			if ( $body ) {
				$url = add_query_arg( $body, $url );
			}
			$response = wp_remote_get( $url, $args );
		} else {
			$args['body'] = $body;
			$response     = wp_remote_post( $url, $args );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'rh_stripe', __( 'Stripe returned an invalid response.', 'rentbyhosting' ), array( 'status' => 502 ) );
		}
		if ( ! empty( $data['error']['message'] ) ) {
			return new \WP_Error( 'rh_stripe', (string) $data['error']['message'], array( 'status' => 502 ) );
		}

		return $data;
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
		$v1        = $parts['v1'] ?? array();
		if ( '' === $timestamp || ! $v1 ) {
			return false;
		}
		if ( abs( time() - (int) $timestamp ) > 300 ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		foreach ( $v1 as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}
		return false;
	}
}
