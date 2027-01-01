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
	 * Import or update tours from WETU now, by tour post ID, WETU itinerary ID
	 * or itinerary link.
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
	 * <tour>...
	 * : One or more tours: a tour's post ID, a WETU itinerary ID, or an
	 * itinerary link such as https://wetu.com/Itinerary/Landing/<ID>. A post ID
	 * must be a tour imported from WETU. A WETU ID with no tour on the site is
	 * imported as a new tour.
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
	 *     # Update a tour now, by its post ID.
	 *     $ wp wetu sync 1234
	 *     Success: Updated tour 1234 "Garden Route Splendour" from WETU (publish).
	 *
	 *     # Import or update a tour by its WETU itinerary ID.
	 *     $ wp wetu sync 0d114845-02a3-4d91-a8f3-f9ce6a5dd1e4
	 *
	 *     # Use the itinerary link, and queue it instead.
	 *     $ wp wetu sync https://wetu.com/Itinerary/Landing/0d114845-02a3-4d91-a8f3-f9ce6a5dd1e4 --queue
	 *
	 * @when after_wp_load
	 *
	 * @param string[]             $args       Tour post IDs, WETU IDs or links.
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

		$items = $this->resolve_targets( $args, $automation );

		$tagged = $this->get_tagged_tours( $automation, $options, $force );

		$failed = 0;
		foreach ( $items as $item ) {
			$wetu_id = $item['wetu_id'];
			$tour_id = $item['tour_id'];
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

			if ( ! $this->sync_one( $automation, $wetu_id, $tour_id, $queue ) ) {
				++$failed;
			}
		}

		if ( ! WETU_Sync_Rules::is_enabled( $options ) ) {
			\WP_CLI::warning( 'The automatic sync is off: tick Enable Sync and add a sync tag in the importer settings to keep these tours up to date.' );
		}

		if ( $failed > 0 ) {
			\WP_CLI::error( sprintf( '%d of %d tours were not synced.', $failed, count( $items ) ) );
		}
	}

	/**
	 * Queue a name lookup for every accommodation and destination whose title
	 * is still a placeholder: empty, or only its own WETU ID. Tour imports
	 * create these. Each one gets its WETU name a few seconds later, from the
	 * background title job. Titles anyone has changed are not touched.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<post_type>]
	 * : Only look at this post type.
	 * ---
	 * options:
	 *   - accommodation
	 *   - destination
	 * ---
	 *
	 * [--dry-run]
	 * : List the posts without queuing anything.
	 *
	 * ## EXAMPLES
	 *
	 *     # See which posts would be fixed.
	 *     $ wp wetu fix-titles --dry-run
	 *
	 *     # Queue all of them.
	 *     $ wp wetu fix-titles
	 *     Success: Queued 12 of 12 posts. Titles update over the next 34 seconds; posts already queued were left as they are.
	 *
	 * @subcommand fix-titles
	 * @when after_wp_load
	 *
	 * @param string[]             $args       Unused.
	 * @param array<string, mixed> $assoc_args The flags.
	 * @return void
	 */
	public function fix_titles( $args, $assoc_args ) {
		$post_types = ! empty( $assoc_args['post_type'] ) ? array( $assoc_args['post_type'] ) : WETU_Placeholder_Titles::POST_TYPES;
		$posts      = WETU_Placeholder_Titles::find( $post_types );

		if ( empty( $posts ) ) {
			\WP_CLI::success( 'No placeholder titles found.' );
			return;
		}

		\WP_CLI\Utils\format_items( 'table', $posts, array( 'ID', 'post_title', 'wetu_id' ) );

		if ( ! empty( $assoc_args['dry-run'] ) ) {
			\WP_CLI::success( sprintf( '%d posts have a placeholder title. Nothing was queued.', count( $posts ) ) );
			return;
		}

		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			\WP_CLI::error( 'Action Scheduler is not available, so the title jobs cannot be queued.' );
		}

		$queued = WETU_Placeholder_Titles::schedule_many( wp_list_pluck( $posts, 'ID' ) );
		\WP_CLI::success( sprintf( 'Queued %d of %d posts. Titles update over the next %d seconds; posts already queued were left as they are.', $queued, count( $posts ), WETU_Placeholder_Titles::DELAY + ( 2 * count( $posts ) ) ) );
	}

	/**
	 * Turn the arguments into the tours to sync, stopping on a bad one.
	 *
	 * @param string[]        $args       Tour post IDs, WETU IDs or links.
	 * @param WETU_Automation $automation The sync.
	 * @return array<int, array{wetu_id: string, tour_id: int}> The tours, each once; tour_id is 0 for a tour
	 *                                                          that is not on the site yet.
	 */
	protected function resolve_targets( $args, $automation ) {
		$items      = array();
		$site_tours = null;

		// Each post once, and each new WETU ID once. Different posts that share
		// a WETU ID are kept apart.
		$add = static function ( $wetu_id, $tour_id ) use ( &$items ) {
			$key = $tour_id > 0 ? 'post:' . $tour_id : 'wetu:' . strtolower( $wetu_id );
			if ( ! isset( $items[ $key ] ) ) {
				$items[ $key ] = array(
					'wetu_id' => $wetu_id,
					'tour_id' => $tour_id,
				);
			}
		};

		foreach ( $args as $arg ) {
			$target = WETU_Sync_Rules::parse_sync_target( $arg );

			if ( null === $target ) {
				\WP_CLI::error( sprintf( '"%s" is not a tour post ID, WETU itinerary ID or link.', $arg ) );
			}

			if ( 'post' === $target['type'] ) {
				$tour_id = (int) $target['id'];
				$post    = get_post( $tour_id );

				if ( ! $post || 'tour' !== $post->post_type ) {
					\WP_CLI::error( sprintf( 'Post %d is not a tour.', $tour_id ) );
				}
				if ( 'trash' === $post->post_status ) {
					\WP_CLI::error( sprintf( 'Tour %d is in the trash.', $tour_id ) );
				}

				$wetu_id = (string) get_post_meta( $tour_id, 'lsx_wetu_id', true );
				if ( '' === $wetu_id ) {
					\WP_CLI::error( sprintf( 'Tour %d "%s" was not imported from WETU: it has no WETU ID.', $tour_id, $this->plain_title( $tour_id ) ) );
				}

				$add( $wetu_id, $tour_id );
				continue;
			}

			if ( null === $site_tours ) {
				$site_tours = $automation->get_site_tours();
			}
			$tour = WETU_Sync_Rules::find_site_tour( $site_tours, (string) $target['id'] );
			$add( (string) $target['id'], null === $tour ? 0 : (int) $tour['id'] );
		}

		return array_values( $items );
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

		if ( null === $tagged ) {
			if ( ! $force ) {
				\WP_CLI::error( 'The tagged tours could not be checked: WETU tour list unavailable or API key missing. Pass --force to sync anyway.' );
			}
			\WP_CLI::warning( 'The tagged tours could not be checked: WETU tour list unavailable or API key missing.' );
			return null;
		}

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
	 * @param int             $tour_id    The tour post ID, or 0 to import a new tour.
	 * @param bool            $queue      Whether to queue it.
	 * @return bool Whether it worked.
	 */
	protected function sync_one( $automation, $wetu_id, $tour_id, $queue ) {
		if ( $queue ) {
			if ( 0 === $tour_id ) {
				$automation->enqueue_new_tour( $wetu_id );
				\WP_CLI::success( sprintf( 'Queued the import of %s.', $wetu_id ) );
			} else {
				$automation->enqueue_tour_sync( $tour_id );
				\WP_CLI::success( sprintf( 'Queued the sync of tour %d "%s".', $tour_id, $this->plain_title( $tour_id ) ) );
			}
			return true;
		}

		if ( 0 === $tour_id ) {
			$imported = $automation->new_tour_sync_action( $wetu_id );
			$tour_id  = $automation->find_site_tour_id( $wetu_id );

			if ( ! $imported ) {
				// A failure after the tour was created is recorded on the tour.
				$failed = (array) get_option( WETU_Automation::FAILED_NEW_OPTION, array() );
				$error  = isset( $failed[ $wetu_id ]['error'] ) ? $failed[ $wetu_id ]['error'] : '';
				if ( $tour_id > 0 ) {
					$error = (string) get_post_meta( $tour_id, WETU_Automation::META_ERROR, true );
					\WP_CLI::warning( sprintf( 'Tour %d was created from %s, but the import did not finish: %s', $tour_id, $wetu_id, '' !== $error ? $error : 'Unknown error.' ) );
				} else {
					\WP_CLI::warning( sprintf( 'Could not import %s: %s', $wetu_id, '' !== $error ? $error : 'Unknown error.' ) );
				}
				return false;
			}

			if ( 0 === $tour_id ) {
				\WP_CLI::warning( sprintf( '%s was imported, but no tour with that WETU ID was found afterwards.', $wetu_id ) );
				return false;
			}

			$this->queue_linked_items();
			\WP_CLI::success( sprintf( 'Imported tour %d "%s" from WETU (%s).', $tour_id, $this->plain_title( $tour_id ), get_post_status( $tour_id ) ) );
			return true;
		}

		if ( ! $automation->tour_sync_action( $tour_id ) ) {
			\WP_CLI::warning( sprintf( 'Could not update tour %d from %s: %s', $tour_id, $wetu_id, (string) get_post_meta( $tour_id, WETU_Automation::META_ERROR, true ) ) );
			return false;
		}

		$this->queue_linked_items();
		\WP_CLI::success( sprintf( 'Updated tour %d "%s" from WETU (%s).', $tour_id, $this->plain_title( $tour_id ), get_post_status( $tour_id ) ) );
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

		// Queue them now, rather than waiting for the scheduled job.
		WETU_Automation::get_instance()->que_sync_action();
	}

	/**
	 * A post title as plain text for the terminal, without HTML entities
	 * such as &#8211; or &amp;.
	 *
	 * @param int $post_id The post ID.
	 * @return string
	 */
	protected function plain_title( $post_id ) {
		return html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
