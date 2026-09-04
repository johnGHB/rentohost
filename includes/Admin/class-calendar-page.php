<?php
/**
 * Occupancy calendar by physical unit.
 *
 * @package RentoHost
 */

namespace RentoHost\Admin;

defined( 'ABSPATH' ) || exit;

use RentoHost\Availability\Ledger;
use RentoHost\PostTypes\RoomUnit;

/**
 * Class CalendarPage
 */
class CalendarPage {

	/**
	 * Render occupancy month grid.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$units = RoomUnit::all();
		$month = sanitize_text_field( wp_unslash( $_GET['month'] ?? gmdate( 'Y-m' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! preg_match( '/^\d{4}-\d{2}$/', $month ) ) {
			$month = gmdate( 'Y-m' );
		}
		$start = $month . '-01';
		$from  = $start;
		$to    = gmdate( 'Y-m-t', strtotime( $start ) );
		$days  = (int) gmdate( 't', strtotime( $start ) );
		$prev  = gmdate( 'Y-m', strtotime( $start . ' -1 month' ) );
		$next  = gmdate( 'Y-m', strtotime( $start . ' +1 month' ) );
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Occupancy Calendar', 'rentohost' ); ?></h1>
			<p>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rentohost-calendar&month=' . $prev ) ); ?>">&larr;</a>
				<strong><?php echo esc_html( gmdate( 'F Y', strtotime( $start ) ) ); ?></strong>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rentohost-calendar&month=' . $next ) ); ?>">&rarr;</a>
			</p>
			<div class="rh-occupancy-table-wrap">
				<table class="rh-occupancy widefat">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Room', 'rentohost' ); ?></th>
							<?php for ( $d = 1; $d <= $days; $d++ ) : ?>
								<th><?php echo (int) $d; ?></th>
							<?php endfor; ?>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $units as $unit ) : ?>
							<?php
							$map  = Ledger::range_map( (int) $unit->ID, $from, $to );
							$type = (int) get_post_meta( $unit->ID, '_rh_accommodation_id', true );
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( get_the_title( $unit ) ); ?></strong>
									<div class="description"><?php echo esc_html( $type ? get_the_title( $type ) : '' ); ?></div>
								</td>
								<?php for ( $d = 1; $d <= $days; $d++ ) : ?>
									<?php
									$date   = sprintf( '%s-%02d', $month, $d );
									$status = $map[ $date ] ?? '';
									$class  = $status ? 'is-' . sanitize_html_class( $status ) : '';
									?>
									<td class="<?php echo esc_attr( $class ); ?>" title="<?php echo esc_attr( $date . ' ' . $status ); ?>"></td>
								<?php endfor; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p class="description">
				<span class="rh-swatch is-booked"></span> <?php esc_html_e( 'Booked', 'rentohost' ); ?>
				<span class="rh-swatch is-blocked"></span> <?php esc_html_e( 'Channel block', 'rentohost' ); ?>
				<span class="rh-swatch is-hold"></span> <?php esc_html_e( 'Checkout hold', 'rentohost' ); ?>
			</p>
		</div>
		<?php
	}
}
