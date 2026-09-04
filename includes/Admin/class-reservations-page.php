<?php
/**
 * Reservations admin list and detail.
 *
 * @package RentoHost
 */

namespace RentoHost\Admin;

defined( 'ABSPATH' ) || exit;

use RentoHost\Booking\Engine;
use RentoHost\Booking\Store;
use RentoHost\Settings;

/**
 * Class ReservationsPage
 */
class ReservationsPage {

	/**
	 * Handle status actions.
	 */
	public static function handle(): void {
		if ( empty( $_GET['page'] ) || 'rentohost-reservations' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( empty( $_GET['rh_action'] ) || empty( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		check_admin_referer( 'rh_reservation_action' );
		$id     = (int) $_GET['id'];
		$action = sanitize_key( wp_unslash( $_GET['rh_action'] ) );
		if ( 'confirm' === $action ) {
			Engine::confirm( $id, 'manual', 'admin' );
		}
		if ( 'cancel' === $action ) {
			Engine::cancel( $id, 'admin' );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=rentohost-reservations&id=' . $id ) );
		exit;
	}

	/**
	 * Render list or detail.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $id ) {
			self::detail( $id );
			return;
		}
		$page   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = sanitize_key( wp_unslash( $_GET['status'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$data   = Store::query(
			array(
				'page'     => $page,
				'per_page' => 20,
				'status'   => $status,
				'search'   => $search,
			)
		);
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Reservations', 'rentohost' ); ?></h1>
			<form method="get">
				<input type="hidden" name="page" value="rentohost-reservations" />
				<select name="status">
					<option value=""><?php esc_html_e( 'All statuses', 'rentohost' ); ?></option>
					<?php foreach ( array( 'pending', 'confirmed', 'cancelled', 'expired' ) as $st ) : ?>
						<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $status, $st ); ?>><?php echo esc_html( ucfirst( $st ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Code, guest, email', 'rentohost' ); ?>" />
				<?php submit_button( __( 'Filter', 'rentohost' ), 'secondary', '', false ); ?>
			</form>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Code', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Guest', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Accommodation', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Dates', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Status', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Total', 'rentohost' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $data['items'] ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No reservations found.', 'rentohost' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $data['items'] as $row ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=rentohost-reservations&id=' . (int) $row['id'] ) ); ?>"><?php echo esc_html( $row['code'] ); ?></a></td>
							<td><?php echo esc_html( $row['guest_name'] ); ?><br /><span class="description"><?php echo esc_html( $row['guest_email'] ); ?></span></td>
							<td><?php echo esc_html( $row['accommodation_title'] ); ?><br /><span class="description"><?php echo esc_html( $row['unit_title'] ); ?></span></td>
							<td><?php echo esc_html( $row['check_in'] . ' → ' . $row['check_out'] ); ?></td>
							<td><?php echo esc_html( $row['status'] ); ?></td>
							<td><?php echo esc_html( Settings::format_money( (float) $row['grand_total'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Single reservation.
	 *
	 * @param int $id ID.
	 */
	private static function detail( int $id ): void {
		$row = Store::get( $id );
		if ( ! $row ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Reservation not found.', 'rentohost' ) . '</p></div>';
			return;
		}
		$confirm = wp_nonce_url( admin_url( 'admin.php?page=rentohost-reservations&id=' . $id . '&rh_action=confirm' ), 'rh_reservation_action' );
		$cancel  = wp_nonce_url( admin_url( 'admin.php?page=rentohost-reservations&id=' . $id . '&rh_action=cancel' ), 'rh_reservation_action' );
		?>
		<div class="wrap rh-admin">
			<h1><?php echo esc_html( $row['code'] ); ?></h1>
			<p>
				<a href="<?php echo esc_url( $confirm ); ?>" class="button button-primary"><?php esc_html_e( 'Mark confirmed', 'rentohost' ); ?></a>
				<a href="<?php echo esc_url( $cancel ); ?>" class="button"><?php esc_html_e( 'Cancel reservation', 'rentohost' ); ?></a>
			</p>
			<table class="form-table">
				<tr><th><?php esc_html_e( 'Status', 'rentohost' ); ?></th><td><?php echo esc_html( $row['status'] ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Guest', 'rentohost' ); ?></th><td><?php echo esc_html( $row['guest_name'] . ' · ' . $row['guest_email'] . ' · ' . $row['guest_phone'] ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Stay', 'rentohost' ); ?></th><td><?php echo esc_html( $row['check_in'] . ' → ' . $row['check_out'] . ' (' . $row['nights'] . ' nights)' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Occupancy', 'rentohost' ); ?></th><td><?php echo esc_html( $row['adults'] . ' adults / ' . $row['children'] . ' children' ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Room', 'rentohost' ); ?></th><td><?php echo esc_html( $row['accommodation_title'] . ' / ' . $row['unit_title'] ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Notes', 'rentohost' ); ?></th><td><?php echo nl2br( esc_html( (string) $row['guest_notes'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Subtotal', 'rentohost' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['subtotal'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Fees', 'rentohost' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['fees_total'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Tax', 'rentohost' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['tax_total'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Grand total', 'rentohost' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['grand_total'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Collected / due', 'rentohost' ); ?></th><td><?php echo esc_html( Settings::format_money( (float) $row['amount_paid'] ) . ' / ' . Settings::format_money( (float) $row['amount_due'] ) ); ?></td></tr>
				<tr><th><?php esc_html_e( 'Gateway', 'rentohost' ); ?></th><td><?php echo esc_html( $row['gateway'] . ' ' . $row['gateway_ref'] ); ?></td></tr>
			</table>
		</div>
		<?php
	}
}
