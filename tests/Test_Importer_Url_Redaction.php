<?php
/**
 * Tests that importer error messages redact request URLs before they are stored.
 *
 * @package LSX_WETU_Importer
 */

class Test_Importer_Url_Redaction extends PHPUnit\Framework\TestCase {

	public function test_redact_message_removes_request_url() {
		$importer = new LSX_WETU_Importer();

		$this->assertSame(
			'cURL error: [url removed] failed',
			$importer->redact_message( 'cURL error: https://wetu.com/API/Itinerary/SECRET123/V8/List?type=sample failed' )
		);
		$this->assertSame(
			'No URL here',
			$importer->redact_message( 'No URL here' )
		);
	}
}
