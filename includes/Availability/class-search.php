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
		$min   = (int) Settings::get( 'min_nights', 1 );
		$valid = Dates::validate_stay( $check_in, $check_out, $min );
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

			$max_adults   = (int) get_post_meta( $unit->ID, '_rh_max_adults', true );
			$max_children = (int) get_post_meta( $unit->ID, '_rh_max_children', true );
			if ( $max_adults < 1 ) {
				$max_adults = 2;
			}
			if ( $adults > $max_adults || $children > $max_children ) {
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
				'max_adults'      => $max_adults,
				'max_children'    => $max_children,
				'available_units' => count( $available ),
				'quote'           => $quote,
			);
		}

		return $results;
	}
}
