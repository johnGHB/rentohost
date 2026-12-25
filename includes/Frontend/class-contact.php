<?php
/**
 * Contact form shortcode.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Notifications\Mailer;
use RentByHosting\Settings;

/**
 * Class Contact
 */
class Contact {

	/**
	 * Register request handling.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Render the contact shortcode.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'title' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'rbh_contact'
		);

		Assets::enqueue();

		$title    = sanitize_text_field( (string) $atts['title'] );
		$guest    = Accounts::current_profile();
		$notice   = self::notice();
		$page_url = is_singular() ? (string) get_permalink() : home_url( '/' );

		ob_start();
		include RENTBYHOSTING_PATH . 'templates/contact.php';
		return (string) ob_get_clean();
	}

	/**
	 * Process a contact form submission.
	 */
	public static function handle(): void {
		if ( empty( $_POST['rh_contact_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['rh_contact_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( 'submit' !== $action ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['rh_contact_nonce'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, 'rh_contact' ) ) {
			self::redirect( 'session' );
		}

		$honeypot = sanitize_text_field( wp_unslash( $_POST['rh_contact_website'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' !== $honeypot ) {
			self::redirect( 'sent' );
		}

		$first   = sanitize_text_field( wp_unslash( $_POST['rh_contact_first'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$last    = sanitize_text_field( wp_unslash( $_POST['rh_contact_last'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email   = sanitize_email( wp_unslash( $_POST['rh_contact_email'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$message = sanitize_textarea_field( wp_unslash( $_POST['rh_contact_message'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( '' === $first || '' === $last || ! is_email( $email ) ) {
			self::redirect( 'identity' );
		}
		if ( '' === $message ) {
			self::redirect( 'message' );
		}

		$admin = (string) Settings::get( 'admin_email', get_option( 'admin_email' ) );
		if ( ! is_email( $admin ) ) {
			$admin = (string) get_option( 'admin_email' );
		}
		if ( ! is_email( $admin ) ) {
			self::redirect( 'failed' );
		}

		$name    = trim( $first . ' ' . $last );
		$subject = sprintf(
			/* translators: %s: sender name */
			__( 'Contact message from %s', 'rentbyhosting' ),
			$name
		);
		$body = self::email_body( $first, $last, $email, $message );

		add_filter( 'wp_mail_from', array( Mailer::class, 'from_email' ) );
		add_filter( 'wp_mail_from_name', array( Mailer::class, 'from_name' ) );
		$sent = wp_mail(
			$admin,
			$subject,
			$body,
			array(
				'Content-Type: text/html; charset=UTF-8',
				'Reply-To: ' . $name . ' <' . $email . '>',
			)
		);
		remove_filter( 'wp_mail_from', array( Mailer::class, 'from_email' ) );
		remove_filter( 'wp_mail_from_name', array( Mailer::class, 'from_name' ) );

		self::redirect( $sent ? 'sent' : 'failed' );
	}

	/**
	 * Notice after a contact submission.
	 *
	 * @return array{type:string,text:string}|null
	 */
	public static function notice(): ?array {
		$code = isset( $_GET['rh_contact'] ) ? sanitize_key( wp_unslash( $_GET['rh_contact'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$map  = array(
			'session'  => array( 'error', __( 'Session expired. Please try again.', 'rentbyhosting' ) ),
			'identity' => array( 'error', __( 'Enter your first name, last name, and a valid email.', 'rentbyhosting' ) ),
			'message'  => array( 'error', __( 'Enter a comment or message.', 'rentbyhosting' ) ),
			'failed'   => array( 'error', __( 'Could not send the message. Please try again.', 'rentbyhosting' ) ),
			'sent'     => array( 'ok', __( 'Thank you. Your message has been sent.', 'rentbyhosting' ) ),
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
	 * HTML email body for the admin.
	 *
	 * @param string $first   First name.
	 * @param string $last    Last name.
	 * @param string $email   Sender email.
	 * @param string $message Message body.
	 * @return string
	 */
	private static function email_body( string $first, string $last, string $email, string $message ): string {
		$rows = array(
			__( 'First name', 'rentbyhosting' ) => $first,
			__( 'Last name', 'rentbyhosting' )  => $last,
			__( 'Email', 'rentbyhosting' )      => $email,
			__( 'Message', 'rentbyhosting' )    => $message,
		);

		$html = '<p>' . esc_html__( 'A visitor sent a message from the contact form.', 'rentbyhosting' ) . '</p>';
		foreach ( $rows as $label => $value ) {
			$html .= '<p><strong>' . esc_html( $label ) . ':</strong><br />' . nl2br( esc_html( $value ) ) . '</p>';
		}
		return $html;
	}

	/**
	 * Redirect back to the contact page.
	 *
	 * @param string $code Notice code.
	 */
	private static function redirect( string $code ): void {
		$url = wp_get_referer();
		if ( ! $url ) {
			$url = is_singular() ? (string) get_permalink() : home_url( '/' );
		}
		$url = remove_query_arg( 'rh_contact', $url );
		$url = add_query_arg( 'rh_contact', $code, $url );
		wp_safe_redirect( $url );
		exit;
	}
}
