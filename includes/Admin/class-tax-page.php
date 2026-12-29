<?php
/**
 * Per-unit state, county, and city tax rates.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Settings;

/**
 * Class TaxPage
 */
class TaxPage {

	/**
	 * Persist per-unit tax rates.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_save_taxes'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_save_taxes' );

		$posted = isset( $_POST['rh_units'] ) ? wp_unslash( $_POST['rh_units'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! is_array( $posted ) ) {
			$posted = array();
		}

		foreach ( CondoUnit::all() as $unit ) {
			if ( ! isset( $posted[ $unit->ID ] ) || ! is_array( $posted[ $unit->ID ] ) ) {
				continue;
			}
			$row = $posted[ $unit->ID ];
			update_post_meta( $unit->ID, '_rh_tax_state', Settings::clamp_tax_rate( $row['tax_state'] ?? 0 ) );
			update_post_meta( $unit->ID, '_rh_tax_county', Settings::clamp_tax_rate( $row['tax_county'] ?? 0 ) );
			update_post_meta( $unit->ID, '_rh_tax_city', Settings::clamp_tax_rate( $row['tax_city'] ?? 0 ) );
			update_post_meta( $unit->ID, '_rh_tax_property', Settings::clamp_tax_rate( $row['tax_property'] ?? 0 ) );
			update_post_meta( $unit->ID, '_rh_tax_lodging', Settings::clamp_tax_rate( $row['tax_lodging'] ?? 0 ) );
		}

		add_settings_error( 'rh_taxes', 'saved', __( 'Tax rates saved.', 'rentbyhosting' ), 'updated' );
	}

	/**
	 * Render the per-unit tax settings form.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		settings_errors( 'rh_taxes' );
		$base  = Settings::tax_rates()['base'];
		$units = CondoUnit::all();
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Taxes', 'rentbyhosting' ); ?></h1>
			<p><?php esc_html_e( 'Each rate is applied to the reservation stay subtotal plus fees. The base tax from Settings is included when it is above 0. Each condo unit starts at 6% state tax, 6% county tax, 1% city tax, 0% property tax, and 0% lodging tax. Change those rates here for any unit.', 'rentbyhosting' ); ?></p>
			<p>
				<?php esc_html_e( 'Base tax (%)', 'rentbyhosting' ); ?>:
				<strong><?php echo esc_html( number_format_i18n( $base, 4 ) ); ?>%</strong>
				<span class="description"><?php esc_html_e( 'Set this on the Settings screen. Use 0 to leave it off.', 'rentbyhosting' ); ?></span>
			</p>
			<?php if ( empty( $units ) ) : ?>
				<p><?php esc_html_e( 'Add a condo unit before setting state, county, city, property, and lodging taxes.', 'rentbyhosting' ); ?></p>
			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field( 'rh_save_taxes' ); ?>
					<input type="hidden" name="rh_save_taxes" value="1" />
					<table class="widefat striped rh-tax-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></th>
								<th><?php esc_html_e( 'State tax (%)', 'rentbyhosting' ); ?></th>
								<th><?php esc_html_e( 'County tax (%)', 'rentbyhosting' ); ?></th>
								<th><?php esc_html_e( 'City tax (%)', 'rentbyhosting' ); ?></th>
								<th><?php esc_html_e( 'Property tax (%)', 'rentbyhosting' ); ?></th>
								<th><?php esc_html_e( 'Lodging tax (%)', 'rentbyhosting' ); ?></th>
								<th><?php esc_html_e( 'Combined rate', 'rentbyhosting' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $units as $unit ) : ?>
								<?php
								$rates    = Settings::tax_rates( (int) $unit->ID );
								$combined = $base + $rates['state'] + $rates['county'] + $rates['city'] + $rates['property'] + $rates['lodging'];
								?>
								<tr>
									<td>
										<strong><?php echo esc_html( get_the_title( $unit ) ); ?></strong>
										<?php if ( 'publish' !== $unit->post_status ) : ?>
											<span class="description"><?php echo esc_html( ucfirst( $unit->post_status ) ); ?></span>
										<?php endif; ?>
									</td>
									<td><input type="number" step="1" min="0" max="100" name="rh_units[<?php echo (int) $unit->ID; ?>][tax_state]" value="<?php echo esc_attr( $rates['state'] ); ?>" /></td>
									<td><input type="number" step="1" min="0" max="100" name="rh_units[<?php echo (int) $unit->ID; ?>][tax_county]" value="<?php echo esc_attr( $rates['county'] ); ?>" /></td>
									<td><input type="number" step="1" min="0" max="100" name="rh_units[<?php echo (int) $unit->ID; ?>][tax_city]" value="<?php echo esc_attr( $rates['city'] ); ?>" /></td>
									<td><input type="number" step="1" min="0" max="100" name="rh_units[<?php echo (int) $unit->ID; ?>][tax_property]" value="<?php echo esc_attr( $rates['property'] ); ?>" /></td>
									<td><input type="number" step="1" min="0" max="100" name="rh_units[<?php echo (int) $unit->ID; ?>][tax_lodging]" value="<?php echo esc_attr( $rates['lodging'] ); ?>" /></td>
									<td><?php echo esc_html( number_format_i18n( $combined, 0 ) ); ?>%</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php submit_button( __( 'Save tax rates', 'rentbyhosting' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
