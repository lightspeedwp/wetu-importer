# Data Model: WETU Importer Code Cleanup

No stored data changes. This records the two structures the merge depends on.

## Import step

| Field | Meaning |
|---|---|
| Option | The content option name sent by the screen or the sync |
| Action | What runs when the option is selected |
| Order | Position in the importer's list. Must match today's order |

**Rules**

- A step runs only when its option is selected. `false` and an empty list select nothing.
- Options are compared as today, without a strict type check.
- Steps below marked "always" don't depend on an option and stay outside the list.

### Tours

1. Reference number (always)
2. Team member (always, when the team type exists and members are chosen)
3. `price`, `duration`, `group_size`, `category`, `start_end_point`
4. `itineraries`, only when WETU sends legs
5. `map`, only when WETU sends routes. Off unless a filter adds it

### Accommodation

1. Finding attachments, when any image option is selected
2. Team member, safari brand and map data (always, on their existing conditions)
3. `destination`, only when the destination type exists
4. `category`, `rooms`, `rating`, `checkin`, `spoken_languages`, `friendly`, `special_interests`, `videos`, `facilities`
5. `featured_image`, `banner_image`, `gallery`

### Destinations

The parent country (`country`) is set before the post is saved, so it stays outside the list.

1. Finding attachments, team member and map data (always, on their existing conditions)
2. `videos`
3. Travel information: `electricity`, `cuisine`, `banking`, `transport`, `dress`, `climate`, `health`, `safety`, `visa`, `additional_info`. Each passes the full selection on, because `strip_tags` changes the result
4. If any image option is selected: find attachments again, then `featured_image`, `banner_image` (also passes the selection on), `gallery`
5. `continent`

The image options must keep this order. The gallery step skips images already used as the featured and banner image.

## Image caption

| WETU description | WETU section name | Saved caption |
|---|---|---|
| Yes | Yes | Section name |
| No | Yes | Section name |
| Yes | No | Description |
| No | No | Empty |

HTML is removed. A field that holds only HTML counts as missing. This applies only when an image is downloaded, not when it is reused.
