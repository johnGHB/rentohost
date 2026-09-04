<?php
/**
 * Standalone confirmation page.
 *
 * @package RentoHost
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<main class="rh-page">
	<div class="rh-page-inner">
		<?php echo \RentoHost\Frontend\Blocks::render_confirmation(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</main>
<?php
get_footer();
