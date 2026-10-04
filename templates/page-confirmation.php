<?php
/**
 * Standalone confirmation page.
 *
 * @package RentByHosting
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main class="rh-page">
	<div class="rh-page-inner">
		<?php echo \RentByHosting\Frontend\Blocks::render_confirmation(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</main>
<?php
get_footer();
