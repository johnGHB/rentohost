<?php
/**
 * Elementor integration bootstrap.
 *
 * @package RentoHost
 */

namespace RentoHost\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class Elementor
 */
class Elementor {

	/**
	 * Hook Elementor if present.
	 */
	public static function register(): void {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'widgets' ) );
		add_action( 'elementor/widgets/widgets_registered', array( __CLASS__, 'widgets' ) );
		add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'category' ) );
	}

	/**
	 * Custom widget category.
	 *
	 * @param \Elementor\Elements_Manager $elements Elements manager.
	 */
	public static function category( $elements ): void {
		$elements->add_category(
			'rentohost',
			array(
				'title' => __( 'RentoHost', 'rentohost' ),
				'icon'  => 'fa fa-hotel',
			)
		);
	}

	/**
	 * Register widgets.
	 *
	 * @param \Elementor\Widgets_Manager $widgets Widgets manager.
	 */
	public static function widgets( $widgets ): void {
		static $registered = false;
		if ( $registered ) {
			return;
		}
		$registered = true;
		if ( method_exists( $widgets, 'register' ) ) {
			$widgets->register( new Widgets\SearchWidget() );
			$widgets->register( new Widgets\ConfirmationWidget() );
			return;
		}
		if ( method_exists( $widgets, 'register_widget_type' ) ) {
			$widgets->register_widget_type( new Widgets\SearchWidget() );
			$widgets->register_widget_type( new Widgets\ConfirmationWidget() );
		}
	}
}
