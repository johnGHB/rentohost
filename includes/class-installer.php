<?php
/**
 * Activation, deactivation, and schema installation.
 *
 * @package RentByHosting
 */

namespace RentByHosting;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Database\Schema;
use RentByHosting\PostTypes\CondoUnit;

/**
 * Class Installer
 */
class Installer {

	/**
	 * Run on plugin activation.
	 */
	public static function activate(): void {
		try {
			add_filter( 'cron_schedules', array( Plugin::instance(), 'cron_schedules' ) );
			Schema::install();
			\RentByHosting\Booking\Store::backfill_user_ids();
			CondoUnit::register_post_type();
			self::schedule_events();

			if ( ! get_option( 'rh_settings' ) ) {
				update_option( 'rh_settings', self::default_settings() );
			}
			self::migrate_tax_settings();
			self::migrate_unit_taxes();
			self::migrate_default_unit_taxes();
			self::migrate_gateway_defaults();
			self::migrate_paypal_live_default();
			self::migrate_stay_time_defaults();
			self::migrate_paypal_fee_default();
			self::migrate_stripe_fee_default();
			self::migrate_venmo_fee_default();
			self::migrate_max_nights_default();
		} catch ( \Throwable $e ) {
			error_log( 'RentByHosting activation error: ' . $e->getMessage() );
		}
	}

	/**
	 * Upgrade schema when the stored DB version lags.
	 */
	public static function maybe_upgrade(): void {
		$current = (string) get_option( 'rh_db_version', '' );
		if ( $current !== (string) RENTBYHOSTING_DB_VERSION ) {
			Schema::install();
			\RentByHosting\Booking\Store::backfill_user_ids();
		}
		self::migrate_tax_settings();
		self::migrate_unit_taxes();
		self::migrate_default_unit_taxes();
		self::migrate_gateway_defaults();
		self::migrate_paypal_live_default();
		self::migrate_stay_time_defaults();
		self::migrate_paypal_fee_default();
		self::migrate_stripe_fee_default();
		self::migrate_venmo_fee_default();
		self::migrate_max_nights_default();
		\RentByHosting\Channel\Importer::migrate_default_color();
		\RentByHosting\Pricing\Promotion::migrate_start();
	}

	/**
	 * Store default state, county, and city rates on units that do not have them yet.
	 */
	public static function migrate_unit_taxes(): void {
		if ( get_option( 'rh_unit_taxes_ready' ) ) {
			return;
		}

		$units = \RentByHosting\PostTypes\CondoUnit::all();
		if ( empty( $units ) ) {
			return;
		}

		$rates = \RentByHosting\Settings::default_location_taxes();
		foreach ( $units as $unit ) {
			self::copy_unit_taxes( (int) $unit->ID, $rates );
		}

		update_option( 'rh_unit_taxes_ready', 1 );
	}

	/**
	 * Seed every condo unit with the default state, county, and city rates once.
	 */
	public static function migrate_default_unit_taxes(): void {
		if ( get_option( 'rh_unit_tax_defaults_ready' ) ) {
			return;
		}

		$rates = \RentByHosting\Settings::default_location_taxes();
		foreach ( \RentByHosting\PostTypes\CondoUnit::all() as $unit ) {
			update_post_meta( (int) $unit->ID, '_rh_tax_state', $rates['state'] );
			update_post_meta( (int) $unit->ID, '_rh_tax_county', $rates['county'] );
			update_post_meta( (int) $unit->ID, '_rh_tax_city', $rates['city'] );
			update_post_meta( (int) $unit->ID, '_rh_tax_property', $rates['property'] );
			update_post_meta( (int) $unit->ID, '_rh_tax_lodging', $rates['lodging'] );
		}

		update_option( 'rh_unit_tax_defaults_ready', 1 );
	}

	/**
	 * Store state, county, and city rates on a unit when those values are missing.
	 *
	 * @param int                  $unit_id Condo unit ID.
	 * @param array<string, float> $rates   Rates keyed by state, county, and city.
	 */
	public static function copy_unit_taxes( int $unit_id, array $rates ): void {
		foreach ( array( 'state', 'county', 'city', 'property', 'lodging' ) as $key ) {
			$meta_key = '_rh_tax_' . $key;
			if ( ! metadata_exists( 'post', $unit_id, $meta_key ) ) {
				update_post_meta( $unit_id, $meta_key, \RentByHosting\Settings::clamp_tax_rate( $rates[ $key ] ?? 0 ) );
			}
		}
	}

	/**
	 * Keep the Settings tax as the reservation base rate and add location rates.
	 */
	public static function migrate_tax_settings(): void {
		$stored = get_option( 'rh_settings', array() );
		if ( ! is_array( $stored ) ) {
			return;
		}

		$changed = false;
		$defaults = \RentByHosting\Settings::default_location_taxes();
		foreach ( array( 'tax_state' => 'state', 'tax_county' => 'county', 'tax_city' => 'city', 'tax_property' => 'property', 'tax_lodging' => 'lodging' ) as $setting => $key ) {
			if ( ! isset( $stored[ $setting ] ) ) {
				$stored[ $setting ] = $defaults[ $key ];
				$changed            = true;
			}
		}

		if ( empty( $stored['tax_base_ready'] ) ) {
			$base   = (float) ( $stored['tax_rate'] ?? 0 );
			$state  = (float) $stored['tax_state'];
			$county = (float) $stored['tax_county'];
			$city   = (float) $stored['tax_city'];

			if ( $base > 0 && abs( $state - $base ) < 0.0001 && $county <= 0 && $city <= 0 ) {
				$stored['tax_state'] = 0;
				$state               = 0.0;
			}

			$combined = $state + $county + $city;
			if ( $combined > 0 && abs( $base - $combined ) < 0.0001 ) {
				$stored['tax_rate'] = 0;
			}

			$stored['tax_base_ready'] = 1;
			$changed                  = true;
		}

		if ( $changed ) {
			update_option( 'rh_settings', $stored );
		}
	}

	/**
	 * Turn Stripe and PayPal on once for installs that still use the old off defaults.
	 */
	public static function migrate_gateway_defaults(): void {
		$stored = get_option( 'rh_settings', array() );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			return;
		}
		if ( ! empty( $stored['gateways_default_ready'] ) ) {
			return;
		}

		$stored['stripe_enabled']         = 1;
		$stored['paypal_enabled']         = 1;
		$stored['gateways_default_ready'] = 1;
		update_option( 'rh_settings', $stored );
	}

	/**
	 * Use live PayPal unless sandbox is checked later.
	 */
	public static function migrate_paypal_live_default(): void {
		$stored = get_option( 'rh_settings', array() );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			return;
		}
		if ( ! empty( $stored['paypal_live_default_ready'] ) ) {
			return;
		}

		$stored['paypal_sandbox']            = 0;
		$stored['paypal_live_default_ready'] = 1;
		update_option( 'rh_settings', $stored );
	}

	/**
	 * Set check-in to 4 PM and check-out to 10 AM CST when the old defaults are still stored.
	 */
	public static function migrate_stay_time_defaults(): void {
		$stored = get_option( 'rh_settings', array() );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			return;
		}
		if ( ! empty( $stored['stay_time_defaults_ready'] ) ) {
			return;
		}

		$check_in  = (string) ( $stored['check_in_time'] ?? '' );
		$check_out = (string) ( $stored['check_out_time'] ?? '' );
		if ( '' === $check_in || '15:00' === $check_in ) {
			$stored['check_in_time'] = '16:00';
		}
		if ( '' === $check_out || '11:00' === $check_out ) {
			$stored['check_out_time'] = '10:00';
		}

		$stored['stay_time_defaults_ready'] = 1;
		update_option( 'rh_settings', $stored );
	}

	/**
	 * Store the default 3% PayPal transaction fee when it has not been set.
	 */
	public static function migrate_paypal_fee_default(): void {
		$stored = get_option( 'rh_settings', array() );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			return;
		}
		if ( isset( $stored['paypal_fee_percent'] ) ) {
			return;
		}

		$stored['paypal_fee_percent'] = 3;
		update_option( 'rh_settings', $stored );
	}

	/**
	 * Store the default 3% Stripe transaction fee when it has not been set.
	 */
	public static function migrate_stripe_fee_default(): void {
		$stored = get_option( 'rh_settings', array() );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			return;
		}
		if ( isset( $stored['stripe_fee_percent'] ) ) {
			return;
		}

		$stored['stripe_fee_percent'] = 3;
		update_option( 'rh_settings', $stored );
	}

	/**
	 * Store the default 3% Venmo transaction fee when it has not been set.
	 */
	public static function migrate_venmo_fee_default(): void {
		$stored = get_option( 'rh_settings', array() );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			return;
		}
		if ( isset( $stored['venmo_fee_percent'] ) ) {
			return;
		}

		$stored['venmo_fee_percent'] = 3;
		update_option( 'rh_settings', $stored );
	}

	/**
	 * Store the default 180 Max Reservation Nights when the previous default is still stored.
	 */
	public static function migrate_max_nights_default(): void {
		$stored = get_option( 'rh_settings', array() );
		if ( ! is_array( $stored ) || empty( $stored ) ) {
			return;
		}
		if ( ! empty( $stored['max_nights_default_ready'] ) ) {
			return;
		}

		if ( ! isset( $stored['max_nights'] ) || 0 === (int) $stored['max_nights'] ) {
			$stored['max_nights'] = 180;
		}

		$stored['max_nights_default_ready'] = 1;
		update_option( 'rh_settings', $stored );
	}

	/**
	 * Run on plugin deactivation.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'rh_ical_sync' );
		wp_clear_scheduled_hook( 'rh_expire_holds' );
	}

	/**
	 * Schedule background events.
	 */
	public static function schedule_events(): void {
		if ( ! wp_next_scheduled( 'rh_ical_sync' ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'rh_fifteen_minutes', 'rh_ical_sync' );
		}
		if ( ! wp_next_scheduled( 'rh_expire_holds' ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'rh_five_minutes', 'rh_expire_holds' );
		}
	}

	/**
	 * Default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array(
			'currency'               => 'USD',
			'currency_symbol'        => '$',
			'currency_position'      => 'before',
			'date_format'            => 'Y-m-d',
			'check_in_time'          => '16:00',
			'check_out_time'         => '10:00',
			'stay_time_defaults_ready' => 1,
			'tax_rate'               => 0,
			'tax_state'              => 6,
			'tax_county'             => 6,
			'tax_city'               => 1,
			'tax_property'           => 0,
			'tax_lodging'            => 0,
			'payment_policy'         => 'full',
			'deposit_amount'         => 0,
			'deposit_percent'        => 30,
			'hold_minutes'           => 15,
			'unconfirmed_account_days' => 3,
			'message_thread_retention' => '1y',
			'promotion_percent'      => 0,
			'promotion_message'      => '',
			'promotion_period'       => '1m',
			'promotion_start'        => '',
			'about_me_photo'         => 0,
			'about_me_name'          => '',
			'about_me_page'          => 0,
			'min_nights'             => 1,
			'max_nights'             => 180,
			'max_nights_default_ready' => 1,
			'max_reservation_time'   => '1y',
			'admin_email'            => get_option( 'admin_email' ),
			'from_name'              => get_bloginfo( 'name' ),
			'from_email'             => get_option( 'admin_email' ),
			'stripe_enabled'         => 1,
			'stripe_test_mode'       => 1,
			'stripe_pk'              => '',
			'stripe_sk'              => '',
			'stripe_whsec'           => '',
			'stripe_fee_percent'     => 3,
			'paypal_enabled'         => 1,
			'paypal_sandbox'         => 0,
			'paypal_email'           => '',
			'paypal_fee_percent'     => 3,
			'zelle_identity'         => '',
			'venmo_id'               => '',
			'venmo_fee_percent'      => 3,
			'venmo_deadline_minutes' => 60,
			'venmo_reminder_hours'   => 12,
			'venmo_cutoff_hours'     => 24,
			'gateways_default_ready' => 1,
			'paypal_live_default_ready' => 1,
			'cancellation_default_percent' => 0,
			'cancellation_rules'     => \RentByHosting\Booking\Cancellation::default_rules(),
			'coupons'                => array(),
			'damage_protection_fee'  => 49,
			'damage_protection_coverage' => 1000,
			'reservation_color'      => '#e07912',
			'ical_token_salt'        => wp_generate_password( 32, false, false ),
		);
	}
}
