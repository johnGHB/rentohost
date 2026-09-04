<?php
/**
 * Elementor confirmation widget.
 *
 * @package RentoHost
 */

namespace RentoHost\Frontend\Widgets;

defined( 'ABSPATH' ) || exit;

use RentoHost\Frontend\Blocks;

/**
 * Class ConfirmationWidget
 */
class ConfirmationWidget extends \Elementor\Widget_Base {

	/**
	 * Widget slug.
	 */
	public function get_name(): string {
		return 'rentohost_confirmation';
	}

	/**
	 * Title.
	 */
	public function get_title(): string {
		return __( 'RentoHost Confirmation', 'rentohost' );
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
		return array( 'rentohost', 'general' );
	}

	/**
	 * Render.
	 */
	protected function render(): void {
		echo Blocks::render_confirmation(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
