<?php
/**
 * Homepage-style text and image shortcodes.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class MediaText
 */
class MediaText {

	/**
	 * Render text on the left and image on the right.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes.
	 * @param string|null                 $content Enclosed text.
	 * @return string
	 */
	public static function render_text_image( $atts = array(), $content = null ): string {
		return self::render( $atts, $content, 'text-image', 'rbh_text_image' );
	}

	/**
	 * Render image on the left and text on the right.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes.
	 * @param string|null                 $content Enclosed text.
	 * @return string
	 */
	public static function render_image_text( $atts = array(), $content = null ): string {
		return self::render( $atts, $content, 'image-text', 'rbh_image_text' );
	}

	/**
	 * Render a two-column text and image block.
	 *
	 * @param array<string, mixed>|string $atts      Shortcode attributes.
	 * @param string|null                 $content   Enclosed text.
	 * @param string                      $layout    Layout slug.
	 * @param string                      $shortcode Shortcode tag.
	 * @return string
	 */
	private static function render( $atts, $content, string $layout, string $shortcode ): string {
		$atts = shortcode_atts(
			array(
				'image' => '',
				'id'    => 0,
				'alt'   => '',
				'text'  => '',
			),
			is_array( $atts ) ? $atts : array(),
			$shortcode
		);

		Assets::enqueue();

		$text  = self::text( $content, (string) $atts['text'] );
		$image = self::image_url( (string) $atts['image'], (int) $atts['id'] );
		$alt   = sanitize_text_field( (string) $atts['alt'] );

		ob_start();
		include RENTBYHOSTING_PATH . 'templates/media-text.php';
		return (string) ob_get_clean();
	}

	/**
	 * Text box markup.
	 *
	 * @param string|null $content Enclosed shortcode content.
	 * @param string      $text    Text attribute fallback.
	 * @return string
	 */
	private static function text( $content, string $text ): string {
		$raw = is_string( $content ) ? trim( $content ) : '';
		if ( '' === $raw ) {
			$raw = trim( $text );
		}
		if ( '' === $raw ) {
			return '';
		}
		return wpautop( wp_kses_post( $raw ) );
	}

	/**
	 * Image URL from an attachment ID or URL.
	 *
	 * @param string $image Image URL or attachment ID.
	 * @param int    $id    Attachment ID.
	 * @return string
	 */
	private static function image_url( string $image, int $id ): string {
		$attachment_id = $id > 0 ? $id : ( ctype_digit( $image ) ? (int) $image : 0 );
		if ( $attachment_id > 0 ) {
			$url = wp_get_attachment_image_url( $attachment_id, 'large' );
			return $url ? (string) $url : '';
		}
		return esc_url_raw( $image );
	}
}
