<?php
/**
 * Accommodation and room-unit meta boxes.
 *
 * @package RentoHost
 */

namespace RentoHost\Admin;

defined( 'ABSPATH' ) || exit;

use RentoHost\PostTypes\AccommodationType;
use RentoHost\PostTypes\RoomUnit;

/**
 * Class MetaBoxes
 */
class MetaBoxes {

	/**
	 * Register boxes.
	 */
	public static function register(): void {
		add_meta_box( 'rh_accommodation_details', __( 'Room Details', 'rentohost' ), array( __CLASS__, 'accommodation' ), AccommodationType::SLUG, 'normal', 'high' );
		add_meta_box( 'rh_unit_details', __( 'Physical Room Mapping', 'rentohost' ), array( __CLASS__, 'unit' ), RoomUnit::SLUG, 'normal', 'high' );
	}

	/**
	 * Accommodation type fields.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function accommodation( \WP_Post $post ): void {
		wp_nonce_field( 'rh_save_accommodation', 'rh_accommodation_nonce' );
		$base      = get_post_meta( $post->ID, '_rh_base_price', true );
		$max_a     = get_post_meta( $post->ID, '_rh_max_adults', true );
		$max_c     = get_post_meta( $post->ID, '_rh_max_children', true );
		$size      = get_post_meta( $post->ID, '_rh_size', true );
		$view      = get_post_meta( $post->ID, '_rh_view', true );
		$beds      = get_post_meta( $post->ID, '_rh_bed_types', true );
		$min       = get_post_meta( $post->ID, '_rh_min_nights', true );
		$gallery   = get_post_meta( $post->ID, '_rh_gallery', true );
		$amenities = get_post_meta( $post->ID, '_rh_amenities', true );
		if ( ! is_array( $amenities ) ) {
			$amenities = array();
		}
		if ( is_array( $gallery ) ) {
			$gallery = implode( ',', $gallery );
		}
		?>
		<div class="rh-metabox">
			<p>
				<label><?php esc_html_e( 'Default nightly rate', 'rentohost' ); ?></label>
				<input type="number" step="0.01" min="0" name="rh_base_price" value="<?php echo esc_attr( $base ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Max adults', 'rentohost' ); ?></label>
				<input type="number" min="1" name="rh_max_adults" value="<?php echo esc_attr( $max_a ?: 2 ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Max children', 'rentohost' ); ?></label>
				<input type="number" min="0" name="rh_max_children" value="<?php echo esc_attr( $max_c ?: 0 ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Minimum nights', 'rentohost' ); ?></label>
				<input type="number" min="1" name="rh_min_nights" value="<?php echo esc_attr( $min ?: 1 ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Size (e.g. 42 m²)', 'rentohost' ); ?></label>
				<input type="text" name="rh_size" value="<?php echo esc_attr( $size ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'View', 'rentohost' ); ?></label>
				<input type="text" name="rh_view" value="<?php echo esc_attr( $view ); ?>" placeholder="<?php esc_attr_e( 'Ocean, Garden, City…', 'rentohost' ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Bed types', 'rentohost' ); ?></label>
				<input type="text" name="rh_bed_types" value="<?php echo esc_attr( $beds ); ?>" placeholder="<?php esc_attr_e( '1 King + 1 Sofa bed', 'rentohost' ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Gallery attachment IDs', 'rentohost' ); ?></label>
				<input type="text" class="rh-gallery-ids" name="rh_gallery" value="<?php echo esc_attr( $gallery ); ?>" />
				<button type="button" class="button rh-select-gallery"><?php esc_html_e( 'Select images', 'rentohost' ); ?></button>
			</p>
			<fieldset>
				<legend><?php esc_html_e( 'Standard amenities', 'rentohost' ); ?></legend>
				<?php foreach ( AccommodationType::amenity_catalog() as $key => $label ) : ?>
					<label class="rh-check">
						<input type="checkbox" name="rh_amenities[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $amenities, true ) ); ?> />
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
			</fieldset>
		</div>
		<?php
	}

	/**
	 * Physical unit fields.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function unit( \WP_Post $post ): void {
		wp_nonce_field( 'rh_save_unit', 'rh_unit_nonce' );
		$type   = (int) get_post_meta( $post->ID, '_rh_accommodation_id', true );
		$code   = get_post_meta( $post->ID, '_rh_unit_code', true );
		$floor  = get_post_meta( $post->ID, '_rh_floor', true );
		$status = get_post_meta( $post->ID, '_rh_unit_status', true ) ?: 'active';
		$types  = AccommodationType::query_published();
		$drafts = get_posts(
			array(
				'post_type'      => AccommodationType::SLUG,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
			)
		);
		if ( $drafts ) {
			$types = $drafts;
		}
		?>
		<div class="rh-metabox">
			<p>
				<label><?php esc_html_e( 'Accommodation type', 'rentohost' ); ?></label>
				<select name="rh_accommodation_id" required>
					<option value=""><?php esc_html_e( 'Select type…', 'rentohost' ); ?></option>
					<?php foreach ( $types as $item ) : ?>
						<option value="<?php echo (int) $item->ID; ?>" <?php selected( $type, $item->ID ); ?>><?php echo esc_html( $item->post_title ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label><?php esc_html_e( 'Room code (e.g. Suite 101)', 'rentohost' ); ?></label>
				<input type="text" name="rh_unit_code" value="<?php echo esc_attr( $code ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Floor', 'rentohost' ); ?></label>
				<input type="text" name="rh_floor" value="<?php echo esc_attr( $floor ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Inventory status', 'rentohost' ); ?></label>
				<select name="rh_unit_status">
					<option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'rentohost' ); ?></option>
					<option value="maintenance" <?php selected( $status, 'maintenance' ); ?>><?php esc_html_e( 'Maintenance / Offline', 'rentohost' ); ?></option>
				</select>
			</p>
			<p class="description">
				<?php esc_html_e( 'Physical rooms are never shown in public search. Guests book an accommodation type; the engine assigns a free unit at checkout.', 'rentohost' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save accommodation meta.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_accommodation( int $post_id ): void {
		if ( ! isset( $_POST['rh_accommodation_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rh_accommodation_nonce'] ) ), 'rh_save_accommodation' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_rh_base_price', (float) ( $_POST['rh_base_price'] ?? 0 ) );
		update_post_meta( $post_id, '_rh_max_adults', max( 1, (int) ( $_POST['rh_max_adults'] ?? 2 ) ) );
		update_post_meta( $post_id, '_rh_max_children', max( 0, (int) ( $_POST['rh_max_children'] ?? 0 ) ) );
		update_post_meta( $post_id, '_rh_min_nights', max( 1, (int) ( $_POST['rh_min_nights'] ?? 1 ) ) );
		update_post_meta( $post_id, '_rh_size', sanitize_text_field( wp_unslash( $_POST['rh_size'] ?? '' ) ) );
		update_post_meta( $post_id, '_rh_view', sanitize_text_field( wp_unslash( $_POST['rh_view'] ?? '' ) ) );
		update_post_meta( $post_id, '_rh_bed_types', sanitize_text_field( wp_unslash( $_POST['rh_bed_types'] ?? '' ) ) );

		$gallery = sanitize_text_field( wp_unslash( $_POST['rh_gallery'] ?? '' ) );
		$ids     = array_values( array_filter( array_map( 'absint', explode( ',', $gallery ) ) ) );
		update_post_meta( $post_id, '_rh_gallery', $ids );

		$amenities = isset( $_POST['rh_amenities'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['rh_amenities'] ) ) : array();
		update_post_meta( $post_id, '_rh_amenities', $amenities );
	}

	/**
	 * Save unit meta.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_unit( int $post_id ): void {
		if ( ! isset( $_POST['rh_unit_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rh_unit_nonce'] ) ), 'rh_save_unit' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_rh_accommodation_id', (int) ( $_POST['rh_accommodation_id'] ?? 0 ) );
		update_post_meta( $post_id, '_rh_unit_code', sanitize_text_field( wp_unslash( $_POST['rh_unit_code'] ?? '' ) ) );
		update_post_meta( $post_id, '_rh_floor', sanitize_text_field( wp_unslash( $_POST['rh_floor'] ?? '' ) ) );
		update_post_meta( $post_id, '_rh_unit_status', sanitize_key( wp_unslash( $_POST['rh_unit_status'] ?? 'active' ) ) );
	}
}
