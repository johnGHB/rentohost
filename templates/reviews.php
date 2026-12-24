<?php
/**
 * Guest comments and reviews list.
 *
 * @package RentByHosting
 *
 * @var array<int, array<string, mixed>> $reviews Review rows.
 * @var string                           $title   Optional heading.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="rh-app rh-reviews">
	<?php if ( '' !== $title ) : ?>
		<h2 class="rh-heading"><?php echo esc_html( $title ); ?></h2>
	<?php endif; ?>

	<?php include RENTBYHOSTING_PATH . 'templates/review-list.php'; ?>
</div>
