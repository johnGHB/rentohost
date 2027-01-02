<?php
/**
 * Venmo payment handoff. Venmo does not report payments, so an admin confirms them.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Payments;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Availability\Ledger;
use RentByHosting\Booking\Cancellation;
use RentByHosting\Booking\Engine as BookingEngine;
use RentByHosting\Booking\Store;
use RentByHosting\Database\Schema;
use RentByHosting\Settings;

/**
 * Class Venmo
 */
class Venmo {

	public const FEE_NAME = 'Venmo transaction fee';

	public const DEFAULT_DEADLINE_MINUTES = 60;
	public const DEFAULT_REMINDER_HOURS   = 12;
	public const DEFAULT_CUTOFF_HOURS     = 24;
	public const MAX_REMINDERS            = 3;

	/**
	 * Gateway reference prefix that version 1.3.181 used for reported payments.
	 */
	private const LEGACY_SENT_PREFIX = 'guest reported sent ';

	/**
	 * Register handoff handlers and background checks.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'handle_request' ) );
		add_action( 'rh_expire_holds', array( __CLASS__, 'run_checks' ) );
	}

	/**
	 * Configured Venmo transaction fee percent.
	 *
	 * @return float
	 */
	public static function fee_percent(): float {
		return max( 0, min( 100, round( (float) Settings::get( 'venmo_fee_percent', 3 ), 4 ) ) );
	}

	/**
	 * Whether the reservation already includes the Venmo fee line.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function has_fee( array $reservation ): bool {
		foreach ( (array) ( $reservation['items'] ?? array() ) as $item ) {
			if ( self::FEE_NAME === (string) ( $item['name'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Add the Venmo transaction fee to a pending reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return array
	 */
	public static function apply_fee( array $reservation ): array {
		$reservation = Stripe::remove_fee( PayPal::remove_fee( $reservation ) );
		if ( self::has_fee( $reservation ) ) {
			return $reservation;
		}

		$percent = self::fee_percent();
		$fee     = round( (float) $reservation['amount_due'] * ( $percent / 100 ), 2 );
		if ( $percent <= 0 || $fee <= 0 ) {
			return $reservation;
		}

		Store::add_item(
			(int) $reservation['id'],
			array(
				'fee_id' => 0,
				'name'   => self::FEE_NAME,
				'amount' => $fee,
				'qty'    => 1,
			)
		);
		Store::update_totals(
			(int) $reservation['id'],
			array(
				'fees_total'  => round( (float) $reservation['fees_total'] + $fee, 2 ),
				'grand_total' => round( (float) $reservation['grand_total'] + $fee, 2 ),
				'amount_due'  => round( (float) $reservation['amount_due'] + $fee, 2 ),
			)
		);

		$updated = Store::get( (int) $reservation['id'] );
		return $updated ? $updated : $reservation;
	}

	/**
	 * Remove the Venmo transaction fee from a pending reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return array
	 */
	public static function remove_fee( array $reservation ): array {
		if ( ! self::has_fee( $reservation ) ) {
			return $reservation;
		}

		$fee = Store::remove_item_named( (int) $reservation['id'], self::FEE_NAME );
		Store::update_totals(
			(int) $reservation['id'],
			array(
				'fees_total'  => max( 0, round( (float) $reservation['fees_total'] - $fee, 2 ) ),
				'grand_total' => max( 0, round( (float) $reservation['grand_total'] - $fee, 2 ) ),
				'amount_due'  => max( 0, round( (float) $reservation['amount_due'] - $fee, 2 ) ),
			)
		);

		$updated = Store::get( (int) $reservation['id'] );
		return $updated ? $updated : $reservation;
	}

	/**
	 * Saved Venmo ID, without a leading @.
	 *
	 * @return string
	 */
	public static function identity(): string {
		return self::sanitize_identity( (string) Settings::get( 'venmo_id', '' ) );
	}

	/**
	 * Saved Venmo ID as shown to guests.
	 *
	 * @return string
	 */
	public static function display_identity(): string {
		return self::format_identity( self::identity() );
	}

	/**
	 * Venmo ID as shown to people.
	 *
	 * @param string $id Venmo ID.
	 * @return string
	 */
	public static function format_identity( string $id ): string {
		return ( '' === $id || is_email( $id ) || preg_match( '/^\d{10,}$/', $id ) ) ? $id : '@' . $id;
	}

	/**
	 * Normalize a Venmo username, email, phone, or profile URL.
	 *
	 * @param mixed $value Raw Venmo ID.
	 * @return string
	 */
	public static function sanitize_identity( $value ): string {
		$id = trim( sanitize_text_field( (string) $value ) );
		if ( '' === $id ) {
			return '';
		}

		if ( preg_match( '#(?:https?://)?(?:www\.)?(?:account\.)?venmo\.com/#i', $id ) ) {
			$url = $id;
			if ( ! preg_match( '#^https?://#i', $url ) ) {
				$url = 'https://' . ltrim( $url, '/' );
			}
			$parts = wp_parse_url( $url );
			if ( ! empty( $parts['query'] ) ) {
				$query = array();
				parse_str( (string) $parts['query'], $query );
				if ( ! empty( $query['recipients'] ) ) {
					$id = (string) $query['recipients'];
				}
			}
			if ( $id === trim( sanitize_text_field( (string) $value ) ) && ! empty( $parts['path'] ) ) {
				$segments = array_values( array_filter( explode( '/', trim( (string) $parts['path'], '/' ) ) ) );
				if ( $segments ) {
					$last = (string) end( $segments );
					if ( 'u' === strtolower( (string) ( $segments[0] ?? '' ) ) && ! empty( $segments[1] ) ) {
						$id = (string) $segments[1];
					} elseif ( ! in_array( strtolower( $last ), array( 'pay', 'payment-link', 'u', 'account', 'code' ), true ) ) {
						$id = $last;
					}
				}
			}
			$id = trim( $id );
		}

		$id = ltrim( $id, '@' );
		$id = trim( $id );

		if ( is_email( $id ) ) {
			return $id;
		}

		$digits = preg_replace( '/\D+/', '', $id );
		if ( is_string( $digits ) && strlen( $digits ) >= 10 && preg_match( '/^[+\d\s().-]+$/', $id ) ) {
			return $digits;
		}

		// Venmo usernames cannot contain dots. A website-style suffix such as .com is not part of the handle.
		if ( preg_match( '/^([A-Za-z0-9_-]{5,30})\.[A-Za-z]{2,}$/', $id, $matches ) ) {
			$id = $matches[1];
		}

		$id = preg_replace( '/[^A-Za-z0-9_-]/', '', $id );
		return is_string( $id ) ? $id : '';
	}

	/**
	 * Whether the current request is the Venmo handoff or return page.
	 *
	 * @return bool
	 */
	public static function is_handoff_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return ! empty( $_GET['rh_venmo'] );
	}

	/**
	 * Start a Venmo payment and return the handoff URL.
	 *
	 * @param array $reservation Reservation.
	 * @return array|\WP_Error
	 */
	public static function create_order( array $reservation ) {
		$identity = self::identity();
		if ( '' === $identity ) {
			return new \WP_Error( 'rh_venmo', __( 'Venmo ID has not been set.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		if ( self::is_reported( $reservation ) ) {
			return self::reported_error();
		}
		if ( ! self::is_available( $reservation ) ) {
			return self::unavailable_error();
		}

		$id          = (int) $reservation['id'];
		$reservation = self::apply_fee( $reservation );
		if ( ! self::is_waiting( $reservation ) ) {
			self::clear_deadline( $id );
			Store::update_gateway( $id, 'venmo', (string) $reservation['code'] );
		}
		Ledger::keep_hold( $id );
		// Returning to the Venmo page keeps the original deadline.
		self::start_deadline( $id );

		return array(
			'redirect' => self::handoff_url( $reservation ),
			'method'   => 'venmo',
		);
	}

	/**
	 * Venmo payment website URL for this reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return string
	 */
	public static function payment_url( array $reservation ): string {
		$note = sprintf(
			/* translators: %s: reservation code */
			__( 'Reservation %s', 'rentbyhosting' ),
			(string) $reservation['code']
		);

		return add_query_arg(
			array(
				'txn'        => 'pay',
				'recipients' => self::identity(),
				'amount'     => number_format( (float) $reservation['amount_due'], 2, '.', '' ),
				'note'       => $note,
			),
			'https://account.venmo.com/payment-link'
		);
	}

	/**
	 * Site URL that sends the guest to Venmo and receives the return.
	 *
	 * @param array $reservation Reservation.
	 * @return string
	 */
	public static function handoff_url( array $reservation ): string {
		return add_query_arg(
			array(
				'rh_venmo' => (string) ( $reservation['code'] ?? '' ),
				'rh_token' => (string) ( $reservation['hold_token'] ?? '' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Confirmation page shown after the guest reports sending the Venmo payment.
	 *
	 * @param array $reservation Reservation.
	 * @return string
	 */
	public static function success_url( array $reservation ): string {
		return add_query_arg(
			array(
				'rh_confirmation' => '1',
				'rh_pay'          => 'venmo',
				'rh_code'         => (string) ( $reservation['code'] ?? '' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * URL used when Venmo payment is unsuccessful.
	 *
	 * @param array $reservation Reservation.
	 * @return string
	 */
	public static function cancel_url( array $reservation ): string {
		return add_query_arg(
			array(
				'rh_venmo_cancel' => (string) ( $reservation['code'] ?? '' ),
				'rh_token'        => (string) ( $reservation['hold_token'] ?? '' ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Handle the guest reporting a sent or unsuccessful Venmo payment.
	 * The hold token in the URL authorizes these requests.
	 */
	public static function handle_request(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
		if ( ! empty( $_GET['rh_venmo_cancel'] ) ) {
			$code  = sanitize_text_field( wp_unslash( $_GET['rh_venmo_cancel'] ) );
			$token = sanitize_text_field( wp_unslash( $_GET['rh_token'] ?? '' ) );
			self::cancel_unsuccessful( $code, $token );
			wp_safe_redirect(
				add_query_arg(
					array(
						'rh_confirmation' => '1',
						'rh_code'         => $code,
					),
					home_url( '/' )
				)
			);
			exit;
		}

		if ( self::is_handoff_request() && ! empty( $_POST['rh_venmo_report'] ) ) {
			$row = self::handoff_reservation();
			if ( ! $row ) {
				return;
			}
			if ( ! self::is_reported( $row ) ) {
				$sender = self::sanitize_sender( sanitize_text_field( wp_unslash( $_POST['rh_venmo_sender'] ?? '' ) ) );
				if ( '' === $sender ) {
					wp_safe_redirect( add_query_arg( 'rh_venmo_error', '1', self::handoff_url( $row ) ) );
					exit;
				}
				self::report_sent( $row, $sender );
			}
			wp_safe_redirect( self::success_url( $row ), 303 );
			exit;
		}

		// Links from the earlier one-click flow now open the page that asks for the sender.
		if ( ! empty( $_GET['rh_pay'] ) && ! empty( $_GET['rh_token'] ) && 'venmo' === sanitize_key( wp_unslash( $_GET['rh_pay'] ) ) ) {
			wp_safe_redirect(
				self::handoff_url(
					array(
						'code'       => sanitize_text_field( wp_unslash( $_GET['rh_code'] ?? '' ) ),
						'hold_token' => sanitize_text_field( wp_unslash( $_GET['rh_token'] ) ),
					)
				)
			);
			exit;
		}
		// phpcs:enable
	}

	/**
	 * Normalize the Venmo username, email, or phone the guest paid from.
	 *
	 * @param string $value Raw value.
	 * @return string Empty when the value is not usable.
	 */
	public static function sanitize_sender( string $value ): string {
		$value = trim( $value );
		if ( '' === $value || strlen( $value ) > 191 ) {
			return '';
		}
		if ( is_email( $value ) ) {
			return sanitize_email( $value );
		}
		if ( preg_match( '/^[+\d\s().-]+$/', $value ) ) {
			$digits = (string) preg_replace( '/\D+/', '', $value );
			return strlen( $digits ) >= 10 && strlen( $digits ) <= 15 ? $digits : '';
		}
		if ( preg_match( '#venmo\.com/#i', $value ) ) {
			$value = self::sanitize_identity( $value );
		}
		$value = ltrim( $value, '@' );
		return preg_match( '/^[A-Za-z0-9_-]{3,30}$/', $value ) ? $value : '';
	}

	/**
	 * Record that the guest says the payment was sent. The reservation stays pending for admin review.
	 *
	 * @param array  $reservation Reservation.
	 * @param string $sender      Venmo account the guest paid from.
	 * @return bool Whether this call recorded the report.
	 */
	public static function report_sent( array $reservation, string $sender ): bool {
		global $wpdb;

		$table = Schema::table( 'reservations' );
		$id    = (int) $reservation['id'];
		$now   = current_time( 'mysql' );
		$saved = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET venmo_sender = %s, venmo_reported_at = %s, venmo_reminded_at = %s, venmo_reminders = 0, updated_at = %s
				WHERE id = %d AND status = 'pending' AND gateway = 'venmo' AND venmo_reported_at IS NULL",
				$sender,
				$now,
				$now,
				$now,
				$id
			)
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $saved ) {
			return false;
		}

		Ledger::keep_hold( $id );
		$updated = Store::get( $id );
		if ( $updated ) {
			do_action( 'rh_venmo_payment_reported', $updated );
		}
		return true;
	}

	/**
	 * Whether this is a pending Venmo reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function is_waiting( array $reservation ): bool {
		return 'pending' === ( $reservation['status'] ?? '' ) && 'venmo' === (string) ( $reservation['gateway'] ?? '' );
	}

	/**
	 * Whether the guest reported sending the Venmo payment.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function is_reported( array $reservation ): bool {
		return self::is_waiting( $reservation ) && ( ! empty( $reservation['venmo_reported_at'] ) || self::is_legacy_report( $reservation ) );
	}

	/**
	 * Whether the reservation expired before the guest reported a Venmo payment.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function is_expired( array $reservation ): bool {
		return 'expired' === ( $reservation['status'] ?? '' ) && 'venmo' === (string) ( $reservation['gateway'] ?? '' ) && ! empty( $reservation['venmo_deadline'] );
	}

	/**
	 * Whether a report was stored in the gateway reference by version 1.3.181.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	private static function is_legacy_report( array $reservation ): bool {
		return 0 === strpos( (string) ( $reservation['gateway_ref'] ?? '' ), self::LEGACY_SENT_PREFIX );
	}

	/**
	 * Error shown when a guest tries to pay again after reporting a Venmo payment.
	 *
	 * @return \WP_Error
	 */
	public static function reported_error(): \WP_Error {
		return new \WP_Error( 'rh_payment_review', __( 'We are verifying your Venmo payment. Please do not pay again.', 'rentbyhosting' ), array( 'status' => 409 ) );
	}

	/**
	 * Minutes a guest has to pay with Venmo and report it.
	 *
	 * @param mixed $value Optional raw value.
	 * @return int
	 */
	public static function deadline_minutes( $value = null ): int {
		$value = null === $value ? Settings::get( 'venmo_deadline_minutes', self::DEFAULT_DEADLINE_MINUTES ) : $value;
		return max( 15, min( 1440, (int) $value ) );
	}

	/**
	 * Hours between admin reminders for a reported payment. Zero turns reminders off.
	 *
	 * @param mixed $value Optional raw value.
	 * @return int
	 */
	public static function reminder_hours( $value = null ): int {
		$value = null === $value ? Settings::get( 'venmo_reminder_hours', self::DEFAULT_REMINDER_HOURS ) : $value;
		return max( 0, min( 168, (int) $value ) );
	}

	/**
	 * Hours before check-in when Venmo stops being offered. Zero always offers Venmo.
	 *
	 * @param mixed $value Optional raw value.
	 * @return int
	 */
	public static function cutoff_hours( $value = null ): int {
		$value = null === $value ? Settings::get( 'venmo_cutoff_hours', self::DEFAULT_CUTOFF_HOURS ) : $value;
		return max( 0, min( 720, (int) $value ) );
	}

	/**
	 * Whether Venmo can be used for this reservation.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function is_available( array $reservation ): bool {
		if ( self::is_waiting( $reservation ) ) {
			return true;
		}
		$hours    = self::cutoff_hours();
		$check_in = Cancellation::check_in_datetime( $reservation );
		if ( $hours <= 0 || ! $check_in ) {
			return true;
		}
		return $check_in->getTimestamp() - time() >= $hours * HOUR_IN_SECONDS;
	}

	/**
	 * Error shown when check-in is too close for a manually reviewed payment.
	 *
	 * @return \WP_Error
	 */
	public static function unavailable_error(): \WP_Error {
		return new \WP_Error( 'rh_venmo_unavailable', __( 'Venmo is not available this close to check-in. Please choose another payment method.', 'rentbyhosting' ), array( 'status' => 409 ) );
	}

	/**
	 * Add whether Venmo is offered to a reservation sent to checkout.
	 *
	 * @param array $reservation Reservation.
	 * @return array
	 */
	public static function with_availability( array $reservation ): array {
		$reservation['venmo_available'] = self::is_available( $reservation );
		return $reservation;
	}

	/**
	 * Forget the payment deadline after the guest switches to another payment method.
	 *
	 * @param int $reservation_id Reservation ID.
	 */
	public static function clear_deadline( int $reservation_id ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'reservations' ), array( 'venmo_deadline' => null ), array( 'id' => $reservation_id ) );
	}

	/**
	 * Start the payment deadline and email the guest instructions.
	 *
	 * @param int $reservation_id Reservation ID.
	 */
	private static function start_deadline( int $reservation_id ): void {
		global $wpdb;

		$table    = Schema::table( 'reservations' );
		$deadline = self::local_time( time() + self::deadline_minutes() * MINUTE_IN_SECONDS );
		$saved    = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET venmo_deadline = %s WHERE id = %d AND status = 'pending' AND gateway = 'venmo' AND venmo_deadline IS NULL AND reopened_at IS NULL",
				$deadline,
				$reservation_id
			)
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $saved ) {
			return;
		}
		Ledger::keep_hold( $reservation_id );
		$updated = Store::get( $reservation_id );
		if ( $updated ) {
			\RentByHosting\Notifications\Mailer::notify_payment_started( $updated );
			do_action( 'rh_venmo_payment_started', $updated );
		}
	}

	/**
	 * Expire unreported Venmo payments and remind admins about reported ones.
	 */
	public static function run_checks(): void {
		global $wpdb;

		$table = Schema::table( 'reservations' );
		$now   = current_time( 'mysql' );

		$legacy = $wpdb->get_results( "SELECT id, code, gateway_ref FROM {$table} WHERE status = 'pending' AND gateway = 'venmo' AND venmo_deadline IS NULL AND venmo_reported_at IS NULL AND reopened_at IS NULL", ARRAY_A ) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $legacy as $row ) {
			if ( self::is_legacy_report( $row ) ) {
				$wpdb->update(
					$table,
					array(
						'gateway_ref'       => (string) $row['code'],
						'venmo_reported_at' => $now,
						'venmo_reminded_at' => $now,
					),
					array( 'id' => (int) $row['id'] )
				);
				Ledger::keep_hold( (int) $row['id'] );
			} else {
				self::start_deadline( (int) $row['id'] );
			}
		}

		$overdue = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE status = 'pending' AND gateway = 'venmo' AND venmo_reported_at IS NULL AND venmo_deadline IS NOT NULL AND venmo_deadline <= %s",
				$now
			)
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $overdue as $id ) {
			self::expire( (int) $id );
		}

		$hours = self::reminder_hours();
		if ( $hours <= 0 ) {
			return;
		}
		$cutoff = self::local_time( time() - $hours * HOUR_IN_SECONDS );
		$due    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE status = 'pending' AND gateway = 'venmo' AND venmo_reported_at IS NOT NULL AND venmo_reminded_at <= %s AND venmo_reminders < %d AND reopened_at IS NULL ORDER BY venmo_reported_at ASC",
				$cutoff,
				self::MAX_REMINDERS
			)
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$reminders = array();
		foreach ( $due as $id ) {
			$claimed = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET venmo_reminded_at = %s, venmo_reminders = venmo_reminders + 1 WHERE id = %d AND status = 'pending' AND venmo_reminded_at <= %s",
					$now,
					(int) $id,
					$cutoff
				)
			); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row = $claimed ? Store::get( (int) $id ) : null;
			if ( $row ) {
				$reminders[] = $row;
			}
		}
		if ( $reminders ) {
			do_action( 'rh_venmo_review_reminder', $reminders );
		}
	}

	/**
	 * Expire a Venmo reservation whose deadline passed without a reported payment.
	 *
	 * @param int $reservation_id Reservation ID.
	 */
	private static function expire( int $reservation_id ): void {
		global $wpdb;

		$table   = Schema::table( 'reservations' );
		$now     = current_time( 'mysql' );
		$expired = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'expired', updated_at = %s WHERE id = %d AND status = 'pending' AND gateway = 'venmo' AND venmo_reported_at IS NULL AND venmo_deadline <= %s",
				$now,
				$reservation_id,
				$now
			)
		); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $expired ) {
			return;
		}
		Ledger::release_reservation( $reservation_id );
		$updated = Store::get( $reservation_id );
		if ( $updated ) {
			do_action( 'rh_venmo_payment_expired', $updated );
		}
	}

	/**
	 * Expire this reservation now if its deadline has passed.
	 *
	 * @param array $reservation Reservation.
	 * @return array Current reservation.
	 */
	public static function expire_if_overdue( array $reservation ): array {
		if ( ! self::is_waiting( $reservation ) || self::is_reported( $reservation ) || empty( $reservation['venmo_deadline'] ) ) {
			return $reservation;
		}
		if ( (string) $reservation['venmo_deadline'] > current_time( 'mysql' ) ) {
			return $reservation;
		}
		self::expire( (int) $reservation['id'] );
		return Store::get( (int) $reservation['id'] ) ?: $reservation;
	}

	/**
	 * Site-local datetime for a timestamp.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private static function local_time( int $timestamp ): string {
		return ( new \DateTimeImmutable( '@' . $timestamp ) )->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Readable form of a stored site-local datetime.
	 *
	 * @param string $value Stored datetime.
	 * @return string
	 */
	public static function format_time( string $value ): string {
		$time = '' === $value ? false : \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $value, wp_timezone() );
		return $time ? (string) wp_date( 'M j, Y g:i A T', $time->getTimestamp(), wp_timezone() ) : '';
	}

	/**
	 * Cancel a pending Venmo reservation after an unsuccessful payment.
	 *
	 * @param string $code  Reservation code.
	 * @param string $token Hold token.
	 * @return array|\WP_Error|true
	 */
	public static function cancel_unsuccessful( string $code, string $token ) {
		$row = $code ? Store::get_by_code( $code ) : null;
		if ( ! $row ) {
			return true;
		}
		if ( ! self::is_waiting( $row ) || self::is_reported( $row ) ) {
			return new \WP_Error( 'rh_keep', __( 'This reservation cannot be cancelled.', 'rentbyhosting' ) );
		}

		$expected = (string) ( $row['hold_token'] ?? '' );
		if ( '' === $expected || ! hash_equals( $expected, $token ) ) {
			return new \WP_Error( 'rh_keep', __( 'This reservation cannot be cancelled.', 'rentbyhosting' ) );
		}

		return BookingEngine::cancel_unpaid( (int) $row['id'] );
	}

	/**
	 * Pending Venmo reservation for the handoff page, or null.
	 *
	 * @return array|null
	 */
	public static function handoff_reservation(): ?array {
		$row = self::page_reservation();
		return $row && self::is_waiting( $row ) && ! BookingEngine::is_reopened( $row ) ? $row : null;
	}

	/**
	 * Pending or expired Venmo reservation for the handoff page, or null.
	 *
	 * @return array|null
	 */
	public static function page_reservation(): ?array {
		if ( ! self::is_handoff_request() ) {
			return null;
		}

		$code  = sanitize_text_field( wp_unslash( $_GET['rh_venmo'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = sanitize_text_field( wp_unslash( $_GET['rh_token'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$row   = $code ? Store::get_by_code( $code ) : null;
		if ( ! $row ) {
			return null;
		}

		$expected = (string) ( $row['hold_token'] ?? '' );
		if ( '' === $expected || ! hash_equals( $expected, $token ) ) {
			return null;
		}

		$row = self::expire_if_overdue( $row );
		return self::is_waiting( $row ) || self::is_expired( $row ) ? $row : null;
	}
}
