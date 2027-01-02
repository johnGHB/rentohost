<?php
/**
 * Guest and admin message board.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Messages\Store;

/**
 * Class Messages
 */
class Messages {

	/**
	 * Register the Messages page and form handling.
	 */
	public static function register(): void {
		add_action( 'wp', array( __CLASS__, 'keep_public' ), -100 );
		add_action( 'template_redirect', array( __CLASS__, 'keep_public' ), -100 );
		add_action( 'template_redirect', array( __CLASS__, 'keep_public' ), 0 );
		add_filter( 'wp_redirect', array( __CLASS__, 'keep_messages_redirect' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'mark_viewed_read' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
		add_filter( 'the_content', array( __CLASS__, 'replace_messages_page' ) );
		add_action( 'delete_user', array( __CLASS__, 'delete_guest_conversation' ), 10, 1 );
		add_action( 'wp_login', array( __CLASS__, 'start_login_thread' ), 10, 2 );
		add_action( 'wp_logout', array( __CLASS__, 'discard_empty_threads' ), 10, 1 );
		add_action( 'rh_expire_holds', array( __CLASS__, 'delete_old_threads' ) );
	}

	/**
	 * Prepare Messages after login: create a thread only when none exist, then focus the latest.
	 *
	 * @param string        $user_login Username.
	 * @param \WP_User|null $user       Logged-in user.
	 */
	public static function start_login_thread( $user_login, $user = null ): void {
		unset( $user_login );
		if ( ! $user instanceof \WP_User ) {
			return;
		}

		$user_id  = (int) $user->ID;
		$is_admin = user_can( $user, 'manage_options' );
		if ( ! $is_admin ) {
			Store::delete_empty_threads( $user_id );
			Store::ensure_guest_thread( $user_id, self::user_display_name( $user_id ) );
		}

		$threads = Store::threads( $user_id, $is_admin );
		if ( $threads ) {
			update_user_meta( $user_id, 'rh_last_message_thread', (int) $threads[0]['id'] );
		}
	}

	/**
	 * Keep the Messages page reachable for logged-out visitors, guests, and administrators.
	 */
	public static function keep_public(): void {
		if ( ! self::is_messages_request() ) {
			return;
		}
		self::remove_foreign_redirects( 'wp' );
		self::remove_foreign_redirects( 'template_redirect' );
	}

	/**
	 * Stop a Messages request from being sent back to the homepage.
	 *
	 * @param string $location Redirect URL.
	 */
	public static function keep_messages_redirect( $location ): string {
		$location = (string) $location;
		if ( ! self::is_messages_request() || self::is_messages_location( $location ) ) {
			return $location;
		}
		return NavMenu::messages_url();
	}

	/**
	 * Whether a URL stays on the Messages page.
	 *
	 * @param string $location Redirect URL.
	 */
	private static function is_messages_location( string $location ): bool {
		$path = strtolower( trim( (string) wp_parse_url( $location, PHP_URL_PATH ), '/' ) );
		if ( in_array( $path, array( 'messages', 'getmycode' ), true ) ) {
			return true;
		}
		$page = strtolower( trim( (string) wp_parse_url( NavMenu::messages_url(), PHP_URL_PATH ), '/' ) );
		return '' !== $page && $path === $page;
	}

	/**
	 * Remove a non-admin user's conversation when the account is deleted.
	 *
	 * @param int $user_id Deleted user ID.
	 */
	public static function delete_guest_conversation( $user_id ): void {
		$user_id = (int) $user_id;
		$user    = get_userdata( $user_id );
		if ( $user_id <= 0 || ( $user && user_can( $user, 'manage_options' ) ) ) {
			return;
		}
		Store::delete_guest_conversation( $user_id );
	}

	/**
	 * Drop blank Messages threads when an administrator or guest logs out.
	 *
	 * @param int $user_id Logged-out user ID.
	 */
	public static function discard_empty_threads( $user_id = 0 ): void {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			$user_id = get_current_user_id();
		}
		if ( $user_id <= 0 ) {
			return;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			Store::delete_empty_threads();
			return;
		}
		Store::delete_empty_threads( $user_id );
	}

	/**
	 * Allowed ages before a Messages thread is deleted.
	 *
	 * @return array<string, string>
	 */
	public static function thread_retention_choices(): array {
		return array(
			'1w' => __( '1 week', 'rentbyhosting' ),
			'2w' => __( '2 weeks', 'rentbyhosting' ),
			'1m' => __( '1 month', 'rentbyhosting' ),
			'3m' => __( '3 months', 'rentbyhosting' ),
			'6m' => __( '6 months', 'rentbyhosting' ),
			'1y' => __( '1 year', 'rentbyhosting' ),
			'2y' => __( '2 years', 'rentbyhosting' ),
			'5y' => __( '5 years', 'rentbyhosting' ),
		);
	}

	/**
	 * Keep a thread retention value inside the allowed choices.
	 *
	 * @param string $value Posted value.
	 */
	public static function sanitize_thread_retention( string $value ): string {
		$value = sanitize_key( $value );
		return isset( self::thread_retention_choices()[ $value ] ) ? $value : '1y';
	}

	/**
	 * Delete threads for every user that were started before the retention period.
	 */
	public static function delete_old_threads(): void {
		$period = self::sanitize_thread_retention( (string) \RentByHosting\Settings::get( 'message_thread_retention', '1y' ) );
		$modify = array(
			'1w' => '-1 week',
			'2w' => '-2 weeks',
			'1m' => '-1 month',
			'3m' => '-3 months',
			'6m' => '-6 months',
			'1y' => '-1 year',
			'2y' => '-2 years',
			'5y' => '-5 years',
		);
		$cutoff = ( new \DateTimeImmutable( current_time( 'mysql' ), wp_timezone() ) )->modify( $modify[ $period ] );
		Store::delete_threads_before( $cutoff->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * Render the message board shortcode.
	 *
	 * @return string
	 */
	public static function render(): string {
		Assets::enqueue();
		wp_enqueue_script( 'rh-messages', RENTBYHOSTING_URL . 'assets/js/frontend-messages.js', array(), RENTBYHOSTING_VERSION, true );

		$logged_in      = is_user_logged_in();
		$is_admin       = $logged_in && current_user_can( 'manage_options' );
		$threads        = array();
		$selected       = null;
		$messages       = array();
		$notice         = self::notice();
		$page_url       = self::page_url();
		$login_url      = Accounts::page_url();
		$viewer_id      = get_current_user_id();
		$search_query   = '';
		$search_results = array();

		if ( $logged_in ) {
			if ( ! $is_admin ) {
				$profile = Accounts::current_profile();
				Store::ensure_guest_thread( $viewer_id, (string) ( $profile['name'] ?? '' ) );
			}
			$threads  = Store::threads( $viewer_id, $is_admin );
			$selected = self::selected_thread( $threads, $viewer_id, $is_admin );
			if ( $is_admin ) {
				$search_query = isset( $_GET['rh_guest_search'] ) ? sanitize_text_field( wp_unslash( $_GET['rh_guest_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( '' !== $search_query ) {
					$search_results = self::search_guests( $search_query );
				}
				wp_localize_script(
					'rh-messages',
					'rhMessages',
					array(
						'rest'    => esc_url_raw( rest_url( 'rentbyhosting/v1/message-guests' ) ),
						'nonce'   => wp_create_nonce( 'wp_rest' ),
						'pageUrl' => $page_url,
						'empty'   => __( 'No matching users or guests.', 'rentbyhosting' ),
						'error'   => __( 'Search could not be completed.', 'rentbyhosting' ),
					)
				);
			}
			if ( $selected ) {
				Store::mark_read( (int) $selected['id'], $is_admin );
				update_user_meta( $viewer_id, 'rh_last_message_thread', (int) $selected['id'] );
				$selected['unread'] = false;
				$messages           = Store::messages( (int) $selected['id'] );
				foreach ( $threads as $index => $thread ) {
					if ( (int) $thread['id'] === (int) $selected['id'] ) {
						$threads[ $index ]['unread'] = false;
					}
				}
			}
			foreach ( $threads as $index => $thread ) {
				if ( ! isset( $threads[ $index ]['unread'] ) ) {
					$threads[ $index ]['unread'] = Store::is_unread( $thread, $is_admin );
				}
				$threads[ $index ]['name'] = self::thread_name( $thread );
			}
			if ( $selected ) {
				$selected['name'] = self::thread_name( $selected );
			}
		}

		ob_start();
		include RENTBYHOSTING_PATH . 'templates/messages.php';
		return (string) ob_get_clean();
	}

	/**
	 * Show the board on the Messages page when the shortcode is not already there.
	 *
	 * @param string $content Page content.
	 */
	public static function replace_messages_page( $content ): string {
		if ( ! is_singular( 'page' ) || ! in_the_loop() || ! is_main_query() || ! self::is_messages_page() ) {
			return (string) $content;
		}
		if ( has_shortcode( (string) $content, 'rbh_messages' ) ) {
			return (string) $content;
		}
		return self::render();
	}

	/**
	 * Whether the current page is the Messages page.
	 */
	public static function is_messages_page(): bool {
		if ( ! is_singular( 'page' ) ) {
			return false;
		}
		$post = get_post();
		if ( ! $post ) {
			return false;
		}
		$title = strtolower( trim( (string) $post->post_title ) );
		$slug  = strtolower( (string) $post->post_name );
		return 'messages' === $title || 'messages' === $slug || 'getmycode' === $slug;
	}

	/**
	 * Whether the current request is for the Messages page.
	 */
	public static function is_messages_request(): bool {
		if ( self::is_messages_page() ) {
			return true;
		}
		$path = strtolower( trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return in_array( $path, array( 'messages', 'getmycode' ), true );
	}

	/**
	 * Drop third-party login redirects on the public Messages page.
	 *
	 * @param string $hook Hook name.
	 */
	private static function remove_foreign_redirects( string $hook ): void {
		global $wp_filter;

		if ( empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof \WP_Hook ) {
			return;
		}

		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( self::is_allowed_callback( $callback['function'] ?? null ) ) {
					continue;
				}
				remove_action( $hook, $callback['function'], (int) $priority );
			}
		}
	}

	/**
	 * Whether a hook callback belongs to WordPress or this plugin.
	 *
	 * @param mixed $function Callback.
	 */
	private static function is_allowed_callback( $function ): bool {
		if ( is_string( $function ) ) {
			return 0 === strpos( $function, 'wp_' ) || 0 === strpos( $function, 'redirect_' ) || 0 === strpos( $function, 'rest_' ) || 0 === strpos( $function, '_wp_' );
		}
		if ( is_array( $function ) && isset( $function[0] ) ) {
			$class = is_object( $function[0] ) ? get_class( $function[0] ) : (string) $function[0];
			return 0 === strpos( $class, 'WP_' ) || 0 === strpos( $class, 'RentByHosting\\' );
		}
		return false;
	}

	/**
	 * Mark the open conversation read before the header menu is rendered.
	 */
	public static function mark_viewed_read(): void {
		if ( ! is_user_logged_in() || ! self::is_messages_request() ) {
			return;
		}

		$is_admin  = current_user_can( 'manage_options' );
		$viewer_id = get_current_user_id();
		if ( ! $is_admin ) {
			$profile = Accounts::current_profile();
			Store::ensure_guest_thread( $viewer_id, (string) ( $profile['name'] ?? '' ) );
		}

		$selected = self::selected_thread( Store::threads( $viewer_id, $is_admin ), $viewer_id, $is_admin );
		if ( ! $selected ) {
			return;
		}

		Store::mark_read( (int) $selected['id'], $is_admin );
		update_user_meta( $viewer_id, 'rh_last_message_thread', (int) $selected['id'] );
	}

	/**
	 * Whether the current viewer still has unread messages.
	 */
	public static function rest_unread(): \WP_REST_Response {
		$is_admin = current_user_can( 'manage_options' );
		return rest_ensure_response(
			array(
				'unread' => Store::has_unread( get_current_user_id(), $is_admin ),
			)
		);
	}

	/**
	 * Send a message or attachment.
	 */
	public static function handle(): void {
		self::start_guest_thread();
		self::start_new_thread();

		if ( empty( $_POST['rh_message_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		if ( 'send' !== sanitize_key( wp_unslash( $_POST['rh_message_action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		if ( ! is_user_logged_in() ) {
			self::redirect( 0, 'login' );
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['rh_message_nonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, 'rh_message' ) ) {
			self::redirect( 0, 'session' );
		}

		$is_admin  = current_user_can( 'manage_options' );
		$viewer_id = get_current_user_id();
		$thread_id = isset( $_POST['rh_thread_id'] ) ? (int) $_POST['rh_thread_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$thread    = Store::thread( $thread_id );
		if ( ! $thread || ! self::can_view( $thread, $viewer_id, $is_admin ) ) {
			self::redirect( 0, 'thread' );
		}

		$body = sanitize_textarea_field( wp_unslash( $_POST['rh_message_body'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$file = self::handle_upload();
		if ( is_wp_error( $file ) ) {
			self::redirect( $thread_id, 'file' );
		}

		$attachment_id   = (int) ( $file['id'] ?? 0 );
		$attachment_type = (string) ( $file['type'] ?? '' );
		if ( '' === $body && $attachment_id <= 0 ) {
			self::redirect( $thread_id, 'empty' );
		}

		$role = $is_admin ? 'admin' : 'guest';
		$id   = Store::add_message( $thread_id, $viewer_id, $role, $body, $attachment_id, $attachment_type );
		if ( $id <= 0 ) {
			self::redirect( $thread_id, 'failed' );
		}

		self::redirect( $thread_id, '' );
	}

	/**
	 * Guest accounts matching an administrator search.
	 *
	 * @param string $query Search text.
	 * @return array<int, array{id:int,name:string,email:string}>
	 */
	public static function search_guests( string $query ): array {
		$query = trim( $query );
		if ( '' === $query ) {
			return array();
		}

		$found = array();
		$users = array_merge(
			get_users(
				array(
					'search'         => '*' . $query . '*',
					'search_columns' => array( 'user_login', 'user_nicename', 'user_email', 'display_name' ),
					'number'         => 40,
					'orderby'        => 'display_name',
					'order'          => 'ASC',
				)
			),
			get_users(
				array(
					'number'     => 40,
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						'relation' => 'OR',
						array(
							'key'     => 'first_name',
							'value'   => $query,
							'compare' => 'LIKE',
						),
						array(
							'key'     => 'last_name',
							'value'   => $query,
							'compare' => 'LIKE',
						),
					),
				)
			)
		);

		foreach ( Store::threads( 0, true ) as $thread ) {
			$name = (string) ( $thread['guest_name'] ?? '' );
			if ( '' !== $name && false !== stripos( $name, $query ) ) {
				$user = get_userdata( (int) ( $thread['guest_user_id'] ?? 0 ) );
				if ( $user ) {
					$users[] = $user;
				}
			}
		}

		foreach ( $users as $user ) {
			$id = (int) $user->ID;
			if ( isset( $found[ $id ] ) || ! self::is_message_guest( $id ) ) {
				continue;
			}
			$found[ $id ] = array(
				'id'    => $id,
				'name'  => self::user_display_name( $id ),
				'email' => (string) $user->user_email,
			);
			if ( count( $found ) >= 20 ) {
				break;
			}
		}

		return array_values( $found );
	}

	/**
	 * REST search used by the administrator guest box.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_search_guests( \WP_REST_Request $request ) {
		$guests = array();
		foreach ( self::search_guests( sanitize_text_field( (string) $request->get_param( 'q' ) ) ) as $guest ) {
			$guest['nonce'] = wp_create_nonce( 'rh_start_guest_' . (int) $guest['id'] );
			$guests[]       = $guest;
		}
		return rest_ensure_response( array( 'guests' => $guests ) );
	}

	/**
	 * Link that opens or creates a guest conversation.
	 *
	 * @param int $guest_id Guest user ID.
	 */
	public static function start_url( int $guest_id ): string {
		return wp_nonce_url(
			add_query_arg( 'rh_guest', $guest_id, self::page_url() ),
			'rh_start_guest_' . $guest_id
		);
	}

	/**
	 * Date and time label for a stored message.
	 *
	 * @param string $datetime MySQL datetime.
	 */
	public static function format_datetime( string $datetime ): string {
		$timestamp = strtotime( $datetime );
		if ( ! $timestamp ) {
			return '';
		}
		return date_i18n( 'm/d/Y g:i A', $timestamp );
	}

	/**
	 * Date label for the thread list.
	 *
	 * @param string $datetime MySQL datetime.
	 */
	public static function format_date( string $datetime ): string {
		$timestamp = strtotime( $datetime );
		if ( ! $timestamp ) {
			return '';
		}
		return date_i18n( 'm/d/Y', $timestamp );
	}

	/**
	 * Public URL of the Messages page.
	 */
	public static function page_url(): string {
		if ( is_singular() ) {
			return (string) get_permalink();
		}
		return home_url( '/' );
	}

	/**
	 * Choose the thread shown on the right.
	 *
	 * @param array<int, array<string, mixed>> $threads  Visible threads.
	 * @param int                              $user_id  Viewer ID.
	 * @param bool                             $is_admin Whether the viewer is an administrator.
	 * @return array<string, mixed>|null
	 */
	private static function selected_thread( array $threads, int $user_id, bool $is_admin ): ?array {
		if ( ! $threads ) {
			return null;
		}

		$requested = isset( $_GET['rh_thread'] ) ? (int) $_GET['rh_thread'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$last      = (int) get_user_meta( $user_id, 'rh_last_message_thread', true );
		$wanted    = $requested > 0 ? $requested : $last;

		foreach ( $threads as $thread ) {
			if ( (int) $thread['id'] === $wanted && self::can_view( $thread, $user_id, $is_admin ) ) {
				return $thread;
			}
		}

		return $threads[0];
	}

	/**
	 * Open or create the selected guest thread for an administrator.
	 */
	private static function start_guest_thread(): void {
		if ( ! isset( $_GET['rh_guest'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			self::redirect( 0, 'thread' );
		}

		$guest_id = (int) $_GET['rh_guest']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce    = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! wp_verify_nonce( $nonce, 'rh_start_guest_' . $guest_id ) ) {
			self::redirect( 0, 'session' );
		}
		if ( ! self::is_message_guest( $guest_id ) ) {
			self::redirect( 0, 'thread' );
		}

		$thread = Store::ensure_guest_thread( $guest_id, self::user_display_name( $guest_id ) );
		if ( ! $thread ) {
			self::redirect( 0, 'failed' );
		}

		self::redirect( (int) $thread['id'], '' );
	}

	/**
	 * Create a new thread and conversation for the current viewer.
	 */
	private static function start_new_thread(): void {
		if ( empty( $_POST['rh_message_action'] ) || 'new_thread' !== sanitize_key( wp_unslash( $_POST['rh_message_action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		if ( ! is_user_logged_in() ) {
			self::redirect( 0, 'login' );
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['rh_new_thread_nonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, 'rh_new_thread' ) ) {
			self::redirect( 0, 'session' );
		}

		$is_admin  = current_user_can( 'manage_options' );
		$viewer_id = get_current_user_id();
		$guest_id  = $viewer_id;
		if ( $is_admin ) {
			$guest_id = isset( $_POST['rh_guest_id'] ) ? (int) $_POST['rh_guest_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $guest_id <= 0 ) {
				$thread_id = isset( $_POST['rh_thread_id'] ) ? (int) $_POST['rh_thread_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$current   = Store::thread( $thread_id );
				$guest_id  = (int) ( $current['guest_user_id'] ?? 0 );
			}
			if ( $guest_id <= 0 || ! self::is_message_guest( $guest_id ) ) {
				self::redirect( 0, 'guest' );
			}
		}

		$thread = Store::latest_empty_guest_thread( $guest_id );
		if ( ! $thread ) {
			$thread = Store::create_guest_thread( $guest_id, self::user_display_name( $guest_id ) );
		}
		if ( ! $thread ) {
			self::redirect( 0, 'failed' );
		}

		update_user_meta( $viewer_id, 'rh_last_message_thread', (int) $thread['id'] );
		self::redirect( (int) $thread['id'], '' );
	}

	/**
	 * Whether this user can be messaged as a guest.
	 *
	 * @param int $user_id User ID.
	 */
	private static function is_message_guest( int $user_id ): bool {
		$user = get_userdata( $user_id );
		return $user && $user->exists() && ! user_can( $user, 'manage_options' );
	}

	/**
	 * Display name for a WordPress user.
	 *
	 * @param int $user_id User ID.
	 */
	private static function user_display_name( int $user_id ): string {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return __( 'Guest', 'rentbyhosting' );
		}
		$name = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
		if ( '' !== $name ) {
			return $name;
		}
		if ( '' !== (string) $user->display_name ) {
			return (string) $user->display_name;
		}
		if ( '' !== (string) $user->user_login ) {
			return (string) $user->user_login;
		}
		return __( 'Guest', 'rentbyhosting' );
	}

	/**
	 * Whether the viewer may open this thread.
	 *
	 * @param array<string, mixed> $thread   Thread row.
	 * @param int                  $user_id  Viewer ID.
	 * @param bool                 $is_admin Whether the viewer is an administrator.
	 */
	private static function can_view( array $thread, int $user_id, bool $is_admin ): bool {
		return $is_admin || (int) ( $thread['guest_user_id'] ?? 0 ) === $user_id;
	}

	/**
	 * Display name for a thread.
	 *
	 * @param array<string, mixed> $thread Thread row.
	 */
	private static function thread_name( array $thread ): string {
		$user = get_userdata( (int) ( $thread['guest_user_id'] ?? 0 ) );
		if ( $user ) {
			$name = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
			if ( '' !== $name ) {
				return $name;
			}
			if ( '' !== (string) $user->display_name ) {
				return (string) $user->display_name;
			}
		}
		$name = trim( (string) ( $thread['guest_name'] ?? '' ) );
		return '' !== $name ? $name : __( 'Guest', 'rentbyhosting' );
	}

	/**
	 * Upload a photo or video attached to the message.
	 *
	 * @return array{id:int,type:string}|\WP_Error|array{}
	 */
	private static function handle_upload() {
		if ( empty( $_FILES['rh_message_file']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return array();
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$file = $_FILES['rh_message_file']; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
		$mime  = (string) ( $check['type'] ?? '' );
		$type  = '';
		if ( 0 === strpos( $mime, 'image/' ) ) {
			$type = 'image';
		} elseif ( 0 === strpos( $mime, 'video/' ) ) {
			$type = 'video';
		}
		if ( '' === $type ) {
			return new \WP_Error( 'rh_message_file', __( 'Choose a photo or video.', 'rentbyhosting' ) );
		}

		$uploaded = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => array(
					'jpg|jpeg|jpe' => 'image/jpeg',
					'png'          => 'image/png',
					'gif'          => 'image/gif',
					'webp'         => 'image/webp',
					'mp4|m4v'      => 'video/mp4',
					'webm'         => 'video/webm',
					'mov|qt'       => 'video/quicktime',
				),
			)
		);
		if ( ! empty( $uploaded['error'] ) || empty( $uploaded['file'] ) ) {
			return new \WP_Error( 'rh_message_file', (string) ( $uploaded['error'] ?? '' ) );
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => (string) $uploaded['type'],
				'post_title'     => sanitize_file_name( (string) $file['name'] ),
				'post_status'    => 'inherit',
			),
			(string) $uploaded['file']
		);
		if ( ! $attachment_id || is_wp_error( $attachment_id ) ) {
			return new \WP_Error( 'rh_message_file', __( 'Could not save the photo or video.', 'rentbyhosting' ) );
		}

		wp_update_attachment_metadata( (int) $attachment_id, wp_generate_attachment_metadata( (int) $attachment_id, (string) $uploaded['file'] ) );

		return array(
			'id'   => (int) $attachment_id,
			'type' => $type,
		);
	}

	/**
	 * Notice after a send attempt.
	 *
	 * @return string
	 */
	private static function notice(): string {
		$code = isset( $_GET['rh_message'] ) ? sanitize_key( wp_unslash( $_GET['rh_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map  = array(
			'session' => __( 'Session expired. Please try again.', 'rentbyhosting' ),
			'thread'  => __( 'That conversation is not available.', 'rentbyhosting' ),
			'file'    => __( 'Choose a photo or video.', 'rentbyhosting' ),
			'empty'   => __( 'Write a message or add a photo or video.', 'rentbyhosting' ),
			'failed'  => __( 'Could not send the message. Please try again.', 'rentbyhosting' ),
			'guest'   => __( 'Search for a user to start a new conversation.', 'rentbyhosting' ),
		);
		return $map[ $code ] ?? '';
	}

	/**
	 * Return to the Messages page.
	 *
	 * @param int    $thread_id Thread ID.
	 * @param string $code      Notice code.
	 */
	private static function redirect( int $thread_id, string $code ): void {
		$url = self::page_url();
		if ( $thread_id > 0 ) {
			$url = add_query_arg( 'rh_thread', $thread_id, $url );
		}
		if ( '' !== $code ) {
			$url = add_query_arg( 'rh_message', $code, $url );
		}
		wp_safe_redirect( $url . '#rh-messages-board' );
		exit;
	}
}
