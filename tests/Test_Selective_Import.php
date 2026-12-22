<?php
/**
 * Tests that an import only changes what is ticked, and that searches find tours whatever their number or case.
 *
 * @package LSX_WETU_Importer
 */

class Test_Selective_Import extends PHPUnit\Framework\TestCase {

	const DAY_BOXES = array(
		'itinerary_description' => 'description',
		'itinerary_included'    => 'included',
		'itinerary_excluded'    => 'excluded',
		'room_basis'            => 'room_basis',
		'drinks_basis'          => 'drinks_basis',
		'accommodation'         => 'accommodation_to_tour',
		'destination'           => 'destination_to_tour',
	);

	/** @var int */
	private $id;

	protected function setUp(): void {
		wetu_test_reset_store();
		$GLOBALS['test_fake_attachments'] = array( 44 => 'https://example.test/day.jpg' );
		$GLOBALS['wetu_test_post_types']  = array( 'destination' );
		$GLOBALS['wetu_test_http']        = wetu_test_wetu( array( 'T-1' => wetu_test_tour() ) );
		update_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'KEY' ) );

		$this->id = wp_insert_post( array( 'post_type' => 'tour', 'post_title' => 'Tour', 'post_status' => 'publish' ) );
		add_post_meta( $this->id, 'lsx_wetu_id', 'T-1' );
		$days = array();
		foreach ( array( 'Day 1', 'Tag 2 - 3', 'Day 4 - 6' ) as $title ) {
			$day = array( 'title' => $title, 'featured_image' => 'https://example.test/day.jpg', 'featured_image_id' => '44' );
			foreach ( self::DAY_BOXES as $key ) {
				$day[ $key ] = strpos( $key, '_to_tour' ) ? array( "$title $key" ) : "$title $key";
			}
			$days[] = $day;
		}
		add_post_meta( $this->id, 'itinerary', $days );
	}

	protected function tearDown(): void {
		$GLOBALS['test_fake_attachments'] = array();
	}

	private function import( array $content ) {
		wetu_test_send( 'tour', 'process_ajax_import', array( 'wetu_id' => 'T-1', 'post_id' => (string) $this->id, 'content' => $content ) );
		return get_post_meta( $this->id, 'itinerary', true );
	}

	public function test_days_keep_what_is_not_ticked() {
		$days = $this->import( array( 'itineraries', 'itinerary_description' ) );
		$this->assertSame( array( '<p>First notes</p>', '<p>Second notes</p>', '<p>Mobile notes</p>' ), array_column( array_slice( $days, 0, 3 ), 'description' ) );

		// The second title is translated, and the third now covers fewer days.
		foreach ( array( 'Day 1', 'Tag 2 - 3', 'Day 4 - 6' ) as $i => $title ) {
			foreach ( array_diff( self::DAY_BOXES, array( 'description' ) ) as $key ) {
				$this->assertSame( strpos( $key, '_to_tour' ) ? array( "$title $key" ) : "$title $key", $days[ $i ][ $key ] );
			}
			$this->assertSame( '44', $days[ $i ]['featured_image_id'] );
		}

		// A day that wasn't there before has nothing to keep.
		$this->assertSame( '', $days[3]['included'] );
		$this->assertSame( '', get_post_meta( $this->id, 'destination_to_tour', true ) );
	}

	public function test_ticked_days_are_replaced() {
		$days = $this->import( array_merge( array( 'itineraries', 'replace_itinerary_images' ), array_keys( self::DAY_BOXES ) ) );
		foreach ( self::DAY_BOXES as $key ) {
			$this->assertDoesNotMatchRegularExpression( '/(Day|Tag) \\d/', json_encode( array_column( $days, $key ) ) );
		}
		$this->assertSame( array( '' ), array_unique( array_column( $days, 'featured_image_id' ) ) );
	}

	public function test_a_search_finds_imported_tours_in_any_case_and_uses_the_published_one() {
		$tour = array( 'identifier' => 'AbC-1', 'identifier_key' => 'x', 'name' => 'Cape', 'reference_number' => 'R', 'last_modified' => '2026-01-01' );
		set_transient( 'lsx_ti_tours', array( $tour ) );
		foreach ( array( 'publish', 'draft' ) as $status ) {
			add_post_meta( wp_insert_post( array( 'post_type' => 'tour', 'post_title' => "Site $status", 'post_status' => $status ) ), 'lsx_wetu_id', 'AbC-1' );
		}
		$this->assertStringContainsString( 'Site publish', implode( '', wetu_test_send( 'tour', 'process_ajax_search', array( 'keyword' => array( 'cape' ) ) ) ) );
		$this->assertEquals( 1, lsx_wetu_get_post_count( 'tour', 'draft' ) );
	}

	public static function authorities() {
		return array( array( 'TGCSA', 'tgcsa' ), array( ' hotelstars Union ', 'hotelstars_union' ), array( 'Unspecified', '' ), array( 'Local board', '' ), array( null, '' ) );
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'authorities' )]
	public function test_rating_types_are_saved_as_tour_operator_options( $authority, $expected ) {
		$log = tempnam( sys_get_temp_dir(), 'wetu' );
		$old = ini_set( 'error_log', $log );
		update_post_meta( $this->id, 'rating_type', 'Unspecified2' );
		wetu_test_importer( LSX_WETU_Importer_Accommodation::class )->set_rating( array( array( 'features' => array( 'star_authority' => $authority ) ) ), $this->id );
		ini_set( 'error_log', $old );

		$this->assertSame( $expected, get_post_meta( $this->id, 'rating_type', true ) );
		$this->assertSame( 'Local board' === $authority, false !== strpos( file_get_contents( $log ), 'Local board' ) );
		unlink( $log );
	}
}
