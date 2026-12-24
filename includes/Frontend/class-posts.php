<?php
/**
 * Front-end WordPress posts create and show shortcodes.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class Posts
 */
class Posts {

	/**
	 * Register request handling.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Render the create-post shortcode.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_create( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'count'    => 0,
				'category' => '',
				'title'    => '',
			),
			is_array( $atts ) ? $atts : array(),
			'rentbyhosting_posts'
		);

		Assets::enqueue();

		$title      = sanitize_text_field( (string) $atts['title'] );
		$category   = sanitize_title( (string) $atts['category'] );
		$guest      = Accounts::current_profile();
		$notice     = self::notice();
		$categories = self::category_choices();
		$posts      = self::query(
			array(
				'count'    => max( 0, (int) $atts['count'] ),
				'category' => $category,
			)
		);
		$page_url   = is_singular() ? (string) get_permalink() : home_url( '/' );
		$can_publish = is_user_logged_in() && current_user_can( 'publish_posts' );

		ob_start();
		include RENTBYHOSTING_PATH . 'templates/posts.php';
		return (string) ob_get_clean();
	}

	/**
	 * Render the show-posts shortcode.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_show( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'count'    => 0,
				'id'       => 0,
				'category' => '',
				'title'    => '',
			),
			is_array( $atts ) ? $atts : array(),
			'rentbyhosting_postshow'
		);

		Assets::enqueue();

		$posts = self::query(
			array(
				'count'    => max( 0, (int) $atts['count'] ),
				'id'       => max( 0, (int) $atts['id'] ),
				'category' => sanitize_title( (string) $atts['category'] ),
			)
		);
		$title = sanitize_text_field( (string) $atts['title'] );

		ob_start();
		include RENTBYHOSTING_PATH . 'templates/postshow.php';
		return (string) ob_get_clean();
	}

	/**
	 * Published WordPress posts for display.
	 *
	 * @param array{count?:int,id?:int,category?:string} $args Query args.
	 * @return array<int, array<string, mixed>>
	 */
	public static function query( array $args = array() ): array {
		$count    = max( 0, (int) ( $args['count'] ?? 0 ) );
		$post_id  = max( 0, (int) ( $args['id'] ?? 0 ) );
		$category = sanitize_title( (string) ( $args['category'] ?? '' ) );

		$query = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => $count ? $count : -1,
			'orderby'             => 'date',
			'order'               => 'DESC',
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
		);
		if ( $post_id ) {
			$query['p'] = $post_id;
		}
		if ( '' !== $category ) {
			$query['category_name'] = $category;
		}

		$items = array();
		foreach ( get_posts( $query ) as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$item = self::normalize( $post );
			if ( $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * Convert a published post into a display row.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>|null
	 */
	public static function normalize( \WP_Post $post ): ?array {
		if ( 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		$title = trim( (string) get_the_title( $post ) );
		if ( '' === $title ) {
			$title = __( 'Untitled', 'rentbyhosting' );
		}

		$excerpt = trim( (string) $post->post_excerpt );
		if ( '' === $excerpt ) {
			$excerpt = wp_trim_words( wp_strip_all_tags( (string) $post->post_content ), 40 );
		}

		$categories = array();
		foreach ( (array) get_the_category( (int) $post->ID ) as $category ) {
			if ( $category instanceof \WP_Term ) {
				$categories[] = array(
					'name' => (string) $category->name,
					'url'  => (string) get_category_link( $category ),
				);
			}
		}

		return array(
			'id'         => (int) $post->ID,
			'title'      => $title,
			'url'        => (string) get_permalink( $post ),
			'excerpt'    => $excerpt,
			'content'    => (string) $post->post_content,
			'date'       => (string) $post->post_date,
			'date_gmt'   => (string) $post->post_date_gmt,
			'author'     => self::author_name( $post ),
			'author_url' => self::author_url( $post ),
			'categories' => $categories,
			'image'      => (string) get_the_post_thumbnail_url( $post, 'large' ),
		);
	}

	/**
	 * Process a front-end post submission.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_post_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['rh_post_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( 'submit' !== $action ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['rh_post_nonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, 'rh_post' ) ) {
			self::redirect( 'session' );
		}

		$honeypot = sanitize_text_field( wp_unslash( $_POST['rh_post_website'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' !== $honeypot ) {
			self::redirect( 'posted' );
		}

		$guest = Accounts::current_profile();
		if ( $guest ) {
			$author = (string) $guest['name'];
			$email  = (string) $guest['email'];
		} else {
			$author = sanitize_text_field( wp_unslash( $_POST['rh_post_name'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$email  = sanitize_email( wp_unslash( $_POST['rh_post_email'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		$title    = sanitize_text_field( wp_unslash( $_POST['rh_post_title'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$content  = sanitize_textarea_field( wp_unslash( $_POST['rh_post_content'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$category = isset( $_POST['rh_post_category'] ) ? (int) $_POST['rh_post_category'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $author || ! is_email( $email ) ) {
			self::redirect( 'identity' );
		}
		if ( '' === $title ) {
			self::redirect( 'title' );
		}
		if ( '' === $content ) {
			self::redirect( 'content' );
		}

		$categories = self::category_choices();
		if ( $category && ! isset( $categories[ $category ] ) ) {
			self::redirect( 'category' );
		}

		$can_publish = is_user_logged_in() && current_user_can( 'publish_posts' );
		$post_id     = wp_insert_post(
			array(
				'post_title'    => $title,
				'post_content'  => $content,
				'post_status'   => $can_publish ? 'publish' : 'pending',
				'post_type'     => 'post',
				'post_author'   => get_current_user_id(),
				'post_category' => $category ? array( $category ) : array(),
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			self::redirect( 'failed' );
		}

		update_post_meta( (int) $post_id, '_rh_guest_post', 1 );
		update_post_meta( (int) $post_id, '_rh_guest_author', $author );
		update_post_meta( (int) $post_id, '_rh_guest_email', $email );

		self::redirect( $can_publish ? 'posted' : 'pending' );
	}

	/**
	 * Category choices for the create form.
	 *
	 * @return array<int, string>
	 */
	public static function category_choices(): array {
		$choices = array();
		$terms   = get_categories(
			array(
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		foreach ( (array) $terms as $term ) {
			if ( $term instanceof \WP_Term ) {
				$choices[ (int) $term->term_id ] = (string) $term->name;
			}
		}
		return $choices;
	}

	/**
	 * Date label matching the posts page.
	 *
	 * @param string $date MySQL datetime.
	 * @return string
	 */
	public static function format_date( string $date ): string {
		$timestamp = strtotime( $date );
		if ( ! $timestamp ) {
			return '';
		}
		return date_i18n( 'm/d/Y', $timestamp );
	}

	/**
	 * Notice after a post submission.
	 *
	 * @return array{type:string,text:string}|null
	 */
	public static function notice(): ?array {
		$code = isset( $_GET['rh_post'] ) ? sanitize_key( wp_unslash( $_GET['rh_post'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map  = array(
			'session'  => array( 'error', __( 'Session expired. Please try again.', 'rentbyhosting' ) ),
			'identity' => array( 'error', __( 'Enter your name and a valid email.', 'rentbyhosting' ) ),
			'title'    => array( 'error', __( 'Enter a post title.', 'rentbyhosting' ) ),
			'content'  => array( 'error', __( 'Enter the post content.', 'rentbyhosting' ) ),
			'category' => array( 'error', __( 'Choose a valid category.', 'rentbyhosting' ) ),
			'failed'   => array( 'error', __( 'Could not save the post. Please try again.', 'rentbyhosting' ) ),
			'pending'  => array( 'ok', __( 'Thank you. Your post is awaiting approval in the WordPress Posts list.', 'rentbyhosting' ) ),
			'posted'   => array( 'ok', __( 'Thank you. Your post has been published.', 'rentbyhosting' ) ),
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
	 * Display name for a post author.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function author_name( \WP_Post $post ): string {
		$guest = trim( (string) get_post_meta( (int) $post->ID, '_rh_guest_author', true ) );
		if ( '' !== $guest ) {
			return $guest;
		}
		$name = trim( (string) get_the_author_meta( 'display_name', (int) $post->post_author ) );
		return '' !== $name ? $name : __( 'Guest', 'rentbyhosting' );
	}

	/**
	 * Author archive URL when the post has a WordPress author.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function author_url( \WP_Post $post ): string {
		if ( (int) $post->post_author <= 0 ) {
			return '';
		}
		return (string) get_author_posts_url( (int) $post->post_author );
	}

	/**
	 * Redirect back to the posts page.
	 *
	 * @param string $code Notice code.
	 */
	private static function redirect( string $code ): void {
		$url = wp_get_referer();
		if ( ! $url ) {
			$url = is_singular() ? (string) get_permalink() : home_url( '/' );
		}
		$url = remove_query_arg( 'rh_post', $url );
		$url = add_query_arg( 'rh_post', $code, $url );
		wp_safe_redirect( $url );
		exit;
	}
}
