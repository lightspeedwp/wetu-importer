<?php
/**
 * Checks which WETU images become a tour's featured and banner images. These run
 * the real set_featured_image() and set_banner_image(). Only the download is replaced.
 *
 * @package LSX_WETU_Importer
 */

class Test_Tour_Images_Importer extends LSX_WETU_Importer_Tours {

	/** @var string[] The WETU images "downloaded". */
	public $attached = array();

	/** @var string[] WETU images that fail to download. */
	public $failing = array();

	public function attach_image( $v = false, $parent_id = 0, $image_sizes = false, $banner = false, $reuse_existing = false ) {
		$this->attached[] = $v['url_fragment'];
		return in_array( $v['url_fragment'], $this->failing, true ) ? false : 500 + count( $this->attached );
	}

	public function check_if_image_is_used( $v ) {
		return false;
	}
}

class Test_Tour_Images extends PHPUnit\Framework\TestCase {

	/** @var Test_Tour_Images_Importer */
	private $importer;

	/** @var int */
	private $post_id;

	protected function setUp(): void {
		wetu_test_reset_store();
		$this->importer          = wetu_test_importer( Test_Tour_Images_Importer::class );
		$this->importer->options = array( 'enable_tour_featured_random' => '' );
		$this->post_id           = wetu_test_insert_post( 'tour' );
	}

	/**
	 * WETU data with these images.
	 *
	 * @param string ...$fragments Image URL fragments.
	 * @return array
	 */
	private function data( ...$fragments ) {
		$images = array();
		foreach ( $fragments as $fragment ) {
			$images[] = array( 'url_fragment' => $fragment );
		}
		return array( array( 'content' => array( 'images' => $images ) ) );
	}

	public function test_featured_image_is_the_first_that_downloads() {
		$this->importer->failing = array( 'a.jpg' );

		$this->assertTrue( $this->importer->set_featured_image( $this->data( 'a.jpg', 'b.jpg', 'c.jpg' ), $this->post_id ) );
		$this->assertSame( array( 'a.jpg', 'b.jpg' ), $this->importer->attached );
		$this->assertEquals( 502, get_post_meta( $this->post_id, '_thumbnail_id', true ) );
	}

	public function test_banner_skips_the_first_image() {
		$this->assertTrue( $this->importer->set_banner_image( $this->data( 'a.jpg', 'b.jpg', 'c.jpg' ), $this->post_id ) );
		$this->assertSame( array( 'b.jpg' ), $this->importer->attached );
		$this->assertSame( array( 'banner_image' => array( 'cmb-field-0' => 501 ) ), get_post_meta( $this->post_id, 'image_group', true ) );
	}

	public function test_no_image_is_set_when_every_download_fails() {
		$this->importer->failing = array( 'a.jpg', 'b.jpg' );

		$this->assertFalse( $this->importer->set_featured_image( $this->data( 'a.jpg', 'b.jpg' ), $this->post_id ) );
		$this->assertFalse( $this->importer->set_banner_image( $this->data( 'a.jpg', 'b.jpg' ), $this->post_id ) );
		$this->assertSame( array(), get_post_meta( $this->post_id, '_thumbnail_id' ) );
		$this->assertSame( array(), get_post_meta( $this->post_id, 'image_group' ) );
	}
}
