<?php
/**
 * Helper functions
 *
 * @package   lsx_wetu_importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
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
	if ( ! is_array( $options ) ) {
		$options = array();
	}
	if ( empty( $options ) ) {
		// Check for any previous options.
		$temp_options = get_option( '_lsx-to_settings', false );
		if ( is_array( $temp_options ) ) {
			if ( isset( $temp_options['lsx-wetu-importer'] ) && is_array( $temp_options['lsx-wetu-importer'] ) && ! empty( $temp_options['lsx-wetu-importer'] ) ) {
				$options = $temp_options['lsx-wetu-importer'];
			}
			if ( isset( $temp_options['api']['wetu_api_key'] ) && is_string( $temp_options['api']['wetu_api_key'] ) && '' !== $temp_options['api']['wetu_api_key'] ) {
				$options['api_key'] = $temp_options['api']['wetu_api_key'];
			}
		}
	}
	return $options;
}

/**
 * Get the post count.
 *
 * @param string $post_type
 * @param string $post_status
 * @return string
 */
function lsx_wetu_get_post_count( $post_type = '', $post_status = '' ) {
	global $wpdb;
	$count = '0';
	if ( '' !== $post_type && '' !== $post_status ) {
		$post_status = trim( $post_status );
		if ( 'tour' === $post_type ) {
			$wetu_tours = get_transient( 'lsx_ti_tours' );
			if ( false === $wetu_tours ) {
				return '0';
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$results = $wpdb->get_col( $wpdb->prepare( "SELECT `ID` FROM {$wpdb->posts} WHERE `post_status` = %s AND `post_type` = %s", $post_status, $post_type ) );
			if ( empty( $results ) ) {
				return '0';
			}
			update_meta_cache( 'post', array_map( 'intval', $results ) );
			$tour_wetu_ids = array();
			foreach ( (array) $wetu_tours as $wetu_tour ) {
				if ( isset( $wetu_tour['identifier'] ) ) {
					$tour_wetu_ids[ strtolower( $wetu_tour['identifier'] ) ] = true;
				}
			}
			$result_count = 0;
			foreach ( $results as $tour ) {
				$current_wetu_id = strtolower( (string) get_post_meta( $tour, 'lsx_wetu_id', true ) );
				if ( isset( $tour_wetu_ids[ $current_wetu_id ] ) && (int) WPML_Compat::get_post_in_language( $tour, 'tour' ) === (int) $tour ) {
					$result_count++;
				}
			}
			return (string) $result_count;
		}
		if ( WPML_Compat::is_active() ) {
			// Count the posts the list shows, which are those in one language.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$results = $wpdb->get_col( $wpdb->prepare( "SELECT `ID` FROM {$wpdb->posts} WHERE `post_status` = %s AND `post_type` = %s", $post_status, $post_type ) );
			return (string) count( array_filter( (array) $results, fn( $post_id ) => (int) WPML_Compat::get_post_in_language( $post_id, $post_type ) === (int) $post_id ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(`ID`) FROM {$wpdb->posts} WHERE `post_status` = %s AND `post_type` = %s", $post_status, $post_type ) );
		if ( false !== $result && '' !== $result ) {
			$count = $result;
		}
	}
	return $count;
}

/**
 * Returns the wetu queue count.
 *
 * @param string $post_type
 * @return string
 */
function lsx_wetu_get_queue_count( $post_type = '' ) {
	$count = '0';
	$queued_imports = get_option( 'lsx_wetu_importer_que', array() );
	if ( is_array( $queued_imports ) && isset( $queued_imports[ $post_type ] ) && is_array( $queued_imports[ $post_type ] ) ) {
		$count = count( $queued_imports[ $post_type ] );
	} elseif ( is_array( $queued_imports ) ) {
		// The importer saves the queue as a flat list of post IDs.
		_prime_post_caches( array_filter( array_map( 'intval', array_filter( $queued_imports, 'is_numeric' ) ) ), false, false );
		foreach ( $queued_imports as $queued_id ) {
			if ( is_numeric( $queued_id ) && get_post_type( (int) $queued_id ) === $post_type ) {
				++$count;
			}
		}
	}
	return $count;
}

/**
 * Returns the wetu tour count.
 *
 * @param string $post_type
 * @return string
 */
function lsx_wetu_get_tour_count( $post_type = '' ) {
	$count = '0';
	$wetu_tours = get_transient( 'lsx_ti_tours' );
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
