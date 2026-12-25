<?php
/**
 * Date-range and recurring pricing rules.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Availability\Ledger;
use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Pricing\Repository;
use RentByHosting\Settings;

/**
 * Class PricingPage
 */
class PricingPage {

	/**
	 * Create / delete rules.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_pricing_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_pricing' );
		$action = sanitize_key( wp_unslash( $_POST['rh_pricing_action'] ) );

		if ( 'add' === $action ) {
			$days = 0;
			$selected = isset( $_POST['days'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['days'] ) ) : array();
			foreach ( $selected as $bit ) {
				$days |= $bit;
			}
			if ( 0 === $days ) {
				$days = 127;
			}
			$unit_id = (int) ( $_POST['accommodation_id'] ?? 0 );
			$start   = sanitize_text_field( wp_unslash( $_POST['start_date'] ?? '' ) );
			$end     = sanitize_text_field( wp_unslash( $_POST['end_date'] ?? '' ) );
			if ( Ledger::has_reserved_dates( $unit_id, $start, $end, $days ) ) {
				wp_safe_redirect(
					admin_url(
						'admin.php?page=rentbyhosting-pricing&accommodation_id=' . $unit_id . '&rh_error=reserved'
					)
				);
				exit;
			}
			Repository::insert_rule(
				array(
					'accommodation_id' => $unit_id,
					'rule_type'        => sanitize_key( wp_unslash( $_POST['rule_type'] ?? 'range' ) ),
					'label'            => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
					'start_date'       => $start,
					'end_date'         => $end,
					'days_of_week'     => $days,
					'price'            => (float) ( $_POST['price'] ?? 0 ),
					'flat_rate'        => empty( $_POST['flat_rate'] ) ? 0 : 1,
					'priority'         => (int) ( $_POST['priority'] ?? 10 ),
				)
			);
		}

		if ( 'delete' === $action ) {
			Repository::delete_rule( (int) ( $_POST['rule_id'] ?? 0 ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=rentbyhosting-pricing&accommodation_id=' . (int) ( $_POST['accommodation_id'] ?? 0 ) ) );
		exit;
	}

	/**
	 * Render pricing manager.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$types = CondoUnit::all();
		$aid   = isset( $_GET['accommodation_id'] ) ? (int) $_GET['accommodation_id'] : ( $types[0]->ID ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rules = $aid ? Repository::rules( $aid ) : array();
		$week  = array(
			1  => __( 'Sun', 'rentbyhosting' ),
			2  => __( 'Mon', 'rentbyhosting' ),
			4  => __( 'Tue', 'rentbyhosting' ),
			8  => __( 'Wed', 'rentbyhosting' ),
			16 => __( 'Thu', 'rentbyhosting' ),
			32 => __( 'Fri', 'rentbyhosting' ),
			64 => __( 'Sat', 'rentbyhosting' ),
		);
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Dynamic Pricing', 'rentbyhosting' ); ?></h1>
			<div class="rh-rate-modal rh-error-modal" id="rh-pricing-error-modal" <?php echo ( isset( $_GET['rh_error'] ) && 'reserved' === $_GET['rh_error'] ) ? '' : 'hidden'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>>
				<div class="rh-rate-dialog" role="alertdialog" aria-modal="true" aria-labelledby="rh-pricing-error-title">
					<h2 id="rh-pricing-error-title"><?php esc_html_e( 'Cannot add pricing rule', 'rentbyhosting' ); ?></h2>
					<p class="rh-error-text"><?php esc_html_e( 'These dates are already reserved. Rates cannot be changed for reserved dates.', 'rentbyhosting' ); ?></p>
					<div class="rh-rate-actions">
						<button type="button" class="button button-primary rh-error-close"><?php esc_html_e( 'OK', 'rentbyhosting' ); ?></button>
					</div>
				</div>
			</div>
			<form method="get" class="rh-inline">
				<input type="hidden" name="page" value="rentbyhosting-pricing" />
				<label>
					<?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?>
					<select name="accommodation_id" onchange="this.form.submit()">
						<?php foreach ( $types as $type ) : ?>
							<option value="<?php echo (int) $type->ID; ?>" <?php selected( $aid, $type->ID ); ?>><?php echo esc_html( $type->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</form>

			<?php if ( $aid ) : ?>
				<p><?php esc_html_e( 'Base nightly rate:', 'rentbyhosting' ); ?> <strong><?php echo esc_html( Settings::format_money( (float) get_post_meta( $aid, '_rh_base_price', true ) ) ); ?></strong></p>
				<p class="description"><?php esc_html_e( 'Rules override the base rate for matching dates. Higher priority wins. Recurring rules only apply on the selected weekdays inside the date range. Click a start date and an end date on the calendar to fill the rule dates.', 'rentbyhosting' ); ?></p>

				<div id="rh-pricing-calendar" class="rh-calendar rh-pricing-calendar" data-accommodation="<?php echo (int) $aid; ?>"></div>

				<h2><?php esc_html_e( 'Add rule', 'rentbyhosting' ); ?></h2>
				<form method="post" class="rh-form-grid" id="rh-pricing-rule-form">
					<?php wp_nonce_field( 'rh_pricing' ); ?>
					<input type="hidden" name="rh_pricing_action" value="add" />
					<input type="hidden" name="accommodation_id" value="<?php echo (int) $aid; ?>" />
					<p>
						<label><?php esc_html_e( 'Label', 'rentbyhosting' ); ?></label>
						<input name="label" placeholder="<?php esc_attr_e( 'Summer Peak', 'rentbyhosting' ); ?>" required />
					</p>
					<p>
						<label><?php esc_html_e( 'Type', 'rentbyhosting' ); ?></label>
						<select name="rule_type">
							<option value="range"><?php esc_html_e( 'Date range (all days)', 'rentbyhosting' ); ?></option>
							<option value="recurring"><?php esc_html_e( 'Recurring weekdays', 'rentbyhosting' ); ?></option>
						</select>
					</p>
					<p>
						<label><?php esc_html_e( 'Start', 'rentbyhosting' ); ?></label>
						<input type="date" name="start_date" required />
					</p>
					<p>
						<label><?php esc_html_e( 'End', 'rentbyhosting' ); ?></label>
						<input type="date" name="end_date" required />
					</p>
					<p>
						<label><?php esc_html_e( 'Nightly price', 'rentbyhosting' ); ?></label>
						<input type="number" step="0.01" name="price" required />
					</p>
					<p>
						<label>
							<input type="checkbox" name="flat_rate" value="1" />
							<?php esc_html_e( 'Flat Rate', 'rentbyhosting' ); ?>
						</label>
					</p>
					<p class="rh-priority-field">
						<label><?php esc_html_e( 'Priority', 'rentbyhosting' ); ?></label>
						<span class="rh-priority-input">
							<input type="number" name="priority" value="10" />
							<span class="description"><?php esc_html_e( 'A priority of 20, 30, 40, etc. is higher than 10', 'rentbyhosting' ); ?></span>
						</span>
					</p>
					<p class="rh-weekdays">
						<label><?php esc_html_e( 'Days of week', 'rentbyhosting' ); ?></label>
						<?php foreach ( $week as $bit => $label ) : ?>
							<label><input type="checkbox" name="days[]" value="<?php echo (int) $bit; ?>" checked /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</p>
					<?php submit_button( __( 'Add pricing rule', 'rentbyhosting' ) ); ?>
				</form>

				<h2><?php esc_html_e( 'Existing rules', 'rentbyhosting' ); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Label', 'rentbyhosting' ); ?></th>
							<th><?php esc_html_e( 'Dates', 'rentbyhosting' ); ?></th>
							<th><?php esc_html_e( 'Days', 'rentbyhosting' ); ?></th>
							<th><?php esc_html_e( 'Price', 'rentbyhosting' ); ?></th>
							<th><?php esc_html_e( 'Flat Rate', 'rentbyhosting' ); ?></th>
							<th><?php esc_html_e( 'Priority', 'rentbyhosting' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $rules as $rule ) : ?>
							<tr>
								<td><?php echo esc_html( $rule['label'] ); ?></td>
								<td><?php echo esc_html( $rule['start_date'] . ' → ' . $rule['end_date'] ); ?></td>
								<td><?php echo esc_html( self::days_label( (int) $rule['days_of_week'], $week ) ); ?></td>
								<td><?php echo esc_html( Settings::format_money( (float) $rule['price'] ) ); ?></td>
								<td><?php echo ! empty( $rule['flat_rate'] ) ? esc_html__( 'Yes', 'rentbyhosting' ) : esc_html__( 'No', 'rentbyhosting' ); ?></td>
								<td><?php echo (int) $rule['priority']; ?></td>
								<td>
									<form method="post">
										<?php wp_nonce_field( 'rh_pricing' ); ?>
										<input type="hidden" name="rh_pricing_action" value="delete" />
										<input type="hidden" name="accommodation_id" value="<?php echo (int) $aid; ?>" />
										<input type="hidden" name="rule_id" value="<?php echo (int) $rule['id']; ?>" />
										<button class="button-link-delete"><?php esc_html_e( 'Delete', 'rentbyhosting' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Human weekday list.
	 *
	 * @param int   $mask Mask.
	 * @param array $week Labels.
	 * @return string
	 */
	private static function days_label( int $mask, array $week ): string {
		if ( 127 === $mask ) {
			return __( 'Every day', 'rentbyhosting' );
		}
		$out = array();
		foreach ( $week as $bit => $label ) {
			if ( $mask & $bit ) {
				$out[] = $label;
			}
		}
		return implode( ', ', $out );
	}
}
