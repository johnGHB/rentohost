<?php
/**
 * Accommodation Type custom post type.
 *
 * @package RentoHost
 */

namespace RentoHost\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Class AccommodationType
 */
class AccommodationType {

	public const SLUG = 'rh_accommodation';

	/**
	 * Default amenity catalog.
	 *
	 * @return array<string, string>
	 */
	public static function amenity_catalog(): array {
		return array(
			'wifi'       => __( 'Wi-Fi', 'rentohost' ),
			'ac'         => __( 'Air Conditioning', 'rentohost' ),
			'minibar'    => __( 'Minibar', 'rentohost' ),
			'tv'         => __( 'Smart TV', 'rentohost' ),
			'kitchen'    => __( 'Kitchen', 'rentohost' ),
			'washer'     => __( 'Washer', 'rentohost' ),
			'parking'    => __( 'Parking', 'rentohost' ),
			'pool'       => __( 'Pool', 'rentohost' ),
			'workspace'  => __( 'Workspace', 'rentohost' ),
			'breakfast'  => __( 'Breakfast', 'rentohost' ),
			'balcony'    => __( 'Balcony', 'rentohost' ),
			'pets'       => __( 'Pets Allowed', 'rentohost' ),
			'hot_tub'    => __( 'Hot Tub', 'rentohost' ),
			'fireplace'  => __( 'Fireplace', 'rentohost' ),
			'ocean_view' => __( 'Ocean View', 'rentohost' ),
		);
	}

	/**
	 * Register CPT.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
	}

	/**
	 * Register the public accommodation type CPT.
	 */
	public static function register_post_type(): void {
		$labels = array(
			'name'               => __( 'Accommodation Types', 'rentohost' ),
			'singular_name'      => __( 'Accommodation Type', 'rentohost' ),
			'add_new'            => __( 'Add Type', 'rentohost' ),
			'add_new_item'       => __( 'Add Accommodation Type', 'rentohost' ),
			'edit_item'          => __( 'Edit Accommodation Type', 'rentohost' ),
			'new_item'           => __( 'New Accommodation Type', 'rentohost' ),
			'view_item'          => __( 'View Accommodation Type', 'rentohost' ),
			'search_items'       => __( 'Search Accommodation Types', 'rentohost' ),
			'not_found'          => __( 'No accommodation types found.', 'rentohost' ),
			'not_found_in_trash' => __( 'No accommodation types found in Trash.', 'rentohost' ),
			'all_items'          => __( 'Accommodation Types', 'rentohost' ),
			'menu_name'          => __( 'Accommodation Types', 'rentohost' ),
		);

		register_post_type(
			self::SLUG,
			array(
				'labels'              => $labels,
				'public'              => true,
				'show_ui'             => true,
				'show_in_menu'        => 'rentohost',
				'show_in_rest'        => true,
				'has_archive'         => 'rooms',
				'rewrite'             => array( 'slug' => 'rooms' ),
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
				'menu_icon'           => 'dashicons-building',
				'capability_type'     => 'post',
				'exclude_from_search' => false,
			)
		);
	}

	/**
	 * Published types.
	 *
	 * @return \WP_Post[]
	 */
	public static function query_published(): array {
		return get_posts(
			array(
				'post_type'      => self::SLUG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Gallery image URLs.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public static function gallery_urls( int $post_id ): array {
		$ids = get_post_meta( $post_id, '_rh_gallery', true );
		if ( ! is_array( $ids ) ) {
			$ids = array_filter( array_map( 'intval', explode( ',', (string) $ids ) ) );
		}
		$urls = array();
		foreach ( $ids as $id ) {
			$url = wp_get_attachment_image_url( (int) $id, 'large' );
			if ( $url ) {
				$urls[] = $url;
			}
		}
		return $urls;
	}

	/**
	 * Selected amenities with labels.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, string>
	 */
	public static function amenities( int $post_id ): array {
		$selected = get_post_meta( $post_id, '_rh_amenities', true );
		if ( ! is_array( $selected ) ) {
			$selected = array();
		}
		$catalog = self::amenity_catalog();
		$out     = array();
		foreach ( $selected as $key ) {
			if ( isset( $catalog[ $key ] ) ) {
				$out[ $key ] = $catalog[ $key ];
			}
		}
		return $out;
	}
}
