<?php
/**
 * Records the settings screen's controls, labels and help text, and what it saves.
 *
 * @package LSX_WETU_Importer
 */

class Test_Settings_Screen extends PHPUnit\Framework\TestCase {

	/** Every checkbox on the settings screen. */
	const CHECKBOXES = array(
		'disable_tour_title',
		'disable_tour_descriptions',
		'disable_tour_tags',
		'enable_tour_ref_column',
		'enable_tour_featured_random',
		'disable_accommodation_title',
		'disable_accommodation_descriptions',
		'disable_accommodation_filtering',
		'disable_accommodation_excerpts',
		'disable_destination_title',
		'disable_destination_descriptions',
		'disable_destination_image_featured',
		'disable_destination_image_banner',
		'image_replacing',
		'image_scaling',
		'sync_enabled',
		'accommodation_images_cron',
		'accommodation_images_cron_featured',
	);

	/** @var LSX_WETU_Importer_Settings */
	private $settings;

	protected function setUp(): void {
		wetu_test_reset_store();
		$this->settings = new LSX_WETU_Importer_Settings();
		$_POST          = array();
	}

	protected function tearDown(): void {
		$_POST = array();
	}

	/**
	 * The names of the ticked boxes on the screen.
	 *
	 * @return string[]
	 */
	private function ticked() {
		$ticked = array();
		foreach ( wetu_test_list_printed_elements( array( $this->settings, 'display_page' ) ) as $line ) {
			if ( false !== strpos( $line, 'type="checkbox"' ) && false !== strpos( $line, ' checked ' ) ) {
				preg_match( '/name="([^"]+)"/', $line, $matches );
				$ticked[] = $matches[1];
			}
		}
		return $ticked;
	}

	public function test_screen_shows_the_recorded_controls() {
		$actual = wetu_test_list_printed_elements( array( $this->settings, 'display_page' ) );

		$this->assertCount( count( self::CHECKBOXES ) + 1, preg_grep( '/type="checkbox"/', $actual ) );
		wetu_test_assert_baseline( 'settings-screen', $actual );
	}

	public function test_boxes_show_their_saved_values() {
		$this->assertSame( array( 'image_replacing', 'image_scaling' ), $this->ticked(), 'Never saved: the defaults' );

		update_option( 'lsx_wetu_importer_settings', array_fill_keys( self::CHECKBOXES, 'on' ) );
		$this->assertSame( self::CHECKBOXES, $this->ticked(), 'All on' );

		update_option( 'lsx_wetu_importer_settings', array_fill_keys( self::CHECKBOXES, '' ) );
		$this->assertSame( array(), $this->ticked(), 'All off' );

		foreach ( self::CHECKBOXES as $key ) {
			update_option( 'lsx_wetu_importer_settings', array( $key => 'on' ) + array_fill_keys( self::CHECKBOXES, '' ) );
			$this->assertSame( array( $key ), $this->ticked() );
		}
	}

	public function test_saving_stores_every_setting() {
		$nonce = array( 'lsx_wetu_importer_save_options' => 'nonce-lsx_wetu_importer_save' );
		$keys  = array_keys( $this->settings->defaults );

		$release_defaults = array(
			'image_limit'   => '12',
			'width'         => '1200',
			'height'        => '800',
			'scaling'       => 'raw',
			'cron_schedule' => 'daily',
		);

		$_POST = $nonce;
		$this->settings->save_options();
		$this->assertSame(
			array_replace( array_fill_keys( $keys, '' ), $release_defaults ),
			get_option( 'lsx_wetu_importer_settings' ),
			'All off'
		);

		$_POST = $nonce + array_fill_keys( self::CHECKBOXES, 'on' );
		$this->settings->save_options();
		$this->assertEquals(
			array_fill_keys( self::CHECKBOXES, 'on' ) + array_replace( array_fill_keys( $keys, '' ), $release_defaults ),
			get_option( 'lsx_wetu_importer_settings' ),
			'All on'
		);
	}

	public function test_nothing_is_saved_for_a_user_who_may_not_change_settings() {
		$GLOBALS['wetu_test_capabilities'] = array( 'import' );

		$_POST = array( 'lsx_wetu_importer_save_options' => 'nonce-lsx_wetu_importer_save', 'api_key' => 'x' );
		try {
			$this->settings->save_options();
			$this->fail( 'The request was not stopped.' );
		} catch ( WETU_Test_Died $died ) {
			$this->assertSame( 403, $died->getCode() );
		}
		$this->assertFalse( get_option( 'lsx_wetu_importer_settings' ) );
	}

	public function test_nothing_is_saved_without_a_valid_nonce() {
		$_POST = array( 'lsx_wetu_importer_save_options' => 'wrong', 'api_key' => 'x' );
		$this->settings->save_options();
		$this->assertFalse( get_option( 'lsx_wetu_importer_settings' ) );
	}
}
