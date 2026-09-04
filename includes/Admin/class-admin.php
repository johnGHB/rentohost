<?php
/**
 * Admin menus and notices.
 *
 * @package RentoHost
 */

namespace RentoHost\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin
 */
class Admin {

	/**
	 * Register admin services.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_init', array( SettingsPage::class, 'handle' ) );
		add_action( 'admin_init', array( ReservationsPage::class, 'handle' ) );
		add_action( 'admin_init', array( PricingPage::class, 'handle' ) );
		add_action( 'admin_init', array( FeesPage::class, 'handle' ) );
		add_action( 'admin_init', array( ChannelsPage::class, 'handle' ) );
		add_action( 'add_meta_boxes', array( MetaBoxes::class, 'register' ) );
		add_action( 'save_post_rh_accommodation', array( MetaBoxes::class, 'save_accommodation' ) );
		add_action( 'save_post_rh_room_unit', array( MetaBoxes::class, 'save_unit' ) );
		add_filter( 'manage_rh_accommodation_posts_columns', array( __CLASS__, 'type_columns' ) );
		add_action( 'manage_rh_accommodation_posts_custom_column', array( __CLASS__, 'type_column' ), 10, 2 );
		add_filter( 'manage_rh_room_unit_posts_columns', array( __CLASS__, 'unit_columns' ) );
		add_action( 'manage_rh_room_unit_posts_custom_column', array( __CLASS__, 'unit_column' ), 10, 2 );
	}

	/**
	 * Top-level menu.
	 */
	public static function menu(): void {
		add_menu_page(
			__( 'RentoHost', 'rentohost' ),
			__( 'RentoHost', 'rentohost' ),
			'manage_options',
			'rentohost',
			array( Dashboard::class, 'render' ),
			'dashicons-building',
			26
		);

		add_submenu_page( 'rentohost', __( 'Dashboard', 'rentohost' ), __( 'Dashboard', 'rentohost' ), 'manage_options', 'rentohost', array( Dashboard::class, 'render' ) );
		add_submenu_page( 'rentohost', __( 'Reservations', 'rentohost' ), __( 'Reservations', 'rentohost' ), 'manage_options', 'rentohost-reservations', array( ReservationsPage::class, 'render' ) );
		add_submenu_page( 'rentohost', __( 'Pricing', 'rentohost' ), __( 'Pricing', 'rentohost' ), 'manage_options', 'rentohost-pricing', array( PricingPage::class, 'render' ) );
		add_submenu_page( 'rentohost', __( 'Fees & Add-ons', 'rentohost' ), __( 'Fees & Add-ons', 'rentohost' ), 'manage_options', 'rentohost-fees', array( FeesPage::class, 'render' ) );
		add_submenu_page( 'rentohost', __( 'Occupancy Calendar', 'rentohost' ), __( 'Occupancy', 'rentohost' ), 'manage_options', 'rentohost-calendar', array( CalendarPage::class, 'render' ) );
		add_submenu_page( 'rentohost', __( 'Channel Manager', 'rentohost' ), __( 'Channel Manager', 'rentohost' ), 'manage_options', 'rentohost-channels', array( ChannelsPage::class, 'render' ) );
		add_submenu_page( 'rentohost', __( 'Settings', 'rentohost' ), __( 'Settings', 'rentohost' ), 'manage_options', 'rentohost-settings', array( SettingsPage::class, 'render' ) );
	}

	/**
	 * Admin CSS/JS.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( string $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = $screen->id ?? '';
		$is_rh     = false !== strpos( $hook, 'rentohost' ) || in_array( $screen_id, array( 'rh_accommodation', 'rh_room_unit' ), true );
		if ( ! $is_rh && ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		wp_enqueue_style( 'rh-admin', RENTOHOST_URL . 'assets/css/admin.css', array(), RENTOHOST_VERSION );
		wp_enqueue_media();
		wp_enqueue_script( 'rh-admin', RENTOHOST_URL . 'assets/js/admin.js', array( 'jquery' ), RENTOHOST_VERSION, true );

		if ( false !== strpos( $hook, 'rentohost-pricing' ) || false !== strpos( $hook, 'rentohost-calendar' ) ) {
			wp_enqueue_script( 'rh-admin-calendar', RENTOHOST_URL . 'assets/js/admin-calendar.js', array( 'rh-admin' ), RENTOHOST_VERSION, true );
		}

		wp_localize_script(
			'rh-admin',
			'rhAdmin',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'rest'  => esc_url_raw( rest_url( 'rentohost/v1/' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Type list columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function type_columns( array $columns ): array {
		$columns['rh_price']     = __( 'Base Rate', 'rentohost' );
		$columns['rh_occupancy'] = __( 'Occupancy', 'rentohost' );
		$columns['rh_units']     = __( 'Rooms', 'rentohost' );
		return $columns;
	}

	/**
	 * Type column values.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id ID.
	 */
	public static function type_column( string $column, int $post_id ): void {
		if ( 'rh_price' === $column ) {
			echo esc_html( \RentoHost\Settings::format_money( (float) get_post_meta( $post_id, '_rh_base_price', true ) ) );
		}
		if ( 'rh_occupancy' === $column ) {
			printf(
				'%d / %d',
				(int) get_post_meta( $post_id, '_rh_max_adults', true ),
				(int) get_post_meta( $post_id, '_rh_max_children', true )
			);
		}
		if ( 'rh_units' === $column ) {
			echo (int) count( \RentoHost\PostTypes\RoomUnit::ids_for_type( $post_id, false ) );
		}
	}

	/**
	 * Unit columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function unit_columns( array $columns ): array {
		$columns['rh_type']   = __( 'Accommodation Type', 'rentohost' );
		$columns['rh_status'] = __( 'Status', 'rentohost' );
		return $columns;
	}

	/**
	 * Unit column values.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id ID.
	 */
	public static function unit_column( string $column, int $post_id ): void {
		if ( 'rh_type' === $column ) {
			$type = (int) get_post_meta( $post_id, '_rh_accommodation_id', true );
			echo $type ? esc_html( get_the_title( $type ) ) : '—';
		}
		if ( 'rh_status' === $column ) {
			$status = get_post_meta( $post_id, '_rh_unit_status', true ) ?: 'active';
			echo esc_html( $status );
		}
	}
}
