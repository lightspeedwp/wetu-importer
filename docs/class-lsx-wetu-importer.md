# `LSX_WETU_Importer`

**File:** `classes/class-lsx-wetu-importer.php`
**Extends:** none (base/bootstrap class; not abstract)

## Overall responsibility

`LSX_WETU_Importer` is the main bootstrap and shared base class for the plugin. It is instantiated as a global singleton in the main plugin file, `lsx-importer-for-wetu.php` (`$lsx_wetu_importer = LSX_WETU_Importer::get_instance();`), and it:

- Loads plugin options/settings and the API key.
- Registers the WordPress admin hooks that render the importer screen under **Tools → Import**.
- Requires and wires up the other importer classes (`LSX_WETU_Importer_Welcome`, `LSX_WETU_Importer_Accommodation`, `LSX_WETU_Importer_Destination`, `LSX_WETU_Importer_Tours`, `LSX_WETU_Importer_Settings`, `WETU_Automation`, `WETU_Sync_Rules`, `WETU_Placeholder_Titles`, optionally `LSX_WETU_Importer_Post_Columns`, `WETU_CLI` under WP-CLI and `WETU_Sync_Status` in admin), and selects which one (`$current_importer`) handles the current request based on the `tab` query var. It also uses the `LSX_WETU_Importer_Images` trait.
- Acts as a **shared base/utility class**: the tab-specific classes (`Accommodation`, `Destination`, `Tours`) extend it directly to reuse its helper methods (`save_custom_field`, `attach_image`, `set_map_data`, `set_destination`, `set_country`, `queue_item`, etc.).
- Proxies AJAX requests (`process_ajax_search`, `process_ajax_import`) to whichever `$current_importer` is active.
- Handles all Wetu REST API communication for destination/country auto-creation (`wp_remote_get` calls to `https://wetu.com/API/Pins/...`), image sideloading from Wetu's `ImageHandler` CDN, and gallery/featured-image/banner-image management.
- Maintains an import queue system (`lsx_wetu_importer_que` option) so that importing a tour automatically queues its related accommodation/destinations for subsequent sync.

## Constants

None defined in this file (relies on externally-defined constants: `LSX_WETU_IMPORTER_PATH`, `LSX_WETU_IMPORTER_URL`, `LSX_WETU_IMPORTER_VER`, `LSX_WETU_IMPORTER_CORE`, `WETU_API_KEY`).

## Properties

| Property | Visibility | Static | Type / Default | Description |
|---|---|---|---|---|
| `$instance` | protected | static | `object\|null`, default `null` | Holds the singleton instance of the class. |
| `$plugin_slug` | public | no | `string`, default `'lsx-wetu-importer'` | Slug used for the importer registration and asset enqueue checks. |
| `$tab_slug` | public | no | `string`, default `'default'` | Current active tab (`accommodation`, `destination`, `tour`, `settings`, or `default`), derived from `$_GET['tab']`/`$_POST['type']`. |
| `$options` | public | no | `array\|false`, default `false` | Plugin options retrieved via `lsx_wetu_get_options()`. |
| `$api_key` | public | no | `string\|false`, default `false` | The Wetu API key, sourced from the `WETU_API_KEY` constant or plugin options. |
| `$post_types` | public | no | `array`, default `array()` | The post types the importer supports (`accommodation`, `destination`, `tour`). |
| `$found_attachments` | public | no | `array`, default `array()` | Cache of already-attached image attachment IDs keyed to filenames, used to avoid re-downloading duplicate images. |
| `$gallery_meta` | public | no | `array`, default `array()` | Maps attachment ID → image URL for the gallery custom field. |
| `$image_limit` | public | no | `int\|false`, default `false` | Maximum number of gallery images to import, from plugin options. |
| `$featured_image` | public | no | `int\|false`, default `false` | Attachment ID set as the featured image for the current import. |
| `$banner_image` | public | no | `int\|false`, default `false` | Attachment ID set as the banner image for the current import. |
| `$current_importer` | public | no | `object\|false`, default `false` | Instance of the currently active tab-specific importer class. |
| `$queued_imports` | public | no | `array`, default `array()` | Items previously queued for import, loaded from the `lsx_wetu_importer_que` option. |
| `$import_queue` | public | no | `array`, default `array()` | Items queued during the current request, to be persisted via `save_queue()`. |
| `$current_post` | public | no | `int\|false`, default `false` | No longer set. Kept for other code that reads it. |
| `$current_destinations` | public | no | `array\|false`, default `false` | Destinations found during the current import, keyed by WETU ID. |
| `$destination_images` | public | no | `array\|false`, default `array()` | Destination and image candidates for the current tour import, keyed by tour post ID. |
| `$post_columns` | public | no | `object\|false`, default `false` | Instance of `LSX_WETU_Importer_Post_Columns`, if the "enable tour ref column" option is on. |

## Methods

### `__construct()`

- `public function __construct()`
- Bootstraps the plugin: registers the PHP-version compatibility check, loads helper functions, initializes plugin variables, hooks in text-domain loading/admin scripts/menu registration, requires the other importer class files, conditionally instantiates the post-columns helper, and (when not on the default tab) wires up the AJAX search/import actions.
- **Hooks registered:**
  - `add_action( 'admin_init', [ $this, 'compatible_version_check' ] )`
  - `add_action( 'init', [ $this, 'load_plugin_textdomain' ] )`
  - `add_action( 'admin_enqueue_scripts', [ $this, 'admin_scripts' ], 11 )`
  - `add_action( 'admin_menu', [ $this, 'register_importer_page' ], 200 )`
  - `add_action( 'init', [ $this, 'load_class' ] )`
  - Conditionally (if `$this->tab_slug !== 'default'`): `wp_ajax_lsx_tour_importer`, `wp_ajax_lsx_import_items` (the `wp_ajax_nopriv_*` hooks were removed in 1.5.3)
- **Side effects:** Requires 8 class files from disk unconditionally (`Welcome`, `Accommodation`, `Destination`, `Tours`, `WETU_Sync_Rules`, `Settings`, `WETU_Automation`, `WETU_Placeholder_Titles`) plus `WETU_CLI` under WP-CLI and `WETU_Sync_Status` in admin; registers `WETU_Placeholder_Titles::register()`; conditionally instantiates `LSX_WETU_Importer_Post_Columns` singleton.

### `get_instance()`

- `public static function get_instance()`
- Classic singleton accessor — creates the single `LSX_WETU_Importer` instance on first call and returns it thereafter.

### `load_plugin_textdomain()`

- `public function load_plugin_textdomain()`
- Loads the plugin's translation files for the `lsx-wetu-importer` text domain. Hooked to `init`.

### `set_variables()`

- `public function set_variables()`
- Populates most of the plugin's runtime state: supported post types, options (via `lsx_wetu_get_options()`), the API key (constant or option), the active `tab_slug` (from `$_GET['tab']` or AJAX `$_POST['type']`), and the queued-imports list (from `lsx_wetu_importer_que` option).
- **Side effects:** Reads the option `lsx_wetu_importer_que`; reads `$_GET`/`$_POST` superglobals (sanitized). No writes.

### `register_activation_hook()`

- `public static function register_activation_hook()`
- Entry point hooked to `register_activation_hook()` in the main plugin file; delegates to the activation-time compatibility check.

### `compatible_version()`

- `public static function compatible_version()`
- Returns `true`/`false` depending on whether the running PHP version is >= 8.3 (matching the plugin header).

### `compatible_version_check()`

- `public function compatible_version_check()`
- Runtime safety net hooked to `admin_init`; if the PHP version becomes incompatible after activation, deactivates the plugin and displays an admin notice.
- **Side effects:** Calls `deactivate_plugins()`; unsets `$_GET['activate']`; conditionally registers `add_action( 'admin_notices', [ $this, 'compatible_version_notice' ] )`.

### `compatible_version_notice()`

- `public function compatible_version_notice()`
- Prints the admin-notice HTML warning that the plugin requires PHP 8.3 or higher.

### `compatible_version_check_on_activation()`

- `public static function compatible_version_check_on_activation()`
- Called during plugin activation; deactivates the plugin and calls `wp_die()` with an explanatory message if the PHP version is incompatible.
- **Side effects:** `deactivate_plugins()`, `wp_die()` (halts execution).

### `load_class()`

- `public function load_class()`
- Instantiates the correct tab-specific object into `$this->current_importer` based on `$this->tab_slug` (`accommodation`, `destination`, `tour`, `settings`, default → Welcome screen). Hooked to `init`.

### `register_importer_page()`

- `public function register_importer_page()`
- Registers the plugin with WordPress's built-in importer system via `register_importer()`, so it appears under **Tools → Import** as "Wetu Content Importer", using `display_page()` as the render callback. Hooked to `admin_menu` (priority 200).

### `admin_scripts()`

- `public function admin_scripts()`
- Conditionally enqueues the plugin's CSS/JS (including DataTables) only when on the importer's own admin screen (`$_GET['import'] === $this->plugin_slug`), and localizes the AJAX URL + nonce (`lsx_wetu_ajax_action`) for the JS to use. Hooked to `admin_enqueue_scripts` (priority 11).
- **Side effects:** `wp_enqueue_style`/`wp_enqueue_script`/`wp_localize_script`; creates a nonce via `wp_create_nonce()`.

### `display_page()`

- `public function display_page()`
- Renders the main importer admin page wrapper: navigation tabs, (conditionally) the Wetu connection status and post-status sub-navigation, then delegates to `$this->current_importer->display_page()` for the tab-specific content.

### `post_status_navigation()`

- `public function post_status_navigation()`
- Renders the "Search / Published / Pending / Draft / WETU (Queue)" sub-navigation links with post counts (via helper functions `lsx_wetu_get_post_count()`, `lsx_wetu_get_tour_count()`, `lsx_wetu_get_queue_count()`), plus a documentation link.

### `search_form()`

- `public function search_form()`
- Renders the AJAX search form markup (single keyword + bulk keyword textarea + search-logic radio buttons) used to query Wetu for items to import.
- **Hooks:** Fires `do_action( 'lsx_wetu_importer_search_form', $this )` to let extensions inject additional form fields.

### `navigation( $tab = '' )`

- `public function navigation( $tab = '' )`
- Renders the top-level tab navigation (Home / Tours / Accommodation / Destinations / Settings) with the current tab highlighted, using `itemd()` to compute the "current" CSS class.

### `wetu_status()`

- `public function wetu_status()`
- Displays the "Wetu Status" connection indicator; if the `lsx_ti_tours` transient is empty/expired or a manual refresh (`$_GET['refresh_tours']`) is requested, it calls `update_options()` to re-fetch from the Wetu API and shows Connected/error state accordingly.
- **Side effects:** Reads the `lsx_ti_tours` transient; may trigger a live API call via `update_options()`.

### `team_member_checkboxes( $selected = array() )`

- `public function team_member_checkboxes( $selected = array() )`
- If the `team` post type exists (LSX Team plugin integration), renders a checkbox list of all published team members for associating with an imported item.
- **Side effects:** Runs a `WP_Query` for `team` posts.

### `checked( $haystack = false, $needle = '', $echo = true )`

- Convenience wrapper around `itemd()` that outputs/returns a `checked="checked"` attribute if `$needle` is found in `$haystack`.

### `itemd( $haystack = false, $needle = '', $type = '', $wrap = true )`

- `public function itemd( $haystack = false, $needle = '', $type = '', $wrap = true )`
- Core shared helper used by `checked()`/`navigation()`: normalizes `$haystack` to an array, checks if `$needle` is present, and returns either a full HTML attribute string (`type="type"`) or the bare type string depending on `$wrap`.

### `find_attachments( $id = false )`

- `public function find_attachments( $id = false )`
- Populates `$this->found_attachments` with existing attachment posts belonging to `$id` (post parent), keyed by attachment ID and stripped-of-extension filename, so later image-import logic can detect duplicates and skip re-downloading.
- **Side effects:** Runs a `WP_Query` for `attachment` post type with `post_parent = $id`.

### `save_custom_field( $value = false, $meta_key = '', $id = 0, $decrease = false, $unique = true )`

- `public function save_custom_field( $value = false, $meta_key = '', $id = 0, $decrease = false, $unique = true )`
- Generic post-meta save helper. Optionally decrements an integer value first; if the meta key represents a Tour Operator "connection" field (checked against `get_post_connections()`, which reads `tour_operator()->legacy->connections` first and falls back to `tour_operator()->legacy->admin->connections`), delegates to `save_merged_field()` to merge/append rather than overwrite; otherwise does a normal `update_post_meta()` or `add_post_meta()` depending on `$unique`.
- **Side effects:** `get_post_meta()`, `update_post_meta()`, or `add_post_meta()` writes; calls the global `tour_operator()` function from the Tour Operator plugin through `get_post_connections()`.

### `save_merged_field( $value, $meta_key, $id, $prev )`

- `public function save_merged_field( $value, $meta_key, $id, $prev )`
- Merges a new post ID into an existing array-type connection meta field (e.g., accommodation-to-destination relationships) rather than overwriting it, deduplicating via `array_unique()`.
- **Side effects:** `add_post_meta()` or `update_post_meta()` writes.

### `set_term( $id = false, $name = false, $taxonomy = false, $parent = false )`

- `public function set_term( $id = false, $name = false, $taxonomy = false, $parent = false )`
- Finds or creates a single taxonomy term (optionally under a parent term) and attaches it to post `$id` via `wp_set_object_terms()`. If `wp_insert_term()` returns a `WP_Error`, it logs the message and returns `0` instead of indexing the `WP_Error` as an array.
- **Side effects:** `term_exists()`, `wp_insert_term()`, `wp_set_object_terms()`; logs an error via `error_log()` if term creation fails.

### `get_post_connections()`

- `public function get_post_connections()`
- Returns Tour Operator's post-connection meta key list: `tour_operator()->legacy->connections` when it is an array, otherwise `tour_operator()->legacy->admin->connections` when available, otherwise `array()`. Used by `save_custom_field()` so imports also work outside wp-admin (WP-Cron, Action Scheduler, WP-CLI).

### `taxonomy_checkboxes( $taxonomy = false, $selected = array() )`

- `public function taxonomy_checkboxes( $taxonomy = false, $selected = array() )`
- Builds and returns an HTML `<ul>` of checkboxes for every term in the given taxonomy, marking any in `$selected` as checked.
- **Side effects:** `get_terms()` query.

### `set_map_data( $data, $id, $zoom = '10' )`

- `public function set_map_data( $data, $id, $zoom = '10' )`
- Extracts latitude/longitude (preferring "driving" coordinates) and a cleaned address from Wetu API response data, then saves it as the `location` post-meta array (used by the Tour Operator map feature) for the given post.
- **Side effects:** `update_post_meta()`/`add_post_meta()` write of the `location` meta field.

### `set_featured_image( $data, $id )`

- `public function set_featured_image( $data, $id )`
- Takes the first image in the Wetu content payload, downloads/attaches it via `attach_image()`, and sets it as the post's featured image (`_thumbnail_id`).
- **Side effects:** Calls `attach_image()` (network request + `media_handle_sideload`); `delete_post_meta()` + `add_post_meta()` for `_thumbnail_id`. Sets `$this->featured_image`.

### `set_banner_image( $data, $id, $content = array( 'none' ) )`

- `public function set_banner_image( $data, $id, $content = array( 'none' ) )`
- Attaches a banner image — either a unique "destination_image" (if `'unique_banner_image'` is in `$content` and available) or the second image in the content images array — and stores it in the `image_group` post-meta structure (CMB2 field format) used for the banner display.
- **Side effects:** Calls `attach_image()`; `delete_post_meta()` + `add_post_meta()` for `image_group`. Sets `$this->banner_image`.

### `is_image_being_used( $image_id = '', $post_id = '' )` / `is_image_being_used_excluding( $image_id = '', $post_id = '', $ignore_meta_key = '' )`

- `public function is_image_being_used( $image_id = '', $post_id = '' )` — original 2-argument public signature, delegates to the excluding variant with an empty ignored meta key.
- `public function is_image_being_used_excluding( $image_id = '', $post_id = '', $ignore_meta_key = '' )` (defined in the `LSX_WETU_Importer_Images` trait, `classes/trait-lsx-wetu-importer-images.php`)
- Checks whether an attachment ID is still referenced anywhere on the site: exact or serialized values in post meta on any post (ignoring the attachment's own meta), term meta, post content (block `"id":<id>` or classic `wp-image-<id>`), options, or user meta. Pass `$ignore_meta_key` to also ignore one meta key on `$post_id` (for example `'gallery'` or `'units'` that a sync has just replaced). Uses `SELECT 1 ... LIMIT 1` existence checks and caches results per request in `$image_usage_cache`. A false match conservatively keeps the image.
- **Side effects:** Direct raw SQL queries against `$wpdb->postmeta`, `$wpdb->termmeta`, `$wpdb->posts`, `$wpdb->options` and `$wpdb->usermeta` (phpcs-suppressed direct DB queries).

### `create_main_gallery( $data, $id )`

- `public function create_main_gallery( $data, $id )`
- Builds the post's `gallery` meta field from the Wetu content images array, resetting `$this->gallery_meta` first. If the "image_replacing" option is enabled, iterates the existing gallery by attachment ID and deletes attachments that are attachments of this post, have a WETU `lsx_wetu_id`, and are no longer used anywhere else (`is_image_being_used_excluding( $id, $post_id, 'gallery' )`), then removes the old gallery meta. Skips images already used as featured/banner, and respects `$this->image_limit`.
- **Side effects:** `delete_post_meta()` for the whole `gallery` key, `wp_delete_attachment()` (permanent file deletion for unreferenced WETU gallery images), calls `attach_image()` for each new image, `add_post_meta()` for the final `gallery` array.

### `get_scaling_url( $args = array() )`

- `public function get_scaling_url( $args = array() )`
- Builds a Wetu `ImageHandler` URL fragment (e.g., `https://wetu.com/ImageHandler/h1024x768/`) using width/height from `$args` or plugin options and the `scaling` option as the `cropping` segment (the plugin previously read a non-existent `cropping` option).

### `attach_image( $v = false, $parent_id = 0, $image_sizes = false, $banner = false )`

- `public function attach_image( $v = false, $parent_id = 0, $image_sizes = false, $banner = false )` (defined in the `LSX_WETU_Importer_Images` trait, `classes/trait-lsx-wetu-importer-images.php`)
- Given a single Wetu image data array (`$v`), derives a clean filename/title from `url_fragment`. Returns an existing attachment ID if already found (and `image_replacing` is not `'on'`), or builds the scaled Wetu image URL via `get_scaling_url()` and downloads/sideloads it via `attach_external_image2()`, recording the new attachment in `$this->found_attachments` and saving its Wetu URL fragment as `lsx_wetu_id` meta.
- A newly downloaded image gets a caption: the Wetu section name or, without one, the description, with HTML removed. A reused image keeps its caption.
- Room-image reuse by `lsx_wetu_id` is handled in `LSX_WETU_Importer_Accommodation::set_room_data()` with `get_existing_wetu_attachment()` so the public `attach_image()` signature stays compatible with external subclasses.
- **Side effects:** Calls `attach_external_image2()` (network fetch + media sideload); `add_post_meta()` for `lsx_wetu_id` on the attachment.

### `attach_external_image2( $url = null, $post_id = null, $thumb = null, $filename = null, $post_data = array() )`

- `public function attach_external_image2( $url = null, $post_id = null, $thumb = null, $filename = null, $post_data = array() )`
- Low-level media-sideload routine: downloads a remote image via `wp_remote_get()`, saves it in the site's temp folder with `save_temp_image()`, optionally renames it to a sanitized custom filename, and hands it to `media_handle_sideload()` to create the WordPress attachment with custom post data (title, parent, etc.).
- **Side effects:** Network request (`wp_remote_get`); filesystem writes (`save_temp_image()`, `chmod()`, `move()`); creates a new attachment post via `media_handle_sideload()`; deletes the temp file (`wp_delete_file()`) on failure. Requires WP core admin includes (`file.php`, `media.php`, `image.php`) and initializes `WP_Filesystem()`.
- Returns `false` (after logging) when the temp file can't be created or written, the image URL has no supported extension, the temp file cannot be renamed, or the sideload fails; `attach_image()` then returns `false`, so only that image is skipped.
- Checks `WP_Filesystem()`, `preg_match()`, `$wp_filesystem->move()` and logs `media_handle_sideload()` errors (fixed in 1.5.3).

### `process_ajax_search()` / `process_ajax_import()`

- AJAX handlers bound to `wp_ajax_lsx_tour_importer` and `wp_ajax_lsx_import_items` (the `wp_ajax_nopriv_*` hooks were removed in 1.5.3); each delegates to `$this->current_importer->process_ajax_search()`/`process_ajax_import()` and calls `die()`. Each importer's handler starts by checking the `lsx_wetu_ajax_action` nonce and, with `require_import_permission()` (`LSX_WETU_Importer_Ajax`), the `import` capability. It answers 403 otherwise.

### `format_completed_row( $response )` / `format_error( $response )`

- Output a single `<li>` row (success checkmark or error icon, with linked title) for the AJAX import results list.

### `multineedle_stripos( $haystack, $needles, $offset = 0 )`

- `public function multineedle_stripos( $haystack, $needles, $offset = 0 )`
- Returns `true` only if every string in the `$needles` array is found (case-insensitively) within `$haystack`; used for "AND" bulk-keyword search matching.

### `set_video_data( $data, $id )`

- `public function set_video_data( $data, $id )`
- Extracts YouTube video entries (title, description, URL) from the Wetu content payload and saves them as the `videos` post-meta array, replacing any prior value.
- **Side effects:** `delete_post_meta()` + `add_post_meta()` for `videos`.

### `set_team_member( $id, $team_members )`

- `public function set_team_member( $id, $team_members )`
- Replaces the `team_to_{tab_slug}` post-meta entries for a post with the supplied array of team member IDs (each added as a separate non-unique meta row).
- **Side effects:** `delete_post_meta()` then repeated `add_post_meta()` calls.

### `shuffle_assoc( &$array )`

- `public function shuffle_assoc( &$array )`
- Shuffles an associative array's key order in place (by shuffling the keys and rebuilding the array), preserving key => value pairs; returns `true`.
- **Side effects:** Mutates the passed-by-reference `$array`.

### `find_current_accommodation( $post_type = 'accommodation' )`

- `public function find_current_accommodation( $post_type = 'accommodation' )`
- Runs a direct SQL join query to fetch up to 5000 posts of the given type in statuses `publish`, `draft`, `pending`, `private` or `future`, ordered by published first then newest post ID, and keeps the first match per WETU ID, returning a `wetu_id => post_id` lookup map. Used to detect whether an item from Wetu already exists locally.
- **Side effects:** Prepared direct SQL query (`$wpdb->prepare()`), allow-listing `$post_type` to `accommodation`/`destination`, memoised per request in `$current_items_cache`.

### `find_current_destinations()`

- `public function find_current_destinations()`
- Convenience wrapper calling `find_current_accommodation( 'destination' )`.

### `set_destination( $day, $id, $leg_counter )`

- `public function set_destination( $day, $id, $leg_counter )`
- Core tour-import logic for resolving/creating a destination linked to a tour "day" entry. Looks up an existing local destination by `destination_content_entity_id`; if not found, calls the Wetu Pins API (`https://wetu.com/API/Pins/{api_key}/Get?ids=...`) to fetch destination details and creates a new draft `destination` post (optionally under a country parent, resolved via `set_country()`). Attaches the destination to the tour (and vice versa) via connection meta fields, records image candidates, and queues the destination for later sync.
- **Side effects:** Network call (`wp_remote_get`); `wp_insert_post()` (creates draft destination posts); multiple `save_custom_field()` meta writes; populates `$this->destination_images`, calls `queue_item()`.
- **Note:** uses the `$current_destinations` / `$destination_images` properties declared on this class.

### `set_country( $country_wetu_id, $id )`

- `public function set_country( $country_wetu_id, $id )`
- Resolves or creates a country-level `destination` post (via the same "check local first, else call the Wetu Pins API" pattern as `set_destination()`), links it bidirectionally to the tour/post via connection meta, queues it, and returns its post ID.
- **Side effects:** Network call (`wp_remote_get`); `wp_insert_post()` for new country destination posts; `save_custom_field()` writes; calls `queue_item()`.

### `queue_item( $id )`

- `public function queue_item( $id )`
- Adds a post ID to the in-memory `$this->import_queue` array for later persistence.
- **Note:** the `in_array()` duplicate check is dead logic — see [Known Issues](known-issues.md).

### `save_queue()`

- `public function save_queue()`
- Persists the accumulated `$this->import_queue` (merged with any pre-existing `$this->queued_imports`) to the `lsx_wetu_importer_que` option, deduplicated via `array_unique()`.
- **Side effects:** `delete_option()` then `update_option()` on `lsx_wetu_importer_que`.

### `update_options()`

- `public function update_options()`
- Refreshes the cached list of Wetu tours/itineraries by calling the Wetu Itinerary List API (building the URL from the current importer's `url`/`url_qs`, plus `own`/`type` query filters from `$_GET`), applying the `lsx_wetu_tour_refresh_url` filter, and caching the result in the `lsx_ti_tours` transient (4-hour expiry). Also stores which filter options were used in the `lsx_ti_tours_api_options` option. Returns `true` on success or the Wetu error string on failure.
- **Hooks:** Applies filter `lsx_wetu_tour_refresh_url`.
- **Side effects:** `delete_option()` + `add_option()` for `lsx_ti_tours_api_options`; network call; `set_transient( 'lsx_ti_tours', ..., 4 hours )` on success.

### `get_post_id_by_key_value( $wetu_id = false )`

- `public function get_post_id_by_key_value( $wetu_id = false )`
- Looks up a single post ID whose `lsx_wetu_id` post-meta matches the given Wetu ID, via a direct prepared SQL query.

## Global instantiation

At the end of the main plugin file, `lsx-importer-for-wetu.php`, so the class can be loaded without starting the plugin:

```php
$lsx_wetu_importer = LSX_WETU_Importer::get_instance();
```

This creates the plugin's single global instance when the plugin is loaded, triggering the entire hook-registration cascade described in `__construct()`.

## Shared traits

The importers share code through these traits. This class uses all of them except `LSX_WETU_Importer_Pins`, which only the accommodation and destination importers use.

### `LSX_WETU_Importer_Ajax` (`trait-lsx-wetu-importer-ajax.php`)

- `require_import_permission()`: stops an AJAX request with a 403 unless the user has the `import` capability.
- `read_search_request( $type )` / `read_import_request( $type )`: check the nonce and the permission, and return the cleaned request, or `false` when it is for another type. Reading an import request also saves the ticked content options.
- `fetch_from_wetu( $url )`: returns WETU's decoded data, or `false` when WETU can't be reached or answers with an error. The scheduled sync has its own requests, because it reports why each one failed.
- `fetch_pin( $wetu_id )`: fetches one accommodation, destination or country.
- `print_rows( array $rows )`: prints the rows of a search.

### `LSX_WETU_Importer_Images` (`trait-lsx-wetu-importer-images.php`)

Attaches WETU images to posts, reuses existing copies and checks where an image is used.

### `LSX_WETU_Importer_Import_Steps` (`trait-lsx-wetu-importer-import-steps.php`)

- `run_import_steps( $importable, array $steps )`: runs the step of each ticked content option. The order comes from `$steps`, not from the order of the ticked options. `false` and an empty list run nothing.
- `remove_from_queue( $id )`: removes an imported post from the saved `lsx_wetu_importer_que` option, read fresh so items queued meanwhile are kept, and updates `$queued_imports`. It waits briefly for the `lsx_wetu_import_queue_lock` lock, and logs and skips the removal when the lock stays busy.

To add a content option, add its name and step to the `$steps` list in the importer's `import_row()`. Keep the image steps in order: the gallery skips images already used as the featured and banner image.

### `LSX_WETU_Importer_List_Table` (`trait-lsx-wetu-importer-list-table.php`)

- `prepare_row_attributes( $cs_key, $ccs_id )`: describes an imported post in the way `format_row()` expects.
- `format_row( $row = false, $row_key = 0 )`: returns the HTML of one result. Tours has its own version, because its rows show a reference.
- `table_header()` / `table_footer()`: print the list's header and footer. Tours has its own versions, with a Ref column.
- `render_table_row( array $columns, $checkbox_class = '' )`: prints a header or footer row from a list of columns, after the "Select All" box.

### `LSX_WETU_Importer_Pins` (`trait-lsx-wetu-importer-pins.php`)

WETU calls accommodation and destinations "pins".

- `set_pin_variables()`: sets the WETU address, and adds the settings an old version of Tour Operator saved.
- `list_imported_pins( $type, $status )`: the rows of the imported posts with a status.
- `search_pins( $url, callable $is_listed )`: the rows of a WETU search. `$is_listed` decides which pins are shown.
- `import_requested_pin( $type, $error )`: handles an import request.
- `save_pin_post( array $post, $data, $wetu_id, $id, $update_title )`: creates or updates the post, with its title, slug, status and WETU dates.

### `LSX_WETU_Importer_Screen` (`trait-lsx-wetu-importer-screen.php`)

- `render_import_screen( array $columns, callable $completed_note )`: prints a whole import screen. Tours replaces `render_toolbar()` and `render_empty_row()` with its own.
- `render_content_column( array $lists, array $unticked = array() )`: prints a column of tick boxes from lists of option names and labels.
- `filter_content_options( array $options, array $settings )`: leaves out the options that the plugin's settings turn off.
- `render_team_column( $selected )` / `render_next_import_link( $tab, $label )`: print the other parts the screens share.
