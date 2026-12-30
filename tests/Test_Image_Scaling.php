<?php
class Test_Image_Scaling extends PHPUnit\Framework\TestCase {

	/**
	 * Raw scaling falls back to height mode so imports do not hit the broken raw endpoint.
	 *
	 * @since 1.5.5
	 */
	public function test_raw_scaling_uses_height_mode() {
		$importer          = new LSX_WETU_Importer();
		$importer->options = array(
			'scaling' => 'raw',
			'width'   => '1200',
			'height'  => '800',
		);

		$this->assertSame(
			'https://wetu.com/ImageHandler/h1200x800/',
			$importer->get_scaling_url()
		);
	}

	/**
	 * An explicit non-raw scaling mode is preserved.
	 *
	 * @since 1.5.5
	 */
	public function test_explicit_scaling_is_preserved() {
		$importer          = new LSX_WETU_Importer();
		$importer->options = array(
			'scaling' => 'c',
			'width'   => '1200',
			'height'  => '800',
		);

		$this->assertSame(
			'https://wetu.com/ImageHandler/c1200x800/',
			$importer->get_scaling_url()
		);
	}
}
