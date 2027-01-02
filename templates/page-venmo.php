<?php
/**
 * Venmo payment handoff page.
 *
 * @package RentByHosting
 */

defined( 'ABSPATH' ) || exit;

use RentByHosting\Payments\Venmo;

$reservation = Venmo::page_reservation();
$has_error   = ! empty( $_GET['rh_venmo_error'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

get_header();
?>
<main class="rh-page">
	<div class="rh-page-inner">
		<div class="rh-app" data-rh-venmo>
			<h2 class="rh-heading"><?php esc_html_e( 'Venmo payment', 'rentbyhosting' ); ?></h2>
			<?php if ( ! $reservation ) : ?>
				<p><?php esc_html_e( 'This Venmo payment session is no longer available.', 'rentbyhosting' ); ?></p>
			<?php elseif ( Venmo::is_expired( $reservation ) ) : ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: reservation code */
							__( 'The payment deadline for reservation %s has passed, so the reservation expired. Please do not send a payment. If you already paid, contact us with your reservation code.', 'rentbyhosting' ),
							(string) $reservation['code']
						)
					);
					?>
				</p>
			<?php elseif ( \RentByHosting\Booking\Engine::is_reopened( $reservation ) ) : ?>
				<p><?php esc_html_e( 'We are reviewing this reservation. Please contact us with any questions about payment.', 'rentbyhosting' ); ?></p>
				<div class="rh-actions">
					<a class="rh-btn rh-btn-primary" href="<?php echo esc_url( Venmo::success_url( $reservation ) ); ?>"><?php esc_html_e( 'View reservation', 'rentbyhosting' ); ?></a>
				</div>
			<?php elseif ( Venmo::is_reported( $reservation ) ) : ?>
				<p><?php esc_html_e( 'Your reservation is pending while we verify your Venmo payment. We will email you once it is confirmed.', 'rentbyhosting' ); ?></p>
				<div class="rh-actions">
					<a class="rh-btn rh-btn-primary" href="<?php echo esc_url( Venmo::success_url( $reservation ) ); ?>"><?php esc_html_e( 'View reservation', 'rentbyhosting' ); ?></a>
				</div>
			<?php else : ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: amount, 2: Venmo ID, 3: reservation code */
							__( 'Send %1$s with Venmo to %2$s and include reservation code %3$s in the note.', 'rentbyhosting' ),
							\RentByHosting\Settings::format_money( (float) $reservation['amount_due'] ),
							Venmo::display_identity(),
							(string) $reservation['code']
						)
					);
					?>
				</p>
				<?php if ( ! empty( $reservation['venmo_deadline'] ) ) : ?>
					<p class="rh-zelle-note">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: payment deadline */
								__( 'Send your payment and report it on this page by %s. After that, this reservation expires and the dates are released.', 'rentbyhosting' ),
								Venmo::format_time( (string) $reservation['venmo_deadline'] )
							)
						);
						?>
					</p>
				<?php endif; ?>
				<div class="rh-actions">
					<a class="rh-btn rh-btn-primary" href="<?php echo esc_url( Venmo::payment_url( $reservation ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open Venmo', 'rentbyhosting' ); ?></a>
				</div>

				<form class="rh-confirm-card rh-venmo-report" method="post" action="<?php echo esc_url( Venmo::handoff_url( $reservation ) ); ?>">
					<input type="hidden" name="rh_venmo_report" value="1" />
					<h3><?php esc_html_e( 'After you pay', 'rentbyhosting' ); ?></h3>
					<p class="rh-muted"><?php esc_html_e( 'Come back to this page and tell us which Venmo account you paid from. We will email your confirmation once we verify the payment.', 'rentbyhosting' ); ?></p>
					<?php if ( $has_error ) : ?>
						<div class="rh-alert" role="alert"><?php esc_html_e( 'Enter the Venmo username you paid from, such as @your-name.', 'rentbyhosting' ); ?></div>
					<?php endif; ?>
					<div class="rh-field">
						<label for="rh-venmo-sender"><?php esc_html_e( 'Your Venmo username', 'rentbyhosting' ); ?></label>
						<input id="rh-venmo-sender" name="rh_venmo_sender" type="text" maxlength="191" placeholder="@your-name" autocomplete="off" autocapitalize="none" spellcheck="false" required />
					</div>
					<div class="rh-actions">
						<button type="submit" class="rh-btn rh-btn-primary"><?php esc_html_e( 'I sent the payment', 'rentbyhosting' ); ?></button>
					</div>
				</form>

				<p class="rh-muted rh-venmo-cancel-note"><?php esc_html_e( 'If you did not pay, select "Payment unsuccessful" to cancel this reservation.', 'rentbyhosting' ); ?></p>
				<div class="rh-actions">
					<a class="rh-btn rh-btn-ghost" href="<?php echo esc_url( Venmo::cancel_url( $reservation ) ); ?>"><?php esc_html_e( 'Payment unsuccessful', 'rentbyhosting' ); ?></a>
				</div>
			<?php endif; ?>
		</div>
	</div>
</main>
<?php
get_footer();
