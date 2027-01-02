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
	 * Register editor media library controls.
	 */
	public static function register(): void {
		add_action( 'media_buttons', array( __CLASS__, 'media_buttons' ) );
	}

	/**
	 * Classic editor buttons that open the media library.
	 */
	public static function media_buttons(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		echo '<button type="button" class="button rh-insert-text-image">' . esc_html__( 'Text + Image', 'rentbyhosting' ) . '</button> ';
		echo '<button type="button" class="button rh-insert-image-text">' . esc_html__( 'Image + Text', 'rentbyhosting' ) . '</button>';
	}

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
	 * Gutenberg block: text left, image right.
	 *
	 * @param array<string, mixed> $atts Block attributes.
	 * @return string
	 */
	public static function render_text_image_block( $atts = array() ): string {
		$atts = is_array( $atts ) ? $atts : array();
		return self::render_text_image( self::block_atts( $atts ), (string) ( $atts['text'] ?? '' ) );
	}

	/**
	 * Gutenberg block: image left, text right.
	 *
	 * @param array<string, mixed> $atts Block attributes.
	 * @return string
	 */
	public static function render_image_text_block( $atts = array() ): string {
		$atts = is_array( $atts ) ? $atts : array();
		return self::render_image_text( self::block_atts( $atts ), (string) ( $atts['text'] ?? '' ) );
	}

	/**
	 * Map block attributes onto shortcode attributes.
	 *
	 * @param array<string, mixed> $atts Block attributes.
	 * @return array<string, mixed>
	 */
	private static function block_atts( array $atts ): array {
		if ( empty( $atts['image'] ) && ! empty( $atts['url'] ) ) {
			$atts['image'] = $atts['url'];
		}
		return $atts;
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
				'url'   => '',
				'id'    => 0,
				'alt'   => '',
				'text'  => '',
			),
			is_array( $atts ) ? $atts : array(),
			$shortcode
		);

		Assets::enqueue();

		$image_src = (string) $atts['image'];
		if ( '' === $image_src ) {
			$image_src = (string) $atts['url'];
		}

		$text          = self::text( $content, (string) $atts['text'] );
		$attachment_id = self::attachment_id( $image_src, (int) $atts['id'] );
		$image         = self::image_url( $image_src, $attachment_id );
		$alt           = sanitize_text_field( (string) $atts['alt'] );
		if ( '' === $alt && $attachment_id > 0 ) {
			$alt = sanitize_text_field( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		}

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
	 * Attachment ID from the id attribute or a numeric image value.
	 *
	 * @param string $image Image URL or attachment ID.
	 * @param int    $id    Attachment ID.
	 * @return int
	 */
	private static function attachment_id( string $image, int $id ): int {
		if ( $id > 0 ) {
			return $id;
		}
		return ctype_digit( $image ) ? (int) $image : 0;
	}

	/**
	 * Image URL from an attachment ID or URL.
	 *
	 * @param string $image         Image URL or attachment ID.
	 * @param int    $attachment_id Attachment ID.
	 * @return string
	 */
	private static function image_url( string $image, int $attachment_id ): string {
		if ( $attachment_id > 0 ) {
			$url = wp_get_attachment_image_url( $attachment_id, 'large' );
			return $url ? (string) $url : '';
		}
		return esc_url_raw( $image );
	}
}
