<?php
/**
 * Fills in the real names of accommodation and destination posts that a tour
 * import created with only their Wetu ID as the title.
 *
 * The tour import does not ask Wetu for these names itself: one extra request
 * per accommodation makes a large itinerary time out. Instead it schedules one
 * Action Scheduler job per new post, which runs a few seconds later.
 *
 * @package lsx-wetu-importer
 */

namespace lsx\wetu_importer\classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Placeholder title jobs.
 */
class WETU_Placeholder_Titles {

	/**
	 * Action Scheduler hook.
	 *
	 * @var string
	 */
	const HOOK = 'lsx_wetu_fill_placeholder_title';

	/**
	 * Action Scheduler group. Kept apart from the sync group, which is cleared
	 * when the automatic sync is turned off.
	 *
	 * @var string
	 */
	const GROUP = 'lsx_wetu_titles';

	/**
	 * Seconds to wait after the post is created.
	 *
	 * @var int
	 */
	const DELAY = 10;

	/**
	 * Attempts before giving up on a post.
	 *
	 * @var int
	 */
	const MAX_ATTEMPTS = 3;

	/**
	 * Post types this job may rename.
	 *
	 * @var string[]
	 */
	const POST_TYPES = array( 'accommodation', 'destination' );

	/**
	 * Registers the job handler.
	 */
	public static function register() {
		add_action( self::HOOK, array( __CLASS__, 'run' ), 10, 2 );
	}

	/**
	 * Whether a title is a stand-in rather than a real name: empty, or only the
	 * post's own Wetu ID. Any other title, numeric or not, is a real one.
	 *
	 * @param string     $title   Current post title.
	 * @param string|int $wetu_id The post's Wetu ID.
	 * @return bool
	 */
	public static function is_placeholder( $title, $wetu_id ) {
		$title = trim( (string) $title );
		return '' === $title || $title === trim( (string) $wetu_id );
	}

	/**
	 * Schedules a name lookup for a post, unless one is already waiting.
	 *
	 * @param int $post_id Post ID.
	 * @param int $attempt Attempt number, from 1.
	 * @return bool Whether a job was scheduled.
	 */
	public static function schedule( $post_id, $attempt = 1 ) {
		if ( ! function_exists( 'as_schedule_single_action' ) || empty( $post_id ) ) {
			return false;
		}
		$args = array( (int) $post_id, (int) $attempt );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
			return false;
		}
		as_schedule_single_action( time() + ( self::DELAY * $attempt ), self::HOOK, $args, self::GROUP );
		return true;
	}

	/**
	 * Job handler: asks Wetu for the name and sets it as the title, if the post
	 * still has its placeholder.
	 *
	 * @param int $post_id Post ID.
	 * @param int $attempt Attempt number, from 1.
	 * @return string What happened: renamed, skipped, retry or failed.
	 */
	public static function run( $post_id, $attempt = 1 ) {
		$post_id = (int) $post_id;
		if ( ! in_array( get_post_type( $post_id ), self::POST_TYPES, true ) ) {
			return 'skipped';
		}

		$wetu_id = get_post_meta( $post_id, 'lsx_wetu_id', true );
		if ( '' === (string) $wetu_id || ! self::is_placeholder( get_post_field( 'post_title', $post_id ), $wetu_id ) ) {
			return 'skipped';
		}

		$name = self::fetch_name( $wetu_id );
		if ( '' === $name ) {
			if ( (int) $attempt < self::MAX_ATTEMPTS ) {
				self::schedule( $post_id, (int) $attempt + 1 );
				return 'retry';
			}
			return 'failed';
		}

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => $name,
			)
		);
		return 'renamed';
	}

	/**
	 * Gets a pin's name from Wetu.
	 *
	 * @param string $wetu_id Wetu ID.
	 * @return string The name, or '' when Wetu gives none.
	 */
	public static function fetch_name( $wetu_id ) {
		$api_key = self::api_key();
		if ( '' === $api_key ) {
			return '';
		}

		$response = wp_remote_get( 'https://wetu.com/API/Pins/' . rawurlencode( $api_key ) . '/Get?ids=' . rawurlencode( (string) $wetu_id ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || isset( $data['error'] ) || empty( $data[0]['name'] ) ) {
			return '';
		}
		return trim( (string) $data[0]['name'] );
	}

	/**
	 * The Wetu API key, as the importer reads it.
	 *
	 * @return string
	 */
	private static function api_key() {
		if ( defined( 'WETU_API_KEY' ) ) {
			return (string) WETU_API_KEY;
		}
		$options = function_exists( 'lsx_wetu_get_options' ) ? lsx_wetu_get_options() : array();
		return ( is_array( $options ) && ! empty( $options['api_key'] ) ) ? (string) $options['api_key'] : '';
	}
}
