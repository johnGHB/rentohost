<?php
/**
 * Hold expiry cron.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Availability;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Database\Schema;
use RentByHosting\Frontend\Accounts;

/**
 * Class Holds
 */
class Holds {

	/**
	 * Hook cron.
	 */
	public static function register(): void {
		add_action( 'rh_expire_holds', array( __CLASS__, 'expire' ) );
	}

	/**
	 * Expire holds and related pending reservations.
	 */
	public static function expire(): void {
		global $wpdb;

		Ledger::expire_holds();
		Accounts::delete_expired_unconfirmed();

		$table = Schema::table( 'reservations' );
		$now   = current_time( 'mysql' );
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table}
				WHERE status = 'pending'
				AND hold_token <> ''
				AND gateway <> 'zelle'
				AND updated_at < DATE_SUB(%s, INTERVAL 30 MINUTE)",
				$now
			)
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( $ids as $id ) {
			$wpdb->update(
				$table,
				array(
					'status'     => 'expired',
					'updated_at' => $now,
				),
				array( 'id' => (int) $id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			Ledger::release_reservation( (int) $id );
		}
	}
}
