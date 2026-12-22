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
 * Runs the import steps for the ticked content options, and removes imported items from the queue.
 *
 * Expects the using class to provide $queued_imports.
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

	/**
	 * Removes an imported item from the queue, and saves the queue.
	 *
	 * @param int $id The imported item's post ID.
	 * @return void
	 */
	public function remove_from_queue( $id ) {
		if ( ! empty( $this->queued_imports ) ) {
			$key = array_search( $id, $this->queued_imports );
			if ( false !== $key ) {
				unset( $this->queued_imports[ $key ] );

				delete_option( 'lsx_wetu_importer_que' );
				update_option( 'lsx_wetu_importer_que', $this->queued_imports );
			}
		}
	}
}
