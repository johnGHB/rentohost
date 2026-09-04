<?php
/**
 * Front-end asset loader.
 *
 * @package RentoHost
 */

namespace RentoHost\Frontend;

defined( 'ABSPATH' ) || exit;

use RentoHost\Settings;

/**
 * Class Assets
 */
class Assets {

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
	}

	/**
	 * Enqueue when a block/shortcode is present or on plugin templates.
	 */
	public static function maybe_enqueue(): void {
		if ( is_admin() ) {
			return;
		}
		$load = is_singular( 'rh_accommodation' ) || get_query_var( 'rh_confirmation' );
		if ( ! $load && is_singular() ) {
			$post = get_post();
			if ( $post && ( has_shortcode( $post->post_content, 'rentohost_search' ) || has_block( 'rentohost/search-wizard', $post ) || has_block( 'rentohost/confirmation', $post ) ) ) {
				$load = true;
			}
		}
		if ( $load ) {
			self::enqueue();
		}
	}

	/**
	 * Enqueue CSS/JS.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( 'rh-frontend', RENTOHOST_URL . 'assets/css/frontend.css', array(), RENTOHOST_VERSION );
		wp_enqueue_script( 'rh-frontend', RENTOHOST_URL . 'assets/js/frontend-search.js', array(), RENTOHOST_VERSION, true );
		wp_localize_script(
			'rh-frontend',
			'rhApp',
			array(
				'rest'     => esc_url_raw( rest_url( 'rentohost/v1/' ) ),
				'nonce'    => wp_create_nonce( 'rh_checkout' ),
				'symbol'   => Settings::get( 'currency_symbol', '$' ),
				'position' => Settings::get( 'currency_position', 'before' ),
				'stripe'   => (bool) Settings::get( 'stripe_enabled' ),
				'paypal'   => (bool) Settings::get( 'paypal_enabled' ),
				'policy'   => Settings::get( 'payment_policy', 'full' ),
				'i18n'     => array(
					'searching'   => __( 'Searching availability…', 'rentohost' ),
					'none'        => __( 'No rooms available for those dates and occupancy.', 'rentohost' ),
					'error'       => __( 'Something went wrong. Please try again.', 'rentohost' ),
					'select'      => __( 'Select', 'rentohost' ),
					'from'        => __( 'From', 'rentohost' ),
					'night'       => __( 'night', 'rentohost' ),
					'nights'      => __( 'nights', 'rentohost' ),
					'units'       => __( 'available', 'rentohost' ),
					'continue'    => __( 'Continue', 'rentohost' ),
					'back'        => __( 'Back', 'rentohost' ),
					'pay'         => __( 'Pay now', 'rentohost' ),
					'confirm'     => __( 'Confirm reservation', 'rentohost' ),
					'arrival'     => __( 'Pay on arrival', 'rentohost' ),
					'adults'      => __( 'Adults', 'rentohost' ),
					'children'    => __( 'Children', 'rentohost' ),
					'subtotal'    => __( 'Room subtotal', 'rentohost' ),
					'fees'        => __( 'Fees', 'rentohost' ),
					'tax'         => __( 'Tax', 'rentohost' ),
					'total'       => __( 'Total', 'rentohost' ),
					'due'         => __( 'Due now', 'rentohost' ),
					'name'        => __( 'Full name', 'rentohost' ),
					'email'       => __( 'Email', 'rentohost' ),
					'phone'       => __( 'Phone', 'rentohost' ),
					'notes'       => __( 'Notes', 'rentohost' ),
				),
			)
		);
	}
}
