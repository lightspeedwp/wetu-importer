<?php
/**
 * Minimal, hermetic bootstrap for unit-testing the WETU importer logic
 * without a full WordPress installation.
 *
 * This is intentionally NOT a WordPress test suite (no wp-phpunit, no DB). It
 * stubs only the handful of WordPress functions the importer classes call,
 * backed by an in-memory fake store the tests populate directly.
 *
 * @package LSX_WETU_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

$GLOBALS['test_fake_attachments'] = array();

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Test stub.
	}
}

if ( ! function_exists( 'wp_get_attachment_url' ) ) {
	function wp_get_attachment_url( $attachment_id ) {
		if ( isset( $GLOBALS['test_fake_attachments'][ $attachment_id ] ) ) {
			return $GLOBALS['test_fake_attachments'][ $attachment_id ];
		}
		if ( function_exists( 'get_post_type' ) && 'attachment' === get_post_type( $attachment_id ) ) {
			return 'https://example.test/uploads/' . (int) $attachment_id . '.jpg';
		}
		return false;
	}
}

if ( ! function_exists( 'attachment_url_to_postid' ) ) {
	function attachment_url_to_postid( $url ) {
		$id = array_search( $url, $GLOBALS['test_fake_attachments'], true );
		return false === $id ? 0 : $id;
	}
}

require_once __DIR__ . '/support/fake-wordpress.php';
require_once __DIR__ . '/support/baselines.php';
require_once dirname( __DIR__ ) . '/includes/helpers.php';
require_once dirname( __DIR__ ) . '/classes/class-wetu-placeholder-titles.php';
require_once dirname( __DIR__ ) . '/classes/trait-lsx-wetu-importer-images.php';
require_once dirname( __DIR__ ) . '/classes/trait-lsx-wetu-importer-team.php';
require_once dirname( __DIR__ ) . '/classes/trait-lsx-wetu-importer-utilities.php';
require_once dirname( __DIR__ ) . '/classes/trait-lsx-wetu-importer-locks.php';

if ( ! class_exists( 'LSX_WETU_Importer' ) ) {
	#[\AllowDynamicProperties]
	class LSX_WETU_Importer {
		use LSX_WETU_Importer_Images;
		use LSX_WETU_Importer_Team;
		use LSX_WETU_Importer_Utilities;
		use LSX_WETU_Importer_Locks;

		/** @var string|false */
		public $api_key = false;

		/** @var array|false */
		public $options = false;

		/** @var array */
		public $found_attachments = array();

		/** @var array */
		public $queued_imports = array();

		/** @var array */
		public $import_queue = array();

		/** @var int|false */
		public $featured_image = false;

		/** @var int|false */
		public $banner_image = false;

		/** @var array */
		public $gallery_meta = array();

		/** @var int|false */
		public $image_limit = false;

		/**
		 * Returns a WETU error message from a decoded response.
		 *
		 * @param mixed $data Decoded response.
		 * @return string
		 */
		public function get_wetu_error_message( $data ) {
			if ( is_array( $data ) ) {
				if ( isset( $data['error'] ) && '' !== trim( (string) $data['error'] ) ) {
					return (string) $data['error'];
				}
				if ( isset( $data[0] ) && is_array( $data[0] ) && isset( $data[0]['error'] ) && '' !== trim( (string) $data[0]['error'] ) ) {
					return (string) $data[0]['error'];
				}
			}
			return '';
		}

		/**
		 * Builds a user-facing WETU error message.
		 *
		 * @param string $reason Error reason.
		 * @return string
		 */
		public function get_wetu_error_user_message( $reason = '' ) {
			$reason = trim( (string) $reason );
			if ( '' === $reason ) {
				$reason = 'The WETU API returned an invalid response.';
			}
			return 'WETU API error: ' . $reason . '. The API key may not have access to this content.';
		}

		/**
		 * Records a WETU error in the fake store.
		 *
		 * @param string $reason Error reason.
		 * @return string
		 */
		public function report_wetu_error( $reason = '' ) {
			$message = $this->get_wetu_error_user_message( $reason );
			$GLOBALS['wetu_test_store']['last_wetu_error'] = $message;
			return $message;
		}

		/**
		 * Normalises a WETU pin response to a single record.
		 *
		 * @param mixed $data Decoded response.
		 * @return array|false
		 */
		public function normalize_wetu_pin_record( $data ) {
			if ( ! is_array( $data ) || empty( $data ) ) {
				return false;
			}
			if ( '' !== $this->get_wetu_error_message( $data ) ) {
				return false;
			}
			$record = $data;
			if ( isset( $data[0] ) && is_array( $data[0] ) ) {
				$record = $data[0];
			}
			if ( ! is_array( $record ) || empty( $record ) ) {
				return false;
			}
			if ( ! isset( $record['name'] ) && ! isset( $record['id'] ) && ! isset( $record['content'] ) && ! isset( $record['type'] ) ) {
				return false;
			}
			return $record;
		}

		/**
		 * Normalises a WETU tour response to a single record.
		 *
		 * @param mixed $data Decoded response.
		 * @return array|false
		 */
		public function normalize_wetu_tour_record( $data ) {
			if ( ! is_array( $data ) || empty( $data ) ) {
				return false;
			}
			if ( '' !== $this->get_wetu_error_message( $data ) ) {
				return false;
			}
			$record = $data;
			if ( isset( $data[0] ) && is_array( $data[0] ) && ( isset( $data[0]['name'] ) || isset( $data[0]['identifier'] ) ) ) {
				$record = $data[0];
			}
			if ( ! is_array( $record ) || empty( $record ) ) {
				return false;
			}
			if ( ! isset( $record['name'] ) && ! isset( $record['identifier'] ) && ! isset( $record['legs'] ) ) {
				return false;
			}
			return $record;
		}

		/**
		 * The importers call this when constructed; nothing to set up here.
		 */
		public function set_variables() {}

		/**
		 * Stub for map data import in tests.
		 *
		 * @param mixed  $data Map data.
		 * @param int    $id   Post ID.
		 * @param string $zoom Zoom level.
		 * @return void
		 */
		public function set_map_data( $data, $id, $zoom = '10' ) {}

	}
}

require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-tours.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-accommodation.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-destination.php';
require_once dirname( __DIR__ ) . '/classes/class-wetu-sync-rules.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-settings.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-welcome.php';
