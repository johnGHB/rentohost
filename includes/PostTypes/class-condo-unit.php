<?php
/**
 * Condo unit custom post type.
 *
 * @package RentByHosting
 */

namespace RentByHosting\PostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Class CondoUnit
 */
class CondoUnit {

	public const SLUG = 'rh_condo_unit';

	/**
	 * Register CPT.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'save_post_' . self::SLUG, array( __CLASS__, 'ensure_ical_token' ), 20, 2 );
		add_filter( 'use_block_editor_for_post_type', array( __CLASS__, 'use_classic_editor' ), 10, 2 );
	}

	/**
	 * Use the classic Add Condo Unit screen so Featured image and Publish stay movable blocks.
	 *
	 * @param bool   $use       Whether the block editor is enabled.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function use_classic_editor( $use, $post_type ): bool {
		if ( self::SLUG === $post_type ) {
			return false;
		}
		return (bool) $use;
	}

	/**
	 * Register the public condo unit CPT.
	 */
	public static function register_post_type(): void {
		$labels = array(
			'name'               => __( 'Condo Units', 'rentbyhosting' ),
			'singular_name'      => __( 'Condo Unit', 'rentbyhosting' ),
			'add_new'            => __( 'Add Condo Unit', 'rentbyhosting' ),
			'add_new_item'       => __( 'Add Condo Unit', 'rentbyhosting' ),
			'edit_item'          => __( 'Edit Condo Unit', 'rentbyhosting' ),
			'new_item'           => __( 'New Condo Unit', 'rentbyhosting' ),
			'view_item'          => __( 'View Condo Unit', 'rentbyhosting' ),
			'search_items'       => __( 'Search Condo Units', 'rentbyhosting' ),
			'not_found'          => __( 'No condo units found.', 'rentbyhosting' ),
			'not_found_in_trash' => __( 'No condo units found in Trash.', 'rentbyhosting' ),
			'all_items'          => __( 'Condo Units', 'rentbyhosting' ),
			'menu_name'          => __( 'Condo Units', 'rentbyhosting' ),
		);

		register_post_type(
			self::SLUG,
			array(
				'labels'              => $labels,
				'public'              => true,
				'show_ui'             => true,
				'show_in_menu'        => 'rentbyhosting',
				'show_in_nav_menus'   => true,
				'show_in_rest'        => true,
				'has_archive'         => false,
				'rewrite'             => array(
					'slug'       => 'condo-units',
					'with_front' => false,
				),
				'supports'            => array( 'title', 'thumbnail', 'page-attributes', 'comments' ),
				'menu_icon'           => 'dashicons-building',
				'capability_type'     => 'post',
				'exclude_from_search' => false,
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
		if ( ! $token && ! get_post_meta( $post_id, '_rh_ical_export_disabled', true ) ) {
			update_post_meta( $post_id, '_rh_ical_token', wp_generate_password( 24, false, false ) );
		}

		\RentByHosting\Installer::copy_unit_taxes(
			$post_id,
			\RentByHosting\Settings::default_location_taxes()
		);
	}

	/**
	 * Published condo units.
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
	 * All condo units including drafts (admin pickers).
	 *
	 * @return \WP_Post[]
	 */
	public static function all(): array {
		return get_posts(
			array(
				'post_type'      => self::SLUG,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * Whether the condo is bookable inventory.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_active( int $post_id ): bool {
		$post = get_post( $post_id );
		if ( ! $post || self::SLUG !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}
		return 'maintenance' !== (string) get_post_meta( $post_id, '_rh_unit_status', true );
	}

	/**
	 * Inventory IDs for a condo (the condo itself).
	 *
	 * @param int  $condo_id    Condo ID.
	 * @param bool $active_only Skip offline units.
	 * @return int[]
	 */
	public static function inventory_ids( int $condo_id, bool $active_only = true ): array {
		if ( $active_only && ! self::is_active( $condo_id ) ) {
			return array();
		}
		$post = get_post( $condo_id );
		if ( ! $post || self::SLUG !== $post->post_type ) {
			return array();
		}
		return array( $condo_id );
	}

	/**
	 * Gallery attachment IDs.
	 *
	 * @param int $post_id Post ID.
	 * @return int[]
	 */
	public static function gallery_ids( int $post_id ): array {
		$ids = get_post_meta( $post_id, '_rh_gallery', true );
		if ( ! is_array( $ids ) ) {
			$ids = array_filter( array_map( 'intval', explode( ',', (string) $ids ) ) );
		}
		return array_values( array_filter( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Gallery image URLs.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public static function gallery_urls( int $post_id ): array {
		$urls = array();
		foreach ( self::gallery_ids( $post_id ) as $id ) {
			$url = wp_get_attachment_image_url( $id, 'large' );
			if ( $url ) {
				$urls[] = $url;
			}
		}
		return $urls;
	}

	/**
	 * Headline shown below the gallery.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function title_line( int $post_id ): string {
		$line = (string) get_post_meta( $post_id, '_rh_title_line', true );
		return $line !== '' ? $line : (string) get_the_title( $post_id );
	}

	/**
	 * Condo detail lines.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	public static function details( int $post_id ): array {
		$details = get_post_meta( $post_id, '_rh_details', true );
		if ( ! is_array( $details ) ) {
			$details = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $details ) ) );
		}
		return array_values( array_filter( array_map( 'strval', $details ) ) );
	}
}
