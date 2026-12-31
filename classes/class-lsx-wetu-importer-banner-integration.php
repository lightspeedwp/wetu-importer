<?php
/**
 * @package   LSX_WETU_Importer_Banner_Integration
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 * @link
 * @copyright 2016 LightSpeed
 **/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LSX_WETU_Importer_Banner_Integration extends LSX_WETU_Importer {

	/**
	 * The current WETU ID.
	 *
	 * @var string|false
	 */
	public $wetu_id = false;

	/**
	 * The url to list items from WETU
	 *
	 * @since 0.0.1
	 *
	 * @var      string
	 */
	public $tab_slug = 'banners';

	/**
	 * Initialize the plugin by setting localization, filters, and administration functions.
	 *
	 * @since 1.0.0
	 *
	 * @access private
	 */
	public function __construct() {
		add_action( 'wp_ajax_lsx_import_sync_banners', array( $this, 'sync_new_banner' ) );
	}

	/**
	 * Display the importer administration screen
	 */
	public function display_page() {
		?>
		<div class="wrap to-wrapper">
			<h2><?php esc_html_e( 'Download new banners straight from WETU', 'lsx-wetu-importer' ); ?></h2>

			<form method="get" action="" id="banners-filter">
				<input type="hidden" name="post_type" class="post_type" value="<?php echo esc_attr( $this->tab_slug ); ?>" />

			   <div class="ajax-loader-small" style="display:none;width:100%;text-align:center;">
					<span class="spinner is-active"></span>
				</div>

				<table class="wp-list-table widefat fixed posts">
					<thead>
						<tr>
							<th style="" class="manage-column column-cb check-column" id="cb" scope="col">
								<label for="cb-select-all-1" class="screen-reader-text"><?php esc_html_e( 'Select All', 'lsx-wetu-importer' ); ?></label>
								<input type="checkbox" id="cb-select-all-1">
							</th>
							<th style="width:15%" class="manage-column column-title " id="title" scope="col"><?php esc_html_e( 'Title', 'lsx-wetu-importer' ); ?></th>
							<th style="" class="manage-column column-date" id="date" scope="col"><?php esc_html_e( 'Images', 'lsx-wetu-importer' ); ?></th>
						</tr>
					</thead>

					<?php
						$accommodation_args = array(
							'post_type'      => 'accommodation',
							'post_status'    => array( 'publish', 'pending', 'draft', 'future', 'private' ),
							'posts_per_page' => '1000',
							'meta_query'     => array(
								'relation' => 'AND',
								array(
									'key'     => 'lsx_wetu_id',
									'compare' => 'EXISTS',
								),
								array(
									'key'     => 'image_group',
									'compare' => 'EXISTS',
								),
								array(
									'key'     => 'image_group',
									'value'   => 'a:1:{s:12:"banner_image";a:0:{}}',
									'compare' => '!=',
								),
							),
						);
						$accommodation      = new WP_Query( $accommodation_args );
						?>

					<tbody id="the-list">
						<?php
						if ( $accommodation->have_posts() ) {
							while ( $accommodation->have_posts() ) {
								$accommodation->the_post();
								?>
									<tr class="post-<?php the_ID(); ?> type-tour status-none" id="post-<?php the_ID(); ?>">
									<?php
									$banner_size_appropriate = false;
									$min_width               = '1920';
									$min_height              = '500';

									$img_group = get_post_meta( get_the_ID(), 'image_group', true );

									$thumbnails_html = false;

									if ( false !== $img_group ) {
										foreach ( $img_group['banner_image'] as $banner_image ) {
											$large       = wp_get_attachment_image_src( $banner_image, 'full' );
											$real_width  = $large[1];
											$real_height = $large[2];

											$status = 'optimized';
											if ( $real_width < intval( $real_width ) ) {
												$status = 'width not enough.';
											}

											$thumbnail         = wp_get_attachment_image_src( $banner_image, 'thumbnail' );
											$thumbnails_html[] = '
													<div style="display:block;float:left;">
														<img src="' . esc_url( $thumbnail[0] ) . '" />
														<p style="text-align:center;">' . esc_html( $real_width ) . 'px by ' . esc_html( $real_height ) . 'px</p>
													</div>';
										}
									}
									?>
									<th class="check-column" scope="row">
										<label for="cb-select-<?php the_ID(); ?>" class="screen-reader-text"></label>
										<input type="checkbox" data-identifier="<?php the_ID(); ?>" value="<?php the_ID(); ?>" name="post[]" id="cb-select-<?php the_ID(); ?>">
										</th>

										<td class="post-title page-title column-title">
									<?php
									echo '<a href="' . esc_url( admin_url( '/post.php?post=' . get_the_ID() . '&action=edit' ) ) . '" target="_blank">';
									the_title();
									echo '</a>';
									?>
										</td>

										<td colspan="2" class="thumbnails column-thumbnails">
									<?php
									if ( false !== $thumbnails_html ) {
										echo wp_kses_post( implode( '', $thumbnails_html ) );
									} else {
										echo '<p>' . esc_html__( 'There was an error retrieving your images.', 'lsx-wetu-importer' ) . '</p>';
									}
									?>
										</td>
									</tr>
								<?php
							}
						}
						?>
					</tbody>

					<tfoot>
						<tr>
							<th style="" class="manage-column column-cb check-column" id="cb" scope="col">
								<label for="cb-select-all-1" class="screen-reader-text"><?php esc_html_e( 'Select All', 'lsx-wetu-importer' ); ?></label>
								<input type="checkbox" id="cb-select-all-1">
							</th>
							<th style="width:15%;" class="manage-column column-title " id="title" scope="col"><?php esc_html_e( 'Title', 'lsx-wetu-importer' ); ?></th>
							<th style="" class="manage-column column-date" id="date" scope="col"><?php esc_html_e( 'Images', 'lsx-wetu-importer' ); ?></th>
						</tr>
					</tfoot>

				</table>

				<p><input class="button button-primary download" type="button" value="<?php esc_attr_e( 'Download new Banners', 'lsx-wetu-importer' ); ?>" />
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Creates the main gallery data
	 */
	public function sync_new_banner() {
		check_ajax_referer( 'lsx_wetu_ajax_action', 'security' );
		if ( ! current_user_can( 'import' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'lsx-wetu-importer' ), '', array( 'response' => 403 ) );
		}
		if ( isset( $_POST['action'] ) && 'lsx_import_sync_banners' === $_POST['action'] && isset( $_POST['post_id'] ) ) {

			$post_id       = sanitize_text_field( wp_unslash( $_POST['post_id'] ) );
			$banners       = get_post_meta( $post_id, 'image_group', true );
			$this->wetu_id = get_post_meta( $post_id, 'lsx_wetu_id', true );

			$new_banner_array = false;
			$array_index      = 0;

			foreach ( $banners['banner_image'] as $banner_image ) {
				$image_id = $this->attach_external_image2( $this->format_wetu_url( $banner_image ), array(), $post_id );
				if ( is_numeric( $image_id ) && $image_id > 0 ) {
					$new_banner_array['banner_image'][ 'cmb-field-' . $array_index ] = $image_id;
					$array_index++;
				}
			}

			if ( false !== $new_banner_array ) {
				delete_post_meta( $post_id, 'image_group' );
				add_post_meta( $post_id, 'image_group', $new_banner_array, true );
				wp_send_json_success( $new_banner_array );
			} else {
				wp_send_json_error();
			}
		} else {
			wp_send_json_error();
		}
	}

	/**
	 * formats the url
	 */
	public function format_wetu_url( $post_id ) {
		return 'https://wetu.com/ImageHandler/c1920x800/' . $this->wetu_id . '/' . $this->format_filename( $post_id );
	}

	/**
	 * formats the filename
	 */
	public function format_filename( $post_id ) {
		$base = str_replace( '_', ' ', get_the_title( $post_id ) );
		$base = rawurlencode( $base );
		$type = get_post_mime_type( $post_id );

		switch ( $type ) {
			case 'image/jpeg':
				return $base . '.jpg';
			break;
			case 'image/png':
				return $base . '.png';
			break;
			case 'image/gif':
				return $base . '.gif';
			break;
			default:
				return false;
		}
	}

	public function attach_external_image2( $url = null, $post_data = array(), $post_id = '' ) {
		if ( ! $url ) {
			return new WP_Error( 'missing', 'Need a valid URL' ); }
		$att_id = false;

		global $wp_filesystem;

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		WP_Filesystem();

		$image = wp_remote_get( $url, array( 'timeout' => 30 ) );

		if ( ! is_wp_error( $image ) && ! empty( $image ) && isset( $image['response'] ) && isset( $image['response']['code'] ) && 200 === (int) $image['response']['code'] ) {
			$body          = wp_remote_retrieve_body( $image );
			$decoded       = json_decode( $body, true );
			$error_message = $this->get_wetu_error_message( $decoded );
			if ( '' !== $error_message ) {
				$this->report_wetu_error( $error_message );
				return false;
			}
			$tmp = wp_tempnam( 'wetu-banner' );
			if ( ! $tmp ) {
				return false;
			}
			$wp_filesystem->put_contents( $tmp, $body );
			$wp_filesystem->chmod( $tmp, FS_CHMOD_FILE );

			preg_match( '/[^\?]+\.(tif|TIFF|jpg|JPG|jpe|JPE|jpeg|JPEG|gif|GIF|png|PNG|pdf|PDF|bmp|BMP)/', $url, $matches );
			$url_filename = isset( $matches[0] ) ? basename( $matches[0] ) : 'image.jpg';
			$url_filename = str_replace( '%20', '_', $url_filename );
			// extract filename from url for title.
			$url_type = wp_check_filetype( $url_filename );

			// assemble file data (should be built like $_FILES since wp_handle_sideload() will be using).
			$file_array['tmp_name'] = $tmp;
			$file_array['name']     = $url_filename;

			// set additional wp_posts columns.
			if ( empty( $post_data['post_title'] ) ) {
				$url_filename             = str_replace( '%20', ' ', $url_filename );
				$post_data['post_title'] = basename( $url_filename, '.' . $url_type['ext'] );
			}

			// make sure gets tied to parent.
			if ( empty( $post_data['post_parent'] ) ) {
				$post_data['post_parent'] = $post_id;
			}

			// do the validation and storage stuff.
			$att_id = media_handle_sideload( $file_array, $post_id, null, $post_data );

			// If error storing permanently, unlink.
			if ( is_wp_error( $att_id ) ) {
				wp_delete_file( $file_array['tmp_name'] );
				return false;
			}
		}
		return $att_id;
	}
}
