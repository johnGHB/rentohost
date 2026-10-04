<?php
/**
 * Elementor search wizard widget.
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
 * Class SearchWidget
 */
class SearchWidget extends \Elementor\Widget_Base {

	/**
	 * Widget slug.
	 */
	public function get_name(): string {
		return 'rentbyhosting_search';
	}

	/**
	 * Title.
	 */
	public function get_title(): string {
		return __( 'RentByHosting Search Wizard', 'rentbyhosting' );
	}

	/**
	 * Icon.
	 */
	public function get_icon(): string {
		return 'eicon-search';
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
	 * Keywords.
	 *
	 * @return string[]
	 */
	public function get_keywords(): array {
		return array( 'booking', 'hotel', 'search', 'rentbyhosting' );
	}

	/**
	 * Render.
	 */
	protected function render(): void {
		echo Blocks::render_search(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
