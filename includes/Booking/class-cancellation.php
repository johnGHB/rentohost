<?php
/**
 * Cancellation policy, refund quotes, and guest eligibility.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Booking;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Settings;
use RentByHosting\Support\Dates;

/**
 * Class Cancellation
 */
class Cancellation {

	/**
	 * cancelled_by value for a payment cancelled on the provider's site.
	 */
	public const PAYMENT_ACTOR = 'payment';

	/**
	 * Whether the reservation was cancelled because its payment was cancelled.
	 *
	 * @param array $reservation Reservation.
	 */
	public static function is_payment_cancel( array $reservation ): bool {
		return self::PAYMENT_ACTOR === (string) ( $reservation['cancelled_by'] ?? '' );
	}

	/**
	 * Default cancellation rules from the plugin examples.
	 *
	 * @return array<int, array{percent:float,period:int,unit:string,relative_to:string,condition:string}>
	 */
	public static function default_rules(): array {
		return array(
			array(
				'percent'     => 100.0,
				'period'      => 3,
				'unit'        => 'days',
				'relative_to' => 'reservation',
				'condition'   => 'within',
			),
			array(
				'percent'     => 80.0,
				'period'      => 1,
				'unit'        => 'months',
				'relative_to' => 'reservation',
				'condition'   => 'within',
			),
			array(
				'percent'     => 50.0,
				'period'      => 1,
				'unit'        => 'weeks',
				'relative_to' => 'check_in',
				'condition'   => 'within',
			),
		);
	}

	/**
	 * Saved cancellation rules, or the defaults when none are stored.
	 *
	 * @return array<int, array{percent:float,period:int,unit:string,relative_to:string,condition:string}>
	 */
	public static function rules(): array {
		$stored = Settings::get( 'cancellation_rules', null );
		if ( ! is_array( $stored ) ) {
			return self::default_rules();
		}
		return self::sanitize_rules( $stored );
	}

	/**
	 * Fallback return percent when no rule matches.
	 *
	 * @return float
	 */
	public static function default_percent(): float {
		return self::clamp_percent( Settings::get( 'cancellation_default_percent', 0 ) );
	}

	/**
	 * Sanitize posted or stored rules.
	 *
	 * @param mixed $raw Raw rules.
	 * @return array<int, array{percent:float,period:int,unit:string,relative_to:string,condition:string}>
	 */
	public static function sanitize_rules( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$units = array( 'hours', 'days', 'weeks', 'months' );
		$rules = array();

		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$period    = max( 0, (int) ( $row['period'] ?? 0 ) );
			$unit      = sanitize_key( (string) ( $row['unit'] ?? 'days' ) );
			$rel       = sanitize_key( (string) ( $row['relative_to'] ?? 'reservation' ) );
			$condition = sanitize_key( (string) ( $row['condition'] ?? 'within' ) );
			if ( $period <= 0 || ! in_array( $unit, $units, true ) ) {
				continue;
			}
			if ( ! in_array( $rel, array( 'reservation', 'check_in' ), true ) ) {
				$rel = 'reservation';
			}
			if ( ! in_array( $condition, array( 'within', 'prior' ), true ) ) {
				$condition = 'within';
			}
			$rules[] = array(
				'percent'     => self::clamp_percent( $row['percent'] ?? 0 ),
				'period'      => $period,
				'unit'        => $unit,
				'relative_to' => $rel,
				'condition'   => $condition,
			);
		}

		return $rules;
	}

	/**
	 * Clamp a return percentage.
	 *
	 * @param mixed $value Raw value.
	 * @return float
	 */
	public static function clamp_percent( $value ): float {
		$percent = (float) $value;
		if ( $percent < 0 ) {
			return 0.0;
		}
		if ( $percent > 100 ) {
			return 100.0;
		}
		return round( $percent, 4 );
	}

	/**
	 * Whether a guest can still cancel this reservation from My Account.
	 *
	 * @param array $reservation Reservation.
	 * @return bool
	 */
	public static function is_cancellable( array $reservation ): bool {
		$status = (string) ( $reservation['status'] ?? '' );
		if ( ! in_array( $status, array( 'pending', 'confirmed' ), true ) ) {
			return false;
		}

		return ! self::is_post_check_in( $reservation, new \DateTimeImmutable( 'now', wp_timezone() ) );
	}

	/**
	 * Whether the logged-in user owns the reservation.
	 *
	 * @param array    $reservation Reservation.
	 * @param \WP_User $user        User.
	 * @return bool
	 */
	public static function guest_owns( array $reservation, \WP_User $user ): bool {
		if ( (int) ( $reservation['user_id'] ?? 0 ) === (int) $user->ID ) {
			return true;
		}

		$email = strtolower( (string) ( $reservation['guest_email'] ?? '' ) );
		return '' !== $email && $email === strtolower( (string) $user->user_email );
	}

	/**
	 * Quote the policy return for a reservation.
	 *
	 * @param array                   $reservation Reservation.
	 * @param \DateTimeImmutable|null $now         Optional clock.
	 * @param float|null              $percent     Optional override percent.
	 * @return array<string, mixed>
	 */
	public static function quote( array $reservation, ?\DateTimeImmutable $now = null, $percent = null ): array {
		$now          = $now ?: new \DateTimeImmutable( 'now', wp_timezone() );
		$post_checkin = self::is_post_check_in( $reservation, $now );
		$fees         = $post_checkin ? (float) ( $reservation['fees_total'] ?? 0 ) : 0.0;
		$taxes        = $post_checkin ? (float) ( $reservation['tax_total'] ?? 0 ) : 0.0;
		$grand        = (float) ( $reservation['grand_total'] ?? 0 );
		$subtotal     = max( 0, (float) ( $reservation['subtotal'] ?? 0 ) - (float) ( $reservation['coupon_discount'] ?? 0 ) - (float) ( $reservation['promotion_discount'] ?? 0 ) );
		$base         = $post_checkin ? max( 0, round( $subtotal > 0 ? $subtotal : ( $grand - $fees - $taxes ), 2 ) ) : round( $grand, 2 );
		$matched      = self::matching_rule( $reservation, $now );
		$policy       = null !== $matched ? (float) $matched['percent'] : self::default_percent();
		$applied      = null === $percent ? $policy : self::clamp_percent( $percent );
		$calculated   = round( $base * ( $applied / 100 ), 2 );
		$paid         = (float) ( $reservation['amount_paid'] ?? 0 );
		$refund       = round( min( $calculated, max( 0, $paid ) ), 2 );

		return array(
			'percent'          => $applied,
			'policy_percent'   => $policy,
			'base'             => $base,
			'calculated'       => $calculated,
			'refund'           => $refund,
			'amount_paid'      => $paid,
			'post_check_in'    => $post_checkin,
			'fees_excluded'    => $fees,
			'tax_excluded'     => $taxes,
			'rule'             => $matched,
			'override'         => null !== $percent && abs( $applied - $policy ) > 0.0001,
		);
	}

	/**
	 * Matching rule with the shortest period, or null.
	 *
	 * @param array              $reservation Reservation.
	 * @param \DateTimeImmutable $now         Clock.
	 * @return array{percent:float,period:int,unit:string,relative_to:string,condition:string}|null
	 */
	public static function matching_rule( array $reservation, \DateTimeImmutable $now ): ?array {
		$best      = null;
		$best_span = null;

		foreach ( self::rules() as $rule ) {
			if ( ! self::rule_matches( $rule, $reservation, $now ) ) {
				continue;
			}
			$span = self::period_seconds( (int) $rule['period'], (string) $rule['unit'], $now );
			if ( null === $best || $span < $best_span || ( $span === $best_span && (float) $rule['percent'] > (float) $best['percent'] ) ) {
				$best      = $rule;
				$best_span = $span;
			}
		}

		return $best;
	}

	/**
	 * Human label for a rule.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function rule_label( array $rule ): string {
		$unit = (string) ( $rule['unit'] ?? 'days' );
		$n    = (int) ( $rule['period'] ?? 0 );
		$when = 'check_in' === ( $rule['relative_to'] ?? '' )
			? __( 'check-in', 'rentbyhosting' )
			: __( 'reservation', 'rentbyhosting' );
		$text = 'prior' === ( $rule['condition'] ?? 'within' )
			? __( 'Return %1$s%% if cancelled prior to %2$d %3$s of %4$s', 'rentbyhosting' )
			: __( 'Return %1$s%% if cancelled within %2$d %3$s of %4$s', 'rentbyhosting' );

		return sprintf(
			/* translators: 1: percent, 2: period count, 3: period unit, 4: reservation or check-in */
			$text,
			rtrim( rtrim( number_format_i18n( (float) ( $rule['percent'] ?? 0 ), 2 ), '0' ), '.' ),
			$n,
			$unit,
			$when
		);
	}

	/**
	 * Whether cancellation is on or after check-in.
	 *
	 * @param array              $reservation Reservation.
	 * @param \DateTimeImmutable $now         Clock.
	 * @return bool
	 */
	public static function is_post_check_in( array $reservation, \DateTimeImmutable $now ): bool {
		$check_in = self::check_in_datetime( $reservation );
		return $check_in && $now >= $check_in;
	}

	/**
	 * Whether a rule currently applies.
	 *
	 * @param array              $rule        Rule.
	 * @param array              $reservation Reservation.
	 * @param \DateTimeImmutable $now         Clock.
	 * @return bool
	 */
	private static function rule_matches( array $rule, array $reservation, \DateTimeImmutable $now ): bool {
		$period = (int) ( $rule['period'] ?? 0 );
		$unit   = (string) ( $rule['unit'] ?? 'days' );
		if ( $period <= 0 ) {
			return false;
		}

		$prior = 'prior' === ( $rule['condition'] ?? 'within' );

		if ( 'check_in' === ( $rule['relative_to'] ?? '' ) ) {
			$check_in = self::check_in_datetime( $reservation );
			if ( ! $check_in ) {
				return false;
			}
			$window_start = self::subtract_period( $check_in, $period, $unit );
			return $prior ? $now < $window_start : $now >= $window_start;
		}

		$created = self::created_datetime( $reservation );
		if ( ! $created ) {
			return false;
		}
		$window_end = self::add_period( $created, $period, $unit );
		return $prior ? $now < $window_end : $now <= $window_end;
	}

	/**
	 * Check-in date and time in the site timezone.
	 *
	 * @param array $reservation Reservation.
	 * @return \DateTimeImmutable|null
	 */
	private static function check_in_datetime( array $reservation ): ?\DateTimeImmutable {
		$date = Dates::parse( (string) ( $reservation['check_in'] ?? '' ) );
		if ( ! $date ) {
			return null;
		}
		$time = (string) Settings::get( 'check_in_time', '16:00' );
		if ( ! preg_match( '/^(\d{1,2}):(\d{2})/', $time, $parts ) ) {
			$parts = array( '', '16', '00' );
		}
		return $date->setTime( (int) $parts[1], (int) $parts[2], 0 );
	}

	/**
	 * Reservation created time.
	 *
	 * @param array $reservation Reservation.
	 * @return \DateTimeImmutable|null
	 */
	private static function created_datetime( array $reservation ): ?\DateTimeImmutable {
		$raw = (string) ( $reservation['created_at'] ?? '' );
		if ( '' === $raw ) {
			return null;
		}
		$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $raw, wp_timezone() );
		return $dt ?: null;
	}

	/**
	 * Add a period to a datetime.
	 *
	 * @param \DateTimeImmutable $dt     Start.
	 * @param int                $period Count.
	 * @param string             $unit   Unit.
	 * @return \DateTimeImmutable
	 */
	private static function add_period( \DateTimeImmutable $dt, int $period, string $unit ): \DateTimeImmutable {
		return $dt->modify( '+' . $period . ' ' . self::unit_word( $unit ) ) ?: $dt;
	}

	/**
	 * Subtract a period from a datetime.
	 *
	 * @param \DateTimeImmutable $dt     Start.
	 * @param int                $period Count.
	 * @param string             $unit   Unit.
	 * @return \DateTimeImmutable
	 */
	private static function subtract_period( \DateTimeImmutable $dt, int $period, string $unit ): \DateTimeImmutable {
		return $dt->modify( '-' . $period . ' ' . self::unit_word( $unit ) ) ?: $dt;
	}

	/**
	 * DateTime modify unit.
	 *
	 * @param string $unit Unit.
	 * @return string
	 */
	private static function unit_word( string $unit ): string {
		$map = array(
			'hours'  => 'hours',
			'days'   => 'days',
			'weeks'  => 'weeks',
			'months' => 'months',
		);
		return $map[ $unit ] ?? 'days';
	}

	/**
	 * Approximate period length for specificity comparisons.
	 *
	 * @param int                $period Count.
	 * @param string             $unit   Unit.
	 * @param \DateTimeImmutable $now    Clock.
	 * @return int
	 */
	private static function period_seconds( int $period, string $unit, \DateTimeImmutable $now ): int {
		$end = self::add_period( $now, $period, $unit );
		return max( 0, $end->getTimestamp() - $now->getTimestamp() );
	}
}
