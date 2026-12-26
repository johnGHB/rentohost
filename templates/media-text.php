<?php
/**
 * Two-column text and image block.
 *
 * @package RentByHosting
 *
 * @var string $layout Layout slug: text-image or image-text.
 * @var string $text   Text box HTML.
 * @var string $image  Image URL.
 * @var string $alt    Image alt text.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="rh-app rh-media-text rh-media-text-<?php echo esc_attr( $layout ); ?>">
	<?php if ( '' !== $text ) : ?>
		<div class="rh-media-text-copy"><?php echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<?php endif; ?>
	<?php if ( '' !== $image ) : ?>
		<figure class="rh-media-text-image">
			<img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $alt ); ?>" />
		</figure>
	<?php endif; ?>
</div>
