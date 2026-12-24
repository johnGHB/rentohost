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
	 * Register request handling.
	 */
	public static function register(): void {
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
			),
			is_array( $atts ) ? $atts : array(),
			'rentbyhosting_comments'
		);

		Assets::enqueue();

		$unit_id  = max( 0, (int) $atts['id'] );
		$title    = sanitize_text_field( (string) $atts['title'] );
		$units    = self::unit_choices();
		$guest    = Accounts::current_profile();
		$notice   = self::notice();
		$reviews  = Reviews::query(
			array(
				'count'   => max( 0, (int) $atts['count'] ),
				'unit_id' => $unit_id,
			)
		);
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
