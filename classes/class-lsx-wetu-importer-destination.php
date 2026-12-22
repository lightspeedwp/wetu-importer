<?php
/**
 * @package   LSX_WETU_Importer_Destination
 * @author    LightSpeed
 * @license   GPL-2.0+
 * @link
 * @copyright 2016 LightSpeed
 **/

class LSX_WETU_Importer_Destination extends LSX_WETU_Importer {

	use LSX_WETU_Importer_Pins;

	/**
	 * The url to list items from WETU
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $tab_slug = 'destination';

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
	public $destination_options = false;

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
		$this->set_pin_variables();

		$destination_options = get_option( 'lsx_wetu_importer_destination_settings', false );

		if ( false !== $destination_options ) {
			$this->destination_options = $destination_options;
		}
	}

	/**
	 * Display the importer administration screen
	 */
	public function display_page() {
		$content    = $this->filter_content_options(
			array(
				'title'       => __( 'Title', 'lsx-wetu-importer' ),
				'description' => __( 'Description', 'lsx-wetu-importer' ),
				'gallery'     => __( 'Main Gallery', 'lsx-wetu-importer' ),
				'location'    => __( 'Location', 'lsx-wetu-importer' ),
				'videos'      => __( 'Videos', 'lsx-wetu-importer' ),
			),
			array(
				'title'       => 'disable_destination_title',
				'description' => 'disable_destination_descriptions',
			)
		);
		$additional = $this->filter_content_options(
			array(
				'country'        => __( 'Set Country', 'lsx-wetu-importer' ),
				'continent'      => __( 'Set Continent', 'lsx-wetu-importer' ),
				'featured_image' => __( 'Set Featured Image', 'lsx-wetu-importer' ),
				'banner_image'   => __( 'Set Banner Image', 'lsx-wetu-importer' ),
			),
			array(
				'featured_image' => 'disable_destination_image_featured',
				'banner_image'   => 'disable_destination_image_banner',
			)
		);
		$travel     = array(
			'electricity'     => __( 'Electricity', 'lsx-wetu-importer' ),
			'banking'         => __( 'Banking', 'lsx-wetu-importer' ),
			'cuisine'         => __( 'Cuisine', 'lsx-wetu-importer' ),
			'climate'         => __( 'Climate', 'lsx-wetu-importer' ),
			'transport'       => __( 'Transport', 'lsx-wetu-importer' ),
			'dress'           => __( 'Dress', 'lsx-wetu-importer' ),
			'health'          => __( 'Health', 'lsx-wetu-importer' ),
			'safety'          => __( 'Safety', 'lsx-wetu-importer' ),
			'visa'            => __( 'Visa', 'lsx-wetu-importer' ),
			'additional_info' => __( 'General', 'lsx-wetu-importer' ),
		);

		$columns = array(
			fn() => $this->render_content_column(
				array(
					__( 'What content to Sync from WETU', 'lsx-wetu-importer' ) => $content,
					__( 'Additional Content', 'lsx-wetu-importer' )             => $additional,
				)
			),
			fn() => $this->render_content_column( array( __( 'Travel Information', 'lsx-wetu-importer' ) => $travel ) ),
		);
		if ( class_exists( 'LSX_TO_Team' ) ) {
			$columns[] = fn() => $this->render_team_column( $this->destination_options );
		}

		$this->render_import_screen(
			$columns,
			fn() => esc_html_e( 'Please check the "draft" list for any countries that may have been created.', 'lsx-wetu-importer' )
		);
	}

	/**
	 * Lists the destinations a search finds, here or on WETU.
	 */
	public function process_ajax_search() {
		$request = $this->read_search_request( 'destination' );
		if ( false === $request ) {
			echo esc_attr( 'None found' );
			return;
		}

		if ( false !== $request['status'] ) {
			$this->print_rows( $this->list_imported_pins( 'destination', $request['status'] ) );
			return;
		}

		$this->print_rows(
			$this->search_pins(
				$this->url . '/Search/' . implode( '+', $request['keywords'] ) . '/?all=include',
				fn( $pin ) => ! isset( $pin['type'] ) || in_array( trim( $pin['type'] ), array( 'Destination', 'Area' ), true )
			)
		);
	}

	/**
	 * Imports a destination from WETU.
	 */
	public function process_ajax_import() {
		$this->import_requested_pin( 'destination', esc_html__( 'There was a problem importing your destination, please try refreshing the page.', 'lsx-wetu-importer' ) );
	}

	/**
	 * Connect to wetu
	 */
	public function import_row( $data, $wetu_id, $id = 0, $team_members = false, $importable_content = array(), $safari_brands = false ) {
		if ( 'Destination' === trim( $data[0]['type'] ) || 'Area' === trim( $data[0]['type'] ) ) {
			$post = array(
				'post_type' => 'destination',
			);

			if ( ! empty( $importable_content ) && in_array( 'country', $importable_content ) ) {
				$parent = $this->check_for_parent( $data, $id );
				if ( false !== $parent && 0 !== $parent ) {
					$post['post_parent'] = $parent;
				}
			}

			// Set the post_content.
			if ( ! empty( $importable_content ) && in_array( 'description', $importable_content ) ) {
				if ( isset( $data[0]['content']['general_description'] ) ) {

					if ( in_array( 'strip_tags', $importable_content ) ) {
						$post['post_content'] = wp_strip_all_tags( $data[0]['content']['general_description'] );
					} else {
						$post['post_content'] = $data[0]['content']['general_description'];
					}
				}
			}

			$custom_titles_enabled = isset( $this->options['disable_destination_title'] ) && 'on' === $this->options['disable_destination_title'];
			$update_title          = ! $custom_titles_enabled || ( ! empty( $importable_content ) && in_array( 'title', $importable_content ) );
			$id                    = $this->save_pin_post( $post, $data, $wetu_id, $id, $update_title );

			$this->find_attachments( $id );

			// Set the team member if it is there.
			if ( post_type_exists( 'team' ) && false !== $team_members && '' !== $team_members ) {
				$this->set_team_member( $id, $team_members );
			}

			$this->set_map_data( $data, $id, 9 );

			$steps         = array(
				'videos' => fn() => $this->set_video_data( $data, $id ),
			);
			$travel_fields = array( 'electricity', 'cuisine', 'banking', 'transport', 'dress', 'climate', 'health', 'safety', 'visa', 'additional_info' );
			foreach ( $travel_fields as $field ) {
				$steps[ $field ] = fn() => $this->set_travel_info( $data, $id, $field, $importable_content );
			}
			$this->run_import_steps( $importable_content, $steps );

			// Setup some default for use in the import.
			if ( false !== $importable_content && ( in_array( 'gallery', $importable_content ) || in_array( 'banner_image', $importable_content ) || in_array( 'featured_image', $importable_content ) ) ) {
				$this->find_attachments( $id );

				// The gallery skips the featured and banner images, so it comes last.
				$this->run_import_steps(
					$importable_content,
					array(
						'featured_image' => fn() => $this->set_featured_image( $data, $id ),
						'banner_image'   => fn() => $this->set_banner_image( $data, $id, $importable_content ),
						'gallery'        => fn() => $this->create_main_gallery( $data, $id ),
					)
				);
			}

			$this->run_import_steps(
				$importable_content,
				array( 'continent' => fn() => $this->set_continent( $data, $id ) )
			);
		}

		return $id;
	}

	/**
	 * Saves the room data
	 */
	public function set_travel_info( $data, $id, $meta_key, $importable = array( 'none' ) ) {
		if ( ! empty( $data[0]['travel_information'] ) && isset( $data[0]['travel_information'][ $meta_key ] ) ) {
			$content = $data[0]['travel_information'][ $meta_key ];

			if ( in_array( 'strip_tags', $importable ) ) {
				$content = wp_strip_all_tags( $content );
			}

			$this->save_custom_field( $content, $meta_key, $id );
		}
	}

	/**
	 * Set the Travel Style
	 */
	public function set_continent( $data, $id ) {

		if ( isset( $data[0]['position']['country'] ) && $data[0]['map_object_id'] === $data[0]['position']['country_content_entity_id'] ) {
			// Get the continent code.
			$country_code    = to_country_data( $data[0]['position']['country'], false );
			$continent_code  = to_continent_code( $country_code );
			$continent_label = to_continent_label( $continent_code );

			if ( ! empty( tour_operator()->options['display']['enable_search_region_filter'] ) ) {
				$continent_label = to_continent_region_label( $country_code );
			}

			if ( '' !== $continent_label ) {
				$term = term_exists( trim( $continent_label ), 'continent' );
				if ( ! $term ) {
					$term = wp_insert_term( trim( $continent_label ), 'continent' );

					if ( is_wp_error( $term ) ) {
						echo wp_kses_post( $term->get_error_message() );
					}
				} else {
					wp_set_object_terms( $id, sanitize_title( $continent_label ), 'continent', true );
				}
			}
		}
	}

	/**
	 * Save the list of Accommodation into an option
	 */
	public function check_for_parent( $data = array(), $id ) {
		$country_id = 0;

		if ( $data[0]['position']['country_content_entity_id'] !== $data[0]['position']['destination_content_entity_id'] ) {
			$country_id = $this->set_country( $data[0]['position']['country_content_entity_id'], $id );
		}
		return $country_id;
	}
}
