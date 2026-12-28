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
use RentByHosting\Notifications\Mailer;
use RentByHosting\Settings;

/**
 * Class Accounts
 */
class Accounts {

	/**
	 * Register request handling.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
		add_filter( 'wp_authenticate_user', array( __CLASS__, 'block_unconfirmed_login' ), 20, 2 );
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
		if ( isset( $_GET['rh_confirm'], $_GET['user'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::confirm_from_link();
		}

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

		$user_id = self::insert_user( $first, $last, $email, wp_generate_password( 24, true, true ), false );
		if ( ! $user_id ) {
			return 0;
		}

		self::claim_reservations( $user_id, $email );
		return $user_id;
	}

	/**
	 * Whether this user may log in.
	 *
	 * Accounts created before confirmation was added have no flag and stay confirmed.
	 *
	 * @param int $user_id User ID.
	 */
	public static function is_confirmed( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		return '0' !== (string) get_user_meta( $user_id, 'rh_email_confirmed', true );
	}

	/**
	 * Mark a guest account confirmed so it can log in.
	 *
	 * @param int $user_id User ID.
	 */
	public static function mark_confirmed( int $user_id ): void {
		if ( $user_id <= 0 || self::is_confirmed( $user_id ) ) {
			return;
		}
		update_user_meta( $user_id, 'rh_email_confirmed', '1' );
		delete_user_meta( $user_id, 'rh_email_confirm_key' );
	}

	/**
	 * Confirm the account when checkout payment is complete. Otherwise email the confirmation link.
	 *
	 * @param int   $user_id     User ID.
	 * @param array $reservation Reservation row.
	 */
	public static function finish_checkout_account( int $user_id, array $reservation ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		$paid = 'confirmed' === (string) ( $reservation['status'] ?? '' ) && 'arrival' !== (string) ( $reservation['gateway'] ?? '' );
		if ( $paid ) {
			self::mark_confirmed( $user_id );
			return;
		}
		if ( ! self::is_confirmed( $user_id ) ) {
			self::send_confirmation( $user_id );
		}
	}

	/**
	 * Email the guest a link that confirms the account.
	 *
	 * @param int $user_id User ID.
	 */
	public static function send_confirmation( int $user_id ): bool {
		$user = get_userdata( $user_id );
		if ( ! $user || self::is_confirmed( $user_id ) || ! is_email( $user->user_email ) ) {
			return false;
		}

		$key = (string) get_user_meta( $user_id, 'rh_email_confirm_key', true );
		if ( '' === $key ) {
			$key = wp_generate_password( 32, false, false );
			update_user_meta( $user_id, 'rh_email_confirm_key', $key );
		}

		$url  = add_query_arg(
			array(
				'rh_confirm' => $key,
				'user'       => $user_id,
			),
			self::page_url()
		);
		$name = self::full_name( (string) $user->first_name, (string) $user->last_name );
		if ( '' === $name ) {
			$name = (string) $user->display_name;
		}

		return Mailer::send(
			(string) $user->user_email,
			__( 'Confirm your RentByHosting account', 'rentbyhosting' ),
			self::confirmation_email( $name, $url )
		);
	}

	/**
	 * Delete subscriber accounts that stayed unconfirmed past the settings limit.
	 */
	public static function delete_expired_unconfirmed(): void {
		$days = max( 1, (int) Settings::get( 'unconfirmed_account_days', 3 ) );
		$users = get_users(
			array(
				'meta_key'   => 'rh_email_confirmed',
				'meta_value' => '0',
				'fields'     => array( 'ID', 'user_registered' ),
			)
		);
		if ( ! $users ) {
			return;
		}

		$cutoff = time() - ( $days * DAY_IN_SECONDS );
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		foreach ( $users as $user ) {
			$created = strtotime( (string) $user->user_registered . ' GMT' );
			if ( ! $created || $created > $cutoff ) {
				continue;
			}
			$account = get_userdata( (int) $user->ID );
			if ( ! $account || ! in_array( 'subscriber', (array) $account->roles, true ) ) {
				continue;
			}
			wp_delete_user( (int) $user->ID );
		}
	}

	/**
	 * Stop an unconfirmed account from receiving a login cookie.
	 *
	 * @param \WP_User|\WP_Error $user     User or earlier error.
	 * @param string             $password Submitted password.
	 * @return \WP_User|\WP_Error
	 */
	public static function block_unconfirmed_login( $user, $password ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( is_wp_error( $user ) || ! $user instanceof \WP_User ) {
			return $user;
		}
		if ( self::is_confirmed( (int) $user->ID ) ) {
			return $user;
		}
		return new \WP_Error(
			'rh_unconfirmed',
			__( 'Confirm your account by clicking the link in the email before logging in.', 'rentbyhosting' )
		);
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
			'register_pending'  => array( 'ok', __( 'Check your email and click the confirmation link to confirm your account. You can log in after the account is confirmed.', 'rentbyhosting' ) ),
			'register_mail_failed' => array( 'error', __( 'The account was created, but the confirmation email could not be sent.', 'rentbyhosting' ) ),
			'unconfirmed'       => array( 'error', __( 'Confirm your account by clicking the link in the email before logging in.', 'rentbyhosting' ) ),
			'confirmed'         => array( 'ok', __( 'Your account is confirmed and you are now logged in.', 'rentbyhosting' ) ),
			'confirm_invalid'   => array( 'error', __( 'That confirmation link is invalid or has expired.', 'rentbyhosting' ) ),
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
			self::redirect( 'rh_unconfirmed' === $signed->get_error_code() ? 'unconfirmed' : 'login_failed' );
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

		$user_id = self::insert_user( $first, $last, $email, $password, false );
		if ( ! $user_id ) {
			self::redirect( 'register_failed' );
		}

		self::claim_reservations( $user_id, $email );
		self::redirect( self::send_confirmation( $user_id ) ? 'register_pending' : 'register_mail_failed' );
	}

	/**
	 * Insert a subscriber user.
	 *
	 * @param string $first    First name.
	 * @param string $last     Last name.
	 * @param string $email    Email.
	 * @param string $password Password.
	 * @param bool   $confirmed Whether the account may log in immediately.
	 * @return int
	 */
	private static function insert_user( string $first, string $last, string $email, string $password, bool $confirmed = true ): int {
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

		if ( is_wp_error( $user_id ) ) {
			return 0;
		}
		$user_id = (int) $user_id;
		if ( ! $confirmed ) {
			update_user_meta( $user_id, 'rh_email_confirmed', '0' );
			update_user_meta( $user_id, 'rh_email_confirm_key', wp_generate_password( 32, false, false ) );
		}
		return $user_id;
	}

	/**
	 * Confirm an account from the emailed link and log that guest in.
	 */
	private static function confirm_from_link(): void {
		$user_id = isset( $_GET['user'] ) ? (int) $_GET['user'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key     = isset( $_GET['rh_confirm'] ) ? sanitize_text_field( wp_unslash( $_GET['rh_confirm'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$stored  = $user_id > 0 ? (string) get_user_meta( $user_id, 'rh_email_confirm_key', true ) : '';
		$user    = $user_id > 0 ? get_userdata( $user_id ) : false;

		if ( ! $user || '' === $key || '' === $stored || ! hash_equals( $stored, $key ) ) {
			self::redirect_account( 'confirm_invalid' );
		}

		self::mark_confirmed( $user_id );
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true, is_ssl() );
		\RentByHosting\Frontend\Messages::start_login_thread( (string) $user->user_login, $user );
		self::claim_reservations( $user_id, (string) $user->user_email );
		self::redirect_account( 'confirmed' );
	}

	/**
	 * Confirmation email HTML.
	 *
	 * @param string $name Guest name.
	 * @param string $url  Confirmation URL.
	 */
	private static function confirmation_email( string $name, string $url ): string {
		$reservation = array( 'code' => '' );
		ob_start();
		?>
		<h1 style="font-size:24px;margin:0 0 16px;"><?php esc_html_e( 'Confirm your account', 'rentbyhosting' ); ?></h1>
		<p><?php echo esc_html( sprintf( /* translators: %s: guest name */ __( 'Hello %s,', 'rentbyhosting' ), $name ) ); ?></p>
		<p><?php esc_html_e( 'Click the link below to confirm your email address. You can log in after the account is confirmed.', 'rentbyhosting' ); ?></p>
		<p><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $url ); ?></a></p>
		<?php
		$body_html = (string) ob_get_clean();
		ob_start();
		include RENTBYHOSTING_PATH . 'templates/emails/layout.php';
		return (string) ob_get_clean();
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
		self::redirect_to( $url, $code );
	}

	/**
	 * Return to the account page after a confirmation link.
	 *
	 * @param string $code Notice code.
	 */
	private static function redirect_account( string $code ): void {
		self::redirect_to( self::page_url(), $code );
	}

	/**
	 * Redirect without leaving confirmation parameters in the address.
	 *
	 * @param string $url  Destination.
	 * @param string $code Notice code.
	 */
	private static function redirect_to( string $url, string $code ): void {
		$url = remove_query_arg( array( 'rh_account', 'rh_confirm', 'user' ), $url );
		if ( '' !== $code ) {
			$url = add_query_arg( 'rh_account', $code, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}
}
