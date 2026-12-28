<?php
/**
 * Coupon codes screen.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Pricing\Coupons;
use RentByHosting\Settings;

/**
 * Class CouponsPage
 */
class CouponsPage {

	/**
	 * Persist coupons.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_save_coupons'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_save_coupons' );

		$current = Settings::all();
		$posted  = isset( $_POST['rh'] ) ? wp_unslash( $_POST['rh'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$current['coupons'] = Coupons::sanitize( $posted['coupons'] ?? array() );

		Settings::update( $current );
		add_settings_error( 'rh_coupons', 'saved', __( 'Coupons saved.', 'rentbyhosting' ), 'updated' );
	}

	/**
	 * Render the coupon form.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		settings_errors( 'rh_coupons' );
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Coupons', 'rentbyhosting' ); ?></h1>
			<form method="post">
				<?php wp_nonce_field( 'rh_save_coupons' ); ?>
				<input type="hidden" name="rh_save_coupons" value="1" />

				<p class="description"><?php esc_html_e( 'Create coupon codes that guests can apply at checkout. Each coupon can take a percent or a fixed amount from the stay subtotal only. Fees, taxes, and Stripe or PayPal transaction fees stay the same. New coupons start at 10%. Each coupon stays valid for a period of time from the day it is added, until a future date, or for a date range.', 'rentbyhosting' ); ?></p>
				<?php
				$coupons = Coupons::all();
				if ( empty( $coupons ) ) {
					$coupons = array(
						array(
							'code'             => '',
							'discount_type'    => 'percent',
							'discount_percent' => 10,
							'discount_amount'  => 0,
							'expiry_type'      => 'period',
							'period'           => 1,
							'period_unit'      => 'months',
							'starts_on'        => '',
							'expires_on'       => '',
							'created_at'       => '',
						),
					);
				}
				?>
				<div id="rh-coupons" class="rh-coupons">
					<?php foreach ( $coupons as $index => $coupon ) : ?>
						<?php self::coupon_row( (int) $index, $coupon ); ?>
					<?php endforeach; ?>
				</div>
				<p>
					<button type="button" class="button" id="rh-add-coupon"><?php esc_html_e( 'Add coupon', 'rentbyhosting' ); ?></button>
				</p>
				<template id="rh-coupon-template">
					<?php
					self::coupon_row(
						'__i__',
						array(
							'code'             => '',
							'discount_type'    => 'percent',
							'discount_percent' => 10,
							'discount_amount'  => 0,
							'expiry_type'      => 'period',
							'period'           => 1,
							'period_unit'      => 'months',
							'starts_on'        => '',
							'expires_on'       => '',
							'created_at'       => '',
						)
					);
					?>
				</template>

				<?php submit_button( __( 'Save coupons', 'rentbyhosting' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * One coupon row.
	 *
	 * @param int|string           $index  Row index.
	 * @param array<string, mixed> $coupon Coupon values.
	 */
	private static function coupon_row( $index, array $coupon ): void {
		$units = array(
			'days'   => __( 'days', 'rentbyhosting' ),
			'weeks'  => __( 'weeks', 'rentbyhosting' ),
			'months' => __( 'months', 'rentbyhosting' ),
		);
		$type          = (string) ( $coupon['expiry_type'] ?? 'period' );
		if ( ! in_array( $type, array( 'period', 'date', 'range' ), true ) ) {
			$type = 'period';
		}
		$discount_type = (string) ( $coupon['discount_type'] ?? 'percent' );
		if ( ! in_array( $discount_type, array( 'percent', 'fixed' ), true ) ) {
			$discount_type = 'percent';
		}
		$symbol     = (string) Settings::get( 'currency_symbol', '$' );
		$created_at = (string) ( $coupon['created_at'] ?? '' );
		$start_date = $created_at ? substr( $created_at, 0, 10 ) : current_time( 'Y-m-d' );
		?>
		<div class="rh-coupon">
			<input type="hidden" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][created_at]" value="<?php echo esc_attr( $created_at ); ?>" />
			<label>
				<?php esc_html_e( 'Coupon code', 'rentbyhosting' ); ?>
				<input type="text" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][code]" value="<?php echo esc_attr( (string) ( $coupon['code'] ?? '' ) ); ?>" maxlength="40" />
			</label>
			<label>
				<?php esc_html_e( 'Discount type', 'rentbyhosting' ); ?>
				<select class="rh-coupon-discount-type" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][discount_type]">
					<option value="percent" <?php selected( $discount_type, 'percent' ); ?>><?php esc_html_e( 'Percent', 'rentbyhosting' ); ?></option>
					<option value="fixed" <?php selected( $discount_type, 'fixed' ); ?>><?php esc_html_e( 'Fixed amount', 'rentbyhosting' ); ?></option>
				</select>
			</label>
			<label class="rh-coupon-percent" <?php echo 'percent' === $discount_type ? '' : 'hidden'; ?>>
				<?php esc_html_e( 'Discount (% of stay subtotal)', 'rentbyhosting' ); ?>
				<input type="number" step="1" min="1" max="100" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][discount_percent]" value="<?php echo esc_attr( (string) ( $coupon['discount_percent'] ?? 10 ) ); ?>" <?php disabled( 'percent' !== $discount_type ); ?> />
			</label>
			<label class="rh-coupon-fixed" <?php echo 'fixed' === $discount_type ? '' : 'hidden'; ?>>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: currency symbol */
						__( 'Discount (%s off stay subtotal)', 'rentbyhosting' ),
						$symbol
					)
				);
				?>
				<input type="number" step="1" min="1" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][discount_amount]" value="<?php echo esc_attr( (string) ( $coupon['discount_amount'] ?? '' ) ); ?>" <?php disabled( 'fixed' !== $discount_type ); ?> />
			</label>
			<label>
				<?php esc_html_e( 'Valid for', 'rentbyhosting' ); ?>
				<select class="rh-coupon-expiry-type" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][expiry_type]">
					<option value="period" <?php selected( $type, 'period' ); ?>><?php esc_html_e( 'Period of time', 'rentbyhosting' ); ?></option>
					<option value="date" <?php selected( $type, 'date' ); ?>><?php esc_html_e( 'Future date', 'rentbyhosting' ); ?></option>
					<option value="range" <?php selected( $type, 'range' ); ?>><?php esc_html_e( 'Date range', 'rentbyhosting' ); ?></option>
				</select>
			</label>
			<span class="rh-coupon-period" <?php echo 'period' === $type ? '' : 'hidden'; ?>>
				<input type="number" min="1" step="1" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][period]" value="<?php echo esc_attr( (string) ( $coupon['period'] ?? 1 ) ); ?>" <?php disabled( 'period' !== $type ); ?> />
				<select name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][period_unit]" <?php disabled( 'period' !== $type ); ?>>
					<?php foreach ( $units as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $coupon['period_unit'] ?? 'months', $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</span>
			<span class="rh-coupon-date" <?php echo 'date' === $type ? '' : 'hidden'; ?>>
				<input type="date" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][expires_on]" value="<?php echo esc_attr( 'date' === $type ? (string) ( $coupon['expires_on'] ?? '' ) : '' ); ?>" <?php disabled( 'date' !== $type ); ?> />
			</span>
			<span class="rh-coupon-start" <?php echo 'period' === $type ? '' : 'hidden'; ?>>
				<span class="rh-coupon-start-label"><?php esc_html_e( 'Start date', 'rentbyhosting' ); ?></span>
				<span class="rh-coupon-start-date"><?php echo esc_html( $start_date ); ?></span>
			</span>
			<span class="rh-coupon-range" <?php echo 'range' === $type ? '' : 'hidden'; ?>>
				<label>
					<?php esc_html_e( 'Start date', 'rentbyhosting' ); ?>
					<input type="date" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][starts_on]" value="<?php echo esc_attr( (string) ( $coupon['starts_on'] ?? '' ) ); ?>" <?php disabled( 'range' !== $type ); ?> />
				</label>
				<label>
					<?php esc_html_e( 'End date', 'rentbyhosting' ); ?>
					<input type="date" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][expires_on]" value="<?php echo esc_attr( 'range' === $type ? (string) ( $coupon['expires_on'] ?? '' ) : '' ); ?>" <?php disabled( 'range' !== $type ); ?> />
				</label>
			</span>
			<button type="button" class="button rh-remove-coupon"><?php esc_html_e( 'Remove', 'rentbyhosting' ); ?></button>
		</div>
		<?php
	}
}
