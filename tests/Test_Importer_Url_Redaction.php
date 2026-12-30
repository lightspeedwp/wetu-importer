<?php
/**
 * Tests that importer error messages redact request URLs before they are stored.
 *
 * @package LSX_WETU_Importer
 */

use lsx\wetu_importer\classes\WETU_Sync_Rules;

/**
 * URL redaction tests.
 */
class Test_Importer_Url_Redaction extends PHPUnit\Framework\TestCase {

	/**
	 * Redacts request URLs from error messages.
	 *
	 * @return void
	 */
	public function test_redact_message_removes_request_url() {
		$this->assertSame(
			'cURL error: [url removed] failed',
			WETU_Sync_Rules::redact_message( 'cURL error: https://wetu.com/API/Itinerary/SECRET123/V8/List?type=sample failed' )
		);
		$this->assertSame(
			'No URL here',
			WETU_Sync_Rules::redact_message( 'No URL here' )
		);
	}
}
