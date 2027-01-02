<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package RentByHosting
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$tables = array(
	$wpdb->prefix . 'rh_ledger',
	$wpdb->prefix . 'rh_pricing_rules',
	$wpdb->prefix . 'rh_calendar_rates',
	$wpdb->prefix . 'rh_gap_overrides',
	$wpdb->prefix . 'rh_fees',
	$wpdb->prefix . 'rh_reservations',
	$wpdb->prefix . 'rh_reservation_items',
	$wpdb->prefix . 'rh_ical_sources',
	$wpdb->prefix . 'rh_message_threads',
	$wpdb->prefix . 'rh_messages',
);

foreach ( $tables as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

$options = array(
	'rh_settings',
	'rh_db_version',
	'rh_calendar_rates_migrated',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

$post_types = array( 'rh_condo_unit', 'rh_accommodation', 'rh_room_unit' );
foreach ( $post_types as $post_type ) {
	$ids = get_posts(
		array(
			'post_type'      => $post_type,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
}

wp_clear_scheduled_hook( 'rh_ical_sync' );
wp_clear_scheduled_hook( 'rh_expire_holds' );
