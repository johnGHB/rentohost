<?php
/**
 * Guest accounts, login, and WordPress user linking.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Booking\Cancellation;
use RentByHosting\Booking\Engine;
use RentByHosting\Booking\Store;

/**
 * Class Accounts
 */
class Accounts {

	/**
	 * Register request handling.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Render the account shortcode.
	 *
	 * @return string
	 */
	public static function render(): string {
		Assets::enqueue();
		ob_start();
		include RENTBYHOSTING_PATH . 'templates/account.php';
		return (string) ob_get_clean();
	}

	/**
	 * Process login, registration, and logout posts.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_account_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['rh_account_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$nonce  = sanitize_text_field( wp_unslash( $_POST['rh_account_nonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, 'rh_account' ) ) {
			self::redirect( 'session' );
		}

		if ( 'logout' === $action ) {
			wp_logout();
			self::redirect();
		}

		if ( 'cancel' === $action ) {
			self::cancel_reservation();
		}

		if ( is_user_logged_in() ) {
			self::redirect();
		}

		if ( 'login' === $action ) {
			self::login();
		}

		if ( 'register' === $action ) {
			self::register_guest();
		}
	}

	/**
	 * Logged-in WordPress user details for checkout, or null when the visitor is a guest.
	 *
	 * @return array{id:int,first_name:string,last_name:string,name:string,email:string,phone:string}|null
	 */
	public static function current_profile(): ?array {
		if ( ! is_user_logged_in() ) {
			return null;
		}

		$user = get_userdata( get_current_user_id() );
		if ( ! $user || ! $user->exists() ) {
			return null;
		}

		$first = trim( (string) $user->first_name );
		$last  = trim( (string) $user->last_name );
		$name  = self::full_name( $first, $last );
		if ( '' === $name ) {
			$name = (string) $user->display_name;
		}
		if ( '' === $name ) {
			$name = (string) $user->user_login;
		}

		$phone = (string) get_user_meta( (int) $user->ID, 'rh_phone', true );
		if ( '' === $phone ) {
			$phone = (string) get_user_meta( (int) $user->ID, 'billing_phone', true );
		}

		return array(
			'id'         => (int) $user->ID,
			'first_name' => $first,
			'last_name'  => $last,
			'name'       => $name,
			'email'      => (string) $user->user_email,
			'phone'      => $phone,
		);
	}

	/**
	 * Combine a first and last name.
	 *
	 * @param string $first First name.
	 * @param string $last  Last name.
	 * @return string
	 */
	public static function full_name( string $first, string $last ): string {
		return trim( $first . ' ' . $last );
	}

	/**
	 * Store a guest phone number on the WordPress user.
	 *
	 * @param int    $user_id User ID.
	 * @param string $phone   Phone.
	 */
	public static function save_phone( int $user_id, string $phone ): void {
		$phone = sanitize_text_field( $phone );
		if ( $user_id <= 0 || '' === $phone ) {
			return;
		}
		update_user_meta( $user_id, 'rh_phone', $phone );
	}

	/**
	 * Create a WordPress user for a guest, or return the existing user with that email.
	 *
	 * @param string $first First name.
	 * @param string $last  Last name.
	 * @param string $email Guest email.
	 * @return int User ID, or 0 on failure.
	 */
	public static function create_or_link( string $first, string $last, string $email ): int {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return 0;
		}

		$existing = get_user_by( 'email', $email );
		if ( $existing ) {
			self::claim_reservations( (int) $existing->ID, $email );
			return (int) $existing->ID;
		}

		$user_id = self::insert_user( $first, $last, $email, wp_generate_password( 24, true, true ) );
		if ( ! $user_id ) {
			return 0;
		}

		wp_new_user_notification( $user_id, null, 'user' );
		self::claim_reservations( $user_id, $email );
		return $user_id;
	}

	/**
	 * Reservations for the logged-in guest.
	 *
	 * @param \WP_User $user User.
	 * @return array<int, array>
	 */
	public static function reservations_for_user( \WP_User $user ): array {
		return Store::for_guest( (int) $user->ID, (string) $user->user_email );
	}

	/**
	 * Newest pending reservation for the logged-in guest, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function latest_pending_for_current_user(): ?array {
		if ( ! is_user_logged_in() ) {
			return null;
		}

		$latest = null;
		foreach ( self::reservations_for_user( wp_get_current_user() ) as $row ) {
			if ( 'pending' !== (string) ( $row['status'] ?? '' ) ) {
				continue;
			}
			if ( null === $latest || (int) ( $row['id'] ?? 0 ) > (int) ( $latest['id'] ?? 0 ) ) {
				$latest = $row;
			}
		}

		return $latest;
	}

	/**
	 * Public URL of the page that contains the account shortcode.
	 */
	public static function page_url(): string {
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		foreach ( $pages as $page ) {
			if ( $page instanceof \WP_Post && has_shortcode( (string) $page->post_content, 'rbh_account' ) ) {
				return (string) get_permalink( $page );
			}
		}

		return home_url( '/my-account/' );
	}

	/**
	 * Notice text for the current account request.
	 *
	 * @return array{type:string,text:string}|null
	 */
	public static function notice(): ?array {
		$code = isset( $_GET['rh_account'] ) ? sanitize_key( wp_unslash( $_GET['rh_account'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map  = array(
			'session'           => array( 'error', __( 'Session expired. Please try again.', 'rentbyhosting' ) ),
			'login_failed'      => array( 'error', __( 'The email or password is incorrect.', 'rentbyhosting' ) ),
			'login_missing'     => array( 'error', __( 'Enter your email and password to log in.', 'rentbyhosting' ) ),
			'register_exists'   => array( 'error', __( 'An account already exists for that email. Please log in.', 'rentbyhosting' ) ),
			'register_invalid'  => array( 'error', __( 'Enter your first name, last name, a valid email, and a password of at least 8 characters.', 'rentbyhosting' ) ),
			'password_mismatch' => array( 'error', __( 'The passwords do not match.', 'rentbyhosting' ) ),
			'register_failed'   => array( 'error', __( 'Could not create the account. Please try again.', 'rentbyhosting' ) ),
			'cancelled'         => array( 'ok', __( 'Your reservation has been cancelled.', 'rentbyhosting' ) ),
			'cancel_failed'     => array( 'error', __( 'Could not cancel that reservation.', 'rentbyhosting' ) ),
			'cancel_denied'     => array( 'error', __( 'You can only cancel your own reservations.', 'rentbyhosting' ) ),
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
	 * Attach unlinked reservations that share this email.
	 *
	 * @param int    $user_id User ID.
	 * @param string $email   Email.
	 */
	public static function claim_reservations( int $user_id, string $email ): void {
		Store::claim_for_user( $user_id, $email );
	}

	/**
	 * Cancel a reservation owned by the logged-in guest.
	 */
	private static function cancel_reservation(): void {
		if ( ! is_user_logged_in() ) {
			self::redirect( 'cancel_denied' );
		}

		$user = wp_get_current_user();
		$id   = (int) ( $_POST['reservation_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$row  = $id ? Store::get( $id ) : null;
		if ( ! $row || ! Cancellation::guest_owns( $row, $user ) ) {
			self::redirect( 'cancel_denied' );
		}

		$result = Engine::cancel( $id, 'guest', null, 'guest' );
		if ( is_wp_error( $result ) ) {
			self::redirect( 'cancel_failed' );
		}

		self::redirect( 'cancelled' );
	}

	/**
	 * Log a guest in with email or username.
	 */
	private static function login(): void {
		$login    = sanitize_text_field( wp_unslash( $_POST['rh_login'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$password = (string) wp_unslash( $_POST['rh_password'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$remember = ! empty( $_POST['rh_remember'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $login || '' === $password ) {
			self::redirect( 'login_missing' );
		}

		if ( is_email( $login ) ) {
			$user = get_user_by( 'email', $login );
			if ( $user ) {
				$login = $user->user_login;
			}
		}

		$signed = wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);

		if ( is_wp_error( $signed ) ) {
			self::redirect( 'login_failed' );
		}

		self::claim_reservations( (int) $signed->ID, (string) $signed->user_email );
		self::redirect();
	}

	/**
	 * Create a WordPress user from the account registration form.
	 */
	private static function register_guest(): void {
		$first    = sanitize_text_field( wp_unslash( $_POST['rh_first_name'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$last     = sanitize_text_field( wp_unslash( $_POST['rh_last_name'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email    = sanitize_email( wp_unslash( $_POST['rh_email'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$password = (string) wp_unslash( $_POST['rh_password'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$confirm  = (string) wp_unslash( $_POST['rh_password_confirm'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( '' === $first || '' === $last || ! is_email( $email ) || strlen( $password ) < 8 ) {
			self::redirect( 'register_invalid' );
		}
		if ( $password !== $confirm ) {
			self::redirect( 'password_mismatch' );
		}
		if ( email_exists( $email ) ) {
			self::redirect( 'register_exists' );
		}

		$user_id = self::insert_user( $first, $last, $email, $password );
		if ( ! $user_id ) {
			self::redirect( 'register_failed' );
		}

		self::claim_reservations( $user_id, $email );
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true, is_ssl() );
		self::redirect();
	}

	/**
	 * Insert a subscriber user.
	 *
	 * @param string $first    First name.
	 * @param string $last     Last name.
	 * @param string $email    Email.
	 * @param string $password Password.
	 * @return int
	 */
	private static function insert_user( string $first, string $last, string $email, string $password ): int {
		$first = sanitize_text_field( $first );
		$last  = sanitize_text_field( $last );

		$user_id = wp_insert_user(
			array(
				'user_login'   => self::unique_username( $email ),
				'user_email'   => $email,
				'user_pass'    => $password,
				'display_name' => self::full_name( $first, $last ),
				'first_name'   => $first,
				'last_name'    => $last,
				'role'         => 'subscriber',
			)
		);

		return is_wp_error( $user_id ) ? 0 : (int) $user_id;
	}

	/**
	 * Use the guest email as the WordPress username.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	private static function unique_username( string $email ): string {
		$base = sanitize_user( $email, false );
		if ( '' === $base ) {
			$base = 'guest';
		}
		if ( strlen( $base ) > 60 ) {
			$base = substr( $base, 0, 60 );
		}

		$username = $base;
		$suffix   = 1;
		while ( username_exists( $username ) ) {
			$suffix_text = (string) $suffix;
			$username    = substr( $base, 0, 60 - strlen( $suffix_text ) ) . $suffix_text;
			++$suffix;
		}

		return $username;
	}

	/**
	 * Redirect back to the account page.
	 *
	 * @param string $code Optional notice code.
	 */
	private static function redirect( string $code = '' ): void {
		$url = wp_get_referer();
		if ( ! $url ) {
			$url = is_singular() ? (string) get_permalink() : home_url( '/' );
		}
		$url = remove_query_arg( 'rh_account', $url );
		if ( '' !== $code ) {
			$url = add_query_arg( 'rh_account', $code, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}
}
