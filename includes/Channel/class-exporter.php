<?php
/**
 * Outbound iCal feeds per condo unit.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Channel;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Booking\Store;
use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Support\Dates;

/**
 * Class Exporter
 */
class Exporter {

	/**
	 * Register rewrite + query vars.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'render' ) );
	}

	/**
	 * Whether the outbound export link is enabled for a unit.
	 *
	 * @param int $unit_id Unit ID.
	 * @return bool
	 */
	public static function is_enabled( int $unit_id ): bool {
		return ! get_post_meta( $unit_id, '_rh_ical_export_disabled', true );
	}

	/**
	 * Public feed URL for a unit (REST — no custom rewrite / .htaccess flush).
	 *
	 * @param int $unit_id Unit ID.
	 * @return string
	 */
	public static function url( int $unit_id ): string {
		if ( ! self::is_enabled( $unit_id ) ) {
			return '';
		}
		$token = get_post_meta( $unit_id, '_rh_ical_token', true );
		if ( ! $token ) {
			$token = wp_generate_password( 24, false, false );
			update_post_meta( $unit_id, '_rh_ical_token', $token );
		}
		return add_query_arg(
			array(
				'rh_ical_unit'  => $unit_id,
				'rh_ical_token' => $token,
			),
			home_url( '/' )
		);
	}

	/**
	 * Issue a new outbound export token so the previous URL stops working.
	 *
	 * @param int $unit_id Unit ID.
	 */
	public static function regenerate( int $unit_id ): void {
		delete_post_meta( $unit_id, '_rh_ical_export_disabled' );
		update_post_meta( $unit_id, '_rh_ical_token', wp_generate_password( 24, false, false ) );
	}

	/**
	 * Disable the outbound export link and invalidate the current token.
	 *
	 * @param int $unit_id Unit ID.
	 */
	public static function disable( int $unit_id ): void {
		delete_post_meta( $unit_id, '_rh_ical_token' );
		update_post_meta( $unit_id, '_rh_ical_export_disabled', 1 );
	}

	/**
	 * Restore a deleted outbound export link with a new token.
	 *
	 * @param int $unit_id Unit ID.
	 */
	public static function enable( int $unit_id ): void {
		delete_post_meta( $unit_id, '_rh_ical_export_disabled' );
		self::url( $unit_id );
	}

	/**
	 * REST callback for an outbound feed.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_feed( \WP_REST_Request $request ) {
		$unit_id = (int) $request['unit_id'];
		$token   = (string) $request->get_param( 'token' );
		$ics     = self::authorized_feed( $unit_id, $token );
		if ( is_wp_error( $ics ) ) {
			return $ics;
		}

		add_filter(
			'rest_pre_serve_request',
			static function () use ( $ics, $unit_id ) {
				header( 'Content-Type: text/calendar; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="unit-' . $unit_id . '.ics"' );
				echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				return true;
			}
		);

		return new \WP_REST_Response( null, 200 );
	}

	/**
	 * Legacy query-string fallback: ?rh_ical_unit=1&rh_ical_token=...
	 */
	public static function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$unit_id = isset( $_GET['rh_ical_unit'] ) ? (int) $_GET['rh_ical_unit'] : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = isset( $_GET['rh_ical_token'] ) ? sanitize_text_field( wp_unslash( $_GET['rh_ical_token'] ) ) : '';
		if ( ! $unit_id || ! $token ) {
			return;
		}

		$ics = self::authorized_feed( $unit_id, $token );
		if ( is_wp_error( $ics ) ) {
			status_header( 404 );
			exit;
		}

		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="unit-' . $unit_id . '.ics"' );
		echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Validate token and build ICS.
	 *
	 * @param int    $unit_id Unit ID.
	 * @param string $token   Export token.
	 * @return string|\WP_Error
	 */
	public static function authorized_feed( int $unit_id, string $token ) {
		$stored = (string) get_post_meta( $unit_id, '_rh_ical_token', true );
		$post   = get_post( $unit_id );
		if ( ! $post || CondoUnit::SLUG !== $post->post_type || ! $stored || ! hash_equals( $stored, $token ) ) {
			return new \WP_Error( 'rh_ical', __( 'Calendar not found.', 'rentbyhosting' ), array( 'status' => 404 ) );
		}
		return self::build( $unit_id );
	}

	/**
	 * Build VCALENDAR body from confirmed reservations made in RentByHosting.
	 *
	 * @param int $unit_id Unit ID.
	 * @return string
	 */
	public static function build( int $unit_id ): string {
		$from   = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-1 year' )->format( 'Y-m-d' );
		$blocks = array();
		foreach ( Store::confirmed_for_export( $unit_id, $from ) as $stay ) {
			$check_in = max( $from, (string) $stay['check_in'] );
			foreach ( Dates::nights( $check_in, (string) $stay['check_out'] ) as $night ) {
				$blocks[] = array( 'stay_date' => $night );
			}
		}
		$ranges = self::collapse_ranges( $blocks );
		$host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$title  = get_the_title( $unit_id );
		$lines  = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//RentByHosting//PMS//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::escape( $title ),
		);

		foreach ( $ranges as $range ) {
			$uid   = 'rh-' . $unit_id . '-' . $range['start'] . '-' . $range['end'] . '@' . $host;
			$start = str_replace( '-', '', $range['start'] );
			$end   = str_replace( '-', '', $range['end_exclusive'] );
			$stamp = gmdate( 'Ymd\THis\Z' );
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . $uid;
			$lines[] = 'DTSTAMP:' . $stamp;
			$lines[] = 'DTSTART;VALUE=DATE:' . $start;
			$lines[] = 'DTEND;VALUE=DATE:' . $end;
			$lines[] = 'SUMMARY:' . self::escape( sprintf( __( 'Booked: %s', 'rentbyhosting' ), $title ) );
			$lines[] = 'TRANSP:OPAQUE';
			$lines[] = 'END:VEVENT';
		}

		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Collapse consecutive booked nights into DTSTART/DTEND ranges.
	 *
	 * @param array $blocks Ledger rows.
	 * @return array
	 */
	private static function collapse_ranges( array $blocks ): array {
		$dates = array();
		foreach ( $blocks as $block ) {
			$dates[ $block['stay_date'] ] = true;
		}
		ksort( $dates );
		$dates  = array_keys( $dates );
		$ranges = array();
		$start  = null;
		$prev   = null;

		foreach ( $dates as $date ) {
			if ( null === $start ) {
				$start = $date;
				$prev  = $date;
				continue;
			}
			$expected = gmdate( 'Y-m-d', strtotime( $prev . ' +1 day' ) );
			if ( $date === $expected ) {
				$prev = $date;
				continue;
			}
			$ranges[] = array(
				'start'         => $start,
				'end'           => $prev,
				'end_exclusive' => gmdate( 'Y-m-d', strtotime( $prev . ' +1 day' ) ),
			);
			$start = $date;
			$prev  = $date;
		}

		if ( null !== $start ) {
			$ranges[] = array(
				'start'         => $start,
				'end'           => $prev,
				'end_exclusive' => gmdate( 'Y-m-d', strtotime( $prev . ' +1 day' ) ),
			);
		}

		return $ranges;
	}

	/**
	 * Escape ICS text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function escape( string $text ): string {
		$text = str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\\n' ), $text );
		return $text;
	}
}
