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
		add_filter( 'oceanica_lite_site_info', array( __CLASS__, 'site_info' ) );
	}

	/**
	 * Replace the theme footer credit.
	 *
	 * @param mixed $html Footer site info HTML.
	 * @return string
	 */
	public static function site_info( $html ): string {
		$html    = is_string( $html ) ? $html : '';
		$updated = preg_replace(
			'/Designed by\s*(?:<a\b[^>]*>)?\s*MotoPress\s*(?:<\/a>)?\.?/i',
			'Designed by Rentbyhosting',
			$html
		);
		return is_string( $updated ) ? $updated : $html;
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
		if ( \RentByHosting\Payments\Venmo::is_handoff_request() ) {
			$custom = RENTBYHOSTING_PATH . 'templates/page-venmo.php';
			return is_readable( $custom ) ? $custom : $template;
		}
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
