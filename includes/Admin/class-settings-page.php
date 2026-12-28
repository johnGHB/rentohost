<?php
/**
 * Plugin settings screen.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Booking\Cancellation;
use RentByHosting\Pricing\Coupons;
use RentByHosting\Settings;
use RentByHosting\Support\Dates;

/**
 * Class SettingsPage
 */
class SettingsPage {

	/**
	 * Persist settings.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_save_settings'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_save_settings' );

		$current  = Settings::all();
		$previous = $current;
		$posted   = isset( $_POST['rh'] ) ? wp_unslash( $_POST['rh'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$map      = array(
			'currency'          => 'sanitize_text_field',
			'currency_symbol'   => 'sanitize_text_field',
			'currency_position' => 'sanitize_key',
			'check_in_time'     => 'sanitize_text_field',
			'check_out_time'    => 'sanitize_text_field',
			'tax_rate'          => 'floatval',
			'payment_policy'    => 'sanitize_key',
			'deposit_amount'    => 'floatval',
			'deposit_percent'   => 'floatval',
			'hold_minutes'      => 'intval',
			'unconfirmed_account_days' => 'intval',
			'min_nights'        => 'intval',
			'max_nights'        => 'intval',
			'admin_email'       => array( Settings::class, 'sanitize_email_list' ),
			'from_name'         => 'sanitize_text_field',
			'from_email'        => 'sanitize_email',
			'stripe_pk'         => 'sanitize_text_field',
			'stripe_sk'         => 'sanitize_text_field',
			'stripe_whsec'      => 'sanitize_text_field',
			'stripe_fee_percent' => 'floatval',
			'paypal_email'      => 'sanitize_email',
			'paypal_fee_percent' => 'floatval',
			'zelle_identity'    => 'sanitize_text_field',
			'venmo_id'          => array( \RentByHosting\Payments\Venmo::class, 'sanitize_identity' ),
			'venmo_fee_percent' => 'floatval',
			'cancellation_default_percent' => 'floatval',
			'damage_protection_fee' => 'floatval',
			'damage_protection_coverage' => 'floatval',
			'reservation_color' => 'sanitize_text_field',
		);

		foreach ( $map as $key => $cb ) {
			if ( isset( $posted[ $key ] ) ) {
				$current[ $key ] = $cb( $posted[ $key ] );
			}
		}

		if ( isset( $current['tax_rate'] ) ) {
			$current['tax_rate'] = max( 0, min( 100, round( (float) $current['tax_rate'], 4 ) ) );
		}

		$current['cancellation_default_percent'] = Cancellation::clamp_percent( $current['cancellation_default_percent'] ?? 0 );
		$current['cancellation_rules']           = Cancellation::sanitize_rules( $posted['cancellation_rules'] ?? array() );
		$current['damage_protection_fee']        = max( 0, round( (float) ( $current['damage_protection_fee'] ?? 0 ), 2 ) );
		$current['damage_protection_coverage']   = max( 0, round( (float) ( $current['damage_protection_coverage'] ?? 0 ), 2 ) );
		$current['paypal_fee_percent']           = max( 0, min( 100, round( (float) ( $current['paypal_fee_percent'] ?? 3 ), 4 ) ) );
		$current['stripe_fee_percent']           = max( 0, min( 100, round( (float) ( $current['stripe_fee_percent'] ?? 3 ), 4 ) ) );
		$current['venmo_fee_percent']            = max( 0, min( 100, round( (float) ( $current['venmo_fee_percent'] ?? 3 ), 4 ) ) );
		$current['min_nights'] = max( 1, (int) ( $current['min_nights'] ?? 1 ) );
		$current['max_nights'] = max( 0, (int) ( $current['max_nights'] ?? 180 ) );
		$current['max_reservation_time'] = Dates::sanitize_reservation_time( (string) ( $posted['max_reservation_time'] ?? ( $current['max_reservation_time'] ?? '1y' ) ) );
		$current['unconfirmed_account_days'] = max( 1, min( 365, (int) ( $current['unconfirmed_account_days'] ?? 3 ) ) );
		if ( $current['max_nights'] > 0 && $current['max_nights'] < $current['min_nights'] ) {
			$current['max_nights'] = $current['min_nights'];
		}

		$current['reservation_color']            = Settings::sanitize_hex_color_setting(
			$current['reservation_color'] ?? '',
			Settings::DEFAULT_RESERVATION_COLOR
		);

		$current['stripe_enabled']   = empty( $posted['stripe_enabled'] ) ? 0 : 1;
		$current['stripe_test_mode'] = empty( $posted['stripe_test_mode'] ) ? 0 : 1;
		$current['paypal_enabled']   = empty( $posted['paypal_enabled'] ) ? 0 : 1;
		$current['paypal_sandbox']   = empty( $posted['paypal_sandbox'] ) ? 0 : 1;
		$current['coupons']          = Coupons::sanitize( $posted['coupons'] ?? array() );

		if ( isset( $posted['admin_email'] ) && '' !== trim( (string) $posted['admin_email'] ) && '' === (string) $current['admin_email'] ) {
			$current['admin_email'] = (string) ( $previous['admin_email'] ?? '' );
			add_settings_error( 'rh_settings', 'admin_email', __( 'Enter a valid admin email, or several addresses separated by commas.', 'rentbyhosting' ), 'error' );
		}
		if ( isset( $posted['from_email'] ) && '' !== trim( (string) $posted['from_email'] ) && ! is_email( (string) $current['from_email'] ) ) {
			$current['from_email'] = (string) ( $previous['from_email'] ?? '' );
			add_settings_error( 'rh_settings', 'from_email', __( 'Enter a valid From email.', 'rentbyhosting' ), 'error' );
		}

		Settings::update( $current );
		add_settings_error( 'rh_settings', 'saved', __( 'Settings saved.', 'rentbyhosting' ), 'updated' );
	}

	/**
	 * Render form.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		settings_errors( 'rh_settings' );
		$s = Settings::all();
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'RentByHosting Settings', 'rentbyhosting' ); ?></h1>
			<form method="post">
				<?php wp_nonce_field( 'rh_save_settings' ); ?>
				<input type="hidden" name="rh_save_settings" value="1" />

				<h2><?php esc_html_e( 'Property defaults', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Currency code', 'rentbyhosting' ); ?></th>
						<td><input name="rh[currency]" value="<?php echo esc_attr( $s['currency'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Currency symbol', 'rentbyhosting' ); ?></th>
						<td><input name="rh[currency_symbol]" value="<?php echo esc_attr( $s['currency_symbol'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Symbol position', 'rentbyhosting' ); ?></th>
						<td>
							<select name="rh[currency_position]">
								<option value="before" <?php selected( $s['currency_position'], 'before' ); ?>><?php esc_html_e( 'Before amount', 'rentbyhosting' ); ?></option>
								<option value="after" <?php selected( $s['currency_position'], 'after' ); ?>><?php esc_html_e( 'After amount', 'rentbyhosting' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Check-in / Check-out', 'rentbyhosting' ); ?></th>
						<td>
							<input type="time" name="rh[check_in_time]" value="<?php echo esc_attr( $s['check_in_time'] ); ?>" />
							<input type="time" name="rh[check_out_time]" value="<?php echo esc_attr( $s['check_out_time'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Default check-in is 4:00 PM and default check-out is 10:00 AM Central Time (CST).', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Base tax (%)', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="1" min="0" max="100" name="rh[tax_rate]" value="<?php echo esc_attr( $s['tax_rate'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Applied to every reservation. Set to 0 to skip the base tax. State, county, and city rates from the Taxes screen are added on top when they are set.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Default minimum nights', 'rentbyhosting' ); ?></th>
						<td><input type="number" min="1" step="1" name="rh[min_nights]" value="<?php echo esc_attr( $s['min_nights'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Max Reservation Nights', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" min="0" step="1" name="rh[max_nights]" value="<?php echo esc_attr( (string) ( $s['max_nights'] ?? 180 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Longest stay allowed at checkout. Default is 180 nights. Set to 0 for no maximum.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Max Reservation Time', 'rentbyhosting' ); ?></th>
						<td>
							<select name="rh[max_reservation_time]">
								<?php foreach ( Dates::reservation_time_choices() as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) ( $s['max_reservation_time'] ?? '1y' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'How far ahead a reservation may reach, counted from today. Stays that extend past this date are blocked.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Inventory hold (minutes)', 'rentbyhosting' ); ?></th>
						<td><input type="number" min="5" step="1" name="rh[hold_minutes]" value="<?php echo esc_attr( $s['hold_minutes'] ); ?>" /></td>
					</tr>
					<tr>
						<th><label for="rh-unconfirmed-days"><?php esc_html_e( 'Unconfirmed account days', 'rentbyhosting' ); ?></label></th>
						<td>
							<input type="number" min="1" max="365" step="1" id="rh-unconfirmed-days" name="rh[unconfirmed_account_days]" value="<?php echo esc_attr( (string) ( $s['unconfirmed_account_days'] ?? 3 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Delete an unconfirmed guest account this many days after it is created. Default is 3 days.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Calendar color', 'rentbyhosting' ); ?></th>
						<td>
							<input type="color" name="rh[reservation_color]" value="<?php echo esc_attr( Settings::reservation_color() ); ?>" />
							<p class="description"><?php esc_html_e( 'Used on the calendar for reservations made in this RentByHosting application.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Payment policy', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Collection mode', 'rentbyhosting' ); ?></th>
						<td>
							<select name="rh[payment_policy]">
								<option value="full" <?php selected( $s['payment_policy'], 'full' ); ?>><?php esc_html_e( '100% full payment', 'rentbyhosting' ); ?></option>
								<option value="deposit_fixed" <?php selected( $s['payment_policy'], 'deposit_fixed' ); ?>><?php esc_html_e( 'Fixed deposit', 'rentbyhosting' ); ?></option>
								<option value="deposit_percent" <?php selected( $s['payment_policy'], 'deposit_percent' ); ?>><?php esc_html_e( 'Percentage deposit', 'rentbyhosting' ); ?></option>
								<option value="arrival" <?php selected( $s['payment_policy'], 'arrival' ); ?>><?php esc_html_e( 'Pay on arrival', 'rentbyhosting' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Fixed deposit amount', 'rentbyhosting' ); ?></th>
						<td><input type="number" step="1" min="0" name="rh[deposit_amount]" value="<?php echo esc_attr( $s['deposit_amount'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Deposit percent', 'rentbyhosting' ); ?></th>
						<td><input type="number" step="1" min="0" max="100" name="rh[deposit_percent]" value="<?php echo esc_attr( $s['deposit_percent'] ); ?>" /></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Damage protection', 'rentbyhosting' ); ?></h2>
				<p class="description"><?php esc_html_e( 'The damage protection fee is added to every checkout when it is greater than 0. Coverage is the amount protected. The same cancellation policy applies to this fee as to other fees.', 'rentbyhosting' ); ?></p>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Damage protection fee', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="1" min="0" name="rh[damage_protection_fee]" value="<?php echo esc_attr( (string) ( $s['damage_protection_fee'] ?? 49 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Fixed amount charged per stay. Set to 0 to skip damage protection.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Coverage amount', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="1" min="0" name="rh[damage_protection_coverage]" value="<?php echo esc_attr( (string) ( $s['damage_protection_coverage'] ?? 1000 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Shown at checkout as the damage protection coverage.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Cancellation', 'rentbyhosting' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Guests can cancel their reservations from My Account before check-in. After check-in, only an administrator can cancel. A rule can return a percent if cancelled within a period, or if cancelled prior to that period. If more than one rule matches, the rule with the shortest period is used. Fees, including damage protection, and taxes are included in the cancellation amount before check-in. After check-in, fees and taxes are left out of the refund. Administrators can override the return percent on the reservation.', 'rentbyhosting' ); ?></p>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Default return (%)', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="1" min="0" max="100" name="rh[cancellation_default_percent]" value="<?php echo esc_attr( (string) ( $s['cancellation_default_percent'] ?? 0 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Used when no cancellation rule matches.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>
				<?php
				$rules = Cancellation::rules();
				if ( empty( $rules ) ) {
					$rules = array(
						array(
							'percent'     => 0,
							'period'      => 1,
							'unit'        => 'days',
							'relative_to' => 'reservation',
							'condition'   => 'within',
						),
					);
				}
				?>
				<div id="rh-cancel-rules" class="rh-cancel-rules">
					<?php foreach ( $rules as $index => $rule ) : ?>
						<?php self::cancellation_rule_row( (int) $index, $rule ); ?>
					<?php endforeach; ?>
				</div>
				<p>
					<button type="button" class="button" id="rh-add-cancel-rule"><?php esc_html_e( 'Add cancellation rule', 'rentbyhosting' ); ?></button>
				</p>
				<template id="rh-cancel-rule-template">
					<?php
					self::cancellation_rule_row(
						'__i__',
						array(
							'percent'     => 0,
							'period'      => 1,
							'unit'        => 'days',
							'relative_to' => 'reservation',
							'condition'   => 'within',
						)
					);
					?>
				</template>

				<h2><?php esc_html_e( 'Coupons', 'rentbyhosting' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Create coupon codes that guests can apply at checkout. Each coupon can take a percent or a fixed amount from the stay subtotal only. Fees, taxes, and Stripe or PayPal transaction fees stay the same. New coupons start at 10%. Each coupon stays valid for a period of time from the day it is added, or until a future date.', 'rentbyhosting' ); ?></p>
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
							'expires_on'       => '',
							'created_at'       => '',
						)
					);
					?>
				</template>

				<h2><?php esc_html_e( 'Stripe', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Enable Stripe', 'rentbyhosting' ); ?></th>
						<td>
							<label><input type="checkbox" name="rh[stripe_enabled]" value="1" <?php checked( $s['stripe_enabled'] ); ?> /> <?php esc_html_e( 'Accept Stripe Checkout', 'rentbyhosting' ); ?></label>
							<p class="description"><?php esc_html_e( 'Stripe is enabled by default. Add the publishable and secret keys to take card payments.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Test mode', 'rentbyhosting' ); ?></th>
						<td><label><input type="checkbox" name="rh[stripe_test_mode]" value="1" <?php checked( $s['stripe_test_mode'] ); ?> /> <?php esc_html_e( 'Use test keys', 'rentbyhosting' ); ?></label></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Publishable key', 'rentbyhosting' ); ?></th>
						<td><input class="regular-text" name="rh[stripe_pk]" value="<?php echo esc_attr( $s['stripe_pk'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Secret key', 'rentbyhosting' ); ?></th>
						<td><input class="regular-text" name="rh[stripe_sk]" value="<?php echo esc_attr( $s['stripe_sk'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Webhook signing secret', 'rentbyhosting' ); ?></th>
						<td>
							<input class="regular-text" name="rh[stripe_whsec]" value="<?php echo esc_attr( $s['stripe_whsec'] ); ?>" />
							<p class="description"><?php echo esc_html( rest_url( 'rentbyhosting/v1/webhooks/stripe' ) ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Stripe transaction fee (%)', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="1" min="0" max="100" name="rh[stripe_fee_percent]" value="<?php echo esc_attr( $s['stripe_fee_percent'] ?? 3 ); ?>" />
							<p class="description"><?php esc_html_e( 'Added to the reservation total after the guest chooses Stripe at checkout. Default is 3%.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'PayPal Standard', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Enable PayPal', 'rentbyhosting' ); ?></th>
						<td>
							<label><input type="checkbox" name="rh[paypal_enabled]" value="1" <?php checked( $s['paypal_enabled'] ); ?> /> <?php esc_html_e( 'Accept PayPal Standard', 'rentbyhosting' ); ?></label>
							<p class="description"><?php esc_html_e( 'PayPal is enabled by default. Add the PayPal email to take PayPal payments.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Sandbox', 'rentbyhosting' ); ?></th>
						<td>
							<label><input type="checkbox" name="rh[paypal_sandbox]" value="1" <?php checked( $s['paypal_sandbox'] ); ?> /> <?php esc_html_e( 'Use PayPal sandbox', 'rentbyhosting' ); ?></label>
							<p class="description"><?php esc_html_e( 'Unchecked by default so checkout uses live PayPal. Check this only when the PayPal email is a sandbox business account.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'PayPal email', 'rentbyhosting' ); ?></th>
						<td>
							<input class="regular-text" name="rh[paypal_email]" value="<?php echo esc_attr( $s['paypal_email'] ); ?>" />
							<p class="description"><?php echo esc_html( rest_url( 'rentbyhosting/v1/webhooks/paypal' ) ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'PayPal transaction fee (%)', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="1" min="0" max="100" name="rh[paypal_fee_percent]" value="<?php echo esc_attr( $s['paypal_fee_percent'] ?? 3 ); ?>" />
							<p class="description"><?php esc_html_e( 'Added to the reservation total after the guest chooses PayPal at checkout. Default is 3%.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Zelle', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Zelle identity', 'rentbyhosting' ); ?></th>
						<td>
							<input class="regular-text" name="rh[zelle_identity]" value="<?php echo esc_attr( $s['zelle_identity'] ?? '' ); ?>" />
							<p class="description"><?php esc_html_e( 'Email or phone number guests should send Zelle payments to. Pay now (Zelle) is always shown at checkout. Guests see an error if this is blank. Confirm the reservation after the Zelle payment arrives.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Venmo', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Venmo ID', 'rentbyhosting' ); ?></th>
						<td>
							<input class="regular-text" name="rh[venmo_id]" value="<?php echo esc_attr( $s['venmo_id'] ?? '' ); ?>" />
							<p class="description"><?php esc_html_e( 'Venmo username guests should pay, such as rentbyhosting. Do not add .com. Pay Now (Venmo) is always shown at checkout. Guests see an error if this is blank. Checkout opens the Venmo payment website, then returns here to continue processing.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Venmo transaction fee (%)', 'rentbyhosting' ); ?></th>
						<td>
							<input type="number" step="1" min="0" max="100" name="rh[venmo_fee_percent]" value="<?php echo esc_attr( $s['venmo_fee_percent'] ?? 3 ); ?>" />
							<p class="description"><?php esc_html_e( 'Added to the reservation total after the guest chooses Venmo at checkout. Default is 3%.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Notifications', 'rentbyhosting' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><label for="rh-admin-email"><?php esc_html_e( 'Admin email', 'rentbyhosting' ); ?></label></th>
						<td>
							<span class="rh-admin-email-field">
								<input class="regular-text" type="text" id="rh-admin-email" name="rh[admin_email]" value="<?php echo esc_attr( (string) ( $s['admin_email'] ?? '' ) ); ?>" autocomplete="off" />
								<span class="description"><?php esc_html_e( 'Separate multiple admin emails with commas.', 'rentbyhosting' ); ?></span>
							</span>
						</td>
					</tr>
					<tr>
						<th><label for="rh-from-name"><?php esc_html_e( 'From name', 'rentbyhosting' ); ?></label></th>
						<td>
							<input class="regular-text" type="text" id="rh-from-name" name="rh[from_name]" value="<?php echo esc_attr( (string) ( $s['from_name'] ?? '' ) ); ?>" />
						</td>
					</tr>
					<tr>
						<th><label for="rh-from-email"><?php esc_html_e( 'From email', 'rentbyhosting' ); ?></label></th>
						<td>
							<input class="regular-text" type="text" id="rh-from-email" name="rh[from_email]" value="<?php echo esc_attr( (string) ( $s['from_email'] ?? '' ) ); ?>" autocomplete="off" />
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save settings', 'rentbyhosting' ) ); ?>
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
				<input type="date" name="rh[coupons][<?php echo esc_attr( (string) $index ); ?>][expires_on]" value="<?php echo esc_attr( (string) ( $coupon['expires_on'] ?? '' ) ); ?>" <?php disabled( 'date' !== $type ); ?> />
			</span>
			<span class="rh-coupon-start" <?php echo 'period' === $type ? '' : 'hidden'; ?>>
				<span class="rh-coupon-start-label"><?php esc_html_e( 'Start date', 'rentbyhosting' ); ?></span>
				<span class="rh-coupon-start-date"><?php echo esc_html( $start_date ); ?></span>
			</span>
			<button type="button" class="button rh-remove-coupon"><?php esc_html_e( 'Remove', 'rentbyhosting' ); ?></button>
		</div>
		<?php
	}

	/**
	 * One cancellation rule row.
	 *
	 * @param int|string           $index Row index.
	 * @param array<string, mixed> $rule  Rule values.
	 */
	private static function cancellation_rule_row( $index, array $rule ): void {
		$units = array(
			'hours'  => __( 'hours', 'rentbyhosting' ),
			'days'   => __( 'days', 'rentbyhosting' ),
			'weeks'  => __( 'weeks', 'rentbyhosting' ),
			'months' => __( 'months', 'rentbyhosting' ),
		);
		?>
		<div class="rh-cancel-rule">
			<span><?php esc_html_e( 'Return', 'rentbyhosting' ); ?></span>
			<input type="number" step="1" min="0" max="100" name="rh[cancellation_rules][<?php echo esc_attr( (string) $index ); ?>][percent]" value="<?php echo esc_attr( (string) ( $rule['percent'] ?? 0 ) ); ?>" />
			<span><?php esc_html_e( '%', 'rentbyhosting' ); ?></span>
			<select name="rh[cancellation_rules][<?php echo esc_attr( (string) $index ); ?>][condition]">
				<option value="within" <?php selected( $rule['condition'] ?? 'within', 'within' ); ?>><?php esc_html_e( 'if cancelled within', 'rentbyhosting' ); ?></option>
				<option value="prior" <?php selected( $rule['condition'] ?? 'within', 'prior' ); ?>><?php esc_html_e( 'if cancelled prior to', 'rentbyhosting' ); ?></option>
			</select>
			<input type="number" min="1" step="1" name="rh[cancellation_rules][<?php echo esc_attr( (string) $index ); ?>][period]" value="<?php echo esc_attr( (string) ( $rule['period'] ?? 1 ) ); ?>" />
			<select name="rh[cancellation_rules][<?php echo esc_attr( (string) $index ); ?>][unit]">
				<?php foreach ( $units as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $rule['unit'] ?? 'days', $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<span><?php esc_html_e( 'of', 'rentbyhosting' ); ?></span>
			<select name="rh[cancellation_rules][<?php echo esc_attr( (string) $index ); ?>][relative_to]">
				<option value="reservation" <?php selected( $rule['relative_to'] ?? 'reservation', 'reservation' ); ?>><?php esc_html_e( 'reservation', 'rentbyhosting' ); ?></option>
				<option value="check_in" <?php selected( $rule['relative_to'] ?? '', 'check_in' ); ?>><?php esc_html_e( 'check-in', 'rentbyhosting' ); ?></option>
			</select>
			<button type="button" class="button rh-remove-cancel-rule"><?php esc_html_e( 'Remove', 'rentbyhosting' ); ?></button>
		</div>
		<?php
	}
}
