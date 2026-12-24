<?php
/**
 * Shared published posts list.
 *
 * @package RentByHosting
 *
 * @var array<int, array<string, mixed>> $posts Post rows.
 */

defined( 'ABSPATH' ) || exit;

use RentByHosting\Frontend\Posts;
?>
<?php if ( empty( $posts ) ) : ?>
	<p class="rh-muted"><?php esc_html_e( 'No posts yet.', 'rentbyhosting' ); ?></p>
<?php else : ?>
	<ol class="rh-post-list">
		<?php foreach ( $posts as $item ) : ?>
			<li class="rh-post" id="rh-post-<?php echo (int) $item['id']; ?>">
				<?php if ( ! empty( $item['image'] ) ) : ?>
					<a class="rh-post-image" href="<?php echo esc_url( (string) $item['url'] ); ?>">
						<img src="<?php echo esc_url( (string) $item['image'] ); ?>" alt="" />
					</a>
				<?php endif; ?>
				<h3 class="rh-post-title">
					<a href="<?php echo esc_url( (string) $item['url'] ); ?>"><?php echo esc_html( (string) $item['title'] ); ?></a>
				</h3>
				<p class="rh-post-meta">
					<time datetime="<?php echo esc_attr( (string) $item['date_gmt'] ); ?>"><?php echo esc_html( Posts::format_date( (string) $item['date'] ) ); ?></time>
					<?php if ( ! empty( $item['author'] ) ) : ?>
						<span class="rh-post-by"><?php esc_html_e( 'by', 'rentbyhosting' ); ?></span>
						<?php if ( ! empty( $item['author_url'] ) ) : ?>
							<a href="<?php echo esc_url( (string) $item['author_url'] ); ?>"><?php echo esc_html( (string) $item['author'] ); ?></a>
						<?php else : ?>
							<span><?php echo esc_html( (string) $item['author'] ); ?></span>
						<?php endif; ?>
					<?php endif; ?>
					<?php if ( ! empty( $item['categories'] ) ) : ?>
						<span class="rh-post-in"><?php esc_html_e( 'in', 'rentbyhosting' ); ?></span>
						<?php
						$links = array();
						foreach ( (array) $item['categories'] as $category ) {
							$links[] = '<a href="' . esc_url( (string) $category['url'] ) . '">' . esc_html( (string) $category['name'] ) . '</a>';
						}
						echo implode( ', ', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					<?php endif; ?>
				</p>
				<?php if ( ! empty( $item['excerpt'] ) ) : ?>
					<p class="rh-post-excerpt"><?php echo esc_html( (string) $item['excerpt'] ); ?></p>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ol>
<?php endif; ?>
