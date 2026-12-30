<?php
/**
 * Admin reminder for Venmo payments waiting for review.
 *
 * @package RentByHosting
 *
 * @var array $reservation First reservation.
 * @var array $extra Extra.
 */

defined( 'ABSPATH' ) || exit;

use RentByHosting\Payments\Venmo;

ob_start();
?>
<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Venmo payments waiting for review', 'rentbyhosting' ); ?></h1>
<p><?php esc_html_e( 'These guests reported sending a Venmo payment. Check your Venmo account, then confirm or cancel each reservation.', 'rentbyhosting' ); ?></p>
<?php foreach ( (array) ( $extra['reservations'] ?? array() ) as $row ) : ?>
	<?php $sender = Venmo::format_identity( (string) ( $row['venmo_sender'] ?? '' ) ); ?>
	<p>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . (int) $row['id'] ) ); ?>"><strong><?php echo esc_html( $row['code'] ); ?></strong></a>
		— <?php echo esc_html( \RentByHosting\Settings::format_money( (float) $row['amount_due'] ) ); ?><br />
		<?php echo esc_html( $row['guest_name'] . ' <' . $row['guest_email'] . '>' ); ?><br />
		<?php if ( '' !== $sender ) : ?>
			<?php echo esc_html( sprintf( /* translators: %s: Venmo username */ __( 'Paid from: %s', 'rentbyhosting' ), $sender ) ); ?><br />
		<?php endif; ?>
		<?php echo esc_html( sprintf( /* translators: %s: date and time */ __( 'Reported: %s', 'rentbyhosting' ), Venmo::format_time( (string) ( $row['venmo_reported_at'] ?? '' ) ) ) ); ?><br />
		<?php echo esc_html( ( $row['accommodation_title'] ?? '' ) . ' · ' . ( $row['check_in'] ?? '' ) . ' → ' . ( $row['check_out'] ?? '' ) ); ?>
	</p>
<?php endforeach; ?>
<?php
$body_html = ob_get_clean();
include __DIR__ . '/layout.php';
