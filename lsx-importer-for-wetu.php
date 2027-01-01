<?php
/*
 * Plugin Name:			Wetu Content Importer
 * Plugin URI:			https://touroperator.solutions/plugins/wetu-content-importer/
 * Description:			Integrate with the Wetu Tour Operator system to import destination, accommodation, and tour content into the Tour Operator plugin format.
 * Author:				lightspeedwp
 * Version:				1.5.6
 * Requires at least:	6.7
 * Tested up to:		7.2
 * Requires PHP:		8.3
 * Author URI:			https://lightspeedwp.agency/
 * License:				GPLv3 or later
 * License URI:			https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:			lsx-wetu-importer
 * Domain Path:			/languages/
 * Tags:				lsx, tour operator, wetu, importer
 * Requires Plugins:	tour-operator
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

define( 'LSX_WETU_IMPORTER_PATH', plugin_dir_path( __FILE__ ) );
define( 'LSX_WETU_IMPORTER_CORE', __FILE__ );
define( 'LSX_WETU_IMPORTER_URL', plugin_dir_url( __FILE__ ) );
define( 'LSX_WETU_IMPORTER_VER', '1.5.6' );

register_activation_hook( LSX_WETU_IMPORTER_CORE, array( 'LSX_WETU_Importer', 'register_activation_hook' ) );
register_deactivation_hook( LSX_WETU_IMPORTER_CORE, array( 'LSX_WETU_Importer', 'register_deactivation_hook' ) );
register_deactivation_hook( LSX_WETU_IMPORTER_CORE, 'lsx_wetu_importer_deactivate' );

/**
 * Stop the automatic WETU sync when the plugin is deactivated.
 *
 * @return void
 */
function lsx_wetu_importer_deactivate() {
	delete_option( 'lsx_wetu_sync_schedule' );
	wp_clear_scheduled_hook( 'lsx_wetu_master_sync' );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		// Cancel tour syncs and title work, which are re-queued by the next
		// master sync, but keep pending pin syncs so queued accommodation/
		// destination imports are not lost on deactivation.
		as_unschedule_all_actions( 'lsx_wetu_sync_tour', array(), 'lsx_wetu_sync' );
		as_unschedule_all_actions( null, null, 'lsx_wetu_titles' );
	}
}

/* ======================= Below is the Plugin Class init ========================= */

require_once LSX_WETU_IMPORTER_PATH . 'classes/class-lsx-wetu-importer.php';
