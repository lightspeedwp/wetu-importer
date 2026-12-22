<?php
/**
 * Records the text, links and counts on the importer's welcome screen.
 *
 * @package LSX_WETU_Importer
 */

class Test_Welcome_Screen extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		wetu_test_reset_store();
	}

	public function test_screen_shows_the_recorded_blocks() {
		// A different number of posts for each count, so a mixed-up count is noticed.
		$number     = 0;
		$identifiers = array();
		foreach ( array( 'tour', 'accommodation', 'destination' ) as $post_type ) {
			foreach ( array( 'publish', 'pending', 'draft' ) as $status ) {
				$number++;
				for ( $i = 0; $i < $number; $i++ ) {
					$id = wp_insert_post( array( 'post_type' => $post_type, 'post_status' => $status ) );
					if ( 'tour' === $post_type ) {
						add_post_meta( $id, 'lsx_wetu_id', 'tour-' . $id );
						$identifiers[] = array( 'identifier' => 'tour-' . $id );
					}
				}
			}
		}
		update_option( '_transient_lsx_ti_tours', $identifiers );
		update_option( 'lsx_wetu_importer_que', array( 'accommodation' => range( 1, 10 ), 'destination' => range( 1, 11 ) ) );

		wetu_test_assert_baseline( 'welcome-screen', wetu_test_list_printed_elements( array( new LSX_WETU_Importer_Welcome(), 'display_page' ) ) );
	}
}
