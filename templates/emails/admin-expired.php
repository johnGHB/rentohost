<?php
/**
 * Admin email when an unpaid reservation expires.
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
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Reservation expired', 'rentbyhosting' ); ?></h1>
<p>
	<?php
	echo esc_html(
		! empty( $extra['venmo'] )
			? sprintf( /* translators: %s: reservation code */ __( 'Reservation %s expired because the guest did not report a Venmo payment before the deadline. The dates were released.', 'rentbyhosting' ), $reservation['code'] )
			: sprintf( /* translators: %s: reservation code */ __( 'Reservation %s expired because payment was not completed. The dates were released.', 'rentbyhosting' ), $reservation['code'] )
	);
	?>
</p>
<p>
	<strong><?php echo esc_html( $reservation['code'] ); ?></strong><br />
	<?php echo esc_html( $reservation['guest_name'] . ' <' . $reservation['guest_email'] . '>' ); ?><br />
	<?php echo esc_html( $reservation['accommodation_title'] ?? '' ); ?><br />
	<?php echo esc_html( ( $reservation['check_in'] ?? '' ) . ' → ' . ( $reservation['check_out'] ?? '' ) ); ?>
</p>
<p><a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Open in wp-admin', 'rentbyhosting' ); ?></a></p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
