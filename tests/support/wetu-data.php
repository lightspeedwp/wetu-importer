<?php
/**
 * What WETU sends for each type. It has every field the importers read.
 *
 * @package LSX_WETU_Importer
 */

/**
 * A few images, named after what they belong to.
 *
 * @param string $name  Name.
 * @param int    $count How many.
 * @return array[]
 */
function wetu_test_images( $name, $count = 4 ) {
	$images = array();
	for ( $i = 1; $i <= $count; $i++ ) {
		$images[] = array( 'url_fragment' => "1/$name $i.jpg", 'label' => "$name label $i", 'section' => 1 === $i ? 'Section' : '', 'description' => "<b>$name</b> $i" );
	}
	return $images;
}

/**
 * An accommodation or destination, as WETU's Pins API sends it.
 *
 * @param string $type "accommodation" or "destination".
 * @param array  $pin  Fields to replace.
 * @return array
 */
function wetu_test_pin( $type, array $pin = array() ) {
	$pin += array(
		'map_object_id' => 501,
		'name'          => 'WETU ' . $type,
		'type'          => 'destination' === $type ? 'Destination' : 'Accommodation',
		'last_modified' => '2026-02-03T10:00:00',
		'category'      => 'Safari Lodge ',
		'position'      => array(
			'latitude'                      => -24.5,
			'longitude'                     => 31.5,
			'driving_latitude'              => -24.6,
			'country'                       => 'South Africa',
			'country_content_entity_id'     => 900,
			'destination_content_entity_id' => 700,
		),
		'content'       => array(
			'general_description'  => '<p>General <b>description</b></p>',
			'extended_description' => '<p>Extended <b>description</b></p>',
			'teaser_description'   => '<p>Teaser</p>',
			'contact_information'  => array( 'address' => "1 Road\n\n Town \n<b>Country</b>" ),
			'images'               => wetu_test_images( $type ),
			'youtube_videos'       => array( array( 'label' => 'Video', 'description' => '<p>About</p>', 'url' => 'https://youtu.be/1' ), array( 'url' => 'https://youtu.be/2' ) ),
		),
		'features'      => array(
			'star_authority'          => 'TGCSA',
			'stars'                   => 5,
			'rooms'                   => 12,
			'check_in_time'           => '14h00',
			'check_out_time'          => '10h30',
			'spoken_languages'        => array( 'English', 'isiZulu' ),
			'suggested_visitor_types' => array( 'Families' ),
			'special_interests'       => array( 'Birding & Nature' ),
			'available_services'      => array( 'Laundry' ),
			'property_facilities'     => array( 'Pool', 'Bar' ),
			'room_facilities'         => array( 'Safe' ),
			'activities_on_site'      => array( 'Game drives' ),
		),
		'rooms'         => array(
			array( 'name' => 'Suite', 'description' => '<p>Big</p>', 'images' => wetu_test_images( 'suite', 3 ) ),
			array( 'name' => 'Tent' ),
		),
	);

	if ( 'destination' === $type ) {
		$pin['travel_information'] = array();
		foreach ( array( 'electricity', 'cuisine', 'banking', 'transport', 'dress', 'climate', 'health', 'safety', 'visa', 'additional_info' ) as $field ) {
			$pin['travel_information'][ $field ] = "<p>About $field</p>";
		}
		unset( $pin['rooms'], $pin['features'] );
	}
	return array( $pin );
}

/**
 * A tour with every kind of leg: nights at one place, a mobile safari, and "by destination".
 *
 * @param array $tour Fields to replace.
 * @return array
 */
function wetu_test_tour( array $tour = array() ) {
	$day = function ( $start, $days, $name ) {
		return array(
			'period_start_day' => $start,
			'days'             => $days,
			'notes'            => "<p>$name notes</p>",
			'included'         => "$name included",
			'excluded'         => "$name excluded",
			'room_basis'       => 'FB',
			'drinks_basis'     => 'DLB',
		);
	};
	$stop = array( 'content_entity_id' => 0, 'country_content_entity_id' => 900 );

	return $tour + array(
		'name'             => 'WETU tour',
		'last_modified'    => '2026-02-03T10:00:00',
		'summary'          => '<p>Tour summary</p>',
		'reference_number' => 'REF9',
		'price'            => 'R 12,500.00 pp',
		'price_includes'   => '<p>Meals</p>',
		'price_excludes'   => '<p>Flights</p>',
		'days'             => 9,
		'group_size'       => '8',
		'tags'             => array( 'Family', 'Safari' ),
		'routes'           => array( array( 'points' => '-24.5;31.5;-25.1;30.9' ) ),
		'legs'             => array(
			array( 'itinerary_leg_id' => 1, 'type' => 'Standard', 'nights' => 3, 'content_entity_id' => 600, 'destination_content_entity_id' => 700, 'country_content_entity_id' => 900, 'periods' => array( $day( 1, 1, 'First' ), $day( 2, 2, 'Second' ) ) ),
			array( 'itinerary_leg_id' => 2, 'type' => 'Mobile', 'nights' => 2, 'content_entity_id' => 601, 'destination_content_entity_id' => 701, 'periods' => array( $day( 4, 2, 'Mobile' ) ), 'stops' => array( $stop + array( 'arrival_day' => 4, 'departure_day' => 5, 'destination_content_entity_id' => 702 ) ) ),
			array( 'content_entity_id' => 602, 'type' => 'Standard', 'nights' => 2, 'itinerary_leg_id' => 3, 'destination_content_entity_id' => 703, 'country_content_entity_id' => 901 ) + $day( 6, 2, 'Leg' ),
			array( 'content_entity_id' => 603, 'type' => 'Mobile', 'nights' => 1, 'itinerary_leg_id' => 4, 'destination_content_entity_id' => 704, 'stops' => array( $stop + array( 'arrival_day' => 4, 'departure_day' => 8, 'destination_content_entity_id' => 705 ) ) ) + $day( 8, 1, 'Mobile leg' ),
			array( 'content_entity_id' => 25862, 'type' => 'Standard', 'nights' => 0, 'itinerary_leg_id' => 5, 'destination_content_entity_id' => 700 ),
		),
	);
}

/**
 * Answers WETU's requests: the tour, and pins named after their ID.
 *
 * @param array $items Data to send for some WETU IDs, by ID.
 * @return Closure For $GLOBALS['wetu_test_http'].
 */
function wetu_test_wetu( array $items = array() ) {
	return function () use ( $items ) {
		$url = end( $GLOBALS['wetu_test_http_urls'] );
		preg_match( '/ids?=([^&]+)/', $url, $id );
		$country = (int) $id[1] >= 900;
		$data    = $items[ $id[1] ] ?? wetu_test_pin(
			'destination',
			array(
				'name'          => 'Pin ' . $id[1],
				'map_object_id' => (int) $id[1],
				'position'      => array( 'country' => 'Kenya', 'country_content_entity_id' => $country ? (int) $id[1] : 900 ),
				'content'       => array( 'images' => wetu_test_images( 'pin ' . $id[1], 3 ) ),
			)
		);
		return array( 'response' => array( 'code' => 200 ), 'body' => json_encode( $data ) );
	};
}
