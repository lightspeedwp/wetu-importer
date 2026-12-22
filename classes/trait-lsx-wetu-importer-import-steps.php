<?php
/**
 * Runs the steps of an import, shared by the importers.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-2.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs the import steps for the ticked content options.
 */
trait LSX_WETU_Importer_Import_Steps {

	/**
	 * Runs the step of each ticked content option, in the order of the list.
	 *
	 * @param array|false $importable The ticked content options. False and an empty list run nothing.
	 * @param callable[]  $steps      What to run for each content option, by option name.
	 * @return void
	 */
	protected function run_import_steps( $importable, array $steps ) {
		if ( ! is_array( $importable ) ) {
			return;
		}

		foreach ( $steps as $option => $step ) {
			// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict -- Compared as the other content options are.
			if ( in_array( $option, $importable ) ) {
				$step();
			}
		}
	}
}
