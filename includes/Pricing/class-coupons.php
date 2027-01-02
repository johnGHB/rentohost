<?php
/**
 * Coupon codes stored in plugin settings.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Pricing;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Settings;

/**
 * Class Coupons
 */
class Coupons {

	/**
	 * Saved coupons.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function all(): array {
		$stored = Settings::get( 'coupons', array() );
		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * Sanitize posted coupon rows.
	 *
	 * @param mixed $posted Posted rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize( $posted ): array {
		if ( ! is_array( $posted ) ) {
			return array();
		}

		$existing = array();
		foreach ( self::all() as $coupon ) {
			$code = self::normalize_code( (string) ( $coupon['code'] ?? '' ) );
			if ( '' !== $code ) {
				$existing[ $code ] = $coupon;
			}
		}

		$clean = array();
		$seen  = array();
		foreach ( $posted as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$code = self::normalize_code( (string) ( $row['code'] ?? '' ) );
			if ( '' === $code || isset( $seen[ $code ] ) ) {
				continue;
			}

			$discount_type = sanitize_key( (string) ( $row['discount_type'] ?? 'percent' ) );
			if ( ! in_array( $discount_type, array( 'percent', 'fixed' ), true ) ) {
				$discount_type = 'percent';
			}

			$percent = max( 0, min( 100, round( (float) ( $row['discount_percent'] ?? 0 ), 4 ) ) );
			$amount  = max( 0, round( (float) ( $row['discount_amount'] ?? 0 ), 2 ) );
			if ( 'fixed' === $discount_type ) {
				if ( $amount <= 0 ) {
					continue;
				}
				$percent = 0;
			} elseif ( $percent <= 0 ) {
				continue;
			} else {
				$amount = 0;
			}

			$type = sanitize_key( (string) ( $row['expiry_type'] ?? 'period' ) );
			if ( ! in_array( $type, array( 'period', 'date', 'range' ), true ) ) {
				$type = 'period';
			}

			$unit = sanitize_key( (string) ( $row['period_unit'] ?? 'months' ) );
			if ( ! in_array( $unit, array( 'days', 'weeks', 'months' ), true ) ) {
				$unit = 'months';
			}

			$period     = max( 1, (int) ( $row['period'] ?? 1 ) );
			$starts_on  = sanitize_text_field( (string) ( $row['starts_on'] ?? '' ) );
			$expires_on = sanitize_text_field( (string) ( $row['expires_on'] ?? '' ) );
			if ( 'date' === $type && ! self::valid_date( $expires_on ) ) {
				continue;
			}
			if ( 'range' === $type && ( ! self::valid_date( $starts_on ) || ! self::valid_date( $expires_on ) || $starts_on > $expires_on ) ) {
				continue;
			}

			$created = sanitize_text_field( (string) ( $row['created_at'] ?? '' ) );
			if ( '' === $created && isset( $existing[ $code ]['created_at'] ) ) {
				$created = (string) $existing[ $code ]['created_at'];
			}
			if ( '' === $created ) {
				$created = current_time( 'mysql' );
			}

			$seen[ $code ] = true;
			$clean[]       = array(
				'code'             => $code,
				'discount_type'    => $discount_type,
				'discount_percent' => $percent,
				'discount_amount'  => $amount,
				'expiry_type'      => $type,
				'period'           => $period,
				'period_unit'      => $unit,
				'starts_on'        => 'range' === $type ? $starts_on : '',
				'expires_on'       => in_array( $type, array( 'date', 'range' ), true ) ? $expires_on : '',
				'created_at'       => $created,
			);
		}

		return $clean;
	}

	/**
	 * Find a coupon by code.
	 *
	 * @param string $code Coupon code.
	 * @return array<string, mixed>|null
	 */
	public static function find( string $code ): ?array {
		$code = self::normalize_code( $code );
		if ( '' === $code ) {
			return null;
		}
		foreach ( self::all() as $coupon ) {
			if ( self::normalize_code( (string) ( $coupon['code'] ?? '' ) ) === $code ) {
				return $coupon;
			}
		}
		return null;
	}

	/**
	 * Apply a coupon to a stay subtotal.
	 *
	 * @param float  $subtotal Stay subtotal.
	 * @param string $code     Coupon code.
	 * @return array{code:string,discount:float,percent:float,type:string}|\WP_Error|null
	 */
	public static function apply( float $subtotal, string $code ) {
		$code = self::normalize_code( $code );
		if ( '' === $code ) {
			return null;
		}

		$coupon = self::find( $code );
		if ( ! $coupon ) {
			return new \WP_Error( 'rh_coupon', __( 'That coupon code is not valid.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}
		if ( ! self::is_active( $coupon ) ) {
			return new \WP_Error( 'rh_coupon', __( 'That coupon has expired.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		$stay     = round( max( 0, $subtotal ), 2 );
		$type     = (string) ( $coupon['discount_type'] ?? 'percent' );
		$percent  = 0.0;
		$discount = 0.0;
		if ( 'fixed' === $type ) {
			$discount = min( $stay, max( 0, round( (float) ( $coupon['discount_amount'] ?? 0 ), 2 ) ) );
		} else {
			$type     = 'percent';
			$percent  = max( 0, min( 100, (float) ( $coupon['discount_percent'] ?? 0 ) ) );
			$discount = round( $stay * ( $percent / 100 ), 2 );
		}
		if ( $discount <= 0 ) {
			return new \WP_Error( 'rh_coupon', __( 'That coupon code is not valid.', 'rentbyhosting' ), array( 'status' => 400 ) );
		}

		return array(
			'code'     => $code,
			'discount' => min( $discount, $stay ),
			'percent'  => $percent,
			'type'     => $type,
		);
	}

	/**
	 * Whether a coupon is still within its valid period or date.
	 *
	 * @param array<string, mixed> $coupon Coupon.
	 * @return bool
	 */
	public static function is_active( array $coupon ): bool {
		$now  = new \DateTimeImmutable( 'now', wp_timezone() );
		$type = (string) ( $coupon['expiry_type'] ?? 'period' );

		if ( 'date' === $type ) {
			$date = (string) ( $coupon['expires_on'] ?? '' );
			if ( ! self::valid_date( $date ) ) {
				return false;
			}
			$end = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . ' 23:59:59', wp_timezone() );
			return $end && $now <= $end;
		}

		if ( 'range' === $type ) {
			$starts_on  = (string) ( $coupon['starts_on'] ?? '' );
			$expires_on = (string) ( $coupon['expires_on'] ?? '' );
			if ( ! self::valid_date( $starts_on ) || ! self::valid_date( $expires_on ) || $starts_on > $expires_on ) {
				return false;
			}
			$start = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $starts_on . ' 00:00:00', wp_timezone() );
			$end   = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $expires_on . ' 23:59:59', wp_timezone() );
			return $start && $end && $now >= $start && $now <= $end;
		}

		$created = (string) ( $coupon['created_at'] ?? '' );
		$start   = $created ? \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $created, wp_timezone() ) : false;
		if ( ! $start ) {
			$start = $now;
		}
		$period = max( 1, (int) ( $coupon['period'] ?? 1 ) );
		$unit   = (string) ( $coupon['period_unit'] ?? 'months' );
		if ( ! in_array( $unit, array( 'days', 'weeks', 'months' ), true ) ) {
			$unit = 'months';
		}
		$end = $start->modify( '+' . $period . ' ' . $unit );
		return $end && $now <= $end;
	}

	/**
	 * Normalize a coupon code.
	 *
	 * @param string $code Raw code.
	 * @return string
	 */
	public static function normalize_code( string $code ): string {
		$code = strtoupper( sanitize_text_field( $code ) );
		$code = preg_replace( '/[^A-Z0-9_-]/', '', $code );
		return is_string( $code ) ? substr( $code, 0, 40 ) : '';
	}

	/**
	 * Whether a Y-m-d date is valid.
	 *
	 * @param string $date Date.
	 * @return bool
	 */
	private static function valid_date( string $date ): bool {
		$parsed = \DateTimeImmutable::createFromFormat( 'Y-m-d', $date, wp_timezone() );
		return $parsed && $parsed->format( 'Y-m-d' ) === $date;
	}
}
