<?php
/**
 * WordPress Comments menu support for guest comments.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Frontend\Reviews;

/**
 * Class GuestComments
 */
class GuestComments {

	/**
	 * Register Comments screen hooks.
	 */
	public static function register(): void {
		add_filter( 'manage_edit-comments_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_comments_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'views_edit-comments', array( __CLASS__, 'views' ) );
		add_action( 'pre_get_comments', array( __CLASS__, 'filter_list' ) );
		add_action( 'add_meta_boxes_comment', array( __CLASS__, 'meta_box' ) );
		add_action( 'edit_comment', array( __CLASS__, 'save_rating' ) );
	}

	/**
	 * Add unit and rating columns.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$updated = array();
		foreach ( $columns as $key => $label ) {
			$updated[ $key ] = $label;
			if ( 'author' === $key ) {
				$updated['rh_unit']   = __( 'Condo unit', 'rentbyhosting' );
				$updated['rh_rating'] = __( 'Rating', 'rentbyhosting' );
			}
		}
		return $updated;
	}

	/**
	 * Render unit and rating columns.
	 *
	 * @param string $column     Column key.
	 * @param int    $comment_id Comment ID.
	 */
	public static function column( string $column, int $comment_id ): void {
		$comment = get_comment( $comment_id );
		if ( ! $comment instanceof \WP_Comment || ! Reviews::is_guest_comment( $comment ) ) {
			echo '&mdash;';
			return;
		}

		if ( 'rh_unit' === $column ) {
			$unit = Reviews::unit_for_comment( $comment );
			echo $unit ? esc_html( (string) $unit['title'] ) : '&mdash;';
			return;
		}

		if ( 'rh_rating' === $column ) {
			$rating = Reviews::rating( $comment_id );
			echo $rating > 0 ? esc_html( (string) $rating ) : '&mdash;';
		}
	}

	/**
	 * Add a Guest comments view.
	 *
	 * @param array<string, string> $views Views.
	 * @return array<string, string>
	 */
	public static function views( array $views ): array {
		$url     = add_query_arg( 'rh_guest_comments', '1', admin_url( 'edit-comments.php' ) );
		$current = isset( $_GET['rh_guest_comments'] ) ? ' class="current"' : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$views['rh_guest_comments'] = '<a href="' . esc_url( $url ) . '"' . $current . '>' . esc_html__( 'Guest comments', 'rentbyhosting' ) . '</a>';
		return $views;
	}

	/**
	 * Limit the Comments list to guest comments when requested.
	 *
	 * @param \WP_Comment_Query $query Comment query.
	 */
	public static function filter_list( $query ): void {
		global $pagenow;

		static $filtering = false;
		if ( $filtering || 'edit-comments.php' !== $pagenow || empty( $_GET['rh_guest_comments'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$filtering = true;
		$ids       = array();
		foreach ( get_comments( array( 'status' => 'all', 'number' => '' ) ) as $comment ) {
			if ( $comment instanceof \WP_Comment && Reviews::is_guest_comment( $comment ) ) {
				$ids[] = (int) $comment->comment_ID;
			}
		}
		$filtering = false;

		$query->query_vars['comment__in'] = $ids ? $ids : array( 0 );
	}

	/**
	 * Rating field on the Edit Comment screen.
	 *
	 * @param \WP_Comment $comment Comment.
	 */
	public static function meta_box( $comment ): void {
		if ( ! $comment instanceof \WP_Comment || ! Reviews::is_guest_comment( $comment ) ) {
			return;
		}

		add_meta_box(
			'rh-guest-comment',
			__( 'Guest review', 'rentbyhosting' ),
			array( __CLASS__, 'render_meta_box' ),
			'comment',
			'normal'
		);
	}

	/**
	 * Render the rating field.
	 *
	 * @param \WP_Comment $comment Comment.
	 */
	public static function render_meta_box( $comment ): void {
		$rating = (int) Reviews::rating( (int) $comment->comment_ID );
		$unit   = Reviews::unit_for_comment( $comment );
		wp_nonce_field( 'rh_guest_comment', 'rh_guest_comment_nonce' );
		if ( $unit ) {
			echo '<p>' . esc_html( (string) $unit['title'] ) . '</p>';
		}
		echo '<p><label for="rh-comment-rating">' . esc_html__( 'Rating', 'rentbyhosting' ) . '</label><br />';
		echo '<select id="rh-comment-rating" name="rh_comment_rating">';
		echo '<option value="0"' . selected( $rating, 0, false ) . '>' . esc_html__( 'No rating', 'rentbyhosting' ) . '</option>';
		for ( $i = 5; $i >= 1; $i-- ) {
			echo '<option value="' . (int) $i . '"' . selected( $rating, $i, false ) . '>' . esc_html( (string) $i ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * Save the rating from the Edit Comment screen.
	 *
	 * @param int $comment_id Comment ID.
	 */
	public static function save_rating( int $comment_id ): void {
		if ( ! current_user_can( 'edit_comment', $comment_id ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['rh_guest_comment_nonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, 'rh_guest_comment' ) ) {
			return;
		}

		$rating = isset( $_POST['rh_comment_rating'] ) ? (int) $_POST['rh_comment_rating'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$rating = max( 0, min( 5, $rating ) );
		if ( $rating > 0 ) {
			update_comment_meta( $comment_id, '_rh_rating', $rating );
		} else {
			delete_comment_meta( $comment_id, '_rh_rating' );
		}
	}
}
