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

// WordPress runs in UTC.
date_default_timezone_set( 'UTC' ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set -- As WordPress does.

define( 'LSX_WETU_IMPORTER_PATH', dirname( __DIR__ ) . '/' );
define( 'LSX_WETU_IMPORTER_URL', 'https://example.test/wp-content/plugins/wetu-importer/' );

// The importer classes are the real ones, run against the fake tables in
// tests/support. Only the main plugin file starts the plugin, so it isn't loaded.
require_once __DIR__ . '/support/fake-wordpress.php';
require_once __DIR__ . '/support/fake-tour-operator.php';
require_once __DIR__ . '/support/fake-wpml.php';
require_once __DIR__ . '/support/baselines.php';
require_once dirname( __DIR__ ) . '/includes/helpers.php';
require_once dirname( __DIR__ ) . '/classes/class-wetu-placeholder-titles.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-tours.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-accommodation.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-destination.php';
require_once dirname( __DIR__ ) . '/classes/class-wetu-sync-rules.php';
require_once dirname( __DIR__ ) . '/classes/class-wetu-automation.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-settings.php';
require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-welcome.php';
require_once __DIR__ . '/support/ajax.php';
require_once __DIR__ . '/support/wetu-data.php';
