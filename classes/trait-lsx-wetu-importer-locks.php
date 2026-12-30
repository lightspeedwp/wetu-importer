<?php
/**
 * Option-based import lock helpers.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lock helpers shared by production and tests.
 */
trait LSX_WETU_Importer_Locks {

	/**
	 * Takes a short option-based lock.
	 *
	 * @param string $name    Option name.
	 * @param int    $timeout Seconds after which a lock is treated as abandoned.
	 * @return string|false The lock token when the lock was taken, or false.
	 */
	protected function acquire_import_lock( $name, $timeout = 30 ) {
		$token = $this->create_import_lock_token();

		global $wpdb;

		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && isset( $wpdb->options ) ) {
			$inserted = $wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)",
					$name,
					$token,
					'off'
				)
			);
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $name, 'options' );
				wp_cache_delete( 'notoptions', 'options' );
			}
			if ( false !== $inserted && 0 < (int) $inserted ) {
				return $token;
			}
		} elseif ( add_option( $name, $token, '', false ) ) {
			return $token;
		}

		$current   = (string) get_option( $name, '' );
		$locked_at = (int) $current;
		if ( 0 < $locked_at && ( time() - $locked_at ) < $timeout ) {
			return false;
		}

		if ( $this->replace_import_lock_value( $name, $current, $token ) ) {
			return $token;
		}

		return false;
	}

	/**
	 * Atomically replaces an expired lock value.
	 *
	 * @param string $name Option name.
	 * @param string $old  Expected current value.
	 * @param string $new  New lock value.
	 * @return bool Whether the value was replaced.
	 */
	protected function replace_import_lock_value( $name, $old, $new ) {
		global $wpdb;

		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && isset( $wpdb->options ) ) {
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
					$new,
					$name,
					$old
				)
			);
			// The row changed behind the options API, so drop its cached value.
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $name, 'options' );
			}
			return false !== $updated && 0 < (int) $updated;
		}

		$current = (string) get_option( $name, '' );
		if ( $current !== $old ) {
			return false;
		}
		update_option( $name, $new, false );
		return (string) get_option( $name, '' ) === $new;
	}

	/**
	 * Creates a lock token that embeds the acquisition time.
	 *
	 * @return string
	 */
	protected function create_import_lock_token() {
		return time() . '|' . uniqid( 'lsx_wetu_lock_', true );
	}

	/**
	 * Releases an option-based lock.
	 *
	 * @param string       $name  Option name.
	 * @param string|false $token Lock token returned by acquire_import_lock().
	 * @return void
	 */
	protected function release_import_lock( $name, $token = false ) {
		if ( false === $token || '' === (string) $token ) {
			return;
		}

		global $wpdb;

		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && isset( $wpdb->options ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
					$name,
					(string) $token
				)
			);
			// The row changed behind the options API, so drop its cached value.
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $name, 'options' );
			}
			return;
		}

		if ( (string) get_option( $name, '' ) === (string) $token ) {
			delete_option( $name );
		}
	}
}
