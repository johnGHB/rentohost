<?php
/**
 * PSR-4 style autoloader mapped to WordPress class-*.php filenames.
 *
 * @package RentByHosting
 */

namespace RentByHosting;

defined( 'ABSPATH' ) || exit;

/**
 * Class Autoloader
 */
class Autoloader {

	/**
	 * Register the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load a namespaced class.
	 *
	 * @param string $class Fully-qualified class name.
	 */
	public static function load( $class ): void {
		if ( ! is_string( $class ) || 0 !== strpos( $class, __NAMESPACE__ . '\\' ) ) {
			return;
		}

		$relative = substr( $class, strlen( __NAMESPACE__ ) + 1 );
		$parts    = explode( '\\', $relative );
		$file     = array_pop( $parts );
		$dir      = $parts ? implode( '/', $parts ) . '/' : '';
		$base     = RENTBYHOSTING_PATH . 'includes/' . $dir;
		$hyphen   = strtolower( preg_replace( '/([a-z])([A-Z])/', '$1-$2', $file ) );
		$plain    = strtolower( $file );

		// PayPal → class-pay-pal.php (hyphenated) or class-paypal.php (plain).
		foreach ( array_unique( array( $hyphen, $plain ) ) as $slug ) {
			$path = $base . 'class-' . $slug . '.php';
			if ( is_readable( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
}
