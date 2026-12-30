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

class Test_Batch4 extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		wetu_test_reset_store();
		$_REQUEST = array();
	}

	/**
	 * Point 1: when a pin sync update fails (wp_update_post returns 0), do not write
	 * lsx_wetu_modified_date.
	 */
	public function test_point1_pin_sync_does_not_write_modified_date_when_update_returns_zero() {
		$reflection = new ReflectionClass( 'lsx\\wetu_importer\\classes\\WETU_Automation' );
		$automation = $reflection->newInstanceWithoutConstructor();

		$id = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = 'publish';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title']  = 'Test Lodge';
		update_post_meta( $id, 'lsx_wetu_id', 'WETU-123' );
		update_post_meta( $id, 'lsx_wetu_modified_date', '1000' );

		$GLOBALS['wetu_test_store']['wetu_options']        = array( 'api_key' => 'test-key' );
		$GLOBALS['wetu_test_store']['has_thumbnail'][ $id ] = true;
		update_post_meta( $id, 'gallery', array( 999 => 'https://example.test/999.jpg' ) );

		$pin = array(
			array(
				'name'          => 'Test Lodge',
				'last_modified' => '2026-06-10 10:00:00',
				'map_object_id' => 1,
				'content'       => array(),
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
	}
}
