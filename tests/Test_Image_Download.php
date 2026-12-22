<?php
/**
 * Checks how a downloaded WETU image is saved to a temporary file.
 *
 * @package LSX_WETU_Importer
 */

class Test_Image_Download_Importer extends LSX_WETU_Importer_Accommodation {

	public function save( $url, $contents ) {
		return $this->save_temp_image( $url, $contents );
	}
}

/**
 * Records file writes. Like WordPress, it can't write to an empty path.
 */
class Test_Image_Download_Filesystem {

	/** @var array File contents, by path. */
	public $files = array();

	/** @var bool Whether writes succeed. */
	public $writable = true;

	public function put_contents( $file, $contents ) {
		if ( ! $file ) {
			throw new ValueError( 'Path must not be empty' );
		}
		if ( $this->writable ) {
			$this->files[ $file ] = $contents;
		}
		return $this->writable;
	}
}

class Test_Image_Download extends PHPUnit\Framework\TestCase {

	/** @var Test_Image_Download_Importer */
	private $importer;

	/** @var Test_Image_Download_Filesystem */
	private $filesystem;

	protected function setUp(): void {
		$this->importer   = wetu_test_importer( Test_Image_Download_Importer::class );
		$this->filesystem = new Test_Image_Download_Filesystem();

		$GLOBALS['wp_filesystem']           = $this->filesystem;
		$GLOBALS['wetu_test_temp_file']     = '/site-temp/a.tmp';
		$GLOBALS['wetu_test_deleted_files'] = array();
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wp_filesystem'], $GLOBALS['wetu_test_temp_file'], $GLOBALS['wetu_test_deleted_files'] );
	}

	public function test_image_is_saved_to_the_wordpress_temp_file() {
		$this->assertSame( '/site-temp/a.tmp', $this->importer->save( 'https://wetu.test/a.jpg', 'image data' ) );
		$this->assertSame( array( '/site-temp/a.tmp' => 'image data' ), $this->filesystem->files );
	}

	public function test_error_when_no_temp_file_can_be_created() {
		$GLOBALS['wetu_test_temp_file'] = false;

		$this->assertInstanceOf( WP_Error::class, $this->importer->save( 'https://wetu.test/a.jpg', 'image data' ) );
		$this->assertSame( array(), $this->filesystem->files );
	}

	public function test_error_when_the_temp_file_cannot_be_written() {
		$this->filesystem->writable = false;

		$this->assertInstanceOf( WP_Error::class, $this->importer->save( 'https://wetu.test/a.jpg', 'image data' ) );
		$this->assertSame( array( '/site-temp/a.tmp' ), $GLOBALS['wetu_test_deleted_files'] );
	}
}
