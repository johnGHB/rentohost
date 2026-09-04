<?php
/**
 * Guest cancellation email.
 *
 * @package RentoHost
 *
 * @var array  $reservation Reservation.
 * @var array  $extra Extra.
 */

defined( 'ABSPATH' ) || exit;

ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Reservation cancelled', 'rentohost' ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: %s: guest name */ __( 'Hello %s,', 'rentohost' ), $reservation['guest_name'] ) ); ?></p>
<p><?php echo esc_html( sprintf( /* translators: %s: code */ __( 'Reservation %s has been cancelled and those dates are available again.', 'rentohost' ), $reservation['code'] ) ); ?></p>
<?php if ( ! empty( $extra['reason'] ) ) : ?>
	<p><?php echo esc_html( $extra['reason'] ); ?></p>
<?php endif; ?>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
