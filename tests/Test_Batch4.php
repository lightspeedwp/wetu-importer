<?php
/**
 * Tests for batch 4 fixes.
 *
 * @package LSX_WETU_Importer
 */

if ( ! class_exists( 'LSX_WETU_Importer_Tours' ) ) {
	require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-tours.php';
}
if ( ! class_exists( 'WETU_Automation' ) ) {
	require_once dirname( __DIR__ ) . '/classes/class-wetu-automation.php';
}

/**
 * Batch 4 regression tests.
 */
class Test_Batch4 extends PHPUnit\Framework\TestCase {

	/**
	 * Resets the fake store before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		wetu_test_reset_store();
		$_REQUEST = array();
	}

	/**
	 * When a pin sync update fails (wp_update_post returns 0), do not write
	 * lsx_wetu_modified_date and record a failed status.
	 *
	 * @return void
	 */
	public function test_point1_pin_sync_does_not_write_modified_date_when_update_returns_zero() {
		$reflection = new ReflectionClass( 'lsx\\wetu_importer\\classes\\WETU_Automation' );
		$automation = $reflection->newInstanceWithoutConstructor();

		$id = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = 'publish';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title']  = 'Test Lodge';
		update_post_meta( $id, 'lsx_wetu_id', 'WETU-123' );
		update_post_meta( $id, 'lsx_wetu_modified_date', '1000' );

		update_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'test-key' ) );
		$GLOBALS['wetu_test_store']['has_thumbnail'][ $id ] = true;
		update_post_meta( $id, 'gallery', array( 999 => 'https://example.test/999.jpg' ) );

		$pin = array(
			array(
				'name'          => 'Test Lodge',
				'last_modified' => '2026-06-10 10:00:00',
				'map_object_id' => 1,
				'content'       => array( 'description' => 'Lodge' ),
				'position'      => array(),
				'features'      => array(),
			),
		);
		$GLOBALS['wetu_test_store']['remote_get_response'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( $pin ),
		);

		$GLOBALS['wetu_test_store']['wp_update_post_return_zero'] = true;
		$automation->pins_sync_action( $id );

		$this->assertSame( '1000', (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ), 'Modified date must not be written when the import update fails.' );
		$this->assertSame( \lsx\wetu_importer\classes\WETU_Sync_Rules::STATUS_FAILED, get_post_meta( $id, \lsx\wetu_importer\classes\WETU_Automation::META_STATUS, true ) );
		$this->assertSame( 'WordPress could not save the post.', get_post_meta( $id, \lsx\wetu_importer\classes\WETU_Automation::META_ERROR, true ) );
	}

	/**
	 * When a pin sync completes, it writes the modified date and marks status OK.
	 *
	 * @return void
	 */
	public function test_point1_pin_sync_writes_modified_date_on_success() {
		$reflection = new ReflectionClass( 'lsx\\wetu_importer\\classes\\WETU_Automation' );
		$automation = $reflection->newInstanceWithoutConstructor();

		$id = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = 'publish';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title']  = 'Test Lodge';
		update_post_meta( $id, 'lsx_wetu_id', 'WETU-123' );
		update_post_meta( $id, 'lsx_wetu_modified_date', '1000' );

		update_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'test-key' ) );
		$GLOBALS['wetu_test_store']['has_thumbnail'][ $id ] = true;
		update_post_meta( $id, 'gallery', array( 999 => 'https://example.test/999.jpg' ) );

		$pin = array(
			array(
				'name'          => 'Test Lodge',
				'last_modified' => '2026-06-10 10:00:00',
				'map_object_id' => 1,
				'content'       => array( 'description' => 'Lodge' ),
				'position'      => array(),
				'features'      => array(),
			),
		);
		$GLOBALS['wetu_test_store']['remote_get_response'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( $pin ),
		);

		$automation->pins_sync_action( $id );

		$this->assertNotSame( '1000', (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) );
		$this->assertSame( \lsx\wetu_importer\classes\WETU_Sync_Rules::STATUS_OK, get_post_meta( $id, \lsx\wetu_importer\classes\WETU_Automation::META_STATUS, true ) );
	}
}
