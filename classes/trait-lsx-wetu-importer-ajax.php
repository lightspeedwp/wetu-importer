<?php
/**
 * Handles the importer screens' AJAX requests, shared by the importers.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks who may search WETU and import from it.
 */
trait LSX_WETU_Importer_Ajax {

	/**
	 * Stops the request unless the user may import.
	 *
	 * WordPress asks for the same "import" capability to open the importer screen.
	 *
	 * @return void
	 */
	protected function require_import_permission() {
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to import content.', 'lsx-wetu-importer' ), '', array( 'response' => 403 ) );
		}
	}
}
