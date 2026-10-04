<?php
/**
 * Elementor confirmation widget.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend\Widgets;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Frontend\Blocks;

if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
	return;
}

/**
 * Class ConfirmationWidget
 */
class ConfirmationWidget extends \Elementor\Widget_Base {

	/**
	 * Widget slug.
	 */
	public function get_name(): string {
		return 'rentbyhosting_confirmation';
	}

	/**
	 * Title.
	 */
	public function get_title(): string {
		return __( 'RentByHosting Confirmation', 'rentbyhosting' );
	}

	/**
	 * Icon.
	 */
	public function get_icon(): string {
		return 'eicon-check-circle';
	}

	/**
	 * Categories.
	 *
	 * @return string[]
	 */
	public function get_categories(): array {
		return array( 'rentbyhosting', 'general' );
	}

	/**
	 * Render.
	 */
	protected function render(): void {
		echo Blocks::render_confirmation(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
