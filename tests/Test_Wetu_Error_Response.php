<?php
/**
 * Tests that WETU error/invalid responses never overwrite content.
 *
 * @package LSX_WETU_Importer
 */

if ( ! class_exists( 'LSX_WETU_Importer_Tours' ) ) {
	require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-tours.php';
}
if ( ! class_exists( 'LSX_WETU_Importer_Destination' ) ) {
	require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-destination.php';
}
if ( ! class_exists( 'WETU_Automation' ) ) {
	require_once dirname( __DIR__ ) . '/classes/class-wetu-automation.php';
}

/**
 * Regression tests for WETU error/invalid response handling.
 */
class Test_Wetu_Error_Response extends PHPUnit\Framework\TestCase {

	/**
	 * Reset the fake store before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		wetu_test_reset_store();
		$_REQUEST = array();
		$_POST    = array();
	}

	/**
	 * Creates an accommodation post with existing content.
	 *
	 * @return int
	 */
	private function accommodation_with_content() {
		$id = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status']  = 'publish';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title']   = 'Original Lodge';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_content'] = 'Original content';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_excerpt'] = 'Original excerpt';
		update_post_meta( $id, 'lsx_wetu_id', 'PIN-1' );
		update_post_meta( $id, 'lsx_wetu_modified_date', '1000' );
		return $id;
	}

	/**
	 * Creates a destination post with existing content.
	 *
	 * @return int
	 */
	private function destination_with_content() {
		$id = wetu_test_insert_post( 'destination' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status']  = 'publish';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title']   = 'Original Destination';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_content'] = 'Original content';
		update_post_meta( $id, 'lsx_wetu_id', 'PIN-2' );
		update_post_meta( $id, 'lsx_wetu_modified_date', '1000' );
		return $id;
	}

	/**
	 * Creates a tour post with existing content.
	 *
	 * @return int
	 */
	private function tour_with_content() {
		$id = wetu_test_insert_post( 'tour' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status']  = 'publish';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title']   = 'Original Tour';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_content'] = 'Original content';
		update_post_meta( $id, 'lsx_wetu_id', 'TOUR-1' );
		update_post_meta( $id, 'lsx_wetu_modified_date', '1000' );
		return $id;
	}

	/**
	 * Returns a representative WETU error payload.
	 *
	 * @return array
	 */
	private function error_payload() {
		return array( 'error' => 'A valid apikey parameter must be supplied with each request.' );
	}

	/**
	 * test accommodation import row rejects error payload.
	 *
	 * @return void
	 */
	public function test_accommodation_import_row_rejects_error_payload() {
		$id       = $this->accommodation_with_content();
		$importer = new LSX_WETU_Importer_Accommodation();
		$result   = $importer->import_row( $this->error_payload(), 'PIN-1', $id, false, array( 'description', 'excerpt' ) );

		$this->assertFalse( $result, 'Error payload must be rejected.' );
		$this->assertSame( 'Original content', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_content'] );
		$this->assertSame( 'Original excerpt', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_excerpt'] );
		$this->assertSame( 'Original Lodge', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_title'] );
		$this->assertSame( '1000', (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) );
		$this->assertSame( 'publish', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] );
	}

	/**
	 * test destination import row rejects error payload.
	 *
	 * @return void
	 */
	public function test_destination_import_row_rejects_error_payload() {
		$id       = $this->destination_with_content();
		$importer = new LSX_WETU_Importer_Destination();
		$result   = $importer->import_row( $this->error_payload(), 'PIN-2', $id, false, array( 'description' ) );

		$this->assertFalse( $result, 'Error payload must be rejected.' );
		$this->assertSame( 'Original content', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_content'] );
		$this->assertSame( 'Original Destination', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_title'] );
		$this->assertSame( '1000', (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) );
		$this->assertSame( 'publish', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] );
	}

	/**
	 * test tour import row rejects error payload.
	 *
	 * @return void
	 */
	public function test_tour_import_row_rejects_error_payload() {
		$id       = $this->tour_with_content();
		$importer = new LSX_WETU_Importer_Tours();
		$result   = $importer->import_row( $this->error_payload(), 'TOUR-1', $id, false, array( 'description' ) );

		$this->assertFalse( $result, 'Error payload must be rejected.' );
		$this->assertSame( 'Original content', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_content'] );
		$this->assertSame( 'Original Tour', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_title'] );
		$this->assertSame( '1000', (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) );
		$this->assertSame( 'publish', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] );
	}

	/**
	 * test accommodation import row does not blank existing fields.
	 *
	 * @return void
	 */
	public function test_accommodation_import_row_does_not_blank_existing_fields() {
		$id       = $this->accommodation_with_content();
		$importer = new LSX_WETU_Importer_Accommodation();
		// Record exists but content fields are empty/missing.
		$data   = array( array( 'name' => '', 'last_modified' => '', 'content' => array() ) );
		$result = $importer->import_row( $data, 'PIN-1', $id, false, array( 'description', 'excerpt', 'title' ) );

		$this->assertSame( $id, $result );
		$this->assertSame( 'Original content', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_content'] );
		$this->assertSame( 'Original excerpt', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_excerpt'] );
		$this->assertSame( 'Original Lodge', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_title'] );
		$this->assertSame( '1000', (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) );
	}

	/**
	 * test pins sync action rejects error response for accommodation.
	 *
	 * @return void
	 */
	public function test_pins_sync_action_rejects_error_response_for_accommodation() {
		$reflection = new ReflectionClass( 'lsx\\wetu_importer\\classes\\WETU_Automation' );
		$automation = $reflection->newInstanceWithoutConstructor();

		$id = $this->accommodation_with_content();
		$GLOBALS['wetu_test_store']['wetu_options']        = array( 'api_key' => 'test-key' );
		$GLOBALS['wetu_test_store']['has_thumbnail'][ $id ] = true;
		update_post_meta( $id, 'gallery', array( 999 => 'https://example.test/999.jpg' ) );

		$GLOBALS['wetu_test_store']['remote_get_response'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( $this->error_payload() ),
		);

		$result = $automation->pins_sync_action( $id );

		$this->assertFalse( $result );
		$this->assertSame( 'Original content', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_content'] );
		$this->assertSame( 'Original excerpt', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_excerpt'] );
		$this->assertSame( 'Original Lodge', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_title'] );
		$this->assertSame( '1000', (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) );
		$this->assertSame( 'publish', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] );
	}

	/**
	 * test pins sync action rejects error response for destination.
	 *
	 * @return void
	 */
	public function test_pins_sync_action_rejects_error_response_for_destination() {
		$reflection = new ReflectionClass( 'lsx\\wetu_importer\\classes\\WETU_Automation' );
		$automation = $reflection->newInstanceWithoutConstructor();

		$id = $this->destination_with_content();
		$GLOBALS['wetu_test_store']['wetu_options']        = array( 'api_key' => 'test-key' );
		$GLOBALS['wetu_test_store']['has_thumbnail'][ $id ] = true;
		update_post_meta( $id, 'gallery', array( 999 => 'https://example.test/999.jpg' ) );

		$GLOBALS['wetu_test_store']['remote_get_response'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( $this->error_payload() ),
		);

		$result = $automation->pins_sync_action( $id );

		$this->assertFalse( $result );
		$this->assertSame( 'Original content', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_content'] );
		$this->assertSame( 'Original Destination', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_title'] );
		$this->assertSame( '1000', (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) );
	}

	/**
	 * test tour sync action rejects error response.
	 *
	 * @return void
	 */
	public function test_tour_sync_action_rejects_error_response() {
		$reflection = new ReflectionClass( 'lsx\\wetu_importer\\classes\\WETU_Automation' );
		$automation = $reflection->newInstanceWithoutConstructor();

		$id = $this->tour_with_content();
		$GLOBALS['wetu_test_store']['wetu_options']        = array( 'api_key' => 'test-key' );
		$GLOBALS['wetu_test_store']['has_thumbnail'][ $id ] = true;

		$GLOBALS['wetu_test_store']['remote_get_response'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( $this->error_payload() ),
		);

		$result = $automation->tour_sync_action( $id );

		$this->assertFalse( $result );
		$this->assertSame( 'Original content', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_content'] );
		$this->assertSame( 'Original Tour', $GLOBALS['wetu_test_store']['posts'][ $id ]['post_title'] );
		$this->assertSame( '1000', (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) );
	}
}
