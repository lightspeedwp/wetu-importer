<?php
/**
 * Searches for and imports WETU pins. Shared by the accommodation and destination importers.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles pins, which is WETU's name for accommodation and destinations.
 *
 * Expects the using class to extend LSX_WETU_Importer, and to provide import_row().
 */
trait LSX_WETU_Importer_Pins {

	/**
	 * Sets the WETU address, and adds the settings an old version of Tour Operator saved.
	 *
	 * @return void
	 */
	protected function set_pin_variables() {
		$this->url    = 'https://wetu.com/API/Pins/' . rawurlencode( $this->api_key );
		$this->url_qs = 'all=include';

		$legacy_options = get_option( '_lsx-to_settings', false );
		if ( false !== $legacy_options && isset( $legacy_options[ $this->plugin_slug ] ) ) {
			$this->options = lsx_wetu_merge_legacy_options( $this->options, $legacy_options[ $this->plugin_slug ] );
		}
	}

	/**
	 * Lists the imported posts with a status.
	 *
	 * @param string $type   Post type.
	 * @param string $status Post status, or "import" for drafts in the queue.
	 * @return string[] The HTML of each row.
	 */
	protected function list_imported_pins( $type, $status ) {
		$rows     = array();
		$position = 0;
		$imported = $this->find_current_accommodation( $type );
		_prime_post_caches( array_map( 'intval', array_values( $imported ) ), false, true );

		foreach ( $imported as $wetu_id => $post_id ) {
			$row               = $this->prepare_row_attributes( $wetu_id, $post_id );
			$row['post_title'] = $row['name'];

			$listed = get_post_status( $post_id ) === $status;
			if ( 'import' === $status ) {
				// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict -- The queue holds numbers, and the database gives text.
				$listed = 'draft' === get_post_status( $post_id ) && is_array( $this->queued_imports ) && in_array( $post_id, $this->queued_imports );
			}
			if ( $listed ) {
				$rows[ sanitize_title( $row['name'] ) . '-' . $wetu_id ] = $this->format_row( $row, $position );
			}
			++$position;
		}

		return $rows;
	}

	/**
	 * Searches WETU.
	 *
	 * @param string   $type      Post type.
	 * @param string   $url       The WETU search address, with the keywords.
	 * @param callable $is_listed Whether to list a pin. It is given the pin's data.
	 * @return string[] The HTML of each row.
	 */
	protected function search_pins( $type, $url, callable $is_listed ) {
		$rows = array();
		$pins = empty( $this->api_key ) ? false : $this->fetch_from_wetu( $url );
		if ( empty( $pins ) || ! is_array( $pins ) ) {
			return $rows;
		}

		$imported = $this->find_current_accommodation( $type );
		foreach ( $pins as $position => $pin ) {
			if ( ! is_array( $pin ) || ! $is_listed( $pin ) ) {
				continue;
			}

			$post_id           = $imported[ $pin['id'] ?? '' ] ?? false;
			$pin['post_id']    = false === $post_id ? 0 : $post_id;
			$pin['post_title'] = false === $post_id ? $pin['name'] : get_the_title( $post_id );

			$rows[ sanitize_title( $pin['name'] ) . '-' . $pin['id'] ] = $this->format_row( $pin, $position );
		}

		return $rows;
	}

	/**
	 * Handles an import request.
	 *
	 * @param string $type  Post type.
	 * @param string $error What to tell the user when WETU doesn't send the item.
	 * @return void
	 */
	protected function import_requested_pin( $type, $error ) {
		$request = $this->read_import_request( $type );
		if ( false !== $request ) {
			\lsx\wetu_importer\classes\WPML_Compat::run_in_language( $request['post_id'], fn() => $this->fetch_and_import_pin( $request, $error ) );
		}
	}

	/**
	 * Fetches and imports the pin of an import request.
	 *
	 * @param array  $request The request, as read_import_request() gives it.
	 * @param string $error   What to tell the user when WETU doesn't send the item.
	 * @return void
	 */
	private function fetch_and_import_pin( array $request, $error ) {
		$url  = apply_filters( 'lsx_wetu_language', $this->url . '/Get?' . $this->url_qs . '&ids=' . rawurlencode( $request['wetu_id'] ) );
		$data = empty( $this->api_key ) ? false : $this->fetch_from_wetu( $url );
		if ( empty( $data ) || ! is_array( $data ) ) {
			$this->format_error( $error );
			return;
		}

		$post_id = $this->import_row( $data, $request['wetu_id'], $request['post_id'], $request['team_members'], $request['content'], $request['safari_brands'] );
		$this->format_completed_row( $post_id );
		$this->remove_from_queue( $post_id );
	}

	/**
	 * Creates or updates the post of a pin, with its title, slug, status and WETU dates.
	 *
	 * @param array      $post         The post type, and any other fields to save.
	 * @param array      $data         The WETU data.
	 * @param string     $wetu_id      The WETU ID.
	 * @param int|string $id           The post to update, or "0" or false for a new one.
	 * @param bool       $update_title Whether to replace the title of an existing post.
	 * @return int The post ID.
	 */
	protected function save_pin_post( array $post, $data, $wetu_id, $id, $update_title ) {
		$is_new = false === $id || '0' === $id;
		$name   = isset( $data[0]['name'] ) ? $data[0]['name'] : null;

		if ( isset( $name ) && ( $is_new || $update_title ) ) {
			$post['post_title'] = $name;
			$post['post_name']  = wp_unique_post_slug( sanitize_title( $name ), $id, 'draft', $post['post_type'], 0 );
		}

		$modified = strtotime( $data[0]['last_modified'] );

		if ( $is_new ) {
			$post['post_status'] = 'publish';
			$id                  = wp_insert_post( $post );

			// Save the WETU ID and the Last date it was modified.
			if ( false !== $id ) {
				add_post_meta( $id, 'lsx_wetu_id', $wetu_id );
				add_post_meta( $id, 'lsx_wetu_modified_date', $modified );
				\lsx\wetu_importer\classes\WPML_Compat::register_post( $id, $wetu_id, true );
			}
			return $id;
		}

		$post['ID']          = $id;
		$post['post_status'] = $this->get_import_post_status( $id );
		$id                  = wp_update_post( $post );
		update_post_meta( $id, 'lsx_wetu_modified_date', $modified, get_post_meta( $id, 'lsx_wetu_modified_date', true ) );
		\lsx\wetu_importer\classes\WPML_Compat::register_post( $id, $wetu_id, false );

		return $id;
	}
}
