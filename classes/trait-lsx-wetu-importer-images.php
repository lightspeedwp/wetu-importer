<?php
/**
 * Image import and image-usage methods shared by the WETU importers.
 *
 * Kept in a trait, apart from the main plugin class, so these methods can be unit-tested
 * without loading the whole plugin.
 *
 * @package LSX_WETU_Importer
 * @since   1.5.5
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
	 * Resolves the requested image size to concrete cropping/width/height values.
	 *
	 * @since 1.5.5
	 *
	 * @param array|false $args width/height/cropping overrides.
	 * @return array{cropping:string,width:string,height:string}
	 */
	public function get_resolved_image_size( $args = array() ) {
		$defaults = array(
			'width'    => '1024',
			'height'   => '768',
			// 'cropping' => 'w',
			'cropping' => 'h',
		);

		if ( false !== $this->options ) {
			if ( isset( $this->options['width'] ) && '' !== $this->options['width'] ) {
				$defaults['width'] = $this->options['width'];
			}

			if ( isset( $this->options['height'] ) && '' !== $this->options['height'] ) {
				$defaults['height'] = $this->options['height'];
			}

			if ( isset( $this->options['scaling'] ) && '' !== $this->options['scaling'] ) {
				$defaults['cropping'] = $this->options['scaling'];
			} elseif ( isset( $this->options['cropping'] ) && '' !== $this->options['cropping'] ) {
				$defaults['cropping'] = $this->options['cropping'];
			}
		}

		$args     = wp_parse_args( is_array( $args ) ? $args : array(), $defaults );
		$cropping = (string) $args['cropping'];
		// Wetu's raw ImageHandler mode returns 500. Use the pre-1.5.4 height-scaled mode instead.
		if ( 'raw' === $cropping ) {
			$cropping = 'h';
		}

		return array(
			'cropping' => $cropping,
			'width'    => (string) $args['width'],
			'height'   => (string) $args['height'],
		);
	}

	/**
	 * Builds the Wetu ImageHandler URL.
	 *
	 * @since 1.5.5
	 *
	 * @param array|false $args width/height/cropping overrides.
	 * @return string
	 */
	public function get_scaling_url( $args = array() ) {
		$size = $this->get_resolved_image_size( $args );

		return 'https://wetu.com/ImageHandler/' . $size['cropping'] . $size['width'] . 'x' . $size['height'] . '/';
	}

	/**
	 * Returns the stored size key for a requested image size.
	 *
	 * @since 1.5.5
	 *
	 * @param array|false $image_sizes Requested size.
	 * @return string
	 */
	public function get_wetu_image_size_key( $image_sizes = false ) {
		$size = $this->get_resolved_image_size( $image_sizes );
		return $size['cropping'] . '|' . $size['width'] . '|' . $size['height'];
	}

	/**
	 * Checks whether an image is still used anywhere on the site, so it is safe to delete.
	 *
	 * @since 1.5.5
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

		$id_patterns  = $this->get_attachment_id_reference_patterns( $image_id );
		$file_pattern = $this->get_attachment_file_reference_pattern( $image_id );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $this->meta_value_has_reference( $wpdb->postmeta, 'post_id', $image_id, (int) $post_id, (string) $ignore_meta_key, $id_patterns, $file_pattern ) ) {
			return true;
		}

		if ( $this->meta_value_has_reference( $wpdb->termmeta, 'term_id', 0, 0, '', $id_patterns, $file_pattern ) ) {
			return true;
		}

		if ( isset( $wpdb->options ) && $this->meta_value_has_reference( $wpdb->options, 'option_id', 0, 0, '', $id_patterns, $file_pattern ) ) {
			return true;
		}

		if ( '' !== $file_pattern && isset( $wpdb->term_taxonomy ) ) {
			$term_description = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->term_taxonomy}` WHERE `description` REGEXP %s", $file_pattern ) );
			if ( 0 < $term_description ) {
				return true;
			}
		}

		if ( '' !== $file_pattern ) {
			$post_excerpt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$wpdb->posts}` WHERE `ID` != %d AND `post_type` != 'revision' AND `post_excerpt` REGEXP %s", $image_id, $file_pattern ) );
			if ( 0 < $post_excerpt ) {
				return true;
			}
		}

		if ( $this->post_content_has_reference( $image_id, $file_pattern ) ) {
			return true;
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return false;
	}

	/**
	 * ID reference patterns for meta/options values.
	 *
	 * @since 1.5.5
	 *
	 * @param int $image_id Attachment ID.
	 * @return array
	 */
	public function get_attachment_id_reference_patterns( $image_id ) {
		return array(
			'%i:' . (int) $image_id . ';%',
			'%"' . (int) $image_id . '"%',
			'(^|,)[[:space:]]*' . (int) $image_id . '[[:space:]]*(,|$)',
			'"id"[[:space:]]*:[[:space:]]*' . (int) $image_id . '([^0-9]|$)',
			'"ids"[[:space:]]*:[[:space:]]*\\[([[:space:]]*[0-9]+[[:space:]]*,)*[[:space:]]*' . (int) $image_id . '[[:space:]]*(,|\\])',
		);
	}

	/**
	 * Builds one REGEXP matching attachment file references.
	 *
	 * @since 1.5.5
	 *
	 * @param int $image_id Attachment ID.
	 * @return string
	 */
	public function get_attachment_file_reference_pattern( $image_id ) {
		$relative_base = $this->get_attachment_relative_base( $image_id );
		if ( '' === $relative_base ) {
			return '';
		}

		$ext = '';
		$attachment_meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $image_id ) : array();
		if ( is_array( $attachment_meta ) && ! empty( $attachment_meta['file'] ) ) {
			$ext = pathinfo( (string) $attachment_meta['file'], PATHINFO_EXTENSION );
		}
		if ( '' === $ext ) {
			$attachment_url = function_exists( 'wp_get_attachment_url' ) ? wp_get_attachment_url( $image_id ) : '';
			if ( ! empty( $attachment_url ) ) {
				$path = (string) wp_parse_url( $attachment_url, PHP_URL_PATH );
				$ext  = pathinfo( $path, PATHINFO_EXTENSION );
			}
		}
		if ( '' === $ext ) {
			return '';
		}

		$bases = array( $relative_base );
		if ( substr( $relative_base, -7 ) === '-scaled' ) {
			$bases[] = substr( $relative_base, 0, -7 );
		}

		$quoted = array();
		foreach ( $bases as $base ) {
			$parts = array();
			foreach ( explode( '/', $base ) as $part ) {
				$parts[] = preg_quote( $part, '~' );
			}
			$quoted[] = implode( '(/|\\\\/)', $parts );
		}

		return '(' . implode( '|', $quoted ) . ')(-scaled)?(-[0-9]+x[0-9]+)?\\.' . preg_quote( $ext, '~' );
	}

	/**
	 * Checks a meta/options table for ID or file references.
	 *
	 * @since 1.5.5
	 *
	 * @param string $table           Table name.
	 * @param string $id_column       ID column name.
	 * @param int    $attachment_id   Attachment ID.
	 * @param int    $post_id         Post ID to ignore.
	 * @param string $ignore_meta_key Meta key to ignore on the post.
	 * @param array  $id_patterns     ID patterns.
	 * @param string $file_pattern    File REGEXP pattern.
	 * @return bool
	 */
	public function meta_value_has_reference( $table, $id_column, $attachment_id, $post_id, $ignore_meta_key, $id_patterns, $file_pattern ) {
		global $wpdb;

		$conditions = array();
		$args       = array();

		if ( $attachment_id > 0 && $post_id >= 0 && 'post_id' === $id_column ) {
			$args[] = (int) $attachment_id;
			$args[] = (int) $post_id;
			$args[] = (string) $ignore_meta_key;
			$where  = "`{$id_column}` != %d AND NOT ( `post_id` = %d AND `meta_key` = %s )";
		} else {
			$where = '1=1';
		}

		$column = ( 'option_id' === $id_column ) ? 'option_value' : 'meta_value';
		foreach ( $id_patterns as $pattern ) {
			if ( false !== strpos( $pattern, '%' ) ) {
				$conditions[] = "`{$column}` LIKE %s";
			} else {
				$conditions[] = "`{$column}` REGEXP %s";
			}
			$args[] = $pattern;
		}
		if ( '' !== $file_pattern ) {
			$conditions[] = "`{$column}` REGEXP %s";
			$args[]       = $file_pattern;
		}

		if ( empty( $conditions ) ) {
			return false;
		}

		$sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where} AND ( " . implode( ' OR ', $conditions ) . ' )';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded existence check; result depends on searched reference.
		$count = (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $count > 0;
	}

	/**
	 * Checks post content for image ID or file references.
	 *
	 * @since 1.5.5
	 *
	 * @param int    $image_id     Attachment ID.
	 * @param string $file_pattern File REGEXP pattern.
	 * @return bool
	 */
	public function post_content_has_reference( $image_id, $file_pattern ) {
		global $wpdb;

		$patterns = array(
			'(wp-image-|"id"[[:space:]]*:[[:space:]]*)' . (int) $image_id . '([^0-9]|$)',
			'"ids"[[:space:]]*:[[:space:]]*\\[([[:space:]]*[0-9]+[[:space:]]*,)*[[:space:]]*' . (int) $image_id . '[[:space:]]*(,|\\])',
			'\\[gallery[^\\]]*(ids|include)[[:space:]]*=[[:space:]]*[\'"]?([0-9]+[[:space:]]*,[[:space:]]*)*' . (int) $image_id . '([^0-9]|$)',
		);
		if ( '' !== $file_pattern ) {
			$patterns[] = $file_pattern;
		}

		$conditions = array();
		foreach ( $patterns as $pattern ) {
			$conditions[] = '`post_content` REGEXP %s';
		}

		$sql = "SELECT COUNT(*) FROM `{$wpdb->posts}` WHERE `post_type` != 'revision' AND ( " . implode( ' OR ', $conditions ) . ' )';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded existence check; result depends on searched reference.
		$count = (int) $wpdb->get_var( $wpdb->prepare( $sql, $patterns ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $count > 0;
	}

	/**
	 * Gets the upload-relative file path without extension for an attachment.
	 *
	 * @since 1.5.5
	 *
	 * @param int $image_id Attachment ID.
	 * @return string
	 */
	public function get_attachment_relative_base( $image_id ) {
		$attachment_meta = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $image_id ) : array();
		$relative_path   = '';

		if ( is_array( $attachment_meta ) && ! empty( $attachment_meta['file'] ) ) {
			$relative_path = (string) $attachment_meta['file'];
		} else {
			$attachment_url = function_exists( 'wp_get_attachment_url' ) ? wp_get_attachment_url( $image_id ) : '';
			if ( ! empty( $attachment_url ) ) {
				$url_path      = (string) wp_parse_url( $attachment_url, PHP_URL_PATH );
				$relative_path = ltrim( $url_path, '/' );
				$relative_path = (string) preg_replace( '#^.*/uploads/#', '', $relative_path );
			}
		}

		if ( '' === $relative_path ) {
			return '';
		}

		return (string) preg_replace( '/\.[^.]+$/', '', $relative_path );
	}

	/**
	 * Gets attachment IDs for a WETU fragment attached to a post, newest first.
	 *
	 * @since 1.5.5
	 *
	 * @param string $url_fragment WETU URL fragment.
	 * @param int    $parent_id    Parent post ID.
	 * @return int[]
	 */
	public function get_existing_wetu_attachment_ids( $url_fragment = '', $parent_id = 0 ) {
		global $wpdb;

		if ( '' === (string) $url_fragment || empty( $parent_id ) ) {
			return array();
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM `{$wpdb->posts}` p
				INNER JOIN `{$wpdb->postmeta}` m ON m.post_id = p.ID AND m.meta_key = 'lsx_wetu_id'
				WHERE p.post_type = 'attachment' AND p.post_status != 'trash' AND p.post_parent = %d AND m.meta_value = %s
				ORDER BY p.ID DESC",
				(int) $parent_id,
				(string) $url_fragment
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( empty( $ids ) || ! is_array( $ids ) ) {
			return array();
		}

		return array_values( array_map( 'intval', $ids ) );
	}

	/**
	 * Finds an attachment already imported from WETU for this post and requested size.
	 *
	 * @since 1.5.5
	 *
	 * @param string      $url_fragment The WETU image URL fragment, stored in the attachment's lsx_wetu_id meta.
	 * @param int         $parent_id    The post the image is attached to.
	 * @param array|false $image_sizes  Requested size.
	 * @return int The newest matching attachment ID, or 0 when there is none.
	 */
	public function get_existing_wetu_attachment( $url_fragment = '', $parent_id = 0, $image_sizes = false ) {
		$ids = $this->get_existing_wetu_attachment_ids( $url_fragment, $parent_id );
		if ( empty( $ids ) ) {
			return 0;
		}

		$requested_key = $this->get_wetu_image_size_key( $image_sizes );
		$explicit      = is_array( $image_sizes ) && ! empty( $image_sizes );
		$requested     = $this->get_resolved_image_size( $image_sizes );
		$fallback      = 0;

		foreach ( $ids as $attach_id ) {
			$stored_key = get_post_meta( $attach_id, 'lsx_wetu_size', true );
			if ( ! empty( $stored_key ) ) {
				if ( $stored_key === $requested_key ) {
					return $attach_id;
				}
				continue;
			}

			$meta   = function_exists( 'wp_get_attachment_metadata' ) ? wp_get_attachment_metadata( $attach_id ) : array();
			$width  = is_array( $meta ) && isset( $meta['width'] ) ? (int) $meta['width'] : 0;
			$height = is_array( $meta ) && isset( $meta['height'] ) ? (int) $meta['height'] : 0;

			// A legacy banner (1920x600) must not be reused for a request with a different width.
			if ( 1920 === $width && 600 === $height && 1920 !== (int) $requested['width'] ) {
				continue;
			}

			// Older attachment without size meta.
			if ( $explicit ) {
				$matches = false;
				if ( 'h' === $requested['cropping'] ) {
					$matches = ( $height === (int) $requested['height'] && $height > 0 );
				} elseif ( 'w' === $requested['cropping'] ) {
					$matches = ( $width === (int) $requested['width'] && $width > 0 );
				} else {
					$matches = ( $width === (int) $requested['width'] && $height === (int) $requested['height'] );
				}
				if ( $matches ) {
					// Prefer an exact dimension match when several older attachments qualify.
					if ( $width === (int) $requested['width'] && $height === (int) $requested['height'] ) {
						return $attach_id;
					}
					if ( 0 === $fallback ) {
						$fallback = $attach_id;
					}
				}
				continue;
			}

			// Default-size request: reuse non-banner attachments that are not too small for the requested mode.
			if ( 1920 === $width && 600 === $height ) {
				continue;
			}
			$too_small = false;
			if ( $width > 0 && $height > 0 ) {
				if ( 'h' === $requested['cropping'] ) {
					$too_small = $height < ( (int) $requested['height'] / 2 );
				} elseif ( 'w' === $requested['cropping'] ) {
					$too_small = $width < ( (int) $requested['width'] / 2 );
				} else {
					$too_small = ( $width < ( (int) $requested['width'] / 2 ) || $height < ( (int) $requested['height'] / 2 ) );
				}
			}
			if ( $too_small ) {
				continue;
			}
			return $attach_id;
		}

		return $fallback;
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
	 * @since 1.5.5
	 *
	 * @param array|false $v              The WETU image data.
	 * @param int         $parent_id      The post to attach the image to.
	 * @param array|false $image_sizes    Scaling arguments for the WETU image URL.
	 * @param bool        $banner         Unused, kept for compatibility.
	 * @param bool        $reuse_existing Reuse an existing attachment when found. Kept for compatibility.
	 * @return int|false Attachment ID on success, false on failure.
	 */
	public function attach_image( $v = false, $parent_id = 0, $image_sizes = false, $banner = false, $reuse_existing = false ) {
		if ( false !== $v ) {
			if ( ! empty( $v['url_fragment'] ) && ! empty( $parent_id ) ) {
				$existing_id = $this->get_existing_wetu_attachment( $v['url_fragment'], $parent_id, $image_sizes );
				if ( 0 < $existing_id ) {
					return $existing_id;
				}
			}

			$temp_fragment = explode( '/', $v['url_fragment'] );
			$url_filename  = $temp_fragment[ count( $temp_fragment ) - 1 ];
			$url_filename  = str_replace( array( '.jpg', '.png', '.jpeg' ), '', $url_filename );
			$url_filename  = trim( $url_filename );
			$url_filename  = str_replace( ' ', '_', $url_filename );

			$image_replacing = isset( $this->options['image_replacing'] ) ? $this->options['image_replacing'] : '';
			if ( 'on' !== $image_replacing && in_array( $url_filename, $this->found_attachments, true ) ) {
				$wanted_size = $this->get_wetu_image_size_key( $image_sizes );
				foreach ( $this->found_attachments as $candidate_id => $candidate_name ) {
					if ( $candidate_name !== $url_filename ) {
						continue;
					}
					$stored_size = (string) get_post_meta( (int) $candidate_id, 'lsx_wetu_size', true );
					// Legacy attachments without size metadata are not reused here, so the requested size is downloaded once and recorded.
					if ( '' !== $stored_size && $stored_size === $wanted_size ) {
						return (int) $candidate_id;
					}
				}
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
				add_post_meta( $attach_id, 'lsx_wetu_size', $this->get_wetu_image_size_key( $image_sizes ), true );
				return $attach_id;
			}
		}
		return false;
	}

	/**
	 * Creates the main gallery data
	 *
	 * @since 1.5.5
	 *
	 * @param array $data WETU item data.
	 * @param int   $id   Post ID.
	 */
	public function create_main_gallery( $data, $id ) {
		if ( is_array( $data[0]['content']['images'] ) && ! empty( $data[0]['content']['images'] ) ) {
			$replacing        = isset( $this->options['image_replacing'] ) && 'on' === $this->options['image_replacing'];
			$current_gallery  = get_post_meta( $id, 'gallery', true );
			$previous_gallery = ( is_array( $current_gallery ) && ! empty( $current_gallery ) ) ? $current_gallery : array();
			$has_existing     = ! empty( $previous_gallery );

			$counter         = 0;
			$new_gallery     = array();
			$download_failed = false;

			foreach ( $data[0]['content']['images'] as $image_data ) {

				if ( ( 0 === $counter && false !== $this->featured_image ) || ( 1 === $counter && false !== $this->banner_image ) ) {
					$counter++;

					if ( false !== $this->image_limit && false !== $this->image_limit ) {
						$this->image_limit++;
					}

					continue;
				}

				if ( false !== $this->image_limit && $counter >= $this->image_limit ) {
					continue;
				}

				$attach_id  = $this->attach_image( $image_data, $id );
				$temp_image = ( ! empty( $attach_id ) && ! is_wp_error( $attach_id ) ) ? wp_get_attachment_image_src( $attach_id, 'full' ) : false;
				if ( false !== $temp_image && is_array( $temp_image ) ) {
					$new_gallery[ $attach_id ] = $temp_image[0];
				} else {
					$download_failed = true;
				}

				$counter++;
			}

			// If a download failed, keep the existing gallery if there is one; otherwise save what was downloaded.
			if ( $download_failed ) {
				if ( $has_existing ) {
					return;
				}
				if ( ! empty( $new_gallery ) ) {
					$this->gallery_meta = $new_gallery;
					update_post_meta( $id, 'gallery', $this->gallery_meta );
				}
				return;
			}

			if ( ! empty( $new_gallery ) ) {
				$this->gallery_meta = $new_gallery;
				update_post_meta( $id, 'gallery', $this->gallery_meta );
			}

			// Only delete previous gallery images after a successful replacement.
			if ( $replacing && ! empty( $previous_gallery ) && ! empty( $new_gallery ) ) {
				foreach ( $previous_gallery as $g_key => $g ) {
					$attachment_id = is_numeric( $g_key ) && (int) $g_key > 0 ? (int) $g_key : ( is_numeric( $g ) ? (int) $g : 0 );
					if ( 0 === $attachment_id ) {
						continue;
					}
					if ( isset( $new_gallery[ $attachment_id ] ) ) {
						continue;
					}
					if ( 'attachment' !== get_post_type( $attachment_id ) ) {
						continue;
					}
					// Never delete images not imported from WETU.
					if ( '' === (string) get_post_meta( $attachment_id, 'lsx_wetu_id', true ) ) {
						continue;
					}
					if ( false === $this->is_image_being_used( $attachment_id, $id, 'gallery' ) ) {
						wp_delete_attachment( $attachment_id, true );
					}
				}
			}
		}
	}
}
