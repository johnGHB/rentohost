<?php
/**
 * Transactional email pipeline.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Notifications;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Payments\Venmo;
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
		add_action( 'rh_reservation_refunded', array( __CLASS__, 'on_refunded' ), 10, 3 );
		add_action( 'rh_payment_review', array( __CLASS__, 'on_payment_review' ), 10, 2 );
		add_action( 'rh_venmo_payment_reported', array( __CLASS__, 'on_venmo_reported' ) );
		add_action( 'rh_venmo_payment_started', array( __CLASS__, 'on_venmo_started' ) );
		add_action( 'rh_venmo_payment_expired', array( __CLASS__, 'on_venmo_expired' ) );
		add_action( 'rh_reservation_expired', array( __CLASS__, 'on_expired' ) );
		add_action( 'rh_venmo_review_reminder', array( __CLASS__, 'on_venmo_reminder' ) );
	}

	/**
	 * Pending booking emails.
	 *
	 * @param array $reservation Reservation.
	 */
	public static function on_created( array $reservation ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		// Pending emails wait until the guest starts payment.
	}

	/**
	 * Email the guest and admins once, when payment starts.
	 *
	 * @param array $reservation Reservation.
	 */
	public static function notify_payment_started( array $reservation ): void {
		if ( 'pending' !== ( $reservation['status'] ?? '' ) || empty( $reservation['id'] ) ) {
			return;
		}
		if ( ! \RentByHosting\Booking\Store::claim_pending_email( (int) $reservation['id'] ) ) {
			return;
		}

		if ( 'venmo' !== (string) ( $reservation['gateway'] ?? '' ) && ! empty( $reservation['guest_email'] ) ) {
			self::send(
				$reservation['guest_email'],
				sprintf(
					/* translators: %s: booking code */
					__( 'Booking pending: %s', 'rentbyhosting' ),
					$reservation['code']
				),
				self::render( 'guest-pending', $reservation )
			);
		}

		self::notify_admin(
			$reservation,
			sprintf(
				/* translators: %s: booking code */
				__( 'New reservation attempt: %s', 'rentbyhosting' ),
				$reservation['code']
			)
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
			self::notify_admin(
				$reservation,
				sprintf(
					/* translators: %s: booking code */
					__( 'Reservation paid: %s', 'rentbyhosting' ),
					$reservation['code']
				)
			);
		}
	}

	/**
	 * Resend the admin reservation email.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function resend_admin( array $reservation ): bool {
		$subject = 'confirmed' === ( $reservation['status'] ?? '' )
			? sprintf(
				/* translators: %s: booking code */
				__( 'Reservation paid: %s', 'rentbyhosting' ),
				$reservation['code']
			)
			: sprintf(
				/* translators: %s: booking code */
				__( 'New reservation attempt: %s', 'rentbyhosting' ),
				$reservation['code']
			);
		return self::notify_admin( $reservation, $subject );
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

		self::notify_admin(
			$reservation,
			sprintf(
				/* translators: %s: booking code */
				__( 'Reservation cancelled: %s', 'rentbyhosting' ),
				$reservation['code']
			),
			'guest-cancelled',
			array( 'reason' => $reason )
		);
	}

	/**
	 * Refund emails to the guest and admins.
	 *
	 * @param array  $reservation Reservation.
	 * @param float  $amount      Refund amount.
	 * @param string $note        Refund description.
	 */
	public static function on_refunded( array $reservation, float $amount = 0, string $note = '' ): void {
		$extra = array(
			'amount' => $amount,
			'note'   => $note,
		);
		$subject = sprintf(
			/* translators: %s: booking code */
			__( 'Reservation refund: %s', 'rentbyhosting' ),
			$reservation['code']
		);

		if ( ! empty( $reservation['guest_email'] ) ) {
			self::send(
				$reservation['guest_email'],
				$subject,
				self::render( 'guest-refund', $reservation, $extra )
			);
		}

		self::notify_admin( $reservation, $subject, 'admin-refund', $extra );
	}

	/**
	 * Alert admins about a received payment that could not confirm its reservation.
	 *
	 * @param array  $reservation Reservation.
	 * @param string $reason      Why the reservation was not confirmed.
	 */
	public static function on_payment_review( array $reservation, string $reason = '' ): void {
		self::notify_admin(
			$reservation,
			sprintf(
				/* translators: %s: booking code */
				__( 'Payment needs review: %s', 'rentbyhosting' ),
				$reservation['code']
			),
			'admin-payment-review',
			array(
				'heading'   => __( 'Payment needs review', 'rentbyhosting' ),
				'message'   => sprintf(
					/* translators: 1: amount received, 2: reason */
					__( 'A payment of %1$s was received, but the reservation was not confirmed. %2$s', 'rentbyhosting' ),
					Settings::format_money( (float) ( $reservation['amount_paid'] ?? 0 ) ),
					$reason
				),
				'next_step' => __( 'Review the reservation, then confirm it or refund the guest.', 'rentbyhosting' ),
			)
		);
	}

	/**
	 * Tell admins that a guest reports sending a Venmo payment.
	 *
	 * @param array $reservation Reservation.
	 */
	public static function on_venmo_reported( array $reservation ): void {
		$amount = Settings::format_money( (float) ( $reservation['amount_due'] ?? 0 ) );
		$sender = Venmo::format_identity( (string) ( $reservation['venmo_sender'] ?? '' ) );
		self::notify_admin(
			$reservation,
			sprintf(
				/* translators: %s: booking code */
				__( 'Check Venmo payment: %s', 'rentbyhosting' ),
				$reservation['code']
			),
			'admin-payment-review',
			array(
				'heading'   => __( 'Check Venmo payment', 'rentbyhosting' ),
				'message'   => '' !== $sender
					/* translators: 1: amount due, 2: Venmo username */
					? sprintf( __( 'The guest says they sent %1$s from Venmo account %2$s.', 'rentbyhosting' ), $amount, $sender )
					/* translators: %s: amount due */
					: sprintf( __( 'The guest says they sent %s with Venmo.', 'rentbyhosting' ), $amount ),
				'next_step' => __( 'Check your Venmo account, then mark the reservation confirmed after the payment arrives.', 'rentbyhosting' ),
			)
		);
	}

	/**
	 * Email the guest Venmo payment instructions and the deadline.
	 *
	 * @param array $reservation Reservation.
	 */
	public static function on_venmo_started( array $reservation ): void {
		self::send(
			(string) ( $reservation['guest_email'] ?? '' ),
			/* translators: %s: booking code */
			sprintf( __( 'Complete your Venmo payment: %s', 'rentbyhosting' ), $reservation['code'] ),
			self::render( 'guest-venmo', $reservation )
		);
	}

	/**
	 * Tell the guest that the Venmo payment deadline passed.
	 *
	 * @param array $reservation Reservation.
	 */
	public static function on_venmo_expired( array $reservation ): void {
		self::send(
			(string) ( $reservation['guest_email'] ?? '' ),
			/* translators: %s: booking code */
			sprintf( __( 'Reservation expired: %s', 'rentbyhosting' ), $reservation['code'] ),
			self::render( 'guest-venmo-expired', $reservation )
		);
		self::notify_admin(
			$reservation,
			sprintf(
				/* translators: %s: booking code */
				__( 'Reservation expired: %s', 'rentbyhosting' ),
				$reservation['code']
			),
			'admin-expired',
			array( 'venmo' => true )
		);
	}

	/**
	 * Tell the guest and admins that an unpaid reservation expired.
	 *
	 * @param array $reservation Reservation.
	 */
	public static function on_expired( array $reservation ): void {
		if ( empty( $reservation['pending_emailed'] ) ) {
			return;
		}
		if ( ! empty( $reservation['guest_email'] ) ) {
			self::send(
				$reservation['guest_email'],
				sprintf(
					/* translators: %s: booking code */
					__( 'Reservation expired: %s', 'rentbyhosting' ),
					$reservation['code']
				),
				self::render( 'guest-expired', $reservation )
			);
		}
		self::notify_admin(
			$reservation,
			sprintf(
				/* translators: %s: booking code */
				__( 'Reservation expired: %s', 'rentbyhosting' ),
				$reservation['code']
			),
			'admin-expired'
		);
	}

	/**
	 * Remind admins about reported Venmo payments still waiting for review.
	 *
	 * @param array $reservations Reservations.
	 */
	public static function on_venmo_reminder( array $reservations ): void {
		$count = count( $reservations );
		if ( ! $count ) {
			return;
		}
		self::notify_admin(
			$reservations[0],
			/* translators: %d: number of payments */
			sprintf( _n( 'Reminder: %d Venmo payment waiting for review', 'Reminder: %d Venmo payments waiting for review', $count, 'rentbyhosting' ), $count ),
			'admin-venmo-reminder',
			array( 'reservations' => $reservations )
		);
	}

	/**
	 * Send the admin reservation email to the Settings admin addresses.
	 *
	 * @param array  $reservation Reservation.
	 * @param string $subject     Subject.
	 * @param string $template    Template slug.
	 * @param array  $extra       Extra template vars.
	 * @return bool
	 */
	public static function notify_admin( array $reservation, string $subject, string $template = 'admin-new', array $extra = array() ): bool {
		$emails = Settings::admin_recipients();
		$extra['for_admin'] = true;
		return self::send( implode( ', ', $emails ), $subject, self::render( $template, $reservation, $extra ) );
	}

	/**
	 * Send HTML mail.
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $body    HTML body.
	 * @return bool
	 */
	public static function send( string $to, string $subject, string $body ): bool {
		$recipients = Settings::email_list( $to );
		if ( ! $recipients || '' === $body ) {
			return false;
		}
		add_filter( 'wp_mail_from', array( __CLASS__, 'from_email' ) );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ) );
		add_filter( 'wp_mail_content_type', array( __CLASS__, 'html_type' ) );
		$sent = (bool) wp_mail( $recipients, $subject, $body );
		remove_filter( 'wp_mail_from', array( __CLASS__, 'from_email' ) );
		remove_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ) );
		remove_filter( 'wp_mail_content_type', array( __CLASS__, 'html_type' ) );
		return $sent;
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
