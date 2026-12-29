<?php
/**
 * Plugin Name:       RentByHosting PMS
 * Plugin URI:        https://rentbyhosting.com
 * Description:       Fully automated Property Management System and booking engine for hotels, vacation rentals, B&Bs, and guest houses.
 * Version:           1.3.162
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            RentByHosting
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rentbyhosting
 * Domain Path:       /languages
 *
 * @package RentByHosting
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'rh_php_supported' ) ) {
	/**
	 * Whether the runtime meets the plugin PHP requirement.
	 *
	 * @return bool
	 */
	function rh_php_supported() {
		return version_compare( PHP_VERSION, '7.4.0', '>=' );
	}
}

if ( ! rh_php_supported() ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html( 'RentByHosting PMS requires PHP 7.4 or higher. The plugin has been paused so WordPress can keep running.' );
			echo '</p></div>';
		}
	);
	return;
}

define( 'RENTBYHOSTING_VERSION', '1.3.162' );
define( 'RENTBYHOSTING_FILE', __FILE__ );
define( 'RENTBYHOSTING_PATH', plugin_dir_path( __FILE__ ) );
define( 'RENTBYHOSTING_URL', plugin_dir_url( __FILE__ ) );
define( 'RENTBYHOSTING_BASENAME', plugin_basename( __FILE__ ) );
define( 'RENTBYHOSTING_DB_VERSION', '1.3.17' );

$rh_autoloader = RENTBYHOSTING_PATH . 'includes/class-autoloader.php';
if ( ! is_readable( $rh_autoloader ) ) {
	return;
}

require_once $rh_autoloader;

if ( ! class_exists( 'RentByHosting\\Autoloader' ) ) {
	return;
}

RentByHosting\Autoloader::register();

register_activation_hook( __FILE__, array( 'RentByHosting\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RentByHosting\\Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		try {
			load_plugin_textdomain( 'rentbyhosting', false, dirname( RENTBYHOSTING_BASENAME ) . '/languages' );
			RentByHosting\Plugin::instance()->boot();
		} catch ( Throwable $e ) {
			error_log( 'RentByHosting failed to boot: ' . $e->getMessage() );
			add_action(
				'admin_notices',
				static function () use ( $e ) {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-error"><p>';
					echo esc_html( 'RentByHosting PMS could not start. WordPress is still running. Error: ' . $e->getMessage() );
					echo '</p></div>';
				}
			);
		}
	}
);
