<?php
/**
 * Admin new reservation email.
 *
 * @package RentoHost
 *
 * @var array $reservation Reservation.
 */

defined( 'ABSPATH' ) || exit;

$link = admin_url( 'admin.php?page=rentohost-reservations&id=' . (int) $reservation['id'] );
ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'New reservation', 'rentohost' ); ?></h1>
<p>
	<strong><?php echo esc_html( $reservation['code'] ); ?></strong> — <?php echo esc_html( $reservation['status'] ); ?><br />
	<?php echo esc_html( $reservation['guest_name'] . ' <' . $reservation['guest_email'] . '>' ); ?><br />
	<?php echo esc_html( $reservation['accommodation_title'] . ' / ' . $reservation['unit_title'] ); ?><br />
	<?php echo esc_html( $reservation['check_in'] . ' → ' . $reservation['check_out'] ); ?>
</p>
<p><?php esc_html_e( 'Total:', 'rentohost' ); ?> <?php echo esc_html( \RentoHost\Settings::format_money( (float) $reservation['grand_total'] ) ); ?></p>
<p><a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Open in wp-admin', 'rentohost' ); ?></a></p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
