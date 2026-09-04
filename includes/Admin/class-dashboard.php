<?php
/**
 * Admin dashboard.
 *
 * @package RentoHost
 */

namespace RentoHost\Admin;

defined( 'ABSPATH' ) || exit;

use RentoHost\Booking\Store;
use RentoHost\PostTypes\AccommodationType;
use RentoHost\PostTypes\RoomUnit;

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
		$types = AccommodationType::query_published();
		$units = RoomUnit::all();
		$list  = Store::query( array( 'per_page' => 8, 'page' => 1 ) );
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'RentoHost Property Management', 'rentohost' ); ?></h1>
			<div class="rh-cards">
				<div class="rh-card">
					<strong><?php echo (int) count( $types ); ?></strong>
					<span><?php esc_html_e( 'Accommodation types', 'rentohost' ); ?></span>
				</div>
				<div class="rh-card">
					<strong><?php echo (int) count( $units ); ?></strong>
					<span><?php esc_html_e( 'Physical rooms', 'rentohost' ); ?></span>
				</div>
				<div class="rh-card">
					<strong><?php echo (int) $list['total']; ?></strong>
					<span><?php esc_html_e( 'Reservations', 'rentohost' ); ?></span>
				</div>
			</div>
			<h2><?php esc_html_e( 'Recent reservations', 'rentohost' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Code', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Guest', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Stay', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Status', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Total', 'rentohost' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $list['items'] ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No reservations yet.', 'rentohost' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $list['items'] as $row ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=rentohost-reservations&id=' . (int) $row['id'] ) ); ?>"><?php echo esc_html( $row['code'] ); ?></a></td>
								<td><?php echo esc_html( $row['guest_name'] ); ?></td>
								<td><?php echo esc_html( $row['check_in'] . ' → ' . $row['check_out'] ); ?></td>
								<td><?php echo esc_html( $row['status'] ); ?></td>
								<td><?php echo esc_html( \RentoHost\Settings::format_money( (float) $row['grand_total'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
			<p>
				<?php esc_html_e( 'Add the Search Wizard Gutenberg block or Elementor widget to any page to start taking direct bookings.', 'rentohost' ); ?>
			</p>
		</div>
		<?php
	}
}
