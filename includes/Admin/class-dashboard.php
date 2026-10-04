<?php
/**
 * Admin dashboard.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Booking\Store;
use RentByHosting\PostTypes\CondoUnit;

/**
 * Class Dashboard
 */
class Dashboard {

	/**
	 * Render dashboard.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$units = CondoUnit::query_published();
		$list  = Store::query( array( 'per_page' => 8, 'page' => 1 ) );
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'RentByHosting Property Management', 'rentbyhosting' ); ?></h1>
			<div class="rh-cards">
				<div class="rh-card">
					<strong><?php echo (int) count( $units ); ?></strong>
					<span><?php esc_html_e( 'Condo units', 'rentbyhosting' ); ?></span>
				</div>
				<div class="rh-card">
					<strong><?php echo (int) $list['total']; ?></strong>
					<span><?php esc_html_e( 'Reservations', 'rentbyhosting' ); ?></span>
				</div>
			</div>
			<h2><?php esc_html_e( 'Recent reservations', 'rentbyhosting' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Code', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Guest', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Stay', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Status', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Total', 'rentbyhosting' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $list['items'] ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No reservations yet.', 'rentbyhosting' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $list['items'] as $row ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-reservations&id=' . (int) $row['id'] ) ); ?>"><?php echo esc_html( $row['code'] ); ?></a></td>
								<td><?php echo esc_html( $row['guest_name'] ); ?></td>
								<td><?php echo esc_html( $row['check_in'] . ' → ' . $row['check_out'] ); ?></td>
								<td><?php echo esc_html( $row['status'] ); ?></td>
								<td><?php echo esc_html( \RentByHosting\Settings::format_money( (float) $row['grand_total'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			<p>
				<?php esc_html_e( 'Add condo units from the Condo Units menu. Each published unit appears on the homepage navigation and can be booked from its page.', 'rentbyhosting' ); ?>
			</p>
		</div>
		<?php
	}
}
