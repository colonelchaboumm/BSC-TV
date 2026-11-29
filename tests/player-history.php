<?php
/** Full uploads history, daily resume, Shorts and source checkpoints in disposable WordPress. */
require __DIR__ . '/player-minimum-integration.php';
$checks = 0; $history_calls = array(); $history_day = 1; $history_mode = ''; $failed_once = false;
remove_all_filters( 'pre_http_request' );
foreach ( get_posts( array( 'post_type' => array( BSC_TV_Content::SHOW, BSC_TV_Content::CHANNEL ), 'post_status' => 'any', 'posts_per_page' => -1 ) ) as $post ) { wp_delete_post( $post->ID, true ); }
foreach ( array( BSC_TV_Player_Import::STATE, BSC_TV_Player_Daily::REPORT, BSC_TV_Player_Import::SCOPE ) as $option ) { delete_option( $option ); }
foreach ( array( 'main', 'fr' ) as $station ) { BSC_TV_Stations::run( $station, static function () {
	delete_option( BSC_TV_Stations::key( BSC_TV_Player::STATE ) );
	update_option( BSC_TV_Stations::key( BSC_TV_Player::SETTINGS ), array( 'enabled' => true, 'repeat_hours' => 0, 'live_priority' => true ), false );
	update_option( BSC_TV_Stations::key( BSC_TV_Music::SETTINGS ), array( 'enabled' => false ), false );
} ); }
update_option( BSC_TV_Sync::SETTINGS, array( 'youtube_key' => 'history-private-key', 'live_enabled' => false ), false );
$history_remote = 'UC' . str_repeat( 'h', 22 );
$history_channel = grid_post( BSC_TV_Content::CHANNEL, 'Chaîne française avec Shorts', BSC_TV_Content::channel_data( array( 'url' => 'https://www.youtube.com/channel/' . $history_remote, 'language' => 'fr', 'keywords' => 'mot-cle-non-present', 'bdd_id' => $profile ) ) );
update_post_meta( $history_channel, BSC_TV_Content::STATE, array( 'key' => $history_remote, 'channel_id' => $history_remote, 'uploads_playlist' => 'UU' . str_repeat( 'h', 22 ) ) );
function history_id( $number ) { return 'hist' . str_pad( $number, 7, '0', STR_PAD_LEFT ); }
function history_next_day() {
	$state = (array) get_option( BSC_TV_Player_Import::STATE ); $state['day'] = '2000-01-01'; update_option( BSC_TV_Player_Import::STATE, $state, false );
	$daily = (array) get_option( BSC_TV_Player_Daily::REPORT ); $daily['day'] = '2000-01-01'; update_option( BSC_TV_Player_Daily::REPORT, $daily, false );
}
$original_short = grid_post( BSC_TV_Content::SHOW, 'Titre éditorial du Short', array( 'url' => 'https://www.youtube.com/shorts/' . history_id( 1 ), 'platform' => 'youtube', 'channel_id' => $history_channel, 'creator' => '', 'bdd_id' => 0, 'status' => 'ended' ) );
$unrelated = grid_post( BSC_TV_Content::SHOW, 'Fiche hors de la page à importer', array( 'url' => 'https://youtu.be/' . history_id( 99 ), 'platform' => 'youtube', 'channel_id' => $history_channel, 'status' => 'ended' ) );
$page_index = BSC_TV_Player_Import::index( array( 'youtube:' . history_id( 1 ) ) );
grid_check( 1 === count( $page_index ) && isset( $page_index['youtube:' . history_id( 1 )] ) && ! isset( $page_index['youtube:' . history_id( 99 )] ), 'A history page looks up its own references without loading the entire growing WordPress catalogue' );
foreach ( array( 'https://www.youtube.com/shorts/', 'https://m.youtube.com/shorts/', 'https://youtube.com/shorts/' ) as $prefix ) {
	grid_check( history_id( 1 ) === BSC_TV_Content::youtube_video_id( $prefix . history_id( 1 ) . '?feature=share' ), 'Shorts share URLs normalize to the official video identity: ' . $prefix );
}
$opaque = 'token+A/='; $old_token = 'old/page+='; $last_token = 'last=page/+';
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$history_calls, &$history_day, &$history_mode, &$failed_once, $history_remote, $now, $opaque, $old_token, $last_token ) {
	$path = wp_parse_url( $url, PHP_URL_PATH ); parse_str( wp_parse_url( $url, PHP_URL_QUERY ) ?? '', $query );
	$history_calls[] = array( 'path' => $path, 'cursor' => $query['pageToken'] ?? '' );
	if ( '/youtube/v3/playlistItems' === $path ) {
		$cursor = $query['pageToken'] ?? '';
		if ( 'fail' === $history_mode ) { return array( 'response' => array( 'code' => 503 ), 'body' => '{}' ); }
		if ( 'invalid-once' === $history_mode && $cursor === $last_token && ! $failed_once ) { $failed_once = true; return array( 'response' => array( 'code' => 400 ), 'body' => '{}' ); }
		if ( '' === $cursor ) { $numbers = $history_day > 1 ? array( 11, 1, 2, 3 ) : array( 1, 2, 3 ); $next = $opaque; }
		elseif ( $opaque === $cursor ) { $numbers = array(); $next = $old_token; }
		elseif ( $old_token === $cursor ) { $numbers = array( 4, 6, 7, 8, 9 ); $next = 'repeat' === $history_mode ? $old_token : $last_token; }
		elseif ( $last_token === $cursor ) { $numbers = array( 10 ); $next = ''; }
		else { throw new RuntimeException( 'Opaque page token did not round-trip: ' . $cursor ); }
		$items = array();
		foreach ( $numbers as $number ) { $items[] = array( 'contentDetails' => array( 'videoId' => history_id( $number ), 'videoPublishedAt' => gmdate( DATE_ATOM, $now - ( in_array( $number, array( 1, 11 ), true ) ? DAY_IN_SECONDS : 3 * 365 * DAY_IN_SECONDS ) ) ) ); }
		$body = array( 'items' => $items ); if ( $next ) { $body['nextPageToken'] = 'malformed' === $history_mode ? array( $next ) : $next; }
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( $body ) );
	}
	if ( '/youtube/v3/videos' === $path ) {
		$items = array();
		foreach ( explode( ',', $query['id'] ) as $id ) {
			$n = (int) substr( $id, 4 ); if ( 9 === $n ) { continue; }
			$duration = 1 === $n ? 'PT42S' : ( 2 === $n ? 'PT2M' : ( 4 === $n ? 'PT1S' : ( 10 === $n ? 'PT3M' : 'PT20M' ) ) );
			$item = array( 'id' => $id, 'snippet' => array( 'title' => 'Contenu craft #shorts ' . $n, 'channelId' => 6 === $n ? 'UCoutside' : $history_remote, 'liveBroadcastContent' => 'none', 'publishedAt' => gmdate( DATE_ATOM, $now - ( in_array( $n, array( 1, 11 ), true ) ? DAY_IN_SECONDS : 3 * 365 * DAY_IN_SECONDS ) ) ), 'contentDetails' => array( 'duration' => $duration ), 'status' => array( 'privacyStatus' => 8 === $n ? 'private' : 'public', 'embeddable' => true, 'uploadStatus' => 'processed' ) );
			if ( 7 === $n ) { $item['contentDetails']['contentRating']['ytRating'] = 'ytAgeRestricted'; }
			$items[] = $item;
		}
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'items' => $items ) ) );
	}
	throw new RuntimeException( 'Unexpected history endpoint: ' . $path );
}, 10, 3 );
grid_check( 'all' === BSC_TV_Player_Import::scope(), 'The default import scope includes the complete public YouTube history' );
$first = BSC_TV_Player_Daily::execute( 1 );
$state = get_option( BSC_TV_Player_Import::STATE ); $first_job = $state['pending'][ $history_channel ];
grid_check( 'partial' === $first['status'] && $opaque === $first_job['cursor'], 'The daily budget preserves an opaque page token rather than claiming a complete import' );
$channel = BSC_TV_Player_Import::channels()[ $history_channel ];
$checkpoint = BSC_TV_Player_History::checkpoint( $channel );
grid_check( $opaque === $checkpoint['cursor'] && ! $checkpoint['complete'], 'Archive progress is durably stored on its source channel' );
grid_check( get_the_title( $original_short ) === 'Titre éditorial du Short' && BSC_TV_Content::data( $original_short )['url'] === 'https://www.youtube.com/shorts/' . history_id( 1 ), 'Importing a Shorts URL reuses its existing editorial record' );
grid_check( get_post_meta( $original_short, BSC_TV_Content::STATE, true )['video']['duration'] === 42, 'The Short keeps its complete official duration rather than being treated as a clipped long video' );
$index = BSC_TV_Player_Import::index();
grid_check( isset( $index['youtube:' . history_id( 2 )] ) && isset( $index['youtube:' . history_id( 3 )] ), 'Three-year-old Shorts and long videos are imported without a date or title-keyword cutoff' );
$calls = count( $history_calls );
grid_check( 'already_run' === BSC_TV_Player_Daily::execute()['status'] && count( $history_calls ) === $calls, 'The complete-history mode still refuses a second import on the same day' );
$history_day = 2; history_next_day(); $second = BSC_TV_Player_Daily::execute( 1 );
$state = get_option( BSC_TV_Player_Import::STATE );
grid_check( isset( BSC_TV_Player_Import::index()['youtube:' . history_id( 11 )] ) && $state['pending'][ $history_channel ]['cursor'] === $opaque, 'A fresh daily head check imports new videos while resuming the unfinished recent scan at its saved token' );
grid_check( BSC_TV_Player_History::checkpoint( $channel )['cursor'] === $opaque, 'Checking the new head never rewinds the older archive checkpoint' );
history_next_day(); $finished = BSC_TV_Player_Daily::execute( 20 );
$index = BSC_TV_Player_Import::index(); $checkpoint = BSC_TV_Player_History::checkpoint( $channel );
foreach ( array( 1, 2, 3, 4, 10, 11 ) as $id ) { grid_check( isset( $index['youtube:' . history_id( $id )] ), 'The complete history contains public video ' . $id ); }
grid_check( 'completed' === $finished['status'] && $checkpoint['complete'] && 4 === $checkpoint['pages'], 'Only reaching the actual API end marks all historical pages complete, including an empty intermediary page' );
foreach ( array( 6, 7, 8, 9 ) as $id ) { grid_check( ! isset( $index['youtube:' . history_id( $id )] ), 'Wrong-owner, restricted, private and unavailable video stays excluded: ' . $id ); }
grid_check( count( $index['youtube:' . history_id( 1 )] ) === 1 && 1 === count( get_posts( array( 'post_type' => BSC_TV_Content::SHOW, 'post_status' => 'any', 'meta_key' => BSC_TV_Player_Import::ORIGIN, 'meta_value' => 'youtube:' . history_id( 1 ), 'posts_per_page' => -1 ) ) ), 'Repeated head and archive scans never duplicate a Short' );
$fr = BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player', 'settings' ) );
grid_check( 'mixed' === $fr['short_programmes'] && 0 === $fr['minimum_programme_minutes'] && ! $fr['prefer_full_programmes'], 'France automatically mixes Shorts and long programmes by default' );
$saved_fr = get_option( BSC_TV_Player::SETTINGS . '_station_fr' );
update_option( BSC_TV_Player::SETTINGS . '_station_fr', $saved_fr + array( 'minimum_programme_minutes' => 5, 'prefer_full_programmes' => true ), false );
$fr_migrated = BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player', 'settings' ) );
grid_check( 0 === $fr_migrated['minimum_programme_minutes'] && ! $fr_migrated['prefer_full_programmes'], 'Existing saved duration limits do not keep Shorts excluded when France adopts the mixed-format policy' );
update_option( BSC_TV_Player::SETTINGS . '_station_fr', $saved_fr, false );
$fr_pool = BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player', 'media' ) );
$only_shorts = array_filter( $fr_pool, static function ( $item ) { return $item['duration'] <= 180; } );
grid_check( count( $only_shorts ) >= 4 && BSC_TV_Player::select( $only_shorts, array(), $fr, $now ), 'Imported public Shorts are eligible for the automatic French player' );
$before = count( $history_calls ); BSC_TV_Player::snapshot( $now, 'fr' );
grid_check( count( $history_calls ) === $before, 'Reading the player does not launch another historical collection' );
grid_check( ! wp_next_scheduled( BSC_TV_Player_Import::JOB ), 'History recovery adds no WP-Cron import job' );

// Reproduce the old hundred-page loss without creating five thousand disposable posts.
$state = get_option( BSC_TV_Player_Import::STATE ); $job = $first_job; $job['phase'] = 'archive'; $job['cursor'] = $old_token; $job['pages'] = 99; $job['archive_seeded'] = true; $job['seen'] = array();
$state['pending'] = array( $history_channel => $job ); $state['deferred'] = array(); $state['day'] = wp_date( 'Y-m-d' ); update_option( BSC_TV_Player_Import::STATE, $state, false );
update_post_meta( $history_channel, BSC_TV_Player_History::CHECKPOINT, array( 'key' => $channel['key'], 'cursor' => $old_token, 'complete' => false, 'pages' => 99, 'seen' => array() ) );
$daily = get_option( BSC_TV_Player_Daily::REPORT ); $daily['day'] = '2000-01-01'; update_option( BSC_TV_Player_Daily::REPORT, $daily, false );
$bounded = BSC_TV_Player_Daily::execute( 10 ); $bounded_state = get_option( BSC_TV_Player_Import::STATE );
grid_check( 'partial' === $bounded['status'] && 1 === $bounded['remaining'] && isset( $bounded_state['deferred'][ $history_channel ] ), 'The hundred-page bound defers the channel and remains visibly partial' );
grid_check( BSC_TV_Player_History::checkpoint( $channel )['cursor'] === $last_token && ! BSC_TV_Player_History::checkpoint( $channel )['complete'], 'The exact page after the hundredth is retained for another day' );
history_next_day(); $continued = BSC_TV_Player_Daily::execute( 20 );
grid_check( 'completed' === $continued['status'] && BSC_TV_Player_History::checkpoint( $channel )['complete'], 'The following daily run finishes the deferred history' );

// A failed API page must remain resumable, not disappear as a completed channel.
$state['pending'] = array( $history_channel => array_replace( $job, array( 'pages' => 0 ) ) ); $state['deferred'] = array(); update_option( BSC_TV_Player_Import::STATE, $state, false );
update_post_meta( $history_channel, BSC_TV_Player_History::CHECKPOINT, array( 'key' => $channel['key'], 'cursor' => $old_token, 'complete' => false, 'pages' => 0, 'seen' => array() ) );
$history_mode = 'fail'; $daily['day'] = '2000-01-01'; update_option( BSC_TV_Player_Daily::REPORT, $daily, false );
$failure = BSC_TV_Player_Daily::execute( 10 );
grid_check( 'partial' === $failure['status'] && 1 === $failure['errors'] && BSC_TV_Player_History::checkpoint( $channel )['cursor'] === $old_token, 'Three API failures preserve the channel and exact cursor for tomorrow' );
$history_mode = ''; history_next_day();
grid_check( 'completed' === BSC_TV_Player_Daily::execute( 20 )['status'], 'A later successful daily run recovers the failed history' );

// Source identity and malformed pagination do not silently bless a different history.
$other = $channel; $other['key'] = 'another-source';
grid_check( ! BSC_TV_Player_History::checkpoint( $other ), 'Changing source identity invalidates its former checkpoint' );
$history_mode = 'malformed'; $channel['data']['keywords'] = ''; $channel['state'] = BSC_TV_Sync::state( $history_channel, $channel['key'] );
grid_check( is_wp_error( BSC_TV_Sync::replay_page( $channel, BSC_TV_Sync::settings(), 0, $now ) ), 'A malformed next-page token is reported as an error' );
$history_mode = '';
function history_stage( $cursor ) {
	global $history_channel, $channel, $first_job;
	$value = (array) get_option( BSC_TV_Player_Import::STATE );
	$value['pending'] = array( $history_channel => array_replace( $first_job, array( 'phase' => 'archive', 'cursor' => $cursor, 'pages' => 0, 'attempts' => 0, 'seen' => array(), 'archive_seeded' => true ) ) );
	$value['deferred'] = array(); $value['day'] = wp_date( 'Y-m-d' ); $value['errors'] = 0;
	update_option( BSC_TV_Player_Import::STATE, $value, false );
	update_post_meta( $history_channel, BSC_TV_Player_History::CHECKPOINT, array( 'key' => $channel['key'], 'cursor' => $cursor, 'complete' => false, 'pages' => 0, 'seen' => array() ) );
	$report = (array) get_option( BSC_TV_Player_Daily::REPORT ); $report['day'] = '2000-01-01'; update_option( BSC_TV_Player_Daily::REPORT, $report, false );
}
history_stage( $old_token ); $history_mode = 'repeat';
$repeated = BSC_TV_Player_Daily::execute( 10 );
grid_check( 'partial' === $repeated['status'] && ! BSC_TV_Player_History::checkpoint( $channel )['complete'] && false !== strpos( get_post_meta( $history_channel, BSC_TV_Player_Import::REPORT, true )['error'], 'Pagination répétée' ), 'Repeated cursor pages stay incomplete and visible instead of cycling or silently ending the history' );
$history_mode = ''; history_next_day();
grid_check( 'completed' === BSC_TV_Player_Daily::execute( 20 )['status'], 'A corrected source pagination can resume its deferred checkpoint' );
history_stage( $last_token ); $history_mode = 'invalid-once';
$recovered_token = BSC_TV_Player_Daily::execute( 20 );
grid_check( $failed_once && 'completed' === $recovered_token['status'], 'An expired YouTube cursor restarts safely with deduplication and reaches the real final page' );
$history_mode = ''; history_stage( $old_token );
$reject_checkpoint = static function ( $check, $object_id, $key ) { return BSC_TV_Player_History::CHECKPOINT === $key ? true : $check; };
add_filter( 'update_post_metadata', $reject_checkpoint, 10, 3 );
$persistence_failure = BSC_TV_Player_Daily::execute( 5 );
remove_filter( 'update_post_metadata', $reject_checkpoint, 10 );
grid_check( 'partial' === $persistence_failure['status'] && BSC_TV_Player_History::checkpoint( $channel )['cursor'] === $old_token, 'Failure to save the archive checkpoint never discards the current page or reports completion' );
history_next_day();
grid_check( 'completed' === BSC_TV_Player_Daily::execute( 20 )['status'], 'Rereading a page after checkpoint recovery is safe and deduplicated' );
history_stage( $old_token );
$reject_state = static function ( $value, $old ) { return $old; };
add_filter( 'pre_update_option_' . BSC_TV_Player_Import::STATE, $reject_state, 10, 2 );
$state_failure = BSC_TV_Player_Daily::execute( 5 );
remove_filter( 'pre_update_option_' . BSC_TV_Player_Import::STATE, $reject_state, 10 );
grid_check( 'partial' === $state_failure['status'], 'Failure to persist the daily queue cannot be presented as a complete import' );
history_next_day();
grid_check( 'completed' === BSC_TV_Player_Daily::execute( 20 )['status'], 'Independent source checkpoints recover even when the daily queue write had failed' );
history_stage( $opaque );
$head_state = get_option( BSC_TV_Player_Import::STATE ); $head_state['pending'][ $history_channel ]['phase'] = 'recent'; $head_state['pending'][ $history_channel ]['archive_seeded'] = false; update_option( BSC_TV_Player_Import::STATE, $head_state, false );
history_next_day(); $history_mode = 'fail';
$head_failure = BSC_TV_Player_Daily::execute( 10 );
grid_check( 'partial' === $head_failure['status'] && 'head' === get_option( BSC_TV_Player_Import::STATE )['deferred'][ $history_channel ]['phase'], 'An unavailable fresh head check preserves the unfinished recent scan inside the deferred job' );
$history_mode = ''; history_next_day(); BSC_TV_Player_Daily::execute( 1 );
grid_check( $opaque === get_option( BSC_TV_Player_Import::STATE )['pending'][ $history_channel ]['cursor'], 'A later fresh head check still restores the original recent cursor after its previous failure' );
history_next_day();
grid_check( 'completed' === BSC_TV_Player_Daily::execute( 20 )['status'], 'History completion remains reachable after repeated head-check interruptions' );
ob_start(); BSC_TV_Player_Admin::page(); $history_admin = ob_get_clean();
grid_check( false !== strpos( $history_admin, 'Tout l’historique public' ) && false !== strpos( $history_admin, 'Historique : terminé' ), 'The administration exposes complete-history scope and per-source completion' );
echo "OK {$checks} complete-history and Shorts import checks.\n";
