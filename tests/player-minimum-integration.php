<?php
/** Reuse the disposable WordPress/Elementor grid integration, then check French duration policy. */
require __DIR__ . '/daily-grid-integration.php';
require_once dirname( __DIR__ ) . '/includes/player-admin.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
$checks = 0;
update_option( BSC_TV_Player_Import::SCOPE, 'recent', false );
$minimum_requests = 0;
$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) ); wp_set_current_user( $admins[0]->ID );
$world_settings = BSC_TV_Player::settings();
$fr_settings = BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player', 'settings' ) );
grid_check( 0 === $world_settings['minimum_programme_minutes'] && 0 === $fr_settings['minimum_programme_minutes'] && 'mixed' === $fr_settings['short_programmes'] && ! $fr_settings['prefer_full_programmes'], 'France includes short formats by default while World retains its existing duration policy' );
$fr_option = BSC_TV_Player::SETTINGS . '_station_fr';
update_option( $fr_option, array( 'enabled' => true, 'repeat_hours' => 0, 'live_priority' => true, 'short_programmes' => 'filtered', 'minimum_programme_minutes' => 5 ), false );
$short_source_id = 'UC' . str_repeat( 's', 22 );
$short_channel = grid_post( BSC_TV_Content::CHANNEL, 'Source française de Shorts', BSC_TV_Content::channel_data( array( 'url' => 'https://www.youtube.com/channel/' . $short_source_id, 'language' => 'fr' ) ) );
update_post_meta( $short_channel, BSC_TV_Content::STATE, array( 'key' => $short_source_id, 'channel_id' => $short_source_id, 'uploads_playlist' => 'UU' . str_repeat( 's', 22 ) ) );
$short_ids = array();
for ( $i = 0; $i < 8; ++$i ) {
	$video = 'microfr000' . $i;
	$id = grid_post( BSC_TV_Content::SHOW, 'Format court français ' . $i, array( 'url' => 'https://youtu.be/' . $video, 'platform' => 'youtube', 'channel_id' => $short_channel, 'language' => 'fr', 'status' => 'ended' ) );
	update_post_meta( $id, BSC_TV_Player::MEDIA, array( 'mode' => 'yes', 'duration' => 42, 'published_at' => $now - DAY_IN_SECONDS ) ); $short_ids[] = $id;
}
update_option( BSC_TV_Sync::SETTINGS, array( 'youtube_key' => 'fixture-minimum-only', 'live_enabled' => false ), false );
$channels = BSC_TV_Player_Import::channels();
$inventory = BSC_TV_Player_Import::inventory( $channels );
grid_check( isset( $inventory[ $short_channel ] ) && 300 === $inventory[ $short_channel ]['minimum_duration'] && ! $inventory[ $short_channel ]['usable_keys'], 'Eight French Shorts do not count as eight usable full episodes for archive enrichment' );
grid_check( 'main' === BSC_TV_Stations::current(), 'Import inventory restores the enclosing station context' );
$pool = BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player', 'media' ) );
grid_check( 8 === count( array_intersect( $short_ids, array_column( $pool, 'show_id' ) ) ), 'Short formats remain available in the catalogue for editorial scheduling' );
$actual = BSC_TV_Player::snapshot( $now, 'fr' );
grid_check( $actual['current'] && $actual['current']['end'] - $actual['current']['start'] >= 300 && ! array_filter( $actual['next'], static function ( $item ) { return empty( $item['music'] ) && ! $item['live'] && $item['end'] - $item['start'] < 300; } ), 'The real public French clock and its forecast use complete programmes' );
$raw = get_option( BSC_TV_Player::STATE . '_station_fr' );
grid_check( count( $raw['plan'] ) > 5 && ! array_filter( $raw['plan'], static function ( $row ) { return empty( $row['music'] ) && empty( $row['fixed'] ) && $row['end'] - $row['start'] < 300; } ), 'Persisted French scheduling also contains no automatic microprogrammes' );
ob_start(); BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player_Admin', 'page' ) ); $admin_html = ob_get_clean();
grid_check( false !== strpos( $admin_html, 'bsc_player[minimum_programme_minutes]' ) && false !== strpos( $admin_html, 'Durée minimale automatique : 5 min.' ) && false !== strpos( $admin_html, '8 format(s) court(s) exclus' ), 'The French administration exposes the minimum and explains short-only sources' );
update_option( $fr_option, array( 'enabled' => true, 'minimum_programme_minutes' => 0 ), false );
grid_check( 0 === BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player', 'settings' ) )['minimum_programme_minutes'], 'An explicit zero duration override persists on France' );
update_option( $fr_option, array( 'enabled' => true, 'short_programmes' => 'filtered', 'minimum_programme_minutes' => 9999 ), false );
grid_check( 120 === BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player', 'settings' ) )['minimum_programme_minutes'], 'Saved minimums are bounded to the administration range' );
update_option( $fr_option, array( 'enabled' => true, 'repeat_hours' => 0, 'live_priority' => true ), false );
grid_check( 0 === count( $requests ), 'Catalogue filtering, diagnostics and public forecasts made no external API request' );

// This legacy enrichment scenario explicitly chooses the optional long-format policy.
update_option( BSC_TV_Player::SETTINGS, array_replace( BSC_TV_Player::settings(), array( 'short_programmes' => 'filtered', 'prefer_full_programmes' => true ) ), false );
// A resumed daily job must keep its wider window after a page of eight Shorts,
// then return to the normal window only after eight distinct complete episodes.
remove_all_filters( 'pre_http_request' );
$page_number = 0; $metadata_calls = 0; $old_published = gmdate( DATE_ATOM, $now - 180 * DAY_IN_SECONDS );
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$page_number, &$metadata_calls, &$minimum_requests, $short_source_id, $old_published ) {
	$path = wp_parse_url( $url, PHP_URL_PATH ); parse_str( wp_parse_url( $url, PHP_URL_QUERY ) ?? '', $query );
	if ( '/youtube/v3/playlistItems' === $path ) {
		++$page_number; ++$minimum_requests; $items = array();
		for ( $i = 0; $i < 8; ++$i ) { $items[] = array( 'contentDetails' => array( 'videoId' => ( 1 === $page_number ? 'clipfr0000' : 'longfr0000' ) . $i, 'videoPublishedAt' => $old_published ) ); }
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'items' => $items, 'nextPageToken' => 'minimum-page-' . $page_number ) ) );
	}
	if ( '/youtube/v3/videos' === $path ) {
		++$metadata_calls; ++$minimum_requests; $items = array();
		foreach ( explode( ',', $query['id'] ?? '' ) as $id ) { $items[] = array( 'id' => $id, 'snippet' => array( 'channelId' => $short_source_id, 'title' => 'Fixture ' . $id, 'publishedAt' => $old_published, 'liveBroadcastContent' => 'none' ), 'contentDetails' => array( 'duration' => 1 === $page_number ? 'PT42S' : 'PT20M' ), 'status' => array( 'privacyStatus' => 'public', 'embeddable' => true ) ); }
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'items' => $items ) ) );
	}
	throw new RuntimeException( 'Unexpected external request during minimum-duration test.' );
}, 10, 3 );
delete_option( BSC_TV_Player_Import::STATE );
$first_import = BSC_TV_Player_Import::run( true );
$first_job = $first_import['pending'][ $short_channel ];
grid_check( 1 === $page_number && 1 === $metadata_calls && 8 === $first_job['created'], 'The normal daily worker imports a mocked page of eight short videos' );
grid_check( ! $first_job['usable_keys'] && $first_job['since'] < $first_import['since'], 'Short metadata does not prematurely end the twelve-month enrichment window' );
$second_import = BSC_TV_Player_Import::run( true );
$second_job = $second_import['pending'][ $short_channel ];
grid_check( 8 === count( $second_job['usable_keys'] ) && $second_job['since'] === $second_import['since'], 'Eight distinct complete episodes restore the normal two-month window' );
grid_check( 4 === $minimum_requests && ! wp_next_scheduled( BSC_TV_Player_Import::JOB ), 'Enrichment stays inside the ordinary import pages and adds no WP-Cron or extra import frequency' );
echo "OK {$checks} French minimum-duration WordPress/import checks.\n";
