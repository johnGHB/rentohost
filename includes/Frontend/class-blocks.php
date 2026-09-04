<?php
/**
 * Gutenberg blocks.
 *
 * @package RentoHost
 */

namespace RentoHost\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class Blocks
 */
class Blocks {

	/**
	 * Register blocks.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
	}

	/**
	 * Dynamic block types.
	 */
	public static function register_blocks(): void {
		wp_register_script(
			'rh-blocks',
			RENTOHOST_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			RENTOHOST_VERSION,
			true
		);

		register_block_type(
			'rentohost/search-wizard',
			array(
				'api_version'     => 3,
				'editor_script'   => 'rh-blocks',
				'render_callback' => array( __CLASS__, 'render_search' ),
				'supports'        => array(
					'html' => false,
				),
			)
		);

		register_block_type(
			'rentohost/confirmation',
			array(
				'api_version'     => 3,
				'editor_script'   => 'rh-blocks',
				'render_callback' => array( __CLASS__, 'render_confirmation' ),
				'supports'        => array(
					'html' => false,
				),
			)
		);
	}

	/**
	 * Search wizard markup.
	 *
	 * @return string
	 */
	public static function render_search(): string {
		Assets::enqueue();
		ob_start();
		include RENTOHOST_PATH . 'templates/search-wizard.php';
		return (string) ob_get_clean();
	}

	/**
	 * Confirmation markup.
	 *
	 * @return string
	 */
	public static function render_confirmation(): string {
		Assets::enqueue();
		ob_start();
		include RENTOHOST_PATH . 'templates/confirmation.php';
		return (string) ob_get_clean();
	}
}
