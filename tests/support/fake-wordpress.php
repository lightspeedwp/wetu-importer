<?php
/**
 * A small in-memory stand-in for the WordPress posts, post meta, term meta and
 * options tables, plus the WordPress functions the importer code calls.
 *
 * It lets the real image import and image-usage code run without a database.
 * Call wetu_test_reset_store() in setUp() to start each test from empty tables.
 *
 * The fake $wpdb only understands the queries the importer's code sends.
 * It answers them from the in-memory tables, so the SQL's meaning is checked by
 * the tests, not only that a query was sent.
 *
 * @package LSX_WETU_Importer
 */

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 60 * MINUTE_IN_SECONDS );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 24 * HOUR_IN_SECONDS );
}
if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
	define( 'WEEK_IN_SECONDS', 7 * DAY_IN_SECONDS );
}

/**
 * Empties the fake tables and installs a fresh fake $wpdb.
 */
function wetu_test_reset_store() {
	$GLOBALS['wetu_test_store'] = array(
		'posts'         => array(),
		'postmeta'      => array(),
		'termmeta'      => array(),
		'term_taxonomy' => array(),
		'terms'         => array(),
		'object_terms'  => array(),
		'options'       => array(),
		'next_id'       => 100,
		'next_mid'      => 1,
	);
	$GLOBALS['wpdb']                = new WETU_Test_WPDB();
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
		'post_status'  => ( 'attachment' === $post_type ) ? 'inherit' : 'publish',
		'post_parent'  => (int) $post_parent,
		'post_content' => $post_content,
		'post_excerpt' => '',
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
 * Adds a term taxonomy row (for description matching).
 *
 * @param int    $term_id     Term ID.
 * @param string $taxonomy    Taxonomy.
 * @param string $description Description.
 */
function wetu_test_add_term_taxonomy( $term_id, $taxonomy, $description ) {
	$GLOBALS['wetu_test_store']['term_taxonomy'][] = array(
		'term_id'     => (int) $term_id,
		'taxonomy'    => $taxonomy,
		'description' => $description,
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
 * A fake $wpdb that answers the importer's queries from the in-memory tables.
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
	public $term_taxonomy = 'wp_term_taxonomy';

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
				if ( $post && 'attachment' === $post['post_type'] && ( 'trash' !== ( $post['post_status'] ?? '' ) ) && (int) $parent_id === $post['post_parent']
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
			$image_id   = (int) $args[0];
			$post_id    = (int) $args[1];
			$ignore_key = (string) $args[2];
			$patterns   = array_slice( $args, 3 );
			$count      = 0;
			foreach ( $store['postmeta'] as $row ) {
				if ( $image_id === $row['post_id'] ) {
					continue;
				}
				if ( $post_id === $row['post_id'] && $ignore_key === $row['meta_key'] ) {
					continue;
				}
				foreach ( $patterns as $pattern ) {
					if ( $this->pattern_matches( $row['meta_value'], $pattern ) ) {
						$count++;
						break;
					}
				}
			}
			return (string) $count;
		}

		// is_image_being_used(): term meta.
		if ( false !== strpos( $query, '`' . $this->termmeta . '`' ) ) {
			$count = 0;
			foreach ( $store['termmeta'] as $row ) {
				foreach ( $args as $pattern ) {
					if ( $this->pattern_matches( $row['meta_value'], $pattern ) ) {
						$count++;
						break;
					}
				}
			}
			return (string) $count;
		}

		// is_image_being_used(): options.
		if ( false !== strpos( $query, '`' . $this->options . '`' ) ) {
			$count = 0;
			foreach ( $store['options'] as $opt_value ) {
				$opt_value = wetu_test_db_value( $opt_value );
				foreach ( $args as $pattern ) {
					if ( $this->pattern_matches( $opt_value, $pattern ) ) {
						$count++;
						break;
					}
				}
			}
			return (string) $count;
		}

		// is_image_being_used(): term descriptions.
		if ( false !== strpos( $query, '`' . $this->term_taxonomy . '`' ) ) {
			$count = 0;
			foreach ( $store['term_taxonomy'] as $row ) {
				foreach ( $args as $pattern ) {
					if ( $this->pattern_matches( $row['description'], $pattern ) ) {
						$count++;
						break;
					}
				}
			}
			return (string) $count;
		}

		// is_image_being_used(): post excerpt.
		if ( false !== strpos( $query, '`' . $this->posts . '`' ) && false !== strpos( $query, 'post_excerpt' ) ) {
			$image_id = (int) $args[0];
			$patterns = array_slice( $args, 1 );
			$count    = 0;
			foreach ( $store['posts'] as $post ) {
				if ( $image_id === (int) $post['ID'] || 'revision' === $post['post_type'] ) {
					continue;
				}
				$excerpt = isset( $post['post_excerpt'] ) ? $post['post_excerpt'] : '';
				foreach ( $patterns as $pattern ) {
					if ( $this->pattern_matches( $excerpt, $pattern ) ) {
						$count++;
						break;
					}
				}
			}
			return (string) $count;
		}

		// is_image_being_used(): post content file/path LIKE.
		if ( false !== strpos( $query, '`' . $this->posts . '`' ) && false !== strpos( $query, 'post_content' ) && false !== strpos( $query, 'LIKE' ) ) {
			$count = 0;
			foreach ( $store['posts'] as $post ) {
				if ( 'revision' === $post['post_type'] ) {
					continue;
				}
				foreach ( $args as $like ) {
					if ( wetu_test_like( $post['post_content'], $like ) ) {
						$count++;
						break;
					}
				}
			}
			return (string) $count;
		}

		// is_image_being_used(): post content REGEXP.
		if ( false !== strpos( $query, '`' . $this->posts . '`' ) && false !== strpos( $query, 'post_content' ) ) {
			$count = 0;
			foreach ( $store['posts'] as $post ) {
				if ( 'revision' === $post['post_type'] ) {
					continue;
				}
				foreach ( $args as $pattern ) {
					if ( 1 === preg_match( '~' . $pattern . '~i', $post['post_content'] ) ) {
						$count++;
						break;
					}
				}
			}
			return (string) $count;
		}

		throw new RuntimeException( 'The fake $wpdb does not understand this query: ' . $query );
	}

	/**
	 * Matches a pattern as LIKE or REGEXP depending on shape.
	 *
	 * @param string $value   Value.
	 * @param string $pattern Pattern.
	 * @return bool
	 */
	private function pattern_matches( $value, $pattern ) {
		if ( false !== strpos( $pattern, '%' ) ) {
			return wetu_test_like( $value, $pattern );
		}
		return 1 === preg_match( '~' . $pattern . '~i', (string) $value );
	}

	/**
	 * Answers prepared queries that return a single column.
	 *
	 * @param string $token Token from prepare(), or a raw SQL string.
	 * @return array
	 */
	public function get_col( $token ) {
		if ( isset( $this->prepared[ $token ] ) ) {
			list( $query, $args ) = $this->prepared[ $token ];
		} else {
			$query = (string) $token;
			$args  = array();
		}
		$store = $GLOBALS['wetu_test_store'];

		// get_existing_wetu_attachment_ids(): attachment IDs for this parent with this lsx_wetu_id.
		if ( false !== strpos( $query, 'lsx_wetu_id' ) && false !== strpos( $query, 'attachment' ) && false !== strpos( $query, 'post_parent' ) ) {
			$parent_id = (int) ( $args[0] ?? 0 );
			$fragment  = (string) ( $args[1] ?? '' );
			$ids       = array();
			foreach ( $store['postmeta'] as $row ) {
				if ( 'lsx_wetu_id' !== $row['meta_key'] || (string) $row['meta_value'] !== $fragment || (int) $row['post_id'] <= 0 ) {
					continue;
				}
				$post = $store['posts'][ $row['post_id'] ] ?? null;
				if ( ! $post || 'attachment' !== $post['post_type'] || ( 'trash' === ( $post['post_status'] ?? '' ) ) || (int) $post['post_parent'] !== $parent_id ) {
					continue;
				}
				$ids[] = (int) $post['ID'];
			}
			rsort( $ids );
			return array_values( array_unique( $ids ) );
		}

		// tour_wetu_ref_posts_search(): post IDs whose lsx_wetu_ref matches the search term.
		if ( false !== strpos( $query, 'lsx_wetu_ref' ) && false !== strpos( $query, 'LIKE' ) ) {
			$like = (string) ( $args[0] ?? '' );
			$term = trim( $like, '%' );
			$ids  = array();
			foreach ( $store['postmeta'] as $row ) {
				if ( 'lsx_wetu_ref' !== $row['meta_key'] ) {
					continue;
				}
				if ( '' !== $term && false === strpos( (string) $row['meta_value'], $term ) ) {
					continue;
				}
				$ids[] = (int) $row['post_id'];
			}
			return array_values( array_unique( $ids ) );
		}

		// lsx_wetu_get_post_count(): post IDs of a type with a status.
		if ( 0 === strpos( $query, 'SELECT `ID` FROM ' ) ) {
			$rows = $this->get_posts_by_status( $args[0] ?? '', $args[1] ?? '' );
			return array_map(
				function ( $row ) {
					return $row->ID;
				},
				$rows
			);
		}

		throw new RuntimeException( 'The fake $wpdb does not understand this query: ' . $query );
	}
	/**
	 * Answers prepared queries that return rows.
	 *
	 * @param string $token Token from prepare(), or a raw SQL string.
	 * @return array
	 */
	public function get_results( $token ) {
		if ( isset( $this->prepared[ $token ] ) ) {
			list( $query, $args ) = $this->prepared[ $token ];
		} else {
			$query = (string) $token;
			$args  = array();
		}
		$store = $GLOBALS['wetu_test_store'];

		// lsx_wetu_get_post_count(): posts of a type with a status.
		if ( 0 === strpos( $query, 'SELECT `ID` FROM ' ) ) {
			return $this->get_posts_by_status( $args[0], $args[1] );
		}

		// WPML_Compat::get_posts_by_wetu_id().
		if ( 0 === strpos( $query, 'SELECT key1.post_id FROM ' ) ) {
			$found = array();
			foreach ( $store['postmeta'] as $row ) {
				if ( 'lsx_wetu_id' === $row['meta_key'] && (string) $args[0] === (string) $row['meta_value'] && get_post_type( $row['post_id'] ) === $args[1] && 'trash' !== get_post_status( $row['post_id'] ) ) {
					$found[] = (object) array( 'post_id' => (string) $row['post_id'] );
				}
			}
			return $found;
		}

		// find_current_accommodation()/find_current_tours(): posts with lsx_wetu_id.
		if ( false !== strpos( $query, 'lsx_wetu_id' ) && false !== strpos( $query, 'post_type' ) ) {
			$post_type = ! empty( $args ) ? (string) $args[0] : '';
			if ( '' === $post_type && preg_match( "/post_type\\s*=\\s*'([^']+)'/", $query, $m ) ) {
				$post_type = $m[1];
			}
			$statuses = preg_match( "/post_status IN \(\s*'([^)]+)'\s*\)/", $query, $list ) ? preg_split( "/'\s*,\s*'/", $list[1] ) : null;
			$rows     = array();
			foreach ( $store['postmeta'] as $row ) {
				if ( 'lsx_wetu_id' !== $row['meta_key'] ) {
					continue;
				}
				$post = $store['posts'][ $row['post_id'] ] ?? null;
				if ( ! $post || ( '' !== $post_type && $post['post_type'] !== $post_type ) ) {
					continue;
				}
				$status = $post['post_status'] ?? 'publish';
				if ( null !== $statuses && ! in_array( $status, $statuses, true ) ) {
					continue;
				}
				$rows[] = (object) array(
					'post_id'    => (string) $post['ID'],
					'meta_value' => $row['meta_value'],
					'post_title' => $post['post_title'] ?? '',
				);
			}
			usort(
				$rows,
				function ( $a, $b ) use ( $store ) {
					$ap = ( 'publish' === ( $store['posts'][ $a->post_id ]['post_status'] ?? '' ) ) ? 1 : 0;
					$bp = ( 'publish' === ( $store['posts'][ $b->post_id ]['post_status'] ?? '' ) ) ? 1 : 0;
					if ( $ap !== $bp ) {
						return $bp - $ap;
					}
					return $b->post_id - $a->post_id;
				}
			);
			return $rows;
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

		/** @var string */
		public $message;

		public function __construct( $code = '', $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}

		public function get_error_message( $code = '' ) {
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
		return $GLOBALS['wetu_test_temp_file'] ?? false;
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

if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $text ) {
		return $text;
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title ) {
		$title = strtolower( (string) $title );
		$title = preg_replace( '/[^a-z0-9]+/', '-', $title );
		return trim( $title, '-' );
	}
}

if ( ! function_exists( 'get_post_field' ) ) {
	function get_post_field( $field, $post_id ) {
		// Tests can set a stale copy of a post here, as another process's edit would leave it.
		$posts = ( $GLOBALS['wetu_test_post_cache'] ?? array() ) + $GLOBALS['wetu_test_store']['posts'];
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
	function get_post_status( $post_id = 0 ) {
		$post = $GLOBALS['wetu_test_store']['posts'][ (int) $post_id ] ?? null;
		return $post ? ( $post['post_status'] ?? 'publish' ) : false;
	}
}

if ( ! function_exists( 'post_type_exists' ) ) {
	function post_type_exists( $post_type ) {
		if ( isset( $GLOBALS['wetu_test_post_types'] ) ) {
			return in_array( $post_type, $GLOBALS['wetu_test_post_types'], true );
		}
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

if ( ! function_exists( 'wp_get_attachment_metadata' ) ) {
	function wp_get_attachment_metadata( $attachment_id ) {
		$meta = get_post_meta( $attachment_id, '_wp_attachment_metadata', true );
		return is_array( $meta ) ? $meta : array();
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

if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( $value ) {
		return is_array( $value ) ? array_map( 'wp_slash', $value ) : ( is_string( $value ) ? addslashes( $value ) : $value );
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post_id ) {
		$post = $GLOBALS['wetu_test_store']['posts'][ (int) $post_id ] ?? null;
		return $post ? new WP_Post( $post ) : null;
	}
}

if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $post = 0 ) {
		$id = is_object( $post ) ? $post->ID : $post;
		return (string) get_post_field( 'post_title', $id );
	}
}

if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $postarr, $wp_error = false ) {
		if ( $wp_error && isset( $GLOBALS['wetu_test_update_error'] ) ) {
			return $GLOBALS['wetu_test_update_error'];
		}
		if ( ! empty( $GLOBALS['wetu_test_update_fails'] ) || ! empty( $GLOBALS['wetu_test_store']['wp_update_post_return_zero'] ) ) {
			return 0;
		}
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( ! isset( $GLOBALS['wetu_test_store']['posts'][ $id ] ) ) {
			return 0;
		}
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

if ( ! function_exists( 'wp_insert_post' ) ) {
	function wp_insert_post( $postarr ) {
		$id = wetu_test_insert_post( $postarr['post_type'] ?? 'post' );
		return wp_update_post( array( 'ID' => $id ) + $postarr );
	}
}

if ( ! function_exists( 'wp_unique_post_slug' ) ) {
	function wp_unique_post_slug( $slug, $post_id = 0, $post_status = '', $post_type = '', $post_parent = 0 ) {
		return $slug;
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
			return ( $GLOBALS['wetu_test_http'] )();
		}
		if ( isset( $GLOBALS['wetu_test_http'] ) ) {
			return $GLOBALS['wetu_test_http'];
		}
		if ( isset( $GLOBALS['wetu_test_store']['remote_get_response'] ) ) {
			return $GLOBALS['wetu_test_store']['remote_get_response'];
		}
		return new WP_Error( 'http', 'No response' );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) {
		if ( is_array( $response ) && isset( $response['response']['code'] ) ) {
			return $response['response']['code'];
		}
		return 0;
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $response ) {
		if ( is_array( $response ) && isset( $response['body'] ) ) {
			return $response['body'];
		}
		return '';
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

if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = 'default' ) {
		echo esc_attr( $text );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) {
		return esc_attr( $text );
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

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		$filter = $GLOBALS['wetu_test_filters'][ $hook ] ?? null;
		return $filter ? $filter( $value, ...$args ) : $value;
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

if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ) {
		return 'nonce-' . $action;
	}
}

if ( ! function_exists( 'wp_insert_term' ) ) {
	function wp_insert_term( $name, $taxonomy, $args = array() ) {
		$GLOBALS['wetu_test_store']['last_term_nonce'] = $_REQUEST['lsx_to_term_thumbnail_nonce'] ?? null;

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
		if ( ! $append ) {
			$GLOBALS['wetu_test_store']['object_terms'][ $post_id ][ $taxonomy ] = array();
		}
		foreach ( (array) $terms as $term ) {
			$found   = term_exists( $term, $taxonomy );
			$current = $GLOBALS['wetu_test_store']['object_terms'][ $post_id ][ $taxonomy ] ?? array();
			if ( ! in_array( (int) $found['term_id'], $current, true ) ) {
				$current[] = (int) $found['term_id'];
			}
			$GLOBALS['wetu_test_store']['object_terms'][ $post_id ][ $taxonomy ] = $current;
		}
	}
}

if ( ! function_exists( 'wp_get_object_terms' ) ) {
	function wp_get_object_terms( $object_id, $taxonomy ) {
		return $GLOBALS['wetu_test_store']['object_terms'][ $object_id ][ $taxonomy ] ?? array();
	}
}

if ( ! function_exists( 'has_post_thumbnail' ) ) {
	function has_post_thumbnail( $post = 0 ) {
		return ! empty( $GLOBALS['wetu_test_store']['has_thumbnail'][ (int) $post ] );
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $maybeint ) {
		return abs( (int) $maybeint );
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

if ( ! function_exists( '_prime_post_caches' ) ) {
	function _prime_post_caches( $ids, $update_term_cache = true, $update_meta_cache = true ) {}
}

if ( ! function_exists( 'update_meta_cache' ) ) {
	function update_meta_cache( $meta_type, $object_ids ) {
		return true;
	}
}

if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = array() ) {
		$args          = is_array( $args ) ? $args : array();
		$post_type     = $args['post_type'] ?? 'post';
		$post_status   = $args['post_status'] ?? 'publish';
		$fields        = $args['fields'] ?? '';
		$meta_key      = $args['meta_key'] ?? '';
		$meta_compare  = $args['meta_compare'] ?? '';
		$meta_value    = $args['meta_value'] ?? null;
		$posts_per_page = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : -1;

		$post_types    = (array) $post_type;
		$post_statuses = (array) $post_status;
		if ( in_array( 'any', $post_statuses, true ) ) {
			$post_statuses = array();
		}

		$found = array();
		foreach ( $GLOBALS['wetu_test_store']['posts'] as $post ) {
			if ( ! in_array( $post['post_type'], $post_types, true ) ) {
				continue;
			}
			if ( ! empty( $post_statuses ) && ! in_array( $post['post_status'] ?? 'publish', $post_statuses, true ) ) {
				continue;
			}
			if ( '' !== $meta_key ) {
				$values = get_post_meta( $post['ID'], $meta_key );
				if ( 'EXISTS' === $meta_compare ) {
					if ( empty( $values ) ) {
						continue;
					}
				} elseif ( null !== $meta_value ) {
					if ( ! in_array( (string) $meta_value, array_map( 'strval', $values ), true ) ) {
						continue;
					}
				}
			}
			$found[] = $post;
			if ( -1 !== $posts_per_page && count( $found ) >= $posts_per_page ) {
				break;
			}
		}

		if ( 'ids' === $fields ) {
			return array_map(
				function ( $post ) {
					return $post['ID'];
				},
				$found
			);
		}
		return array_map(
			function ( $post ) {
				return (object) $post;
			},
			$found
		);
	}
}

if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() {
		return new DateTimeZone( wp_timezone_string() );
	}
}

if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook, $args = array() ) {
		$scheduled = $GLOBALS['wetu_test_store']['scheduled'] ?? array();
		return $scheduled[ $hook ]['timestamp'] ?? false;
	}
}

if ( ! function_exists( 'wp_schedule_event' ) ) {
	function wp_schedule_event( $timestamp, $recurrence, $hook, $args = array() ) {
		$GLOBALS['wetu_test_store']['scheduled'][ $hook ] = array(
			'timestamp'  => $timestamp,
			'recurrence' => $recurrence,
			'args'       => $args,
		);
		return true;
	}
}

if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	function wp_clear_scheduled_hook( $hook, $args = array() ) {
		unset( $GLOBALS['wetu_test_store']['scheduled'][ $hook ] );
		return 0;
	}
}

if ( ! function_exists( 'as_enqueue_async_action' ) ) {
	function as_enqueue_async_action( $hook, $args = array(), $group = '' ) {
		$GLOBALS['wetu_test_actions'][] = array(
			'timestamp' => 0,
			'hook'      => $hook,
			'args'      => $args,
			'group'     => $group,
			'async'     => true,
		);
		return count( $GLOBALS['wetu_test_actions'] );
	}
}

if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
	function as_unschedule_all_actions( $hook = '', $args = array(), $group = '' ) {
		if ( ! isset( $GLOBALS['wetu_test_actions'] ) ) {
			return;
		}
		$GLOBALS['wetu_test_actions'] = array_values(
			array_filter(
				$GLOBALS['wetu_test_actions'],
				function ( $action ) use ( $hook, $group ) {
					if ( '' !== $hook && $action['hook'] !== $hook ) {
						return true;
					}
					if ( '' !== $group && ( $action['group'] ?? '' ) !== $group ) {
						return true;
					}
					return false;
				}
			)
		);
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
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $transient, $value, $expiration = 0 ) {
		return update_option( '_transient_' . $transient, $value );
	}
}
if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() {
		return false;
	}
}
