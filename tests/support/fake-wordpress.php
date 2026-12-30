<?php
/**
 * A small in-memory stand-in for the WordPress posts, post meta, term meta and
 * options tables, plus the WordPress functions the image import code calls.
 *
 * It lets the real image import and image-usage code run without a database.
 * Call wetu_test_reset_store() in setUp() to start each test from empty tables.
 *
 * The fake $wpdb only understands the queries the importer's image code sends.
 * It answers them from the in-memory tables, so the SQL's meaning is checked by
 * the tests, not only that a query was sent.
 *
 * @package LSX_WETU_Importer
 */

/**
 * Empties the fake tables and installs a fresh fake $wpdb.
 */
function wetu_test_reset_store() {
	$GLOBALS['wetu_test_store'] = array(
		'posts'    => array(),
		'postmeta' => array(),
		'termmeta' => array(),
		'options'  => array(),
		'terms'    => array(),
		'object_terms' => array(),
		'next_id'  => 100,
		'next_mid' => 1,
	);
	$GLOBALS['wpdb'] = new WETU_Test_WPDB();
	$GLOBALS['wetu_test_actions']   = array();
	$GLOBALS['wetu_test_http_urls'] = array();
	$GLOBALS['wetu_test_post_cache'] = array();
	$GLOBALS['wetu_test_post_types'] = array();
	$GLOBALS['wetu_test_capabilities'] = array( 'import', 'manage_options' );
	unset( $GLOBALS['wetu_test_filters'], $GLOBALS['wetu_test_http'], $GLOBALS['wetu_test_update_fails'], $GLOBALS['wetu_test_update_error'] );
}

/**
 * Adds a post (or attachment) to the fake posts table.
 *
 * @param string $post_type    Post type.
 * @param int    $post_parent  Parent post ID.
 * @param string $post_content Post content.
 * @return int The new post ID.
 */
function wetu_test_insert_post( $post_type = 'post', $post_parent = 0, $post_content = '' ) {
	$id = $GLOBALS['wetu_test_store']['next_id']++;
	$GLOBALS['wetu_test_store']['posts'][ $id ] = array(
		'ID'           => $id,
		'post_type'    => $post_type,
		'post_parent'  => (int) $post_parent,
		'post_content' => $post_content,
	);
	return $id;
}

/**
 * Adds a term meta row.
 *
 * @param int    $term_id Term ID.
 * @param string $key     Meta key.
 * @param mixed  $value   Meta value.
 */
function wetu_test_add_term_meta( $term_id, $key, $value ) {
	$GLOBALS['wetu_test_store']['termmeta'][] = array(
		'term_id'    => (int) $term_id,
		'meta_key'   => $key,
		'meta_value' => wetu_test_db_value( $value ),
	);
}

/**
 * Lists the attachment IDs in the fake posts table.
 *
 * @return int[]
 */
function wetu_test_attachment_ids() {
	$ids = array();
	foreach ( $GLOBALS['wetu_test_store']['posts'] as $post ) {
		if ( 'attachment' === $post['post_type'] ) {
			$ids[] = $post['ID'];
		}
	}
	return $ids;
}

/**
 * Stores a value the way WordPress does: arrays and objects serialized, scalars as strings.
 *
 * @param mixed $value The value.
 * @return string
 */
function wetu_test_db_value( $value ) {
	return ( is_array( $value ) || is_object( $value ) ) ? serialize( $value ) : (string) $value; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Test stub.
}

/**
 * Matches a value against a SQL LIKE pattern, honouring \ escapes.
 *
 * @param string $value   The value.
 * @param string $pattern The LIKE pattern.
 * @return bool
 */
function wetu_test_like( $value, $pattern ) {
	$regex  = '';
	$length = strlen( $pattern );
	for ( $i = 0; $i < $length; $i++ ) {
		$char = $pattern[ $i ];
		if ( '\\' === $char && $i + 1 < $length ) {
			$regex .= preg_quote( $pattern[ ++$i ], '/' );
		} elseif ( '%' === $char ) {
			$regex .= '.*';
		} elseif ( '_' === $char ) {
			$regex .= '.';
		} else {
			$regex .= preg_quote( $char, '/' );
		}
	}
	return 1 === preg_match( '/^' . $regex . '$/s', (string) $value );
}

/**
 * A fake $wpdb that answers the image code's queries from the in-memory tables.
 */
class WETU_Test_WPDB {

	/** @var string */
	public $posts = 'wp_posts';

	/** @var string */
	public $postmeta = 'wp_postmeta';

	/** @var string */
	public $termmeta = 'wp_termmeta';

	/**
	 * Prepared queries, by token.
	 *
	 * @var array<string, array{0: string, 1: array}>
	 */
	private $prepared = array();

	/**
	 * Escapes LIKE wildcards, as wpdb::esc_like() does.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}

	/**
	 * Keeps the query and its arguments, and returns a token for get_var().
	 *
	 * @param string $query Query with placeholders.
	 * @param mixed  ...$args Arguments.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$token                    = 'wetu_test_query_' . count( $this->prepared );
		$this->prepared[ $token ] = array( $query, $args );
		return $token;
	}

	/**
	 * Answers a prepared query.
	 *
	 * @param string $token Token from prepare().
	 * @return string|null
	 * @throws RuntimeException When the query is not one the fake understands.
	 */
	public function get_var( $token ) {
		list( $query, $args ) = $this->prepared[ $token ];
		$store                = $GLOBALS['wetu_test_store'];

		// lsx_wetu_get_post_count(): posts of a type with a status.
		if ( false !== strpos( $query, 'COUNT(`ID`)' ) ) {
			return (string) count( $this->get_posts_by_status( $args[0], $args[1] ) );
		}

		// get_existing_wetu_attachment(): newest attachment of this parent with this lsx_wetu_id.
		if ( false !== strpos( $query, 'INNER JOIN' ) && false !== strpos( $query, 'lsx_wetu_id' ) ) {
			list( $parent_id, $fragment ) = $args;
			$found                       = null;
			foreach ( $store['postmeta'] as $row ) {
				$post = $store['posts'][ $row['post_id'] ] ?? null;
				if ( $post && 'attachment' === $post['post_type'] && (int) $parent_id === $post['post_parent']
					&& 'lsx_wetu_id' === $row['meta_key'] && (string) $fragment === $row['meta_value'] ) {
					$found = max( (int) $found, $post['ID'] );
				}
			}
			return null === $found ? null : (string) $found;
		}

		// get_post_id_by_key_value(): the first post with this lsx_wetu_id.
		if ( 0 === strpos( $query, 'SELECT post_id FROM' ) ) {
			foreach ( $store['postmeta'] as $row ) {
				if ( 'lsx_wetu_id' === $row['meta_key'] && (string) $args[0] === $row['meta_value'] ) {
					return (string) $row['post_id'];
				}
			}
			return null;
		}

		// is_image_being_used(): post meta.
		if ( false !== strpos( $query, '`' . $this->postmeta . '`' ) && false !== strpos( $query, 'COUNT(*)' ) ) {
			list( $image_id, $post_id, $ignore_key, $value, $like_a, $like_b ) = $args;
			$count = 0;
			foreach ( $store['postmeta'] as $row ) {
				if ( (int) $image_id === $row['post_id'] ) {
					continue;
				}
				if ( (int) $post_id === $row['post_id'] && (string) $ignore_key === $row['meta_key'] ) {
					continue;
				}
				if ( $value === $row['meta_value'] || wetu_test_like( $row['meta_value'], $like_a ) || wetu_test_like( $row['meta_value'], $like_b ) ) {
					$count++;
				}
			}
			return (string) $count;
		}

		// is_image_being_used(): term meta.
		if ( false !== strpos( $query, '`' . $this->termmeta . '`' ) ) {
			list( $value, $like_a, $like_b ) = $args;
			$count                           = 0;
			foreach ( $store['termmeta'] as $row ) {
				if ( $value === $row['meta_value'] || wetu_test_like( $row['meta_value'], $like_a ) || wetu_test_like( $row['meta_value'], $like_b ) ) {
					$count++;
				}
			}
			return (string) $count;
		}

		// is_image_being_used(): post content.
		if ( false !== strpos( $query, '`' . $this->posts . '`' ) && false !== strpos( $query, 'post_content' ) ) {
			$count = 0;
			foreach ( $store['posts'] as $post ) {
				if ( 'revision' === $post['post_type'] ) {
					continue;
				}
				if ( 1 === preg_match( '/' . $args[0] . '/i', $post['post_content'] ) ) {
					$count++;
				}
			}
			return (string) $count;
		}

		throw new RuntimeException( 'The fake $wpdb does not understand this query: ' . $query );
	}

	/**
	 * Answers lsx_wetu_get_post_count()'s query for the post IDs with a status.
	 *
	 * @param string $token Token from prepare().
	 * @return object[]
	 * @throws RuntimeException When the query is not one the fake understands.
	 */
	public function get_results( $token ) {
		if ( ! isset( $this->prepared[ $token ] ) ) {
			return $this->get_imported_posts( $token );
		}
		list( $query, $args ) = $this->prepared[ $token ];
		if ( 0 === strpos( $query, 'SELECT `ID` FROM ' ) ) {
			return $this->get_posts_by_status( $args[0], $args[1] );
		}
		// WPML_Compat::get_posts_by_wetu_id().
		if ( 0 === strpos( $query, 'SELECT key1.post_id FROM ' ) ) {
			$found = array();
			foreach ( $GLOBALS['wetu_test_store']['postmeta'] as $row ) {
				if ( 'lsx_wetu_id' === $row['meta_key'] && (string) $args[0] === (string) $row['meta_value'] && get_post_type( $row['post_id'] ) === $args[1] && 'trash' !== get_post_status( $row['post_id'] ) ) {
					$found[] = (object) array( 'post_id' => (string) $row['post_id'] );
				}
			}
			return $found;
		}
		throw new RuntimeException( 'The fake $wpdb does not understand this query: ' . $query );
	}

	/**
	 * Answers find_current_accommodation() and find_current_tours(): the posts of a type with an lsx_wetu_id.
	 *
	 * @param string $query Query.
	 * @return object[]
	 * @throws RuntimeException When the query is not one the fake understands.
	 */
	private function get_imported_posts( $query ) {
		if ( false === strpos( $query, "key1.meta_key = 'lsx_wetu_id'" ) || ! preg_match( "/key2\.post_type = '(\w+)'/", $query, $type ) ) {
			throw new RuntimeException( 'The fake $wpdb does not understand this query: ' . $query );
		}
		$statuses = preg_match( "/post_status IN \('([^)]+)'\)/", $query, $list ) ? explode( "','", $list[1] ) : null;
		$found    = array();
		foreach ( $GLOBALS['wetu_test_store']['postmeta'] as $row ) {
			$post = $GLOBALS['wetu_test_store']['posts'][ $row['post_id'] ] ?? null;
			if ( ! $post || 'lsx_wetu_id' !== $row['meta_key'] || $type[1] !== $post['post_type'] ) {
				continue;
			}
			if ( null !== $statuses && ! in_array( $post['post_status'] ?? 'publish', $statuses, true ) ) {
				continue;
			}
			$found[] = (object) array(
				'post_id'    => (string) $post['ID'],
				'meta_value' => $row['meta_value'],
				'post_title' => $post['post_title'] ?? '',
			);
		}
		if ( false !== strpos( $query, 'ORDER BY' ) ) {
			usort(
				$found,
				function ( $a, $b ) {
					$rank = fn( $row ) => array( 'publish' === get_post_status( $row->post_id ) ? 0 : 1, -$row->post_id );
					return $rank( $a ) <=> $rank( $b );
				}
			);
		}
		return $found;
	}

	/**
	 * The posts of a type with a status, as objects with an ID.
	 *
	 * @param string $status    Post status.
	 * @param string $post_type Post type.
	 * @return object[]
	 */
	private function get_posts_by_status( $status, $post_type ) {
		$found = array();
		foreach ( $GLOBALS['wetu_test_store']['posts'] as $post ) {
			if ( $post_type === $post['post_type'] && ( $post['post_status'] ?? 'publish' ) === $status ) {
				$found[] = (object) array( 'ID' => $post['ID'] );
			}
		}
		return $found;
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		/** @var string */
		public $code;

		/** @var string */
		private $message;

		public function __construct( $code = '', $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}

		public function get_error_message() {
			return $this->message;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'wp_tempnam' ) ) {
	function wp_tempnam( $filename = '', $dir = '' ) {
		return $GLOBALS['wetu_test_temp_file'];
	}
}

if ( ! function_exists( 'wp_delete_file' ) ) {
	function wp_delete_file( $file ) {
		$GLOBALS['wetu_test_deleted_files'][] = $file;
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( (string) $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Test stub.
	}
}

if ( ! function_exists( 'get_post_field' ) ) {
	function get_post_field( $field, $post_id ) {
		// Tests can set a stale copy of a post here, as another process's edit would leave it.
		$posts = $GLOBALS['wetu_test_post_cache'] + $GLOBALS['wetu_test_store']['posts'];
		return isset( $posts[ $post_id ][ $field ] ) ? $posts[ $post_id ][ $field ] : '';
	}
}

if ( ! function_exists( 'clean_post_cache' ) ) {
	function clean_post_cache( $post_id ) {
		unset( $GLOBALS['wetu_test_post_cache'][ $post_id ] );
	}
}

if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( $post_id ) {
		$post = $GLOBALS['wetu_test_store']['posts'][ (int) $post_id ] ?? null;
		return $post ? $post['post_type'] : false;
	}
}

if ( ! function_exists( 'get_post_status' ) ) {
	function get_post_status( $post_id ) {
		$post = $GLOBALS['wetu_test_store']['posts'][ (int) $post_id ] ?? null;
		return $post ? ( $post['post_status'] ?? 'publish' ) : false;
	}
}

if ( ! function_exists( 'post_type_exists' ) ) {
	function post_type_exists( $post_type ) {
		// Tests list the registered post types in $GLOBALS['wetu_test_post_types'].
		return in_array( $post_type, $GLOBALS['wetu_test_post_types'], true );
	}
}

if ( ! function_exists( 'wp_get_post_parent_id' ) ) {
	function wp_get_post_parent_id( $post_id ) {
		$post = $GLOBALS['wetu_test_store']['posts'][ (int) $post_id ] ?? null;
		return $post ? $post['post_parent'] : false;
	}
}

if ( ! function_exists( 'wp_get_attachment_image_src' ) ) {
	function wp_get_attachment_image_src( $attachment_id, $size = 'thumbnail' ) {
		if ( ! is_numeric( $attachment_id ) || 'attachment' !== get_post_type( $attachment_id ) ) {
			return false;
		}
		return array( 'https://example.test/uploads/' . (int) $attachment_id . '.jpg', 1024, 768, false );
	}
}

if ( ! function_exists( 'wp_delete_attachment' ) ) {
	function wp_delete_attachment( $post_id, $force_delete = false ) {
		$post_id = (int) $post_id;
		if ( ! isset( $GLOBALS['wetu_test_store']['posts'][ $post_id ] ) ) {
			return false;
		}
		unset( $GLOBALS['wetu_test_store']['posts'][ $post_id ] );
		$GLOBALS['wetu_test_store']['postmeta'] = array_values(
			array_filter(
				$GLOBALS['wetu_test_store']['postmeta'],
				function ( $row ) use ( $post_id ) {
					return $row['post_id'] !== $post_id;
				}
			)
		);
		return true;
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $post_id, $key = '', $single = false ) {
		if ( ! (int) $post_id ) {
			return false;
		}
		$values = array();
		foreach ( $GLOBALS['wetu_test_store']['postmeta'] as $row ) {
			if ( (int) $post_id === $row['post_id'] && $key === $row['meta_key'] ) {
				$value    = @unserialize( $row['meta_value'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Test stub.
				$values[] = ( false === $value && 'b:0;' !== $row['meta_value'] ) ? $row['meta_value'] : $value;
			}
		}
		if ( $single ) {
			return $values ? $values[0] : '';
		}
		return $values;
	}
}

if ( ! function_exists( 'add_post_meta' ) ) {
	function add_post_meta( $post_id, $key, $value, $unique = false ) {
		if ( $unique && array() !== get_post_meta( $post_id, $key ) ) {
			return false;
		}
		$meta_id                                  = $GLOBALS['wetu_test_store']['next_mid']++;
		$GLOBALS['wetu_test_store']['postmeta'][] = array(
			'meta_id'    => $meta_id,
			'post_id'    => (int) $post_id,
			'meta_key'   => $key,
			'meta_value' => wetu_test_db_value( $value ),
		);
		return $meta_id;
	}
}

if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $post_id, $key, $value = '' ) {
		$before                                 = count( $GLOBALS['wetu_test_store']['postmeta'] );
		$GLOBALS['wetu_test_store']['postmeta'] = array_values(
			array_filter(
				$GLOBALS['wetu_test_store']['postmeta'],
				function ( $row ) use ( $post_id, $key, $value ) {
					$matches = (int) $post_id === $row['post_id'] && $key === $row['meta_key'];
					if ( $matches && '' !== $value ) {
						$matches = wetu_test_db_value( $value ) === $row['meta_value'];
					}
					return ! $matches;
				}
			)
		);
		return count( $GLOBALS['wetu_test_store']['postmeta'] ) < $before;
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $post_id, $key, $value, $prev_value = '' ) {
		delete_post_meta( $post_id, $key );
		return add_post_meta( $post_id, $key, $value );
	}
}

if ( ! function_exists( 'add_option' ) ) {
	function add_option( $option, $value = '', $deprecated = '', $autoload = null ) {
		if ( array_key_exists( $option, $GLOBALS['wetu_test_store']['options'] ) ) {
			return false;
		}
		$GLOBALS['wetu_test_store']['options'][ $option ] = $value;
		return true;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['wetu_test_store']['options'][ $option ] ?? $default_value;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $option ) {
		unset( $GLOBALS['wetu_test_store']['options'][ $option ] );
		return true;
	}
}

if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( $value ) {
		return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
	}
}

if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $postarr, $wp_error = false ) {
		if ( $wp_error && isset( $GLOBALS['wetu_test_update_error'] ) ) {
			return $GLOBALS['wetu_test_update_error'];
		}
		if ( ! empty( $GLOBALS['wetu_test_update_fails'] ) ) {
			return 0;
		}
		$id  = (int) $postarr['ID'];
		$old = $GLOBALS['wetu_test_store']['posts'][ $id ]['post_status'] ?? 'new';
		foreach ( $postarr as $key => $value ) {
			$GLOBALS['wetu_test_store']['posts'][ $id ][ $key ] = is_string( $value ) ? stripslashes( $value ) : $value;
		}
		if ( isset( $GLOBALS['wetu_test_action_callbacks']['transition_post_status'] ) ) {
			do_action( 'transition_post_status', get_post_status( $id ), $old, get_post( $id ) );
		}
		return $id;
	}
}

/*
 * HTTP: tests set $GLOBALS['wetu_test_http'] to the response wp_remote_get()
 * returns (or a closure that returns it), and read the URLs it was called with from $GLOBALS['wetu_test_http_urls'].
 */
if ( ! function_exists( 'wp_remote_get' ) ) {
	function wp_remote_get( $url, $args = array() ) {
		$GLOBALS['wetu_test_http_urls'][] = $url;
		if ( isset( $GLOBALS['wetu_test_http'] ) && $GLOBALS['wetu_test_http'] instanceof Closure ) {
			return $GLOBALS['wetu_test_http']();
		}
		return isset( $GLOBALS['wetu_test_http'] ) ? $GLOBALS['wetu_test_http'] : new WP_Error( 'http', 'No response' );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) {
		return is_array( $response ) && isset( $response['response']['code'] ) ? $response['response']['code'] : '';
	}
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $response ) {
		return is_array( $response ) && isset( $response['body'] ) ? $response['body'] : '';
	}
}

/*
 * Action Scheduler: scheduled jobs are kept in $GLOBALS['wetu_test_actions'].
 */
if ( ! function_exists( 'as_schedule_single_action' ) ) {
	function as_schedule_single_action( $timestamp, $hook, $args = array(), $group = '' ) {
		$GLOBALS['wetu_test_actions'][] = compact( 'timestamp', 'hook', 'args', 'group' );
		return count( $GLOBALS['wetu_test_actions'] );
	}
}
if ( ! function_exists( 'as_has_scheduled_action' ) ) {
	function as_has_scheduled_action( $hook, $args = null, $group = '' ) {
		foreach ( isset( $GLOBALS['wetu_test_actions'] ) ? $GLOBALS['wetu_test_actions'] : array() as $action ) {
			if ( $action['hook'] === $hook && ( null === $args || $action['args'] === $args ) && ( '' === $group || $action['group'] === $group ) ) {
				return true;
			}
		}
		return false;
	}
}

/*
 * Posts, slugs and options, for import_row() and the importer screens.
 */
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post_id ) {
		$post = $GLOBALS['wetu_test_store']['posts'][ (int) $post_id ] ?? null;
		return $post ? new WP_Post( $post ) : null;
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	// Only what WETU_Automation::get_site_tours() asks for: post IDs by type, status and meta key.
	function get_posts( $args ) {
		$ids = array();
		foreach ( $GLOBALS['wetu_test_store']['posts'] as $id => $post ) {
			if ( $args['post_type'] === $post['post_type'] && in_array( $post['post_status'], $args['post_status'], true ) && array() !== get_post_meta( $id, $args['meta_key'] ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}
}
if ( ! function_exists( 'update_meta_cache' ) ) {
	function update_meta_cache( $meta_type, $object_ids ) {
		return array();
	}
}
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $post_id ) {
		return (string) get_post_field( 'post_title', $post_id );
	}
}
if ( ! function_exists( 'wp_insert_post' ) ) {
	function wp_insert_post( $postarr ) {
		$id = wetu_test_insert_post( $postarr['post_type'] );
		return wp_update_post( array( 'ID' => $id ) + $postarr );
	}
}
if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title ) {
		return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $title ) ), '-' );
	}
}
if ( ! function_exists( 'wp_unique_post_slug' ) ) {
	function wp_unique_post_slug( $slug, $post_id, $post_status, $post_type, $post_parent ) {
		return $slug;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $option, $value, $autoload = null ) {
		$GLOBALS['wetu_test_store']['options'][ $option ] = $value;
		return true;
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $transient ) {
		return get_option( '_transient_' . $transient, false );
	}
}

/*
 * Output, translation and form helpers, for the importer screens. Translations
 * return the original text.
 */
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8', false );
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return esc_html( $text );
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return esc_html( $text );
	}
}
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = 'default' ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) {
		return esc_attr( $text );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = 'default' ) {
		echo esc_attr( $text );
	}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $text ) {
		return $text;
	}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook, ...$args ) {
		$GLOBALS['wetu_test_done_actions'][] = $hook;
		if ( isset( $GLOBALS['wetu_test_action_callbacks'][ $hook ] ) ) {
			$GLOBALS['wetu_test_action_callbacks'][ $hook ]( ...$args );
		}
	}
}
if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) {
		return array_merge( $defaults, is_array( $args ) ? $args : array() );
	}
}
if ( ! function_exists( 'wp_timezone_string' ) ) {
	function wp_timezone_string() {
		return 'Africa/Johannesburg';
	}
}
if ( ! function_exists( 'tag_escape' ) ) {
	function tag_escape( $tag_name ) {
		return strtolower( preg_replace( '/[^a-zA-Z0-9-_:]/', '', $tag_name ) );
	}
}

if ( ! function_exists( 'checked' ) ) {
	function checked( $checked, $current = true, $display = true ) {
		$result = (string) $checked === (string) $current ? " checked='checked'" : '';
		if ( $display ) {
			echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test stub.
		}
		return $result;
	}
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, $display = true ) {
		$result = (string) $selected === (string) $current ? " selected='selected'" : '';
		if ( $display ) {
			echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test stub.
		}
		return $result;
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action, $name ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="nonce-' . esc_attr( $action ) . '" />';
	}
}
if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action ) {
		return 'nonce-' . $action === $nonce ? 1 : false;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $text ) {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
	}
}

/*
 * Users and stopped requests: tests list what the user may do in
 * $GLOBALS['wetu_test_capabilities'], and catch WETU_Test_Died, whose code is
 * the HTTP status.
 */
class WETU_Test_Died extends Exception {}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) {
		return in_array( $capability, $GLOBALS['wetu_test_capabilities'], true );
	}
}
if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( $message = '', $title = '', $args = array() ) {
		throw new WETU_Test_Died( (string) $message, $args['response'] ?? 500 );
	}
}
if ( ! function_exists( 'check_ajax_referer' ) ) {
	function check_ajax_referer( $action, $query_arg = false ) {
		if ( ! wp_verify_nonce( $_REQUEST[ $query_arg ] ?? '', $action ) ) {
			wp_die( '-1', '', array( 'response' => 403 ) );
		}
		return 1;
	}
}

/*
 * Queries, terms and the rest of what a full import calls. Terms and their
 * posts are kept in the store, under 'terms' and 'object_terms'.
 */
#[AllowDynamicProperties]
class WP_Post {
	public function __construct( array $fields ) {
		foreach ( $fields + array( 'post_content' => '', 'post_title' => '' ) as $name => $value ) {
			$this->$name = $value;
		}
	}
}

class WP_Query {
	/** @var array */
	public $posts = array();

	public function __construct( array $args ) {
		foreach ( $GLOBALS['wetu_test_store']['posts'] as $post ) {
			if ( $args['post_type'] === $post['post_type'] && ( ! isset( $args['post_parent'] ) || (int) $args['post_parent'] === (int) $post['post_parent'] ) ) {
				$this->posts[] = 'ids' === ( $args['fields'] ?? '' ) ? $post['ID'] : get_post( $post['ID'] );
			}
		}
	}

	public function have_posts() {
		return ! empty( $this->posts );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		$filter = $GLOBALS['wetu_test_filters'][ $hook ] ?? null;
		return $filter ? $filter( $value, ...$args ) : $value;
	}
}
if ( ! function_exists( 'term_exists' ) ) {
	function term_exists( $term, $taxonomy = '' ) {
		foreach ( $GLOBALS['wetu_test_store']['terms'] as $id => $row ) {
			if ( $taxonomy === $row['taxonomy'] && ( $term === $id || sanitize_title( $term ) === $row['slug'] ) ) {
				return array( 'term_id' => (string) $id, 'term_taxonomy_id' => (string) $id );
			}
		}
		return null;
	}
}
if ( ! function_exists( 'wp_insert_term' ) ) {
	function wp_insert_term( $name, $taxonomy, $args = array() ) {
		$id = $GLOBALS['wetu_test_store']['next_id']++;
		$GLOBALS['wetu_test_store']['terms'][ $id ] = array(
			'name'     => $name,
			'slug'     => $args['slug'] ?? sanitize_title( $name ),
			'taxonomy' => $taxonomy,
			'parent'   => (int) ( $args['parent'] ?? 0 ),
		);
		return array( 'term_id' => $id, 'term_taxonomy_id' => $id );
	}
}
if ( ! function_exists( 'wp_set_object_terms' ) ) {
	function wp_set_object_terms( $post_id, $terms, $taxonomy, $append = false ) {
		foreach ( (array) $terms as $term ) {
			$found = term_exists( $term, $taxonomy );
			$current = $GLOBALS['wetu_test_store']['object_terms'][ $post_id ][ $taxonomy ] ?? array();
			if ( ! in_array( (int) $found['term_id'], $current, true ) ) {
				$current[] = (int) $found['term_id'];
			}
			$GLOBALS['wetu_test_store']['object_terms'][ $post_id ][ $taxonomy ] = $current;
		}
	}
}
if ( ! function_exists( 'get_terms' ) ) {
	function get_terms( $args ) {
		$found = array();
		foreach ( $GLOBALS['wetu_test_store']['terms'] as $id => $row ) {
			if ( $args['taxonomy'] === $row['taxonomy'] ) {
				$found[] = (object) ( array( 'term_id' => $id ) + $row );
			}
		}
		return $found;
	}
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post_id ) {
		return 'https://example.test/?p=' . (int) $post_id;
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return esc_attr( $url );
	}
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value );
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $transient, $value, $expiration = 0 ) {
		return update_option( '_transient_' . $transient, $value );
	}
}
