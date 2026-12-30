<?php
/**
 * Tests that importing an item again doesn't repeat its feature lists or publish a tour an editor holds back.
 *
 * @package LSX_WETU_Importer
 */

use lsx\wetu_importer\classes\WETU_Automation;
use lsx\wetu_importer\classes\WETU_Sync_Rules;

/**
 * Imports the same accommodation and tours more than once.
 */
class Test_Reimport extends PHPUnit\Framework\TestCase {

	/**
	 * The tour being imported again.
	 *
	 * @var int
	 */
	private $tour_id;

	/**
	 * Adds a draft tour with a WETU ID, and lets the sync see its status changes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		wetu_test_reset_store();
		$GLOBALS['wetu_test_http'] = wetu_test_wetu( array( 'T-1' => wetu_test_tour() ) );
		update_option( 'lsx_wetu_importer_settings', array( 'api_key' => 'KEY' ) );

		$this->tour_id = wp_insert_post( array( 'post_type' => 'tour', 'post_title' => 'Tour', 'post_status' => 'draft' ) );
		add_post_meta( $this->tour_id, 'lsx_wetu_id', 'T-1' );
		$GLOBALS['wetu_test_action_callbacks']['transition_post_status'] = array( WETU_Automation::get_instance(), 'clear_sync_drafted_marker' );
	}

	/**
	 * Stops the sync seeing status changes.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wetu_test_action_callbacks']['transition_post_status'] );
	}

	/**
	 * The tours the next automatic sync would sync, with T-1 in WETU's list.
	 *
	 * @return int[] Tour IDs.
	 */
	private function planned() {
		return WETU_Sync_Rules::plan( WETU_Automation::get_instance()->get_site_tours(), array( 'T-1' => array( 'last_modified' => '2030-01-01' ) ), 'draft' )['sync'];
	}

	/**
	 * Runs the automatic sync's import of the tour.
	 *
	 * @return int The tour ID, or 0 when it failed.
	 */
	private function sync() {
		return WETU_Automation::get_instance()->import_tour( 'T-1', $this->tour_id, array( 'price' ) );
	}

	/**
	 * Imports an accommodation's spoken languages.
	 *
	 * @param int   $id       The accommodation's post ID.
	 * @param array $features The features WETU sends.
	 * @return string[] The languages saved afterwards.
	 */
	private function import_languages( $id, array $features ) {
		wetu_test_importer( LSX_WETU_Importer_Accommodation::class )->set_spoken_languages( array( array( 'features' => $features ) ), $id );
		return get_post_meta( $id, 'spoken_languages' );
	}

	/**
	 * A list WETU sends replaces the saved one, without repeats.
	 *
	 * @return void
	 */
	public function test_feature_lists_are_replaced() {
		$id = wp_insert_post( array( 'post_type' => 'accommodation', 'post_title' => 'Lodge', 'post_status' => 'publish' ) );

		// What earlier imports left behind.
		foreach ( array( 'english', 'french', 'english', 'french' ) as $language ) {
			add_post_meta( $id, 'spoken_languages', $language );
		}
		add_post_meta( $id, 'special_interests', 'hiking' );

		$this->assertSame( array( 'english', 'isizulu' ), $this->import_languages( $id, array( 'spoken_languages' => array( 'English', 'isiZulu', 'English' ) ) ) );
		$this->assertSame( array( 'english', 'isizulu' ), $this->import_languages( $id, array( 'spoken_languages' => array( 'English', 'isiZulu' ) ) ) );
		$this->assertSame( array( 'hiking' ), get_post_meta( $id, 'special_interests' ) );
	}

	/**
	 * A missing or empty list changes nothing.
	 *
	 * @return void
	 */
	public function test_a_feature_list_wetu_does_not_send_is_kept() {
		$id = wp_insert_post( array( 'post_type' => 'accommodation', 'post_title' => 'Lodge', 'post_status' => 'publish' ) );
		add_post_meta( $id, 'spoken_languages', 'english' );

		$this->assertSame( array( 'english' ), $this->import_languages( $id, array( 'spoken_languages' => array() ) ) );
		$this->assertSame( array( 'english' ), $this->import_languages( $id, array() ) );
	}

	/**
	 * Statuses before and after a tour is imported again.
	 *
	 * @return array<string, string[]>
	 */
	public static function statuses() {
		return array(
			'draft'     => array( 'draft', 'draft' ),
			'pending'   => array( 'pending', 'pending' ),
			'private'   => array( 'private', 'private' ),
			'scheduled' => array( 'future', 'future' ),
			'published' => array( 'publish', 'publish' ),
			'trashed'   => array( 'trash', 'publish' ),
		);
	}

	/**
	 * Only a tour in the trash changes status.
	 *
	 * @param string $status   The status before the import.
	 * @param string $expected The status after it.
	 * @return void
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'statuses' )]
	public function test_a_tour_imported_again_keeps_its_status( $status, $expected ) {
		wp_update_post( array( 'ID' => $this->tour_id, 'post_status' => $status ) );
		wetu_test_send( 'tour', 'process_ajax_import', array( 'wetu_id' => 'T-1', 'post_id' => (string) $this->tour_id, 'content' => array( 'price' ) ) );
		$this->assertSame( $expected, get_post_status( $this->tour_id ) );
	}

	/**
	 * The automatic sync keeps an editor's draft too.
	 *
	 * @return void
	 */
	public function test_syncing_a_draft_leaves_it_a_draft() {
		$this->assertSame( $this->tour_id, $this->sync() );
		$this->assertSame( 'draft', get_post_status( $this->tour_id ) );
	}

	/**
	 * A tour the sync moved to draft is published once it is back in WETU.
	 *
	 * @return void
	 */
	public function test_the_sync_publishes_a_tour_it_moved_to_draft() {
		$automation = WETU_Automation::get_instance();
		wp_update_post( array( 'ID' => $this->tour_id, 'post_status' => 'publish' ) );
		$automation->draft_removed_tour( $this->tour_id );
		$this->assertSame( 'draft', get_post_status( $this->tour_id ) );

		// Back in WETU: it is queued, fails once, and is retried.
		$automation->set_status( $this->tour_id, WETU_Sync_Rules::STATUS_QUEUED );
		$working                   = $GLOBALS['wetu_test_http'];
		$GLOBALS['wetu_test_http'] = new WP_Error( 'http', 'Down' );
		$this->assertSame( 0, $this->sync() );
		$this->assertSame( 'draft', get_post_status( $this->tour_id ) );
		$this->assertSame( array( $this->tour_id ), $this->planned(), 'The next automatic sync tries again.' );

		$automation->set_status( $this->tour_id, WETU_Sync_Rules::STATUS_QUEUED );
		$GLOBALS['wetu_test_http'] = $working;
		$this->sync();
		$this->assertSame( 'publish', get_post_status( $this->tour_id ) );

		// An editor's draft after that is the editor's choice.
		wp_update_post( array( 'ID' => $this->tour_id, 'post_status' => 'draft' ) );
		$this->sync();
		$this->assertSame( 'draft', get_post_status( $this->tour_id ) );
	}

	/**
	 * The import works, but WordPress can't publish the tour: the next sync tries again.
	 *
	 * @return void
	 */
	public function test_a_failed_publish_is_retried() {
		$automation = WETU_Automation::get_instance();
		wp_update_post( array( 'ID' => $this->tour_id, 'post_status' => 'publish' ) );
		$automation->draft_removed_tour( $this->tour_id );
		$automation->set_status( $this->tour_id, WETU_Sync_Rules::STATUS_QUEUED );

		$GLOBALS['wetu_test_update_error'] = new WP_Error( 'db', 'Could not publish' );
		$this->assertSame( 0, $this->sync() );
		$this->assertSame( 'draft', get_post_status( $this->tour_id ) );
		$this->assertSame( WETU_Sync_Rules::STATUS_FAILED, get_post_meta( $this->tour_id, WETU_Automation::META_STATUS, true ) );
		$this->assertSame( 'Could not publish', get_post_meta( $this->tour_id, WETU_Automation::META_ERROR, true ) );
		$this->assertSame( array( $this->tour_id ), $this->planned() );

		unset( $GLOBALS['wetu_test_update_error'] );
		$this->assertSame( $this->tour_id, $this->sync() );
		$this->assertSame( 'publish', get_post_status( $this->tour_id ) );
	}

	/**
	 * Statuses an editor can give a tour the sync moved to draft.
	 *
	 * @return array<string, string[]>
	 */
	public static function editor_statuses() {
		return array( 'published' => array( 'publish' ), 'pending' => array( 'pending' ) );
	}

	/**
	 * Once an editor changes the status, a later draft is theirs and stays a draft.
	 *
	 * @param string $status The status the editor gives the tour first.
	 * @return void
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'editor_statuses' )]
	public function test_an_editor_takes_over_a_tour_the_sync_moved_to_draft( $status ) {
		$automation = WETU_Automation::get_instance();
		foreach ( array( false, true ) as $failed_first ) {
			wp_update_post( array( 'ID' => $this->tour_id, 'post_status' => 'publish' ) );
			$automation->draft_removed_tour( $this->tour_id );
			if ( $failed_first ) {
				$automation->set_status( $this->tour_id, WETU_Sync_Rules::STATUS_FAILED, 'Down' );
			}
			$this->assertSame( array( $this->tour_id ), $this->planned() );

			wp_update_post( array( 'ID' => $this->tour_id, 'post_status' => $status ) );
			wp_update_post( array( 'ID' => $this->tour_id, 'post_status' => 'draft' ) );
			$this->assertSame( array(), $this->planned() );

			$automation->set_status( $this->tour_id, WETU_Sync_Rules::STATUS_QUEUED );
			$this->sync();
			$this->assertSame( 'draft', get_post_status( $this->tour_id ) );
		}
	}
}
