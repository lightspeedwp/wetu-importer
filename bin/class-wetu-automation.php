<?php
/**
 * Class WETU Automation using the Action Scheduler.
 *
 * @package   lsx\wetu_importer\classes
 * @author    LightSpeed
 * @license   GPL-2.0+
 * @link
 * @copyright 2020 LightSpeed
 */

namespace lsx\wetu_importer\classes;

use WP_Query;

/**
 * Class Admin
 *
 * @package tsp_child\classes
 */
class WETU_Automation {

	/**
	 * Holds class instance
	 *
	 * @since 1.0.0
	 *
	 * @var      object tsp_child\classes\WETU_Automation()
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
		add_action( 'init', array( $this, 'tester_init' ) );
	}

	/**
	 * Return an instance of this class.
	 *
	 * @since 1.0.0
	 *
	 * @return    object \tsp_child\classes\WETU_Automation()    A single instance of this class.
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
			$this->schedule_main_action();
			add_action( 'lsx_wetu_master_sync', array( $this, 'run_main_actions' ), 10 );

			// These are the actions which sync the individual items.
			add_action( 'lsx_wetu_sync_tour', array( $this, 'tour_sync_action' ), 10, 1 );
			add_action( 'lsx_wetu_sync_que', array( $this, 'que_sync_action' ), 10 );
			add_action( 'lsx_wetu_sync_pin', array( $this, 'pins_sync_action' ), 10, 2 );
		}

		$options          = lsx_wetu_get_options();

		// Set the options.
		$this->options = $options;
		$this->api_key = false;

		if ( ! defined( 'WETU_API_KEY' ) ) {
			if ( isset( $options['api_key'] ) && '' !== $options['api_key'] ) {
				$this->api_key = $options['api_key'];
			}
		} else {
			$this->api_key = WETU_API_KEY;
		}
	}

	/**
	 * Register the test functions.
	 *
	 * @return void
	 */
	public function tester_init() {
		if ( isset( $_GET['wetu_main_debug'] ) ) {
			$this->run_main_actions();
			die();
		}

		if ( isset( $_GET['wetu_tour_debug'] ) ) {
			$this->tour_sync_action( $_GET['wetu_tour_debug'] );
			die();
		}

		if ( isset( $_GET['wetu_pin_debug'] ) ) {
			$this->pins_sync_action( $_GET['wetu_pin_debug'], false );
			die();
		}
	}

	/**
	 * This will schedule our main action if it is not found.
	 * It will run daily.
	 *
	 * @return void
	 */
	public function schedule_main_action() {
		//master scheduled actions
		if ( ! wp_next_scheduled( 'lsx_wetu_master_sync' ) ) {
			$master_sync_scheduler = strtotime( '01:00:00' );
			wp_schedule_event( $master_sync_scheduler, 'daily', 'lsx_wetu_master_sync' );
		}
	}

	/**
	 * Grab the tours and compare them to the 
	 *
	 * @return void
	 */
	public function run_main_actions() {
		$tours      = $this->get_current_tours();
		$wetu_tours = $this->get_wetu_tours();

		if ( ! empty( $tours ) ) {

			foreach ( $tours as $tour ) {
				// Remove our current tours from the que.
				$wetu_id = get_post_meta( $tour, 'lsx_wetu_id', true );

				//if ( ! empty( $wetu_tours ) && isset( $wetu_tours[ $wetu_id ] ) ) {
					
					// Next lets make sure the tour has been updated on the WETU side.
					$tour_date = get_post_meta( $tour, 'lsx_wetu_modified_date', true );

					if ( false !== $tour_date && '' !== $tour_date ) {
						$tour_mod = strtotime( $tour_date );
						$wetu_mod = strtotime( $wetu_tours[ $wetu_id ]['last_modified'] );

						/*print_r('<pre>');
						print_r($tour_date);
						print_r('-');
						print_r($wetu_tours[ $wetu_id ]['last_modified']);
						print_r('</pre>');*/

						if ( $wetu_mod <= $tour_mod ) {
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
						delete_post_meta( $tour, 'lsx_wetu_modified_date' );
						update_post_meta( $tour, 'lsx_wetu_modified_date', $wetu_tours[ $wetu_id ]['last_modified'] );
					} else {
						delete_post_meta( $tour, 'lsx_wetu_modified_date' );
						update_post_meta( $tour, 'lsx_wetu_modified_date', $wetu_tours[ $wetu_id ]['last_modified'] );
					}
					
					//unset( $wetu_tours[ $wetu_id ] );
				//}

				/*print_r('<pre>');
				print_r($tour);print_r('-');print_r(get_the_title( $tour ));
				print_r('</pre>');*/

				$action_id = as_enqueue_async_action(
					'lsx_wetu_sync_tour', 
					array(
						'tour_id' => $tour,
						'overrides' => array(),
					),
					'lsx_wetu_sync' // . gmdate('dmy')
				);
				update_post_meta( $tour, 'lsx_wetu_sync_action_id', $action_id);
			}

			//To be removed 
			/*var_dump( count($wetu_tours) );
			print_r('<pre>');
			print_r($wetu_tours);
			print_r('</pre>');
			return true;*/

			$action_id = as_enqueue_async_action(
				'lsx_wetu_sync_que',
				array(),
				'lsx_wetu_sync'
			);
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
		error_log( 'Wetu Content Importer: ' . preg_replace( '#https?://[^\s"\']+#i', '[url removed]', $message ) );
		if ( function_exists( 'set_transient' ) ) {
			set_transient( 'lsx_wetu_importer_last_error', $message, 5 * MINUTE_IN_SECONDS );
		}
	}

	public function get_wetu_tours() {
		$tours = array();

		$tags = array(
			'Website',
		);

		foreach ( $tags as $tag ) {
			$data = wp_remote_get( 'https://wetu.com/API/Itinerary/' . $this->api_key . '/V8/List?type=Personal&own=true&tags=' . $tag );

			if ( ! is_wp_error( $data ) && ! empty( $data ) && isset( $data['response'] ) && isset( $data['response']['code'] ) && 200 === $data['response']['code'] ) {
				$jdata  = json_decode( $data['body'], true );

				if ( isset( $jdata['itineraries'] ) && ! empty( $jdata['itineraries'] ) ) {
					foreach ( $jdata['itineraries'] as $jata ) {
						$tours[ $jata['identifier'] ] = $jata;
					}
				}
			}
		}

		return $tours;
	}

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

		$importable = apply_filters( 'wetu_automation_tour_flags', $flags );

		if ( false !== $wetu_id && '' !== $wetu_id ) {
			$response          = false;
			$lsx_wetu_importer = null;
			$jdata = wp_remote_get( 'https://wetu.com/API/Itinerary/V8/Get?id=' . rawurlencode( $wetu_id ), array( 'timeout' => 20 ) );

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
				update_post_meta( $tour_id, 'lsx_wetu_sync_date', strtotime( 'now' ) );
			}
		}
		return $return;
	}

	
	public function que_sync_action() {
		$que = get_option( 'lsx_wetu_importer_que', array() );
		if ( ! empty( $que ) ) {
			foreach ( $que as $q ) {
				// Register the pin sync action
				$action_id = as_enqueue_async_action(
					'lsx_wetu_sync_pin', 
					array(
						'item_id' => $q,
						'gallery' => true,
					),
					'lsx_wetu_sync' // . gmdate('dmy')
				);
				update_post_meta( $q, 'lsx_wetu_sync_action_id', $action_id );
			}
			delete_option( 'lsx_wetu_importer_que' );
		}
	}

	public function pins_sync_action( $item_id = '', $gallery = false ) {
		$return     = false;
		$importable = array();

		if ( '' !== $item_id && false !== $item_id ) {
			$post_type   = get_post_type( $item_id );
			$wetu_id     = get_post_meta( $item_id, 'lsx_wetu_id', true );
			$skip_import = false;
			
			if ( false !== $wetu_id && '' !== $wetu_id ) {
				$jdata = wp_remote_get( 'https://wetu.com/API/Pins/' . $this->api_key . '/Get?ids=' . $wetu_id );

				if ( ! is_wp_error( $jdata ) && ! empty( $jdata ) && isset( $jdata['response'] ) && isset( $jdata['response']['code'] ) && 200 === $jdata['response']['code'] ) {
					$jata = json_decode( $jdata['body'], true );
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
						$tour_mod = strtotime( $tour_date );
						$wetu_mod = strtotime( $last_modified );

						if ( $wetu_mod <= $tour_mod ) {

							if ( class_exists( 'ActionScheduler_Logger' ) ) {
								\ActionScheduler_Logger::instance()->log(
									'wetu_skipped',
									'WETU Date - ' . $last_modified,
								);
							}
							$skip_import = true;
							delete_post_meta( $item_id, 'lsx_wetu_modified_date' );
							update_post_meta( $item_id, 'lsx_wetu_modified_date', $last_modified );
						}
					} else {
						if ( '' !== $last_modified ) {
							delete_post_meta( $item_id, 'lsx_wetu_modified_date' );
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
						$has_gallery = get_post_meta( $item_id, 'gallery', false );
						if ( false === $has_gallery || empty( $has_gallery ) ) {
							$importable[] = 'gallery';
						}

						if ( 'accommodation' === $post_type ) {
							$importable = $this->get_accommodation_flags( $importable );
							if ( class_exists( 'ActionScheduler_Logger' ) ) {
								\ActionScheduler_Logger::instance()->log(
									'wetu_parameters',
									print_r( $importable, true ),
								);
							}
							$importer = new \LSX_WETU_Importer_Accommodation();
							$response = $importer->import_row( $jata, $wetu_id, $item_id, array(), $importable, array() );
							$importer->remove_from_queue( $response );
						} else if ( 'destination' === $post_type ) {
							$importable = $this->get_destination_flags( $importable );
							if ( class_exists( 'ActionScheduler_Logger' ) ) {
								\ActionScheduler_Logger::instance()->log(
									'wetu_parameters',
									print_r( $importable, true ),
								);
							}
							$importer = new \LSX_WETU_Importer_Destination();
							$response = $importer->import_row( $jata, $wetu_id, $item_id, array(), $importable, array() );
							$importer->remove_from_queue( $response );
						}

						if ( false !== $importer ) {
							$importer->cleanup_posts();
						}
					}
				}
			}
		}
		return $return;
	}
	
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
}
