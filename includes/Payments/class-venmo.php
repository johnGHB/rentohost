<?php
/**
 * Venmo payment redirect, return, and unsuccessful cancel.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Payments;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Booking\Engine as BookingEngine;
use RentByHosting\Booking\Store;
use RentByHosting\Settings;

/**
 * Class Venmo
 */
class Venmo {

	/**
	 * Register return and handoff handlers.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'handle_request' ) );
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

		Store::update_gateway( (int) $reservation['id'], 'venmo', (string) $reservation['code'] );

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
	 * Confirmation URL used after a successful Venmo return.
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
	 * Handle Venmo handoff, successful return, and unsuccessful return.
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

		if ( ! empty( $_GET['rh_pay'] ) && 'venmo' === sanitize_key( wp_unslash( $_GET['rh_pay'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$code = sanitize_text_field( wp_unslash( $_GET['rh_code'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$row  = $code ? Store::get_by_code( $code ) : null;
			if ( $row && 'pending' === $row['status'] && 'venmo' === (string) ( $row['gateway'] ?? '' ) ) {
				BookingEngine::confirm( (int) $row['id'], 'venmo', (string) $row['gateway_ref'] );
			}
		}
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

		return BookingEngine::cancel( (int) $row['id'], 'venmo payment unsuccessful', 0, 'admin' );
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
		if ( ! $row || 'pending' !== ( $row['status'] ?? '' ) ) {
			return null;
		}

		$expected = (string) ( $row['hold_token'] ?? '' );
		if ( '' === $expected || ! hash_equals( $expected, $token ) ) {
			return null;
		}

		return $row;
	}
}
