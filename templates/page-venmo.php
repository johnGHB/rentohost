<?php
/**
 * Venmo payment handoff page.
 *
 * @package RentByHosting
 */

defined( 'ABSPATH' ) || exit;

$reservation = \RentByHosting\Payments\Venmo::handoff_reservation();

get_header();
?>
<main class="rh-page">
	<div class="rh-page-inner">
		<div class="rh-app" data-rh-venmo>
			<?php if ( ! $reservation ) : ?>
				<h2 class="rh-heading"><?php esc_html_e( 'Venmo payment', 'rentbyhosting' ); ?></h2>
				<p><?php esc_html_e( 'This Venmo payment session is no longer available.', 'rentbyhosting' ); ?></p>
			<?php else : ?>
				<h2 class="rh-heading"><?php esc_html_e( 'Venmo payment', 'rentbyhosting' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: amount, 2: Venmo ID, 3: reservation code */
							__( 'Send %1$s with Venmo to %2$s and include reservation code %3$s in the note.', 'rentbyhosting' ),
							\RentByHosting\Settings::format_money( (float) $reservation['amount_due'] ),
							\RentByHosting\Payments\Venmo::display_identity(),
							(string) $reservation['code']
						)
					);
					?>
				</p>
				<p class="rh-muted"><?php esc_html_e( 'After you send the payment, come back to this page and select "I sent the payment". We will email your confirmation once we verify the payment. If you did not pay, select "Payment unsuccessful" to cancel this reservation.', 'rentbyhosting' ); ?></p>
				<div class="rh-actions">
					<a class="rh-btn rh-btn-primary" href="<?php echo esc_url( \RentByHosting\Payments\Venmo::payment_url( $reservation ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Venmo', 'rentbyhosting' ); ?></a>
					<a class="rh-btn rh-btn-ghost" href="<?php echo esc_url( \RentByHosting\Payments\Venmo::success_url( $reservation ) ); ?>"><?php esc_html_e( 'I sent the payment', 'rentbyhosting' ); ?></a>
					<a class="rh-btn rh-btn-ghost" href="<?php echo esc_url( \RentByHosting\Payments\Venmo::cancel_url( $reservation ) ); ?>"><?php esc_html_e( 'Payment unsuccessful', 'rentbyhosting' ); ?></a>
				</div>
			<?php endif; ?>
		</div>
	</div>
</main>
<?php
get_footer();
