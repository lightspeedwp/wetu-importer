<?php
/**
 * WP-CLI commands for the automatic WETU tour sync.
 *
 * @package lsx\wetu_importer\classes
 */

namespace lsx\wetu_importer\classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sync WETU tours from the command line.
 */
class WETU_CLI {

	/**
	 * Import or update tours from WETU now, by WETU itinerary ID or link.
	 *
	 * A tour that is new on the site is imported and published. A tour already
	 * on the site is updated with the same fields and settings as the
	 * automatic sync. Its accommodation and destinations are queued to update
	 * afterwards, and missing images are filled in by the background image job.
	 *
	 * The automatic sync keeps a tour up to date only while it has a sync tag
	 * in WETU. A tour without one is refused, unless you pass --force: it is
	 * then imported once, and the next automatic sync treats it as no longer in
	 * WETU (it moves it to draft when "Tours No Longer in WETU" is "Move to
	 * draft").
	 *
	 * ## OPTIONS
	 *
	 * <wetu-id>...
	 * : One or more WETU itinerary IDs, or itinerary links such as
	 * https://wetu.com/Itinerary/Landing/<ID>.
	 *
	 * [--force]
	 * : Sync even when the itinerary has no sync tag in WETU, or the tagged
	 * list cannot be checked.
	 *
	 * [--queue]
	 * : Queue the sync with Action Scheduler instead of running it now.
	 *
	 * ## EXAMPLES
	 *
	 *     # Import or update one tour now.
	 *     $ wp wetu sync 0d114845-02a3-4d91-a8f3-f9ce6a5dd1e4
	 *     Success: Updated tour 1234 "Garden Route Splendour" from WETU.
	 *
	 *     # Use the itinerary link, and queue it instead.
	 *     $ wp wetu sync https://wetu.com/Itinerary/Landing/0d114845-02a3-4d91-a8f3-f9ce6a5dd1e4 --queue
	 *
	 * @when after_wp_load
	 *
	 * @param string[]             $args       The WETU IDs or links.
	 * @param array<string, mixed> $assoc_args The flags.
	 * @return void
	 */
	public function sync( $args, $assoc_args ) {
		$force      = ! empty( $assoc_args['force'] );
		$queue      = ! empty( $assoc_args['queue'] );
		$automation = WETU_Automation::get_instance();
		$options    = function_exists( 'lsx_wetu_get_options' ) ? (array) lsx_wetu_get_options() : array();

		if ( $queue && ! function_exists( 'as_enqueue_async_action' ) ) {
			\WP_CLI::error( 'Action Scheduler is not available, so the sync cannot be queued. Run it without --queue.' );
		}

		$wetu_ids = array();
		foreach ( $args as $arg ) {
			$wetu_id = WETU_Sync_Rules::parse_wetu_id( $arg );
			if ( '' === $wetu_id ) {
				\WP_CLI::error( sprintf( '"%s" is not a WETU itinerary ID or link.', $arg ) );
			}
			$wetu_ids[] = $wetu_id;
		}

		$tagged = $this->get_tagged_tours( $automation, $options, $force );

		$failed = 0;
		foreach ( array_unique( $wetu_ids ) as $wetu_id ) {
			if ( null !== $tagged && ! WETU_Sync_Rules::in_wetu_list( $tagged, $wetu_id ) ) {
				if ( ! $force ) {
					\WP_CLI::warning(
						sprintf(
							'%s has none of the sync tags (%s) in WETU, so the automatic sync would not keep it up to date. Add a tag in WETU, or pass --force to import it once.',
							$wetu_id,
							implode( ', ', WETU_Sync_Rules::parse_tags( isset( $options['sync_tags'] ) ? $options['sync_tags'] : '' ) )
						)
					);
					++$failed;
					continue;
				}
				\WP_CLI::warning( sprintf( '%s has no sync tag in WETU. It is synced once; the next automatic sync treats it as no longer in WETU.', $wetu_id ) );
			}

			if ( ! $this->sync_one( $automation, $wetu_id, $queue ) ) {
				++$failed;
			}
		}

		if ( ! WETU_Sync_Rules::is_enabled( $options ) ) {
			\WP_CLI::warning( 'The automatic sync is off: tick Enable Sync and add a sync tag in the importer settings to keep these tours up to date.' );
		}

		if ( $failed > 0 ) {
			\WP_CLI::error( sprintf( '%d of %d tours were not synced.', $failed, count( array_unique( $wetu_ids ) ) ) );
		}
	}

	/**
	 * WETU's itineraries with a sync tag, or null when they are not checked.
	 *
	 * @param WETU_Automation      $automation The sync.
	 * @param array<string, mixed> $options    The importer settings.
	 * @param bool                 $force      Whether --force was passed.
	 * @return array<string, mixed>|null
	 */
	protected function get_tagged_tours( $automation, $options, $force ) {
		$tags = WETU_Sync_Rules::parse_tags( isset( $options['sync_tags'] ) ? $options['sync_tags'] : '' );

		if ( empty( $tags ) ) {
			if ( ! $force ) {
				\WP_CLI::error( 'No sync tags are set in the importer settings, so no tour is in the automatic sync. Set Sync Tags, or pass --force to sync anyway.' );
			}
			return null;
		}

		$tagged = $automation->get_wetu_tours( $tags );

		if ( is_wp_error( $tagged ) ) {
			if ( ! $force ) {
				\WP_CLI::error( 'The tagged tours could not be checked: ' . $tagged->get_error_message() . ' Pass --force to sync anyway.' );
			}
			\WP_CLI::warning( 'The tagged tours could not be checked: ' . $tagged->get_error_message() );
			return null;
		}

		return $tagged;
	}

	/**
	 * Sync or queue one tour, and report the result.
	 *
	 * @param WETU_Automation $automation The sync.
	 * @param string          $wetu_id    The WETU itinerary ID.
	 * @param bool            $queue      Whether to queue it.
	 * @return bool Whether it worked.
	 */
	protected function sync_one( $automation, $wetu_id, $queue ) {
		$tour = WETU_Sync_Rules::find_site_tour( $automation->get_site_tours(), $wetu_id );

		if ( $queue ) {
			if ( null === $tour ) {
				$automation->enqueue_new_tour( $wetu_id );
				\WP_CLI::success( sprintf( 'Queued the import of %s.', $wetu_id ) );
			} else {
				$automation->enqueue_tour_sync( (int) $tour['id'] );
				\WP_CLI::success( sprintf( 'Queued the sync of tour %d "%s".', (int) $tour['id'], get_the_title( (int) $tour['id'] ) ) );
			}
			return true;
		}

		if ( null === $tour ) {
			$automation->new_tour_sync_action( $wetu_id );
			$tour = WETU_Sync_Rules::find_site_tour( $automation->get_site_tours(), $wetu_id );

			if ( null === $tour ) {
				$failed = (array) get_option( WETU_Automation::FAILED_NEW_OPTION, array() );
				$error  = isset( $failed[ $wetu_id ]['error'] ) ? $failed[ $wetu_id ]['error'] : 'Unknown error.';
				\WP_CLI::warning( sprintf( 'Could not import %s: %s', $wetu_id, $error ) );
				return false;
			}

			$this->queue_linked_items();
			\WP_CLI::success( sprintf( 'Imported tour %d "%s" from WETU (%s).', (int) $tour['id'], get_the_title( (int) $tour['id'] ), get_post_status( (int) $tour['id'] ) ) );
			return true;
		}

		$tour_id = (int) $tour['id'];

		if ( ! $automation->tour_sync_action( $tour_id ) ) {
			\WP_CLI::warning( sprintf( 'Could not update tour %d from %s: %s', $tour_id, $wetu_id, (string) get_post_meta( $tour_id, WETU_Automation::META_ERROR, true ) ) );
			return false;
		}

		$this->queue_linked_items();
		\WP_CLI::success( sprintf( 'Updated tour %d "%s" from WETU (%s).', $tour_id, get_the_title( $tour_id ), get_post_status( $tour_id ) ) );
		return true;
	}

	/**
	 * Queue the update of the accommodation and destinations the sync found.
	 *
	 * @return void
	 */
	protected function queue_linked_items() {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			\WP_CLI::warning( 'Action Scheduler is not available, so the tour\'s accommodation and destinations were not queued to update.' );
			return;
		}

		if ( false === as_has_scheduled_action( 'lsx_wetu_sync_que', array(), WETU_Automation::GROUP ) ) {
			as_enqueue_async_action( 'lsx_wetu_sync_que', array(), WETU_Automation::GROUP );
		}
	}
}
