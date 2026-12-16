<?php
/**
 * Minimal iCalendar parser for inbound OTA feeds.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Channel;

defined( 'ABSPATH' ) || exit;

/**
 * Class Parser
 */
class Parser {

	/**
	 * Extract VEVENT start/end dates.
	 *
	 * @param string $ics Raw ICS.
	 * @return array<int, array{uid:string,start:string,end:string,summary:string}>
	 */
	public static function events( string $ics ): array {
		$ics    = str_replace( array( "\r\n", "\r" ), "\n", $ics );
		$ics    = preg_replace( "/\n[ \t]/", '', $ics );
		$chunks = preg_split( '/BEGIN:VEVENT/', $ics );
		$events = array();

		foreach ( $chunks as $index => $chunk ) {
			if ( 0 === $index ) {
				continue;
			}
			$uid     = self::prop( $chunk, 'UID' );
			$start   = self::date_prop( $chunk, 'DTSTART' );
			$end     = self::date_prop( $chunk, 'DTEND' );
			$summary = self::unescape( self::prop( $chunk, 'SUMMARY' ) );
			if ( ! $start ) {
				continue;
			}
			if ( ! $end ) {
				$end = gmdate( 'Y-m-d', strtotime( $start . ' +1 day' ) );
			}
			$events[] = array(
				'uid'     => $uid ?: ( 'import-' . md5( $start . $end . $index ) ),
				'start'   => $start,
				'end'     => $end,
				'summary' => $summary,
			);
		}

		return $events;
	}

	/**
	 * Unescape ICS text values.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function unescape( string $value ): string {
		$value = str_replace( array( '\\\\', '\\;', '\\,', '\\n', '\\N' ), array( '\\', ';', ',', "\n", "\n" ), $value );
		return trim( $value );
	}

	/**
	 * Read a property value.
	 *
	 * @param string $chunk Event chunk.
	 * @param string $name  Property.
	 * @return string
	 */
	private static function prop( string $chunk, string $name ): string {
		if ( preg_match( '/^' . preg_quote( $name, '/' ) . '(?:;[^:]*)?:(.*)$/mi', $chunk, $m ) ) {
			return trim( $m[1] );
		}
		return '';
	}

	/**
	 * Normalize DTSTART/DTEND to Y-m-d (floating, DATE, or UTC).
	 *
	 * @param string $chunk Event.
	 * @param string $name  Property.
	 * @return string
	 */
	private static function date_prop( string $chunk, string $name ): string {
		if ( ! preg_match( '/^' . preg_quote( $name, '/' ) . '([^:]*):(.*)$/mi', $chunk, $m ) ) {
			return '';
		}
		$params = strtoupper( $m[1] );
		$value  = trim( $m[2] );
		if ( false !== strpos( $params, 'VALUE=DATE' ) || preg_match( '/^\d{8}$/', $value ) ) {
			$raw = substr( preg_replace( '/\D/', '', $value ), 0, 8 );
			return substr( $raw, 0, 4 ) . '-' . substr( $raw, 4, 2 ) . '-' . substr( $raw, 6, 2 );
		}
		$value = str_replace( 'T', ' ', $value );
		$ts    = strtotime( $value );
		if ( ! $ts ) {
			return '';
		}
		return wp_date( 'Y-m-d', $ts );
	}
}
