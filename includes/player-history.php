<?php
defined( 'ABSPATH' ) || exit;

/** Public YouTube uploads, with daily head checks and a separate durable archive cursor. */
final class BSC_TV_Player_History {
	const CHECKPOINT = '_bsc_tv_full_history';
	const TOKEN_WINDOW = 200;

	public static function checkpoint( $channel ) {
		$value = (array) get_post_meta( $channel['id'], self::CHECKPOINT, true );
		return ( $value['key'] ?? '' ) === $channel['key'] ? $value : array();
	}

	private static function cycle( $channels, $now, $previous ) {
		$state = array( 'mode' => 'all', 'day' => wp_date( 'Y-m-d', $now ), 'since' => BSC_TV_Player_Import::since( $now ), 'until' => $now, 'checked_at' => $now, 'pending' => array(), 'deferred' => array(), 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'errors' => 0, 'scanned' => 0, 'filtered' => 0, 'short_formats' => 0, 'total' => count( $channels ) );
		foreach ( $channels as $id => $channel ) {
			$checkpoint = 'youtube' === $channel['api'] ? self::checkpoint( $channel ) : array();
			$job = array( 'key' => $channel['key'], 'phase' => 'recent', 'cursor' => '', 'recent_since' => $state['since'], 'pages' => 0, 'recent_pages' => 0, 'attempts' => 0, 'seen' => array(), 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'scanned' => 0, 'filtered' => 0, 'short_formats' => 0, 'archive_seeded' => (bool) $checkpoint );
			$carry = $previous['pending'][ $id ] ?? $previous['deferred'][ $id ] ?? array();
			if ( 'head' === ( $carry['phase'] ?? '' ) && ! empty( $carry['resume_recent'] ) ) { $carry = array_replace( $carry, $carry['resume_recent'], array( 'phase' => 'recent' ) ); }
			if ( 'youtube' === $channel['api'] && ( $carry['key'] ?? '' ) === $channel['key'] && 'recent' === ( $carry['phase'] ?? '' ) && ! empty( $carry['cursor'] ) ) {
				// Read today's head, then resume yesterday's unfinished recent scan exactly.
				$job['phase'] = 'head';
				$job['resume_recent'] = array_intersect_key( $carry, array_fill_keys( array( 'cursor', 'seen', 'recent_since', 'archive_seeded' ), true ) );
			}
			$state['pending'][ $id ] = $job;
		}
		return $state;
	}

	private static function defer( &$state, $id, $job ) {
		$state['deferred'][ $id ] = $job;
		unset( $state['pending'][ $id ] );
	}

	/** Called only by the existing authenticated, once-a-day worker. One page per turn. */
	public static function run( $held_lock = null ) {
		$lock = $held_lock ?: BSC_TV_Content::lock( BSC_TV_Sync::LOCK );
		if ( ! $lock ) { return new WP_Error( 'import_busy', 'Une synchronisation est déjà en cours.' ); }
		$changed = false;
		try {
			wp_cache_delete( BSC_TV_Player_Import::STATE, 'options' ); wp_cache_delete( 'notoptions', 'options' );
			$state = (array) get_option( BSC_TV_Player_Import::STATE, array() );
			$channels = BSC_TV_Player_Import::channels(); $now = time();
			if ( 'all' !== ( $state['mode'] ?? '' ) || ( $state['day'] ?? '' ) !== wp_date( 'Y-m-d', $now ) || ( empty( $state['pending'] ) && empty( $state['deferred'] ) ) ) { $state = self::cycle( $channels, $now, $state ); }
			if ( $state['pending'] ) {
				$id = array_key_first( $state['pending'] ); $job = $state['pending'][ $id ];
				if ( ! isset( $channels[ $id ] ) || $channels[ $id ]['key'] !== $job['key'] ) { unset( $state['pending'][ $id ] ); }
				else {
					$channel = $channels[ $id ]; $youtube = 'youtube' === $channel['api'];
					$channel['state'] = BSC_TV_Sync::state( $id, $channel['key'] );
					$checkpoint = $youtube ? self::checkpoint( $channel ) : array();
					// Full history means all titles from this followed source, including Shorts.
					if ( $youtube ) { $channel['data']['keywords'] = ''; }
					$since = $youtube ? 0 : $state['since'];
					$page = BSC_TV_Sync::replay_page( $channel, BSC_TV_Sync::settings(), $since, $state['until'], $job['cursor'] );
					$error = is_wp_error( $page ) ? $page->get_error_message() : '';
					if ( ! $error ) {
						$keys = array_map( static function ( $event ) { $resource = BSC_TV_Player::resource( $event['url'] ?? '' ); return $resource ? BSC_TV_Player::resource_key( $resource ) : ''; }, $page['events'] );
						$index = BSC_TV_Player_Import::index( array_filter( $keys ) );
						foreach ( $page['events'] as $event ) {
							$result = BSC_TV_Player_Import::store( $channel, $event, $now, $index );
							if ( is_wp_error( $result ) ) { $error = $result->get_error_message(); break; }
							++$state[ $result ]; ++$job[ $result ];
							if ( 'skipped' !== $result && $event['duration'] <= 180 ) { ++$state['short_formats']; ++$job['short_formats']; }
							$changed = $changed || in_array( $result, array( 'created', 'updated' ), true );
						}
					}
					if ( $error ) {
						if ( is_wp_error( $page ) && 400 === $page->get_error_data() && $youtube && $job['cursor'] && empty( $job['cursor_restarted'] ) ) {
							$job['cursor'] = ''; $job['seen'] = array(); $job['cursor_restarted'] = true;
							if ( 'archive' === $job['phase'] ) { $checkpoint['cursor'] = ''; $checkpoint['seen'] = array(); $checkpoint['complete'] = false; update_post_meta( $id, self::CHECKPOINT, $checkpoint ); }
						}
						// Keep the exact cursor after failure, even after the third attempt today.
						if ( ++$job['attempts'] >= 3 ) { ++$state['errors']; self::defer( $state, $id, $job ); }
						else { $state['pending'][ $id ] = $job; }
					} else {
						++$job['pages']; $job['attempts'] = 0;
						$scanned = $page['scanned'] ?? count( $page['events'] ); $filtered = $page['filtered'] ?? 0;
						$state['scanned'] += $scanned; $job['scanned'] += $scanned; $state['filtered'] += $filtered; $job['filtered'] += $filtered;
						$cursor = $page['cursor']; $hash = $cursor ? hash( 'sha256', $cursor ) : '';
						$checkpoint = $youtube ? self::checkpoint( $channel ) : array();
						$seen = 'archive' === $job['phase'] ? ( $checkpoint['seen'] ?? array() ) : $job['seen'];
						$repeated = $cursor && ( $cursor === $job['cursor'] || isset( $seen[ $hash ] ) );
						if ( $repeated ) {
							$error = 'Pagination répétée : import incomplet, progression conservée pour vérification.';
							++$state['errors']; self::defer( $state, $id, $job );
						} else {
							if ( $cursor ) { $seen[ $hash ] = true; }
							$seen = array_slice( $seen, -self::TOKEN_WINDOW, null, true );
							if ( $youtube && 'head' !== $job['phase'] && ( 'archive' === $job['phase'] || ! $job['archive_seeded'] ) ) {
								$checkpoint = array( 'key' => $channel['key'], 'cursor' => $cursor, 'complete' => ! $cursor, 'pages' => 1 + ( $checkpoint['pages'] ?? 0 ), 'scanned' => $scanned + ( $checkpoint['scanned'] ?? 0 ), 'seen' => $seen, 'checked_at' => $now, 'completed_at' => $cursor ? 0 : $now );
								update_post_meta( $id, self::CHECKPOINT, wp_slash( $checkpoint ) );
								if ( get_post_meta( $id, self::CHECKPOINT, true ) !== $checkpoint ) { return new WP_Error( 'history_checkpoint', 'Impossible de conserver la progression historique. La page sera relue au prochain passage.' ); }
							}
							$job['cursor'] = $cursor; $job['seen'] = $seen;
							if ( 'head' === $job['phase'] ) {
								$job = array_replace( $job, $job['resume_recent'], array( 'phase' => 'recent' ) ); unset( $job['resume_recent'] );
							} elseif ( $youtube && 'recent' === $job['phase'] ) {
								++$job['recent_pages'];
								if ( ! $cursor || ( ! empty( $page['newest'] ) && $page['newest'] < $job['recent_since'] ) ) {
									$job['phase'] = 'archive'; $job['cursor'] = $checkpoint['cursor'] ?? '';
									$job['seen'] = $checkpoint['seen'] ?? array();
								}
							}
							$complete = $youtube ? ( 'archive' === $job['phase'] && ! empty( $checkpoint['complete'] ) ) : ! $cursor;
							if ( $complete ) { unset( $state['pending'][ $id ] ); }
							elseif ( $job['pages'] >= BSC_TV_Player_Import::MAX_PAGES ) { self::defer( $state, $id, $job ); }
							else { $state['pending'][ $id ] = $job; }
						}
					}
					if ( isset( $state['pending'][ $id ] ) ) { $remaining = $state['pending'][ $id ]; unset( $state['pending'][ $id ] ); $state['pending'][ $id ] = $remaining; }
					update_post_meta( $id, BSC_TV_Player_Import::REPORT, array( 'at' => $now, 'mode' => 'all', 'phase' => $job['phase'], 'error' => $error, 'pages' => $job['pages'], 'since' => $since, 'done' => ! isset( $state['pending'][ $id ] ) && ! isset( $state['deferred'][ $id ] ), 'created' => $job['created'], 'updated' => $job['updated'], 'unchanged' => $job['unchanged'], 'skipped' => $job['skipped'], 'scanned' => $job['scanned'], 'filtered' => $job['filtered'], 'short_formats' => $job['short_formats'], 'history_pages' => $checkpoint['pages'] ?? 0, 'history_complete' => ! empty( $checkpoint['complete'] ) ) );
				}
			}
			if ( ! $state['pending'] && ! $state['deferred'] ) { $state['finished_at'] = $now; }
			update_option( BSC_TV_Player_Import::STATE, $state, false );
			if ( get_option( BSC_TV_Player_Import::STATE ) !== $state ) { return new WP_Error( 'history_state', 'Impossible de conserver la file d’import. Les points de reprise historiques sont conservés.' ); }
		} finally { if ( ! $held_lock ) { BSC_TV_Content::unlock( BSC_TV_Sync::LOCK, $lock ); } }
		if ( $changed && ! $held_lock ) { BSC_TV_Player_Schedule::refresh(); }
		return $state;
	}
}
