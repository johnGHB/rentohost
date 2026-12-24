<?php
/**
 * Shortcodes.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class Shortcodes
 */
class Shortcodes {

	/**
	 * Register shortcodes.
	 */
	public static function register(): void {
		add_shortcode( 'rentbyhosting_search', array( Blocks::class, 'render_search' ) );
		add_shortcode( 'rentbyhosting_confirmation', array( Blocks::class, 'render_confirmation' ) );
		add_shortcode( 'rentbyhosting_account', array( Accounts::class, 'render' ) );
	}
}
