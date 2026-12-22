<?php
/**
 * Imports into the languages of a WPML site.
 *
 * Without WPML every method leaves things as they are, so the importers work as on any other site.
 * WPML's tables are only read and changed through its public hooks.
 *
 * @package LSX_WETU_Importer
 */

namespace lsx\wetu_importer\classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds, creates and links the posts and terms of each language.
 */
class WPML_Compat {

	/**
	 * The codes of the site's active languages, once they have been read.
	 *
	 * @var string[]|null
	 */
	private static $languages = null;

	/**
	 * Whether WPML is active.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}

	/**
	 * The language imports go into: WPML's current language, or the default one when the
	 * current one isn't a language of the site, such as "All languages".
	 *
	 * @return string The language code, or an empty text without WPML.
	 */
	public static function get_language() {
		if ( ! self::is_active() ) {
			return '';
		}
		$current = (string) apply_filters( 'wpml_current_language', '' );
		return in_array( $current, self::get_languages(), true ) ? $current : (string) apply_filters( 'wpml_default_language', '' );
	}

	/**
	 * The codes of the site's active languages.
	 *
	 * @return string[]
	 */
	private static function get_languages() {
		if ( null === self::$languages ) {
			self::$languages = array_map( 'strval', array_keys( (array) apply_filters( 'wpml_active_languages', array(), 'skip_missing=0' ) ) );
		}
		return self::$languages;
	}

	/**
	 * The language of a post. A post WPML has no language for counts as the default language.
	 *
	 * @param int $post_id The post ID.
	 * @return string The language code, or an empty text without WPML.
	 */
	public static function get_post_language( $post_id ) {
		if ( ! self::is_active() ) {
			return '';
		}
		$language = apply_filters(
			'wpml_element_language_code',
			null,
			array(
				'element_id'   => (int) $post_id,
				'element_type' => get_post_type( $post_id ),
			)
		);
		return $language ? (string) $language : (string) apply_filters( 'wpml_default_language', '' );
	}

	/**
	 * Runs an import in the language of the post it updates, or for a new post in the language
	 * imports go into. Everything the import looks up or creates is then in that language too.
	 *
	 * @param int|string|false $post_id The post to update, or 0 for a new one.
	 * @param callable         $import  The import.
	 * @return mixed What the import returns.
	 */
	public static function run_in_language( $post_id, callable $import ) {
		if ( ! self::is_active() ) {
			return $import();
		}

		do_action( 'wpml_switch_language', (int) $post_id > 0 ? self::get_post_language( $post_id ) : self::get_language() );
		try {
			return $import();
		} finally {
			do_action( 'wpml_switch_language', null );
		}
	}

	/**
	 * The post to use for an imported post, in the language imports go into.
	 *
	 * @param int|string $post_id   A post with the WETU ID, in any language.
	 * @param string     $post_type Its post type.
	 * @return int|string The same post, its translation, or 0 when it has none in that language.
	 */
	public static function get_post_in_language( $post_id, $post_type ) {
		if ( ! self::is_active() ) {
			return $post_id;
		}

		$language    = self::get_language();
		$translation = (int) apply_filters( 'wpml_object_id', (int) $post_id, $post_type, false, $language );
		if ( $translation === (int) $post_id ) {
			return $post_id;
		}
		if ( $translation > 0 ) {
			return in_array( get_post_status( $translation ), array( false, 'trash' ), true ) ? 0 : $translation;
		}
		return self::get_post_language( $post_id ) === $language ? $post_id : 0;
	}

	/**
	 * Translates the ID of a post or term an editor chose.
	 *
	 * @param int|string $id   The ID.
	 * @param string     $type Its post type or taxonomy.
	 * @return int|string The translation's ID, or the same ID when there is none.
	 */
	public static function translate_id( $id, $type ) {
		if ( ! self::is_active() || (int) $id <= 0 ) {
			return $id;
		}
		return (int) apply_filters( 'wpml_object_id', (int) $id, $type, true, self::get_language() );
	}

	/**
	 * Tells WPML the language of a post the importer has saved, and links it to the
	 * translations that have the same WETU ID. A link a post already has is never changed.
	 *
	 * @param int        $post_id The post ID.
	 * @param string|int $wetu_id The WETU ID.
	 * @param bool       $is_new  Whether the importer has just created the post.
	 * @return void
	 */
	public static function register_post( $post_id, $wetu_id, $is_new ) {
		if ( ! self::is_active() || is_wp_error( $post_id ) || (int) $post_id <= 0 ) {
			return;
		}

		$post_type = get_post_type( $post_id );
		if ( ! apply_filters( 'wpml_is_translated_post_type', false, $post_type ) ) {
			return;
		}

		// A translation made in WPML has no WETU ID until it is imported.
		if ( '' === (string) get_post_meta( $post_id, 'lsx_wetu_id', true ) ) {
			update_post_meta( $post_id, 'lsx_wetu_id', $wetu_id );
		}

		$others = array_filter( self::get_posts_by_wetu_id( $wetu_id, $post_type ), fn( $id ) => $id !== (int) $post_id );
		self::link( (int) $post_id, 'post_' . $post_type, $others, $is_new ? self::get_language() : self::get_post_language( $post_id ) );
	}

	/**
	 * The posts of a type with a WETU ID, in any language, oldest first.
	 *
	 * @param string|int $wetu_id   The WETU ID.
	 * @param string     $post_type The post type.
	 * @return int[]
	 */
	public static function get_posts_by_wetu_id( $wetu_id, $post_type ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An import changes the answer as it runs.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT key1.post_id FROM {$wpdb->postmeta} key1 INNER JOIN {$wpdb->posts} key2 ON key1.post_id = key2.ID WHERE key1.meta_key = 'lsx_wetu_id' AND key1.meta_value = %s AND key2.post_type = %s AND key2.post_status NOT IN ('trash','auto-draft') ORDER BY key1.post_id", $wetu_id, $post_type ) );
		return array_map( fn( $row ) => (int) $row->post_id, (array) $rows );
	}

	/**
	 * Finds the term to use for a WETU value, in the language imports go into.
	 *
	 * @param string $name     The name WETU gives.
	 * @param string $taxonomy The taxonomy.
	 * @return array|null The term_id and term_taxonomy_id as term_exists() gives them, or null when it has to be created.
	 *                    A "source" is then set when the term exists in another language.
	 */
	public static function find_term( $name, $taxonomy ) {
		$term = term_exists( $name, $taxonomy );
		if ( ! self::is_active() ) {
			return $term;
		}

		$language = self::get_language();
		if ( ! $term ) {
			// WPML hides the terms of the other languages.
			do_action( 'wpml_switch_language', 'all' );
			$term = term_exists( $name, $taxonomy );
			do_action( 'wpml_switch_language', null );
		}
		if ( ! $term ) {
			return null;
		}

		$translation = (int) apply_filters( 'wpml_object_id', (int) $term['term_id'], $taxonomy, false, $language );
		if ( $translation > 0 ) {
			return array( 'term_id' => $translation );
		}

		$details = self::get_details( $term['term_taxonomy_id'], 'tax_' . $taxonomy );
		if ( null === $details && apply_filters( 'wpml_default_language', '' ) === $language ) {
			return $term;
		}
		return array( 'source' => (int) $term['term_taxonomy_id'] );
	}

	/**
	 * Links a term the importer has created to the same term in another language.
	 *
	 * @param array  $term     The created term, as wp_insert_term() gives it.
	 * @param string $taxonomy The taxonomy.
	 * @param int    $source   The term_taxonomy_id of the term in the other language, or 0 without one.
	 * @return void
	 */
	public static function register_term( array $term, $taxonomy, $source = 0 ) {
		if ( self::is_active() && apply_filters( 'wpml_is_translated_taxonomy', false, $taxonomy ) ) {
			self::link( (int) $term['term_taxonomy_id'], 'tax_' . $taxonomy, array_filter( array( $source ) ), self::get_language() );
		}
	}

	/**
	 * Gives a post or term its language, and adds it to the translations of the first of the others that has room for it.
	 *
	 * @param int    $id       The post ID, or the term_taxonomy_id.
	 * @param string $type     WPML's element type, such as post_tour or tax_facility.
	 * @param int[]  $others   The same content in other languages.
	 * @param string $language The language code of the post or term.
	 * @return void
	 */
	private static function link( $id, $type, array $others, $language ) {
		$saved = self::get_details( $id, $type );

		// Already one of several translations, linked by WPML, an editor or an earlier import.
		if ( null !== $saved && count( self::get_translations( $saved->trid, $type ) ) > 1 ) {
			return;
		}

		foreach ( $others as $other ) {
			$details = self::get_details( $other, $type );
			if ( null === $details || isset( self::get_translations( $details->trid, $type )[ $language ] ) ) {
				continue;
			}
			self::set_details( $id, $type, $details->trid, $language, $details->source_language_code ? $details->source_language_code : $details->language_code );
			return;
		}

		if ( null === $saved || $saved->language_code !== $language ) {
			self::set_details( $id, $type, null === $saved ? false : $saved->trid, $language, null );
		}
	}

	/**
	 * What WPML knows about a post or term.
	 *
	 * @param int    $id   The post ID, or the term_taxonomy_id.
	 * @param string $type WPML's element type.
	 * @return object|null The trid, language_code and source_language_code, or null when it has no language.
	 */
	private static function get_details( $id, $type ) {
		$details = apply_filters(
			'wpml_element_language_details',
			null,
			array(
				'element_id'   => (int) $id,
				'element_type' => $type,
			)
		);
		return is_object( $details ) && ! empty( $details->trid ) ? $details : null;
	}

	/**
	 * The translations in a group, by language code.
	 *
	 * @param int|string $trid The ID of the group.
	 * @param string     $type WPML's element type.
	 * @return array
	 */
	private static function get_translations( $trid, $type ) {
		return (array) apply_filters( 'wpml_get_element_translations', array(), $trid, $type, false, true );
	}

	/**
	 * Saves the language and the translation group of a post or term.
	 *
	 * @param int         $id       The post ID, or the term_taxonomy_id.
	 * @param string      $type     WPML's element type.
	 * @param int|false   $trid     The translation group, or false for a new one.
	 * @param string      $language The language code.
	 * @param string|null $source   The original's language code, or null for an original.
	 * @return void
	 */
	private static function set_details( $id, $type, $trid, $language, $source ) {
		do_action(
			'wpml_set_element_language_details',
			array(
				'element_id'           => $id,
				'element_type'         => $type,
				'trid'                 => $trid,
				'language_code'        => $language,
				'source_language_code' => $source,
			)
		);
	}

	/**
	 * Adds the language to the address the import screen sends its requests to, so they
	 * use the language the screen was opened in.
	 *
	 * @param string $url The address.
	 * @return string
	 */
	public static function add_language_to_url( $url ) {
		return self::is_active() ? add_query_arg( 'lang', self::get_language(), $url ) : $url;
	}

	/**
	 * Prints which language the import screen imports into, and why when it isn't the one chosen in the admin bar.
	 *
	 * @return void
	 */
	public static function render_notice() {
		if ( ! self::is_active() ) {
			return;
		}

		$language = self::get_language();
		$name     = (string) apply_filters( 'wpml_translated_language_name', $language, $language );
		$fallback = (string) apply_filters( 'wpml_current_language', '' ) !== $language;

		if ( $fallback ) {
			/* translators: %s: the site's default language, such as English. */
			$message = __( 'The language chosen in the admin bar can\'t be imported into, so imports go into the site\'s default language, %s. To import into another language, choose it in the admin bar.', 'lsx-wetu-importer' );
		} else {
			/* translators: %s: a language, such as German. */
			$message = __( 'Imports go into %s, the language chosen in the admin bar.', 'lsx-wetu-importer' );
		}

		printf( '<div class="notice notice-%s inline"><p>%s</p></div>', $fallback ? 'warning' : 'info', esc_html( sprintf( $message, $name ) ) );
	}
}
