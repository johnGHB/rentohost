<?php
/**
 * Two-column condo unit picture links and captions.
 *
 * @package RentByHosting
 *
 * @var array<int, array<string, string>> $units Unit rows.
 * @var string                            $title Optional heading.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="rh-app rh-2units">
	<?php if ( '' !== $title ) : ?>
		<h2 class="rh-heading"><?php echo esc_html( $title ); ?></h2>
	<?php endif; ?>

	<?php if ( empty( $units ) ) : ?>
		<p class="rh-muted"><?php esc_html_e( 'No condo units yet.', 'rentbyhosting' ); ?></p>
	<?php else : ?>
		<div class="rh-2units-grid">
			<?php foreach ( $units as $unit ) : ?>
				<figure class="rh-2units-item">
					<?php if ( '' !== $unit['image'] ) : ?>
						<a href="<?php echo esc_url( $unit['url'] ); ?>">
							<img src="<?php echo esc_url( $unit['image'] ); ?>" alt="<?php echo esc_attr( $unit['alt'] ); ?>" />
						</a>
					<?php else : ?>
						<a class="rh-2units-missing" href="<?php echo esc_url( $unit['url'] ); ?>"><?php echo esc_html( $unit['caption'] ); ?></a>
					<?php endif; ?>
					<figcaption class="rh-2units-caption"><?php echo esc_html( $unit['caption'] ); ?></figcaption>
				</figure>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
