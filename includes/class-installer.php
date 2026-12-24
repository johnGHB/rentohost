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
			self::migrate_gateway_defaults();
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
		self::migrate_gateway_defaults();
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
		foreach ( array( 'tax_state', 'tax_county', 'tax_city' ) as $key ) {
			if ( ! isset( $stored[ $key ] ) ) {
				$stored[ $key ] = 0;
				$changed        = true;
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
			'check_in_time'          => '15:00',
			'check_out_time'         => '11:00',
			'tax_rate'               => 0,
			'tax_state'              => 0,
			'tax_county'             => 0,
			'tax_city'               => 0,
			'payment_policy'         => 'full',
			'deposit_amount'         => 0,
			'deposit_percent'        => 30,
			'hold_minutes'           => 15,
			'min_nights'             => 1,
			'admin_email'            => get_option( 'admin_email' ),
			'from_name'              => get_bloginfo( 'name' ),
			'from_email'             => get_option( 'admin_email' ),
			'stripe_enabled'         => 1,
			'stripe_test_mode'       => 1,
			'stripe_pk'              => '',
			'stripe_sk'              => '',
			'stripe_whsec'           => '',
			'paypal_enabled'         => 1,
			'paypal_sandbox'         => 1,
			'paypal_email'           => '',
			'zelle_identity'         => '',
			'gateways_default_ready' => 1,
			'ical_token_salt'        => wp_generate_password( 32, false, false ),
		);
	}
}
