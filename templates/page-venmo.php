<?php
/**
 * Venmo payment handoff and return page.
 *
 * @package RentByHosting
 */

defined( 'ABSPATH' ) || exit;

$reservation = \RentByHosting\Payments\Venmo::handoff_reservation();
$returned    = ! empty( $_GET['rh_venmo_return'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$cookie      = $reservation ? 'rh_venmo_' . preg_replace( '/[^A-Z0-9]/', '', (string) $reservation['code'] ) : '';

if ( $reservation && ! $returned && ( '' === $cookie || empty( $_COOKIE[ $cookie ] ) ) ) {
	if ( $cookie ) {
		setcookie( $cookie, '1', time() + HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
	}
	$venmo_url = \RentByHosting\Payments\Venmo::payment_url( $reservation );
	$return    = add_query_arg( 'rh_venmo_return', '1', \RentByHosting\Payments\Venmo::handoff_url( $reservation ) );
	$venmo_url = add_query_arg(
		array(
			'return_url' => $return,
			'cancel_url' => \RentByHosting\Payments\Venmo::cancel_url( $reservation ),
		),
		$venmo_url
	);
	wp_redirect( $venmo_url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
	exit;
}

get_header();
?>
<main class="rh-page">
	<div class="rh-page-inner">
		<div class="rh-app">
			<?php if ( ! $reservation ) : ?>
				<h2 class="rh-heading"><?php esc_html_e( 'Venmo payment', 'rentbyhosting' ); ?></h2>
				<p><?php esc_html_e( 'This Venmo payment session is no longer available.', 'rentbyhosting' ); ?></p>
			<?php else : ?>
				<h2 class="rh-heading"><?php esc_html_e( 'Venmo payment', 'rentbyhosting' ); ?></h2>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: reservation code, 2: amount */
							__( 'Reservation %1$s is ready to continue after Venmo. Amount due: %2$s.', 'rentbyhosting' ),
							(string) $reservation['code'],
							\RentByHosting\Settings::format_money( (float) $reservation['amount_due'] )
						)
					);
					?>
				</p>
				<p class="rh-muted"><?php esc_html_e( 'If Venmo did not return you here, use Continue after a successful payment, or mark the payment unsuccessful to cancel this reservation.', 'rentbyhosting' ); ?></p>
				<div class="rh-actions">
					<a class="rh-btn rh-btn-primary" href="<?php echo esc_url( \RentByHosting\Payments\Venmo::success_url( $reservation ) ); ?>"><?php esc_html_e( 'Continue', 'rentbyhosting' ); ?></a>
					<a class="rh-btn rh-btn-ghost" href="<?php echo esc_url( \RentByHosting\Payments\Venmo::cancel_url( $reservation ) ); ?>"><?php esc_html_e( 'Payment unsuccessful', 'rentbyhosting' ); ?></a>
					<a class="rh-btn rh-btn-ghost" href="<?php echo esc_url( \RentByHosting\Payments\Venmo::payment_url( $reservation ) ); ?>"><?php esc_html_e( 'Open Venmo again', 'rentbyhosting' ); ?></a>
				</div>
			<?php endif; ?>
		</div>
	</div>
</main>
<?php
get_footer();
