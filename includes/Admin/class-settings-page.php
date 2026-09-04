<?php
/**
 * Plugin settings screen.
 *
 * @package RentoHost
 */

namespace RentoHost\Admin;

defined( 'ABSPATH' ) || exit;

use RentoHost\Settings;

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

		$current = Settings::all();
		$posted  = isset( $_POST['rh'] ) ? wp_unslash( $_POST['rh'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$map     = array(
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
			'min_nights'        => 'intval',
			'admin_email'       => 'sanitize_email',
			'from_name'         => 'sanitize_text_field',
			'from_email'        => 'sanitize_email',
			'stripe_pk'         => 'sanitize_text_field',
			'stripe_sk'         => 'sanitize_text_field',
			'stripe_whsec'      => 'sanitize_text_field',
			'paypal_email'      => 'sanitize_email',
		);

		foreach ( $map as $key => $cb ) {
			if ( isset( $posted[ $key ] ) ) {
				$current[ $key ] = $cb( $posted[ $key ] );
			}
		}

		$current['stripe_enabled']   = empty( $posted['stripe_enabled'] ) ? 0 : 1;
		$current['stripe_test_mode'] = empty( $posted['stripe_test_mode'] ) ? 0 : 1;
		$current['paypal_enabled']   = empty( $posted['paypal_enabled'] ) ? 0 : 1;
		$current['paypal_sandbox']   = empty( $posted['paypal_sandbox'] ) ? 0 : 1;

		Settings::update( $current );
		add_settings_error( 'rh_settings', 'saved', __( 'Settings saved.', 'rentohost' ), 'updated' );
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
			<h1><?php esc_html_e( 'RentoHost Settings', 'rentohost' ); ?></h1>
			<form method="post">
				<?php wp_nonce_field( 'rh_save_settings' ); ?>
				<input type="hidden" name="rh_save_settings" value="1" />

				<h2><?php esc_html_e( 'Property defaults', 'rentohost' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Currency code', 'rentohost' ); ?></th>
						<td><input name="rh[currency]" value="<?php echo esc_attr( $s['currency'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Currency symbol', 'rentohost' ); ?></th>
						<td><input name="rh[currency_symbol]" value="<?php echo esc_attr( $s['currency_symbol'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Symbol position', 'rentohost' ); ?></th>
						<td>
							<select name="rh[currency_position]">
								<option value="before" <?php selected( $s['currency_position'], 'before' ); ?>><?php esc_html_e( 'Before amount', 'rentohost' ); ?></option>
								<option value="after" <?php selected( $s['currency_position'], 'after' ); ?>><?php esc_html_e( 'After amount', 'rentohost' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Check-in / Check-out', 'rentohost' ); ?></th>
						<td>
							<input type="time" name="rh[check_in_time]" value="<?php echo esc_attr( $s['check_in_time'] ); ?>" />
							<input type="time" name="rh[check_out_time]" value="<?php echo esc_attr( $s['check_out_time'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Tax rate (%)', 'rentohost' ); ?></th>
						<td><input type="number" step="0.01" name="rh[tax_rate]" value="<?php echo esc_attr( $s['tax_rate'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Default minimum nights', 'rentohost' ); ?></th>
						<td><input type="number" min="1" name="rh[min_nights]" value="<?php echo esc_attr( $s['min_nights'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Inventory hold (minutes)', 'rentohost' ); ?></th>
						<td><input type="number" min="5" name="rh[hold_minutes]" value="<?php echo esc_attr( $s['hold_minutes'] ); ?>" /></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Payment policy', 'rentohost' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Collection mode', 'rentohost' ); ?></th>
						<td>
							<select name="rh[payment_policy]">
								<option value="full" <?php selected( $s['payment_policy'], 'full' ); ?>><?php esc_html_e( '100% full payment', 'rentohost' ); ?></option>
								<option value="deposit_fixed" <?php selected( $s['payment_policy'], 'deposit_fixed' ); ?>><?php esc_html_e( 'Fixed deposit', 'rentohost' ); ?></option>
								<option value="deposit_percent" <?php selected( $s['payment_policy'], 'deposit_percent' ); ?>><?php esc_html_e( 'Percentage deposit', 'rentohost' ); ?></option>
								<option value="arrival" <?php selected( $s['payment_policy'], 'arrival' ); ?>><?php esc_html_e( 'Pay on arrival', 'rentohost' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Fixed deposit amount', 'rentohost' ); ?></th>
						<td><input type="number" step="0.01" name="rh[deposit_amount]" value="<?php echo esc_attr( $s['deposit_amount'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Deposit percent', 'rentohost' ); ?></th>
						<td><input type="number" step="0.01" name="rh[deposit_percent]" value="<?php echo esc_attr( $s['deposit_percent'] ); ?>" /></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Stripe', 'rentohost' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Enable Stripe', 'rentohost' ); ?></th>
						<td><label><input type="checkbox" name="rh[stripe_enabled]" value="1" <?php checked( $s['stripe_enabled'] ); ?> /> <?php esc_html_e( 'Accept Stripe Checkout', 'rentohost' ); ?></label></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Test mode', 'rentohost' ); ?></th>
						<td><label><input type="checkbox" name="rh[stripe_test_mode]" value="1" <?php checked( $s['stripe_test_mode'] ); ?> /> <?php esc_html_e( 'Use test keys', 'rentohost' ); ?></label></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Publishable key', 'rentohost' ); ?></th>
						<td><input class="regular-text" name="rh[stripe_pk]" value="<?php echo esc_attr( $s['stripe_pk'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Secret key', 'rentohost' ); ?></th>
						<td><input class="regular-text" name="rh[stripe_sk]" value="<?php echo esc_attr( $s['stripe_sk'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Webhook signing secret', 'rentohost' ); ?></th>
						<td>
							<input class="regular-text" name="rh[stripe_whsec]" value="<?php echo esc_attr( $s['stripe_whsec'] ); ?>" />
							<p class="description"><?php echo esc_html( rest_url( 'rentohost/v1/webhooks/stripe' ) ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'PayPal Standard', 'rentohost' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Enable PayPal', 'rentohost' ); ?></th>
						<td><label><input type="checkbox" name="rh[paypal_enabled]" value="1" <?php checked( $s['paypal_enabled'] ); ?> /> <?php esc_html_e( 'Accept PayPal Standard', 'rentohost' ); ?></label></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Sandbox', 'rentohost' ); ?></th>
						<td><label><input type="checkbox" name="rh[paypal_sandbox]" value="1" <?php checked( $s['paypal_sandbox'] ); ?> /> <?php esc_html_e( 'Use PayPal sandbox', 'rentohost' ); ?></label></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'PayPal email', 'rentohost' ); ?></th>
						<td>
							<input class="regular-text" name="rh[paypal_email]" value="<?php echo esc_attr( $s['paypal_email'] ); ?>" />
							<p class="description"><?php echo esc_html( rest_url( 'rentohost/v1/webhooks/paypal' ) ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Notifications', 'rentohost' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Admin email', 'rentohost' ); ?></th>
						<td><input class="regular-text" name="rh[admin_email]" value="<?php echo esc_attr( $s['admin_email'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'From name / email', 'rentohost' ); ?></th>
						<td>
							<input name="rh[from_name]" value="<?php echo esc_attr( $s['from_name'] ); ?>" />
							<input name="rh[from_email]" value="<?php echo esc_attr( $s['from_email'] ); ?>" />
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save settings', 'rentohost' ) ); ?>
			</form>
		</div>
		<?php
	}
}
