<?php
/**
 * Shortcodes.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class Shortcodes
 */
class Shortcodes {

	/**
	 * Register shortcodes.
	 */
	public static function register(): void {
		add_shortcode( 'rbh_search', array( Blocks::class, 'render_search' ) );
		add_shortcode( 'rbh_confirmation', array( Blocks::class, 'render_confirmation' ) );
		add_shortcode( 'rbh_account', array( Accounts::class, 'render' ) );
		add_shortcode( 'rbh_reviews', array( Reviews::class, 'render' ) );
		add_shortcode( 'rbh_comments', array( Comments::class, 'render' ) );
		add_shortcode( 'rbh_posts', array( Posts::class, 'render_create' ) );
		add_shortcode( 'rbh_postshow', array( Posts::class, 'render_show' ) );
		add_shortcode( 'rbh_2units', array( TwoUnits::class, 'render' ) );
		add_shortcode( 'rbh_text_image', array( MediaText::class, 'render_text_image' ) );
		add_shortcode( 'rbh_image_text', array( MediaText::class, 'render_image_text' ) );
		add_shortcode( 'rbh_contact', array( Contact::class, 'render' ) );
		add_shortcode( 'rbh_messages', array( Messages::class, 'render' ) );
		add_shortcode( 'rbh_promotion', array( Promotion::class, 'render' ) );
	}
}
