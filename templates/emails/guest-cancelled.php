<?php
/**
 * Guest cancellation email.
 *
 * @package RentByHosting
 *
 * @var array  $reservation Reservation.
 * @var array  $extra Extra.
 */

defined( 'ABSPATH' ) || exit;

ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Reservation cancelled', 'rentbyhosting' ); ?></h1>
<p><?php echo esc_html( sprintf( /* translators: %s: guest name */ __( 'Hello %s,', 'rentbyhosting' ), $reservation['guest_name'] ) ); ?></p>
<p><?php echo esc_html( sprintf( /* translators: %s: code */ __( 'Reservation %s has been cancelled and those dates are available again.', 'rentbyhosting' ), $reservation['code'] ) ); ?></p>
<?php if ( isset( $reservation['cancel_percent'] ) && ! \RentByHosting\Booking\Cancellation::is_payment_cancel( $reservation ) ) : ?>
	<p>
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: percent, 2: refund amount */
				__( 'Return %1$s%%. Refund due: %2$s.', 'rentbyhosting' ),
				rtrim( rtrim( number_format_i18n( (float) $reservation['cancel_percent'], 2 ), '0' ), '.' ),
				\RentByHosting\Settings::format_money( (float) ( $reservation['cancel_refund'] ?? 0 ) )
			)
		);
		?>
	</p>
<?php endif; ?>
<?php if ( ! empty( $extra['reason'] ) ) : ?>
	<p><?php echo esc_html( $extra['reason'] ); ?></p>
<?php endif; ?>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
