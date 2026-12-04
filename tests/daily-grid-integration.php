<?php
/** php tests/daily-grid-integration.php /path/to/disposable-wordpress-installation */
if ( 'cli' !== PHP_SAPI ) { http_response_code( 404 ); exit; }
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
$fixture = isset( $argv[1] ) ? rtrim( $argv[1], '/\\' ) : '';
if ( ! is_file( $fixture . '/wp-load.php' ) ) { throw new RuntimeException( 'Provide the disposable WordPress fixture.' ); }
$directory = sys_get_temp_dir() . '/bsc-tv-daily-grid-' . bin2hex( random_bytes( 6 ) );
mkdir( $directory );
$database = $directory . '/bsc-tv-integration.sqlite';
if ( ! copy( $fixture . '/wp-content/database/bsc-tv-integration.sqlite', $database ) ) { throw new RuntimeException( 'Cannot copy disposable database.' ); }
define( 'DB_PATH', $database );
$wp_filter['option_active_plugins'][10][] = array( 'function' => static function ( $plugins ) { return array_values( array_diff( $plugins, array( 'bsc-tv/bsc-tv.php' ) ) ); }, 'accepted_args' => 1 );
$wp_filter['plugins_loaded'][0][] = array( 'function' => static function () { require dirname( __DIR__ ) . '/bsc-tv.php'; }, 'accepted_args' => 0 );
require $fixture . '/wp-load.php';

$checks = 0;
function grid_check( $value, $message ) { global $checks; ++$checks; if ( ! $value ) { throw new RuntimeException( $message ); } }
function grid_post( $type, $title, $data, $status = 'publish' ) {
	$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => wp_slash( $title ), 'meta_input' => array( BSC_TV_Content::DATA => wp_slash( $data ) ) ), true );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	return $id;
}
function grid_dom( $html ) {
	$previous = libxml_use_internal_errors( true );
	$document = new DOMDocument();
	$document->loadHTML( '<?xml encoding="UTF-8"><!doctype html><html><body>' . $html . '</body></html>' );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	return new DOMXPath( $document );
}
function grid_class( $name ) { return 'contains(concat(" ", normalize-space(@class), " "), " ' . $name . ' ")'; }
function grid_response( $parameters = array() ) {
	$request = new WP_REST_Request( 'GET', '/bsc-tv/v1/daily-grid' );
	$request->set_query_params( $parameters + array( 'days' => 1 ) );
	return rest_do_request( $request );
}

foreach ( get_posts( array( 'post_type' => array( BSC_TV_Content::SHOW, BSC_TV_Content::CHANNEL, BSC_TV_Music::POST ), 'post_status' => 'any', 'posts_per_page' => -1 ) ) as $post ) { wp_delete_post( $post->ID, true ); }
foreach ( array( 'main', 'fr' ) as $station ) {
	BSC_TV_Stations::run( $station, static function () {
		foreach ( array( BSC_TV_Player::STATE, BSC_TV_Player::SETTINGS, BSC_TV_Music::SETTINGS ) as $option ) { delete_option( BSC_TV_Stations::key( $option ) ); }
		delete_transient( BSC_TV_Stations::key( BSC_TV_Player::CACHE ) );
		BSC_TV_Music::invalidate();
		update_option( BSC_TV_Stations::key( BSC_TV_Player::SETTINGS ), array( 'enabled' => true, 'repeat_hours' => 0, 'live_priority' => true ), false );
	} );
}
delete_option( 'bsc_tv_station_sources_fr' );
update_option( 'timezone_string', 'Europe/Paris' );
update_option( BSC_TV_Sync::SETTINGS, array( 'live_enabled' => false, 'youtube_key' => 'private-grid-youtube-key', 'twitch_secret' => 'private-grid-twitch-secret' ), false );
update_option( BSC_TV_Player_Daily::KEY, 'private-grid-import-key', false );
set_transient( Elementor\Api::TRANSIENT_KEY_PREFIX . ELEMENTOR_VERSION, array( 'pro_widgets' => array() ), HOUR_IN_SECONDS );
$requests = array();
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$requests ) { $requests[] = $url; return new WP_Error( 'unexpected_http', 'The daily grid must read local programme metadata only.' ); }, 10, 3 );

$now = time();
$bounds = BSC_TV_Player::day_bounds( $now, 'Europe/Paris' );
$at = $bounds[0] + 12 * HOUR_IN_SECONDS + 45;
$profile = grid_post( BSC_BDD_Content::POST_TYPE, 'Créateur BSC de la grille', array() );
$world_channel = grid_post( BSC_TV_Content::CHANNEL, 'English beer source', BSC_TV_Content::channel_data( array( 'url' => 'https://www.twitch.tv/gridworldqa', 'language' => 'en', 'bdd_id' => $profile ) ) );
$fr_channel = grid_post( BSC_TV_Content::CHANNEL, 'Source bière française', BSC_TV_Content::channel_data( array( 'url' => 'https://www.twitch.tv/gridfranceqa', 'language' => 'fr', 'bdd_id' => $profile ) ) );
$shows = array();
foreach ( array( 'en' => $world_channel, 'fr' => $fr_channel ) as $language => $channel ) {
	for ( $i = 0; $i < 4; ++$i ) {
		$video = 'grid' . $language . '0000' . $i;
		$data = array( 'url' => 'https://www.youtube.com/watch?v=' . $video, 'platform' => 'youtube', 'channel_id' => $channel, 'language' => $language, 'start' => $bounds[0] - DAY_IN_SECONDS, 'end' => $bounds[0] - DAY_IN_SECONDS + 1800, 'status' => 'ended', 'image' => 'https://example.com/grid-' . $language . '-' . $i . '.jpg', 'bdd_id' => 0, 'creator' => '' );
		$id = grid_post( BSC_TV_Content::SHOW, ( 'en' === $language ? 'English beer episode ' : 'Émission française ' ) . $i, $data );
		update_post_meta( $id, BSC_TV_Player::MEDIA, array( 'mode' => 'yes', 'duration' => 1800, 'published_at' => $bounds[0] - DAY_IN_SECONDS ) );
		$shows[ $language ][] = $id;
	}
}
$draft = grid_post( BSC_TV_Content::SHOW, 'PRIVATE GRID DRAFT', array( 'url' => 'https://youtu.be/gridDraft00', 'platform' => 'youtube', 'channel_id' => $fr_channel, 'status' => 'ended' ), 'draft' );
update_post_meta( $draft, BSC_TV_Player::MEDIA, array( 'mode' => 'yes', 'duration' => 1800, 'published_at' => $bounds[0] - DAY_IN_SECONDS ) );
BSC_TV_Stations::invalidate_catalogues();
$seeds = array();
foreach ( array( 'main', 'fr' ) as $station ) {
	$seeds[ $station ] = BSC_TV_Stations::run( $station, static function () use ( $station, $bounds ) {
		$pool = BSC_TV_Player::media();
		$settings = BSC_TV_Player::settings();
		$seed = BSC_TV_Player::advance( array( 'rotation_seed' => 'daily-grid-' . $station ), $pool, array(), $settings, $bounds[0] );
		$seed = BSC_TV_Player_Schedule::replenish( $seed, $pool, $settings, $bounds[0] );
		update_option( BSC_TV_Stations::key( BSC_TV_Player::STATE ), $seed, false );
		return $seed;
	} );
}

$default = BSC_TV_Daily_Grid::config( array( 'days' => 1 ) );
grid_check( 'all' === $default['station'] && 'watch' === $default['link_mode'], 'The default grid displays every active station and links to their watch pages' );
foreach ( array( 'show_past', 'show_music', 'show_images', 'show_creators', 'show_date', 'show_now' ) as $key ) { grid_check( 'yes' === $default[ $key ], 'Default visibility: ' . $key ); }
grid_check( 'no' === BSC_TV_Daily_Grid::config( array( 'days' => 1, 'show_images' => '' ) )['show_images'] && 'no' === BSC_TV_Daily_Grid::config( array( 'days' => 1, 'show_creators' => array( 'yes' ) ) )['show_creators'], 'Empty Elementor switches and malformed visibility values cannot become enabled accidentally' );
$main = BSC_TV_Daily_Grid::programme( BSC_TV_Daily_Grid::config( array( 'days' => 1, 'station' => 'main' ) ), $at );
$france = BSC_TV_Daily_Grid::programme( BSC_TV_Daily_Grid::config( array( 'days' => 1, 'station' => 'fr' ) ), $at );
$both = BSC_TV_Daily_Grid::programme( $default, $at );
grid_check( substr_count( $main['html'], 'data-grid-key=' ) > 5 && substr_count( $france['html'], 'data-grid-key=' ) > 5, 'Each row exposes the full day, beyond a five-programme forecast' );
grid_check( false !== strpos( $main['html'], 'English beer episode' ) && false !== strpos( $main['html'], 'Émission française' ), 'World retains the international catalogue' );
grid_check( false !== strpos( $france['html'], 'Émission française' ) && false === strpos( $france['html'], 'English beer episode' ), 'France keeps its own French source selection' );
grid_check( $both['start'] === $bounds[0] && $both['end'] === $bounds[1] && $both['date'] === wp_date( 'Y-m-d', $at ) && 'Europe/Paris' === $both['timezone'], 'The timetable uses the full local calendar day and site timezone' );
grid_check( false !== strpos( $both['html'], 'bsc-daily-grid__item--past' ) && false !== strpos( $both['html'], 'bsc-daily-grid__item--future' ), 'Already broadcast and future programmes coexist in the default full-day view' );
$dom = grid_dom( $both['html'] );
grid_check( 2 === $dom->query( '//*[' . grid_class( 'bsc-daily-grid__row' ) . ']' )->length, 'Both BSC stations occupy separate timetable rows' );
grid_check( 2 === $dom->query( '//*[@aria-current="true"]' )->length, 'Each enabled antenna identifies its current programme' );
grid_check( 0 === $dom->query( '//a//a' )->length && ! preg_match( '~<a\b[^>]*>(?:(?!</a>).)*<a\b~is', $both['html'] ), 'Programme and creator links never produce nested anchors' );
grid_check( false !== strpos( $both['html'], get_permalink( $profile ) ) && false !== strpos( $both['html'], 'https://example.com/grid-' ), 'Programme images and linked BSC BDD creators are reused' );
preg_match_all( '/data-grid-key="([^"]+)"/', $both['html'], $keys );
grid_check( count( $keys[1] ) === count( array_unique( $keys[1] ) ), 'Programme keys remain unique across both antennas' );
grid_check( false === strpos( $both['html'], 'PRIVATE GRID DRAFT' ), 'Draft programmes never appear publicly' );
grid_check( false !== strpos( $main['html'], BSC_TV_Stations::brand( 'main' )['url'] ) && false !== strpos( $france['html'], BSC_TV_Stations::brand( 'fr' )['url'] ), 'Default programme links target the matching World or France page' );
$compact = BSC_TV_Daily_Grid::programme( BSC_TV_Daily_Grid::config( array( 'days' => 1, 'station' => 'fr', 'show_past' => 'no', 'show_images' => 'no', 'show_creators' => 'no', 'show_date' => 'no', 'show_now' => 'no', 'link_mode' => 'none', 'fr_logo' => array( 'url' => '' ) ) ), $at );
$compact_dom = grid_dom( $compact['html'] );
grid_check( false === strpos( $compact['html'], 'bsc-daily-grid__item--past' ) && substr_count( $compact['html'], 'data-grid-key=' ) < substr_count( $france['html'], 'data-grid-key=' ), 'Hiding past programmes leaves the current and upcoming day entries' );
grid_check( 0 === $compact_dom->query( '//*[' . grid_class( 'bsc-daily-grid__image' ) . ' or ' . grid_class( 'bsc-daily-grid__creator' ) . ' or ' . grid_class( 'bsc-daily-grid__date' ) . ' or ' . grid_class( 'bsc-daily-grid__now' ) . ']' )->length && 0 === $compact_dom->query( '//*[' . grid_class( 'bsc-daily-grid__item' ) . ']//a' )->length, 'Image, creator, date, now-marker and programme-link controls affect actual markup' );
$custom = BSC_TV_Daily_Grid::programme( BSC_TV_Daily_Grid::config( array( 'days' => 1, 'world_watch_url' => array( 'url' => 'https://example.com/world-live/' ), 'fr_watch_url' => array( 'url' => 'https://example.com/fr-live/' ), 'world_logo' => array( 'url' => 'https://example.com/world-logo.png' ), 'fr_logo' => array( 'url' => 'https://example.com/fr-logo.png' ) ) ), $at );
grid_check( false !== strpos( $custom['html'], 'https://example.com/world-live/' ) && false !== strpos( $custom['html'], 'https://example.com/fr-live/' ) && false !== strpos( $custom['html'], 'https://example.com/world-logo.png' ) && false !== strpos( $custom['html'], 'https://example.com/fr-logo.png' ), 'Elementor media and URL arrays customize both antenna logos and destinations' );

// DST and hostile content use pure markup to avoid rewriting either real clock.
$synthetic_clocks = array( get_option( BSC_TV_Player::STATE ), get_option( BSC_TV_Player::STATE . '_station_fr' ) );
foreach ( array( '2026-03-29 12:00:00' => 23, '2026-10-25 12:00:00' => 25 ) as $day => $hours ) {
	$timestamp = ( new DateTimeImmutable( $day, new DateTimeZone( 'Europe/Paris' ) ) )->getTimestamp();
	$dst_bounds = BSC_TV_Player::day_bounds( $timestamp, 'Europe/Paris' );
	grid_check( $hours * HOUR_IN_SECONDS === $dst_bounds[1] - $dst_bounds[0], 'The ' . $hours . '-hour DST fixture uses actual local midnight bounds' );
	$item = array( 'key' => 'synthetic-beer', 'show_id' => 0, 'title' => 'Synthetic beer programme', 'channel' => 'Craft beer', 'creator' => 'BSC creator', 'profile_url' => 'https://example.com/creator/', 'url' => 'https://youtu.be/M7lc1UVf-VE', 'image' => 'https://example.com/beer.jpg', 'live' => false, 'music' => array(), 'phase' => 'current', 'on_air' => true, 'start' => $dst_bounds[0] - 1800, 'end' => $dst_bounds[0] + 1800, 'display_start' => $dst_bounds[0], 'display_end' => $dst_bounds[0] + 1800, 'continued' => true );
	$snapshot = array( 'enabled' => true, 'server_time' => $timestamp, 'timezone' => 'Europe/Paris', 'date' => wp_date( 'Y-m-d', $timestamp ), 'date_label' => wp_date( 'l j F Y', $timestamp ), 'day_start' => $dst_bounds[0], 'day_end' => $dst_bounds[1], 'poll_after' => 60, 'items' => array( $item ) );
	$dst = BSC_TV_Daily_Grid::markup( $default, array( 'main' => $snapshot, 'fr' => $snapshot ), $dst_bounds[0] + 900, $dst_bounds );
	$dst_dom = grid_dom( $dst );
	grid_check( $hours === $dst_dom->query( '//*[' . grid_class( 'bsc-daily-grid__hour' ) . ']' )->length, 'The timeline shows exactly ' . $hours . ' elapsed-hour ticks on its DST calendar day' );
	if ( 25 === $hours ) {
		$repeated_hours = $dst_dom->query( '//*[' . grid_class( 'bsc-daily-grid__hour' ) . ' and normalize-space(.)="02:00"]' );
		grid_check( 2 === $repeated_hours->length && false !== strpos( $repeated_hours->item( 0 )->getAttribute( 'title' ), 'CEST' ) && false !== strpos( $repeated_hours->item( 1 )->getAttribute( 'title' ), 'CET' ) && $repeated_hours->item( 0 )->getAttribute( 'datetime' ) !== $repeated_hours->item( 1 )->getAttribute( 'datetime' ), 'Repeated 02:00 labels distinguish the summer and winter offsets without merging their elapsed-hour positions' );
	}
	$cards = $dst_dom->query( '//*[' . grid_class( 'bsc-daily-grid__item' ) . ']' );
	grid_check( 2 === $cards->length, 'Cross-midnight programmes survive in both rows on a ' . $hours . '-hour day' );
	foreach ( $cards as $card ) {
		preg_match( '/--grid-left:\s*([0-9.]+)%/', $card->getAttribute( 'style' ), $left );
		preg_match( '/--grid-width:\s*([0-9.]+)%/', $card->getAttribute( 'style' ), $width );
		grid_check( isset( $left[1], $width[1] ) && 0.0 === (float) $left[1] && abs( (float) $width[1] - 100 / ( 2 * $hours ) ) < .01, 'DST card placement uses elapsed seconds within the full local day' );
	}
	$short_start = $dst_bounds[0] + 8 * HOUR_IN_SECONDS + 4;
	$snapshot['items'] = array( array_replace( $item, array( 'key' => 'short-time-fixture', 'start' => $short_start, 'end' => $short_start + 40, 'display_start' => $short_start, 'display_end' => $short_start + 40, 'on_air' => false, 'phase' => 'future' ) ) );
	$short_grid = BSC_TV_Daily_Grid::markup( $default, array( 'main' => $snapshot ), $timestamp, $dst_bounds );
	grid_check( preg_match( '/class="bsc-daily-grid__times">\d{2}:\d{2}:\d{2} – \d{2}:\d{2}:\d{2}<\/span>/', $short_grid ), 'The ' . $hours . '-hour TV grid labels a forty-second Short with its actual start and end seconds' );
	$hostile_item = array_replace( $item, array( 'title' => '<script>alert(1)</script>Beer <b>title</b>', 'creator' => '<img src=x onerror=alert(1)>Creator', 'url' => 'javascript:alert(1)', 'profile_url' => 'javascript:alert(1)', 'image' => 'javascript:alert(1)', 'music' => array( 'artist' => 'Music artist', 'title' => 'Music title' ), 'on_air' => false, 'phase' => 'future' ) );
	$snapshot['items'] = array( $item, array_replace( $hostile_item, array( 'key' => 'synthetic-music', 'start' => $dst_bounds[0] + 1800, 'end' => $dst_bounds[0] + 2100, 'display_start' => $dst_bounds[0] + 1800, 'display_end' => $dst_bounds[0] + 2100 ) ) );
	$hostile = BSC_TV_Daily_Grid::markup( BSC_TV_Daily_Grid::config( array( 'days' => 1, 'station' => 'main', 'link_mode' => 'source' ) ), array( 'main' => $snapshot ), $timestamp, $dst_bounds );
	$hostile_dom = grid_dom( $hostile );
	grid_check( 0 === $hostile_dom->query( '//script | //*[@onerror or @onclick or @onload]' )->length && false === strpos( $hostile, 'javascript:' ), 'Source metadata cannot inject executable title, creator, image or link markup' );
	$without_music = BSC_TV_Daily_Grid::markup( BSC_TV_Daily_Grid::config( array( 'days' => 1, 'station' => 'main', 'show_music' => 'no' ) ), array( 'main' => $snapshot ), $timestamp, $dst_bounds );
	grid_check( 1 === substr_count( $without_music, 'data-grid-key=' ) && false === strpos( $without_music, 'synthetic-music' ), 'The music visibility control filters scheduled clips without hiding programmes' );
	$snapshot['items'] = array( array_replace( $item, array( 'live' => true, 'end' => 0, 'display_end' => $timestamp + 1 ) ) );
	$live = BSC_TV_Daily_Grid::markup( $default, array( 'main' => $snapshot ), $timestamp, $dst_bounds );
	$live_dom = grid_dom( $live );
	$live_times = $live_dom->query( '//*[' . grid_class( 'bsc-daily-grid__times' ) . ']' )->item( 0 )->textContent;
	grid_check( 1 === substr_count( $live, 'bsc-daily-grid__item--live' ) && false !== strpos( $live, '>LIVE</span>' ) && '00:00 – En direct' === $live_times && false !== strpos( $live, 'direct en cours, les programmes suivants reprendront selon la grille à sa fin.' ), 'A confirmed on-air live has its LIVE badge, ongoing-live notice and no false finishing time from its provisional display boundary' );
	$snapshot['items'][0]['on_air'] = false;
	$snapshot['items'][0]['phase'] = 'future';
	$announced = BSC_TV_Daily_Grid::markup( $default, array( 'main' => $snapshot ), $timestamp, $dst_bounds );
	grid_check( false === strpos( $announced, 'bsc-daily-grid__item--live' ) && false === strpos( $announced, '>LIVE</span>' ), 'An announced future live is not labelled as already on air' );
}
grid_check( $synthetic_clocks === array( get_option( BSC_TV_Player::STATE ), get_option( BSC_TV_Player::STATE . '_station_fr' ) ), 'Pure DST, escaping and live markup leave both persisted antenna clocks byte-for-byte unchanged' );

// Reset the disposable clocks after deliberate synthetic-time advancement.
foreach ( $seeds as $station => $seed ) { BSC_TV_Stations::run( $station, static function () use ( $seed ) { update_option( BSC_TV_Stations::key( BSC_TV_Player::STATE ), $seed, false ); } ); }
$before = array( BSC_TV_Player::snapshot( $now, 'main' ), BSC_TV_Player::snapshot( $now, 'fr' ) );
BSC_TV_Daily_Grid::programme( $default, $now );
$after = array( BSC_TV_Player::snapshot( $now, 'main' ), BSC_TV_Player::snapshot( $now, 'fr' ) );
grid_check( $before[0]['current'] === $after[0]['current'] && $before[0]['next'] === $after[0]['next'] && $before[1]['current'] === $after[1]['current'] && $before[1]['next'] === $after[1]['next'], 'Reading the combined timetable never reshuffles either on-air clock' );
grid_check( 'main' === BSC_TV_Stations::current(), 'Combined rendering restores the enclosing antenna context' );
$html = BSC_TV_Daily_Grid::render( array( 'days' => 1 ) );
$html_dom = grid_dom( $html );
grid_check( 'yes' === $default['show_navigation'] && 2 === $html_dom->query( '//button[@data-grid-direction and @aria-label and @aria-controls]' )->length && 2 === $html_dom->query( '//button[@data-grid-direction]/svg[@aria-hidden="true"]' )->length, 'Horizontal navigation has two labelled buttons with inline SVG icons, enabled by default' );
$without_navigation = BSC_TV_Daily_Grid::render( array( 'days' => 1, 'show_navigation' => '' ) );
grid_check( false === strpos( $without_navigation, 'data-grid-direction=' ) && false !== strpos( $without_navigation, 'bsc-daily-grid__scroll' ), 'Hiding arrow controls preserves the native horizontal scroll area' );
grid_check( false !== strpos( $html, 'data-bsc-daily-grid=' ) && wp_script_is( 'bsc-tv-daily-grid', 'enqueued' ) && wp_style_is( 'bsc-tv-daily-grid', 'enqueued' ) && ! wp_script_is( 'bsc-tv-player', 'enqueued' ) && false === strpos( $html, '<iframe' ), 'The grid loads independent lightweight assets without a video player or SDK' );
grid_check( 1 === $html_dom->query( '//button[@data-grid-jump and @type="button"]' )->length && 1 === $html_dom->query( '//*[@data-grid-status and @role="status"]' )->length && 1 === $html_dom->query( '//*[@tabindex="0" and ' . grid_class( 'bsc-daily-grid__scroll' ) . ']' )->length, 'The timetable exposes a keyboard scroll region, real jump button and polite status output' );
$content_id = $html_dom->query( '//button[@data-grid-jump]' )->item( 0 )->getAttribute( 'aria-controls' );
grid_check( '' !== $content_id && 1 === $html_dom->query( '//*[@id="' . $content_id . '" and @data-grid-content]' )->length, 'The jump button is programmatically associated with its timetable content' );
wp_set_current_user( 0 );
$response = grid_response();
$public = $response->get_data();
grid_check( 200 === $response->get_status() && 'no-store, max-age=0' === ( $response->get_headers()['Cache-Control'] ?? '' ), 'The refresh endpoint is public and prevents response caching' );
grid_check( isset( $public['html'], $public['date'], $public['start'], $public['end'], $public['server_time'], $public['poll_after'] ) && $public['start'] < $public['end'] && $public['poll_after'] >= 5 && $public['poll_after'] <= 60, 'Public refresh returns the complete bounded timetable protocol' );
$json = wp_json_encode( $public );
grid_check( false === strpos( $json, 'private-grid-' ) && false === strpos( $json, 'PRIVATE GRID DRAFT' ), 'Public refresh leaks neither platform credentials, import keys nor draft titles' );
grid_check( 400 === grid_response( array( 'station' => '../../unknown' ) )->get_status(), 'The REST schema rejects unknown antenna selectors' );
grid_check( 400 === grid_response( array( 'world_watch_url' => array( 'unexpected' ) ) )->get_status() && 400 === grid_response( array( 'show_images' => array( 'yes' ) ) )->get_status(), 'Malformed URL and visibility parameters fail REST schema validation' );
$fr_response = grid_response( array( 'station' => 'fr' ) )->get_data();
grid_check( false === strpos( $fr_response['html'], 'English beer episode' ), 'REST refresh preserves the selected French catalogue' );

$widget = Elementor\Plugin::instance()->widgets_manager->get_widget_types( 'bsc-tv-daily-grid' );
grid_check( $widget && array( 'bsc-tv-daily-grid' ) === $widget->get_script_depends() && array( 'bsc-tv-daily-grid' ) === $widget->get_style_depends(), 'Elementor registers the new daily grid with its independent dependencies' );
$controls = $widget->get_stack( false );
$controls = $controls['controls'] + ( $controls['style_controls'] ?? array() );
grid_check( isset( $controls['show_navigation'], $controls['grid_nav_normal_color'], $controls['grid_nav_hover_background'], $controls['grid_nav_size'] ) && ( ! empty( $controls['grid_hour_width']['is_responsive'] ) || isset( $controls['grid_hour_width_mobile'] ) ), 'Elementor offers navigation visibility, icon styles and responsive hourly width controls' );
grid_check( isset( $controls['station'], $controls['world_logo'], $controls['fr_logo'], $controls['world_watch_url'], $controls['fr_watch_url'], $controls['show_creators'], $controls['grid_color_current'], $controls['grid_title_typography_font_size'], $controls['grid_jump_hover_background'] ) && 'all' === $controls['station']['default'], 'Content, antenna branding, typography and button-state controls are available in the real Elementor stack' );
$settings = array( 'station' => 'fr', 'title' => 'Grille Elementor de France', 'grid_color_current' => '#345678', 'grid_hour_width' => array( 'size' => 175, 'unit' => 'px' ), 'grid_hour_width_mobile' => array( 'size' => 95, 'unit' => 'px' ), 'grid_logo_size' => array( 'size' => 72, 'unit' => 'px' ), 'grid_jump_normal_background' => '#123456', 'grid_jump_hover_background' => '#abcdef', 'grid_border_border' => 'solid', 'grid_border_color' => '#234567', 'grid_times_typography_typography' => 'custom', 'grid_times_typography_font_weight' => '600' );
$settings['grid_nav_normal_color'] = '#12abcd';
$settings['grid_nav_hover_background'] = '#ab12cd';
$settings['grid_nav_size'] = array( 'size' => 52, 'unit' => 'px' );
$element = array( 'id' => 'g100001', 'elType' => 'widget', 'widgetType' => 'bsc-tv-daily-grid', 'settings' => $settings, 'elements' => array() );
$page = grid_post( 'page', 'Daily grid Elementor fixture', array() );
update_post_meta( $page, '_elementor_edit_mode', 'builder' );
update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( array( $element ) ) ) );
$css = ( new Elementor\Core\Files\CSS\Post( $page ) )->get_content();
grid_check( false !== strpos( $css, '--grid-nav-color:#12abcd;' ) && false !== strpos( $css, '--grid-nav-hover-background:#ab12cd;' ) && false !== strpos( $css, '--bsc-player-control-size:52px;' ), 'Saved Elementor arrow colors and button size generate actual CSS' );
grid_check( false !== strpos( $css, '--grid-current:#345678;' ) && false !== strpos( $css, '--grid-hour-width:175px;' ) && false !== strpos( $css, '--grid-logo-size:72px;' ) && preg_match( '/@media[^{}]+max-width:[^{}]+\{[^@]*--grid-hour-width:95px;/s', $css ), 'Saved Elementor colors and independent mobile timeline dimensions generate real CSS' );
grid_check( false !== strpos( $css, '--grid-jump-background:#123456;' ) && false !== strpos( $css, '--grid-jump-hover-background:#abcdef;' ) && false !== strpos( $css, 'border-color:#234567;' ) && false !== strpos( $css, 'font-weight:600;' ), 'Saved button states, widget contours and timetable typography generate real CSS' );
$instance = Elementor\Plugin::instance()->elements_manager->create_element_instance( $element );
ob_start(); $instance->render_content(); $elementor_html = ob_get_clean();
grid_check( false !== strpos( $elementor_html, 'Grille Elementor de France' ) && false !== strpos( $elementor_html, 'data-bsc-daily-grid=' ) && false === strpos( $elementor_html, 'English beer episode' ), 'An actual Elementor instance renders the selected station and saved widget title' );
grid_check( false !== strpos( do_shortcode( '[bsc_tv_daily_grid station="fr"]' ), 'data-bsc-daily-grid=' ), 'The timetable is also usable through its dedicated shortcode' );

// Optional, fully local browser fixture. No production HTTP server or data is used.
$preview_dir = getenv( 'BSC_TV_GRID_PREVIEW' );
if ( is_string( $preview_dir ) && '' !== $preview_dir ) {
	if ( ! wp_mkdir_p( $preview_dir . '/assets/media' ) ) { throw new RuntimeException( 'Cannot create the optional preview directory.' ); }
	foreach ( array( 'daily-grid.css', 'daily-grid.js', 'media/station-world.png', 'media/station-fr.png' ) as $asset ) {
		if ( ! copy( BSC_TV_DIR . 'assets/' . $asset, $preview_dir . '/assets/' . $asset ) ) { throw new RuntimeException( 'Cannot copy preview asset: ' . $asset ); }
	}
	$localise = static function ( $markup ) {
		$markup = str_replace( array( BSC_TV_Stations::brand( 'main' )['logo'], BSC_TV_Stations::brand( 'fr' )['logo'] ), array( 'assets/media/station-world.png', 'assets/media/station-fr.png' ), $markup );
		return preg_replace_callback( '~https://example\.com/grid-(en|fr)-\d+\.jpg~', static function ( $match ) { return 'assets/media/station-' . ( 'fr' === $match[1] ? 'fr' : 'world' ) . '.png'; }, $markup );
	};
	$preview = BSC_TV_Daily_Grid::programme( $default );
	$preview['html'] = $localise( $preview['html'] );
	$preview_html = $localise( BSC_TV_Daily_Grid::render() );
	$preview_html = preg_replace( '/data-bsc-daily-grid="[^"]+"/', 'data-bsc-daily-grid="/wp-json/bsc-tv/v1/daily-grid"', $preview_html );
	$page_html = '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>BSC TV — Grille du jour</title><link rel="stylesheet" href="assets/daily-grid.css"><style>body{margin:0;background:#eef3f1;font-family:Arial,sans-serif;color:#111}main{max-width:1440px;margin:32px auto;padding:20px}@media(max-width:600px){main{margin:0;padding:10px}}</style></head><body><main>' . $preview_html . '</main><script src="assets/daily-grid.js"></script></body></html>';
	grid_check( false !== file_put_contents( $preview_dir . '/index.html', $page_html ) && false !== file_put_contents( $preview_dir . '/world-fr.json', wp_json_encode( $preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) && false !== file_put_contents( $preview_dir . '/elementor.css', $css ), 'The optional browser preview exports real local markup, refresh data and widget assets' );
}

BSC_TV_Stations::run( 'fr', static function () { update_option( BSC_TV_Stations::key( BSC_TV_Player::SETTINGS ), array( 'enabled' => false ), false ); } );
$disabled = BSC_TV_Daily_Grid::programme( BSC_TV_Daily_Grid::config( array( 'days' => 1, 'station' => 'fr' ) ) );
grid_check( false === strpos( $disabled['html'], 'data-grid-key=' ), 'A disabled antenna never exposes an administrative prepared programme' );
grid_check( 0 === count( $requests ) && ! wp_next_scheduled( BSC_TV_Player_Import::JOB ), 'Rendering, public refresh and Elementor use no external API calls or import cron: ' . implode( ', ', $requests ) );
echo "OK {$checks} daily-grid WordPress/Elementor checks.\n";
