<?php
/**
 * Front-end template routing.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\PostTypes\CondoUnit;

/**
 * Class Templates
 */
class Templates {

	/**
	 * Register template filters. No rewrite rules — those hard-flush .htaccess on Bitnami/Lightsail.
	 */
	public static function register(): void {
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
	}

	/**
	 * Whether the confirmation view was requested via query string.
	 *
	 * @return bool
	 */
	public static function is_confirmation_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['rh_confirmation'] ) || (bool) get_query_var( 'rh_confirmation', false );
	}

	/**
	 * Load plugin templates for confirmation and condo singles.
	 *
	 * @param mixed $template Template.
	 * @return mixed
	 */
	public static function template_include( $template ) {
		if ( self::is_confirmation_request() ) {
			$custom = RENTBYHOSTING_PATH . 'templates/page-confirmation.php';
			return is_readable( $custom ) ? $custom : $template;
		}
		if ( is_singular( CondoUnit::SLUG ) ) {
			$custom = RENTBYHOSTING_PATH . 'templates/single-condo-unit.php';
			return is_readable( $custom ) ? $custom : $template;
		}
		return $template;
	}
}
