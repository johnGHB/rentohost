<?php
/**
 * Guest refund email.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 * @var array $extra Extra.
 */

defined( 'ABSPATH' ) || exit;

$amount = (float) ( $extra['amount'] ?? $reservation['satisfaction_refund'] ?? 0 );
$note   = (string) ( $extra['note'] ?? $reservation['refund_note'] ?? '' );

ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Reservation refund', 'rentbyhosting' ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: %s: guest name */ __( 'Hello %s,', 'rentbyhosting' ), $reservation['guest_name'] ) ); ?></p>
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
	<?php echo esc_html( $reservation['accommodation_title'] ?? '' ); ?><br />
	<?php echo esc_html( ( $reservation['check_in'] ?? '' ) . ' → ' . ( $reservation['check_out'] ?? '' ) ); ?>
</p>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
