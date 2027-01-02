<?php
/**
 * Per-night prices set from the Calendar and Month Calendar screens.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Pricing;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Database\Schema;
use RentByHosting\Support\Dates;

/**
 * Class CalendarRates
 */
class CalendarRates {

	/**
	 * Default priority for calendar day prices.
	 */
	public const PRIORITY = 100;

	/**
	 * Day prices for a unit in a date range, keyed by Y-m-d.
	 *
	 * @param int    $unit_id Unit ID.
	 * @param string $from    Inclusive start.
	 * @param string $to      Inclusive end.
	 * @return array<string, array{price:float,priority:int}>
	 */
	public static function map_for( int $unit_id, string $from, string $to ): array {
		global $wpdb;
		if ( $unit_id <= 0 || '' === $from || '' === $to ) {
			return array();
		}

		$table = Schema::table( 'calendar_rates' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT stay_date, price, priority FROM {$table}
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
			if ( '' === $date ) {
				continue;
			}
			$map[ $date ] = array(
				'price'    => (float) ( $row['price'] ?? 0 ),
				'priority' => (int) ( $row['priority'] ?? self::PRIORITY ),
			);
		}
		return $map;
	}

	/**
	 * Save the same nightly price for each date.
	 *
	 * @param int      $unit_id  Unit ID.
	 * @param string[] $dates    Stay dates.
	 * @param float    $price    Nightly price.
	 * @param int      $priority Priority.
	 * @return bool
	 */
	public static function set_dates( int $unit_id, array $dates, float $price, int $priority = self::PRIORITY ): bool {
		global $wpdb;
		if ( $unit_id <= 0 ) {
			return false;
		}

		$price    = max( 0, round( $price, 0 ) );
		$priority = Repository::sanitize_priority( $priority, self::PRIORITY );
		$table    = Schema::table( 'calendar_rates' );
		$now      = current_time( 'mysql' );
		$saved    = false;

		foreach ( array_unique( $dates ) as $date ) {
			$date = (string) $date;
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				continue;
			}
			$result = $wpdb->replace(
				$table,
				array(
					'unit_id'    => $unit_id,
					'stay_date'  => $date,
					'price'      => $price,
					'priority'   => $priority,
					'updated_at' => $now,
				),
				array( '%d', '%s', '%f', '%d', '%s' )
			);
			if ( false !== $result ) {
				$saved = true;
			}
		}

		return $saved;
	}

	/**
	 * Replace every calendar day price on a unit with those from another unit.
	 *
	 * @param int $unit_id        Destination unit.
	 * @param int $source_unit_id Source unit.
	 * @return bool
	 */
	public static function replace_from_unit( int $unit_id, int $source_unit_id ): bool {
		global $wpdb;
		if ( $unit_id <= 0 || $source_unit_id <= 0 || $unit_id === $source_unit_id ) {
			return false;
		}

		$table       = Schema::table( 'calendar_rates' );
		$source_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT stay_date, price, priority FROM {$table} WHERE unit_id = %d",
				$source_unit_id
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$target_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT stay_date FROM {$table} WHERE unit_id = %d",
				$unit_id
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$copied_dates = array();
		$copied       = true;
		foreach ( $source_rows as $row ) {
			$date = (string) ( $row['stay_date'] ?? '' );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				continue;
			}
			$saved = self::set_dates(
				$unit_id,
				array( $date ),
				(float) ( $row['price'] ?? 0 ),
				(int) ( $row['priority'] ?? self::PRIORITY )
			);
			if ( $saved ) {
				$copied_dates[ $date ] = true;
			} else {
				$copied = false;
			}
		}

		foreach ( $target_rows as $row ) {
			$date = (string) ( $row['stay_date'] ?? '' );
			if ( '' === $date || isset( $copied_dates[ $date ] ) ) {
				continue;
			}
			$deleted = $wpdb->delete(
				$table,
				array(
					'unit_id'   => $unit_id,
					'stay_date' => $date,
				),
				array( '%d', '%s' )
			);
			if ( false === $deleted ) {
				$copied = false;
			}
		}

		return $copied;
	}

	/**
	 * Expand an inclusive date range into stay dates.
	 *
	 * @param string $start Start date.
	 * @param string $end   End date.
	 * @return string[]
	 */
	public static function dates_in_range( string $start, string $end ): array {
		if ( $end < $start ) {
			$swap  = $start;
			$start = $end;
			$end   = $swap;
		}
		$end_dt   = Dates::parse( $end );
		$checkout = $end_dt ? $end_dt->modify( '+1 day' )->format( 'Y-m-d' ) : $end;
		return Dates::nights( $start, $checkout );
	}

	/**
	 * Move earlier Calendar-created pricing rules into day prices.
	 */
	public static function migrate_from_rules(): void {
		if ( get_option( 'rh_calendar_rates_migrated' ) ) {
			return;
		}

		global $wpdb;
		$table = Schema::table( 'pricing_rules' );
		$rules = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id ASC", ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		foreach ( $rules as $rule ) {
			if ( ! self::is_calendar_rule( $rule ) ) {
				continue;
			}
			$dates = self::dates_for_rule( $rule );
			if ( $dates ) {
				self::set_dates(
					(int) ( $rule['accommodation_id'] ?? 0 ),
					$dates,
					(float) ( $rule['price'] ?? 0 ),
					(int) ( $rule['priority'] ?? self::PRIORITY )
				);
			}
			Repository::delete_rule( (int) ( $rule['id'] ?? 0 ) );
		}

		update_option( 'rh_calendar_rates_migrated', 1 );
	}

	/**
	 * Whether a pricing rule was created from the Calendar screen.
	 *
	 * @param array<string, mixed> $rule Rule row.
	 */
	private static function is_calendar_rule( array $rule ): bool {
		$label = (string) ( $rule['label'] ?? '' );
		$start = (string) ( $rule['start_date'] ?? '' );
		$end   = (string) ( $rule['end_date'] ?? '' );
		if ( '' === $label || '' === $start || '' === $end ) {
			return false;
		}

		$english = sprintf( 'Calendar rate %1$s to %2$s', $start, $end );
		$local   = sprintf(
			/* translators: 1: start date, 2: end date */
			__( 'Calendar rate %1$s to %2$s', 'rentbyhosting' ),
			$start,
			$end
		);

		return $label === $english || $label === $local;
	}

	/**
	 * Dates covered by a migrated calendar rule.
	 *
	 * @param array<string, mixed> $rule Rule row.
	 * @return string[]
	 */
	private static function dates_for_rule( array $rule ): array {
		$start = (string) ( $rule['start_date'] ?? '' );
		$end   = (string) ( $rule['end_date'] ?? '' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end ) ) {
			return array();
		}

		if ( empty( $rule['repeat_yearly'] ) ) {
			return self::dates_in_range( $start, $end );
		}

		$dates = array();
		$year  = (int) substr( $start, 0, 4 );
		$last  = (int) wp_date( 'Y' ) + 3;
		for ( $current = $year; $current <= $last; $current++ ) {
			$year_start = $current . substr( $start, 4 );
			$year_end   = $current . substr( $end, 4 );
			if ( $year_end < $year_start ) {
				$year_end = ( $current + 1 ) . substr( $end, 4 );
			}
			foreach ( self::dates_in_range( $year_start, $year_end ) as $date ) {
				if ( $date >= $start ) {
					$dates[] = $date;
				}
			}
		}

		return array_values( array_unique( $dates ) );
	}
}
