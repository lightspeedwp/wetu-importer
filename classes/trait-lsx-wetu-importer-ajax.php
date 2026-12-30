<?php
/**
 * Reads the importer screens' AJAX requests, and fetches data from WETU. Shared by the importers.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks and reads search and import requests, and fetches data from WETU.
 *
 * Expects the using class to provide $api_key.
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

	/**
	 * Checks and reads a search request.
	 *
	 * @param string $type The post type this importer searches for.
	 * @return array|false {
	 *     The request, or false when it is for something else.
	 *
	 *     @type string[]     $keywords What to search for.
	 *     @type string|false $status   The status to list, when one of the keywords is a status. "import" lists what is still to be imported.
	 *     @type string       $logic    "and" or "or", or an empty string when it was not sent.
	 * }
	 */
	protected function read_search_request( $type ) {
		check_ajax_referer( 'lsx_wetu_ajax_action', 'security' );
		$this->require_import_permission();

		if ( ! isset( $_POST['action'], $_POST['type'] ) || 'lsx_tour_importer' !== $_POST['action'] || $type !== $_POST['type'] ) {
			return false;
		}

		$keywords = array( '0' );
		if ( isset( $_POST['keyword'] ) ) {
			$keywords = array_map( 'trim', array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['keyword'] ) ) );
		}

		// With several statuses, the last one in this list is used.
		$statuses = array_intersect( array( 'publish', 'pending', 'draft', 'import' ), $keywords );

		return array(
			'keywords' => $keywords,
			'status'   => end( $statuses ),
			'logic'    => isset( $_POST['logic'] ) ? sanitize_text_field( wp_unslash( $_POST['logic'] ) ) : '',
		);
	}

	/**
	 * Checks and reads an import request, and remembers the ticked content options.
	 *
	 * @param string $type The post type this importer imports.
	 * @return array|false {
	 *     The request, or false when it is for something else.
	 *
	 *     @type string         $wetu_id       The WETU ID.
	 *     @type string|int     $post_id       The post to update, or 0 for a new one.
	 *     @type string[]|false $team_members  The ticked team members, or false when none were sent.
	 *     @type string[]|false $safari_brands The ticked safari brands, or false when none were sent.
	 *     @type string[]|false $content       The ticked content options, or false without any.
	 * }
	 */
	protected function read_import_request( $type ) {
		check_ajax_referer( 'lsx_wetu_ajax_action', 'security' );
		$this->require_import_permission();

		if ( ! isset( $_POST['action'], $_POST['type'], $_POST['wetu_id'] ) || 'lsx_import_items' !== $_POST['action'] || $type !== $_POST['type'] ) {
			return false;
		}

		$request = array(
			'wetu_id' => sanitize_text_field( wp_unslash( $_POST['wetu_id'] ) ),
			'post_id' => isset( $_POST['post_id'] ) ? sanitize_text_field( wp_unslash( $_POST['post_id'] ) ) : 0,
		);
		foreach ( array( 'team_members', 'safari_brands', 'content' ) as $list ) {
			$request[ $list ] = isset( $_POST[ $list ] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST[ $list ] ) ) : false;
		}

		delete_option( 'lsx_wetu_importer_' . $type . '_settings' );
		if ( empty( $request['content'] ) ) {
			$request['content'] = false;
		} else {
			add_option( 'lsx_wetu_importer_' . $type . '_settings', $request['content'] );
		}

		return $request;
	}

	/**
	 * Fetches data from WETU.
	 *
	 * @param string $url The WETU API address.
	 * @return mixed The decoded data, or false when WETU can't be reached or answers with an error.
	 */
	protected function fetch_from_wetu( $url ) {
		$response = wp_remote_get( $url, array( 'timeout' => 20 ) );

		if ( is_wp_error( $response ) || ! isset( $response['response']['code'] ) || 200 !== $response['response']['code'] ) {
			return false;
		}
		return json_decode( $response['body'], true );
	}

	/**
	 * Fetches a pin, which is WETU's name for an accommodation, destination or country.
	 *
	 * @param string|int $wetu_id The pin's WETU ID.
	 * @return mixed The decoded data, or false without an API key, or when WETU can't be reached or answers with an error.
	 */
	protected function fetch_pin( $wetu_id ) {
		if ( empty( $this->api_key ) ) {
			return false;
		}
		return $this->fetch_from_wetu( 'https://wetu.com/API/Pins/' . rawurlencode( $this->api_key ) . '/Get?ids=' . rawurlencode( $wetu_id ) );
	}

	/**
	 * Prints the rows a search found.
	 *
	 * @param string[] $rows The HTML of each row.
	 * @return void
	 */
	protected function print_rows( array $rows ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rows are escaped in format_row(); wp_kses_post() would strip the checkbox inputs.
		echo implode( $rows );
	}
}
