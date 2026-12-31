<?php
/**
 * WETU response validation helpers.
 *
 * @package LSX_WETU_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and normalises WETU API responses.
 */
trait LSX_WETU_Importer_Validation {

	/**
	 * Returns the WETU API error message when the response is an error payload.
	 *
	 * @param mixed $data Decoded response.
	 * @return string
	 */
	public function get_wetu_error_message( $data ) {
		if ( is_array( $data ) ) {
			if ( isset( $data['error'] ) && '' !== trim( (string) $data['error'] ) ) {
				return (string) $data['error'];
			}
			if ( isset( $data[0] ) && is_array( $data[0] ) && isset( $data[0]['error'] ) && '' !== trim( (string) $data[0]['error'] ) ) {
				return (string) $data[0]['error'];
			}
		}
		return '';
	}

	/**
	 * Builds a user-facing message for a WETU API failure.
	 *
	 * @param string $reason Error reason.
	 * @return string
	 */
	public function get_wetu_error_user_message( $reason = '' ) {
		$reason = trim( (string) $reason );
		if ( '' === $reason ) {
			$reason = esc_html__( 'The WETU API returned an invalid response.', 'lsx-wetu-importer' );
		}
		return sprintf(
			/* translators: %s: WETU API error reason. */
			esc_html__( 'WETU API error: %s. The API key may not have access to this content.', 'lsx-wetu-importer' ),
			$reason
		);
	}

	/**
	 * Logs and stores a WETU API error for administrators.
	 *
	 * @param string $reason Error reason.
	 * @return string
	 */
	public function report_wetu_error( $reason = '' ) {
		$message   = $this->get_wetu_error_user_message( $reason );
		$sanitized = preg_replace( '#https?://[^\s"\']+#i', '[url removed]', wp_strip_all_tags( $message ) );
		error_log( 'LSX WETU Importer: ' . $sanitized ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		set_transient( 'lsx_wetu_importer_last_error', $sanitized, 5 * MINUTE_IN_SECONDS );
		return $sanitized;
	}

	/**
	 * Normalises a WETU pin response (accommodation/destination) to a single record.
	 *
	 * @param mixed $data Decoded response.
	 * @return array|false
	 */
	public function normalize_wetu_pin_record( $data ) {
		if ( ! is_array( $data ) || empty( $data ) ) {
			return false;
		}
		if ( '' !== $this->get_wetu_error_message( $data ) ) {
			return false;
		}
		$record = $data;
		if ( isset( $data[0] ) && is_array( $data[0] ) ) {
			$record = $data[0];
		}
		if ( ! is_array( $record ) || empty( $record ) ) {
			return false;
		}
		if ( ! isset( $record['name'] ) && ! isset( $record['id'] ) && ! isset( $record['content'] ) && ! isset( $record['type'] ) ) {
			return false;
		}
		return $record;
	}

	/**
	 * Normalises a WETU tour/itinerary response to a single record.
	 *
	 * @param mixed $data Decoded response.
	 * @return array|false
	 */
	public function normalize_wetu_tour_record( $data ) {
		if ( ! is_array( $data ) || empty( $data ) ) {
			return false;
		}
		if ( '' !== $this->get_wetu_error_message( $data ) ) {
			return false;
		}
		$record = $data;
		if ( isset( $data[0] ) && is_array( $data[0] ) && ( isset( $data[0]['name'] ) || isset( $data[0]['identifier'] ) ) ) {
			$record = $data[0];
		}
		if ( ! is_array( $record ) || empty( $record ) ) {
			return false;
		}
		if ( ! isset( $record['name'] ) && ! isset( $record['identifier'] ) && ! isset( $record['legs'] ) ) {
			return false;
		}
		return $record;
	}
}
