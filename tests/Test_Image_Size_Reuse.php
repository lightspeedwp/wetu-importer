<?php
/**
 * Reuse by url_fragment must respect requested size/crop (banner vs featured vs gallery).
 */
class Test_Image_Size_Reuse extends PHPUnit\Framework\TestCase {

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
	 * Builds a test importer that records downloads and attachment dimensions.
	 *
	 * @since 1.5.5
	 *
	 * @return LSX_WETU_Importer
	 */
	private function importer() {
		$importer          = new class() extends LSX_WETU_Importer {
			public $downloads = 0;
			public function attach_external_image2( $url = null, $post_id = null, $thumb = null, $filename = null, $post_data = array() ) {
				$this->downloads++;
				$id = wetu_test_insert_post( 'attachment', $post_id );
				// Record dimensions based on URL for the metadata fallback tests.
				if ( false !== strpos( (string) $url, '1920x600' ) ) {
					update_post_meta( $id, '_wp_attachment_metadata', array( 'width' => 1920, 'height' => 600 ) );
				} elseif ( false !== strpos( (string) $url, '800x600' ) ) {
					update_post_meta( $id, '_wp_attachment_metadata', array( 'width' => 800, 'height' => 600 ) );
				} else {
					update_post_meta( $id, '_wp_attachment_metadata', array( 'width' => 1200, 'height' => 800 ) );
				}
				return $id;
			}
		};
		$importer->options = array( 'image_replacing' => 'on', 'scaling' => 'raw', 'width' => '1200', 'height' => '800' );
		return $importer;
	}

	/**
	 * A banner-sized image is not reused for a gallery/default crop.
	 *
	 * @since 1.5.5
	 */
	public function test_banner_image_is_not_reused_for_gallery_crop() {
		$importer = $this->importer();
		$image    = array( 'url_fragment' => 'A/1/photo.jpg' );

		$banner_id = $importer->attach_image(
			$image,
			$this->post_id,
			array(
				'width'    => '1920',
				'height'   => '600',
				'cropping' => 'c',
			)
		);

		$gallery_id = $importer->attach_image( $image, $this->post_id );

		$this->assertNotSame( $banner_id, $gallery_id );
		$this->assertSame( 2, $importer->downloads );
	}

	/**
	 * The same size and crop is reused.
	 *
	 * @since 1.5.5
	 */
	public function test_same_size_and_crop_is_reused() {
		$importer = $this->importer();
		$image    = array( 'url_fragment' => 'A/1/photo.jpg' );

		$first  = $importer->attach_image( $image, $this->post_id, array( 'width' => '800', 'height' => '600', 'cropping' => 'h' ) );
		$second = $importer->attach_image( $image, $this->post_id, array( 'width' => '800', 'height' => '600', 'cropping' => 'h' ) );

		$this->assertSame( $first, $second );
		$this->assertSame( 1, $importer->downloads );
	}

	/**
	 * An older attachment without size meta is reused only when explicit dimensions match.
	 *
	 * @since 1.5.5
	 */
	public function test_older_attachment_without_size_meta_explicit_request_matches_dimensions() {
		$importer = $this->importer();
		$image    = array( 'url_fragment' => 'A/1/photo.jpg' );

		// Simulate an older banner import: has lsx_wetu_id but no lsx_wetu_size.
		$old = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $old, 'lsx_wetu_id', 'A/1/photo.jpg' );
		update_post_meta( $old, '_wp_attachment_metadata', array( 'width' => 1920, 'height' => 600 ) );

		$banner_id = $importer->attach_image( $image, $this->post_id, array( 'width' => '1920', 'height' => '600', 'cropping' => 'c' ) );
		$this->assertSame( $old, $banner_id );
		$this->assertSame( 0, $importer->downloads );

		// A default-size request must not reuse the banner-sized old attachment.
		$gallery_id = $importer->attach_image( $image, $this->post_id );
		$this->assertNotSame( $old, $gallery_id );
		$this->assertSame( 1, $importer->downloads );
	}

	/**
	 * A trashed attachment is not reused.
	 *
	 * @since 1.5.5
	 */
	public function test_trashed_attachment_is_not_reused() {
		$importer = $this->importer();
		$image    = array( 'url_fragment' => 'A/1/photo.jpg' );

		$first = $importer->attach_image( $image, $this->post_id );
		$GLOBALS['wetu_test_store']['posts'][ $first ]['post_status'] = 'trash';

		$second = $importer->attach_image( $image, $this->post_id );

		$this->assertNotSame( $first, $second );
		$this->assertSame( 2, $importer->downloads );
	}

	/**
	 * H-mode reuses an older attachment by matching height.
	 *
	 * @since 1.5.5
	 */
	public function test_h_mode_reuses_older_attachment_by_height() {
		$importer = $this->importer();
		$image    = array( 'url_fragment' => 'A/1/photo.jpg' );

		$old = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $old, 'lsx_wetu_id', 'A/1/photo.jpg' );
		update_post_meta( $old, '_wp_attachment_metadata', array( 'width' => 835, 'height' => 600 ) );

		$matched = $importer->attach_image( $image, $this->post_id, array( 'width' => '800', 'height' => '600', 'cropping' => 'h' ) );

		$this->assertSame( $old, $matched );
		$this->assertSame( 0, $importer->downloads );
	}

	/**
	 * W-mode reuses an older attachment by matching width.
	 *
	 * @since 1.5.5
	 */
	public function test_w_mode_reuses_older_attachment_by_width() {
		$importer = $this->importer();
		$image    = array( 'url_fragment' => 'A/1/photo.jpg' );

		$old = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $old, 'lsx_wetu_id', 'A/1/photo.jpg' );
		update_post_meta( $old, '_wp_attachment_metadata', array( 'width' => 800, 'height' => 533 ) );

		$matched = $importer->attach_image( $image, $this->post_id, array( 'width' => '800', 'height' => '600', 'cropping' => 'w' ) );

		$this->assertSame( $old, $matched );
		$this->assertSame( 0, $importer->downloads );
	}

	/**
	 * C-mode requires exact dimensions for an older attachment.
	 *
	 * @since 1.5.5
	 */
	public function test_c_mode_requires_exact_dimensions_for_older_attachment() {
		$importer = $this->importer();
		$image    = array( 'url_fragment' => 'A/1/photo.jpg' );

		$old = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $old, 'lsx_wetu_id', 'A/1/photo.jpg' );
		update_post_meta( $old, '_wp_attachment_metadata', array( 'width' => 835, 'height' => 600 ) );

		$matched = $importer->attach_image( $image, $this->post_id, array( 'width' => '800', 'height' => '600', 'cropping' => 'c' ) );

		$this->assertNotSame( $old, $matched );
		$this->assertSame( 1, $importer->downloads );
	}

	/**
	 * A banner-sized attachment is not reused for a narrower request.
	 *
	 * @since 1.5.5
	 */
	public function test_banner_not_reused_for_narrower_request() {
		$importer = $this->importer();
		$image    = array( 'url_fragment' => 'A/1/photo.jpg' );

		$banner = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $banner, 'lsx_wetu_id', 'A/1/photo.jpg' );
		update_post_meta( $banner, '_wp_attachment_metadata', array( 'width' => 1920, 'height' => 600 ) );

		$matched = $importer->attach_image( $image, $this->post_id, array( 'width' => '800', 'height' => '600', 'cropping' => 'c' ) );

		$this->assertNotSame( $banner, $matched );
		$this->assertSame( 1, $importer->downloads );
	}

	/**
	 * A legacy 1920x600 banner is not reused for an h-mode request with a different width.
	 *
	 * @since 1.5.5
	 */
	public function test_legacy_banner_not_reused_for_h_mode_request_with_different_width() {
		$importer = $this->importer();

		$banner = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $banner, 'lsx_wetu_id', 'A/1/photo.jpg' );
		update_post_meta( $banner, '_wp_attachment_metadata', array( 'width' => 1920, 'height' => 600 ) );

		$matched = $importer->get_existing_wetu_attachment(
			'A/1/photo.jpg',
			$this->post_id,
			array( 'width' => '800', 'height' => '600', 'cropping' => 'h' )
		);

		$this->assertSame( 0, $matched );
	}

	/**
	 * Default-size requests reuse a slightly different older non-banner attachment.
	 *
	 * @since 1.5.5
	 */
	public function test_default_size_reuses_slightly_different_older_attachment() {
		$importer = $this->importer();
		$image    = array( 'url_fragment' => 'A/1/photo.jpg' );

		$old = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $old, 'lsx_wetu_id', 'A/1/photo.jpg' );
		update_post_meta( $old, '_wp_attachment_metadata', array( 'width' => 1100, 'height' => 750 ) );

		$matched = $importer->attach_image( $image, $this->post_id );

		$this->assertSame( $old, $matched );
		$this->assertSame( 0, $importer->downloads );
	}

	/**
	 * Default-size requests skip an older attachment smaller than half the mode dimension.
	 *
	 * @since 1.5.5
	 */
	public function test_default_size_skips_older_attachment_smaller_than_half() {
		$importer = $this->importer();
		$image    = array( 'url_fragment' => 'A/1/photo.jpg' );

		$old = wetu_test_insert_post( 'attachment', $this->post_id );
		add_post_meta( $old, 'lsx_wetu_id', 'A/1/photo.jpg' );
		update_post_meta( $old, '_wp_attachment_metadata', array( 'width' => 400, 'height' => 300 ) );

		$matched = $importer->attach_image( $image, $this->post_id );

		$this->assertNotSame( $old, $matched );
		$this->assertSame( 1, $importer->downloads );
	}

	/**
	 * Replace-off: a banner-sized attachment is not reused for a gallery request at a different size.
	 *
	 * @since 1.5.5
	 * @return void
	 */
	public function test_replace_off_banner_not_reused_for_gallery_different_size() {
		$importer                              = $this->importer();
		$importer->options['image_replacing']  = '';
		$image                                 = array( 'url_fragment' => 'A/1/photo.jpg' );

		$banner_id = $importer->attach_image(
			$image,
			$this->post_id,
			array(
				'width'    => '1920',
				'height'   => '600',
				'cropping' => 'c',
			)
		);

		$gallery_id = $importer->attach_image( $image, $this->post_id );

		$this->assertNotSame( $banner_id, $gallery_id );
		$this->assertSame( 2, $importer->downloads );
		$this->assertSame( 'c|1920|600', get_post_meta( $banner_id, 'lsx_wetu_size', true ) );
		$this->assertSame( 'h|1200|800', get_post_meta( $gallery_id, 'lsx_wetu_size', true ) );
	}
}
