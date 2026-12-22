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
		return false;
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
