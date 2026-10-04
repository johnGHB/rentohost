<?php
/**
 * Reservation lifecycle hooks.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Booking;

defined( 'ABSPATH' ) || exit;

/**
 * Class Reservations
 */
class Reservations {

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'rh_reservation_created', array( __CLASS__, 'maybe_skip' ), 1 );
	}

	/**
	 * Placeholder to keep the service bootable; mailer listens on the same hooks.
	 *
	 * @param array $reservation Reservation.
	 */
	public static function maybe_skip( array $reservation ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
	}
}
