<?php
/**
 * Two-way iCal channel manager.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Channel\Exporter;
use RentByHosting\Channel\Importer;
use RentByHosting\PostTypes\CondoUnit;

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
				esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) ),
				sanitize_text_field( wp_unslash( $_POST['color'] ?? '' ) )
			);
		}
		if ( 'color' === $action ) {
			Importer::update_color(
				(int) ( $_POST['source_id'] ?? 0 ),
				sanitize_text_field( wp_unslash( $_POST['color'] ?? '' ) )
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
		$unit_id = (int) ( $_POST['unit_id'] ?? 0 );
		$unit    = $unit_id ? get_post( $unit_id ) : null;
		$valid   = $unit && CondoUnit::SLUG === $unit->post_type;
		if ( $valid && 'export_edit' === $action ) {
			Exporter::regenerate( $unit_id );
		}
		if ( $valid && 'export_delete' === $action ) {
			Exporter::disable( $unit_id );
		}
		if ( $valid && 'export_create' === $action ) {
			Exporter::enable( $unit_id );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=rentbyhosting-channels' ) );
		exit;
	}

	/**
	 * Render channel manager.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$units   = CondoUnit::all();
		$sources = Importer::all();
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Channel Manager (iCal)', 'rentbyhosting' ); ?></h1>
			<p><?php esc_html_e( 'Export a unique calendar per condo unit to Airbnb, Booking.com, or VRBO. Import their feeds to block those nights automatically.', 'rentbyhosting' ); ?></p>

			<form method="post" style="margin-bottom:1em">
				<?php wp_nonce_field( 'rh_channels' ); ?>
				<input type="hidden" name="rh_channel_action" value="sync_all" />
				<?php submit_button( __( 'Sync all inbound feeds now', 'rentbyhosting' ), 'secondary', '', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Outbound export links', 'rentbyhosting' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Edit creates a new export URL. Delete turns the current export URL off until you create a new one.', 'rentbyhosting' ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'iCal URL', 'rentbyhosting' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $units as $unit ) : ?>
						<?php
						$unit_id     = (int) $unit->ID;
						$export_url  = Exporter::url( $unit_id );
						$export_on   = Exporter::is_enabled( $unit_id );
						?>
						<tr>
							<td><?php echo esc_html( get_the_title( $unit ) ); ?></td>
							<td>
								<?php if ( $export_on && $export_url ) : ?>
									<code><?php echo esc_html( $export_url ); ?></code>
								<?php else : ?>
									<?php esc_html_e( 'Export link deleted.', 'rentbyhosting' ); ?>
								<?php endif; ?>
							</td>
							<td class="rh-channel-actions">
								<?php if ( $export_on && $export_url ) : ?>
									<form method="post">
										<?php wp_nonce_field( 'rh_channels' ); ?>
										<input type="hidden" name="rh_channel_action" value="export_edit" />
										<input type="hidden" name="unit_id" value="<?php echo (int) $unit_id; ?>" />
										<button class="button"><?php esc_html_e( 'Edit', 'rentbyhosting' ); ?></button>
									</form>
									<form method="post">
										<?php wp_nonce_field( 'rh_channels' ); ?>
										<input type="hidden" name="rh_channel_action" value="export_delete" />
										<input type="hidden" name="unit_id" value="<?php echo (int) $unit_id; ?>" />
										<button class="button-link-delete"><?php esc_html_e( 'Delete', 'rentbyhosting' ); ?></button>
									</form>
								<?php else : ?>
									<form method="post">
										<?php wp_nonce_field( 'rh_channels' ); ?>
										<input type="hidden" name="rh_channel_action" value="export_create" />
										<input type="hidden" name="unit_id" value="<?php echo (int) $unit_id; ?>" />
										<button class="button"><?php esc_html_e( 'Create export link', 'rentbyhosting' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Inbound feeds', 'rentbyhosting' ); ?></h2>
			<form method="post" class="rh-form-grid">
				<?php wp_nonce_field( 'rh_channels' ); ?>
				<input type="hidden" name="rh_channel_action" value="add" />
				<p>
					<label><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></label>
					<select name="unit_id" required>
						<?php foreach ( $units as $unit ) : ?>
							<option value="<?php echo (int) $unit->ID; ?>"><?php echo esc_html( get_the_title( $unit ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label><?php esc_html_e( 'Label', 'rentbyhosting' ); ?></label>
					<input name="label" placeholder="<?php esc_attr_e( 'Airbnb', 'rentbyhosting' ); ?>" />
				</p>
				<p class="rh-span-2 rh-channel-url-color">
					<label>
						<?php esc_html_e( 'iCal URL', 'rentbyhosting' ); ?>
						<input type="url" name="url" class="regular-text" required />
					</label>
					<label>
						<?php esc_html_e( 'Calendar color', 'rentbyhosting' ); ?>
						<input type="color" name="color" value="<?php echo esc_attr( Importer::DEFAULT_COLOR ); ?>" />
					</label>
				</p>
				<?php submit_button( __( 'Add inbound feed', 'rentbyhosting' ) ); ?>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Label', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'iCal URL', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Last sync', 'rentbyhosting' ); ?></th>
						<th><?php esc_html_e( 'Status', 'rentbyhosting' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $sources as $source ) : ?>
						<tr>
							<td><?php echo esc_html( get_the_title( (int) $source['unit_id'] ) ); ?></td>
							<td><?php echo esc_html( $source['label'] ); ?></td>
							<td>
								<div class="rh-channel-url-color">
									<code><?php echo esc_html( (string) ( $source['url'] ?? '' ) ); ?></code>
									<form method="post" class="rh-channel-color">
										<?php wp_nonce_field( 'rh_channels' ); ?>
										<input type="hidden" name="rh_channel_action" value="color" />
										<input type="hidden" name="source_id" value="<?php echo (int) $source['id']; ?>" />
										<input type="color" name="color" value="<?php echo esc_attr( Importer::sanitize_color( (string) ( $source['color'] ?? '' ) ) ); ?>" />
										<button class="button"><?php esc_html_e( 'Save color', 'rentbyhosting' ); ?></button>
									</form>
								</div>
							</td>
							<td><?php echo esc_html( $source['last_synced'] ?: '—' ); ?></td>
							<td><?php echo esc_html( $source['last_status'] . ( $source['last_error'] ? ' — ' . $source['last_error'] : '' ) ); ?></td>
							<td>
								<form method="post" style="display:inline">
									<?php wp_nonce_field( 'rh_channels' ); ?>
									<input type="hidden" name="rh_channel_action" value="sync" />
									<input type="hidden" name="source_id" value="<?php echo (int) $source['id']; ?>" />
									<button class="button"><?php esc_html_e( 'Sync', 'rentbyhosting' ); ?></button>
								</form>
								<form method="post" style="display:inline">
									<?php wp_nonce_field( 'rh_channels' ); ?>
									<input type="hidden" name="rh_channel_action" value="delete" />
									<input type="hidden" name="source_id" value="<?php echo (int) $source['id']; ?>" />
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
}
