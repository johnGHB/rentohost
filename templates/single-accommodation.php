<?php
/**
 * Single accommodation type fallback template.
 *
 * @package RentoHost
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main class="rh-page">
	<div class="rh-page-inner">
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article <?php post_class( 'rh-app rh-single' ); ?>>
				<h1 class="rh-heading"><?php the_title(); ?></h1>
				<?php if ( has_post_thumbnail() ) : ?>
					<div class="rh-hero"><?php the_post_thumbnail( 'large' ); ?></div>
				<?php endif; ?>
				<div class="rh-content"><?php the_content(); ?></div>
			</article>
		<?php endwhile; ?>
	</div>
</main>
<?php
get_footer();
