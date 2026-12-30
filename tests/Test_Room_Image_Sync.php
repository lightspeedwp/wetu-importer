<?php
/**
 * Regression tests for TO-221: the accommodation sync must not download a new copy
 * of every room image on each run, and must only delete replaced room images that
 * nothing else uses.
 *
 * These run the real LSX_WETU_Importer_Accommodation::set_room_data() and the real
 * attach_image(). Only the HTTP download is replaced, by Test_Room_Sync_Importer.
 *
 * @package LSX_WETU_Importer
 */

/**
 * The accommodation importer with the image download swapped for an in-memory attachment.
 */
class Test_Room_Sync_Importer extends LSX_WETU_Importer_Accommodation {

	/**
	 * Number of images "downloaded".
	 *
	 * @var int
	 */
	public $downloads = 0;

	/**
	 * When true, every download fails.
	 *
	 * @var bool
	 */
	public $fail_downloads = false;

	/**
	 * When set, downloads whose URL contains this fail.
	 *
	 * @var string
	 */
	public $fail_matching = '';

	public function get_scaling_url( $args = array() ) {
		return 'https://wetu.test/ImageHandler/';
	}

	public function attach_external_image2( $url = null, $post_id = null, $thumb = null, $filename = null, $post_data = array() ) {
		if ( $this->fail_downloads || ( '' !== $this->fail_matching && false !== strpos( $url, $this->fail_matching ) ) ) {
			return new WP_Error( 'download', 'Download failed' );
		}
		$this->downloads++;
		return wetu_test_insert_post( 'attachment', $post_id );
	}
}

class Test_Room_Image_Sync extends PHPUnit\Framework\TestCase {

	/** @var int */
	private $post_id;

	/**
	 * Sets up a fresh store for each test.
	 *
	 * @since 1.5.5
	 */
	protected function setUp(): void {
		wetu_test_reset_store();
		$this->post_id = wetu_test_insert_post( 'accommodation' );
	}

	/**
	 * A fresh importer, as each cron or AJAX sync gets, with "Replace Images" on.
	 *
	 * @since 1.5.5
	 *
	 * @return Test_Room_Sync_Importer
	 */
	private function importer() {
		$reflection = new ReflectionClass( Test_Room_Sync_Importer::class );
		$importer   = $reflection->newInstanceWithoutConstructor();

		$importer->options           = array( 'image_replacing' => 'on' );
		$importer->found_attachments = array();

		return $importer;
	}

	/**
	 * WETU accommodation data with the given room images.
	 *
	 * @since 1.5.5
	 *
	 * @param array<string, string[]> $rooms Room name => image URL fragments.
	 * @return array
	 */
	private function wetu_data( array $rooms ) {
		$data = array();
		foreach ( $rooms as $name => $fragments ) {
			$images = array();
			foreach ( $fragments as $fragment ) {
				$images[] = array( 'url_fragment' => $fragment, 'label' => $name );
			}
			$data[] = array(
				'name'        => $name,
				'description' => 'A room.',
				'images'      => $images,
			);
		}
		return array( array( 'rooms' => $data ) );
	}

	/**
	 * Attachment IDs in this accommodation's saved room galleries.
	 *
	 * @since 1.5.5
	 *
	 * @return int[]
	 */
	private function saved_room_image_ids() {
		$ids = $this->importer()->get_room_image_ids( get_post_meta( $this->post_id, 'units', false ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * The first sync downloads each room image once.
	 *
	 * @since 1.5.5
	 */
	public function test_first_sync_downloads_each_room_image_once() {
		$importer = $this->importer();
		$importer->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg', '1/suite_b.jpg' ), 'Tent' => array( '1/tent.jpg' ) ) ), $this->post_id );

		$this->assertSame( 3, $importer->downloads );
		$this->assertCount( 3, wetu_test_attachment_ids() );
		$this->assertSame( wetu_test_attachment_ids(), $this->saved_room_image_ids() );
	}

	/**
	 * AC-01: a second sync with unchanged room images creates no attachments, with "Replace Images" on.
	 *
	 * @since 1.5.5
	 */
	public function test_syncing_twice_with_unchanged_images_creates_no_new_attachments() {
		$data = $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg', '1/suite_b.jpg' ), 'Tent' => array( '1/tent.jpg' ) ) );

		$this->importer()->set_room_data( $data, $this->post_id );
		$after_first = wetu_test_attachment_ids();
		$units_first = $this->saved_room_image_ids();

		$second = $this->importer();
		$second->set_room_data( $data, $this->post_id );

		$this->assertSame( 0, $second->downloads, 'The second sync downloaded room images again.' );
		$this->assertSame( $after_first, wetu_test_attachment_ids() );
		$this->assertSame( $units_first, $this->saved_room_image_ids() );
	}

	/**
	 * Many syncs keep the same attachments.
	 *
	 * @since 1.5.5
	 */
	public function test_many_syncs_keep_the_same_attachments() {
		$data = $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg', '1/suite_b.jpg' ) ) );

		for ( $i = 0; $i < 5; $i++ ) {
			$this->importer()->set_room_data( $data, $this->post_id );
		}

		$this->assertCount( 2, wetu_test_attachment_ids() );
	}

	/**
	 * AC-02: a changed room image is replaced, and the old copy is deleted when nothing uses it.
	 *
	 * @since 1.5.5
	 */
	public function test_a_replaced_room_image_is_deleted() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg', '1/suite_b.jpg' ) ) ), $this->post_id );
		list( $old_a, $old_b ) = $this->saved_room_image_ids();

		$second = $this->importer();
		$second->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg', '1/suite_c.jpg' ) ) ), $this->post_id );

		$this->assertSame( 1, $second->downloads );
		$this->assertContains( $old_a, wetu_test_attachment_ids() );
		$this->assertNotContains( $old_b, wetu_test_attachment_ids() );
		$this->assertCount( 2, wetu_test_attachment_ids() );
		$this->assertSame( wetu_test_attachment_ids(), $this->saved_room_image_ids() );
	}

	/**
	 * AC-02: a replaced room image that is still used elsewhere is kept.
	 *
	 * @since 1.5.5
	 */
	public function test_a_replaced_room_image_still_in_use_is_kept() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg' ) ) ), $this->post_id );
		list( $old ) = $this->saved_room_image_ids();

		$tour = wetu_test_insert_post( 'tour' );
		add_post_meta( $tour, 'gallery', array( $old => 'https://example.test/old.jpg' ) );

		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_new.jpg' ) ) ), $this->post_id );

		$this->assertContains( $old, wetu_test_attachment_ids() );
		$this->assertNotContains( $old, $this->saved_room_image_ids() );
	}

	/**
	 * A replaced room image used as the featured image is kept.
	 *
	 * @since 1.5.5
	 */
	public function test_a_replaced_room_image_used_as_the_featured_image_is_kept() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg' ) ) ), $this->post_id );
		list( $old ) = $this->saved_room_image_ids();
		add_post_meta( $this->post_id, '_thumbnail_id', $old );

		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_new.jpg' ) ) ), $this->post_id );

		$this->assertContains( $old, wetu_test_attachment_ids() );
	}

	/**
	 * A failed download keeps the previous room images.
	 *
	 * @since 1.5.5
	 */
	public function test_a_failed_download_keeps_the_previous_images() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg' ) ) ), $this->post_id );
		list( $old ) = $this->saved_room_image_ids();

		$failing                 = $this->importer();
		$failing->fail_downloads = true;
		$failing->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_new.jpg' ) ) ), $this->post_id );

		$this->assertContains( $old, wetu_test_attachment_ids() );
		$this->assertSame( array( $old ), $this->saved_room_image_ids(), 'The room must still show its previous image.' );

		// Once the download works, the new image replaces the old one, which is cleaned up.
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_new.jpg' ) ) ), $this->post_id );
		$this->assertNotContains( $old, wetu_test_attachment_ids() );
		$this->assertSame( wetu_test_attachment_ids(), $this->saved_room_image_ids() );
	}

	/**
	 * Gallery attachment IDs per saved room title.
	 *
	 * @since 1.5.5
	 *
	 * @return array
	 */
	private function saved_galleries() {
		return array_map( 'array_keys', array_column( get_post_meta( $this->post_id, 'units', true ), 'gallery', 'title' ) );
	}

	/**
	 * A failed download only affects its own room.
	 *
	 * @since 1.5.5
	 */
	public function test_a_failed_download_only_affects_its_own_room() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg' ), 'Tent' => array( '1/tent_a.jpg' ) ) ), $this->post_id );
		$before = $this->saved_galleries();

		// The rooms swap places, and only the tent's new image fails.
		$failing                = $this->importer();
		$failing->fail_matching = 'tent_new';
		$failing->set_room_data( $this->wetu_data( array( 'Tent' => array( '1/tent_new.jpg' ), 'Suite' => array( '1/suite_new.jpg' ) ) ), $this->post_id );

		$after = $this->saved_galleries();
		$this->assertSame( $before['Tent'], $after['Tent'] );
		$this->assertCount( 1, $after['Suite'] );
		$this->assertNotSame( $before['Suite'], $after['Suite'] );
	}

	/**
	 * A renamed room keeps its images when a download fails.
	 *
	 * @since 1.5.5
	 */
	public function test_a_renamed_room_keeps_its_images_when_a_download_fails() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg' ) ) ), $this->post_id );
		$before = $this->saved_galleries();

		$failing                 = $this->importer();
		$failing->fail_downloads = true;
		$failing->set_room_data( $this->wetu_data( array( 'Garden Suite' => array( '1/suite_new.jpg' ) ) ), $this->post_id );

		$this->assertSame( $before['Suite'], $this->saved_galleries()['Garden Suite'] );
	}

	/**
	 * A new room does not take another room's images.
	 *
	 * @since 1.5.5
	 */
	public function test_a_new_room_does_not_take_another_rooms_images() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg' ) ) ), $this->post_id );

		$failing                = $this->importer();
		$failing->fail_matching = 'tent';
		$failing->set_room_data( $this->wetu_data( array( 'Tent' => array( '1/tent.jpg' ), 'Suite' => array( '1/suite_a.jpg' ) ) ), $this->post_id );

		$this->assertSame( array(), $this->saved_galleries()['Tent'] );
	}

	/**
	 * Images not imported from Wetu are never deleted.
	 *
	 * @since 1.5.5
	 */
	public function test_images_not_imported_from_wetu_are_never_deleted() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg' ) ) ), $this->post_id );

		// An editor's own upload, added to the room by hand.
		$manual = wetu_test_insert_post( 'attachment', $this->post_id );
		$units  = get_post_meta( $this->post_id, 'units', true );
		$units[0]['gallery'][ $manual ] = 'https://example.test/manual.jpg';
		update_post_meta( $this->post_id, 'units', $units );

		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_b.jpg' ) ) ), $this->post_id );

		$this->assertContains( $manual, wetu_test_attachment_ids() );
	}

	/**
	 * The room sync lock is released after sync.
	 *
	 * @since 1.5.5
	 */
	public function test_the_room_sync_lock_is_released() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg' ) ) ), $this->post_id );

		$this->assertFalse( get_option( 'lsx_wetu_room_sync_lock_' . $this->post_id ) );
	}

	/**
	 * A failed download does not remove existing room images.
	 *
	 * @since 1.5.5
	 */
	public function test_failed_download_does_not_remove_existing_room_images() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg', '1/suite_b.jpg' ) ) ), $this->post_id );
		$before = $this->saved_room_image_ids();

		$failing                 = $this->importer();
		$failing->fail_downloads = true;
		$failing->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/new_a.jpg', '1/new_b.jpg' ) ) ), $this->post_id );

		$this->assertSame( $before, $this->saved_room_image_ids() );
		$this->assertCount( 2, wetu_test_attachment_ids() );
	}

	/**
	 * A room with no Wetu images keeps its previous gallery and a second import changes nothing.
	 *
	 * @since 1.5.5
	 */
	public function test_room_with_no_wetu_images_keeps_previous_gallery() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg', '1/suite_b.jpg' ) ) ), $this->post_id );
		$before_ids = $this->saved_room_image_ids();
		$before     = $this->saved_galleries();

		$importer = $this->importer();
		$importer->set_room_data( array( array( 'rooms' => array( array( 'name' => 'Suite', 'description' => 'A room.' ) ) ) ), $this->post_id );

		$this->assertSame( $before, $this->saved_galleries() );
		$this->assertSame( $before_ids, $this->saved_room_image_ids() );
		$this->assertCount( 2, wetu_test_attachment_ids() );

		// A second import changes nothing.
		$importer2 = $this->importer();
		$importer2->set_room_data( array( array( 'rooms' => array( array( 'name' => 'Suite', 'description' => 'A room.' ) ) ) ), $this->post_id );
		$this->assertSame( $before, $this->saved_galleries() );
		$this->assertSame( $before_ids, $this->saved_room_image_ids() );
		$this->assertCount( 2, wetu_test_attachment_ids() );
	}

	/**
	 * Two Wetu rooms with the same name do not both take the same previous room's gallery.
	 *
	 * @since 1.5.5
	 */
	public function test_duplicate_named_rooms_do_not_share_previous_gallery() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg' ) ) ), $this->post_id );
		$before = $this->saved_room_image_ids();

		$importer = $this->importer();
		$importer->set_room_data(
			array(
				array(
					'rooms' => array(
						array( 'name' => 'Suite', 'description' => 'A room.' ),
						array( 'name' => 'Suite', 'description' => 'A room.' ),
					),
				),
			),
			$this->post_id
		);

		$units = get_post_meta( $this->post_id, 'units', true );
		$this->assertCount( 2, $units );
		$first  = isset( $units[0]['gallery'] ) ? array_keys( $units[0]['gallery'] ) : array();
		$second = isset( $units[1]['gallery'] ) ? array_keys( $units[1]['gallery'] ) : array();
		$this->assertSame( $before, $first );
		$this->assertSame( array(), $second );
	}

	/**
	 * When two rooms share a name, the first downloads fine and the second has no images,
	 * the second must not get the first one's previous gallery.
	 *
	 * @since 1.5.5
	 */
	public function test_duplicate_named_rooms_first_downloads_fine_second_has_no_images() {
		$this->importer()->set_room_data( $this->wetu_data( array( 'Suite' => array( '1/suite_a.jpg' ) ) ), $this->post_id );
		$before = $this->saved_room_image_ids();

		$importer = $this->importer();
		$importer->set_room_data(
			array(
				array(
					'rooms' => array(
						array(
							'name'        => 'Suite',
							'description' => 'A room.',
							'images'      => array(
								array( 'url_fragment' => '1/suite_new.jpg', 'label' => 'Suite' ),
							),
						),
						array(
							'name'        => 'Suite',
							'description' => 'A room.',
						),
					),
				),
			),
			$this->post_id
		);

		$units = get_post_meta( $this->post_id, 'units', true );
		$this->assertCount( 2, $units );
		$first  = isset( $units[0]['gallery'] ) ? array_keys( $units[0]['gallery'] ) : array();
		$second = isset( $units[1]['gallery'] ) ? array_keys( $units[1]['gallery'] ) : array();
		$this->assertNotEmpty( $first, 'The first room should have its newly downloaded image.' );
		$this->assertNotSame( $before, $first, 'The first room downloaded a new image, not the previous one.' );
		$this->assertSame( array(), $second, 'The second room must not get the first one\'s previous gallery.' );
	}
}
