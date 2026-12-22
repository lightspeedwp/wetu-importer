<?php
/**
 * Regression tests for TO-210: the tour importer now finds private accommodation
 * and destinations, so syncing one must not make it public.
 *
 * @package LSX_WETU_Importer
 */

class Test_Synced_Post_Status extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		wetu_test_reset_store();
	}

	/**
	 * Runs the real import_row() on an existing post and returns its status afterwards.
	 */
	private function sync( $post_type, $status ) {
		if ( 'accommodation' === $post_type ) {
			$importer = new class() extends LSX_WETU_Importer_Accommodation {
				public function __construct() {}
				public function set_map_data( $data, $id, $zoom = 9 ) {}
			};
		} else {
			$importer = new class() extends LSX_WETU_Importer_Destination {
				public function __construct() {}
				public function set_map_data( $data, $id, $zoom = 9 ) {}
				public function find_attachments( $id = false ) {}
			};
		}
		// Custom titles on, so the import leaves the title alone.
		$importer->options = array( "disable_{$post_type}_title" => 'on' );

		$id = wetu_test_insert_post( $post_type );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title']  = 'Our Place';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = $status;

		$data = array(
			array(
				'type'          => 'Destination',
				'name'          => 'WETU Name',
				'last_modified' => '2026-01-01',
			),
		);
		$this->assertSame( $id, $importer->import_row( $data, '150569', $id, false, array( 'none' ) ) );

		return get_post_status( $id );
	}

	public static function post_types() {
		return array(
			'accommodation' => array( 'accommodation' ),
			'destination'   => array( 'destination' ),
		);
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'post_types' )]
	public function test_a_private_post_stays_private( $post_type ) {
		$this->assertSame( 'private', $this->sync( $post_type, 'private' ) );
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'post_types' )]
	public function test_a_draft_is_still_published( $post_type ) {
		$this->assertSame( 'publish', $this->sync( $post_type, 'draft' ) );
	}
}
