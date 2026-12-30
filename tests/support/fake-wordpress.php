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
		'posts'         => array(),
		'postmeta'      => array(),
		'termmeta'      => array(),
		'term_taxonomy' => array(),
		'terms'         => array(),
		'object_terms'  => array(),
		'options'       => array(),
		'next_id'       => 100,
		'next_mid'      => 1,
		'next_term_id'  => 1,
	);
	$GLOBALS['wpdb'] = new WETU_Test_WPDB();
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
	 * @throws RuntimeException When the query is not one the fake understands.
	 */
	public function get_var( $token ) {
		list( $query, $args ) = $this->prepared[ $token ];
		$store                = $GLOBALS['wetu_test_store'];

		// get_existing_wetu_attachment(): newest attachment of this parent with this lsx_wetu_id.
		if ( false !== strpos( $query, 'INNER JOIN' ) && false !== strpos( $query, 'lsx_wetu_id' ) && false !== strpos( $query, 'LIMIT 1' ) ) {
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
	 * Answers queries that return columns.
	 *
	 * @param string $token Token from prepare().
	 * @return array
	 */
	public function get_col( $token ) {
		list( $query, $args ) = $this->prepared[ $token ];
		$store                = $GLOBALS['wetu_test_store'];

		// get_existing_wetu_attachment_ids(): attachment IDs for this parent+fragment.
		if ( false !== strpos( $query, 'INNER JOIN' ) && false !== strpos( $query, 'lsx_wetu_id' ) ) {
			list( $parent_id, $fragment ) = $args;
			$found                       = array();
			foreach ( $store['postmeta'] as $row ) {
				$post = $store['posts'][ $row['post_id'] ] ?? null;
				if ( $post && 'attachment' === $post['post_type'] && ( 'trash' !== ( $post['post_status'] ?? '' ) ) && (int) $parent_id === $post['post_parent']
					&& 'lsx_wetu_id' === $row['meta_key'] && (string) $fragment === $row['meta_value'] ) {
					$found[] = (int) $post['ID'];
				}
			}
			rsort( $found );
			return array_values( array_unique( $found ) );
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

		// find_current_accommodation()/find_current_tours(): posts with lsx_wetu_id.
		if ( false !== strpos( $query, 'lsx_wetu_id' ) && false !== strpos( $query, 'post_type' ) ) {
			$post_type = ! empty( $args ) ? (string) $args[0] : '';
			if ( '' === $post_type && preg_match( "/post_type\\s*=\\s*'([^']+)'/", $query, $m ) ) {
				$post_type = $m[1];
			}
			$has_status_filter = false !== strpos( $query, 'post_status' ) && false !== strpos( $query, 'IN' );
			$rows              = array();
			foreach ( $store['postmeta'] as $row ) {
				if ( 'lsx_wetu_id' !== $row['meta_key'] ) {
					continue;
				}
				$post = $store['posts'][ $row['post_id'] ] ?? null;
				if ( ! $post || ( '' !== $post_type && $post['post_type'] !== $post_type ) ) {
					continue;
				}
				$status = $post['post_status'] ?? 'publish';
				if ( $has_status_filter && false === strpos( $query, "'" . $status . "'" ) ) {
					continue;
				}
				$rows[] = (object) array(
					'post_id'    => $post['ID'],
					'meta_value' => $row['meta_value'],
					'post_title' => $post['post_title'] ?? '',
				);
			}
			// Mimic ORDER BY (post_status = 'publish') DESC, post_id DESC when present.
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

if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( $post_id ) {
		$post = $GLOBALS['wetu_test_store']['posts'][ (int) $post_id ] ?? null;
		return $post ? $post['post_type'] : false;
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

if ( ! function_exists( 'wp_get_attachment_url' ) ) {
	function wp_get_attachment_url( $attachment_id ) {
		if ( ! is_numeric( $attachment_id ) || 'attachment' !== get_post_type( $attachment_id ) ) {
			return false;
		}
		return 'https://example.test/uploads/' . (int) $attachment_id . '.jpg';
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

if ( ! function_exists( 'term_exists' ) ) {
	function term_exists( $term = null, $taxonomy = '', $parent = null ) {
		foreach ( $GLOBALS['wetu_test_store']['terms'] ?? array() as $stored ) {
			if ( $stored['taxonomy'] === $taxonomy && ( $stored['name'] === $term || $stored['slug'] === $term ) ) {
				return array( 'term_id' => $stored['term_id'], 'term_taxonomy_id' => $stored['term_id'] );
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
	function wp_insert_term( $term, $taxonomy, $args = array() ) {
		$GLOBALS['wetu_test_store']['last_term_nonce'] = $_REQUEST['lsx_to_term_thumbnail_nonce'] ?? null;
		$id = $GLOBALS['wetu_test_store']['next_term_id'] ?? 1;
		$GLOBALS['wetu_test_store']['next_term_id'] = $id + 1;
		$GLOBALS['wetu_test_store']['terms'][]     = array(
			'term_id'  => $id,
			'name'     => $term,
			'slug'     => sanitize_title( $term ),
			'taxonomy' => $taxonomy,
		);
		return array( 'term_id' => $id, 'term_taxonomy_id' => $id );
	}
}

if ( ! function_exists( 'wp_set_object_terms' ) ) {
	function wp_set_object_terms( $object_id, $terms, $taxonomy, $append = false ) {
		$key = $object_id . ':' . $taxonomy;
		if ( ! $append ) {
			$GLOBALS['wetu_test_store']['object_terms'][ $key ] = array();
		}
		$GLOBALS['wetu_test_store']['object_terms'][ $key ][] = $terms;
		return array();
	}
}

if ( ! function_exists( 'wp_get_object_terms' ) ) {
	function wp_get_object_terms( $object_id, $taxonomy ) {
		$key = $object_id . ':' . $taxonomy;
		return $GLOBALS['wetu_test_store']['object_terms'][ $key ] ?? array();
	}
}

if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) {
		return array_merge( $defaults, $args );
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post_id ) {
		$post = $GLOBALS['wetu_test_store']['posts'][ (int) $post_id ] ?? null;
		return $post ? (object) $post : null;
	}
}

if ( ! function_exists( 'get_post_status' ) ) {
	function get_post_status( $post_id = 0 ) {
		$post = $GLOBALS['wetu_test_store']['posts'][ (int) $post_id ] ?? null;
		return $post ? ( $post['post_status'] ?? 'publish' ) : false;
	}
}

if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $postarr ) {
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( ! empty( $GLOBALS['wetu_test_store']['wp_update_post_return_zero'] ) ) {
			return 0;
		}
		if ( ! isset( $GLOBALS['wetu_test_store']['posts'][ $id ] ) ) {
			return 0;
		}
		$GLOBALS['wetu_test_store']['posts'][ $id ] = array_merge( $GLOBALS['wetu_test_store']['posts'][ $id ], $postarr );
		return $id;
	}
}

if ( ! function_exists( 'wp_insert_post' ) ) {
	function wp_insert_post( $postarr ) {
		$id = wetu_test_insert_post( $postarr['post_type'] ?? 'post' );
		$GLOBALS['wetu_test_store']['posts'][ $id ] = array_merge( $GLOBALS['wetu_test_store']['posts'][ $id ], $postarr );
		$GLOBALS['wetu_test_store']['posts'][ $id ]['ID'] = $id;
		return $id;
	}
}

if ( ! function_exists( 'wp_unique_post_slug' ) ) {
	function wp_unique_post_slug( $slug ) {
		return $slug;
	}
}

if ( ! function_exists( 'post_type_exists' ) ) {
	function post_type_exists( $post_type ) {
		return false;
	}
}

if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $post = 0 ) {
		$id   = is_object( $post ) ? $post->ID : $post;
		$post = $GLOBALS['wetu_test_store']['posts'][ (int) $id ] ?? null;
		return $post ? ( $post['post_title'] ?? '' ) : '';
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook_name, $value, ...$args ) {
		return $value;
	}
}

if ( ! function_exists( 'wp_remote_get' ) ) {
	function wp_remote_get( $url, $args = array() ) {
		return $GLOBALS['wetu_test_store']['remote_get_response'] ?? new WP_Error( 'no_stub', 'No stubbed response' );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) {
		return $response['response']['code'] ?? 0;
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $response ) {
		return $response['body'] ?? '';
	}
}

if ( ! function_exists( 'has_post_thumbnail' ) ) {
	function has_post_thumbnail( $post = 0 ) {
		return ! empty( $GLOBALS['wetu_test_store']['has_thumbnail'][ (int) $post ] );
	}
}

if ( ! function_exists( 'lsx_wetu_get_options' ) ) {
	function lsx_wetu_get_options() {
		return $GLOBALS['wetu_test_store']['wetu_options'] ?? array();
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}
