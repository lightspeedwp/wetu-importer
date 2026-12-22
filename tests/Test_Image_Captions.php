<?php
/**
 * Checks the caption a WETU image gets when it is downloaded. These run the real
 * attach_image(). Only the download is replaced.
 *
 * @package LSX_WETU_Importer
 */

class Test_Image_Captions_Importer extends LSX_WETU_Importer_Accommodation {

	/** @var array[] The post data given to each download. */
	public $downloads = array();

	public function get_scaling_url( $args = array() ) {
		return 'https://wetu.test/';
	}

	public function attach_external_image2( $url = null, $post_id = null, $thumb = null, $filename = null, $post_data = array() ) {
		$this->downloads[] = $post_data;
		return wetu_test_insert_post( 'attachment', $post_id );
	}
}

class Test_Image_Captions extends PHPUnit\Framework\TestCase {

	/** @var Test_Image_Captions_Importer */
	private $importer;

	protected function setUp(): void {
		wetu_test_reset_store();
		$this->importer          = wetu_test_importer( Test_Image_Captions_Importer::class );
		$this->importer->options = array( 'image_replacing' => 'on' );
	}

	/**
	 * WETU descriptions and section names, and the caption each pair gives.
	 *
	 * @return array[]
	 */
	public static function captions() {
		return array(
			'section name wins over description' => array( 'A view', 'Rooms', 'Rooms' ),
			'section name only'                  => array( '', 'Rooms', 'Rooms' ),
			'description only'                   => array( 'A view', '', 'A view' ),
			'neither'                            => array( '', '', '' ),
			'HTML removed from section name'     => array( 'A view', '<b>Rooms</b>', 'Rooms' ),
			'HTML removed from description'      => array( '<p>A <em>view</em></p>', '', 'A view' ),
			'section name with only HTML'        => array( 'A view', '<p></p>', 'A view' ),
		);
	}

	#[PHPUnit\Framework\Attributes\DataProvider( 'captions' )]
	public function test_downloaded_image_gets_its_caption( $description, $section, $caption ) {
		$this->importer->attach_image(
			array(
				'url_fragment' => '1/a.jpg',
				'description'  => $description,
				'section'      => $section,
			),
			10
		);

		$this->assertCount( 1, $this->importer->downloads );
		$this->assertSame( $caption, $this->importer->downloads[0]['post_excerpt'] ?? '' );
	}

	public function test_image_without_caption_fields_is_downloaded() {
		$this->assertNotFalse( $this->importer->attach_image( array( 'url_fragment' => '1/a.jpg' ), 10 ) );
		$this->assertSame( '', $this->importer->downloads[0]['post_excerpt'] ?? '' );
	}

	public function test_reused_images_keep_their_captions() {
		$image    = array(
			'url_fragment' => '1/a.jpg',
			'description'  => 'From WETU',
		);
		$image_id = wetu_test_insert_post( 'attachment', 10 );
		add_post_meta( $image_id, 'lsx_wetu_id', '1/a.jpg' );
		$GLOBALS['wetu_test_store']['posts'][ $image_id ]['post_excerpt'] = 'Edited';

		// A room image that this post already has.
		$this->assertSame( $image_id, $this->importer->attach_image( $image, 10, false, false, true ) );

		// Any image, when "Replace Images" is off.
		$this->importer->options           = array();
		$this->importer->found_attachments = array( $image_id => 'a' );
		$this->assertSame( $image_id, $this->importer->attach_image( $image, 10 ) );

		$this->assertSame( array(), $this->importer->downloads );
		$this->assertSame( 'Edited', $GLOBALS['wetu_test_store']['posts'][ $image_id ]['post_excerpt'] );
	}
}
