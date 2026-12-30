<?php
/**
 * Tests for the 1.5.5 batch-2 fixes.
 *
 * @package LSX_WETU_Importer
 */

if ( ! class_exists( 'LSX_WETU_Importer_Tours' ) ) {
	require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-tours.php';
}
if ( ! class_exists( 'WETU_Automation' ) ) {
	require_once dirname( __DIR__ ) . '/classes/class-wetu-automation.php';
}

class Test_Batch2_Tour extends LSX_WETU_Importer_Tours {
	public function __construct() {}
}

class Test_Batch2 extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		wetu_test_reset_store();
		$_REQUEST = array();
	}

	/**
	 * B4: a remote date older than the local copy is stale and should be skipped.
	 */
	public function test_b4_remote_older_date_is_stale() {
		$reflection = new ReflectionClass( 'lsx\\wetu_importer\\classes\\WETU_Automation' );
		$automation = $reflection->newInstanceWithoutConstructor();

		$this->assertTrue( $automation->is_remote_older_or_same( '2026-06-10 10:00:00', '2026-06-01 10:00:00' ) );
		$this->assertTrue( $automation->is_remote_older_or_same( 2000, 1000 ) );
		$this->assertTrue( $automation->is_remote_older_or_same( 2000, 2000 ), 'Same timestamp is stale.' );
	}

	/**
	 * B5: a remote date newer than the local copy is not stale and should import.
	 */
	public function test_b5_remote_newer_date_is_not_stale() {
		$reflection = new ReflectionClass( 'lsx\\wetu_importer\\classes\\WETU_Automation' );
		$automation = $reflection->newInstanceWithoutConstructor();

		$this->assertFalse( $automation->is_remote_older_or_same( '2026-06-01 10:00:00', '2026-06-10 10:00:00' ) );
		$this->assertFalse( $automation->is_remote_older_or_same( 1000, 2000 ) );
		$this->assertFalse( $automation->is_remote_older_or_same( '', '2026-06-10 10:00:00' ) );
		$this->assertFalse( $automation->is_remote_older_or_same( '2026-06-10 10:00:00', '' ) );
	}

	/**
	 * B6: an empty team-member array must not wipe existing team assignments.
	 */
	public function test_b6_set_team_member_empty_array_keeps_existing_meta() {
		$importer           = new LSX_WETU_Importer();
		$importer->tab_slug = 'tour';
		$id                 = wetu_test_insert_post( 'tour' );
		add_post_meta( $id, 'team_to_tour', 11 );
		add_post_meta( $id, 'team_to_tour', 22 );

		$importer->set_team_member( $id, array() );

		$this->assertSame( array( '11', '22' ), get_post_meta( $id, 'team_to_tour' ) );
	}

	/**
	 * B18: next schedule timestamp uses 01:00 in the site's time zone.
	 */
	public function test_b18_next_schedule_timestamp_uses_site_timezone() {
		if ( ! function_exists( 'wp_timezone' ) ) {
			function wp_timezone() {
				return new DateTimeZone( 'Africa/Johannesburg' );
			}
		}

		$reflection = new ReflectionClass( 'lsx\\wetu_importer\\classes\\WETU_Automation' );
		$automation = $reflection->newInstanceWithoutConstructor();
		$method     = $reflection->getMethod( 'get_next_schedule_timestamp' );
		$method->setAccessible( true );

		$timestamp = $method->invoke( $automation, 'daily' );
		$local     = new DateTimeImmutable( '@' . $timestamp );
		$local     = $local->setTimezone( wp_timezone() );

		$this->assertSame( 1, (int) $local->format( 'H' ) );
		$this->assertSame( 0, (int) $local->format( 'i' ) );
	}

	/**
	 * S1: the shared status rule keeps editor/imported states and publishes the rest.
	 */
	public function test_s1_import_post_status_rule() {
		$importer = new LSX_WETU_Importer();

		$this->assertSame( 'publish', $importer->get_import_post_status( 0 ), 'New posts publish.' );

		$imported_draft = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $imported_draft ]['post_status'] = 'draft';
		update_post_meta( $imported_draft, 'lsx_wetu_modified_date', '2026-01-01' );
		$this->assertSame( 'draft', $importer->get_import_post_status( $imported_draft ), 'Imported draft stays draft.' );

		$placeholder = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $placeholder ]['post_status'] = 'draft';
		$this->assertSame( 'publish', $importer->get_import_post_status( $placeholder ), 'Placeholder draft is published.' );

		$private = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $private ]['post_status'] = 'private';
		update_post_meta( $private, 'lsx_wetu_modified_date', '2026-01-01' );
		$this->assertSame( 'private', $importer->get_import_post_status( $private ), 'Private stays private.' );

		$trash = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $trash ]['post_status'] = 'trash';
		update_post_meta( $trash, 'lsx_wetu_modified_date', '2026-01-01' );
		$this->assertSame( 'publish', $importer->get_import_post_status( $trash ), 'Trash is republished.' );
	}

	/**
	 * S2: the term-thumbnail nonce is present during term creation and restored after.
	 */
	public function test_s2_nonce_present_during_term_creation_and_restored_after() {
		$importer                            = new LSX_WETU_Importer();
		$_REQUEST['lsx_to_term_thumbnail_nonce'] = 'original-nonce';

		$term = $importer->insert_term_with_nonce( 'Safari Lodge', 'accommodation-type' );

		$this->assertIsArray( $term );
		$this->assertSame( 'nonce-lsx_to_save_term_thumbnail', $GLOBALS['wetu_test_store']['last_term_nonce'] );
		$this->assertSame( 'original-nonce', $_REQUEST['lsx_to_term_thumbnail_nonce'] );

		unset( $_REQUEST['lsx_to_term_thumbnail_nonce'] );
		$importer->insert_term_with_nonce( 'Tented Camp', 'accommodation-type' );
		$this->assertArrayNotHasKey( 'lsx_to_term_thumbnail_nonce', $_REQUEST );
	}

	/**
	 * P2: missing tags must not trigger a warning and must not create terms.
	 */
	public function test_p2_set_travel_styles_handles_missing_tags() {
		$importer = new Test_Batch2_Tour();
		$id       = wetu_test_insert_post( 'tour' );

		$importer->set_travel_styles( $id, array( 'name' => 'No tags here' ) );

		$this->assertSame( array(), wp_get_object_terms( $id, 'travel-style' ) );
	}

	/**
	 * Point 3: when saved itinerary titles have no digits, fall back to the 1-based position.
	 */
	public function test_point3_find_itinerary_day_uses_position_when_saved_title_has_no_digits() {
		$importer = new Test_Batch2_Tour();
		$method   = new \ReflectionMethod( $importer, 'find_itinerary_day' );
		$method->setAccessible( true );

		$days = array(
			1 => array( 'title' => 'Arrival in Cape Town' ),
			2 => array( 'title' => 'Safari time' ),
		);

		$this->assertSame( 1, $method->invoke( $importer, $days, 'Day 1', 1 ) );
		$this->assertSame( 2, $method->invoke( $importer, $days, 'Day 2', 2 ) );
	}

	/**
	 * Point 3: when titles already match by number, keep the existing behaviour.
	 */
	public function test_point3_find_itinerary_day_keeps_numeric_match_behaviour() {
		$importer = new Test_Batch2_Tour();
		$method   = new \ReflectionMethod( $importer, 'find_itinerary_day' );
		$method->setAccessible( true );

		$days = array(
			1 => array( 'title' => 'Day 1' ),
			2 => array( 'title' => 'Day 2' ),
		);

		$this->assertSame( 2, $method->invoke( $importer, $days, 'Day 2', 1 ), 'Exact numeric match still wins.' );
		$this->assertSame( 0, $method->invoke( $importer, $days, 'Day 9', 1 ), 'No match and saved title at position has digits: no position fallback.' );
	}

	/**
	 * Point 1: a first-time pin sync must not write lsx_wetu_modified_date before import,
	 * or a draft placeholder stays draft.
	 */
	public function test_point1_pin_sync_writes_modified_date_only_after_successful_import() {
		$reflection = new ReflectionClass( 'lsx\\wetu_importer\\classes\\WETU_Automation' );
		$automation = $reflection->newInstanceWithoutConstructor();

		$id = wetu_test_insert_post( 'accommodation' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = 'draft';
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title']  = 'WETU-123';
		update_post_meta( $id, 'lsx_wetu_id', 'WETU-123' );
		// No lsx_wetu_modified_date: this is a first-time placeholder.

		$GLOBALS['wetu_test_store']['wetu_options']            = array( 'api_key' => 'test-key' );
		$GLOBALS['wetu_test_store']['has_thumbnail'][ $id ]     = true;
		update_post_meta( $id, 'gallery', array( 999 => 'https://example.test/999.jpg' ) );

		$pin = array(
			array(
				'name'          => 'Test Lodge',
				'last_modified' => '2026-06-10 10:00:00',
				'map_object_id' => 1,
				'content'       => array(),
				'position'      => array(),
				'features'      => array(),
			),
		);
		$GLOBALS['wetu_test_store']['remote_get_response'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( $pin ),
		);

		$automation->pins_sync_action( $id );

		$this->assertSame( 'publish', get_post_status( $id ), 'A draft placeholder should be published on first successful import.' );
		$this->assertNotSame( '', get_post_meta( $id, 'lsx_wetu_modified_date', true ), 'Modified date should be saved after a successful import.' );
	}
}
