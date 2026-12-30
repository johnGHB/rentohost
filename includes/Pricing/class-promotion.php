<?php
/**
 * Special Promotion time period.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Pricing;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Settings;

/**
 * Class Promotion
 */
class Promotion {

	public const DEFAULT_PERIOD = '1m';

	public const NONE = 'none';

	public const NEXT_MONTH = 'next_month';

	/**
	 * Length of each daily and weekly period in days.
	 */
	private const DAYS = array(
		'1d' => 1,
		'2d' => 2,
		'3d' => 3,
		'1w' => 7,
		'2w' => 14,
	);

	/**
	 * Length of each period in months.
	 */
	private const MONTHS = array(
		'1m'         => 1,
		'2m'         => 2,
		'3m'         => 3,
		'6m'         => 6,
		'9m'         => 9,
		'1y'         => 12,
		'2y'         => 24,
		'5y'         => 60,
		'next_month' => 1,
	);

	/**
	 * Time Period choices.
	 *
	 * @return array<string, string>
	 */
	public static function choices(): array {
		return array(
			'none'       => __( 'None', 'rentbyhosting' ),
			'1d'         => __( '1 Day', 'rentbyhosting' ),
			'2d'         => __( '2 Days', 'rentbyhosting' ),
			'3d'         => __( '3 Days', 'rentbyhosting' ),
			'1w'         => __( '1 Week', 'rentbyhosting' ),
			'2w'         => __( '2 Weeks', 'rentbyhosting' ),
			'1m'         => __( '1 Month', 'rentbyhosting' ),
			'2m'         => __( '2 Months', 'rentbyhosting' ),
			'3m'         => __( '3 Months', 'rentbyhosting' ),
			'6m'         => __( '6 Months', 'rentbyhosting' ),
			'9m'         => __( '9 Months', 'rentbyhosting' ),
			'1y'         => __( '1 Year', 'rentbyhosting' ),
			'2y'         => __( '2 Years', 'rentbyhosting' ),
			'5y'         => __( '5 Years', 'rentbyhosting' ),
			'next_month' => __( 'Next Month', 'rentbyhosting' ),
		);
	}

	/**
	 * Keep a period inside the allowed choices.
	 *
	 * @param mixed $period Raw period.
	 */
	public static function sanitize_period( $period ): string {
		$period = is_string( $period ) ? $period : '';
		return ( self::NONE === $period || isset( self::MONTHS[ $period ] ) || isset( self::DAYS[ $period ] ) ) ? $period : self::DEFAULT_PERIOD;
	}

	/**
	 * Whether a promotion is configured.
	 *
	 * @param array<string, mixed> $settings Settings map.
	 */
	public static function is_configured( array $settings ): bool {
		if ( self::NONE === ( $settings['promotion_period'] ?? '' ) ) {
			return false;
		}
		return (int) ( $settings['promotion_percent'] ?? 0 ) > 0 || '' !== trim( (string) ( $settings['promotion_message'] ?? '' ) );
	}

	/**
	 * Start date for a promotion beginning now.
	 *
	 * @param string $period Period key.
	 */
	public static function new_start( string $period ): string {
		if ( self::NONE === $period ) {
			return '';
		}
		$today = self::today();
		if ( self::NEXT_MONTH === $period ) {
			return $today->modify( 'first day of next month' )->format( 'Y-m-d' );
		}
		return $today->format( 'Y-m-d' );
	}

	/**
	 * Start date to keep or assign when settings are saved.
	 *
	 * @param array<string, mixed> $previous Saved settings.
	 * @param array<string, mixed> $current  Settings being saved.
	 * @param bool                 $restart  Whether to restart an ended promotion.
	 */
	public static function resolve_start( array $previous, array $current, bool $restart = false ): string {
		if ( ! self::is_configured( $current ) ) {
			return '';
		}
		$period = self::sanitize_period( $current['promotion_period'] ?? '' );
		$start  = (string) ( $previous['promotion_start'] ?? '' );
		if ( ! self::is_configured( $previous ) || ! self::parse( $start ) || self::sanitize_period( $previous['promotion_period'] ?? '' ) !== $period ) {
			return self::new_start( $period );
		}
		if ( $restart && self::has_ended( $period, $start ) ) {
			return self::new_start( $period );
		}
		return $start;
	}

	/**
	 * Whether the last day of a promotion period has passed.
	 *
	 * @param string $period Period key.
	 * @param string $start  Start date Y-m-d.
	 */
	public static function has_ended( string $period, string $start ): bool {
		$end = self::end_date( $period, $start );
		return '' !== $end && self::today()->format( 'Y-m-d' ) > $end;
	}

	/**
	 * Last day the promotion applies.
	 *
	 * @param string $period Period key.
	 * @param string $start  Start date Y-m-d.
	 */
	public static function end_date( string $period, string $start ): string {
		$date = self::parse( $start );
		if ( ! $date ) {
			return '';
		}
		$period = self::sanitize_period( $period );
		if ( self::NONE === $period ) {
			return '';
		}
		if ( isset( self::DAYS[ $period ] ) ) {
			return $date->modify( '+' . ( self::DAYS[ $period ] - 1 ) . ' days' )->format( 'Y-m-d' );
		}
		$months = self::MONTHS[ $period ];
		$target = $date->modify( 'first day of this month' )->modify( '+' . $months . ' months' );
		$day    = (int) $date->format( 'j' );
		$last   = (int) $target->format( 't' );
		if ( $day > $last ) {
			return $target->format( 'Y-m-t' );
		}
		return $target->setDate( (int) $target->format( 'Y' ), (int) $target->format( 'n' ), $day )->modify( '-1 day' )->format( 'Y-m-d' );
	}

	/**
	 * Whether today falls inside the saved promotion period.
	 */
	public static function is_active(): bool {
		$settings = Settings::all();
		$period   = self::sanitize_period( $settings['promotion_period'] ?? '' );
		if ( self::NONE === $period ) {
			return false;
		}
		$start    = (string) ( $settings['promotion_start'] ?? '' );
		if ( ! self::parse( $start ) ) {
			$start = self::new_start( $period );
		}
		$today = self::today()->format( 'Y-m-d' );
		return $today >= $start && $today <= self::end_date( $period, $start );
	}

	/**
	 * Discount percent for a booking made today.
	 */
	public static function active_percent(): int {
		$percent = Settings::promotion_percent();
		return $percent > 0 && self::is_active() ? $percent : 0;
	}

	/**
	 * Store a start date for a promotion saved before time periods existed.
	 */
	public static function migrate_start(): void {
		$stored = get_option( Settings::OPTION, array() );
		if ( ! is_array( $stored ) || ! self::is_configured( $stored ) || self::parse( (string) ( $stored['promotion_start'] ?? '' ) ) ) {
			return;
		}
		$stored['promotion_period'] = self::sanitize_period( $stored['promotion_period'] ?? '' );
		$stored['promotion_start']  = self::new_start( $stored['promotion_period'] );
		update_option( Settings::OPTION, $stored );
	}

	/**
	 * Today in the site timezone.
	 */
	private static function today(): \DateTimeImmutable {
		return ( new \DateTimeImmutable( 'now', wp_timezone() ) )->setTime( 0, 0, 0 );
	}

	/**
	 * Parse a strict Y-m-d date.
	 *
	 * @param string $date Date.
	 */
	private static function parse( string $date ): ?\DateTimeImmutable {
		$parsed = '' !== $date ? \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() ) : false;
		return $parsed && $parsed->format( 'Y-m-d' ) === $date ? $parsed : null;
	}
}
