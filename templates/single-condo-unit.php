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
$rating     = \RentByHosting\Frontend\Reviews::average_rating( (int) $condo_id );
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

				<?php if ( $title_line && $rating['count'] > 0 ) : ?>
					<?php $rating_label = number_format_i18n( $rating['average'], 1 ); ?>
					<div class="rh-condo-head">
						<h1 class="rh-heading rh-condo-title"><?php echo esc_html( $title_line ); ?></h1>
						<p class="rh-condo-rating">
							<span class="rh-condo-stars" aria-hidden="true">★★★★★<span class="rh-condo-stars-fill" style="width: <?php echo esc_attr( (string) round( $rating['average'] / 5 * 100, 1 ) ); ?>%">★★★★★</span></span>
							<strong class="rh-condo-rating-value"><?php echo esc_html( $rating_label ); ?><span class="rh-sr-only"><?php echo esc_html( ' ' . __( 'out of 5 stars', 'rentbyhosting' ) ); ?></span></strong>
							<span class="rh-condo-rating-count"><?php echo esc_html( sprintf( /* translators: %s: number of reviews */ _n( '(%s review)', '(%s reviews)', $rating['count'], 'rentbyhosting' ), number_format_i18n( $rating['count'] ) ) ); ?></span>
						</p>
					</div>
				<?php elseif ( $title_line ) : ?>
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
