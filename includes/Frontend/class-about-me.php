<?php
/**
 * About Me host profile shortcode for menus and pages.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Frontend;

defined( 'ABSPATH' ) || exit;

use RentByHosting\Settings;

/**
 * Class AboutMe
 */
class AboutMe {

	public const SHORTCODE = 'rbh_aboutme';

	/**
	 * Register menu filters.
	 */
	public static function register(): void {
		add_filter( 'nav_menu_item_title', array( __CLASS__, 'menu_title' ), 10, 3 );
		add_filter( 'nav_menu_css_class', array( __CLASS__, 'menu_class' ), 10, 2 );
		add_filter( 'nav_menu_link_attributes', array( __CLASS__, 'menu_link' ), 10, 2 );
	}

	/**
	 * Keep a media library image ID, or 0.
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public static function sanitize_photo( $value ): int {
		$id = absint( $value );
		return $id && wp_attachment_is_image( $id ) ? $id : 0;
	}

	/**
	 * Keep a page ID, or 0.
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public static function sanitize_page( $value ): int {
		$id = absint( $value );
		return $id && 'page' === get_post_type( $id ) ? $id : 0;
	}

	/**
	 * Host name from Settings.
	 *
	 * @return string
	 */
	public static function name(): string {
		return trim( (string) Settings::get( 'about_me_name', '' ) );
	}

	/**
	 * URL of the published About Me page chosen in Settings.
	 *
	 * @return string
	 */
	public static function page_url(): string {
		$id = (int) Settings::get( 'about_me_page', 0 );
		return $id > 0 && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Whether a menu label is the About Me shortcode.
	 *
	 * @param mixed $title Menu label.
	 * @return bool
	 */
	public static function is_menu_label( $title ): bool {
		return is_string( $title ) && 1 === preg_match( '/^\s*\[\s*' . self::SHORTCODE . '\s*\/?\]\s*$/i', $title );
	}

	/**
	 * Circular photo, or the host's initial when no photo is set.
	 *
	 * @param string $class CSS class.
	 * @param string $size  Image size.
	 * @return string
	 */
	private static function photo( string $class, string $size ): string {
		$id    = (int) Settings::get( 'about_me_photo', 0 );
		$image = $id > 0 ? wp_get_attachment_image(
			$id,
			$size,
			false,
			array(
				'class'   => $class,
				'alt'     => '',
				'loading' => 'eager',
			)
		) : '';
		if ( '' !== $image ) {
			return $image;
		}

		$name    = self::name();
		$initial = preg_match( '/^./u', $name, $first ) ? $first[0] : '';
		$inner   = '' !== $initial
			? esc_html( $initial )
			: '<svg viewBox="0 0 24 24" fill="currentColor" focusable="false"><path d="M12 12a5 5 0 1 0 0-10 5 5 0 0 0 0 10zm0 2c-4.4 0-9 2.2-9 5v3h18v-3c0-2.8-4.6-5-9-5z"/></svg>';
		return '<span class="' . esc_attr( $class ) . ' rh-aboutme-placeholder" aria-hidden="true">' . $inner . '</span>';
	}

	/**
	 * Replace the shortcode in a menu label with the host photo.
	 *
	 * @param mixed $title Menu label.
	 * @param mixed $item  Menu item.
	 * @param mixed $args  wp_nav_menu args.
	 * @return mixed
	 */
	public static function menu_title( $title, $item = null, $args = null ) {
		if ( ! self::is_menu_label( $title ) && ! ( is_object( $item ) && self::is_menu_label( $item->title ?? '' ) ) ) {
			return $title;
		}
		$menu_id = is_object( $args ) ? (string) ( $args->menu_id ?? '' ) : '';
		$class   = 'rh-aboutme-nav-inner' . ( '-mobile' === substr( $menu_id, -7 ) ? ' is-mobile' : '' );
		return '<span class="' . $class . '">' . self::photo( 'rh-aboutme-nav-photo', 'thumbnail' ) . '<span class="rh-aboutme-nav-label">' . esc_html__( 'About Me', 'rentbyhosting' ) . '</span></span>';
	}

	/**
	 * Mark the About Me menu item.
	 *
	 * @param mixed $classes Classes.
	 * @param mixed $item    Menu item.
	 * @return mixed
	 */
	public static function menu_class( $classes, $item = null ) {
		if ( is_array( $classes ) && is_object( $item ) && self::is_menu_label( $item->title ?? '' ) ) {
			$classes[] = 'rh-aboutme-nav';
			$url       = self::menu_url( (string) ( $item->url ?? '' ) );
			if ( $url !== (string) ( $item->url ?? '' ) ) {
				$classes = array_values( array_diff( $classes, array( 'current-menu-item', 'current_page_item' ) ) );
				if ( self::is_current( $url ) ) {
					$classes[] = 'current-menu-item';
				}
			}
		}
		return $classes;
	}

	/**
	 * Point the About Me menu item at the page chosen in Settings.
	 *
	 * @param mixed $atts Link attributes.
	 * @param mixed $item Menu item.
	 * @return mixed
	 */
	public static function menu_link( $atts, $item = null ) {
		if ( ! is_array( $atts ) || ! is_object( $item ) || ! self::is_menu_label( $item->title ?? '' ) ) {
			return $atts;
		}
		$href = (string) ( $atts['href'] ?? '' );
		$url  = self::menu_url( $href );
		if ( $url !== $href ) {
			$atts['href'] = $url;
			unset( $atts['aria-current'] );
			if ( self::is_current( $url ) ) {
				$atts['aria-current'] = 'page';
			}
		}
		$name          = self::name();
		$atts['title'] = '' !== $name
			/* translators: %s: host name */
			? sprintf( __( 'About %s', 'rentbyhosting' ), $name )
			: __( 'About Me', 'rentbyhosting' );
		return $atts;
	}

	/**
	 * About Me URL for the page card: the Settings page, then the menu item, then an about-me page.
	 *
	 * @return string
	 */
	private static function link_url(): string {
		$url = self::page_url();
		if ( '' !== $url ) {
			return $url;
		}
		foreach ( (array) wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				if ( is_object( $item ) && self::is_menu_label( $item->title ?? '' ) && ! empty( $item->url ) && '#' !== $item->url ) {
					return (string) $item->url;
				}
			}
		}
		return self::fallback_url();
	}

	/**
	 * Menu link: the Settings page, then the item's own link, then an about-me page.
	 *
	 * @param string $href The item's own link.
	 * @return string
	 */
	private static function menu_url( string $href ): string {
		$url = self::page_url();
		if ( '' === $url && ( '' === $href || '#' === $href ) ) {
			$url = self::fallback_url();
		}
		return '' !== $url && ! self::same_url( $url, $href ) ? $url : $href;
	}

	/**
	 * URL of a published page with the about-me slug.
	 *
	 * @return string
	 */
	private static function fallback_url(): string {
		$page = get_page_by_path( 'about-me' );
		return $page && 'publish' === $page->post_status ? (string) get_permalink( $page ) : '';
	}

	/**
	 * Whether a URL points at the page being viewed.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_current( string $url ): bool {
		return is_singular() && self::same_url( $url, (string) get_permalink( get_queried_object_id() ) );
	}

	/**
	 * Whether two URLs point at the same page.
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 * @return bool
	 */
	private static function same_url( string $a, string $b ): bool {
		$clean = static function ( string $url ): string {
			return untrailingslashit( strtolower( (string) preg_replace( '#^https?://[^/?\#]*#i', '', trim( $url ) ) ) );
		};
		return '' !== $a && '' !== $b && $clean( $a ) === $clean( $b );
	}

	/**
	 * Render the host card, or the full profile on the About Me page.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'view'  => '',
				'count' => 3,
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		$name = self::name();
		$url  = self::link_url();
		if ( '' === $name && '' === $url && ! (int) Settings::get( 'about_me_photo', 0 ) ) {
			return current_user_can( 'manage_options' )
				? '<p>' . esc_html__( 'Add a photo, host name, and page under About Me in RentByHosting Settings.', 'rentbyhosting' ) . '</p>'
				: '';
		}

		Assets::enqueue();

		$view    = sanitize_key( (string) $atts['view'] );
		$profile = 'profile' === $view || ( 'card' !== $view && self::is_current( $url ) );
		$reviews = Reviews::query();
		$rating  = Reviews::summarize( $reviews );
		$count   = max( 0, (int) $atts['count'] );
		$reviews = $profile && $count > 0 ? array_slice( $reviews, 0, $count ) : array();
		$photo   = self::photo( 'rh-aboutme-photo', 'medium' );
		$contact = $profile ? NavMenu::messages_url() : '';

		ob_start();
		include RENTBYHOSTING_PATH . 'templates/about-me.php';
		return (string) ob_get_clean();
	}
}
