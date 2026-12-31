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
		?>
		<div class="wrap to-wrapper">

			<div class="tablenav top">
				<div class="alignleft actions">
					<?php $this->search_form(); ?>
				</div>

				<div class="alignleft actions">
					<?php $this->update_options_form(); ?>
				</div>
				<br clear="both" />
			</div>

			<form method="get" action="" id="posts-filter">
				<input type="hidden" name="post_type" class="post_type" value="<?php echo esc_attr( $this->tab_slug ); ?>" />

				<table class="wp-list-table widefat fixed posts">
					<?php $this->table_header(); ?>

					<tbody id="the-list">
						<tr class="post-0 type-tour status-none" id="post-0">
							<td class="date column-date column-ref" colspan="5">
								<strong>
									<?php esc_html_e( 'Search for tours using the search form above', 'lsx-wetu-importer' ); ?>
								</strong>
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
								<li><input class="content" <?php echo ( isset( $this->options['disable_tour_title'] ) && 'on' === $this->options['disable_tour_title'] ) ? 'checked="checked" ' : ''; ?>type="checkbox" name="content[]" value="title" /> <?php esc_html_e( 'Title', 'lsx-wetu-importer' ); ?></li>
								<?php if ( isset( $this->options ) && isset( $this->options['disable_tour_descriptions'] ) && 'on' !== $this->options['disable_tour_descriptions'] ) { ?>
									<li><input class="content" checked="checked" type="checkbox" name="content[]" value="description" /> <?php esc_html_e( 'Description', 'lsx-wetu-importer' ); ?></li>
								<?php } ?>

								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="price" /> <?php esc_html_e( 'Price', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="duration" /> <?php esc_html_e( 'Duration', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="group_size" /> <?php esc_html_e( 'Group Size', 'lsx-wetu-importer' ); ?></li>
								<?php if ( isset( $this->options ) && isset( $this->options['disable_tour_tags'] ) && 'on' !== $this->options['disable_tour_tags'] ) { ?>
									<li><input class="content" checked="checked" type="checkbox" name="content[]" value="category" /> <?php esc_html_e( 'Category', 'lsx-wetu-importer' ); ?></li>
								<?php } ?>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="itineraries" /> <?php esc_html_e( 'Itinerary Days', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="start_end_point" /> <?php esc_html_e( 'Departs from / Ends in', 'lsx-wetu-importer' ); ?></li>
							</ul>
						</div>
						<div class="settings-all" style="width:30%;display:block;float:left;">
							<h3><?php esc_html_e( 'Itinerary Info', 'lsx-wetu-importer' ); ?></h3>
							<ul>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="itinerary_description" /> <?php esc_html_e( 'Description', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="itinerary_included" /> <?php esc_html_e( 'Included', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="itinerary_excluded" /> <?php esc_html_e( 'Excluded', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="room_basis" /> <?php esc_html_e( 'Room Basis', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="drinks_basis" /> <?php esc_html_e( 'Drink Bases', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" type="checkbox" name="content[]" value="replace_itinerary_images" /> <?php esc_html_e( 'Replace Custom Images', 'lsx-wetu-importer' ); ?></li>
							</ul>

							<h4><?php esc_html_e( 'Additional Content', 'lsx-wetu-importer' ); ?></h4>
							<ul>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="accommodation" /> <?php esc_html_e( 'Sync Accommodation', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="destination" /> <?php esc_html_e( 'Sync Destinations', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="featured_image" /> <?php esc_html_e( 'Featured Image', 'lsx-wetu-importer' ); ?></li>
								<li><input class="content" checked="checked" type="checkbox" name="content[]" value="banner_image" /> <?php esc_html_e( 'Banner Image', 'lsx-wetu-importer' ); ?></li>
							</ul>
						</div>
						<?php if ( class_exists( 'LSX_TO_Team' ) ) { ?>
							<div style="width:30%;display:block;float:left;">
								<h3><?php esc_html_e( 'Assign a Team Member', 'lsx-wetu-importer' ); ?></h3>
								<?php $this->team_member_checkboxes( $this->tour_options ); ?>
							</div>
						<?php } ?>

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
				<h3><?php esc_html_e( 'Completed', 'lsx-wetu-importer' ); ?> - <small><?php esc_html_e( 'Import your', 'lsx-wetu-importer' ); ?> <a href="<?php echo esc_attr( admin_url( 'admin.php' ) ); ?>?import=<?php echo esc_attr( $this->plugin_slug ); ?>&tab=accommodation"><?php esc_html_e( 'accommodation', 'lsx-wetu-importer' ); ?></a> <?php esc_html_e( 'next', 'lsx-wetu-importer' ); ?></small></h3>
				<ul>
				</ul>
			</div>
		</div>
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
				$return[ $wetu_id ] = $tour;
			}
		}

		return $return;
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

		if ( isset( $_POST['action'] ) && 'lsx_tour_importer' === $_POST['action'] && isset( $_POST['type'] ) && $_POST['type'] === $this->tab_slug ) {
			$tours = get_transient( 'lsx_ti_tours' );

			if ( false !== $tours ) {
				$searched_items = false;
				if ( isset( $_POST['keyword'] ) ) {
					$keyphrases = array_map( 'sanitize_text_field', wp_unslash( $_POST['keyword'] ) );
				} else {
					$keyphrases = array( 0 );
				}

				if ( isset( $_POST['logic'] ) ) {
					$logic = sanitize_text_field( wp_unslash( $_POST['logic'] ) );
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

				if ( ! empty( $tours ) ) {
					$current_tours = $this->find_current_tours();
					if ( ! empty( $current_tours ) ) {
						$current_tour_ids = array();
						foreach ( $current_tours as $current_tour ) {
							$current_tour_ids[] = (int) $current_tour->post_id;
						}
						_prime_post_caches( $current_tour_ids, false, true );
					}

					foreach ( $tours as $row_key => $row ) {
						/*if ( isset( $row['is_disabled'] ) && true === $row['is_disabled'] ) {
							continue;
						}*/

						// If this is a current tour, add its ID to the row.
						$row['post_id']    = 0;
						$row['post_title'] = $row['name'];

						$identifier = strtolower( $row['identifier'] ?? '' );
						if ( false !== $current_tours && array_key_exists( $identifier, $current_tours ) ) {
							$row['post_id']    = $current_tours[ $identifier ]->post_id;
							$row['post_title'] = $current_tours[ $identifier ]->post_title;
						}

						// If we are searching for.
						if ( false !== $post_status ) {
							if ( 'import' === $post_status ) {

								if ( 0 !== $row['post_id'] ) {
									continue;
								} else {
									$searched_items[ sanitize_title( $row['name'] ) . '-' . $row['identifier'] ] = $this->format_row( $row, $row_key );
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

								$searched_items[ sanitize_title( $row['name'] ) . '-' . $row['identifier'] ] = $this->format_row( $row, $row_key );
							}
						} else {
							// Search through the keyphrase.
							$row_name           = isset( $row['name'] ) ? $row['name'] : '';
							$row_reference      = isset( $row['reference_number'] ) ? $row['reference_number'] : '';
							$row_identifier_key = isset( $row['identifier_key'] ) ? $row['identifier_key'] : '';
							$row_identifier     = isset( $row['identifier'] ) ? $row['identifier'] : '';
							$row_matched        = false;

							// Search through each keyword.
							foreach ( $keyphrases as $keyphrase ) {

								if ( '' === $keyphrase ) {
									continue;
								}

								if ( 'and' === $logic ) {
									if (
										stripos( ltrim( rtrim( $row_name ) ), $keyphrase ) !== false ||
										stripos( ltrim( rtrim( strtolower( $row_reference ) ) ), $keyphrase ) !== false ||
										stripos( ltrim( rtrim( strtolower( $row_identifier_key ) ) ), $keyphrase ) !== false ||
										stripos( ltrim( rtrim( strtolower( $row_identifier ) ) ), $keyphrase ) !== false
									) {
										$row_matched = true;
										break;
									}
								} else {
									// Make sure the keyphrase is turned into an array.
									$keywords = explode( ' ', $keyphrase );
									if ( ! is_array( $keywords ) ) {
										$keywords = array( $keywords );
									}

									if (
										$this->multineedle_stripos( ltrim( rtrim( strtolower( $row_name ) ) ), $keywords ) !== false ||
										$this->multineedle_stripos( ltrim( rtrim( strtolower( $row_reference ) ) ), $keywords ) !== false ||
										$this->multineedle_stripos( ltrim( rtrim( strtolower( $row_identifier_key ) ) ), $keywords ) !== false ||
										$this->multineedle_stripos( ltrim( rtrim( strtolower( $row_identifier ) ) ), $keywords ) !== false
									) {
										$row_matched = true;
										break;
									}
								}
							}

							if ( $row_matched ) {
								$searched_items[ sanitize_title( $row['name'] ) . '-' . $row['identifier'] ] = $this->format_row( $row, $row_key );
							}
						}
					}
				}

				$limit = (int) apply_filters( 'lsx_wetu_search_results_limit', 0 );
				if ( $limit > 0 && is_array( $searched_items ) ) {
					$searched_items = array_slice( $searched_items, 0, $limit );
				}

				if ( false !== $searched_items ) {
					$return = implode( $searched_items );
				}
			}
			echo $return;
			wp_die();
		}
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
	 * Connect to wetu
	 */
	public function process_ajax_import() {
		$return = false;
		check_ajax_referer( 'lsx_wetu_ajax_action', 'security' );
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'lsx-wetu-importer' ), '', array( 'response' => 403 ) );
		}
		if ( isset( $_POST['action'] ) && 'lsx_import_items' === $_POST['action'] && isset( $_POST['type'] ) && $_POST['type'] === $this->tab_slug && isset( $_POST['wetu_id'] ) ) {

			$wetu_id = sanitize_text_field( wp_unslash( $_POST['wetu_id'] ) );
			if ( isset( $_POST['post_id'] ) ) {
				$post_id = sanitize_text_field( wp_unslash( $_POST['post_id'] ) );
			} else {
				$post_id = 0;
			}

			delete_option( 'lsx_wetu_importer_tour_settings' );

			if ( isset( $_POST['team_members'] ) ) {
				$team_members = array_map( 'sanitize_text_field', wp_unslash( $_POST['team_members'] ) );
			} else {
				$team_members = false;
			}

			if ( isset( $_POST['content'] ) && is_array( $_POST['content'] ) && ! empty( $_POST['content'] ) ) {
				$content = array_map( 'sanitize_text_field', wp_unslash( $_POST['content'] ) );
				add_option( 'lsx_wetu_importer_tour_settings', $content );
			} else {
				$content = false;
			}

			$lang_path = apply_filters( 'lsx_wetu_language', 'https://wetu.com/API/Itinerary/V8/Get?id=' . rawurlencode( $wetu_id ) );
			$jdata     = wp_remote_get( $lang_path, array( 'timeout' => 20 ) );

			if ( ! is_wp_error( $jdata ) && ! empty( $jdata ) && isset( $jdata['response'] ) && isset( $jdata['response']['code'] ) && 200 === $jdata['response']['code'] ) {
				$jdata = json_decode( $jdata['body'], true );
				$error_message = $this->get_wetu_error_message( $jdata );
				if ( ! is_array( $jdata ) || empty( $jdata ) || '' !== $error_message || false === $this->normalize_wetu_tour_record( $jdata ) ) {
					$this->format_error( $this->report_wetu_error( $error_message ) );
				} else {
					$return = $this->import_row( $jdata, $wetu_id, $post_id, $team_members, $content );
					if ( false !== $return && 0 !== (int) $return ) {
						$this->format_completed_row( $return );
						$this->save_queue();
						$this->cleanup_posts();
						$this->attach_destination_images( $content );
						$this->clean_attached_destinations( $return );
					} else {
						$this->format_error( $this->report_wetu_error( $error_message ) );
					}
				}
			} else {
				$message = esc_html__( 'There was a problem importing ', 'lsx-wetu-importer' ) . get_the_title( $post_id ) . esc_html__( ', please try again.', 'lsx-wetu-importer' );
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
		$record = $this->normalize_wetu_tour_record( $data );
		if ( false === $record ) {
			$this->report_wetu_error( $this->get_wetu_error_message( $data ) );
			return false;
		}
		$data = $record;

		$post_name         = '';
		$data_post_content = '';
		$data_post_excerpt = '';

		$current_post = get_post( $id );

		$post = array(
			'post_type' => 'tour',
		);

		$content_used_general_description = false;

		if ( ! empty( $importable_content ) && in_array( 'description', $importable_content ) ) {
			$data_post_content = ( $current_post && isset( $current_post->post_content ) ) ? $current_post->post_content : '';
			if ( isset( $data['summary'] ) && ! empty( $data['summary'] ) ) {
				$data_post_content = $data['summary'];
			}
			if ( '' !== trim( (string) $data_post_content ) || ! ( $current_post && '' !== trim( (string) $current_post->post_content ) ) ) {
				$post['post_content'] = $data_post_content;
			}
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
			if ( ( ! $custom_titles_enabled || ( ! empty( $importable_content ) && in_array( 'title', $importable_content ) ) || $current_title_is_placeholder ) && ! empty( $data['name'] ) ) {
				$post['post_title'] = $data['name'];
			}
			$id = wp_update_post( $post );
		} else {
			// Set the name.
			if ( ! empty( $data['name'] ) ) {
				$post_name = wp_unique_post_slug( sanitize_title( $data['name'] ), $id, 'draft', 'tour', 0 );
			}

			if ( ! isset( $post['post_content'] ) ) {
				$post['post_content'] = ' ';
			}

			$post['post_name']   = $post_name;
			if ( ! empty( $data['name'] ) ) {
				$post['post_title'] = $data['name'];
			}
			$post['post_status'] = 'publish';
			$id                  = wp_insert_post( $post );

			// Save the WETU ID and the Last date it was modified.
			if ( false !== $id ) {
				add_post_meta( $id, 'lsx_wetu_id', $wetu_id );
				if ( ! empty( $data['last_modified'] ) ) {
					add_post_meta( $id, 'lsx_wetu_modified_date', strtotime( $data['last_modified'] ) );
				}
			}
		}

		// Set reference number.
		$this->set_reference_number( $data, $id );

		// Set the team member if it is there.
		if ( post_type_exists( 'team' ) && false !== $team_members && '' !== $team_members && ! empty( $team_members ) ) {
			$this->set_team_member( $id, $team_members );
		}

		// Set the price.
		if ( false !== $importable_content && in_array( 'price', $importable_content ) ) {
			$this->set_price( $data, $id );
		}

		// Set the Duration.
		if ( false !== $importable_content && in_array( 'duration', $importable_content ) ) {
			$this->set_duration( $data, $id );
		}

		// Set the Group Size.
		if ( false !== $importable_content && in_array( 'group_size', $importable_content ) ) {
			$this->set_group_size( $data, $id );
		}

		// Set the Group Size.
		if ( false !== $importable_content && in_array( 'category', $importable_content ) ) {
			$this->set_travel_styles( $id, $data );
		}

		// Set the Start and End Point Destinations.
		if ( false !== $importable_content && in_array( 'start_end_point', $importable_content ) ) {
			$this->set_start_end_point( $data, $id );
		}

		if ( false !== $importable_content && in_array( 'itineraries', $importable_content ) && isset( $data['legs'] ) && ! empty( $data['legs'] ) ) {
			$this->process_itineraries( $data, $id, $importable_content );
		}

		if ( false !== $importable_content && in_array( 'map', $importable_content ) && isset( $data['routes'] ) && ! empty( $data['routes'] ) ) {
			$this->set_map_data( $data, $id );
		}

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

		$old_destination_links   = ( false !== $importable_content && in_array( 'destination', $importable_content ) ) ? get_post_meta( $id, 'destination_to_tour', false ) : array();
		$old_accommodation_links = ( false !== $importable_content && in_array( 'accommodation', $importable_content ) ) ? get_post_meta( $id, 'accommodation_to_tour', false ) : array();
		$destination_replaced        = false;
		$accommodation_replaced      = false;

		if ( false !== $importable_content && in_array( 'destination', $importable_content ) ) {
			delete_post_meta( $id, 'destination_to_tour' );
		}

		if ( false !== $importable_content && in_array( 'accommodation', $importable_content ) ) {
			delete_post_meta( $id, 'accommodation_to_tour' );
		}

		foreach ( $data['legs'] as $leg ) {

			// Itinerary Accommodation.
			$current_accommodation = false;
			$current_destination   = false;

			if ( false !== $importable_content && in_array( 'accommodation', $importable_content ) ) {
				$current_accommodation = $this->set_accommodation( $leg, $id );
				if ( false !== $current_accommodation && '' !== $current_accommodation ) {
					$accommodation_replaced = true;
				}
			}

			if ( 'Mobile' !== $leg['type'] ) {
				if ( false !== $importable_content && in_array( 'destination', $importable_content ) ) {
					$current_destination = $this->set_destination( $leg, $id, $leg_counter );
					if ( false !== $current_destination && '' !== $current_destination ) {
						$destination_replaced = true;
					}
				}
			}

			// If the Nights are the same mount of days in the array,  then it isnt "By Destination".
			if ( ( 1 <= (int) $leg['nights'] && isset( $leg['periods'] ) ) || 0 === $leg['itinerary_leg_id'] ) {

				foreach ( $leg['periods'] as $day_key => $day ) {
					$current_day = array();

					// If this is a moble tented solution.
					$next_day_count = $day_counter + (int) $day['days'];

					if ( ( isset( $leg['stops'] ) && 'Mobile' !== $leg['type'] ) || ( 1 < (int) $day['days'] ) ) {
						$day_count_label = ' - ' . ( $next_day_count - 1 );
					} else {
						$day_count_label = '';
					}
					$current_day['title'] = esc_attr__( 'Day ', 'lsx-wetu-importer' ) . $day_counter . $day_count_label;
					$position             = $this->find_itinerary_day( $current, $current_day['title'], count( $days ) + 1 );
					$saved                = $current[ $position ] ?? array();

					// Description.
					if ( in_array( 'itinerary_description', $ticked, true ) && isset( $day['notes'] ) ) {
						$current_day['description'] = $day['notes'];
					} else {
						$current_day['description'] = $saved['description'] ?? '';
					}

					// Itinerary Gallery.
					if ( in_array( 'replace_itinerary_images', $ticked, true ) ) {
						$current_day['featured_image']    = '';
						$current_day['featured_image_id'] = '';
					} elseif ( isset( $images[ $position ] ) ) {
						$current_day['featured_image']    = $images[ $position ]['url'];
						$current_day['featured_image_id'] = $images[ $position ]['id'];
					}

					// Accommodation.
					if ( in_array( 'accommodation', $ticked, true ) ) {
						$current_day['accommodation_to_tour'] = ( false !== $current_accommodation ) ? array( $current_accommodation ) : array();
					} else {
						$current_day['accommodation_to_tour'] = $saved['accommodation_to_tour'] ?? array();
					}

					// If its a mobile safari, we need to get the destination and accommodation data from the stops.
					$mobile_destination = $current_destination;
					if ( 'Mobile' === $leg['type'] && in_array( 'destination', $ticked, true ) ) {
						$mobile_destination = $this->get_mobile_destination( $day, $leg, $id );
						if ( false !== $mobile_destination && '' !== $mobile_destination ) {
							$destination_replaced = true;
						}
					}

					// Destination.
					if ( in_array( 'destination', $ticked, true ) ) {
						$current_day['destination_to_tour'] = ( false !== $mobile_destination ) ? array( $mobile_destination ) : array();
					} else {
						$current_day['destination_to_tour'] = $saved['destination_to_tour'] ?? array();
					}

					// Included.
					if ( in_array( 'itinerary_included', $ticked, true ) && isset( $day['included'] ) && '' !== $day['included'] ) {
						$current_day['included'] = $day['included'];
					} else {
						$current_day['included'] = in_array( 'itinerary_included', $ticked, true ) ? ( $day['included'] ?? '' ) : ( $saved['included'] ?? '' );
					}

					// Excluded.
					if ( in_array( 'itinerary_excluded', $ticked, true ) && isset( $day['excluded'] ) && '' !== $day['excluded'] ) {
						$current_day['excluded'] = $day['excluded'];
					} else {
						$current_day['excluded'] = in_array( 'itinerary_excluded', $ticked, true ) ? ( $day['excluded'] ?? '' ) : ( $saved['excluded'] ?? '' );
					}

					// Room basis.
					if ( in_array( 'room_basis', $ticked, true ) && isset( $day['room_basis'] ) && '' !== $day['room_basis'] ) {
						$current_day['room_basis'] = $day['room_basis'];
					} else {
						$current_day['room_basis'] = in_array( 'room_basis', $ticked, true ) ? ( $day['room_basis'] ?? '' ) : ( $saved['room_basis'] ?? '' );
					}

					// Drinks basis.
					if ( in_array( 'drinks_basis', $ticked, true ) && isset( $day['drinks_basis'] ) && '' !== $day['drinks_basis'] ) {
						$current_day['drinks_basis'] = $day['drinks_basis'];
					} else {
						$current_day['drinks_basis'] = in_array( 'drinks_basis', $ticked, true ) ? ( $day['drinks_basis'] ?? '' ) : ( $saved['drinks_basis'] ?? '' );
					}

					$days[] = $current_day;
					$day_counter = $next_day_count;
				}
			} else {
				// This is for the by destination.

				$current_day     = array();
				$next_day_count  = $day_counter + (int) $leg['nights'];
				$day_count_label = $next_day_count - 1;

				$current_day['title'] = esc_attr__( 'Day ', 'lsx-wetu-importer' ) . $day_counter;

				if ( 0 !== (int) $leg['nights'] ) {
					$current_day['title'] .= ' - ' . $day_count_label;
				}
				$position = $this->find_itinerary_day( $current, $current_day['title'], count( $days ) + 1 );
				$saved    = $current[ $position ] ?? array();

				// Description.
				if ( in_array( 'itinerary_description', $ticked, true ) && isset( $leg['notes'] ) ) {
					$current_day['description'] = $leg['notes'];
				} else {
					$current_day['description'] = in_array( 'itinerary_description', $ticked, true ) ? ( $leg['notes'] ?? '' ) : ( $saved['description'] ?? '' );
				}

				// Itinerary Gallery.
				if ( in_array( 'replace_itinerary_images', $ticked, true ) ) {
					$current_day['featured_image']    = '';
					$current_day['featured_image_id'] = '';
				} elseif ( isset( $images[ $position ] ) ) {
					$current_day['featured_image']    = $images[ $position ]['url'];
					$current_day['featured_image_id'] = $images[ $position ]['id'];
				} else {
					$current_day['featured_image']    = $saved['featured_image'] ?? '';
					$current_day['featured_image_id'] = $saved['featured_image_id'] ?? '';
				}

				// Accommodation.
				if ( in_array( 'accommodation', $ticked, true ) ) {
					$current_day['accommodation_to_tour'] = ( false !== $current_accommodation ) ? array( $current_accommodation ) : array();
				} else {
					$current_day['accommodation_to_tour'] = $saved['accommodation_to_tour'] ?? array();
				}

				// If its a mobile safari, we need to get the destination and accommodation data from the stops.
				$mobile_destination = $current_destination;
				if ( 'Mobile' === $leg['type'] && in_array( 'destination', $ticked, true ) ) {
					$mobile_day         = array( 'period_start_day' => $day_counter );
					$mobile_destination = $this->get_mobile_destination( $mobile_day, $leg, $id );
					if ( false !== $mobile_destination && '' !== $mobile_destination ) {
						$destination_replaced = true;
					}
				}

				// Destination.
				if ( in_array( 'destination', $ticked, true ) ) {
					$current_day['destination_to_tour'] = ( false !== $mobile_destination ) ? array( $mobile_destination ) : array();
				} else {
					$current_day['destination_to_tour'] = $saved['destination_to_tour'] ?? array();
				}

				// Included.
				if ( in_array( 'itinerary_included', $ticked, true ) && isset( $leg['included'] ) && '' !== $leg['included'] ) {
					$current_day['included'] = $leg['included'];
				} else {
					$current_day['included'] = in_array( 'itinerary_included', $ticked, true ) ? ( $leg['included'] ?? '' ) : ( $saved['included'] ?? '' );
				}

				// Excluded.
				if ( in_array( 'itinerary_excluded', $ticked, true ) && isset( $leg['excluded'] ) && '' !== $leg['excluded'] ) {
					$current_day['excluded'] = $leg['excluded'];
				} else {
					$current_day['excluded'] = in_array( 'itinerary_excluded', $ticked, true ) ? ( $leg['excluded'] ?? '' ) : ( $saved['excluded'] ?? '' );
				}

				// Room basis.
				if ( in_array( 'room_basis', $ticked, true ) && isset( $leg['room_basis'] ) && '' !== $leg['room_basis'] ) {
					$current_day['room_basis'] = $leg['room_basis'];
				} else {
					$current_day['room_basis'] = in_array( 'room_basis', $ticked, true ) ? ( $leg['room_basis'] ?? '' ) : ( $saved['room_basis'] ?? '' );
				}

				// Drinks basis.
				if ( in_array( 'drinks_basis', $ticked, true ) && isset( $leg['drinks_basis'] ) && '' !== $leg['drinks_basis'] ) {
					$current_day['drinks_basis'] = $leg['drinks_basis'];
				} else {
					$current_day['drinks_basis'] = in_array( 'drinks_basis', $ticked, true ) ? ( $leg['drinks_basis'] ?? '' ) : ( $saved['drinks_basis'] ?? '' );
				}

				$days[] = $current_day;
				$day_counter = $next_day_count;
			}
			$leg_counter++;

			if ( ! empty( $days ) ) {
				$this->set_itinerary_day( $days, $id );
			}

		}

		// Restore previous relationships when lookups failed and nothing was replaced.
		if ( in_array( 'destination', $ticked, true ) && ! $destination_replaced && ! empty( $old_destination_links ) ) {
			delete_post_meta( $id, 'destination_to_tour' );
			foreach ( $old_destination_links as $link ) {
				add_post_meta( $id, 'destination_to_tour', $link, false );
			}
		}
		if ( in_array( 'accommodation', $ticked, true ) && ! $accommodation_replaced && ! empty( $old_accommodation_links ) ) {
			delete_post_meta( $id, 'accommodation_to_tour' );
			foreach ( $old_accommodation_links as $link ) {
				add_post_meta( $id, 'accommodation_to_tour', $link, false );
			}
		}

		apply_filters( 'lsx_wetu_itinerary_complete', $id );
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
	 * Normalizes a stored itinerary `featured_image` value into a real attachment URL plus its numeric ID.
	 *
	 * @param string $value The raw stored value: a real URL, a bare attachment ID, or a corrupted "https://<id>" string.
	 * @return array{url: string, id: string}|null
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
				$departs_from             = apply_filters( 'lsx_wetu_departs_from_id', $departs_from, $data, $this );
				$departs_from_destination = $this->set_country( $departs_from, $id );
				if ( false !== $departs_from_destination ) {
					delete_post_meta( $id, 'departs_from' );
					add_post_meta( $id, 'departs_from', $departs_from_destination, true );
				}
			}

			if ( false !== $ends_in ) {
				$ends_in             = apply_filters( 'lsx_wetu_ends_in_id', $ends_in, $data, $this );
				$ends_in_destination = $this->set_country( $ends_in, $id );
				if ( false !== $ends_in_destination ) {
					delete_post_meta( $id, 'ends_in' );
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
					$result = $this->set_destination( $stop, $id, 0 );
					if ( ! empty( $result ) || empty( $current_destination ) ) {
						$current_destination = $result;
					}
				}
			}
		}
		return $current_destination;
	}

	/**
	 * Gets the accommodation for the mobile camp.
	 *
	 * @param $day
	 * @param $leg
	 * @return void
	 */
	public function get_mobile_accommodation( $day, $leg, $id ) {
		$current_accommodation = false;
		$current_day           = (int) $day['period_start_day'];
		if ( isset( $leg['stops'] ) ) {
			foreach ( $leg['stops'] as $stop ) {
				$arrival_day   = (int) $stop['arrival_day'];
				$departure_day = (int) $stop['departure_day'];
				if ( $arrival_day <= $current_day && $current_day < $departure_day ) {
					$result = $this->set_accommodation( $stop, $id, 0 );
					if ( ! empty( $result ) || empty( $current_accommodation ) ) {
						$current_accommodation = $result;
					}
				}
			}
		}
		return $current_accommodation;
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

				if ( ! is_wp_error( $ac_id ) && false !== $ac_id ) {
					$this->current_accommodation[ $day['content_entity_id'] ] = $ac_id;
					$this->save_custom_field( $day['content_entity_id'], 'lsx_wetu_id', $ac_id );
				}
			}

			if ( '' !== $ac_id && false !== $ac_id ) {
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
	 * Connects the destinations post type
	 *
	 * @param $dest_id string
	 * @param $country_id array
	 * @param $id string
	 *
	 * @return string
	 */
	public function attach_destination_images( $importable_content = array() ) {
		if ( empty( $this->api_key ) ) {
			return;
		}
		if ( false !== $this->destination_images ) {
			$this->shuffle_assoc( $this->destination_images );
			foreach ( $this->destination_images as $tour => $destinations ) {
				shuffle( $destinations );
				$image_set = false;
				$forced    = false;

				foreach ( $destinations as $destination ) {
					if ( false === $image_set && false === $forced ) {
						$url = 'https://wetu.com/API/Pins/' . rawurlencode( $this->api_key );

						$url_qs = '';
						$jdata  = wp_remote_get( $url . '/Get?' . $url_qs . '&ids=' . rawurlencode( $destination[1] ), array( 'timeout' => 20 ) );

						if ( ! is_wp_error( $jdata ) && ! empty( $jdata ) && isset( $jdata['response'] ) && isset( $jdata['response']['code'] ) && 200 === $jdata['response']['code'] ) {
							$adata = json_decode( $jdata['body'], true );
							$error_message = $this->get_wetu_error_message( $adata );
							if ( '' !== $error_message ) {
								$this->report_wetu_error( $error_message );
								continue;
							}

							if ( ! empty( $adata ) && ! empty( $adata[0]['content']['images'] ) ) {
								$this->find_attachments( $destination[0] );

								// Set the featured image.
								if ( false !== $importable_content && in_array( 'featured_image', $importable_content ) ) {
									$image_set = $this->set_featured_image( $adata, $tour );
									if ( false !== $importable_content && in_array( 'banner_image', $importable_content ) ) {
										$image_set = $this->set_banner_image( $adata, $tour );
										$forced    = true;
									}
									continue;
								}
								if ( false !== $importable_content && in_array( 'banner_image', $importable_content ) ) {
									$image_set = $this->set_banner_image( $adata, $tour );
								}
							}
						}
					} else {
						continue;
					}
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

				if ( ! $this->check_if_image_is_used( $v ) ) {
					$temp_featured_image = $this->attach_image( $v, $id );

					if ( false !== $temp_featured_image ) {
						$this->featured_image = $temp_featured_image;
						update_post_meta( $id, '_thumbnail_id', $this->featured_image );
						$image_set = true;
					}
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
				/*
				print_r('<pre>');
				print_r( $v );
				print_r('</pre>');*/

				if ( true === $image_set || 0 === $counter ) {
					$counter++;
					continue;
				}

				if ( ! $this->check_if_image_is_used( $v ) ) {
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
				}
				$counter++;
			}
		}

		return $image_set;
	}

	/**
	 * Grabs all of the current used featured images on the site.
	 */
	public function check_if_image_is_used( $v ) {
		// Callers pass the whole Wetu image array; its URL fragment is what lsx_wetu_id stores.
		if ( is_array( $v ) ) {
			$v = isset( $v['url_fragment'] ) ? $v['url_fragment'] : '';
		}
		$cache_key = (string) $v;
		if ( isset( $this->image_usage_cache[ $cache_key ] ) ) {
			return $this->image_usage_cache[ $cache_key ];
		}
		global $wpdb;
		$return = false;

		$results        = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT post_id
				 FROM {$wpdb->postmeta}
				 WHERE meta_value = %s
				 AND meta_key = 'lsx_wetu_id'
				",
				$v
			),
			'ARRAY_A'
		);
		$attached_tours = array();
		if ( ! empty( $results ) ) {
			foreach ( $results as $result ) {
				if ( 'tour' === get_post_type( $result['post_id'] ) ) {
					$attached_tours[] = $result['post_id'];
				}
			}
		}
		if ( ! empty( $attached_tours ) ) {
			$return = true;
		}
		$this->image_usage_cache[ $cache_key ] = $return;
		return $return;
	}

	/**
	 * The header of the item list
	 */
	public function table_header() {
		?>
		<thead>
		<tr>
			<th class="manage-column column-cb check-column" id="cb" scope="col">
				<label for="cb-select-all-1" class="screen-reader-text"><?php esc_attr_e( 'Select All', 'lsx-wetu-importer' ); ?></label>
				<input type="checkbox" id="cb-select-all-1">
			</th>
			<th class="manage-column column-order " id="order" scope="col"><?php esc_attr_e( 'Order', 'lsx-wetu-importer' ); ?></th>
			<th class="manage-column column-title " id="title" scope="col"><?php esc_attr_e( 'Title', 'lsx-wetu-importer' ); ?></th>
			<th class="manage-column column-date" id="ref" scope="col"><?php esc_attr_e( 'Ref', 'lsx-wetu-importer' ); ?></th>
			<th class="manage-column column-date" id="date" scope="col"><?php esc_attr_e( 'Date', 'lsx-wetu-importer' ); ?></th>
			<th class="manage-column column-ssid" id="ssid" scope="col"><?php esc_attr_e( 'WETU ID', 'lsx-wetu-importer' ); ?></th>
		</tr>
		</thead>
		<?php
	}

	/**
	 * The footer of the item list
	 */
	public function table_footer() {
		?>
		<tfoot>
		<tr>
			<th class="manage-column column-cb check-column" id="cb" scope="col">
				<label for="cb-select-all-1" class="screen-reader-text"><?php esc_attr_e( 'Select All', 'lsx-wetu-importer' ); ?></label>
				<input type="checkbox" id="cb-select-all-1">
			</th>
			<th class="manage-column column-order " id="order" scope="col"><?php esc_attr_e( 'Order', 'lsx-wetu-importer' ); ?></th>
			<th class="manage-column column-title" scope="col"><?php esc_attr_e( 'Title', 'lsx-wetu-importer' ); ?></th>
			<th class="manage-column column-date" id="ref" scope="col"><?php esc_attr_e( 'Ref', 'lsx-wetu-importer' ); ?></th>
			<th class="manage-column column-date" scope="col"><?php esc_attr_e( 'Date', 'lsx-wetu-importer' ); ?></th>
			<th class="manage-column column-ssid" scope="col"><?php esc_attr_e( 'WETU ID', 'lsx-wetu-importer' ); ?></th>
		</tr>
		</tfoot>
		<?php
	}
}
