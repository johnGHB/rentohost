<?php
/**
 * Plugin Name:       RentoHost PMS
 * Plugin URI:        https://rentohost.com
 * Description:       Fully automated Property Management System and booking engine for hotels, vacation rentals, B&Bs, and guest houses.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            RentoHost
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       rentohost
 * Domain Path:       /languages
 *
 * @package RentoHost
 */

defined( 'ABSPATH' ) || exit;

define( 'RENTOHOST_VERSION', '1.0.0' );
define( 'RENTOHOST_FILE', __FILE__ );
define( 'RENTOHOST_PATH', plugin_dir_path( __FILE__ ) );
define( 'RENTOHOST_URL', plugin_dir_url( __FILE__ ) );
define( 'RENTOHOST_BASENAME', plugin_basename( __FILE__ ) );
define( 'RENTOHOST_DB_VERSION', '1.0.0' );

require_once RENTOHOST_PATH . 'includes/class-autoloader.php';

RentoHost\Autoloader::register();

register_activation_hook( __FILE__, array( 'RentoHost\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RentoHost\\Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'rentohost', false, dirname( RENTOHOST_BASENAME ) . '/languages' );
		RentoHost\Plugin::instance()->boot();
	}
);
