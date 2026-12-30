<?php
/**
 * About Me host card and profile.
 *
 * @package RentByHosting
 *
 * @var string                           $name    Host name.
 * @var string                           $url     About Me page URL.
 * @var bool                             $profile Whether to show the full profile.
 * @var array{average:float,count:int}   $rating  Average rating.
 * @var array<int, array<string, mixed>> $reviews Recent reviews.
 * @var string                           $photo   Photo markup.
 * @var string                           $contact Messages URL.
 */

defined( 'ABSPATH' ) || exit;

$rating_html = '';
if ( $rating['count'] > 0 ) {
	$rating_html = '<span class="rh-aboutme-rating"><span class="rh-aboutme-star" aria-hidden="true">★</span> <strong>'
		. esc_html( number_format_i18n( $rating['average'], 1 ) )
		. '</strong><span class="rh-sr-only">' . esc_html( ' ' . __( 'out of 5 stars', 'rentbyhosting' ) ) . '</span> '
		/* translators: %s: number of reviews */
		. esc_html( sprintf( _n( '(%s review)', '(%s reviews)', $rating['count'], 'rentbyhosting' ), number_format_i18n( $rating['count'] ) ) )
		. '</span>';
}
?>
<?php if ( $profile ) : ?>
	<div class="rh-app rh-aboutme rh-aboutme-profile">
		<div class="rh-aboutme-card">
			<?php echo $photo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php if ( '' !== $name ) : ?>
				<h2 class="rh-heading rh-aboutme-name"><?php echo esc_html( $name ); ?></h2>
			<?php endif; ?>
			<span class="rh-aboutme-role"><?php esc_html_e( 'Host', 'rentbyhosting' ); ?></span>
			<?php echo $rating_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php if ( '' !== $contact ) : ?>
				<a class="rh-btn rh-btn-primary" href="<?php echo esc_url( $contact ); ?>"><?php esc_html_e( 'Message Host', 'rentbyhosting' ); ?></a>
			<?php endif; ?>
		</div>
		<?php if ( $reviews ) : ?>
			<div class="rh-aboutme-reviews">
				<h3><?php esc_html_e( 'Recent Guest Reviews', 'rentbyhosting' ); ?></h3>
				<?php include RENTBYHOSTING_PATH . 'templates/review-list.php'; ?>
			</div>
		<?php endif; ?>
	</div>
<?php else : ?>
	<?php $tag = '' !== $url ? 'a' : 'div'; ?>
	<div class="rh-app rh-aboutme">
		<<?php echo esc_html( $tag ); ?> class="rh-aboutme-card"<?php echo '' !== $url ? ' href="' . esc_url( $url ) . '"' : ''; ?>>
			<?php echo $photo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="rh-aboutme-copy">
				<strong class="rh-aboutme-name">
					<?php
					/* translators: %s: host name */
					echo esc_html( '' !== $name ? sprintf( __( 'Hosted by %s', 'rentbyhosting' ), $name ) : __( 'Meet Your Host', 'rentbyhosting' ) );
					?>
				</strong>
				<?php echo $rating_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</span>
		</<?php echo esc_html( $tag ); ?>>
	</div>
<?php endif; ?>
