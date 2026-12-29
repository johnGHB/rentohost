<?php
/**
 * Inventory search against the ledger.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Availability;

defined( 'ABSPATH' ) || exit;

use RentByHosting\PostTypes\CondoUnit;
use RentByHosting\Pricing\Engine as PricingEngine;
use RentByHosting\Settings;
use RentByHosting\Support\Dates;

/**
 * Class Search
 */
class Search {

	/**
	 * Find bookable condo units for a stay request.
	 *
	 * @param string $check_in  Check-in.
	 * @param string $check_out Check-out.
	 * @param int    $adults    Adults.
	 * @param int    $children  Children.
	 * @param int    $condo_id  Optional condo to limit results.
	 * @return array|\WP_Error
	 */
	public static function query( string $check_in, string $check_out, int $adults = 1, int $children = 0, int $condo_id = 0 ) {
		$max   = max( 0, (int) Settings::get( 'max_nights', 180 ) );
		$valid = Dates::validate_stay( $check_in, $check_out, 1, $max, Settings::max_reservation_date() );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$adults   = max( 1, $adults );
		$children = max( 0, $children );
		$units    = CondoUnit::query_published();
		$results  = array();

		foreach ( $units as $unit ) {
			if ( $condo_id && (int) $unit->ID !== $condo_id ) {
				continue;
			}
			if ( ! CondoUnit::is_active( (int) $unit->ID ) ) {
				continue;
			}

			$limits          = CondoUnit::occupancy_limits( (int) $unit->ID );
			$occupancy_error = CondoUnit::occupancy_error( (int) $unit->ID, $adults, $children );
			if ( $occupancy_error ) {
				if ( $condo_id ) {
					return new \WP_Error( 'rh_occupancy', $occupancy_error, array( 'status' => 400 ) );
				}
				continue;
			}

			$unit_min = GapOverrides::effective_min_nights( (int) $unit->ID, $check_in, $check_out, CondoUnit::min_nights( (int) $unit->ID ) );
			$nights   = count( Dates::nights( $check_in, $check_out ) );
			if ( $nights < $unit_min ) {
				if ( $condo_id ) {
					return new \WP_Error(
						'rh_min_nights',
						sprintf(
							/* translators: %d: minimum nights */
							__( 'This stay requires at least %d night(s).', 'rentbyhosting' ),
							$unit_min
						),
						array( 'status' => 400 )
					);
				}
				continue;
			}

			$inventory = CondoUnit::inventory_ids( (int) $unit->ID, true );
			$occupied  = Ledger::occupied_unit_ids( $inventory, $check_in, $check_out );
			$available = array_values( array_diff( $inventory, $occupied ) );
			if ( empty( $available ) ) {
				continue;
			}

			$quote = PricingEngine::quote( (int) $unit->ID, $check_in, $check_out, $adults, $children );
			if ( is_wp_error( $quote ) ) {
				continue;
			}

			$results[] = array(
				'id'              => (int) $unit->ID,
				'title'           => CondoUnit::title_line( (int) $unit->ID ),
				'name'            => get_the_title( $unit ),
				'permalink'       => get_permalink( $unit ),
				'thumbnail'       => get_the_post_thumbnail_url( $unit, 'large' ) ?: '',
				'gallery'         => CondoUnit::gallery_urls( (int) $unit->ID ),
				'details'         => CondoUnit::details( (int) $unit->ID ),
				'max_adults'      => $limits['adults'],
				'max_children'    => $limits['children'],
				'max_guests'      => $limits['guests'],
				'min_nights'      => CondoUnit::min_nights( (int) $unit->ID ),
				'gap_overrides'   => GapOverrides::dates_for( (int) $unit->ID ),
				'available_units' => count( $available ),
				'quote'           => $quote,
			);
		}

		return $results;
	}

	/**
	 * Reserved dates for checkout availability calendars.
	 *
	 * @param int    $condo_id Optional condo to limit results.
	 * @param string $from     Inclusive start date.
	 * @param string $to       Inclusive end date.
	 * @return array{from:string,to:string,today:string,units:array<int,array<string,mixed>>}
	 */
	public static function calendars( int $condo_id = 0, string $from = '', string $to = '' ): array {
		$today = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		if ( ! Dates::parse( $from ) ) {
			$from = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( 'first day of this month' )->format( 'Y-m-d' );
		}
		if ( ! Dates::parse( $to ) ) {
			$to = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( '+2 years' )->format( 'Y-m-d' );
		}
		if ( $to < $from ) {
			$swap = $from;
			$from = $to;
			$to   = $swap;
		}

		$units      = array();
		$min_nights = max( 1, (int) Settings::get( 'min_nights', 1 ) );
		foreach ( CondoUnit::query_published() as $unit ) {
			$id = (int) $unit->ID;
			if ( $condo_id && $id !== $condo_id ) {
				continue;
			}
			if ( ! $condo_id && ! CondoUnit::is_active( $id ) ) {
				continue;
			}
			$overrides = GapOverrides::map_for( $id, $from, $to );
			$gap_days  = array();
			foreach ( GapOverrides::short_gaps_for_unit( $id, $from, $to, $min_nights ) as $gap_date => $flag ) {
				unset( $flag );
				if ( empty( $overrides[ $gap_date ] ) ) {
					$gap_days[] = $gap_date;
				}
			}
			$units[] = array(
				'id'            => $id,
				'title'         => CondoUnit::title_line( $id ),
				'name'          => get_the_title( $unit ),
				'reserved'      => array_keys( Ledger::range_map( $id, $from, $to ) ),
				'gap_overrides' => GapOverrides::dates_for( $id ),
				'gap_days'      => $gap_days,
			);
		}

		return array(
			'from'  => $from,
			'to'    => $to,
			'today' => $today,
			'units' => $units,
		);
	}
}
