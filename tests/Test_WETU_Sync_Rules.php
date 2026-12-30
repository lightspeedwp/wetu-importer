<?php
/**
 * Tests for the automatic WETU sync rules (TSP-33): sync tags, the sync hour,
 * the schedule, change detection, and which tours to sync, create or draft.
 *
 * @package lsx\wetu_importer\classes
 */

use lsx\wetu_importer\classes\WETU_Sync_Rules;

require_once dirname( __DIR__ ) . '/classes/class-wetu-sync-rules.php';

class Test_WETU_Sync_Rules extends PHPUnit\Framework\TestCase {

	/**
	 * A site tour row as WETU_Automation::get_site_tours() builds it.
	 *
	 * @param int    $id          Tour ID.
	 * @param string $wetu_id     WETU ID.
	 * @param string $post_status Post status.
	 * @param mixed  $modified    Stored lsx_wetu_modified_date.
	 * @param string $sync_status Stored sync status.
	 * @return array<string, mixed>
	 */
	private function tour( $id, $wetu_id, $post_status = 'publish', $modified = 1700000000, $sync_status = 'ok' ) {
		return array(
			'id'          => $id,
			'wetu_id'     => $wetu_id,
			'post_status' => $post_status,
			'modified'    => $modified,
			'sync_status' => $sync_status,
		);
	}

	public function test_parse_tags_splits_trims_and_dedupes() {
		$this->assertSame( array( 'Website', 'Kilimanjaro' ), WETU_Sync_Rules::parse_tags( ' Website, Kilimanjaro ,, website ' ) );
		$this->assertSame( array(), WETU_Sync_Rules::parse_tags( ' , ' ) );
		$this->assertSame( array(), WETU_Sync_Rules::parse_tags( '' ) );
		$this->assertSame( array(), WETU_Sync_Rules::parse_tags( null ) );
	}

	public function test_sanitize_hour() {
		$this->assertSame( 0, WETU_Sync_Rules::sanitize_hour( '0' ) );
		$this->assertSame( 23, WETU_Sync_Rules::sanitize_hour( '23' ) );
		$this->assertSame( 7, WETU_Sync_Rules::sanitize_hour( 7 ) );
		$this->assertSame( 1, WETU_Sync_Rules::sanitize_hour( '24' ) );
		$this->assertSame( 1, WETU_Sync_Rules::sanitize_hour( '-1' ) );
		$this->assertSame( 1, WETU_Sync_Rules::sanitize_hour( 'abc' ) );
		$this->assertSame( 1, WETU_Sync_Rules::sanitize_hour( '' ) );
	}

	public function test_sanitize_removed_action_defaults_to_draft() {
		$this->assertSame( 'leave', WETU_Sync_Rules::sanitize_removed_action( 'leave' ) );
		$this->assertSame( 'draft', WETU_Sync_Rules::sanitize_removed_action( 'draft' ) );
		$this->assertSame( 'draft', WETU_Sync_Rules::sanitize_removed_action( '' ) );
		$this->assertSame( 'draft', WETU_Sync_Rules::sanitize_removed_action( 'delete' ) );
	}

	public function test_daily_runs_today_when_the_hour_is_still_ahead() {
		$tz  = new DateTimeZone( 'Africa/Johannesburg' );
		$now = new DateTimeImmutable( '2026-12-04 00:30:00', $tz );
		$run = WETU_Sync_Rules::next_run( 'daily', 1, $now );

		$this->assertSame( 'daily', $run['recurrence'] );
		$this->assertSame( '2026-12-04 01:00', ( new DateTimeImmutable( '@' . $run['timestamp'] ) )->setTimezone( $tz )->format( 'Y-m-d H:i' ) );
	}

	public function test_daily_runs_tomorrow_when_the_hour_has_passed() {
		$tz  = new DateTimeZone( 'Africa/Johannesburg' );
		$now = new DateTimeImmutable( '2026-12-04 14:00:00', $tz );
		$run = WETU_Sync_Rules::next_run( 'daily', 3, $now );

		$this->assertSame( '2026-12-05 03:00', ( new DateTimeImmutable( '@' . $run['timestamp'] ) )->setTimezone( $tz )->format( 'Y-m-d H:i' ) );
	}

	public function test_weekly_runs_on_the_chosen_day() {
		$tz = new DateTimeZone( 'Africa/Johannesburg' );
		// 2026-12-04 is a Friday.
		$now = new DateTimeImmutable( '2026-12-04 14:00:00', $tz );

		$monday = WETU_Sync_Rules::next_run( 'weekly-mon', 2, $now );
		$this->assertSame( 'weekly', $monday['recurrence'] );
		$this->assertSame( '2026-12-07 02:00 Mon', ( new DateTimeImmutable( '@' . $monday['timestamp'] ) )->setTimezone( $tz )->format( 'Y-m-d H:i D' ) );

		$later_today = WETU_Sync_Rules::next_run( 'weekly-fri', 20, $now );
		$this->assertSame( '2026-12-04 20:00', ( new DateTimeImmutable( '@' . $later_today['timestamp'] ) )->setTimezone( $tz )->format( 'Y-m-d H:i' ) );

		$next_week = WETU_Sync_Rules::next_run( 'weekly-fri', 9, $now );
		$this->assertSame( '2026-12-11 09:00', ( new DateTimeImmutable( '@' . $next_week['timestamp'] ) )->setTimezone( $tz )->format( 'Y-m-d H:i' ) );
	}

	public function test_unknown_schedule_falls_back_to_daily() {
		$now = new DateTimeImmutable( '2026-12-04 00:00:00', new DateTimeZone( 'UTC' ) );
		$this->assertSame( 'daily', WETU_Sync_Rules::next_run( 'hourly', 1, $now )['recurrence'] );
	}

	public function test_to_timestamp_reads_both_stored_formats() {
		$this->assertSame( 1700000000, WETU_Sync_Rules::to_timestamp( 1700000000 ) );
		$this->assertSame( 1700000000, WETU_Sync_Rules::to_timestamp( '1700000000' ) );
		$this->assertSame( strtotime( '2026-11-30T10:15:00' ), WETU_Sync_Rules::to_timestamp( '2026-11-30T10:15:00' ) );
		$this->assertSame( 0, WETU_Sync_Rules::to_timestamp( '' ) );
		$this->assertSame( 0, WETU_Sync_Rules::to_timestamp( 'not a date' ) );
		$this->assertSame( 0, WETU_Sync_Rules::to_timestamp( null ) );
	}

	public function test_needs_sync() {
		$synced = strtotime( '2026-11-30 10:00:00' );

		$this->assertFalse( WETU_Sync_Rules::needs_sync( $synced, '2026-11-30T10:00:00', 'ok' ), 'Unchanged in WETU.' );
		$this->assertFalse( WETU_Sync_Rules::needs_sync( (string) $synced, '2026-11-29T10:00:00', 'ok' ), 'Older in WETU.' );
		$this->assertTrue( WETU_Sync_Rules::needs_sync( $synced, '2026-12-01T08:00:00', 'ok' ), 'Changed in WETU.' );
		$this->assertTrue( WETU_Sync_Rules::needs_sync( '2026-11-30T10:00:00', '2026-12-01T08:00:00', '' ), 'Old string format.' );
		$this->assertTrue( WETU_Sync_Rules::needs_sync( '', '2026-11-01T08:00:00', '' ), 'Never synced.' );
		$this->assertTrue( WETU_Sync_Rules::needs_sync( $synced, '2026-11-30T10:00:00', 'failed' ), 'Last sync failed.' );
		$this->assertTrue( WETU_Sync_Rules::needs_sync( $synced, '2026-11-30T10:00:00', 'queued' ), 'Queued sync never ran.' );
	}

	public function test_plan_syncs_changed_and_failed_tours_only() {
		$synced = strtotime( '2026-11-30 10:00:00' );
		$plan   = WETU_Sync_Rules::plan(
			array(
				$this->tour( 1, 'AAA', 'publish', $synced ),
				$this->tour( 2, 'BBB', 'publish', $synced ),
				$this->tour( 3, 'CCC', 'publish', $synced, 'failed' ),
			),
			array(
				'AAA' => array( 'last_modified' => '2026-12-01T08:00:00' ),
				'BBB' => array( 'last_modified' => '2026-11-29T08:00:00' ),
				'CCC' => array( 'last_modified' => '2026-11-29T08:00:00' ),
			),
			'draft'
		);

		$this->assertSame( array( 1, 3 ), $plan['sync'] );
		$this->assertSame( array(), $plan['create'] );
		$this->assertSame( array(), $plan['draft'] );
	}

	public function test_plan_creates_new_tagged_tours_and_matches_ids_case_insensitively() {
		$plan = WETU_Sync_Rules::plan(
			array( $this->tour( 1, 'abc-123', 'publish', 0, '' ) ),
			array(
				'ABC-123' => array( 'last_modified' => '2026-12-01T08:00:00' ),
				'NEW-1'   => array( 'last_modified' => '2026-12-01T08:00:00' ),
			),
			'draft'
		);

		$this->assertSame( array( 1 ), $plan['sync'] );
		$this->assertSame( array( 'NEW-1' ), $plan['create'] );
	}

	public function test_plan_drafts_published_tours_no_longer_in_wetu() {
		$tours = array(
			$this->tour( 1, 'AAA' ),
			$this->tour( 2, 'GONE' ),
			$this->tour( 3, 'GONE-DRAFT', 'draft' ),
		);
		$wetu  = array( 'AAA' => array( 'last_modified' => '2020-01-01T00:00:00' ) );

		$this->assertSame( array( 2 ), WETU_Sync_Rules::plan( $tours, $wetu, 'draft' )['draft'] );
		$this->assertSame( array(), WETU_Sync_Rules::plan( $tours, $wetu, 'leave' )['draft'] );
	}

	public function test_plan_marks_tours_without_a_sync_tag_when_they_are_left_alone() {
		$tours = array(
			$this->tour( 1, 'AAA' ),
			$this->tour( 2, 'UNTAGGED' ),
			$this->tour( 3, 'UNTAGGED-DRAFT', 'draft' ),
			$this->tour( 4, 'MARKED', 'publish', 0, 'untagged' ),
			$this->tour( 5, 'DRAFTED', 'draft', 0, 'removed' ),
		);
		$wetu  = array( 'AAA' => array( 'last_modified' => '2020-01-01T00:00:00' ) );

		$this->assertSame( array( 2, 3 ), WETU_Sync_Rules::plan( $tours, $wetu, 'leave' )['untagged'], 'Tours already marked, or drafted by the sync, are not marked again.' );

		$plan = WETU_Sync_Rules::plan( $tours, $wetu, 'draft' );
		$this->assertSame( array( 2, 4 ), $plan['draft'] );
		$this->assertSame( array( 3 ), $plan['untagged'], 'A published tour moved to draft is not also marked.' );
	}

	public function test_plan_syncs_a_tour_once_it_is_tagged_again() {
		$plan = WETU_Sync_Rules::plan(
			array( $this->tour( 1, 'AAA', 'publish', 1800000000, 'untagged' ) ),
			array( 'AAA' => array( 'last_modified' => '2020-01-01T00:00:00' ) ),
			'leave'
		);

		$this->assertSame( array( 1 ), $plan['sync'], 'Even when WETU has not changed it since the last import.' );
		$this->assertSame( array(), $plan['untagged'] );
	}

	public function test_plan_changes_nothing_when_wetu_returns_no_tours() {
		$plan = WETU_Sync_Rules::plan( array( $this->tour( 1, 'AAA' ), $this->tour( 2, 'BBB' ) ), array(), 'draft' );

		$this->assertSame(
			array(
				'sync'     => array(),
				'create'   => array(),
				'draft'    => array(),
				'untagged' => array(),
			),
			$plan
		);
	}

	public function test_plan_republishes_tours_it_drafted_but_leaves_editor_drafts_alone() {
		$plan = WETU_Sync_Rules::plan(
			array(
				$this->tour( 1, 'BACK', 'draft', 1700000000, 'removed' ),
				$this->tour( 2, 'EDITOR', 'draft', 0, '' ),
			),
			array(
				'BACK'   => array( 'last_modified' => '2020-01-01T00:00:00' ),
				'EDITOR' => array( 'last_modified' => '2026-12-01T00:00:00' ),
			),
			'draft'
		);

		$this->assertSame( array( 1 ), $plan['sync'] );
		$this->assertSame( array(), $plan['create'], 'A draft tour with the WETU ID is not created again.' );
		$this->assertSame( array(), $plan['draft'] );
	}

	/**
	 * Sync-drafted tours are re-synced when they return, even when status is not removed.
	 *
	 * Covers failed, queued, and untagged sync-drafted recovery cases.
	 *
	 * @return void
	 */
	public function test_plan_syncs_a_sync_drafted_tour_even_when_status_is_not_removed() {
		$plan = WETU_Sync_Rules::plan(
			array(
				array(
					'id'           => 1,
					'wetu_id'      => 'AAA',
					'post_status'  => 'draft',
					'modified'     => 1700000000,
					'sync_status'  => 'failed',
					'sync_drafted' => 1,
				),
				array(
					'id'           => 2,
					'wetu_id'      => 'BBB',
					'post_status'  => 'draft',
					'modified'     => 1700000000,
					'sync_status'  => 'queued',
					'sync_drafted' => 1,
				),
				array(
					'id'           => 3,
					'wetu_id'      => 'CCC',
					'post_status'  => 'draft',
					'modified'     => 1700000000,
					'sync_status'  => 'untagged',
					'sync_drafted' => 1,
				),
			),
			array(
				'AAA' => array( 'last_modified' => '2020-01-01T00:00:00' ),
				'BBB' => array( 'last_modified' => '2020-01-01T00:00:00' ),
				'CCC' => array( 'last_modified' => '2020-01-01T00:00:00' ),
			),
			'draft'
		);

		$this->assertSame( array( 1, 2, 3 ), $plan['sync'] );
		$this->assertSame( array(), $plan['draft'] );
		$this->assertSame( array(), $plan['untagged'] );
	}

	public function test_content_settings_keep_tour_titles_and_descriptions() {
		$flags   = array( 'title', 'price', 'description', 'itineraries' );
		$options = array(
			'disable_tour_title'        => 'on',
			'disable_tour_descriptions' => 'on',
		);

		$this->assertSame( array( 'price', 'itineraries' ), WETU_Sync_Rules::apply_content_settings( $flags, 'tour', $options ) );
		$this->assertSame( $flags, WETU_Sync_Rules::apply_content_settings( $flags, 'tour', array( 'disable_tour_descriptions' => '' ) ), 'Settings off: everything syncs.' );
	}

	public function test_new_posts_still_get_descriptions_and_excerpts() {
		$options = array(
			'disable_accommodation_descriptions' => 'on',
			'disable_accommodation_excerpts'     => 'on',
		);

		$this->assertSame( array( 'rooms' ), WETU_Sync_Rules::apply_content_settings( array( 'description', 'excerpt', 'rooms' ), 'accommodation', $options ) );
		$this->assertSame( array( 'description', 'excerpt', 'rooms' ), WETU_Sync_Rules::apply_content_settings( array( 'description', 'excerpt', 'rooms' ), 'accommodation', $options, true ) );
		$this->assertSame( array( 'price' ), WETU_Sync_Rules::apply_content_settings( array( 'description', 'price' ), 'tour', array( 'disable_tour_descriptions' => 'on' ) ) );
		$this->assertSame( array( 'description', 'price' ), WETU_Sync_Rules::apply_content_settings( array( 'description', 'price' ), 'tour', array( 'disable_tour_descriptions' => 'on' ), true ) );
	}

	public function test_destination_image_settings_stop_the_image_job() {
		$options = array(
			'disable_destination_image_featured' => 'on',
			'disable_destination_descriptions'   => 'on',
		);

		$this->assertSame( array( 'banner_image', 'gallery' ), WETU_Sync_Rules::apply_content_settings( array( 'featured_image', 'banner_image', 'gallery' ), 'destination', $options ) );
		$this->assertSame( array( 'featured_image' ), WETU_Sync_Rules::apply_content_settings( array( 'featured_image' ), 'tour', $options ), 'Destination settings do not affect tours.' );
	}

	/**
	 * The sync is off by default, and needs both Enable Sync and a tag.
	 *
	 * @return void
	 */
	public function test_sync_is_off_unless_enabled_with_a_tag() {
		$this->assertFalse( WETU_Sync_Rules::is_enabled( array() ) );
		$this->assertFalse( WETU_Sync_Rules::is_enabled( array( 'sync_tags' => 'Website' ) ), 'Tags alone do not turn it on.' );
		$enabled = array( 'sync_enabled' => 'on' );
		$this->assertFalse( WETU_Sync_Rules::is_enabled( $enabled + array( 'sync_tags' => ' , ' ) ), 'Enabled with no tags stays off.' );
		$this->assertTrue( WETU_Sync_Rules::is_enabled( $enabled + array( 'sync_tags' => 'Website' ) ) );
	}

	/**
	 * IDs and itinerary links give the WETU ID; anything else gives "".
	 *
	 * @return void
	 */
	public function test_parse_wetu_id() {
		$id = '0d114845-02a3-4d91-a8f3-f9ce6a5dd1e4';

		$this->assertSame( $id, WETU_Sync_Rules::parse_wetu_id( $id ) );
		$this->assertSame( $id, WETU_Sync_Rules::parse_wetu_id( ' ' . $id . ' ' ) );
		$this->assertSame( $id, WETU_Sync_Rules::parse_wetu_id( 'https://wetu.com/Itinerary/Landing/' . $id ) );
		$this->assertSame( $id, WETU_Sync_Rules::parse_wetu_id( 'https://itinerary.thesafaripartners.com/Itinerary/Landing/' . $id . '/?ref=x' ) );
		$this->assertSame( '', WETU_Sync_Rules::parse_wetu_id( '' ) );
		$this->assertSame( '', WETU_Sync_Rules::parse_wetu_id( "1' OR '1'='1" ) );
		$this->assertSame( '', WETU_Sync_Rules::parse_wetu_id( 'https://wetu.com/' ) );
		$this->assertSame( '', WETU_Sync_Rules::parse_wetu_id( array( $id ) ) );
	}

	/**
	 * The tour with a WETU ID is found case-insensitively, published first.
	 *
	 * @return void
	 */
	public function test_find_site_tour() {
		$tours = array(
			$this->tour( 5, 'ABC', 'draft' ),
			$this->tour( 9, 'abc', 'publish' ),
			$this->tour( 7, 'abc', 'publish' ),
			$this->tour( 3, 'other', 'publish' ),
		);

		$this->assertSame( 7, WETU_Sync_Rules::find_site_tour( $tours, 'aBc' )['id'] );
		$this->assertSame( 5, WETU_Sync_Rules::find_site_tour( array( $tours[0] ), 'abc' )['id'], 'A draft is found when it is the only one.' );
		$this->assertNull( WETU_Sync_Rules::find_site_tour( $tours, 'missing' ) );
	}

	/**
	 * A WETU ID is matched in the tagged list case-insensitively.
	 *
	 * @return void
	 */
	public function test_in_wetu_list() {
		$list = array( 'ABC-1' => array() );

		$this->assertTrue( WETU_Sync_Rules::in_wetu_list( $list, 'abc-1' ) );
		$this->assertFalse( WETU_Sync_Rules::in_wetu_list( $list, 'abc-2' ) );
		$this->assertFalse( WETU_Sync_Rules::in_wetu_list( array(), 'abc-1' ) );
	}

	/**
	 * A whole number is a tour post ID; anything else is a WETU ID or link.
	 *
	 * @return void
	 */
	public function test_parse_sync_target() {
		$id = '0d114845-02a3-4d91-a8f3-f9ce6a5dd1e4';

		$this->assertSame( array( 'type' => 'post', 'id' => 143095 ), WETU_Sync_Rules::parse_sync_target( '143095' ) );
		$this->assertSame( array( 'type' => 'post', 'id' => 12 ), WETU_Sync_Rules::parse_sync_target( 12 ) );
		$this->assertSame( array( 'type' => 'wetu', 'id' => $id ), WETU_Sync_Rules::parse_sync_target( $id ) );
		$this->assertSame( array( 'type' => 'wetu', 'id' => $id ), WETU_Sync_Rules::parse_sync_target( 'https://wetu.com/Itinerary/Landing/' . $id ) );
		$this->assertNull( WETU_Sync_Rules::parse_sync_target( '0' ) );
		$this->assertNull( WETU_Sync_Rules::parse_sync_target( 'not an id!' ) );
	}
}
