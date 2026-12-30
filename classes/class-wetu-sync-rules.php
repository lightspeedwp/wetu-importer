<?php
/**
 * Rules for the automatic WETU tour sync: settings parsing, the schedule and
 * which tours to sync, create or draft.
 *
 * Everything here is a pure function of its arguments, so it can be unit
 * tested without WordPress. WETU_Automation reads the site and WETU, then asks
 * these rules what to do.
 *
 * @package lsx\wetu_importer\classes
 */

namespace lsx\wetu_importer\classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WETU_Sync_Rules class.
 */
class WETU_Sync_Rules {

	/**
	 * Default hour of the day (site time) the sync runs.
	 *
	 * @var int
	 */
	const DEFAULT_HOUR = 1;

	/**
	 * "Tours no longer in WETU" setting: move them to draft.
	 *
	 * @var string
	 */
	const REMOVED_DRAFT = 'draft';

	/**
	 * "Tours no longer in WETU" setting: leave them alone.
	 *
	 * @var string
	 */
	const REMOVED_LEAVE = 'leave';

	/**
	 * Sync status: waiting in the queue.
	 *
	 * @var string
	 */
	const STATUS_QUEUED = 'queued';

	/**
	 * Sync status: the last sync worked.
	 *
	 * @var string
	 */
	const STATUS_OK = 'ok';

	/**
	 * Sync status: the last sync failed.
	 *
	 * @var string
	 */
	const STATUS_FAILED = 'failed';

	/**
	 * Sync status: moved to draft because it is no longer in WETU.
	 *
	 * @var string
	 */
	const STATUS_REMOVED = 'removed';

	/**
	 * Sync status: left as it is because its itinerary is not in WETU's list
	 * of itineraries with a sync tag.
	 *
	 * @var string
	 */
	const STATUS_UNTAGGED = 'untagged';

	/**
	 * Split the "Sync tags" setting into tags.
	 *
	 * Tags are separated by commas. Spaces around a tag are removed, empty
	 * tags are dropped, and a tag repeated in another case is kept once.
	 *
	 * @param mixed $value The setting value.
	 * @return string[]
	 */
	public static function parse_tags( $value ) {
		if ( ! is_string( $value ) ) {
			return array();
		}

		$tags = array();
		foreach ( explode( ',', $value ) as $tag ) {
			$tag = trim( $tag );
			if ( '' !== $tag && ! isset( $tags[ strtolower( $tag ) ] ) ) {
				$tags[ strtolower( $tag ) ] = $tag;
			}
		}

		return array_values( $tags );
	}

	/**
	 * Whether the automatic sync is on.
	 *
	 * It is off unless "Enable Sync" is ticked and at least one sync tag is set.
	 *
	 * @param array<string, mixed> $options The importer settings.
	 * @return bool
	 */
	public static function is_enabled( array $options ) {
		return ! empty( $options['sync_enabled'] )
			&& array() !== self::parse_tags( isset( $options['sync_tags'] ) ? $options['sync_tags'] : '' );
	}

	/**
	 * The "Sync hour" setting as an hour from 0 to 23.
	 *
	 * @param mixed $value The setting value.
	 * @return int
	 */
	public static function sanitize_hour( $value ) {
		if ( is_int( $value ) || ( is_string( $value ) && 1 === preg_match( '/^\d{1,2}$/', trim( $value ) ) ) ) {
			$hour = (int) $value;
			if ( $hour >= 0 && $hour <= 23 ) {
				return $hour;
			}
		}
		return self::DEFAULT_HOUR;
	}

	/**
	 * The "Tours no longer in WETU" setting, draft by default.
	 *
	 * @param mixed $value The setting value.
	 * @return string self::REMOVED_DRAFT or self::REMOVED_LEAVE.
	 */
	public static function sanitize_removed_action( $value ) {
		return self::REMOVED_LEAVE === $value ? self::REMOVED_LEAVE : self::REMOVED_DRAFT;
	}

	/**
	 * Remove the fields the importer settings keep from the sync.
	 *
	 * - "Disable Descriptions" keeps the description of tours, accommodation
	 *   and destinations; "Disable Excerpts" keeps accommodation excerpts. A new
	 *   post still gets them, so it is not created empty.
	 * - "Enable Custom Titles" keeps titles: "title" is removed here, and the
	 *   importer itself leaves the title alone unless "title" is asked for.
	 * - "Disable Featured Image" and "Disable Banner Image" keep destination
	 *   images, even when missing.
	 *
	 * @param string[]             $flags     The fields to sync.
	 * @param string               $post_type tour, accommodation or destination.
	 * @param array<string, mixed> $options   The importer settings.
	 * @param bool                 $is_new    Whether the post is being created.
	 * @return string[]
	 */
	public static function apply_content_settings( array $flags, $post_type, array $options, $is_new = false ) {
		$keep = array(
			'tour'          => array(
				'disable_tour_title'        => array( 'title' ),
				'disable_tour_descriptions' => array( 'description' ),
			),
			'accommodation' => array(
				'disable_accommodation_title'        => array( 'title' ),
				'disable_accommodation_descriptions' => array( 'description' ),
				'disable_accommodation_excerpts'     => array( 'excerpt' ),
			),
			'destination'   => array(
				'disable_destination_title'          => array( 'title' ),
				'disable_destination_descriptions'   => array( 'description' ),
				'disable_destination_image_featured' => array( 'featured_image' ),
				'disable_destination_image_banner'   => array( 'banner_image' ),
			),
		);

		if ( ! isset( $keep[ $post_type ] ) ) {
			return array_values( $flags );
		}

		$remove = array();
		foreach ( $keep[ $post_type ] as $setting => $fields ) {
			if ( empty( $options[ $setting ] ) ) {
				continue;
			}
			foreach ( $fields as $field ) {
				// A new post still gets its description and excerpt.
				if ( $is_new && in_array( $field, array( 'description', 'excerpt' ), true ) ) {
					continue;
				}
				$remove[] = $field;
			}
		}

		return array_values( array_diff( $flags, $remove ) );
	}

	/**
	 * When the sync next runs, and how often after that.
	 *
	 * "daily" runs every day at the hour. "weekly-mon" to "weekly-sun" run
	 * once a week on that day at the hour. A run due right now counts as due,
	 * so a sync is never pushed back a whole day or week by a few seconds.
	 *
	 * @param string             $schedule The "Schedule" setting.
	 * @param int                $hour     The hour, 0 to 23, in $now's timezone.
	 * @param \DateTimeImmutable $now      The current time, in the site's timezone.
	 * @return array{timestamp: int, recurrence: string}
	 */
	public static function next_run( $schedule, $hour, \DateTimeImmutable $now ) {
		$days = array(
			'weekly-mon' => 1,
			'weekly-tue' => 2,
			'weekly-wed' => 3,
			'weekly-thu' => 4,
			'weekly-fri' => 5,
			'weekly-sat' => 6,
			'weekly-sun' => 7,
		);

		$run = $now->setTime( self::sanitize_hour( $hour ), 0, 0 );

		if ( isset( $days[ $schedule ] ) ) {
			$days_ahead = ( $days[ $schedule ] - (int) $run->format( 'N' ) + 7 ) % 7;
			$run        = $run->modify( '+' . $days_ahead . ' days' );
			if ( $run < $now ) {
				$run = $run->modify( '+7 days' );
			}
			return array(
				'timestamp'  => $run->getTimestamp(),
				'recurrence' => 'weekly',
			);
		}

		if ( $run < $now ) {
			$run = $run->modify( '+1 day' );
		}

		return array(
			'timestamp'  => $run->getTimestamp(),
			'recurrence' => 'daily',
		);
	}

	/**
	 * A stored or WETU modified date as a Unix timestamp.
	 *
	 * Older syncs stored a mix of Unix timestamps and WETU date strings, so
	 * both are read. Anything else is 0.
	 *
	 * @param mixed $value The date.
	 * @return int
	 */
	public static function to_timestamp( $value ) {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return 0;
		}
		if ( 1 === preg_match( '/^\d+$/', trim( $value ) ) ) {
			return (int) $value;
		}
		$timestamp = strtotime( $value );
		return false === $timestamp ? 0 : $timestamp;
	}

	/**
	 * Whether a tour needs syncing.
	 *
	 * It does when it has never synced, its last sync failed or never ran,
	 * the sync drafted it, or WETU changed it after the version the site last
	 * synced.
	 *
	 * @param mixed  $stored_modified The tour's lsx_wetu_modified_date.
	 * @param mixed  $wetu_modified   WETU's last_modified for the itinerary.
	 * @param string $sync_status     The tour's last sync status.
	 * @return bool
	 */
	public static function needs_sync( $stored_modified, $wetu_modified, $sync_status = '' ) {
		if ( in_array( $sync_status, array( self::STATUS_FAILED, self::STATUS_REMOVED, self::STATUS_QUEUED, self::STATUS_UNTAGGED ), true ) ) {
			return true;
		}

		$stored = self::to_timestamp( $stored_modified );
		if ( 0 === $stored ) {
			return true;
		}

		return self::to_timestamp( $wetu_modified ) > $stored;
	}

	/**
	 * A WETU itinerary ID from an ID or a WETU itinerary link.
	 *
	 * Links such as https://wetu.com/Itinerary/Landing/<ID> or an itinerary
	 * on a custom WETU domain give the ID in their last path segment.
	 *
	 * @param mixed $value An ID or a link.
	 * @return string The ID, or "" when there is none.
	 */
	public static function parse_wetu_id( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );

		if ( 1 === preg_match( '#^https?://#i', $value ) ) {
			$path  = (string) wp_parse_url( $value, PHP_URL_PATH );
			$parts = array_values( array_filter( explode( '/', $path ), 'strlen' ) );
			$value = empty( $parts ) ? '' : (string) end( $parts );
		}

		return 1 === preg_match( '/^[A-Za-z0-9-]{1,64}$/', $value ) ? $value : '';
	}

	/**
	 * What a "wp wetu sync" argument names: a tour post ID or a WETU itinerary.
	 *
	 * A whole number is a post ID, since WETU itinerary IDs are GUIDs.
	 * Anything else is read as a WETU itinerary ID or link.
	 *
	 * @param mixed $value The argument.
	 * @return array{type: string, id: int|string}|null type "post" with the post ID, type "wetu" with the
	 *                                                  WETU ID, or null when it is neither.
	 */
	public static function parse_sync_target( $value ) {
		if ( is_int( $value ) || ( is_string( $value ) && 1 === preg_match( '/^\d+$/', trim( $value ) ) ) ) {
			$id = (int) $value;
			return $id > 0 ? array(
				'type' => 'post',
				'id'   => $id,
			) : null;
		}

		$wetu_id = self::parse_wetu_id( $value );

		return '' === $wetu_id ? null : array(
			'type' => 'wetu',
			'id'   => $wetu_id,
		);
	}

	/**
	 * The site tour imported from a WETU itinerary.
	 *
	 * When more than one tour has the ID, a published one wins, then the
	 * oldest.
	 *
	 * @param array<int, array<string, mixed>> $site_tours Tours as WETU_Automation::get_site_tours() gives them.
	 * @param string                           $wetu_id    The WETU itinerary ID.
	 * @return array<string, mixed>|null The tour, or null when none has the ID.
	 */
	public static function find_site_tour( array $site_tours, $wetu_id ) {
		$found = null;

		foreach ( $site_tours as $tour ) {
			if ( 0 !== strcasecmp( (string) $tour['wetu_id'], (string) $wetu_id ) ) {
				continue;
			}

			$is_better = null === $found
				|| ( 'publish' === $tour['post_status'] && 'publish' !== $found['post_status'] )
				|| ( ( 'publish' === $tour['post_status'] ) === ( 'publish' === $found['post_status'] ) && (int) $tour['id'] < (int) $found['id'] );

			if ( $is_better ) {
				$found = $tour;
			}
		}

		return $found;
	}

	/**
	 * Whether a WETU itinerary is in the list of itineraries with a sync tag.
	 *
	 * @param array<string, mixed> $wetu_tours WETU's itineraries with a sync tag, keyed by WETU ID.
	 * @param string               $wetu_id    The WETU itinerary ID.
	 * @return bool
	 */
	public static function in_wetu_list( array $wetu_tours, $wetu_id ) {
		foreach ( array_keys( $wetu_tours ) as $key ) {
			if ( 0 === strcasecmp( (string) $key, (string) $wetu_id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Decide what one sync run does.
	 *
	 * @param array<int, array<string, mixed>>    $site_tours     Every tour on the site with a WETU ID, in any
	 *                                                            status except trash: id, wetu_id, post_status,
	 *                                                            modified and sync_status.
	 * @param array<string, array<string, mixed>> $wetu_tours     WETU's itineraries with a sync tag, keyed by WETU ID.
	 * @param string                              $removed_action The "Tours no longer in WETU" setting.
	 * @return array{sync: int[], create: string[], draft: int[], untagged: int[]} Tours to sync, WETU IDs to import
	 *                                                                              as new tours, published tours to
	 *                                                                              move to draft, and tours without a
	 *                                                                              sync tag to mark as left alone.
	 */
	public static function plan( array $site_tours, array $wetu_tours, $removed_action ) {
		$plan = array(
			'sync'     => array(),
			'create'   => array(),
			'draft'    => array(),
			'untagged' => array(),
		);

		// Safeguard: an empty list means WETU failed or returned nothing, so
		// change nothing rather than draft every tour.
		if ( empty( $wetu_tours ) ) {
			return $plan;
		}

		$wetu = array();
		foreach ( $wetu_tours as $wetu_id => $itinerary ) {
			$wetu[ strtolower( (string) $wetu_id ) ] = $itinerary;
		}

		$on_site = array();
		foreach ( $site_tours as $tour ) {
			$key             = strtolower( (string) $tour['wetu_id'] );
			$on_site[ $key ] = true;

			if ( isset( $wetu[ $key ] ) ) {
				// Sync published tours, and tours the sync drafted that are back
				// in WETU. Leave tours an editor keeps as drafts alone.
				$sync_drafted = ! empty( $tour['sync_drafted'] );
				$synced_by_us = 'publish' === $tour['post_status'] || self::STATUS_REMOVED === $tour['sync_status'] || $sync_drafted;
				$modified     = isset( $wetu[ $key ]['last_modified'] ) ? $wetu[ $key ]['last_modified'] : '';

				if ( $synced_by_us && self::needs_sync( $tour['modified'], $modified, $tour['sync_status'] ) ) {
					$plan['sync'][] = (int) $tour['id'];
				}
				continue;
			}

			if ( self::REMOVED_DRAFT === $removed_action && 'publish' === $tour['post_status'] ) {
				$plan['draft'][] = (int) $tour['id'];
				continue;
			}

			// Not moved to draft: mark it, so the tour list says why it is not
			// synced. Tours the sync drafted keep their "Not in WETU" status.
			if ( ! in_array( $tour['sync_status'], array( self::STATUS_REMOVED, self::STATUS_UNTAGGED ), true ) ) {
				$plan['untagged'][] = (int) $tour['id'];
			}
		}

		foreach ( $wetu_tours as $wetu_id => $itinerary ) {
			if ( ! isset( $on_site[ strtolower( (string) $wetu_id ) ] ) ) {
				$plan['create'][] = (string) $wetu_id;
			}
		}

		return $plan;
	}

	/**
	 * Remove request URLs from an error message so an API key is never stored.
	 *
	 * @param string $message Error message.
	 * @return string
	 */
	public static function redact_message( $message ) {
		// Request errors can quote the URL, which carries the API key.
		return preg_replace( '#https?://[^\s"\']+#i', '[url removed]', (string) $message );
	}
}
