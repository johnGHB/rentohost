<?php
/**
 * Guest payment confirmed email.
 *
 * @package RentoHost
 *
 * @var array $reservation Reservation.
 */

defined( 'ABSPATH' ) || exit;

ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Your reservation is confirmed', 'rentohost' ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: %s: guest name */ __( 'Hello %s,', 'rentohost' ), $reservation['guest_name'] ) ); ?></p>
<p><?php esc_html_e( 'A physical room has been assigned for your dates.', 'rentohost' ); ?></p>
<p>
	<strong><?php echo esc_html( $reservation['code'] ); ?></strong><br />
	<?php echo esc_html( $reservation['accommodation_title'] ); ?><br />
	<?php echo esc_html( $reservation['unit_title'] ); ?><br />
	<?php echo esc_html( $reservation['check_in'] . ' → ' . $reservation['check_out'] ); ?><br />
	<?php echo esc_html( sprintf( /* translators: 1: adults, 2: children */ __( '%1$d adults, %2$d children', 'rentohost' ), (int) $reservation['adults'], (int) $reservation['children'] ) ); ?>
</p>
<p><?php esc_html_e( 'Total:', 'rentohost' ); ?> <strong><?php echo esc_html( \RentoHost\Settings::format_money( (float) $reservation['grand_total'] ) ); ?></strong></p>
<p><?php esc_html_e( 'We look forward to hosting you.', 'rentohost' ); ?></p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
