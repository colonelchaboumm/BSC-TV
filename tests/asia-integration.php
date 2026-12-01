<?php
/** Real WordPress/Elementor installation, import eligibility and three independent clocks. */
if ( 'cli' !== PHP_SAPI ) { http_response_code( 404 ); exit; }
define( 'WP_ADMIN', true ); define( 'WP_HTTP_BLOCK_EXTERNAL', true );
$fixture = rtrim( $argv[1] ?? '', '/\\' );
if ( ! is_file( $fixture . '/wp-load.php' ) ) { throw new RuntimeException( 'Provide the disposable WordPress fixture.' ); }
$directory = sys_get_temp_dir() . '/bsc-tv-asia-' . bin2hex( random_bytes( 6 ) ); mkdir( $directory );
$database = $directory . '/bsc-tv-integration.sqlite'; copy( $fixture . '/wp-content/database/bsc-tv-integration.sqlite', $database ); define( 'DB_PATH', $database );
$wp_filter['option_active_plugins'][10][] = array( 'function' => static function ( $plugins ) { return array_values( array_diff( $plugins, array( 'bsc-tv/bsc-tv.php' ) ) ); }, 'accepted_args' => 1 );
$wp_filter['plugins_loaded'][0][] = array( 'function' => static function () { require dirname( __DIR__ ) . '/bsc-tv.php'; }, 'accepted_args' => 0 );
require $fixture . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
set_transient( Elementor\Api::TRANSIENT_KEY_PREFIX . ELEMENTOR_VERSION, array( 'pro_widgets' => array() ), HOUR_IN_SECONDS );
$checks = 0; $requests = array();
function asia_check( $ok, $label ) { global $checks; ++$checks; if ( ! $ok ) { throw new RuntimeException( $label ); } }
function asia_run( $callback ) { return BSC_TV_Stations::run( 'asia', $callback ); }
function asia_post( $type, $title, $meta = array(), $status = 'publish' ) { return wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => wp_slash( $title ), 'meta_input' => wp_slash( $meta ) ), true ); }
foreach ( get_posts( array( 'post_type' => array( BSC_TV_Content::CHANNEL, BSC_TV_Content::SHOW, BSC_TV_Music::POST ), 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'trash', BSC_TV_Content::ARCHIVED ), 'posts_per_page' => -1 ) ) as $post ) { wp_delete_post( $post->ID, true ); }
delete_option( BSC_TV_Stations::REGISTRY ); delete_option( BSC_TV_Asia::REPORT );
foreach ( array( 'bsc_tv_station_sources_asia', BSC_TV_Player::SETTINGS . '_station_asia', BSC_TV_Music::SETTINGS . '_station_asia', BSC_TV_Player::STATE . '_station_asia' ) as $key ) { delete_option( $key ); }
update_option( 'timezone_string', 'Europe/Paris' ); BSC_TV_Server::set_mode( true );
update_option( BSC_TV_Sync::SETTINGS, array( 'youtube_key' => 'local-fixture-key', 'live_enabled' => false ), false );
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$requests ) { $requests[] = $url; return new WP_Error( 'unexpected_http', 'Asia setup and views must use local data only.' ); }, 10, 3 );
wp_set_current_user( 0 );
asia_check( is_wp_error( BSC_TV_Asia::ensure() ) && ! BSC_TV_Stations::valid( 'asia' ), 'Anonymous requests cannot create or seed a station' );
$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) ); wp_set_current_user( $admins[0]->ID );
$manifest = BSC_TV_Asia::manifest();
asia_check( 8 === count( $manifest['channels'] ) && 6 === count( $manifest['music'] ), 'Starter selection contains eight video sources and six official music references' );
$profile = asia_post( BSC_BDD_Content::POST_TYPE, 'Yo-Ho Brewing fixture' );
$existing = asia_post( BSC_TV_Content::CHANNEL, 'Yo-Ho · editorial name', array( BSC_TV_Content::DATA => BSC_TV_Content::channel_data( array( 'url' => $manifest['channels'][0]['aliases'][0], 'language' => 'ja', 'bdd_id' => $profile ) ) ) );
$original_data = BSC_TV_Content::data( $existing );
$base_clip = array( 'artist' => 'Existing approved artist', 'title' => 'Y2K selection', 'youtube_id' => 'asiamusic01', 'url' => 'https://youtu.be/asiamusic01', 'duration' => 245, 'year' => 2005, 'region' => 'us', 'categories' => array( 'morning', 'day', 'evening', 'night' ), 'active' => true, 'official' => true, 'rights' => 'confirmed', 'rights_note' => 'Existing fixture approval; never fabricate one during setup.', 'availability' => 'available', 'checked_at' => time() );
$approved = asia_post( BSC_TV_Music::POST, 'Existing approved clip', array( BSC_TV_Music::META => $base_clip ) );
$old_music = get_post_meta( $approved, BSC_TV_Music::META, true );
foreach ( array( 1999, 2010, 0 ) as $i => $year ) { asia_post( BSC_TV_Music::POST, 'Out of decade', array( BSC_TV_Music::META => array_replace( $base_clip, array( 'year' => $year, 'youtube_id' => 'outdecade0' . $i ) ) ) ); }
asia_post( BSC_TV_Music::POST, 'Unapproved clip', array( BSC_TV_Music::META => array_replace( $base_clip, array( 'rights' => 'pending', 'youtube_id' => 'pending0001' ) ) ) );
// Reproduce a global catalogue exceeding the previous 1,000-row cap before Asia is seeded.
global $wpdb; $wpdb->query( 'START TRANSACTION' );
for ( $i = 0; $i < 1005; ++$i ) {
	$id = asia_post( BSC_TV_Music::POST, 'Other library ' . $i, array( BSC_TV_Music::META => array( 'station' => 'fr', 'year' => 1995, 'active' => false ) ) );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
}
$wpdb->query( 'COMMIT' );
$before = array();
foreach ( array( 'main', 'fr' ) as $station ) { $before[ $station ] = BSC_TV_Stations::run( $station, static function () { return array_map( static function ( $key ) { return get_option( BSC_TV_Stations::key( $key ), 'missing' ); }, array( BSC_TV_Player::STATE, BSC_TV_Player::SETTINGS, BSC_TV_Music::SETTINGS ) ); } ); }
$cron = _get_cron_array(); $daily = get_option( BSC_TV_Server::REPORT );
$report = BSC_TV_Asia::ensure();
asia_check( ! is_wp_error( $report ) && 'ready' === $report['status'] && BSC_TV_Stations::valid( 'asia' ), 'An administrator prepares the station without a second plugin or manual seed import' );
asia_check( 3 === count( BSC_TV_Stations::choices() ) && 'all' === BSC_TV_Stations::brand( 'asia' )['language'], 'Asia is a separate multilingual antenna' );
asia_check( 8 === count( $report['source_ids'] ) && in_array( $existing, $report['source_ids'], true ), 'Known channel handles are reused alongside canonical channel IDs' );
asia_check( $original_data === BSC_TV_Content::data( $existing ) && 'Yo-Ho · editorial name' === get_the_title( $existing ), 'Existing BDD association, source language and editorial name survive setup' );
asia_check( 8 === count( BSC_TV_Content::posts( BSC_TV_Content::CHANNEL ) ), 'Alias recognition avoids a duplicate source' );
asia_check( 8 === count( array_intersect( $report['source_ids'], array_keys( BSC_TV_Player_Import::channels() ) ) ), 'All published Asian sources enter the existing daily YouTube importer' );
asia_check( $cron === _get_cron_array() && $daily === get_option( BSC_TV_Server::REPORT ) && ! $requests, 'Preparing Asia creates no API call, daily claim or WP-Cron task in hosting mode' );
foreach ( $before as $station => $values ) {
	$after = BSC_TV_Stations::run( $station, static function () { return array_map( static function ( $key ) { return get_option( BSC_TV_Stations::key( $key ), 'missing' ); }, array( BSC_TV_Player::STATE, BSC_TV_Player::SETTINGS, BSC_TV_Music::SETTINGS ) ); } );
	asia_check( $values === $after, $station . ': setup preserves the saved clock and player/music settings' );
}
$music = asia_run( array( 'BSC_TV_Music', 'settings' ) ); $clips = asia_run( array( 'BSC_TV_Music', 'clips' ) );
asia_check( 7 === count( $clips ) && 1 === $report['copied_music'], 'Asia clips remain visible beyond 1,000 records in other libraries, with one approved Y2K copy' );
asia_check( 2000 === $music['year_min'] && 2009 === $music['year_max'] && 'asia_world' === $music['region_filter'] && $music['enabled'] && $music['flexible'], 'The independent music clock enforces the requested decade and Asian/international selection' );
asia_check( BSC_TV_Music::valid_bands( $music ), 'Four editable dayparts cover the day without overlapping' );
foreach ( array( 'asia', 'world' ) as $region ) {
	foreach ( array( 1999 => false, 2000 => true, 2009 => true, 2010 => false, 0 => false ) as $year => $eligible ) { asia_check( $eligible === BSC_TV_Music::in_selection( array( 'region' => $region, 'year' => $year ), $music ), $region . ': accept only a known year within 2000–2009, year ' . $year ); }
}
asia_check( ! BSC_TV_Music::in_selection( array( 'region' => 'other', 'year' => 2005 ), $music ), 'Unclassified playlist entries wait for an explicit selection' );
asia_check( 1 === count( asia_run( array( 'BSC_TV_Music', 'pool' ) ) ), 'New music references wait for duration, availability and editorial validation' );
foreach ( $clips as $clip ) {
	if ( empty( $clip['asia_origin'] ) ) { asia_check( ! BSC_TV_Music::approved( $clip ) && 'pending' === $clip['rights'] && 0 === $clip['duration'], 'A researched official URL never invents playback approval or duration' ); }
	else { asia_check( BSC_TV_Music::approved( $clip ) && $old_music['rights_note'] === $clip['rights_note'], 'A copied approved clip retains its existing approval reference' ); }
}
asia_check( $old_music === get_post_meta( $approved, BSC_TV_Music::META, true ), 'Copying music never edits the original World clip' );
$initial_posts = wp_count_posts( BSC_TV_Music::POST )->publish;
asia_check( $report === BSC_TV_Asia::ensure() && $initial_posts === wp_count_posts( BSC_TV_Music::POST )->publish, 'Repeated administration visits leave source/clip IDs and the setup report stable' );
asia_check( BSC_TV_URL . 'assets/media/station-asia.png' === BSC_TV_Stations::brand( 'asia' )['logo'] && IMAGETYPE_PNG === getimagesize( BSC_TV_DIR . 'assets/media/station-asia.png' )[2], 'A new Asia station uses the supplied PNG icon' );
$identities = get_option( BSC_TV_Stations::REGISTRY ); $identities['asia']['logo'] = BSC_TV_URL . 'assets/media/station-asia.svg';
update_option( BSC_TV_Stations::REGISTRY, $identities, false );
asia_check( BSC_TV_URL . 'assets/media/station-asia.png' === BSC_TV_Stations::brand( 'asia' )['logo'] && BSC_TV_Asia::ensure() === $report, 'Existing prepared stations upgrade the placeholder without rerunning setup' );
asia_check( get_option( BSC_TV_Stations::REGISTRY ) === $identities && $initial_posts === wp_count_posts( BSC_TV_Music::POST )->publish, 'Reading the new default image does not rewrite saved identities or music' );
$identities['asia']['logo'] = 'https://example.com/custom-asia.png'; update_option( BSC_TV_Stations::REGISTRY, $identities, false );
asia_check( 'https://example.com/custom-asia.png' === BSC_TV_Stations::brand( 'asia' )['logo'], 'A custom station logo takes precedence over the new bundled icon' );
$override = BSC_TV_Studio::channels( array( 'channels' => array( 'asia' ), 'channel_identity' => array( array( 'station_id' => 'asia', 'logo' => array( 'url' => 'https://example.com/elementor-asia.png' ) ) ) ) );
asia_check( 'https://example.com/elementor-asia.png' === $override['asia']['logo'], 'Explicit Elementor identity overrides remain intact' );
$identities['asia']['logo'] = BSC_TV_URL . 'assets/media/station-asia.png'; update_option( BSC_TV_Stations::REGISTRY, $identities, false );
$now = time(); $shows = array();
foreach ( array_slice( $report['source_ids'], 0, 3 ) as $index => $channel ) {
	foreach ( array( 45, 2700 ) as $i => $duration ) {
		$video = 'asiaqa' . sprintf( '%05d', $index * 2 + $i );
		$shows[] = asia_post( BSC_TV_Content::SHOW, 'Asia programme ' . $index . '-' . $i, array( BSC_TV_Content::DATA => array( 'url' => 'https://www.youtube.com/watch?v=' . $video, 'platform' => 'youtube', 'channel_id' => $channel, 'language' => $index ? 'en' : 'ja', 'status' => 'ended' ), BSC_TV_Player::MEDIA => array( 'mode' => 'yes', 'duration' => $duration, 'published_at' => $now - DAY_IN_SECONDS ) ) );
	}
}
$western = asia_post( BSC_TV_Content::CHANNEL, 'Western fixture source', array( BSC_TV_Content::DATA => BSC_TV_Content::channel_data( array( 'url' => 'https://www.youtube.com/@westernfixture', 'language' => 'en' ) ) ) );
asia_post( BSC_TV_Content::SHOW, 'Western programme must stay outside Asia', array( BSC_TV_Content::DATA => array( 'url' => 'https://youtu.be/western0001', 'platform' => 'youtube', 'channel_id' => $western, 'language' => 'en', 'status' => 'ended' ), BSC_TV_Player::MEDIA => array( 'mode' => 'yes', 'duration' => 2800, 'published_at' => $now - DAY_IN_SECONDS ) ) );
BSC_TV_Stations::invalidate_catalogues(); $pool = asia_run( array( 'BSC_TV_Player', 'media' ) );
asia_check( 6 === count( array_filter( $pool, static function ( $media ) { return ! empty( $media['show_id'] ); } ) ), 'Asian sources include English and Japanese shows without importing the full World catalogue' );
asia_check( 3 === count( array_filter( $pool, static function ( $media ) { return empty( $media['music'] ) && 45 === $media['duration']; } ) ), 'Shorts retain their real duration and remain eligible on Asia' );
$snapshot = BSC_TV_Player::snapshot( $now, 'asia' );
asia_check( 'asia' === $snapshot['station'] && ! empty( $snapshot['current'] ), 'Asia starts its own synchronized broadcast clock' );
$plan = get_option( BSC_TV_Player::STATE . '_station_asia' );
asia_check( count( array_unique( array_column( $plan['plan'], 'channel_id' ) ) ) >= 2, 'The automatic Asia schedule alternates multiple craft beer sources' );
asia_check( array( 'main', 'fr', 'asia' ) === array_keys( BSC_TV_Studio::channels( array() ) ) && array( 'fr' ) === array_keys( BSC_TV_Studio::channels( array( 'channels' => array( 'fr' ) ) ) ), 'New Studio defaults include Asia while existing explicit choices remain intact' );
$_GET['bsc_tv_channel'] = 'asia'; $markup = BSC_TV_Studio::render(); unset( $_GET['bsc_tv_channel'] );
asia_check( false !== strpos( $markup, 'data-studio-station="asia"' ) && 3 === substr_count( $markup, 'data-studio-channel=' ) && 1 === substr_count( $markup, 'data-bsc-player=' ), 'Deep links select Asia with one active player and three channel tabs' );
do_action( 'rest_api_init' );
$request = new WP_REST_Request( 'POST', '/bsc-tv/v1/studio' ); $request->set_body_params( array( 'station' => 'asia', 'options' => array() ) );
$response = rest_do_request( $request );
asia_check( 200 === $response->get_status() && 'asia' === $response->get_data()['station'] && false !== strpos( $response->get_data()['html'], 'station=asia' ), 'The channel-switch endpoint changes both player and day programme to Asia' );
$widget = Elementor\Plugin::instance()->widgets_manager->get_widget_types( 'bsc-tv-studio' ); $stack = $widget->get_stack( false );
asia_check( isset( $stack['controls']['channels']['options']['asia'] ) && in_array( 'asia', $stack['controls']['channels']['default'], true ), 'The real Elementor chooser exposes Asia alongside independent styling controls' );
ob_start(); asia_run( array( 'BSC_TV_Music_Admin', 'page' ) ); $admin = ob_get_clean();
asia_check( false !== strpos( $admin, 'name="station" value="asia"' ) && false !== strpos( $admin, 'Asie + international' ) && false !== strpos( $admin, 'Y2K Morning' ), 'The music administration clearly identifies Asia, decade filters and dayparts' );
$preview = getenv( 'BSC_TV_ASIA_PREVIEW' );
if ( $preview ) {
	wp_mkdir_p( $preview ); file_put_contents( $preview . '/studio.html', $markup );
	$french = asia_post( BSC_TV_Content::CHANNEL, 'French preview source', array( BSC_TV_Content::DATA => BSC_TV_Content::channel_data( array( 'url' => 'https://www.youtube.com/@frasiapreview', 'language' => 'fr' ) ) ) );
	for ( $i = 0; $i < 3; ++$i ) { asia_post( BSC_TV_Content::SHOW, 'French preview programme ' . $i, array( BSC_TV_Content::DATA => array( 'url' => 'https://youtu.be/frpreview0' . $i, 'platform' => 'youtube', 'channel_id' => $french, 'language' => 'fr', 'status' => 'ended' ), BSC_TV_Player::MEDIA => array( 'mode' => 'yes', 'duration' => 2300, 'published_at' => $now - DAY_IN_SECONDS ) ) ); }
	foreach ( array( 'main', 'fr', 'asia' ) as $station ) {
		BSC_TV_Stations::run( $station, static function () { $config = BSC_TV_Player::settings(); $config['enabled'] = true; update_option( BSC_TV_Stations::key( BSC_TV_Player::SETTINGS ), $config, false ); } );
		file_put_contents( $preview . '/' . $station . '.json', wp_json_encode( BSC_TV_Studio::panel( $station, BSC_TV_Studio::config( array() ) ) ) );
		file_put_contents( $preview . '/' . $station . '-player.json', wp_json_encode( BSC_TV_Player::snapshot( null, $station ) ) );
		file_put_contents( $preview . '/' . $station . '-day.json', wp_json_encode( BSC_TV_Day::programme( BSC_TV_Day::config( array( 'station' => $station ) ) ) ) );
	}
	file_put_contents( $preview . '/index-fragment.html', BSC_TV_Studio::render() );
	file_put_contents( $preview . '/second-fragment.html', BSC_TV_Studio::render( array( 'initial_station' => 'fr' ) ) );
	file_put_contents( $preview . '/badge.html', BSC_TV_Display::render( array( 'format' => 'badge', 'badge_stations' => 'all' ) ) );
	ob_start(); BSC_TV_Stations_Admin::page(); file_put_contents( $preview . '/admin.html', ob_get_clean() );
}
// Simulate resuming a partial installation after an editor changes the selection and trashes a source.
$removed = $report['source_ids'][7]; wp_trash_post( $removed );
update_option( 'bsc_tv_station_sources_asia', array( 'ids' => array( $existing ) ), false );
unset( $report['version'] ); update_option( BSC_TV_Asia::REPORT, $report, false );
$resumed = BSC_TV_Asia::ensure();
asia_check( 'trash' === get_post_status( $removed ) && ! in_array( $removed, $resumed['source_ids'], true ) && count( $resumed['held_sources'] ) === 1, 'A resumed setup never recreates or republishes a removed source' );
asia_check( array( 'ids' => array( $existing ) ) === get_option( 'bsc_tv_station_sources_asia' ), 'A resumed setup respects an administrator’s manually edited source selection' );
BSC_TV_Stations::manage( 'archive', 'asia' );
unset( $resumed['version'] ); update_option( BSC_TV_Asia::REPORT, $resumed, false ); $archived = BSC_TV_Asia::ensure();
asia_check( ! BSC_TV_Stations::valid( 'asia' ) && 'existing' === $archived['status'], 'An archived Asia station is never restored automatically' );
// A protected source must be recognized without publishing a duplicate during a fresh preparation.
$rows = get_option( BSC_TV_Stations::REGISTRY ); unset( $rows['asia'] ); update_option( BSC_TV_Stations::REGISTRY, $rows, false );
delete_option( BSC_TV_Asia::REPORT ); delete_option( 'bsc_tv_station_sources_asia' );
wp_update_post( array( 'ID' => $existing, 'post_password' => 'fixture-private' ) );
$source_count = count( get_posts( array( 'post_type' => BSC_TV_Content::CHANNEL, 'post_status' => array( 'publish', 'trash' ), 'posts_per_page' => -1 ) ) );
$protected = BSC_TV_Asia::ensure();
asia_check( ! is_wp_error( $protected ) && ! in_array( $existing, $protected['source_ids'], true ) && in_array( $manifest['channels'][0]['name'], $protected['held_sources'], true ), 'Password-protected starter sources remain held out of Asia programming' );
asia_check( $source_count === count( get_posts( array( 'post_type' => BSC_TV_Content::CHANNEL, 'post_status' => array( 'publish', 'trash' ), 'posts_per_page' => -1 ) ) ), 'Protected sources are not duplicated as public channels' );
asia_check( ! isset( BSC_TV_Player_Import::channels()[ $existing ] ), 'A protected source remains excluded from the daily importer' );
asia_check( ! $requests && ! wp_next_scheduled( BSC_TV_Player_Import::JOB ), 'All setup, rendering and channel-switch checks remain local, without import cron: ' . implode( ', ', array_map( static function ( $url ) { return wp_parse_url( $url, PHP_URL_HOST ); }, $requests ) ) );
echo "OK {$checks} Asia WordPress/Elementor checks.\n";
