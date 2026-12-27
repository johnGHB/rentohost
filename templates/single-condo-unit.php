<?php
/**
 * Single condo unit template.
 *
 * @package RentByHosting
 */

defined( 'ABSPATH' ) || exit;

use RentByHosting\Frontend\Blocks;
use RentByHosting\PostTypes\CondoUnit;

get_header();

$condo_id   = get_the_ID();
$gallery    = CondoUnit::gallery_ids( (int) $condo_id );
$title_line = CondoUnit::title_line( (int) $condo_id );
$details    = CondoUnit::details( (int) $condo_id );
?>
<main class="rh-page">
	<div class="rh-page-inner">
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article <?php post_class( 'rh-app rh-single rh-condo' ); ?>>
				<?php if ( has_post_thumbnail() ) : ?>
					<div class="rh-hero"><?php the_post_thumbnail( 'large' ); ?></div>
				<?php endif; ?>

				<?php if ( $gallery ) : ?>
					<div class="rh-condo-gallery" aria-label="<?php esc_attr_e( 'Photo gallery', 'rentbyhosting' ); ?>">
						<?php foreach ( $gallery as $image_id ) : ?>
							<figure class="rh-condo-gallery-item">
								<?php echo wp_get_attachment_image( $image_id, 'large' ); ?>
							</figure>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if ( $title_line ) : ?>
					<h1 class="rh-heading rh-condo-title"><?php echo esc_html( $title_line ); ?></h1>
				<?php endif; ?>

				<?php if ( $details ) : ?>
					<ul class="rh-condo-details">
						<?php foreach ( $details as $detail ) : ?>
							<li><?php echo CondoUnit::format_detail_html( $detail ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>

				<?php echo Blocks::render_search(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</article>
		<?php endwhile; ?>
	</div>
</main>
<?php
get_footer();
