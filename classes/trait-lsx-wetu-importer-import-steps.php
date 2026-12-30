<?php
/**
 * Runs the steps of an import, shared by the importers.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs the import steps for the ticked content options, and removes imported items from the queue.
 *
 * Expects the using class to provide $queued_imports, and the LSX_WETU_Importer_Locks trait.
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
		$lock     = $this->acquire_import_lock( 'lsx_wetu_import_queue_lock' );
		$attempts = 0;
		while ( false === $lock && $attempts < 2 ) {
			usleep( 200000 );
			$lock = $this->acquire_import_lock( 'lsx_wetu_import_queue_lock' );
			$attempts++;
		}
		if ( false === $lock ) {
			error_log( '[lsx-wetu-importer] Queue removal skipped because the queue lock is busy.' );
			return;
		}

		try {
			$queued_imports = get_option( 'lsx_wetu_importer_que', array() );
			if ( is_array( $queued_imports ) && ! empty( $queued_imports ) ) {
				$key = array_search( $id, $queued_imports );
				if ( false !== $key ) {
					unset( $queued_imports[ $key ] );
					update_option( 'lsx_wetu_importer_que', $queued_imports, false );
					$this->queued_imports = $queued_imports;
				}
			}
		} finally {
			$this->release_import_lock( 'lsx_wetu_import_queue_lock', $lock );
		}
	}
}
