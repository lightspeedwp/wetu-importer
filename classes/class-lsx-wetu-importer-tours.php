<?php
/**
 * @package   LSX_WETU_Importer_Tours
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 * @link
 * @copyright 2017 LightSpeed
 **/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSX_WETU_Importer_Tours extends LSX_WETU_Importer {

	/**
	 * The url to list items from WETU
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $tab_slug = 'tour';

	/**
	 * The url to list items from WETU
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $url = false;

	/**
	 * The query string url to list items from WETU
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $url_qs = false;

	/**
	 * Options
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $options = false;

	/**
	 * The fields you wish to import
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $tour_options = false;

	/**
	 * Initialize the plugin by setting localization, filters, and administration functions.
	 *
	 * @since 1.0.0
	 *
	 * @access private
	 */
	public function __construct() {
		$this->set_variables();
	}

	/**
	 * Sets the variables used throughout the plugin.
	 */
	public function set_variables() {
		parent::set_variables();
		if ( ! empty( $this->api_key ) ) {
			$this->url    = 'https://wetu.com/API/Itinerary/' . rawurlencode( $this->api_key );
			$this->url_qs = '';
		}
		$tour_options = get_option( 'lsx_wetu_importer_tour_settings', false );
		if ( false !== $tour_options ) {
			$this->tour_options = $tour_options;
		}
	}

	/**
	 * Display the importer administration screen
	 */
	public function display_page() {
		$content    = $this->filter_content_options(
			array(
				'title'           => __( 'Title', 'lsx-wetu-importer' ),
				'description'     => __( 'Description', 'lsx-wetu-importer' ),
				'price'           => __( 'Price', 'lsx-wetu-importer' ),
				'duration'        => __( 'Duration', 'lsx-wetu-importer' ),
				'group_size'      => __( 'Group Size', 'lsx-wetu-importer' ),
				'category'        => __( 'Category', 'lsx-wetu-importer' ),
				'itineraries'     => __( 'Itinerary Days', 'lsx-wetu-importer' ),
				'start_end_point' => __( 'Departs from / Ends in', 'lsx-wetu-importer' ),
			),
			array(
				'description' => 'disable_tour_descriptions',
				'category'    => 'disable_tour_tags',
			)
		);
		$itinerary  = array(
			'itinerary_description'    => __( 'Description', 'lsx-wetu-importer' ),
			'itinerary_included'       => __( 'Included', 'lsx-wetu-importer' ),
			'itinerary_excluded'       => __( 'Excluded', 'lsx-wetu-importer' ),
			'room_basis'               => __( 'Room Basis', 'lsx-wetu-importer' ),
			'drinks_basis'             => __( 'Drink Bases', 'lsx-wetu-importer' ),
			'replace_itinerary_images' => __( 'Replace Custom Images', 'lsx-wetu-importer' ),
		);
		$additional = array(
			'accommodation'  => __( 'Sync Accommodation', 'lsx-wetu-importer' ),
			'destination'    => __( 'Sync Destinations', 'lsx-wetu-importer' ),
			'featured_image' => __( 'Featured Image', 'lsx-wetu-importer' ),
			'banner_image'   => __( 'Banner Image', 'lsx-wetu-importer' ),
		);

		$columns = array(
			fn() => $this->render_content_column(
				array( __( 'What content to Sync from WETU', 'lsx-wetu-importer' ) => $content ),
				$this->get_unticked_title( 'disable_tour_title' )
			),
			fn() => $this->render_content_column(
				array(
					__( 'Itinerary Info', 'lsx-wetu-importer' )     => $itinerary,
					__( 'Additional Content', 'lsx-wetu-importer' ) => $additional,
				),
				array( 'replace_itinerary_images' )
			),
		);
		if ( class_exists( 'LSX_TO_Team' ) ) {
			$columns[] = fn() => $this->render_team_column( $this->tour_options );
		}

		$this->render_import_screen(
			$columns,
			fn() => $this->render_next_import_link( 'accommodation', __( 'accommodation', 'lsx-wetu-importer' ) )
		);
	}

	/**
	 * Prints the search form, and the form that fetches the list of tours again.
	 *
	 * @return void
	 */
	protected function render_toolbar() {
		?>
		<div class="alignleft actions">
			<?php $this->search_form(); ?>
		</div>

		<div class="alignleft actions">
			<?php $this->update_options_form(); ?>
		</div>
		<br clear="both" />
		<?php
	}

	/**
	 * Prints the cell shown before the first search.
	 *
	 * @return void
	 */
	protected function render_empty_row() {
		?>
		<td class="date column-date column-ref" colspan="5">
			<strong>
				<?php esc_html_e( 'Search for tours using the search form above', 'lsx-wetu-importer' ); ?>
			</strong>
		</td>
		<?php
	}

	/**
	 * Displays the options for the form.
	 *
	 * @return void
	 */
	public function update_options_form() {
		$form_options = get_option( 'lsx_ti_tours_api_options' );
		if ( false === $form_options ) {
			$form_options = array( 'sample' );
		}
		?>
		<form method="get" class="tour-refresh-form">
			<input type="hidden" name="import" value="<?php echo esc_attr( $this->plugin_slug ); ?>" />
			<input type="hidden" name="tab" value="tour" />
			<input type="hidden" name="refresh_tours" value="true" />
			<input class="content" type="hidden" name="own" value="true" />
			<?php wp_nonce_field( 'lsx_wetu_refresh_tours', 'lsx_wetu_refresh_nonce' ); ?>

			<select name="type">
				<option 
				<?php
				if ( in_array( 'personal', $form_options ) ) {
					echo esc_attr( 'selected="selected"' ); }
				?>
				value="personal"><?php esc_html_e( 'Personal', 'lsx-wetu-importer' ); ?></option>
				<option 
				<?php
				if ( in_array( 'sample', $form_options ) ) {
					echo esc_attr( 'selected="selected"' ); }
				?>
				value="sample"><?php esc_html_e( 'Sample', 'lsx-wetu-importer' ); ?></option>
			</select>
			<input class="button submit" type="submit" value="<?php esc_attr_e( 'Refresh', 'lsx-wetu-importer' ); ?>" />
		</form>
		<?php
	}

	/**
	 * Grab all the current tour posts via the lsx_wetu_id field.
	 *
	 * When several tours share a WETU ID, the published one is used, then the newest. With WPML, only tours
	 * in the language that is imported into are used.
	 *
	 * @return object[] The post_id, meta_value and post_title of each tour, by its WETU ID in lower case.
	 */
	public function find_current_tours() {
		global $wpdb;
		$return = array();

		$current_tours = $wpdb->get_results(
			"
			SELECT key1.post_id,key1.meta_value,key2.post_title
			FROM {$wpdb->postmeta} key1

			INNER JOIN  {$wpdb->posts} key2
			ON key1.post_id = key2.ID

			WHERE key1.meta_key = 'lsx_wetu_id'
			AND key2.post_type = 'tour'

			ORDER BY ( key2.post_status = 'publish' ) DESC, key1.post_id DESC
		"
		);

		if ( null !== $current_tours && ! empty( $current_tours ) ) {
			foreach ( $current_tours as $tour ) {
				$wetu_id = strtolower( $tour->meta_value );
				if ( isset( $return[ $wetu_id ] ) ) {
					continue;
				}
				$post_id = \lsx\wetu_importer\classes\WPML_Compat::get_post_in_language( $tour->post_id, 'tour' );
				if ( $post_id && $post_id !== $tour->post_id ) {
					$tour->post_id    = $post_id;
					$tour->post_title = get_the_title( $post_id );
				}
				if ( $post_id ) {
					$return[ $wetu_id ] = $tour;
				}
			}
		}

		return $return;
	}

	/**
	 * Lists the tours a search finds in the saved list of WETU tours.
	 */
	public function process_ajax_search() {
		$request = $this->read_search_request( 'tour' );
		$tours   = get_transient( 'lsx_ti_tours' );
		if ( false === $request || empty( $tours ) ) {
			return;
		}

		$rows          = array();
		$current_tours = $this->find_current_tours();
		if ( ! empty( $current_tours ) ) {
			_prime_post_caches( array_map( 'intval', array_column( $current_tours, 'post_id' ) ), false, true );
		}

		foreach ( $tours as $position => $tour ) {
			$current            = $current_tours[ strtolower( $tour['identifier'] ?? '' ) ] ?? null;
			$tour['post_id']    = $current ? $current->post_id : 0;
			$tour['post_title'] = $current ? $current->post_title : $tour['name'];

			if ( false === $request['status'] ) {
				$listed = $this->tour_matches( $tour, $request['keywords'], $request['logic'] );
			} elseif ( 'import' === $request['status'] ) {
				$listed = ! $current;
			} else {
				$listed = $current && get_post_status( $current->post_id ) === $request['status'];
			}

			if ( $listed ) {
				$rows[ sanitize_title( $tour['name'] ) . '-' . $tour['identifier'] ] = $this->format_row( $tour, $position );
			}
		}

		$limit = (int) apply_filters( 'lsx_wetu_search_results_limit', 0 );
		$this->print_rows( $limit > 0 ? array_slice( $rows, 0, $limit ) : $rows );
	}

	/**
	 * Whether a tour's name, reference or WETU ID matches one of the keyphrases.
	 *
	 * @param array    $tour       A tour from the saved list.
	 * @param string[] $keyphrases Keyphrases.
	 * @param string   $logic      "and" looks for the whole phrase. Anything else looks for all its words, in any order.
	 * @return bool
	 */
	private function tour_matches( $tour, array $keyphrases, $logic ) {
		foreach ( array_diff( $keyphrases, array( '' ) ) as $keyphrase ) {
			$needles = 'and' === $logic ? array( $keyphrase ) : explode( ' ', $keyphrase );
			foreach ( array( 'name', 'reference_number', 'identifier_key', 'identifier' ) as $field ) {
				if ( $this->multineedle_stripos( $tour[ $field ] ?? '', $needles ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Formats the row for output on the screen.
	 */
	public function format_row( $row = false, $row_key = '' ) {
		if ( false !== $row ) {
			$post_id    = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
			$identifier = isset( $row['identifier'] ) ? $row['identifier'] : '';
			$post_title = isset( $row['post_title'] ) ? $row['post_title'] : '';
			$reference  = isset( $row['reference_number'] ) ? $row['reference_number'] : '';
			$modified   = isset( $row['last_modified'] ) ? gmdate( 'Y/m/d', strtotime( $row['last_modified'] ) ) : '';
			$status     = 'import';

			if ( 0 !== $post_id ) {
				$status = '<a href="' . esc_url( admin_url( '/post.php?post=' . $post_id . '&action=edit' ) ) . '" target="_blank">' . esc_html( get_post_status( $post_id ) ) . '</a>';
			}

			$row_html = '
			<tr class="post-' . $post_id . ' type-tour" id="post-' . $post_id . '">
				<td class="check-column">
					<label for="cb-select-' . esc_attr( $identifier ) . '" class="screen-reader-text">' . esc_html( $post_title ) . '</label>
					<input type="checkbox" data-identifier="' . esc_attr( $identifier ) . '" value="' . $post_id . '" name="post[]" id="cb-select-' . esc_attr( $identifier ) . '">
				</td>
				<td class="column-order">
					' . ( (int) $row_key + 1 ) . '
				</td>
				<td class="post-title page-title column-title">
					' . esc_html( $post_title ) . ' - ' . $status . '
				</td>
				<td class="date column-date">
					' . esc_html( $reference ) . '
				</td>
				<td class="date column-date">
					<abbr title="' . esc_attr( $modified ) . '">' . esc_html( $modified ) . '</abbr><br>Last Modified
				</td>
				<td class="ssid column-ssid">
					' . esc_html( $identifier ) . '
				</td>
			</tr>';
			return $row_html;
		}
	}

	/**
	 * Imports a tour from WETU.
	 */
	public function process_ajax_import() {
		$request = $this->read_import_request( 'tour' );
		if ( false !== $request ) {
			\lsx\wetu_importer\classes\WPML_Compat::run_in_language( $request['post_id'], fn() => $this->import_requested_tour( $request ) );
		}
	}

	/**
	 * Fetches and imports the tour of an import request.
	 *
	 * @param array $request The request, as read_import_request() gives it.
	 * @return void
	 */
	private function import_requested_tour( array $request ) {
		$data = $this->fetch_from_wetu( apply_filters( 'lsx_wetu_language', 'https://wetu.com/API/Itinerary/V8/Get?id=' . rawurlencode( $request['wetu_id'] ) ) );
		if ( empty( $data ) || ! is_array( $data ) ) {
			$this->format_error( esc_html__( 'There was a problem importing ', 'lsx-wetu-importer' ) . get_the_title( $request['post_id'] ) . esc_html__( ', please try again.', 'lsx-wetu-importer' ) );
			return;
		}

		$post_id = $this->import_row( $data, $request['wetu_id'], $request['post_id'], $request['team_members'], $request['content'] );
		$this->format_completed_row( $post_id );
		$this->save_queue();
		$this->attach_destination_images( $request['content'] );
		$this->clean_attached_destinations( $post_id );
	}

	/**
	 * Amends the tours destinations instead of replace.
	 *
	 * @param $id string
	 * @return void
	 */
	public function clean_attached_destinations( $id ) {
		$current_connections = get_post_meta( $id, 'destination_to_tour', false );
		delete_post_meta( $id, 'destination_to_tour' );
		$current_connections = array_unique( $current_connections );

		foreach ( $current_connections as $connection ) {
			add_post_meta( $id, 'destination_to_tour', $connection, false );
		}
	}

	/**
	 * Connect to wetu
	 *
	 * @param $data array
	 * @param $wetu_id string
	 */
	public function import_row( $data, $wetu_id, $id = 0, $team_members = false, $importable_content = array(), $old1 = false, $old2 = false ) {
		$post_name         = '';
		$data_post_content = '';
		$data_post_excerpt = '';

		$current_post = get_post( $id );

		$post = array(
			'post_type' => 'tour',
		);

		$content_used_general_description = false;

		if ( ! empty( $importable_content ) && in_array( 'description', $importable_content ) ) {
			$data_post_content = $current_post instanceof WP_Post ? $current_post->post_content : '';
			if ( isset( $data['summary'] ) && ! empty( $data['summary'] ) ) {
				$data_post_content = $data['summary'];
			}
			$post['post_content'] = $data_post_content;
		}

		// Create or update the post.
		if ( false !== $id && '0' !== $id ) {
			$post['ID'] = $id;
			// Keep the status an editor chose. Anything else, such as a tour in the trash, is published.
			if ( ! in_array( get_post_status( $id ), array( 'draft', 'pending', 'private', 'future' ), true ) ) {
				$post['post_status'] = 'publish';
			}
			$custom_titles_enabled        = isset( $this->options ) && isset( $this->options['disable_tour_title'] ) && 'on' === $this->options['disable_tour_title'];
			$current_title_is_placeholder = ( (string) get_the_title( $id ) === (string) $wetu_id );
			if ( ! $custom_titles_enabled || ( ! empty( $importable_content ) && in_array( 'title', $importable_content ) ) || $current_title_is_placeholder ) {
				$post['post_title'] = $data['name'];
			}
			$id = wp_update_post( $post );
			\lsx\wetu_importer\classes\WPML_Compat::register_post( $id, $wetu_id, false );
		} else {
			// Set the name.
			if ( isset( $data['name'] ) ) {
				$post_name = wp_unique_post_slug( sanitize_title( $data['name'] ), $id, 'draft', 'tour', 0 );
			}

			if ( ! isset( $post['post_content'] ) ) {
				$post['post_content'] = ' ';
			}

			$post['post_name']   = $post_name;
			$post['post_title']  = $data['name'];
			$post['post_status'] = 'publish';
			$id                  = wp_insert_post( $post );

			// Save the WETU ID and the Last date it was modified.
			if ( false !== $id ) {
				add_post_meta( $id, 'lsx_wetu_id', $wetu_id );
				add_post_meta( $id, 'lsx_wetu_modified_date', strtotime( $data['last_modified'] ) );
				\lsx\wetu_importer\classes\WPML_Compat::register_post( $id, $wetu_id, true );
			}
		}

		// Set reference number.
		$this->set_reference_number( $data, $id );

		// Set the team member if it is there.
		if ( post_type_exists( 'team' ) && false !== $team_members && '' !== $team_members && ! empty( $team_members ) ) {
			$this->set_team_member( $id, $team_members );
		}

		$steps = array(
			'price'           => fn() => $this->set_price( $data, $id ),
			'duration'        => fn() => $this->set_duration( $data, $id ),
			'group_size'      => fn() => $this->set_group_size( $data, $id ),
			'category'        => fn() => $this->set_travel_styles( $id, $data ),
			'start_end_point' => fn() => $this->set_start_end_point( $data, $id ),
		);
		if ( ! empty( $data['legs'] ) ) {
			$steps['itineraries'] = fn() => $this->process_itineraries( $data, $id, $importable_content );
		}
		if ( ! empty( $data['routes'] ) ) {
			$steps['map'] = fn() => $this->set_map_data( $data, $id );
		}
		$this->run_import_steps( $importable_content, $steps );

		return $id;
	}

	/**
	 * A loop which runs through each leg on the tour.
	 */
	public function process_itineraries( $data, $id, $importable_content ) {
		$ticked      = is_array( $importable_content ) ? $importable_content : array();
		$current     = $this->get_current_itinerary_days( $id );
		$images      = $this->get_current_itinerary_images( $id );
		$day_counter = 1;
		$leg_counter = 0;
		$days        = array();

		delete_post_meta( $id, 'itinerary' );

		foreach ( array( 'destination', 'accommodation' ) as $connection ) {
			if ( in_array( $connection, $ticked, true ) ) {
				delete_post_meta( $id, $connection . '_to_tour' );
			}
		}

		foreach ( $data['legs'] as $leg ) {
			$is_mobile     = 'Mobile' === $leg['type'];
			$accommodation = in_array( 'accommodation', $ticked, true ) ? $this->set_accommodation( $leg, $id ) : false;
			$destination   = ! $is_mobile && in_array( 'destination', $ticked, true ) ? $this->set_destination( $leg, $id, $leg_counter ) : false;

			// If the Nights are the same mount of days in the array,  then it isnt "By Destination".
			if ( ( 1 <= (int) $leg['nights'] && isset( $leg['periods'] ) ) || 0 === $leg['itinerary_leg_id'] ) {

				foreach ( $leg['periods'] as $day ) {
					$next_day_count = $day_counter + (int) $day['days'];
					$is_range       = ( isset( $leg['stops'] ) && ! $is_mobile ) || 1 < (int) $day['days'];
					$title          = $this->get_day_title( $day_counter, $is_range ? $next_day_count - 1 : null );
					$position       = $this->find_itinerary_day( $current, $title, count( $days ) + 1 );
					$saved          = $current[ $position ] ?? array();

					// A mobile safari has its destinations in the stops.
					if ( $is_mobile && in_array( 'destination', $ticked, true ) ) {
						$destination = $this->get_mobile_destination( $day, $leg, $id );
					}

					// Without a description from WETU, the saved one stays.
					$day['notes'] = $day['notes'] ?? $saved['description'] ?? '';

					$days[]      = $this->build_itinerary_day(
						$title,
						$day,
						$saved,
						$ticked,
						$this->get_day_image( $images, $position, $ticked ),
						$accommodation,
						$destination
					);
					$day_counter = $next_day_count;
				}
			} else {
				// This is for the by destination.
				$next_day_count = $day_counter + (int) $leg['nights'];

				$title          = $this->get_day_title( $day_counter, 0 !== (int) $leg['nights'] ? $next_day_count - 1 : null );
				$position       = $this->find_itinerary_day( $current, $title, count( $days ) + 1 );
				$saved          = $current[ $position ] ?? array();

				if ( $is_mobile && in_array( 'destination', $ticked, true ) ) {
					$destination = $this->get_mobile_destination( array( 'period_start_day' => $day_counter ), $leg, $id );
				}

				$days[]      = $this->build_itinerary_day(
					$title,
					$leg,
					$saved,
					$ticked,
					$this->get_day_image( $images, $position, $ticked ) + array(
						'featured_image'    => $saved['featured_image'] ?? '',
						'featured_image_id' => $saved['featured_image_id'] ?? '',
					),
					$accommodation,
					$destination
				);
				$day_counter = $next_day_count;
			}
			++$leg_counter;

			if ( ! empty( $days ) ) {
				$this->set_itinerary_day( $days, $id );
			}
		}

		apply_filters( 'lsx_wetu_itinerary_complete', $id );
	}

	/**
	 * The title of an itinerary entry, such as "Day 1" or "Day 2 - 4".
	 *
	 * @param int      $first The first day.
	 * @param int|null $last  The last day, or null for a single day.
	 * @return string
	 */
	private function get_day_title( $first, $last = null ) {
		return esc_attr__( 'Day ', 'lsx-wetu-importer' ) . $first . ( null === $last ? '' : ' - ' . $last );
	}

	/**
	 * The image to keep for an itinerary entry.
	 *
	 * @param array    $images The current images, by entry.
	 * @param int      $day    The saved entry's number.
	 * @param string[] $ticked The ticked content options.
	 * @return string[] The image fields, or an empty array without an image.
	 */
	private function get_day_image( array $images, $day, array $ticked ) {
		if ( in_array( 'replace_itinerary_images', $ticked, true ) ) {
			$images = array(
				$day => array(
					'url' => '',
					'id'  => '',
				),
			);
		}
		if ( ! isset( $images[ $day ] ) ) {
			return array();
		}
		return array(
			'featured_image'    => $images[ $day ]['url'],
			'featured_image_id' => $images[ $day ]['id'],
		);
	}

	/**
	 * Builds an itinerary entry. Content that is not ticked keeps what was saved.
	 *
	 * @param string           $title         The title.
	 * @param array            $source        The WETU data of the period or leg.
	 * @param array            $saved         The saved entry for the same days, or an empty array.
	 * @param string[]         $ticked        The ticked content options.
	 * @param string[]         $image         The image fields.
	 * @param int|string|false $accommodation The accommodation's post ID, or false.
	 * @param int|string|false $destination   The destination's post ID, or false.
	 * @return array
	 */
	private function build_itinerary_day( $title, array $source, array $saved, array $ticked, array $image, $accommodation, $destination ) {
		$field = fn( $option, $key, $saved_key ) => ( in_array( $option, $ticked, true ) ? ( $source[ $key ] ?? '' ) : ( $saved[ $saved_key ] ?? '' ) );
		$link  = fn( $option, $post_id ) => in_array( $option, $ticked, true ) ? array_filter( array( $post_id ), fn( $value ) => false !== $value ) : ( $saved[ $option . '_to_tour' ] ?? array() );

		return array(
			'title'       => $title,
			'description' => $field( 'itinerary_description', 'notes', 'description' ),
		) + $image + array(
			'accommodation_to_tour' => $link( 'accommodation', $accommodation ),
			'destination_to_tour'   => $link( 'destination', $destination ),
			'included'              => $field( 'itinerary_included', 'included', 'included' ),
			'excluded'              => $field( 'itinerary_excluded', 'excluded', 'excluded' ),
			'room_basis'            => $field( 'room_basis', 'room_basis', 'room_basis' ),
			'drinks_basis'          => $field( 'drinks_basis', 'drinks_basis', 'drinks_basis' ),
		);
	}

	/**
	 * Finds the saved itinerary entry for the same days, so its content can be kept.
	 *
	 * The day numbers are compared, not the words, because the title may be translated.
	 *
	 * @param array  $days     The saved entries.
	 * @param string $title    The new entry's title, such as "Day 2 - 4".
	 * @param int    $position The new entry's 1-based position.
	 * @return int The key of the entry with the same days, or else of the first that starts on the same day, or else the 1-based position fallback when the saved title at that position has no digits. 0 when there is none.
	 */
	private function find_itinerary_day( array $days, $title, $position = 0 ) {
		$numbers = fn( $text ) => preg_match_all( '/\d+/', (string) $text, $found ) ? $found[0] : array();
		$wanted  = $numbers( $title );
		$starts  = 0;

		foreach ( $days as $key => $day ) {
			$saved = $numbers( $day['title'] ?? '' );
			if ( $saved === $wanted ) {
				return $key;
			}
			if ( 0 === $starts && isset( $saved[0], $wanted[0] ) && $saved[0] === $wanted[0] ) {
				$starts = $key;
			}
		}

		if ( 0 === $starts && $position > 0 && isset( $days[ $position ] ) ) {
			$saved = $numbers( $days[ $position ]['title'] ?? '' );
			if ( empty( $saved ) ) {
				return $position;
			}
		}

		return $starts;
	}

	/**
	 * The saved itinerary entries, numbered from 1.
	 *
	 * Tour Operator saves all the entries in one field. A field with a single entry is read too.
	 *
	 * @param int|string $id The tour's post ID.
	 * @return array<int, array>
	 */
	private function get_current_itinerary_days( $id ) {
		$days = array();
		foreach ( (array) get_post_meta( $id, 'itinerary', false ) as $saved ) {
			if ( is_array( $saved ) ) {
				$days = array_merge( $days, isset( $saved['title'] ) || isset( $saved['featured_image'] ) ? array( $saved ) : array_values( array_filter( $saved, 'is_array' ) ) );
			}
		}
		return $days ? array_combine( range( 1, count( $days ) ), $days ) : array();
	}

	/**
	 * Grabs the current itinerary images set, and logs them against an entry counter.
	 *
	 * Historically this field has held values that are not valid URLs -- a bare
	 * attachment ID, or "https://" followed by a bare attachment ID (see
	 * normalize_featured_image_value() for exactly how the latter happens on
	 * save). Carrying either shape forward unnormalized guarantees WordPress
	 * core's own save-time URL sanitizer keeps re-corrupting it on every future
	 * save of the tour, and leaves the itinerary renderer's actual read path --
	 * the `featured_image_id` companion field -- permanently empty. Every value
	 * is normalized to a real attachment URL plus its numeric ID before being
	 * carried forward, so a sync self-heals previously corrupted or ID-only
	 * entries instead of perpetuating them.
	 *
	 * @param integer $id
	 * @return array<int, array{url: string, id: string}>
	 */
	public function get_current_itinerary_images( $id = 0 ) {
		$current_featured_images = array();
		if ( 0 !== $id ) {
			foreach ( $this->get_current_itinerary_days( $id ) as $counter => $itinerary ) {
				if ( isset( $itinerary['featured_image'] ) && '' !== $itinerary['featured_image'] ) {
					$normalized = $this->normalize_featured_image_value( $itinerary['featured_image'] );

					if ( null !== $normalized ) {
						$current_featured_images[ $counter ] = $normalized;
					}
				}
			}
		}
		return $current_featured_images;
	}

	/**
	 * Normalizes a stored itinerary `featured_image` value into a real attachment
	 * URL plus its numeric ID.
	 *
	 * This field is a CMB2 `file` type nested in a `group`, so CMB2 expects (and,
	 * via CMB2_Sanitize::file() -> sanitize_and_secure_url(), re-sanitizes on
	 * every save of the tour) its value as a URL. That sanitizer calls
	 * WordPress core's esc_url_raw() and set_url_scheme(), which treat any
	 * schemeless string as a bare domain missing its protocol and prefix it with
	 * "https://" -- the same behaviour that turns "example.com" typed into a
	 * user profile's Website field into "https://example.com". A bare attachment
	 * ID such as "945" is not a domain, but core has no way to know that, so it
	 * becomes the non-functional "https://945" the moment a human re-saves the
	 * tour in wp-admin, even if they never touched this specific field.
	 *
	 * @param string $value The raw stored value: a real URL, a bare attachment
	 *                       ID, or an already-corrupted "https://<id>" string.
	 * @return array{url: string, id: string}|null Null when the value cannot be
	 *                       resolved to an attachment that still exists.
	 */
	protected function normalize_featured_image_value( string $value ): ?array {
		$attachment_id = match ( true ) {
			ctype_digit( $value ) => (int) $value,
			str_starts_with( $value, 'https://' ) && ctype_digit( substr( $value, 8 ) ) => (int) substr( $value, 8 ),
			str_starts_with( $value, 'http://' ) && ctype_digit( substr( $value, 7 ) ) => (int) substr( $value, 7 ),
			default => null,
		};

		if ( null !== $attachment_id ) {
			$url = wp_get_attachment_url( $attachment_id );

			return empty( $url ) ? null : array(
				'url' => $url,
				'id'  => (string) $attachment_id,
			);
		}

		// Already a real URL -- the expected shape. Resolve its attachment ID so
		// the `featured_image_id` companion field (what the itinerary renderer
		// actually reads, see lsx_to_itinerary_thumbnail() in tour-operator) gets
		// populated too, instead of staying permanently empty.
		$attachment_id = attachment_url_to_postid( $value );

		return array(
			'url' => $value,
			'id'  => $attachment_id > 0 ? (string) $attachment_id : '',
		);
	}

	/**
	 * Sets the departs from and ends in points on the tours.
	 *
	 * @param array  $data
	 * @param string $id
	 * @return void
	 */
	public function set_start_end_point( $data, $id ) {
		delete_post_meta( $id, 'departs_from' );
		delete_post_meta( $id, 'ends_in' );
		$departs_from = false;
		$ends_in      = false;

		$args = array(
			'points'      => $data['legs'],
			'start_index' => 0,
			'end_index'   => count( $data['legs'] ) - 2,
		);
		$args = apply_filters( 'lsx_wetu_start_end_args', $args, $data );

		if ( ! empty( $args['points'] ) && is_array( $args['points'] ) ) {
			$leg_counter = 0;

			foreach ( $args['points'] as $point ) {
				// If we are in the first leg,  and the destination was attached then save it as the departure field.
				if ( $leg_counter === $args['start_index'] ) {
					$departs_from = $point['destination_content_entity_id'];
				}
				// If its the last leg then save it as the ends in.
				if ( $leg_counter === $args['end_index'] ) {
					$ends_in = $point['destination_content_entity_id'];
				}
				$leg_counter++;
			}

			if ( false !== $departs_from ) {
				$departs_from = apply_filters( 'lsx_wetu_departs_from_id', $departs_from, $data, $this );
				$departs_from_destination = $this->set_country( $departs_from, $id );
				if ( false !== $departs_from_destination ) {
					add_post_meta( $id, 'departs_from', $departs_from_destination, true );
				}
			}

			if ( false !== $ends_in ) {
				$ends_in             = apply_filters( 'lsx_wetu_ends_in_id', $ends_in, $data, $this );
				$ends_in_destination = $this->set_country( $ends_in, $id );
				if ( false !== $ends_in_destination ) {
					add_post_meta( $id, 'ends_in', $ends_in_destination, true );
				}
			}
		}
	}

	/**
	 * Gets the destination for the mobile camp.
	 *
	 * @param $day
	 * @param $leg
	 * @return void
	 */
	public function get_mobile_destination( $day, $leg, $id ) {
		$current_destination = false;
		$current_day         = (int) $day['period_start_day'];
		if ( isset( $leg['stops'] ) ) {
			foreach ( $leg['stops'] as $stop ) {
				$arrival_day   = (int) $stop['arrival_day'];
				$departure_day = (int) $stop['departure_day'];
				if ( $arrival_day <= $current_day && $current_day <= $departure_day ) {
					$current_destination = $this->set_destination( $stop, $id, 0 );
				}
			}
		}
		return $current_destination;
	}

	/**
	 * Run through your routes and save the points as a KML file.
	 */
	public function set_map_data( $data, $id, $zoom = 9 ) {
		if ( ! empty( $data['routes'] ) ) {
			delete_post_meta( $id, 'wetu_map_points' );

			$points = array();

			foreach ( $data['routes'] as $route ) {

				if ( isset( $route['points'] ) && '' !== $route['points'] ) {

					$temp_points   = explode( ';', $route['points'] );
					$point_counter = count( $temp_points );

					for ( $x = 0; $x <= $point_counter; $x++ ) {
						$y        = $x + 1;
						$points[] = $temp_points[ $x ] . ',' . $temp_points[ $y ];
						$x++;
					}
				}
			}

			if ( ! empty( $points ) ) {
				$this->save_custom_field( implode( ' ', $points ), 'wetu_map_points', $id, false, true );
			}
		}
	}

	// CLASS SPECIFIC FUNCTIONS.

	/**
	 * Set the Itinerary Day.
	 */
	public function set_itinerary_day( $day, $id ) {
		$this->save_custom_field( $day, 'itinerary', $id, false, true );
	}

	/**
	 * Set the ref number
	 */
	public function set_reference_number( $data, $id ) {
		if ( isset( $data['reference_number'] ) && '' !== $data['reference_number'] ) {
			$this->save_custom_field( $data['reference_number'], 'lsx_wetu_ref', $id );
		}
	}

	/**
	 * Set the price.
	 */
	public function set_price( $data, $id ) {
		// Price.
		if ( isset( $data['price'] ) && '' !== $data['price'] ) {
			$price = $data['price'];
			if ( false === apply_filters( 'lsx_wetu_importer_disable_tour_price_filter', false ) ) {
				$price = preg_replace( '/[^0-9,.]/', '', $price );
			}
			$meta_key = apply_filters( 'lsx_wetu_importer_price_meta_key', 'price' );
			$this->save_custom_field( $price, $meta_key, $id );
		}

		// Price includes.
		if ( isset( $data['price_includes'] ) && '' !== $data['price_includes'] ) {
			$meta_key = apply_filters( 'lsx_wetu_importer_included_meta_key', 'included' );
			$this->save_custom_field( $data['price_includes'], $meta_key, $id );
		}

		// Price Excludes.
		if ( isset( $data['price_excludes'] ) && '' !== $data['price_excludes'] ) {
			$meta_key = apply_filters( 'lsx_wetu_importer_not_included_meta_key', 'not_included' );
			$this->save_custom_field( $data['price_excludes'], $meta_key, $id );
		}
	}

	/**
	 * Set the duration.
	 */
	public function set_duration( $data, $id ) {
		if ( isset( $data['days'] ) && ! empty( $data['days'] ) ) {
			$price = $data['days'];
			$price = preg_replace( '/[^0-9,.]/', '', $price );
			$this->save_custom_field( $price, 'duration', $id );
		}
	}

	/**
	 * Set the group size
	 */
	public function set_group_size( $data, $id ) {
		if ( isset( $data['group_size'] ) && ! empty( $data['group_size'] ) ) {
			$group_size = $data['group_size'];
			$this->save_custom_field( $group_size, 'group_size', $id );
		}
	}

	/**
	 * Takes the WETU tags and sets the Travel Styles.
	 *
	 * @param string $id
	 * @param array  $travel_styles
	 * @return void
	 */
	public function set_travel_styles( $id, $data ) {
		$raw_tags = isset( $data['tags'] ) ? $data['tags'] : array();
		$tags     = apply_filters( 'lsx_wetu_importer_tour_travel_styles', $raw_tags, $id, $this );
		if ( ! empty( $raw_tags ) && ! empty( $tags ) ) {
			foreach ( $tags as $tag ) {
				$this->set_term( $id, $tag, 'travel-style' );
			}
		}
	}

	/**
	 * Connects the Accommodation if its available
	 */
	public function set_accommodation( $day, $id ) {
		$ac_id = false;
		if ( false === $this->current_accommodation ) {
			$this->current_accommodation = $this->find_current_accommodation();
		}

		if ( isset( $day['content_entity_id'] ) && ! empty( $day['content_entity_id'] ) && ! in_array( (int) $day['content_entity_id'], array( 25862 ) ) ) {
			if ( false !== $this->current_accommodation && ! empty( $this->current_accommodation ) && array_key_exists( $day['content_entity_id'], $this->current_accommodation ) ) {
				$ac_id = $this->current_accommodation[ $day['content_entity_id'] ];
			} else {
				$ac_id = wp_insert_post(
					array(
						'post_type'   => 'accommodation',
						'post_status' => 'draft',
						'post_title'  => $day['content_entity_id'],
					)
				);

				if ( is_wp_error( $ac_id ) || empty( $ac_id ) ) {
					$ac_id = false;
				} else {
					$this->current_accommodation[ $day['content_entity_id'] ] = $ac_id;
					$this->save_custom_field( $day['content_entity_id'], 'lsx_wetu_id', $ac_id );
					\lsx\wetu_importer\classes\WPML_Compat::register_post( $ac_id, $day['content_entity_id'], true );

					// The name is fetched a few seconds later, so the tour import makes no extra request.
					\lsx\wetu_importer\classes\WETU_Placeholder_Titles::schedule( $ac_id );
				}
			}

			if ( false !== $ac_id ) {
				// Attach the current accommodation to the tour.
				$this->save_custom_field( $ac_id, 'accommodation_to_tour', $id, false, true );

				// Save the current tour to the accommodation.
				$this->save_custom_field( $id, 'tour_to_accommodation', $ac_id, false, true );
				$this->queue_item( $ac_id );
			}
		}
		return $ac_id;
	}

	/**
	 * Gives each tour a featured image and a banner from one of its destinations, chosen at random.
	 *
	 * @param array|false $importable_content The ticked content options.
	 * @return void
	 */
	public function attach_destination_images( $importable_content = array() ) {
		$ticked       = is_array( $importable_content ) ? $importable_content : array();
		$set_featured = in_array( 'featured_image', $ticked, true );
		$set_banner   = in_array( 'banner_image', $ticked, true );

		if ( empty( $this->api_key ) || false === $this->destination_images || ( ! $set_featured && ! $set_banner ) ) {
			return;
		}

		$this->shuffle_assoc( $this->destination_images );
		foreach ( $this->destination_images as $tour => $destinations ) {
			shuffle( $destinations );

			foreach ( $destinations as $destination ) {
				$data = $this->fetch_from_wetu( 'https://wetu.com/API/Pins/' . rawurlencode( $this->api_key ) . '/Get?&ids=' . rawurlencode( $destination[1] ) );
				if ( empty( $data[0]['content']['images'] ) ) {
					continue;
				}

				$this->find_attachments( $destination[0] );

				$image_set = $set_featured && $this->set_featured_image( $data, $tour );
				if ( $set_banner ) {
					$image_set = $this->set_banner_image( $data, $tour ) || $set_featured;
				}
				if ( $image_set ) {
					break;
				}
			}
		}
	}

	/**
	 * Creates the main gallery data
	 */
	public function set_featured_image( $data, $id ) {
		$image_set = false;
		$counter   = 0;

		if ( is_array( $data[0]['content']['images'] ) && ! empty( $data[0]['content']['images'] ) ) {
			$images_array = $data[0]['content']['images'];

			if ( isset( $this->options['enable_tour_featured_random'] ) && 'on' === $this->options['enable_tour_featured_random'] ) {
				shuffle( $images_array );
			}

			foreach ( $images_array as $v ) {

				if ( true === $image_set ) {
					$counter++;
					continue;
				}

				$temp_featured_image = $this->attach_image( $v, $id );

				if ( false !== $temp_featured_image ) {
					$this->featured_image = $temp_featured_image;
					update_post_meta( $id, '_thumbnail_id', $this->featured_image );
					$image_set = true;
				}

				$counter++;
			}
		}
		return $image_set;
	}

	/**
	 * Sets a banner image
	 */
	public function set_banner_image( $data, $id, $content = array( 'none' ) ) {
		$image_set = false;
		$counter   = 0;

		if ( is_array( $data[0]['content']['images'] ) && ! empty( $data[0]['content']['images'] ) ) {

			foreach ( $data[0]['content']['images'] as $v ) {
				if ( true === $image_set || 0 === $counter ) {
					$counter++;
					continue;
				}

				$temp_banner = $this->attach_image(
					$v,
					$id,
					array(
						'width'    => '1920',
						'height'   => '600',
						'cropping' => 'c',
					)
				);

				if ( false !== $temp_banner ) {
					$this->banner_image = $temp_banner;

					$new_banner = array(
						'banner_image' => array(
							'cmb-field-0' => $this->banner_image,
						),
					);
					update_post_meta( $id, 'image_group', $new_banner );
					$image_set = true;
				}
				$counter++;
			}
		}

		return $image_set;
	}

	/**
	 * The header of the item list
	 */
	public function table_header() {
		echo '<thead>';
		$this->render_table_row(
			array(
				array( 'column-order', 'order', __( 'Order', 'lsx-wetu-importer' ) ),
				array( 'column-title', 'title', __( 'Title', 'lsx-wetu-importer' ) ),
				array( 'column-date', 'ref', __( 'Ref', 'lsx-wetu-importer' ) ),
				array( 'column-date', 'date', __( 'Date', 'lsx-wetu-importer' ) ),
				array( 'column-ssid', 'ssid', __( 'WETU ID', 'lsx-wetu-importer' ) ),
			)
		);
		echo '</thead>';
	}

	/**
	 * The footer of the item list
	 */
	public function table_footer() {
		echo '<tfoot>';
		$this->render_table_row(
			array(
				array( 'column-order', 'order', __( 'Order', 'lsx-wetu-importer' ) ),
				array( 'column-title', '', __( 'Title', 'lsx-wetu-importer' ) ),
				array( 'column-date', 'ref', __( 'Ref', 'lsx-wetu-importer' ) ),
				array( 'column-date', '', __( 'Date', 'lsx-wetu-importer' ) ),
				array( 'column-ssid', '', __( 'WETU ID', 'lsx-wetu-importer' ) ),
			)
		);
		echo '</tfoot>';
	}
}
