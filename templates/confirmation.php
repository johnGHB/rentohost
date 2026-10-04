<?php
/**
 * Booking confirmation lookup.
 *
 * @package RentByHosting
 */

defined( 'ABSPATH' ) || exit;

$code = isset( $_GET['rh_code'] ) ? sanitize_text_field( wp_unslash( $_GET['rh_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="rh-app" data-rh-wizard="confirm" data-code="<?php echo esc_attr( $code ); ?>">
	<h2 class="rh-heading"><?php esc_html_e( 'Reservation lookup', 'rentbyhosting' ); ?></h2>
	<?php if ( $code ) : ?>
		<p class="rh-muted"><?php esc_html_e( 'Loading your reservation…', 'rentbyhosting' ); ?></p>
	<?php else : ?>
		<form class="rh-lookup-form">
			<div class="rh-field">
				<label for="rh-lookup-code"><?php esc_html_e( 'Confirmation code', 'rentbyhosting' ); ?></label>
				<input id="rh-lookup-code" name="code" placeholder="RBH-XXXXXXXX" required />
			</div>
			<button class="rh-btn rh-btn-primary" type="submit"><?php esc_html_e( 'Look up', 'rentbyhosting' ); ?></button>
		</form>
	<?php endif; ?>
	<div class="rh-alert" hidden></div>
	<div class="rh-confirm-card" hidden></div>
</div>
