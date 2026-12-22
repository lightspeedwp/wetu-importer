# Quickstart: checking the cleanup

Use a local or staging copy of a site, never a live one. It needs Tour Operator, a WETU API key, and importer settings that have already been saved.

## Automated checks

Run these for every commit, from the plugin folder:

```bash
composer install
```

```bash
vendor/bin/phpunit
```

```bash
vendor/bin/phpcs --standard=.phpcs.xml --report=summary classes includes
```

**Expected**: all tests pass, and PHPCS reports no more problems than `develop` does (2,537 errors and 220 warnings at `572a9c4`, most of them older formatting). The baseline fixtures in `tests/fixtures/` must not change in pull request 3.

## Compare imports before and after

1. On `develop`, turn off **Randomize Featured Image**. Import one tour, one accommodation and one destination with every content box ticked.
2. For each one, export its fields and terms:

   ```bash
   wp post meta list <post-id> --format=json > before-<post-id>.json
   ```

   ```bash
   wp post term list <post-id> $(wp taxonomy list --object_type=<post-type> --field=name) --format=json > before-terms-<post-id>.json
   ```

3. Restore the site to its state before step 1, switch to the branch, and repeat with `after-` file names.
4. Compare the files.

**Expected**: no differences other than edit locks and dates. Destination images on tours are picked at random, so compare that they are present, not which ones were chosen.

## Check the screens

| Step | Expected |
|---|---|
| Open Welcome, Tours, Accommodation, Destinations and Settings | They look the same, with no browser console errors |
| On each list: search, sort a column, select all, add to list, clear | All work. Tours has a Ref column; the others don't |
| Settings: save without changing anything | `wp option get lsx_wetu_importer_settings` is the same before and after |
| Settings: change one checkbox in each section and save | Only those values change |
| Run `wp wetu sync <tour-id>`, then let the queued jobs finish | The tour shows OK in the **WETU Sync** column |

## Check the corrections

| Step | Expected |
|---|---|
| Import an accommodation whose WETU images have descriptions or sections | New images have captions that follow the [caption rules](./data-model.md#image-caption) |
| Edit a room image's caption, then import the rooms again | The edited caption is kept |
| Import a tour with no content boxes ticked | It completes, and its price, duration and itinerary are unchanged |

## Check the size

```bash
git diff --shortstat 572a9c4 -- classes includes bin assets/js/lsx-wetu-importer.js
```

**Expected** after all three pull requests, measured from the commit before the first: at least 1,200 more lines removed than added.
