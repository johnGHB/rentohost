<?php
/**
 * Gutenberg blocks.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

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
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
	}

	/**
	 * Editor styles for media text blocks.
	 */
	public static function editor_assets(): void {
		wp_enqueue_style( 'rh-admin', RENTBYHOSTING_URL . 'assets/css/admin.css', array(), RENTBYHOSTING_VERSION );
	}

	/**
	 * Dynamic block types.
	 */
	public static function register_blocks(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'rh-blocks',
			RENTBYHOSTING_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			RENTBYHOSTING_VERSION,
			true
		);

		wp_register_style(
			'rh-media-text-editor',
			RENTBYHOSTING_URL . 'assets/css/frontend.css',
			array(),
			RENTBYHOSTING_VERSION
		);

		register_block_type(
			'rentbyhosting/search-wizard',
			array(
				'api_version'     => 2,
				'editor_script'   => 'rh-blocks',
				'render_callback' => array( __CLASS__, 'render_search' ),
				'supports'        => array(
					'html' => false,
				),
			)
		);

		register_block_type(
			'rentbyhosting/confirmation',
			array(
				'api_version'     => 2,
				'editor_script'   => 'rh-blocks',
				'render_callback' => array( __CLASS__, 'render_confirmation' ),
				'supports'        => array(
					'html' => false,
				),
			)
		);

		$media_text_attrs = array(
			'id'   => array(
				'type'    => 'number',
				'default' => 0,
			),
			'url'  => array(
				'type'    => 'string',
				'default' => '',
			),
			'alt'  => array(
				'type'    => 'string',
				'default' => '',
			),
			'text' => array(
				'type'    => 'string',
				'default' => '',
			),
		);

		register_block_type(
			'rentbyhosting/text-image',
			array(
				'api_version'     => 2,
				'editor_script'   => 'rh-blocks',
				'editor_style'    => 'rh-media-text-editor',
				'render_callback' => array( MediaText::class, 'render_text_image_block' ),
				'attributes'      => $media_text_attrs,
				'supports'        => array(
					'html' => false,
				),
			)
		);

		register_block_type(
			'rentbyhosting/image-text',
			array(
				'api_version'     => 2,
				'editor_script'   => 'rh-blocks',
				'editor_style'    => 'rh-media-text-editor',
				'render_callback' => array( MediaText::class, 'render_image_text_block' ),
				'attributes'      => $media_text_attrs,
				'supports'        => array(
					'html' => false,
				),
			)
		);

		register_block_type(
			'rentohost/search-wizard',
			array(
				'api_version'     => 2,
				'render_callback' => array( __CLASS__, 'render_search' ),
			)
		);
		register_block_type(
			'rentohost/confirmation',
			array(
				'api_version'     => 2,
				'render_callback' => array( __CLASS__, 'render_confirmation' ),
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
		include RENTBYHOSTING_PATH . 'templates/search-wizard.php';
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
		include RENTBYHOSTING_PATH . 'templates/confirmation.php';
		return (string) ob_get_clean();
	}
}
