# Operations runbook: WETU automatic sync

This runbook covers upgrading, enabling, disabling, recovering and diagnosing the automatic WETU sync. Use a staging copy before production changes.

## Requirements

- WordPress 6.7+, PHP 8.3+ (supported: 8.3, 8.4, 8.5, 8.6)
- Tour Operator active
- Action Scheduler available (bundled with Tour Operator/WooCommerce or installed separately)
- WP-CLI available for the commands below

## Upgrading from 1.4.x / 1.5.2

1. Back up the database and media files.
2. Deploy the updated plugin. The plugin now reports version `1.5.3`.
3. On the first request after upgrade, the old `lsx_wetu_master_sync` WP-Cron event is cleared because the new Sync settings have not been saved yet. An administrator sees a warning notice: "The previous automatic WETU sync schedule was cleared during the upgrade..."
4. Open **Tools → Import → Wetu Content Importer → Settings**:
   - **Enable Sync**: off by default.
   - **Sync Tags**: enter the WETU tags to sync (the old automatic sync used `Website`).
   - **Schedule / Sync Hour**: default daily at 01:00 in the site timezone.
   - **Tours No Longer in WETU**: defaults to **Move to draft**. Choose **Leave alone** if you do not want untagged published tours unpublished.
5. Save. The upgrade notice is cleared. The master schedule is not created while Enable Sync is off.
6. Run a safe test (see below), then enable sync (the schedule is created when sync is enabled).

### Safe test before enabling automatic sync

```bash
# Queue or run a sync for one tour post ID without enabling the schedule
wp wetu sync 1234 --force
# Check the WETU Sync column or the post meta
wp post meta get 1234 lsx_wetu_sync_status
wp post meta get 1234 lsx_wetu_sync_error
# List failed syncs
wp post list --post_type=tour,accommodation,destination --meta_key=lsx_wetu_sync_status --meta_value=failed
# Check pending Action Scheduler actions (if Action Scheduler CLI is available)
wp action-scheduler status
```

The Importer **Settings** page also shows the **Sync Status** panel (Next Sync, Last Sync, Failed Syncs) and the Tours list has a **WETU Sync** column.

## Enabling automatic sync

1. In Settings → Sync, tick **Enable Sync**, set **Sync Tags**, and keep **Tours No Longer in WETU** on **Leave alone** unless you are certain.
2. Save. The master cron event `lsx_wetu_master_sync` is scheduled for the next configured hour.
3. Verify: `wp cron event list | grep lsx_wetu_master_sync`.

## Disabling automatic sync

1. Untick **Enable Sync** and save. This clears `lsx_wetu_master_sync`, cancels pending actions for the five sync hooks in group `lsx_wetu_sync`, and keeps tours.
2. To stop everything immediately from the server, deactivate the plugin first so `init` does not schedule a new event while the commands run:
   ```bash
   wp plugin deactivate <plugin-slug>
   wp cron event delete lsx_wetu_master_sync
   wp option delete lsx_wetu_sync_schedule
   wp option delete lsx_wetu_importer_que
   wp option delete lsx_wetu_sync_upgrade_notice
   ```
   If Action Scheduler CLI is available, cancel pending actions in groups `lsx_wetu_sync` and `lsx_wetu_titles`.
3. Deactivating the plugin also clears the master cron, schedule/upgrade-notice/queue options and cancels the plugin's Action Scheduler hooks (when Action Scheduler is loaded).

## Recovering tours moved to draft

If **Move to draft** was used for tours no longer in WETU, the posts are still present as drafts.

```bash
# Find tours drafted by the sync (status meta "removed" and post status draft)
wp post list --post_type=tour --post_status=draft --meta_key=lsx_wetu_sync_status --meta_value=removed --fields=ID,post_title
# Republish one tour
wp post update <ID> --post_status=publish
# Or restore the status meta for a tour that is still in WETU and resync it
wp wetu sync <ID> --force
```

In WP Admin, **Tours → Drafts** can be filtered and bulk-changed back to Published. Re-check the **Sync Tags** setting before re-enabling sync, otherwise the next run will draft the tours again.

## Fixing placeholder titles

Tour imports create accommodation and destinations as drafts with their WETU ID as a temporary title, then a background job fills in the name. If names remain as IDs:

```bash
wp wetu fix-titles --dry-run
wp wetu fix-titles
```

Jobs run in Action Scheduler group `lsx_wetu_titles`, up to 3 attempts per post, 10-30 seconds apart. Final failures are written to the PHP error log with the prefix `[lsx-wetu-importer]`.

## Logs and diagnostics

- PHP error log: lines prefixed `[lsx-wetu-importer]` for master sync results, failures, settings saves (user ID only), placeholder-title exhaustion.
- Post meta: `lsx_wetu_sync_status`, `lsx_wetu_sync_error`, `lsx_wetu_last_synced`, `lsx_wetu_sync_action_id`.
- Options: `lsx_wetu_sync_last_run` (last main sync summary), `lsx_wetu_sync_failed_new` (failed imports with no tour yet), `lsx_wetu_sync_schedule`.
- Action Scheduler groups: `lsx_wetu_sync` (tour/new-tour/queue/pin/image jobs) and `lsx_wetu_titles` (placeholder title jobs).

Common failure causes:
- "No WETU API key is set." — configure the API key or define `WETU_API_KEY` in `wp-config.php` (the constant takes precedence).
- "Action Scheduler is not available..." — install/activate Action Scheduler; an admin error notice also appears when sync is enabled without it.
- "The WETU tour list for the tag ... failed: ..." — check the tag and WETU availability; the whole sync changes nothing on failure.
- Missing images on tours — verify the tour has `destination_to_tour` connections and that the destination has a WETU ID and images.

## Rollback

The plugin keeps its data in WordPress posts/post meta and plugin options. To roll back to the previous plugin version, replace the plugin files (or use WordPress's previous version) and clear the plugin cron:

```bash
wp cron event delete lsx_wetu_master_sync
wp option delete lsx_wetu_sync_schedule
```

The previous version does not read the new sync options or meta; imported content remains.
