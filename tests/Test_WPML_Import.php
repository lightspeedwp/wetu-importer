<?php
/**
 * Tests importing the same WETU items into two languages of a WPML site.
 *
 * Each test has its own process, because WPML's constant can't be removed again. The other
 * tests run without WPML, and so check that nothing changes on such a site.
 *
 * @package LSX_WETU_Importer
 */

use lsx\wetu_importer\classes\WPML_Compat;

#[PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
class Test_WPML_Import extends PHPUnit\Framework\TestCase {

	const TOUR_BOXES = array( 'title', 'description', 'category', 'itineraries', 'start_end_point', 'accommodation', 'destination' );

	protected function setUp(): void {
		wetu_test_reset_store();
		$GLOBALS['wetu_test_post_types'] = array( 'team', 'destination' );
		$GLOBALS['wetu_test_http']       = wetu_test_wetu(
			array(
				'T-1' => wetu_test_tour(),
				'500' => wetu_test_pin( 'accommodation' ),
				'501' => wetu_test_pin( 'destination' ),
			)
		);
		update_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'KEY' ) );
		wetu_test_start_wpml();
	}

	private function choose_language( $language ) {
		$GLOBALS['wetu_test_wpml']['languages'] = array( $language );
	}

	private function import( $type, $wetu_id, $post_id = 0, array $content = array(), array $more = array() ) {
		return implode( '', wetu_test_send( $type, 'process_ajax_import', $more + array( 'wetu_id' => $wetu_id, 'post_id' => (string) $post_id, 'content' => $content ) ) );
	}

	/** The IDs of the posts of a type, by WETU ID and then language. */
	private function posts( $type ) {
		$found = array();
		foreach ( $GLOBALS['wetu_test_store']['posts'] as $id => $post ) {
			if ( $type === $post['post_type'] ) {
				$row = $GLOBALS['wetu_test_wpml']['rows'][ "post_$type:$id" ];
				$this->assertArrayNotHasKey( $row->language_code, $found[ get_post_meta( $id, 'lsx_wetu_id', true ) ] ?? array(), 'Two posts in one language' );
				$found[ get_post_meta( $id, 'lsx_wetu_id', true ) ][ $row->language_code ] = $id;
			}
		}
		return $found;
	}

	private function trid( $element, $id ) {
		return $GLOBALS['wetu_test_wpml']['rows'][ "$element:$id" ]->trid;
	}

	public function test_a_tour_and_everything_it_creates_gets_one_linked_post_per_language() {
		$this->import( 'tour', 'T-1', 0, self::TOUR_BOXES );
		$this->choose_language( 'de' );
		$this->import( 'tour', 'T-1', 0, self::TOUR_BOXES );

		foreach ( array( 'tour', 'accommodation', 'destination' ) as $type ) {
			$posts = $this->posts( $type );
			$this->assertNotEmpty( $posts );
			foreach ( $posts as $wetu_id => $languages ) {
				$this->assertSame( array( 'en', 'de' ), array_keys( $languages ), "$type $wetu_id" );
				$this->assertSame( $this->trid( "post_$type", $languages['en'] ), $this->trid( "post_$type", $languages['de'] ) );
				$this->assertSame( 'en', $GLOBALS['wetu_test_wpml']['rows'][ "post_$type:{$languages['de']}" ]->source_language_code );
			}
		}

		// The German tour only uses German accommodation and destinations.
		$german = $this->posts( 'tour' )['T-1']['de'];
		foreach ( array( 'accommodation', 'destination' ) as $type ) {
			foreach ( array_filter( get_post_meta( $german, "{$type}_to_tour", true ) ) as $id ) {
				$this->assertSame( 'de', $GLOBALS['wetu_test_wpml']['rows'][ "post_$type:$id" ]->language_code );
			}
		}
	}

	public function test_importing_again_updates_the_same_posts_and_keeps_the_links() {
		foreach ( array( 'en', 'de' ) as $language ) {
			$this->choose_language( $language );
			$this->import( 'tour', 'T-1', 0, self::TOUR_BOXES );
		}
		$links = $GLOBALS['wetu_test_wpml']['rows'];
		$count = count( $GLOBALS['wetu_test_store']['posts'] );

		for ( $i = 0; $i < 3; $i++ ) {
			// The language chosen in the admin bar doesn't matter to an update.
			foreach ( $this->posts( 'tour' )['T-1'] as $id ) {
				$this->import( 'tour', 'T-1', $id, self::TOUR_BOXES );
			}
		}

		$this->assertEquals( $links, $GLOBALS['wetu_test_wpml']['rows'] );
		$this->assertCount( $count, $GLOBALS['wetu_test_store']['posts'] );
	}

	public static function pins() {
		return array( array( 'accommodation', '500' ), array( 'destination', '501' ) );
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'pins' )]
	public function test_accommodation_and_destinations_are_linked( $type, $wetu_id ) {
		$this->import( $type, $wetu_id );
		$this->choose_language( 'de' );
		$this->import( $type, $wetu_id );

		$posts = $this->posts( $type )[ $wetu_id ];
		$this->assertSame( array( 'en', 'de' ), array_keys( $posts ) );
		$this->assertSame( $this->trid( "post_$type", $posts['en'] ), $this->trid( "post_$type", $posts['de'] ) );
	}

	public function test_each_language_only_finds_its_own_posts() {
		$this->import( 'accommodation', '500' );
		$importer = wetu_test_importer( LSX_WETU_Importer::class );
		$english  = $this->posts( 'accommodation' )['500']['en'];
		$this->assertEquals( $english, $importer->get_post_id_by_key_value( '500' ) );
		$this->assertEquals( array( 500 => $english ), $importer->find_current_accommodation() );

		$this->choose_language( 'de' );
		$this->assertFalse( $importer->get_post_id_by_key_value( '500' ) );
		$this->assertSame( array(), $importer->find_current_accommodation() );
	}

	public function test_the_status_counts_only_include_one_language() {
		$this->import( 'tour', 'T-1' );
		$this->import( 'accommodation', '500' );
		set_transient( 'lsx_ti_tours', array( array( 'identifier' => 'T-1' ) ) );
		$this->assertSame( '1', lsx_wetu_get_post_count( 'tour', 'publish' ) );
		$this->assertSame( '1', lsx_wetu_get_post_count( 'accommodation', 'publish' ) );

		$this->choose_language( 'de' );
		$this->assertSame( '0', lsx_wetu_get_post_count( 'tour', 'publish' ) );
		$this->assertSame( '0', lsx_wetu_get_post_count( 'accommodation', 'publish' ) );
		$this->import( 'tour', 'T-1' );
		$this->import( 'accommodation', '500' );
		$this->assertSame( '1', lsx_wetu_get_post_count( 'tour', 'publish' ) );
		$this->assertSame( '1', lsx_wetu_get_post_count( 'accommodation', 'publish' ) );
	}

	public function test_a_translation_made_in_wpml_is_updated_and_gets_its_wetu_id() {
		$this->import( 'accommodation', '500' );
		$english = $this->posts( 'accommodation' )['500']['en'];
		$german  = wp_insert_post( array( 'post_type' => 'accommodation', 'post_title' => 'Von Hand', 'post_status' => 'publish' ) );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $german, 'element_type' => 'post_accommodation', 'trid' => $this->trid( 'post_accommodation', $english ), 'language_code' => 'de', 'source_language_code' => 'en' ) );

		$this->choose_language( 'de' );
		$found = wetu_test_importer( LSX_WETU_Importer::class )->get_post_id_by_key_value( '500' );
		$this->assertSame( $german, $found );
		$this->import( 'accommodation', '500', $found );
		$this->assertSame( '500', get_post_meta( $german, 'lsx_wetu_id', true ) );
	}

	public function test_posts_from_before_wpml_count_as_the_default_language() {
		$old = wp_insert_post( array( 'post_type' => 'accommodation', 'post_title' => 'Old', 'post_status' => 'publish' ) );
		add_post_meta( $old, 'lsx_wetu_id', '500' );
		$importer = wetu_test_importer( LSX_WETU_Importer::class );
		$this->assertEquals( $old, $importer->get_post_id_by_key_value( '500' ) );
		$this->choose_language( 'de' );
		$this->assertFalse( $importer->get_post_id_by_key_value( '500' ) );
	}

	public function test_terms_are_translated_once_and_linked() {
		foreach ( array( 'en', 'de', 'de' ) as $language ) {
			$this->choose_language( $language );
			$this->import( 'accommodation', '500', wetu_test_importer( LSX_WETU_Importer::class )->get_post_id_by_key_value( '500' ), array( 'category', 'facilities' ) );
		}

		$groups = array();
		foreach ( $GLOBALS['wetu_test_store']['terms'] as $id => $term ) {
			$row = $GLOBALS['wetu_test_wpml']['rows'][ "tax_{$term['taxonomy']}:$id" ];
			$groups[ $term['taxonomy'] . $row->trid ][] = $term['name'] . ' ' . $row->language_code;
			if ( $term['parent'] ) {
				$this->assertSame( $row->language_code, $GLOBALS['wetu_test_wpml']['rows'][ "tax_facility:{$term['parent']}" ]->language_code );
			}
		}
		$this->assertNotEmpty( $groups );
		foreach ( $groups as $names ) {
			$this->assertCount( 2, $names, $names[0] );
			$this->assertSame( str_replace( ' en', ' de', $names[0] ), $names[1] );
		}
	}

	public function test_an_editors_translated_term_name_is_used() {
		$this->import( 'accommodation', '500', 0, array( 'category' ) );
		$english = array_key_first( $GLOBALS['wetu_test_store']['terms'] );
		$german  = wp_insert_term( 'Unterkunft', 'accommodation-type' )['term_id'];
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $german, 'element_type' => 'tax_accommodation-type', 'trid' => $this->trid( 'tax_accommodation-type', $english ), 'language_code' => 'de', 'source_language_code' => 'en' ) );

		$this->choose_language( 'de' );
		$this->import( 'accommodation', '500', 0, array( 'category' ) );
		$post = $this->posts( 'accommodation' )['500']['de'];
		$this->assertSame( array( $german ), $GLOBALS['wetu_test_store']['object_terms'][ $post ]['accommodation-type'] );
		$this->assertCount( 2, $GLOBALS['wetu_test_store']['terms'] );
	}

	public function test_team_members_are_assigned_in_the_same_language() {
		$team = array();
		foreach ( array( 'en', 'de' ) as $language ) {
			$team[ $language ] = wp_insert_post( array( 'post_type' => 'team', 'post_title' => 'Sam', 'post_status' => 'publish' ) );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => $team[ $language ], 'element_type' => 'post_team', 'trid' => 99, 'language_code' => $language, 'source_language_code' => 'de' === $language ? 'en' : null ) );
		}
		$this->choose_language( 'de' );
		$this->import( 'tour', 'T-1', 0, array(), array( 'team_members' => array( (string) $team['en'] ) ) );
		$this->assertEquals( $team['de'], get_post_meta( $this->posts( 'tour' )['T-1']['de'], 'team_to_tour', true ) );
	}

	public function test_all_languages_falls_back_to_the_default_with_a_message() {
		ob_start();
		WPML_Compat::render_notice();
		$this->assertStringContainsString( 'Imports go into English', ob_get_clean() );

		$this->choose_language( 'all' );
		$this->import( 'accommodation', '500' );
		$this->assertSame( array( 'en' ), array_keys( $this->posts( 'accommodation' )['500'] ) );
		ob_start();
		WPML_Compat::render_notice();
		$this->assertStringContainsString( 'default language, English', ob_get_clean() );
	}

	public function test_the_language_is_restored_after_an_error() {
		try {
			WPML_Compat::run_in_language(
				0,
				function () {
					throw new RuntimeException( 'Failed' );
				}
			);
		} catch ( RuntimeException $e ) {
			$this->assertSame( array( 'en' ), $GLOBALS['wetu_test_wpml']['languages'] );
		}
	}
}
