<?php
/**
 * Inventory search against the ledger.
 *
 * @package RentoHost
 */

namespace RentoHost\Availability;

defined( 'ABSPATH' ) || exit;

use RentoHost\PostTypes\AccommodationType;
use RentoHost\PostTypes\RoomUnit;
use RentoHost\Pricing\Engine as PricingEngine;
use RentoHost\Settings;
use RentoHost\Support\Dates;

/**
 * Class Search
 */
class Search {

	/**
	 * Find bookable accommodation types for a stay request.
	 *
	 * @param string $check_in  Check-in.
	 * @param string $check_out Check-out.
	 * @param int    $adults    Adults.
	 * @param int    $children  Children.
	 * @return array|\WP_Error
	 */
	public static function query( string $check_in, string $check_out, int $adults = 1, int $children = 0 ) {
		$min   = (int) Settings::get( 'min_nights', 1 );
		$valid = Dates::validate_stay( $check_in, $check_out, $min );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$adults   = max( 1, $adults );
		$children = max( 0, $children );
		$types    = AccommodationType::query_published();
		$results  = array();

		foreach ( $types as $type ) {
			$max_adults   = (int) get_post_meta( $type->ID, '_rh_max_adults', true );
			$max_children = (int) get_post_meta( $type->ID, '_rh_max_children', true );
			if ( $max_adults < 1 ) {
				$max_adults = 2;
			}
			if ( $adults > $max_adults || $children > $max_children ) {
				continue;
			}

			$units     = RoomUnit::ids_for_type( $type->ID, true );
			$occupied  = Ledger::occupied_unit_ids( $units, $check_in, $check_out );
			$available = array_values( array_diff( $units, $occupied ) );
			if ( empty( $available ) ) {
				continue;
			}

			$quote = PricingEngine::quote( $type->ID, $check_in, $check_out, $adults, $children );
			if ( is_wp_error( $quote ) ) {
				continue;
			}

			$results[] = array(
				'id'               => $type->ID,
				'title'            => get_the_title( $type ),
				'excerpt'          => wp_strip_all_tags( get_the_excerpt( $type ) ),
				'permalink'        => get_permalink( $type ),
				'thumbnail'        => get_the_post_thumbnail_url( $type, 'large' ) ?: '',
				'gallery'          => AccommodationType::gallery_urls( $type->ID ),
				'max_adults'       => $max_adults,
				'max_children'     => $max_children,
				'size'             => (string) get_post_meta( $type->ID, '_rh_size', true ),
				'view'             => (string) get_post_meta( $type->ID, '_rh_view', true ),
				'bed_types'        => (string) get_post_meta( $type->ID, '_rh_bed_types', true ),
				'amenities'        => AccommodationType::amenities( $type->ID ),
				'available_units'  => count( $available ),
				'quote'            => $quote,
			);
		}

		return $results;
	}
}
