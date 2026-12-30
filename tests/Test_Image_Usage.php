<?php
/**
 * Tests for LSX_WETU_Importer_Images::is_image_being_used() (TO-221, AC-03):
 * an image counts as in use when any featured image, gallery, room, image field,
 * term, post content or option still refers to it.
 *
 * @package LSX_WETU_Importer
 */

class Test_Image_Usage extends PHPUnit\Framework\TestCase {

	/**
	 * Any class using the trait will do; the stub base class uses it.
	 *
	 * @var LSX_WETU_Importer
	 */
	private $importer;

	/** @var int */
	private $post_id;

	/** @var int */
	private $image_id;

	protected function setUp(): void {
		wetu_test_reset_store();
		$this->importer = new LSX_WETU_Importer();
		$this->post_id  = wetu_test_insert_post( 'accommodation' );
		$this->image_id = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $this->image_id, 'lsx_wetu_id', '123/lodge.jpg' );
	}

	public function test_unused_image_is_not_in_use() {
		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_the_attachments_own_meta_does_not_count() {
		add_post_meta( $this->image_id, '_wp_attachment_metadata', array( 'id' => $this->image_id ) );
		add_post_meta( $this->image_id, 'self_reference', (string) $this->image_id );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_featured_image_on_another_post_is_in_use() {
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, '_thumbnail_id', $this->image_id );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_featured_image_on_the_same_post_is_in_use() {
		// The old check skipped the synced post entirely, so a gallery image that was also its
		// featured image could be deleted.
		add_post_meta( $this->post_id, '_thumbnail_id', $this->image_id );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id, 'gallery' ) );
	}

	public function test_gallery_keyed_by_id_is_in_use() {
		$other = wetu_test_insert_post( 'destination' );
		add_post_meta( $other, 'gallery', array( $this->image_id => 'https://example.test/a.jpg' ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_gallery_listing_ids_as_strings_is_in_use() {
		$other = wetu_test_insert_post( 'destination' );
		add_post_meta( $other, 'gallery', array( (string) $this->image_id, '999' ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_room_units_on_another_post_are_in_use() {
		$other = wetu_test_insert_post( 'accommodation' );
		add_post_meta( $other, 'units', array( array( 'type' => 'room', 'gallery' => array( $this->image_id => 'https://example.test/a.jpg' ) ) ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_banner_image_field_is_in_use() {
		add_post_meta( $this->post_id, 'image_group', array( 'banner_image' => array( 'cmb-field-0' => $this->image_id ) ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id, 'units' ) );
	}

	public function test_the_ignored_meta_key_on_the_synced_post_does_not_count() {
		add_post_meta( $this->post_id, 'units', array( array( 'gallery' => array( $this->image_id => 'https://example.test/a.jpg' ) ) ) );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id, 'units' ) );
	}

	public function test_the_ignored_meta_key_still_counts_on_other_posts() {
		$other = wetu_test_insert_post( 'accommodation' );
		add_post_meta( $other, 'units', array( array( 'gallery' => array( $this->image_id => 'https://example.test/a.jpg' ) ) ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id, 'units' ) );
	}

	public function test_term_meta_is_in_use() {
		wetu_test_add_term_meta( 7, 'thumbnail', $this->image_id );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_serialized_term_meta_is_in_use() {
		wetu_test_add_term_meta( 7, 'banner', array( 'id' => $this->image_id ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_block_image_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '<!-- wp:image {"id":' . $this->image_id . ',"sizeSlug":"large"} -->' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_classic_image_in_post_content_is_in_use() {
		wetu_test_insert_post( 'post', 0, '<img class="alignnone wp-image-' . $this->image_id . ' size-full" src="x.jpg">' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * @return array<string, array{0: string}> Content with %d where the image ID goes.
	 */
	public static function content_references() {
		return array(
			'single-quoted class'         => array( "<img class='wp-image-%d' src='a.jpg'>" ),
			'class followed by a tab'     => array( "<img class=\"wp-image-%d\tsize-full\">" ),
			'class followed by a newline' => array( "<img class=\"wp-image-%d\nsize-full\">" ),
			'unquoted class'              => array( '<img class=wp-image-%d>' ),
			'space after the colon'       => array( '<!-- wp:image {"id": %d} /-->' ),
			'space before the comma'      => array( '<!-- wp:image {"id":%d , "sizeSlug":"large"} -->' ),
			'space before the brace'      => array( '<!-- wp:image { "id" : %d } -->' ),
		);
	}

	/**
	 * @dataProvider content_references
	 */
	public function test_every_valid_way_of_writing_the_reference_is_in_use( $content ) {
		wetu_test_insert_post( 'page', 0, sprintf( $content, $this->image_id ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * @dataProvider content_references
	 */
	public function test_a_longer_id_written_the_same_way_does_not_count( $content ) {
		wetu_test_insert_post( 'page', 0, sprintf( $content, (int) ( $this->image_id . '5' ) ) );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_revisions_do_not_count() {
		wetu_test_insert_post( 'revision', 0, '<img class="wp-image-' . $this->image_id . '">' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_an_id_that_only_starts_with_the_image_id_does_not_count() {
		$other  = wetu_test_insert_post( 'tour' );
		$longer = (int) ( $this->image_id . '5' );
		add_post_meta( $other, '_thumbnail_id', $longer );
		add_post_meta( $other, 'gallery', array( $longer => 'https://example.test/a.jpg' ) );
		wetu_test_insert_post( 'page', 0, '<img class="wp-image-' . $longer . '"> <!-- wp:image {"id":' . $longer . '} -->' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_file_url_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '<p><img src="https://example.test/uploads/' . $this->image_id . '.jpg"></p>' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_option_holding_attachment_id_is_in_use() {
		update_option( 'my_banner', array( 'image' => $this->image_id ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_resized_file_url_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '<p><img src="https://example.test/uploads/' . $this->image_id . '-300x200.jpg"></p>' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_scaled_file_url_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '<p><img src="https://example.test/uploads/' . $this->image_id . '-scaled.jpg"></p>' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_gallery_shortcode_ids_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '[gallery ids="11,' . $this->image_id . ',99"]' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_gallery_shortcode_first_id_is_in_use() {
		wetu_test_insert_post( 'page', 0, '[gallery ids="' . $this->image_id . ',22,33"]' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_gallery_shortcode_single_quotes_is_in_use() {
		wetu_test_insert_post( 'page', 0, "[gallery ids='" . $this->image_id . ",22']" );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_gallery_shortcode_no_quotes_is_in_use() {
		wetu_test_insert_post( 'page', 0, '[gallery ids=' . $this->image_id . ',22]' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	public function test_gallery_shortcode_does_not_match_longer_id() {
		wetu_test_insert_post( 'page', 0, '[gallery ids="' . $this->image_id . '5,99"]' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}
}
