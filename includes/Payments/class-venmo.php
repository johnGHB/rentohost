<?php
/**
 * Venmo payment handoff. Venmo does not report payments, so an admin confirms them.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Payments;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Availability\Ledger;
use RentByHosting\Booking\Engine as BookingEngine;
use RentByHosting\Booking\Store;
use RentByHosting\Settings;

/**
 * Class Venmo
 */
class Venmo {

	public const FEE_NAME = 'Venmo transaction fee';

	/**
	 * Gateway reference prefix once the guest reports sending the payment.
	 */
	private const SENT_PREFIX = 'guest reported sent ';

	/**
	 * Register return and handoff handlers.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'handle_request' ) );
	}

	/**
	 * Configured Venmo transaction fee percent.
	 *
	 * @return float
	 */
	public static function fee_percent(): float {
		return max( 0, min( 100, round( (float) Settings::get( 'venmo_fee_percent', 3 ), 4 ) ) );
	}

	/**
	 * Whether the reservation already includes the Venmo fee line.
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
	 * Add the Venmo transaction fee to a pending reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return array
	 */
	public static function apply_fee( array $reservation ): array {
		$reservation = Stripe::remove_fee( PayPal::remove_fee( $reservation ) );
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
	 * Remove the Venmo transaction fee from a pending reservation.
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
	 * Saved Venmo ID, without a leading @.
	 *
	 * @return string
	 */
	public static function identity(): string {
		return self::sanitize_identity( (string) Settings::get( 'venmo_id', '' ) );
	}

	/**
	 * Saved Venmo ID as shown to guests.
	 *
	 * @return string
	 */
	public static function display_identity(): string {
		$id = self::identity();
		return ( '' === $id || is_email( $id ) || preg_match( '/^\d{10,}$/', $id ) ) ? $id : '@' . $id;
	}

	/**
	 * Normalize a Venmo username, email, phone, or profile URL.
	 *
	 * @param mixed $value Raw Venmo ID.
	 * @return string
	 */
	public static function sanitize_identity( $value ): string {
		$id = trim( sanitize_text_field( (string) $value ) );
		if ( '' === $id ) {
			return '';
		}

		if ( preg_match( '#(?:https?://)?(?:www\.)?(?:account\.)?venmo\.com/#i', $id ) ) {
			$url = $id;
			if ( ! preg_match( '#^https?://#i', $url ) ) {
				$url = 'https://' . ltrim( $url, '/' );
			}
			$parts = wp_parse_url( $url );
			if ( ! empty( $parts['query'] ) ) {
				$query = array();
				parse_str( (string) $parts['query'], $query );
				if ( ! empty( $query['recipients'] ) ) {
					$id = (string) $query['recipients'];
				}
			}
			if ( $id === trim( sanitize_text_field( (string) $value ) ) && ! empty( $parts['path'] ) ) {
				$segments = array_values( array_filter( explode( '/', trim( (string) $parts['path'], '/' ) ) ) );
				if ( $segments ) {
					$last = (string) end( $segments );
					if ( 'u' === strtolower( (string) ( $segments[0] ?? '' ) ) && ! empty( $segments[1] ) ) {
						$id = (string) $segments[1];
					} elseif ( ! in_array( strtolower( $last ), array( 'pay', 'payment-link', 'u', 'account', 'code' ), true ) ) {
						$id = $last;
					}
				}
			}
			$id = trim( $id );
		}

		$id = ltrim( $id, '@' );
		$id = trim( $id );

		if ( is_email( $id ) ) {
			return $id;
		}

		$digits = preg_replace( '/\D+/', '', $id );
		if ( is_string( $digits ) && strlen( $digits ) >= 10 && preg_match( '/^[+\d\s().-]+$/', $id ) ) {
			return $digits;
		}

		// Venmo usernames cannot contain dots. A website-style suffix such as .com is not part of the handle.
		if ( preg_match( '/^([A-Za-z0-9_-]{5,30})\.[A-Za-z]{2,}$/', $id, $matches ) ) {
			$id = $matches[1];
		}

		$id = preg_replace( '/[^A-Za-z0-9_-]/', '', $id );
		return is_string( $id ) ? $id : '';
	}

	/**
	 * Whether the current request is the Venmo handoff or return page.
	 *
	 * @return bool
	 */
	public static function is_handoff_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return ! empty( $_GET['rh_venmo'] );
	}

	/**
	 * Start a Venmo payment and return the handoff URL.
	 *
	 * @param array $reservation Reservation.
	 * @return array|\WP_Error
	 */
	public static function create_order( array $reservation ) {
		$identity = self::identity();
		if ( '' === $identity ) {
			return new \WP_Error( 'rh_venmo', __( 'Venmo ID has not been set.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$reservation = self::apply_fee( $reservation );
		if ( ! self::is_reported( $reservation ) ) {
			Store::update_gateway( (int) $reservation['id'], 'venmo', (string) $reservation['code'] );
		}
		Ledger::keep_hold( (int) $reservation['id'] );

		return array(
			'redirect' => self::handoff_url( $reservation ),
			'method'   => 'venmo',
		);
	}

	/**
	 * Venmo payment website URL for this reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return string
	 */
	public static function payment_url( array $reservation ): string {
		$note = sprintf(
			/* translators: %s: reservation code */
			__( 'Reservation %s', 'rentbyhosting' ),
			(string) $reservation['code']
		);

		return add_query_arg(
			array(
				'txn'        => 'pay',
				'recipients' => self::identity(),
				'amount'     => number_format( (float) $reservation['amount_due'], 2, '.', '' ),
				'note'       => $note,
			),
			'https://account.venmo.com/payment-link'
		);
	}

	/**
	 * Site URL that sends the guest to Venmo and receives the return.
	 *
	 * @param array $reservation Reservation.
	 * @return string
	 */
	public static function handoff_url( array $reservation ): string {
		return add_query_arg(
			array(
				'rh_venmo' => (string) ( $reservation['code'] ?? '' ),
				'rh_token' => (string) ( $reservation['hold_token'] ?? '' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * URL the guest opens after sending the Venmo payment.
	 *
	 * @param array $reservation Reservation.
	 * @return string
	 */
	public static function success_url( array $reservation ): string {
		return add_query_arg(
			array(
				'rh_confirmation' => '1',
				'rh_pay'          => 'venmo',
				'rh_code'         => (string) ( $reservation['code'] ?? '' ),
				'rh_token'        => (string) ( $reservation['hold_token'] ?? '' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * URL used when Venmo payment is unsuccessful.
	 *
	 * @param array $reservation Reservation.
	 * @return string
	 */
	public static function cancel_url( array $reservation ): string {
		return add_query_arg(
			array(
				'rh_venmo_cancel' => (string) ( $reservation['code'] ?? '' ),
				'rh_token'        => (string) ( $reservation['hold_token'] ?? '' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Handle the guest reporting a sent or unsuccessful Venmo payment.
	 */
	public static function handle_request(): void {
		if ( ! empty( $_GET['rh_venmo_cancel'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$code  = sanitize_text_field( wp_unslash( $_GET['rh_venmo_cancel'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token = sanitize_text_field( wp_unslash( $_GET['rh_token'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::cancel_unsuccessful( $code, $token );
			wp_safe_redirect(
				add_query_arg(
					array(
						'rh_confirmation' => '1',
						'rh_code'         => $code,
					),
					home_url( '/' )
				)
			);
			exit;
		}

		if ( ! empty( $_GET['rh_pay'] ) && ! empty( $_GET['rh_token'] ) && 'venmo' === sanitize_key( wp_unslash( $_GET['rh_pay'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$code  = sanitize_text_field( wp_unslash( $_GET['rh_code'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token = sanitize_text_field( wp_unslash( $_GET['rh_token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::report_sent( $code, $token );
			wp_safe_redirect( remove_query_arg( 'rh_token' ) );
			exit;
		}
	}

	/**
	 * Record that the guest says the payment was sent. The reservation stays pending.
	 *
	 * @param string $code  Reservation code.
	 * @param string $token Hold token.
	 */
	public static function report_sent( string $code, string $token ): void {
		$row = $code ? Store::get_by_code( $code ) : null;
		if ( ! $row || ! self::is_waiting( $row ) || self::is_reported( $row ) ) {
			return;
		}
		$expected = (string) ( $row['hold_token'] ?? '' );
		if ( '' === $expected || ! hash_equals( $expected, $token ) ) {
			return;
		}

		Store::update_gateway( (int) $row['id'], 'venmo', self::SENT_PREFIX . $row['code'] );
		$updated = Store::get( (int) $row['id'] );
		if ( $updated ) {
			do_action( 'rh_venmo_payment_reported', $updated );
		}
	}

	/**
	 * Whether this is a pending Venmo reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function is_waiting( array $reservation ): bool {
		return 'pending' === ( $reservation['status'] ?? '' ) && 'venmo' === (string) ( $reservation['gateway'] ?? '' );
	}

	/**
	 * Whether the guest reported sending the Venmo payment.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function is_reported( array $reservation ): bool {
		return self::is_waiting( $reservation ) && 0 === strpos( (string) ( $reservation['gateway_ref'] ?? '' ), self::SENT_PREFIX );
	}

	/**
	 * Cancel a pending Venmo reservation after an unsuccessful payment.
	 *
	 * @param string $code  Reservation code.
	 * @param string $token Hold token.
	 * @return array|\WP_Error|true
	 */
	public static function cancel_unsuccessful( string $code, string $token ) {
		$row = $code ? Store::get_by_code( $code ) : null;
		if ( ! $row ) {
			return true;
		}
		if ( 'pending' !== ( $row['status'] ?? '' ) || 'venmo' !== (string) ( $row['gateway'] ?? '' ) ) {
			return new \WP_Error( 'rh_keep', __( 'This reservation cannot be cancelled.', 'rentbyhosting' ) );
		}

		$expected = (string) ( $row['hold_token'] ?? '' );
		if ( '' === $expected || ! hash_equals( $expected, $token ) ) {
			return new \WP_Error( 'rh_keep', __( 'This reservation cannot be cancelled.', 'rentbyhosting' ) );
		}

		return BookingEngine::cancel_unpaid( (int) $row['id'] );
	}

	/**
	 * Pending Venmo reservation for the handoff page, or null.
	 *
	 * @return array|null
	 */
	public static function handoff_reservation(): ?array {
		if ( ! self::is_handoff_request() ) {
			return null;
		}

		$code  = sanitize_text_field( wp_unslash( $_GET['rh_venmo'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = sanitize_text_field( wp_unslash( $_GET['rh_token'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$row   = $code ? Store::get_by_code( $code ) : null;
		if ( ! $row || ! self::is_waiting( $row ) ) {
			return null;
		}

		$expected = (string) ( $row['hold_token'] ?? '' );
		if ( '' === $expected || ! hash_equals( $expected, $token ) ) {
			return null;
		}

		return $row;
	}
}
