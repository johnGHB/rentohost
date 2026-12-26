<?php
/**
 * Date helpers in the site timezone.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Class Dates
 */
class Dates {

	/**
	 * Parse a Y-m-d string into a DateTimeImmutable in site TZ.
	 *
	 * @param string $date Date string.
	 * @return \DateTimeImmutable|null
	 */
	public static function parse( string $date ): ?\DateTimeImmutable {
		$tz = wp_timezone();
		$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d', $date, $tz );
		if ( ! $dt ) {
			return null;
		}
		return $dt->setTime( 0, 0, 0 );
	}

	/**
	 * Inclusive start, exclusive end night list (hotel nights).
	 *
	 * @param string $check_in  Y-m-d.
	 * @param string $check_out Y-m-d.
	 * @return string[]
	 */
	public static function nights( string $check_in, string $check_out ): array {
		$start = self::parse( $check_in );
		$end   = self::parse( $check_out );
		if ( ! $start || ! $end || $end <= $start ) {
			return array();
		}

		$nights = array();
		$cursor = $start;
		while ( $cursor < $end ) {
			$nights[] = $cursor->format( 'Y-m-d' );
			$cursor   = $cursor->modify( '+1 day' );
		}
		return $nights;
	}

	/**
	 * ISO-8601 weekday bit for a date. Sunday = 1, Monday = 2, ... Saturday = 64.
	 *
	 * @param string $date Y-m-d.
	 * @return int
	 */
	public static function weekday_bit( string $date ): int {
		$dt = self::parse( $date );
		if ( ! $dt ) {
			return 0;
		}
		$w = (int) $dt->format( 'w' ); // 0 (Sun) - 6 (Sat).
		return 1 << $w;
	}

	/**
	 * Validate a guest stay.
	 *
	 * @param string $check_in  Y-m-d.
	 * @param string $check_out Y-m-d.
	 * @param int    $min_nights Minimum nights.
	 * @param int    $max_nights Maximum nights. Zero means no maximum.
	 * @return true|\WP_Error
	 */
	public static function validate_stay( string $check_in, string $check_out, int $min_nights = 1, int $max_nights = 0 ) {
		$nights = self::nights( $check_in, $check_out );
		if ( empty( $nights ) ) {
			return new \WP_Error( 'rh_invalid_dates', __( 'Check-out must be after check-in.', 'rentbyhosting' ) );
		}
		$today = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		if ( $check_in < $today ) {
			return new \WP_Error( 'rh_past_dates', __( 'Check-in cannot be in the past.', 'rentbyhosting' ) );
		}
		if ( count( $nights ) < $min_nights ) {
			return new \WP_Error(
				'rh_min_nights',
				sprintf(
					/* translators: %d: minimum nights */
					__( 'This stay requires at least %d night(s).', 'rentbyhosting' ),
					$min_nights
				)
			);
		}
		if ( $max_nights > 0 && count( $nights ) > $max_nights ) {
			return new \WP_Error(
				'rh_max_nights',
				sprintf(
					/* translators: %d: maximum nights */
					__( 'This stay cannot exceed %d night(s).', 'rentbyhosting' ),
					$max_nights
				)
			);
		}
		return true;
	}
}
