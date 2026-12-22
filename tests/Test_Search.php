<?php
/**
 * Records what a search lists on each import screen, and the import screens themselves.
 *
 * @package LSX_WETU_Importer
 */

class Test_Search extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		wetu_test_reset_store();
		update_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'KEY' ) );
	}

	/**
	 * Imported posts with each status. The draft and pending ones are in the queue.
	 *
	 * @param string $type Post type.
	 */
	private function add_posts( $type ) {
		$queue = array();
		foreach ( array( 'publish', 'draft', 'pending', 'private' ) as $i => $status ) {
			$id = wp_insert_post( array( 'post_type' => $type, 'post_title' => "Site $status", 'post_status' => $status ) );
			add_post_meta( $id, 'lsx_wetu_id', 'tour' === $type ? "ABC-$i" : 100 + $i );
			if ( 1 === $i || 2 === $i ) {
				$queue[] = $id;
			}
		}
		update_option( 'lsx_wetu_importer_que', $queue );
	}

	/**
	 * Searches, and lists what was printed.
	 *
	 * @param string $type    Post type.
	 * @param array  $request Keywords and logic.
	 * @return string[]
	 */
	private function search( $type, array $request ) {
		$GLOBALS['wetu_test_http_urls'] = array();
		$printed                        = wetu_test_send( $type, 'process_ajax_search', $request );
		return array_merge( $printed, $GLOBALS['wetu_test_http_urls'] );
	}

	public function test_accommodation_and_destination_searches_list_the_recorded_rows() {
		$results = array();
		foreach ( array( 'Accommodation', 'Destination', 'Area', 'Activity', 'Restaurant', 'None', 'Site / Attraction', '', 'Lodge ' ) as $i => $pin_type ) {
			$results[] = array( 'id' => 100 + $i, 'name' => "Pin $i $pin_type", 'type' => $pin_type, 'last_modified' => '2026-02-03' );
		}

		$actual = array();
		foreach ( array( 'accommodation', 'destination' ) as $type ) {
			$this->setUp();
			$actual[ $type ]['draft, nothing imported'] = $this->search( $type, array( 'keyword' => array( 'draft' ) ) );

			$this->add_posts( $type );
			foreach ( array( 'publish', 'pending', 'draft', 'import' ) as $status ) {
				$actual[ $type ][ $status ] = $this->search( $type, array( 'keyword' => array( $status ) ) );
			}

			$GLOBALS['wetu_test_http']                = array( 'response' => array( 'code' => 200 ), 'body' => json_encode( $results ) );
			$actual[ $type ]['keywords']              = $this->search( $type, array( 'keyword' => array( ' blue ', 'sky' ) ) );
			$actual[ $type ]['no keyword']            = $this->search( $type, array() );
			$GLOBALS['wetu_test_http']                = array( 'response' => array( 'code' => 200 ), 'body' => '[]' );
			$actual[ $type ]['no results']            = $this->search( $type, array( 'keyword' => array( 'blue' ) ) );
			$GLOBALS['wetu_test_http']                = new WP_Error( 'http', 'Timed out' );
			try {
				$actual[ $type ]['no connection'] = $this->search( $type, array( 'keyword' => array( 'blue' ) ) );
			} catch ( Error $error ) {
				$actual[ $type ]['no connection'] = array( 'Stopped by: ' . $error->getMessage() );
			}
			$actual[ $type ]['a request for another'] = $this->search( $type, array( 'type' => 'other' ) );
		}
		wetu_test_assert_baseline( 'search-pins', $actual );
	}

	public function test_tour_searches_list_the_recorded_rows() {
		$actual = array( 'no list of tours' => $this->search( 'tour', array( 'keyword' => array( 'blue' ) ) ) );

		$tours = array();
		foreach ( array( 'Blue Train', 'Train to the blue sea', 'Desert', 'Private Blue Lagoon', 'Coast' ) as $i => $name ) {
			$tours[] = array( 'identifier' => "abc-$i", 'identifier_key' => "key$i", 'reference_number' => "REF 0$i", 'name' => $name, 'last_modified' => '2026-02-03' );
		}
		set_transient( 'lsx_ti_tours', $tours );
		$this->add_posts( 'tour' );

		foreach ( array( 'publish', 'pending', 'draft', 'import' ) as $status ) {
			$actual[ $status ] = $this->search( 'tour', array( 'keyword' => array( $status ), 'logic' => 'or' ) );
		}
		foreach ( array( 'or', 'and' ) as $logic ) {
			foreach ( array( 'Blue', 'blue train', 'train blue', 'ref 02', 'REF 02', 'KEY3', 'ABC-4', 'nothing', '' ) as $keyword ) {
				$actual[ "$logic: $keyword" ] = $this->search( 'tour', array( 'keyword' => array( $keyword ), 'logic' => $logic ) );
			}
			$actual[ "$logic: desert, coast" ] = $this->search( 'tour', array( 'keyword' => array( ' desert ', 'coast' ), 'logic' => $logic ) );
		}
		wetu_test_assert_baseline( 'search-tours', $actual );
	}

	public function test_import_screens_show_the_recorded_controls() {
		$actual = array();
		foreach ( array( 'tour', 'accommodation', 'destination' ) as $type ) {
			foreach ( array( 'never saved' => null, 'all off' => '', 'all on' => 'on' ) as $case => $value ) {
				wetu_test_reset_store();
				$GLOBALS['wetu_test_post_types'] = array( 'team' );
				$team                            = wp_insert_post( array( 'post_type' => 'team', 'post_title' => 'Guide' ) );
				$brand                           = wp_insert_term( 'Brand', 'accommodation-brand' );
				update_option( "lsx_wetu_importer_{$type}_settings", array( $team, $brand['term_id'] ) );
				if ( null !== $value ) {
					$keys = array( "disable_{$type}_title", "disable_{$type}_descriptions", "disable_{$type}_excerpts", "disable_{$type}_tags", "disable_{$type}_image_featured", "disable_{$type}_image_banner" );
					update_option( 'lsx_wetu_importer_settings', array_fill_keys( $keys, $value ) );
				}
				$class_name                 = 'WETU_Test_' . array( 'tour' => 'Tours', 'accommodation' => 'Accommodation', 'destination' => 'Destination' )[ $type ];
				$actual[ "$type, $case" ] = wetu_test_list_printed_elements( array( new $class_name(), 'display_page' ) );
			}
		}
		wetu_test_assert_baseline( 'import-screens', $actual );
	}
}
