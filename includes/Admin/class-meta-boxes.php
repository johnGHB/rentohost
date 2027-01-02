<?php
/**
 * Condo unit meta boxes.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Frontend\Reviews;
use RentByHosting\PostTypes\CondoUnit;

/**
 * Class MetaBoxes
 */
class MetaBoxes {

	/**
	 * Register boxes.
	 */
	public static function register(): void {
		add_meta_box( 'rh_condo_presentation', __( 'Condo Presentation', 'rentbyhosting' ), array( __CLASS__, 'presentation' ), CondoUnit::SLUG, 'normal', 'high' );
		add_meta_box( 'rh_condo_booking', __( 'Booking Details', 'rentbyhosting' ), array( __CLASS__, 'booking' ), CondoUnit::SLUG, 'side', 'high' );
		add_meta_box( 'rh_condo_comments', __( 'Comments', 'rentbyhosting' ), array( __CLASS__, 'comments' ), CondoUnit::SLUG, 'normal', 'default' );
		remove_meta_box( 'commentsdiv', CondoUnit::SLUG, 'normal' );
		self::reorder_core_boxes();
	}

	/**
	 * Put Featured image at the top of the sidebar and Publish at the bottom.
	 */
	public static function reorder_core_boxes(): void {
		$screen = CondoUnit::SLUG;
		remove_meta_box( 'postimagediv', $screen, 'side' );
		remove_meta_box( 'submitdiv', $screen, 'side' );
		add_meta_box( 'postimagediv', __( 'Featured image' ), 'post_thumbnail_meta_box', $screen, 'side', 'high' );
		add_meta_box( 'submitdiv', __( 'Publish' ), 'post_submit_meta_box', $screen, 'side', 'low' );
		add_filter( 'get_user_option_meta-box-order_' . $screen, array( __CLASS__, 'box_order' ) );
	}

	/**
	 * Keep Featured image first and Publish last in the sidebar.
	 *
	 * @param mixed $order Saved meta box order.
	 * @return array<string, string>
	 */
	public static function box_order( $order ): array {
		if ( ! is_array( $order ) ) {
			$order = array();
		}

		$side = array();
		if ( ! empty( $order['side'] ) ) {
			$side = array_values( array_filter( array_map( 'trim', explode( ',', (string) $order['side'] ) ) ) );
		}
		$side = array_values( array_diff( $side, array( 'postimagediv', 'submitdiv' ) ) );
		array_unshift( $side, 'postimagediv' );
		$side[]        = 'submitdiv';
		$order['side'] = implode( ',', $side );

		return $order;
	}

	/**
	 * Gallery, title line, and details.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function presentation( \WP_Post $post ): void {
		wp_nonce_field( 'rh_save_condo', 'rh_condo_nonce' );
		$gallery    = CondoUnit::gallery_ids( $post->ID );
		$title_line = (string) get_post_meta( $post->ID, '_rh_title_line', true );
		$details    = CondoUnit::details( $post->ID );
		?>
		<div class="rh-metabox">
			<p>
				<label><?php esc_html_e( 'Photo gallery (shown below the featured image)', 'rentbyhosting' ); ?></label>
				<input type="hidden" class="rh-gallery-ids" name="rh_gallery" value="<?php echo esc_attr( implode( ',', $gallery ) ); ?>" />
				<button type="button" class="button rh-add-gallery" data-title="<?php esc_attr_e( 'Add images to gallery', 'rentbyhosting' ); ?>" data-button="<?php esc_attr_e( 'Add to gallery', 'rentbyhosting' ); ?>"><?php esc_html_e( 'Add Media', 'rentbyhosting' ); ?></button>
				<button type="button" class="button rh-edit-gallery" data-title="<?php esc_attr_e( 'Edit gallery images', 'rentbyhosting' ); ?>" data-button="<?php esc_attr_e( 'Update gallery', 'rentbyhosting' ); ?>"><?php esc_html_e( 'Edit Media', 'rentbyhosting' ); ?></button>
			</p>
			<dialog class="rh-gallery-help" aria-labelledby="rh-gallery-help-title">
				<h2 id="rh-gallery-help-title"><?php esc_html_e( 'Editing gallery media', 'rentbyhosting' ); ?></h2>
				<p><?php esc_html_e( 'The media window opens with your current gallery images selected. When you click Update gallery, the selected images replace the gallery.', 'rentbyhosting' ); ?></p>
				<ul>
					<li><strong><?php esc_html_e( 'Plain click:', 'rentbyhosting' ); ?></strong> <?php esc_html_e( 'Clicking an unselected image clears the current selection and selects only that image. Clicking the most recently clicked selected image deselects it.', 'rentbyhosting' ); ?></li>
					<li><strong><?php esc_html_e( 'Cmd-click (Mac) or Ctrl-click (Windows):', 'rentbyhosting' ); ?></strong> <?php esc_html_e( 'Adds one image to the selection, or removes it if it is already selected. The rest of the selection stays the same.', 'rentbyhosting' ); ?></li>
					<li><strong><?php esc_html_e( 'Shift-click:', 'rentbyhosting' ); ?></strong> <?php esc_html_e( 'Selects every image between the last image you clicked and this one. If you have not clicked an image yet, the range starts from the last image in the gallery.', 'rentbyhosting' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'Save the condo unit afterward to keep your changes.', 'rentbyhosting' ); ?></p>
				<div class="rh-rate-actions">
					<button type="button" class="button rh-gallery-help-cancel"><?php esc_html_e( 'Cancel', 'rentbyhosting' ); ?></button>
					<button type="button" class="button button-primary rh-gallery-help-continue" autofocus><?php esc_html_e( 'Continue', 'rentbyhosting' ); ?></button>
				</div>
			</dialog>
			<div class="rh-gallery-preview">
				<?php foreach ( $gallery as $id ) : ?>
					<?php echo wp_get_attachment_image( $id, 'thumbnail' ); ?>
				<?php endforeach; ?>
			</div>
			<p>
				<label><?php esc_html_e( 'Title line (shown below the photo gallery)', 'rentbyhosting' ); ?></label>
				<input type="text" class="widefat" name="rh_title_line" value="<?php echo esc_attr( $title_line ); ?>" placeholder="<?php esc_attr_e( 'Two-bedroom oceanfront residence', 'rentbyhosting' ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Condo details (one item per line)', 'rentbyhosting' ); ?></label>
				<textarea name="rh_details" rows="8" class="widefat" placeholder="<?php esc_attr_e( "Sleeps 6\n2 bedrooms / 2 bathrooms\nFull kitchen\nOcean view balcony", 'rentbyhosting' ); ?>"><?php echo esc_textarea( implode( "\n", $details ) ); ?></textarea>
			</p>
			<?php if ( $details ) : ?>
				<ul class="rh-detail-preview">
					<?php foreach ( $details as $detail ) : ?>
						<li><?php echo CondoUnit::format_detail_html( $detail ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Pricing and occupancy used at checkout.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function booking( \WP_Post $post ): void {
		$base   = get_post_meta( $post->ID, '_rh_base_price', true );
		$base   = '' === (string) $base ? '' : (string) (int) round( max( 0, (float) $base ) );
		$max_a  = get_post_meta( $post->ID, '_rh_max_adults', true );
		$max_c  = get_post_meta( $post->ID, '_rh_max_children', true );
		$limits = CondoUnit::occupancy_limits( $post->ID );
		$min    = get_post_meta( $post->ID, '_rh_min_nights', true );
		$status = get_post_meta( $post->ID, '_rh_unit_status', true ) ?: 'active';
		?>
		<div class="rh-metabox">
			<p>
				<label><?php esc_html_e( 'Default nightly rate', 'rentbyhosting' ); ?></label>
				<input type="number" step="1" min="0" class="rh-rate-input" name="rh_base_price" value="<?php echo esc_attr( $base ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Max adults', 'rentbyhosting' ); ?></label>
				<input type="number" min="1" step="1" name="rh_max_adults" value="<?php echo esc_attr( $max_a ?: 2 ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Max children', 'rentbyhosting' ); ?></label>
				<input type="number" min="0" step="1" name="rh_max_children" value="<?php echo esc_attr( $max_c ?: 0 ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Max guests', 'rentbyhosting' ); ?></label>
				<input type="number" min="1" step="1" name="rh_max_guests" value="<?php echo esc_attr( (string) $limits['guests'] ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Minimum nights', 'rentbyhosting' ); ?></label>
				<input type="number" min="1" step="1" name="rh_min_nights" value="<?php echo esc_attr( $min ?: 1 ); ?>" />
			</p>
			<p>
				<label><?php esc_html_e( 'Inventory status', 'rentbyhosting' ); ?></label>
				<select name="rh_unit_status">
					<option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'rentbyhosting' ); ?></option>
					<option value="maintenance" <?php selected( $status, 'maintenance' ); ?>><?php esc_html_e( 'Maintenance / Offline', 'rentbyhosting' ); ?></option>
				</select>
			</p>
		</div>
		<?php
	}

	/**
	 * Guest comments for this condo unit.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function comments( \WP_Post $post ): void {
		$comments = self::unit_comments( (int) $post->ID );
		?>
		<div class="rh-metabox rh-unit-comments">
			<?php if ( ! $comments ) : ?>
				<p class="description"><?php esc_html_e( 'No comments for this condo unit.', 'rentbyhosting' ); ?></p>
			<?php else : ?>
				<ul class="rh-unit-comment-list">
					<?php foreach ( $comments as $comment ) : ?>
						<li class="rh-unit-comment">
							<p class="rh-unit-comment-meta">
								<strong><?php echo esc_html( (string) $comment['author'] ); ?></strong>
								<span><?php echo esc_html( (string) $comment['date'] ); ?></span>
								<span><?php echo esc_html( (string) $comment['status'] ); ?></span>
								<?php if ( (float) $comment['rating'] > 0 ) : ?>
									<span><?php echo esc_html( sprintf( /* translators: %s: star rating */ __( 'Rated %s out of 5', 'rentbyhosting' ), (string) $comment['rating'] ) ); ?></span>
								<?php endif; ?>
								<?php if ( ! empty( $comment['edit_url'] ) ) : ?>
									<a href="<?php echo esc_url( (string) $comment['edit_url'] ); ?>"><?php esc_html_e( 'Edit', 'rentbyhosting' ); ?></a>
								<?php endif; ?>
							</p>
							<p class="rh-unit-comment-text"><?php echo esc_html( (string) $comment['content'] ); ?></p>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Comments attached to a condo unit, including mapped guest reviews.
	 *
	 * @param int $unit_id Condo unit ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function unit_comments( int $unit_id ): array {
		if ( $unit_id <= 0 ) {
			return array();
		}

		$rows     = array();
		$comments = get_comments(
			array(
				'status'  => 'all',
				'parent'  => 0,
				'orderby' => 'comment_date_gmt',
				'order'   => 'DESC',
				'number'  => '',
			)
		);

		foreach ( (array) $comments as $comment ) {
			if ( ! $comment instanceof \WP_Comment ) {
				continue;
			}
			if ( in_array( (string) $comment->comment_approved, array( 'trash', 'spam' ), true ) ) {
				continue;
			}
			if ( ! Reviews::is_guest_comment( $comment ) ) {
				continue;
			}

			$unit         = Reviews::unit_for_comment( $comment );
			$matches_unit = ( (int) $comment->comment_post_ID === $unit_id ) || ( $unit && (int) $unit['id'] === $unit_id );
			if ( ! $matches_unit ) {
				continue;
			}

			$item = Reviews::normalize( $comment );
			if ( ! $item ) {
				continue;
			}

			$approved = (string) $comment->comment_approved;
			$status   = '1' === $approved ? __( 'Approved', 'rentbyhosting' ) : __( 'Pending', 'rentbyhosting' );
			$edit_url = current_user_can( 'edit_comment', (int) $comment->comment_ID )
				? (string) get_edit_comment_link( (int) $comment->comment_ID )
				: '';

			$rows[] = array(
				'id'       => (int) $item['id'],
				'author'   => (string) $item['author'],
				'date'     => Reviews::format_date( (string) $item['date'] ),
				'content'  => (string) $item['content'],
				'rating'   => (float) $item['rating'],
				'status'   => $status,
				'edit_url' => $edit_url,
			);
		}

		return $rows;
	}

	/**
	 * Save condo meta.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_condo( int $post_id ): void {
		if ( ! isset( $_POST['rh_condo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rh_condo_nonce'] ) ), 'rh_save_condo' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, '_rh_base_price', max( 0, round( (float) ( $_POST['rh_base_price'] ?? 0 ), 0 ) ) );
		$max_adults   = max( 1, (int) ( $_POST['rh_max_adults'] ?? 2 ) );
		$max_children = max( 0, (int) ( $_POST['rh_max_children'] ?? 0 ) );
		update_post_meta( $post_id, '_rh_max_adults', $max_adults );
		update_post_meta( $post_id, '_rh_max_children', $max_children );
		update_post_meta( $post_id, '_rh_max_guests', max( 1, (int) ( $_POST['rh_max_guests'] ?? ( $max_adults + $max_children ) ) ) );
		update_post_meta( $post_id, '_rh_min_nights', max( 1, (int) ( $_POST['rh_min_nights'] ?? 1 ) ) );
		update_post_meta( $post_id, '_rh_unit_status', sanitize_key( wp_unslash( $_POST['rh_unit_status'] ?? 'active' ) ) );
		update_post_meta( $post_id, '_rh_title_line', sanitize_text_field( wp_unslash( $_POST['rh_title_line'] ?? '' ) ) );

		$gallery = sanitize_text_field( wp_unslash( $_POST['rh_gallery'] ?? '' ) );
		$ids     = array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $gallery ) ) ) ) );
		update_post_meta( $post_id, '_rh_gallery', $ids );

		$details = CondoUnit::sanitize_details( (string) wp_unslash( $_POST['rh_details'] ?? '' ) );
		update_post_meta( $post_id, '_rh_details', $details );
	}
}
