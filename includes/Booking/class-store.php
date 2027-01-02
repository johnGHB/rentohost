<?php
/**
 * Reservation persistence.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Booking;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Database\Schema;
use RentByHosting\PostTypes\CondoUnit;

/**
 * Class Store
 */
class Store {

	/**
	 * Insert a reservation and line items.
	 *
	 * @param array $data  Reservation data.
	 * @param array $fees  Fee lines.
	 * @return int
	 */
	public static function insert( array $data, array $fees = array() ): int {
		global $wpdb;

		$now  = current_time( 'mysql' );
		$code = self::unique_code();

		$ok = $wpdb->insert(
			Schema::table( 'reservations' ),
			array(
				'code'             => $code,
				'status'           => $data['status'] ?? 'pending',
				'accommodation_id' => (int) $data['accommodation_id'],
				'unit_id'          => isset( $data['unit_id'] ) ? (int) $data['unit_id'] : null,
				'check_in'         => $data['check_in'],
				'check_out'        => $data['check_out'],
				'nights'           => (int) $data['nights'],
				'adults'           => (int) $data['adults'],
				'children'         => (int) $data['children'],
				'user_id'          => (int) ( $data['user_id'] ?? 0 ),
				'guest_name'       => $data['guest_name'],
				'guest_email'      => $data['guest_email'],
				'guest_phone'      => $data['guest_phone'] ?? '',
				'guest_notes'      => $data['guest_notes'] ?? '',
				'subtotal'         => (float) $data['subtotal'],
				'coupon_code'         => sanitize_text_field( (string) ( $data['coupon_code'] ?? '' ) ),
				'coupon_discount'     => (float) ( $data['coupon_discount'] ?? 0 ),
				'promotion_percent'   => (float) ( $data['promotion_percent'] ?? 0 ),
				'promotion_discount'  => (float) ( $data['promotion_discount'] ?? 0 ),
				'fees_total'       => (float) $data['fees_total'],
				'tax_total'        => (float) $data['tax_total'],
				'tax_base'         => (float) ( $data['tax_base'] ?? 0 ),
				'tax_state'        => (float) ( $data['tax_state'] ?? 0 ),
				'tax_county'       => (float) ( $data['tax_county'] ?? 0 ),
				'tax_city'         => (float) ( $data['tax_city'] ?? 0 ),
				'tax_property'     => (float) ( $data['tax_property'] ?? 0 ),
				'tax_lodging'      => (float) ( $data['tax_lodging'] ?? 0 ),
				'tax_base_rate'    => (float) ( $data['tax_base_rate'] ?? 0 ),
				'tax_state_rate'   => (float) ( $data['tax_state_rate'] ?? 0 ),
				'tax_county_rate'  => (float) ( $data['tax_county_rate'] ?? 0 ),
				'tax_city_rate'    => (float) ( $data['tax_city_rate'] ?? 0 ),
				'tax_property_rate'=> (float) ( $data['tax_property_rate'] ?? 0 ),
				'tax_lodging_rate' => (float) ( $data['tax_lodging_rate'] ?? 0 ),
				'grand_total'      => (float) $data['grand_total'],
				'amount_due'       => (float) $data['amount_due'],
				'amount_paid'      => (float) ( $data['amount_paid'] ?? 0 ),
				'payment_method'   => $data['payment_method'] ?? '',
				'payment_policy'   => $data['payment_policy'] ?? 'full',
				'gateway'          => $data['gateway'] ?? '',
				'gateway_ref'      => $data['gateway_ref'] ?? '',
				'hold_token'       => $data['hold_token'] ?? '',
				'currency'         => $data['currency'] ?? 'USD',
				'created_at'       => $now,
				'updated_at'       => $now,
			)
		);

		if ( ! $ok ) {
			return 0;
		}

		$id = (int) $wpdb->insert_id;
		self::replace_items( $id, $fees );
		return $id;
	}

	/**
	 * Replace reservation extras.
	 *
	 * @param int   $reservation_id Reservation ID.
	 * @param array $fees           Lines.
	 */
	public static function replace_items( int $reservation_id, array $fees ): void {
		global $wpdb;
		$table = Schema::table( 'reservation_items' );
		$wpdb->delete( $table, array( 'reservation_id' => $reservation_id ), array( '%d' ) );
		foreach ( $fees as $fee ) {
			$wpdb->insert(
				$table,
				array(
					'reservation_id' => $reservation_id,
					'fee_id'         => isset( $fee['fee_id'] ) ? (int) $fee['fee_id'] : null,
					'name'           => sanitize_text_field( $fee['name'] ?? '' ),
					'amount'         => (float) ( $fee['amount'] ?? 0 ),
					'qty'            => (int) ( $fee['qty'] ?? 1 ),
				),
				array( '%d', '%d', '%s', '%f', '%d' )
			);
		}
	}

	/**
	 * Fetch a reservation with items.
	 *
	 * @param int $id Reservation ID.
	 * @return array|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'reservations' ) . ' WHERE id = %d', $id ),
			ARRAY_A
		);
		if ( ! $row ) {
			return null;
		}
		return self::hydrate( $row );
	}

	/**
	 * Fetch by confirmation code.
	 *
	 * @param string $code Code.
	 * @return array|null
	 */
	public static function get_by_code( string $code ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'reservations' ) . ' WHERE code = %s', $code ),
			ARRAY_A
		);
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Fetch by gateway reference.
	 *
	 * @param string $ref Gateway reference.
	 * @return array|null
	 */
	public static function get_by_gateway_ref( string $ref ): ?array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'reservations' ) . ' WHERE gateway_ref = %s', $ref ),
			ARRAY_A
		);
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Paginated list.
	 *
	 * @param array $args Query args.
	 * @return array{items: array, total: int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;
		$table  = Schema::table( 'reservations' );
		$page   = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per    = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$offset = ( $page - 1 ) * $per;
		$where  = 'WHERE 1=1';
		$params = array();

		if ( ! empty( $args['status'] ) ) {
			$where   .= ' AND status = %s';
			$params[] = sanitize_key( $args['status'] );
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( $args['search'] ) ) . '%';
			$unit_ids = self::accommodation_ids_matching( $like );
			$where   .= ' AND (code LIKE %s OR guest_name LIKE %s OR guest_email LIKE %s OR status LIKE %s';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			if ( $unit_ids ) {
				$where .= ' OR accommodation_id IN (' . implode( ',', $unit_ids ) . ')';
			}
			$where .= ')';
		}

		$count_sql = "SELECT COUNT(*) FROM {$table} {$where}";
		$list_sql  = "SELECT * FROM {$table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d";

		if ( $params ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $params, array( $per, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		} else {
			$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( $list_sql, $per, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		$items = array();
		foreach ( $rows as $row ) {
			$items[] = self::hydrate( $row );
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Condo unit IDs whose post title or title line matches a LIKE pattern.
	 *
	 * @param string $like Prepared LIKE value, including wildcards.
	 * @return int[]
	 */
	private static function accommodation_ids_matching( string $like ): array {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				WHERE p.post_type = %s
				AND p.post_status <> 'trash'
				AND (p.post_title LIKE %s OR m.meta_value LIKE %s)",
				'_rh_title_line',
				CondoUnit::SLUG,
				$like,
				$like
			)
		);
		return array_values( array_filter( array_map( 'intval', $ids ?: array() ) ) );
	}

	/**
	 * Reservations that overlap a date window for the given units.
	 *
	 * @param int[]  $unit_ids Unit IDs.
	 * @param string $from     Inclusive start.
	 * @param string $to       Inclusive end (calendar month end).
	 * @return array<int, array>
	 */
	public static function overlapping_stays( array $unit_ids, string $from, string $to ): array {
		global $wpdb;

		$unit_ids = array_values( array_filter( array_map( 'intval', $unit_ids ) ) );
		if ( empty( $unit_ids ) ) {
			return array();
		}

		$table   = Schema::table( 'reservations' );
		$unit_in = implode( ',', $unit_ids );
		$to_next = gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE unit_id IN ({$unit_in})
				AND status IN ('pending','confirmed')
				AND check_in < %s
				AND check_out > %s
				ORDER BY check_in ASC",
				$to_next,
				$from
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$items = array();
		foreach ( $rows as $row ) {
			$items[] = self::hydrate( $row );
		}
		return $items;
	}

	/**
	 * Confirmed reservations, and those an admin returned to pending, for a unit's iCal export.
	 *
	 * @param int    $unit_id Unit ID.
	 * @param string $from    Earliest night to include.
	 * @return array<int, array{check_in:string,check_out:string}>
	 */
	public static function confirmed_for_export( int $unit_id, string $from ): array {
		global $wpdb;
		$table = Schema::table( 'reservations' );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT check_in, check_out FROM {$table}
				WHERE unit_id = %d
				AND (status = 'confirmed' OR (status = 'pending' AND reopened_at IS NOT NULL))
				AND check_out > %s
				ORDER BY check_in ASC",
				$unit_id,
				$from
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Delete a reservation and its fee lines.
	 *
	 * @param int $id Reservation ID.
	 * @return bool
	 */
	public static function delete( int $id ): bool {
		global $wpdb;

		if ( $id <= 0 ) {
			return false;
		}

		$wpdb->delete( Schema::table( 'reservation_items' ), array( 'reservation_id' => $id ), array( '%d' ) );
		$deleted = $wpdb->delete( Schema::table( 'reservations' ), array( 'id' => $id ), array( '%d' ) );
		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Refresh the reservation updated time.
	 *
	 * @param int $id Reservation ID.
	 */
	public static function touch( int $id ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'reservations' ),
			array( 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Update status.
	 *
	 * @param int    $id     ID.
	 * @param string $status Status.
	 */
	public static function update_status( int $id, string $status ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'reservations' ),
			array(
				'status'     => sanitize_key( $status ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Mark a reservation cancelled and store the return quote.
	 *
	 * @param int   $id   Reservation ID.
	 * @param array $data Cancellation fields.
	 */
	public static function mark_cancelled( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'reservations' ),
			array(
				'status'          => 'cancelled',
				'cancelled_at'    => $data['cancelled_at'] ?? current_time( 'mysql' ),
				'cancelled_by'    => sanitize_key( (string) ( $data['cancelled_by'] ?? '' ) ),
				'cancel_percent'  => (float) ( $data['cancel_percent'] ?? 0 ),
				'cancel_base'     => (float) ( $data['cancel_base'] ?? 0 ),
				'cancel_refund'   => (float) ( $data['cancel_refund'] ?? 0 ),
				'cancel_override' => empty( $data['cancel_override'] ) ? 0 : 1,
				'updated_at'      => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s', '%f', '%f', '%f', '%d', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Update the stored cancellation return after an admin override.
	 *
	 * @param int   $id   Reservation ID.
	 * @param array $data Cancellation fields.
	 */
	public static function update_cancellation( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'reservations' ),
			array(
				'cancel_percent'  => (float) ( $data['cancel_percent'] ?? 0 ),
				'cancel_base'     => (float) ( $data['cancel_base'] ?? 0 ),
				'cancel_refund'   => (float) ( $data['cancel_refund'] ?? 0 ),
				'cancel_override' => empty( $data['cancel_override'] ) ? 0 : 1,
				'updated_at'      => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%f', '%f', '%f', '%d', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Store a guest satisfaction refund amount and description.
	 *
	 * @param int    $id     Reservation ID.
	 * @param float  $amount Refund amount.
	 * @param string $note   Refund description.
	 */
	public static function save_refund( int $id, float $amount, string $note ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'reservations' ),
			array(
				'satisfaction_refund' => round( max( 0, $amount ), 2 ),
				'refund_note'         => $note,
				'updated_at'          => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%f', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Update reservation money totals.
	 *
	 * @param int   $id   Reservation ID.
	 * @param array $data Totals.
	 */
	public static function update_totals( int $id, array $data ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'reservations' ),
			array(
				'fees_total'  => (float) ( $data['fees_total'] ?? 0 ),
				'grand_total' => (float) ( $data['grand_total'] ?? 0 ),
				'amount_due'  => (float) ( $data['amount_due'] ?? 0 ),
				'updated_at'  => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%f', '%f', '%f', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Append a reservation line item.
	 *
	 * @param int                  $reservation_id Reservation ID.
	 * @param array<string, mixed> $item           Line item.
	 */
	public static function add_item( int $reservation_id, array $item ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'reservation_items' ),
			array(
				'reservation_id' => $reservation_id,
				'fee_id'         => isset( $item['fee_id'] ) ? (int) $item['fee_id'] : null,
				'name'           => sanitize_text_field( $item['name'] ?? '' ),
				'amount'         => (float) ( $item['amount'] ?? 0 ),
				'qty'            => (int) ( $item['qty'] ?? 1 ),
			),
			array( '%d', '%d', '%s', '%f', '%d' )
		);
	}

	/**
	 * Remove reservation line items with a given name.
	 *
	 * @param int    $reservation_id Reservation ID.
	 * @param string $name           Item name.
	 * @return float Removed amount.
	 */
	public static function remove_item_named( int $reservation_id, string $name ): float {
		global $wpdb;
		$table  = Schema::table( 'reservation_items' );
		$amount = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$table} WHERE reservation_id = %d AND name = %s",
				$reservation_id,
				$name
			)
		);
		$wpdb->delete(
			$table,
			array(
				'reservation_id' => $reservation_id,
				'name'           => $name,
			),
			array( '%d', '%s' )
		);
		return $amount;
	}

	/**
	 * Record that the pending-payment emails were sent. Returns false if they were already sent.
	 *
	 * @param int $id Reservation ID.
	 * @return bool
	 */
	public static function claim_pending_email( int $id ): bool {
		global $wpdb;
		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . Schema::table( 'reservations' ) . ' SET pending_emailed = 1 WHERE id = %d AND pending_emailed = 0',
				$id
			)
		);
		return 1 === (int) $updated;
	}

	/**
	 * Store gateway identifiers.
	 *
	 * @param int    $id      Reservation ID.
	 * @param string $gateway Gateway.
	 * @param string $ref     External reference.
	 */
	public static function update_gateway( int $id, string $gateway, string $ref ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'reservations' ),
			array(
				'gateway'      => sanitize_key( $gateway ),
				'gateway_ref'  => sanitize_text_field( $ref ),
				'updated_at'   => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Reservations for a WordPress user or matching guest email.
	 *
	 * @param int    $user_id User ID.
	 * @param string $email   Guest email.
	 * @return array<int, array>
	 */
	public static function for_guest( int $user_id, string $email ): array {
		global $wpdb;

		$email = sanitize_email( $email );
		$table = Schema::table( 'reservations' );
		if ( $user_id > 0 && is_email( $email ) ) {
			$sql = $wpdb->prepare(
				"SELECT * FROM {$table} WHERE user_id = %d OR guest_email = %s ORDER BY check_in DESC, id DESC",
				$user_id,
				$email
			);
		} elseif ( $user_id > 0 ) {
			$sql = $wpdb->prepare(
				"SELECT * FROM {$table} WHERE user_id = %d ORDER BY check_in DESC, id DESC",
				$user_id
			);
		} elseif ( is_email( $email ) ) {
			$sql = $wpdb->prepare(
				"SELECT * FROM {$table} WHERE guest_email = %s ORDER BY check_in DESC, id DESC",
				$email
			);
		} else {
			return array();
		}

		$rows = $wpdb->get_results( $sql, ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$items = array();
		foreach ( $rows as $row ) {
			$items[] = self::hydrate( $row );
		}
		return $items;
	}

	/**
	 * Attach unlinked reservations to a WordPress user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $email   Guest email.
	 */
	public static function claim_for_user( int $user_id, string $email ): void {
		global $wpdb;

		$user_id = (int) $user_id;
		$email   = sanitize_email( $email );
		if ( $user_id <= 0 || ! is_email( $email ) ) {
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . Schema::table( 'reservations' ) . ' SET user_id = %d, updated_at = %s WHERE guest_email = %s AND (user_id = 0 OR user_id IS NULL)',
				$user_id,
				current_time( 'mysql' ),
				$email
			)
		);
	}

	/**
	 * Link existing reservation emails to matching WordPress users.
	 */
	public static function backfill_user_ids(): void {
		global $wpdb;

		$reservations = Schema::table( 'reservations' );
		$users        = $wpdb->users;
		$wpdb->query(
			"UPDATE {$reservations} r
			INNER JOIN {$users} u ON u.user_email = r.guest_email
			SET r.user_id = u.ID
			WHERE (r.user_id = 0 OR r.user_id IS NULL)
			AND r.guest_email <> ''"
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Unique booking code.
	 *
	 * @return string
	 */
	public static function unique_code(): string {
		global $wpdb;
		$table = Schema::table( 'reservations' );
		do {
			$code = 'RBH-' . strtoupper( wp_generate_password( 8, false, false ) );
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE code = %s", $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} while ( $exists );
		return $code;
	}

	/**
	 * Attach display fields.
	 *
	 * @param array $row DB row.
	 * @return array
	 */
	private static function hydrate( array $row ): array {
		global $wpdb;
		$items = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM ' . Schema::table( 'reservation_items' ) . ' WHERE reservation_id = %d',
				(int) $row['id']
			),
			ARRAY_A
		) ?: array();

		$row['items']               = $items;
		$row['accommodation_title'] = get_the_title( (int) $row['accommodation_id'] );
		$row['unit_title']          = $row['unit_id'] ? get_the_title( (int) $row['unit_id'] ) : '';
		$row['id']                  = (int) $row['id'];
		$row['accommodation_id']    = (int) $row['accommodation_id'];
		$row['unit_id']             = $row['unit_id'] ? (int) $row['unit_id'] : null;
		$row['user_id']             = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;
		foreach ( array( 'subtotal', 'coupon_discount', 'promotion_percent', 'promotion_discount', 'fees_total', 'tax_total', 'tax_base', 'tax_state', 'tax_county', 'tax_city', 'tax_property', 'tax_lodging', 'tax_base_rate', 'tax_state_rate', 'tax_county_rate', 'tax_city_rate', 'tax_property_rate', 'tax_lodging_rate', 'grand_total', 'amount_due', 'amount_paid', 'cancel_percent', 'cancel_base', 'cancel_refund', 'satisfaction_refund' ) as $money ) {
			$row[ $money ] = isset( $row[ $money ] ) ? (float) $row[ $money ] : 0.0;
		}
		$row['coupon_code'] = (string) ( $row['coupon_code'] ?? '' );
		$row['refund_note'] = (string) ( $row['refund_note'] ?? '' );
		$row['cancel_override'] = ! empty( $row['cancel_override'] );
		$row['cancelled_by']    = (string) ( $row['cancelled_by'] ?? '' );
		$row['cancelled_at']    = (string) ( $row['cancelled_at'] ?? '' );
		$row['taxes'] = self::tax_lines_from_row( $row );
		return $row;
	}

	/**
	 * Stored tax lines for a reservation.
	 *
	 * @param array $row Reservation row.
	 * @return array<int, array<string, mixed>>
	 */
	public static function tax_lines_from_row( array $row ): array {
		$labels = array(
			'base'   => __( 'Base tax', 'rentbyhosting' ),
			'state'  => __( 'State tax', 'rentbyhosting' ),
			'county' => __( 'County tax', 'rentbyhosting' ),
			'city'     => __( 'City tax', 'rentbyhosting' ),
			'property' => __( 'Property tax', 'rentbyhosting' ),
			'lodging'  => __( 'Lodging tax', 'rentbyhosting' ),
		);
		$lines         = array();
		$has_breakdown = false;

		foreach ( $labels as $key => $label ) {
			$amount = (float) ( $row[ 'tax_' . $key ] ?? 0 );
			$rate   = (float) ( $row[ 'tax_' . $key . '_rate' ] ?? 0 );
			if ( $rate <= 0 && $amount <= 0 ) {
				continue;
			}
			$has_breakdown = true;
			$lines[]       = array(
				'key'    => $key,
				'label'  => $label,
				'rate'   => $rate,
				'amount' => $amount,
			);
		}

		if ( ! $has_breakdown ) {
			return array(
				array(
					'key'    => 'tax',
					'label'  => __( 'Tax', 'rentbyhosting' ),
					'rate'   => 0.0,
					'amount' => (float) ( $row['tax_total'] ?? 0 ),
				),
			);
		}

		return $lines;
	}
}
