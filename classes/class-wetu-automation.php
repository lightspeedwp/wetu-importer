<?php
/**
 * Automatic WETU sync, run in the background by WP-Cron and Action Scheduler.
 *
 * On the schedule set on the importer settings screen ("Schedule" and "Sync
 * Hour"), the main sync:
 *
 * 1. asks WETU for the itineraries with any of the "Sync Tags";
 * 2. queues a sync for each published tour WETU changed since its last sync,
 *    and for each tour whose last sync failed;
 * 3. queues an import, published, for each tagged itinerary not on the site;
 * 4. moves published tours no longer in that list to draft, unless "Tours No
 *    Longer in WETU" is set to leave them alone;
 * 5. queues a sync of the accommodation and destinations the tours use.
 *
 * Each sync overwrites the content. Images are not downloaded again: a
 * separate background job only fills in a missing featured image, banner
 * image or gallery. A failed sync is marked Failed, with the error, on the
 * Tours list and the importer's "Sync Status" panel, where it can be retried.
 *
 * @package   lsx\wetu_importer\classes
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 * @link
 * @copyright 2020 LightSpeed
 */

namespace lsx\wetu_importer\classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WETU_Automation class.
 */
class WETU_Automation {

	/**
	 * WP-Cron hook of the main sync.
	 *
	 * @var string
	 */
	const MASTER_HOOK = 'lsx_wetu_master_sync';

	/**
	 * Action Scheduler group of the sync actions.
	 *
	 * @var string
	 */
	const GROUP = 'lsx_wetu_sync';

	/**
	 * Option: the schedule the main sync was last scheduled with.
	 *
	 * @var string
	 */
	const SCHEDULE_OPTION = 'lsx_wetu_sync_schedule';

	/**
	 * Option: the result of the last main sync.
	 *
	 * @var string
	 */
	const LAST_RUN_OPTION = 'lsx_wetu_sync_last_run';

	/**
	 * Option: new tours that failed to import, keyed by WETU ID.
	 *
	 * @var string
	 */
	const FAILED_NEW_OPTION = 'lsx_wetu_sync_failed_new';

	/**
	 * Post meta: the last sync status (see the WETU_Sync_Rules STATUS_ constants).
	 *
	 * @var string
	 */
	const META_STATUS = 'lsx_wetu_sync_status';

	/**
	 * Post meta: the last sync error.
	 *
	 * @var string
	 */
	const META_ERROR = 'lsx_wetu_sync_error';

	/**
	 * Post meta: when the last sync finished, as a Unix timestamp.
	 *
	 * @var string
	 */
	const META_SYNCED = 'lsx_wetu_last_synced';

	/**
	 * Post meta: set when the sync moved a tour to draft because it was gone
	 * from WETU. Used to publish it again if it returns, without relying on the
	 * sync status (which is overwritten with "queued" before the import).
	 *
	 * @var string
	 */
	const META_SYNC_DRAFTED = 'lsx_wetu_sync_drafted';

	/**
	 * Holds class instance
	 *
	 * @since 1.0.0
	 *
	 * @var      object WETU_Automation
	 */
	protected static $instance = null;

	/**
	 * Initialize the plugin by setting localization, filters, and administration functions.
	 *
	 * @since 1.0.0
	 *
	 * @access private
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'init' ) );
	}

	/**
	 * Return an instance of this class.
	 *
	 * @since 1.0.0
	 *
	 * @return    object WETU_Automation    A single instance of this class.
	 */
	public static function get_instance() {
		// If the single instance hasn't been set, set it now.
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register the actions and keep the main sync on its schedule.
	 *
	 * Action Scheduler passes each action's arguments by name, so the
	 * callbacks' parameter names must match the keys queued below.
	 *
	 * @return void
	 */
	public function init() {
		add_action( self::MASTER_HOOK, array( $this, 'run_main_actions' ), 10 );
		add_action( 'transition_post_status', array( $this, 'clear_sync_drafted_marker' ), 10, 3 );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			add_action( 'lsx_wetu_sync_tour', array( $this, 'tour_sync_action' ), 10, 2 );
			add_action( 'lsx_wetu_sync_new_tour', array( $this, 'new_tour_sync_action' ), 10, 1 );
			add_action( 'lsx_wetu_sync_que', array( $this, 'que_sync_action' ), 10 );
			add_action( 'lsx_wetu_sync_pin', array( $this, 'pins_sync_action' ), 10, 2 );
			add_action( 'lsx_wetu_sync_images', array( $this, 'images_sync_action' ), 10, 1 );
		}

		$this->schedule_main_action();
	}

	/**
	 * Schedule the main sync from the "Schedule", "Sync Hour" and "Sync Tags"
	 * settings, and schedule it again when they change.
	 *
	 * Unless "Enable Sync" is ticked and a sync tag is set, the automatic sync
	 * is off and nothing is scheduled.
	 *
	 * @return void
	 */
	public function schedule_main_action() {
		$options  = $this->get_options();
		$schedule = ! empty( $options['cron_schedule'] ) ? $options['cron_schedule'] : 'daily';
		$hour     = WETU_Sync_Rules::sanitize_hour( isset( $options['sync_hour'] ) ? $options['sync_hour'] : '' );

		$signature = ! WETU_Sync_Rules::is_enabled( $options ) ? 'off' : $schedule . '|' . $hour . '|' . wp_timezone_string();
		$next      = wp_next_scheduled( self::MASTER_HOOK );

		if ( get_option( self::SCHEDULE_OPTION ) === $signature && ( 'off' === $signature ) === ( false === $next ) ) {
			return;
		}

		wp_clear_scheduled_hook( self::MASTER_HOOK );

		// Turning the sync off also cancels the tour, pin and image jobs still
		// waiting. Tours left "queued" are synced again when it is turned on.
		if ( 'off' === $signature && function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}

		if ( 'off' !== $signature ) {
			$run = WETU_Sync_Rules::next_run( $schedule, $hour, new \DateTimeImmutable( 'now', wp_timezone() ) );
			wp_schedule_event( $run['timestamp'], $run['recurrence'], self::MASTER_HOOK );
		}

		update_option( self::SCHEDULE_OPTION, $signature, true );
	}

	/**
	 * The main sync: compare the site's tours with WETU's and queue the work.
	 *
	 * @return bool Whether the sync ran.
	 */
	public function run_main_actions() {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			$this->record_run( WETU_Sync_Rules::STATUS_FAILED, __( 'Action Scheduler is not available, so the sync cannot run.', 'lsx-wetu-importer' ) );
			return false;
		}

		$options = $this->get_options();
		$tags    = WETU_Sync_Rules::parse_tags( isset( $options['sync_tags'] ) ? $options['sync_tags'] : '' );

		if ( ! WETU_Sync_Rules::is_enabled( $options ) ) {
			$this->record_run( 'off', __( 'The automatic sync is off: tick Enable Sync and add at least one sync tag to turn it on.', 'lsx-wetu-importer' ) );
			return false;
		}

		$wetu_tours = $this->get_wetu_tours( $tags );

		if ( is_wp_error( $wetu_tours ) ) {
			$this->record_run( WETU_Sync_Rules::STATUS_FAILED, $wetu_tours->get_error_message() . ' ' . __( 'Nothing was changed.', 'lsx-wetu-importer' ) );
			return false;
		}

		if ( empty( $wetu_tours ) ) {
			$this->record_run(
				WETU_Sync_Rules::STATUS_FAILED,
				sprintf(
					/* translators: %s: the sync tags. */
					__( 'WETU returned no itineraries with the tags %s. Nothing was changed.', 'lsx-wetu-importer' ),
					implode( ', ', $tags )
				)
			);
			return false;
		}

		$removed_action = WETU_Sync_Rules::sanitize_removed_action( isset( $options['sync_removed_tours'] ) ? $options['sync_removed_tours'] : '' );
		$plan           = WETU_Sync_Rules::plan( $this->get_site_tours(), $wetu_tours, $removed_action );

		/**
		 * Filter what the main sync does.
		 *
		 * @param array $plan       Tour IDs to 'sync', WETU IDs to 'create', tour IDs to 'draft', and tour IDs
		 *                          without a sync tag to mark 'untagged'.
		 * @param array $wetu_tours WETU's tagged itineraries, keyed by WETU ID.
		 */
		$plan = apply_filters( 'lsx_wetu_sync_plan', $plan, $wetu_tours );

		foreach ( $plan['sync'] as $tour_id ) {
			$this->enqueue_tour_sync( $tour_id );
		}

		foreach ( $plan['create'] as $wetu_id ) {
			$this->enqueue_new_tour( $wetu_id );
		}

		foreach ( $plan['draft'] as $tour_id ) {
			$this->draft_removed_tour( $tour_id );
		}

		$plan += array( 'untagged' => array() );
		foreach ( $plan['untagged'] as $tour_id ) {
			$this->set_status( $tour_id, WETU_Sync_Rules::STATUS_UNTAGGED );
		}

		// Sync the accommodation and destinations the tours queued, once the
		// tour syncs have had time to run.
		if ( false === as_has_scheduled_action( 'lsx_wetu_sync_que', array(), self::GROUP ) ) {
			as_schedule_single_action( time() + HOUR_IN_SECONDS, 'lsx_wetu_sync_que', array(), self::GROUP );
		}

		$this->record_run(
			WETU_Sync_Rules::STATUS_OK,
			sprintf(
				/* translators: 1: tours in WETU, 2: tours queued to sync, 3: new tours queued, 4: tours moved to draft, 5: tours newly marked as not tagged. */
				__( '%1$d tagged itineraries in WETU: %2$d tours queued to sync, %3$d new tours queued to import, %4$d tours moved to draft, %5$d tours newly marked as not tagged in WETU.', 'lsx-wetu-importer' ),
				count( $wetu_tours ),
				count( $plan['sync'] ),
				count( $plan['create'] ),
				count( $plan['draft'] ),
				count( $plan['untagged'] )
			),
			array(
				'wetu'     => count( $wetu_tours ),
				'sync'     => count( $plan['sync'] ),
				'create'   => count( $plan['create'] ),
				'draft'    => count( $plan['draft'] ),
				'untagged' => count( $plan['untagged'] ),
			)
		);

		return true;
	}

	/**
	 * Every tour with a WETU ID, in any status except trash and auto-draft.
	 *
	 * @return array<int, array{id: int, wetu_id: string, post_status: string, modified: mixed, sync_status: string, sync_drafted: int}>
	 */
	public function get_site_tours() {
		$ids = get_posts(
			array(
				'post_type'        => 'tour',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_key'         => 'lsx_wetu_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Runs once per sync.
				'meta_compare'     => 'EXISTS',
			)
		);

		if ( empty( $ids ) ) {
			return array();
		}

		update_meta_cache( 'post', $ids );

		$tours = array();
		foreach ( $ids as $id ) {
			$wetu_id = (string) get_post_meta( $id, 'lsx_wetu_id', true );
			if ( '' === $wetu_id ) {
				continue;
			}
			$tours[] = array(
				'id'           => (int) $id,
				'wetu_id'      => $wetu_id,
				'post_status'  => (string) get_post_status( $id ),
				'modified'     => get_post_meta( $id, 'lsx_wetu_modified_date', true ),
				'sync_status'  => (string) get_post_meta( $id, self::META_STATUS, true ),
				'sync_drafted' => (int) get_post_meta( $id, self::META_SYNC_DRAFTED, true ),
			);
		}

		return $tours;
	}

	/**
	 * WETU's itineraries with any of the tags, keyed by WETU ID.
	 *
	 * One request is made per tag. If any request fails, the whole list is an
	 * error, so a partial list never drafts tours.
	 *
	 * @param string[] $tags The sync tags.
	 * @return array<string, array<string, mixed>>|\WP_Error
	 */
	public function get_wetu_tours( $tags = array() ) {
		$api_key = $this->get_api_key();

		if ( empty( $api_key ) ) {
			return new \WP_Error( 'lsx_wetu_no_api_key', __( 'No WETU API key is set.', 'lsx-wetu-importer' ) );
		}

		$tours = array();

		foreach ( $tags as $tag ) {
			$url = 'https://wetu.com/API/Itinerary/' . rawurlencode( $api_key ) . '/V8/List?' . http_build_query(
				array(
					'type'    => 'Personal',
					'own'     => 'true',
					'results' => 10000,
					'tags'    => $tag,
				)
			);

			$response = wp_remote_get( $url, array( 'timeout' => 60 ) );

			if ( is_wp_error( $response ) ) {
				return new \WP_Error(
					'lsx_wetu_list_failed',
					/* translators: 1: the tag, 2: the error. */
					sprintf( __( 'The WETU tour list for the tag "%1$s" could not be fetched: %2$s', 'lsx-wetu-importer' ), $tag, $this->redact_message( $response->get_error_message() ) )
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( 200 !== $code || ! is_array( $body ) ) {
				return new \WP_Error(
					'lsx_wetu_list_failed',
					/* translators: 1: the tag, 2: the HTTP status code. */
					sprintf( __( 'The WETU tour list for the tag "%1$s" could not be read (HTTP %2$d).', 'lsx-wetu-importer' ), $tag, $code )
				);
			}

			if ( ! empty( $body['itineraries'] ) && is_array( $body['itineraries'] ) ) {
				foreach ( $body['itineraries'] as $itinerary ) {
					if ( is_array( $itinerary ) && ! empty( $itinerary['identifier'] ) ) {
						$tours[ (string) $itinerary['identifier'] ] = $itinerary;
					}
				}
			}
		}

		return $tours;
	}

	/**
	 * Queue a tour sync, unless one is already queued.
	 *
	 * @param int $tour_id The tour ID.
	 * @return void
	 */
	public function enqueue_tour_sync( $tour_id ) {
		$args = array(
			'tour_id'   => (int) $tour_id,
			'overrides' => array(),
		);

		if ( false !== as_has_scheduled_action( 'lsx_wetu_sync_tour', $args, self::GROUP ) ) {
			return;
		}

		// Legacy sync-drafted tours can have STATUS_REMOVED but no marker.
		// Capture ownership before queueing overwrites the status.
		$current_status = (string) get_post_meta( (int) $tour_id, self::META_STATUS, true );
		if ( WETU_Sync_Rules::STATUS_REMOVED === $current_status && 'draft' === get_post_status( (int) $tour_id ) && ! get_post_meta( (int) $tour_id, self::META_SYNC_DRAFTED, true ) ) {
			update_post_meta( (int) $tour_id, self::META_SYNC_DRAFTED, 1 );
		}

		$this->set_status( $tour_id, WETU_Sync_Rules::STATUS_QUEUED );
		$action_id = as_enqueue_async_action( 'lsx_wetu_sync_tour', $args, self::GROUP );
		update_post_meta( $tour_id, 'lsx_wetu_sync_action_id', $action_id );
	}

	/**
	 * Queue the import of a new tour, unless one is already queued.
	 *
	 * @param string $wetu_id The WETU itinerary ID.
	 * @return void
	 */
	public function enqueue_new_tour( $wetu_id ) {
		$args = array( 'wetu_id' => (string) $wetu_id );

		if ( false === as_has_scheduled_action( 'lsx_wetu_sync_new_tour', $args, self::GROUP ) ) {
			as_enqueue_async_action( 'lsx_wetu_sync_new_tour', $args, self::GROUP );
		}
	}

	/**
	 * Queue a sync of an accommodation or destination, unless one is queued.
	 *
	 * Its status is left as it is, so a failed one is synced in full.
	 *
	 * @param int $item_id The post ID.
	 * @return void
	 */
	public function enqueue_pin_sync( $item_id ) {
		$args = array(
			'item_id' => (int) $item_id,
			'gallery' => true,
		);

		if ( false !== as_has_scheduled_action( 'lsx_wetu_sync_pin', $args, self::GROUP ) ) {
			return;
		}

		$action_id = as_enqueue_async_action( 'lsx_wetu_sync_pin', $args, self::GROUP );
		update_post_meta( $item_id, 'lsx_wetu_sync_action_id', $action_id );
	}

	/**
	 * Queue the job that fills in a post's missing images, if any are missing.
	 *
	 * @param int $item_id The tour, accommodation or destination ID.
	 * @return void
	 */
	public function maybe_enqueue_images( $item_id ) {
		// Without Action Scheduler there is no image job; the post is still synced.
		if ( ! function_exists( 'as_enqueue_async_action' ) || empty( $this->get_missing_images( $item_id ) ) ) {
			return;
		}

		$args = array( 'item_id' => (int) $item_id );

		if ( false === as_has_scheduled_action( 'lsx_wetu_sync_images', $args, self::GROUP ) ) {
			as_enqueue_async_action( 'lsx_wetu_sync_images', $args, self::GROUP );
		}
	}

	/**
	 * Move a published tour that is no longer in WETU to draft.
	 *
	 * @param int $tour_id The tour ID.
	 * @return void
	 */
	public function draft_removed_tour( $tour_id ) {
		$result = wp_update_post(
			array(
				'ID'          => (int) $tour_id,
				'post_status' => 'draft',
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			$this->set_status( $tour_id, WETU_Sync_Rules::STATUS_FAILED, __( 'The tour is no longer in WETU, but could not be moved to draft: ', 'lsx-wetu-importer' ) . $result->get_error_message() );
			return;
		}

		// Mark this as the sync's own draft so it can be republished if it returns.
		update_post_meta( (int) $tour_id, self::META_SYNC_DRAFTED, 1 );
		$this->set_status( $tour_id, WETU_Sync_Rules::STATUS_REMOVED, __( 'Moved to draft: the tour is no longer in WETU with a sync tag.', 'lsx-wetu-importer' ) );
	}

	/**
	 * Clear the "drafted by sync" marker, and the "Not in WETU" status, when someone else changes the status.
	 *
	 * The sync writes the marker after its own draft update, so its own
	 * transition does not clear it.
	 *
	 * @param string   $new_status New post status.
	 * @param string   $old_status Old post status.
	 * @param \WP_Post $post       The post.
	 * @return void
	 */
	public function clear_sync_drafted_marker( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ! isset( $post->ID ) ) {
			return;
		}

		if ( get_post_meta( (int) $post->ID, self::META_SYNC_DRAFTED, true ) ) {
			delete_post_meta( (int) $post->ID, self::META_SYNC_DRAFTED );
		}

		// Without this, a later draft would still count as the sync's, and be published.
		if ( 'draft' === $old_status && WETU_Sync_Rules::STATUS_REMOVED === get_post_meta( (int) $post->ID, self::META_STATUS, true ) ) {
			delete_post_meta( (int) $post->ID, self::META_STATUS );
			delete_post_meta( (int) $post->ID, self::META_ERROR );
		}
	}

	/**
	 * The fields the tour sync overwrites. Images are left to the image job,
	 * which only sets a featured or banner image when the tour has none, so a
	 * tour's images are set once, when it is new. Fields the importer
	 * settings keep are removed by WETU_Sync_Rules::apply_content_settings().
	 *
	 * @return string[]
	 */
	public function get_tour_flags() {
		$flags = array(
			'price',
			'description',
			'duration',
			'group_size',
			'category',
			'itineraries',
			'start_end_point',
			'itinerary_description',
			'itinerary_included',
			'itinerary_excluded',
			'room_basis',
			'drinks_basis',
			'accommodation',
			'destination',
		);

		return apply_filters( 'wetu_automation_tour_flags', $flags );
	}

	/**
	 * Action: sync an existing tour.
	 *
	 * @param int      $tour_id   The tour ID.
	 * @param string[] $overrides Fields to sync instead of the default ones.
	 * @return bool Whether the sync worked.
	 */
	public function tour_sync_action( $tour_id, $overrides = array() ) {
		$tour_id = absint( $tour_id );
		$wetu_id = (string) get_post_meta( $tour_id, 'lsx_wetu_id', true );

		if ( '' === $wetu_id ) {
			$this->set_status( $tour_id, WETU_Sync_Rules::STATUS_FAILED, __( 'The tour has no WETU ID.', 'lsx-wetu-importer' ) );
			return false;
		}

		$importable = ! empty( $overrides ) ? (array) $overrides : $this->get_tour_flags();
		$importable = WETU_Sync_Rules::apply_content_settings( $importable, 'tour', $this->get_options() );

		return 0 !== $this->import_tour( $wetu_id, $tour_id, $importable );
	}

	/**
	 * Action: import a new tagged tour from WETU, published.
	 *
	 * @param string $wetu_id The WETU itinerary ID.
	 * @return bool Whether the import worked.
	 */
	public function new_tour_sync_action( $wetu_id ) {
		$wetu_id = sanitize_text_field( (string) $wetu_id );

		if ( '' === $wetu_id ) {
			return false;
		}

		// A tour may have been imported since the action was queued.
		foreach ( $this->get_site_tours() as $tour ) {
			if ( 0 === strcasecmp( $tour['wetu_id'], $wetu_id ) ) {
				$this->forget_failed_new_tour( $wetu_id );
				return true;
			}
		}

		$importable = WETU_Sync_Rules::apply_content_settings( $this->get_tour_flags(), 'tour', $this->get_options(), true );

		return 0 !== $this->import_tour( $wetu_id, 0, $importable );
	}

	/**
	 * Import a WETU itinerary into a tour, and record the result.
	 *
	 * @param string   $wetu_id    The WETU itinerary ID.
	 * @param int      $tour_id    The tour ID, or 0 to create a published tour.
	 * @param string[] $importable The fields to import.
	 * @return int The tour ID, or 0 when the import failed.
	 */
	public function import_tour( $wetu_id, $tour_id, $importable ) {
		return WPML_Compat::run_in_language( $tour_id, fn() => $this->import_tour_in_language( $wetu_id, $tour_id, $importable ) );
	}

	/**
	 * Does the work of import_tour(), once WPML uses the tour's language.
	 *
	 * @param string   $wetu_id    The WETU itinerary ID.
	 * @param int      $tour_id    The tour ID, or 0 to create a published tour.
	 * @param string[] $importable The fields to import.
	 * @return int The tour ID, or 0 when the import failed.
	 */
	private function import_tour_in_language( $wetu_id, $tour_id, $importable ) {
		$id = 0;

		try {
			$data = $this->get_itinerary( $wetu_id );

			if ( is_wp_error( $data ) ) {
				$this->tour_failed( $wetu_id, $tour_id, $data->get_error_message() );
				return 0;
			}

			$importer = new \LSX_WETU_Importer_Tours();
			$id       = $importer->import_row( $data, $wetu_id, 0 === $tour_id ? '0' : $tour_id, false, $importable );

			if ( ! is_numeric( $id ) || (int) $id <= 0 ) {
				$this->tour_failed( $wetu_id, $tour_id, __( 'WordPress could not save the tour.', 'lsx-wetu-importer' ) );
				return 0;
			}

			$id = (int) $id;
			$importer->save_queue();
			$this->schedule_linked_items();

			$modified = WETU_Sync_Rules::to_timestamp( isset( $data['last_modified'] ) ? $data['last_modified'] : '' );
			update_post_meta( $id, 'lsx_wetu_modified_date', 0 !== $modified ? $modified : time() );

			// A tour the sync drafted (gone from WETU) is published again when it returns.
			if ( get_post_meta( $id, self::META_SYNC_DRAFTED, true ) ) {
				// Only while it is still a draft: an editor may have changed it since.
				if ( 'draft' === get_post_status( $id ) ) {
					$published = wp_update_post(
						array(
							'ID'          => $id,
							'post_status' => 'publish',
						),
						true
					);
					if ( is_wp_error( $published ) || 0 === (int) $published ) {
						$message = is_wp_error( $published ) ? $published->get_error_message() : __( 'WordPress could not publish the tour.', 'lsx-wetu-importer' );
						$this->tour_failed( $wetu_id, $id, $message );
						return 0;
					}
				}
				delete_post_meta( $id, self::META_SYNC_DRAFTED );
			}

			$this->set_status( $id, WETU_Sync_Rules::STATUS_OK );
			$this->forget_failed_new_tour( $wetu_id );
			$this->maybe_enqueue_images( $id );

			return $id;
		} catch ( \Throwable $e ) {
			// A new tour may already exist when a later step fails: record the
			// failure on it, so it shows as failed and the next sync retries it.
			$this->tour_failed( $wetu_id, $id > 0 ? $id : $tour_id, $e->getMessage() );
			return 0;
		}
	}

	/**
	 * Schedule the update of the accommodation and destinations a tour sync
	 * found, unless it is already scheduled.
	 *
	 * The tour sync saves them for this job, so it is scheduled after that
	 * save. The main sync schedules the same job an hour ahead before its
	 * tours run, so during a main sync this does nothing; it covers single
	 * tour syncs, such as a Retry or WP-CLI with --queue.
	 *
	 * @return void
	 */
	public function schedule_linked_items() {
		if ( ! function_exists( 'as_schedule_single_action' ) || empty( get_option( 'lsx_wetu_importer_que', array() ) ) ) {
			return;
		}

		if ( false === as_has_scheduled_action( 'lsx_wetu_sync_que', array(), self::GROUP ) ) {
			as_schedule_single_action( time() + 5 * MINUTE_IN_SECONDS, 'lsx_wetu_sync_que', array(), self::GROUP );
		}
	}

	/**
	 * Fetch an itinerary from WETU.
	 *
	 * @param string $wetu_id The WETU itinerary ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function get_itinerary( $wetu_id ) {
		$url      = apply_filters( 'lsx_wetu_language', 'https://wetu.com/API/Itinerary/V8/Get?id=' . rawurlencode( $wetu_id ) );
		$response = wp_remote_get( $url, array( 'timeout' => 60 ) );

		if ( is_wp_error( $response ) ) {
			/* translators: %s: the error. */
			return new \WP_Error( 'lsx_wetu_get_failed', sprintf( __( 'The itinerary could not be fetched from WETU: %s', 'lsx-wetu-importer' ), $this->redact_message( $response->get_error_message() ) ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || ! is_array( $data ) || empty( $data['name'] ) ) {
			/* translators: %d: the HTTP status code. */
			return new \WP_Error( 'lsx_wetu_get_failed', sprintf( __( 'The itinerary could not be read from WETU (HTTP %d).', 'lsx-wetu-importer' ), $code ) );
		}

		return $data;
	}

	/**
	 * Record a failed tour sync or import.
	 *
	 * @param string $wetu_id The WETU itinerary ID.
	 * @param int    $tour_id The tour ID, or 0 for a new tour.
	 * @param string $error   The error.
	 * @return void
	 */
	protected function tour_failed( $wetu_id, $tour_id, $error ) {
		$error = $this->redact_message( $error );
		if ( $tour_id > 0 ) {
			$this->set_status( $tour_id, WETU_Sync_Rules::STATUS_FAILED, $error );
			return;
		}

		$failed             = (array) get_option( self::FAILED_NEW_OPTION, array() );
		$failed[ $wetu_id ] = array(
			'error' => $error,
			'time'  => time(),
		);
		update_option( self::FAILED_NEW_OPTION, $failed, false );
		$this->log( 'wetu_sync_failed', $wetu_id . ': ' . $error );
	}

	/**
	 * Remove a new tour from the failed imports.
	 *
	 * @param string $wetu_id The WETU itinerary ID.
	 * @return void
	 */
	protected function forget_failed_new_tour( $wetu_id ) {
		$failed = (array) get_option( self::FAILED_NEW_OPTION, array() );
		if ( isset( $failed[ $wetu_id ] ) ) {
			unset( $failed[ $wetu_id ] );
			update_option( self::FAILED_NEW_OPTION, $failed, false );
		}
	}

	/**
	 * Action: queue a sync of the accommodation and destinations the tour
	 * syncs found.
	 *
	 * @return void
	 */
	public function que_sync_action() {
		$que = get_option( 'lsx_wetu_importer_que', array() );
		if ( ! empty( $que ) && is_array( $que ) ) {
			foreach ( array_unique( array_map( 'absint', $que ) ) as $item_id ) {
				if ( $item_id > 0 ) {
					$this->enqueue_pin_sync( $item_id );
				}
			}
			delete_option( 'lsx_wetu_importer_que' );
		}
	}

	/**
	 * Action: sync an accommodation or destination.
	 *
	 * @param int  $item_id The post ID.
	 * @param bool $gallery Kept for queued actions; missing galleries are filled in by the image job.
	 * @return bool Whether the sync worked or was not needed.
	 */
	public function pins_sync_action( $item_id = 0, $gallery = false ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Named argument of queued actions.
		return WPML_Compat::run_in_language( $item_id, fn() => $this->sync_pin_in_language( $item_id ) );
	}

	/**
	 * Does the work of pins_sync_action(), once WPML uses the post's language.
	 *
	 * @param int $item_id The post ID.
	 * @return bool Whether the sync worked or was not needed.
	 */
	private function sync_pin_in_language( $item_id ) {
		$item_id = absint( $item_id );

		if ( 0 === $item_id ) {
			return false;
		}

		$post_type = get_post_type( $item_id );
		$wetu_id   = (string) get_post_meta( $item_id, 'lsx_wetu_id', true );

		if ( '' === $wetu_id || ! in_array( $post_type, array( 'accommodation', 'destination' ), true ) ) {
			$this->set_status( $item_id, WETU_Sync_Rules::STATUS_FAILED, __( 'This is not an accommodation or destination with a WETU ID.', 'lsx-wetu-importer' ) );
			return false;
		}

		try {
			$data = $this->get_pin( $wetu_id );

			if ( is_wp_error( $data ) ) {
				$this->set_status( $item_id, WETU_Sync_Rules::STATUS_FAILED, $data->get_error_message() );
				return false;
			}

			// WETU returns a list of pins; the dates are on the first one.
			$wetu_modified = isset( $data[0]['last_modified'] ) ? $data[0]['last_modified'] : '';
			$status        = (string) get_post_meta( $item_id, self::META_STATUS, true );

			if ( ! WETU_Sync_Rules::needs_sync( get_post_meta( $item_id, 'lsx_wetu_modified_date', true ), $wetu_modified, $status ) ) {
				// An earlier import may have saved this date but left the WETU ID as the title.
				WETU_Placeholder_Titles::fill( $item_id, isset( $data[0]['name'] ) ? $data[0]['name'] : '' );
				$this->set_status( $item_id, WETU_Sync_Rules::STATUS_OK );
				$this->maybe_enqueue_images( $item_id );
				return true;
			}

			if ( 'accommodation' === $post_type ) {
				$importable = $this->get_accommodation_flags( array() );
				$importer   = new \LSX_WETU_Importer_Accommodation();
			} else {
				$importable = $this->get_destination_flags( array() );
				$importer   = new \LSX_WETU_Importer_Destination();
			}

			$importable = WETU_Sync_Rules::apply_content_settings( $importable, $post_type, $this->get_options() );
			$response   = $importer->import_row( $data, $wetu_id, $item_id, array(), $importable, array() );
			$importer->remove_from_queue( $response );

			if ( ! is_numeric( $response ) || (int) $response <= 0 ) {
				$this->set_status( $item_id, WETU_Sync_Rules::STATUS_FAILED, __( 'WordPress could not save the post.', 'lsx-wetu-importer' ) );
				return false;
			}

			$modified = WETU_Sync_Rules::to_timestamp( $wetu_modified );
			update_post_meta( $item_id, 'lsx_wetu_modified_date', 0 !== $modified ? $modified : time() );
			$this->set_status( $item_id, WETU_Sync_Rules::STATUS_OK );
			$this->maybe_enqueue_images( $item_id );

			return true;
		} catch ( \Throwable $e ) {
			$this->set_status( $item_id, WETU_Sync_Rules::STATUS_FAILED, $e->getMessage() );
			return false;
		}
	}

	/**
	 * Fetch an accommodation or destination ("pin") from WETU.
	 *
	 * @param string $wetu_id The WETU ID.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	public function get_pin( $wetu_id ) {
		$api_key = $this->get_api_key();

		if ( empty( $api_key ) ) {
			return new \WP_Error( 'lsx_wetu_no_api_key', __( 'No WETU API key is set.', 'lsx-wetu-importer' ) );
		}

		$response = wp_remote_get( 'https://wetu.com/API/Pins/' . rawurlencode( (string) $api_key ) . '/Get?ids=' . rawurlencode( $wetu_id ), array( 'timeout' => 60 ) );

		if ( is_wp_error( $response ) ) {
			/* translators: %s: the error. */
			return new \WP_Error( 'lsx_wetu_get_failed', sprintf( __( 'The content could not be fetched from WETU: %s', 'lsx-wetu-importer' ), $this->redact_message( $response->get_error_message() ) ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || ! is_array( $data ) || empty( $data ) ) {
			/* translators: %d: the HTTP status code. */
			return new \WP_Error( 'lsx_wetu_get_failed', sprintf( __( 'The content could not be read from WETU (HTTP %d).', 'lsx-wetu-importer' ), $code ) );
		}

		// Accept both a list of pins and a single pin object.
		if ( ! isset( $data[0] ) ) {
			$content_empty_array = array_key_exists( 'content', $data ) && is_array( $data['content'] ) && empty( $data['content'] );
			if ( isset( $data['error'] ) || ( empty( $data['name'] ) && empty( $data['content'] ) ) || $content_empty_array ) {
				/* translators: %d: the HTTP status code. */
				return new \WP_Error( 'lsx_wetu_get_failed', sprintf( __( 'The content could not be read from WETU (HTTP %d).', 'lsx-wetu-importer' ), $code ) );
			}
			$data = array( $data );
		}

		if ( empty( $data[0] ) ) {
			/* translators: %d: the HTTP status code. */
			return new \WP_Error( 'lsx_wetu_get_failed', sprintf( __( 'The content could not be read from WETU (HTTP %d).', 'lsx-wetu-importer' ), $code ) );
		}

		return $data;
	}

	/**
	 * The images a post is missing: featured_image, banner_image and, for
	 * accommodation and destinations, gallery.
	 *
	 * @param int $item_id The post ID.
	 * @return string[]
	 */
	public function get_missing_images( $item_id ) {
		$missing = array();

		if ( ! has_post_thumbnail( $item_id ) ) {
			$missing[] = 'featured_image';
		}

		$image_group = get_post_meta( $item_id, 'image_group', true );
		if ( empty( $image_group['banner_image']['cmb-field-0'] ) ) {
			$missing[] = 'banner_image';
		}

		if ( in_array( get_post_type( $item_id ), array( 'accommodation', 'destination' ), true ) ) {
			$gallery = get_post_meta( $item_id, 'gallery', false );
			if ( empty( $gallery ) ) {
				$missing[] = 'gallery';
			}
		}

		// Images an editor manages by hand, such as destination featured images
		// with "Disable Featured Image" on, are never filled in.
		$missing = WETU_Sync_Rules::apply_content_settings( $missing, (string) get_post_type( $item_id ), $this->get_options() );

		/**
		 * Filter the images the image job fills in for a post.
		 *
		 * @param string[] $missing The missing images.
		 * @param int      $item_id The post ID.
		 */
		return apply_filters( 'lsx_wetu_sync_missing_images', $missing, $item_id );
	}

	/**
	 * Action: fill in a post's missing images. Images it already has are not
	 * downloaded again.
	 *
	 * A tour's images come from its destinations, as on a manual import.
	 *
	 * @param int $item_id The tour, accommodation or destination ID.
	 * @return bool Whether the job ran.
	 */
	public function images_sync_action( $item_id = 0 ) {
		return WPML_Compat::run_in_language( $item_id, fn() => $this->sync_images_in_language( $item_id ) );
	}

	/**
	 * Does the work of images_sync_action(), once WPML uses the post's language.
	 *
	 * @param int $item_id The tour, accommodation or destination ID.
	 * @return bool Whether the job ran.
	 */
	private function sync_images_in_language( $item_id ) {
		$item_id = absint( $item_id );
		$missing = 0 !== $item_id ? $this->get_missing_images( $item_id ) : array();

		if ( empty( $missing ) ) {
			return false;
		}

		try {
			if ( 'tour' === get_post_type( $item_id ) ) {
				$pins = $this->get_tour_destination_pins( $item_id );

				if ( empty( $pins ) ) {
					return false;
				}

				$importer                     = new \LSX_WETU_Importer_Tours();
				$importer->destination_images = array( $item_id => $pins );
				$importer->attach_destination_images( $missing );
				return true;
			}

			$wetu_id = (string) get_post_meta( $item_id, 'lsx_wetu_id', true );
			$data    = '' !== $wetu_id ? $this->get_pin( $wetu_id ) : new \WP_Error( 'lsx_wetu_no_id', __( 'No WETU ID.', 'lsx-wetu-importer' ) );

			if ( is_wp_error( $data ) ) {
				$this->log( 'wetu_images_failed', $item_id . ': ' . $data->get_error_message() );
				return false;
			}

			$importer = 'accommodation' === get_post_type( $item_id ) ? new \LSX_WETU_Importer_Accommodation() : new \LSX_WETU_Importer_Destination();
			$importer->import_row( $data, $wetu_id, $item_id, array(), $missing, array() );
			return true;
		} catch ( \Throwable $e ) {
			$this->log( 'wetu_images_failed', $item_id . ': ' . $e->getMessage() );
			return false;
		}
	}

	/**
	 * A tour's destinations as [post ID, WETU ID] pairs, for its images.
	 *
	 * @param int $tour_id The tour ID.
	 * @return array<int, array{0: int, 1: string}>
	 */
	protected function get_tour_destination_pins( $tour_id ) {
		$pins = array();

		foreach ( (array) get_post_meta( $tour_id, 'destination_to_tour', false ) as $value ) {
			foreach ( (array) $value as $destination_id ) {
				$destination_id = absint( $destination_id );
				$wetu_id        = $destination_id ? (string) get_post_meta( $destination_id, 'lsx_wetu_id', true ) : '';
				if ( '' !== $wetu_id ) {
					$pins[ $destination_id ] = array( $destination_id, $wetu_id );
				}
			}
		}

		return array_values( $pins );
	}

	/**
	 * Retry a failed tour, accommodation or destination.
	 *
	 * @param int $item_id The post ID.
	 * @return bool Whether a sync was queued.
	 */
	public function retry_item( $item_id ) {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return false;
		}

		$post_type = get_post_type( $item_id );

		if ( 'tour' === $post_type ) {
			$this->enqueue_tour_sync( $item_id );
			return true;
		}

		if ( in_array( $post_type, array( 'accommodation', 'destination' ), true ) ) {
			$this->enqueue_pin_sync( $item_id );
			return true;
		}

		return false;
	}

	/**
	 * Retry a new tour that failed to import.
	 *
	 * @param string $wetu_id The WETU itinerary ID.
	 * @return bool Whether an import was queued.
	 */
	public function retry_new_tour( $wetu_id ) {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			return false;
		}
		$this->enqueue_new_tour( $wetu_id );
		return true;
	}

	/**
	 * Posts whose last sync failed, at most 200.
	 *
	 * @return int[]
	 */
	public function get_failed_items() {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'        => array( 'tour', 'accommodation', 'destination' ),
					'post_status'      => 'any',
					'posts_per_page'   => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded list for the status panel.
					'fields'           => 'ids',
					'no_found_rows'    => true,
					'suppress_filters' => true,
					'meta_key'         => self::META_STATUS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin status panel only.
					'meta_value'       => WETU_Sync_Rules::STATUS_FAILED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin status panel only.
				)
			)
		);
	}

	/**
	 * New tours that failed to import, keyed by WETU ID.
	 *
	 * @return array<string, array{error: string, time: int}>
	 */
	public function get_failed_new_tours() {
		return (array) get_option( self::FAILED_NEW_OPTION, array() );
	}

	/**
	 * Record a post's sync status.
	 *
	 * @param int    $item_id The post ID.
	 * @param string $status  The status.
	 * @param string $error   The error, for a failed status.
	 * @return void
	 */
	public function set_status( $item_id, $status, $error = '' ) {
		$error = '' !== $error ? $this->redact_message( $error ) : '';
		update_post_meta( $item_id, self::META_STATUS, $status );

		if ( '' !== $error ) {
			update_post_meta( $item_id, self::META_ERROR, $error );
		} else {
			delete_post_meta( $item_id, self::META_ERROR );
		}

		if ( WETU_Sync_Rules::STATUS_OK === $status ) {
			update_post_meta( $item_id, self::META_SYNCED, time() );
		}

		if ( WETU_Sync_Rules::STATUS_FAILED === $status ) {
			$this->log( 'wetu_sync_failed', $item_id . ': ' . $error );
		}
	}

	/**
	 * Record the result of the main sync.
	 *
	 * @param string             $status  ok, failed or off.
	 * @param string             $message What happened.
	 * @param array<string, int> $counts  The numbers behind the message.
	 * @return void
	 */
	protected function record_run( $status, $message, $counts = array() ) {
		$message = $this->redact_message( $message );
		update_option(
			self::LAST_RUN_OPTION,
			array(
				'time'    => time(),
				'status'  => $status,
				'message' => $message,
				'counts'  => $counts,
			),
			false
		);
		$this->log( 'wetu_master_sync', $status . ': ' . $message );
	}

	/**
	 * The result of the last main sync.
	 *
	 * @return array<string, mixed>
	 */
	public function get_last_run() {
		return (array) get_option( self::LAST_RUN_OPTION, array() );
	}

	/**
	 * Write to the Action Scheduler log, when it is available.
	 *
	 * @param string $type    The log entry type.
	 * @param string $message The message.
	 * @return void
	 */
	protected function log( $type, $message ) {
		if ( class_exists( 'ActionScheduler_Logger' ) ) {
			\ActionScheduler_Logger::instance()->log( $type, $this->redact_message( $message ) );
		}
	}

	/**
	 * Fields the destination sync overwrites.
	 *
	 * @param string[] $flags Fields to add to.
	 * @return string[]
	 */
	public function get_destination_flags( $flags = array() ) {
		$flags[] = 'location';
		$flags[] = 'country';
		$flags[] = 'continent';
		$flags[] = 'electricity';
		$flags[] = 'banking';
		$flags[] = 'cuisine';
		$flags[] = 'climate';
		$flags[] = 'transport';
		$flags[] = 'dress';
		$flags[] = 'health';
		$flags[] = 'safety';
		$flags[] = 'visa';
		$flags[] = 'additional_info';
		$flags   = apply_filters( 'wetu_automation_destination_flags', $flags );
		return $flags;
	}

	/**
	 * Fields the accommodation sync overwrites.
	 *
	 * @param string[] $flags Fields to add to.
	 * @return string[]
	 */
	public function get_accommodation_flags( $flags = array() ) {
		$flags[] = 'description';
		$flags[] = 'excerpt';
		$flags[] = 'category';
		$flags[] = 'location';
		$flags[] = 'destination';
		$flags[] = 'rating';
		$flags[] = 'rooms';
		$flags[] = 'checkin';
		$flags[] = 'facilities';
		$flags[] = 'friendly';
		$flags[] = 'special_interests';
		$flags[] = 'spoken_languages';
		$flags   = apply_filters( 'wetu_automation_accommodation_flags', $flags );
		return $flags;
	}

	/**
	 * Decides whether the remote WETU item is no newer than the local copy.
	 *
	 * @param mixed $local_modified  Stored local modified date.
	 * @param mixed $remote_modified WETU modified date.
	 * @return bool
	 */
	public function is_remote_older_or_same( $local_modified, $remote_modified ) {
		$local  = is_numeric( $local_modified ) ? (int) $local_modified : strtotime( (string) $local_modified );
		$remote = is_numeric( $remote_modified ) ? (int) $remote_modified : strtotime( (string) $remote_modified );
		if ( empty( $local ) || empty( $remote ) ) {
			return false;
		}
		return $remote <= $local;
	}

	/**
	 * Gets the next timestamp for the selected schedule.
	 *
	 * @param string $schedule Schedule name.
	 * @return int
	 */
	private function get_next_schedule_timestamp( $schedule ) {
		$options = $this->get_options();
		$hour    = WETU_Sync_Rules::sanitize_hour( isset( $options['sync_hour'] ) ? $options['sync_hour'] : '' );
		$run     = WETU_Sync_Rules::next_run( $schedule, $hour, new \DateTimeImmutable( 'now', wp_timezone() ) );
		return $run['timestamp'];
	}

	/**
	 * The importer settings.
	 *
	 * @return array<string, mixed>
	 */
	protected function get_options() {
		$options = function_exists( 'lsx_wetu_get_options' ) ? lsx_wetu_get_options() : array();
		return is_array( $options ) ? $options : array();
	}

	/**
	 * Remove request URLs from an error message so an API key is never stored.
	 *
	 * @param string $message Error message.
	 * @return string
	 */
	protected function redact_message( $message ) {
		return WETU_Sync_Rules::redact_message( $message );
	}

	/**
	 * Gets the API key stored in the options table.
	 *
	 * @return string|false
	 */
	public function get_api_key() {
		$api_key = false;
		$options = $this->get_options();

		if ( ! defined( 'WETU_API_KEY' ) ) {
			if ( isset( $options['api_key'] ) && '' !== $options['api_key'] ) {
				$api_key = $options['api_key'];
			}
		} else {
			$api_key = WETU_API_KEY;
		}
		return $api_key;
	}
}
WETU_Automation::get_instance();
