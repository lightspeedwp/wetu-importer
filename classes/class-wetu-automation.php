<?php
/**
 * Class WETU Automation using the Action Scheduler.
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
 * Class WETU_Automation
 *
 * @package lsx\wetu_importer\classes
 */
class WETU_Automation {

	/**
	 * Holds class instance
	 *
	 * @since 1.0.0
	 *
	 * @var      object \lsx\wetu_importer\classes\WETU_Automation()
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
	 * @return    object \lsx\wetu_importer\classes\WETU_Automation()    A single instance of this class.
	 */
	public static function get_instance() {
		// If the single instance hasn't been set, set it now.
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register the initian functions
	 *
	 * @return void
	 */
	public function init() {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );
			$this->schedule_main_action();
			add_action( 'lsx_wetu_master_sync', array( $this, 'run_main_actions' ), 10 );

			// These are the actions which sync the individual items.
			add_action( 'lsx_wetu_sync_tour', array( $this, 'tour_sync_action' ), 10, 1 );
			add_action( 'lsx_wetu_sync_que', array( $this, 'que_sync_action' ), 10 );
			add_action( 'lsx_wetu_sync_pin', array( $this, 'pins_sync_action' ), 10, 1 );
		}
	}

	/**
	 * Adds the weekly weekday schedules used by the Sync -> Schedule setting.
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array
	 */
	public function add_cron_schedules( $schedules ) {
		$days = array(
			'mon' => __( 'Monday', 'lsx-wetu-importer' ),
			'tue' => __( 'Tuesday', 'lsx-wetu-importer' ),
			'wed' => __( 'Wednesday', 'lsx-wetu-importer' ),
			'thu' => __( 'Thursday', 'lsx-wetu-importer' ),
			'fri' => __( 'Friday', 'lsx-wetu-importer' ),
			'sat' => __( 'Saturday', 'lsx-wetu-importer' ),
			'sun' => __( 'Sunday', 'lsx-wetu-importer' ),
		);
		foreach ( $days as $key => $label ) {
			$schedules[ 'weekly-' . $key ] = array(
				'interval' => WEEK_IN_SECONDS,
				/* translators: %s: weekday name. */
				'display'  => sprintf( __( 'Weekly (%s)', 'lsx-wetu-importer' ), $label ),
			);
		}
		return $schedules;
	}

	/**
	 * This will schedule our main action if it is not found or the schedule changed.
	 *
	 * @return void
	 */
	public function schedule_main_action() {
		$options  = function_exists( 'lsx_wetu_get_options' ) ? lsx_wetu_get_options() : array();
		$schedule = isset( $options['cron_schedule'] ) ? $options['cron_schedule'] : 'daily';
		$allowed  = array( 'daily', 'weekly-mon', 'weekly-tue', 'weekly-wed', 'weekly-thu', 'weekly-fri', 'weekly-sat', 'weekly-sun' );
		if ( ! in_array( $schedule, $allowed, true ) ) {
			$schedule = 'daily';
		}

		$scheduled     = wp_next_scheduled( 'lsx_wetu_master_sync' );
		$current_sched = $scheduled ? wp_get_schedule( 'lsx_wetu_master_sync' ) : false;
		if ( $scheduled && $current_sched === $schedule ) {
			return;
		}
		if ( $scheduled ) {
			wp_clear_scheduled_hook( 'lsx_wetu_master_sync' );
		}

		wp_schedule_event( $this->get_next_schedule_timestamp( $schedule ), $schedule, 'lsx_wetu_master_sync' );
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
	 * Gets the next 01:00 timestamp for the selected schedule.
	 *
	 * @param string $schedule Schedule name.
	 * @return int
	 */
	private function get_next_schedule_timestamp( $schedule ) {
		$timezone  = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$now       = new \DateTimeImmutable( 'now', $timezone );
		$timestamp = new \DateTimeImmutable( 'today 01:00:00', $timezone );
		if ( $timestamp->getTimestamp() <= $now->getTimestamp() ) {
			$timestamp = $timestamp->modify( 'tomorrow 01:00:00' );
		}
		if ( 0 === strpos( $schedule, 'weekly-' ) ) {
			$days = array(
				'sun' => 0,
				'mon' => 1,
				'tue' => 2,
				'wed' => 3,
				'thu' => 4,
				'fri' => 5,
				'sat' => 6,
			);
			$day = substr( $schedule, 7 );
			if ( isset( $days[ $day ] ) ) {
				$current_day = (int) $timestamp->format( 'w' );
				$diff        = ( $days[ $day ] - $current_day + 7 ) % 7;
				if ( $diff > 0 ) {
					$timestamp = $timestamp->modify( '+' . $diff . ' days' );
				}
			}
		}
		return $timestamp->getTimestamp();
	}

	/**
	 * Grab the current tours, compare them with the WETU tour list and queue sync actions.
	 *
	 * @return bool
	 */
	public function run_main_actions() {
		$tours = $this->get_current_tours();

		if ( empty( $tours ) ) {
			return true;
		}

		$wetu_tours = $this->get_wetu_tours();

		if ( null === $wetu_tours ) {
			$this->log_error( 'WETU tour list unavailable or API key missing; sync skipped.' );
			return false;
		}

		if ( ! empty( $tours ) ) {

			foreach ( $tours as $tour ) {
				// Remove our current tours from the que.
				$wetu_id = get_post_meta( $tour, 'lsx_wetu_id', true );

				if ( ! empty( $wetu_tours ) && isset( $wetu_tours[ $wetu_id ] ) ) {
					
					// Next lets make sure the tour has been updated on the WETU side.
					$tour_date = get_post_meta( $tour, 'lsx_wetu_modified_date', true );

					if ( false !== $tour_date && '' !== $tour_date ) {
						if ( $this->is_remote_older_or_same( $tour_date, $wetu_tours[ $wetu_id ]['last_modified'] ) ) {
							if ( class_exists( 'ActionScheduler_Logger' ) ) {
								\ActionScheduler_Logger::instance()->log(
									'wetu_skipped',
									$wetu_id . 'Tour Skipped Date - ' . $wetu_tours[ $wetu_id ]['last_modified'],
								);
							}

							unset( $wetu_tours[ $wetu_id ] );
							// Skip the tour import if it is 
							continue;
						}
					}
					
					unset( $wetu_tours[ $wetu_id ] );
				}

				/*print_r('<pre>');
				print_r($tour);print_r('-');print_r(get_the_title( $tour ));
				print_r('</pre>');*/

				$tour_args = array(
					'tour_id' => $tour,
					'overrides' => array(),
				);
				if ( ! function_exists( 'as_has_scheduled_action' ) || ! as_has_scheduled_action( 'lsx_wetu_sync_tour', $tour_args, 'lsx_wetu_sync' ) ) {
					$action_id = as_enqueue_async_action(
						'lsx_wetu_sync_tour', 
						$tour_args,
						'lsx_wetu_sync' // . gmdate('dmy')
					);
					update_post_meta( $tour, 'lsx_wetu_sync_action_id', $action_id);
				}
			}

			// Enque the que action
			if ( ! function_exists( 'as_has_scheduled_action' ) || ! as_has_scheduled_action( 'lsx_wetu_sync_que', array(), 'lsx_wetu_sync' ) ) {
				$action_id = as_enqueue_async_action(
					'lsx_wetu_sync_que',
					array(),
					'lsx_wetu_sync'
				);
			}

			//To be removed 

			// Let run through our new tours and import those.
			/*if ( ! empty( $wetu_tours ) && ! isset( $_GET['wetu_main_debug'] ) ) {
				foreach ( $wetu_tours as $key => $tour_info ) {
					$post['post_title']  = $tour_info['name'];
					$post['post_status'] = 'publish';
					$id                  = wp_insert_post( $post );
		
					// Save the WETU ID and the Last date it was modified.
					if ( false !== $id ) {
						add_post_meta( $id, 'lsx_wetu_id', $key );
						add_post_meta( $id, 'lsx_wetu_modified_date', strtotime( $tour_info['last_modified'] ) );
					}

					$action_id = as_enqueue_async_action(
						'lsx_wetu_sync_tour', 
						array(
							'tour_id' => $id,
							'overrides' => array(),
						),
						'lsx_wetu_sync' // . gmdate('dmy')
					);
					update_post_meta( $tour, 'lsx_wetu_sync_action_id', $action_id);
				}
			}*/
		}

		return true;

		/*$items = $this->get_pins();
		if ( ! empty( $items ) ) {
			foreach ( $items as $item ) {
				$action_id = as_enqueue_async_action(
					'lsx_wetu_sync_pin', 
					array(
						'item_id' => $item,
						'gallery' => false
					),
					'lsx_wetu_sync' // . gmdate('dmy')
				);
				update_post_meta( $tour, 'lsx_wetu_sync_action_id', $action_id);
			}
		}*/
	}

	/**
	 * Gets the current tours in the system.
	 *
	 * @return array
	 */
	public function get_current_tours() {
		$tours = array();
		$args = array(
			'post_type' => 'tour',
			'post_status' => 'publish',
			'posts_per_page' => -1,
			//'posts_per_page' => 1,
			'meta_key' => 'lsx_wetu_id',
			'meta_compare' => 'EXISTS',
			'fields' => 'ids',
		);
		$tour_query = new \WP_Query( $args );
		if ( $tour_query->have_posts() ) {
			$tours = $tour_query->posts;
		}
		return $tours;
	}

	/**
	 * Gets the tours currently on the site, with their WETU IDs.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_site_tours() {
		$tours = array();
		$args  = array(
			'post_type'      => 'tour',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => -1,
			'meta_key'       => 'lsx_wetu_id',
			'meta_compare'   => 'EXISTS',
			'fields'         => 'ids',
		);
		$query = new \WP_Query( $args );
		if ( $query->have_posts() ) {
			foreach ( $query->posts as $tour_id ) {
				$wetu_id = get_post_meta( $tour_id, 'lsx_wetu_id', true );
				if ( '' === $wetu_id ) {
					continue;
				}
				$tours[] = array(
					'wetu_id'     => $wetu_id,
					'post_status' => get_post_status( $tour_id ),
					'id'          => $tour_id,
				);
			}
		}
		return $tours;
	}

	/**
	 * Gets the accommodation and destinations.
	 *
	 * @return array
	 */
	public function get_pins() {
		$items = array();
		$args = array(
			'post_type' => array( 'accommodation', 'destination' ),
			'post_status' => 'publish',
			//'posts_per_page' => -1,
			'posts_per_page' => 10,
			'meta_key' => 'lsx_wetu_id',
			'meta_compare' => 'EXISTS',
			'fields' => 'ids',
		);
		$item_query = new \WP_Query( $args );
		if ( $item_query->have_posts() ) {
			$items = $item_query->posts;
		}
		return $items;
	}

	/**
	 * Gets the WETU itinerary list.
	 *
	 * @return array|null Null when the API key is missing or the request fails.
	 */
	public function get_wetu_tours( $tags = array() ) {
		$tours   = array();
		$api_key = $this->get_api_key();

		if ( empty( $api_key ) ) {
			$this->log_error( 'WETU API key is not configured.' );
			return null;
		}

		$data = wp_remote_get( 'https://wetu.com/API/Itinerary/' . rawurlencode( $api_key ) . '/V8/List?type=Personal&own=true&results=10000', array( 'timeout' => 20 ) );

		if ( is_wp_error( $data ) ) {
			$this->log_error( 'WETU tour list request failed: ' . $data->get_error_message() );
			return null;
		}
		if ( empty( $data ) || 200 !== (int) wp_remote_retrieve_response_code( $data ) ) {
			$this->log_error( 'WETU tour list request failed with HTTP ' . (int) wp_remote_retrieve_response_code( $data ) );
			return null;
		}

		$jdata = json_decode( wp_remote_retrieve_body( $data ), true );

		if ( isset( $jdata['itineraries'] ) && ! empty( $jdata['itineraries'] ) ) {
			$filter_tags = is_array( $tags ) ? array_filter( array_map( 'trim', $tags ) ) : array();
			foreach ( $jdata['itineraries'] as $jata ) {
				if ( ! isset( $jata['identifier'] ) ) {
					continue;
				}
				if ( ! empty( $filter_tags ) ) {
					$item_tags = isset( $jata['tags'] ) && is_array( $jata['tags'] ) ? $jata['tags'] : array();
					$matched   = false;
					foreach ( $filter_tags as $tag ) {
						if ( in_array( $tag, $item_tags, true ) ) {
							$matched = true;
							break;
						}
					}
					if ( ! $matched ) {
						continue;
					}
				}
				$tours[ $jata['identifier'] ] = $jata;
			}
		}

		return $tours;
	}

	/**
	 * Syncs one tour from WETU.
	 *
	 * @param int   $tour_id   Tour post ID.
	 * @param array $overrides Optional importable content overrides.
	 * @return bool
	 */
	public function tour_sync_action( $tour_id, $overrides = array() ) {
		$return = false;

		$wetu_id = get_post_meta( $tour_id, 'lsx_wetu_id', true );

		$importable = array(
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

		// Check for a thumbnail.
		if ( ! has_post_thumbnail( $tour_id ) ) {
			$importable[] = 'featured_image';
			$importable[] = 'banner_image';
		}

		if ( ! empty( $overrides ) ) {
			$importable = $overrides;
		}

		$importable = apply_filters( 'wetu_automation_tour_flags', $importable );

		if ( false !== $wetu_id && '' !== $wetu_id ) {
			$response          = null;
			$lsx_wetu_importer = null;
			$jdata             = wp_remote_get( 'https://wetu.com/API/Itinerary/V8/Get?id=' . rawurlencode( $wetu_id ), array( 'timeout' => 20 ) );
	
			if ( ! is_wp_error( $jdata ) && ! empty( $jdata ) && isset( $jdata['response'] ) && isset( $jdata['response']['code'] ) && 200 === (int) $jdata['response']['code'] ) {
				$body = json_decode( wp_remote_retrieve_body( $jdata ), true );
				if ( ! is_array( $body ) ) {
					$this->log_error( 'WETU tour request returned invalid JSON.' );
					return false;
				}
				$error_message = $this->get_wetu_error_message( $body );
				if ( '' !== $error_message ) {
					$this->log_error( 'WETU tour request failed: ' . $error_message . '. The API key may not have access to this content.' );
					return false;
				}
				$record = $body;
				if ( isset( $body[0] ) && is_array( $body[0] ) && ! isset( $body['name'] ) && ! isset( $body['identifier'] ) ) {
					$record = $body[0];
				}
				if ( ! is_array( $record ) || ( ! isset( $record['name'] ) && ! isset( $record['identifier'] ) && ! isset( $record['legs'] ) ) ) {
					$this->log_error( 'WETU tour request returned an unexpected response.' );
					return false;
				}
				$lsx_wetu_importer = new \LSX_WETU_Importer_Tours();
				$response          = $lsx_wetu_importer->import_row( $record, $wetu_id, $tour_id, array(), $importable );
				if ( false !== $response && 0 !== (int) $response ) {
					$lsx_wetu_importer->attach_destination_images( $importable );
					$lsx_wetu_importer->cleanup_posts();
				}
			} elseif ( is_wp_error( $jdata ) ) {
				$this->log_error( 'WETU tour request failed: ' . $jdata->get_error_message() );
			} else {
				$this->log_error( 'WETU tour request failed with HTTP ' . (int) wp_remote_retrieve_response_code( $jdata ) );
			}
			if ( false !== $response && 0 !== (int) $response && null !== $lsx_wetu_importer ) {
				$return = true;
				$lsx_wetu_importer->save_queue();
				update_post_meta( $tour_id, 'lsx_wetu_modified_date', strtotime( 'now' ) );
			} else {
				// If the above didnt complete, run the action again.
				/*$action_id = as_enqueue_async_action(
					'lsx_wetu_sync_tour',
					array(
						'tour_id' => $tour_id,
						'overrides' => array(),
					),
					'lsx_wetu_sync' // . gmdate('dmy')
				);
				update_post_meta( $tour_id, 'lsx_wetu_sync_action_id', $action_id);*/
			}
		}
		return $return;
	}

	
	/**
	 * Queues pin sync actions for the saved import queue.
	 *
	 * @return void
	 */
	public function que_sync_action() {
		$que = get_option( 'lsx_wetu_importer_que', array() );
		if ( ! empty( $que ) ) {
			foreach ( $que as $q ) {
				// Register the pin sync action
				$action_id = as_enqueue_async_action(
					'lsx_wetu_sync_pin', 
					array(
						'item_id' => $q,
					),
					'lsx_wetu_sync' // . gmdate('dmy')
				);
				update_post_meta( $q, 'lsx_wetu_sync_action_id', $action_id );
			}
			delete_option( 'lsx_wetu_importer_que' );
		}
	}

	/**
	 * Syncs one accommodation or destination pin from WETU.
	 *
	 * @param int $item_id Post ID.
	 * @return bool
	 */
	public function pins_sync_action( $item_id = '' ) {
		$return     = false;
		$importable = array();

		if ( '' !== $item_id && false !== $item_id ) {
			$post_type   = get_post_type( $item_id );
			$wetu_id     = get_post_meta( $item_id, 'lsx_wetu_id', true );
			$skip_import = false;
			
			if ( false !== $wetu_id && '' !== $wetu_id ) {
				$api_key = $this->get_api_key();
				if ( empty( $api_key ) ) {
					$this->log_error( 'WETU API key is not configured.' );
					return false;
				}
				$jdata = wp_remote_get( 'https://wetu.com/API/Pins/' . rawurlencode( $api_key ) . '/Get?ids=' . rawurlencode( $wetu_id ), array( 'timeout' => 20 ) );

				if ( is_wp_error( $jdata ) ) {
					$this->log_error( 'WETU pins request failed: ' . $jdata->get_error_message() );
				} elseif ( ! empty( $jdata ) && isset( $jdata['response'] ) && isset( $jdata['response']['code'] ) && 200 === (int) $jdata['response']['code'] ) {
					$jata = json_decode( wp_remote_retrieve_body( $jdata ), true );
					if ( ! is_array( $jata ) ) {
						$this->log_error( 'WETU pins request returned invalid JSON.' );
						return false;
					}
					$error_message = $this->get_wetu_error_message( $jata );
					if ( '' !== $error_message ) {
						$this->log_error( 'WETU pins request failed: ' . $error_message . '. The API key may not have access to this content.' );
						return false;
					}
					$pin_data = $jata;
					if ( isset( $jata[0] ) && is_array( $jata[0] ) && ! isset( $jata['last_modified'] ) ) {
						$pin_data = $jata[0];
					}
					if ( ! is_array( $pin_data ) || ( ! isset( $pin_data['name'] ) && ! isset( $pin_data['id'] ) && ! isset( $pin_data['content'] ) && ! isset( $pin_data['type'] ) ) ) {
						$this->log_error( 'WETU pins request returned an unexpected response.' );
						return false;
					}
					$return = true;

					// Next lets make sure the tour has been updated on the WETU side.
					$tour_date = get_post_meta( $item_id, 'lsx_wetu_modified_date', true );

					$last_modified = isset( $pin_data['last_modified'] ) ? $pin_data['last_modified'] : '';

					if ( false !== $tour_date && '' !== $tour_date && '' !== $last_modified ) {
						if ( $this->is_remote_older_or_same( $tour_date, $last_modified ) ) {

							if ( class_exists( 'ActionScheduler_Logger' ) ) {
								\ActionScheduler_Logger::instance()->log(
									'wetu_skipped',
									'WETU Date - ' . $last_modified,
								);
							}
							$skip_import = true;
							update_post_meta( $item_id, 'lsx_wetu_modified_date', $last_modified );
						}
					}

					if ( false === $skip_import ) {
						// Check for a thumbnail.
						if ( ! has_post_thumbnail( $item_id ) ) {
							$importable[] = 'featured_image';
							$importable[] = 'banner_image';
						}
						$importer     = false;
						$response     = false;
						$has_gallery = get_post_meta( $item_id, 'gallery', false );
						if ( false === $has_gallery || empty( $has_gallery ) ) {
							$importable[] = 'gallery';
						}

						if ( 'accommodation' === $post_type ) {
							$importable = $this->get_accommodation_flags( $importable );
							if ( defined( 'WP_DEBUG' ) && WP_DEBUG && class_exists( 'ActionScheduler_Logger' ) ) {
								\ActionScheduler_Logger::instance()->log(
									'wetu_parameters',
									wp_json_encode( $importable )
								);
							}
							$importer = new \LSX_WETU_Importer_Accommodation();
							$response = $importer->import_row( $jata, $wetu_id, $item_id, array(), $importable, array() );
							if ( false !== $response && 0 !== (int) $response ) {
								$importer->remove_from_queue( $response );
							} else {
								$return = false;
							}
						} else if ( 'destination' === $post_type ) {
							$importable = $this->get_destination_flags( $importable );
							if ( defined( 'WP_DEBUG' ) && WP_DEBUG && class_exists( 'ActionScheduler_Logger' ) ) {
								\ActionScheduler_Logger::instance()->log(
									'wetu_parameters',
									wp_json_encode( $importable )
								);
							}
							$importer = new \LSX_WETU_Importer_Destination();
							$response = $importer->import_row( $jata, $wetu_id, $item_id, array(), $importable, array() );
							if ( false !== $response && 0 !== (int) $response ) {
								$importer->remove_from_queue( $response );
							} else {
								$return = false;
							}
						}

						if ( false !== $importer ) {
							$importer->cleanup_posts();
							if ( '' !== $last_modified && is_numeric( $response ) && (int) $response > 0 && ! is_wp_error( $response ) ) {
								update_post_meta( $item_id, 'lsx_wetu_modified_date', $last_modified );
							}
						}
					}
				} else {
					$this->log_error( 'WETU pins request failed with HTTP ' . (int) wp_remote_retrieve_response_code( $jdata ) );
				}
			}
		}
		return $return;
	}
	
	/**
	 * Gets the importable fields for a destination.
	 *
	 * @param array $flags Existing flags.
	 * @return array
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
	 * Gets the importable fields for accommodation.
	 *
	 * @param array $flags Existing flags.
	 * @return array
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
	 * Returns the WETU API error message when the response is an error payload.
	 *
	 * @param mixed $data Decoded response.
	 * @return string
	 */
	private function get_wetu_error_message( $data ) {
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
	 * Logs a WETU automation error without exposing the API key.
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	private function log_error( $message ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		// Request errors can quote the URL, which carries the API key.
		$sanitized = preg_replace( '#https?://[^\s"\']+#i', '[url removed]', $message );
		error_log( 'Wetu Content Importer: ' . $sanitized );
		if ( function_exists( 'set_transient' ) ) {
			set_transient( 'lsx_wetu_importer_last_error', $sanitized, 5 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Gets the API key stored in the options table, or the WETU_API_KEY constant when defined.
	 *
	 * @return string|false
	 */
	public function get_api_key() {
		$api_key = false;
		$options = lsx_wetu_get_options();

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