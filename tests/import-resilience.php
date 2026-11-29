<?php
/** php tests/import-resilience.php /path/to/disposable-wordpress-installation */
require __DIR__ . '/player-import.php';
$checks = 0;
$audit_now = time(); $audit_calls = 0; $metadata_mode = 'normal'; $twitch_mode = 'normal';
$new_live_id = 'craftlive01';
$videos[ $new_live_id ] = array( 'id' => $new_live_id, 'snippet' => array( 'title' => 'Craft beer live discovered today', 'channelId' => $remote_channel, 'liveBroadcastContent' => 'live', 'publishedAt' => gmdate( DATE_ATOM, $audit_now - 600 ), 'thumbnails' => array( 'high' => array( 'url' => 'https://example.com/live-audit.jpg' ) ) ), 'liveStreamingDetails' => array( 'actualStartTime' => gmdate( DATE_ATOM, $audit_now - 90 ) ), 'contentDetails' => array( 'duration' => 'PT0S' ), 'status' => array( 'privacyStatus' => 'public', 'embeddable' => true, 'uploadStatus' => 'processed' ) );
remove_all_filters( 'pre_http_request' );
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$audit_calls, &$metadata_mode, &$twitch_mode, &$videos, $remote_channel, $new_live_id, $audit_now ) {
	++$audit_calls;
	$host = wp_parse_url( $url, PHP_URL_HOST ); $path = wp_parse_url( $url, PHP_URL_PATH ); parse_str( wp_parse_url( $url, PHP_URL_QUERY ) ?? '', $q );
	$body = null;
	if ( 'www.googleapis.com' === $host ) {
		if ( '/youtube/v3/search' === $path ) { $body = array( 'items' => array( array( 'id' => array( 'videoId' => $new_live_id ) ) ) ); }
		if ( '/youtube/v3/channels' === $path ) { $body = array( 'items' => array( array( 'id' => $remote_channel, 'contentDetails' => array( 'relatedPlaylists' => array( 'uploads' => 'UUfixtureAudit' ) ) ) ) ); }
		if ( '/youtube/v3/playlistItems' === $path ) { $body = array( 'items' => array( array( 'contentDetails' => array( 'videoId' => 'beer0000002', 'videoPublishedAt' => $videos['beer0000002']['snippet']['publishedAt'] ) ) ) ); }
		if ( '/youtube/v3/videos' === $path ) {
			if ( 'error' === $metadata_mode ) { return array( 'response' => array( 'code' => 503 ), 'body' => '{}' ); }
			$items = array_values( array_intersect_key( $videos, array_fill_keys( explode( ',', $q['id'] ), true ) ) );
			if ( 'missing' === $metadata_mode ) { $items = array(); }
			if ( 'malformed' === $metadata_mode ) { $items = array( array( 'id' => 'unsolicited' ) ); }
			if ( 'incomplete' === $metadata_mode ) { foreach ( $items as &$item ) { unset( $item['contentDetails'] ); } unset( $item ); }
			if ( 'incomplete_live' === $metadata_mode ) { foreach ( $items as &$item ) { unset( $item['liveStreamingDetails'] ); } unset( $item ); }
			if ( 'private' === $metadata_mode ) { foreach ( $items as &$item ) { $item['status']['privacyStatus'] = 'private'; } unset( $item ); }
			$body = array( 'items' => $items );
		}
	}
	if ( 'id.twitch.tv' === $host ) { $body = array( 'access_token' => 'fixture-audit-token', 'expires_in' => 3600 ); }
	if ( 'api.twitch.tv' === $host && '/helix/streams' === $path ) {
		$items = array( array( 'id' => 'audit-stream', 'user_login' => 'beerqa', 'type' => 'live', 'started_at' => gmdate( DATE_ATOM, $audit_now - 300 ), 'title' => 'Craft beer stream', 'thumbnail_url' => 'https://example.com/twitch-audit.jpg' ) );
		if ( 'malformed' === $twitch_mode ) { $items = array( array( 'id' => 'audit-incomplete' ) ); }
		if ( 'offline' === $twitch_mode ) { $items = array(); }
		$body = array( 'data' => $items );
	}
	if ( null === $body ) { throw new RuntimeException( 'Unexpected mocked endpoint ' . $host . $path ); }
	return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( $body ) );
}, 10, 3 );

$details = new ReflectionMethod( BSC_TV_Sync::class, 'yt_details' );
$source = BSC_TV_Player_Import::index()['youtube:beer0000002'][0];
$editorial = BSC_TV_Content::data( $source->ID );
update_post_meta( $source->ID, BSC_TV_Player::MEDIA, array( 'mode' => 'yes', 'duration' => 3600, 'published_at' => $audit_now - DAY_IN_SECONDS ) );
import_check( isset( BSC_TV_Player::media()['youtube:beer0000002'] ), 'The availability fixture begins as a manually included replay' );
$metadata_mode = 'missing'; list( $returned, $failed ) = $details->invoke( null, 'fixture-youtube-key', array( 'beer0000002' ) );
import_check( ! $returned && ! $failed && false === get_post_meta( $source->ID, BSC_TV_Player::ACCESS, true )['available'] && ! isset( BSC_TV_Player::media()['youtube:beer0000002'] ), 'An authoritative missing video leaves the catalogue without deleting or recreating its show' );
foreach ( array( 'error', 'malformed' ) as $metadata_mode ) {
	list( $returned, $failed ) = $details->invoke( null, 'fixture-youtube-key', array( 'beer0000002' ) );
	import_check( isset( $failed['beer0000002'] ) && false === get_post_meta( $source->ID, BSC_TV_Player::ACCESS, true )['available'], 'A failed or malformed metadata response preserves a known unavailable video: ' . $metadata_mode );
}
$metadata_mode = 'incomplete'; $details->invoke( null, 'fixture-youtube-key', array( 'beer0000002' ) );
import_check( false === get_post_meta( $source->ID, BSC_TV_Player::ACCESS, true )['available'], 'Incomplete returned metadata cannot clear a previous availability restriction' );
$metadata_mode = 'normal'; $details->invoke( null, 'fixture-youtube-key', array( 'beer0000002' ) );
import_check( isset( BSC_TV_Player::media()['youtube:beer0000002'] ), 'A later complete public response restores the existing replay' );
$metadata_mode = 'private'; $details->invoke( null, 'fixture-youtube-key', array( 'beer0000002' ) );
import_check( ! isset( BSC_TV_Player::media()['youtube:beer0000002'] ) && $editorial === BSC_TV_Content::data( $source->ID ), 'A private video cannot bypass availability checks through manual inclusion and preserves editorial data' );
$metadata_mode = 'normal'; $details->invoke( null, 'fixture-youtube-key', array( 'beer0000002' ) );

$post_writes = 0; $state_writes = 0;
add_action( 'save_post', static function ( $id ) use ( $source, &$post_writes ) { if ( $id === $source->ID ) { ++$post_writes; } } );
add_action( 'updated_post_meta', static function ( $meta, $id, $key ) use ( $source, &$state_writes ) { if ( $id === $source->ID && BSC_TV_Content::STATE === $key ) { ++$state_writes; } }, 10, 3 );
$channel = BSC_TV_Player_Import::channels()[ $youtube ]; $index = BSC_TV_Player_Import::index();
$stored = BSC_TV_Sync::state( $source->ID, 'beer0000002' );
$result = BSC_TV_Player_Import::store( $channel, $stored['video'], $audit_now + 60, $index );
import_check( 'unchanged' === $result && ! $post_writes && ! $state_writes && $stored === BSC_TV_Sync::state( $source->ID, 'beer0000002' ), 'An identical replay performs no post or video-state rewrite and keeps its previous modification time' );
$new_metadata = $stored['video']; ++$new_metadata['duration'];
$result = BSC_TV_Player_Import::store( $channel, $new_metadata, $audit_now + 60, $index );
import_check( 'updated' === $result && ! $post_writes && 1 === $state_writes && $new_metadata === BSC_TV_Sync::state( $source->ID, 'beer0000002' )['video'], 'Changed official metadata updates only the video state instead of rewriting the editorial post' );
$videos['beer0000002']['contentDetails']['duration'] = 'PT1H1S';
$job = array( 'key' => $channel['key'], 'cursor' => '', 'pages' => 0, 'attempts' => 0, 'seen' => array(), 'created' => 0, 'updated' => 0, 'skipped' => 0 );
update_option( BSC_TV_Player_Import::STATE, array( 'since' => BSC_TV_Player_Import::since( $audit_now ), 'until' => $audit_now, 'pending' => array( $youtube => $job ), 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0 ) );
$result = BSC_TV_Player_Import::run( true );
import_check( 1 === $result['unchanged'] && ! $result['created'] && ! $result['updated'] && 1 === get_post_meta( $youtube, BSC_TV_Player_Import::REPORT, true )['unchanged'], 'A legacy resumable job gains an unchanged counter without rewriting or duplicating the replay' );

$discover = new ReflectionMethod( BSC_TV_Sync::class, 'discover_youtube' );
$channel = BSC_TV_Sync::discovery_channels( BSC_TV_Sync::settings() )[ $youtube ];
$channel['state'] = array( 'key' => $channel['key'], 'channel_id' => $remote_channel, 'live' => array(), 'schedule' => array() );
update_post_meta( $youtube, BSC_TV_Content::STATE, $channel['state'] );
$discover->invoke( null, $channel, 'fixture-youtube-key', $audit_now );
$fresh = BSC_TV_Sync::state( $youtube, $channel['key'] );
import_check( $new_live_id === $fresh['live'][0]['id'] && $audit_now === $fresh['live_at'], 'Daily discovery immediately confirms a newly discovered YouTube live instead of leaving it only in schedule' );
$metadata_mode = 'error'; $channel['state'] = $fresh;
$discover->invoke( null, $channel, 'fixture-youtube-key', $audit_now + 60 );
$outage = BSC_TV_Sync::state( $youtube, $channel['key'] );
import_check( $fresh['live'] === $outage['live'] && $fresh['live_at'] === $outage['live_at'] && $outage['live_error'], 'A daily API failure preserves the existing live without falsely renewing its confirmation' );
$metadata_mode = 'incomplete_live'; $channel['state'] = $outage;
$discover->invoke( null, $channel, 'fixture-youtube-key', $audit_now + 90 );
$incomplete_live = BSC_TV_Sync::state( $youtube, $channel['key'] );
import_check( $fresh['live'] === $incomplete_live['live'] && $fresh['live_at'] === $incomplete_live['live_at'] && $incomplete_live['live_error'], 'A YouTube live response without streaming timestamps is an error rather than a false end' );
$metadata_mode = 'normal'; $videos[ $new_live_id ]['snippet']['title'] = 'Craft beer live with updated title';
$channel['state'] = $outage; $discover->invoke( null, $channel, 'fixture-youtube-key', $audit_now + 120 );
$fresh = BSC_TV_Sync::state( $youtube, $channel['key'] );
import_check( $videos[ $new_live_id ]['snippet']['title'] === $fresh['live'][0]['title'] && $audit_now + 120 === $fresh['live_at'] && ! $fresh['live_error'], 'A successful later discovery refreshes actual live metadata and clears the old error' );

$twitch_channel = BSC_TV_Sync::discovery_channels( BSC_TV_Sync::settings() )[ $twitch ];
$old_twitch = array( 'id' => 'audit-stream', 'url' => 'https://www.twitch.tv/beerqa', 'title' => 'Craft beer stream', 'start' => $audit_now - 300, 'end' => 0 );
update_post_meta( $twitch, BSC_TV_Content::STATE, array( 'key' => $twitch_channel['key'], 'live' => array( $old_twitch ), 'live_at' => $audit_now - 120 ) );
$sync_settings = BSC_TV_Sync::settings(); $sync_settings['live_enabled'] = true; update_option( BSC_TV_Sync::SETTINGS, $sync_settings );
$twitch_mode = 'malformed'; $metadata_mode = 'error';
$report = BSC_TV_Sync::live();
$twitch_state = BSC_TV_Sync::state( $twitch, $twitch_channel['key'] );
import_check( 'completed_with_errors' === $report['status'] && $report['checked'] >= 2 && $report['errors'] >= 2, 'The live worker reports failed YouTube and Twitch controls instead of reporting a false success' );
import_check( array( $old_twitch ) === $twitch_state['live'] && $audit_now - 120 === $twitch_state['live_at'], 'A malformed Twitch stream batch does not erase or renew an existing live' );
$twitch_mode = 'normal'; $metadata_mode = 'normal';
$report = BSC_TV_Sync::live();
import_check( 'completed' === $report['status'] && ! $report['errors'] && $report['checked'] >= 2, 'Successful live controls have an explicit error-free report' );
$twitch_mode = 'offline'; BSC_TV_Sync::live();
import_check( ! BSC_TV_Sync::state( $twitch, $twitch_channel['key'] )['live'], 'An authoritative empty Twitch stream list still ends a previously confirmed live' );
$held = BSC_TV_Content::lock( BSC_TV_Sync::LOCK ); $before = $audit_calls; $report = BSC_TV_Sync::live();
import_check( 'busy' === $report['status'] && ! $report['checked'] && $before === $audit_calls, 'A busy live worker reports that no control was performed' );
BSC_TV_Content::unlock( BSC_TV_Sync::LOCK, $held );
$sync_settings['live_enabled'] = false; update_option( BSC_TV_Sync::SETTINGS, $sync_settings );
$report = BSC_TV_Sync::live();
import_check( 'disabled' === $report['status'] && ! $report['checked'] && $before === $audit_calls && ! wp_next_scheduled( BSC_TV_Player_Import::JOB ), 'Disabled live controls perform no API request and do not schedule replay imports' );
echo "OK $checks import and source-resilience checks (mocked APIs).\n";
