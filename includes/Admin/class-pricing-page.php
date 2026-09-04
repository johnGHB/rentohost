<?php
/**
 * Date-range and recurring pricing rules.
 *
 * @package RentoHost
 */

namespace RentoHost\Admin;

defined( 'ABSPATH' ) || exit;

use RentoHost\PostTypes\AccommodationType;
use RentoHost\Pricing\Repository;
use RentoHost\Settings;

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
			Repository::insert_rule(
				array(
					'accommodation_id' => (int) ( $_POST['accommodation_id'] ?? 0 ),
					'rule_type'        => sanitize_key( wp_unslash( $_POST['rule_type'] ?? 'range' ) ),
					'label'            => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
					'start_date'       => sanitize_text_field( wp_unslash( $_POST['start_date'] ?? '' ) ),
					'end_date'         => sanitize_text_field( wp_unslash( $_POST['end_date'] ?? '' ) ),
					'days_of_week'     => $days,
					'price'            => (float) ( $_POST['price'] ?? 0 ),
					'priority'         => (int) ( $_POST['priority'] ?? 10 ),
				)
			);
		}

		if ( 'delete' === $action ) {
			Repository::delete_rule( (int) ( $_POST['rule_id'] ?? 0 ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=rentohost-pricing&accommodation_id=' . (int) ( $_POST['accommodation_id'] ?? 0 ) ) );
		exit;
	}

	/**
	 * Render pricing manager.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$types = get_posts(
			array(
				'post_type'      => AccommodationType::SLUG,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
			)
		);
		$aid   = isset( $_GET['accommodation_id'] ) ? (int) $_GET['accommodation_id'] : ( $types[0]->ID ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rules = $aid ? Repository::rules( $aid ) : array();
		$week  = array(
			1  => __( 'Sun', 'rentohost' ),
			2  => __( 'Mon', 'rentohost' ),
			4  => __( 'Tue', 'rentohost' ),
			8  => __( 'Wed', 'rentohost' ),
			16 => __( 'Thu', 'rentohost' ),
			32 => __( 'Fri', 'rentohost' ),
			64 => __( 'Sat', 'rentohost' ),
		);
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Dynamic Pricing', 'rentohost' ); ?></h1>
			<form method="get" class="rh-inline">
				<input type="hidden" name="page" value="rentohost-pricing" />
				<label>
					<?php esc_html_e( 'Accommodation type', 'rentohost' ); ?>
					<select name="accommodation_id" onchange="this.form.submit()">
						<?php foreach ( $types as $type ) : ?>
							<option value="<?php echo (int) $type->ID; ?>" <?php selected( $aid, $type->ID ); ?>><?php echo esc_html( $type->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</form>

			<?php if ( $aid ) : ?>
				<p><?php esc_html_e( 'Base nightly rate:', 'rentohost' ); ?> <strong><?php echo esc_html( Settings::format_money( (float) get_post_meta( $aid, '_rh_base_price', true ) ) ); ?></strong></p>
				<p class="description"><?php esc_html_e( 'Rules override the base rate for matching dates. Higher priority wins. Recurring rules only apply on the selected weekdays inside the date range.', 'rentohost' ); ?></p>

				<div id="rh-pricing-calendar" class="rh-calendar" data-accommodation="<?php echo (int) $aid; ?>"></div>

				<h2><?php esc_html_e( 'Add rule', 'rentohost' ); ?></h2>
				<form method="post" class="rh-form-grid">
					<?php wp_nonce_field( 'rh_pricing' ); ?>
					<input type="hidden" name="rh_pricing_action" value="add" />
					<input type="hidden" name="accommodation_id" value="<?php echo (int) $aid; ?>" />
					<p>
						<label><?php esc_html_e( 'Label', 'rentohost' ); ?></label>
						<input name="label" placeholder="<?php esc_attr_e( 'Summer Peak', 'rentohost' ); ?>" required />
					</p>
					<p>
						<label><?php esc_html_e( 'Type', 'rentohost' ); ?></label>
						<select name="rule_type">
							<option value="range"><?php esc_html_e( 'Date range (all days)', 'rentohost' ); ?></option>
							<option value="recurring"><?php esc_html_e( 'Recurring weekdays', 'rentohost' ); ?></option>
						</select>
					</p>
					<p>
						<label><?php esc_html_e( 'Start', 'rentohost' ); ?></label>
						<input type="date" name="start_date" required />
					</p>
					<p>
						<label><?php esc_html_e( 'End', 'rentohost' ); ?></label>
						<input type="date" name="end_date" required />
					</p>
					<p>
						<label><?php esc_html_e( 'Nightly price', 'rentohost' ); ?></label>
						<input type="number" step="0.01" name="price" required />
					</p>
					<p>
						<label><?php esc_html_e( 'Priority', 'rentohost' ); ?></label>
						<input type="number" name="priority" value="10" />
					</p>
					<p class="rh-weekdays">
						<label><?php esc_html_e( 'Days of week', 'rentohost' ); ?></label>
						<?php foreach ( $week as $bit => $label ) : ?>
							<label><input type="checkbox" name="days[]" value="<?php echo (int) $bit; ?>" checked /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</p>
					<?php submit_button( __( 'Add pricing rule', 'rentohost' ) ); ?>
				</form>

				<h2><?php esc_html_e( 'Existing rules', 'rentohost' ); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Label', 'rentohost' ); ?></th>
							<th><?php esc_html_e( 'Dates', 'rentohost' ); ?></th>
							<th><?php esc_html_e( 'Days', 'rentohost' ); ?></th>
							<th><?php esc_html_e( 'Price', 'rentohost' ); ?></th>
							<th><?php esc_html_e( 'Priority', 'rentohost' ); ?></th>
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
								<td><?php echo (int) $rule['priority']; ?></td>
								<td>
									<form method="post">
										<?php wp_nonce_field( 'rh_pricing' ); ?>
										<input type="hidden" name="rh_pricing_action" value="delete" />
										<input type="hidden" name="accommodation_id" value="<?php echo (int) $aid; ?>" />
										<input type="hidden" name="rule_id" value="<?php echo (int) $rule['id']; ?>" />
										<button class="button-link-delete"><?php esc_html_e( 'Delete', 'rentohost' ); ?></button>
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
			return __( 'Every day', 'rentohost' );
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
