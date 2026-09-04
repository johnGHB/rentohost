<?php
/**
 * Mandatory fees and optional add-ons.
 *
 * @package RentoHost
 */

namespace RentoHost\Admin;

defined( 'ABSPATH' ) || exit;

use RentoHost\PostTypes\AccommodationType;
use RentoHost\Pricing\Repository;
use RentoHost\Settings;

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
		$action = sanitize_key( wp_unslash( $_POST['rh_fee_action'] ) );
		$data   = array(
			'accommodation_id' => (int) ( $_POST['accommodation_id'] ?? 0 ),
			'name'             => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'description'      => sanitize_textarea_field( wp_unslash( $_POST['description'] ?? '' ) ),
			'amount'           => (float) ( $_POST['amount'] ?? 0 ),
			'calculation'      => sanitize_key( wp_unslash( $_POST['calculation'] ?? 'fixed' ) ),
			'required'         => empty( $_POST['required'] ) ? 0 : 1,
			'active'           => empty( $_POST['active'] ) ? 0 : 1,
		);

		if ( 'add' === $action ) {
			Repository::insert_fee( $data );
		}
		if ( 'update' === $action ) {
			Repository::update_fee( (int) ( $_POST['fee_id'] ?? 0 ), $data );
		}
		if ( 'delete' === $action ) {
			Repository::delete_fee( (int) ( $_POST['fee_id'] ?? 0 ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=rentohost-fees' ) );
		exit;
	}

	/**
	 * Render fees table.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$fees  = Repository::all_fees();
		$types = get_posts(
			array(
				'post_type'      => AccommodationType::SLUG,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
			)
		);
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Fees & Add-ons', 'rentohost' ); ?></h1>
			<p><?php esc_html_e( 'Mandatory fees are always applied. Optional add-ons are offered at checkout.', 'rentohost' ); ?></p>

			<h2><?php esc_html_e( 'Add fee', 'rentohost' ); ?></h2>
			<form method="post" class="rh-form-grid">
				<?php wp_nonce_field( 'rh_fees' ); ?>
				<input type="hidden" name="rh_fee_action" value="add" />
				<input type="hidden" name="active" value="1" />
				<p>
					<label><?php esc_html_e( 'Name', 'rentohost' ); ?></label>
					<input name="name" required placeholder="<?php esc_attr_e( 'Cleaning fee', 'rentohost' ); ?>" />
				</p>
				<p>
					<label><?php esc_html_e( 'Applies to', 'rentohost' ); ?></label>
					<select name="accommodation_id">
						<option value="0"><?php esc_html_e( 'All accommodation types', 'rentohost' ); ?></option>
						<?php foreach ( $types as $type ) : ?>
							<option value="<?php echo (int) $type->ID; ?>"><?php echo esc_html( $type->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label><?php esc_html_e( 'Amount', 'rentohost' ); ?></label>
					<input type="number" step="0.01" name="amount" required />
				</p>
				<p>
					<label><?php esc_html_e( 'Calculation', 'rentohost' ); ?></label>
					<select name="calculation">
						<option value="fixed"><?php esc_html_e( 'Fixed per stay', 'rentohost' ); ?></option>
						<option value="per_night"><?php esc_html_e( 'Per night', 'rentohost' ); ?></option>
						<option value="per_person"><?php esc_html_e( 'Per person', 'rentohost' ); ?></option>
						<option value="per_night_person"><?php esc_html_e( 'Per person / night', 'rentohost' ); ?></option>
					</select>
				</p>
				<p>
					<label><input type="checkbox" name="required" value="1" /> <?php esc_html_e( 'Mandatory', 'rentohost' ); ?></label>
				</p>
				<p>
					<label><?php esc_html_e( 'Description', 'rentohost' ); ?></label>
					<input name="description" />
				</p>
				<?php submit_button( __( 'Add fee', 'rentohost' ) ); ?>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Name', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Scope', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Amount', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Mode', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Type', 'rentohost' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $fees as $fee ) : ?>
						<tr>
							<td><?php echo esc_html( $fee['name'] ); ?></td>
							<td><?php echo (int) $fee['accommodation_id'] ? esc_html( get_the_title( (int) $fee['accommodation_id'] ) ) : esc_html__( 'All types', 'rentohost' ); ?></td>
							<td><?php echo esc_html( Settings::format_money( (float) $fee['amount'] ) ); ?></td>
							<td><?php echo esc_html( $fee['calculation'] ); ?></td>
							<td><?php echo ! empty( $fee['required'] ) ? esc_html__( 'Mandatory', 'rentohost' ) : esc_html__( 'Optional add-on', 'rentohost' ); ?></td>
							<td>
								<form method="post">
									<?php wp_nonce_field( 'rh_fees' ); ?>
									<input type="hidden" name="rh_fee_action" value="delete" />
									<input type="hidden" name="fee_id" value="<?php echo (int) $fee['id']; ?>" />
									<button class="button-link-delete"><?php esc_html_e( 'Delete', 'rentohost' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
