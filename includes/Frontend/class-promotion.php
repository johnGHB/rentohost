<?php
/**
 * Special promotion banner shortcode.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Settings;

/**
 * Class Promotion
 */
class Promotion {

	/**
	 * Render the promotion banner shortcode.
	 *
	 * @return string
	 */
	public static function render(): string {
		$message = Settings::promotion_message();
		if ( '' === $message || ! \RentByHosting\Pricing\Promotion::is_active() ) {
			return '';
		}

		Assets::enqueue();

		return '<div class="rh-promotion-banner" role="status">' . esc_html( $message ) . '</div>';
	}
}
