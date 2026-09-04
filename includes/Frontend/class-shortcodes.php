<?php
/**
 * Shortcodes.
 *
 * @package RentoHost
 */

namespace RentoHost\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class Shortcodes
 */
class Shortcodes {

	/**
	 * Register shortcodes.
	 */
	public static function register(): void {
		add_shortcode( 'rentohost_search', array( Blocks::class, 'render_search' ) );
		add_shortcode( 'rentohost_confirmation', array( Blocks::class, 'render_confirmation' ) );
	}
}
