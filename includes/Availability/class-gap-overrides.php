<?php
/**
 * Per-date overrides that allow short reservation gaps to be booked.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Availability;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Database\Schema;
use RentByHosting\Support\Dates;

/**
 * Class GapOverrides
 */
class GapOverrides {

	/**
	 * Overridden stay dates for a unit in a date range, keyed by Y-m-d.
	 *
	 * @param int    $unit_id Unit ID.
	 * @param string $from    Inclusive start.
	 * @param string $to      Inclusive end.
	 * @return array<string, true>
	 */
	public static function map_for( int $unit_id, string $from, string $to ): array {
		global $wpdb;
		if ( $unit_id <= 0 || '' === $from || '' === $to ) {
			return array();
		}

		$table = Schema::table( 'gap_overrides' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT stay_date FROM {$table}
				WHERE unit_id = %d AND stay_date >= %s AND stay_date <= %s",
				$unit_id,
				$from,
				$to
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$map = array();
		foreach ( $rows as $row ) {
			$date = (string) ( $row['stay_date'] ?? '' );
			if ( '' !== $date ) {
				$map[ $date ] = true;
			}
		}
		return $map;
	}

	/**
	 * All overridden stay dates for a unit.
	 *
	 * @param int $unit_id Unit ID.
	 * @return string[]
	 */
	public static function dates_for( int $unit_id ): array {
		global $wpdb;
		if ( $unit_id <= 0 ) {
			return array();
		}

		$table = Schema::table( 'gap_overrides' );
		$rows  = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT stay_date FROM {$table} WHERE unit_id = %d ORDER BY stay_date ASC",
				$unit_id
			)
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array_values( array_filter( array_map( 'strval', $rows ) ) );
	}

	/**
	 * Enable or disable overrides for the given stay dates.
	 *
	 * @param int      $unit_id Unit ID.
	 * @param string[] $dates   Stay dates.
	 * @param bool     $enabled Whether the dates may ignore minimum nights.
	 * @return bool
	 */
	public static function set_dates( int $unit_id, array $dates, bool $enabled ): bool {
		global $wpdb;
		if ( $unit_id <= 0 ) {
			return false;
		}

		$table = Schema::table( 'gap_overrides' );
		$now   = current_time( 'mysql' );
		$saved = true;

		foreach ( array_unique( $dates ) as $date ) {
			$date = (string) $date;
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				continue;
			}
			if ( $enabled ) {
				$result = $wpdb->replace(
					$table,
					array(
						'unit_id'    => $unit_id,
						'stay_date'  => $date,
						'updated_at' => $now,
					),
					array( '%d', '%s', '%s' )
				);
			} else {
				$result = $wpdb->delete(
					$table,
					array(
						'unit_id'   => $unit_id,
						'stay_date' => $date,
					),
					array( '%d', '%s' )
				);
			}
			if ( false === $result ) {
				$saved = false;
			}
		}

		return $saved;
	}

	/**
	 * Whether every night of a stay is an overridden gap day.
	 *
	 * @param int    $unit_id   Unit ID.
	 * @param string $check_in  Check-in.
	 * @param string $check_out Check-out.
	 */
	public static function allows_stay( int $unit_id, string $check_in, string $check_out ): bool {
		$nights = Dates::nights( $check_in, $check_out );
		if ( empty( $nights ) ) {
			return false;
		}

		$overrides = self::map_for( $unit_id, $nights[0], $nights[ count( $nights ) - 1 ] );
		foreach ( $nights as $night ) {
			if ( empty( $overrides[ $night ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Minimum nights to enforce for a stay, after gap-day overrides.
	 *
	 * @param int    $unit_id    Unit ID.
	 * @param string $check_in   Check-in.
	 * @param string $check_out  Check-out.
	 * @param int    $min_nights Normal minimum nights.
	 */
	public static function effective_min_nights( int $unit_id, string $check_in, string $check_out, int $min_nights ): int {
		$min_nights = max( 1, $min_nights );
		$nights     = Dates::nights( $check_in, $check_out );
		if ( count( $nights ) < $min_nights && self::allows_stay( $unit_id, $check_in, $check_out ) ) {
			return 1;
		}
		return $min_nights;
	}
}
