<?php
/** Real WordPress/Elementor view and same-origin channel-switch endpoint. */
define( 'WP_ADMIN', true );
require __DIR__ . '/daily-grid-integration.php';
$checks = 0;
function studio_check( $value, $message ) { global $checks; ++$checks; if ( ! $value ) { throw new RuntimeException( $message ); } }
foreach ( array( 'main', 'fr' ) as $station ) { BSC_TV_Stations::run( $station, static function () { update_option( BSC_TV_Stations::key( BSC_TV_Player::SETTINGS ), array( 'enabled' => true, 'repeat_hours' => 0, 'short_programmes' => 'mixed' ), false ); } ); }
$world_clock = get_option( BSC_TV_Player::STATE ); $fr_clock = get_option( BSC_TV_Player::STATE . '_station_fr' );
$options = BSC_TV_Studio::config( array() );
studio_check( 5 === $options['d_page_size'] && 'auto' === $options['p_start_mode'] && 'no' === $options['p_muted'], 'The composite keeps five upcoming programmes, automatic start and sound by default' );
studio_check( array_keys( BSC_TV_Studio::defaults() ) === array_keys( $options ), 'Only supported content settings enter the public request' );
$normalized = BSC_TV_Studio::config( array( 'p_title' => '<b>Vidéo</b><script>bad</script>', 'p_logo' => array( 'url' => 'javascript:alert(1)' ), 'd_page_size' => 99999, 'p_transition_timeout' => 0, 'p_muted' => '', 'p_start_mode' => 'bad', 'secret' => 'never-publish' ) );
studio_check( false === strpos( $normalized['p_title'], '<' ) && '' === $normalized['p_logo'] && 50 === $normalized['d_page_size'] && 5 === $normalized['p_transition_timeout'] && ! isset( $normalized['secret'] ), 'Content normalization bounds values and strips unknown fields and unsafe markup' );
$html = BSC_TV_Studio::render( array() ); $dom = grid_dom( $html );
studio_check( 1 === $dom->query( '//*[@data-bsc-player]' )->length && 1 === $dom->query( '//*[@data-bsc-day]' )->length && 2 === $dom->query( '//button[@data-studio-channel]' )->length, 'The initial view has one player and one day list, not two hidden players' );
studio_check( false !== strpos( $html, 'station-world.png' ) && false !== strpos( $html, 'station-fr.png' ), 'Both supplied station logos are present by default' );
studio_check( 1 === $dom->query( '//button[@role="tab" and @aria-selected="true" and @tabindex="0"]' )->length && 1 === $dom->query( '//*[@role="tabpanel" and @aria-labelledby]' )->length, 'Channel selection exposes one active tab and a labelled panel' );
foreach ( array( 'main', 'fr' ) as $station ) {
	$panel = BSC_TV_Studio::panel( $station, $options ); $panel_dom = grid_dom( $panel['html'] );
	$player_url = html_entity_decode( $panel_dom->query( '//*[@data-bsc-player]' )->item( 0 )->getAttribute( 'data-bsc-player' ) );
	$day_url = html_entity_decode( $panel_dom->query( '//*[@data-bsc-day]' )->item( 0 )->getAttribute( 'data-bsc-day' ) );
	parse_str( wp_parse_url( $player_url, PHP_URL_QUERY ), $player_args ); parse_str( wp_parse_url( $day_url, PHP_URL_QUERY ), $day_args );
	studio_check( $station === $player_args['station'] && $station === $day_args['station'], 'Player and programme list switch together to ' . $station );
	studio_check( $station === $panel['station'] && ! empty( $panel['name'] ), 'The channel response carries its verified station identity' );
	studio_check( 'fr' !== $station || false === strpos( $panel['html'], 'English beer episode' ), 'The France panel retains its French catalogue filter' );
	$request = new WP_REST_Request( 'POST', '/bsc-tv/v1/studio' ); $request->set_param( 'station', $station ); $request->set_param( 'options', $options );
	$response = rest_do_request( $request );
	studio_check( 200 === $response->get_status() && $station === $response->get_data()['station'] && 'no-store, max-age=0' === $response->get_headers()['Cache-Control'], 'The public POST returns the station panel without caching: ' . $station );
}
$foreign = new WP_REST_Request( 'POST', '/bsc-tv/v1/studio' ); $foreign->set_param( 'station', '../../unknown' );
studio_check( 400 === rest_do_request( $foreign )->get_status(), 'The switch endpoint rejects invalid station IDs' );
$foreign->set_param( 'station', 'main' ); $foreign->set_param( 'options', array( 'arbitrary_html' => '<script>bad</script>' ) );
studio_check( 400 === rest_do_request( $foreign )->get_status(), 'The REST schema rejects unknown rendering options' );
$foreign->set_param( 'options', array( 'd_title' => array( 'bad' ) ) );
studio_check( 400 === rest_do_request( $foreign )->get_status(), 'Malformed option types fail schema validation' );
$foreign->set_param( 'options', array( 'd_title' => str_repeat( 'a', 201 ) ) );
studio_check( 400 === rest_do_request( $foreign )->get_status(), 'Public label sizes are bounded before rendering' );
$custom = BSC_TV_Studio::render( array( 'channels' => array( 'fr', 'main' ), 'initial_station' => 'fr', 'p_title' => 'Notre lecteur', 'd_title' => 'Programme France', 'd_page_size' => 2, 'p_show_avatar' => 'no', 'd_show_images' => 'no', 'channel_identity' => array( array( 'station_id' => 'fr', 'label' => 'Notre chaîne FR', 'logo' => array( 'url' => 'https://example.com/logo-fr.png' ) ) ) ) );
studio_check( false !== strpos( $custom, 'data-studio-station="fr"' ) && false !== strpos( $custom, 'Notre chaîne FR' ) && false !== strpos( $custom, 'logo-fr.png' ) && false !== strpos( $custom, 'Notre lecteur' ) && false !== strpos( $custom, 'Programme France' ), 'Selected station, custom logos and both content titles are applied' );
studio_check( false === strpos( $custom, 'data-player-avatar' ) && false === strpos( $custom, 'class="bsc-day__image"' ), 'Independent visibility controls affect the actual composed markup' );
$custom_request = new WP_REST_Request( 'POST', '/bsc-tv/v1/studio' ); $custom_request->set_param( 'station', 'fr' ); $custom_request->set_param( 'options', BSC_TV_Studio::config( array( 'd_title' => 'Ma programmation FR', 'p_show_avatar' => 'no', 'd_show_images' => 'no', 'd_watch_url' => array( 'url' => 'https://example.com/ma-tv/', 'is_external' => true ) ) ) );
$custom_response = rest_do_request( $custom_request ); $custom_markup = $custom_response->get_data()['html'];
studio_check( 200 === $custom_response->get_status() && false !== strpos( $custom_markup, 'Ma programmation FR' ) && false === strpos( $custom_markup, 'data-player-avatar' ) && false === strpos( $custom_markup, 'class="bsc-day__image"' ), 'AJAX channel changes retain the saved content and visibility options' );
studio_check( 0 === grid_dom( $custom )->query( '//a//a' )->length, 'Combined views preserve valid creator and programme links' );
$widget = Elementor\Plugin::instance()->widgets_manager->get_widget_types( 'bsc-tv-studio' );
$stack = $widget->get_stack( false ); $controls = $stack['controls'] + ( $stack['style_controls'] ?? array() );
studio_check( $widget && array( 'bsc-tv-studio' ) === $widget->get_script_depends() && array( 'bsc-tv-studio' ) === $widget->get_style_depends(), 'Elementor registers a distinct composite widget and its dependencies' );
foreach ( array( 'p_show_poster', 'p_start_mode', 'p_player_button_pause_normal_color', 'p_player_button_mute_border_border', 'p_curve_enabled', 'p_crt_enabled', 'p_poster_fit', 'd_page_size', 'd_show_music', 'd_day_color_current', 'd_day_row_border_border', 'd_day_image_fit', 'studio_logo_size', 'studio_channel_padding', 'studio_layout_mode' ) as $control ) { studio_check( isset( $controls[ $control ] ), 'The new widget exposes independent Elementor control ' . $control ); }
studio_check( ! isset( $controls['station'], $controls['p_station'], $controls['d_station'] ) && isset( $controls['channels'], $controls['initial_station'] ), 'A single channel selector controls both views' );
studio_check( array( 'p_show_poster' => 'yes' ) === $controls['p_poster_fit']['condition'], 'Copied content conditions reference the new prefixed controls' );
$original = Elementor\Plugin::instance()->widgets_manager->get_widget_types( 'bsc-tv-player' )->get_stack( false );
studio_check( isset( $original['controls']['station'], $original['controls']['show_poster'] ) && ! isset( $original['controls']['p_show_poster'] ), 'The existing player controls retain their original IDs and settings' );
$saved = array( 'title' => 'Notre télévision', 'studio_width' => array( 'size' => 62, 'unit' => '%' ), 'studio_gap' => array( 'size' => 36, 'unit' => 'px' ), 'studio_channel_active_background' => '#123456', 'studio_channel_active_border' => '#445566', 'studio_channel_border_border' => 'solid', 'studio_channel_border_width' => array( 'top' => 2, 'right' => 2, 'bottom' => 2, 'left' => 2, 'unit' => 'px', 'isLinked' => true ), 'studio_logo_size_mobile' => array( 'size' => 42, 'unit' => 'px' ), 'p_crt_enabled' => 'yes', 'p_curve_enabled' => 'yes', 'p_player_button_pause_normal_color' => '#abcdef', 'p_player_button_mute_border_border' => 'solid', 'p_player_button_mute_border_color' => '#fedcba', 'd_day_color_current' => '#112233', 'd_day_more_button_normal_background' => '#221133', 'd_page_size' => 3 );
$element = array( 'id' => 'studio100', 'elType' => 'widget', 'widgetType' => 'bsc-tv-studio', 'settings' => $saved, 'elements' => array() );
$page = grid_post( 'page', 'Studio Elementor fixture', array() );
update_post_meta( $page, '_elementor_edit_mode', 'builder' ); update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( array( $element ) ) ) );
$css = ( new Elementor\Core\Files\CSS\Post( $page ) )->get_content();
if ( getenv( 'BSC_TV_STUDIO_PREVIEW' ) ) { file_put_contents( getenv( 'BSC_TV_STUDIO_PREVIEW' ) . '/elementor.css', $css ); }
studio_check( false !== strpos( $css, '--studio-player-width:62%;' ) && false !== strpos( $css, '--studio-gap:36px;' ) && false !== strpos( $css, '--studio-channel-active-background:#123456;' ), 'Saved Elementor layout and active channel colors generate real scoped CSS' );
studio_check( false !== strpos( $css, '--bsc-player-control-color:#abcdef;' ) && false !== strpos( $css, 'border-color:#fedcba;' ) && false !== strpos( $css, '--bsc-day-current:#112233;' ) && false !== strpos( $css, '--bsc-day-button-background:#221133;' ), 'Independent saved player and programme button styles generate actual CSS' );
studio_check( false !== strpos( $css, '--bsc-player-crt:1;' ) && false !== strpos( $css, '--bsc-player-curve:1;' ) && false !== strpos( $css, '--studio-logo-size:42px;' ), 'CRT, rounded glass and mobile logo controls retain their prefixed dependencies' );
$instance = Elementor\Plugin::instance()->elements_manager->create_element_instance( $element );
ob_start(); $instance->render_content(); $elementor_html = ob_get_clean();
studio_check( false !== strpos( $elementor_html, 'Notre télévision' ) && false !== strpos( $elementor_html, 'data-bsc-studio=' ), 'An actual saved Elementor instance renders the new widget' );
$new = BSC_TV_Stations::manage( 'create', '', array( 'name' => 'Antenne test studio', 'language' => 'fr' ) );
studio_check( isset( BSC_TV_Studio::channels( array( 'channel_mode' => 'all' ) )[ $new ] ), 'Newly managed stations can be included automatically' );
BSC_TV_Stations::manage( 'archive', $new );
studio_check( ! isset( BSC_TV_Studio::channels( array( 'channel_mode' => 'all' ) )[ $new ] ) && is_wp_error( BSC_TV_Studio::panel( $new, $options ) ), 'Archived stations cannot be played through the composite' );
studio_check( false === strpos( $html . $custom, 'private-grid-' ) && ! count( $requests ), 'Composite rendering exposes no credentials and performs no platform searches' );
if ( getenv( 'BSC_TV_STUDIO_PREVIEW' ) ) {
	$folder = getenv( 'BSC_TV_STUDIO_PREVIEW' );
	file_put_contents( $folder . '/index-fragment.html', $html );
	file_put_contents( $folder . '/second-fragment.html', BSC_TV_Studio::render( array( 'initial_station' => 'fr' ) ) );
	file_put_contents( $folder . '/elementor-fragment.html', $elementor_html ); file_put_contents( $folder . '/elementor.css', $css );
	foreach ( array( 'main', 'fr' ) as $station ) { file_put_contents( $folder . '/' . $station . '.json', wp_json_encode( BSC_TV_Studio::panel( $station, $options ) ) ); file_put_contents( $folder . '/' . $station . '-player.json', wp_json_encode( BSC_TV_Player::snapshot( null, $station ) ) ); file_put_contents( $folder . '/' . $station . '-day.json', wp_json_encode( BSC_TV_Day::programme( BSC_TV_Day::config( array( 'station' => $station ) ) ) ) ); }
}
echo "OK {$checks} studio WordPress/Elementor checks.\n";
