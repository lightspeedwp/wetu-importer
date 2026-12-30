<?php
if ( ! class_exists( 'LSX_WETU_Importer_Tours' ) ) {
	// Loaded lazily in tests; base fake is provided by bootstrap.
	require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-tours.php';
}

class Test_Batch1_Tour extends LSX_WETU_Importer_Tours {
	public function __construct() {}
	public function set_reference_number( $data, $id ) {}
	public function set_price( $data, $id ) {}
	public function set_duration( $data, $id ) {}
	public function set_group_size( $data, $id ) {}
	public function set_travel_styles( $id, $data ) {}
	public function set_start_end_point( $data, $id ) {}
	public function process_itineraries( $data, $id, $importable_content ) {}
	public function set_map_data( $data, $id, $zoom = 9 ) {
		$this->map_called = true;
	}
}

class Test_Batch1_Tour_Itinerary extends LSX_WETU_Importer_Tours {
	public $accommodation = false;
	public $destination   = false;
	public function __construct() {}
	public function set_accommodation( $leg, $id ) {
		return $this->accommodation;
	}
	public function set_destination( $day, $id, $leg_counter ) {
		return $this->destination;
	}
	public function get_mobile_destination( $day, $leg, $id ) {
		return $this->destination;
	}
}

class Test_Batch1 extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		wetu_test_reset_store();
	}

	public function test_b7_feature_lists_are_replaced_not_duplicated() {
		$reflection = new ReflectionClass( 'LSX_WETU_Importer_Accommodation' );
		$importer   = $reflection->newInstanceWithoutConstructor();

		$id = wetu_test_insert_post( 'accommodation' );
		// What earlier imports left behind.
		foreach ( array( 'english', 'french', 'english', 'french' ) as $language ) {
			add_post_meta( $id, 'spoken_languages', $language );
		}
		add_post_meta( $id, 'special_interests', 'hiking' );

		$data = array(
			array(
				'features' => array(
					'spoken_languages'       => array( 'English', 'isiZulu', 'English' ),
					'suggested_visitor_types' => array( 'Families', 'Families' ),
					'special_interests'      => array( 'Birding & Nature' ),
				),
			),
		);

		$importer->set_spoken_languages( $data, $id );
		$importer->set_friendly( $data, $id );
		$importer->set_special_interests( $data, $id );

		$this->assertSame( array( 'english', 'isizulu' ), get_post_meta( $id, 'spoken_languages' ) );
		$this->assertSame( array( 'families' ), get_post_meta( $id, 'suggested_visitor_types' ) );
		$this->assertSame( array( 'birding-nature' ), get_post_meta( $id, 'special_interests' ) );

		// Re-import again: no duplicates.
		$importer->set_spoken_languages( $data, $id );
		$this->assertSame( array( 'english', 'isizulu' ), get_post_meta( $id, 'spoken_languages' ) );

		// A list WETU doesn't send leaves the field as it is.
		$importer->set_spoken_languages( array( array( 'features' => array() ) ), $id );
		$this->assertSame( array( 'english', 'isizulu' ), get_post_meta( $id, 'spoken_languages' ) );
	}

	public function test_b13_rating_authority_is_saved_as_tour_operator_option_value() {
		$reflection = new ReflectionClass( 'LSX_WETU_Importer_Accommodation' );
		$importer   = $reflection->newInstanceWithoutConstructor();
		$id         = wetu_test_insert_post( 'accommodation' );

		$importer->set_rating( array( array( 'features' => array( 'star_authority' => 'TGCSA', 'stars' => 4 ) ) ), $id );
		$this->assertSame( 'tgcsa', get_post_meta( $id, 'rating_type', true ) );
		$this->assertSame( '3', get_post_meta( $id, 'rating', true ) );

		$importer->set_rating( array( array( 'features' => array( 'star_authority' => 'HotelStars Union', 'stars' => 5 ) ) ), $id );
		$this->assertSame( 'hotelstars_union', get_post_meta( $id, 'rating_type', true ) );

		// Unknown authority is not saved as a bogus option value.
		$importer->set_rating( array( array( 'features' => array( 'star_authority' => 'SomeOther', 'stars' => 3 ) ) ), $id );
		$this->assertSame( '', get_post_meta( $id, 'rating_type', true ) );
	}

	public function test_b15_new_continent_term_is_assigned_to_destination() {
		if ( ! class_exists( 'LSX_WETU_Importer_Destination' ) ) {
			require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-destination.php';
		}
		if ( ! function_exists( 'to_country_data' ) ) {
			function to_country_data( $c, $f = false ) {
				return 'ZA';
			}
		}
		if ( ! function_exists( 'to_continent_code' ) ) {
			function to_continent_code( $c ) {
				return 'AF';
			}
		}
		if ( ! function_exists( 'to_continent_label' ) ) {
			function to_continent_label( $c ) {
				return 'Africa';
			}
		}
		if ( ! function_exists( 'to_continent_region_label' ) ) {
			function to_continent_region_label( $c ) {
				return 'Africa';
			}
		}
		if ( ! function_exists( 'tour_operator' ) ) {
			function tour_operator() {
				return (object) array( 'options' => array( 'display' => array() ) );
			}
		}
		if ( ! function_exists( 'wp_kses_post' ) ) {
			function wp_kses_post( $s ) {
				return $s;
			}
		}

		$reflection = new ReflectionClass( 'LSX_WETU_Importer_Destination' );
		$importer   = $reflection->newInstanceWithoutConstructor();
		$id         = wetu_test_insert_post( 'destination' );

		$data = array(
			array(
				'position'      => array(
					'country'                     => 'South Africa',
					'country_content_entity_id'   => 'C1',
				),
				'map_object_id' => 'C1',
			),
		);

		$importer->set_continent( $data, $id );
		$terms = wp_get_object_terms( $id, 'continent' );
		$this->assertNotEmpty( $terms, 'Newly created continent term should be assigned.' );

		// Existing term path should also assign.
		$id2 = wetu_test_insert_post( 'destination' );
		$importer->set_continent( $data, $id2 );
		$terms2 = wp_get_object_terms( $id2, 'continent' );
		$this->assertNotEmpty( $terms2 );
	}

	public function test_b10_find_current_accommodation_includes_pending_private_future_and_prefers_published() {
		$importer = new LSX_WETU_Importer();

		$pending = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $pending ]['post_status'] = 'pending';
		add_post_meta( $pending, 'lsx_wetu_id', 'A1' );

		$private = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $private ]['post_status'] = 'private';
		add_post_meta( $private, 'lsx_wetu_id', 'A2' );

		$future = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $future ]['post_status'] = 'future';
		add_post_meta( $future, 'lsx_wetu_id', 'A3' );

		$found = $importer->find_current_accommodation( 'accommodation' );
		$this->assertSame( (string) $pending, $found['A1'] );
		$this->assertSame( (string) $private, $found['A2'] );
		$this->assertSame( (string) $future, $found['A3'] );

		// Published wins over a newer pending duplicate.
		$published = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $published ]['post_status'] = 'publish';
		add_post_meta( $published, 'lsx_wetu_id', 'DUP' );
		$newer_pending = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $newer_pending ]['post_status'] = 'pending';
		add_post_meta( $newer_pending, 'lsx_wetu_id', 'DUP' );

		$found = $importer->find_current_accommodation( 'accommodation' );
		$this->assertSame( (string) $published, $found['DUP'] );
	}

	public function test_b8_tour_import_with_no_content_boxes_ticked_does_not_typeerror() {
		$importer         = new Test_Batch1_Tour();
		$importer->map_called = false;
		$id               = wetu_test_insert_post( 'tour' );
		$data             = array(
			'name'          => 'Test Tour',
			'summary'       => 'Summary',
			'last_modified' => '2026-01-01',
			'routes'        => array( 'r1' ),
		);

		$result = $importer->import_row( $data, 'W1', $id, false, false );
		$this->assertSame( $id, $result );
		$this->assertFalse( $importer->map_called );
	}

	public function test_b3_manual_reimport_keeps_existing_tour_status() {
		$importer = new Test_Batch1_Tour();
		$data     = array(
			'name'          => 'Test Tour',
			'summary'       => 'Summary',
			'last_modified' => '2026-01-01',
		);

		foreach ( array( 'draft', 'pending', 'private', 'future' ) as $status ) {
			$id = wetu_test_insert_post( 'tour' );
			$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = $status;
			$importer->import_row( $data, 'W1', $id, false, array( 'description' ) );
			$this->assertSame( $status, $GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'], "Status {$status} should be kept." );
		}

		$publish = wetu_test_insert_post( 'tour' );
		$GLOBALS['wetu_test_store']['posts'][ $publish ]['post_status'] = 'publish';
		$importer->import_row( $data, 'W1', $publish, false, array( 'description' ) );
		$this->assertSame( 'publish', $GLOBALS['wetu_test_store']['posts'][ $publish ]['post_status'] );
	}

	public function test_b12_find_current_tours_matches_case_insensitively_and_has_no_limit() {
		$reflection = new ReflectionClass( 'LSX_WETU_Importer_Tours' );
		$importer   = $reflection->newInstanceWithoutConstructor();

		$a = wetu_test_insert_post( 'tour' );
		$GLOBALS['wetu_test_store']['posts'][ $a ]['post_title']  = 'Alpha';
		$GLOBALS['wetu_test_store']['posts'][ $a ]['post_status'] = 'publish';
		add_post_meta( $a, 'lsx_wetu_id', 'ABC123' );

		$b = wetu_test_insert_post( 'tour' );
		$GLOBALS['wetu_test_store']['posts'][ $b ]['post_title']  = 'Beta';
		$GLOBALS['wetu_test_store']['posts'][ $b ]['post_status'] = 'publish';
		add_post_meta( $b, 'lsx_wetu_id', 'def456' );

		$found = $importer->find_current_tours();
		$this->assertSame( (string) $a, $found['abc123']->post_id );
		$this->assertSame( (string) $b, $found['def456']->post_id );
	}

	public function test_b1_b2_b14_itinerary_images_preserved_normalized_and_unticked_fields_kept() {
		$importer = new Test_Batch1_Tour_Itinerary();
		$id       = wetu_test_insert_post( 'tour' );

		// Wrapped itinerary meta (all days in one meta row), like Tour Operator can store it.
		$days = array(
			array(
				'title'                 => 'Day 1',
				'description'           => 'Old desc',
				'featured_image'        => '945',
				'included'              => 'inc',
				'excluded'              => 'exc',
				'room_basis'            => 'RB',
				'drinks_basis'          => 'DB',
				'accommodation_to_tour' => array( 11 ),
				'destination_to_tour'   => array( 22 ),
			),
			array(
				'title'                 => 'Day 2 - 3',
				'description'           => 'Old desc 2',
				'featured_image'        => 'https://999',
				'included'              => 'inc2',
				'excluded'              => 'exc2',
				'room_basis'            => 'RB2',
				'drinks_basis'          => 'DB2',
				'accommodation_to_tour' => array( 33 ),
				'destination_to_tour'   => array( 44 ),
			),
		);
		add_post_meta( $id, 'itinerary', $days );

		$GLOBALS['test_fake_attachments'][945] = 'https://example.test/uploads/945.jpg';
		$GLOBALS['test_fake_attachments'][999] = 'https://example.test/uploads/999.jpg';

		$data = array(
			'legs' => array(
				array(
					'type'             => 'Itinerary',
					'nights'           => 3,
					'itinerary_leg_id' => 1,
					'periods'          => array(
						array(
							'days'        => 1,
							'notes'       => 'New day 1',
							'included'    => 'new inc',
							'excluded'    => 'new exc',
							'room_basis'  => 'new rb',
							'drinks_basis' => 'new db',
						),
						array(
							'days'        => 2,
							'notes'       => 'New day 2-3',
							'included'    => 'new inc2',
							'excluded'    => 'new exc2',
							'room_basis'  => 'new rb2',
							'drinks_basis' => 'new db2',
						),
					),
				),
			),
		);

		// Re-import with only description ticked: unticked fields must be kept (B2), images preserved (B1/B14).
		$importer->process_itineraries( $data, $id, array( 'itinerary_description' ) );

		$saved = get_post_meta( $id, 'itinerary', true );
		$this->assertIsArray( $saved );
		$this->assertCount( 2, $saved );

		// B14: bare ID normalized.
		$this->assertSame( 'https://example.test/uploads/945.jpg', $saved[0]['featured_image'] );
		$this->assertSame( '945', $saved[0]['featured_image_id'] );
		// B14: corrupted https://<id> normalized.
		$this->assertSame( 'https://example.test/uploads/999.jpg', $saved[1]['featured_image'] );
		$this->assertSame( '999', $saved[1]['featured_image_id'] );

		// B2: unticked fields kept from existing.
		$this->assertSame( 'inc', $saved[0]['included'] );
		$this->assertSame( 'exc', $saved[0]['excluded'] );
		$this->assertSame( 'RB', $saved[0]['room_basis'] );
		$this->assertSame( 'DB', $saved[0]['drinks_basis'] );
		$this->assertSame( array( 11 ), $saved[0]['accommodation_to_tour'] );
		$this->assertSame( array( 22 ), $saved[0]['destination_to_tour'] );

		// B2: ticked description updated.
		$this->assertSame( 'New day 1', $saved[0]['description'] );
		$this->assertSame( 'New day 2-3', $saved[1]['description'] );
	}
}
