<?php
/**
 * Guest email when a Venmo payment deadline passes.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 */

defined( 'ABSPATH' ) || exit;

ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Your reservation expired', 'rentbyhosting' ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: %s: guest name */ __( 'Hello %s,', 'rentbyhosting' ), $reservation['guest_name'] ) ); ?></p>
<p><?php echo esc_html( sprintf( /* translators: %s: reservation code */ __( 'We did not receive a report of your Venmo payment for reservation %s before the deadline, so the reservation expired and the dates were released.', 'rentbyhosting' ), $reservation['code'] ) ); ?></p>
<p>
	<?php echo esc_html( $reservation['accommodation_title'] ?? '' ); ?><br />
	<?php echo esc_html( ( $reservation['check_in'] ?? '' ) . ' → ' . ( $reservation['check_out'] ?? '' ) ); ?>
</p>
<p><?php esc_html_e( 'Please do not send a payment for this reservation. If you already paid, contact us with your reservation code and the Venmo username you paid from.', 'rentbyhosting' ); ?></p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
