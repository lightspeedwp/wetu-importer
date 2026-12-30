# `WETU_Automation`

**File:** `classes/class-wetu-automation.php`
**Namespace:** `lsx\wetu_importer\classes`

## Overall responsibility

Runs the automatic WETU sync in the background with WP-Cron and [Action Scheduler](https://actionscheduler.org/). On the configured schedule it asks WETU for the itineraries carrying the configured sync tags, plans what to sync/create/draft, queues the work as Action Scheduler actions, and records the result for the Sync Status panel and the Tours list. The actual content mapping is still done by the interactive importer classes (`LSX_WETU_Importer_Tours::import_row()`, `LSX_WETU_Importer_Accommodation::import_row()`, `LSX_WETU_Importer_Destination::import_row()`), so the manual and automatic paths share the same mapping code.

## Constants

| Constant | Value | Purpose |
|---|---|---|
| `MASTER_HOOK` | `lsx_wetu_master_sync` | WP-Cron hook of the main sync. |
| `GROUP` | `lsx_wetu_sync` | Action Scheduler group of the sync actions. |
| `SCHEDULE_OPTION` | `lsx_wetu_sync_schedule` | Stores the last schedule signature (`off` or `schedule\|hour\|timezone`). |
| `LAST_RUN_OPTION` | `lsx_wetu_sync_last_run` | Result of the last main sync (`time`, `status`, `message`, `counts`). |
| `FAILED_NEW_OPTION` | `lsx_wetu_sync_failed_new` | New itineraries that failed to import, keyed by WETU ID (`error`, `time`). |
| `META_STATUS` | `lsx_wetu_sync_status` | Post meta: last sync status (`ok`, `failed`, `queued`, `removed`, `untagged`). |
| `META_ERROR` | `lsx_wetu_sync_error` | Post meta: last sync error. |
| `META_SYNCED` | `lsx_wetu_last_synced` | Post meta: Unix timestamp when the last sync finished OK. |
| `MASTER_LOCK_OPTION` | `lsx_wetu_master_sync_lock` | Option-based lock preventing overlapping main syncs. |
| `MASTER_LOCK_TIMEOUT` | `900` | Seconds before a stale master lock is taken over. |
| `FAILED_ITEMS_CACHE` | `lsx_wetu_failed_items` | Transient cache of failed item IDs (60 s, cleared by `set_status()`). |
| `UPGRADE_NOTICE_OPTION` | `lsx_wetu_sync_upgrade_notice` | Set when an upgrade clears a legacy `lsx_wetu_master_sync` event, so an admin notice is shown. |

## Properties

| Property | Type | Default | Visibility | Static |
|---|---|---|---|---|
| `$instance` | object | `null` | protected | yes — singleton instance holder |

## Lifecycle

- `__construct()` is private and hooks `init` → `init()`.
- `init()` registers the master hook (`lsx_wetu_master_sync` → `run_main_actions()`), registers the Action Scheduler callbacks when `as_enqueue_async_action()` exists (`lsx_wetu_sync_tour`, `lsx_wetu_sync_new_tour`, `lsx_wetu_sync_que`, `lsx_wetu_sync_pin`, `lsx_wetu_sync_images`), hooks `admin_notices` → `render_admin_notices()`, then calls `schedule_main_action()`.
- The class file ends with `WETU_Automation::get_instance();`, so including it attaches the `init` hook immediately.

## Methods

### `get_instance()`

`public static function get_instance()` — standard singleton accessor.

### `init()`

`public function init()` — registers hooks (see Lifecycle) and reconciles the schedule. Action Scheduler passes action argument values by position (it calls the hook with `array_values()` of the stored args), so the queued argument order must match each callback parameter order. Matching names alone does not preserve the binding.

### `schedule_main_action()`

`public function schedule_main_action()` — reads the importer settings and computes a signature: `off` unless `WETU_Sync_Rules::is_enabled( $options )` (Enable Sync + at least one Sync Tag), otherwise `<cron_schedule>|<sync_hour>|<wp_timezone_string()>`. When the signature or the presence of a `lsx_wetu_master_sync` event differs from the stored state it clears the master hook, schedules it again with `WETU_Sync_Rules::next_run()` (daily or weekly recurrence), and stores the signature in `SCHEDULE_OPTION`.

When the signature is `off` it also cancels pending Action Scheduler actions for the known sync hooks (`lsx_wetu_sync_tour`, `lsx_wetu_sync_new_tour`, `lsx_wetu_sync_que`, `lsx_wetu_sync_pin`, `lsx_wetu_sync_images`) in group `lsx_wetu_sync`.
- **Side effects:** WP-Cron scheduling (`wp_clear_scheduled_hook`, `wp_schedule_event`), Action Scheduler cancellation, `update_option()`.
- **Upgrade note:** On a site upgrading from 1.4.x/1.5.2, the new settings are absent, so the first request computes `off`, clears any existing `lsx_wetu_master_sync` event and schedules nothing. In that upgrade case it sets `lsx_wetu_sync_upgrade_notice`, which `render_admin_notices()` shows to administrators. Enable Sync must be ticked and Sync Tags set to turn the automatic sync on; the old hardcoded `Website` tag is not migrated. "Tours No Longer in WETU" defaults to **Leave alone**.

### `run_main_actions()`

`public function run_main_actions()` → `bool` — acquires `MASTER_LOCK_OPTION` (returns `false` if another run holds it), runs `run_main_actions_locked()` in a `try/finally`, and releases the lock. `run_main_actions_locked()` is the main sync (WP-Cron callback for `lsx_wetu_master_sync`):
1. Returns `false` and records a failed run if Action Scheduler is unavailable.
2. Records an `off` run if the sync is disabled (missing Enable Sync or tags).
3. Calls `get_wetu_tours( $tags )`; a `WP_Error` or an empty list records a failed run and changes nothing (the empty-list safeguard prevents an outage from drafting every tour).
4. Calls `WETU_Sync_Rules::plan( get_site_tours(), $wetu_tours, $removed_action )`, passes the plan through the `lsx_wetu_sync_plan` filter (`$plan, $wetu_tours`), normalizes it to arrays for `sync`/`create`/`draft`/`untagged`, then queues:
   - `tour_sync` actions for `plan['sync']`,
   - `new_tour` actions for `plan['create']`,
   - `draft_removed_tour()` for `plan['draft']` (moves published tours to draft when the setting is explicitly `draft`; the default is `leave`),
   - `STATUS_UNTAGGED` for `plan['untagged']`.
5. Schedules `lsx_wetu_sync_que` one hour ahead unless already scheduled, when there is something to sync or the queue is not empty.
6. Records the run summary with `record_run()`.
- **Side effects:** WETU API requests, Action Scheduler enqueues, `wp_update_post()` for drafted tours, post meta updates, `update_option()`.
- **Note:** Only a tour `publish` status or a tour the sync previously drafted (`STATUS_REMOVED`) are synced when found in WETU; tours an editor keeps as drafts are left alone.

### `get_site_tours()`

`public function get_site_tours()` → `array<int, array{id:int,wetu_id:string,post_status:string,modified:mixed,sync_status:string}>`
Every `tour` with a `lsx_wetu_id` meta value in statuses `publish`, `draft`, `pending`, `private` or `future` (trash/auto-draft excluded), with its modified date and sync status. Uses `get_posts( posts_per_page => -1 )` and `update_meta_cache()`.

### `get_wetu_tours( $tags = array() )`

`public function get_wetu_tours( $tags = array() )` → `array<string, array>|\WP_Error`
Makes one WETU Itinerary List request per sync tag to `https://wetu.com/API/Itinerary/{api_key}/V8/List` with `type=Personal`, `own=true`, `results=10000` and `tags=<tag>`, timeout 60 s. Returns the itineraries keyed by `identifier`. A missing API key, `WP_Error`, non-200/non-array response, or a response containing an `error` key returns a `WP_Error` for the whole list so a partial list never drafts tours. Successful results are cached for 5 minutes in a transient keyed by the API key and lower-cased tag list.

### `find_site_tour_id( $wetu_id )`

`public function find_site_tour_id( $wetu_id )` → `int`
Targeted prepared SQL lookup of a tour with that `lsx_wetu_id` (case-insensitive, published first then lowest ID, statuses `publish`, `draft`, `pending`, `private`, `future`). Used by `new_tour_sync_action()`, the `import_tour()` failure path and `WETU_CLI` so jobs do not load every tour.

### `enqueue_tour_sync( $tour_id )`

`public function enqueue_tour_sync( $tour_id )` — sets status `queued` and enqueues `lsx_wetu_sync_tour` with `array( 'tour_id' => (int) $tour_id, 'overrides' => array() )` unless an identical action is already pending. Stores the action ID in `lsx_wetu_sync_action_id` meta.

### `enqueue_new_tour( $wetu_id )`

`public function enqueue_new_tour( $wetu_id )` — enqueues `lsx_wetu_sync_new_tour` with `array( 'wetu_id' => (string) $wetu_id )` unless already pending.

### `enqueue_pin_sync( $item_id )`

`public function enqueue_pin_sync( $item_id )` — enqueues `lsx_wetu_sync_pin` with `array( 'item_id' => (int) $item_id, 'gallery' => true )` unless already pending; stores action ID in meta. Does not change the item's sync status, so a failed item is synced in full.

### `maybe_enqueue_images( $item_id )`

`public function maybe_enqueue_images( $item_id )` — returns immediately if Action Scheduler is unavailable or `get_missing_images( $item_id )` is empty; otherwise enqueues `lsx_wetu_sync_images` with `array( 'item_id' => (int) $item_id )` unless already pending.

### `draft_removed_tour( $tour_id )`

`public function draft_removed_tour( $tour_id )` — updates the tour to `draft` and sets status `removed` with a message; if `wp_update_post()` returns `WP_Error`, sets status `failed` with the error.

### `get_tour_flags()`

`public function get_tour_flags()` → `string[]`
The fields the tour sync overwrites: `price`, `description`, `duration`, `group_size`, `category`, `itineraries`, `start_end_point`, `itinerary_description`, `itinerary_included`, `itinerary_excluded`, `room_basis`, `drinks_basis`, `accommodation`, `destination`. Applies `wetu_automation_tour_flags`. Images are handled by the image job, not these flags, so existing tour images are not downloaded again.

### `tour_sync_action( $tour_id, $overrides = array() )`

`public function tour_sync_action( $tour_id, $overrides = array() )` → `bool`
Action callback for `lsx_wetu_sync_tour`. Reads the tour's `lsx_wetu_id`, returns `false` with a failed status if missing. Uses `$overrides` when non-empty, otherwise `get_tour_flags()`, passes them through `WETU_Sync_Rules::apply_content_settings( ..., 'tour', $options )`, and calls `import_tour( $wetu_id, $tour_id, $importable )`.

### `new_tour_sync_action( $wetu_id )`

`public function new_tour_sync_action( $wetu_id )` → `bool`
Action callback for `lsx_wetu_sync_new_tour`. Takes a per-WETU-ID option lock (`lsx_wetu_new_tour_lock_<md5>`), then checks for an existing tour with `find_site_tour_id()`: if one exists it forgets any failed-new record, and if that tour's sync status is `failed` it re-syncs it; otherwise it returns `true` without re-importing. Otherwise applies content settings with `$is_new = true` (a new post still gets disabled description/excerpt) and calls `import_tour( $wetu_id, 0, $importable )`. The lock is released in `finally`.

### `import_tour( $wetu_id, $tour_id, $importable )`

`public function import_tour( $wetu_id, $tour_id, $importable )` → `int`
Fetches the itinerary with `get_itinerary()`, creates `new \LSX_WETU_Importer_Tours()` and calls `import_row( $data, $wetu_id, 0 === $tour_id ? '0' : $tour_id, false, $importable )`. On success: saves the import queue, calls `schedule_linked_items()`, stores WETU's `last_modified` (or `time()`) in `lsx_wetu_modified_date`, sets status `ok`, forgets a failed-new record and queues missing images. Returns the tour ID, or `0` on failure. In the `catch ( \Throwable )` block the failure is recorded on the created tour when one exists (resolved by WETU ID via `find_site_tour_id()`), otherwise in `lsx_wetu_sync_failed_new`.

### `schedule_linked_items()`

`public function schedule_linked_items()` — if Action Scheduler is available and `lsx_wetu_importer_que` is non-empty, schedules `lsx_wetu_sync_que` 5 minutes ahead unless already scheduled.

### `get_itinerary( $wetu_id )`

`public function get_itinerary( $wetu_id )` → `array|\WP_Error`
`wp_remote_get()` to `https://wetu.com/API/Itinerary/V8/Get?id=<encoded id>` (filtered by `lsx_wetu_language`), timeout 60 s. Returns a `WP_Error` on WP_Error/HTTP error/invalid JSON/missing `name`.

### `tour_failed( $wetu_id, $tour_id, $error )` (protected)

Records failure on a post via `set_status( $tour_id, 'failed', $error )` when `$tour_id > 0`; otherwise stores it in `lsx_wetu_sync_failed_new[ $wetu_id ]` and logs.

### `forget_failed_new_tour( $wetu_id )` (protected)

Removes a WETU ID from `lsx_wetu_sync_failed_new`.

### `que_sync_action()`

`public function que_sync_action()` — Action Scheduler callback for `lsx_wetu_sync_que`. Converts the flat `lsx_wetu_importer_que` list to unique positive integers, calls `enqueue_pin_sync()` for each, then deletes the option.

### `pins_sync_action( $item_id = 0, $gallery = false )`

`public function pins_sync_action( $item_id = 0, $gallery = false )` → `bool`
Action callback for `lsx_wetu_sync_pin`. Validates the post type (`accommodation`/`destination`) and `lsx_wetu_id`, fetches with `get_pin()`, compares WETU's `last_modified` with `lsx_wetu_modified_date` via `WETU_Sync_Rules::needs_sync()`. If unchanged: fills a placeholder title with `WETU_Placeholder_Titles::fill()`, sets status `ok`, queues missing images and returns `true`. Otherwise applies content settings to `get_accommodation_flags()`/`get_destination_flags()`, calls `import_row()`, removes from queue, stores the WETU modified timestamp, sets status `ok` and queues missing images. Failures set status `failed` with the error. The `$gallery` argument is kept for queued actions and unused (missing galleries are filled by the image job).

### `get_pin( $wetu_id )`

`public function get_pin( $wetu_id )` → `array|\WP_Error`
`wp_remote_get()` to `https://wetu.com/API/Pins/{rawurlencode(get_api_key())}/Get?ids=<encoded id>`, timeout 60 s. Returns `WP_Error` when the API key is missing, on `WP_Error`, on non-200/invalid JSON/empty list, or when WETU returns an `error` key.

### `get_missing_images( $item_id )`

`public function get_missing_images( $item_id )` → `string[]`
Returns `featured_image` when `has_post_thumbnail()` is false, `banner_image` when `image_group['banner_image']['cmb-field-0']` is empty, and `gallery` for accommodations/destinations when the `gallery` meta is empty. Applies `WETU_Sync_Rules::apply_content_settings()` (so disabled destination images are not filled) and the `lsx_wetu_sync_missing_images` filter (`$missing, $item_id`).

### `images_sync_action( $item_id = 0 )`

`public function images_sync_action( $item_id = 0 )` → `bool`
Action callback for `lsx_wetu_sync_images`. Gets missing images; for tours, reads destination pins with `get_tour_destination_pins()` and calls `LSX_WETU_Importer_Tours::attach_destination_images( $missing )`. For accommodation/destination, fetches the pin with `get_pin()`, loads `find_attachments( $item_id )`, then calls only the needed image setters (`set_featured_image()`, `set_banner_image()`, `create_main_gallery()`), avoiding `import_row()`'s title/status/location side effects. Logs `wetu_images_failed` on failure.

### `get_tour_destination_pins( $tour_id )` (protected)

Reads the tour's `destination_to_tour` meta (the tour-side connection written by `LSX_WETU_Importer::set_destination()` and `set_country()`) and returns `[ destination_post_id, destination_wetu_id ]` pairs for destinations that have a `lsx_wetu_id`.

### `retry_item( $item_id )`

`public function retry_item( $item_id )` → `bool`
Returns `false` without Action Scheduler. For a tour calls `enqueue_tour_sync()`; for accommodation/destination calls `enqueue_pin_sync()`; otherwise returns `false`.

### `retry_new_tour( $wetu_id )`

`public function retry_new_tour( $wetu_id )` → `bool`
Returns `false` without Action Scheduler; otherwise calls `enqueue_new_tour()` and returns `true`.

### `get_failed_items()`

`public function get_failed_items()` → `int[]`
Up to 200 IDs of `tour`, `accommodation` or `destination` posts whose `lsx_wetu_sync_status` meta is `failed`. Cached for 60 seconds in `FAILED_ITEMS_CACHE`; `set_status()` clears the cache.

### `get_failed_new_tours()`

`public function get_failed_new_tours()` → `array<string, array{error:string,time:int}>`
Returns the `lsx_wetu_sync_failed_new` option.

### `set_status( $item_id, $status, $error = '' )`

`public function set_status( $item_id, $status, $error = '' )` — updates `lsx_wetu_sync_status`, clears the failed-items transient, stores or deletes `lsx_wetu_sync_error`, updates `lsx_wetu_last_synced` to `time()` on `ok`, and logs `wetu_sync_failed` on `failed`.

### `record_run( $status, $message, $counts = array() )` (protected)

Stores `array( 'time' => time(), 'status' => $status, 'message' => $message, 'counts' => $counts )` in `lsx_wetu_sync_last_run` and logs `wetu_master_sync`.

### `get_last_run()`

`public function get_last_run()` → `array<string, mixed>` — returns the `lsx_wetu_sync_last_run` option as an array.

### `log( $type, $message )` (protected)

Writes `[lsx-wetu-importer] <type>: <message>` to the PHP error log (`error_log()`), giving a server-side record even without Action Scheduler.

### `render_admin_notices()`

`public function render_admin_notices()` — for administrators, shows a warning when `UPGRADE_NOTICE_OPTION` is set (upgrade cleared a legacy schedule), and an error when sync is enabled but `as_enqueue_async_action()` is unavailable.

### `acquire_sync_lock( $option, $timeout )` / `release_sync_lock( $option )` (protected)

Option-based locks used for the master sync, per-WETU-ID new-tour import and queue processing; a lock older than its timeout is treated as abandoned and taken over.

### `get_destination_flags( $flags = array() )`

Appends `location`, `country`, `continent`, `electricity`, `banking`, `cuisine`, `climate`, `transport`, `dress`, `health`, `safety`, `visa`, `additional_info`, then applies `wetu_automation_destination_flags`.

### `get_accommodation_flags( $flags = array() )`

Appends `description`, `excerpt`, `category`, `location`, `destination`, `rating`, `rooms`, `checkin`, `facilities`, `friendly`, `special_interests`, `spoken_languages`, then applies `wetu_automation_accommodation_flags`.

### `get_options()` (protected)

Reads `lsx_wetu_get_options()` (returns `array()` if unavailable/non-array).

### `get_api_key()`

`public function get_api_key()` → `string|false`
Returns `WETU_API_KEY` when the constant is defined, otherwise `$options['api_key']` when set and non-empty, otherwise `false`. The constant is an intentional override and takes precedence over the stored setting.
