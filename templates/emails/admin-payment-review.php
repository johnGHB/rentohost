<?php
/**
 * Admin email for a payment that needs review.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 * @var array $extra Extra.
 */

defined( 'ABSPATH' ) || exit;

$link = admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . (int) $reservation['id'] );
ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php echo esc_html( (string) ( $extra['heading'] ?? '' ) ); ?></h1>
<p><?php echo esc_html( (string) ( $extra['message'] ?? '' ) ); ?></p>
<p><?php echo esc_html( (string) ( $extra['next_step'] ?? '' ) ); ?></p>
<p>
	<strong><?php echo esc_html( $reservation['code'] ); ?></strong> — <?php echo esc_html( $reservation['status'] ); ?><br />
	<?php echo esc_html( $reservation['guest_name'] . ' <' . $reservation['guest_email'] . '>' ); ?><br />
	<?php echo esc_html( $reservation['accommodation_title'] ?? '' ); ?><br />
	<?php echo esc_html( ( $reservation['check_in'] ?? '' ) . ' → ' . ( $reservation['check_out'] ?? '' ) ); ?><br />
	<?php echo esc_html( trim( ( $reservation['gateway'] ?? '' ) . ' ' . ( $reservation['gateway_ref'] ?? '' ) ) ); ?>
</p>
<?php include __DIR__ . '/cost-breakdown.php'; ?>
<p><a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Open in wp-admin', 'rentbyhosting' ); ?></a></p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
