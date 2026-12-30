<?php
/**
 * Gallery import must not delete before a successful download, must reuse unchanged
 * images (by url_fragment/lsx_wetu_id), and must not delete images still used elsewhere.
 */
class Test_Gallery_Replace extends PHPUnit\Framework\TestCase {

	private $post_id;
	private $importer;

	/**
	 * Sets up a fresh store and importer for each test.
	 *
	 * @since 1.5.5
	 */
	protected function setUp(): void {
		wetu_test_reset_store();
		$this->post_id  = wetu_test_insert_post( 'accommodation' );
		$this->importer = new class() extends LSX_WETU_Importer {
			public $fail_urls = array();
			public $downloads = 0;
			public function attach_external_image2( $url = null, $post_id = null, $thumb = null, $filename = null, $post_data = array() ) {
				foreach ( $this->fail_urls as $needle ) {
					if ( false !== strpos( (string) $url, $needle ) ) {
						return new WP_Error( 'download_failed', 'fail' );
					}
				}
				$this->downloads++;
				return wetu_test_insert_post( 'attachment', $post_id );
			}
		};
		$this->importer->options = array( 'image_replacing' => 'on', 'scaling' => 'raw', 'width' => '1200', 'height' => '800' );
	}

	/**
	 * Builds WETU gallery data for the given fragments.
	 *
	 * @since 1.5.5
	 *
	 * @param array $fragments URL fragments.
	 * @return array
	 */
	private function data( $fragments ) {
		$images = array();
		foreach ( $fragments as $fragment ) {
			$images[] = array( 'url_fragment' => $fragment );
		}
		return array( array( 'content' => array( 'images' => $images ) ) );
	}

	/**
	 * A failed gallery download keeps the existing gallery.
	 *
	 * @since 1.5.5
	 */
	public function test_failed_download_keeps_existing_gallery() {
		// Seed an existing gallery.
		$old = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $old, 'lsx_wetu_id', 'a/old.jpg' );
		update_post_meta( $this->post_id, 'gallery', array( $old => 'https://example.test/uploads/' . $old . '.jpg' ) );

		$this->importer->fail_urls = array( 'new.jpg' );
		$this->importer->create_main_gallery( $this->data( array( 'a/new.jpg' ) ), $this->post_id );

		$this->assertSame( array( $old => 'https://example.test/uploads/' . $old . '.jpg' ), get_post_meta( $this->post_id, 'gallery', true ) );
		$this->assertSame( 'attachment', get_post_type( $old ) );
	}

	/**
	 * Re-import with replace on reuses an unchanged image and does not duplicate it.
	 *
	 * @since 1.5.5
	 */
	public function test_reimport_reuses_unchanged_image_and_does_not_duplicate() {
		$this->importer->create_main_gallery( $this->data( array( 'a/one.jpg' ) ), $this->post_id );
		$first_gallery = get_post_meta( $this->post_id, 'gallery', true );
		$this->assertCount( 1, $first_gallery );
		$first_id             = array_key_first( $first_gallery );
		$downloads_after_first = $this->importer->downloads;

		// Re-import same source with replace ON.
		$this->importer->create_main_gallery( $this->data( array( 'a/one.jpg' ) ), $this->post_id );
		$second_gallery = get_post_meta( $this->post_id, 'gallery', true );

		$this->assertCount( 1, $second_gallery );
		$this->assertSame( $first_id, array_key_first( $second_gallery ) );
		$this->assertSame( $downloads_after_first, $this->importer->downloads, 'unchanged image was downloaded again' );
		$this->assertCount( 1, wetu_test_attachment_ids(), 'duplicate attachment created' );
	}

	/**
	 * Re-import with replace off reuses an unchanged image and does not duplicate it.
	 *
	 * @since 1.5.5
	 */
	public function test_reimport_reuses_unchanged_image_with_replace_off() {
		$this->importer->options['image_replacing'] = '';
		$this->importer->create_main_gallery( $this->data( array( 'a/one.jpg' ) ), $this->post_id );
		$first_id              = array_key_first( get_post_meta( $this->post_id, 'gallery', true ) );
		$downloads_after_first = $this->importer->downloads;

		$this->importer->create_main_gallery( $this->data( array( 'a/one.jpg' ) ), $this->post_id );

		$this->assertSame( $first_id, array_key_first( get_post_meta( $this->post_id, 'gallery', true ) ) );
		$this->assertSame( $downloads_after_first, $this->importer->downloads );
		$this->assertCount( 1, wetu_test_attachment_ids() );
	}

	/**
	 * A replaced gallery image still used elsewhere is not deleted.
	 *
	 * @since 1.5.5
	 */
	public function test_replaced_gallery_image_used_elsewhere_is_not_deleted() {
		$this->importer->create_main_gallery( $this->data( array( 'a/one.jpg' ) ), $this->post_id );
		$old_id = array_key_first( get_post_meta( $this->post_id, 'gallery', true ) );

		// Use the old image elsewhere.
		$other = wetu_test_insert_post( 'tour' );
		add_post_meta( $other, '_thumbnail_id', $old_id );

		$this->importer->create_main_gallery( $this->data( array( 'a/two.jpg' ) ), $this->post_id );

		$gallery = get_post_meta( $this->post_id, 'gallery', true );
		$this->assertSame( 'attachment', get_post_type( $old_id ), 'in-use attachment was deleted' );
		$this->assertArrayNotHasKey( $old_id, $gallery );
		$this->assertCount( 1, $gallery );
		$this->assertNotSame( $old_id, array_key_first( $gallery ) );
	}
}
