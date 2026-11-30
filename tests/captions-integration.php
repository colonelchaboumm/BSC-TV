<?php
require __DIR__ . '/studio-integration.php';
$checks = 0;
function caption_check( $value, $message ) { global $checks; ++$checks; if ( ! $value ) { throw new RuntimeException( $message ); } }
$markup = BSC_TV_Player::render( array() ); $dom = grid_dom( $markup );
caption_check( $dom->query( '//*[@data-player-captions]' )->length === 1 && $dom->query( '//select[@data-player-caption-language]' )->length === 1, 'The standalone player renders one CC control and labelled language selector' );
caption_check( $dom->query( '//*[@data-bsc-player and @data-captions-default="0" and @data-captions-language="auto"]' )->length === 1, 'Existing players preserve their initial subtitle-off behaviour' );
caption_check( strpos( BSC_TV_Player::render( array( 'show_captions' => 'no' ) ), 'data-player-captions' ) === false, 'The controls can be hidden from Elementor' );
caption_check( 'pt-br' === BSC_TV_Player::captions_language( 'pt-BR' ) && 'auto' === BSC_TV_Player::captions_language( array( 'fr' ) ) && 'auto' === BSC_TV_Player::captions_language( '<script>' ), 'Language preferences accept standard codes and reject unsafe shapes' );
$request = new WP_REST_Request( 'POST', '/bsc-tv/v1/studio' );
$request->set_body_params( array( 'station' => 'fr', 'options' => array( 'p_show_captions' => 'yes', 'p_captions_default' => 'yes', 'p_captions_language' => 'FR' ) ) );
$response = rest_do_request( $request );
caption_check( $response->get_status() === 200 && grid_dom( $response->get_data()['html'] )->query( '//*[@data-bsc-player and @data-captions-default="1" and @data-captions-language="fr"]' )->length === 1, 'A channel-switch response retains its initial captions and language settings' );
$request->set_body_params( array( 'station' => 'main', 'options' => array( 'p_show_captions' => 'no' ) ) );
caption_check( strpos( rest_do_request( $request )->get_data()['html'], 'data-player-captions' ) === false, 'A channel switch cannot reintroduce hidden CC controls' );
global $wp_scripts;
caption_check( in_array( 'bsc-tv-captions', $wp_scripts->registered['bsc-tv-player']->deps, true ), 'WordPress loads the caption controller before the player script' );
foreach ( array( 'bsc-tv-player' => '', 'bsc-tv-studio' => 'p_' ) as $widget_name => $prefix ) {
 $widget = Elementor\Plugin::instance()->widgets_manager->get_widget_types( $widget_name ); $stack = $widget->get_stack( false ); $controls = $stack['controls'] + ( $stack['style_controls'] ?? array() );
 caption_check( isset( $controls[$prefix.'show_captions'], $controls[$prefix.'captions_default'], $controls[$prefix.'captions_language'] ), $widget_name . ': content controls are present' );
 caption_check( isset( $controls[$prefix.'player_button_captions_normal_color'], $controls[$prefix.'caption_background'], $controls[$prefix.'caption_width'], $controls[$prefix.'caption_typography_font_size'] ), $widget_name . ': CC button and language styling retain independent IDs' );
}
caption_check( ! count( $requests ), 'Subtitle controls make no platform metadata requests or imports in WordPress' );
echo "OK {$checks} caption WordPress/Elementor checks.\n";
