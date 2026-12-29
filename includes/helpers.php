<?php
/**
 * Helper functions
 *
 * @package   lsx_wetu_importer
 * @author    LightSpeed
 * @license   GPL-3.0+
 * @link
 * @copyright 2019 LightSpeed
 **/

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
 * @return int|string
 */
function lsx_wetu_get_post_count( $post_type = '', $post_status = '' ) {
	global $wpdb;
	$count = '0';
	if ( '' !== $post_type && '' !== $post_status ) {
		if ( 'tour' === $post_type ) {
			$wetu_tours = get_transient( 'lsx_ti_tours' );
			if ( false === $wetu_tours || ! is_array( $wetu_tours ) ) {
				return 0;
			}

			$tour_wetu_ids = array();
			foreach ( $wetu_tours as $wetu_tour ) {
				if ( is_array( $wetu_tour ) && isset( $wetu_tour['identifier'] ) ) {
					$tour_wetu_ids[] = strtolower( (string) $wetu_tour['identifier'] );
				}
			}
			$tour_wetu_ids = array_values( array_unique( array_filter( $tour_wetu_ids ) ) );
			if ( empty( $tour_wetu_ids ) ) {
				return 0;
			}

			$placeholders = implode( ',', array_fill( 0, count( $tour_wetu_ids ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded count, one query.
			$result = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT( DISTINCT p.ID )
					FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'lsx_wetu_id'
					WHERE p.post_type = 'tour'
					AND p.post_status = %s
					AND LOWER( m.meta_value ) IN ( {$placeholders} )",
					array_merge( array( trim( $post_status ) ), $tour_wetu_ids )
				)
			);
			return false !== $result && '' !== $result ? (int) $result : 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(`ID`) FROM {$wpdb->posts} WHERE `post_status` = %s AND `post_type` = %s", trim( $post_status ), $post_type ) );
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
 * @return int|string
 */
function lsx_wetu_get_queue_count( $post_type = '' ) {
	$queued_imports = get_option( 'lsx_wetu_importer_que', array() );
	if ( ! is_array( $queued_imports ) ) {
		return 0;
	}

	if ( '' === $post_type ) {
		if ( isset( $queued_imports[0] ) ) {
			return count( $queued_imports );
		}
		$total = 0;
		foreach ( $queued_imports as $items ) {
			$total += is_array( $items ) ? count( $items ) : 1;
		}
		return $total;
	}

	// Queue keyed by post type (e.g. array( 'accommodation' => array(...) )).
	if ( array_key_exists( $post_type, $queued_imports ) && is_array( $queued_imports[ $post_type ] ) ) {
		return count( $queued_imports[ $post_type ] );
	}

	// Flat list of post IDs.
	$count = 0;
	foreach ( $queued_imports as $post_id ) {
		if ( is_array( $post_id ) ) {
			continue;
		}
		if ( get_post_type( (int) $post_id ) === $post_type ) {
			$count++;
		}
	}
	return $count;
}

/**
 * Returns the wetu tour count.
 *
 * @param string $post_type
 * @return int|string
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
