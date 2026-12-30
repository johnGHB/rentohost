<?php
/**
 * Shared guest comment list.
 *
 * @package RentByHosting
 *
 * @var array<int, array<string, mixed>> $reviews Review rows.
 * @var array<string, string>|null       $filters Optional filter choices.
 * @var int|null                         $limit   Optional number of reviews shown at once.
 */

defined( 'ABSPATH' ) || exit;

use RentByHosting\Frontend\Reviews;
?>
<?php if ( empty( $reviews ) ) : ?>
	<p class="rh-muted"><?php esc_html_e( 'No guest comments yet.', 'rentbyhosting' ); ?></p>
<?php else : ?>
	<ol class="rh-review-list">
		<?php foreach ( $reviews as $index => $review ) : ?>
			<?php if ( ! empty( $filters ) ) : ?>
			<li class="rh-review" id="rh-review-<?php echo (int) $review['id']; ?>" data-rh-unit="<?php echo esc_attr( Reviews::filter_key( $review ) ); ?>"<?php echo ! empty( $limit ) && $index >= $limit ? ' hidden' : ''; ?>>
			<?php else : ?>
			<li class="rh-review" id="rh-review-<?php echo (int) $review['id']; ?>">
			<?php endif; ?>
				<p class="rh-review-meta">
					<?php if ( ! empty( $review['author_url'] ) ) : ?>
						<a class="rh-review-author" href="<?php echo esc_url( (string) $review['author_url'] ); ?>" rel="ugc external nofollow"><?php echo esc_html( (string) $review['author'] ); ?></a>
					<?php else : ?>
						<span class="rh-review-author"><?php echo esc_html( (string) $review['author'] ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $review['unit_title'] ) ) : ?>
						<span class="rh-review-on"><?php esc_html_e( 'on', 'rentbyhosting' ); ?></span>
						<?php if ( ! empty( $review['unit_url'] ) ) : ?>
							<a class="rh-review-unit" href="<?php echo esc_url( (string) $review['unit_url'] ); ?>"><?php echo esc_html( (string) $review['unit_title'] ); ?></a>
						<?php else : ?>
							<span class="rh-review-unit"><?php echo esc_html( (string) $review['unit_title'] ); ?></span>
						<?php endif; ?>
					<?php endif; ?>
				</p>
				<time class="rh-review-date" datetime="<?php echo esc_attr( (string) $review['date_gmt'] ); ?>"><?php echo esc_html( Reviews::format_date( (string) $review['date'] ) ); ?></time>
				<?php if ( (float) $review['rating'] > 0 ) : ?>
					<p class="rh-review-rating" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: star rating */ __( 'Rated %s out of 5', 'rentbyhosting' ), (string) $review['rating'] ) ); ?>">
						<?php
						$filled = (int) round( (float) $review['rating'] );
						echo esc_html( str_repeat( '★', $filled ) . str_repeat( '☆', max( 0, 5 - $filled ) ) );
						?>
					</p>
				<?php endif; ?>
				<p class="rh-review-text"><?php echo esc_html( (string) $review['content'] ); ?></p>
			</li>
		<?php endforeach; ?>
	</ol>
<?php endif; ?>
