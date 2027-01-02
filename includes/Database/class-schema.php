<?php
/**
 * Custom table schema.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Class Schema
 */
class Schema {

	/**
	 * Create or upgrade custom tables.
	 */
	public static function install(): void {
		global $wpdb;

		$upgrade = ABSPATH . 'wp-admin/includes/upgrade.php';
		if ( ! is_readable( $upgrade ) ) {
			return;
		}
		require_once $upgrade;
		if ( ! function_exists( 'dbDelta' ) ) {
			return;
		}

		$charset = $wpdb->get_charset_collate();
		$prefix  = $wpdb->prefix;

		$ledger = "CREATE TABLE {$prefix}rh_ledger (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			unit_id bigint(20) unsigned NOT NULL,
			stay_date date NOT NULL,
			reservation_id bigint(20) unsigned DEFAULT NULL,
			source varchar(40) NOT NULL DEFAULT 'direct',
			status varchar(20) NOT NULL DEFAULT 'booked',
			label varchar(191) NOT NULL DEFAULT '',
			external_uid varchar(191) DEFAULT NULL,
			expires_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY unit_date (unit_id, stay_date),
			KEY stay_date (stay_date),
			KEY reservation_id (reservation_id),
			KEY status_expires (status, expires_at),
			KEY source (source)
		) {$charset};";

		$pricing = "CREATE TABLE {$prefix}rh_pricing_rules (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accommodation_id bigint(20) unsigned NOT NULL,
			rule_type varchar(20) NOT NULL DEFAULT 'range',
			label varchar(191) NOT NULL DEFAULT '',
			start_date date NOT NULL,
			end_date date NOT NULL,
			days_of_week tinyint(3) unsigned NOT NULL DEFAULT 127,
			price decimal(12,2) NOT NULL DEFAULT 0.00,
			flat_rate tinyint(1) NOT NULL DEFAULT 0,
			repeat_yearly tinyint(1) NOT NULL DEFAULT 0,
			priority int(11) NOT NULL DEFAULT 10,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY accommodation_dates (accommodation_id, start_date, end_date)
		) {$charset};";

		$fees = "CREATE TABLE {$prefix}rh_fees (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			accommodation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(191) NOT NULL,
			description text NULL,
			amount decimal(12,2) NOT NULL DEFAULT 0.00,
			calculation varchar(30) NOT NULL DEFAULT 'fixed',
			required tinyint(1) NOT NULL DEFAULT 0,
			active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY accommodation_id (accommodation_id)
		) {$charset};";

		$reservations = "CREATE TABLE {$prefix}rh_reservations (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			code varchar(40) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			accommodation_id bigint(20) unsigned NOT NULL,
			unit_id bigint(20) unsigned DEFAULT NULL,
			check_in date NOT NULL,
			check_out date NOT NULL,
			nights smallint(5) unsigned NOT NULL DEFAULT 1,
			adults smallint(5) unsigned NOT NULL DEFAULT 1,
			children smallint(5) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			guest_name varchar(191) NOT NULL DEFAULT '',
			guest_email varchar(191) NOT NULL DEFAULT '',
			guest_phone varchar(80) NOT NULL DEFAULT '',
			guest_notes text NULL,
			subtotal decimal(12,2) NOT NULL DEFAULT 0.00,
			coupon_code varchar(40) NOT NULL DEFAULT '',
			coupon_discount decimal(12,2) NOT NULL DEFAULT 0.00,
			promotion_percent decimal(8,4) NOT NULL DEFAULT 0.0000,
			promotion_discount decimal(12,2) NOT NULL DEFAULT 0.00,
			fees_total decimal(12,2) NOT NULL DEFAULT 0.00,
			tax_total decimal(12,2) NOT NULL DEFAULT 0.00,
			tax_base decimal(12,2) NOT NULL DEFAULT 0.00,
			tax_state decimal(12,2) NOT NULL DEFAULT 0.00,
			tax_county decimal(12,2) NOT NULL DEFAULT 0.00,
			tax_city decimal(12,2) NOT NULL DEFAULT 0.00,
			tax_property decimal(12,2) NOT NULL DEFAULT 0.00,
			tax_lodging decimal(12,2) NOT NULL DEFAULT 0.00,
			tax_base_rate decimal(8,4) NOT NULL DEFAULT 0.0000,
			tax_state_rate decimal(8,4) NOT NULL DEFAULT 0.0000,
			tax_county_rate decimal(8,4) NOT NULL DEFAULT 0.0000,
			tax_city_rate decimal(8,4) NOT NULL DEFAULT 0.0000,
			tax_property_rate decimal(8,4) NOT NULL DEFAULT 0.0000,
			tax_lodging_rate decimal(8,4) NOT NULL DEFAULT 0.0000,
			grand_total decimal(12,2) NOT NULL DEFAULT 0.00,
			amount_due decimal(12,2) NOT NULL DEFAULT 0.00,
			amount_paid decimal(12,2) NOT NULL DEFAULT 0.00,
			payment_method varchar(40) NOT NULL DEFAULT '',
			payment_policy varchar(20) NOT NULL DEFAULT 'full',
			gateway varchar(40) NOT NULL DEFAULT '',
			gateway_ref varchar(191) NOT NULL DEFAULT '',
			hold_token varchar(64) NOT NULL DEFAULT '',
			currency varchar(10) NOT NULL DEFAULT 'USD',
			cancelled_at datetime DEFAULT NULL,
			cancelled_by varchar(20) NOT NULL DEFAULT '',
			cancel_percent decimal(8,4) NOT NULL DEFAULT 0.0000,
			cancel_base decimal(12,2) NOT NULL DEFAULT 0.00,
			cancel_refund decimal(12,2) NOT NULL DEFAULT 0.00,
			cancel_override tinyint(1) NOT NULL DEFAULT 0,
			satisfaction_refund decimal(12,2) NOT NULL DEFAULT 0.00,
			refund_note text NULL,
			venmo_deadline datetime DEFAULT NULL,
			venmo_sender varchar(191) NOT NULL DEFAULT '',
			venmo_reported_at datetime DEFAULT NULL,
			venmo_reminded_at datetime DEFAULT NULL,
			venmo_reminders tinyint(3) unsigned NOT NULL DEFAULT 0,
			prior_gateway varchar(40) NOT NULL DEFAULT '',
			reopened_at datetime DEFAULT NULL,
			pending_emailed tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code),
			KEY status (status),
			KEY unit_dates (unit_id, check_in, check_out),
			KEY guest_email (guest_email),
			KEY user_id (user_id)
		) {$charset};";

		$items = "CREATE TABLE {$prefix}rh_reservation_items (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			reservation_id bigint(20) unsigned NOT NULL,
			fee_id bigint(20) unsigned DEFAULT NULL,
			name varchar(191) NOT NULL,
			amount decimal(12,2) NOT NULL DEFAULT 0.00,
			qty smallint(5) unsigned NOT NULL DEFAULT 1,
			PRIMARY KEY  (id),
			KEY reservation_id (reservation_id)
		) {$charset};";

		$threads = "CREATE TABLE {$prefix}rh_message_threads (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			guest_user_id bigint(20) unsigned NOT NULL,
			guest_name varchar(191) NOT NULL DEFAULT '',
			last_message_at datetime NOT NULL,
			last_preview varchar(191) NOT NULL DEFAULT '',
			last_sender varchar(20) NOT NULL DEFAULT '',
			guest_read_at datetime DEFAULT NULL,
			admin_read_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY guest_user_id (guest_user_id),
			KEY last_message_at (last_message_at)
		) {$charset};";

		$messages = "CREATE TABLE {$prefix}rh_messages (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			thread_id bigint(20) unsigned NOT NULL,
			sender_user_id bigint(20) unsigned NOT NULL,
			sender_role varchar(20) NOT NULL DEFAULT 'guest',
			body text NOT NULL,
			attachment_id bigint(20) unsigned NOT NULL DEFAULT 0,
			attachment_type varchar(20) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY thread_created (thread_id, created_at)
		) {$charset};";

		$calendar_rates = "CREATE TABLE {$prefix}rh_calendar_rates (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			unit_id bigint(20) unsigned NOT NULL,
			stay_date date NOT NULL,
			price decimal(12,2) NOT NULL DEFAULT 0.00,
			priority int(11) NOT NULL DEFAULT 100,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY unit_date (unit_id, stay_date),
			KEY stay_date (stay_date)
		) {$charset};";

		$gap_overrides = "CREATE TABLE {$prefix}rh_gap_overrides (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			unit_id bigint(20) unsigned NOT NULL,
			stay_date date NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY unit_date (unit_id, stay_date),
			KEY stay_date (stay_date)
		) {$charset};";

		$ical = "CREATE TABLE {$prefix}rh_ical_sources (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			unit_id bigint(20) unsigned NOT NULL,
			label varchar(191) NOT NULL DEFAULT '',
			url text NOT NULL,
			color varchar(7) NOT NULL DEFAULT '#e75480',
			last_synced datetime DEFAULT NULL,
			last_status varchar(20) NOT NULL DEFAULT 'pending',
			last_error text NULL,
			active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY unit_id (unit_id)
		) {$charset};";

		dbDelta( $ledger );
		dbDelta( $pricing );
		dbDelta( $fees );
		dbDelta( $reservations );
		dbDelta( $items );
		dbDelta( $threads );
		dbDelta( $messages );
		dbDelta( $calendar_rates );
		dbDelta( $gap_overrides );
		dbDelta( $ical );
		self::allow_multiple_guest_threads();
		\RentByHosting\Pricing\CalendarRates::migrate_from_rules();

		update_option( 'rh_db_version', RENTBYHOSTING_DB_VERSION );
	}

	/**
	 * Allow more than one message thread for the same guest.
	 */
	private static function allow_multiple_guest_threads(): void {
		global $wpdb;

		$table   = $wpdb->prefix . 'rh_message_threads';
		$indexes = $wpdb->get_results( "SHOW INDEX FROM {$table} WHERE Key_name = 'guest_user_id'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! is_array( $indexes ) || ! $indexes ) {
			return;
		}

		$unique = false;
		foreach ( $indexes as $index ) {
			if ( isset( $index->Non_unique ) && 0 === (int) $index->Non_unique ) {
				$unique = true;
				break;
			}
		}
		if ( ! $unique ) {
			return;
		}

		$wpdb->query( "ALTER TABLE {$table} DROP INDEX guest_user_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "ALTER TABLE {$table} ADD KEY guest_user_id (guest_user_id)" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Table name helper.
	 *
	 * @param string $name Unprefixed logical name.
	 * @return string
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'rh_' . $name;
	}
}
