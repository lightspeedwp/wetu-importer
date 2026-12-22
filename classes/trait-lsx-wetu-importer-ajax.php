<?php
/**
 * Handles the importer screens' AJAX requests, shared by the importers.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks who may search WETU and import from it.
 */
trait LSX_WETU_Importer_Ajax {

	/**
	 * Stops the request unless it came from the importer screen, and from a user who may import.
	 *
	 * WordPress asks for the same "import" capability to open the importer screen.
	 *
	 * @return void
	 */
	protected function check_ajax_access() {
		check_ajax_referer( 'lsx_wetu_ajax_action', 'security' );

		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import content.', 'lsx-wetu-importer' ), '', array( 'response' => 403 ) );
		}
	}
}
