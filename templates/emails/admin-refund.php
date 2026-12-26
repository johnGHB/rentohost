<?php
/**
 * Admin refund email.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 * @var array $extra Extra.
 */

defined( 'ABSPATH' ) || exit;

$amount = (float) ( $extra['amount'] ?? $reservation['satisfaction_refund'] ?? 0 );
$note   = (string) ( $extra['note'] ?? $reservation['refund_note'] ?? '' );
$link   = admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . (int) $reservation['id'] );

ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Reservation refund', 'rentbyhosting' ); ?></h1>
<p>
	<?php
	echo esc_html(
		sprintf(
			/* translators: 1: refund amount, 2: reservation code */
			__( 'A refund of %1$s has been recorded for reservation %2$s.', 'rentbyhosting' ),
			\RentByHosting\Settings::format_money( $amount ),
			$reservation['code']
		)
	);
	?>
</p>
<?php if ( '' !== $note ) : ?>
	<p><?php echo esc_html( sprintf( /* translators: %s: refund description */ __( 'Description: %s', 'rentbyhosting' ), $note ) ); ?></p>
<?php endif; ?>
<p>
	<strong><?php echo esc_html( $reservation['code'] ); ?></strong> — <?php echo esc_html( $reservation['status'] ); ?><br />
	<?php echo esc_html( $reservation['guest_name'] . ' <' . $reservation['guest_email'] . '>' ); ?><br />
	<?php echo esc_html( $reservation['accommodation_title'] ?? '' ); ?><br />
	<?php echo esc_html( ( $reservation['check_in'] ?? '' ) . ' → ' . ( $reservation['check_out'] ?? '' ) ); ?>
</p>
<p><a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Open in wp-admin', 'rentbyhosting' ); ?></a></p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
