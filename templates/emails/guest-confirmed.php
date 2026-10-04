<?php
/**
 * Guest payment confirmed email.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 */

defined( 'ABSPATH' ) || exit;

ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Your reservation is confirmed', 'rentbyhosting' ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: %s: guest name */ __( 'Hello %s,', 'rentbyhosting' ), $reservation['guest_name'] ) ); ?></p>
<p><?php esc_html_e( 'Your condo unit is reserved for the dates below.', 'rentbyhosting' ); ?></p>
<p>
	<strong><?php echo esc_html( $reservation['code'] ); ?></strong><br />
	<?php echo esc_html( $reservation['accommodation_title'] ); ?><br />
	<?php echo esc_html( $reservation['check_in'] . ' → ' . $reservation['check_out'] ); ?><br />
	<?php echo esc_html( sprintf( /* translators: 1: adults, 2: children */ __( '%1$d adults, %2$d children', 'rentbyhosting' ), (int) $reservation['adults'], (int) $reservation['children'] ) ); ?>
</p>
<p><?php esc_html_e( 'Total:', 'rentbyhosting' ); ?> <strong><?php echo esc_html( \RentByHosting\Settings::format_money( (float) $reservation['grand_total'] ) ); ?></strong></p>
<p><?php esc_html_e( 'We look forward to hosting you.', 'rentbyhosting' ); ?></p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
