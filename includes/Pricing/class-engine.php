<?php
/**
 * Dynamic pricing engine.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Pricing;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Database\Schema;
use RentByHosting\Settings;
use RentByHosting\Support\Dates;

/**
 * Class Engine
 */
class Engine {

	/**
	 * Quote a stay for a condo unit.
	 *
	 * @param int    $accommodation_id Condo ID.
	 * @param string $check_in         Check-in.
	 * @param string $check_out        Check-out.
	 * @param int    $adults           Adults.
	 * @param int    $children         Children.
	 * @param int[]  $extra_fee_ids    Optional add-on IDs.
	 * @param string $coupon_code      Optional coupon code.
	 * @return array|\WP_Error
	 */
	public static function quote(
		int $accommodation_id,
		string $check_in,
		string $check_out,
		int $adults = 1,
		int $children = 0,
		array $extra_fee_ids = array(),
		string $coupon_code = ''
	) {
		$nights = Dates::nights( $check_in, $check_out );
		if ( empty( $nights ) ) {
			return new \WP_Error( 'rh_invalid_dates', __( 'Invalid stay dates.', 'rentbyhosting' ) );
		}

		$base = (float) get_post_meta( $accommodation_id, '_rh_base_price', true );
		if ( $base <= 0 ) {
			$base = 0;
		}

		$rules      = self::rules_for( $accommodation_id, $check_in, $check_out );
		$day_prices = CalendarRates::map_for( $accommodation_id, $nights[0], $nights[ count( $nights ) - 1 ] );
		$nightly    = array();
		$subtotal   = 0.0;
		$flat_nights = 0;
		$taxable_stay = 0.0;

		foreach ( $nights as $night ) {
			$resolved = self::resolve_night( $night, $base, $rules, $day_prices );
			$price    = $resolved['price'];
			$is_flat  = $resolved['flat_rate'];
			$nightly[] = array(
				'date'      => $night,
				'price'     => round( $price, 2 ),
				'flat_rate' => $is_flat,
			);
			$subtotal += $price;
			if ( $is_flat ) {
				++$flat_nights;
			} else {
				$taxable_stay += $price;
			}
		}

		$all_flat   = $flat_nights > 0 && $flat_nights === count( $nights );
		$guests     = $adults + $children;
		$fee_lines  = $all_flat ? array() : self::fee_lines( $accommodation_id, $nights, $guests, $extra_fee_ids, $subtotal );
		$fees_total = 0.0;
		foreach ( $fee_lines as $line ) {
			$fees_total += $line['amount'];
		}

		$pretax  = $subtotal + $fees_total;
		$taxable = $all_flat ? 0.0 : ( $taxable_stay + $fees_total );
		$taxes   = self::tax_lines( $taxable, $accommodation_id );
		$tax_total = 0.0;
		$tax_rate  = 0.0;
		foreach ( $taxes as $line ) {
			$tax_total += $line['amount'];
			$tax_rate  += $line['rate'];
		}
		$tax_total = round( $tax_total, 2 );
		$coupon    = Coupons::apply( $subtotal, $coupon_code );
		if ( is_wp_error( $coupon ) ) {
			return $coupon;
		}
		$discount         = $coupon ? (float) $coupon['discount'] : 0.0;
		$promo_percent    = Settings::promotion_percent();
		$promo_discount   = $promo_percent > 0 ? round( $subtotal * ( $promo_percent / 100 ), 2 ) : 0.0;
		$stay             = round( $subtotal, 2 );
		if ( $promo_discount + $discount > $stay ) {
			$discount = max( 0, round( $stay - $promo_discount, 2 ) );
		}
		$grand = round( max( 0, $pretax + $tax_total - $promo_discount - $discount ), 2 );
		$due      = self::amount_due( $grand );

		return array(
			'nights'          => count( $nights ),
			'nightly'         => $nightly,
			'subtotal'        => round( $subtotal, 2 ),
			'coupon_code'         => $coupon ? (string) $coupon['code'] : '',
			'coupon_discount'     => $discount,
			'coupon_percent'      => $coupon ? (float) $coupon['percent'] : 0.0,
			'promotion_percent'   => $promo_percent,
			'promotion_discount'  => $promo_discount,
			'fees'            => $fee_lines,
			'fees_total'      => round( $fees_total, 2 ),
			'taxes'           => $taxes,
			'tax_rate'        => round( $tax_rate, 4 ),
			'tax_total'       => $tax_total,
			'grand_total'     => $grand,
			'amount_due'      => $due,
			'currency'        => Settings::get( 'currency', 'USD' ),
			'policy'          => Settings::get( 'payment_policy', 'full' ),
		);
	}

	/**
	 * Base, state, county, city, property, and lodging tax lines for a taxable amount.
	 *
	 * @param float $taxable Stay subtotal plus fees.
	 * @param int   $unit_id Condo unit ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function tax_lines( float $taxable, int $unit_id = 0 ): array {
		$rates  = Settings::tax_rates( $unit_id );
		$labels = array(
			'base'   => __( 'Base tax', 'rentbyhosting' ),
			'state'  => __( 'State tax', 'rentbyhosting' ),
			'county' => __( 'County tax', 'rentbyhosting' ),
			'city'     => __( 'City tax', 'rentbyhosting' ),
			'property' => __( 'Property tax', 'rentbyhosting' ),
			'lodging'  => __( 'Lodging tax', 'rentbyhosting' ),
		);
		$lines  = array();

		foreach ( $labels as $key => $label ) {
			$rate   = (float) $rates[ $key ];
			$amount = $rate > 0 ? round( $taxable * ( $rate / 100 ), 2 ) : 0.0;
			$lines[] = array(
				'key'    => $key,
				'label'  => $label,
				'rate'   => $rate,
				'amount' => $amount,
			);
		}

		return $lines;
	}

	/**
	 * Amount collected now based on payment policy.
	 *
	 * @param float $grand Grand total.
	 * @return float
	 */
	public static function amount_due( float $grand ): float {
		$policy = Settings::get( 'payment_policy', 'full' );
		if ( 'arrival' === $policy ) {
			return 0.0;
		}
		if ( 'deposit_fixed' === $policy ) {
			$fixed = (float) Settings::get( 'deposit_amount', 0 );
			return round( min( $grand, max( 0, $fixed ) ), 2 );
		}
		if ( 'deposit_percent' === $policy ) {
			$pct = (float) Settings::get( 'deposit_percent', 30 );
			return round( $grand * ( $pct / 100 ), 2 );
		}
		return round( $grand, 2 );
	}

	/**
	 * Pricing rules overlapping a stay.
	 *
	 * @param int    $accommodation_id Type ID.
	 * @param string $check_in         Check-in.
	 * @param string $check_out        Check-out.
	 * @return array<int, array<string, mixed>>
	 */
	public static function rules_for( int $accommodation_id, string $check_in, string $check_out ): array {
		global $wpdb;
		$table = Schema::table( 'pricing_rules' );
		$last  = Dates::parse( $check_out );
		$end   = $last ? $last->modify( '-1 day' )->format( 'Y-m-d' ) : $check_out;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE accommodation_id = %d
				AND (
					( repeat_yearly = 0 AND start_date <= %s AND end_date >= %s )
					OR ( repeat_yearly = 1 AND start_date <= %s )
				)
				ORDER BY priority DESC, id DESC",
				$accommodation_id,
				$end,
				$check_in,
				$end
			),
			ARRAY_A
		) ?: array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Resolve nightly price.
	 *
	 * @param string $night Date.
	 * @param float  $base  Base rate.
	 * @param array  $rules      Rules.
	 * @param array  $day_prices Calendar day prices keyed by date.
	 * @return float
	 */
	public static function price_for_night( string $night, float $base, array $rules, array $day_prices = array() ): float {
		$resolved = self::resolve_night( $night, $base, $rules, $day_prices );
		return $resolved['price'];
	}

	/**
	 * Resolve the nightly price from the unit rate, pricing rules, and calendar day prices.
	 *
	 * @param string $night      Date.
	 * @param float  $base       Base rate.
	 * @param array  $rules      Pricing rules.
	 * @param array  $day_prices Calendar day prices keyed by date.
	 * @return array{price:float,flat_rate:bool}
	 */
	public static function resolve_night( string $night, float $base, array $rules, array $day_prices = array() ): array {
		$rule     = self::rule_for_night( $night, $rules );
		$price    = $rule ? (float) $rule['price'] : $base;
		$is_flat  = (bool) ( $rule && ! empty( $rule['flat_rate'] ) );
		$priority = $rule ? (int) ( $rule['priority'] ?? 0 ) : -1;

		if ( isset( $day_prices[ $night ] ) ) {
			$day_priority = (int) ( $day_prices[ $night ]['priority'] ?? CalendarRates::PRIORITY );
			if ( $day_priority >= $priority ) {
				$price   = (float) $day_prices[ $night ]['price'];
				$is_flat = false;
			}
		}

		return array(
			'price'     => $price,
			'flat_rate' => $is_flat,
		);
	}

	/**
	 * Winning pricing rule for a night, if any.
	 *
	 * @param string $night Date.
	 * @param array  $rules Rules.
	 * @return array<string, mixed>|null
	 */
	public static function rule_for_night( string $night, array $rules ): ?array {
		$bit = Dates::weekday_bit( $night );
		foreach ( $rules as $rule ) {
			if ( ! self::rule_covers_night( $night, $rule ) ) {
				continue;
			}
			$days = (int) $rule['days_of_week'];
			if ( $days > 0 && 0 === ( $days & $bit ) ) {
				continue;
			}
			return $rule;
		}
		return null;
	}

	/**
	 * Whether a pricing rule applies to a night, including yearly repeats.
	 *
	 * @param string               $night Night.
	 * @param array<string, mixed> $rule  Rule.
	 * @return bool
	 */
	public static function rule_covers_night( string $night, array $rule ): bool {
		$start = (string) ( $rule['start_date'] ?? '' );
		$end   = (string) ( $rule['end_date'] ?? '' );
		if ( '' === $start || '' === $end ) {
			return false;
		}
		if ( empty( $rule['repeat_yearly'] ) ) {
			return $night >= $start && $night <= $end;
		}
		if ( $night < $start ) {
			return false;
		}

		$night_md = substr( $night, 5, 5 );
		$start_md = substr( $start, 5, 5 );
		$end_md   = substr( $end, 5, 5 );
		if ( $start_md <= $end_md ) {
			return $night_md >= $start_md && $night_md <= $end_md;
		}

		return $night_md >= $start_md || $night_md <= $end_md;
	}

	/**
	 * Build fee line items.
	 *
	 * @param int    $accommodation_id Type ID.
	 * @param array  $nights           Nights.
	 * @param int    $guests           Guest count.
	 * @param int[]  $extra_fee_ids    Optional selected add-ons.
	 * @param float  $stay_subtotal    Nightly rate subtotal.
	 * @return array<int, array<string, mixed>>
	 */
	public static function fee_lines( int $accommodation_id, array $nights, int $guests, array $extra_fee_ids, float $stay_subtotal = 0.0 ): array {
		$fees     = Repository::fees_for( $accommodation_id );
		$selected = array_map( 'intval', $extra_fee_ids );
		$night_n  = count( $nights );
		$lines    = array();

		foreach ( $fees as $fee ) {
			$required = (int) $fee['required'];
			$id       = (int) $fee['id'];
			if ( ! $required && ! in_array( $id, $selected, true ) ) {
				continue;
			}
			$amount = self::calculate_fee( (float) $fee['amount'], (string) $fee['calculation'], $night_n, $guests, $stay_subtotal );
			$lines[] = array(
				'fee_id'      => $id,
				'name'        => $fee['name'],
				'amount'      => round( $amount, 2 ),
				'required'    => (bool) $required,
				'calculation' => $fee['calculation'],
			);
		}

		$protection = self::damage_protection_line();
		if ( $protection ) {
			$lines[] = $protection;
		}

		return $lines;
	}

	/**
	 * Settings-based damage protection fee line, or null when the fee is 0.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function damage_protection_line(): ?array {
		$fee      = max( 0, round( (float) Settings::get( 'damage_protection_fee', 49 ), 2 ) );
		$coverage = max( 0, round( (float) Settings::get( 'damage_protection_coverage', 1000 ), 2 ) );
		if ( $fee <= 0 ) {
			return null;
		}

		$name = __( 'Damage protection', 'rentbyhosting' );
		if ( $coverage > 0 ) {
			$name .= ' · ' . sprintf(
				/* translators: %s: coverage amount */
				__( 'Coverage %s', 'rentbyhosting' ),
				Settings::format_money( $coverage )
			);
		}

		return array(
			'fee_id'      => 0,
			'name'        => $name,
			'amount'      => $fee,
			'required'    => true,
			'calculation' => 'fixed',
			'coverage'    => $coverage,
		);
	}

	/**
	 * Calculate a single fee.
	 *
	 * @param float  $amount       Base amount.
	 * @param string $calculation  Mode.
	 * @param int    $nights       Night count.
	 * @param int    $guests       Guest count.
	 * @param float  $stay_subtotal Nightly rate subtotal.
	 * @return float
	 */
	public static function calculate_fee( float $amount, string $calculation, int $nights, int $guests, float $stay_subtotal = 0.0 ): float {
		switch ( $calculation ) {
			case 'per_night':
				return $amount * $nights;
			case 'per_person':
				return $amount * $guests;
			case 'per_night_person':
				return $amount * $nights * $guests;
			case 'percent_per_stay':
				$percent = max( 0, min( 100, $amount ) );
				return $stay_subtotal * ( $percent / 100 );
			default:
				return $amount;
		}
	}

	/**
	 * Optional add-ons available at checkout.
	 *
	 * @param int $accommodation_id Type ID.
	 * @return array
	 */
	public static function optional_fees( int $accommodation_id ): array {
		$fees = Repository::fees_for( $accommodation_id );
		return array_values(
			array_filter(
				$fees,
				static function ( $fee ) {
					return empty( $fee['required'] );
				}
			)
		);
	}
}
