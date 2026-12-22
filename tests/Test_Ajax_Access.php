<?php
/**
 * Searches and imports are only for users who may import, from the importer screen.
 *
 * @package LSX_WETU_Importer
 */

class Test_Ajax_Access extends PHPUnit\Framework\TestCase {

	const HANDLERS = array( 'process_ajax_search', 'process_ajax_import' );

	const IMPORTERS = array(
		'tour'          => LSX_WETU_Importer_Tours::class,
		'accommodation' => LSX_WETU_Importer_Accommodation::class,
		'destination'   => LSX_WETU_Importer_Destination::class,
	);

	protected function setUp(): void {
		wetu_test_reset_store();
	}

	protected function tearDown(): void {
		$_POST    = array();
		$_REQUEST = array();
	}

	/**
	 * Sends a request to a handler, and gives the HTTP status it was stopped with.
	 *
	 * @param string $type    Post type.
	 * @param string $handler Handler method.
	 * @param string $nonce   Nonce sent.
	 * @return int|null Null when it was not stopped.
	 */
	private function send( $type, $handler, $nonce = 'nonce-lsx_wetu_ajax_action' ) {
		// No "action", so a request that is let through does nothing more.
		$_POST    = array( 'type' => $type, 'security' => $nonce );
		$_REQUEST = $_POST;
		ob_start();
		try {
			wetu_test_importer( self::IMPORTERS[ $type ] )->$handler();
			return null;
		} catch ( WETU_Test_Died $died ) {
			return $died->getCode();
		} finally {
			ob_end_clean();
		}
	}

	public function test_a_user_who_may_import_is_let_through() {
		foreach ( array_keys( self::IMPORTERS ) as $type ) {
			foreach ( self::HANDLERS as $handler ) {
				if ( 'destination' === $type || 'process_ajax_search' === $handler ) {
					continue; // These end with die() themselves.
				}
				$this->assertNull( $this->send( $type, $handler ), "$type $handler" );
			}
		}
	}

	public function test_other_users_are_stopped() {
		foreach ( array( array(), array( 'read' ), array( 'edit_posts', 'manage_options' ) ) as $capabilities ) {
			$GLOBALS['wetu_test_capabilities'] = $capabilities;
			foreach ( array_keys( self::IMPORTERS ) as $type ) {
				foreach ( self::HANDLERS as $handler ) {
					$this->assertSame( 403, $this->send( $type, $handler ), "$type $handler" );
				}
			}
		}
		$this->assertSame( array(), $GLOBALS['wetu_test_http_urls'] );
	}

	public function test_a_request_without_the_nonce_is_stopped() {
		foreach ( array_keys( self::IMPORTERS ) as $type ) {
			foreach ( self::HANDLERS as $handler ) {
				$this->assertSame( 403, $this->send( $type, $handler, 'wrong' ), "$type $handler" );
			}
		}
	}

	public function test_logged_out_requests_have_no_handler() {
		$this->assertStringNotContainsString( 'nopriv', file_get_contents( dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer.php' ) );
	}
}
