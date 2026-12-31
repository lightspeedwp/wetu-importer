<?php
/**
 * @package   LSX_WETU_Importer_Destination
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 * @link
 * @copyright 2016 LightSpeed
 **/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSX_WETU_Importer_Destination extends LSX_WETU_Importer {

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
		$this->url    = 'https://wetu.com/API/Pins/' . rawurlencode( $this->api_key );
		$this->url_qs = 'all=include';
		$temp_options = get_option( '_lsx-to_settings', false );

		if ( false !== $temp_options && isset( $temp_options[ $this->plugin_slug ] ) ) {
			$this->options = lsx_wetu_merge_legacy_options( $this->options, $temp_options[ $this->plugin_slug ] );
		}

		$destination_options = get_option( 'lsx_wetu_importer_destination_settings', false );

		if ( false !== $destination_options ) {
			$this->destination_options = $destination_options;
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
				<input type="hidden" name="post_type" class="post_type" value="<?php echo esc_attr( $this->tab_slug ); ?>"/>

				<table class="wp-list-table widefat fixed posts">
					<?php $this->table_header(); ?>

					<tbody id="the-list">
					<tr class="post-0 type-tour status-none" id="post-0">
						<th class="check-column" scope="row">
							<label for="cb-select-0"
								   class="screen-reader-text"><?php esc_html_e( 'Enter a title to search for and press enter', 'lsx-wetu-importer' ); ?></label>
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

				<p><input class="button button-primary add" type="button"
						  value="<?php esc_attr_e( 'Add to List', 'lsx-wetu-importer' ); ?>"/>
					<input class="button button-primary clear" type="button"
						   value="<?php esc_attr_e( 'Clear', 'lsx-wetu-importer' ); ?>"/>
				</p>
			</form>

			<div style="display:none;" class="import-list-wrapper">
				<br/>
				<form method="get" action="" id="import-list">

					<div class="row">
						<div class="settings-all" style="width:30%;display:block;float:left;">
							<h3><?php esc_html_e( 'What content to Sync from WETU', 'lsx-wetu-importer' ); ?></h3>
							<ul>
									<li>
									<input class="content" <?php echo ( isset( $this->options['disable_destination_title'] ) && 'on' === $this->options['disable_destination_title'] ) ? 'checked="checked"' : ''; ?>

										   type="checkbox" name="content[]"
										   value="title"/> <?php esc_html_e( 'Title', 'lsx-wetu-importer' ); ?></li>
								<?php if ( isset( $this->options ) && isset( $this->options['disable_destination_descriptions'] ) && 'on' !== $this->options['disable_destination_descriptions'] ) { ?>
								<li>
									<input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="description"/> <?php esc_html_e( 'Description', 'lsx-wetu-importer' ); ?></li>
								<?php } ?>

								<li>
									<input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="gallery"/> <?php esc_html_e( 'Main Gallery', 'lsx-wetu-importer' ); ?></li>

									<li>
										<input class="content" checked="checked"
											   type="checkbox" name="content[]"
											   value="location"/> <?php esc_html_e( 'Location', 'lsx-wetu-importer' ); ?>
									</li>

									<li>
										<input class="content" checked="checked"
											   type="checkbox" name="content[]"
											   value="videos"/> <?php esc_html_e( 'Videos', 'lsx-wetu-importer' ); ?></li>

							</ul>
							<h4><?php esc_html_e( 'Additional Content', 'lsx-wetu-importer' ); ?></h4>
							<ul>
								<li>
									<input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="country"/> <?php esc_html_e( 'Set Country', 'lsx-wetu-importer' ); ?></li>
								<li>
									<input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="continent"/> <?php esc_html_e( 'Set Continent', 'lsx-wetu-importer' ); ?></li>

								<?php if ( isset( $this->options ) && isset( $this->options['disable_destination_image_featured'] ) && 'on' !== $this->options['disable_destination_image_featured'] ) { ?>
									<li>
										<input class="content" checked="checked"
											type="checkbox" name="content[]"
											value="featured_image"/> <?php esc_html_e( 'Set Featured Image', 'lsx-wetu-importer' ); ?>
									</li>
								<?php } ?>

								<?php if ( isset( $this->options ) && isset( $this->options['disable_destination_image_banner'] ) && 'on' !== $this->options['disable_destination_image_banner'] ) { ?>
									<li>
										<input class="content" checked="checked"
												type="checkbox" name="content[]"
												value="banner_image"/> <?php esc_html_e( 'Set Banner Image', 'lsx-wetu-importer' ); ?>
									</li>
								<?php } ?>
							</ul>
						</div>
						<div class="settings-all" style="width:30%;display:block;float:left;">
							<h3><?php esc_html_e( 'Travel Information', 'lsx-wetu-importer' ); ?></h3>
							<ul>
								<li>
									<input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="electricity"/> <?php esc_html_e( 'Electricity', 'lsx-wetu-importer' ); ?></li>
								<li>
									<input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="banking"/> <?php esc_html_e( 'Banking', 'lsx-wetu-importer' ); ?></li>
								<li>
									<input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="cuisine"/> <?php esc_html_e( 'Cuisine', 'lsx-wetu-importer' ); ?></li>
								<li>
									<input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="climate"/> <?php esc_html_e( 'Climate', 'lsx-wetu-importer' ); ?></li>
								<li>
									<input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="transport"/> <?php esc_html_e( 'Transport', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="dress"/> <?php esc_html_e( 'Dress', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="health"/> <?php esc_html_e( 'Health', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="safety"/> <?php esc_html_e( 'Safety', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="visa"/> <?php esc_html_e( 'Visa', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked"
										   type="checkbox" name="content[]"
										   value="additional_info"/> <?php esc_html_e( 'General', 'lsx-wetu-importer' ); ?></li>
							</ul>
						</div>

						<?php if ( class_exists( 'LSX_TO_Team' ) ) { ?>
							<div style="width:30%;display:block;float:left;">
								<h3><?php esc_html_e( 'Assign a Team Member', 'lsx-wetu-importer' ); ?></h3>
								<?php $this->team_member_checkboxes( $this->destination_options ); ?>
							</div>
						<?php } ?>

						<br clear="both"/>
					</div>


					<h3><?php esc_html_e( 'Your List', 'lsx-wetu-importer' ); ?></h3>
					<p><input class="button button-primary" type="submit"
							  value="<?php esc_attr_e( 'Sync', 'lsx-wetu-importer' ); ?>"/></p>
					<table class="wp-list-table widefat fixed posts">
						<?php $this->table_header(); ?>

						<tbody>

						</tbody>

						<?php $this->table_footer(); ?>

					</table>

					<p><input class="button button-primary" type="submit"
							  value="<?php esc_attr_e( 'Sync', 'lsx-wetu-importer' ); ?>"/></p>
				</form>
			</div>

			<div style="display:none;" class="completed-list-wrapper">
				<h3><?php esc_html_e( 'Completed', 'lsx-wetu-importer' ); ?> - <small><?php esc_html_e( 'Please check the "draft" list for any countries that may have been created.', 'lsx-wetu-importer' ); ?></small></h3>
				<ul>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Run through the accommodation grab	d from the DB.
	 */
	public function process_ajax_search() {
		$return = false;
		check_ajax_referer( 'lsx_wetu_ajax_action', 'security' );
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'lsx-wetu-importer' ), '', array( 'response' => 403 ) );
		}
		if ( isset( $_POST['action'] ) && 'lsx_tour_importer' === $_POST['action'] && isset( $_POST['type'] ) && 'destination' === $_POST['type'] ) {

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
				$current_accommodation = $this->find_current_accommodation( 'destination' );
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
									$searched_items[ sanitize_title( $row['name'] ) . '-' . $row['id'] ] = $this->format_row( $row, $row_key );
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
					$search_data = wp_remote_get( $this->url . '/Search/' . $key_string_search . '/?all=include', array( 'timeout' => 20 ) );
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
					$current_destinations = $this->find_current_accommodation( 'destination' );
					if ( ! is_array( $current_destinations ) ) {
						$current_destinations = array();
					}
					foreach ( $search_data as $sdata_key => $sdata ) {
						if ( ! is_array( $sdata ) ) {
							continue;
						}

						if ( isset( $sdata['type'] ) && 'Destination' !== trim( $sdata['type'] ) && 'Area' !== trim( $sdata['type'] ) ) {
							continue;
						}

						$temp_id = isset( $sdata['id'], $current_destinations[ $sdata['id'] ] ) ? $current_destinations[ $sdata['id'] ] : false;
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
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- AJAX response output; no WP JSON API available for raw HTML rows.
			print_r( $return );
		} else {
			echo esc_html__( 'None found', 'lsx-wetu-importer' );
		}
		wp_die();
	}

	public function prepare_row_attributes( $cs_key, $ccs_id ) {
		$row_item = array(
			'id'            => $cs_key,
			'type'          => 'Destination',
			'name'          => get_the_title( $ccs_id ),
			'last_modified' => gmdate( 'Y-m-d', strtotime( 'now' ) ),
			'post_id'       => $ccs_id,
		);
		return $row_item;
	}

	/**
	 * Formats the row for output on the screen.
	 */
	public function format_row( $row = false, $row_key = '' ) {
		if ( false !== $row ) {
			$post_id    = isset( $row['post_id'] ) ? (int) $row['post_id'] : 0;
			$row_id     = isset( $row['id'] ) ? $row['id'] : '';
			$name       = isset( $row['name'] ) ? $row['name'] : '';
			$post_title = isset( $row['post_title'] ) ? $row['post_title'] : '';
			$modified   = isset( $row['last_modified'] ) ? gmdate( 'Y/m/d', strtotime( $row['last_modified'] ) ) : '';
			$status     = 'import';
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
					' . ( (int) $row_key + 1 ) . '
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
	 * Connect to wetu
	 */
	public function process_ajax_import() {
		$return = false;

		check_ajax_referer( 'lsx_wetu_ajax_action', 'security' );
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'lsx-wetu-importer' ), '', array( 'response' => 403 ) );
		}
		if ( isset( $_POST['action'] ) && 'lsx_import_items' === $_POST['action'] && isset( $_POST['type'] ) && 'destination' === $_POST['type'] && isset( $_POST['wetu_id'] ) ) {

			$wetu_id = sanitize_text_field( wp_unslash( $_POST['wetu_id'] ) );

			if ( isset( $_POST['post_id'] ) ) {
				$post_id            = sanitize_text_field( wp_unslash( $_POST['post_id'] ) );
				$this->current_post = get_post( $post_id );
			} else {
				$post_id = 0;
			}

			if ( isset( $_POST['team_members'] ) ) {
				$team_members = array_map( 'sanitize_text_field', wp_unslash( $_POST['team_members'] ) );
			} else {
				$team_members = false;
			}

			$safari_brands = false;

			delete_option( 'lsx_wetu_importer_destination_settings' );

			if ( isset( $_POST['content'] ) && is_array( $_POST['content'] ) && ! empty( $_POST['content'] ) ) {
				$content = array_map( 'sanitize_text_field', wp_unslash( $_POST['content'] ) );
				add_option( 'lsx_wetu_importer_destination_settings', $content );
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
						$this->remove_from_queue( $return );
						$this->format_completed_row( $return );
					} else {
						$this->format_error( $this->report_wetu_error( $error_message ) );
					}
				}
			} else {
				$message = esc_html__( 'There was a problem importing your destination, please try refreshing the page.', 'lsx-wetu-importer' );
				if ( is_wp_error( $jdata ) ) {
					$message = $jdata->get_error_message();
				} elseif ( ! empty( $jdata ) && isset( $jdata['response']['code'] ) ) {
					/* translators: %d: HTTP response status code. */
					$message = sprintf( esc_html__( 'WETU API request failed with HTTP %d.', 'lsx-wetu-importer' ), (int) $jdata['response']['code'] );
				}
				$this->format_error( $this->report_wetu_error( $message ) );
			}
		}
		wp_die();
	}

	/**
	 * Saves the queue to the option.
	 */
	public function remove_from_queue( $id ) {
		$lock     = $this->acquire_import_lock( 'lsx_wetu_import_queue_lock' );
		$attempts = 0;
		while ( false === $lock && $attempts < 2 ) {
			usleep( 200000 );
			$lock = $this->acquire_import_lock( 'lsx_wetu_import_queue_lock' );
			$attempts++;
		}
		if ( false === $lock ) {
			error_log( '[lsx-wetu-importer] Queue removal skipped because the queue lock is busy.' );
			return;
		}

		try {
			$queued_imports = get_option( 'lsx_wetu_importer_que', array() );
			if ( is_array( $queued_imports ) && ! empty( $queued_imports ) ) {
				$key = array_search( $id, $queued_imports );
				if ( false !== $key ) {
					unset( $queued_imports[ $key ] );
					update_option( 'lsx_wetu_importer_que', $queued_imports, false );
					$this->queued_imports = $queued_imports;
				}
			}
		} finally {
			$this->release_import_lock( 'lsx_wetu_import_queue_lock', $lock );
		}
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

		if ( 'Destination' === trim( $data[0]['type'] ) || 'Area' === trim( $data[0]['type'] ) ) {
			$post_name         = '';
			$data_post_content = '';
			$data_post_excerpt = '';
			$existing_post     = ( false !== $id && 0 !== (int) $id ) ? get_post( (int) $id ) : false;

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
					$data_post_content = $data[0]['content']['general_description'];
					if ( in_array( 'strip_tags', $importable_content ) ) {
						$content_value = wp_strip_all_tags( $data_post_content );
					} else {
						$content_value = $data_post_content;
					}
					if ( '' !== trim( (string) $content_value ) || ! ( $existing_post && '' !== trim( (string) $existing_post->post_content ) ) ) {
						if ( '' !== trim( (string) $content_value ) || ! $existing_post ) {
							$post['post_content'] = $content_value;
						}
					}
				}
			}

			if ( false !== $id && '0' !== $id ) {
				$post['ID'] = $id;
				$custom_titles_enabled        = isset( $this->options ) && isset( $this->options['disable_destination_title'] ) && 'on' === $this->options['disable_destination_title'];
				$current_title_is_placeholder = ( (string) get_the_title( $id ) === (string) $wetu_id );
				if ( ( ! $custom_titles_enabled || ( ! empty( $importable_content ) && in_array( 'title', $importable_content ) ) || $current_title_is_placeholder ) && ! empty( $data[0]['name'] ) ) {
					$post['post_title'] = $data[0]['name'];
					$post['post_name']  = wp_unique_post_slug( sanitize_title( $data[0]['name'] ), $id, 'draft', 'destination', 0 );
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
					$post_name = wp_unique_post_slug( sanitize_title( $data[0]['name'] ), $id, 'draft', 'destination', 0 );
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

			$this->find_attachments( $id );

			// Set the team member if it is there.
			if ( post_type_exists( 'team' ) && false !== $team_members && '' !== $team_members && ! empty( $team_members ) ) {
				$this->set_team_member( $id, $team_members );
			}

			$this->set_map_data( $data, $id, 9 );

			// Set the Room Data.
			if ( false !== $importable_content && in_array( 'videos', $importable_content ) ) {
				$this->set_video_data( $data, $id );
			}

			// Set the Electricity.
			if ( false !== $importable_content && in_array( 'electricity', $importable_content ) ) {
				$this->set_travel_info( $data, $id, 'electricity', $importable_content );
			}
			// Set the cuisine.
			if ( false !== $importable_content && in_array( 'cuisine', $importable_content ) ) {
				$this->set_travel_info( $data, $id, 'cuisine', $importable_content );
			}
			// Set the banking.
			if ( false !== $importable_content && in_array( 'banking', $importable_content ) ) {
				$this->set_travel_info( $data, $id, 'banking', $importable_content );
			}
			// Set the transport.
			if ( false !== $importable_content && in_array( 'transport', $importable_content ) ) {
				$this->set_travel_info( $data, $id, 'transport', $importable_content );
			}
			// Set the dress.
			if ( false !== $importable_content && in_array( 'dress', $importable_content ) ) {
				$this->set_travel_info( $data, $id, 'dress', $importable_content );
			}
			// Set the climate.
			if ( false !== $importable_content && in_array( 'climate', $importable_content ) ) {
				$this->set_travel_info( $data, $id, 'climate', $importable_content );
			}
			// Set the Health.
			if ( false !== $importable_content && in_array( 'health', $importable_content ) ) {
				$this->set_travel_info( $data, $id, 'health', $importable_content );
			}
			// Set the Safety.
			if ( false !== $importable_content && in_array( 'safety', $importable_content ) ) {
				$this->set_travel_info( $data, $id, 'safety', $importable_content );
			}
			// Set the Visa.
			if ( false !== $importable_content && in_array( 'visa', $importable_content ) ) {
				$this->set_travel_info( $data, $id, 'visa', $importable_content );
			}
			// Set the General.
			if ( false !== $importable_content && in_array( 'additional_info', $importable_content ) ) {
				$this->set_travel_info( $data, $id, 'additional_info', $importable_content );
			}

			// Setup some default for use in the import.
			if ( false !== $importable_content && ( in_array( 'gallery', $importable_content ) || in_array( 'banner_image', $importable_content ) || in_array( 'featured_image', $importable_content ) ) ) {
				$this->find_attachments( $id );

				// Set the featured image.
				if ( false !== $importable_content && in_array( 'featured_image', $importable_content ) ) {
					$this->set_featured_image( $data, $id );
				}
				if ( false !== $importable_content && in_array( 'banner_image', $importable_content ) ) {
					$this->set_banner_image( $data, $id, $importable_content );
				}
				// Import the main gallery.
				if ( false !== $importable_content && in_array( 'gallery', $importable_content ) ) {
					$this->create_main_gallery( $data, $id );
				}
			}

			// Set the continent.
			if ( false !== $importable_content && in_array( 'continent', $importable_content ) ) {
				$this->set_continent( $data, $id );
			}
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
				$this->set_term( $id, trim( $continent_label ), 'continent' );
			}
		}
	}

	/**
	 * Save the list of Accommodation into an option
	 */
	public function check_for_parent( $data, $id ) {
		$country_id = 0;

		if ( $data[0]['position']['country_content_entity_id'] !== $data[0]['position']['destination_content_entity_id'] ) {
			$country_id = $this->set_country( $data[0]['position']['country_content_entity_id'], $id );
		}
		return $country_id;
	}
}
