<?php
/**
 * The Settings Screen for the Importer Plugin
 *
 * @package   lsx_wetu_importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 * @link
 * @copyright 2019 LightSpeed
 **/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Welcome Screen for the Importer Plugin
 */
class LSX_WETU_Importer_Settings {

	/**
	 * Holds instance of the class
	 *
	 * @var object
	 */
	private static $instance;

	/**
	 * Holds the default settings.
	 *
	 * @var array
	 */
	public $defaults = array();

	/**
	 * Holds the settings fields available.
	 *
	 * @var array
	 */
	public $fields = array();

	/**
	 * Initialize the plugin by setting localization, filters, and administration functions.
	 *
	 * @since 1.0.0
	 *
	 * @access private
	 */
	public function __construct() {
		$this->defaults = array(
			'api_key'                            => '',
			'disable_tour_title'                 => '',
			'disable_tour_descriptions'          => '',
			'disable_tour_tags'                  => '',
			'enable_tour_featured_random'        => '',
			'disable_accommodation_title'        => '',
			'disable_accommodation_descriptions' => '',
			'disable_accommodation_filtering'    => '',
			'disable_accommodation_excerpts'     => '',
			'disable_destination_title'          => '',
			'disable_destination_descriptions'   => '',
			'disable_destination_image_featured' => '',
			'disable_destination_image_banner'   => '',
			'image_replacing'                    => 'on',
			'image_limit'                        => '12',
			'image_scaling'                      => 'on',
			'width'                              => '1200',
			'height'                             => '800',
			'scaling'                            => 'raw',
			'enable_tour_ref_column'             => '',
			'sync_enabled'                       => '',
			'cron_schedule'                      => 'daily',
			'sync_hour'                          => '1',
			'sync_tags'                          => '',
			'sync_removed_tours'                 => 'draft',
			'accommodation_images_cron'          => '',
			'accommodation_images_cron_featured' => '',
		);
		$this->fields   = array_keys( $this->defaults );
		add_action( 'admin_init', array( $this, 'save_options' ) );
	}

	/**
	 * Return an instance of this class.
	 *
	 * @return  object
	 */
	public static function get_instance() {
		// If the single instance hasn't been set, set it now.
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Display the importer welcome screen
	 */
	public function display_page() {
		$options = lsx_wetu_get_options();
		$options = wp_parse_args( $options, $this->defaults );
		?>
		<div class="wrap to-wrapper">
			<form method="post" class="">
				<?php wp_nonce_field( 'lsx_wetu_importer_save', 'lsx_wetu_importer_save_options' ); ?>
				<?php do_action( 'lsx_wetu_importer_settings_before' ); ?>
				<h1><?php esc_html_e( 'General', 'lsx-wetu-importer' ); ?></h1>
				<table class="form-table">
					<tbody>
						<tr class="form-field">
							<th scope="row">
								<label for="wetu_api_key"><span title="The API key can be found on your My Account page of your WETU account." id="doc-tooltip" class="dashicons dashicons-editor-help tooltip"></span> <?php esc_html_e( 'API Key', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input data-toggle="tooltip" data-placement="top" title="The API key can be found on your My Account page of your WETU account." type="password" autocomplete="new-password" value="" placeholder="<?php echo ( isset( $options['api_key'] ) && '' !== $options['api_key'] ) ? esc_attr__( 'Saved - leave blank to keep the current key', 'lsx-wetu-importer' ) : ''; ?>" name="api_key" />

								<p>
									<label><input type="checkbox" name="remove_api_key" value="1" /> <?php esc_html_e( 'Remove saved key', 'lsx-wetu-importer' ); ?></label>
								</p>
								<small><?php esc_html_e( 'Enter your own Wetu API key. Leave blank to keep the saved key. If the WETU_API_KEY constant is defined, it overrides this setting.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
					</tbody>
				</table>

				<h1><?php esc_html_e( 'Tours', 'lsx-wetu-importer' ); ?></h1>
				<table class="form-table">
					<tbody>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_tour_title"><?php esc_html_e( 'Enable Custom Titles', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_tour_title'] ) && '' !== $options['disable_tour_title'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_tour_title" />

								<small><?php esc_html_e( 'If you are going to manage your tour descriptions on this site and not on WETU then enable this setting.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_tour_descriptions"><?php esc_html_e( 'Disable Descriptions', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_tour_descriptions'] ) && '' !== $options['disable_tour_descriptions'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_tour_descriptions" />

								<small><?php esc_html_e( 'If you are going to manage your tour descriptions on this site and not on WETU then enable this setting.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_tour_tags"><?php esc_html_e( 'Disable Tags / Travel Styles', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_tour_tags'] ) && '' !== $options['disable_tour_tags'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_tour_tags" />

								<small><?php esc_html_e( 'Disable this is you dont want the option available on the import screen.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>

						<tr class="form-field -wrap">
							<th scope="row">
								<label for="enable_tour_ref_column"><?php esc_html_e( 'Enable Reference Column', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['enable_tour_ref_column'] ) && '' !== $options['enable_tour_ref_column'] ) {
									echo 'checked="checked"';
								}
								?>
								name="enable_tour_ref_column" />
								<small><?php esc_html_e( 'Enables the use of the WETU Reference Column for better tours management.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>

						<tr class="form-field -wrap">
							<th scope="row">
								<label for="enable_tour_featured_random"><?php esc_html_e( 'Randomize Featured Image', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['enable_tour_featured_random'] ) && '' !== $options['enable_tour_featured_random'] ) {
									echo 'checked="checked"';
								}
								?>
								name="enable_tour_featured_random" />
								<small><?php esc_html_e( 'This will randomize the featured image from the destination gallery.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
					</tbody>
				</table>

				<h1><?php esc_html_e( 'Accommodation', 'lsx-wetu-importer' ); ?></h1>

				<table class="form-table">
					<tbody>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_accommodation_title"><?php esc_html_e( 'Enable Custom Titles', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_accommodation_title'] ) && '' !== $options['disable_accommodation_title'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_accommodation_title" />

								<small><?php esc_html_e( 'If you are going to manage your tour descriptions on this site and not on WETU then enable this setting.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_accommodation_descriptions"><?php esc_html_e( 'Disable Descriptions', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_accommodation_descriptions'] ) && '' !== $options['disable_accommodation_descriptions'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_accommodation_descriptions" />
								<small><?php esc_html_e( 'If you are going to edit the accommodation descriptions imported then enable this setting.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_accommodation_filtering"><?php esc_html_e( 'Disable Description Filtering', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_accommodation_filtering'] ) && '' !== $options['disable_accommodation_filtering'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_accommodation_filtering" />
								<small><?php esc_html_e( 'This will stop the HTML from being stripped out of the description.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>

						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_accommodation_excerpts"><?php esc_html_e( 'Disable Excerpts', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_accommodation_excerpts'] ) && '' !== $options['disable_accommodation_excerpts'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_accommodation_excerpts" />
								<small><?php esc_html_e( 'If you are going to edit the accommodation excerpts then enable this setting.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
					</tbody>
				</table>

				<h1><?php esc_html_e( 'Destinations', 'lsx-wetu-importer' ); ?></h1>

				<table class="form-table">
					<tbody>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_destination_title"><?php esc_html_e( 'Enable Custom Titles', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_destination_title'] ) && '' !== $options['disable_destination_title'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_destination_title" />

								<small><?php esc_html_e( 'If you are going to manage your tour descriptions on this site and not on WETU then enable this setting.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_destination_descriptions"><?php esc_html_e( 'Disable Descriptions', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_destination_descriptions'] ) && '' !== $options['disable_destination_descriptions'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_destination_descriptions" />
								<small><?php esc_html_e( 'If you are going to edit the destination descriptions on this site then enable this setting.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_destination_image_featured"><?php esc_html_e( 'Disable Featured Image', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_destination_image_featured'] ) && '' !== $options['disable_destination_image_featured'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_destination_image_featured" />
								<small><?php esc_html_e( 'If you are going to manage the featured images manually.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="disable_destination_image_banner"><?php esc_html_e( 'Disable Banner Image', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['disable_destination_image_banner'] ) && '' !== $options['disable_destination_image_banner'] ) {
									echo 'checked="checked"';
								}
								?>
								name="disable_destination_image_banner" />
								<small><?php esc_html_e( 'If you are going to manage the banner images manually.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
					</tbody>
				</table>

				<h1><?php esc_html_e( 'Images', 'lsx-wetu-importer' ); ?></h1>

				<table class="form-table">
					<tbody>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="image_replacing"><?php esc_html_e( 'Replace Images', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox" <?php
								if ( isset( $options['image_replacing'] ) && '' !== $options['image_replacing'] ) {
									echo 'checked="checked"';
								} ?> name="image_replacing" />
								<p><?php esc_html_e( 'Do you want your images to be replaced on each import.', 'lsx-wetu-importer' ); ?></p>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="image_limit"> <?php esc_html_e( 'Limit the amount of images imported to the gallery', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input placeholder="" type="text" value="<?php
								if ( isset( $options['image_limit'] ) && '' !== $options['image_limit'] ) {
									echo esc_attr( $options['image_limit'] );
								}
								?>" name="image_limit" />
							</td>
						</tr>

						<tr class="form-field -wrap">
							<th scope="row">
								<label for="image_scaling"><?php esc_html_e( 'Enable Image Scaling', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['image_scaling'] ) && '' !== $options['image_scaling'] ) {
									echo 'checked="checked"';
								}
								?>
								name="image_scaling" />
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="width"> <?php esc_html_e( 'Width (px)', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input placeholder="1200" type="text" value="<?php
								if ( isset( $options['width'] ) && '' !== $options['width'] ) {
									echo esc_attr( $options['width'] );
								}
								?>" name="width" />
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="height"> <?php esc_html_e( 'Height (px)', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input placeholder="800" type="text" value="<?php
								if ( isset( $options['height'] ) && '' !== $options['height'] ) {
									echo esc_attr( $options['height'] );
								}
								?>" name="height" />
							</td>
						</tr>

						<tr class="form-field -wrap image-settings">
							<th scope="row">
								<label for="scaling"> <?php esc_html_e( 'Scaling', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="radio"
								<?php
								if ( isset( $options['scaling'] ) && '' !== $options['scaling'] && 'raw' === $options['scaling'] ) {
									echo 'checked="checked"';
								}
								?>
								name="scaling" value="raw" /> <?php esc_html_e( 'Not available on Wetu (returns an error). The importer uses the height-scaled image (h) at the set width/height instead.', 'lsx-wetu-importer' ); ?><br />
								<input type="radio"
								<?php
								if ( isset( $options['scaling'] ) && '' !== $options['scaling'] && 'c' === $options['scaling'] ) {
									echo 'checked="checked"';
								}
								?>
								name="scaling"  value="c" /> <?php esc_html_e( 'Crop image to fit fully into the frame, Crop is taken from middle, preserving as much of the image as possible.', 'lsx-wetu-importer' ); ?><br />
								<input type="radio"
								<?php
								if ( isset( $options['scaling'] ) && '' !== $options['scaling'] && 'h' === $options['scaling'] ) {
									echo 'checked="checked"';
								}
								?>
								name="scaling"  value="h" /> <?php esc_html_e( 'Crop image to fit fully into the frame, but resize to height first, then crop on width if needed', 'lsx-wetu-importer' ); ?><br />
								<input type="radio"
								<?php
								if ( isset( $options['scaling'] ) && '' !== $options['scaling'] && 'w' === $options['scaling'] ) {
									echo 'checked="checked"';
								}
								?>
								name="scaling"  value="w" /> <?php esc_html_e( 'Crop image to fit fully into the frame, but resize to width first, then crop on height if needed', 'lsx-wetu-importer' ); ?><br />
								<input type="radio"
								<?php
								if ( isset( $options['scaling'] ) && '' !== $options['scaling'] && 'nf' === $options['scaling'] ) {
									echo 'checked="checked"';
								}
								?>
								name="scaling"  value="nf" /> <?php esc_html_e( 'Resize the image to fit within the frame. but pad the image with white to ensure the resolution matches the frame', 'lsx-wetu-importer' ); ?><br />
								<input type="radio"
								<?php
								if ( isset( $options['scaling'] ) && '' !== $options['scaling'] && 'n' === $options['scaling'] ) {
									echo 'checked="checked"';
								}
								?>
								name="scaling"  value="n" /> <?php esc_html_e( 'Resize the image to fit within the frame. but do not upscale the image.', 'lsx-wetu-importer' ); ?><br />
								<input type="radio"
								<?php
								if ( isset( $options['scaling'] ) && '' !== $options['scaling'] && 'W' === $options['scaling'] ) {
									echo 'checked="checked"';
								}
								?>
								name="scaling"  value="W" /> <?php esc_html_e( 'Resize the image to fit within the frame. Image will not exceed specified dimensions', 'lsx-wetu-importer' ); ?>
							</td>
						</tr>
					</tbody>
				</table>

				<h1><?php esc_html_e( 'Sync', 'lsx-wetu-importer' ); ?></h1>

				<table class="form-table">
					<tbody>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="sync_enabled"><?php esc_html_e( 'Enable Sync', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox" id="sync_enabled" name="sync_enabled" <?php checked( ! empty( $options['sync_enabled'] ) ); ?> />
								<small><?php esc_html_e( 'Update tours with a sync tag from WETU automatically, on the schedule below. Off by default.', 'lsx-wetu-importer' ); ?></small>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="cron_schedule"><?php esc_html_e( 'Schedule', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<select name="cron_schedule" id="cron_schedule"	class="widefat layout">
									<?php
									if ( isset( $options['cron_schedule'] ) && '' !== $options['cron_schedule'] ) {
										$schedule = $options['cron_schedule'];
									} else {
										$schedule = 'daily';
									}
									$timeslots = array(
										'daily'      => __( 'Daily', 'lsx-wetu-importer' ),
										'weekly-mon' => __( 'Weekly (Monday)', 'lsx-wetu-importer' ),
										'weekly-tue' => __( 'Weekly (Tuesday)', 'lsx-wetu-importer' ),
										'weekly-wed' => __( 'Weekly (Wednesday)', 'lsx-wetu-importer' ),
										'weekly-thu' => __( 'Weekly (Thursday)', 'lsx-wetu-importer' ),
										'weekly-fri' => __( 'Weekly (Friday)', 'lsx-wetu-importer' ),
										'weekly-sat' => __( 'Weekly (Saturday)', 'lsx-wetu-importer' ),
										'weekly-sun' => __( 'Weekly (Sunday)', 'lsx-wetu-importer' ),
									);
									foreach ( $timeslots as $key => $name ) {
										?>
										<option value="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>" <?php echo ( $schedule == $key ) ? 'selected="selected"' : ''; ?>><?php echo esc_html( $name ); ?></option>
										<?php
									}
									?>
								</select>
								<p><?php esc_html_e( 'How often tours with a sync tag are updated from WETU.', 'lsx-wetu-importer' ); ?></p>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="sync_hour"><?php esc_html_e( 'Sync Hour', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<select name="sync_hour" id="sync_hour">
									<?php
									$sync_hour = \lsx\wetu_importer\classes\WETU_Sync_Rules::sanitize_hour( isset( $options['sync_hour'] ) ? $options['sync_hour'] : '' );
									for ( $hour = 0; $hour <= 23; $hour++ ) {
										printf(
											'<option value="%1$d"%2$s>%3$s</option>',
											(int) $hour,
											selected( $sync_hour, $hour, false ),
											esc_html( sprintf( '%02d:00', $hour ) )
										);
									}
									?>
								</select>
								<p>
									<?php
									printf(
										/* translators: %s: the site's timezone, such as Africa/Johannesburg. */
										esc_html__( 'The hour the sync starts, in the site\'s timezone (%s).', 'lsx-wetu-importer' ),
										esc_html( wp_timezone_string() )
									);
									?>
								</p>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="sync_tags"><?php esc_html_e( 'Sync Tags', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="text" id="sync_tags" name="sync_tags" placeholder="Website" value="<?php echo esc_attr( isset( $options['sync_tags'] ) ? $options['sync_tags'] : '' ); ?>" />
								<p><?php esc_html_e( 'WETU tags to sync, separated by commas. Itineraries with any of these tags are updated, and new ones are imported and published. The sync needs at least one tag.', 'lsx-wetu-importer' ); ?></p>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="sync_removed_tours"><?php esc_html_e( 'Tours No Longer in WETU', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<?php $removed_action = \lsx\wetu_importer\classes\WETU_Sync_Rules::sanitize_removed_action( isset( $options['sync_removed_tours'] ) ? $options['sync_removed_tours'] : '' ); ?>
								<select name="sync_removed_tours" id="sync_removed_tours">
									<option value="draft" <?php selected( $removed_action, 'draft' ); ?>><?php esc_html_e( 'Move to draft', 'lsx-wetu-importer' ); ?></option>
									<option value="leave" <?php selected( $removed_action, 'leave' ); ?>><?php esc_html_e( 'Leave alone', 'lsx-wetu-importer' ); ?></option>
								</select>
								<p><?php esc_html_e( 'What happens to a published tour imported from WETU when it is no longer in WETU with a sync tag. If WETU returns no tours at all, nothing is changed.', 'lsx-wetu-importer' ); ?></p>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="accommodation_images_cron"><?php esc_html_e( 'Accommodation Images', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['accommodation_images_cron'] ) && '' !== $options['accommodation_images_cron'] ) {
									echo 'checked="checked"';
								}
								?>
								name="accommodation_images_cron" />
								<p><?php esc_html_e( 'Update the accommodation images accodring to the schedule above.', 'lsx-wetu-importer' ); ?></p>
							</td>
						</tr>
						<tr class="form-field -wrap">
							<th scope="row">
								<label for="accommodation_images_cron_featured"><?php esc_html_e( 'Featured Images', 'lsx-wetu-importer' ); ?></label>
							</th>
							<td>
								<input type="checkbox"
								<?php
								if ( isset( $options['accommodation_images_cron_featured'] ) && '' !== $options['accommodation_images_cron_featured'] ) {
									echo 'checked="checked"';
								}
								?>
								name="accommodation_images_cron_featured" />
								<p><?php esc_html_e( 'Set the featured image when the gallery is created.', 'lsx-wetu-importer' ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit"><input type="submit" name="submit" id="submit" class="button button-primary" value="<?php esc_attr_e( 'Save Changes', 'lsx-wetu-importer' ); ?>"></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Save the options fields
	 *
	 * @return void
	 */
	public function save_options() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST['lsx_wetu_importer_save_options'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lsx_wetu_importer_save_options'] ) ), 'lsx_wetu_importer_save' ) ) {
			return;
		}
		$existing_options = lsx_wetu_get_options();
		$data_to_save     = array();
		$remove_api_key   = ! empty( $_POST['remove_api_key'] );
		foreach ( $this->defaults as $key => $field ) {
			if ( isset( $_POST[ $key ] ) ) {
				$value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			} else {
				$value = '';
			}
			if ( 'api_key' === $key && '' === $value && isset( $existing_options['api_key'] ) && ! $remove_api_key ) {
				$value = $existing_options['api_key'];
			}
			if ( 'scaling' === $key && ! in_array( $value, array( 'raw', 'c', 'h', 'w', 'nf', 'n', 'W' ), true ) ) {
				$value = $this->defaults['scaling'];
			}
			if ( in_array( $key, array( 'width', 'height', 'image_limit' ), true ) ) {
				$number = absint( $value );
				if ( 'image_limit' === $key ) {
					$value = '' === $value ? $this->defaults[ $key ] : (string) $number;
				} else {
					$value = 0 === $number ? $this->defaults[ $key ] : (string) $number;
				}
			}
			if ( 'cron_schedule' === $key && ! in_array( $value, array( 'daily', 'weekly-mon', 'weekly-tue', 'weekly-wed', 'weekly-thu', 'weekly-fri', 'weekly-sat', 'weekly-sun' ), true ) ) {
				$value = $this->defaults['cron_schedule'];
			}
			$data_to_save[ $key ] = $value;
		}
		update_option( 'lsx_wetu_importer_settings', $data_to_save, false );
		if ( class_exists( '\lsx\wetu_importer\classes\WETU_Automation' ) ) {
			\lsx\wetu_importer\classes\WETU_Automation::get_instance()->schedule_main_action();
		}
	}
}
