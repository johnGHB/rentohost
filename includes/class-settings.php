<?php
/**
 * Settings helper.
 *
 * @package RentByHosting
 */

namespace RentByHosting;

defined( 'ABSPATH' ) || exit;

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
	 * Persist settings.
	 *
	 * @param array<string, mixed> $settings Settings map.
	 */
	public static function update( array $settings ): void {
		update_option( self::OPTION, wp_parse_args( $settings, self::all() ) );
	}

	/**
	 * Format a money amount for display.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function format_money( float $amount ): string {
		$symbol   = (string) self::get( 'currency_symbol', '$' );
		$position = (string) self::get( 'currency_position', 'before' );
		$formatted = number_format_i18n( $amount, 2 );
		return 'after' === $position ? $formatted . $symbol : $symbol . $formatted;
	}

	/**
	 * Base, state, county, and city tax percentages.
	 *
	 * @return array{base:float,state:float,county:float,city:float}
	 */
	public static function tax_rates(): array {
		return array(
			'base'   => max( 0, (float) self::get( 'tax_rate', 0 ) ),
			'state'  => max( 0, (float) self::get( 'tax_state', 0 ) ),
			'county' => max( 0, (float) self::get( 'tax_county', 0 ) ),
			'city'   => max( 0, (float) self::get( 'tax_city', 0 ) ),
		);
	}
}
