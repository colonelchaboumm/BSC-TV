<?php

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/stations.php';
require_once __DIR__ . '/player-live.php';
require_once __DIR__ . '/player-live-music.php';
require_once __DIR__ . '/player-recovery.php';

/** A shared clock and references to existing shows. No video collection or storage. */
final class BSC_TV_Player {
	const CATALOGUE_LIMIT = 1000;
	const CATALOGUE_SCAN_LIMIT = 10000;
	const CATALOGUE_BATCH = 500;
	const SETTINGS = 'bsc_tv_player_settings';
	const STATE = 'bsc_tv_player_clock';
	const MEDIA = '_bsc_tv_player_media';
	const CHANNEL = '_bsc_tv_player_channel';
	const APPROVED = '_bsc_tv_player_was_public';
	const ACCESS = '_bsc_tv_player_access';
	const CACHE = 'bsc_tv_player_catalogue';
	const LOCK = 'bsc_tv_player_lock';

	public static function register() {
		wp_register_style( 'bsc-tv-player', BSC_TV_URL . 'assets/player.css', array(), BSC_TV_VERSION );
		wp_register_script( 'bsc-tv-captions', BSC_TV_URL . 'assets/captions.js', array(), BSC_TV_VERSION, true );
		wp_register_script( 'bsc-tv-player', BSC_TV_URL . 'assets/player.js', array( 'bsc-tv-captions' ), BSC_TV_VERSION, true );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_action( 'save_post', array( __CLASS__, 'invalidate_post' ), 20, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'transition' ), 10, 3 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'invalidate_meta' ), 10, 3 );
		}
		add_shortcode( 'bsc_tv_player', array( __CLASS__, 'render' ) );
	}

	public static function settings() {
		$defaults = 'main' !== BSC_TV_Stations::current() ? array( 'enabled' => false, 'recent' => 'rotation', 'live_priority' => true ) : array();
		$input = (array) get_option( BSC_TV_Stations::key( self::SETTINGS ), $defaults );
		$shorts = in_array( $input['short_programmes'] ?? '', array( 'mixed', 'filtered' ), true ) ? $input['short_programmes'] : 'mixed';
		return array(
			'enabled' => ! empty( $input['enabled'] ),
			'watch_url' => is_scalar( $input['watch_url'] ?? null ) ? BSC_TV_Content::url( $input['watch_url'] ) : BSC_TV_Stations::brand( BSC_TV_Stations::current() )['url'],
			'recent' => in_array( $input['recent'] ?? '', array( 'strong', 'balanced', 'rotation' ), true ) ? $input['recent'] : 'strong',
			'live_priority' => ! empty( $input['live_priority'] ),
			'live_clock' => true,
			'live_lead' => max( 0, min( 30, (int) ( $input['live_lead'] ?? 2 ) ) ),
			'live_wait' => BSC_TV_Player_Live_Music::WAIT_MINUTES,
			'repeat_hours' => max( 0, min( 168, (float) ( $input['repeat_hours'] ?? 6 ) ) ),
			'tolerance' => max( 3, min( 30, (int) ( $input['tolerance'] ?? 8 ) ) ),
			'max_channel_streak' => max( 0, min( 10, (int) ( $input['max_channel_streak'] ?? 3 ) ) ),
			'short_programmes' => $shorts,
			'prefer_full_programmes' => 'mixed' !== $shorts && ( ! array_key_exists( 'prefer_full_programmes', $input ) || ! empty( $input['prefer_full_programmes'] ) ),
			'minimum_programme_minutes' => 'mixed' === $shorts ? 0 : max( 0, min( 120, (int) ( $input['minimum_programme_minutes'] ?? 0 ) ) ),
			'enrich_archives' => ! array_key_exists( 'enrich_archives', $input ) || ! empty( $input['enrich_archives'] ),
			'timezone' => wp_timezone_string(),
			'music' => class_exists( 'BSC_TV_Music' ) ? BSC_TV_Music::settings() : array(),
		);
	}

	public static function invalidate_post( $id, $post ) {
		if ( in_array( $post->post_type, array( BSC_TV_Content::SHOW, BSC_TV_Content::CHANNEL ), true ) ) {
			BSC_TV_Stations::invalidate_catalogues();
			do_action( 'bsc_tv_player_catalogue_changed' );
		}
	}

	public static function invalidate_meta( $meta_id, $post_id, $key ) {
		if ( in_array( $key, array( self::MEDIA, self::CHANNEL, self::APPROVED, self::ACCESS, BSC_TV_Content::DATA, BSC_TV_Content::STATE ), true ) ) {
			BSC_TV_Stations::invalidate_catalogues();
			do_action( 'bsc_tv_player_catalogue_changed' );
		}
	}

	public static function transition( $new, $old, $post ) {
		if ( BSC_TV_Content::SHOW === $post->post_type && 'publish' === $old && BSC_TV_Content::ARCHIVED === $new ) {
			update_post_meta( $post->ID, self::APPROVED, 1 );
		}
		if ( BSC_TV_Content::SHOW === $post->post_type && in_array( $new, array( 'draft', 'pending', 'private', 'trash' ), true ) ) {
			delete_post_meta( $post->ID, self::APPROVED );
		}
		self::invalidate_post( $post->ID, $post );
	}

	public static function resource( $url, $live = false ) {
		$id = BSC_TV_Content::youtube_video_id( $url );
		if ( $id ) {
			return array( 'platform' => 'youtube', 'id' => $id );
		}
		if ( 'twitch' === BSC_TV_Content::platform_for_url( $url ) ) {
			$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
			if ( ! $live && preg_match( '~^videos/([0-9]{1,20})$~D', $path, $match ) ) {
				return array( 'platform' => 'twitch', 'id' => 'v' . $match[1] );
			}
			$channel = $live ? BSC_TV_Content::channel_key( 'twitch', $url ) : '';
			if ( $channel ) {
				return array( 'platform' => 'twitch', 'id' => $channel );
			}
		}
		return array();
	}

	public static function resource_key( $resource ) {
		return $resource['platform'] . ':' . $resource['id'];
	}

	/** Store official API flags without changing editorial content or creating a new show. */
	public static function remember_access( $videos, $now, $unavailable_ids = array() ) {
		if ( ! $videos && ! $unavailable_ids ) { return; }
		$unavailable = array_fill_keys( $unavailable_ids, true );
		$priority = array();
		foreach ( BSC_TV_Stations::choices() as $station => $label ) { $priority += BSC_TV_Stations::run( $station, static function () { return self::catalogue_references(); } ); }
		foreach ( self::catalogue_posts( array_keys( $priority ) ) as $post ) {
			$data = BSC_TV_Content::data( $post->ID );
			$media = (array) get_post_meta( $post->ID, self::MEDIA, true );
			$resource = self::resource( ( $media['url'] ?? '' ) ?: ( $data['url'] ?? '' ) );
			if ( ! $resource || 'youtube' !== $resource['platform'] ) { continue; }
			$video = $videos[ $resource['id'] ] ?? array();
			if ( ! isset( $unavailable[ $resource['id'] ] ) && ! isset( $video['age_restricted'] ) && ! isset( $video['available'] ) ) { continue; }
			$key = self::resource_key( $resource );
			$previous = (array) get_post_meta( $post->ID, self::ACCESS, true );
			$access = ( $previous['key'] ?? '' ) === $key ? $previous : array();
			if ( isset( $video['age_restricted'] ) ) { $access['age_restricted'] = (bool) $video['age_restricted']; }
			if ( isset( $video['embeddable'] ) ) { $access['embeddable'] = (bool) $video['embeddable']; }
			if ( isset( $unavailable[ $resource['id'] ] ) ) { $access['available'] = false; }
			elseif ( isset( $video['available'] ) ) { $access['available'] = (bool) $video['available']; }
			$access['key'] = $key; $access['checked_at'] = $now;
			update_post_meta( $post->ID, self::ACCESS, $access );
		}
	}

	private static function catalogue() {
		$catalogue = self::base_catalogue();
		if ( class_exists( 'BSC_TV_Music' ) ) {
			$music = BSC_TV_Music::pool();
			if ( $music ) {
				$deadlines = array();
				foreach ( $catalogue['channels'] as $channel ) {
					foreach ( $channel['state']['schedule'] ?? array() as $event ) { if ( 'upcoming' === ( $event['status'] ?? '' ) && ! empty( $event['start'] ) ) { $deadlines[] = (int) $event['start']; } }
				}
				foreach ( $music as &$item ) { $item['music_deadlines'] = array_slice( $deadlines, 0, 200 ); } unset( $item );
			}
			$catalogue['pool'] += $music;
			$catalogue['music_active'] = (bool) $music;
		}
		return $catalogue;
	}

	private static function base_catalogue() {
		$cached = get_transient( BSC_TV_Stations::key( self::CACHE ) );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$channels = array();
		foreach ( BSC_TV_Content::posts( BSC_TV_Content::CHANNEL ) as $post ) {
			$data = BSC_TV_Content::data( $post->ID );
			if ( ! BSC_TV_Stations::allows_channel( $post->ID, $data ) ) { continue; }
			$key = BSC_TV_Content::channel_key( $data['platform'] ?? '', $data['url'] ?? '' );
			if ( ! $key || ! in_array( $data['platform'], array( 'youtube', 'twitch' ), true ) ) {
				continue;
			}
			$channels[ $post->ID ] = array(
				'id' => $post->ID, 'key' => $key, 'name' => get_the_title( $post ), 'data' => $data,
				'config' => (array) get_post_meta( $post->ID, self::CHANNEL, true ), 'state' => BSC_TV_Sync::state( $post->ID, $key ),
			);
		}
		foreach ( $channels as &$channel ) { foreach ( array( 'schedule', 'live' ) as $kind ) { $channel['state'][ $kind ] = array_values( array_filter( $channel['state'][ $kind ] ?? array(), array( 'BSC_TV_Stations', 'allows_show' ) ) ); } } unset( $channel );
		$pool = array();
		$blocked = array();
		$manual_live = array();
		$manual_upcoming = array();
		$protected = self::catalogue_references(); $buckets = array(); $source_sizes = array(); $seen_resources = array();
		// Only the existing catalogue is queried. Drafts, private and trash never participate.
		foreach ( self::catalogue_posts( array_keys( $protected ) ) as $post ) {
			$data = BSC_TV_Content::data( $post->ID );
			if ( ! BSC_TV_Stations::allows_show( $data ) ) { continue; }
			$media = (array) get_post_meta( $post->ID, self::MEDIA, true );
			$url = $media['url'] ?? '';
			$url = $url ?: ( $data['url'] ?? '' );
			$resource = self::resource( $url );
			$video_id = BSC_TV_Content::youtube_video_id( $data['url'] ?? '' );
			$source = self::resource( $data['url'] ?? '' );
			$state = BSC_TV_Sync::state( $post->ID, $video_id ?: ( $source ? self::resource_key( $source ) : '' ) );
			$video = $state['video'] ?? $data;
			$same_video = ! $media || empty( $media['url'] ) || self::resource( $data['url'] ?? '' ) === $resource;
			if ( $resource ) {
				$access = (array) get_post_meta( $post->ID, self::ACCESS, true );
				$resource_key = self::resource_key( $resource );
				$same_access = ( $access['key'] ?? '' ) === $resource_key;
				$manual_restriction = ! empty( $media['age_restricted'] ) && ( $media['restriction_key'] ?? '' ) === $resource_key;
				$age_restricted = $same_access ? ! empty( $access['age_restricted'] ) : ( $same_video && ! empty( $video['age_restricted'] ) );
				$embedding_denied = $same_access && isset( $access['embeddable'] ) ? false === $access['embeddable'] : ( $same_video && false === ( $video['embeddable'] ?? null ) );
				$unavailable = $same_access && false === ( $access['available'] ?? null );
				if ( $manual_restriction || $age_restricted || $embedding_denied || $unavailable ) { $blocked[ $resource_key ] = true; }
			}
			$channel_id = (int) ( $data['channel_id'] ?? $data['origin_channel'] ?? 0 );
			if ( ! isset( $channels[ $channel_id ] ) ) {
				$matches = array_filter( $channels, static function ( $channel ) use ( $data, $video ) {
					return BSC_TV_Content::channel_identity( $channel['data']['platform'], $channel['data']['url'] ) === BSC_TV_Content::channel_identity( $data['platform'] ?? '', $data['url'] ?? '' ) ||
						( ! empty( $video['channel_id'] ) && $video['channel_id'] === ( $channel['state']['channel_id'] ?? '' ) );
				} );
				$channel_id = 1 === count( $matches ) ? key( $matches ) : 0;
			}
			$channel = $channels[ $channel_id ] ?? array();
			if ( ( 'main' !== BSC_TV_Stations::current() && ! $channel ) || ! BSC_TV_Stations::allows_show( $video ) ) { continue; }
			if ( ! empty( $data['channel_id'] ) && ! $channel ) {
				continue;
			}
			$base = array( 'show_id' => $post->ID, 'channel_id' => $channel_id, 'title' => get_the_title( $post ), 'creator' => $data['creator'] ?? '', 'bdd_id' => $data['bdd_id'] ?? 0 );
			if ( 'publish' === $post->post_status && $channel && 'upcoming' === ( $video['status'] ?? '' ) && 'cancelled' !== ( $data['status'] ?? '' ) ) {
				$manual_upcoming[] = $base + array( 'event' => $video );
			}
			if ( 'publish' === $post->post_status && $channel && 'live' === ( $video['status'] ?? '' ) && ! empty( $state['live_at'] ) && $video_id ) {
				$manual_live[] = $base + array( 'event' => $video, 'confirmed_at' => $state['live_at'] );
			}
			$mode = $media['mode'] ?? 'auto';
			if ( ! $resource || 'no' === $mode || 'cancelled' === ( $data['status'] ?? '' ) || ( $channel && isset( $channel['config']['replays'] ) && ! $channel['config']['replays'] ) ) {
				continue;
			}
			// An old archived draft must not become public through the new widget.
			$approved = 'publish' === $post->post_status || get_post_meta( $post->ID, self::APPROVED, true ) || ( get_post_meta( $post->ID, BSC_TV_Library::ORIGIN, true ) && ! get_post_meta( $post->ID, BSC_TV_Library::FEED, true ) && $channel );
			$automatic = $approved && ! empty( $video['playable'] ) && 'ended' === ( $video['status'] ?? '' );
			if ( 'yes' !== $mode && ! $automatic ) {
				continue;
			}
			if ( isset( $blocked[ self::resource_key( $resource ) ] ) ) { continue; }
			$duration = (int) ( $media['duration'] ?? 0 );
			$duration = $duration ?: ( $same_video ? (int) ( $video['duration'] ?? 0 ) : 0 );
			$published = (int) ( $media['published_at'] ?? 0 );
			$published = $published ?: ( $same_video ? (int) ( $video['published_at'] ?? 0 ) : 0 );
			if ( $duration < 1 || $duration > DAY_IN_SECONDS || ! $published ) {
				continue;
			}
			$key = self::resource_key( $resource );
			if ( isset( $seen_resources[ $key ] ) ) {
				continue;
			}
			$seen_resources[ $key ] = true;
			$pool[ $key ] = $base + array( 'key' => $key, 'resource' => $resource, 'duration' => $duration, 'published_at' => $published, 'premiere' => ! empty( $media['premiere'] ), 'creator_key' => (string) ( $base['bdd_id'] ?: ( $channel['data']['bdd_id'] ?? 0 ) ?: ( $channel_id ?: sanitize_title( $base['creator'] ) ?: $key ) ) );
			$bucket = self::mix_channel( $pool[ $key ] );
			$source_sizes[ $bucket ] = 1 + ( $source_sizes[ $bucket ] ?? 0 );
			if ( ! isset( $protected[ $post->ID ] ) ) { $buckets[ $bucket ][ $key ] = true; }
			if ( count( $pool ) > self::CATALOGUE_LIMIT ) {
				$largest = null;
				foreach ( $buckets as $source => $keys ) { if ( $keys && ( null === $largest || $source_sizes[ $source ] > $source_sizes[ $largest ] ) ) { $largest = $source; } }
				if ( null !== $largest ) { $remove = array_key_last( $buckets[ $largest ] ); unset( $pool[ $remove ], $buckets[ $largest ][ $remove ] ); --$source_sizes[ $largest ]; }
			}
		}
		$pool = array_diff_key( $pool, $blocked );
		$result = array( 'pool' => $pool, 'channels' => $channels, 'manual_live' => $manual_live, 'manual_upcoming' => $manual_upcoming, 'blocked' => $blocked );
		set_transient( BSC_TV_Stations::key( self::CACHE ), $result, MINUTE_IN_SECONDS );
		return $result;
	}

	/** Only the actual slot and editorial commitments are pinned, never the automatic tail. */
	private static function catalogue_references() {
		$state = (array) get_option( BSC_TV_Stations::key( self::STATE ), array() );
		$ids = array( $state['vod']['show_id'] ?? 0, $state['live']['show_id'] ?? 0, $state['live_backup']['show_id'] ?? 0 );
		foreach ( $state['plan'] ?? array() as $row ) { if ( $row['fixed'] ?? true ) { $ids[] = $row['show_id'] ?? 0; } }
		$ids = array_merge( $ids, $state['manual'] ?? array() );
		return array_fill_keys( array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, self::CATALOGUE_LIMIT ), true );
	}

	/** Page existing posts before station filtering, with a bounded catalogue and primed metadata. */
	private static function catalogue_posts( $priority_ids = array() ) {
		$args = array( 'post_type' => BSC_TV_Content::SHOW, 'post_status' => array( 'publish', BSC_TV_Content::ARCHIVED ), 'has_password' => false, 'posts_per_page' => self::CATALOGUE_BATCH, 'orderby' => array( 'modified' => 'DESC', 'ID' => 'DESC' ), 'update_post_term_cache' => false );
		$seen = array();
		foreach ( array_chunk( $priority_ids, self::CATALOGUE_BATCH ) as $ids ) {
			foreach ( get_posts( $args + array( 'post__in' => $ids ) ) as $post ) { $seen[ $post->ID ] = true; yield $post; }
		}
		for ( $page = 1; $page <= self::CATALOGUE_SCAN_LIMIT / self::CATALOGUE_BATCH; ++$page ) {
			$posts = get_posts( $args + array( 'paged' => $page ) );
			foreach ( $posts as $post ) { if ( ! isset( $seen[ $post->ID ] ) ) { $seen[ $post->ID ] = true; yield $post; } }
			if ( count( $posts ) < self::CATALOGUE_BATCH ) { break; }
		}
	}

	public static function media() {
		return self::catalogue()['pool'];
	}
	public static function statistics() {
		$catalogue = self::base_catalogue();
		return array( 'sources' => count( $catalogue['channels'] ), 'replays' => count( $catalogue['pool'] ), 'shorts' => count( array_filter( $catalogue['pool'], static function ( $row ) { return $row['duration'] <= 180; } ) ) );
	}

	/** Enrich at most 50 already-known archives in the existing daily videos.list batch. */
	public static function enrichment_ids( $now ) {
		if ( ! self::settings()['enabled'] ) {
			return array();
		}
		$pending = array();
		foreach ( get_posts( array( 'post_type' => BSC_TV_Content::SHOW, 'post_status' => array( 'publish', BSC_TV_Content::ARCHIVED ), 'posts_per_page' => 1000, 'has_password' => false, 'orderby' => 'modified', 'order' => 'DESC' ) ) as $post ) {
			$data = BSC_TV_Content::data( $post->ID );
			$media = (array) get_post_meta( $post->ID, self::MEDIA, true );
			$video_id = BSC_TV_Content::youtube_video_id( $data['url'] ?? '' );
			$channel_id = (int) ( $data['channel_id'] ?? $data['origin_channel'] ?? 0 );
			$channel = BSC_TV_Content::public_channel( $channel_id );
			$approved = 'publish' === $post->post_status || get_post_meta( $post->ID, self::APPROVED, true ) || ( $channel && get_post_meta( $post->ID, BSC_TV_Library::ORIGIN, true ) && ! get_post_meta( $post->ID, BSC_TV_Library::FEED, true ) );
			$allowed = $channel ? (array) get_post_meta( $channel_id, self::CHANNEL, true ) : array();
			$state = BSC_TV_Sync::state( $post->ID, $video_id );
			if ( $video_id && $approved && 'ended' === ( $data['status'] ?? '' ) && 'no' !== ( $media['mode'] ?? 'auto' ) && empty( $media['url'] ) && ( ! isset( $allowed['replays'] ) || $allowed['replays'] ) && ( ! $channel_id || $channel ) && $now - ( $state['live_at'] ?? 0 ) >= DAY_IN_SECONDS ) {
				$pending[ $post->ID ] = array( 'id' => $video_id, 'checked' => $state['live_at'] ?? 0 );
			}
		}
		uasort( $pending, static function ( $a, $b ) { return $a['checked'] <=> $b['checked']; } );
		return array_map( static function ( $entry ) { return $entry['id']; }, array_slice( $pending, 0, 50, true ) );
	}

	private static function lives( $catalogue, $settings, $now, $active = null ) {
		$music_active = ! empty( $settings['music']['enabled'] ) || ! empty( $catalogue['music_active'] );
		if ( ( ! $settings['live_priority'] && ! $music_active ) || empty( BSC_TV_Sync::settings()['live_enabled'] ) ) {
			return array();
		}
		$lives = array();
		$entries = $catalogue['manual_live'];
		foreach ( $catalogue['channels'] as $channel ) {
			foreach ( $channel['state']['live'] ?? array() as $event ) {
				$entries[] = array( 'channel_id' => $channel['id'], 'event' => $event, 'confirmed_at' => $channel['state']['live_at'] ?? 0 );
			}
		}
		foreach ( $entries as $entry ) {
			$channel = $catalogue['channels'][ $entry['channel_id'] ] ?? null;
			$event = $entry['event'];
			if ( ! empty( $event['age_restricted'] ) || false === ( $event['embeddable'] ?? null ) ) { continue; }
			if ( ! $channel || ( isset( $channel['config']['live'] ) && ! $channel['config']['live'] ) || empty( $entry['confirmed_at'] ) || $entry['confirmed_at'] > $now + 30 || empty( $event['start'] ) || $event['start'] > $now || in_array( $event['status'] ?? '', array( 'ended', 'cancelled', 'upcoming' ), true ) ) {
				continue;
			}
			$resource = self::resource( $event['url'] ?? '', true );
			if ( ! $resource || isset( $catalogue['blocked'][ self::resource_key( $resource ) ] ) ) {
				continue;
			}
			$key = 'live:' . self::resource_key( $resource ) . ':' . ( $event['id'] ?? $event['start'] );
			// A newer successful channel check supersedes an older manually tracked show.
			if ( ! empty( $entry['show_id'] ) && ( $channel['state']['live_at'] ?? 0 ) > $entry['confirmed_at'] && empty( $channel['state']['live_error'] ) && ! in_array( self::resource_key( $resource ), array_map( static function ( $row ) { $r = self::resource( $row['url'] ?? '', true ); return $r ? self::resource_key( $r ) : ''; }, $channel['state']['live'] ?? array() ), true ) ) { continue; }
			$ongoing = ! empty( $settings['live_clock'] ) && $key === ( $active['key'] ?? '' ) && $entry['confirmed_at'] >= ( $active['confirmed_at'] ?? 0 );
			$lease = $ongoing ? BSC_TV_Player_Live::STALE_MINUTES * MINUTE_IN_SECONDS : BSC_TV_Sync::MAX_LIVE_AGE;
			if ( $now - $entry['confirmed_at'] >= $lease ) { continue; }
			$lives[ $key ] = array( 'key' => $key, 'resource' => $resource, 'channel_id' => $channel['id'], 'show_id' => $entry['show_id'] ?? 0, 'title' => $event['title'], 'image' => BSC_TV_Content::url( $event['image'] ?? '' ), 'start' => (int) $event['start'], 'end' => 0, 'confirmed_at' => $entry['confirmed_at'], 'priority' => (int) ( $channel['config']['priority'] ?? 50 ) );
		}
		return $lives;
	}

	private static function bucket( $published, $now, $mode ) {
		$age = max( 0, $now - $published );
		if ( 'rotation' === $mode ) {
			return 0;
		}
		if ( 'balanced' === $mode ) {
			return $age <= WEEK_IN_SECONDS ? 0 : 1;
		}
		foreach ( array( DAY_IN_SECONDS, 3 * DAY_IN_SECONDS, WEEK_IN_SECONDS, 14 * DAY_IN_SECONDS, 30 * DAY_IN_SECONDS ) as $bucket => $limit ) {
			if ( $age <= $limit ) {
				return $bucket;
			}
		}
		return 5;
	}

	/** Minimum duration applies to automatic beer programmes, never musical interludes. */
	public static function minimum_programme_seconds( $settings ) {
		return max( 0, min( 120, (int) ( $settings['minimum_programme_minutes'] ?? 0 ) ) ) * MINUTE_IN_SECONDS;
	}

	public static function automatic_programme( $media, $settings ) {
		return empty( $media['music'] ) && $media['duration'] >= self::minimum_programme_seconds( $settings );
	}

	/** Explicit editorial reservations and manual priorities can still use short formats. */
	public static function slot_allowed( $row, $media, $settings, $manual = array() ) {
		return ! empty( $media['music'] ) || ! empty( $row['music'] ) || ( $row['fixed'] ?? true ) || in_array( $media['show_id'], $manual, true ) || ( self::automatic_programme( $media, $settings ) && $row['end'] - $row['start'] >= self::minimum_programme_seconds( $settings ) );
	}

	/** Pure selection; forecast and transitions use exactly the same rules. */
	public static function select( $pool, $state, $settings, $now ) {
		$candidates = array();
		foreach ( $pool as $key => $media ) {
			if ( ! empty( $media['music'] ) ) { continue; }
			if ( ! self::automatic_programme( $media, $settings ) && ! in_array( $media['show_id'], $state['manual'] ?? array(), true ) ) { continue; }
			$last = $state['history'][ $key ]['end'] ?? 0;
			$available = max( $media['published_at'], $last ? $last + (int) ( $settings['repeat_hours'] * HOUR_IN_SECONDS ) : 0 );
			$candidates[] = $media + array( 'available' => max( $now, $available ), 'last' => $last );
		}
		if ( ! $candidates ) {
			return null;
		}
		$first_time = min( array_column( $candidates, 'available' ) );
		$candidates = array_values( array_filter( $candidates, static function ( $item ) use ( $first_time ) { return $item['available'] === $first_time; } ) );
		foreach ( $state['manual'] ?? array() as $show_id ) {
			foreach ( $candidates as $candidate ) {
				if ( $show_id === $candidate['show_id'] ) {
					return $candidate + array( 'fixed' => true );
				}
			}
		}
		$maximum = $settings['max_channel_streak'] ?? 0;
		if ( $maximum > 0 && ( $state['channel_streak'] ?? 1 ) >= $maximum && ! empty( $state['last_channel'] ) ) {
			$alternatives = array_values( array_filter( $candidates, static function ( $item ) use ( $state ) { return self::mix_channel( $item ) !== $state['last_channel']; } ) );
			if ( $alternatives ) { $candidates = $alternatives; }
		}
		// Editorial/manual choices and the source-diversity limit take priority over this preference.
		if ( ! empty( $settings['prefer_full_programmes'] ) ) {
			$full = array_values( array_filter( $candidates, static function ( $item ) { return $item['duration'] >= 5 * MINUTE_IN_SECONDS; } ) );
			if ( $full ) { $candidates = $full; }
		}
		$bounds = self::day_bounds( $first_time, $settings['timezone'] ?? 'UTC' );
		$usage = array();
		$plays = array();
		$records = $state['aired'] ?? array();
		if ( ! $records && ! empty( $state['vod'] ) ) { $records[] = $state['vod']; }
		foreach ( $records as $row ) {
			if ( ! empty( $row['live'] ) ) { continue; }
			$seconds = max( 0, min( $row['end'], $bounds[1], $first_time ) - max( $row['start'], $bounds[0] ) );
			if ( ! $seconds ) { continue; }
			$channel = $row['mix_channel'] ?? self::mix_channel( $pool[ $row['key'] ] ?? $row );
			$usage[ $channel ] = ( $usage[ $channel ] ?? 0 ) + $seconds;
			$plays[ $row['key'] ] = ( $plays[ $row['key'] ] ?? 0 ) + 1;
		}
		$seed = ( $state['rotation_seed'] ?? 'bsc-tv' ) . ':' . $bounds[0] . ':' . $first_time;
		$ranks = array();
		foreach ( $candidates as $candidate ) { $ranks[ $candidate['key'] ] = hash( 'sha256', $seed . $candidate['key'] ); }
		$last_show = $state['last_show'] ?? $state['vod']['key'] ?? '';
		usort( $candidates, static function ( $a, $b ) use ( $settings, $first_time, $plays, $ranks, $last_show ) {
			return ( $plays[ $a['key'] ] ?? 0 ) <=> ( $plays[ $b['key'] ] ?? 0 ) ?: ( $a['key'] === $last_show ) <=> ( $b['key'] === $last_show ) ?: ( $a['last'] > 0 ) <=> ( $b['last'] > 0 ) ?: self::bucket( $a['published_at'], $first_time, $settings['recent'] ) <=> self::bucket( $b['published_at'], $first_time, $settings['recent'] ) ?: strcmp( $ranks[ $a['key'] ], $ranks[ $b['key'] ] );
		} );
		$channels = array();
		foreach ( $candidates as $candidate ) { $channel = self::mix_channel( $candidate ); if ( ! isset( $channels[ $channel ] ) ) { $channels[ $channel ] = $candidate; } }
		uksort( $channels, static function ( $a, $b ) use ( $usage, $channels, $settings, $first_time, $seed, $state ) {
			return ( $usage[ $a ] ?? 0 ) <=> ( $usage[ $b ] ?? 0 ) ?: ( $a === ( $state['last_channel'] ?? '' ) ) <=> ( $b === ( $state['last_channel'] ?? '' ) ) ?: ( $channels[ $a ]['creator_key'] === ( $state['last_creator'] ?? '' ) ) <=> ( $channels[ $b ]['creator_key'] === ( $state['last_creator'] ?? '' ) ) ?: self::bucket( $channels[ $a ]['published_at'], $first_time, $settings['recent'] ) <=> self::bucket( $channels[ $b ]['published_at'], $first_time, $settings['recent'] ) ?: ( $channels[ $a ]['last'] > 0 ) <=> ( $channels[ $b ]['last'] > 0 ) ?: strcmp( hash( 'sha256', $seed . $a ), hash( 'sha256', $seed . $b ) );
		} );
		return reset( $channels );
	}

	public static function mix_channel( $media ) {
		return ! empty( $media['channel_id'] ) ? 'channel:' . $media['channel_id'] : 'creator:' . ( $media['creator_key'] ?? $media['key'] );
	}

	public static function day_bounds( $timestamp, $timezone = 'UTC', $days = 1 ) {
		$date = ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( new DateTimeZone( $timezone ?: 'UTC' ) )->setTime( 0, 0 );
		return array( $date->getTimestamp(), $date->modify( '+' . (int) $days . ' days' )->getTimestamp() );
	}

	public static function log_slot( &$state, $slot, $start = null, $end = null, $live = false ) {
		$row = $slot;
		$row['start'] = $start ?? $slot['start'];
		$row['end'] = $end ?? $slot['end'];
		$row['live'] = $live;
		$row['mix_channel'] = $slot['mix_channel'] ?? self::mix_channel( $slot );
		$state['aired'][] = $row;
		$cutoff = $row['start'] - 3 * DAY_IN_SECONDS;
		$state['aired'] = array_slice( array_values( array_filter( $state['aired'], static function ( $entry ) use ( $cutoff ) { return ! $entry['end'] || $entry['end'] >= $cutoff; } ) ), -500 );
	}

	/** A persisted future slot has priority over the automatic rotation. */
	public static function select_next( $pool, $state, $settings, $cursor ) {
		$next = self::select_programme( $pool, $state, $settings, $cursor );
		if ( ! empty( $settings['music']['enabled'] ) && class_exists( 'BSC_TV_Music' ) ) {
			$music = BSC_TV_Music::between( $next, $pool, $state, $settings, $cursor );
			if ( $music ) { return $music; }
		}
		return $next;
	}

	private static function select_programme( $pool, $state, $settings, $cursor ) {
		foreach ( $state['plan'] ?? array() as $row ) {
			if ( empty( $row['id'] ) || ! isset( $pool[ $row['key'] ] ) ) {
				continue;
			}
			$media = $pool[ $row['key'] ];
			if ( ! self::slot_allowed( $row, $media, $settings, $state['manual'] ?? array() ) ) { continue; }
			if ( ! empty( $row['music'] ) ) { $media['music'] = $row['music']; $media['duration'] = $row['end'] - $row['start']; }
			$fixed = $row['fixed'] ?? true;
			$last = $state['history'][ $row['key'] ]['end'] ?? 0;
			$repeat = ! empty( $media['music'] ) ? ( $settings['music']['repeat_hours'] ?? 6 ) : $settings['repeat_hours'];
			$available = max( $cursor, $row['start'], $media['published_at'], $last ? $last + (int) ( $repeat * HOUR_IN_SECONDS ) : 0 );
			foreach ( $state['manual'] ?? array() as $show_id ) {
				foreach ( $pool as $priority ) {
					if ( $priority['show_id'] !== $show_id ) { continue; }
					$previous = $state['history'][ $priority['key'] ]['end'] ?? 0;
					$start = max( $cursor, $priority['published_at'], $previous ? $previous + (int) ( $settings['repeat_hours'] * HOUR_IN_SECONDS ) : 0 );
					if ( $start <= $available && $priority['key'] !== $row['key'] ) {
						return $priority + array( 'available' => $start, 'fixed' => true );
					}
					if ( $start <= $available ) { $fixed = true; break 2; }
				}
			}
			return $media + array( 'available' => $available, 'plan_id' => $row['id'], 'plan_end' => $row['end'], 'fixed' => $fixed );
		}
		return self::select( $pool, $state, $settings, $cursor );
	}

	public static function shift_plan( &$state, $seconds ) {
		foreach ( $state['plan'] ?? array() as $index => $row ) {
			$state['plan'][ $index ]['start'] += $seconds;
			$state['plan'][ $index ]['end'] += $seconds;
		}
	}

	public static function begin( $media, &$state ) {
		$slot = array_intersect_key( $media, array_fill_keys( array( 'show_id', 'key', 'resource', 'channel_id', 'premiere', 'music', 'recovery' ), true ) );
		$slot['start'] = $media['available'];
		$slot['end'] = $slot['start'] + $media['duration'];
		$slot['fixed'] = ! empty( $media['fixed'] );
		$slot['mix_channel'] = self::mix_channel( $media );
		if ( class_exists( 'BSC_TV_Music' ) ) { BSC_TV_Music::begun( $state, $slot ); }
		if ( isset( $media['plan_id'] ) ) {
			$slot['id'] = $media['plan_id'];
			$index = array_search( $media['plan_id'], array_column( $state['plan'], 'id' ), true );
			$state['plan'] = array_slice( $state['plan'], $index + 1 );
			$delay = max( 0, $slot['end'] - $media['plan_end'] );
			if ( ! empty( $media['music'] ) ) { BSC_TV_Music::delay_automatic( $state, $delay ); } else { self::shift_plan( $state, $delay ); }
		} elseif ( ! empty( $state['plan'] ) ) {
			$delay = max( 0, $slot['end'] - $state['plan'][0]['start'] );
			if ( ! empty( $media['music'] ) ) { BSC_TV_Music::delay_automatic( $state, $delay ); } else { self::shift_plan( $state, $delay ); }
		}
		$slot['premiere'] = $slot['premiere'] && empty( $state['premiered'][ $media['key'] ] );
		$state['premiered'][ $media['key'] ] = true;
		$state['history'][ $media['key'] ] = array( 'end' => $slot['end'] );
		if ( empty( $media['music'] ) ) {
			$channel = self::mix_channel( $media );
			$state['channel_streak'] = ( $state['last_channel'] ?? '' ) === $channel ? 1 + ( $state['channel_streak'] ?? 1 ) : 1;
			$state['last_creator'] = $media['creator_key'];
			$state['last_channel'] = $channel;
			$state['last_show'] = $media['key'];
		}
		self::log_slot( $state, $slot );
		$state['manual'] = array_values( array_diff( $state['manual'] ?? array(), array( $media['show_id'] ) ) );
		return $slot;
	}

	/** Only this state, stored under a database lock, determines the common antenna. */
	public static function advance( $state, $pool, $lives, $settings, $now ) {
		if ( ! empty( $settings['live_clock'] ) ) { return BSC_TV_Player_Live::advance( $state, $pool, $lives, $settings, $now ); }
		if ( class_exists( 'BSC_TV_Music' ) ) { $state = BSC_TV_Music::reconcile( $state, $pool, $settings, $now ); }
		$selection_settings = $settings;
		if ( $lives ) {
			$selection_settings['music']['enabled'] = false;
			$state['plan'] = array_values( array_filter( $state['plan'] ?? array(), static function ( $row ) { return empty( $row['music'] ); } ) );
		}
		$state += array( 'vod' => null, 'live' => null, 'paused_at' => 0, 'history' => array(), 'manual' => array(), 'plan' => array(), 'last_creator' => '', 'premiered' => array() );
		if ( empty( $state['rotation_seed'] ) ) { $state['rotation_seed'] = bin2hex( random_bytes( 16 ) ); }
		if ( ! empty( $settings['music']['enabled'] ) && empty( $state['music_seed'] ) ) { $state['music_seed'] = bin2hex( random_bytes( 16 ) ); }
		if ( empty( $state['aired'] ) && ! empty( $state['vod'] ) ) { self::log_slot( $state, $state['vod'] ); }
		$state['plan'] = array_values( array_filter( $state['plan'], static function ( $row ) use ( $pool ) { return isset( $pool[ $row['key'] ] ); } ) );
		if ( $state['vod'] && ! isset( $pool[ $state['vod']['key'] ] ) ) {
			foreach ( $state['aired'] ?? array() as $index => $row ) { if ( $row['key'] === $state['vod']['key'] && $row['end'] > $now ) { $state['aired'][ $index ]['end'] = $now; } }
			$state['vod'] = null;
		}
		if ( $state['live'] && ! isset( $lives[ $state['live']['key'] ] ) ) {
			foreach ( $state['aired'] ?? array() as $index => $row ) {
				if ( ! empty( $row['live'] ) && $row['key'] === $state['live']['key'] && ! $row['end'] ) { $state['aired'][ $index ]['end'] = $now; }
			}
			$pause = $state['paused_at'] ? max( 0, $now - $state['paused_at'] ) : 0;
			self::shift_plan( $state, $pause );
			if ( $state['vod'] && $state['paused_at'] ) {
				$state['vod']['start'] += $pause;
				$state['vod']['end'] += $pause;
				$state['history'][ $state['vod']['key'] ]['end'] = $state['vod']['end'];
				self::log_slot( $state, $state['vod'], $now );
				if ( class_exists( 'BSC_TV_Music' ) ) { BSC_TV_Music::begun( $state, $state['vod'] ); }
			}
			$state['live'] = null;
			$state['paused_at'] = 0;
			if ( ! empty( $settings['music']['enabled'] ) ) { $state['plan_source'] = ''; }
		}
		if ( $state['live'] ) {
			return $state;
		}
		// After an intentional gap, a late visitor must join at the planned offset.
		if ( class_exists( 'BSC_TV_Music' ) && ! empty( $state['vod'] ) ) { BSC_TV_Music::tally( $state, $state['vod'], $now ); }
		$cursor = $state['vod']['end'] ?? ( $state['plan'][0]['start'] ?? $now );
		for ( $count = 0; $count < 200 && ( ! $state['vod'] || $state['vod']['end'] <= $now ); ++$count ) {
			$media = self::select_next( $pool, $state, $selection_settings, $cursor );
			if ( $media && $media['available'] > $now ) {
				$state['vod'] = null;
				break;
			}
			$state['vod'] = $media ? self::begin( $media, $state ) : null;
			if ( class_exists( 'BSC_TV_Music' ) && $state['vod'] ) { BSC_TV_Music::tally( $state, $state['vod'], $now ); }
			if ( ! $state['vod'] ) {
				break;
			}
			$cursor = $state['vod']['end'];
		}
		// Bound work after months without a visitor or cron; never replay a stale slot.
		if ( $state['vod'] && $state['vod']['end'] <= $now ) {
			$state['plan'] = array_values( array_filter( $state['plan'], static function ( $row ) use ( $now ) { return $row['end'] > $now; } ) );
			$media = self::select_next( $pool, $state, $selection_settings, $now );
			$state['vod'] = $media ? self::begin( $media, $state ) : null;
		}
		if ( $lives ) {
			if ( ! empty( $state['vod']['music'] ) ) {
				if ( 'finish' === ( $settings['music']['live_policy'] ?? '' ) && $state['vod']['end'] > $now ) { return $state; }
				BSC_TV_Music::interrupt( $state, $now );
			}
			usort( $lives, static function ( $a, $b ) { return $b['priority'] <=> $a['priority'] ?: $a['start'] <=> $b['start'] ?: strcmp( $a['key'], $b['key'] ); } );
			$state['live'] = $lives[0];
			$state['paused_at'] = $now;
			foreach ( $state['aired'] ?? array() as $index => $row ) {
				if ( empty( $row['live'] ) && $row['start'] <= $now && $row['end'] > $now ) { $state['aired'][ $index ]['end'] = $now; }
			}
			self::log_slot( $state, $state['live'], $now, 0, true );
		}
		$state['history'] = array_filter( $state['history'], static function ( $entry ) use ( $now ) { return $entry['end'] >= $now - 8 * DAY_IN_SECONDS; } );
		return $state;
	}

	private static function decorate( $item, $catalogue, $now, $live = false ) {
		if ( ! $item ) {
			return null;
		}
		if ( ! empty( $item['standby'] ) ) {
			$waiting = BSC_TV_Player_Live::decorate( $item, self::settings(), $now );
			if ( ! empty( $waiting['waiting_music'] ) ) { return $waiting; }
			$channel = $catalogue['channels'][ $item['channel_id'] ?? 0 ] ?? array();
			$profile = BSC_TV_Content::profile( $channel['data']['bdd_id'] ?? 0 );
			$waiting['creator'] = $profile['name'] ?? $channel['name'] ?? '';
			$waiting['profile_url'] = BSC_TV_Content::url( $profile['permalink'] ?? '' );
			$waiting['avatar'] = BSC_TV_Content::url( $profile['avatar']['thumbnail'] ?? '' );
			return $waiting;
		}
		$media = $catalogue['pool'][ $item['key'] ] ?? array();
		if ( ! empty( $item['music'] ) || ! empty( $media['music'] ) ) { return BSC_TV_Music::decorate( $item, $media, $now ); }
		$channel = $catalogue['channels'][ $item['channel_id'] ?? 0 ] ?? array();
		$show = ! empty( $item['show_id'] ) ? BSC_TV_Content::data( $item['show_id'] ) : array();
		$profile = BSC_TV_Content::profile( $media['bdd_id'] ?? $show['bdd_id'] ?? 0 ) ?: BSC_TV_Content::profile( $channel['data']['bdd_id'] ?? 0 );
		$image = ! empty( $item['show_id'] ) ? get_the_post_thumbnail_url( $item['show_id'], 'large' ) : '';
		$image = $image ?: ( $show['image'] ?? '' ) ?: ( $item['image'] ?? '' );
		$image = $image ?: ( $channel ? get_the_post_thumbnail_url( $channel['id'], 'large' ) : '' );
		$resource = $item['resource'];
		$url = 'youtube' === $resource['platform'] ? 'https://www.youtube.com/watch?v=' . $resource['id'] : ( $live ? 'https://www.twitch.tv/' . $resource['id'] : 'https://www.twitch.tv/videos/' . substr( $resource['id'], 1 ) );
		return array(
			'key' => $item['key'], 'show_id' => $item['show_id'] ?? 0, 'resource' => $resource, 'url' => $url, 'live' => $live,
			'confirmed_at' => $live ? (int) ( $item['confirmed_at'] ?? 0 ) : 0, 'recovery' => ! empty( $item['recovery'] ),
			'title' => html_entity_decode( wp_strip_all_tags( $item['title'] ?? $media['title'] ?? 'BSC TV' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'creator' => html_entity_decode( wp_strip_all_tags( $profile['name'] ?? ( ( $media['creator'] ?? '' ) ?: ( $channel['name'] ?? '' ) ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'avatar' => BSC_TV_Content::url( $profile['avatar']['thumbnail'] ?? '' ), 'profile_url' => BSC_TV_Content::url( $profile['permalink'] ?? '' ),
			'image' => BSC_TV_Content::url( $image ?: ( $profile['avatar']['thumbnail'] ?? '' ) ),
			'start' => $item['start'], 'end' => $item['end'], 'offset' => $live ? 0 : max( 0, $now - $item['start'] ),
			'published_at' => $live ? 0 : (int) ( $media['published_at'] ?? 0 ),
			'new' => ! $live && $now >= ( $media['published_at'] ?? PHP_INT_MAX ) && $now - ( $media['published_at'] ?? 0 ) < DAY_IN_SECONDS,
			'premiere' => ! $live && ! empty( $item['premiere'] ),
		);
	}

	/** Reconcile a freshly read clock while the caller holds the shared database lock. */
	public static function advance_clock( $state, $now ) {
		$settings = self::settings();
		if ( ! $settings['enabled'] ) { return $state; }
		$catalogue = self::catalogue();
		$settings['_announcements'] = BSC_TV_Player_Live::announcements( $catalogue, $settings );
		$state = BSC_TV_Player_Schedule::before_advance( $state, $catalogue['pool'], $settings, $now );
		return self::advance( $state, $catalogue['pool'], self::lives( $catalogue, $settings, $now, $state['live'] ?? null ), $settings, $now );
	}

	/** Retire the former bundled film, including copies imported into the media library. */
	public static function obsolete_animation( $url ) {
		$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		return (bool) preg_match( '~/(?:bsc-tv(?:-main)?/assets/media/transition|gemini_generated_video_ec824878(?:-[0-9]+)?)\.mp4$~iD', $path );
	}

	/** Public video references only; music activation is independent of loading animations. */
	public static function loading_animations() {
		$choices = BSC_TV_Music::animations();
		return array_values( array_column( $choices, 'url' ) );
	}

	public static function snapshot( $now = null, $station = null ) {
		if ( null !== $station ) { return BSC_TV_Stations::run( $station, static function () use ( $now ) { return self::snapshot( $now ); } ); }
		$now = $now ?? time();
		$settings = self::settings();
		$result = array( 'station' => BSC_TV_Stations::current(), 'station_label' => BSC_TV_Stations::choices()[ BSC_TV_Stations::current() ], 'enabled' => $settings['enabled'], 'server_time' => $now, 'timezone' => wp_timezone_string(), 'tolerance' => $settings['tolerance'], 'poll_after' => 60, 'current' => null, 'next' => array() );
		if ( ! $settings['enabled'] ) {
			return $result;
		}
		$result['loading_animations'] = self::loading_animations();
		$result['animations_enabled'] = $settings['music']['animations_enabled'];
		$result['animation_soundtrack'] = BSC_TV_Music::soundtrack( $settings['music'] );
		$catalogue = self::catalogue();
		$state = (array) get_option( BSC_TV_Stations::key( self::STATE ), array() );
		$settings['_announcements'] = BSC_TV_Player_Live::announcements( $catalogue, $settings );
		$lives = self::lives( $catalogue, $settings, $now, $state['live'] ?? null );
		$updated = self::advance( $state, $catalogue['pool'], $lives, $settings, $now );
		if ( $updated !== $state || BSC_TV_Player_Schedule::needs_refresh( $updated, $catalogue['pool'], $settings, $now ) ) {
			$lock = BSC_TV_Content::lock( BSC_TV_Stations::key( self::LOCK ) );
			if ( $lock ) {
				try {
					// Another request may have filled the clock after our first read.
					wp_cache_delete( BSC_TV_Stations::key( self::STATE ), 'options' );
					wp_cache_delete( 'notoptions', 'options' );
					$state = BSC_TV_Player_Schedule::before_advance( (array) get_option( BSC_TV_Stations::key( self::STATE ), array() ), $catalogue['pool'], $settings, $now );
					$lives = self::lives( $catalogue, $settings, $now, $state['live'] ?? null );
					$state = self::advance( $state, $catalogue['pool'], $lives, $settings, $now );
					$state = BSC_TV_Player_Schedule::replenish( $state, $catalogue['pool'], $settings, $now );
					update_option( BSC_TV_Stations::key( self::STATE ), $state, false );
				} finally {
					BSC_TV_Content::unlock( BSC_TV_Stations::key( self::LOCK ), $lock );
				}
			}
		}
		$live = $state['live'] ?? null;
		$vod = $state['vod'] ?? null;
		$due = BSC_TV_Player_Live::upcoming( $state, $settings, $now, true );
		if ( $live && isset( $lives[ $live['key'] ] ) ) {
			$live['image'] = $lives[ $live['key'] ]['image'] ?? '';
			$result['current'] = self::decorate( $live, $catalogue, $now, true );
			$backup = $state['live_backup'] ?? null;
			if ( $backup && isset( $catalogue['pool'][ $backup['key'] ] ) && empty( $catalogue['pool'][ $backup['key'] ]['music'] ) && $backup['start'] <= $now && $backup['end'] > $now ) { $result['fallback'] = self::decorate( $backup, $catalogue, $now ); }
		} elseif ( ! empty( $state['standby'] ) && ( ( $due && $due['key'] === $state['standby']['key'] ) || ( ( $state['standby']['relay_until'] ?? 0 ) > $now && $state['standby']['relay_until'] <= $state['standby']['expected_start'] + ( BSC_TV_Player_Live_Music::WAIT_MINUTES + BSC_TV_Player_Live_Music::MAX_RELAY_MINUTES ) * MINUTE_IN_SECONDS ) ) ) {
			$result['current'] = self::decorate( $state['standby'], $catalogue, $now );
		} elseif ( $vod && isset( $catalogue['pool'][ $vod['key'] ] ) && $vod['start'] <= $now && $vod['end'] > $now ) {
			$result['current'] = self::decorate( $vod, $catalogue, $now );
		}
		if ( $live || ! empty( $state['standby'] ) ) { $result['poll_after'] = 5; }
		$waiting = BSC_TV_Player_Live::upcoming( $state, $settings, $now );
		if ( ! $live && empty( $state['standby'] ) && $waiting && $waiting['start'] > $now && $result['current'] ) {
			// Only the public playback boundary is shortened; the saved replay keeps its times.
			$result['current']['end'] = min( $result['current']['end'], $waiting['start'] );
		}
		$forecast = $state;
		$relay = $state['standby']['relay_until'] ?? 0;
		foreach ( $state['standby']['relay_slots'] ?? array() as $row ) {
			if ( $row['start'] > $now && count( $result['next'] ) < 5 ) { $result['next'][] = BSC_TV_Music::programme( $row, $now ); }
		}
		if ( $live || ! empty( $state['standby'] ) ) {
			$forecast['live'] = null; $forecast['standby'] = null;
			$forecast = BSC_TV_Player_Live::seek( $forecast, $catalogue['pool'], $settings, max( $now, $relay ) );
			$vod = $forecast['vod'];
		}
		$cursor = max( $now, $vod['end'] ?? $now );
		if ( count( $result['next'] ) < 5 && $vod && $vod['start'] > $now && isset( $catalogue['pool'][ $vod['key'] ] ) ) {
			$next = self::decorate( $vod, $catalogue, $now );
			$next['after_live'] = false;
			$result['next'][] = $next;
		}
		for ( $count = count( $result['next'] ); $count < 5; ++$count ) {
			$media = self::select_next( $catalogue['pool'], $forecast, $settings, $cursor );
			if ( ! $media ) {
				break;
			}
			$slot = self::begin( $media, $forecast );
			$next = self::decorate( $slot, $catalogue, $now );
			$next['after_live'] = false;
			$result['next'][] = $next;
			$cursor = $slot['end'];
		}
		return $result;
	}

	public static function rest() {
		register_rest_route( 'bsc-tv/v1', '/player', array( 'methods' => WP_REST_Server::READABLE, 'permission_callback' => '__return_true', 'args' => array( 'station' => array( 'type' => 'string', 'enum' => array_keys( BSC_TV_Stations::choices() ), 'default' => 'main' ) ), 'callback' => static function ( $request ) {
			$response = new WP_REST_Response( self::snapshot( null, $request['station'] ) );
			$response->header( 'Cache-Control', 'no-store, max-age=0' );
			return $response;
		} ) );
	}

	/** Public, approved programmes for today, using the shared clock without collection. */
	public static function day_snapshot( $now = null ) {
		$days = self::calendar_snapshots( $now, 1 );
		return reset( $days );
	}

	/** Read all dates from one real clock update. Future dates never advance that clock. */
	public static function calendar_snapshots( $now = null, $count = 4 ) {
		$now = $now ?? time(); $count = max( 1, min( 4, (int) $count ) );
		$snapshot = self::snapshot( $now );
		$state = (array) get_option( BSC_TV_Stations::key( self::STATE ), array() );
		$catalogue = $snapshot['enabled'] ? self::catalogue() : array();
		if ( ! $snapshot['enabled'] ) { $state = array(); }
		$groups = BSC_TV_Player_Schedule::days( $state, $now, $snapshot['timezone'], $count );
		$result = array();
		$last = empty( $state['plan'] ) ? array() : end( $state['plan'] );
		foreach ( $groups as $date => $group ) {
			$bounds = array( $group['start'], $group['end'] );
			$day = array( 'enabled' => $snapshot['enabled'], 'server_time' => $now, 'timezone' => $snapshot['timezone'], 'date' => $date, 'date_label' => wp_date( 'l j F Y', $bounds[0] ), 'day_start' => $bounds[0], 'day_end' => $bounds[1], 'poll_after' => 60, 'items' => array(), 'prepared_until' => max( $last['end'] ?? 0, $state['vod']['end'] ?? 0 ), 'partial' => count( $state['plan'] ?? array() ) >= BSC_TV_Player_Schedule::MAX_SLOTS && ( $last['end'] ?? 0 ) < $bounds[1] );
			$result[ $date ] = $snapshot['enabled'] ? self::calendar_day( $day, $group, $bounds, $snapshot, $catalogue, $now ) : $day;
		}
		return $result;
	}

	private static function calendar_day( $result, $today, $bounds, $snapshot, $catalogue, $now ) {
		$boundary = $bounds[1];
		foreach ( $today['rows'] as $row ) {
			$live = ! empty( $row['live'] );
			if ( $bounds[0] > $now ) {
				// A current broadcast's continuation belongs to a future date, not its on-air state.
				if ( $live && empty( $row['end'] ) ) { continue; }
				$row['phase'] = 'future';
			}
			if ( ! $live && isset( $catalogue['pool'][ $row['key'] ] ) ) { $row['channel_id'] = $catalogue['pool'][ $row['key'] ]['channel_id']; }
			$channel = $catalogue['channels'][ $row['channel_id'] ?? 0 ] ?? array();
			if ( ! $live && empty( $row['standby'] ) && ! isset( $catalogue['pool'][ $row['key'] ] ) ) { continue; }
			if ( $live || ! empty( $row['standby'] ) ) {
				if ( ! $channel || ( isset( $channel['config']['live'] ) && ! $channel['config']['live'] ) ) { continue; }
				if ( ! empty( $row['show_id'] ) ) {
					$post = get_post( $row['show_id'] );
					$approved = $post && ( 'publish' === $post->post_status || ( BSC_TV_Content::ARCHIVED === $post->post_status && ( get_post_meta( $post->ID, self::APPROVED, true ) || ( get_post_meta( $post->ID, BSC_TV_Library::ORIGIN, true ) && ! get_post_meta( $post->ID, BSC_TV_Library::FEED, true ) ) ) ) );
					if ( ! $approved || $post->post_password ) { continue; }
				}
			}
			$item = self::decorate( $row, $catalogue, $now, $live );
			if ( ! empty( $row['standby'] ) ) {
				$item['key'] = $row['key']; $item['start'] = $row['start']; $item['end'] = $row['end'];
				$item['title'] = 'Animations BSC · en attendant ' . $item['title'];
			}
			if ( ! empty( $row['music'] ) ) { $item = BSC_TV_Music::programme( $row, $now ); }
			$item['phase'] = $row['phase'];
			$item['on_air'] = 'current' === $row['phase'] && ( ! empty( $row['standby'] ) ? ! empty( $snapshot['current']['standby'] ) : ( $snapshot['current']['key'] ?? '' ) === $row['key'] );
			if ( $live && 'current' === $row['phase'] && ! $item['on_air'] ) { continue; }
			$item['display_start'] = $row['display_start'];
			$item['display_end'] = $row['display_end'];
			$item['continued'] = $row['continued'];
			$item['provisional'] = false;
			$item['channel'] = html_entity_decode( wp_strip_all_tags( $channel['name'] ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$show = ! empty( $row['show_id'] ) ? BSC_TV_Content::data( $row['show_id'] ) : array();
			$image = ! empty( $row['show_id'] ) ? get_the_post_thumbnail_url( $row['show_id'], 'medium' ) : '';
			$image = $image ?: ( $show['image'] ?? '' );
			$image = $image ?: ( $row['music']['image'] ?? '' );
			$image = $image ?: ( $item['on_air'] && $live ? ( $snapshot['current']['image'] ?? '' ) : ( $row['image'] ?? '' ) );
			$image = $image ?: ( $channel ? get_the_post_thumbnail_url( $channel['id'], 'thumbnail' ) : '' );
			$item['image'] = BSC_TV_Content::url( $image ?: $item['avatar'] );
			$result['items'][] = $item;
			foreach ( array( $row['start'], $row['end'] ) as $transition ) { if ( $transition > $now ) { $boundary = min( $boundary, $transition ); } }
		}
		$result['poll_after'] = max( 5, min( $snapshot['poll_after'], $boundary - $now + 1 ) );
		return $result;
	}

	public static function captions_language( $value ) {
		return is_string( $value ) && preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8}){0,3}$/i', $value ) ? strtolower( $value ) : 'auto';
	}

	public static function render( $settings = array() ) {
		$id = $settings['station'] ?? 'main';
		if ( ! BSC_TV_Stations::valid( $id ) ) { return '<p>Chaîne TV inconnue.</p>'; }
		return BSC_TV_Stations::run( $id, static function () use ( $settings ) { return self::render_current( $settings ); } );
	}

	private static function render_current( $settings ) {
		wp_enqueue_style( 'bsc-tv-player' );
		wp_enqueue_script( 'bsc-tv-player' );
		$settings = (array) $settings;
		if ( 'main' !== BSC_TV_Stations::current() && 'BSC TV · Live 24/7' === ( $settings['title'] ?? '' ) ) { $settings['title'] = BSC_TV_Stations::brand( BSC_TV_Stations::current() )['name']; }
		// Empty legacy autoplay settings follow the new automatic default.
		$settings['start_mode'] = $settings['start_mode'] ?? ( in_array( $settings['autoplay'] ?? null, array( 'no', '0', 0, false ), true ) ? 'click' : 'auto' );
		$defaults = array_fill_keys( array( 'show_logo', 'show_avatar', 'show_poster', 'show_creator', 'show_title', 'show_profile', 'show_next', 'show_progress', 'show_times', 'show_on_air', 'show_live', 'show_new', 'show_premiere', 'show_replay', 'show_publication', 'show_music', 'show_music_meta' ), 'yes' );
		$settings += $defaults + array( 'title' => BSC_TV_Stations::choices()[ BSC_TV_Stations::current() ], 'muted' => '', 'logo' => array(), 'transition_enabled' => 'yes', 'transition_mode' => 'library', 'transition_video' => array(), 'transition_timeout' => 20, 'show_captions' => 'yes', 'captions_default' => 'no', 'captions_language' => 'auto' );
		$settings['captions_language'] = self::captions_language( $settings['captions_language'] );
		$settings['autoplay'] = 'click' === $settings['start_mode'] ? '' : 'yes';
		$logo = BSC_TV_Content::url( $settings['logo']['url'] ?? '' );
		$poster = 'yes' === $settings['show_poster'] ? ( self::snapshot()['current']['image'] ?? '' ) : '';
		$transition_media = $settings['transition_video'];
		$transition_value = is_array( $transition_media ) ? ( $transition_media['url'] ?? '' ) : $transition_media;
		$transition_url = is_scalar( $transition_value ) ? BSC_TV_Content::url( $transition_value ) : '';
		if ( self::obsolete_animation( $transition_url ) ) { $transition_url = ''; }
		$transition_fixed = 'custom' === $settings['transition_mode'] && (bool) $transition_url;
		$transition_sources = $transition_fixed ? array( $transition_url ) : self::loading_animations();
		if ( ! BSC_TV_Music::settings()['animations_enabled'] ) { $transition_fixed = false; $transition_sources = array(); }
		$transition_url = $transition_sources[0] ?? '';
		$transition_timeout = is_numeric( $settings['transition_timeout'] ) ? max( 5, min( 60, (int) $settings['transition_timeout'] ) ) : 20;
		$animation_soundtrack = BSC_TV_Music::soundtrack();
		ob_start();
		require BSC_TV_DIR . 'includes/player-view.php';
		return ob_get_clean();
	}
}
