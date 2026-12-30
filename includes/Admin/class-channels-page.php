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
	 * User meta key for the last submitted inbound feed color.
	 */
	private const LAST_COLOR = 'rh_last_channel_color';

	/**
	 * Handle feed CRUD and manual sync.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_channel_action'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'rh_channels' );
		$action = sanitize_key( wp_unslash( $_POST['rh_channel_action'] ) );

		$redirect = admin_url( 'admin.php?page=rentbyhosting-channels' );

		$color = sanitize_text_field( wp_unslash( $_POST['color'] ?? '' ) );

		if ( 'add' === $action ) {
			Importer::insert(
				(int) ( $_POST['unit_id'] ?? 0 ),
				sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
				esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) ),
				$color
			);
			self::remember_color( $color );
			$redirect = add_query_arg( 'rh_updated', 'source_added', $redirect );
		}
		if ( 'update' === $action ) {
			$source_id = (int) ( $_POST['source_id'] ?? 0 );
			$saved     = Importer::update(
				$source_id,
				array(
					'unit_id' => (int) ( $_POST['unit_id'] ?? 0 ),
					'label'   => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
					'url'     => esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) ),
					'color'   => $color,
				)
			);
			if ( $saved ) {
				self::remember_color( $color );
				Importer::sync_source( $source_id );
				$redirect = add_query_arg( 'rh_updated', 'source_updated', $redirect );
			}
		}
		if ( 'color' === $action ) {
			Importer::update_color( (int) ( $_POST['source_id'] ?? 0 ), $color );
			self::remember_color( $color );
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
		$valid   = $unit_id && CondoUnit::SLUG === get_post_type( $unit_id );
		if ( $valid && 'export_edit' === $action ) {
			Exporter::regenerate( $unit_id );
			$redirect = add_query_arg( 'rh_updated', 'export_updated', $redirect );
		}
		if ( $valid && 'export_delete' === $action ) {
			Exporter::disable( $unit_id );
			$redirect = add_query_arg( 'rh_updated', 'export_deleted', $redirect );
		}
		if ( $valid && 'export_create' === $action ) {
			Exporter::enable( $unit_id );
			$redirect = add_query_arg( 'rh_updated', 'export_created', $redirect );
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Render channel manager.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$units         = CondoUnit::all();
		$sources       = Importer::all();
		$edit_export   = (int) ( $_GET['edit_export'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_source   = (int) ( $_GET['edit_source'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing_feed  = $edit_source ? Importer::get( $edit_source ) : null;
		$updated       = sanitize_key( wp_unslash( $_GET['rh_updated'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notices       = array(
			'export_updated' => __( 'Export link updated. Copy the new iCal URL.', 'rentbyhosting' ),
			'export_deleted' => __( 'Export link deleted.', 'rentbyhosting' ),
			'export_created' => __( 'Export link created.', 'rentbyhosting' ),
			'source_added'   => __( 'Inbound feed added.', 'rentbyhosting' ),
			'source_updated' => __( 'Inbound feed updated.', 'rentbyhosting' ),
		);
		?>
		<div class="wrap rh-admin">
			<h1><?php esc_html_e( 'Channel Manager (iCal)', 'rentbyhosting' ); ?></h1>
			<?php if ( isset( $notices[ $updated ] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notices[ $updated ] ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Export a unique calendar per condo unit to Airbnb, Booking.com, or VRBO. Import their feeds to block those nights automatically.', 'rentbyhosting' ); ?></p>

			<form method="post" style="margin-bottom:1em">
				<?php wp_nonce_field( 'rh_channels' ); ?>
				<input type="hidden" name="rh_channel_action" value="sync_all" />
				<?php submit_button( __( 'Sync all inbound feeds now', 'rentbyhosting' ), 'secondary', '', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Outbound export links', 'rentbyhosting' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Exports include only confirmed reservations made in RentByHosting. Edit opens the iCal URL so you can save a new export link. Delete turns the current export URL off until you create a new one.', 'rentbyhosting' ); ?></p>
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
						$unit_id    = (int) $unit->ID;
						$export_url = Exporter::url( $unit_id );
						$export_on  = Exporter::is_enabled( $unit_id );
						$is_editing = $edit_export === $unit_id && $export_on && $export_url;
						?>
						<tr>
							<td><?php echo esc_html( get_the_title( $unit ) ); ?></td>
							<td>
								<?php if ( $is_editing ) : ?>
									<form method="post" class="rh-channel-url-edit">
										<?php wp_nonce_field( 'rh_channels' ); ?>
										<input type="hidden" name="rh_channel_action" value="export_edit" />
										<input type="hidden" name="unit_id" value="<?php echo (int) $unit_id; ?>" />
										<input type="url" class="large-text" name="export_url" value="<?php echo esc_attr( $export_url ); ?>" readonly />
										<p class="description"><?php esc_html_e( 'Save creates a new export URL. Update Airbnb, Booking.com, or VRBO with the new link.', 'rentbyhosting' ); ?></p>
										<button type="submit" class="button button-primary"><?php esc_html_e( 'Save new URL', 'rentbyhosting' ); ?></button>
										<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-channels' ) ); ?>"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></a>
									</form>
								<?php elseif ( $export_on && $export_url ) : ?>
									<code><?php echo esc_html( $export_url ); ?></code>
								<?php else : ?>
									<?php esc_html_e( 'Export link deleted.', 'rentbyhosting' ); ?>
								<?php endif; ?>
							</td>
							<td class="rh-channel-actions">
								<?php if ( $export_on && $export_url && ! $is_editing ) : ?>
									<button type="button" class="button rh-copy-link" data-copy="<?php echo esc_attr( $export_url ); ?>" data-copied="<?php esc_attr_e( 'Copied!', 'rentbyhosting' ); ?>" data-failed="<?php esc_attr_e( 'Copy failed', 'rentbyhosting' ); ?>" aria-live="polite"><?php esc_html_e( 'Copy', 'rentbyhosting' ); ?></button>
									<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-channels&edit_export=' . $unit_id ) ); ?>"><?php esc_html_e( 'Edit', 'rentbyhosting' ); ?></a>
									<form method="post">
										<?php wp_nonce_field( 'rh_channels' ); ?>
										<input type="hidden" name="rh_channel_action" value="export_delete" />
										<input type="hidden" name="unit_id" value="<?php echo (int) $unit_id; ?>" />
										<button type="submit" class="button-link-delete"><?php esc_html_e( 'Delete', 'rentbyhosting' ); ?></button>
									</form>
								<?php elseif ( ! $export_on || ! $export_url ) : ?>
									<form method="post">
										<?php wp_nonce_field( 'rh_channels' ); ?>
										<input type="hidden" name="rh_channel_action" value="export_create" />
										<input type="hidden" name="unit_id" value="<?php echo (int) $unit_id; ?>" />
										<button type="submit" class="button"><?php esc_html_e( 'Create export link', 'rentbyhosting' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php echo $editing_feed ? esc_html__( 'Edit inbound feed', 'rentbyhosting' ) : esc_html__( 'Inbound feeds', 'rentbyhosting' ); ?></h2>
			<form method="post" class="rh-form-grid">
				<?php wp_nonce_field( 'rh_channels' ); ?>
				<input type="hidden" name="rh_channel_action" value="<?php echo $editing_feed ? 'update' : 'add'; ?>" />
				<?php if ( $editing_feed ) : ?>
					<input type="hidden" name="source_id" value="<?php echo (int) $editing_feed['id']; ?>" />
				<?php endif; ?>
				<p>
					<label><?php esc_html_e( 'Condo unit', 'rentbyhosting' ); ?></label>
					<select name="unit_id" required>
						<?php foreach ( $units as $unit ) : ?>
							<option value="<?php echo (int) $unit->ID; ?>" <?php selected( (int) ( $editing_feed['unit_id'] ?? 0 ), (int) $unit->ID ); ?>><?php echo esc_html( get_the_title( $unit ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label><?php esc_html_e( 'Label', 'rentbyhosting' ); ?></label>
					<input name="label" placeholder="<?php esc_attr_e( 'Airbnb', 'rentbyhosting' ); ?>" value="<?php echo esc_attr( (string) ( $editing_feed['label'] ?? '' ) ); ?>" />
				</p>
				<p class="rh-span-2 rh-channel-url-color">
					<label>
						<?php esc_html_e( 'iCal URL', 'rentbyhosting' ); ?>
						<input type="url" name="url" class="regular-text" required value="<?php echo esc_attr( (string) ( $editing_feed['url'] ?? '' ) ); ?>" />
					</label>
					<label>
						<?php esc_html_e( 'Calendar color', 'rentbyhosting' ); ?>
						<?php self::color_select( $editing_feed ? (string) ( $editing_feed['color'] ?? '' ) : (string) get_user_meta( get_current_user_id(), self::LAST_COLOR, true ) ); ?>
					</label>
				</p>
				<?php submit_button( $editing_feed ? __( 'Save inbound feed', 'rentbyhosting' ) : __( 'Add inbound feed', 'rentbyhosting' ) ); ?>
				<?php if ( $editing_feed ) : ?>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-channels' ) ); ?>"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></a>
				<?php endif; ?>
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
										<?php self::color_select( (string) ( $source['color'] ?? '' ) ); ?>
										<button class="button"><?php esc_html_e( 'Save color', 'rentbyhosting' ); ?></button>
									</form>
								</div>
							</td>
							<td><?php echo esc_html( $source['last_synced'] ?: '—' ); ?></td>
							<td><?php echo esc_html( $source['last_status'] . ( $source['last_error'] ? ' — ' . $source['last_error'] : '' ) ); ?></td>
							<td class="rh-channel-actions">
								<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rentbyhosting-channels&edit_source=' . (int) $source['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'rentbyhosting' ); ?></a>
								<form method="post">
									<?php wp_nonce_field( 'rh_channels' ); ?>
									<input type="hidden" name="rh_channel_action" value="sync" />
									<input type="hidden" name="source_id" value="<?php echo (int) $source['id']; ?>" />
									<button type="submit" class="button"><?php esc_html_e( 'Sync', 'rentbyhosting' ); ?></button>
								</form>
								<form method="post">
									<?php wp_nonce_field( 'rh_channels' ); ?>
									<input type="hidden" name="rh_channel_action" value="delete" />
									<input type="hidden" name="source_id" value="<?php echo (int) $source['id']; ?>" />
									<button type="submit" class="button-link-delete"><?php esc_html_e( 'Delete', 'rentbyhosting' ); ?></button>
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
	 * Store the last submitted color for the current user.
	 *
	 * @param string $color Submitted color.
	 */
	private static function remember_color( string $color ): void {
		$user_id = get_current_user_id();
		if ( $user_id && '' !== $color ) {
			update_user_meta( $user_id, self::LAST_COLOR, Importer::preset_color( $color ) );
		}
	}

	/**
	 * Render the preset calendar color dropdown.
	 *
	 * @param string $color Current color.
	 */
	private static function color_select( string $color ): void {
		$current = Importer::preset_color( $color );
		?>
		<span class="rh-channel-color-select">
			<span class="rh-channel-color-swatch" style="background:<?php echo esc_attr( $current ); ?>" aria-hidden="true"></span>
			<select name="color" aria-label="<?php esc_attr_e( 'Calendar color', 'rentbyhosting' ); ?>">
				<?php foreach ( Importer::color_choices() as $hex => $name ) : ?>
					<option value="<?php echo esc_attr( $hex ); ?>" <?php selected( $current, $hex ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</span>
		<?php
	}
}
