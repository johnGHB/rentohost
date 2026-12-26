<?php
/**
 * Guest pending reservation email.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 */

defined( 'ABSPATH' ) || exit;

ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'We received your reservation', 'rentbyhosting' ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: %s: guest name */ __( 'Hello %s,', 'rentbyhosting' ), $reservation['guest_name'] ) ); ?></p>
<p><?php esc_html_e( 'Your stay is held while payment is completed.', 'rentbyhosting' ); ?></p>
<p><strong><?php echo esc_html( $reservation['code'] ); ?></strong><br />
<?php echo esc_html( $reservation['accommodation_title'] ); ?><br />
<?php echo esc_html( $reservation['check_in'] . ' → ' . $reservation['check_out'] ); ?></p>
<?php include __DIR__ . '/cost-breakdown.php'; ?>
<p><?php esc_html_e( 'Amount due now:', 'rentbyhosting' ); ?> <strong><?php echo esc_html( \RentByHosting\Settings::format_money( (float) $reservation['amount_due'] ) ); ?></strong></p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
