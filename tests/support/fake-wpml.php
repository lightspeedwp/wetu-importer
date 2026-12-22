<?php
/**
 * A stand-in for WPML's public hooks, for a site in English (the default) and German.
 *
 * It keeps WPML's translation groups in memory. Only tests that run in their own
 * process may start it, because WPML's constant can't be removed again.
 *
 * @package LSX_WETU_Importer
 */

/**
 * Starts the stand-in.
 *
 * @param string $language The current language.
 */
function wetu_test_start_wpml( $language = 'en' ) {
	defined( 'ICL_SITEPRESS_VERSION' ) || define( 'ICL_SITEPRESS_VERSION', '5.0.1' );

	$GLOBALS['wetu_test_wpml'] = array( 'languages' => array( $language ), 'rows' => array(), 'next_trid' => 1 );

	$find = function ( $type, $id ) {
		return $GLOBALS['wetu_test_wpml']['rows'][ "$type:$id" ] ?? null;
	};
	$type = fn( $name ) => preg_match( '/^(post|tax)_/', $name ) ? $name : ( in_array( $name, array( 'tour', 'accommodation', 'destination', 'team' ), true ) ? 'post_' : 'tax_' ) . $name;
	$group = function ( $trid, $type ) {
		$found = array();
		foreach ( $GLOBALS['wetu_test_wpml']['rows'] as $key => $row ) {
			if ( $trid === $row->trid && 0 === strpos( $key, "$type:" ) ) {
				$found[ $row->language_code ] = $row;
			}
		}
		return $found;
	};

	$GLOBALS['wetu_test_filters'] = array(
		'wpml_current_language'         => fn() => end( $GLOBALS['wetu_test_wpml']['languages'] ),
		'wpml_default_language'         => fn() => 'en',
		'wpml_active_languages'         => fn() => array( 'en' => array( 'code' => 'en' ), 'de' => array( 'code' => 'de' ) ),
		'wpml_translated_language_name' => fn( $empty, $code ) => array( 'en' => 'English', 'de' => 'German' )[ $code ],
		'wpml_is_translated_post_type'  => fn() => true,
		'wpml_is_translated_taxonomy'   => fn() => true,
		'wpml_element_language_code'    => fn( $empty, $args ) => $find( $type( $args['element_type'] ), $args['element_id'] )->language_code ?? null,
		'wpml_element_language_details' => fn( $empty, $args ) => $find( $type( $args['element_type'] ), $args['element_id'] ),
		'wpml_get_element_translations' => fn( $empty, $trid, $name ) => $group( $trid, $name ),
		'wpml_object_id'                => function ( $id, $name, $original, $language ) use ( $find, $type, $group ) {
			$row = $find( $type( $name ), $id );
			return $row ? ( $group( $row->trid, $type( $name ) )[ $language ]->element_id ?? ( $original ? $id : null ) ) : ( $original ? $id : null );
		},
	);

	$GLOBALS['wetu_test_action_callbacks'] = array(
		'wpml_switch_language'              => function ( $language = null ) {
			if ( null === $language ) {
				array_pop( $GLOBALS['wetu_test_wpml']['languages'] );
			} else {
				$GLOBALS['wetu_test_wpml']['languages'][] = $language;
			}
		},
		'wpml_set_element_language_details' => function ( $args ) use ( $group ) {
			$trid = $args['trid'] ? $args['trid'] : $GLOBALS['wetu_test_wpml']['next_trid']++;
			foreach ( $group( $trid, $args['element_type'] ) as $row ) {
				if ( $row->language_code === $args['language_code'] && $row->element_id !== $args['element_id'] ) {
					throw new RuntimeException( 'The translation group already has a post or term in ' . $args['language_code'] );
				}
			}
			$GLOBALS['wetu_test_wpml']['rows'][ $args['element_type'] . ':' . $args['element_id'] ] = (object) array(
				'element_id'           => $args['element_id'],
				'trid'                 => $trid,
				'language_code'        => $args['language_code'],
				'source_language_code' => $args['source_language_code'],
			);
		},
	);
}
