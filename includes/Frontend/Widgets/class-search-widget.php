<?php
/**
 * Elementor search wizard widget.
 *
 * @package RentoHost
 */

namespace RentoHost\Frontend\Widgets;

defined( 'ABSPATH' ) || exit;

use RentoHost\Frontend\Blocks;

/**
 * Class SearchWidget
 */
class SearchWidget extends \Elementor\Widget_Base {

	/**
	 * Widget slug.
	 */
	public function get_name(): string {
		return 'rentohost_search';
	}

	/**
	 * Title.
	 */
	public function get_title(): string {
		return __( 'RentoHost Search Wizard', 'rentohost' );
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
		return array( 'rentohost', 'general' );
	}

	/**
	 * Keywords.
	 *
	 * @return string[]
	 */
	public function get_keywords(): array {
		return array( 'booking', 'hotel', 'search', 'rentohost' );
	}

	/**
	 * Render.
	 */
	protected function render(): void {
		echo Blocks::render_search(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
