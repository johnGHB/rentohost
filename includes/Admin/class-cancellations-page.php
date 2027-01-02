<?php
/**
 * Cancellation rules screen.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Booking\Cancellation;
use RentByHosting\Settings;

/**
 * Class CancellationsPage
 */
class CancellationsPage {

	/**
	 * Persist cancellation settings.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_save_cancellations'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_save_cancellations' );

		$current = Settings::all();
		$posted  = isset( $_POST['rh'] ) ? wp_unslash( $_POST['rh'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$current['cancellation_default_percent'] = Cancellation::clamp_percent( $posted['cancellation_default_percent'] ?? ( $current['cancellation_default_percent'] ?? 0 ) );
		$current['cancellation_rules']           = Cancellation::sanitize_rules( $posted['cancellation_rules'] ?? array() );

		Settings::update( $current );
		add_settings_error( 'rh_cancellations', 'saved', __( 'Cancellations saved.', 'rentbyhosting' ), 'updated' );
	}

	/**
	 * Render the cancellation form.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		settings_errors( 'rh_cancellations' );
		$s = Settings::all();
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Cancellations', 'rentbyhosting' ); ?></h1>
			<form method="post">
				<?php wp_nonce_field( 'rh_save_cancellations' ); ?>
				<input type="hidden" name="rh_save_cancellations" value="1" />

				<p class="description"><?php esc_html_e( 'Guests can cancel their reservations from My Account before check-in. After check-in, only an administrator can cancel. A rule can return a percent if cancelled within a period, or if cancelled prior to that period. If more than one rule matches, the rule with the shortest period is used. Fees, including damage protection, and taxes are included in the cancellation amount before check-in. After check-in, fees and taxes are left out of the refund. Administrators can override the return percent on the reservation.', 'rentbyhosting' ); ?></p>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Default Return (%)', 'rentbyhosting' ); ?></th>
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
						<?php self::rule_row( (int) $index, $rule ); ?>
					<?php endforeach; ?>
				</div>
				<p>
					<button type="button" class="button" id="rh-add-cancel-rule"><?php esc_html_e( 'Add cancellation rule', 'rentbyhosting' ); ?></button>
				</p>
				<template id="rh-cancel-rule-template">
					<?php
					self::rule_row(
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

				<?php submit_button( __( 'Save cancellations', 'rentbyhosting' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * One cancellation rule row.
	 *
	 * @param int|string           $index Row index.
	 * @param array<string, mixed> $rule  Rule values.
	 */
	private static function rule_row( $index, array $rule ): void {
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
