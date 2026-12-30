<?php
/**
 * Records what a full import saves, from the importer screen's request to the
 * posts, fields, terms, images and queue it leaves behind.
 *
 * @package LSX_WETU_Importer
 */

class Test_Full_Import extends PHPUnit\Framework\TestCase {

	/** The boxes on each import screen. */
	const BOXES = array(
		'tour'          => array( 'title', 'description', 'price', 'duration', 'group_size', 'category', 'itineraries', 'start_end_point', 'itinerary_description', 'itinerary_included', 'itinerary_excluded', 'room_basis', 'drinks_basis', 'accommodation', 'destination', 'featured_image', 'banner_image' ),
		'accommodation' => array( 'title', 'description', 'excerpt', 'gallery', 'category', 'location', 'destination', 'rating', 'rooms', 'checkin', 'facilities', 'friendly', 'special_interests', 'spoken_languages', 'videos', 'featured_image', 'banner_image' ),
		'destination'   => array( 'title', 'description', 'gallery', 'location', 'videos', 'country', 'continent', 'featured_image', 'banner_image', 'electricity', 'banking', 'cuisine', 'climate', 'transport', 'dress', 'health', 'safety', 'visa', 'additional_info' ),
	);

	protected function setUp(): void {
		$this->reset();
	}

	private function reset( array $options = array() ) {
		wetu_test_reset_store();
		$GLOBALS['wetu_test_post_types'] = array( 'team', 'destination' );
		$GLOBALS['wetu_test_http']       = wetu_test_wetu(
			array(
				'T-1' => wetu_test_tour(),
				'500' => wetu_test_pin( 'accommodation' ),
				'501' => wetu_test_pin( 'destination' ),
				'502' => wetu_test_pin( 'destination', array( 'type' => 'Restaurant' ) ),
			)
		);
		update_option( 'lsx_wetu_importer_settings', $options + array( 'api_key' => 'KEY', 'image_replacing' => 'on', 'enable_tour_featured_random' => '' ) );
	}

	/**
	 * A post imported before, with an editor's changes.
	 *
	 * @param string $type   Post type.
	 * @param string $status Post status.
	 * @return int
	 */
	private function existing( $type, $status = 'draft' ) {
		$id = wp_insert_post( array( 'post_type' => $type, 'post_title' => 'Edited title', 'post_content' => 'Edited content', 'post_status' => $status ) );
		add_post_meta( $id, 'lsx_wetu_id', $this->wetu_id( $type ) );
		foreach ( array( 'price' => '1', 'duration' => '2', 'included' => 'Edited', 'rating' => '3', 'electricity' => 'Edited', 'videos' => array( 'old' ) ) as $key => $value ) {
			add_post_meta( $id, $key, $value );
		}
		if ( 'tour' === $type ) {
			add_post_meta( $id, 'itinerary', array( array( 'title' => 'Day 1', 'description' => 'Edited day' ) ) );
			add_post_meta( $id, 'destination_to_tour', '77' );
		}
		return $id;
	}

	private function wetu_id( $type ) {
		return array( 'tour' => 'T-1', 'accommodation' => '500', 'destination' => '501' )[ $type ];
	}

	/**
	 * Imports an item, and describes the response and everything saved.
	 *
	 * @param string $type    Post type.
	 * @param int    $post_id Post to update, or 0.
	 * @param array  $request What else the screen sends.
	 * @return array
	 */
	private function import( $type, $post_id, array $request = array() ) {
		$printed = wetu_test_send( $type, 'process_ajax_import', $request + array( 'wetu_id' => $this->wetu_id( $type ), 'post_id' => (string) $post_id ) );
		return array( 'printed' => $printed ) + wetu_test_describe_store();
	}

	/**
	 * What was printed, or the PHP error that stopped it.
	 *
	 * @param callable $send Sends a request.
	 * @return string[]
	 */
	private function printed_or_error( callable $send ) {
		try {
			return $send();
		} catch ( Error $error ) {
			return array( 'Stopped by: ' . $error->getMessage() );
		}
	}

	public static function types() {
		return array( array( 'tour' ), array( 'accommodation' ), array( 'destination' ) );
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'types' )]
	public function test_imports_save_the_recorded_content( $type ) {
		$all    = array( 'content' => self::BOXES[ $type ] );
		$actual = array();

		$actual['new, all boxes, team and brand'] = $this->import( $type, 0, $all + array( 'team_members' => array( '7', '8' ), 'safari_brands' => array() ) );
		$actual['the same again']                 = $this->import( $type, wetu_test_importer( LSX_WETU_Importer::class )->get_post_id_by_key_value( $this->wetu_id( $type ) ), $all );

		$this->reset();
		$actual['new, no boxes'] = $this->import( $type, 0 );

		$this->reset();
		$id = $this->existing( $type );
		update_option( 'lsx_wetu_importer_que', array( 5, $id, 6 ) );
		$actual['existing and queued, all boxes'] = $this->import( $type, $id, $all );

		$this->reset();
		$actual['existing, no boxes'] = $this->import( $type, $this->existing( $type ) );

		$this->reset();
		$actual['existing and private, only the description'] = $this->import( $type, $this->existing( $type, 'private' ), array( 'content' => array( 'description' ) ) );

		$this->reset( array( "disable_{$type}_title" => 'on', 'image_limit' => '2' ) );
		$actual['custom titles and an image limit'] = $this->import( $type, $this->existing( $type ), array( 'content' => array_values( array_diff( self::BOXES[ $type ], array( 'title' ) ) ) ) );

		wetu_test_assert_baseline( 'import-' . $type, $actual );
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'types' )]
	public function test_requests_that_fail_save_nothing( $type ) {
		$actual = array();
		foreach ( array( 'error 500' => array( 'response' => array( 'code' => 500 ), 'body' => '' ), 'no connection' => new WP_Error( 'http', 'Timed out' ) ) as $case => $response ) {
			$this->reset();
			$id = $this->existing( $type );

			$GLOBALS['wetu_test_http'] = $response;
			$before                    = $GLOBALS['wetu_test_store']['posts'];
			$actual[ $case ]           = $this->printed_or_error( fn() => $this->import( $type, $id )['printed'] );
			$this->assertSame( $before, $GLOBALS['wetu_test_store']['posts'] );
		}
		$actual['no WETU ID'] = wetu_test_send( $type, 'process_ajax_import', array( 'post_id' => '0' ) );

		wetu_test_assert_baseline( 'import-fails-' . $type, $actual );
	}

	public function test_a_pin_that_is_not_a_destination_is_not_imported_as_one() {
		$this->import( 'destination', 0, array( 'wetu_id' => '502' ) );
		$this->assertSame( array(), $GLOBALS['wetu_test_store']['posts'] );
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'types' )]
	public function test_the_language_filter_changes_the_request( $type ) {
		$GLOBALS['wetu_test_filters']['lsx_wetu_language'] = fn( $url ) => $url . '&lang=de';
		$this->import( $type, 0 );
		$this->assertStringEndsWith( '&lang=de', $GLOBALS['wetu_test_http_urls'][0] );
	}
}
