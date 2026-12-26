<?php
/**
 * WordPress Posts menu support for front-end posts.
 *
 * @package RentByHosting
 */

namespace RentByHosting\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class GuestPosts
 */
class GuestPosts {

	/**
	 * Register Posts screen hooks.
	 */
	public static function register(): void {
		add_filter( 'views_edit-post', array( __CLASS__, 'views' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_list' ) );
		add_filter( 'manage_post_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_post_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'display_post_states', array( __CLASS__, 'states' ), 10, 2 );
	}

	/**
	 * Add a Guest posts view.
	 *
	 * @param array<string, string> $views Views.
	 * @return array<string, string>
	 */
	public static function views( array $views ): array {
		$url     = add_query_arg(
			array(
				'post_type'     => 'post',
				'rh_guest_posts'=> '1',
			),
			admin_url( 'edit.php' )
		);
		$current = isset( $_GET['rh_guest_posts'] ) ? ' class="current"' : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$views['rh_guest_posts'] = '<a href="' . esc_url( $url ) . '"' . $current . '>' . esc_html__( 'Guest posts', 'rentbyhosting' ) . '</a>';
		return $views;
	}

	/**
	 * Limit the Posts list to front-end submissions when requested.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function filter_list( $query ): void {
		global $pagenow;

		if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() ) {
			return;
		}
		if ( empty( $_GET['rh_guest_posts'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( 'post' !== $query->get( 'post_type' ) && '' !== (string) $query->get( 'post_type' ) ) {
			return;
		}

		$query->set(
			'meta_query',
			array(
				array(
					'key'   => '_rh_guest_post',
					'value' => '1',
				),
			)
		);
	}

	/**
	 * Add a guest author column.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$updated = array();
		foreach ( $columns as $key => $label ) {
			$updated[ $key ] = $label;
			if ( 'title' === $key ) {
				$updated['rh_guest_author'] = __( 'Guest author', 'rentbyhosting' );
			}
		}
		return $updated;
	}

	/**
	 * Render the guest author column.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function column( string $column, int $post_id ): void {
		if ( 'rh_guest_author' !== $column ) {
			return;
		}
		$author = trim( (string) get_post_meta( $post_id, '_rh_guest_author', true ) );
		echo '' !== $author ? esc_html( $author ) : '&mdash;';
	}

	/**
	 * Mark front-end submissions in the Posts list.
	 *
	 * @param array<string, string> $states States.
	 * @param \WP_Post              $post   Post.
	 * @return array<string, string>
	 */
	public static function states( array $states, $post ): array {
		if ( $post instanceof \WP_Post && get_post_meta( (int) $post->ID, '_rh_guest_post', true ) ) {
			$states['rh_guest_post'] = __( 'Guest post', 'rentbyhosting' );
		}
		return $states;
	}
}
