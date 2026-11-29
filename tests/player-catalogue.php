<?php
/** php tests/player-catalogue.php /path/to/disposable-wordpress */
if ( 'cli' !== PHP_SAPI ) { http_response_code( 404 ); exit; }
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
$fixture = rtrim( $argv[1] ?? '', '/\\' );
if ( ! is_file( $fixture . '/wp-load.php' ) ) { throw new RuntimeException( 'Provide the disposable WordPress fixture.' ); }
$directory = sys_get_temp_dir() . '/bsc-tv-catalogue-' . bin2hex( random_bytes( 6 ) ); mkdir( $directory );
$database = $directory . '/bsc-tv-integration.sqlite'; copy( $fixture . '/wp-content/database/bsc-tv-integration.sqlite', $database ); define( 'DB_PATH', $database );
$wp_filter['option_active_plugins'][10][] = array( 'function' => static function ( $plugins ) { return array_values( array_diff( $plugins, array( 'bsc-tv/bsc-tv.php' ) ) ); }, 'accepted_args' => 1 );
$wp_filter['plugins_loaded'][0][] = array( 'function' => static function () { require dirname( __DIR__ ) . '/bsc-tv.php'; }, 'accepted_args' => 0 );
require $fixture . '/wp-load.php';
$checks = 0; $requests = 0; $reads = 0; $largest_batch = 0;
function catalogue_check( $ok, $label ) { global $checks; ++$checks; if ( ! $ok ) { throw new RuntimeException( $label ); } }
add_filter( 'pre_http_request', static function () use ( &$requests ) { ++$requests; return new WP_Error( 'unexpected_http', 'Catalogue queries must remain local.' ); } );
foreach ( get_posts( array( 'post_type' => array( BSC_TV_Content::SHOW, BSC_TV_Content::CHANNEL, BSC_TV_Music::POST ), 'post_status' => 'any', 'posts_per_page' => -1 ) ) as $post ) { wp_delete_post( $post->ID, true ); }
foreach ( BSC_TV_Stations::choices() as $station => $label ) { BSC_TV_Stations::run( $station, static function () { delete_option( BSC_TV_Stations::key( BSC_TV_Player::STATE ) ); update_option( BSC_TV_Stations::key( BSC_TV_Music::SETTINGS ), array( 'enabled' => false ) ); } ); }
delete_option( 'bsc_tv_station_sources_fr' );
$channels = array(); $shows = array(); $now = time();
global $wpdb; $wpdb->query( 'START TRANSACTION' );
foreach ( array( 'fr' => 3, 'en' => 1010 ) as $language => $count ) {
	$channel = wp_insert_post( array( 'post_type' => BSC_TV_Content::CHANNEL, 'post_status' => 'publish', 'post_title' => 'Catalogue ' . $language, 'meta_input' => array( BSC_TV_Content::DATA => BSC_TV_Content::channel_data( array( 'url' => 'https://www.youtube.com/@catalogue' . $language, 'language' => $language ) ) ) ) );
	$channels[ $language ] = $channel; $shows[ $language ] = array();
	for ( $i = 0; $i < $count; ++$i ) {
		$video = ( 'fr' === $language ? 'f' : 'e' ) . str_pad( (string) $i, 10, '0', STR_PAD_LEFT );
		$id = wp_insert_post( array( 'post_type' => BSC_TV_Content::SHOW, 'post_status' => 'publish', 'post_title' => 'Programme ' . $language . $i, 'meta_input' => array( BSC_TV_Content::DATA => array( 'channel_id' => $channel, 'platform' => 'youtube', 'url' => 'https://youtu.be/' . $video, 'language' => $language, 'status' => 'ended' ), BSC_TV_Player::MEDIA => array( 'mode' => 'yes', 'duration' => 1800, 'published_at' => $now - DAY_IN_SECONDS ) ) ) );
		$shows[ $language ][] = $id;
	}
}
$wpdb->query( 'COMMIT' );
$pinned = array( 'vod' => array( 'show_id' => $shows['en'][0] ), 'plan' => array( array( 'show_id' => $shows['en'][1], 'fixed' => true ) ), 'manual' => array( $shows['en'][2] ) );
update_option( BSC_TV_Player::STATE, $pinned, false );
add_filter( 'posts_pre_query', static function ( $pre, $query ) use ( &$reads, &$largest_batch ) { if ( BSC_TV_Content::SHOW === $query->get( 'post_type' ) ) { ++$reads; $largest_batch = max( $largest_batch, $query->get( 'posts_per_page' ) ); } return $pre; }, 10, 2 );
BSC_TV_Stations::invalidate_catalogues();
wp_cache_flush();
if ( function_exists( 'memory_reset_peak_usage' ) ) { memory_reset_peak_usage(); }
$started = microtime( true ); $memory_before = memory_get_usage();
$world = BSC_TV_Player::media();
catalogue_check( 1000 === count( $world ) && 3 === count( array_intersect( $shows['fr'], array_column( $world, 'show_id' ) ) ), 'A source with over one thousand recent videos cannot hide another source from World' );
catalogue_check( ! array_diff( array_slice( $shows['en'], 0, 3 ), array_column( $world, 'show_id' ) ), 'The actual programme, fixed commitments and manual priorities survive catalogue balancing' );
$before = $reads; BSC_TV_Player::media();
catalogue_check( $before === $reads && $largest_batch <= 500, 'A cached catalogue performs no show query and uncached scans prime metadata in bounded pages' );
$fr = BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player', 'media' ) );
catalogue_check( count( $fr ) === 3 && ! array_diff( $shows['fr'], array_column( $fr, 'show_id' ) ), 'France finds its older long programmes behind more than one thousand newer World videos' );
catalogue_check( ! array_intersect( $shows['en'], array_column( $fr, 'show_id' ) ), 'Paginating the catalogue never leaks World-only sources into France' );
BSC_TV_Stations::run( 'fr', static function () use ( $shows ) { update_option( BSC_TV_Stations::key( BSC_TV_Player::STATE ), array( 'vod' => array( 'show_id' => $shows['fr'][0] ) ), false ); } );
// Reduce the ordinary scan to one page; explicit references may lie outside its horizon.
$bound_access = static function ( $pre, $query ) { if ( BSC_TV_Content::SHOW === $query->get( 'post_type' ) && $query->get( 'paged' ) > 1 ) { $query->set( 'cache_results', false ); return array(); } return $pre; };
add_filter( 'posts_pre_query', $bound_access, 20, 2 );
BSC_TV_Player::remember_access( array(), $now, array( 'f0000000000', 'e0000000002' ) );
remove_filter( 'posts_pre_query', $bound_access, 20 );
catalogue_check( false === get_post_meta( $shows['fr'][0], BSC_TV_Player::ACCESS, true )['available'] && false === get_post_meta( $shows['en'][2], BSC_TV_Player::ACCESS, true )['available'], 'Official restrictions always reach pinned references from both antennas outside the ordinary scan horizon' );
$fr = BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player', 'media' ) );
catalogue_check( ! isset( $fr['youtube:f0000000000'] ) && count( $fr ) === 2, 'An official missing-video result reaches an older French programme beyond the first page and removes it' );
BSC_TV_Player::remember_access( array( 'f0000000000' => array( 'age_restricted' => null, 'available' => null ) ), $now + 1 );
catalogue_check( false === get_post_meta( $shows['fr'][0], BSC_TV_Player::ACCESS, true )['available'], 'Incomplete metadata cannot revive an unavailable old video' );
BSC_TV_Player::remember_access( array( 'f0000000000' => array( 'age_restricted' => false, 'embeddable' => true, 'available' => true ) ), $now + 2 );
$fr = BSC_TV_Stations::run( 'fr', array( 'BSC_TV_Player', 'media' ) );
catalogue_check( isset( $fr['youtube:f0000000000'] ), 'A complete authoritative public response can restore the French video' );
catalogue_check( 0 === $requests, 'Large-catalogue balancing and access reconciliation make no platform API request' );
echo 'Large fixture: ' . round( microtime( true ) - $started, 3 ) . 's, peak growth ' . round( max( 0, memory_get_peak_usage() - $memory_before ) / 1048576, 2 ) . " MiB; max query batch $largest_batch.\n";
echo "OK $checks large-catalogue and station-isolation checks.\n";
