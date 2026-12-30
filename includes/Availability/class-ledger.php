<?php
/**
 * High-performance occupancy ledger.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Availability;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Database\Schema;
use RentByHosting\Support\Dates;

/**
 * Class Ledger
 */
class Ledger {

	/**
	 * Occupied statuses that block inventory.
	 */
	public const BLOCKING = array( 'booked', 'hold', 'blocked' );

	/**
	 * Return unit IDs that have at least one blocking ledger row in the stay.
	 *
	 * @param int[]  $unit_ids Unit IDs.
	 * @param string $check_in Check-in.
	 * @param string $check_out Check-out.
	 * @return int[]
	 */
	public static function occupied_unit_ids( array $unit_ids, string $check_in, string $check_out ): array {
		global $wpdb;

		$unit_ids = array_values( array_filter( array_map( 'intval', $unit_ids ) ) );
		$nights   = Dates::nights( $check_in, $check_out );
		if ( empty( $unit_ids ) || empty( $nights ) ) {
			return array();
		}

		$table      = Schema::table( 'ledger' );
		$unit_in    = implode( ',', $unit_ids );
		$night_ph   = implode( ',', array_fill( 0, count( $nights ), '%s' ) );
		$status_in  = "'" . implode( "','", array_map( 'esc_sql', self::BLOCKING ) ) . "'";
		$now        = current_time( 'mysql' );

		$sql = $wpdb->prepare(
			"SELECT DISTINCT unit_id FROM {$table}
			WHERE unit_id IN ({$unit_in})
			AND stay_date IN ({$night_ph})
			AND status IN ({$status_in})
			AND (status <> 'hold' OR expires_at IS NULL OR expires_at > %s)",
			array_merge( $nights, array( $now ) )
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$ids = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array_map( 'intval', $ids );
	}

	/**
	 * Count occupied nights for a unit (calendar coloring).
	 *
	 * @param int    $unit_id Unit ID.
	 * @param string $from    Start date.
	 * @param string $to      End date.
	 * @return array<string, string> Map of date => status.
	 */
	public static function range_map( int $unit_id, string $from, string $to ): array {
		global $wpdb;
		$table = Schema::table( 'ledger' );
		$now   = current_time( 'mysql' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT stay_date, status FROM {$table}
				WHERE unit_id = %d AND stay_date >= %s AND stay_date <= %s
				AND status IN ('booked','hold','blocked')
				AND (status <> 'hold' OR expires_at IS NULL OR expires_at > %s)",
				$unit_id,
				$from,
				$to,
				$now
			),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$map = array();
		foreach ( $rows as $row ) {
			$map[ $row['stay_date'] ] = $row['status'];
		}
		return $map;
	}

	/**
	 * Whether any matching date in an inclusive range is reserved.
	 *
	 * @param int    $unit_id      Unit ID.
	 * @param string $start        Inclusive start date.
	 * @param string $end          Inclusive end date.
	 * @param int    $days_of_week Weekday mask. 127 means every day.
	 * @return bool
	 */
	public static function has_reserved_dates( int $unit_id, string $start, string $end, int $days_of_week = 127 ): bool {
		if ( $unit_id <= 0 || ! Dates::parse( $start ) || ! Dates::parse( $end ) ) {
			return false;
		}
		if ( $end < $start ) {
			$swap  = $start;
			$start = $end;
			$end   = $swap;
		}

		$map    = self::range_map( $unit_id, $start, $end );
		$cursor = Dates::parse( $start );
		$last   = Dates::parse( $end );
		if ( ! $cursor || ! $last ) {
			return false;
		}

		while ( $cursor <= $last ) {
			$date = $cursor->format( 'Y-m-d' );
			$bit  = Dates::weekday_bit( $date );
			if ( isset( $map[ $date ] ) && ( $days_of_week <= 0 || ( $days_of_week & $bit ) ) ) {
				return true;
			}
			$cursor = $cursor->modify( '+1 day' );
		}

		return false;
	}

	/**
	 * Insert blocking rows for a stay. Caller must be inside a transaction.
	 *
	 * @param int         $unit_id          Unit ID.
	 * @param string[]    $nights           Night dates.
	 * @param string      $status           Status.
	 * @param string      $source           Source.
	 * @param int|null    $reservation_id   Reservation.
	 * @param string|null $expires_at       Hold expiry.
	 * @param string|null $external_uid     iCal UID.
	 * @param bool        $ignore_duplicate Skip nights that are already occupied.
	 * @param string      $label            Guest / event label for calendar bars.
	 * @return bool
	 */
	public static function insert_nights(
		int $unit_id,
		array $nights,
		string $status,
		string $source,
		?int $reservation_id = null,
		?string $expires_at = null,
		?string $external_uid = null,
		bool $ignore_duplicate = false,
		string $label = ''
	): bool {
		global $wpdb;
		$table = Schema::table( 'ledger' );
		$now   = current_time( 'mysql' );
		$label = sanitize_text_field( $label );

		foreach ( $nights as $night ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE unit_id = %d AND stay_date = %s",
					$unit_id,
					$night
				)
			); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $exists ) {
				if ( $ignore_duplicate ) {
					continue;
				}
				return false;
			}
			$result = $wpdb->insert(
				$table,
				array(
					'unit_id'         => $unit_id,
					'stay_date'       => $night,
					'reservation_id'  => $reservation_id,
					'source'          => $source,
					'status'          => $status,
					'label'           => $label,
					'external_uid'    => $external_uid,
					'expires_at'      => $expires_at,
					'created_at'      => $now,
				),
				array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
			);
			if ( false === $result ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Collapse ledger nights into contiguous booking spans for the calendar.
	 *
	 * @param int[]  $unit_ids Unit IDs.
	 * @param string $from     Inclusive start date.
	 * @param string $to       Inclusive end date.
	 * @return array<int, array<string, mixed>>
	 */
	public static function spans_in_range( array $unit_ids, string $from, string $to ): array {
		global $wpdb;

		$unit_ids = array_values( array_filter( array_map( 'intval', $unit_ids ) ) );
		if ( empty( $unit_ids ) ) {
			return array();
		}

		$table   = Schema::table( 'ledger' );
		$now     = current_time( 'mysql' );
		$unit_in = implode( ',', $unit_ids );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT unit_id, stay_date, status, source, label, external_uid, reservation_id
				FROM {$table}
				WHERE unit_id IN ({$unit_in})
				AND stay_date >= %s AND stay_date <= %s
				AND status IN ('booked','hold','blocked')
				AND (status <> 'hold' OR expires_at IS NULL OR expires_at > %s)
				ORDER BY unit_id ASC, stay_date ASC, id ASC",
				$from,
				$to,
				$now
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$spans   = array();
		$current = null;

		foreach ( $rows as $row ) {
			$unit   = (int) $row['unit_id'];
			$date   = (string) $row['stay_date'];
			$key    = implode(
				'|',
				array(
					$unit,
					(string) $row['status'],
					(string) $row['source'],
					(string) ( $row['external_uid'] ?? '' ),
					(string) ( $row['reservation_id'] ?? '' ),
					(string) ( $row['label'] ?? '' ),
				)
			);
			$prev_day = $current
				? gmdate( 'Y-m-d', strtotime( $current['end_night'] . ' +1 day' ) )
				: '';

			if ( $current && $current['group'] === $key && $date === $prev_day ) {
				$current['end_night'] = $date;
				$current['nights'][]  = $date;
				continue;
			}

			if ( $current ) {
				$spans[] = self::finalize_span( $current );
			}

			$current = array(
				'group'          => $key,
				'unit_id'        => $unit,
				'status'         => (string) $row['status'],
				'source'         => (string) $row['source'],
				'label'          => (string) ( $row['label'] ?? '' ),
				'external_uid'   => (string) ( $row['external_uid'] ?? '' ),
				'reservation_id' => $row['reservation_id'] ? (int) $row['reservation_id'] : 0,
				'start_night'    => $date,
				'end_night'      => $date,
				'nights'         => array( $date ),
			);
		}

		if ( $current ) {
			$spans[] = self::finalize_span( $current );
		}

		return $spans;
	}

	/**
	 * Normalize a span for calendar rendering.
	 *
	 * @param array $span Working span.
	 * @return array<string, mixed>
	 */
	private static function finalize_span( array $span ): array {
		$check_out = gmdate( 'Y-m-d', strtotime( $span['end_night'] . ' +1 day' ) );
		return array(
			'unit_id'        => (int) $span['unit_id'],
			'status'         => (string) $span['status'],
			'source'         => (string) $span['source'],
			'label'          => (string) $span['label'],
			'external_uid'   => (string) $span['external_uid'],
			'reservation_id' => (int) $span['reservation_id'],
			'check_in'       => (string) $span['start_night'],
			'check_out'      => $check_out,
			'nights'         => array_values( $span['nights'] ),
		);
	}

	/**
	 * Keep a reservation hold until it is confirmed or cancelled.
	 *
	 * @param int $reservation_id Reservation ID.
	 */
	public static function keep_hold( int $reservation_id ): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . Schema::table( 'ledger' ) . ' SET expires_at = NULL WHERE reservation_id = %d AND status = %s',
				$reservation_id,
				'hold'
			)
		);
	}

	/**
	 * Convert hold rows into booked rows.
	 *
	 * @param int    $reservation_id Reservation ID.
	 * @param string $token          Hold token.
	 * @return int Rows updated.
	 */
	public static function confirm_hold( int $reservation_id, string $token ): int {
		global $wpdb;
		$table = Schema::table( 'ledger' );
		$res   = Schema::table( 'reservations' );

		$unit_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT unit_id FROM {$res} WHERE id = %d AND hold_token = %s",
				$reservation_id,
				$token
			)
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! $unit_id ) {
			return 0;
		}

		return (int) $wpdb->update(
			$table,
			array(
				'status'          => 'booked',
				'expires_at'      => null,
				'reservation_id'  => $reservation_id,
				'source'          => 'direct',
			),
			array(
				'reservation_id' => $reservation_id,
				'status'         => 'hold',
			),
			array( '%s', '%s', '%d', '%s' ),
			array( '%d', '%s' )
		);
	}

	/**
	 * Book every night of a stay, recreating nights whose hold expired.
	 * Caller must be inside a transaction and roll back on failure.
	 *
	 * @param int      $unit_id        Unit ID.
	 * @param string[] $nights         Night dates.
	 * @param int      $reservation_id Reservation ID.
	 * @param string   $token          Hold token.
	 * @return bool False when another booking occupies a night.
	 */
	public static function book_stay( int $unit_id, array $nights, int $reservation_id, string $token ): bool {
		global $wpdb;

		if ( $unit_id <= 0 || empty( $nights ) ) {
			return false;
		}
		$table    = Schema::table( 'ledger' );
		$now      = current_time( 'mysql' );
		$night_ph = implode( ',', array_fill( 0, count( $nights ), '%s' ) );
		$rows     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, stay_date, reservation_id, status, expires_at FROM {$table} WHERE unit_id = %d AND stay_date IN ({$night_ph}) FOR UPDATE",
				array_merge( array( $unit_id ), $nights )
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$owned = array();
		foreach ( $rows as $row ) {
			if ( (int) $row['reservation_id'] === $reservation_id ) {
				$owned[] = (string) $row['stay_date'];
				continue;
			}
			if ( 'hold' === $row['status'] && ! empty( $row['expires_at'] ) && $row['expires_at'] <= $now ) {
				$wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) );
				continue;
			}
			return false;
		}

		$missing = array_values( array_diff( $nights, $owned ) );
		if ( $missing && ! self::insert_nights( $unit_id, $missing, 'booked', 'direct', $reservation_id, null, $token ) ) {
			return false;
		}
		self::confirm_hold( $reservation_id, $token );
		return true;
	}

	/**
	 * Turn a confirmed stay back into a hold that lasts until it is confirmed or cancelled.
	 *
	 * @param int      $unit_id        Unit ID.
	 * @param string[] $nights         Night dates.
	 * @param int      $reservation_id Reservation ID.
	 * @param string   $token          Hold token.
	 */
	public static function hold_stay( int $unit_id, array $nights, int $reservation_id, string $token ): void {
		global $wpdb;

		$wpdb->update(
			Schema::table( 'ledger' ),
			array(
				'status'     => 'hold',
				'expires_at' => null,
			),
			array( 'reservation_id' => $reservation_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		if ( $unit_id > 0 && $nights ) {
			self::insert_nights( $unit_id, $nights, 'hold', 'direct', $reservation_id, null, $token, true );
		}
	}

	/**
	 * Release ledger rows for a reservation or expired holds.
	 *
	 * @param int $reservation_id Reservation ID.
	 */
	public static function release_reservation( int $reservation_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'ledger' ), array( 'reservation_id' => $reservation_id ), array( '%d' ) );
	}

	/**
	 * Delete expired hold rows.
	 *
	 * @return int
	 */
	public static function expire_holds(): int {
		global $wpdb;
		$table = Schema::table( 'ledger' );
		$now   = current_time( 'mysql' );
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE status = 'hold' AND expires_at IS NOT NULL AND expires_at <= %s",
				$now
			)
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Replace iCal-sourced blocks for a unit matching a UID set.
	 *
	 * @param int    $unit_id Unit ID.
	 * @param string $source  Source label.
	 */
	public static function clear_source( int $unit_id, string $source ): void {
		global $wpdb;
		$wpdb->delete(
			Schema::table( 'ledger' ),
			array(
				'unit_id' => $unit_id,
				'source'  => $source,
			),
			array( '%d', '%s' )
		);
	}
}
