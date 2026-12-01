<?php
/** Real WordPress/Elementor view, public refresh and independent broadcast clocks. */
define( 'WP_ADMIN', true );
require __DIR__ . '/daily-grid-integration.php';
$checks = 0;
function home_check( $ok, $label ) { global $checks; ++$checks; if ( ! $ok ) { throw new RuntimeException( $label ); } }
foreach ( array( 'main', 'fr' ) as $station ) { BSC_TV_Stations::run( $station, static function () { $config = BSC_TV_Player::settings(); $config['enabled'] = true; $config['live_priority'] = true; update_option( BSC_TV_Stations::key( BSC_TV_Player::SETTINGS ), $config, false ); } ); }
$third = BSC_TV_Stations::manage( 'create', '', array( 'name' => 'Asia', 'language' => 'all', 'logo' => BSC_TV_URL . 'assets/media/station-asia.png', 'url' => BSC_TV_Display::LIVE_PAGE . '?bsc_tv_channel=asia' ) );
home_check( 'asia' === $third, 'A third registered antenna is available without creating any programme import' );
$asia_channel = grid_post( BSC_TV_Content::CHANNEL, 'Asia beer source', BSC_TV_Content::channel_data( array( 'url' => 'https://www.youtube.com/@homeasiafixture', 'language' => 'ja' ) ) );
for ( $i = 0; $i < 3; ++$i ) {
	$show = grid_post( BSC_TV_Content::SHOW, 'Asian beer episode ' . $i, array( 'url' => 'https://youtu.be/homeasia00' . $i, 'platform' => 'youtube', 'channel_id' => $asia_channel, 'language' => 'ja', 'status' => 'ended', 'image' => 'https://example.com/asia-cover-' . $i . '.jpg' ) );
	update_post_meta( $show, BSC_TV_Player::MEDIA, array( 'mode' => 'yes', 'duration' => $i ? 1800 : 40, 'published_at' => $now - DAY_IN_SECONDS ) );
}
BSC_TV_Stations::run( 'asia', static function () use ( $asia_channel ) { update_option( BSC_TV_Player::SETTINGS . '_station_asia', array( 'enabled' => true, 'recent' => 'rotation', 'repeat_hours' => 0 ), false ); update_option( BSC_TV_Stations::source_key(), array( 'ids' => array( $asia_channel ) ), false ); } );
BSC_TV_Stations::invalidate_catalogues(); $now = time();
$default = BSC_TV_Home::config( array() );
home_check( array( 'main', 'fr', 'asia' ) === array_column( $default['rows'], 'station' ), 'New home widgets offer World, France and Asia as three ordered rows' );
$config = BSC_TV_Home::config( array( 'rows' => array( array( 'station' => 'asia', 'label' => '<b>Notre Asie</b>', 'logo' => array( 'url' => 'https://example.org/asia.png' ) ), array( 'station' => 'fr' ), array( 'station' => 'asia' ), array( 'station' => 'unknown' ) ), 'live_page' => array( 'url' => 'https://example.org/tv/?view=large#screen' ), 'secret' => 'never-expose' ) );
home_check( array( 'asia', 'fr' ) === array_column( $config['rows'], 'station' ) && ! isset( $config['secret'] ), 'Selection preserves row order, deduplicates stations and excludes unknown fields' );
home_check( ! BSC_TV_Home::config( array( 'rows' => array( array( 'station' => 'unknown' ) ) ) )['rows'], 'An invalid manual selection cannot fall back to World' );
home_check( array( 'fr', 'asia' ) === array_column( BSC_TV_Home::config( array( 'stations' => 'fr, asia' ) )['rows'], 'station' ), 'The shortcode accepts a compact ordered selection' );
$markup = BSC_TV_Home::render(); $dom = grid_dom( $markup );
home_check( 3 === $dom->query( '//*[@data-home-station]' )->length && 6 === $dom->query( '//*[contains(@class,"bsc-tv-home__programme-title")]' )->length, 'Each selected station has one current programme and one next programme' );
home_check( 3 === $dom->query( '//*[@data-home-brand]//img' )->length && false !== strpos( $markup, 'station-asia.png' ), 'The three station icons appear in dedicated large-logo regions' );
home_check( false === strpos( $markup, '<iframe' ) && false === strpos( $markup, 'data-bsc-player=' ) && false === strpos( $markup, 'private-grid-' ), 'The homepage loads no embedded video, player metadata or API credentials' );
home_check( 0 === $dom->query( '//a//a' )->length, 'Creator profile links and programme links are never nested' );
$data = BSC_TV_Home::programme( $default, $now );
ob_start(); BSC_TV_Home::card( array( 'title' => 'Short de quarante secondes', 'start' => $now, 'end' => $now + 40 ), 'current', $default, BSC_TV_Display::LIVE_PAGE, false, $now ); $short_card = ob_get_clean();
home_check( preg_match( '/\d{2}:\d{2}:\d{2}<\/time> – \d{2}:\d{2}:\d{2}/', $short_card ), 'Shorts below a minute display seconds instead of an apparent zero-minute slot' );
foreach ( $data['rows'] as $row ) {
	$view = grid_dom( $row['html'] ); $snapshot = BSC_TV_Player::snapshot( $now, $row['station'] );
	$titles = $view->query( '//*[contains(@class,"bsc-tv-home__programme-title")]' );
	home_check( $snapshot['current']['title'] === $titles->item( 0 )->textContent && $snapshot['next'][0]['title'] === $titles->item( 1 )->textContent, $row['station'] . ': homepage titles agree with the shared player clock' );
	$logo_link = $view->query( '//a[contains(@class,"bsc-tv-home__logo")]' )->item( 0 )->getAttribute( 'href' );
	parse_str( wp_parse_url( $logo_link, PHP_URL_QUERY ), $query );
	home_check( $row['station'] === $query['bsc_tv_channel'] && strtok( $logo_link, '?' ) === BSC_TV_Display::LIVE_PAGE, $row['station'] . ': logo and watch links open the correct tab of Le live' );
}
$custom = BSC_TV_Home::render( array( 'rows' => array( array( 'station' => 'fr', 'label' => 'Notre chaîne FR', 'logo' => array( 'url' => 'https://example.org/fr.png' ) ) ), 'live_page' => array( 'url' => 'https://example.org/tv/?view=large#screen' ), 'show_next' => 'no', 'show_images' => 'no', 'title' => 'Ma télévision' ) );
home_check( false !== strpos( $custom, 'Notre chaîne FR' ) && false !== strpos( $custom, 'https://example.org/fr.png' ) && false !== strpos( $custom, 'view=large' ) && false !== strpos( $custom, 'bsc_tv_channel=fr#screen' ), 'Per-row identity overrides and common viewing destinations survive rendering' );
home_check( 1 === grid_dom( $custom )->query( '//*[contains(@class,"bsc-tv-home__programme-title")]' )->length && false === strpos( $custom, 'bsc-tv-home__media' ), 'The next card and programme images can be hidden independently' );
$unsafe = BSC_TV_Home::render( array( 'title' => '<script>bad</script>', 'rows' => array( array( 'station' => 'fr', 'label' => '<img src=x onerror=bad>', 'logo' => array( 'url' => 'javascript:bad' ) ) ), 'watch_label' => '<svg onload=bad>' ) );
home_check( false === strpos( $unsafe, '<script' ) && false === strpos( $unsafe, 'javascript:' ) && false === strpos( $unsafe, '<svg onload' ), 'Content controls cannot inject script markup or unsafe URLs' );
home_check( false !== strpos( BSC_TV_Home::render( array( 'rows' => array(), 'title' => '' ) ), 'Aucune chaîne sélectionnée' ), 'An intentionally empty widget has an explicit empty state' );
$empty = BSC_TV_Stations::manage( 'create', '', array( 'name' => 'Empty home fixture' ) );
$empty_html = BSC_TV_Home::programme( array( 'rows' => array( array( 'station' => $empty ) ) ) )['rows'][0]['html'];
home_check( false !== strpos( $empty_html, 'momentanément indisponible' ), 'Disabled antennas show their status without exposing prepared programmes' );
BSC_TV_Stations::run( $empty, static function () { update_option( BSC_TV_Stations::key( BSC_TV_Player::SETTINGS ), array( 'enabled' => true ), false ); update_option( BSC_TV_Stations::source_key(), array( 'ids' => array() ), false ); } );
$empty_html = BSC_TV_Home::programme( array( 'rows' => array( array( 'station' => $empty ) ) ) )['rows'][0]['html'];
home_check( false !== strpos( $empty_html, 'programmation arrive bientôt' ) && false !== strpos( $empty_html, 'suivant à confirmer' ), 'Enabled but empty antennas keep both cards without inventing a programme' );
BSC_TV_Stations::manage( 'archive', $empty );
home_check( ! BSC_TV_Home::programme( array( 'rows' => array( array( 'station' => $empty ) ) ) )['rows'], 'Archived stations disappear from a saved widget selection' );
$widget = Elementor\Plugin::instance()->widgets_manager->get_widget_types( 'bsc-tv-home' ); $stack = $widget->get_stack( false ); $controls = $stack['controls'] + ( $stack['style_controls'] ?? array() );
home_check( $widget && array( 'bsc-tv-home' ) === $widget->get_script_depends() && 'BSC TV — Accueil · En cours et à suivre' === $widget->get_title(), 'Elementor registers a separate dynamic homepage widget' );
foreach ( array( 'rows', 'channel_mode', 'live_page', 'home_logo_size', 'home_color_overlay', 'home_current_border_border', 'home_next_border_border', 'home_watch_normal_background', 'home_watch_icon_color', 'home_programme_title_typography_font_size', 'home_next_title_typography_font_size' ) as $control ) { home_check( isset( $controls[ $control ] ), 'A real Elementor appearance/content control is present: ' . $control ); }
$element = array( 'id' => 'home100', 'elType' => 'widget', 'widgetType' => 'bsc-tv-home', 'settings' => array( 'title' => 'La télévision du club', 'rows' => array( array( '_id' => 'rowfr', 'station' => 'fr', 'label' => 'France du club' ) ), 'home_logo_size' => array( 'size' => 180, 'unit' => 'px' ), 'home_logo_size_mobile' => array( 'size' => 88, 'unit' => 'px' ), 'home_color_accent' => '#123abc', 'home_watch_normal_background' => '#ab12cd', 'home_current_border_border' => 'solid', 'home_current_border_color' => '#314159', 'home_row_gap' => array( 'size' => 42, 'unit' => 'px' ) ), 'elements' => array() );
$page = grid_post( 'page', 'Homepage TV Elementor fixture', array() ); update_post_meta( $page, '_elementor_edit_mode', 'builder' ); update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( array( $element ) ) ) );
$css = ( new Elementor\Core\Files\CSS\Post( $page ) )->get_content();
home_check( false !== strpos( $css, '--home-logo-size:180px;' ) && false !== strpos( $css, '--home-logo-size:88px;' ) && false !== strpos( $css, '--home-accent:#123abc;' ) && false !== strpos( $css, '--home-watch-background:#ab12cd;' ) && false !== strpos( $css, 'border-color:#314159;' ), 'Saved Elementor settings generate actual responsive layout, card and button CSS' );
$instance = Elementor\Plugin::instance()->elements_manager->create_element_instance( $element ); ob_start(); $instance->render_content(); $elementor = ob_get_clean();
home_check( false !== strpos( $elementor, 'La télévision du club' ) && false !== strpos( $elementor, 'France du club' ) && 1 === grid_dom( $elementor )->query( '//*[@data-home-station]' )->length, 'A saved Elementor instance renders the selected station and custom heading' );
home_check( false !== strpos( do_shortcode( '[bsc_tv_home stations="fr,asia"]' ), 'data-bsc-tv-home=' ), 'The homepage widget also works through its shortcode' );
do_action( 'rest_api_init' );
$request = new WP_REST_Request( 'POST', '/bsc-tv/v1/home' ); $request->set_body_params( array( 'options' => array( 'rows' => array( array( 'station' => 'fr' ) ), 'show_next' => 'no' ) ) );
$response = rest_do_request( $request );
home_check( 200 === $response->get_status() && array( 'fr' ) === array_column( $response->get_data()['rows'], 'station' ) && 'no-store, max-age=0' === $response->get_headers()['Cache-Control'], 'The public refresh endpoint returns only the selected local clock with no-store caching' );
$request->set_body_params( array( 'options' => array( 'secret' => 'invalid' ) ) ); home_check( 400 === rest_do_request( $request )->get_status(), 'Public refresh rejects unknown configuration properties' );
$request->set_body_params( array( 'options' => array( 'rows' => array_fill( 0, 21, array( 'station' => 'main' ) ) ) ) ); home_check( 400 === rest_do_request( $request )->get_status(), 'The refresh endpoint bounds the requested station count' );
// Test real live priority and uncertain finish times without querying a platform.
$sync = get_option( BSC_TV_Sync::SETTINGS ); update_option( BSC_TV_Sync::SETTINGS, array_replace( $sync, array( 'live_enabled' => true ) ), false );
update_post_meta( $fr_channel, BSC_TV_Content::STATE, array( 'key' => 'gridfranceqa', 'live_at' => $now, 'live' => array( array( 'id' => 'home-live', 'url' => 'https://www.twitch.tv/gridfranceqa', 'title' => 'Direct craft beer français', 'image' => 'https://example.com/live.jpg', 'start' => $now - 60, 'end' => 0 ) ) ) );
$live = BSC_TV_Home::programme( array( 'rows' => array( array( 'station' => 'fr' ) ) ), $now );
home_check( false !== strpos( $live['rows'][0]['html'], 'Direct craft beer français' ) && false !== strpos( $live['rows'][0]['html'], 'bsc-tv-home__badge--live' ) && 5 === $live['poll_after'], 'A confirmed live replaces the replay on the homepage and refreshes every five seconds' );
home_check( false !== strpos( $live['rows'][0]['html'], 'selon la fin du direct' ), 'The next slot remains labelled as provisional during an actual live' );
update_option( BSC_TV_Sync::SETTINGS, $sync, false ); update_post_meta( $fr_channel, BSC_TV_Content::STATE, array( 'key' => 'gridfranceqa', 'live_at' => $now, 'live' => array() ) );
home_check( ! count( $requests ) && ! wp_next_scheduled( BSC_TV_Player_Import::JOB ), 'Homepage rendering, editor preview and refresh never collect programmes or create import cron' );
if ( getenv( 'BSC_TV_HOME_PREVIEW' ) ) {
	$folder = getenv( 'BSC_TV_HOME_PREVIEW' ); wp_mkdir_p( $folder );
	file_put_contents( $folder . '/index-fragment.html', BSC_TV_Home::render() ); file_put_contents( $folder . '/elementor-fragment.html', $elementor ); file_put_contents( $folder . '/elementor.css', $css );
	file_put_contents( $folder . '/initial.json', wp_json_encode( BSC_TV_Home::programme( array() ) ) );
	$future = BSC_TV_Player::snapshot( null, 'main' )['current']['end'] + 1;
	file_put_contents( $folder . '/updated.json', wp_json_encode( BSC_TV_Home::programme( array(), $future ) ) );
}
echo "OK {$checks} homepage TV WordPress/Elementor checks.\n";
