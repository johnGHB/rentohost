<?php
/**
 * Guest Venmo payment instructions email.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 */

defined( 'ABSPATH' ) || exit;

use RentByHosting\Payments\Venmo;

ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Complete your Venmo payment', 'rentbyhosting' ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: %s: guest name */ __( 'Hello %s,', 'rentbyhosting' ), $reservation['guest_name'] ) ); ?></p>
<p><?php esc_html_e( 'We are holding your dates while you pay with Venmo.', 'rentbyhosting' ); ?></p>
<p>
	<?php echo esc_html( $reservation['accommodation_title'] ?? '' ); ?><br />
	<?php echo esc_html( ( $reservation['check_in'] ?? '' ) . ' → ' . ( $reservation['check_out'] ?? '' ) ); ?>
</p>
<p>
	<?php esc_html_e( 'Amount:', 'rentbyhosting' ); ?> <strong><?php echo esc_html( \RentByHosting\Settings::format_money( (float) $reservation['amount_due'] ) ); ?></strong><br />
	<?php esc_html_e( 'Pay to:', 'rentbyhosting' ); ?> <strong><?php echo esc_html( Venmo::display_identity() ); ?></strong><br />
	<?php esc_html_e( 'Include this reservation code in the note:', 'rentbyhosting' ); ?> <strong><?php echo esc_html( $reservation['code'] ); ?></strong><br />
	<?php esc_html_e( 'Deadline:', 'rentbyhosting' ); ?> <strong><?php echo esc_html( Venmo::format_time( (string) ( $reservation['venmo_deadline'] ?? '' ) ) ); ?></strong>
</p>
<p><?php esc_html_e( 'After you pay, open the payment page and select "I sent the payment" before the deadline. If you do not report your payment in time, this reservation expires and the dates are released.', 'rentbyhosting' ); ?></p>
<p><a href="<?php echo esc_url( Venmo::handoff_url( $reservation ) ); ?>"><?php esc_html_e( 'Open the Venmo payment page', 'rentbyhosting' ); ?></a></p>
<p><?php esc_html_e( 'We will email your confirmation once we verify the payment.', 'rentbyhosting' ); ?></p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
