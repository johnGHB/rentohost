<?php
/**
 * Guest comment and review submissions.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\PostTypes\CondoUnit;

/**
 * Class Comments
 */
class Comments {

	/**
	 * Guest reviews carried over from the previous booking plugin, keyed by comment ID with their GMT date.
	 */
	private const LEGACY_REVIEWS = array(
		253 => '2025-07-16 13:43:56',
		254 => '2025-07-10 15:39:07',
		255 => '2025-07-05 15:42:05',
		170 => '2025-07-04 18:39:51',
		168 => '2025-07-04 18:32:56',
		171 => '2025-06-30 18:41:46',
		172 => '2025-06-27 18:42:50',
		256 => '2025-06-23 15:43:52',
		173 => '2025-06-20 18:48:10',
	);

	/**
	 * Register request handling.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'migrate_legacy_reviews' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
		add_filter( 'comments_open', array( __CLASS__, 'allow_unit_comments' ), 10, 2 );
	}

	/**
	 * Keep comments open on published condo units.
	 *
	 * @param bool $open    Whether comments are open.
	 * @param int  $post_id Post ID.
	 * @return bool
	 */
	public static function allow_unit_comments( $open, $post_id ): bool {
		$post = get_post( (int) $post_id );
		if ( $post && CondoUnit::SLUG === $post->post_type && 'publish' === $post->post_status ) {
			return true;
		}
		return (bool) $open;
	}

	/**
	 * Render the comments shortcode.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'count' => 0,
				'id'    => 0,
				'title' => '',
				'form'  => 'yes',
			),
			is_array( $atts ) ? $atts : array(),
			'rbh_reviews'
		);

		if ( in_array( strtolower( trim( (string) $atts['form'] ) ), array( 'no', 'false', '0', 'off' ), true ) ) {
			return Reviews::render( $atts );
		}

		Assets::enqueue();

		$unit_id  = max( 0, (int) $atts['id'] );
		$title    = sanitize_text_field( (string) $atts['title'] );
		$units    = self::unit_choices();
		$guest    = Accounts::current_profile();
		$notice   = self::notice();
		$limit    = max( 0, (int) $atts['count'] );
		$reviews  = Reviews::query(
			array(
				'count'   => $unit_id ? $limit : 0,
				'unit_id' => $unit_id,
			)
		);
		$filters  = $unit_id ? array() : self::filter_choices( $units, $reviews );
		if ( ! $filters && $limit ) {
			$reviews = array_slice( $reviews, 0, $limit );
		}
		$page_url = is_singular() ? (string) get_permalink() : home_url( '/' );

		ob_start();
		include RENTBYHOSTING_PATH . 'templates/comments.php';
		return (string) ob_get_clean();
	}

	/**
	 * Process a guest comment submission.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_comment_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['rh_comment_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( 'submit' !== $action ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['rh_comment_nonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, 'rh_comment' ) ) {
			self::redirect( 'session' );
		}

		$honeypot = sanitize_text_field( wp_unslash( $_POST['rh_comment_website'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' !== $honeypot ) {
			self::redirect( 'posted' );
		}

		$units   = self::unit_choices();
		$unit_id = isset( $_POST['rh_unit_id'] ) ? (int) $_POST['rh_unit_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $units ) {
			if ( ! isset( $units[ $unit_id ] ) ) {
				self::redirect( 'unit' );
			}
			$post_id = $unit_id;
		} else {
			$post_id = is_singular() ? (int) get_the_ID() : 0;
		}

		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			self::redirect( 'unit' );
		}

		$guest = Accounts::current_profile();
		if ( $guest ) {
			$author = (string) $guest['name'];
			$email  = (string) $guest['email'];
		} else {
			$author = sanitize_text_field( wp_unslash( $_POST['rh_comment_name'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$email  = sanitize_email( wp_unslash( $_POST['rh_comment_email'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		$content = sanitize_textarea_field( wp_unslash( $_POST['rh_comment_content'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$rating  = isset( $_POST['rh_comment_rating'] ) ? (int) $_POST['rh_comment_rating'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$rating  = max( 0, min( 5, $rating ) );

		if ( '' === $author || ! is_email( $email ) ) {
			self::redirect( 'identity' );
		}
		if ( '' === $content ) {
			self::redirect( 'content' );
		}

		$comment_id = wp_new_comment(
			array(
				'comment_post_ID'      => $post_id,
				'comment_author'       => $author,
				'comment_author_email' => $email,
				'comment_content'      => $content,
				'comment_type'         => 'comment',
				'comment_parent'       => 0,
				'user_id'              => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $comment_id ) || ! $comment_id ) {
			self::redirect( 'failed' );
		}

		add_comment_meta( (int) $comment_id, '_rh_guest_comment', 1, true );
		if ( isset( $units[ $post_id ] ) ) {
			add_comment_meta( (int) $comment_id, '_rh_unit_id', $post_id, true );
		}
		if ( $rating > 0 ) {
			add_comment_meta( (int) $comment_id, '_rh_rating', $rating, true );
		}

		$comment = get_comment( (int) $comment_id );
		$pending = $comment && '1' !== (string) $comment->comment_approved;
		self::redirect( $pending ? 'pending' : 'posted' );
	}

	/**
	 * Store the carried-over reviews once, in the same form as comments sent through this form, with a 5 star rating.
	 */
	public static function migrate_legacy_reviews(): void {
		global $wpdb;

		if ( get_option( 'rh_legacy_reviews_migrated' ) ) {
			return;
		}

		$units   = self::unit_choices();
		$pending = false;
		foreach ( self::LEGACY_REVIEWS as $id => $date_gmt ) {
			$comment = get_comment( $id );
			if ( ! $comment instanceof \WP_Comment || $date_gmt !== (string) $comment->comment_date_gmt || get_comment_meta( $id, '_rh_guest_comment', true ) ) {
				continue;
			}

			$unit    = Reviews::unit_for_comment( $comment );
			$unit_id = $unit ? (int) $unit['id'] : 0;
			if ( ! isset( $units[ $unit_id ] ) ) {
				$pending = true;
				continue;
			}

			$old_post = (int) $comment->comment_post_ID;
			$content  = (string) preg_replace( '#<br\s*/?>|</p>#i', "\n", (string) $comment->comment_content );
			$saved    = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->comments,
				array(
					'comment_post_ID'    => $unit_id,
					'comment_author'     => sanitize_text_field( (string) $comment->comment_author ),
					'comment_author_url' => '',
					'comment_content'    => sanitize_textarea_field( $content ),
					'comment_type'       => 'comment',
					'comment_parent'     => 0,
				),
				array( 'comment_ID' => $id )
			);
			if ( false === $saved ) {
				$pending = true;
				continue;
			}
			clean_comment_cache( $id );

			if ( $old_post !== $unit_id ) {
				$replies = get_comments(
					array(
						'parent' => $id,
						'status' => 'all',
						'fields' => 'ids',
					)
				);
				if ( $replies ) {
					$wpdb->update( $wpdb->comments, array( 'comment_post_ID' => $unit_id ), array( 'comment_parent' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					clean_comment_cache( $replies );
				}
				wp_update_comment_count( $old_post );
			}
			wp_update_comment_count( $unit_id );

			update_comment_meta( $id, '_rh_unit_id', $unit_id );
			update_comment_meta( $id, '_rh_rating', 5 );
			update_comment_meta( $id, '_rh_guest_comment', 1 );
		}

		if ( ! $pending ) {
			update_option( 'rh_legacy_reviews_migrated', 1 );
		}
	}

	/**
	 * Published condo units for the comment form.
	 *
	 * @return array<int, string>
	 */
	public static function unit_choices(): array {
		$choices = array();
		foreach ( CondoUnit::query_published() as $unit ) {
			$choices[ (int) $unit->ID ] = CondoUnit::title_line( (int) $unit->ID );
		}
		return $choices;
	}

	/**
	 * Condo units offered by the review filter, or none when filtering is not useful.
	 *
	 * @param array<int, string>               $units   Published condo units.
	 * @param array<int, array<string, mixed>> $reviews Approved reviews.
	 * @return array<string, string>
	 */
	private static function filter_choices( array $units, array $reviews ): array {
		if ( ! $reviews ) {
			return array();
		}
		$choices = array();
		foreach ( $units as $id => $label ) {
			$choices[ (string) $id ] = (string) $label;
		}
		foreach ( $reviews as $review ) {
			$key = Reviews::filter_key( $review );
			if ( '' !== $key && ! isset( $choices[ $key ] ) ) {
				$choices[ $key ] = (string) $review['unit_title'];
			}
		}
		return count( $choices ) > 1 ? $choices : array();
	}

	/**
	 * Notice after a comment submission.
	 *
	 * @return array{type:string,text:string}|null
	 */
	public static function notice(): ?array {
		$code = isset( $_GET['rh_comment'] ) ? sanitize_key( wp_unslash( $_GET['rh_comment'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map  = array(
			'session'  => array( 'error', __( 'Session expired. Please try again.', 'rentbyhosting' ) ),
			'unit'     => array( 'error', __( 'Choose the condo unit for this comment.', 'rentbyhosting' ) ),
			'identity' => array( 'error', __( 'Enter your name and a valid email.', 'rentbyhosting' ) ),
			'content'  => array( 'error', __( 'Enter a comment or review.', 'rentbyhosting' ) ),
			'failed'   => array( 'error', __( 'Could not save the comment. Please try again.', 'rentbyhosting' ) ),
			'pending'  => array( 'ok', __( 'Thank you. Your comment is awaiting approval.', 'rentbyhosting' ) ),
			'posted'   => array( 'ok', __( 'Thank you. Your comment has been posted.', 'rentbyhosting' ) ),
		);

		if ( ! isset( $map[ $code ] ) ) {
			return null;
		}

		return array(
			'type' => $map[ $code ][0],
			'text' => $map[ $code ][1],
		);
	}

	/**
	 * Redirect back to the comments page.
	 *
	 * @param string $code Notice code.
	 */
	private static function redirect( string $code ): void {
		$url = wp_get_referer();
		if ( ! $url ) {
			$url = is_singular() ? (string) get_permalink() : home_url( '/' );
		}
		$url = remove_query_arg( 'rh_comment', $url );
		$url = add_query_arg( 'rh_comment', $code, $url );
		wp_safe_redirect( $url );
		exit;
	}
}
