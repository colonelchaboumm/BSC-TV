<?php
defined( 'ABSPATH' ) || exit;

/** A separate composite view; the existing antenna clocks and widgets stay independent. */
final class BSC_TV_Studio {
	const CHANNEL_QUERY = 'bsc_tv_channel';
	public static function channel_url( $station, $page = '' ) {
		$page = is_array( $page ) ? ( $page['url'] ?? '' ) : $page;
		$page = is_scalar( $page ) ? BSC_TV_Content::url( $page ) : '';
		return add_query_arg( self::CHANNEL_QUERY, $station, $page ?: BSC_TV_Display::LIVE_PAGE );
	}
	public static function initial_station( $channels, $fallback ) {
		$requested = $_GET[ self::CHANNEL_QUERY ] ?? '';
		return is_string( $requested ) && isset( $channels[ $requested ] ) ? $requested : $fallback;
	}
	public static function register() {
		wp_register_style( 'bsc-tv-studio', BSC_TV_URL . 'assets/studio.css', array( 'bsc-tv-player', 'bsc-tv-day' ), BSC_TV_VERSION );
		wp_register_script( 'bsc-tv-studio', BSC_TV_URL . 'assets/studio.js', array( 'bsc-tv-player', 'bsc-tv-day' ), BSC_TV_VERSION, true );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_shortcode( 'bsc_tv_studio', static function ( $attributes ) { return self::render( (array) $attributes ); } );
	}
	public static function defaults() {
		$defaults = array( 'p_title' => '', 'p_start_mode' => 'auto', 'p_muted' => 'no', 'p_transition_enabled' => 'yes', 'p_transition_mode' => 'library', 'p_transition_video' => '', 'p_transition_timeout' => 20, 'p_logo' => '', 'd_title' => 'Au programme aujourd’hui', 'd_page_size' => 5, 'd_link_mode' => 'source', 'd_time_precision' => 'auto', 'd_watch_url' => '', 'd_watch_external' => 0 );
		foreach ( array( 'avatar', 'poster', 'creator', 'profile', 'title', 'progress', 'times', 'live', 'new', 'premiere', 'replay', 'publication', 'music', 'music_meta' ) as $key ) { $defaults[ 'p_show_' . $key ] = 'yes'; }
		foreach ( array( 'logo', 'next', 'on_air' ) as $key ) { $defaults[ 'p_show_' . $key ] = 'no'; }
		foreach ( array( 'date', 'times', 'images', 'channel', 'creator', 'profile', 'badges', 'music', 'music_timing' ) as $key ) { $defaults[ 'd_show_' . $key ] = 'yes'; }
		$defaults['d_show_past'] = 'no';
		$defaults['p_show_captions'] = 'yes'; $defaults['p_captions_default'] = 'no'; $defaults['p_captions_language'] = 'auto';
		foreach ( array( 'current_label' => 'En cours', 'live_label' => 'LIVE', 'past_label' => 'Diffusé', 'future_label' => 'À venir', 'music_label' => 'MUSIC BREAK', 'more_label' => 'Afficher plus', 'empty_label' => 'Aucun programme prévu aujourd’hui.', 'disabled_label' => 'Cette chaîne est désactivée.' ) as $key => $label ) { $defaults[ 'd_' . $key ] = $label; }
		return $defaults;
	}
	public static function config( $input ) {
		$input = (array) $input; $config = array();
		foreach ( self::defaults() as $name => $default ) {
			$value = $input[ $name ] ?? $default;
			if ( is_int( $default ) ) { $config[ $name ] = is_numeric( $value ) ? max( 'd_watch_external' === $name ? 0 : 1, min( 'd_watch_external' === $name ? 1 : 60, (int) $value ) ) : $default; }
			elseif ( in_array( $default, array( 'yes', 'no' ), true ) ) { $config[ $name ] = in_array( $value, array( 'yes', '1', 1, true ), true ) ? 'yes' : 'no'; }
			elseif ( in_array( $name, array( 'p_logo', 'p_transition_video', 'd_watch_url' ), true ) ) { $url = is_array( $value ) ? ( $value['url'] ?? '' ) : $value; $config[ $name ] = is_scalar( $url ) ? BSC_TV_Content::url( $url ) : ''; }
			else { $config[ $name ] = is_scalar( $value ) ? wp_html_excerpt( sanitize_text_field( $value ), 200, '' ) : $default; }
		}
		foreach ( array( 'p_start_mode' => array( 'auto', 'click' ), 'p_transition_mode' => array( 'library', 'custom' ), 'd_link_mode' => array( 'source', 'watch', 'none' ), 'd_time_precision' => array( 'auto', 'minutes', 'seconds' ) ) as $name => $choices ) { if ( ! in_array( $config[ $name ], $choices, true ) ) { $config[ $name ] = $choices[0]; } }
		$config['d_page_size'] = min( 50, $config['d_page_size'] );
		$config['p_transition_timeout'] = max( 5, $config['p_transition_timeout'] );
		$config['p_captions_language'] = BSC_TV_Player::captions_language( $config['p_captions_language'] );
		if ( is_array( $input['d_watch_url'] ?? null ) ) { $config['d_watch_external'] = ! empty( $input['d_watch_url']['is_external'] ) ? 1 : 0; }
		return $config;
	}
	public static function panel( $station, $config ) {
		if ( ! BSC_TV_Stations::valid( $station ) ) { return new WP_Error( 'studio_station', 'Cette chaîne n’est plus disponible.', array( 'status' => 400 ) ); }
		$config = self::config( $config ); $player = array( 'station' => $station ); $day = array( 'station' => $station );
		foreach ( $config as $name => $value ) { if ( 0 === strpos( $name, 'p_' ) ) { $player[ substr( $name, 2 ) ] = $value; } else { $day[ substr( $name, 2 ) ] = $value; } }
		foreach ( array( 'logo', 'transition_video' ) as $name ) { $player[ $name ] = array( 'url' => $player[ $name ] ); }
		$html = '<div class="bsc-studio__player">' . BSC_TV_Player::render( $player ) . '</div><div class="bsc-studio__day">' . BSC_TV_Day::render( $day ) . '</div>';
		return array( 'station' => $station, 'name' => BSC_TV_Stations::brand( $station )['name'], 'html' => $html );
	}
	public static function rest() {
		$properties = array();
		foreach ( self::defaults() as $name => $default ) { $properties[ $name ] = array( 'type' => is_int( $default ) ? 'integer' : 'string' ); if ( is_string( $default ) ) { $properties[ $name ]['maxLength'] = in_array( $name, array( 'p_logo', 'p_transition_video', 'd_watch_url' ), true ) ? 2048 : 200; } }
		register_rest_route( 'bsc-tv/v1', '/studio', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'args' => array( 'station' => array( 'type' => 'string', 'enum' => array_keys( BSC_TV_Stations::choices() ), 'required' => true ), 'options' => array( 'type' => 'object', 'properties' => $properties, 'additionalProperties' => false, 'default' => array() ) ), 'callback' => static function ( $request ) {
			$data = self::panel( $request['station'], $request['options'] );
			$response = is_wp_error( $data ) ? rest_convert_error_to_response( $data ) : new WP_REST_Response( $data );
			$response->header( 'Cache-Control', 'no-store, max-age=0' );
			return $response;
		} ) );
	}
	public static function channels( $settings ) {
		$available = BSC_TV_Stations::choices(); $rows = array();
		$selection = $settings['channels'] ?? self::default_channels();
		if ( 'all' === ( $settings['channel_mode'] ?? '' ) ) { $selection = array_keys( $available ); }
		if ( is_string( $selection ) ) { $selection = explode( ',', $selection ); }
		foreach ( array_slice( (array) $selection, 0, 20 ) as $id ) {
			if ( ! is_string( $id ) || ! isset( $available[ $id ] ) ) { continue; }
			$brand = BSC_TV_Stations::brand( $id );
			foreach ( (array) ( $settings['channel_identity'] ?? array() ) as $override ) {
				if ( ! is_array( $override ) || ( $override['station_id'] ?? '' ) !== $id ) { continue; }
				if ( ! empty( $override['label'] ) && is_scalar( $override['label'] ) ) { $brand['name'] = wp_html_excerpt( sanitize_text_field( $override['label'] ), 100, '' ); }
				$logo = $override['logo']['url'] ?? ''; if ( is_string( $logo ) && BSC_TV_Content::url( $logo ) ) { $brand['logo'] = BSC_TV_Content::url( $logo ); }
			}
			$rows[ $id ] = $brand;
		}
		return $rows;
	}
	public static function default_channels() { return array_values( array_filter( array( 'main', 'fr', 'asia' ), array( 'BSC_TV_Stations', 'valid' ) ) ); }
	public static function render( $settings = array() ) {
		$settings = (array) $settings; $channels = self::channels( $settings );
		if ( ! $channels ) { return '<p>Aucune chaîne sélectionnée pour ce widget.</p>'; }
		$station = isset( $channels[ $settings['initial_station'] ?? '' ] ) ? $settings['initial_station'] : array_key_first( $channels );
		$station = self::initial_station( $channels, $station );
		$config = self::config( $settings ); $data = self::panel( $station, $config );
		wp_enqueue_style( 'bsc-tv-studio' ); wp_enqueue_script( 'bsc-tv-studio' );
		$id = wp_unique_id( 'bsc-studio-' );
		$heading = $settings['channels_heading'] ?? 'Vos chaînes craft beer';
		$heading = is_scalar( $heading ) ? sanitize_textarea_field( $heading ) : '';
		$heading_tag = empty( $settings['title'] ) ? 'h2' : 'h3';
		ob_start(); ?>
		<section class="bsc-studio" data-bsc-studio="<?php echo esc_url( rest_url( 'bsc-tv/v1/studio' ) ); ?>" data-studio-station="<?php echo esc_attr( $station ); ?>" data-studio-options="<?php echo esc_attr( wp_json_encode( $config ) ); ?>" aria-label="<?php echo esc_attr( sanitize_text_field( $settings['title'] ?? 'Brewers Television' ) ); ?>">
			<?php if ( ! empty( $settings['title'] ) ) : ?><h2 class="bsc-studio__title"><?php echo esc_html( $settings['title'] ); ?></h2><?php endif; ?>
			<div class="bsc-studio__chooser">
				<?php if ( '' !== trim( $heading ) ) : ?><<?php echo $heading_tag; ?> class="bsc-studio__channels-heading"><?php echo esc_html( $heading ); ?></<?php echo $heading_tag; ?>><?php endif; ?>
			<div class="bsc-studio__channels" role="tablist" aria-label="Choisir une chaîne TV">
				<?php foreach ( $channels as $key => $brand ) : $selected = $station === $key; ?>
				<button type="button" role="tab" class="bsc-studio__channel" data-studio-channel="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $id . '-tab-' . $key ); ?>" aria-controls="<?php echo esc_attr( $id . '-panel' ); ?>" aria-selected="<?php echo $selected ? 'true' : 'false'; ?>" tabindex="<?php echo $selected ? '0' : '-1'; ?>" aria-label="<?php echo esc_attr( $brand['name'] ); ?>" title="<?php echo esc_attr( $brand['name'] ); ?>"><?php if ( $brand['logo'] ) : ?><img src="<?php echo esc_url( $brand['logo'] ); ?>" alt="" decoding="async"><?php endif; ?><span><?php echo esc_html( $brand['name'] ); ?></span></button>
				<?php endforeach; ?>
			</div>
			</div>
			<p class="bsc-studio__status" data-studio-status role="status" aria-live="polite"></p>
			<div class="bsc-studio__panel" data-studio-panel id="<?php echo esc_attr( $id . '-panel' ); ?>" role="tabpanel" aria-labelledby="<?php echo esc_attr( $id . '-tab-' . $station ); ?>" aria-busy="false"><?php echo $data['html']; // Escaped by the existing player and day views. ?></div>
		</section>
		<?php return ob_get_clean();
	}
}
