<?php
/**
 * @package   LSX_WETU_Importer_Accommodation
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 * @link
 * @copyright 2016 LightSpeed
 **/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSX_WETU_Importer_Accommodation extends LSX_WETU_Importer {

	/**
	 * The url to list items from WETU
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $tab_slug = 'accommodation';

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
	public $accommodation_options = false;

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

		// ** This request only works with API KEY **
		// if ( false !== $this->api_username && false !== $this->api_password ) {
		// $this->url    = 'https://wetu.com/API/Pins/';
		// $this->url_qs = 'username=' . $this->api_username . '&password=' . $this->api_password;
		// } elseif ( false !== $this->api_key ) {
			$this->url    = 'https://wetu.com/API/Pins/' . rawurlencode( $this->api_key );
			$this->url_qs = 'all=include';
		// }

		$temp_options = get_option( '_lsx-to_settings', false );

		if ( empty( $this->options ) && false !== $temp_options && isset( $temp_options[ $this->plugin_slug ] ) && ! empty( $temp_options[ $this->plugin_slug ] ) ) {
			$this->options = $temp_options[ $this->plugin_slug ];
		}

		$accommodation_options = get_option( 'lsx_wetu_importer_accommodation_settings', false );

		if ( false !== $accommodation_options ) {
			$this->accommodation_options = $accommodation_options;
		}
	}

	/**
	 * Display the importer administration screen
	 */
	public function display_page() {
		?>
		<div class="wrap to-wrapper">

			<div class="tablenav top">
				<div class="actions">
					<?php $this->search_form(); ?>
				</div>
			</div>

			<form method="get" action="" id="posts-filter">
				<input type="hidden" name="post_type" class="post_type" value="<?php echo esc_attr( $this->tab_slug ); ?>" />

				<table class="wp-list-table widefat fixed posts">
					<?php $this->table_header(); ?>

					<tbody id="the-list">
						<tr class="post-0 type-tour status-none" id="post-0">
							<th class="check-column" scope="row">
								<label for="cb-select-0" class="screen-reader-text"><?php esc_html_e( 'Enter a title to search for and press enter', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td class="post-title page-title column-title">
								<strong>
									<?php esc_html_e( 'Enter a title to search for', 'lsx-wetu-importer' ); ?>
								</strong>
							</td>
							<td class="date column-date">
							</td>
							<td class="ssid column-ssid">
							</td>
						</tr>
					</tbody>

					<?php $this->table_footer(); ?>

				</table>

				<p><input class="button button-primary add" type="button" value="<?php esc_attr_e( 'Add to List', 'lsx-wetu-importer' ); ?>" />
					<input class="button button-primary clear" type="button" value="<?php esc_attr_e( 'Clear', 'lsx-wetu-importer' ); ?>" />
				</p>
			</form>

			<div style="display:none;" class="import-list-wrapper">
				<br />
				<form method="get" action="" id="import-list">

					<div class="row">
						<div class="settings-all" style="width:30%;display:block;float:left;">
							<h3><?php esc_html_e( 'What content to Sync from WETU', 'lsx-wetu-importer' ); ?></h3>
							<ul>
								<li><input class="content" <?php echo ( isset( $this->options['disable_accommodation_title'] ) && 'on' === $this->options['disable_accommodation_title'] ) ? 'checked="checked" ' : ''; ?>type="checkbox" name="content[]" value="title" /> <?php esc_html_e( 'Title', 'lsx-wetu-importer' ); ?></li>
								<?php if ( isset( $this->options['disable_accommodation_descriptions'] ) && 'on' !== $this->options['disable_accommodation_descriptions'] ) { ?>
									<li><input class="content" checked="checked" type="checkbox" name="content[]" value="description" /> <?php esc_html_e( 'Description', 'lsx-wetu-importer' ); ?></li>
								<?php } ?>
								<?php if ( isset( $this->options['disable_accommodation_excerpts'] ) && 'on' !== $this->options['disable_accommodation_excerpts'] ) { ?>
									<li><input class="content" checked="checked" type="checkbox" name="content[]" value="excerpt" /> <?php esc_html_e( 'Excerpt', 'lsx-wetu-importer' ); ?></li>
								<?php } ?>

								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="gallery" /> <?php esc_html_e( 'Main Gallery', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="category" /> <?php esc_html_e( 'Category', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="location" /> <?php esc_html_e( 'Location', 'lsx-wetu-importer' ); ?></li>

								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="destination" /> <?php esc_html_e( 'Connect Destinations', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="rating" /> <?php esc_html_e( 'Rating', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="rooms" /> <?php esc_html_e( 'Rooms', 'lsx-wetu-importer' ); ?></li>

								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="checkin" /> <?php esc_html_e( 'Check In / Check Out', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="facilities" /> <?php esc_html_e( 'Facilities', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="friendly" /> <?php esc_html_e( 'Friendly', 'lsx-wetu-importer' ); ?></li>


								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="special_interests" /> <?php esc_html_e( 'Special Interests', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="spoken_languages" /> <?php esc_html_e( 'Spoken Languages', 'lsx-wetu-importer' ); ?></li>

									<li><input class="content" checked="checked" type="checkbox" name="content[]" value="videos" /> <?php esc_html_e( 'Videos', 'lsx-wetu-importer' ); ?></li>
							</ul>
							<h4><?php esc_html_e( 'Additional Content', 'lsx-wetu-importer' ); ?></h4>
							<ul>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="featured_image" /> <?php esc_html_e( 'Set Featured Image', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="banner_image" /> <?php esc_html_e( 'Set Banner Image', 'lsx-wetu-importer' ); ?></li>
							</ul>
						</div>
						<div style="width:30%;display:block;float:left;">
							<h3><?php esc_html_e( 'Assign a Team Member', 'lsx-wetu-importer' ); ?></h3>
							<?php $this->team_member_checkboxes( $this->accommodation_options ); ?>
						</div>

						<div style="width:30%;display:block;float:left;">
							<h3><?php esc_html_e( 'Assign a Safari Brand', 'lsx-wetu-importer' ); ?></h3>
							<?php
								echo wp_kses_post( $this->taxonomy_checkboxes( 'accommodation-brand', $this->accommodation_options ) );
							?>
						</div>

						<br clear="both" />
					</div>

					<h3><?php esc_html_e( 'Your List', 'lsx-wetu-importer' ); ?></h3>
					<p><input class="button button-primary" type="submit" value="<?php esc_attr_e( 'Sync', 'lsx-wetu-importer' ); ?>" /></p>
					<table class="wp-list-table widefat fixed posts">
						<?php $this->table_header(); ?>

						<tbody>

						</tbody>

						<?php $this->table_footer(); ?>

					</table>

					<p><input class="button button-primary" type="submit" value="<?php esc_attr_e( 'Sync', 'lsx-wetu-importer' ); ?>" /></p>
				</form>
			</div>

			<div style="display:none;" class="completed-list-wrapper">
				<h3><?php esc_html_e( 'Completed', 'lsx-wetu-importer' ); ?> - <small><?php esc_html_e( 'Import your', 'lsx-wetu-importer' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>?import=<?php echo esc_attr( $this->plugin_slug ); ?>&tab=destination"><?php esc_html_e( 'destinations', 'lsx-wetu-importer' ); ?></a> <?php esc_html_e( 'next', 'lsx-wetu-importer' ); ?></small></h3>
				<ul>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Run through the accommodation grabbed from the DB.
	 */
	public function process_ajax_search() {
		$return = false;
		check_ajax_referer( 'lsx_wetu_ajax_action', 'security' );
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'lsx-wetu-importer' ), '', array( 'response' => 403 ) );
		}
		if ( isset( $_POST['action'] ) && 'lsx_tour_importer' === $_POST['action'] && isset( $_POST['type'] ) && 'accommodation' === $_POST['type'] ) {

			$searched_items = false;
			if ( isset( $_POST['keyword'] ) ) {
				$keyphrases = array_map( 'sanitize_text_field', wp_unslash( $_POST['keyword'] ) );
			} else {
				$keyphrases = array( 0 );
			}

			if ( ! is_array( $keyphrases ) ) {
				$keyphrases = array( $keyphrases );
			}
			foreach ( $keyphrases as &$keyword ) {
				$keyword = ltrim( rtrim( $keyword ) );
			}

			$post_status = false;

			if ( in_array( 'publish', $keyphrases ) ) {
				$post_status = 'publish';
			}
			if ( in_array( 'pending', $keyphrases ) ) {
				$post_status = 'pending';
			}
			if ( in_array( 'draft', $keyphrases ) ) {
				$post_status = 'draft';
			}
			if ( in_array( 'import', $keyphrases ) ) {
				$post_status = 'import';
			}

			// If there is a post status use it.
			if ( false !== $post_status ) {

				$accommodation         = array();
				$current_accommodation = $this->find_current_accommodation();
				if ( ! empty( $current_accommodation ) ) {
					_prime_post_caches( array_map( 'intval', array_values( $current_accommodation ) ), false, true );
					foreach ( $current_accommodation as $cs_key => $ccs_id ) {
						$accommodation[] = $this->prepare_row_attributes( $cs_key, $ccs_id );
					}
				}

				// Run through each accommodation and use it.
				if ( ! empty( $accommodation ) ) {
					foreach ( $accommodation as $row_key => $row ) {
						$row['post_title'] = $row['name'];
						if ( 'import' === $post_status ) {
							if ( is_array( $this->queued_imports ) && in_array( $row['post_id'], $this->queued_imports ) ) {
								$current_status = get_post_status( $row['post_id'] );
								if ( 'draft' === $current_status ) {
									$searched_items[ sanitize_title( $row['name'] ) . '-' . $row['id'] ] = $this->format_row( $row );
								}
							} else {
								continue;
							}
						} else {
							if ( 0 === $row['post_id'] ) {
								continue;
							} else {
								$current_status = get_post_status( $row['post_id'] );
								if ( $current_status !== $post_status ) {
									continue;
								}
							}
							$searched_items[ sanitize_title( $row['name'] ) . '-' . $row['id'] ] = $this->format_row( $row, $row_key );
						}
					}
				}
			} else {
				$key_string_search = implode( '+', array_map( 'rawurlencode', $keyphrases ) );
				$search_data       = array();
				if ( ! empty( $this->api_key ) ) {
					$search_data = wp_remote_get( $this->url . '/Search/' . $key_string_search, array( 'timeout' => 20 ) );
				}
				if ( ! is_wp_error( $search_data ) && ! empty( $search_data ) && isset( $search_data['response'] ) && isset( $search_data['response']['code'] ) && 200 === $search_data['response']['code'] ) {

					$search_data = json_decode( $search_data['body'], true );
					$error_message = $this->get_wetu_error_message( $search_data );
					if ( '' !== $error_message ) {
						$this->format_error( $this->report_wetu_error( $error_message ) );
						wp_die();
					}
					if ( ! is_array( $search_data ) ) {
						$this->format_error( $this->report_wetu_error( esc_html__( 'The WETU API returned an invalid response.', 'lsx-wetu-importer' ) ) );
						wp_die();
					}
					$current_accommodation = $this->find_current_accommodation();
					if ( ! is_array( $current_accommodation ) ) {
						$current_accommodation = array();
					}
					foreach ( $search_data as $sdata_key => $sdata ) {
						if ( ! is_array( $sdata ) ) {
							continue;
						}

						if ( ! isset( $sdata['type'] ) || 'Destination' === trim( $sdata['type'] ) || 'Activity' === trim( $sdata['type'] ) || 'Restaurant' === trim( $sdata['type'] ) || 'None' === trim( $sdata['type'] ) || 'Site / Attraction' === trim( $sdata['type'] ) || '' === trim( $sdata['type'] ) ) {
							continue;
						}

						$temp_id = isset( $sdata['id'], $current_accommodation[ $sdata['id'] ] ) ? $current_accommodation[ $sdata['id'] ] : false;
						if ( false === $temp_id ) {
							$sdata['post_id']    = 0;
							$sdata['post_title'] = $sdata['name'];
						} else {
							$sdata['post_id']    = $temp_id;
							$sdata['post_title'] = get_the_title( $temp_id );
						}
						$searched_items[ sanitize_title( $sdata['name'] ) . '-' . $sdata['id'] ] = $this->format_row( $sdata, $sdata_key );
					}
				} elseif ( is_wp_error( $search_data ) ) {
					$this->format_error( $this->report_wetu_error( $search_data->get_error_message() ) );
					wp_die();
				} else {
					/* translators: %d: HTTP response status code. */
					$this->format_error( $this->report_wetu_error( sprintf( esc_html__( 'WETU API request failed with HTTP %d.', 'lsx-wetu-importer' ), (int) wp_remote_retrieve_response_code( $search_data ) ) ) );
					wp_die();
				}
			}

			if ( false !== $searched_items ) {
				$return = implode( $searched_items );
			}
			echo $return;
		}

		wp_die();
	}

	public function prepare_row_attributes( $cs_key, $ccs_id ) {
		$row_item = array(
			'id'            => $cs_key,
			'type'          => 'Accommodation',
			'name'          => get_the_title( $ccs_id ),
			'last_modified' => gmdate( 'Y-m-d', strtotime( 'now' ) ),
			'post_id'       => $ccs_id,
		);
		return $row_item;
	}

	/**
	 * Formats the row for output on the screen.
	 *
	 * @param boolean $row the current row to format.
	 * @return void
	 */
	public function format_row( $row = false, $row_key = 0 ) {
		if ( false !== $row ) {

			$row_key    = (int) $row_key;
			$post_id    = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
			$row_id     = isset( $row['id'] ) ? $row['id'] : '';
			$name       = isset( $row['name'] ) ? $row['name'] : '';
			$post_title = isset( $row['post_title'] ) ? $row['post_title'] : '';
			$modified   = isset( $row['last_modified'] ) ? gmdate( 'Y/m/d', strtotime( $row['last_modified'] ) ) : '';

			$status = 'import';
			if ( 0 !== $post_id ) {
				$status = '<a href="' . esc_url( admin_url( '/post.php?post=' . $post_id . '&action=edit' ) ) . '" target="_blank">' . esc_html( get_post_status( $post_id ) ) . '</a>';
			}

			$row_html = '
			<tr class="post-' . $post_id . ' type-tour" id="post-' . $post_id . '">
				<th class="check-column" scope="row">
					<label for="cb-select-' . esc_attr( $row_id ) . '" class="screen-reader-text">' . esc_html( $name ) . '</label>
					<input type="checkbox" data-identifier="' . esc_attr( $row_id ) . '" value="' . $post_id . '" name="post[]" id="cb-select-' . esc_attr( $row_id ) . '">
				</th>
				<td class="column-order">
					' . ( $row_key + 1 ) . '
				</td>
				<td class="post-title page-title column-title">
					<strong>' . esc_html( $post_title ) . '</strong> - ' . $status . '
				</td>
				<td class="date column-date">
					<abbr title="' . esc_attr( $modified ) . '">' . esc_html( $modified ) . '</abbr><br>Last Modified
				</td>
				<td class="ssid column-ssid">
					' . esc_html( $row_id ) . '
				</td>
			</tr>';
			return $row_html;
		}
	}

	/**
	 * Saves the queue to the option.
	 */
	public function remove_from_queue( $id ) {
		$queued_imports = get_option( 'lsx_wetu_importer_que', array() );
		if ( is_array( $queued_imports ) && ! empty( $queued_imports ) ) {
			$key = array_search( $id, $queued_imports );
			if ( false !== $key ) {
				unset( $queued_imports[ $key ] );
				update_option( 'lsx_wetu_importer_que', $queued_imports, false );
				$this->queued_imports = $queued_imports;
			}
		}
	}

	/**
	 * Connect to wetu
	 */
	public function process_ajax_import() {
		$return = false;
		check_ajax_referer( 'lsx_wetu_ajax_action', 'security' );
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'lsx-wetu-importer' ), '', array( 'response' => 403 ) );
		}

		if ( isset( $_POST['action'] ) && 'lsx_import_items' === $_POST['action'] && isset( $_POST['type'] ) && 'accommodation' === $_POST['type'] && isset( $_POST['wetu_id'] ) ) {

			$wetu_id = sanitize_text_field( wp_unslash( $_POST['wetu_id'] ) );
			if ( isset( $_POST['post_id'] ) ) {
				$post_id = sanitize_text_field( wp_unslash( $_POST['post_id'] ) );
			} else {
				$post_id = 0;
			}

			if ( isset( $_POST['team_members'] ) ) {
				$team_members = array_map( 'sanitize_text_field', wp_unslash( $_POST['team_members'] ) );
			} else {
				$team_members = false;
			}

			if ( isset( $_POST['safari_brands'] ) ) {
				$safari_brands = array_map( 'sanitize_text_field', wp_unslash( $_POST['safari_brands'] ) );
			} else {
				$safari_brands = false;
			}
			delete_option( 'lsx_wetu_importer_accommodation_settings' );

			if ( isset( $_POST['content'] ) && is_array( $_POST['content'] ) && ! empty( $_POST['content'] ) ) {
				$content = array_map( 'sanitize_text_field', wp_unslash( $_POST['content'] ) );
				add_option( 'lsx_wetu_importer_accommodation_settings', $content );
			} else {
				$content = false;
			}

			$lang_path = apply_filters( 'lsx_wetu_language', $this->url . '/Get?' . $this->url_qs . '&ids=' . rawurlencode( $wetu_id ) );
			$jdata     = array();
			if ( ! empty( $this->api_key ) ) {
				$jdata = wp_remote_get( $lang_path, array( 'timeout' => 20 ) );
			}

			if ( ! is_wp_error( $jdata ) && ! empty( $jdata ) && isset( $jdata['response'] ) && isset( $jdata['response']['code'] ) && 200 === $jdata['response']['code'] ) {
				$adata = json_decode( $jdata['body'], true );
				$error_message = $this->get_wetu_error_message( $adata );
				if ( ! is_array( $adata ) || empty( $adata ) || '' !== $error_message || false === $this->normalize_wetu_pin_record( $adata ) ) {
					$this->format_error( $this->report_wetu_error( $error_message ) );
				} else {
					$return = $this->import_row( $adata, $wetu_id, $post_id, $team_members, $content, $safari_brands );
					if ( false !== $return && 0 !== (int) $return ) {
						$this->format_completed_row( $return );
						$this->remove_from_queue( $return );
						$this->cleanup_posts();
					} else {
						$this->format_error( $this->report_wetu_error( $error_message ) );
					}
				}
			} else {
				$message = esc_html__( 'There was a problem importing your accommodation, please try refreshing the page.', 'lsx-wetu-importer' );
				if ( is_wp_error( $jdata ) ) {
					$message = $jdata->get_error_message();
				} elseif ( ! empty( $jdata ) && isset( $jdata['response']['code'] ) ) {
					/* translators: %d: HTTP response status code. */
					$message = sprintf( esc_html__( 'WETU API request failed with HTTP %d.', 'lsx-wetu-importer' ), (int) $jdata['response']['code'] );
				}
				$this->format_error( $this->report_wetu_error( $message ) );
			}
		}
	}

	/**
	 * Whether the title should be imported for an accommodation.
	 *
	 * @param int    $id                 Post ID.
	 * @param string $wetu_id            WETU ID.
	 * @param array  $importable_content Selected importable content fields.
	 * @return bool
	 */
	public function should_import_title( $id, $wetu_id, $importable_content = array() ) {
		$custom_titles_enabled = isset( $this->options ) && isset( $this->options['disable_accommodation_title'] ) && 'on' === $this->options['disable_accommodation_title'];
		if ( ! $custom_titles_enabled ) {
			return true;
		}
		if ( ! empty( $importable_content ) && in_array( 'title', $importable_content, true ) ) {
			return true;
		}
		$current_title = (string) get_the_title( $id );
		return \lsx\wetu_importer\classes\WETU_Placeholder_Titles::is_placeholder( $current_title, $wetu_id );
	}

	/**
	 * Connect to wetu
	 */
	public function import_row( $data, $wetu_id, $id = 0, $team_members = false, $importable_content = array(), $safari_brands = false ) {
		$record = $this->normalize_wetu_pin_record( $data );
		if ( false === $record ) {
			$this->report_wetu_error( $this->get_wetu_error_message( $data ) );
			return false;
		}
		$data = array( $record );

		$post_name         = '';
		$data_post_content = '';
		$data_post_excerpt = '';
		$existing_post     = ( false !== $id && 0 !== (int) $id ) ? get_post( (int) $id ) : false;

		$post                             = array(
			'post_type' => 'accommodation',
		);
		$content_used_general_description = false;

		// Set the post_content.
		if ( ! empty( $importable_content ) && in_array( 'description', $importable_content ) ) {
			if ( isset( $data[0]['content']['extended_description'] ) ) {
				$data_post_content = $data[0]['content']['extended_description'];
			} elseif ( isset( $data[0]['content']['general_description'] ) ) {
				$data_post_content                = $data[0]['content']['general_description'];
				$content_used_general_description = true;
			} elseif ( isset( $data[0]['content']['teaser_description'] ) ) {
				$data_post_content = $data[0]['content']['teaser_description'];
			}

			if ( isset( $this->options['disable_accommodation_filtering'] ) && 'on' === $this->options['disable_accommodation_filtering'] ) {
				$content_value = $data_post_content;
			} else {
				$content_value = wp_strip_all_tags( $data_post_content );
			}
			if ( '' !== trim( (string) $content_value ) || ! ( $existing_post && '' !== trim( (string) $existing_post->post_content ) ) ) {
				if ( '' !== trim( (string) $content_value ) || ! $existing_post ) {
					$post['post_content'] = $content_value;
				}
			}
		}

		// set the post_excerpt.
		if ( ! empty( $importable_content ) && in_array( 'excerpt', $importable_content ) ) {
			if ( isset( $data[0]['content']['teaser_description'] ) ) {
				$data_post_excerpt = $data[0]['content']['teaser_description'];
			} elseif ( isset( $data[0]['content']['general_description'] ) && false === $content_used_general_description ) {
				$data_post_excerpt = $data[0]['content']['general_description'];
			}

			if ( '' !== trim( (string) $data_post_excerpt ) || ! ( $existing_post && '' !== trim( (string) $existing_post->post_excerpt ) ) ) {
				if ( '' !== trim( (string) $data_post_excerpt ) || ! $existing_post ) {
					$post['post_excerpt'] = $data_post_excerpt;
				}
			}
		}

		if ( false !== $id && '0' !== $id ) {
			$post['ID'] = $id;

			$custom_titles_enabled        = isset( $this->options ) && isset( $this->options['disable_accommodation_title'] ) && 'on' === $this->options['disable_accommodation_title'];
			$current_title_is_placeholder = ( (string) get_the_title( $id ) === (string) $wetu_id );
			if ( ( ! $custom_titles_enabled || ( ! empty( $importable_content ) && in_array( 'title', $importable_content ) ) || $current_title_is_placeholder ) && ! empty( $data[0]['name'] ) ) {
				$post['post_title'] = $data[0]['name'];
				$post['post_name']  = wp_unique_post_slug( sanitize_title( $data[0]['name'] ), $id, 'draft', 'accommodation', 0 );
			}

			$post['post_status'] = $this->get_import_post_status( $id );

			$id        = wp_update_post( $post );
			$prev_date = get_post_meta( $id, 'lsx_wetu_modified_date', true );
			if ( ! empty( $data[0]['last_modified'] ) ) {
				update_post_meta( $id, 'lsx_wetu_modified_date', strtotime( $data[0]['last_modified'] ), $prev_date );
			}
		} else {
			// Set the name.
			if ( ! empty( $data[0]['name'] ) ) {
				$post_name = wp_unique_post_slug( sanitize_title( $data[0]['name'] ), $id, 'draft', 'accommodation', 0 );
			}

			$post['post_name']   = $post_name;
			if ( ! empty( $data[0]['name'] ) ) {
				$post['post_title'] = $data[0]['name'];
			}
			$post['post_status'] = 'publish';
			$id                  = wp_insert_post( $post );

			// Save the WETU ID and the Last date it was modified.
			if ( false !== $id ) {
				add_post_meta( $id, 'lsx_wetu_id', $wetu_id );
				if ( ! empty( $data[0]['last_modified'] ) ) {
					add_post_meta( $id, 'lsx_wetu_modified_date', strtotime( $data[0]['last_modified'] ) );
				}
			}
		}

		// Setup some default for use in the import.
		if ( false !== $importable_content && ( in_array( 'gallery', $importable_content ) || in_array( 'banner_image', $importable_content ) || in_array( 'featured_image', $importable_content ) ) ) {
			$this->find_attachments( $id );
		}

		// Set the team member if it is there.
		if ( post_type_exists( 'team' ) && false !== $team_members && '' !== $team_members && ! empty( $team_members ) ) {
			$this->set_team_member( $id, $team_members );
		}

		// Set the safari brand.
		if ( false !== $safari_brands && '' !== $safari_brands ) {
			$this->set_safari_brands( $id, $safari_brands );
		}

		$this->set_map_data( $data, $id, 9 );

		if ( post_type_exists( 'destination' ) && false !== $importable_content && in_array( 'destination', $importable_content ) ) {
			$this->connect_destinations( $data, $id );
		}

		if ( false !== $importable_content && in_array( 'category', $importable_content ) ) {
			$this->set_taxonomy_style( $data, $id );
		}

		// Set the Room Data.
		if ( false !== $importable_content && in_array( 'rooms', $importable_content ) ) {
			$this->set_room_data( $data, $id );
		}

		// Set the rating.
		if ( false !== $importable_content && in_array( 'rating', $importable_content ) ) {
			$this->set_rating( $data, $id );
		}

		// Set the checkin checkout data.
		if ( false !== $importable_content && in_array( 'checkin', $importable_content ) ) {
			$this->set_checkin_checkout( $data, $id );
		}

		// Set the Spoken Languages.
		if ( false !== $importable_content && in_array( 'spoken_languages', $importable_content ) ) {
			$this->set_spoken_languages( $data, $id );
		}

		// Set the friendly options.
		if ( false !== $importable_content && in_array( 'friendly', $importable_content ) ) {
			$this->set_friendly( $data, $id );
		}

		// Set the special_interests.
		if ( false !== $importable_content && in_array( 'special_interests', $importable_content ) ) {
			$this->set_special_interests( $data, $id );
		}

		// Import the videos.
		if ( false !== $importable_content && in_array( 'videos', $importable_content ) ) {
			$this->set_video_data( $data, $id );
		}

		// Import the facilities.
		if ( false !== $importable_content && in_array( 'facilities', $importable_content ) ) {
			$this->set_facilities( $data, $id );
		}

		// Set the featured image.
		if ( false !== $importable_content && in_array( 'featured_image', $importable_content ) ) {
			$this->set_featured_image( $data, $id );
		}

		if ( false !== $importable_content && in_array( 'banner_image', $importable_content ) ) {
			$this->set_banner_image( $data, $id );
		}

		// Import the main gallery.
		if ( false !== $importable_content && in_array( 'gallery', $importable_content ) ) {
			$this->create_main_gallery( $data, $id );
		}

		return $id;
	}

	/**
	 * Set the safari brand
	 */
	public function set_safari_brands( $id, $safari_brands ) {
		foreach ( $safari_brands as $safari_brand ) {
			wp_set_object_terms( $id, intval( $safari_brand ), 'accommodation-brand', true );
		}
	}

	/**
	 * Connects the destinations post type
	 */
	public function connect_destinations( $data, $id ) {
		if ( isset( $data[0]['position'] ) ) {
			$this->set_destination( $data[0]['position'], $id, 0 );
		}
	}

	/**
	 * Assigns the accommodation "travel style" (accommodation-type) term from WETU data.
	 *
	 * If the provided WETU payload includes a category, the raw category string is
	 * passed through the `lsx_wetu_importer_accommodation_type_term` filter and the
	 * resulting term is assigned to the post's `accommodation-type` taxonomy via
	 * $this->set_term().
	 *
	 * @param array $data WETU response data for the accommodation (expected shape: $data[0]['category']).
	 * @param int   $id   WordPress post ID of the accommodation to update.
	 */
	public function set_taxonomy_style( $data, $id ) {
		$terms = false;

		if ( isset( $data[0]['category'] ) ) {
			$term = apply_filters( 'lsx_wetu_importer_accommodation_type_term', trim( $data[0]['category'] ) );
			$this->set_term( $id, $term, 'accommodation-type' );
		}
	}

	/**
	 * Saves the room data
	 */
	public function set_room_data( $data, $id ) {
		if ( ! empty( $data[0]['rooms'] ) && is_array( $data[0]['rooms'] ) ) {
			$rooms = array();

			// Set when a room image can't be attached, so the previous images are kept for this sync.
			$image_failed = false;

			// Remember the room images from the last sync, so the ones this sync replaces can be removed.
			$previous_units       = get_post_meta( $id, 'units', false );
			$previous_rooms       = $this->get_rooms_from_units( $previous_units );
			$previous_room_images = array();
			if ( isset( $this->options['image_replacing'] ) && 'on' === $this->options['image_replacing'] ) {
				$previous_room_images = $this->get_room_image_ids( $previous_units );
			}

			$room_names   = array_column( $data[0]['rooms'], 'name' );
			$used_indices = array();

			foreach ( array_values( $data[0]['rooms'] ) as $room_index => $room ) {
				$temp_room         = array();
				$room_image_failed = false;

				if ( isset( $room['name'] ) ) {
					$temp_room['title'] = $room['name'];
				}

				if ( isset( $room['description'] ) ) {
					$temp_room['description'] = wp_strip_all_tags( $room['description'] );
				}

				$temp_room['price'] = 0;
				$temp_room['type']  = 'room';

				$previous_room = $this->find_previous_room( $previous_rooms, isset( $room['name'] ) ? $room['name'] : '', $room_index, $room_names, $used_indices );

				if ( ! empty( $room['images'] ) && is_array( $room['images'] ) ) {
					$temp_room['gallery'] = array();

					$image_limit = 2;
					foreach ( $room['images'] as $image ) {
						if ( 0 >= $image_limit ) {
							continue;
						}

						$attach_id  = $this->attach_image( $image, $id );
						$temp_image = ( ! empty( $attach_id ) && ! is_wp_error( $attach_id ) ) ? wp_get_attachment_image_src( $attach_id, 'full' ) : false;
						if ( false !== $temp_image && is_array( $temp_image ) ) {
							$temp_room['gallery'][ $attach_id ] = $temp_image[0];
						} else {
							$image_failed      = true;
							$room_image_failed = true;
						}

						$image_limit--;
					}

					// Keep the room's previous images until every new one can be attached.
					if ( $room_image_failed ) {
						$temp_room['gallery'] += $this->get_room_gallery( $previous_room );
					}
				} else {
					// Wetu sent no images for this room; keep its previous gallery.
					$gallery = $this->get_room_gallery( $previous_room );
					if ( ! empty( $gallery ) ) {
						$temp_room['gallery'] = $gallery;
					}
				}
				$rooms[] = $temp_room;
			}

			// Always save the rooms (a failed room keeps its previous images).
			if ( false !== $id && '0' !== $id ) {
				delete_post_meta( $id, 'units' );
			}

			add_post_meta( $id, 'units', $rooms, true );

			if ( isset( $data[0]['features'] ) && isset( $data[0]['features']['rooms'] ) ) {
				$room_count = $data[0]['features']['rooms'];
			} else {
				$room_count = count( $data[0]['rooms'] );
			}

			if ( false !== $id && '0' !== $id ) {
				$prev_rooms = get_post_meta( $id, 'number_of_rooms', true );
				update_post_meta( $id, 'number_of_rooms', $room_count, $prev_rooms );
			} else {
				add_post_meta( $id, 'number_of_rooms', $room_count, true );
			}

			// Only remove replaced images when every room image downloaded successfully.
			if ( false === $image_failed ) {
				$this->remove_replaced_room_images( $previous_room_images, $this->get_room_image_ids( array( $rooms ) ), $id );
			}
		}
	}

	/**
	 * Lists the rooms held in the "units" meta.
	 *
	 * Handles both stored shapes: one meta row holding a list of rooms, or one meta row per room.
	 *
	 * @since 1.5.5
	 *
	 * @param array $unit_rows Values of the "units" meta (get_post_meta( $id, 'units', false )).
	 * @return array[] Rooms, in their saved order.
	 */
	public function get_rooms_from_units( $unit_rows ) {
		$rooms = array();

		foreach ( is_array( $unit_rows ) ? $unit_rows : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			// A single room per row has its fields at the top level.
			$units = ( isset( $row['type'] ) || isset( $row['gallery'] ) || isset( $row['title'] ) ) ? array( $row ) : $row;
			$rooms = array_merge( $rooms, array_values( array_filter( $units, 'is_array' ) ) );
		}

		return $rooms;
	}

	/**
	 * Finds a room as the last sync saved it: by name, or by position when it has been renamed.
	 *
	 * @since 1.5.5
	 *
	 * @param array[]  $previous_rooms Rooms from the last sync.
	 * @param string   $name           The room's name now.
	 * @param int      $index          The room's position now.
	 * @param string[] $current_names  Names of all the rooms now.
	 * @param array    $used_indices   Previous room indices already matched.
	 * @return array The room, or an empty array when there is none.
	 */
	public function find_previous_room( $previous_rooms, $name, $index, $current_names, &$used_indices = array() ) {
		if ( ! is_array( $used_indices ) ) {
			$used_indices = array();
		}

		$titles     = array_map(
			function ( $room ) {
				return isset( $room['title'] ) ? $room['title'] : '';
			},
			$previous_rooms
		);
		$same_place = isset( $titles[ $index ] ) ? $titles[ $index ] : null;

		// Rooms can share a name, so the one in the same position comes first.
		if ( $name !== $same_place || in_array( $index, $used_indices, true ) ) {
			$found = false;
			foreach ( $titles as $i => $title ) {
				if ( $title === $name && ! in_array( $i, $used_indices, true ) ) {
					$found = $i;
					break;
				}
			}
			if ( false !== $found ) {
				$used_indices[] = $found;
				return $previous_rooms[ $found ];
			}
			// The room in this position is a different one that still exists, so this room is new.
			if ( null === $same_place || in_array( $same_place, $current_names, true ) || in_array( $index, $used_indices, true ) ) {
				return array();
			}
		}

		if ( isset( $previous_rooms[ $index ] ) && ! in_array( $index, $used_indices, true ) ) {
			$used_indices[] = $index;
			return $previous_rooms[ $index ];
		}

		return array();
	}

	/**
	 * A saved room's gallery as attachment ID => URL, without images that no longer exist.
	 *
	 * @since 1.5.5
	 *
	 * @param array $room A room from the "units" meta.
	 * @return array<int, string>
	 */
	public function get_room_gallery( $room ) {
		$gallery = array();
		foreach ( $this->get_room_image_ids( array( $room ) ) as $image_id ) {
			$image = wp_get_attachment_image_src( $image_id, 'full' );
			if ( is_array( $image ) ) {
				$gallery[ $image_id ] = $image[0];
			}
		}
		return $gallery;
	}

	/**
	 * Collects the attachment IDs held in the room galleries of the "units" meta.
	 *
	 * Handles galleries keyed by attachment ID (ID => URL) or listing the IDs as values.
	 *
	 * @since 1.5.5
	 *
	 * @param array $unit_rows Values of the "units" meta (get_post_meta( $id, 'units', false )).
	 * @return int[] Unique attachment IDs.
	 */
	public function get_room_image_ids( $unit_rows ) {
		$ids = array();

		foreach ( $this->get_rooms_from_units( $unit_rows ) as $unit ) {
			if ( empty( $unit['gallery'] ) || ! is_array( $unit['gallery'] ) ) {
				continue;
			}

			foreach ( $unit['gallery'] as $key => $value ) {
				if ( is_numeric( $value ) ) {
					$ids[] = (int) $value;
				} elseif ( is_numeric( $key ) && is_string( $value ) && '' !== $value ) {
					$ids[] = (int) $key;
				}
			}
		}

		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Deletes room images that a sync replaced, as long as nothing else uses them.
	 *
	 * Skips anything outside uploads and anything still referenced by another post or this one.
	 *
	 * @since 1.5.5
	 *
	 * @param int[] $previous_ids Image IDs from the last sync.
	 * @param int[] $current_ids  Image IDs kept by this sync.
	 * @param int   $post_id      The accommodation being synced.
	 * @return int Number of images deleted.
	 */
	public function remove_replaced_room_images( $previous_ids, $current_ids, $post_id ) {
		$deleted = 0;
		$post_id = (int) $post_id;

		$replaced = array_diff( array_map( 'intval', (array) $previous_ids ), array_map( 'intval', (array) $current_ids ) );
		foreach ( array_unique( $replaced ) as $image_id ) {
			if ( 0 >= $image_id ) {
				continue;
			}

			$attachment = get_post( $image_id );
			if ( ! $attachment || 'attachment' !== $attachment->post_type || $post_id !== (int) $attachment->post_parent ) {
				continue;
			}

			// Never delete images not imported from WETU.
			if ( '' === (string) get_post_meta( $image_id, 'lsx_wetu_id', true ) ) {
				continue;
			}

			// Keep it if anything else still uses it. This accommodation's own "units" meta was just replaced, so it is ignored.
			if ( $this->is_image_being_used( $image_id, $post_id, 'units' ) ) {
				continue;
			}

			if ( wp_delete_attachment( $image_id, true ) ) {
				$deleted++;
			}
		}

		return $deleted;
	}

	/**
	 * Set the ratings
	 *
	 * Tour Operator saves the rating type as one of its option values. An authority without an option is
	 * logged, and the type is left unspecified.
	 */
	public function set_rating( $data, $id ) {
		$types     = array(
			'tgcsa'            => 'tgcsa',
			'hotelstars union' => 'hotelstars_union',
		);
		$authority = trim( (string) ( $data[0]['features']['star_authority'] ?? '' ) );
		$type      = $types[ strtolower( $authority ) ] ?? '';

		if ( '' === $type && ! in_array( strtolower( $authority ), array( '', 'unspecified' ), true ) ) {
			error_log( sprintf( 'WETU Importer: accommodation %1$d has the star authority "%2$s", which Tour Operator has no rating type for.', $id, $authority ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Tells the site's developer about a missing option.
		}

		$this->save_custom_field( $type, 'rating_type', $id );

		if ( ! empty( $data[0]['features'] ) && isset( $data[0]['features']['stars'] ) ) {
			$this->save_custom_field( $data[0]['features']['stars'], 'rating', $id, true );
		}
	}

	/**
	 * Set the spoken_languages
	 */
	public function set_spoken_languages( $data, $id ) {
		$this->save_feature_list( $data, $id, 'spoken_languages' );
	}

	/**
	 * Set the friendly
	 */
	public function set_friendly( $data, $id ) {
		$this->save_feature_list( $data, $id, 'suggested_visitor_types' );
	}

	/**
	 * Set the special interests
	 */
	public function set_special_interests( $data, $id ) {
		$this->save_feature_list( $data, $id, 'special_interests' );
	}

	/**
	 * Replaces the custom field with the same name as a WETU feature list with the list's items.
	 *
	 * A list WETU doesn't send, or sends empty, leaves the field as it is.
	 *
	 * @param array  $data    The WETU data.
	 * @param int    $id      The accommodation's post ID.
	 * @param string $feature The feature name in WETU, also the meta key.
	 * @return void
	 */
	private function save_feature_list( $data, $id, $feature ) {
		if ( ! empty( $data[0]['features'][ $feature ] ) ) {
			delete_post_meta( $id, $feature );
			foreach ( array_unique( array_map( 'sanitize_title', (array) $data[0]['features'][ $feature ] ) ) as $item ) {
				$this->save_custom_field( $item, $feature, $id, false, false );
			}
		}
	}

	/**
	 * Set the Check in and Check out Date
	 */
	public function set_checkin_checkout( $data, $id ) {
		if ( ! empty( $data[0]['features'] ) && isset( $data[0]['features']['check_in_time'] ) ) {
			$time = str_replace( 'h', ':', $data[0]['features']['check_in_time'] );
			$time = gmdate( 'h:ia', strtotime( $time ) );
			$this->save_custom_field( $time, 'checkin_time', $id );
		}

		if ( ! empty( $data[0]['features'] ) && isset( $data[0]['features']['check_out_time'] ) ) {
			$time = str_replace( 'h', ':', $data[0]['features']['check_out_time'] );
			$time = gmdate( 'h:ia', strtotime( $time ) );
			$this->save_custom_field( $time, 'checkout_time', $id );
		}
	}

	/**
	 * Set the Facilities
	 */
	public function set_facilities( $data, $id ) {
		$parent_facilities = array(
			'available_services'  => 'Available Services',
			'property_facilities' => 'Property Facilities',
			'room_facilities'     => 'Room Facilities',
			'activities_on_site'  => 'Activities on Site',
		);

		foreach ( $parent_facilities as $key => $label ) {
			$terms = false;

			if ( isset( $data[0]['features'] ) && isset( $data[0]['features'][ $key ] ) ) {
				$parent_id = $this->set_term( $id, $label, 'facility' );

				foreach ( $data[0]['features'][ $key ] as $child_facility ) {
					$this->set_term( $id, $child_facility, 'facility', $parent_id );
				}
			}
		}
	}
}
