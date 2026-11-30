<?php
/** Existing two-station behaviour plus real WordPress registry / widgets / Shorts. */
define( 'WP_ADMIN', true );
require __DIR__ . '/stations-integration.php';
require_once dirname( __DIR__ ) . '/includes/stations-admin.php';
$checks = 0; $before_requests = count( $requests );
remove_all_filters( 'pre_http_request' );
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$requests ) { if ( 'my.elementor.com' === wp_parse_url( $url, PHP_URL_HOST ) ) { return array( 'response' => array( 'code' => 200 ), 'body' => '{"pro_widgets":[]}' ); } $requests[] = $url; throw new RuntimeException( 'Unexpected platform request.' ); }, 10, 3 );
delete_option( BSC_TV_Stations::REGISTRY );
$legacy_clock = get_option( BSC_TV_Player::STATE );
$legacy_fr = get_option( BSC_TV_Player::STATE . '_station_fr' );
$new = BSC_TV_Stations::manage( 'create', '', array( 'name' => 'BSC Belgique', 'language' => 'fr', 'url' => 'https://example.com/belgique/', 'logo' => 'https://example.com/belgique.png', 'color' => '#123456' ) );
station_check( 'bsc-belgique' === $new && BSC_TV_Stations::valid( $new ), 'Creating a station persists a selectable stable ID' );
station_check( $legacy_clock === get_option( BSC_TV_Player::STATE ) && $legacy_fr === get_option( BSC_TV_Player::STATE . '_station_fr' ), 'Creating a station preserves both legacy clocks byte for byte' );
$second = BSC_TV_Stations::manage( 'create', '', array( 'name' => 'BSC Belgique' ) );
station_check( $second !== $new && BSC_TV_Stations::valid( $second ), 'Duplicate display names never reuse storage IDs' );
station_check( is_wp_error( BSC_TV_Stations::manage( 'create', '', array( 'name' => array( 'bad' ) ) ) ), 'Malformed names are rejected without PHP errors' );
BSC_TV_Stations::run( $new, static function () use ( $new ) {
	station_check( ! BSC_TV_Player::settings()['enabled'] && ! BSC_TV_Music::settings()['enabled'] && ! BSC_TV_Music::clips(), 'A new station starts with a disabled clock and a separate empty library' );
	station_check( BSC_TV_Stations::key( BSC_TV_Player::STATE ) === BSC_TV_Player::STATE . '_station_' . $new, 'Custom station clocks use independent stable option keys' );
	station_check( BSC_TV_Stations::allows_channel( 1, array( 'language' => 'fr-FR' ) ) && ! BSC_TV_Stations::allows_show( array( 'language' => 'en' ) ), 'Language filtering applies to custom stations' );
	update_option( BSC_TV_Stations::source_key(), array( 'ids' => array( 123 ) ), false );
	station_check( BSC_TV_Stations::allows_channel( 123, array() ) && ! BSC_TV_Stations::allows_channel( 124, array( 'language' => 'fr' ) ), 'Manual source selection belongs to one station' );
	delete_option( BSC_TV_Stations::source_key() );
	station_check( false !== strpos( BSC_TV_Stations::url( 'music' ), 'bsc-tv-music-' . $new ) && 'test:' . $new === BSC_TV_Stations::nonce( 'test' ), 'Admin URLs and nonces carry custom station IDs' );
} );
station_check( 'main' === BSC_TV_Stations::current(), 'Nested station administration restores the original context' );
require_once dirname( __DIR__ ) . '/includes/daily-grid.php';
$all = BSC_TV_Daily_Grid::programme( array( 'station' => 'all' ) );
station_check( false !== strpos( $all['html'], 'data-grid-station="' . $new . '"' ) && false !== strpos( $all['html'], 'https://example.com/belgique/' ), 'The all-stations grid includes custom identities and watch links' );
$badge = BSC_TV_Display::render( array( 'format' => 'badge', 'badge_stations' => 'all' ) );
station_check( false !== strpos( $badge, 'https://example.com/belgique.png' ) && false !== strpos( $badge, 'https://example.com/belgique/' ), 'The multi-station badge uses custom logos rather than World overrides' );
BSC_TV_Player_Admin::menu(); BSC_TV_Stations_Admin::register();
global $submenu;
station_check( (bool) array_filter( $submenu['bsc-tv'], static function ( $entry ) use ( $new ) { return $entry[2] === 'bsc-tv-live-' . $new && 'manage_options' === $entry[1]; } ), 'Custom stations get administrator-only programming pages' );
$overview = BSC_TV_Stations_Admin::overview( $new );
station_check( false === $overview['settings']['enabled'] && 0 === $overview['clips'] && isset( $overview['sources'] ), 'Dashboard metrics read the correct local station library' );
$GLOBALS['wp_rest_server'] = new WP_REST_Server();
$server = $GLOBALS['wp_rest_server']; do_action( 'rest_api_init', $server );
foreach ( array( '/bsc-tv/v1/player', '/bsc-tv/v1/day', '/bsc-tv/v1/daily-grid' ) as $route ) {
	$request = new WP_REST_Request( 'GET', $route ); $request->set_param( 'station', $new );
	$response = $server->dispatch( $request );
	station_check( 200 === $response->get_status(), 'The public route accepts custom station IDs: ' . $route );
}
require_once dirname( __DIR__ ) . '/includes/widget-style-controls.php';
require_once dirname( __DIR__ ) . '/includes/daily-grid-widget.php';
Elementor\Plugin::instance()->editor->set_edit_mode( true );
$widget = new BSC_TV_Daily_Grid_Widget();
$controls = $widget->get_stack( false );
station_check( isset( $controls['controls']['station']['options'][ $new ] ), 'Elementor exposes custom stations in its grid selector' );
Elementor\Plugin::instance()->editor->set_edit_mode( false );
$lease = BSC_TV_Content::lock( BSC_TV_Stations::LOCK ); $held_registry = get_option( BSC_TV_Stations::REGISTRY );
station_check( is_wp_error( BSC_TV_Stations::manage( 'save', $new, array( 'name' => 'Concurrent edit' ) ) ) && $held_registry === get_option( BSC_TV_Stations::REGISTRY ), 'A competing station update cannot overwrite the registry' );
BSC_TV_Content::unlock( BSC_TV_Stations::LOCK, $lease );
ob_start(); BSC_TV_Stations_Admin::page(); $html = ob_get_clean();
if ( getenv( 'BSC_TV_STATION_PREVIEW' ) ) { file_put_contents( getenv( 'BSC_TV_STATION_PREVIEW' ), $html ); }
station_check( false !== strpos( $html, 'Tableau de bord des chaînes' ) && false !== strpos( $html, 'Créer la chaîne' ) && false !== strpos( $html, 'bsc_tv_station_transitions' ) && false !== strpos( $html, 'bsc-tv-imports' ), 'Dashboard renders management, transitions and shared import access' );
station_check( ! preg_match( '/<form\b[^>]*>(?:(?!<\/form>).)*<form\b/s', $html ), 'Dashboard actions never produce nested forms' );
BSC_TV_Stations::run( $new, static function () use ( $new ) {
	$config = BSC_TV_Music::settings();
	station_check( 4 === count( BSC_TV_Music::animations( $config ) ), 'Existing bundled defaults remain the four BSC films' );
	$before = get_option( BSC_TV_Music::SETTINGS );
	BSC_TV_Stations_Admin::update_transitions( array( 'bundled_ids' => array( 'moon' ), 'animation_ids' => array(), 'bundled_animation' => 1, 'animations_enabled' => 1, 'enabled' => 1, 'threshold' => 2 ) );
	$after = BSC_TV_Music::settings();
	station_check( array( 'moon' ) === array_column( BSC_TV_Music::animations(), 'id' ), 'Per-film transition selection is honored by the public loading library' );
	station_check( ! $after['enabled'] && 40 === $after['threshold'] && $before === get_option( BSC_TV_Music::SETTINGS ), 'Transition changes cannot overwrite musical settings or another station' );
	BSC_TV_Stations_Admin::update_transitions( array( 'animations_enabled' => 0 ) );
	station_check( ! BSC_TV_Music::animations() && ! BSC_TV_Player::loading_animations() && ! BSC_TV_Music::soundtrack()['url'], 'Disabling transitions also disables fallback video and soundtrack' );
	$render = BSC_TV_Player::render( array( 'station' => $new, 'transition_mode' => 'custom', 'transition_video' => array( 'url' => 'https://example.com/fixed.mp4' ) ) );
	station_check( false === strpos( $render, 'data-src="https://example.com/fixed.mp4"' ), 'A station-wide transition switch also governs fixed Elementor loading clips' );
	$item = array( 'key' => 'upcoming-fixture', 'title' => 'Attente', 'start' => time(), 'expected_start' => time() + 60 );
	$waiting = BSC_TV_Player_Live::decorate( $item, BSC_TV_Player::settings(), time() + 5 );
	station_check( '' === $waiting['identity']['entry_video'], 'A delayed live never restores an animation removed by the administrator' );
} );
$clock_key = BSC_TV_Player::STATE . '_station_' . $new;
$clock_before = get_option( $clock_key ); $music_before = get_option( BSC_TV_Music::SETTINGS . '_station_' . $new );
BSC_TV_Stations::manage( 'save', $new, array( 'name' => 'Belgique renommée', 'language' => 'fr', 'url' => 'https://example.com/belgique/' ) );
station_check( BSC_TV_Stations::valid( $new ) && 'Belgique renommée' === BSC_TV_Stations::brand( $new )['name'] && $clock_before === get_option( $clock_key ), 'Renaming preserves station ID and clock' );
BSC_TV_Stations::manage( 'archive', $new );
station_check( ! BSC_TV_Stations::valid( $new ) && $clock_before === get_option( $clock_key ) && $music_before === get_option( BSC_TV_Music::SETTINGS . '_station_' . $new ), 'Trash removes a station without destroying its clock or library settings' );
station_check( false === strpos( BSC_TV_Daily_Grid::programme( array( 'station' => 'all' ) )['html'], 'data-grid-station="' . $new . '"' ), 'Trashed stations disappear from the all-stations grid' );
station_check( false === strpos( BSC_TV_Day::render( array( 'station' => $new ) ), 'data-bsc-day' ) && false === strpos( BSC_TV_Display::render( array( 'station' => $new, 'format' => 'badge' ) ), 'data-bsc-tv=' ) && false === strpos( BSC_TV_Daily_Grid::render( array( 'station' => $new ) ), 'data-bsc-daily-grid' ), 'An old widget cannot substitute World for a trashed station' );
BSC_TV_Stations::manage( 'restore', $new );
station_check( BSC_TV_Stations::valid( $new ) && $clock_before === get_option( $clock_key ), 'Restore recovers the same station data' );
$world_brand = BSC_TV_Stations::brand( 'main' );
BSC_TV_Stations::manage( 'save', 'main', array( 'name' => $world_brand['name'], 'url' => 'https://example.com/world-new/', 'logo' => 'https://example.com/world-new.png' ) );
$defaults = BSC_TV_Daily_Grid::config( array( 'world_watch_url' => BSC_TV_Display::LIVE_PAGE, 'world_logo' => BSC_TV_URL . 'assets/media/station-world.png' ) );
station_check( 'https://example.com/world-new/' === $defaults['world_watch_url'] && 'https://example.com/world-new.png' === $defaults['world_logo'] && 'https://example.com/world-new/' === BSC_TV_Stations::watch_url( BSC_TV_Display::LIVE_PAGE, 'main' ), 'Changing station identity updates legacy default widget links and logos' );
BSC_TV_Stations::manage( 'save', 'main', $world_brand );

// Real short runtimes on both historical antennas, sharing the broadcast clock.
$short_ids = array(); $now = time();
foreach ( array( 1, 7, 42, 179 ) as $i => $duration ) {
	$video_id = 'shortall00' . $i;
	$id = station_post( BSC_TV_Content::SHOW, 'Short intégral ' . $duration . ' s', array( 'url' => 'https://www.youtube.com/shorts/' . $video_id, 'platform' => 'youtube', 'language' => 'fr', 'channel_id' => $fr1, 'status' => 'ended', 'duration' => $duration, 'published_at' => $now - 3600, 'playable' => true ) );
	$short_ids[ $id ] = $duration;
}
foreach ( array( 'main', 'fr' ) as $station ) {
	BSC_TV_Stations::run( $station, static function () use ( $short_ids, $now, $station ) {
		update_option( BSC_TV_Stations::key( BSC_TV_Player::SETTINGS ), array( 'enabled' => true, 'short_programmes' => 'mixed', 'repeat_hours' => 0 ), false );
		delete_transient( BSC_TV_Stations::key( BSC_TV_Player::CACHE ) );
		$pool = BSC_TV_Player::media();
		foreach ( $short_ids as $id => $duration ) {
			$match = array_values( array_filter( $pool, static function ( $row ) use ( $id ) { return $row['show_id'] === $id; } ) );
			station_check( 1 === count( $match ) && $duration === $match[0]['duration'], $station . ': official Shorts metadata retains the exact ' . $duration . '-second runtime' );
			$key = $match[0]['key']; $chosen = BSC_TV_Player::select( array( $key => $match[0] ), array(), BSC_TV_Player::settings(), $now );
			station_check( $chosen && $chosen['duration'] === $duration, $station . ': automatic selection includes the complete short runtime' );
		}
		$media = $match[0];
		update_option( BSC_TV_Stations::key( BSC_TV_Player::STATE ), array( 'vod' => $media + array( 'start' => $now - 10, 'end' => $now - 10 + $duration ), 'plan_short_mode' => 'mixed', 'plan' => array() ), false );
		$a = BSC_TV_Player::snapshot( $now ); $b = BSC_TV_Player::snapshot( $now );
		station_check( $a['current']['start'] === $b['current']['start'] && 10 === $a['current']['offset'] && $duration === $a['current']['end'] - $a['current']['start'], $station . ': two visitors join the same full-length short at the same clock offset' );
	} );
}

// An additional enabled station participates in the existing hosting job too.
$custom_snapshot = BSC_TV_Stations::run( $new, static function () {
	update_option( BSC_TV_Stations::key( BSC_TV_Player::SETTINGS ), array( 'enabled' => true, 'short_programmes' => 'mixed', 'repeat_hours' => 0 ), false );
	delete_option( BSC_TV_Stations::key( BSC_TV_Player::STATE ) );
	return BSC_TV_Player::snapshot();
} );
station_check( ! empty( $custom_snapshot['current'] ) && $new === $custom_snapshot['station'], 'An enabled new station builds its independent real programme' );
delete_option( BSC_TV_Server::TICK ); BSC_TV_Server::tick();
station_check( ! empty( get_option( $clock_key )['plan'] ), 'The existing Infomaniak tick prepares custom station schedules without another task' );
$custom_grid = BSC_TV_Daily_Grid::programme( array( 'station' => $new ) );
station_check( false !== strpos( $custom_grid['html'], 'data-grid-key="' . $new . ':' ) && false === strpos( $custom_grid['html'], 'English' ), 'A custom station grid renders programmes from its own language selection' );

// Real HTTP authorization gates: a subscriber and a cross-station nonce cannot mutate.
add_filter( 'wp_die_handler', static function () { return static function () { throw new RuntimeException( 'Expected access denial' ); }; } );
$subscriber = wp_insert_user( array( 'user_login' => 'station-subscriber', 'user_pass' => 'fixture-only', 'role' => 'subscriber' ) );
wp_set_current_user( $subscriber );
$registry_before = get_option( BSC_TV_Stations::REGISTRY ); $denied = false;
try { BSC_TV_Stations_Admin::handle(); } catch ( RuntimeException $e ) { $denied = true; }
station_check( $denied && $registry_before === get_option( BSC_TV_Stations::REGISTRY ), 'Station management rejects unauthorized users without mutation' );
wp_set_current_user( $admins[0]->ID );
$_POST = array( 'station' => $new ); $_REQUEST = array( '_wpnonce' => wp_create_nonce( 'bsc_tv_station_manage:fr' ) );
$denied = false; try { BSC_TV_Stations_Admin::handle(); } catch ( RuntimeException $e ) { $denied = true; }
station_check( $denied && $registry_before === get_option( BSC_TV_Stations::REGISTRY ), 'A valid nonce for France cannot manage another station' );
station_check( $before_requests === count( $requests ), 'Registry, dashboards and Shorts playback made zero platform requests' );
BSC_TV_Stations::manage( 'archive', 'main' ); BSC_TV_Stations::manage( 'archive', 'fr' ); BSC_TV_Stations::manage( 'archive', $second );
ob_start(); BSC_TV_Player_Admin::imports( true ); $shared_import = ob_get_clean();
station_check( false !== strpos( $shared_import, 'bsc_tv_server_mode' ) && false !== strpos( $shared_import, 'bsc_tv_player_import_scope' ), 'Shared import configuration remains usable when World is in the trash' );
station_check( is_wp_error( BSC_TV_Stations::manage( 'archive', $new ) ), 'The final active station cannot be removed' );
station_check( 'bsc-tv-live-fr' === BSC_TV_Stations::slug( 'live', 'fr' ), 'Legacy France admin bookmarks remain stable' );
echo "OK {$checks} station management and complete Shorts checks.\n";
