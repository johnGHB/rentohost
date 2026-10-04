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
	 * Insert blocking rows for a stay. Caller must be inside a transaction.
	 *
	 * @param int         $unit_id        Unit ID.
	 * @param string[]    $nights         Night dates.
	 * @param string      $status         Status.
	 * @param string      $source         Source.
	 * @param int|null    $reservation_id Reservation.
	 * @param string|null $expires_at     Hold expiry.
	 * @param string|null $external_uid   iCal UID.
	 * @param bool        $ignore_duplicate Skip nights that are already occupied.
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
		bool $ignore_duplicate = false
	): bool {
		global $wpdb;
		$table = Schema::table( 'ledger' );
		$now   = current_time( 'mysql' );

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
					'external_uid'    => $external_uid,
					'expires_at'      => $expires_at,
					'created_at'      => $now,
				),
				array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
			);
			if ( false === $result ) {
				return false;
			}
		}
		return true;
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

	/**
	 * Booked nights for iCal export.
	 *
	 * @param int $unit_id Unit ID.
	 * @return array<int, array<string, string>>
	 */
	public static function export_blocks( int $unit_id ): array {
		global $wpdb;
		$table = Schema::table( 'ledger' );
		$now   = current_time( 'mysql' );
		$from  = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-1 year' )->format( 'Y-m-d' );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT stay_date, status, reservation_id, source, external_uid
				FROM {$table}
				WHERE unit_id = %d AND stay_date >= %s
				AND status IN ('booked','blocked')
				ORDER BY stay_date ASC",
				$unit_id,
				$from
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
