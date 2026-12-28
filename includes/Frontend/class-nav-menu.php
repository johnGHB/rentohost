<?php
/**
 * Homepage navigation: condo units in, resort suites out.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\PostTypes\CondoUnit;

/**
 * Class NavMenu
 */
class NavMenu {

	/**
	 * Register filters.
	 */
	public static function register(): void {
		add_filter( 'wp_nav_menu_objects', array( __CLASS__, 'filter_items' ), 10, 2 );
	}

	/**
	 * Strip resort-suite items and append published condo units on the homepage menu.
	 *
	 * @param mixed $items Menu items.
	 * @param mixed $args  wp_nav_menu args.
	 * @return mixed
	 */
	public static function filter_items( $items, $args ) {
		if ( ! is_array( $items ) ) {
			return $items;
		}

		$items = self::remove_resort_suits( $items );
		$items = self::keep_messages_item( $items, $args );

		if ( ! self::is_homepage_menu( $args ) ) {
			return $items;
		}

		return self::append_condo_units( $items );
	}

	/**
	 * Whether this is the site header / homepage menu.
	 *
	 * @param mixed $args Args.
	 * @return bool
	 */
	private static function is_homepage_menu( $args ): bool {
		$location = '';
		$menu     = '';
		if ( is_object( $args ) ) {
			$location = (string) ( $args->theme_location ?? '' );
			$menu     = is_object( $args->menu ?? null ) ? (string) ( $args->menu->name ?? '' ) : (string) ( $args->menu ?? '' );
		} elseif ( is_array( $args ) ) {
			$location = (string) ( $args['theme_location'] ?? '' );
			$menu     = (string) ( $args['menu'] ?? '' );
		}

		$hay = strtolower( $location . ' ' . $menu );
		return (bool) preg_match( '/primary|header|main.?menu|main.?nav|top|home|menu-1/', $hay );
	}

	/**
	 * Drop Resort Suits / Resort Suites entries and their children.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	private static function remove_resort_suits( array $items ): array {
		$remove_ids = array();
		foreach ( $items as $item ) {
			if ( self::is_resort_suits_item( $item ) ) {
				$remove_ids[] = (int) ( $item->db_id ?? $item->ID ?? 0 );
				$remove_ids[] = (int) ( $item->ID ?? 0 );
			}
		}
		$remove_ids = array_values( array_filter( array_unique( $remove_ids ) ) );
		if ( ! $remove_ids ) {
			return $items;
		}

		$changed = true;
		while ( $changed ) {
			$changed = false;
			foreach ( $items as $item ) {
				$parent = (int) ( $item->menu_item_parent ?? 0 );
				$id     = (int) ( $item->db_id ?? $item->ID ?? 0 );
				if ( $parent && in_array( $parent, $remove_ids, true ) && ! in_array( $id, $remove_ids, true ) ) {
					$remove_ids[] = $id;
					$changed      = true;
				}
			}
		}

		return array_values(
			array_filter(
				$items,
				static function ( $item ) use ( $remove_ids ) {
					$id = (int) ( $item->db_id ?? $item->ID ?? 0 );
					return ! in_array( $id, $remove_ids, true );
				}
			)
		);
	}

	/**
	 * @param object $item Menu item.
	 */
	private static function is_resort_suits_item( $item ): bool {
		$title = strtolower( (string) ( $item->title ?? '' ) );
		$url   = strtolower( (string) ( $item->url ?? '' ) );
		$hay   = $title . ' ' . $url;
		return (bool) preg_match( '/resort[\s\-]*suit(e|es|s)?\b/', $hay );
	}

	/**
	 * Keep the Messages item on the top menu for logged-out visitors.
	 *
	 * @param array $items Menu items.
	 * @param mixed $args  wp_nav_menu args.
	 * @return array
	 */
	private static function keep_messages_item( array $items, $args ): array {
		if ( is_user_logged_in() || ! self::is_homepage_menu( $args ) ) {
			return $items;
		}

		$page = self::messages_page();
		if ( ! $page ) {
			return $items;
		}

		$permalink = untrailingslashit( (string) get_permalink( $page ) );
		foreach ( $items as $item ) {
			$title = strtolower( trim( (string) ( $item->title ?? '' ) ) );
			$url   = untrailingslashit( (string) ( $item->url ?? '' ) );
			if ( 'messages' === $title || (int) ( $item->object_id ?? 0 ) === (int) $page->ID || $url === $permalink ) {
				return $items;
			}
		}

		$item = wp_setup_nav_menu_item( $page );
		if ( ! $item ) {
			return $items;
		}

		$order = 0;
		foreach ( $items as $existing ) {
			$order = max( $order, (int) ( $existing->menu_order ?? 0 ) );
		}
		$item->ID               = 910000 + (int) $page->ID;
		$item->db_id            = $item->ID;
		$item->menu_item_parent = 0;
		$item->menu_order       = $order + 1;
		$item->title            = __( 'Messages', 'rentbyhosting' );
		$item->classes[]        = 'rh-messages-nav';
		$items[]                = $item;

		return $items;
	}

	/**
	 * Published Messages page, if it exists.
	 *
	 * @return \WP_Post|null
	 */
	private static function messages_page() {
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		foreach ( $pages as $page ) {
			$title = strtolower( trim( (string) $page->post_title ) );
			$slug  = strtolower( (string) $page->post_name );
			if ( 'messages' === $title || 'messages' === $slug || 'getmycode' === $slug ) {
				return $page;
			}
		}
		return null;
	}

	/**
	 * Append each published condo unit if it is not already in the menu.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	private static function append_condo_units( array $items ): array {
		$existing = array();
		$order    = 0;
		foreach ( $items as $item ) {
			$order = max( $order, (int) ( $item->menu_order ?? 0 ) );
			if ( CondoUnit::SLUG === ( $item->object ?? '' ) ) {
				$existing[] = (int) $item->object_id;
			}
			if ( ! empty( $item->url ) ) {
				foreach ( CondoUnit::query_published() as $condo ) {
					if ( untrailingslashit( (string) $item->url ) === untrailingslashit( (string) get_permalink( $condo ) ) ) {
						$existing[] = (int) $condo->ID;
					}
				}
			}
		}

		foreach ( CondoUnit::query_published() as $condo ) {
			if ( in_array( (int) $condo->ID, $existing, true ) ) {
				continue;
			}
			$item = wp_setup_nav_menu_item( get_post( $condo ) );
			if ( ! $item ) {
				continue;
			}
			++$order;
			$item->ID               = 900000 + (int) $condo->ID;
			$item->db_id            = $item->ID;
			$item->menu_item_parent = 0;
			$item->menu_order       = $order;
			$item->classes[]        = 'rh-condo-nav';
			$items[]                = $item;
		}

		return $items;
	}
}
