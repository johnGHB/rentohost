<?php
/**
 * Admin new reservation email.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 */

defined( 'ABSPATH' ) || exit;

$link = admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . (int) $reservation['id'] );
ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'New reservation', 'rentbyhosting' ); ?></h1>
<p>
	<strong><?php echo esc_html( $reservation['code'] ); ?></strong> — <?php echo esc_html( $reservation['status'] ); ?><br />
	<?php echo esc_html( $reservation['guest_name'] . ' <' . $reservation['guest_email'] . '>' ); ?><br />
	<?php echo esc_html( $reservation['accommodation_title'] ); ?><br />
	<?php echo esc_html( $reservation['check_in'] . ' → ' . $reservation['check_out'] ); ?>
</p>
<?php include __DIR__ . '/cost-breakdown.php'; ?>
<p><a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Open in wp-admin', 'rentbyhosting' ); ?></a></p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
