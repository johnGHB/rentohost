<?php
/**
 * Physical room unit CPT (hidden from public search).
 *
 * @package RentoHost
 */

namespace RentoHost\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Class RoomUnit
 */
class RoomUnit {

	public const SLUG = 'rh_room_unit';

	/**
	 * Register CPT.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'save_post_' . self::SLUG, array( __CLASS__, 'ensure_ical_token' ), 20, 2 );
	}

	/**
	 * Register the physical inventory CPT.
	 */
	public static function register_post_type(): void {
		$labels = array(
			'name'               => __( 'Physical Rooms', 'rentohost' ),
			'singular_name'      => __( 'Physical Room', 'rentohost' ),
			'add_new'            => __( 'Add Room', 'rentohost' ),
			'add_new_item'       => __( 'Add Physical Room', 'rentohost' ),
			'edit_item'          => __( 'Edit Physical Room', 'rentohost' ),
			'new_item'           => __( 'New Physical Room', 'rentohost' ),
			'search_items'       => __( 'Search Rooms', 'rentohost' ),
			'not_found'          => __( 'No rooms found.', 'rentohost' ),
			'not_found_in_trash' => __( 'No rooms found in Trash.', 'rentohost' ),
			'all_items'          => __( 'Physical Rooms', 'rentohost' ),
		);

		register_post_type(
			self::SLUG,
			array(
				'labels'              => $labels,
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => 'rentohost',
				'show_in_rest'        => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
			)
		);
	}

	/**
	 * Ensure each unit has a unique iCal export token.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public static function ensure_ical_token( int $post_id, \WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		$token = get_post_meta( $post_id, '_rh_ical_token', true );
		if ( ! $token ) {
			update_post_meta( $post_id, '_rh_ical_token', wp_generate_password( 24, false, false ) );
		}
	}

	/**
	 * Active unit IDs mapped to an accommodation type.
	 *
	 * @param int  $accommodation_id Type ID.
	 * @param bool $active_only      Skip maintenance units.
	 * @return int[]
	 */
	public static function ids_for_type( int $accommodation_id, bool $active_only = true ): array {
		$meta_query = array(
			array(
				'key'   => '_rh_accommodation_id',
				'value' => $accommodation_id,
			),
		);
		if ( $active_only ) {
			$meta_query[] = array(
				'key'     => '_rh_unit_status',
				'value'   => 'maintenance',
				'compare' => '!=',
			);
		}

		$ids = get_posts(
			array(
				'post_type'      => self::SLUG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);

		// Include units with empty status (treat as active).
		if ( $active_only ) {
			$legacy = get_posts(
				array(
					'post_type'      => self::SLUG,
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						array(
							'key'   => '_rh_accommodation_id',
							'value' => $accommodation_id,
						),
						array(
							'key'     => '_rh_unit_status',
							'compare' => 'NOT EXISTS',
						),
					),
				)
			);
			$ids = array_unique( array_merge( $ids, $legacy ) );
		}

		return array_map( 'intval', $ids );
	}

	/**
	 * All published units.
	 *
	 * @return \WP_Post[]
	 */
	public static function all(): array {
		return get_posts(
			array(
				'post_type'      => self::SLUG,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Linked accommodation type ID.
	 *
	 * @param int $unit_id Unit ID.
	 * @return int
	 */
	public static function type_id( int $unit_id ): int {
		return (int) get_post_meta( $unit_id, '_rh_accommodation_id', true );
	}
}
