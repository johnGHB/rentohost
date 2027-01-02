<?php
/**
 * Condo unit custom post type.
 *
 * @package RentByHosting
 */

namespace RentByHosting\PostTypes;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Settings;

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
	 * Minimum nights required for a condo, using the unit and Settings values.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	public static function min_nights( int $post_id ): int {
		return max(
			1,
			(int) get_post_meta( $post_id, '_rh_min_nights', true ),
			(int) Settings::get( 'min_nights', 1 )
		);
	}

	/**
	 * Max adults, children, and guests allowed for a condo.
	 *
	 * @param int $post_id Post ID.
	 * @return array{adults:int,children:int,guests:int}
	 */
	public static function occupancy_limits( int $post_id ): array {
		$max_adults = (int) get_post_meta( $post_id, '_rh_max_adults', true );
		if ( $max_adults < 1 ) {
			$max_adults = 2;
		}
		$max_children = max( 0, (int) get_post_meta( $post_id, '_rh_max_children', true ) );
		if ( metadata_exists( 'post', $post_id, '_rh_max_guests' ) ) {
			$max_guests = max( 1, (int) get_post_meta( $post_id, '_rh_max_guests', true ) );
		} else {
			$max_guests = $max_adults + $max_children;
		}

		return array(
			'adults'   => $max_adults,
			'children' => $max_children,
			'guests'   => $max_guests,
		);
	}

	/**
	 * Occupancy error when adults, children, or total guests exceed the condo limits.
	 *
	 * @param int $post_id  Post ID.
	 * @param int $adults   Adults.
	 * @param int $children Children.
	 * @return string Empty when the guest counts are allowed.
	 */
	public static function occupancy_error( int $post_id, int $adults, int $children ): string {
		$limits   = self::occupancy_limits( $post_id );
		$messages = array();
		if ( $adults > $limits['adults'] ) {
			$messages[] = sprintf(
				/* translators: %d: max adults */
				__( 'This condo allows up to %d adults.', 'rentbyhosting' ),
				$limits['adults']
			);
		}
		if ( $children > $limits['children'] ) {
			$messages[] = sprintf(
				/* translators: %d: max children */
				__( 'This condo allows up to %d children.', 'rentbyhosting' ),
				$limits['children']
			);
		}
		if ( ( $adults + $children ) > $limits['guests'] ) {
			$messages[] = sprintf(
				/* translators: %d: max guests */
				__( 'This condo allows up to %d guests.', 'rentbyhosting' ),
				$limits['guests']
			);
		}

		return implode( ' ', $messages );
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
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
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

	/**
	 * Normalize condo detail lines from the edit form.
	 *
	 * Pasted anchors keep their URL so the weblink stays available after Update.
	 *
	 * @param string $raw Textarea value.
	 * @return string[]
	 */
	public static function sanitize_details( string $raw ): array {
		$raw = (string) preg_replace_callback(
			'/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is',
			static function ( array $match ): string {
				$href  = esc_url_raw( html_entity_decode( (string) $match[2], ENT_QUOTES, 'UTF-8' ) );
				$label = trim( wp_strip_all_tags( (string) $match[3] ) );
				if ( '' === $href ) {
					return $label;
				}
				if ( '' === $label || 0 === strcasecmp( $label, $href ) ) {
					return $href;
				}
				return $label . ' ' . $href;
			},
			$raw
		);
		$raw     = sanitize_textarea_field( $raw );
		$details = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ) ) );

		return $details;
	}

	/**
	 * Render a condo detail line with active weblinks.
	 *
	 * @param string $detail Detail line.
	 * @return string Safe HTML.
	 */
	public static function format_detail_html( string $detail ): string {
		$escaped = esc_html( $detail );
		$linked  = preg_replace_callback(
			'/\b((?:https?:\/\/|www\.)[^\s<]+)/i',
			static function ( array $match ): string {
				$raw   = (string) $match[1];
				$trail = '';
				while ( '' !== $raw && preg_match( '/[.,;:!?)]$/u', $raw ) ) {
					$trail = substr( $raw, -1 ) . $trail;
					$raw   = substr( $raw, 0, -1 );
				}
				$href = html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' );
				if ( 0 === stripos( $href, 'www.' ) ) {
					$href = 'https://' . $href;
				}
				$href = esc_url( $href );
				if ( '' === $href || '' === $raw ) {
					return $match[0];
				}
				return '<a href="' . $href . '" target="_blank" rel="noopener noreferrer">' . $raw . '</a>' . $trail;
			},
			$escaped
		);

		return is_string( $linked ) ? $linked : $escaped;
	}
}
