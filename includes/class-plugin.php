<?php
/**
 * Main plugin orchestrator.
 *
 * @package RentoHost
 */

namespace RentoHost;

defined( 'ABSPATH' ) || exit;

use RentoHost\Admin\Admin;
use RentoHost\Availability\Holds;
use RentoHost\Booking\Reservations;
use RentoHost\Channel\Exporter;
use RentoHost\Channel\Importer;
use RentoHost\Frontend\Assets;
use RentoHost\Frontend\Blocks;
use RentoHost\Frontend\Elementor;
use RentoHost\Frontend\Shortcodes;
use RentoHost\Frontend\Templates;
use RentoHost\Notifications\Mailer;
use RentoHost\Payments\PayPal;
use RentoHost\Payments\Stripe;
use RentoHost\PostTypes\AccommodationType;
use RentoHost\PostTypes\RoomUnit;
use RentoHost\REST\Controller;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Get singleton.
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot plugin services.
	 */
	public function boot(): void {
		AccommodationType::register();
		RoomUnit::register();
		Reservations::register();
		Admin::register();
		Controller::register();
		Blocks::register();
		Shortcodes::register();
		Templates::register();
		Assets::register();
		Elementor::register();
		Exporter::register();
		Importer::register();
		Holds::register();
		Stripe::register();
		PayPal::register();
		Mailer::register();

		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );
		add_action( 'init', array( $this, 'maybe_flush_rewrites' ) );
	}

	/**
	 * Custom cron intervals.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function cron_schedules( array $schedules ): array {
		$schedules['rh_fifteen_minutes'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 Minutes (RentoHost)', 'rentohost' ),
		);
		$schedules['rh_five_minutes']    = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 Minutes (RentoHost)', 'rentohost' ),
		);
		return $schedules;
	}

	/**
	 * Flush rewrite rules once after activation.
	 */
	public function maybe_flush_rewrites(): void {
		if ( get_option( 'rh_flush_rewrite' ) ) {
			flush_rewrite_rules();
			delete_option( 'rh_flush_rewrite' );
		}
	}
}
