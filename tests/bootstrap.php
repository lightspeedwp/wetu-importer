<?php
/**
 * Minimal, hermetic bootstrap for unit-testing pure-logic methods on the WETU
 * importer classes without a full WordPress installation.
 *
 * This is intentionally NOT a WordPress test suite (no wp-phpunit, no DB). It
 * stubs only the handful of WordPress functions that
 * LSX_WETU_Importer_Tours::normalize_featured_image_value() calls, backed by
 * an in-memory fake attachment table the tests populate directly. That is
 * enough to exercise the real method under test with no mocking framework.
 *
 * @package LSX_WETU_Importer_Tours
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/**
 * In-memory fake attachment table: attachment_id => url.
 * Tests populate this directly via $GLOBALS before calling the method under
 * test, then unset it in tearDown.
 *
 * @var array<int, string>
 */
$GLOBALS['test_fake_attachments'] = array();

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Test stub.
	}
}

if ( ! function_exists( 'wp_get_attachment_url' ) ) {
	function wp_get_attachment_url( $attachment_id ) {
		return $GLOBALS['test_fake_attachments'][ $attachment_id ] ?? false;
	}
}

if ( ! function_exists( 'attachment_url_to_postid' ) ) {
	function attachment_url_to_postid( $url ) {
		$id = array_search( $url, $GLOBALS['test_fake_attachments'], true );
		return false === $id ? 0 : $id;
	}
}

// LSX_WETU_Importer_Tours extends LSX_WETU_Importer, whose real file runs
// plugin bootstrap side effects at require-time (it recursively requires
// every other importer class and instantiates a singleton) -- appropriate for
// production, but far too heavy for a focused unit test and not something
// this test exercises. A no-op stand-in satisfies `extends` without any of
// that; the real class-lsx-wetu-importer-tours.php is loaded unmodified.
//
// The stand-in uses the real image trait, so the image import and image-usage
// code runs unmodified against the fake tables in tests/support.
require_once __DIR__ . '/support/fake-wordpress.php';
require_once __DIR__ . '/support/baselines.php';
require_once dirname( __DIR__ ) . '/includes/helpers.php';
require_once dirname( __DIR__ ) . '/classes/class-wetu-placeholder-titles.php';
require_once dirname( __DIR__ ) . '/classes/trait-lsx-wetu-importer-images.php';

if ( ! class_exists( 'LSX_WETU_Importer' ) ) {
	class LSX_WETU_Importer {
		use LSX_WETU_Importer_Images;

		/** @var array|false */
		public $options = false;

		/** @var array */
		public $found_attachments = array();

		/** @var array */
		public $queued_imports = array();

		/** @var int|false */
		public $featured_image = false;

		/** @var int|false */
		public $banner_image = false;

		/**
		 * Takes a short option-based lock.
		 *
		 * @param string $name    Option name.
		 * @param int    $timeout Seconds after which a lock is treated as abandoned.
		 * @return string|false The lock token when the lock was taken, or false.
		 */
		protected function acquire_import_lock( $name, $timeout = 30 ) {
			$token = time() . '|' . uniqid( 'lsx_wetu_lock_', true );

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

			if ( (string) get_option( $name, '' ) !== $current ) {
				return false;
			}
			update_option( $name, $token, false );
			return (string) get_option( $name, '' ) === $token ? $token : false;
		}

		/**
		 * Releases an option-based lock.
		 *
		 * @param string      $name  Option name.
		 * @param string|false $token Lock token returned by acquire_import_lock().
		 * @return void
		 */
		protected function release_import_lock( $name, $token = false ) {
			if ( false === $token || '' === (string) $token ) {
				return;
			}

			if ( (string) get_option( $name, '' ) === (string) $token ) {
				delete_option( $name );
			}
		}
	}
}

require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-tours.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-accommodation.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-destination.php';
require_once dirname( __DIR__ ) . '/classes/class-wetu-sync-rules.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-settings.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-welcome.php';
