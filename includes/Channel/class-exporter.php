<?php
/**
 * Outbound iCal feeds per physical unit.
 *
 * @package RentoHost
 */

namespace RentoHost\Channel;

defined( 'ABSPATH' ) || exit;

use RentoHost\Availability\Ledger;
use RentoHost\PostTypes\RoomUnit;
use RentoHost\Settings;

/**
 * Class Exporter
 */
class Exporter {

	/**
	 * Register rewrite + query vars.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'render' ) );
	}

	/**
	 * Pretty permalink: /rentohost-ical/{unit}/{token}.ics
	 */
	public static function rewrites(): void {
		add_rewrite_rule(
			'^rentohost-ical/([0-9]+)/([A-Za-z0-9]+)\.ics$',
			'index.php?rh_ical_unit=$matches[1]&rh_ical_token=$matches[2]',
			'top'
		);
	}

	/**
	 * Query vars.
	 *
	 * @param string[] $vars Vars.
	 * @return string[]
	 */
	public static function query_vars( array $vars ): array {
		$vars[] = 'rh_ical_unit';
		$vars[] = 'rh_ical_token';
		return $vars;
	}

	/**
	 * Public feed URL for a unit.
	 *
	 * @param int $unit_id Unit ID.
	 * @return string
	 */
	public static function url( int $unit_id ): string {
		$token = get_post_meta( $unit_id, '_rh_ical_token', true );
		if ( ! $token ) {
			$token = wp_generate_password( 24, false, false );
			update_post_meta( $unit_id, '_rh_ical_token', $token );
		}
		return home_url( 'rentohost-ical/' . $unit_id . '/' . $token . '.ics' );
	}

	/**
	 * Output ICS.
	 */
	public static function render(): void {
		$unit_id = (int) get_query_var( 'rh_ical_unit' );
		$token   = (string) get_query_var( 'rh_ical_token' );
		if ( ! $unit_id || ! $token ) {
			return;
		}

		$stored = (string) get_post_meta( $unit_id, '_rh_ical_token', true );
		$post   = get_post( $unit_id );
		if ( ! $post || RoomUnit::SLUG !== $post->post_type || ! hash_equals( $stored, $token ) ) {
			status_header( 404 );
			exit;
		}

		$ics = self::build( $unit_id );
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="unit-' . $unit_id . '.ics"' );
		echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Build VCALENDAR body.
	 *
	 * @param int $unit_id Unit ID.
	 * @return string
	 */
	public static function build( int $unit_id ): string {
		$blocks = Ledger::export_blocks( $unit_id );
		$ranges = self::collapse_ranges( $blocks );
		$host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$title  = get_the_title( $unit_id );
		$lines  = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//RentoHost//PMS//EN',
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
			$lines[] = 'SUMMARY:' . self::escape( sprintf( __( 'Booked: %s', 'rentohost' ), $title ) );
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
