<?php
/**
 * Settings helper.
 *
 * @package RentByHosting
 */

namespace RentByHosting;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Support\Dates;

/**
 * Class Settings
 */
class Settings {

	/**
	 * Option key.
	 */
	public const OPTION = 'rh_settings';

	/**
	 * Get all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args( $stored, Installer::default_settings() );
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( string $key, $default = null ) {
		$all = self::all();
		return $all[ $key ] ?? $default;
	}

	/**
	 * Last calendar date a guest stay may reach.
	 *
	 * @return string Y-m-d.
	 */
	public static function max_reservation_date(): string {
		return Dates::reservation_horizon( (string) self::get( 'max_reservation_time', '1y' ) );
	}

	/**
	 * Special Promotion discount percent from Settings.
	 */
	public static function promotion_percent(): int {
		return max( 0, min( 100, (int) self::get( 'promotion_percent', 0 ) ) );
	}

	/**
	 * Special Promotion banner message, or an empty string when it should stay hidden.
	 */
	public static function promotion_message(): string {
		return trim( (string) self::get( 'promotion_message', '' ) );
	}

	/**
	 * Persist settings.
	 *
	 * @param array<string, mixed> $settings Settings map.
	 */
	public static function update( array $settings ): void {
		update_option( self::OPTION, wp_parse_args( $settings, self::all() ) );
		wp_cache_delete( self::OPTION, 'options' );
	}

	/**
	 * Format a money amount for display.
	 *
	 * @param float $amount   Amount.
	 * @param int   $decimals Decimal places.
	 * @return string
	 */
	public static function format_money( float $amount, int $decimals = 2 ): string {
		$symbol    = (string) self::get( 'currency_symbol', '$' );
		$position  = (string) self::get( 'currency_position', 'before' );
		$formatted = number_format_i18n( $amount, max( 0, $decimals ) );
		return 'after' === $position ? $formatted . $symbol : $symbol . $formatted;
	}

	/**
	 * Default state, county, city, property, and lodging tax percentages for a condo unit.
	 *
	 * @return array{state:float,county:float,city:float,property:float,lodging:float}
	 */
	public static function default_location_taxes(): array {
		return array(
			'state'    => 6.0,
			'county'   => 6.0,
			'city'     => 1.0,
			'property' => 0.0,
			'lodging'  => 0.0,
		);
	}

	/**
	 * Base tax from Settings, plus state, county, city, property, and lodging rates for a condo unit.
	 *
	 * @param int $unit_id Condo unit ID. Zero returns the default location rates.
	 * @return array{base:float,state:float,county:float,city:float,property:float,lodging:float}
	 */
	public static function tax_rates( int $unit_id = 0 ): array {
		$defaults = self::default_location_taxes();
		$rates    = array(
			'base'     => max( 0, (float) self::get( 'tax_rate', 0 ) ),
			'state'    => $defaults['state'],
			'county'   => $defaults['county'],
			'city'     => $defaults['city'],
			'property' => $defaults['property'],
			'lodging'  => $defaults['lodging'],
		);

		if ( $unit_id <= 0 ) {
			return $rates;
		}

		foreach ( array( 'state', 'county', 'city', 'property', 'lodging' ) as $key ) {
			$meta_key = '_rh_tax_' . $key;
			if ( metadata_exists( 'post', $unit_id, $meta_key ) ) {
				$rates[ $key ] = max( 0, (float) get_post_meta( $unit_id, $meta_key, true ) );
			}
		}

		return $rates;
	}

	/**
	 * Default calendar color for reservations made in this application.
	 */
	public const DEFAULT_RESERVATION_COLOR = '#e07912';

	/**
	 * Calendar color for direct reservations made in this application.
	 *
	 * @return string
	 */
	public static function reservation_color(): string {
		return self::sanitize_hex_color_setting(
			(string) self::get( 'reservation_color', self::DEFAULT_RESERVATION_COLOR ),
			self::DEFAULT_RESERVATION_COLOR
		);
	}

	/**
	 * Normalize a hex color, falling back when the value is empty or invalid.
	 *
	 * @param mixed  $color    Raw color.
	 * @param string $fallback Fallback hex color.
	 * @return string
	 */
	public static function sanitize_hex_color_setting( $color, string $fallback ): string {
		$color = sanitize_hex_color( (string) $color );
		return $color ? $color : $fallback;
	}

	/**
	 * Admin notification addresses, falling back to the WordPress admin email.
	 *
	 * @return string[]
	 */
	public static function admin_recipients(): array {
		$emails = self::email_list( (string) self::get( 'admin_email', '' ) );
		if ( $emails ) {
			return $emails;
		}
		$fallback = sanitize_email( (string) get_option( 'admin_email' ) );
		return is_email( $fallback ) ? array( $fallback ) : array();
	}

	/**
	 * Keep valid email addresses from a comma-separated line.
	 *
	 * @param mixed $value Raw addresses.
	 * @return string
	 */
	public static function sanitize_email_list( $value ): string {
		return implode( ', ', self::email_list( (string) $value ) );
	}

	/**
	 * Split a comma-separated address line into unique valid emails.
	 *
	 * @param string $value Raw addresses.
	 * @return string[]
	 */
	public static function email_list( string $value ): array {
		$parts  = preg_split( '/\s*,\s*/', $value ) ?: array();
		$emails = array();
		foreach ( $parts as $part ) {
			$email = sanitize_email( trim( $part ) );
			if ( is_email( $email ) ) {
				$emails[] = $email;
			}
		}
		return array_values( array_unique( $emails ) );
	}

	/**
	 * Clamp a tax percentage.
	 *
	 * @param mixed $value Raw value.
	 * @return float
	 */
	public static function clamp_tax_rate( $value ): float {
		$rate = (float) $value;
		if ( $rate < 0 ) {
			return 0.0;
		}
		if ( $rate > 100 ) {
			return 100.0;
		}
		return round( $rate, 4 );
	}
}
