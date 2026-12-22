<?php
/**
 * Helper functions
 *
 * @package   lsx_wetu_importer
 * @author    LightSpeed
 * @license   GPL-2.0+
 * @link
 * @copyright 2019 LightSpeed
 **/

use lsx\wetu_importer\classes\WPML_Compat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gets the settings
 *
 * @return array
 */
function lsx_wetu_get_options() {
	$options = get_option( 'lsx_wetu_importer_settings', array() );
	if ( empty( $options ) ) {
		// Check for any previous options.
		$temp_options = get_option( '_lsx-to_settings', false );
		if ( false !== $temp_options && isset( $temp_options['lsx-wetu-importer'] ) && ! empty( $temp_options['lsx-wetu-importer'] ) ) {
			$options = $temp_options['lsx-wetu-importer'];
		}
		if ( false !== $temp_options && isset( $temp_options['api']['wetu_api_key'] ) && '' !== $temp_options['api']['wetu_api_key'] ) {
			$options['api_key'] = $temp_options['api']['wetu_api_key'];
		}
	}
	return $options;
}

/**
 * Get the post count.
 *
 * @param string $post_type
 * @param string $post_status
 * @return void
 */
function lsx_wetu_get_post_count( $post_type = '', $post_status = '' ) {
	global $wpdb;
	$count = '0';
	if ( '' !== $post_type && '' !== $post_status ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(`ID`) FROM {$wpdb->posts} WHERE `post_status` = %s AND `post_type` = %s", trim( $post_status ), $post_type ) );
		if ( false !== $result && '' !== $result ) {
			if ( 'tour' === $post_type ) {
				$wetu_tours = get_transient( 'lsx_ti_tours' );
				if ( false !== $wetu_tours ) {

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$results = $wpdb->get_results( $wpdb->prepare( "SELECT `ID` FROM {$wpdb->posts} WHERE `post_status` = %s AND `post_type` = %s", trim( $post_status ), $post_type ) );
					$result_count = 0;
					$tour_wetu_ids = array();
					foreach ( $wetu_tours as $wetu_tour ) {
						$tour_wetu_ids[] = strtolower( $wetu_tour['identifier'] );
					}

					if ( ! empty( $results ) ) {
						foreach ( $results as $tour ) {
							$current_wetu_id = strtolower( get_post_meta( $tour->ID, 'lsx_wetu_id', true ) );

							// Check if the current Wetu ID is in the list of Wetu tour IDs.
							if ( in_array( $current_wetu_id, $tour_wetu_ids ) && (int) WPML_Compat::get_post_in_language( $tour->ID, 'tour' ) === (int) $tour->ID ) {
								$result_count++;
							}
						}
					}
					$result = $result_count;
				} else {
					$result = 0;
				}
			} elseif ( WPML_Compat::is_active() ) {
				// Count the posts the list shows, which are those in one language.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$results = $wpdb->get_results( $wpdb->prepare( "SELECT `ID` FROM {$wpdb->posts} WHERE `post_status` = %s AND `post_type` = %s", trim( $post_status ), $post_type ) );
				$result  = count( array_filter( $results, fn( $row ) => (int) WPML_Compat::get_post_in_language( $row->ID, $post_type ) === (int) $row->ID ) );
			}
			$count = $result;
		}
	}
	return $count;
}

/**
 * Returns the wetu queue count.
 *
 * @param string $post_type
 * @return void
 */
function lsx_wetu_get_queue_count( $post_type = '' ) {
	$count = '0';
	$queued_imports = get_option( 'lsx_wetu_importer_que', array() );
	if ( isset( $queued_imports[ $post_type ] ) ) {
		$count = count( $queued_imports[ $post_type ] );
	}
	return $count;
}

/**
 * Returns the wetu tour count.
 *
 * @param string $post_type
 * @return void
 */
function lsx_wetu_get_tour_count( $post_type = '' ) {
	$count = '0';
	$wetu_tours = get_transient( 'lsx_ti_tours', array() );
	if ( ! empty( $wetu_tours ) ) {
		$count = count( $wetu_tours );
	}
	return $count;
}

/**
 * Uses the legacy "_lsx-to_settings" entry only when the Settings screen has
 * never saved anything. Merging key by key would bring back a stale "on",
 * because an unticked checkbox is not saved at all.
 *
 * @param array|false $options Settings from lsx_wetu_importer_settings.
 * @param array|false $legacy  The plugin's entry in _lsx-to_settings.
 * @return array|false
 */
function lsx_wetu_merge_legacy_options( $options, $legacy ) {
	if ( empty( $legacy ) || ! is_array( $legacy ) ) {
		return $options;
	}
	if ( empty( $options ) || ! is_array( $options ) ) {
		return $legacy;
	}
	return $options;
}

/**
 * The status an existing post gets when it is synced. A sync publishes the post,
 * except that a private one stays private.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function lsx_wetu_get_synced_post_status( $post_id ) {
	return 'private' === get_post_status( $post_id ) ? 'private' : 'publish';
}
