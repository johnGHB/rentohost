<?php
/**
 * Zelle manual payment instructions.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Payments;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Availability\Ledger;
use RentByHosting\Booking\Store;
use RentByHosting\Settings;

/**
 * Class Zelle
 */
class Zelle {

	/**
	 * Record a pending Zelle payment and return guest instructions.
	 *
	 * @param array $reservation Reservation.
	 * @return array|\WP_Error
	 */
	public static function instructions( array $reservation ) {
		$identity = trim( (string) Settings::get( 'zelle_identity', '' ) );
		if ( '' === $identity ) {
			return new \WP_Error( 'rh_zelle', __( 'Zelle identity has not been set.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		Store::update_gateway( (int) $reservation['id'], 'zelle', (string) $reservation['code'] );
		Ledger::keep_hold( (int) $reservation['id'] );

		return array(
			'method'     => 'zelle',
			'identity'   => $identity,
			'amount_due' => (float) $reservation['amount_due'],
			'code'       => (string) $reservation['code'],
		);
	}
}
