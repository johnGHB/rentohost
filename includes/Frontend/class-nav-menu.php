<?php
/**
 * Homepage navigation: condo units in, resort suites out.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Messages\Store;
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
		add_filter( 'nav_menu_link_attributes', array( __CLASS__, 'messages_link_attributes' ), 10, 2 );
		add_action( 'wp_logout', array( __CLASS__, 'purge_page_caches' ) );
		add_action( 'init', array( __CLASS__, 'maybe_purge_page_caches' ), 20 );
	}

	/**
	 * Clear cached public pages after a plugin update so logged-out menus stay current.
	 */
	public static function maybe_purge_page_caches(): void {
		$stored = (string) get_option( 'rh_menu_cache_version', '' );
		if ( $stored === (string) RENTBYHOSTING_VERSION ) {
			return;
		}
		self::purge_page_caches();
		update_option( 'rh_menu_cache_version', (string) RENTBYHOSTING_VERSION, false );
	}

	/**
	 * Ask common page caches to drop stored public HTML.
	 */
	public static function purge_page_caches(): void {
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( class_exists( '\LiteSpeed\Purge' ) && method_exists( '\LiteSpeed\Purge', 'purge_all' ) ) {
			\LiteSpeed\Purge::purge_all();
		}
		do_action( 'litespeed_purge_all' );
		do_action( 'cache_enabler_clear_complete_cache' );
		do_action( 'ce_clear_cache' );
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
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
		$items = self::place_messages_item( $items );
		$items = self::point_messages_item( $items );
		$items = self::mark_unread_messages_item( $items );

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
	 * Keep the Messages item on the top menu.
	 *
	 * @param array $items Menu items.
	 * @param mixed $args  wp_nav_menu args.
	 * @return array
	 */
	private static function keep_messages_item( array $items, $args ): array {
		if ( ! self::is_site_menu( $items, $args ) ) {
			return $items;
		}

		$page = self::messages_page();
		if ( ! $page ) {
			return $items;
		}

		if ( self::menu_has_messages( $items, $page ) ) {
			return $items;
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
		$item->url              = self::messages_url();
		$item->classes[]        = 'rh-messages-nav';
		$items[]                = $item;

		return $items;
	}

	/**
	 * Keep every Messages menu item linked to the Messages page.
	 *
	 * @param array $items Menu items.
	 * @return array
	 */
	private static function point_messages_item( array $items ): array {
		$page = self::messages_page();
		$url  = self::messages_url();
		foreach ( $items as $item ) {
			if ( self::is_messages_nav_item( $item, $page ) ) {
				$item->url = $url;
			}
		}
		return $items;
	}

	/**
	 * Highlight the Messages menu item while the viewer has unread messages.
	 *
	 * @param array $items Menu items.
	 * @return array
	 */
	private static function mark_unread_messages_item( array $items ): array {
		if ( ! is_user_logged_in() ) {
			return $items;
		}

		$page    = self::messages_page();
		$unread  = Store::has_unread( get_current_user_id(), current_user_can( 'manage_options' ) );
		foreach ( $items as $item ) {
			if ( ! self::is_messages_nav_item( $item, $page ) ) {
				continue;
			}
			$classes = isset( $item->classes ) && is_array( $item->classes ) ? $item->classes : array();
			$classes[] = 'rh-messages-nav';
			if ( $unread ) {
				$classes[] = 'is-unread';
			} else {
				$classes = array_values( array_diff( $classes, array( 'is-unread' ) ) );
			}
			$item->classes = array_values( array_unique( $classes ) );
			$item->url     = self::messages_url();
		}

		return $items;
	}

	/**
	 * Whether this menu item is the Messages page.
	 *
	 * @param object        $item Menu item.
	 * @param \WP_Post|null $page Messages page.
	 */
	private static function is_messages_nav_item( $item, $page ): bool {
		$title = strtolower( trim( (string) ( $item->title ?? '' ) ) );
		$url   = untrailingslashit( (string) ( $item->url ?? '' ) );
		if ( 'messages' === $title ) {
			return true;
		}
		if ( $page && (int) ( $item->object_id ?? 0 ) === (int) $page->ID ) {
			return true;
		}
		if ( $page && $url === untrailingslashit( (string) get_permalink( $page ) ) ) {
			return true;
		}
		return false !== strpos( $url, '/getmycode' );
	}

	/**
	 * Point the Messages menu link at the Messages page.
	 *
	 * @param array  $atts Link attributes.
	 * @param object $item Menu item.
	 * @return array
	 */
	public static function messages_link_attributes( $atts, $item ) {
		if ( ! is_array( $atts ) ) {
			return $atts;
		}
		if ( self::is_messages_nav_item( $item, self::messages_page() ) ) {
			$atts['href'] = self::messages_url();
		}
		return $atts;
	}

	/**
	 * Keep Messages immediately before My Account on the top menu.
	 *
	 * @param array $items Menu items.
	 * @return array
	 */
	private static function place_messages_item( array $items ): array {
		$messages = null;
		$account  = null;
		foreach ( $items as $index => $item ) {
			$title = strtolower( trim( (string) ( $item->title ?? '' ) ) );
			if ( null === $messages && 'messages' === $title ) {
				$messages = $index;
			}
			if ( null === $account && in_array( $title, array( 'my account', 'account' ), true ) ) {
				$account = $index;
			}
		}
		if ( null === $messages || null === $account || $messages < $account ) {
			return $items;
		}

		$item = $items[ $messages ];
		array_splice( $items, $messages, 1 );
		array_splice( $items, $account, 0, array( $item ) );
		return array_values( $items );
	}

	/**
	 * Whether this menu is the site header menu.
	 *
	 * @param array $items Menu items.
	 * @param mixed $args  wp_nav_menu args.
	 */
	private static function is_site_menu( array $items, $args ): bool {
		if ( self::is_homepage_menu( $args ) ) {
			return true;
		}
		foreach ( $items as $item ) {
			$title = strtolower( trim( (string) ( $item->title ?? '' ) ) );
			if ( in_array( $title, array( 'home', 'my account', 'guest comments', 'guest reviews' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the menu already includes Messages.
	 *
	 * @param array    $items Menu items.
	 * @param \WP_Post $page  Messages page.
	 */
	private static function menu_has_messages( array $items, $page ): bool {
		$permalink = untrailingslashit( (string) get_permalink( $page ) );
		foreach ( $items as $item ) {
			$title = strtolower( trim( (string) ( $item->title ?? '' ) ) );
			$url   = untrailingslashit( (string) ( $item->url ?? '' ) );
			if ( 'messages' === $title || (int) ( $item->object_id ?? 0 ) === (int) $page->ID || $url === $permalink ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Published Messages page, if it exists.
	 *
	 * @return \WP_Post|null
	 */
	private static function messages_page() {
		foreach ( array( 'getmycode', 'messages' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page instanceof \WP_Post && in_array( $page->post_status, array( 'publish', 'private' ), true ) ) {
				return $page;
			}
		}

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'private' ),
				'posts_per_page' => 100,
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
	 * Public Messages URL for the logged-out menu fallback.
	 */
	public static function messages_url(): string {
		$page = self::messages_page();
		if ( $page ) {
			return (string) get_permalink( $page );
		}
		return home_url( '/getmycode/' );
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
