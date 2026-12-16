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
			CondoUnit::register_post_type();
			self::schedule_events();

			if ( ! get_option( 'rh_settings' ) ) {
				update_option( 'rh_settings', self::default_settings() );
			}
		} catch ( \Throwable $e ) {
			error_log( 'RentByHosting activation error: ' . $e->getMessage() );
		}
	}

	/**
	 * Upgrade schema when the stored DB version lags.
	 */
	public static function maybe_upgrade(): void {
		$current = (string) get_option( 'rh_db_version', '' );
		if ( $current === (string) RENTBYHOSTING_DB_VERSION ) {
			return;
		}
		Schema::install();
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
			'currency'           => 'USD',
			'currency_symbol'    => '$',
			'currency_position'  => 'before',
			'date_format'        => 'Y-m-d',
			'check_in_time'      => '15:00',
			'check_out_time'     => '11:00',
			'tax_rate'           => 0,
			'payment_policy'     => 'full',
			'deposit_amount'     => 0,
			'deposit_percent'    => 30,
			'hold_minutes'       => 15,
			'min_nights'         => 1,
			'admin_email'        => get_option( 'admin_email' ),
			'from_name'          => get_bloginfo( 'name' ),
			'from_email'         => get_option( 'admin_email' ),
			'stripe_enabled'     => 0,
			'stripe_test_mode'   => 1,
			'stripe_pk'          => '',
			'stripe_sk'          => '',
			'stripe_whsec'       => '',
			'paypal_enabled'     => 0,
			'paypal_sandbox'     => 1,
			'paypal_email'       => '',
			'ical_token_salt'    => wp_generate_password( 32, false, false ),
		);
	}
}
