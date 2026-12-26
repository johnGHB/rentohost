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
	 * Default calendar color for imported channel stays.
	 */
	public const DEFAULT_COLOR = '#e75480';

	/**
	 * Insert a source.
	 *
	 * @param int    $unit_id Unit.
	 * @param string $label   Label.
	 * @param string $url     URL.
	 * @param string $color   Calendar color.
	 * @return int
	 */
	public static function insert( int $unit_id, string $label, string $url, string $color = '' ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'ical_sources' ),
			array(
				'unit_id'    => $unit_id,
				'label'      => sanitize_text_field( $label ),
				'url'        => esc_url_raw( $url ),
				'color'      => self::sanitize_color( $color ),
				'active'     => 1,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * One inbound feed.
	 *
	 * @param int $id Source ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'ical_sources' ) . ' WHERE id = %d', $id ),
			ARRAY_A
		);
		return $row ?: null;
	}

	/**
	 * Update an inbound feed.
	 *
	 * @param int                  $id   Source ID.
	 * @param array<string, mixed> $data Unit, label, URL, and color.
	 * @return bool
	 */
	public static function update( int $id, array $data ): bool {
		$row = self::get( $id );
		if ( ! $row ) {
			return false;
		}

		$unit_id = (int) ( $data['unit_id'] ?? $row['unit_id'] );
		$label   = sanitize_text_field( (string) ( $data['label'] ?? $row['label'] ) );
		$url     = esc_url_raw( (string) ( $data['url'] ?? $row['url'] ) );
		$color   = self::sanitize_color( (string) ( $data['color'] ?? $row['color'] ) );
		if ( $unit_id <= 0 || '' === $url ) {
			return false;
		}

		if ( (int) $row['unit_id'] !== $unit_id ) {
			Ledger::clear_source( (int) $row['unit_id'], self::source_key( $id ) );
		}

		global $wpdb;
		$updated = $wpdb->update(
			Schema::table( 'ical_sources' ),
			array(
				'unit_id' => $unit_id,
				'label'   => $label,
				'url'     => $url,
				'color'   => $color,
			),
			array( 'id' => $id ),
			array( '%d', '%s', '%s', '%s' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Save the calendar color for an inbound feed.
	 *
	 * @param int    $id    Source ID.
	 * @param string $color Hex color.
	 */
	public static function update_color( int $id, string $color ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'ical_sources' ),
			array( 'color' => self::sanitize_color( $color ) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Calendar colors keyed by source ID.
	 *
	 * @return array<int, array{label:string,color:string,unit_id:int}>
	 */
	public static function color_map(): array {
		$map = array();
		foreach ( self::all() as $source ) {
			$id         = (int) $source['id'];
			$map[ $id ] = array(
				'label'   => (string) ( $source['label'] ?? '' ),
				'color'   => self::sanitize_color( (string) ( $source['color'] ?? '' ) ),
				'unit_id' => (int) ( $source['unit_id'] ?? 0 ),
			);
		}
		return $map;
	}

	/**
	 * Source ID from a ledger source key.
	 *
	 * @param string $source Ledger source.
	 * @return int
	 */
	public static function id_from_source( string $source ): int {
		if ( 0 !== strpos( $source, 'ical:' ) ) {
			return 0;
		}
		return (int) substr( $source, 5 );
	}

	/**
	 * Move inbound feeds that still use the previous orange default to pink.
	 */
	public static function migrate_default_color(): void {
		if ( get_option( 'rh_channel_color_pink_ready' ) ) {
			return;
		}

		global $wpdb;
		$table = Schema::table( 'ical_sources' );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET color = %s WHERE color = %s OR color = ''",
				self::DEFAULT_COLOR,
				'#e07912'
			)
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		update_option( 'rh_channel_color_pink_ready', 1 );
	}

	/**
	 * Normalize a hex color, falling back to the default channel color.
	 *
	 * @param string $color Raw color.
	 * @return string
	 */
	public static function sanitize_color( string $color ): string {
		$color = sanitize_hex_color( $color );
		return $color ? $color : self::DEFAULT_COLOR;
	}

	/**
	 * Readable text color for a background hex color.
	 *
	 * @param string $color Background color.
	 * @return string
	 */
	public static function text_color( string $color ): string {
		$hex = ltrim( self::sanitize_color( $color ), '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		$l = ( ( 0.299 * $r ) + ( 0.587 * $g ) + ( 0.114 * $b ) ) / 255;
		return $l > 0.62 ? '#1d2327' : '#ffffff';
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
