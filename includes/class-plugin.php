<?php
/**
 * Main plugin orchestrator.
 *
 * @package RentByHosting
 */

namespace RentByHosting;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Admin\Admin;
use RentByHosting\Availability\Holds;
use RentByHosting\Booking\Engine as BookingEngine;
use RentByHosting\Booking\Reservations;
use RentByHosting\Channel\Exporter;
use RentByHosting\Channel\Importer;
use RentByHosting\Frontend\AboutMe;
use RentByHosting\Frontend\Accounts;
use RentByHosting\Frontend\Comments;
use RentByHosting\Frontend\Contact;
use RentByHosting\Frontend\Posts;
use RentByHosting\Frontend\Assets;
use RentByHosting\Frontend\Blocks;
use RentByHosting\Frontend\Elementor;
use RentByHosting\Frontend\MediaText;
use RentByHosting\Frontend\Messages;
use RentByHosting\Frontend\NavMenu;
use RentByHosting\Frontend\PendingBanner;
use RentByHosting\Frontend\Shortcodes;
use RentByHosting\Frontend\Templates;
use RentByHosting\Notifications\Mailer;
use RentByHosting\Payments\Stripe;
use RentByHosting\Payments\Venmo;
use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\REST\Controller;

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
		Installer::maybe_upgrade();
		CondoUnit::register();
		Reservations::register();
		NavMenu::register();
		AboutMe::register();
		PendingBanner::register();
		Admin::register();
		Controller::register();
		Blocks::register();
		Shortcodes::register();
		MediaText::register();
		Accounts::register();
		Comments::register();
		Contact::register();
		Messages::register();
		Posts::register();
		Templates::register();
		Assets::register();
		Elementor::register();
		Exporter::register();
		Importer::register();
		Holds::register();
		BookingEngine::register();
		Stripe::register();
		Venmo::register();
		Mailer::register();

		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );
	}

	/**
	 * Custom cron intervals.
	 *
	 * @param mixed $schedules Existing schedules.
	 * @return array
	 */
	public function cron_schedules( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			$schedules = array();
		}
		$schedules['rh_fifteen_minutes'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 Minutes (RentByHosting)', 'rentbyhosting' ),
		);
		$schedules['rh_five_minutes']    = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 Minutes (RentByHosting)', 'rentbyhosting' ),
		);
		return $schedules;
	}
}
