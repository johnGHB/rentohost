<?php
/**
 * Remember the last condo unit viewed on an admin screen.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class UnitMemory
 */
class UnitMemory {

	public const MONTH_CALENDAR = 'rh_last_month_calendar_unit';
	public const PRICING        = 'rh_last_pricing_unit';

	/**
	 * Resolve the unit for a screen, preferring the request and then the last viewed unit.
	 *
	 * @param array<int, object> $units    Condo units.
	 * @param string             $meta_key User meta key for this screen.
	 * @return int
	 */
	public static function resolve( array $units, string $meta_key ): int {
		$ids = array();
		foreach ( $units as $unit ) {
			$ids[] = (int) $unit->ID;
		}

		$requested = isset( $_GET['accommodation_id'] ) ? (int) $_GET['accommodation_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $requested && in_array( $requested, $ids, true ) ) {
			self::remember( $meta_key, $requested );
			return $requested;
		}

		$user_id = get_current_user_id();
		$saved   = $user_id ? (int) get_user_meta( $user_id, $meta_key, true ) : 0;
		if ( $saved && in_array( $saved, $ids, true ) ) {
			return $saved;
		}

		$fallback = (int) ( $ids[0] ?? 0 );
		if ( $fallback ) {
			self::remember( $meta_key, $fallback );
		}
		return $fallback;
	}

	/**
	 * Store the last viewed unit for the current user.
	 *
	 * @param string $meta_key User meta key.
	 * @param int    $unit_id  Condo unit ID.
	 */
	private static function remember( string $meta_key, int $unit_id ): void {
		$user_id = get_current_user_id();
		if ( $user_id && $unit_id ) {
			update_user_meta( $user_id, $meta_key, $unit_id );
		}
	}
}
