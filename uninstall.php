<?php
/**
 * Uninstall cleanup for Wetu Content Importer.
 *
 * Removes plugin options and caches. Imported content (posts, post meta and
 * attachments) is intentionally left in place.
 *
 * @package lsx_wetu_importer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'lsx_wetu_importer_settings' );
delete_option( 'lsx_wetu_importer_accommodation_settings' );
delete_option( 'lsx_wetu_importer_destination_settings' );
delete_option( 'lsx_wetu_importer_tour_settings' );
delete_option( 'lsx_wetu_importer_que' );
delete_option( 'lsx_wetu_sync_schedule' );
delete_option( 'lsx_wetu_sync_last_run' );
delete_option( 'lsx_wetu_sync_failed_new' );
delete_option( 'lsx_wetu_sync_upgrade_notice' );
delete_option( 'lsx_wetu_title_next_slot' );
delete_option( 'lsx_ti_tours_api_options' );

delete_transient( 'lsx_ti_tours' );
delete_transient( 'lsx_wetu_failed_items' );

global $wpdb;
if ( isset( $wpdb ) ) {
	// Remove room sync lock options and tagged-tour caches.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'lsx_wetu_room_sync_lock_' ) . '%',
			$wpdb->esc_like( '_transient_lsx_wetu_tagged_tours_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_lsx_wetu_tagged_tours_' ) . '%'
		)
	);
}
