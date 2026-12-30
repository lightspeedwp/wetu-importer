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

	/**
	 * Sets up a fresh store and importer for each test.
	 *
	 * @since 1.5.5
	 */
	protected function setUp(): void {
		wetu_test_reset_store();
		$this->importer = wetu_test_importer( LSX_WETU_Importer::class );
		$this->post_id  = wetu_test_insert_post( 'accommodation' );
		$this->image_id = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $this->image_id, 'lsx_wetu_id', '123/lodge.jpg' );
	}

	/**
	 * An image with no references is not in use.
	 *
	 * @since 1.5.5
	 */
	public function test_unused_image_is_not_in_use() {
		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * The attachment's own meta does not count as a usage.
	 *
	 * @since 1.5.5
	 */
	public function test_the_attachments_own_meta_does_not_count() {
		add_post_meta( $this->image_id, '_wp_attachment_metadata', array( 'id' => $this->image_id ) );
		add_post_meta( $this->image_id, 'self_reference', (string) $this->image_id );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A featured image reference on another post counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_featured_image_on_another_post_is_in_use() {
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, '_thumbnail_id', $this->image_id );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A featured image reference on the synced post still counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_featured_image_on_the_same_post_is_in_use() {
		// The old check skipped the synced post entirely, so a gallery image that was also its
		// featured image could be deleted.
		add_post_meta( $this->post_id, '_thumbnail_id', $this->image_id );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id, 'gallery' ) );
	}

	/**
	 * A gallery keyed by attachment ID counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_gallery_keyed_by_id_is_in_use() {
		$other = wetu_test_insert_post( 'destination' );
		add_post_meta( $other, 'gallery', array( $this->image_id => 'https://example.test/a.jpg' ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A gallery listing IDs as string values counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_gallery_listing_ids_as_strings_is_in_use() {
		$other = wetu_test_insert_post( 'destination' );
		add_post_meta( $other, 'gallery', array( (string) $this->image_id, '999' ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A room units gallery on another post counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_room_units_on_another_post_are_in_use() {
		$other = wetu_test_insert_post( 'accommodation' );
		add_post_meta( $other, 'units', array( array( 'type' => 'room', 'gallery' => array( $this->image_id => 'https://example.test/a.jpg' ) ) ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A banner/image meta field counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_banner_image_field_is_in_use() {
		add_post_meta( $this->post_id, 'image_group', array( 'banner_image' => array( 'cmb-field-0' => $this->image_id ) ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id, 'units' ) );
	}

	/**
	 * The ignored meta key on the synced post does not count as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_the_ignored_meta_key_on_the_synced_post_does_not_count() {
		add_post_meta( $this->post_id, 'units', array( array( 'gallery' => array( $this->image_id => 'https://example.test/a.jpg' ) ) ) );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id, 'units' ) );
	}

	/**
	 * The ignored meta key still counts on other posts.
	 *
	 * @since 1.5.5
	 */
	public function test_the_ignored_meta_key_still_counts_on_other_posts() {
		$other = wetu_test_insert_post( 'accommodation' );
		add_post_meta( $other, 'units', array( array( 'gallery' => array( $this->image_id => 'https://example.test/a.jpg' ) ) ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id, 'units' ) );
	}

	/**
	 * Term meta holding the image ID counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_term_meta_is_in_use() {
		wetu_test_add_term_meta( 7, 'thumbnail', $this->image_id );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * Serialized term meta holding the image ID counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_serialized_term_meta_is_in_use() {
		wetu_test_add_term_meta( 7, 'banner', array( 'id' => $this->image_id ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A block image ID reference in post content counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_block_image_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '<!-- wp:image {"id":' . $this->image_id . ',"sizeSlug":"large"} -->' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A classic wp-image class reference in post content counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_classic_image_in_post_content_is_in_use() {
		wetu_test_insert_post( 'post', 0, '<img class="alignnone wp-image-' . $this->image_id . ' size-full" src="x.jpg">' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * Content references with %d where the image ID goes.
	 *
	 * @since 1.5.5
	 *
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
	 * Every valid ID reference form in post content counts as in use.
	 *
	 * @since 1.5.5
	 *
	 * @param string $content Content pattern containing an image ID placeholder.
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'content_references' )]
	public function test_every_valid_way_of_writing_the_reference_is_in_use( $content ) {
		wetu_test_insert_post( 'page', 0, sprintf( $content, $this->image_id ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A longer ID that starts with the image ID does not count as a reference.
	 *
	 * @since 1.5.5
	 *
	 * @param string $content Content pattern containing an image ID placeholder.
	 */
	#[PHPUnit\Framework\Attributes\DataProvider( 'content_references' )]
	public function test_a_longer_id_written_the_same_way_does_not_count( $content ) {
		wetu_test_insert_post( 'page', 0, sprintf( $content, (int) ( $this->image_id . '5' ) ) );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * Revisions do not count as content usage.
	 *
	 * @since 1.5.5
	 */
	public function test_revisions_do_not_count() {
		wetu_test_insert_post( 'revision', 0, '<img class="wp-image-' . $this->image_id . '">' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * An ID that only starts with the image ID does not count.
	 *
	 * @since 1.5.5
	 */
	public function test_an_id_that_only_starts_with_the_image_id_does_not_count() {
		$other  = wetu_test_insert_post( 'tour' );
		$longer = (int) ( $this->image_id . '5' );
		add_post_meta( $other, '_thumbnail_id', $longer );
		add_post_meta( $other, 'gallery', array( $longer => 'https://example.test/a.jpg' ) );
		wetu_test_insert_post( 'page', 0, '<img class="wp-image-' . $longer . '"> <!-- wp:image {"id":' . $longer . '} -->' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A file URL in post content counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_file_url_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '<p><img src="https://example.test/uploads/' . $this->image_id . '.jpg"></p>' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * An option holding the attachment ID counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_option_holding_attachment_id_is_in_use() {
		update_option( 'my_banner', array( 'image' => $this->image_id ) );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A resized file URL variant in post content counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_resized_file_url_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '<p><img src="https://example.test/uploads/' . $this->image_id . '-300x200.jpg"></p>' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A scaled file URL variant in post content counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_scaled_file_url_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '<p><img src="https://example.test/uploads/' . $this->image_id . '-scaled.jpg"></p>' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A gallery shortcode ID reference in post content counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_gallery_shortcode_ids_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '[gallery ids="11,' . $this->image_id . ',99"]' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * The first ID in a gallery shortcode counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_gallery_shortcode_first_id_is_in_use() {
		wetu_test_insert_post( 'page', 0, '[gallery ids="' . $this->image_id . ',22,33"]' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A gallery shortcode with single-quoted IDs counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_gallery_shortcode_single_quotes_is_in_use() {
		wetu_test_insert_post( 'page', 0, "[gallery ids='" . $this->image_id . ",22']" );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A gallery shortcode with unquoted IDs counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_gallery_shortcode_no_quotes_is_in_use() {
		wetu_test_insert_post( 'page', 0, '[gallery ids=' . $this->image_id . ',22]' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A gallery shortcode does not match a longer ID.
	 *
	 * @since 1.5.5
	 */
	public function test_gallery_shortcode_does_not_match_longer_id() {
		wetu_test_insert_post( 'page', 0, '[gallery ids="' . $this->image_id . '5,99"]' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A comma-separated ID list in post meta counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_comma_separated_id_list_in_post_meta_is_in_use() {
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, 'some_ids', '12, ' . $this->image_id . ', 45' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A longer ID in a comma-separated list does not match.
	 *
	 * @since 1.5.5
	 */
	public function test_longer_id_in_comma_list_does_not_match() {
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, 'some_ids', '12,' . $this->image_id . '4,45' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * An unquoted JSON id in post meta counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_unquoted_json_id_in_post_meta_is_in_use() {
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, 'image_data', '{"id":' . $this->image_id . ',"size":"large"}' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * An unquoted JSON ids list in post content counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_json_ids_list_in_post_content_is_in_use() {
		wetu_test_insert_post( 'page', 0, '{"ids":[11,' . $this->image_id . ',99]}' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A JSON ids list matches the first ID.
	 *
	 * @since 1.5.5
	 */
	public function test_json_ids_list_first_id_is_in_use() {
		wetu_test_insert_post( 'page', 0, '{"ids":[' . $this->image_id . ',22,33]}' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A JSON ids list matches the only ID.
	 *
	 * @since 1.5.5
	 */
	public function test_json_ids_list_only_id_is_in_use() {
		wetu_test_insert_post( 'page', 0, '{"ids":[' . $this->image_id . ']}' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A JSON ids list matches the last ID.
	 *
	 * @since 1.5.5
	 */
	public function test_json_ids_list_last_id_is_in_use() {
		wetu_test_insert_post( 'page', 0, '{"ids":[11,22,' . $this->image_id . ']}' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A JSON ids list does not match a longer ID.
	 *
	 * @since 1.5.5
	 */
	public function test_json_ids_list_longer_id_does_not_match() {
		wetu_test_insert_post( 'page', 0, '{"ids":[' . $this->image_id . '0,22]}' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A JSON ids list does not match a longer prefixed ID.
	 *
	 * @since 1.5.5
	 */
	public function test_json_ids_list_longer_prefixed_id_does_not_match() {
		wetu_test_insert_post( 'page', 0, '{"ids":[9' . $this->image_id . ',22]}' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A relative file path reference in post meta counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_relative_file_path_in_post_meta_is_in_use() {
		update_post_meta( $this->image_id, '_wp_attachment_metadata', array( 'file' => '2026/01/name.jpg', 'width' => 100, 'height' => 100 ) );
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, 'some_field', 'https://example.test/uploads/2026/01/name-300x200.jpg' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A JSON-escaped relative file path in an option counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_json_escaped_relative_file_path_in_option_is_in_use() {
		update_post_meta( $this->image_id, '_wp_attachment_metadata', array( 'file' => '2026/01/name.jpg', 'width' => 100, 'height' => 100 ) );
		update_option( 'my_option', 'https:\/\/example.test\/uploads\/2026\/01\/name-scaled.jpg' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A relative file path reference in a post excerpt counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_relative_file_path_in_post_excerpt_is_in_use() {
		update_post_meta( $this->image_id, '_wp_attachment_metadata', array( 'file' => '2026/01/name.jpg', 'width' => 100, 'height' => 100 ) );
		$other = wetu_test_insert_post( 'tour', 0, '' );
		$GLOBALS['wetu_test_store']['posts'][ $other ]['post_excerpt'] = 'See https://example.test/uploads/2026/01/name.jpg';

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A relative file path reference in a term description counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_relative_file_path_in_term_description_is_in_use() {
		update_post_meta( $this->image_id, '_wp_attachment_metadata', array( 'file' => '2026/01/name.jpg', 'width' => 100, 'height' => 100 ) );
		wetu_test_add_term_taxonomy( 5, 'destination', 'Image: 2026/01/name.jpg' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A different file with the same prefix does not match.
	 *
	 * @since 1.5.5
	 */
	public function test_different_file_with_same_prefix_does_not_match() {
		update_post_meta( $this->image_id, '_wp_attachment_metadata', array( 'file' => '2026/01/name.jpg', 'width' => 100, 'height' => 100 ) );
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, 'some_field', 'https://example.test/uploads/2026/01/name-2.jpg' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A scaled original matches a resized URL without -scaled in post content.
	 *
	 * @since 1.5.5
	 */
	public function test_scaled_original_matches_resized_url_without_scaled() {
		update_post_meta( $this->image_id, '_wp_attachment_metadata', array( 'file' => '2026/01/name-scaled.jpg', 'width' => 100, 'height' => 100 ) );
		wetu_test_insert_post( 'page', 0, '<img src="https://example.test/uploads/2026/01/name-300x200.jpg">' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A different file name2.jpg does not match name.jpg.
	 *
	 * @since 1.5.5
	 */
	public function test_different_file_without_separator_does_not_match() {
		update_post_meta( $this->image_id, '_wp_attachment_metadata', array( 'file' => '2026/01/name.jpg', 'width' => 100, 'height' => 100 ) );
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, 'some_field', 'https://example.test/uploads/2026/01/name2.jpg' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A whole number inside unrelated text does not match.
	 *
	 * @since 1.5.5
	 */
	public function test_whole_number_inside_text_does_not_match() {
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, 'note', 'see image ' . $this->image_id . ' here' );

		$this->assertFalse( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A JSON "id":ID reference in post meta counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_json_id_reference_in_post_meta_is_in_use() {
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, 'image_data', '{"id": ' . $this->image_id . '}' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A JSON "ids":[...] reference in post meta counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_json_ids_reference_in_post_meta_is_in_use() {
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, 'image_data', '{"ids": [11, ' . $this->image_id . ']}' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A gallery shortcode include= reference counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_gallery_shortcode_include_is_in_use() {
		wetu_test_insert_post( 'page', 0, '[gallery include="' . $this->image_id . ',22"]' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}

	/**
	 * A relative file path reference in post content counts as in use.
	 *
	 * @since 1.5.5
	 */
	public function test_relative_file_path_in_post_content_is_in_use() {
		update_post_meta( $this->image_id, '_wp_attachment_metadata', array( 'file' => '2026/01/name.jpg', 'width' => 100, 'height' => 100 ) );
		wetu_test_insert_post( 'page', 0, '<img src="https://example.test/uploads/2026/01/name-scaled.jpg">' );

		$this->assertTrue( $this->importer->is_image_being_used( $this->image_id, $this->post_id ) );
	}
}
