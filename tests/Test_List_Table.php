<?php
/**
 * Records the rows, header and footer of the importers' results lists, and how
 * an imported item leaves the queue.
 *
 * @package LSX_WETU_Importer
 */

class Test_List_Table extends PHPUnit\Framework\TestCase {

	const PIN_IMPORTERS = array( LSX_WETU_Importer_Accommodation::class, LSX_WETU_Importer_Destination::class );

	protected function setUp(): void {
		wetu_test_reset_store();
	}

	public function test_lists_show_the_recorded_rows() {
		$post_id = wetu_test_insert_post( 'post' );
		$actual  = array();
		$row     = array(
			'id'               => 1234,
			'identifier'       => 'ABC-1',
			'reference_number' => 'REF9',
			'name'             => 'WETU name',
			'post_title'       => 'Site title',
			'last_modified'    => '2026-02-03',
		);

		foreach ( array_merge( self::PIN_IMPORTERS, array( LSX_WETU_Importer_Tours::class ) ) as $class_name ) {
			$importer = wetu_test_importer( $class_name );
			foreach ( array( 'imported' => $post_id, 'not imported' => 0 ) as $case => $id ) {
				$html = '<table>' . $importer->format_row( array( 'post_id' => $id ) + $row, 4 ) . '</table>';

				$actual[ $class_name ][ $case ] = wetu_test_list_elements( $html );
			}
			$this->assertNull( $importer->format_row( false ) );
		}

		$tables = array(
			'Tours'  => LSX_WETU_Importer_Tours::class,
			'Shared' => LSX_WETU_Importer_Accommodation::class,
		);
		foreach ( $tables as $name => $class_name ) {
			$importer = wetu_test_importer( $class_name );
			foreach ( array( 'header', 'footer' ) as $part ) {
				$actual[ $name . ', ' . $part ] = wetu_test_list_printed_elements(
					function () use ( $importer, $part ) {
						echo '<table>';
						$importer->{ 'table_' . $part }();
						echo '</table>';
					}
				);
			}
		}

		wetu_test_assert_baseline( 'list-table', $actual );
	}

	public function test_row_attributes_describe_the_imported_post() {
		$post_id = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'Site title' ) );

		foreach ( array_combine( array( 'Accommodation', 'Destination' ), self::PIN_IMPORTERS ) as $type => $class_name ) {
			$this->assertSame(
				array(
					'id'            => 1234,
					'type'          => $type,
					'name'          => 'Site title',
					'last_modified' => gmdate( 'Y-m-d' ),
					'post_id'       => $post_id,
				),
				wetu_test_importer( $class_name )->prepare_row_attributes( 1234, $post_id )
			);
		}
	}

	public function test_an_imported_item_leaves_the_queue() {
		foreach ( self::PIN_IMPORTERS as $class_name ) {
			update_option( 'lsx_wetu_importer_que', array( 5, 6, 7 ) );
			$importer                 = wetu_test_importer( $class_name );
			$importer->queued_imports = array( 5, 6, 7 );

			$importer->remove_from_queue( 99 );
			$this->assertSame( array( 5, 6, 7 ), get_option( 'lsx_wetu_importer_que' ) );

			$importer->remove_from_queue( 6 );
			$this->assertSame( array( 0 => 5, 2 => 7 ), get_option( 'lsx_wetu_importer_que' ) );
			$this->assertSame( array( 0 => 5, 2 => 7 ), $importer->queued_imports );
		}
	}
}
