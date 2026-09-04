<?php
/**
 * Front-end template routing.
 *
 * @package RentoHost
 */

namespace RentoHost\Frontend;

defined( 'ABSPATH' ) || exit;

use RentoHost\PostTypes\AccommodationType;

/**
 * Class Templates
 */
class Templates {

	/**
	 * Register rewrites and template filters.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ) );
		add_filter( 'the_content', array( __CLASS__, 'single_booking' ) );
	}

	/**
	 * Confirmation permalink.
	 */
	public static function rewrites(): void {
		add_rewrite_rule( '^booking-confirmation/?$', 'index.php?rh_confirmation=1', 'top' );
	}

	/**
	 * Query vars.
	 *
	 * @param string[] $vars Vars.
	 * @return string[]
	 */
	public static function query_vars( array $vars ): array {
		$vars[] = 'rh_confirmation';
		return $vars;
	}

	/**
	 * Load plugin templates.
	 *
	 * @param string $template Template.
	 * @return string
	 */
	public static function template_include( string $template ): string {
		if ( get_query_var( 'rh_confirmation' ) ) {
			$custom = RENTOHOST_PATH . 'templates/page-confirmation.php';
			if ( is_readable( $custom ) ) {
				return $custom;
			}
		}
		if ( is_singular( AccommodationType::SLUG ) ) {
			$custom = RENTOHOST_PATH . 'templates/single-accommodation.php';
			if ( is_readable( $custom ) ) {
				return $custom;
			}
		}
		return $template;
	}

	/**
	 * Append a compact search widget on accommodation singles.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public static function single_booking( string $content ): string {
		if ( ! is_singular( AccommodationType::SLUG ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		return $content . Blocks::render_search();
	}
}
