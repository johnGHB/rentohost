<?php
/**
 * Reservation cost breakdown for emails.
 *
 * @package RentByHosting
 *
 * @var array $reservation Reservation.
 */

defined( 'ABSPATH' ) || exit;

$taxes = isset( $reservation['taxes'] ) && is_array( $reservation['taxes'] ) ? $reservation['taxes'] : array();
?>
<p>
	<?php esc_html_e( 'Stay subtotal:', 'rentbyhosting' ); ?>
	<?php echo esc_html( \RentByHosting\Settings::format_money( (float) ( $reservation['subtotal'] ?? 0 ) ) ); ?><br />
	<?php if ( ! empty( $reservation['promotion_discount'] ) ) : ?>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: promotion percent */
				__( 'Special Promotion %s%%:', 'rentbyhosting' ),
				rtrim( rtrim( number_format_i18n( (float) ( $reservation['promotion_percent'] ?? 0 ), 2 ), '0' ), '.' )
			)
		);
		?>
		<?php echo esc_html( '-' . \RentByHosting\Settings::format_money( (float) $reservation['promotion_discount'] ) ); ?><br />
	<?php endif; ?>
	<?php if ( ! empty( $reservation['coupon_discount'] ) ) : ?>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: coupon code */
				__( 'Coupon %s:', 'rentbyhosting' ),
				(string) ( $reservation['coupon_code'] ?? '' )
			)
		);
		?>
		<?php echo esc_html( '-' . \RentByHosting\Settings::format_money( (float) $reservation['coupon_discount'] ) ); ?><br />
	<?php endif; ?>
	<?php esc_html_e( 'Fees:', 'rentbyhosting' ); ?>
	<?php echo esc_html( \RentByHosting\Settings::format_money( (float) ( $reservation['fees_total'] ?? 0 ) ) ); ?><br />
	<?php if ( $taxes ) : ?>
		<?php foreach ( $taxes as $tax ) : ?>
			<?php
			$label = (string) ( $tax['label'] ?? __( 'Tax', 'rentbyhosting' ) );
			if ( ! empty( $tax['rate'] ) ) {
				$label .= ' (' . number_format_i18n( (float) $tax['rate'], 4 ) . '%)';
			}
			?>
			<?php echo esc_html( $label ); ?>:
			<?php echo esc_html( \RentByHosting\Settings::format_money( (float) ( $tax['amount'] ?? 0 ) ) ); ?><br />
		<?php endforeach; ?>
	<?php else : ?>
		<?php esc_html_e( 'Tax:', 'rentbyhosting' ); ?>
		<?php echo esc_html( \RentByHosting\Settings::format_money( (float) ( $reservation['tax_total'] ?? 0 ) ) ); ?><br />
	<?php endif; ?>
	<?php esc_html_e( 'Total:', 'rentbyhosting' ); ?>
	<strong><?php echo esc_html( \RentByHosting\Settings::format_money( (float) ( $reservation['grand_total'] ?? 0 ) ) ); ?></strong>
</p>
