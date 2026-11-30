<?php
/** Public badge links and initial multichannel tab, with no imports. */
require __DIR__ . '/studio-integration.php';
$checks = 0;
function navigation_check( $value, $message ) { global $checks; ++$checks; if ( ! $value ) { throw new RuntimeException( $message ); } }
$badge = BSC_TV_Display::render( array( 'format' => 'badge', 'badge_stations' => 'both' ) ); $dom = grid_dom( $badge );
navigation_check( 2 === $dom->query( '//a[@data-bsc-tv-channel-link]' )->length && 0 === $dom->query( '//details|//*[@data-bsc-tv]' )->length, 'Default logos are real navigation links with no hidden programme or polling' );
navigation_check( 1 === $dom->query( '//strong[text()="LIVE"]' )->length && 2 === $dom->query( '//a[@data-bsc-tv-channel-link]/img' )->length, 'LIVE, World and France remain visible in one badge' );
navigation_check( BSC_TV_Studio::channel_url( 'main' ) === $dom->query( '//a[@class="bsc-tv-stations__live"]' )->item( 0 )->getAttribute( 'href' ), 'The LIVE word and dot also link to World' );
$saved_get = $_GET;
try {
 foreach ( array( 'main', 'fr' ) as $station ) {
  $link = $dom->query( '//div[@data-bsc-tv-station="' . $station . '"]/a' )->item( 0 );
  parse_str( wp_parse_url( $link->getAttribute( 'href' ), PHP_URL_QUERY ), $query );
  navigation_check( BSC_TV_Display::LIVE_PAGE === strtok( $link->getAttribute( 'href' ), '?' ) && $station === $query[ BSC_TV_Studio::CHANNEL_QUERY ], 'The logo opens the common live page with its exact station: ' . $station );
  $_GET = $query; $view = grid_dom( BSC_TV_Studio::render( array() ) );
  navigation_check( $station === $view->query( '//*[@data-bsc-studio]' )->item( 0 )->getAttribute( 'data-studio-station' ) && 1 === $view->query( '//button[@data-studio-channel="' . $station . '" and @aria-selected="true"]' )->length, 'The requested tab is already selected in server-rendered HTML: ' . $station );
  foreach ( array( 'player', 'day' ) as $part ) {
   parse_str( wp_parse_url( html_entity_decode( $view->query( '//*[@data-bsc-' . $part . ']' )->item( 0 )->getAttribute( 'data-bsc-' . $part ) ), PHP_URL_QUERY ), $args );
   navigation_check( $station === $args['station'], 'The URL selects the correct ' . $part . ' immediately: ' . $station );
  }
 }
 foreach ( array( 'not-a-channel', array( 'fr' ), '<script>' ) as $invalid ) { $_GET = array( BSC_TV_Studio::CHANNEL_QUERY => $invalid ); navigation_check( 'main' === grid_dom( BSC_TV_Studio::render( array() ) )->query( '//*[@data-bsc-studio]' )->item( 0 )->getAttribute( 'data-studio-station' ), 'An invalid requested channel retains the configured default' ); }
 $_GET = array( BSC_TV_Studio::CHANNEL_QUERY => 'fr' );
 navigation_check( 'main' === grid_dom( BSC_TV_Studio::render( array( 'channels' => array( 'main' ) ) ) )->query( '//*[@data-bsc-studio]' )->item( 0 )->getAttribute( 'data-studio-station' ), 'The URL cannot select a station excluded from this widget' );
} finally { $_GET = $saved_get; }
$custom = BSC_TV_Display::render( array( 'format' => 'badge', 'badge_stations' => 'both', 'badge_live_page' => array( 'url' => 'https://example.org/tv/?view=large#screen' ) ) );
navigation_check( false !== strpos( $custom, 'view=large' ) && false !== strpos( $custom, 'bsc_tv_channel=fr#screen' ), 'A custom destination preserves its query and fragment while selecting France' );
$safe = BSC_TV_Display::render( array( 'format' => 'badge', 'badge_stations' => 'both', 'badge_live_page' => array( 'url' => 'javascript:alert(1)' ) ) );
navigation_check( false === strpos( $safe, 'javascript:' ) && false !== strpos( $safe, BSC_TV_Display::LIVE_PAGE ), 'Unsafe destination settings fall back to the live page' );
navigation_check( 2 === grid_dom( do_shortcode( '[bsc_tv format="badge" badge_stations="both"]' ) )->query( '//a[@data-bsc-tv-channel-link]' )->length && 2 === grid_dom( do_shortcode( '[bsc_tv format="badge" badge_stations="both" badge_click_action="programme"]' ) )->query( '//details' )->length, 'Both navigation and legacy dropdown modes work in shortcodes' );
$widget = Elementor\Plugin::instance()->widgets_manager->get_widget_types( 'bsc-tv-badge' ); $stack = $widget->get_stack( false );
navigation_check( 'watch' === $stack['controls']['badge_click_action']['default'] && isset( $stack['controls']['badge_live_page'] ), 'Elementor exposes the new default action and common live page' );
navigation_check( ! count( $requests ), 'No link or channel projection triggers a platform search' );
if ( getenv( 'BSC_TV_BADGE_NAV_PREVIEW' ) ) { file_put_contents( getenv( 'BSC_TV_BADGE_NAV_PREVIEW' ) . '/badge.html', $badge ); }
echo "OK {$checks} badge-to-live navigation checks.\n";
