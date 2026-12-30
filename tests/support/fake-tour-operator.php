<?php
/**
 * The parts of Tour Operator, and its Team extension, that an import calls.
 *
 * @package LSX_WETU_Importer
 */

class LSX_TO_Team {}

function tour_operator() {
	return (object) array(
		'options' => array(),
		'legacy'  => (object) array(
			'connections' => array( 'destination_to_tour', 'tour_to_destination', 'accommodation_to_tour', 'tour_to_accommodation', 'destination_to_accommodation', 'accommodation_to_destination' ),
		),
	);
}

function to_country_data( $country, $full = true ) {
	return 'Kenya' === $country ? 'KE' : 'ZA';
}

function to_continent_code( $country_code ) {
	return 'AF';
}

function to_continent_label( $continent_code ) {
	return 'Africa';
}
