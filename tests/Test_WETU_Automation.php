<?php
/**
 * Tests for the automatic WETU sync automation fixes (M8).
 *
 * @package lsx\wetu_importer\classes
 */

use lsx\wetu_importer\classes\WETU_Automation;
use lsx\wetu_importer\classes\WETU_Sync_Rules;

require_once dirname( __DIR__ ) . '/classes/class-wetu-sync-rules.php';
require_once dirname( __DIR__ ) . '/classes/class-wetu-automation.php';

class Test_WETU_Automation extends PHPUnit\Framework\TestCase {

	/**
	 * Sets up the fake store before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		wetu_test_reset_store();
	}

	/**
	 * A minimal WETU itinerary payload for a tour import.
	 *
	 * @return array<string, mixed>
	 */
	private function itinerary() {
		return array(
			'name'          => 'Safari Tour',
			'last_modified' => '2026-12-01T10:00:00Z',
			'legs'          => array(),
		);
	}

	/**
	 * Draft removed tour marks it as sync drafted.
	 *
	 * @return void
	 */
	public function test_draft_removed_tour_marks_it_as_sync_drafted() {
		$id = wetu_test_insert_post( 'tour' );
		update_post_meta( $id, 'lsx_wetu_id', 'WETU-1' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = 'publish';

		$automation = WETU_Automation::get_instance();
		$automation->draft_removed_tour( $id );

		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertSame( 1, (int) get_post_meta( $id, WETU_Automation::META_SYNC_DRAFTED, true ) );
		$this->assertSame( WETU_Sync_Rules::STATUS_REMOVED, get_post_meta( $id, WETU_Automation::META_STATUS, true ) );
	}

	/**
	 * Sync drafted tour is republished after a successful import.
	 *
	 * @return void
	 */
	public function test_sync_drafted_tour_is_republished_after_a_successful_import() {
		$id = wetu_test_insert_post( 'tour' );
		update_post_meta( $id, 'lsx_wetu_id', 'WETU-1' );
		update_post_meta( $id, 'lsx_wetu_modified_date', '2026-01-01' );
		update_post_meta( $id, WETU_Automation::META_SYNC_DRAFTED, 1 );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = 'draft';

		$GLOBALS['wetu_test_http'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( $this->itinerary() ),
		);

		$automation = WETU_Automation::get_instance();
		$result     = $automation->import_tour( 'WETU-1', $id, array() );

		$this->assertSame( $id, $result );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( '', get_post_meta( $id, WETU_Automation::META_SYNC_DRAFTED, true ) );
		$this->assertSame( WETU_Sync_Rules::STATUS_OK, get_post_meta( $id, WETU_Automation::META_STATUS, true ) );
	}

	/**
	 * Editor chosen draft stays draft on import.
	 *
	 * @return void
	 */
	public function test_editor_chosen_draft_stays_draft_on_import() {
		$id = wetu_test_insert_post( 'tour' );
		update_post_meta( $id, 'lsx_wetu_id', 'WETU-1' );
		update_post_meta( $id, 'lsx_wetu_modified_date', '2026-01-01' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = 'draft';

		$GLOBALS['wetu_test_http'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( $this->itinerary() ),
		);

		$automation = WETU_Automation::get_instance();
		$result     = $automation->import_tour( 'WETU-1', $id, array() );

		$this->assertSame( $id, $result );
		$this->assertSame( 'draft', get_post_status( $id ) );
	}

	/**
	 * Get pin returns error without api key and does not request.
	 *
	 * @return void
	 */
	public function test_get_pin_returns_error_without_api_key_and_does_not_request() {
		update_option( 'lsx_wetu_importer_settings', array() );
		$GLOBALS['wetu_test_http_urls'] = array();

		$automation = WETU_Automation::get_instance();
		$result     = $automation->get_pin( 'PIN-1' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'lsx_wetu_no_api_key', $result->code );
		$this->assertSame( array(), $GLOBALS['wetu_test_http_urls'] );
	}

	/**
	 * Get pin accepts a single pin object.
	 *
	 * @return void
	 */
	public function test_get_pin_accepts_a_single_pin_object() {
		update_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'KEY' ) );
		$GLOBALS['wetu_test_http'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'name'          => 'Lodge',
					'last_modified' => '2026-12-01T10:00:00Z',
					'content'       => array( 'general_description' => 'A lodge.' ),
				)
			),
		);

		$automation = WETU_Automation::get_instance();
		$result     = $automation->get_pin( 'PIN-1' );

		$this->assertIsArray( $result );
		$this->assertSame( 'Lodge', $result[0]['name'] );
	}

	/**
	 * Get pin accepts a list of pins.
	 *
	 * @return void
	 */
	public function test_get_pin_accepts_a_list_of_pins() {
		update_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'KEY' ) );
		$GLOBALS['wetu_test_http'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					array(
						'name'          => 'Lodge',
						'last_modified' => '2026-12-01T10:00:00Z',
					),
				)
			),
		);

		$automation = WETU_Automation::get_instance();
		$result     = $automation->get_pin( 'PIN-1' );

		$this->assertIsArray( $result );
		$this->assertSame( 'Lodge', $result[0]['name'] );
	}

	/**
	 * Get pin rejects error or unrecognised single object.
	 *
	 * @return void
	 */
	public function test_get_pin_rejects_error_or_unrecognised_single_object() {
		update_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'KEY' ) );
		$automation = WETU_Automation::get_instance();

		$GLOBALS['wetu_test_http'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( array( 'error' => 'No pin' ) ),
		);
		$result = $automation->get_pin( 'PIN-1' );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'lsx_wetu_get_failed', $result->code );

		$GLOBALS['wetu_test_http'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( array( 'foo' => 'bar' ) ),
		);
		$result = $automation->get_pin( 'PIN-2' );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'lsx_wetu_get_failed', $result->code );
	}

	/**
	 * Get pin rejects single object with only identifier or last modified.
	 *
	 * @return void
	 */
	public function test_get_pin_rejects_single_object_with_only_identifier_or_last_modified() {
		update_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'KEY' ) );
		$automation = WETU_Automation::get_instance();

		$GLOBALS['wetu_test_http'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode(
				array(
					'identifier'    => 'PIN-1',
					'last_modified' => '2026-12-01T10:00:00Z',
				)
			),
		);
		$result = $automation->get_pin( 'PIN-1' );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'lsx_wetu_get_failed', $result->code );
	}

	/**
	 * Failed sync error redacts request url.
	 *
	 * @return void
	 */
	public function test_failed_sync_error_redacts_request_url() {
		$id = wetu_test_insert_post( 'tour' );

		$automation = WETU_Automation::get_instance();
		$automation->set_status( $id, WETU_Sync_Rules::STATUS_FAILED, 'Failed https://wetu.com/API/Itinerary/SECRET123/Get?id=1 timeout' );

		$this->assertSame( 'Failed [url removed] timeout', get_post_meta( $id, WETU_Automation::META_ERROR, true ) );
	}

	/**
	 * Failed new tour error redacts request url.
	 *
	 * @return void
	 */
	public function test_failed_new_tour_error_redacts_request_url() {
		update_option( WETU_Automation::FAILED_NEW_OPTION, array() );
		$GLOBALS['wetu_test_http'] = new WP_Error( 'http', 'Timeout at https://wetu.com/API/Itinerary/SECRET123/Get?id=1' );

		$automation = WETU_Automation::get_instance();
		$automation->import_tour( 'WETU-NEW', 0, array() );

		$failed = get_option( WETU_Automation::FAILED_NEW_OPTION, array() );
		$this->assertArrayHasKey( 'WETU-NEW', $failed );
		$this->assertStringNotContainsString( 'SECRET123', $failed['WETU-NEW']['error'] );
		$this->assertStringContainsString( '[url removed]', $failed['WETU-NEW']['error'] );
	}

	/**
	 * Clear sync drafted marker removes marker only when status changes.
	 *
	 * @return void
	 */
	public function test_clear_sync_drafted_marker_removes_marker_only_when_status_changes() {
		$id = wetu_test_insert_post( 'tour' );
		update_post_meta( $id, WETU_Automation::META_SYNC_DRAFTED, 1 );
		$post       = (object) array( 'ID' => $id );
		$automation = WETU_Automation::get_instance();

		$automation->clear_sync_drafted_marker( 'draft', 'draft', $post );
		$this->assertSame( 1, (int) get_post_meta( $id, WETU_Automation::META_SYNC_DRAFTED, true ) );

		$automation->clear_sync_drafted_marker( 'publish', 'draft', $post );
		$this->assertSame( '', get_post_meta( $id, WETU_Automation::META_SYNC_DRAFTED, true ) );
	}

	/**
	 * Legacy removed drafts without the marker are marked before queueing overwrites status.
	 *
	 * @return void
	 */
	public function test_enqueue_tour_sync_marks_legacy_removed_draft_as_sync_drafted() {
		$id = wetu_test_insert_post( 'tour' );
		update_post_meta( $id, 'lsx_wetu_id', 'WETU-1' );
		update_post_meta( $id, WETU_Automation::META_STATUS, WETU_Sync_Rules::STATUS_REMOVED );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = 'draft';

		$automation = WETU_Automation::get_instance();
		$automation->enqueue_tour_sync( $id );

		$this->assertSame( 1, (int) get_post_meta( $id, WETU_Automation::META_SYNC_DRAFTED, true ) );
		$this->assertSame( WETU_Sync_Rules::STATUS_QUEUED, get_post_meta( $id, WETU_Automation::META_STATUS, true ) );
	}

	/**
	 * Unmarked editor drafts are not marked as sync-drafted when queued.
	 *
	 * @return void
	 */
	public function test_enqueue_tour_sync_does_not_mark_unmarked_editor_draft() {
		$id = wetu_test_insert_post( 'tour' );
		update_post_meta( $id, 'lsx_wetu_id', 'WETU-2' );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] = 'draft';

		$automation = WETU_Automation::get_instance();
		$automation->enqueue_tour_sync( $id );

		$this->assertSame( '', get_post_meta( $id, WETU_Automation::META_SYNC_DRAFTED, true ) );
		$this->assertSame( WETU_Sync_Rules::STATUS_QUEUED, get_post_meta( $id, WETU_Automation::META_STATUS, true ) );
	}
}
