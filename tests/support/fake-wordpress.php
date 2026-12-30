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
		'next_id'  => 100,
		'next_mid' => 1,
	);
	$GLOBALS['wpdb'] = new WETU_Test_WPDB();
	$GLOBALS['wetu_test_actions']   = array();
	$GLOBALS['wetu_test_http_urls'] = array();
	$GLOBALS['wetu_test_post_cache'] = array();
	$GLOBALS['wetu_test_post_types'] = array();
	$GLOBALS['wetu_test_cache_deletes'] = array();
	unset( $GLOBALS['wetu_test_http'], $GLOBALS['wetu_test_update_fails'] );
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

	/** @var string */
	public $options = 'wp_options';

	/** @var string */
	public $usermeta = 'wp_usermeta';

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
	 * Executes a prepared write query against the in-memory options table.
	 *
	 * @param string $token Token from prepare().
	 * @return int|false
	 * @throws RuntimeException When the query is not one the fake understands.
	 */
	public function query( $token ) {
		if ( isset( $this->prepared[ $token ] ) ) {
			list( $query, $args ) = $this->prepared[ $token ];
		} else {
			$query = $token;
			$args  = array();
		}

		// INSERT IGNORE INTO options (option_name, option_value, autoload) VALUES (%s, %s, %s)
		if ( false !== strpos( $query, 'INSERT IGNORE INTO' ) && false !== strpos( $query, $this->options ) ) {
			list( $option, $value ) = $args;
			if ( array_key_exists( $option, $GLOBALS['wetu_test_store']['options'] ) ) {
				return 0;
			}
			$GLOBALS['wetu_test_store']['options'][ $option ] = $value;
			return 1;
		}

		// UPDATE options SET option_value = %s WHERE option_name = %s AND option_value = %s
		if ( 0 === strpos( $query, 'UPDATE ' . $this->options . ' SET option_value' ) ) {
			list( $new, $option, $old ) = $args;
			if ( array_key_exists( $option, $GLOBALS['wetu_test_store']['options'] ) && (string) $GLOBALS['wetu_test_store']['options'][ $option ] === (string) $old ) {
				$GLOBALS['wetu_test_store']['options'][ $option ] = $new;
				return 1;
			}
			return 0;
		}

		// DELETE FROM options WHERE option_name = %s AND option_value = %s
		if ( 0 === strpos( $query, 'DELETE FROM ' . $this->options . ' WHERE option_name' ) && false !== strpos( $query, 'option_value' ) ) {
			list( $option, $value ) = $args;
			if ( array_key_exists( $option, $GLOBALS['wetu_test_store']['options'] ) && (string) $GLOBALS['wetu_test_store']['options'][ $option ] === (string) $value ) {
				unset( $GLOBALS['wetu_test_store']['options'][ $option ] );
				return 1;
			}
			return 0;
		}

		throw new RuntimeException( 'The fake $wpdb does not understand this query: ' . $query );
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

		// lsx_wetu_get_post_count() for tours: DISTINCT count of tours whose lsx_wetu_id is in the known list.
		if ( false !== strpos( $query, 'COUNT( DISTINCT p.ID )' ) && false !== strpos( $query, 'lsx_wetu_id' ) ) {
			$status     = (string) array_shift( $args );
			$wanted_ids = array_map(
				static function ( $value ) {
					return strtolower( (string) $value );
				},
				$args
			);
			$counted = array();
			foreach ( $store['postmeta'] as $row ) {
				if ( 'lsx_wetu_id' !== $row['meta_key'] || ! in_array( strtolower( (string) $row['meta_value'] ), $wanted_ids, true ) ) {
					continue;
				}
				$post = $store['posts'][ $row['post_id'] ] ?? null;
				if ( $post && 'tour' === $post['post_type'] && ( $post['post_status'] ?? 'publish' ) === $status ) {
					$counted[ $post['ID'] ] = true;
				}
			}
			return (string) count( $counted );
		}

		// get_existing_wetu_attachment(): newest attachment of this parent with this lsx_wetu_id.
		if ( false !== strpos( $query, 'INNER JOIN' ) && false !== strpos( $query, 'lsx_wetu_id' ) && false !== strpos( $query, "post_type = 'attachment'" ) ) {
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

		// is_image_being_used(): post meta (old COUNT(*) shape and newer SELECT 1/LIMIT 1 shape).
		if ( false !== strpos( $query, '`' . $this->postmeta . '`' ) && ( false !== strpos( $query, 'COUNT(*)' ) || false !== strpos( $query, 'SELECT 1' ) ) ) {
			if ( false !== strpos( $query, 'AND NOT (' ) ) {
				// Newer shape: excludes this attachment's rows and one ignored meta key on the synced post.
				list( $image_id, $post_id, $ignore_key, $value, $like_a, $like_b ) = $args;
			} else {
				// Original shape: excludes only this attachment's rows.
				list( $image_id, $value, $like_a, $like_b ) = $args;
				$post_id    = 0;
				$ignore_key = '';
			}
			$count = 0;
			foreach ( $store['postmeta'] as $row ) {
				if ( (int) $image_id === $row['post_id'] ) {
					continue;
				}
				if ( '' !== (string) $ignore_key && (int) $post_id === $row['post_id'] && (string) $ignore_key === $row['meta_key'] ) {
					continue;
				}
				if ( $value === $row['meta_value'] || wetu_test_like( $row['meta_value'], $like_a ) || wetu_test_like( $row['meta_value'], $like_b ) ) {
					$count++;
					if ( false !== strpos( $query, 'LIMIT 1' ) ) {
						return '1';
					}
				}
			}
			return false !== strpos( $query, 'LIMIT 1' ) ? null : (string) $count;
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
					if ( false !== strpos( $query, 'LIMIT 1' ) ) {
						return '1';
					}
				}
			}
			return false !== strpos( $query, 'LIMIT 1' ) ? null : (string) $count;
		}

		// is_image_being_used(): options.
		if ( false !== strpos( $query, '`' . $this->options . '`' ) && false !== strpos( $query, 'option_value' ) ) {
			list( $value, $like_a, $like_b ) = $args;
			foreach ( $store['options'] as $option_value ) {
				$option_value = (string) $option_value;
				if ( $value === $option_value || wetu_test_like( $option_value, $like_a ) || wetu_test_like( $option_value, $like_b ) ) {
					return '1';
				}
			}
			return false !== strpos( $query, 'LIMIT 1' ) ? null : '0';
		}

		// is_image_being_used(): usermeta (no fake table) — nothing matches.
		if ( false !== strpos( $query, 'usermeta' ) ) {
			return false !== strpos( $query, 'LIMIT 1' ) ? null : '0';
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
		list( $query, $args ) = $this->prepared[ $token ];
		if ( 0 === strpos( $query, 'SELECT `ID` FROM ' ) ) {
			return $this->get_posts_by_status( $args[0], $args[1] );
		}
		throw new RuntimeException( 'The fake $wpdb does not understand this query: ' . $query );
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

		public function __construct( $code = '', $message = '' ) {
			$this->code = $code;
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

if ( ! function_exists( 'wp_cache_delete' ) ) {
	/**
	 * Records a cache delete in the fake store.
	 *
	 * @param string $key   Cache key.
	 * @param string $group Cache group.
	 * @return bool
	 */
	function wp_cache_delete( $key, $group = '' ) {
		$GLOBALS['wetu_test_cache_deletes'][] = array(
			'key'   => $key,
			'group' => $group,
		);
		return true;
	}
}

if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( $value ) {
		return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
	}
}

if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $postarr ) {
		if ( ! empty( $GLOBALS['wetu_test_update_fails'] ) ) {
			return 0;
		}
		$id = (int) $postarr['ID'];
		foreach ( $postarr as $key => $value ) {
			$GLOBALS['wetu_test_store']['posts'][ $id ][ $key ] = is_string( $value ) ? stripslashes( $value ) : $value;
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
		return $post ? (object) $post : null;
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
if ( ! function_exists( 'delete_transient' ) ) {
	/**
	 * Deletes a transient from the fake options store.
	 *
	 * @param string $transient Transient name.
	 * @return bool
	 */
	function delete_transient( $transient ) {
		delete_option( '_transient_' . $transient );
		return true;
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
if ( ! function_exists( 'esc_url' ) ) {
	/**
	 * Escapes a URL for safe output.
	 *
	 * @param string $url URL to escape.
	 * @return string
	 */
	function esc_url( $url ) {
		return esc_html( $url );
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
	}
}
if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) {
		return array_merge( $defaults, $args );
	}
}
if ( ! function_exists( 'wp_timezone_string' ) ) {
	function wp_timezone_string() {
		return 'Africa/Johannesburg';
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
	/**
	 * Sanitizes a string as a plain text field.
	 *
	 * @param string $text Text to sanitize.
	 * @return string
	 */
	function sanitize_text_field( $text ) {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
	}
}
if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * Removes slashes from a string or array of strings.
	 *
	 * @param mixed $value Value to unslash.
	 * @return mixed
	 */
	function wp_unslash( $value ) {
		return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value );
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Stand-in for current_user_can() controlled by a test global.
	 *
	 * Uses $GLOBALS['wetu_test_current_user_can'] when set; defaults to true.
	 *
	 * @param string $capability Capability name.
	 * @param mixed  ...$args    Optional extra arguments.
	 * @return bool
	 */
	function current_user_can( $capability = '', ...$args ) {
		return array_key_exists( 'wetu_test_current_user_can', $GLOBALS ) ? (bool) $GLOBALS['wetu_test_current_user_can'] : true;
	}
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	/**
	 * Stand-in for get_current_user_id() controlled by a test global.
	 *
	 * Uses $GLOBALS['wetu_test_user_id'] when set; defaults to 0.
	 *
	 * @return int
	 */
	function get_current_user_id() {
		return isset( $GLOBALS['wetu_test_user_id'] ) ? (int) $GLOBALS['wetu_test_user_id'] : 0;
	}
}
