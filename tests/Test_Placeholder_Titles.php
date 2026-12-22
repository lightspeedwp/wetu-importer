<?php
/**
 * Tests for TO-210 fix b: the scheduled job that gives a tour-created
 * accommodation or destination its real Wetu name.
 *
 * @package LSX_WETU_Importer
 */

use lsx\wetu_importer\classes\WETU_Placeholder_Titles;

class Test_Placeholder_Titles extends PHPUnit\Framework\TestCase {

	protected function setUp(): void {
		wetu_test_reset_store();
		add_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'test-key' ) );
	}

	private function post( $type, $title, $wetu_id = '150569' ) {
		$id = wetu_test_insert_post( $type );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title'] = $title;
		add_post_meta( $id, 'lsx_wetu_id', $wetu_id );
		return $id;
	}

	private function wetu_returns( $body, $code = 200 ) {
		$GLOBALS['wetu_test_http'] = array(
			'response' => array( 'code' => $code ),
			'body'     => is_string( $body ) ? $body : json_encode( $body ),
		);
	}

	private function title( $id ) {
		return get_post_field( 'post_title', $id );
	}

	public function test_is_placeholder() {
		$this->assertTrue( WETU_Placeholder_Titles::is_placeholder( '150569', '150569' ) );
		$this->assertTrue( WETU_Placeholder_Titles::is_placeholder( ' 150569 ', 150569 ) );
		$this->assertTrue( WETU_Placeholder_Titles::is_placeholder( '', '150569' ) );
		$this->assertFalse( WETU_Placeholder_Titles::is_placeholder( '1920', '150569' ) );
		$this->assertFalse( WETU_Placeholder_Titles::is_placeholder( 'Our Lodge', '150569' ) );
	}

	public function test_schedule_queues_one_job_a_few_seconds_later() {
		$before = time();
		$this->assertTrue( WETU_Placeholder_Titles::schedule( 7 ) );
		$this->assertFalse( WETU_Placeholder_Titles::schedule( 7 ), 'A second call must not queue a duplicate.' );

		$this->assertCount( 1, $GLOBALS['wetu_test_actions'] );
		$job = $GLOBALS['wetu_test_actions'][0];
		$this->assertSame( WETU_Placeholder_Titles::HOOK, $job['hook'] );
		$this->assertSame( array( 7, 1 ), $job['args'] );
		$this->assertSame( 'lsx_wetu_titles', $job['group'] );
		$this->assertGreaterThanOrEqual( $before + WETU_Placeholder_Titles::DELAY, $job['timestamp'] );
	}

	public function test_accommodation_placeholder_is_renamed() {
		$id = $this->post( 'accommodation', '150569' );
		$this->wetu_returns( array( array( 'name' => 'Singita Lebombo Lodge' ) ) );

		$this->assertSame( 'renamed', WETU_Placeholder_Titles::run( $id ) );
		$this->assertSame( 'Singita Lebombo Lodge', $this->title( $id ) );
		$this->assertStringContainsString( '/Pins/test-key/Get?ids=150569', $GLOBALS['wetu_test_http_urls'][0] );
	}

	public function test_destination_placeholder_is_renamed() {
		$id = $this->post( 'destination', '4412' , '4412' );
		$this->wetu_returns( array( array( 'name' => 'Kruger National Park' ) ) );

		$this->assertSame( 'renamed', WETU_Placeholder_Titles::run( $id ) );
		$this->assertSame( 'Kruger National Park', $this->title( $id ) );
	}

	public function test_a_title_set_before_the_job_runs_is_kept() {
		$id = $this->post( 'accommodation', 'Renamed By An Editor' );
		$this->wetu_returns( array( array( 'name' => 'Wetu Name' ) ) );

		$this->assertSame( 'skipped', WETU_Placeholder_Titles::run( $id ) );
		$this->assertSame( 'Renamed By An Editor', $this->title( $id ) );
		$this->assertSame( array(), $GLOBALS['wetu_test_http_urls'], 'No request when there is nothing to fix.' );
	}

	public function test_a_title_saved_during_the_request_is_kept() {
		$id = $this->post( 'accommodation', '150569' );

		$GLOBALS['wetu_test_http'] = function () use ( $id ) {
			// The editor's save happens in another process, so this one still has the old post cached.
			$GLOBALS['wetu_test_post_cache'][ $id ] = $GLOBALS['wetu_test_store']['posts'][ $id ];
			$GLOBALS['wetu_test_store']['posts'][ $id ]['post_title'] = 'Renamed By An Editor';
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode( array( array( 'name' => 'Wetu Name' ) ) ),
			);
		};

		$this->assertSame( 'skipped', WETU_Placeholder_Titles::run( $id ) );
		$this->assertSame( 'Renamed By An Editor', $this->title( $id ) );
	}

	public function test_other_post_types_are_never_renamed() {
		$id = $this->post( 'tour', '150569' );
		$this->wetu_returns( array( array( 'name' => 'Wetu Name' ) ) );

		$this->assertSame( 'skipped', WETU_Placeholder_Titles::run( $id ) );
		$this->assertSame( '150569', $this->title( $id ) );
	}

	public function test_a_failed_request_is_retried_then_given_up() {
		$id = $this->post( 'accommodation', '150569' );
		$this->wetu_returns( 'Server error', 500 );

		$this->assertSame( 'retry', WETU_Placeholder_Titles::run( $id, 1 ) );
		$this->assertSame( array( $id, 2 ), end( $GLOBALS['wetu_test_actions'] )['args'] );
		$this->assertSame( 'retry', WETU_Placeholder_Titles::run( $id, 2 ) );
		$this->assertSame( 'failed', WETU_Placeholder_Titles::run( $id, WETU_Placeholder_Titles::MAX_ATTEMPTS ) );
		$this->assertCount( 2, $GLOBALS['wetu_test_actions'] );
		$this->assertSame( '150569', $this->title( $id ) );
	}

	public function test_a_failed_save_is_retried_then_given_up() {
		$id = $this->post( 'accommodation', '150569' );
		$this->wetu_returns( array( array( 'name' => 'Wetu Name' ) ) );
		$GLOBALS['wetu_test_update_fails'] = true;

		$this->assertSame( 'retry', WETU_Placeholder_Titles::run( $id, 1 ) );
		$this->assertSame( array( $id, 2 ), $GLOBALS['wetu_test_actions'][0]['args'] );
		$this->assertSame( 'failed', WETU_Placeholder_Titles::run( $id, WETU_Placeholder_Titles::MAX_ATTEMPTS ) );
	}

	public function test_a_backslash_or_quote_in_the_name_is_kept() {
		$id = $this->post( 'accommodation', '150569' );
		$this->wetu_returns( array( array( 'name' => "Lion\\'s \"Head\"" ) ) );

		$this->assertSame( 'renamed', WETU_Placeholder_Titles::run( $id ) );
		$this->assertSame( "Lion\\'s \"Head\"", $this->title( $id ) );
	}

	public function test_fill_only_replaces_a_placeholder() {
		$placeholder = $this->post( 'accommodation', '150569' );
		$named       = $this->post( 'accommodation', 'Our Lodge' );

		$this->assertSame( 'skipped', WETU_Placeholder_Titles::fill( $placeholder, ' ' ) );
		$this->assertSame( 'renamed', WETU_Placeholder_Titles::fill( $placeholder, 'Wetu Name' ) );
		$this->assertSame( 'skipped', WETU_Placeholder_Titles::fill( $named, 'Wetu Name' ) );
		$this->assertSame( 'Our Lodge', $this->title( $named ) );
	}

	public function test_a_wetu_error_or_missing_name_changes_nothing() {
		$id = $this->post( 'accommodation', '150569' );

		$this->wetu_returns( array( 'error' => 'Invalid key' ) );
		$this->assertSame( 'retry', WETU_Placeholder_Titles::run( $id ) );

		$this->wetu_returns( array( array( 'name' => '' ) ) );
		$this->assertSame( 'failed', WETU_Placeholder_Titles::run( $id, WETU_Placeholder_Titles::MAX_ATTEMPTS ) );
		$this->assertSame( '150569', $this->title( $id ) );
	}

	public function test_no_api_key_means_no_request() {
		delete_option( 'lsx_wetu_importer_settings' );
		$id = $this->post( 'accommodation', '150569' );

		$this->assertSame( 'retry', WETU_Placeholder_Titles::run( $id ) );
		$this->assertSame( array(), $GLOBALS['wetu_test_http_urls'] );
	}

	public function test_placeholders_only_keeps_placeholder_rows_once() {
		$rows = array(
			array( 'ID' => '10', 'post_title' => '150569', 'wetu_id' => '150569' ),
			array( 'ID' => '10', 'post_title' => '150569', 'wetu_id' => '150569' ),
			array( 'ID' => '11', 'post_title' => '', 'wetu_id' => '4412' ),
			array( 'ID' => '12', 'post_title' => 'Our Lodge', 'wetu_id' => '777' ),
			array( 'ID' => '13', 'post_title' => '1920', 'wetu_id' => '150570' ),
			array( 'ID' => '14', 'post_title' => '', 'wetu_id' => '' ),
		);

		$this->assertSame( array( 10, 11 ), array_column( WETU_Placeholder_Titles::placeholders_only( $rows ), 'ID' ) );
	}

	public function test_schedule_many_spaces_jobs_out_and_skips_queued_posts() {
		WETU_Placeholder_Titles::schedule( 21 );
		$before = time();

		$this->assertSame( 2, WETU_Placeholder_Titles::schedule_many( array( 20, 21, 22 ) ) );
		$this->assertCount( 3, $GLOBALS['wetu_test_actions'] );

		$times = array_column( array_slice( $GLOBALS['wetu_test_actions'], 1 ), 'timestamp' );
		$this->assertGreaterThanOrEqual( $before + WETU_Placeholder_Titles::DELAY, $times[0] );
		$this->assertGreaterThanOrEqual( 4, $times[1] - $times[0], 'Post 22 is third in line, so it runs 4 seconds after post 20.' );
	}
}
