<?php
/**
 * Two-way iCal channel manager.
 *
 * @package RentoHost
 */

namespace RentoHost\Admin;

defined( 'ABSPATH' ) || exit;

use RentoHost\Channel\Exporter;
use RentoHost\Channel\Importer;
use RentoHost\PostTypes\RoomUnit;

/**
 * Class ChannelsPage
 */
class ChannelsPage {

	/**
	 * Handle feed CRUD and manual sync.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_channel_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_channels' );
		$action = sanitize_key( wp_unslash( $_POST['rh_channel_action'] ) );

		if ( 'add' === $action ) {
			Importer::insert(
				(int) ( $_POST['unit_id'] ?? 0 ),
				sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
				esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) )
			);
		}
		if ( 'delete' === $action ) {
			Importer::delete( (int) ( $_POST['source_id'] ?? 0 ) );
		}
		if ( 'sync' === $action ) {
			Importer::sync_source( (int) ( $_POST['source_id'] ?? 0 ) );
		}
		if ( 'sync_all' === $action ) {
			Importer::sync_all();
		}

		wp_safe_redirect( admin_url( 'admin.php?page=rentohost-channels' ) );
		exit;
	}

	/**
	 * Render channel manager.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$units   = RoomUnit::all();
		$sources = Importer::all();
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Channel Manager (iCal)', 'rentohost' ); ?></h1>
			<p><?php esc_html_e( 'Export a unique calendar per physical room to Airbnb, Booking.com, or VRBO. Import their feeds to block those nights automatically.', 'rentohost' ); ?></p>

			<form method="post" style="margin-bottom:1em">
				<?php wp_nonce_field( 'rh_channels' ); ?>
				<input type="hidden" name="rh_channel_action" value="sync_all" />
				<?php submit_button( __( 'Sync all inbound feeds now', 'rentohost' ), 'secondary', '', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Outbound export links', 'rentohost' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Physical room', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Accommodation type', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'iCal URL', 'rentohost' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $units as $unit ) : ?>
						<tr>
							<td><?php echo esc_html( get_the_title( $unit ) ); ?></td>
							<td><?php echo esc_html( get_the_title( (int) get_post_meta( $unit->ID, '_rh_accommodation_id', true ) ) ); ?></td>
							<td><code><?php echo esc_html( Exporter::url( (int) $unit->ID ) ); ?></code></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Inbound feeds', 'rentohost' ); ?></h2>
			<form method="post" class="rh-form-grid">
				<?php wp_nonce_field( 'rh_channels' ); ?>
				<input type="hidden" name="rh_channel_action" value="add" />
				<p>
					<label><?php esc_html_e( 'Physical room', 'rentohost' ); ?></label>
					<select name="unit_id" required>
						<?php foreach ( $units as $unit ) : ?>
							<option value="<?php echo (int) $unit->ID; ?>"><?php echo esc_html( get_the_title( $unit ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label><?php esc_html_e( 'Label', 'rentohost' ); ?></label>
					<input name="label" placeholder="<?php esc_attr_e( 'Airbnb', 'rentohost' ); ?>" />
				</p>
				<p class="rh-span-2">
					<label><?php esc_html_e( 'iCal URL', 'rentohost' ); ?></label>
					<input type="url" name="url" class="regular-text" required />
				</p>
				<?php submit_button( __( 'Add inbound feed', 'rentohost' ) ); ?>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Room', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Label', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Last sync', 'rentohost' ); ?></th>
						<th><?php esc_html_e( 'Status', 'rentohost' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $sources as $source ) : ?>
						<tr>
							<td><?php echo esc_html( get_the_title( (int) $source['unit_id'] ) ); ?></td>
							<td><?php echo esc_html( $source['label'] ); ?></td>
							<td><?php echo esc_html( $source['last_synced'] ?: '—' ); ?></td>
							<td><?php echo esc_html( $source['last_status'] . ( $source['last_error'] ? ' — ' . $source['last_error'] : '' ) ); ?></td>
							<td>
								<form method="post" style="display:inline">
									<?php wp_nonce_field( 'rh_channels' ); ?>
									<input type="hidden" name="rh_channel_action" value="sync" />
									<input type="hidden" name="source_id" value="<?php echo (int) $source['id']; ?>" />
									<button class="button"><?php esc_html_e( 'Sync', 'rentohost' ); ?></button>
								</form>
								<form method="post" style="display:inline">
									<?php wp_nonce_field( 'rh_channels' ); ?>
									<input type="hidden" name="rh_channel_action" value="delete" />
									<input type="hidden" name="source_id" value="<?php echo (int) $source['id']; ?>" />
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
