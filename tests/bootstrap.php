<?php
/**
 * Minimal, hermetic bootstrap for unit-testing the WETU importer image logic
 * without a full WordPress installation.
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
require_once dirname( __DIR__ ) . '/classes/trait-lsx-wetu-importer-images.php';

if ( ! class_exists( 'LSX_WETU_Importer' ) ) {
	class LSX_WETU_Importer {
		use LSX_WETU_Importer_Images;

		/** @var array|false */
		public $options = false;

		/** @var array */
		public $found_attachments = array();

		/** @var int|false */
		public $featured_image = false;

		/** @var int|false */
		public $banner_image = false;

		/** @var array */
		public $gallery_meta = array();

		/** @var int|false */
		public $image_limit = false;
	}
}

require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-accommodation.php';
