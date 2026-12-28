<?php
/**
 * Pricing rules and fees repository.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Pricing;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Database\Schema;

/**
 * Class Repository
 */
class Repository {

	/**
	 * Snap a priority to 0-100 in steps of 10.
	 *
	 * @param mixed $value   Raw priority.
	 * @param int   $default Fallback when the value is empty.
	 */
	public static function sanitize_priority( $value, int $default = 10 ): int {
		if ( null === $value || '' === $value ) {
			return max( 0, min( 100, (int) ( round( $default / 10 ) * 10 ) ) );
		}
		$priority = (int) ( round( ( (float) $value ) / 10 ) * 10 );
		return max( 0, min( 100, $priority ) );
	}

	/**
	 * All pricing rules for a type.
	 *
	 * @param int $accommodation_id Type ID.
	 * @return array
	 */
	public static function rules( int $accommodation_id ): array {
		global $wpdb;
		$table = Schema::table( 'pricing_rules' );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE accommodation_id = %d ORDER BY start_date ASC, priority DESC",
				$accommodation_id
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Insert a pricing rule.
	 *
	 * @param array $data Rule data.
	 * @return int
	 */
	public static function insert_rule( array $data ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'pricing_rules' ),
			array(
				'accommodation_id' => (int) $data['accommodation_id'],
				'rule_type'        => sanitize_key( $data['rule_type'] ?? 'range' ),
				'label'            => sanitize_text_field( $data['label'] ?? '' ),
				'start_date'       => sanitize_text_field( $data['start_date'] ),
				'end_date'         => sanitize_text_field( $data['end_date'] ),
				'days_of_week'     => (int) ( $data['days_of_week'] ?? 127 ),
				'price'            => max( 0, (float) $data['price'] ),
				'flat_rate'        => empty( $data['flat_rate'] ) ? 0 : 1,
				'repeat_yearly'    => empty( $data['repeat_yearly'] ) ? 0 : 1,
				'priority'         => self::sanitize_priority( $data['priority'] ?? 10 ),
				'created_at'       => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%f', '%d', '%d', '%d', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * One pricing rule.
	 *
	 * @param int $id Rule ID.
	 * @return array|null
	 */
	public static function get_rule( int $id ): ?array {
		global $wpdb;
		$table = Schema::table( 'pricing_rules' );
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ?: null;
	}

	/**
	 * Update a pricing rule.
	 *
	 * @param int   $id   Rule ID.
	 * @param array $data Rule data.
	 */
	public static function update_rule( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'pricing_rules' ),
			array(
				'rule_type'    => sanitize_key( $data['rule_type'] ?? 'range' ),
				'label'        => sanitize_text_field( $data['label'] ?? '' ),
				'start_date'   => sanitize_text_field( $data['start_date'] ),
				'end_date'     => sanitize_text_field( $data['end_date'] ),
				'days_of_week' => (int) ( $data['days_of_week'] ?? 127 ),
				'price'        => max( 0, (float) $data['price'] ),
				'flat_rate'     => empty( $data['flat_rate'] ) ? 0 : 1,
				'repeat_yearly' => empty( $data['repeat_yearly'] ) ? 0 : 1,
				'priority'      => self::sanitize_priority( $data['priority'] ?? 10 ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s', '%s', '%d', '%f', '%d', '%d', '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Delete a rule.
	 *
	 * @param int $id Rule ID.
	 */
	public static function delete_rule( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'pricing_rules' ), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Delete every pricing rule for a condo unit.
	 *
	 * @param int $accommodation_id Unit ID.
	 */
	public static function delete_rules_for( int $accommodation_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'pricing_rules' ), array( 'accommodation_id' => $accommodation_id ), array( '%d' ) );
	}

	/**
	 * Active fees for a type (including global fees).
	 *
	 * @param int $accommodation_id Type ID.
	 * @return array
	 */
	public static function fees_for( int $accommodation_id ): array {
		global $wpdb;
		$table = Schema::table( 'fees' );
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE active = 1 AND (accommodation_id = 0 OR accommodation_id = %d)
				ORDER BY required DESC, name ASC",
				$accommodation_id
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * All fees.
	 *
	 * @return array
	 */
	public static function all_fees(): array {
		global $wpdb;
		$table = Schema::table( 'fees' );
		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY name ASC", ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * One fee by ID.
	 *
	 * @param int $id Fee ID.
	 * @return array|null
	 */
	public static function get_fee( int $id ): ?array {
		global $wpdb;
		$table = Schema::table( 'fees' );
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ),
			ARRAY_A
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ?: null;
	}

	/**
	 * Insert a fee.
	 *
	 * @param array $data Fee data.
	 * @return int
	 */
	public static function insert_fee( array $data ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'fees' ),
			array(
				'accommodation_id' => (int) ( $data['accommodation_id'] ?? 0 ),
				'name'             => sanitize_text_field( $data['name'] ),
				'description'      => sanitize_textarea_field( $data['description'] ?? '' ),
				'amount'           => (float) $data['amount'],
				'calculation'      => sanitize_key( $data['calculation'] ?? 'fixed' ),
				'required'         => empty( $data['required'] ) ? 0 : 1,
				'active'           => empty( $data['active'] ) ? 0 : 1,
				'created_at'       => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%f', '%s', '%d', '%d', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a fee.
	 *
	 * @param int   $id   Fee ID.
	 * @param array $data Data.
	 */
	public static function update_fee( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'fees' ),
			array(
				'accommodation_id' => (int) ( $data['accommodation_id'] ?? 0 ),
				'name'             => sanitize_text_field( $data['name'] ),
				'description'      => sanitize_textarea_field( $data['description'] ?? '' ),
				'amount'           => (float) $data['amount'],
				'calculation'      => sanitize_key( $data['calculation'] ?? 'fixed' ),
				'required'         => empty( $data['required'] ) ? 0 : 1,
				'active'           => empty( $data['active'] ) ? 0 : 1,
			),
			array( 'id' => $id ),
			array( '%d', '%s', '%s', '%f', '%s', '%d', '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Delete a fee.
	 *
	 * @param int $id Fee ID.
	 */
	public static function delete_fee( int $id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'fees' ), array( 'id' => $id ), array( '%d' ) );
	}
}
