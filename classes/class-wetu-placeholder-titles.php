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
	 * @param int      $post_id Post ID.
	 * @param int      $attempt Attempt number, from 1.
	 * @param int|null $delay   Seconds from now. Defaults to at least DELAY * attempt; a shared reserved slot may postpone it further.
	 * @return bool Whether a job was scheduled.
	 */
	public static function schedule( $post_id, $attempt = 1, $delay = null ) {
		if ( ! function_exists( 'as_schedule_single_action' ) || empty( $post_id ) ) {
			return false;
		}
		$args = array( (int) $post_id, (int) $attempt );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::HOOK, $args, self::GROUP ) ) {
			return false;
		}
		if ( null === $delay ) {
			$delay     = self::DELAY * (int) $attempt;
			$next_slot = (int) get_option( 'lsx_wetu_title_next_slot', 0 );
			$slot      = max( time() + $delay, $next_slot );
			update_option( 'lsx_wetu_title_next_slot', $slot + 2, false );
			$delay = max( $delay, $slot - time() );
		} else {
			$delay = (int) $delay;
		}
		as_schedule_single_action( time() + $delay, self::HOOK, $args, self::GROUP );
		return true;
	}

	/**
	 * Finds posts that still have a placeholder title.
	 *
	 * @param string[] $post_types Post types to look in.
	 * @return array<int, array{ID: int, post_title: string, wetu_id: string}>
	 */
	public static function find( $post_types = self::POST_TYPES ) {
		global $wpdb;
		$post_types = array_values( array_intersect( (array) $post_types, self::POST_TYPES ) );
		if ( empty( $post_types ) ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders -- $in is only %s placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, m.meta_value AS wetu_id
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'lsx_wetu_id'
				WHERE p.post_type IN ( {$in} )
				AND p.post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )
				AND ( TRIM( p.post_title ) = '' OR TRIM( p.post_title ) = TRIM( m.meta_value ) )
				ORDER BY p.ID",
				$post_types
			),
			ARRAY_A
		);

		return self::placeholders_only( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Keeps only the rows whose title is a placeholder, each post once.
	 *
	 * @param array<int, array> $rows Rows with ID, post_title and wetu_id.
	 * @return array<int, array{ID: int, post_title: string, wetu_id: string}>
	 */
	public static function placeholders_only( $rows ) {
		$found = array();
		foreach ( $rows as $row ) {
			$row = (array) $row;
			$id  = (int) $row['ID'];
			if ( isset( $found[ $id ] ) || '' === trim( (string) $row['wetu_id'] ) || ! self::is_placeholder( $row['post_title'], $row['wetu_id'] ) ) {
				continue;
			}
			$found[ $id ] = array(
				'ID'         => $id,
				'post_title' => (string) $row['post_title'],
				'wetu_id'    => (string) $row['wetu_id'],
			);
		}
		return array_values( $found );
	}

	/**
	 * Queues a job for each post, a few seconds apart so Wetu is not sent
	 * them all at once.
	 *
	 * @param int[] $post_ids Post IDs.
	 * @param int   $spacing  Seconds between jobs.
	 * @return int Jobs queued (posts already waiting are left as they are).
	 */
	public static function schedule_many( $post_ids, $spacing = 2 ) {
		$queued = 0;
		foreach ( array_values( $post_ids ) as $i => $post_id ) {
			if ( self::schedule( $post_id, 1, self::DELAY + ( $i * (int) $spacing ) ) ) {
				++$queued;
			}
		}
		return $queued;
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

		$name   = self::fetch_name( $wetu_id );
		$result = '' === $name ? 'failed' : self::fill( $post_id, $name );
		if ( 'failed' === $result ) {
			if ( (int) $attempt < self::MAX_ATTEMPTS ) {
				self::schedule( $post_id, (int) $attempt + 1 );
				return 'retry';
			}
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Log failed title lookups after all retries.
			error_log( sprintf( '[lsx-wetu-importer] Could not fill placeholder title for post %d (WETU ID %s) after %d attempts.', $post_id, $wetu_id, self::MAX_ATTEMPTS ) );
		}
		return $result;
	}

	/**
	 * Sets a post's title to its Wetu name, if it still has its placeholder.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $name    The name Wetu gave.
	 * @return string What happened: renamed, skipped or failed.
	 */
	public static function fill( $post_id, $name ) {
		$name = trim( (string) $name );

		// An editor may have saved a title during the request, so read it again, past this process's cache.
		clean_post_cache( $post_id );
		$wetu_id = (string) get_post_meta( $post_id, 'lsx_wetu_id', true );
		if ( '' === $name || '' === $wetu_id || ! self::is_placeholder( get_post_field( 'post_title', $post_id ), $wetu_id ) ) {
			return 'skipped';
		}

		// wp_update_post() removes slashes, so add them for a name that has a backslash.
		$updated = wp_update_post(
			wp_slash(
				array(
					'ID'         => $post_id,
					'post_title' => $name,
				)
			)
		);
		return empty( $updated ) || is_wp_error( $updated ) ? 'failed' : 'renamed';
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

		$response = wp_remote_get( 'https://wetu.com/API/Pins/' . rawurlencode( $api_key ) . '/Get?ids=' . rawurlencode( (string) $wetu_id ), array( 'timeout' => 30 ) );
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
