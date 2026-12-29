<?php
/**
 * Admin menus and notices.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Availability\Ledger;
use RentByHosting\PostTypes\CondoUnit;

/**
 * Class Admin
 */
class Admin {

	/**
	 * Register admin services.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'order_dashboard_first' ), 99 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( SettingsPage::class, 'handle' ) );
		add_action( 'admin_init', array( CancellationsPage::class, 'handle' ) );
		add_action( 'admin_init', array( CouponsPage::class, 'handle' ) );
		add_action( 'admin_init', array( ReservationsPage::class, 'handle' ) );
		add_action( 'admin_init', array( PricingPage::class, 'handle' ) );
		add_action( 'admin_init', array( TaxPage::class, 'handle' ) );
		add_action( 'admin_init', array( FeesPage::class, 'handle' ) );
		add_action( 'admin_init', array( ChannelsPage::class, 'handle' ) );
		add_action( 'admin_init', array( CalendarPage::class, 'handle' ) );
		add_action( 'admin_init', array( MonthCalendarPage::class, 'handle' ) );
		add_action( 'wp_ajax_rh_set_calendar_rate', array( CalendarPage::class, 'ajax_set_rate' ) );
		add_action( 'wp_ajax_rh_set_gap_override', array( MonthCalendarPage::class, 'ajax_set_override' ) );
		add_action( 'add_meta_boxes', array( MetaBoxes::class, 'register' ), 20 );
		add_action( 'save_post_' . CondoUnit::SLUG, array( MetaBoxes::class, 'save_condo' ) );
		add_filter( 'manage_' . CondoUnit::SLUG . '_posts_columns', array( __CLASS__, 'condo_columns' ) );
		add_action( 'manage_' . CondoUnit::SLUG . '_posts_custom_column', array( __CLASS__, 'condo_column' ), 10, 2 );
		Users::register();
		GuestComments::register();
		GuestPosts::register();
	}

	/**
	 * Top-level menu.
	 */
	public static function menu(): void {
		add_menu_page(
			__( 'RentByHosting', 'rentbyhosting' ),
			__( 'RentByHosting', 'rentbyhosting' ),
			'manage_options',
			'rentbyhosting',
			array( Dashboard::class, 'render' ),
			'dashicons-building',
			26
		);

		add_submenu_page( 'rentbyhosting', __( 'Dashboard', 'rentbyhosting' ), __( 'Dashboard', 'rentbyhosting' ), 'manage_options', 'rentbyhosting', array( Dashboard::class, 'render' ) );
		add_submenu_page( 'rentbyhosting', __( 'Unit Calendar', 'rentbyhosting' ), __( 'Unit Calendar', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-calendar', array( CalendarPage::class, 'render' ) );
		add_submenu_page( 'rentbyhosting', __( 'Month Calendar', 'rentbyhosting' ), __( 'Month Calendar', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-month-calendar', array( MonthCalendarPage::class, 'render' ) );
		add_submenu_page( 'rentbyhosting', __( 'Reservations', 'rentbyhosting' ), __( 'Reservations', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-reservations', array( ReservationsPage::class, 'render' ) );
		add_submenu_page( 'rentbyhosting', __( 'Add Reservations', 'rentbyhosting' ), __( 'Add Reservations', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-add-reservation', array( ReservationsPage::class, 'render_add' ) );
		add_submenu_page( 'rentbyhosting', __( 'Pricing', 'rentbyhosting' ), __( 'Pricing', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-pricing', array( PricingPage::class, 'render' ) );
		add_submenu_page( 'rentbyhosting', __( 'Taxes', 'rentbyhosting' ), __( 'Taxes', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-taxes', array( TaxPage::class, 'render' ) );
		add_submenu_page( 'rentbyhosting', __( 'Fees & Add-ons', 'rentbyhosting' ), __( 'Fees & Add-ons', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-fees', array( FeesPage::class, 'render' ) );
		add_submenu_page( 'rentbyhosting', __( 'Cancellations', 'rentbyhosting' ), __( 'Cancellations', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-cancellations', array( CancellationsPage::class, 'render' ) );
		add_submenu_page( 'rentbyhosting', __( 'Coupons', 'rentbyhosting' ), __( 'Coupons', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-coupons', array( CouponsPage::class, 'render' ) );
		add_submenu_page( 'rentbyhosting', __( 'Channel Manager', 'rentbyhosting' ), __( 'Channel Manager', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-channels', array( ChannelsPage::class, 'render' ) );
		add_submenu_page( 'rentbyhosting', __( 'Settings', 'rentbyhosting' ), __( 'Settings', 'rentbyhosting' ), 'manage_options', 'rentbyhosting-settings', array( SettingsPage::class, 'render' ) );
	}

	/**
	 * Keep Dashboard at the top of the RentByHosting menu, before Condo Units.
	 */
	public static function order_dashboard_first(): void {
		global $submenu;
		if ( empty( $submenu['rentbyhosting'] ) || ! is_array( $submenu['rentbyhosting'] ) ) {
			return;
		}

		$dashboard = null;
		$units     = array();
		$rest      = array();
		foreach ( $submenu['rentbyhosting'] as $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			if ( 'rentbyhosting' === $slug ) {
				if ( null === $dashboard ) {
					$item[0]   = __( 'Dashboard', 'rentbyhosting' );
					$dashboard = $item;
				}
				continue;
			}
			if ( false !== strpos( $slug, 'post_type=' . CondoUnit::SLUG ) ) {
				$units[] = $item;
				continue;
			}
			$rest[] = $item;
		}

		$ordered = array();
		if ( null !== $dashboard ) {
			$ordered[] = $dashboard;
		}
		$submenu['rentbyhosting'] = array_merge( $ordered, $units, $rest );
	}

	/**
	 * Admin CSS/JS.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ): void {
		$hook = is_string( $hook ) ? $hook : '';
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = $screen->id ?? '';
		$is_rh     = false !== strpos( $hook, 'rentbyhosting' ) || CondoUnit::SLUG === $screen_id || 'edit-' . CondoUnit::SLUG === $screen_id;
		if ( ! $is_rh && ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		wp_enqueue_style( 'rh-admin', RENTBYHOSTING_URL . 'assets/css/admin.css', array(), RENTBYHOSTING_VERSION );
		wp_enqueue_media();
		wp_enqueue_script( 'rh-number-steppers', RENTBYHOSTING_URL . 'assets/js/number-steppers.js', array(), RENTBYHOSTING_VERSION, true );
		wp_enqueue_script( 'rh-admin', RENTBYHOSTING_URL . 'assets/js/admin.js', array( 'jquery', 'rh-number-steppers' ), RENTBYHOSTING_VERSION, true );

		if ( false !== strpos( $hook, 'rentbyhosting-pricing' ) || false !== strpos( $hook, 'rentbyhosting-calendar' ) || false !== strpos( $hook, 'rentbyhosting-month-calendar' ) ) {
			$reserved = array();
			if ( false !== strpos( $hook, 'rentbyhosting-pricing' ) ) {
				$units = CondoUnit::all();
				$aid   = UnitMemory::resolve( $units, UnitMemory::PRICING );
				if ( $aid ) {
					$reserved = array_keys(
						Ledger::range_map(
							$aid,
							wp_date( 'Y-m-d', strtotime( '-2 years' ) ),
							wp_date( 'Y-m-d', strtotime( '+3 years' ) )
						)
					);
				}
			}
			wp_enqueue_script( 'rh-admin-calendar', RENTBYHOSTING_URL . 'assets/js/admin-calendar.js', array( 'rh-admin' ), RENTBYHOSTING_VERSION, true );
			wp_localize_script(
				'rh-admin-calendar',
				'rhPricingCal',
				array(
					'prev'     => __( 'Previous month', 'rentbyhosting' ),
					'next'     => __( 'Next month', 'rentbyhosting' ),
					'today'    => __( 'Today', 'rentbyhosting' ),
					'help'     => __( 'Click a start date and an end date on the calendar to fill the rule below. The Unit Calendar screen shows live inventory.', 'rentbyhosting' ),
					'reserved' => array_values( $reserved ),
					'weekdays' => array(
						__( 'Sun', 'rentbyhosting' ),
						__( 'Mon', 'rentbyhosting' ),
						__( 'Tue', 'rentbyhosting' ),
						__( 'Wed', 'rentbyhosting' ),
						__( 'Thu', 'rentbyhosting' ),
						__( 'Fri', 'rentbyhosting' ),
						__( 'Sat', 'rentbyhosting' ),
					),
				)
			);
			wp_localize_script(
				'rh-admin-calendar',
				'rhCalendar',
				array(
					'ajax'    => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'rh_calendar_rate' ),
					'symbol'  => \RentByHosting\Settings::get( 'currency_symbol', '$' ),
					'position'=> \RentByHosting\Settings::get( 'currency_position', 'before' ),
					'i18n'    => array(
						'saveError' => __( 'Could not save the rate.', 'rentbyhosting' ),
						'price'     => __( 'Enter a rate of 0 or more.', 'rentbyhosting' ),
						'reserved'  => __( 'These dates are already reserved. Rates cannot be changed for reserved dates.', 'rentbyhosting' ),
						'details'   => __( 'Reservation details', 'rentbyhosting' ),
						'select'    => __( 'Select one or more dates on the calendar.', 'rentbyhosting' ),
						'overrideError' => __( 'Could not save the gap day override.', 'rentbyhosting' ),
					),
				)
			);
			if ( false !== strpos( $hook, 'rentbyhosting-month-calendar' ) ) {
				wp_enqueue_script( 'rh-admin-month-calendar', RENTBYHOSTING_URL . 'assets/js/admin-month-calendar.js', array( 'rh-admin-calendar' ), RENTBYHOSTING_VERSION, true );
			}
		}

		wp_localize_script(
			'rh-admin',
			'rhAdmin',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'rest'  => esc_url_raw( rest_url( 'rentbyhosting/v1/' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					'bulkAction'  => __( 'Select an action.', 'rentbyhosting' ),
					'bulkNone'    => __( 'Select at least one reservation.', 'rentbyhosting' ),
					'bulkDelete'  => __( 'Delete the selected reservations? This cannot be undone.', 'rentbyhosting' ),
					'createUnit'  => __( 'Select a condo unit.', 'rentbyhosting' ),
					'refundNeed'  => __( 'Enter a refund amount and description.', 'rentbyhosting' ),
				),
			)
		);
	}

	/**
	 * Condo list columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function condo_columns( $columns ) {
		if ( ! is_array( $columns ) ) {
			return $columns;
		}
		unset( $columns['comments'] );
		$columns['rh_thumb']      = __( 'Image', 'rentbyhosting' );
		$columns['rh_title_line'] = __( 'Title line', 'rentbyhosting' );
		$columns['rh_price']      = __( 'Base Rate', 'rentbyhosting' );
		$columns['rh_occupancy']  = __( 'Occupancy', 'rentbyhosting' );
		$columns['rh_status']     = __( 'Status', 'rentbyhosting' );
		return $columns;
	}

	/**
	 * Condo column values.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id ID.
	 */
	public static function condo_column( string $column, int $post_id ): void {
		if ( 'rh_thumb' === $column ) {
			echo get_the_post_thumbnail( $post_id, array( 48, 48 ) ) ?: '—';
		}
		if ( 'rh_title_line' === $column ) {
			echo esc_html( (string) get_post_meta( $post_id, '_rh_title_line', true ) ?: '—' );
		}
		if ( 'rh_price' === $column ) {
			echo esc_html( \RentByHosting\Settings::format_money( (float) get_post_meta( $post_id, '_rh_base_price', true ) ) );
		}
		if ( 'rh_occupancy' === $column ) {
			printf(
				'%d / %d',
				(int) get_post_meta( $post_id, '_rh_max_adults', true ),
				(int) get_post_meta( $post_id, '_rh_max_children', true )
			);
		}
		if ( 'rh_status' === $column ) {
			$status = get_post_meta( $post_id, '_rh_unit_status', true ) ?: 'active';
			echo esc_html( $status );
		}
	}
}
