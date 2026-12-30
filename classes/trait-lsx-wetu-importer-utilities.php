<?php
/**
 * Shared utility methods for the importer and test stand-ins.
 *
 * @package   LSX_WETU_Importer
 * @author    LightSpeed
 * @license   GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared utility methods.
 */
trait LSX_WETU_Importer_Utilities {

	/**
	 * Inserts a term while satisfying Tour Operator's term-thumbnail nonce check.
	 *
	 * @param string      $name     Term name.
	 * @param string      $taxonomy Taxonomy.
	 * @param array|false $args     Optional. Term args.
	 * @return array|\WP_Error
	 */
	public function insert_term_with_nonce( $name, $taxonomy, $args = array() ) {
		$previous = isset( $_REQUEST['lsx_to_term_thumbnail_nonce'] ) ? $_REQUEST['lsx_to_term_thumbnail_nonce'] : null;
		$_REQUEST['lsx_to_term_thumbnail_nonce'] = wp_create_nonce( 'lsx_to_save_term_thumbnail' );
		$term = wp_insert_term( trim( $name ), $taxonomy, $args );
		if ( null === $previous ) {
			unset( $_REQUEST['lsx_to_term_thumbnail_nonce'] );
		} else {
			$_REQUEST['lsx_to_term_thumbnail_nonce'] = $previous;
		}
		return $term;
	}

	/**
	 * Sets the terms of the current post
	 *
	 * @param boolean $id
	 * @param boolean $name
	 * @param boolean $taxonomy
	 * @param boolean $parent
	 * @return int|string|false The term's ID, or false when it can't be created.
	 */
	public function set_term( $id = false, $name = false, $taxonomy = false, $parent = false ) {
		$term = \lsx\wetu_importer\classes\WPML_Compat::find_term( $name, $taxonomy );
		if ( ! isset( $term['term_id'] ) ) {
			$source = $term['source'] ?? 0;
			$args   = false !== $parent ? array( 'parent' => $parent ) : array();
			if ( $source ) {
				// The same name in two languages needs its own slug.
				$args['slug'] = sanitize_title( $name . '-' . \lsx\wetu_importer\classes\WPML_Compat::get_language() );
			}
			$term = $this->insert_term_with_nonce( $name, $taxonomy, $args );

			if ( is_wp_error( $term ) ) {
				echo wp_kses_post( $term->get_error_message() );
				return false;
			}
			\lsx\wetu_importer\classes\WPML_Compat::register_term( $term, $taxonomy, $source );
		}

		wp_set_object_terms( $id, intval( $term['term_id'] ), $taxonomy, true );

		return $term['term_id'];
	}

	/**
	 * Grab all the current accommodation posts via the lsx_wetu_id field.
	 *
	 * When several posts share a WETU ID, the published one is used, then the newest. With WPML, only posts
	 * in the language that is imported into are used.
	 *
	 * @param string $post_type Post type.
	 * @return array
	 */
	public function find_current_accommodation( $post_type = 'accommodation' ) {
		global $wpdb;
		$return = array();

		if ( ! in_array( $post_type, array( 'accommodation', 'destination', 'tour' ), true ) ) {
			return $return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$current_accommodation = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT key1.post_id,key1.meta_value
				FROM {$wpdb->postmeta} key1

				INNER JOIN  {$wpdb->posts} key2
				ON key1.post_id = key2.ID

				WHERE key1.meta_key = 'lsx_wetu_id'
				AND key2.post_type = %s
				AND key2.post_status IN ('publish','draft','pending','private','future')

				ORDER BY ( key2.post_status = 'publish' ) DESC, key1.post_id DESC
				LIMIT 0,5000",
				$post_type
			)
		);

		if ( null !== $current_accommodation && ! empty( $current_accommodation ) ) {
			foreach ( $current_accommodation as $accom ) {
				if ( isset( $return[ $accom->meta_value ] ) ) {
					continue;
				}
				$post_id = \lsx\wetu_importer\classes\WPML_Compat::get_post_in_language( $accom->post_id, $post_type );
				if ( $post_id ) {
					$return[ $accom->meta_value ] = $post_id;
				}
			}
		}

		return $return;
	}

	/**
	 * Decides the post status to use when importing into an existing or new post.
	 *
	 * A private post stays private. Draft, pending and scheduled are kept for posts that were already imported. Anything
	 * else (new posts, placeholders, trash) is published.
	 *
	 * @param int $id The post ID, or 0 for a new post.
	 * @return string
	 */
	public function get_import_post_status( $id = 0 ) {
		$id = (int) $id;
		if ( 0 >= $id ) {
			return 'publish';
		}
		$current_status = get_post_status( $id );
		// A private post is never made public by an import, imported before or not.
		if ( 'private' === $current_status ) {
			return $current_status;
		}
		if ( in_array( $current_status, array( 'draft', 'pending', 'future' ), true ) && '' !== (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) ) {
			return $current_status;
		}
		return 'publish';
	}

	/**
	 * Saves the queue to the option.
	 */
	public function save_queue() {
		if ( empty( $this->import_queue ) ) {
			return;
		}
		$queued_imports = get_option( 'lsx_wetu_importer_que', array() );
		if ( ! is_array( $queued_imports ) ) {
			$queued_imports = array();
		}
		$saved_imports         = array_values( array_unique( array_merge( $queued_imports, $this->import_queue ) ) );
		update_option( 'lsx_wetu_importer_que', $saved_imports, false );
		$this->queued_imports  = $saved_imports;
		$this->import_queue    = array();
	}

	/**
	 * Remove request URLs from an error message so an API key is never stored.
	 *
	 * @param string $message Error message.
	 * @return string
	 */
	protected function redact_message( $message ) {
		return \lsx\wetu_importer\classes\WETU_Sync_Rules::redact_message( $message );
	}

	/**
	 * Tour Operator's post connection meta keys, such as destination_to_tour.
	 *
	 * The legacy admin class only fills its list in wp-admin, so the list on
	 * the legacy class itself is read first. That way imports also work from
	 * WP-Cron, Action Scheduler and WP-CLI.
	 *
	 * @return string[]
	 */
	public function get_post_connections() {
		if ( ! function_exists( 'tour_operator' ) ) {
			return array();
		}

		$legacy = isset( tour_operator()->legacy ) ? tour_operator()->legacy : null;

		if ( isset( $legacy->connections ) && is_array( $legacy->connections ) ) {
			return $legacy->connections;
		}

		if ( isset( $legacy->admin->connections ) && is_array( $legacy->admin->connections ) ) {
			return $legacy->admin->connections;
		}

		return array();
	}

	/**
	 * Saves the room data
	 */
	public function save_custom_field( $value = false, $meta_key = '', $id = 0, $decrease = false, $unique = true ) {
		if ( false !== $value ) {
			if ( false !== $decrease ) {
				$value = intval( $value );
				$value--;
			}
			$prev = get_post_meta( $id, $meta_key, true );
			if ( false !== $id && '0' !== $id && false !== $prev ) {
				if ( true === $unique ) {
					// if its a post connection then merge the current destinations
					if ( in_array( $meta_key, $this->get_post_connections(), true ) ) {
						$this->save_merged_field( $id, $meta_key, $value, $prev );
					} else {
						update_post_meta( $id, $meta_key, $value, $prev );
					}
				} else {
					add_post_meta( $id, $meta_key, $value, $unique );
				}
			}
		}
	}

	/**
	 * Merges a connection value into an existing meta array.
	 *
	 * @param int    $post_id      Post ID.
	 * @param string $meta_key     Meta key.
	 * @param mixed  $connected_id Connected post ID.
	 * @param mixed  $prev         Previous value.
	 * @return void
	 */
	public function save_merged_field( $post_id, $meta_key, $connected_id, $prev ) {
		// No Previous Accommodation detected.
		if ( false === $prev ) {
			add_post_meta( $post_id, $meta_key, array( $connected_id ), true );
		} else {
			if ( ! is_array( $prev ) ) {
				$new = array( $prev );
			} else {
				$new = $prev;
			}
			$new[] = $connected_id;
			$new   = array_unique( $new );
			update_post_meta( $post_id, $meta_key, $new, $prev );
		}
	}
}
