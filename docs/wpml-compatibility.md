# WPML Compatibility

The importer works with the [WPML](https://wpml.org/) Multilingual CMS plugin. It was tested with WPML 5.0.1. Without WPML, nothing changes.

## Importing a second language

1. In WPML, set up the site's languages. Tour Operator's `wpml-config.xml` already makes its post types and taxonomies translatable.
2. Import the tour, accommodation or destination in the first language.
3. Choose the second language in the admin bar and open the import screen again. The message at the top says which language imports go into.
4. Search for the same item and import it.

Each language has one post for each WETU item, linked as translations of each other. Importing an item again updates the post in its own language, whichever language the admin bar shows.

**The importer doesn't translate text.** WETU sends the same text for both imports unless you ask for another language. To do that, return a WETU language from the `lsx_wetu_language` filter, or edit the translated post and untick its text boxes when importing it again.

## What is covered

| Content | What happens |
| --- | --- |
| Tours, accommodation and destinations | Linked, including the ones a tour import creates. |
| Connections between them | A post is only connected to posts in its own language. |
| Travel styles, facilities, accommodation types and continents | An existing translation is used, whatever its name. If there is none, a term with the same name is added in the new language and linked, ready to translate. |
| Accommodation brands and team members | The translation of the one you tick is used, if there is one. The importer doesn't create these. |
| Automatic sync and `wp wetu sync` | Existing posts are updated in their own language. New tours go into the default language. |

**TO Reviews and TO Specials aren't covered**, because the importer doesn't import them.

## Limits

- **All languages:** when the admin bar shows "All languages", or a language that isn't active, imports go into the default language and the import screen says so.
- **Translations in the trash:** WPML keeps the place of a trashed translation, so a new import in that language can't be linked. Restore it or delete it permanently first.
- **Posts from before WPML:** a post without a language counts as the default language. Its next import gives it that language.

## For developers

All WPML code is in `classes/class-wpml-compat.php` (`lsx\wetu_importer\classes\WPML_Compat`), and only uses WPML's public hooks. Each method returns early when WPML isn't active.

- `run_in_language( $post_id, $callable )` runs an import in the post's language, or the chosen language for a new post, and always switches back.
- `get_post_in_language( $post_id, $post_type )` keeps lookups by WETU ID to the current language.
- `register_post( $post_id, $wetu_id, $is_new )` sets a post's language and links it to the posts with the same WETU ID.
- `find_term()` and `register_term()` do the same for terms.

Tests are in `tests/Test_WPML_Import.php`, using a stand-in for WPML's hooks in `tests/support/fake-wpml.php`.
