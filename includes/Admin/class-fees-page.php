<?php
/**
 * Mandatory fees and optional add-ons.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Pricing\Repository;
use RentByHosting\Settings;

/**
 * Class FeesPage
 */
class FeesPage {

	/**
	 * CRUD handler.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_fee_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_fees' );
		$action      = sanitize_key( wp_unslash( $_POST['rh_fee_action'] ) );
		$calculation = sanitize_key( wp_unslash( $_POST['calculation'] ?? 'fixed' ) );
		if ( ! in_array( $calculation, array( 'fixed', 'per_night', 'per_person', 'per_night_person', 'percent_per_stay' ), true ) ) {
			$calculation = 'fixed';
		}
		$amount = (float) ( $_POST['amount'] ?? 0 );
		if ( 'percent_per_stay' === $calculation ) {
			$amount = max( 0, min( 100, $amount ) );
		}
		$data = array(
			'accommodation_id' => (int) ( $_POST['accommodation_id'] ?? 0 ),
			'name'             => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'description'      => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
			'amount'           => $amount,
			'calculation'      => $calculation,
			'required'         => empty( $_POST['required'] ) ? 0 : 1,
			'active'           => empty( $_POST['active'] ) ? 0 : 1,
		);

		if ( 'add' === $action ) {
			Repository::insert_fee( $data );
		}
		if ( 'update' === $action ) {
			$fee_id   = (int) ( $_POST['fee_id'] ?? 0 );
			$existing = Repository::get_fee( $fee_id );
			if ( $existing ) {
				Repository::update_fee( $fee_id, $data );
			}
		}
		if ( 'delete' === $action ) {
			Repository::delete_fee( (int) ( $_POST['fee_id'] ?? 0 ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=rentbyhosting-fees' ) );
		exit;
	}

	/**
	 * Render fees table.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$fees     = Repository::all_fees();
		$types    = CondoUnit::all();
		$edit_id  = isset( $_GET['edit_fee'] ) ? (int) $_GET['edit_fee'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing  = $edit_id ? Repository::get_fee( $edit_id ) : null;
		$calc     = (string) ( $editing['calculation'] ?? 'fixed' );
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Fees & Add-ons', 'rentbyhosting' ); ?></h1>
			<p><?php esc_html_e( 'Mandatory fees are always applied. Optional add-ons are offered at checkout.', 'rentbyhosting' ); ?></p>

			<h2><?php echo $editing ? esc_html__( 'Edit fee', 'rentbyhosting' ) : esc_html__( 'Add Fee', 'rentbyhosting' ); ?></h2>
			<form method="post" class="rh-form-grid rh-fee-form" id="rh-fee-form">
				<?php wp_nonce_field( 'rh_fees' ); ?>
				<input type="hidden" name="rh_fee_action" value="<?php echo $editing ? 'update' : 'add'; ?>" />
				<input type="hidden" name="active" value="<?php echo $editing ? (int) $editing['active'] : 1; ?>" />
				<?php if ( $editing ) : ?>
					<input type="hidden" name="fee_id" value="<?php echo (int) $editing['id']; ?>" />
				<?php endif; ?>
				<p>
					<label><?php esc_html_e( 'Name', 'rentbyhosting' ); ?></label>
					<input name="name" required placeholder="<?php esc_attr_e( 'Cleaning fee', 'rentbyhosting' ); ?>" value="<?php echo esc_attr( (string) ( $editing['name'] ?? '' ) ); ?>" />
				</p>
				<p>
					<label><?php esc_html_e( 'Applies to', 'rentbyhosting' ); ?></label>
					<select name="accommodation_id">
						<option value="0" <?php selected( (int) ( $editing['accommodation_id'] ?? 0 ), 0 ); ?>><?php esc_html_e( 'All condo units', 'rentbyhosting' ); ?></option>
						<?php foreach ( $types as $type ) : ?>
							<option value="<?php echo (int) $type->ID; ?>" <?php selected( (int) ( $editing['accommodation_id'] ?? 0 ), (int) $type->ID ); ?>><?php echo esc_html( $type->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label><?php esc_html_e( 'Amount', 'rentbyhosting' ); ?></label>
					<input type="number" step="1" min="0" name="amount" required value="<?php echo esc_attr( isset( $editing['amount'] ) ? (string) $editing['amount'] : '' ); ?>" />
				</p>
				<p>
					<label><?php esc_html_e( 'Calculation', 'rentbyhosting' ); ?></label>
					<select name="calculation">
						<option value="fixed" <?php selected( $calc, 'fixed' ); ?>><?php esc_html_e( 'Fixed per stay', 'rentbyhosting' ); ?></option>
						<option value="per_night" <?php selected( $calc, 'per_night' ); ?>><?php esc_html_e( 'Per night', 'rentbyhosting' ); ?></option>
						<option value="per_person" <?php selected( $calc, 'per_person' ); ?>><?php esc_html_e( 'Per person', 'rentbyhosting' ); ?></option>
						<option value="per_night_person" <?php selected( $calc, 'per_night_person' ); ?>><?php esc_html_e( 'Per person / night', 'rentbyhosting' ); ?></option>
						<option value="percent_per_stay" <?php selected( $calc, 'percent_per_stay' ); ?>><?php esc_html_e( 'Percent per stay', 'rentbyhosting' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Percent per stay charges this amount as a percent of the nightly rate subtotal.', 'rentbyhosting' ); ?></p>
				</p>
				<p class="rh-fee-required">
					<label><input type="checkbox" name="required" value="1" <?php checked( ! empty( $editing['required'] ) ); ?> /> <?php esc_html_e( 'Mandatory', 'rentbyhosting' ); ?></label>
				</p>
				<p>
					<label><?php esc_html_e( 'Description', 'rentbyhosting' ); ?></label>
					<input name="description" value="<?php echo esc_attr( (string) ( $editing['description'] ?? '' ) ); ?>" />
				</p>
				<p class="rh-form-actions">
					<?php submit_button( $editing ? __( 'Save fee', 'rentbyhosting' ) : __( 'Add Fee', 'rentbyhosting' ), 'primary', 'submit', false ); ?>
					<?php if ( $editing ) : ?>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-fees' ) ); ?>"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></a>
					<?php endif; ?>
				</p>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Name', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Scope', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Amount', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Mode', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Type', 'rentbyhosting' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $fees as $fee ) : ?>
						<tr>
							<td><?php echo esc_html( $fee['name'] ); ?></td>
							<td><?php echo (int) $fee['accommodation_id'] ? esc_html( get_the_title( (int) $fee['accommodation_id'] ) ) : esc_html__( 'All units', 'rentbyhosting' ); ?></td>
							<td><?php echo esc_html( self::amount_label( $fee ) ); ?></td>
							<td><?php echo esc_html( self::calculation_label( (string) $fee['calculation'] ) ); ?></td>
							<td><?php echo ! empty( $fee['required'] ) ? esc_html__( 'Mandatory', 'rentbyhosting' ) : esc_html__( 'Optional add-on', 'rentbyhosting' ); ?></td>
							<td class="rh-rule-actions">
								<a
									class="button rh-fees-edit"
									href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-fees&edit_fee=' . (int) $fee['id'] ) ); ?>"
								><?php esc_html_e( 'Edit', 'rentbyhosting' ); ?></a>
								<form method="post">
									<?php wp_nonce_field( 'rh_fees' ); ?>
									<input type="hidden" name="rh_fee_action" value="delete" />
									<input type="hidden" name="fee_id" value="<?php echo (int) $fee['id']; ?>" />
									<button class="button-link-delete"><?php esc_html_e( 'Delete', 'rentbyhosting' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Readable calculation label.
	 *
	 * @param string $calculation Stored calculation key.
	 */
	private static function calculation_label( string $calculation ): string {
		$labels = array(
			'fixed'            => __( 'Fixed per stay', 'rentbyhosting' ),
			'per_night'        => __( 'Per night', 'rentbyhosting' ),
			'per_person'       => __( 'Per person', 'rentbyhosting' ),
			'per_night_person' => __( 'Per person / night', 'rentbyhosting' ),
			'percent_per_stay' => __( 'Percent per stay', 'rentbyhosting' ),
		);
		return $labels[ $calculation ] ?? $calculation;
	}

	/**
	 * Amount shown in the fees table.
	 *
	 * @param array<string, mixed> $fee Fee row.
	 */
	private static function amount_label( array $fee ): string {
		$amount = (float) ( $fee['amount'] ?? 0 );
		if ( 'percent_per_stay' === (string) ( $fee['calculation'] ?? '' ) ) {
			return rtrim( rtrim( number_format( $amount, 2, '.', '' ), '0' ), '.' ) . '%';
		}
		return Settings::format_money( $amount );
	}
}
