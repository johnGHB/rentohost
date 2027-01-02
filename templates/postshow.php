<?php
/**
 * Published posts list.
 *
 * @package RentByHosting
 *
 * @var array<int, array<string, mixed>> $posts Post rows.
 * @var string                           $title Optional heading.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="rh-app rh-postshow">
	<?php if ( '' !== $title ) : ?>
		<h2 class="rh-heading"><?php echo esc_html( $title ); ?></h2>
	<?php endif; ?>

	<?php include RENTBYHOSTING_PATH . 'templates/post-list.php'; ?>
</div>
