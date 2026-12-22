<?php
/**
 * Image import and image-usage methods shared by the WETU importers.
 *
 * Kept in a trait, apart from the main plugin class, so these methods can be unit-tested
 * without loading the whole plugin.
 *
 * @package LSX_WETU_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Attaches WETU images to posts, reuses existing copies and checks where an image is used.
 *
 * Expects the using class to provide $options, $found_attachments, get_scaling_url()
 * and attach_external_image2().
 */
trait LSX_WETU_Importer_Images {

	/**
	 * Checks whether an image is still used anywhere on the site, so it is safe to delete.
	 *
	 * Looks for the attachment ID in:
	 * - post meta on any post, as a plain value (featured images, image fields) or inside a
	 *   serialized array (galleries, room "units", banners);
	 * - term meta, as a plain value or inside a serialized array;
	 * - post content, as a block or classic-editor image.
	 *
	 * The attachment's own meta is ignored. Pass $ignore_meta_key to also ignore one meta key on
	 * $post_id, for the meta a sync has just replaced (for example "gallery" or "units").
	 *
	 * A false match only keeps an image that could have been deleted, so the checks lean towards "in use".
	 *
	 * @param int|string $image_id        The attachment ID.
	 * @param int|string $post_id         The post being synced.
	 * @param string     $ignore_meta_key A meta key on $post_id to leave out of the check.
	 * @return bool True when the image is referenced somewhere.
	 */
	public function is_image_being_used( $image_id = '', $post_id = '', $ignore_meta_key = '' ) {
		global $wpdb;

		$image_id = (int) $image_id;
		if ( 0 >= $image_id ) {
			return false;
		}

		$value      = (string) $image_id;
		$int_match  = '%' . $wpdb->esc_like( 'i:' . $image_id . ';' ) . '%';
		$text_match = '%' . $wpdb->esc_like( '"' . $image_id . '"' ) . '%';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_meta = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$wpdb->postmeta}`
				WHERE `post_id` != %d
				AND NOT ( `post_id` = %d AND `meta_key` = %s )
				AND ( `meta_value` = %s OR `meta_value` LIKE %s OR `meta_value` LIKE %s )",
				$image_id,
				(int) $post_id,
				(string) $ignore_meta_key,
				$value,
				$int_match,
				$text_match
			)
		);

		if ( 0 < $post_meta ) {
			return true;
		}

		$term_meta = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$wpdb->termmeta}`
				WHERE `meta_value` = %s OR `meta_value` LIKE %s OR `meta_value` LIKE %s",
				$value,
				$int_match,
				$text_match
			)
		);

		if ( 0 < $term_meta ) {
			return true;
		}

		// Block images ("id":123, with any JSON whitespace) and classic-editor images (wp-image-123).
		// Any non-digit may follow the ID, so either quote style and any whitespace match, but 1234 does not.
		$content = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$wpdb->posts}`
				WHERE `post_type` != 'revision'
				AND `post_content` REGEXP %s",
				'(wp-image-|"id"[[:space:]]*:[[:space:]]*)' . $image_id . '([^0-9]|$)'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return 0 < $content;
	}

	/**
	 * Finds an attachment already imported from WETU for this post.
	 *
	 * @param string $url_fragment The WETU image URL fragment, stored in the attachment's lsx_wetu_id meta.
	 * @param int    $parent_id    The post the image is attached to.
	 * @return int The newest matching attachment ID, or 0 when there is none.
	 */
	public function get_existing_wetu_attachment( $url_fragment = '', $parent_id = 0 ) {
		global $wpdb;

		if ( '' === (string) $url_fragment || empty( $parent_id ) ) {
			return 0;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$attach_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM `{$wpdb->posts}` p
				INNER JOIN `{$wpdb->postmeta}` m ON m.post_id = p.ID AND m.meta_key = 'lsx_wetu_id'
				WHERE p.post_type = 'attachment' AND p.post_parent = %d AND m.meta_value = %s
				ORDER BY p.ID DESC LIMIT 1",
				(int) $parent_id,
				(string) $url_fragment
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return (int) $attach_id;
	}

	/**
	 * Saves a downloaded image in the site's temp folder. Some hosts don't let PHP write to /tmp.
	 *
	 * @param string $url      The image URL, used to name the file.
	 * @param string $contents The image data.
	 * @return string|WP_Error The path of the temporary file, or an error when it can't be saved.
	 */
	protected function save_temp_image( $url, $contents ) {
		global $wp_filesystem;

		$tmp = wp_tempnam( $url );
		if ( ! $tmp ) {
			return new WP_Error( 'wetu_temp_file', 'Could not create a temporary file for the image.' );
		}

		if ( ! $wp_filesystem->put_contents( $tmp, $contents ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'wetu_temp_file', 'Could not save the image to a temporary file.' );
		}

		return $tmp;
	}

	/**
	 * Attaches 1 image
	 *
	 * @param array|false $v              The WETU image data.
	 * @param int         $parent_id      The post to attach the image to.
	 * @param array|false $image_sizes    Scaling arguments for the WETU image URL.
	 * @param bool        $banner         Unused, kept for compatibility.
	 * @param bool        $reuse_existing Reuse this post's existing attachment of the same WETU image instead of downloading it again,
	 *                                    even when "Replace Images" is on. Used for room images, which are not cleaned up on each sync.
	 */
	public function attach_image( $v = false, $parent_id = 0, $image_sizes = false, $banner = false, $reuse_existing = false ) {
		if ( false !== $v ) {
			if ( $reuse_existing && ! empty( $v['url_fragment'] ) ) {
				$existing_id = $this->get_existing_wetu_attachment( $v['url_fragment'], $parent_id );
				if ( 0 < $existing_id ) {
					return $existing_id;
				}
			}

			$temp_fragment = explode( '/', $v['url_fragment'] );
			$url_filename  = $temp_fragment[ count( $temp_fragment ) - 1 ];
			$url_filename  = str_replace( array( '.jpg', '.png', '.jpeg' ), '', $url_filename );
			$url_filename  = trim( $url_filename );
			$title         = $url_filename;
			$url_filename  = str_replace( ' ', '_', $url_filename );

			if ( ! isset( $this->options['image_replacing'] ) && in_array( $url_filename, $this->found_attachments ) ) {
				return array_search( $url_filename, $this->found_attachments );
			}

			$postdata = array();

			if ( empty( $v['label'] ) ) {
				$v['label'] = '';
			}

			// The caption is the section name or, without one, the description.
			foreach ( array( 'section', 'description' ) as $field ) {
				$caption = empty( $v[ $field ] ) ? '' : wp_strip_all_tags( $v[ $field ] );
				if ( '' !== $caption ) {
					$postdata['post_excerpt'] = $caption;
					break;
				}
			}

			$attach_id = null;
			// Resizor - add option to setting if required.
			$fragment  = str_replace( ' ', '%20', $v['url_fragment'] );
			$url       = $this->get_scaling_url( $image_sizes ) . $fragment;
			$attach_id = $this->attach_external_image2( $url, $parent_id, '', $v['label'], $postdata );
			// A failed download returns a WP_Error, which can't be used as an array key.
			if ( ! empty( $attach_id ) && ! is_wp_error( $attach_id ) ) {
				$this->found_attachments[ $attach_id ] = $url_filename;
				add_post_meta( $attach_id, 'lsx_wetu_id', $v['url_fragment'], true );
				return $attach_id;
			}
		}
		return false;
	}
}
