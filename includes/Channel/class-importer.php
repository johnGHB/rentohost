<?php
/**
 * Inbound iCal importer (Airbnb, Booking.com, VRBO).
 *
 * @package RentByHosting
 */

namespace RentByHosting\Channel;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Availability\Ledger;
use RentByHosting\Database\Schema;
use RentByHosting\Support\Dates;

/**
 * Class Importer
 */
class Importer {

	/**
	 * Register cron.
	 */
	public static function register(): void {
		add_action( 'rh_ical_sync', array( __CLASS__, 'sync_all' ) );
	}

	/**
	 * Sync every active feed.
	 */
	public static function sync_all(): void {
		foreach ( self::all( true ) as $source ) {
			self::sync_source( (int) $source['id'] );
		}
	}

	/**
	 * All sources, optionally active only.
	 *
	 * @param bool $active_only Active filter.
	 * @return array
	 */
	public static function all( bool $active_only = false ): array {
		global $wpdb;
		$table = Schema::table( 'ical_sources' );
		$sql   = "SELECT * FROM {$table}";
		if ( $active_only ) {
			$sql .= ' WHERE active = 1';
		}
		$sql .= ' ORDER BY id DESC';
		return $wpdb->get_results( $sql, ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Sources for a unit.
	 *
	 * @param int $unit_id Unit ID.
	 * @return array
	 */
	public static function for_unit( int $unit_id ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . Schema::table( 'ical_sources' ) . ' WHERE unit_id = %d ORDER BY id DESC',
				$unit_id
			),
			ARRAY_A
		) ?: array();
	}

	/**
	 * Insert a source.
	 *
	 * @param int    $unit_id Unit.
	 * @param string $label   Label.
	 * @param string $url     URL.
	 * @return int
	 */
	public static function insert( int $unit_id, string $label, string $url ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'ical_sources' ),
			array(
				'unit_id'    => $unit_id,
				'label'      => sanitize_text_field( $label ),
				'url'        => esc_url_raw( $url ),
				'active'     => 1,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a source and its imported blocks.
	 *
	 * @param int $id Source ID.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'ical_sources' ) . ' WHERE id = %d', $id ),
			ARRAY_A
		);
		if ( $row ) {
			Ledger::clear_source( (int) $row['unit_id'], self::source_key( (int) $id ) );
			$wpdb->delete( Schema::table( 'ical_sources' ), array( 'id' => $id ), array( '%d' ) );
		}
	}

	/**
	 * Fetch, parse, and block dates.
	 *
	 * @param int $id Source ID.
	 * @return true|\WP_Error
	 */
	public static function sync_source( int $id ) {
		global $wpdb;
		$table = Schema::table( 'ical_sources' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row ) {
			return new \WP_Error( 'rh_ical', __( 'iCal source not found.', 'rentbyhosting' ) );
		}

		$response = wp_remote_get(
			$row['url'],
			array(
				'timeout'    => 20,
				'user-agent' => 'RentByHosting-PMS/' . RENTBYHOSTING_VERSION,
			)
		);

		$now = current_time( 'mysql' );
		if ( is_wp_error( $response ) ) {
			$wpdb->update(
				$table,
				array(
					'last_synced' => $now,
					'last_status' => 'error',
					'last_error'  => $response->get_error_message(),
				),
				array( 'id' => $id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $code < 200 || $code >= 300 || '' === $body ) {
			$wpdb->update(
				$table,
				array(
					'last_synced' => $now,
					'last_status' => 'error',
					'last_error'  => sprintf( 'HTTP %s', $code ),
				),
				array( 'id' => $id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
			return new \WP_Error( 'rh_ical_http', __( 'Could not download the iCal feed.', 'rentbyhosting' ) );
		}

		$events = Parser::events( $body );
		$key    = self::source_key( $id );
		$unit   = (int) $row['unit_id'];

		Ledger::clear_source( $unit, $key );

		$channel = sanitize_text_field( (string) ( $row['label'] ?? '' ) );
		foreach ( $events as $event ) {
			$nights = Dates::nights( $event['start'], $event['end'] );
			if ( empty( $nights ) ) {
				continue;
			}
			$summary = sanitize_text_field( (string) ( $event['summary'] ?? '' ) );
			$label   = $summary !== '' ? $summary : ( $channel !== '' ? $channel : __( 'Channel booking', 'rentbyhosting' ) );
			Ledger::insert_nights( $unit, $nights, 'blocked', $key, null, null, $event['uid'], true, $label );
		}

		$wpdb->update(
			$table,
			array(
				'last_synced' => $now,
				'last_status' => 'ok',
				'last_error'  => '',
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		return true;
	}

	/**
	 * Ledger source key.
	 *
	 * @param int $id Source ID.
	 * @return string
	 */
	public static function source_key( int $id ): string {
		return 'ical:' . $id;
	}
}
