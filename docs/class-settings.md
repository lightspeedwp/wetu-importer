# `class-lsx-wetu-importer-settings.php`

## Class: `LSX_WETU_Importer_Settings`

**Extends:** none (standalone class; implements its own singleton pattern rather than inheriting from `LSX_WETU_Importer`).

**Overall responsibility:** Implements the plugin's global Settings admin screen — a single page rendering grouped `form-table` sections (General/API key; Tours; Accommodation; Destinations; Images; Sync) that control every configurable toggle consumed by the other importer classes. It also owns saving these settings into the `lsx_wetu_importer_settings` WordPress option, and is instantiated as a singleton via `get_instance()`.

### Properties

| Property | Type / Default | Visibility | Description |
|---|---|---|---|
| `$instance` | `object`, unset by default | `private static` | Holds the singleton instance of the class, lazily created by `get_instance()`. |
| `$defaults` | `array`, populated in constructor | `public` | The full set of default values for every settings field. See key list below. |
| `$fields` | `array`, `array_keys( $this->defaults )` | `public` | Convenience list of all valid settings field keys, derived from `$defaults`. `save_options()` does not read this property — it iterates `$this->defaults` directly to determine which POST keys to persist. |

**`$defaults` keys** (all default to `''` empty string except where noted): `api_key`, `disable_tour_title`, `disable_tour_descriptions`, `disable_tour_tags`, `enable_tour_featured_random`, `disable_accommodation_title`, `disable_accommodation_descriptions`, `disable_accommodation_filtering`, `disable_accommodation_excerpts`, `disable_destination_title`, `disable_destination_descriptions`, `disable_destination_image_featured`, `disable_destination_image_banner`, `image_replacing` (default `'on'`), `image_limit` (default `'12'`), `width` (default `'1200'`), `height` (default `'800'`), `scaling` (default `'raw'`), `image_scaling` (default `'on'`), `accommodation_images_cron` (default `''`), `accommodation_images_cron_featured` (default `''`), `enable_tour_ref_column`, `sync_enabled`, `cron_schedule` (default `'daily'`), `sync_hour` (default `'1'`), `sync_tags`, `sync_removed_tours` (default `'leave'`).

`image_scaling`, `accommodation_images_cron`, and `accommodation_images_cron_featured` remain declared and rendered in the settings screen.

### Methods

#### `__construct()`

Initializes the `$defaults` array with all settings keys and their default values, derives `$fields` from it, and hooks the option-saving routine into WordPress's admin request lifecycle.
- **Hooks:** Registers action `admin_init` → `save_options()` (so any POST of the settings form is processed on every admin page load, not just the settings screen itself).

#### `get_instance()`

Standard singleton accessor — lazily instantiates `LSX_WETU_Importer_Settings` on first call and returns the shared instance thereafter.

#### `display_page()`

Renders the full Settings admin page markup. Loads current settings via the `lsx_wetu_get_options()` global helper function, merges them over `$this->defaults` with `wp_parse_args()`, and outputs a single form (protected by a nonce, `lsx_wetu_importer_save`/`lsx_wetu_importer_save_options`) with six grouped sections:
- **General**: API Key password field (the saved key is not rendered back into the page; leaving it blank keeps the saved key). If the `WETU_API_KEY` constant is defined, a note says it takes precedence.
- **Tours**: Enable Custom Titles, Disable Descriptions, Disable Tags/Travel Styles, Enable Reference Column, Randomize Featured Image (checkboxes).
- **Accommodation**: Enable Custom Titles, Disable Descriptions, Disable Description Filtering, Disable Excerpts (checkboxes).
- **Destinations**: Enable Custom Titles, Disable Descriptions, Disable Featured Image, Disable Banner Image (checkboxes).
- **Images**: Replace Images (checkbox), Image Limit (text), Width/Height (text), Scaling mode (radio group: `raw`, `c`, `h`, `w`, `nf`, `n`, `W`).
- **Sync**: Enable Sync (checkbox, off by default), Schedule (select: daily or weekly-by-day-of-week), Sync Hour (select 00:00-23:00, default 01:00 in the site timezone), Sync Tags (comma-separated WETU tags; sync requires at least one), Tours No Longer in WETU (`leave` Leave alone — default — or `draft` Move to draft).
- **Sync Status panel:** `WETU_Sync_Status::render_panel()` is hooked to `lsx_wetu_importer_settings_before` and renders Next Sync, Last Sync, and Failed Syncs (with Retry/Retry All links for users with `manage_options`) before the General section.
- **Hooks:** Fires action `lsx_wetu_importer_settings_before` immediately after the nonce field, allowing other code/extensions to inject additional settings markup before the "General" section.

#### `render_checkbox_row( array $options, $key, $label, $help = '', $help_tag = 'small' )`

Private. Prints one settings row with a checkbox, for every checkbox except **Enable Sync**, which has its own markup. The box is ticked when the saved value isn't empty. `$help_tag` is the element around the help text, `small` or `p`.

#### `save_options()`

Handles submission of the settings form.
- Executed on `admin_init` (registered in the constructor).
- Does nothing without a valid nonce (`wp_verify_nonce( ..., 'lsx_wetu_importer_save' )`), read with `wp_unslash()`/sanitisation. With one, it answers 403 unless the user has the `manage_options` capability.
- Iterates over every key in `$this->defaults`, sanitizing `wp_unslash( $_POST[ $key ] )` with `sanitize_text_field()` and defaulting missing fields (unchecked checkboxes) to `''`.
- A blank `api_key` keeps the existing saved key; `sync_removed_tours` is validated with `WETU_Sync_Rules::sanitize_removed_action()` (default `leave`).
- Clears the `lsx_ti_tours` transient, `lsx_ti_tours_api_options` and the upgrade notice option, then logs a neutral audit line (user ID only, never the API key).
- **Side effects:**
  - `update_option( 'lsx_wetu_importer_settings', $data_to_save )` — persists the entire settings array as one option (unchecked checkboxes saved as `''`).
  - `delete_transient( 'lsx_ti_tours' )` and `delete_option( 'lsx_ti_tours_api_options' )`.
  - `error_log()` audit line.
