<?php
/**
 * Minimal, hermetic bootstrap for unit-testing the WETU importer image logic
 * without a full WordPress installation.
 *
 * @package LSX_WETU_Importer
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

$GLOBALS['test_fake_attachments'] = array();

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Test stub.
	}
}

if ( ! function_exists( 'wp_get_attachment_url' ) ) {
	function wp_get_attachment_url( $attachment_id ) {
		if ( isset( $GLOBALS['test_fake_attachments'][ $attachment_id ] ) ) {
			return $GLOBALS['test_fake_attachments'][ $attachment_id ];
		}
		if ( function_exists( 'get_post_type' ) && 'attachment' === get_post_type( $attachment_id ) ) {
			return 'https://example.test/uploads/' . (int) $attachment_id . '.jpg';
		}
		return false;
	}
}

if ( ! function_exists( 'attachment_url_to_postid' ) ) {
	function attachment_url_to_postid( $url ) {
		$id = array_search( $url, $GLOBALS['test_fake_attachments'], true );
		return false === $id ? 0 : $id;
	}
}

require_once __DIR__ . '/support/fake-wordpress.php';
require_once dirname( __DIR__ ) . '/classes/trait-lsx-wetu-importer-images.php';
require_once dirname( __DIR__ ) . '/classes/trait-lsx-wetu-importer-team.php';

if ( ! class_exists( 'LSX_WETU_Importer' ) ) {
	#[\AllowDynamicProperties]
	class LSX_WETU_Importer {
		use LSX_WETU_Importer_Images;
		public $api_key = false;
		use LSX_WETU_Importer_Team;

		/** @var array|false */
		public $options = false;

		/** @var array */
		public $found_attachments = array();

		/** @var int|false */
		public $featured_image = false;

		/** @var int|false */
		public $banner_image = false;

		/** @var array */
		public $gallery_meta = array();

		/** @var int|false */
		public $image_limit = false;

		/**
		 * Returns a WETU error message from a decoded response.
		 *
		 * @param mixed $data Decoded response.
		 * @return string
		 */
		public function get_wetu_error_message( $data ) {
			if ( is_array( $data ) ) {
				if ( isset( $data['error'] ) && '' !== trim( (string) $data['error'] ) ) {
					return (string) $data['error'];
				}
				if ( isset( $data[0] ) && is_array( $data[0] ) && isset( $data[0]['error'] ) && '' !== trim( (string) $data[0]['error'] ) ) {
					return (string) $data[0]['error'];
				}
			}
			return '';
		}

		/**
		 * Builds a user-facing WETU error message.
		 *
		 * @param string $reason Error reason.
		 * @return string
		 */
		public function get_wetu_error_user_message( $reason = '' ) {
			$reason = trim( (string) $reason );
			if ( '' === $reason ) {
				$reason = 'The WETU API returned an invalid response.';
			}
			return 'WETU API error: ' . $reason . '. The API key may not have access to this content.';
		}

		/**
		 * Records a WETU error in the fake store.
		 *
		 * @param string $reason Error reason.
		 * @return string
		 */
		public function report_wetu_error( $reason = '' ) {
			$message = $this->get_wetu_error_user_message( $reason );
			$GLOBALS['wetu_test_store']['last_wetu_error'] = $message;
			return $message;
		}

		/**
		 * Normalises a WETU pin response to a single record.
		 *
		 * @param mixed $data Decoded response.
		 * @return array|false
		 */
		public function normalize_wetu_pin_record( $data ) {
			if ( ! is_array( $data ) || empty( $data ) ) {
				return false;
			}
			if ( '' !== $this->get_wetu_error_message( $data ) ) {
				return false;
			}
			$record = $data;
			if ( isset( $data[0] ) && is_array( $data[0] ) ) {
				$record = $data[0];
			}
			if ( ! is_array( $record ) || empty( $record ) ) {
				return false;
			}
			if ( ! isset( $record['name'] ) && ! isset( $record['id'] ) && ! isset( $record['content'] ) && ! isset( $record['type'] ) ) {
				return false;
			}
			return $record;
		}

		/**
		 * Normalises a WETU tour response to a single record.
		 *
		 * @param mixed $data Decoded response.
		 * @return array|false
		 */
		public function normalize_wetu_tour_record( $data ) {
			if ( ! is_array( $data ) || empty( $data ) ) {
				return false;
			}
			if ( '' !== $this->get_wetu_error_message( $data ) ) {
				return false;
			}
			$record = $data;
			if ( isset( $data[0] ) && is_array( $data[0] ) && ( isset( $data[0]['name'] ) || isset( $data[0]['identifier'] ) ) ) {
				$record = $data[0];
			}
			if ( ! is_array( $record ) || empty( $record ) ) {
				return false;
			}
			if ( ! isset( $record['name'] ) && ! isset( $record['identifier'] ) && ! isset( $record['legs'] ) ) {
				return false;
			}
			return $record;
		}

		/**
		 * Minimal save_custom_field for tests (mirrors real behaviour enough for unit tests).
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
						update_post_meta( $id, $meta_key, $value, $prev );
					} else {
						add_post_meta( $id, $meta_key, $value, $unique );
					}
				}
			}
		}

		/**
		 * Inserts a term while satisfying Tour Operator's term-thumbnail nonce check.
		 *
		 * @param string      $name     Term name.
		 * @param string      $taxonomy Taxonomy.
		 * @param array|false $args     Optional. Term args.
		 * @return array|WP_Error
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
		 * Minimal set_term for tests.
		 */
		public function set_term( $id = false, $name = false, $taxonomy = false, $parent = false ) {
			$term = term_exists( $name, $taxonomy );
			if ( ! $term ) {
				$parent_arg = array();
				if ( false !== $parent ) {
					$parent_arg = array( 'parent' => $parent );
				}
				$term = $this->insert_term_with_nonce( $name, $taxonomy, $parent_arg );
				if ( is_wp_error( $term ) ) {
					return false;
				}
				wp_set_object_terms( $id, intval( $term['term_id'] ), $taxonomy, true );
			} else {
				wp_set_object_terms( $id, intval( $term['term_id'] ), $taxonomy, true );
			}
			return $term['term_id'];
		}

		/**
		 * Decides the post status to use when importing into an existing or new post.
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
			if ( in_array( $current_status, array( 'draft', 'pending', 'private', 'future' ), true ) && '' !== (string) get_post_meta( $id, 'lsx_wetu_modified_date', true ) ) {
				return $current_status;
			}
			return 'publish';
		}

		/**
		 * No-op for methods not needed in unit tests.
		 */
		public function __call( $name, $arguments ) {
			return null;
		}

		/**
		 * Copy of fixed find_current_accommodation() for tests.
		 */
		public function find_current_accommodation( $post_type = 'accommodation' ) {
			global $wpdb;
			$return = array();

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
					if ( ! isset( $return[ $accom->meta_value ] ) ) {
						$return[ $accom->meta_value ] = $accom->post_id;
					}
				}
			}

			return $return;
		}
	}
}

require_once dirname( __DIR__ ) . '/classes/class-lsx-wetu-importer-accommodation.php';
