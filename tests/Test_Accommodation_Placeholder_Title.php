<?php
/**
 * Regression tests for TO-210: an accommodation the tour importer created with
 * its Wetu ID as the title must get its real name on the next sync, even with
 * "Enable Custom Titles" on.
 *
 * @package LSX_WETU_Importer
 */

class Test_Accommodation_Placeholder_Title extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		wetu_test_reset_store();
	}

	private function importer( $custom_titles ) {
		$reflection = new ReflectionClass( 'LSX_WETU_Importer_Accommodation' );
		$importer   = $reflection->newInstanceWithoutConstructor();
		$importer->options = array( 'disable_accommodation_title' => $custom_titles ? 'on' : '' );
		return $importer;
	}

	private function post_titled( $title ) {
		$id = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title'] = $title;
		return $id;
	}

	public function test_custom_titles_off_always_imports_the_title() {
		$this->assertTrue( $this->importer( false )->should_import_title( $this->post_titled( 'Our Lodge' ), '150569' ) );
	}

	public function test_a_custom_title_is_kept() {
		$this->assertFalse( $this->importer( true )->should_import_title( $this->post_titled( 'Our Lodge' ), '150569' ) );
	}

	public function test_a_wetu_id_placeholder_is_replaced() {
		$this->assertTrue( $this->importer( true )->should_import_title( $this->post_titled( '150569' ), '150569' ) );
	}

	public function test_a_placeholder_with_spaces_is_replaced() {
		$this->assertTrue( $this->importer( true )->should_import_title( $this->post_titled( ' 150569 ' ), 150569 ) );
	}

	public function test_an_empty_title_is_replaced() {
		$this->assertTrue( $this->importer( true )->should_import_title( $this->post_titled( '' ), '150569' ) );
	}

	public function test_a_numeric_title_that_is_not_its_wetu_id_is_kept() {
		$this->assertFalse( $this->importer( true )->should_import_title( $this->post_titled( '1920' ), '150569' ) );
	}

	public function test_ticking_title_overrides_custom_titles() {
		$this->assertTrue( $this->importer( true )->should_import_title( $this->post_titled( 'Our Lodge' ), '150569', array( 'title' ) ) );
	}

	public function test_saved_settings_win_over_legacy_settings() {
		$saved = array( 'api_key' => 'k' );
		$this->assertSame( $saved, lsx_wetu_merge_legacy_options( $saved, array( 'disable_accommodation_title' => 'on' ) ) );
	}

	public function test_legacy_settings_are_used_when_nothing_is_saved() {
		$legacy = array( 'disable_accommodation_title' => 'on' );
		$this->assertSame( $legacy, lsx_wetu_merge_legacy_options( false, $legacy ) );
	}

	public function test_saved_settings_survive_an_empty_legacy_entry() {
		$saved = array( 'api_key' => 'k' );
		$this->assertSame( $saved, lsx_wetu_merge_legacy_options( $saved, '' ) );
	}
}
