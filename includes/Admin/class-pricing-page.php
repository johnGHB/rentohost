<?php
/**
 * Date-range and recurring pricing rules.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Pricing\Repository;
use RentByHosting\Settings;

/**
 * Class PricingPage
 */
class PricingPage {

	/**
	 * Create, update, or delete rules.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_pricing_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_pricing' );
		$action  = sanitize_key( wp_unslash( $_POST['rh_pricing_action'] ) );
		$unit_id = (int) ( $_POST['accommodation_id'] ?? 0 );

		if ( 'add' === $action || 'update' === $action ) {
			$rule = self::posted_rule( $unit_id );
			if ( 'update' === $action ) {
				$rule_id  = (int) ( $_POST['rule_id'] ?? 0 );
				$existing = Repository::get_rule( $rule_id );
				if ( ! $existing || (int) $existing['accommodation_id'] !== $unit_id ) {
					self::redirect_unit( $unit_id );
				}
				Repository::update_rule( $rule_id, $rule );
			} else {
				Repository::insert_rule( $rule );
			}
		}

		if ( 'delete' === $action ) {
			Repository::delete_rule( (int) ( $_POST['rule_id'] ?? 0 ) );
		}

		if ( 'delete_all' === $action && $unit_id ) {
			Repository::delete_rules_for( $unit_id );
		}

		if ( 'import' === $action && $unit_id ) {
			self::import_rules( $unit_id, (int) ( $_POST['source_unit_id'] ?? 0 ) );
		}

		self::redirect_unit( $unit_id );
	}

	/**
	 * Render pricing manager.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$types    = CondoUnit::all();
		$aid      = isset( $_GET['accommodation_id'] ) ? (int) $_GET['accommodation_id'] : ( $types[0]->ID ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rules    = $aid ? self::sorted_rules( Repository::rules( $aid ) ) : array();
		$edit_id  = isset( $_GET['edit_rule'] ) ? (int) $_GET['edit_rule'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing  = $edit_id ? Repository::get_rule( $edit_id ) : null;
		if ( $editing && (int) $editing['accommodation_id'] !== $aid ) {
			$editing = null;
		}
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
			<div class="rh-pricing-toolbar">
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
					<button type="button" class="button" id="rh-import-prices"><?php esc_html_e( 'Import Prices', 'rentbyhosting' ); ?></button>
					<form method="post" id="rh-delete-all-rules">
						<?php wp_nonce_field( 'rh_pricing' ); ?>
						<input type="hidden" name="rh_pricing_action" value="delete_all" />
						<input type="hidden" name="accommodation_id" value="<?php echo (int) $aid; ?>" />
						<button type="submit" class="button"><?php esc_html_e( 'Delete All Rules', 'rentbyhosting' ); ?></button>
					</form>
				<?php endif; ?>
			</div>

			<?php if ( $aid ) : ?>
				<div class="rh-rate-modal" id="rh-import-prices-modal" hidden>
					<div class="rh-rate-dialog" role="dialog" aria-modal="true" aria-labelledby="rh-import-prices-title">
						<h2 id="rh-import-prices-title"><?php esc_html_e( 'Import Prices', 'rentbyhosting' ); ?></h2>
						<p><?php esc_html_e( 'Select a condo unit to copy all of its price rules onto the current unit.', 'rentbyhosting' ); ?></p>
						<form method="post">
							<?php wp_nonce_field( 'rh_pricing' ); ?>
							<input type="hidden" name="rh_pricing_action" value="import" />
							<input type="hidden" name="accommodation_id" value="<?php echo (int) $aid; ?>" />
							<label>
								<?php esc_html_e( 'Copy from', 'rentbyhosting' ); ?>
								<select name="source_unit_id" required>
									<option value=""><?php esc_html_e( 'Select a condo unit', 'rentbyhosting' ); ?></option>
									<?php foreach ( $types as $type ) : ?>
										<?php if ( (int) $type->ID === $aid ) : ?>
											<?php continue; ?>
										<?php endif; ?>
										<option value="<?php echo (int) $type->ID; ?>"><?php echo esc_html( $type->post_title ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<div class="rh-rate-actions">
								<button type="button" class="button" id="rh-import-prices-cancel"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></button>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Import Prices', 'rentbyhosting' ); ?></button>
							</div>
						</form>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $aid ) : ?>
				<p><?php esc_html_e( 'Base nightly rate:', 'rentbyhosting' ); ?> <strong><?php echo esc_html( Settings::format_money( (float) get_post_meta( $aid, '_rh_base_price', true ) ) ); ?></strong></p>
				<p class="description"><?php esc_html_e( 'Rules override the base rate for matching dates. Higher priority wins. Recurring rules only apply on the selected weekdays inside the date range. Click a start date and an end date on the calendar to fill the rule dates.', 'rentbyhosting' ); ?></p>

				<div id="rh-pricing-calendar" class="rh-calendar rh-pricing-calendar" data-accommodation="<?php echo (int) $aid; ?>"></div>

				<h2><?php echo $editing ? esc_html__( 'Edit rule', 'rentbyhosting' ) : esc_html__( 'Add rule', 'rentbyhosting' ); ?></h2>
				<form method="post" class="rh-form-grid rh-pricing-form" id="rh-pricing-rule-form">
					<?php wp_nonce_field( 'rh_pricing' ); ?>
					<input type="hidden" name="rh_pricing_action" value="<?php echo $editing ? 'update' : 'add'; ?>" />
					<input type="hidden" name="accommodation_id" value="<?php echo (int) $aid; ?>" />
					<?php if ( $editing ) : ?>
						<input type="hidden" name="rule_id" value="<?php echo (int) $editing['id']; ?>" />
					<?php endif; ?>
					<div class="rh-pricing-row rh-pricing-row-label">
						<p>
							<label><?php esc_html_e( 'Label', 'rentbyhosting' ); ?></label>
							<input name="label" placeholder="<?php esc_attr_e( 'Summer Peak', 'rentbyhosting' ); ?>" value="<?php echo esc_attr( (string) ( $editing['label'] ?? '' ) ); ?>" required />
						</p>
						<p>
							<label><?php esc_html_e( 'Type', 'rentbyhosting' ); ?></label>
							<select name="rule_type">
								<option value="range" <?php selected( (string) ( $editing['rule_type'] ?? 'range' ), 'range' ); ?>><?php esc_html_e( 'Date range (all days)', 'rentbyhosting' ); ?></option>
								<option value="recurring" <?php selected( (string) ( $editing['rule_type'] ?? '' ), 'recurring' ); ?>><?php esc_html_e( 'Recurring weekdays', 'rentbyhosting' ); ?></option>
							</select>
						</p>
					</div>
					<div class="rh-pricing-row rh-pricing-row-dates">
						<p>
							<label><?php esc_html_e( 'Start', 'rentbyhosting' ); ?></label>
							<input type="date" name="start_date" value="<?php echo esc_attr( (string) ( $editing['start_date'] ?? '' ) ); ?>" required />
						</p>
						<p>
							<label><?php esc_html_e( 'End', 'rentbyhosting' ); ?></label>
							<input type="date" name="end_date" value="<?php echo esc_attr( (string) ( $editing['end_date'] ?? '' ) ); ?>" required />
						</p>
						<p class="rh-repeat-yearly-field">
							<label class="rh-repeat-yearly">
								<input type="checkbox" name="repeat_yearly" value="1" <?php checked( $editing ? ! empty( $editing['repeat_yearly'] ) : true ); ?> />
								<?php esc_html_e( 'Recurs every year', 'rentbyhosting' ); ?>
							</label>
						</p>
					</div>
					<div class="rh-pricing-row rh-pricing-row-price">
						<p class="rh-price-field">
							<label><?php esc_html_e( 'Nightly price', 'rentbyhosting' ); ?></label>
							<input type="number" min="0" step="1" class="rh-rate-input" name="price" value="<?php echo esc_attr( isset( $editing['price'] ) ? (string) (int) round( max( 0, (float) $editing['price'] ) ) : '' ); ?>" required />
						</p>
						<p class="rh-flat-rate-field">
							<span class="rh-flat-rate-row">
								<label>
									<input type="checkbox" name="flat_rate" value="1" <?php checked( ! empty( $editing['flat_rate'] ) ); ?> />
									<?php esc_html_e( 'Flat Rate', 'rentbyhosting' ); ?>
								</label>
								<span class="description rh-flat-rate-help"><?php esc_html_e( 'A flat rate adds no taxes or fees to the stay subtotal, except Stripe, PayPal, and Venmo transaction fees.', 'rentbyhosting' ); ?></span>
							</span>
						</p>
					</div>
					<p class="rh-priority-field">
						<label><?php esc_html_e( 'Priority', 'rentbyhosting' ); ?></label>
						<span class="rh-priority-input">
							<input type="number" min="0" max="100" step="10" name="priority" value="<?php echo esc_attr( (string) Repository::sanitize_priority( $editing['priority'] ?? 10 ) ); ?>" />
							<span class="description"><?php esc_html_e( 'Priority goes from 0 to 100 in steps of 10. A priority of 20, 30, 40, etc. is higher than 10.', 'rentbyhosting' ); ?></span>
						</span>
					</p>
					<p class="rh-weekdays">
						<label><?php esc_html_e( 'Days of week', 'rentbyhosting' ); ?></label>
						<?php
						$is_range = ! $editing || 'recurring' !== (string) ( $editing['rule_type'] ?? 'range' );
						$day_mask = $is_range ? 127 : (int) ( $editing['days_of_week'] ?? 127 );
						foreach ( $week as $bit => $label ) :
							?>
							<label><input type="checkbox" name="days[]" value="<?php echo (int) $bit; ?>" <?php checked( (bool) ( $day_mask & $bit ) ); ?> <?php disabled( $is_range ); ?> /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</p>
					<p class="rh-form-actions">
						<button type="submit" class="button button-primary"><?php echo $editing ? esc_html__( 'Save pricing rule', 'rentbyhosting' ) : esc_html__( 'Add pricing rule', 'rentbyhosting' ); ?></button>
						<?php if ( $editing ) : ?>
							<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-pricing&accommodation_id=' . $aid ) ); ?>"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></a>
						<?php endif; ?>
					</p>
				</form>

				<h2><?php esc_html_e( 'Existing rules', 'rentbyhosting' ); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Label', 'rentbyhosting' ); ?></th>
							<th><?php esc_html_e( 'Dates', 'rentbyhosting' ); ?></th>
							<th><?php esc_html_e( 'Every year', 'rentbyhosting' ); ?></th>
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
								<td><?php echo ! empty( $rule['repeat_yearly'] ) ? esc_html__( 'Yes', 'rentbyhosting' ) : esc_html__( 'No', 'rentbyhosting' ); ?></td>
								<td><?php echo esc_html( self::days_label( (int) $rule['days_of_week'], $week ) ); ?></td>
								<td><?php echo esc_html( Settings::format_money( (float) $rule['price'] ) ); ?></td>
								<td><?php echo ! empty( $rule['flat_rate'] ) ? esc_html__( 'Yes', 'rentbyhosting' ) : esc_html__( 'No', 'rentbyhosting' ); ?></td>
								<td><?php echo (int) $rule['priority']; ?></td>
								<td class="rh-rule-actions">
									<a
										class="button rh-pricing-edit"
										href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-pricing&accommodation_id=' . $aid . '&edit_rule=' . (int) $rule['id'] ) ); ?>"
									><?php esc_html_e( 'Edit', 'rentbyhosting' ); ?></a>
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
	 * Rule fields from the pricing form.
	 *
	 * @param int $unit_id Condo unit ID.
	 * @return array
	 */
	private static function posted_rule( int $unit_id ): array {
		$days      = 0;
		$rule_type = sanitize_key( wp_unslash( $_POST['rule_type'] ?? 'range' ) );
		$selected  = isset( $_POST['days'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['days'] ) ) : array();
		foreach ( $selected as $bit ) {
			$days |= $bit;
		}
		if ( 'range' === $rule_type || 0 === $days ) {
			$days = 127;
		}
		return array(
			'accommodation_id' => $unit_id,
			'rule_type'        => $rule_type,
			'label'            => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
			'start_date'       => sanitize_text_field( wp_unslash( $_POST['start_date'] ?? '' ) ),
			'end_date'         => sanitize_text_field( wp_unslash( $_POST['end_date'] ?? '' ) ),
			'days_of_week'     => $days,
			'price'            => max( 0, (float) round( (float) ( $_POST['price'] ?? 0 ), 0 ) ),
			'flat_rate'        => empty( $_POST['flat_rate'] ) ? 0 : 1,
			'repeat_yearly'    => empty( $_POST['repeat_yearly'] ) ? 0 : 1,
			'priority'         => Repository::sanitize_priority( $_POST['priority'] ?? 10 ),
		);
	}

	/**
	 * Copy every price rule from one condo unit onto another.
	 *
	 * @param int $unit_id        Destination unit.
	 * @param int $source_unit_id Source unit.
	 */
	private static function import_rules( int $unit_id, int $source_unit_id ): void {
		if ( ! $source_unit_id || $source_unit_id === $unit_id ) {
			return;
		}
		$source = get_post( $source_unit_id );
		if ( ! $source || CondoUnit::SLUG !== $source->post_type ) {
			return;
		}

		foreach ( Repository::rules( $source_unit_id ) as $rule ) {
			Repository::insert_rule(
				array(
					'accommodation_id' => $unit_id,
					'rule_type'        => (string) ( $rule['rule_type'] ?? 'range' ),
					'label'            => (string) ( $rule['label'] ?? '' ),
					'start_date'       => (string) ( $rule['start_date'] ?? '' ),
					'end_date'         => (string) ( $rule['end_date'] ?? '' ),
					'days_of_week'     => (int) ( $rule['days_of_week'] ?? 127 ),
					'price'            => (float) ( $rule['price'] ?? 0 ),
					'flat_rate'        => empty( $rule['flat_rate'] ) ? 0 : 1,
					'repeat_yearly'    => empty( $rule['repeat_yearly'] ) ? 0 : 1,
					'priority'         => (int) ( $rule['priority'] ?? 10 ),
				)
			);
		}
	}

	/**
	 * Return to the pricing screen for a condo unit.
	 *
	 * @param int $unit_id Unit ID.
	 */
	private static function redirect_unit( int $unit_id ): void {
		wp_safe_redirect( admin_url( 'admin.php?page=rentbyhosting-pricing&accommodation_id=' . $unit_id ) );
		exit;
	}

	/**
	 * Sort price rules by label, then by priority.
	 *
	 * @param array<int, array<string, mixed>> $rules Pricing rules.
	 * @return array<int, array<string, mixed>>
	 */
	private static function sorted_rules( array $rules ): array {
		usort(
			$rules,
			static function ( array $left, array $right ): int {
				$label = strnatcasecmp( (string) ( $left['label'] ?? '' ), (string) ( $right['label'] ?? '' ) );
				if ( 0 !== $label ) {
					return $label;
				}
				$priority = (int) ( $left['priority'] ?? 0 ) <=> (int) ( $right['priority'] ?? 0 );
				if ( 0 !== $priority ) {
					return $priority;
				}
				return (int) ( $left['id'] ?? 0 ) <=> (int) ( $right['id'] ?? 0 );
			}
		);
		return $rules;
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
