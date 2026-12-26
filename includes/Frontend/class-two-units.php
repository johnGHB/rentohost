<?php
/**
 * Two-column condo unit picture links.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\PostTypes\CondoUnit;

/**
 * Class TwoUnits
 */
class TwoUnits {

	/**
	 * Render the two-column units shortcode.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'count' => 0,
				'title' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'rbh_2units'
		);

		Assets::enqueue();

		$units = self::query( max( 0, (int) $atts['count'] ) );
		$title = sanitize_text_field( (string) $atts['title'] );

		ob_start();
		include RENTBYHOSTING_PATH . 'templates/two-units.php';
		return (string) ob_get_clean();
	}

	/**
	 * Published condo units for the homepage-style grid.
	 *
	 * @param int $count Maximum units. Zero shows every published unit.
	 * @return array<int, array<string, string>>
	 */
	public static function query( int $count = 0 ): array {
		$units = array();
		foreach ( CondoUnit::query_published() as $unit ) {
			if ( ! $unit instanceof \WP_Post ) {
				continue;
			}
			$item = self::normalize( $unit );
			if ( $item ) {
				$units[] = $item;
			}
			if ( $count && count( $units ) >= $count ) {
				break;
			}
		}
		return $units;
	}

	/**
	 * Convert a condo unit into a picture-link row.
	 *
	 * @param \WP_Post $unit Condo unit.
	 * @return array<string, string>|null
	 */
	public static function normalize( \WP_Post $unit ): ?array {
		if ( CondoUnit::SLUG !== $unit->post_type || 'publish' !== $unit->post_status ) {
			return null;
		}

		$caption = CondoUnit::title_line( (int) $unit->ID );
		if ( '' === $caption ) {
			$caption = (string) get_the_title( $unit );
		}

		return array(
			'id'      => (string) (int) $unit->ID,
			'url'     => (string) get_permalink( $unit ),
			'caption' => $caption,
			'image'   => self::image_url( (int) $unit->ID ),
			'alt'     => $caption,
		);
	}

	/**
	 * Featured image, or the first gallery photo.
	 *
	 * @param int $unit_id Condo unit ID.
	 * @return string
	 */
	private static function image_url( int $unit_id ): string {
		$url = (string) get_the_post_thumbnail_url( $unit_id, 'large' );
		if ( '' !== $url ) {
			return $url;
		}
		$gallery = CondoUnit::gallery_urls( $unit_id );
		return $gallery ? (string) $gallery[0] : '';
	}
}
