<?php
/**
 * Transactional email pipeline.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Notifications;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Settings;

/**
 * Class Mailer
 */
class Mailer {

	/**
	 * Hook reservation lifecycle.
	 */
	public static function register(): void {
		add_action( 'rh_reservation_created', array( __CLASS__, 'on_created' ) );
		add_action( 'rh_reservation_confirmed', array( __CLASS__, 'on_confirmed' ), 10, 2 );
		add_action( 'rh_reservation_cancelled', array( __CLASS__, 'on_cancelled' ), 10, 2 );
	}

	/**
	 * Pending booking emails.
	 *
	 * @param array $reservation Reservation.
	 */
	public static function on_created( array $reservation ): void {
		if ( empty( $reservation['guest_email'] ) ) {
			return;
		}

		if ( 'confirmed' === $reservation['status'] ) {
			return;
		}

		self::send(
			$reservation['guest_email'],
			sprintf(
				/* translators: %s: booking code */
				__( 'Booking pending: %s', 'rentbyhosting' ),
				$reservation['code']
			),
			self::render( 'guest-pending', $reservation )
		);

		self::send(
			(string) Settings::get( 'admin_email', get_option( 'admin_email' ) ),
			sprintf(
				/* translators: %s: booking code */
				__( 'New reservation attempt: %s', 'rentbyhosting' ),
				$reservation['code']
			),
			self::render( 'admin-new', $reservation )
		);
	}

	/**
	 * Payment confirmed emails.
	 *
	 * @param array $reservation Current.
	 * @param array $previous    Previous.
	 */
	public static function on_confirmed( array $reservation, array $previous = array() ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		self::send(
			$reservation['guest_email'],
			sprintf(
				/* translators: %s: booking code */
				__( 'Payment confirmed: %s', 'rentbyhosting' ),
				$reservation['code']
			),
			self::render( 'guest-confirmed', $reservation )
		);

		if ( 'pending' === ( $previous['status'] ?? 'pending' ) ) {
			self::send(
				(string) Settings::get( 'admin_email', get_option( 'admin_email' ) ),
				sprintf(
					/* translators: %s: booking code */
					__( 'Reservation paid: %s', 'rentbyhosting' ),
					$reservation['code']
				),
				self::render( 'admin-new', $reservation )
			);
		}
	}

	/**
	 * Cancellation email.
	 *
	 * @param array  $reservation Reservation.
	 * @param string $reason      Reason.
	 */
	public static function on_cancelled( array $reservation, string $reason = '' ): void {
		self::send(
			$reservation['guest_email'],
			sprintf(
				/* translators: %s: booking code */
				__( 'Reservation cancelled: %s', 'rentbyhosting' ),
				$reservation['code']
			),
			self::render( 'guest-cancelled', $reservation, array( 'reason' => $reason ) )
		);

		self::send(
			(string) Settings::get( 'admin_email', get_option( 'admin_email' ) ),
			sprintf(
				/* translators: %s: booking code */
				__( 'Reservation cancelled: %s', 'rentbyhosting' ),
				$reservation['code']
			),
			self::render( 'guest-cancelled', $reservation, array( 'reason' => $reason ) )
		);
	}

	/**
	 * Send HTML mail.
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $body    HTML body.
	 */
	public static function send( string $to, string $subject, string $body ): void {
		if ( ! is_email( $to ) || '' === $body ) {
			return;
		}
		add_filter( 'wp_mail_from', array( __CLASS__, 'from_email' ) );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ) );
		add_filter( 'wp_mail_content_type', array( __CLASS__, 'html_type' ) );
		wp_mail( $to, $subject, $body );
		remove_filter( 'wp_mail_from', array( __CLASS__, 'from_email' ) );
		remove_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ) );
		remove_filter( 'wp_mail_content_type', array( __CLASS__, 'html_type' ) );
	}

	/**
	 * HTML content type while sending.
	 *
	 * @return string
	 */
	public static function html_type(): string {
		return 'text/html; charset=UTF-8';
	}

	/**
	 * From address.
	 *
	 * @param string $email Default.
	 * @return string
	 */
	public static function from_email( $email ) {
		$from = (string) Settings::get( 'from_email', $email );
		if ( is_email( $from ) ) {
			return $from;
		}
		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * From name.
	 *
	 * @param string $name Default.
	 * @return string
	 */
	public static function from_name( $name ) {
		$from = (string) Settings::get( 'from_name', $name );
		return $from ? $from : (string) $name;
	}

	/**
	 * Render an email template.
	 *
	 * @param string $template Template slug.
	 * @param array  $reservation Reservation.
	 * @param array  $extra Extra vars.
	 * @return string
	 */
	public static function render( string $template, array $reservation, array $extra = array() ): string {
		$path = RENTBYHOSTING_PATH . 'templates/emails/' . $template . '.php';
		if ( ! is_readable( $path ) ) {
			return '';
		}
		ob_start();
		$reservation = $reservation; // available in template.
		$extra       = $extra;
		include $path;
		return (string) ob_get_clean();
	}
}
