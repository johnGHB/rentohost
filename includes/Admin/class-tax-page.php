<?php
/**
 * State, county, and city tax rates.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Settings;

/**
 * Class TaxPage
 */
class TaxPage {

	/**
	 * Persist tax rates.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_save_taxes'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_save_taxes' );

		$current = Settings::all();
		$posted  = isset( $_POST['rh'] ) ? wp_unslash( $_POST['rh'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$current['tax_state']  = self::clamp_rate( $posted['tax_state'] ?? 0 );
		$current['tax_county'] = self::clamp_rate( $posted['tax_county'] ?? 0 );
		$current['tax_city']   = self::clamp_rate( $posted['tax_city'] ?? 0 );

		Settings::update( $current );
		add_settings_error( 'rh_taxes', 'saved', __( 'Tax rates saved.', 'rentbyhosting' ), 'updated' );
	}

	/**
	 * Render the tax settings form.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		settings_errors( 'rh_taxes' );
		$rates = Settings::tax_rates();
		$combined = $rates['base'] + $rates['state'] + $rates['county'] + $rates['city'];
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Taxes', 'rentbyhosting' ); ?></h1>
			<p><?php esc_html_e( 'Each rate is applied to the reservation stay subtotal plus fees. The base tax from Settings is included when it is above 0, then state, county, and city amounts are added and shown with the other booking costs.', 'rentbyhosting' ); ?></p>
			<form method="post">
				<?php wp_nonce_field( 'rh_save_taxes' ); ?>
				<input type="hidden" name="rh_save_taxes" value="1" />
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Base tax (%)', 'rentbyhosting' ); ?></th>
						<td>
							<?php echo esc_html( number_format_i18n( $rates['base'], 4 ) ); ?>%
							<p class="description"><?php esc_html_e( 'Set this on the Settings screen. Use 0 to leave it off.', 'rentbyhosting' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'State tax (%)', 'rentbyhosting' ); ?></th>
						<td><input type="number" step="0.0001" min="0" max="100" name="rh[tax_state]" value="<?php echo esc_attr( $rates['state'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'County tax (%)', 'rentbyhosting' ); ?></th>
						<td><input type="number" step="0.0001" min="0" max="100" name="rh[tax_county]" value="<?php echo esc_attr( $rates['county'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'City tax (%)', 'rentbyhosting' ); ?></th>
						<td><input type="number" step="0.0001" min="0" max="100" name="rh[tax_city]" value="<?php echo esc_attr( $rates['city'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Combined rate', 'rentbyhosting' ); ?></th>
						<td><?php echo esc_html( number_format_i18n( $combined, 4 ) ); ?>%</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save tax rates', 'rentbyhosting' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Clamp a posted tax rate.
	 *
	 * @param mixed $value Raw value.
	 * @return float
	 */
	private static function clamp_rate( $value ): float {
		$rate = (float) $value;
		if ( $rate < 0 ) {
			return 0.0;
		}
		if ( $rate > 100 ) {
			return 100.0;
		}
		return round( $rate, 4 );
	}
}
