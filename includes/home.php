<?php
defined( 'ABSPATH' ) || exit;

/** Homepage view of the existing clocks. No embedded player or platform collection. */
final class BSC_TV_Home {
	public static function register() {
		wp_register_style( 'bsc-tv-home', BSC_TV_URL . 'assets/home.css', array(), BSC_TV_VERSION );
		wp_register_script( 'bsc-tv-home', BSC_TV_URL . 'assets/home.js', array(), BSC_TV_VERSION, true );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_shortcode( 'bsc_tv_home', static function ( $attributes ) { return self::render( (array) $attributes ); } );
	}
	public static function default_rows() {
		return array_map( static function ( $id ) { return array( 'station' => $id ); }, BSC_TV_Studio::default_channels() );
	}
	public static function config( $input ) {
		$input = (array) $input;
		$result = array( 'channel_mode' => 'all' === ( $input['channel_mode'] ?? '' ) ? 'all' : 'selection', 'rows' => array() );
		$rows = $input['rows'] ?? self::default_rows();
		// Shortcodes can also select a comma-separated ordered list of station IDs.
		if ( isset( $input['stations'] ) && is_string( $input['stations'] ) ) { $rows = array_map( static function ( $id ) { return array( 'station' => trim( $id ) ); }, explode( ',', $input['stations'] ) ); }
		foreach ( array_slice( is_array( $rows ) ? $rows : array(), 0, 20 ) as $row ) {
			if ( ! is_array( $row ) || ! BSC_TV_Stations::valid( $row['station'] ?? '' ) ) { continue; }
			$id = $row['station']; $logo = $row['logo'] ?? ''; $logo = is_array( $logo ) ? ( $logo['url'] ?? '' ) : $logo;
			$result['rows'][ $id ] = array( 'station' => $id, 'label' => is_scalar( $row['label'] ?? null ) ? wp_html_excerpt( sanitize_text_field( $row['label'] ), 100, '' ) : '', 'logo' => is_scalar( $logo ) ? BSC_TV_Content::url( $logo ) : '' );
		}
		$result['rows'] = array_values( $result['rows'] );
		foreach ( array( 'show_station_name', 'show_watch_link', 'show_next', 'show_images', 'show_times', 'show_creator', 'show_profile', 'show_badges', 'include_music_next' ) as $name ) { $result[ $name ] = in_array( $input[ $name ] ?? 'yes', array( 'yes', '1', 1, true ), true ) ? 'yes' : 'no'; }
		foreach ( array( 'current_label' => 'En cours', 'next_label' => 'À suivre', 'live_label' => 'LIVE', 'music_label' => 'Music break', 'waiting_label' => 'En attendant le direct', 'watch_label' => 'Regarder la chaîne', 'empty_label' => 'La programmation arrive bientôt.', 'next_empty_label' => 'Programme suivant à confirmer.', 'disabled_label' => 'Cette chaîne est momentanément indisponible.', 'forecast_label' => 'Horaire prévu · selon la fin du direct' ) as $name => $default ) { $result[ $name ] = is_scalar( $input[ $name ] ?? null ) ? wp_html_excerpt( sanitize_text_field( $input[ $name ] ), 200, '' ) : $default; }
		$result['link_mode'] = in_array( $input['link_mode'] ?? '', array( 'watch', 'source', 'none' ), true ) ? $input['link_mode'] : 'watch';
		$result['time_precision'] = in_array( $input['time_precision'] ?? '', array( 'auto', 'minutes', 'seconds' ), true ) ? $input['time_precision'] : 'auto';
		$page = $input['live_page'] ?? ''; $page = is_array( $page ) ? ( $page['url'] ?? '' ) : $page;
		$result['live_page'] = is_scalar( $page ) ? BSC_TV_Content::url( $page ) : '';
		return $result;
	}
	public static function programme( $input, $now = null ) {
		$config = self::config( $input ); $now = $now ?? time(); $rows = array(); $poll = 60;
		$selected = 'all' === $config['channel_mode'] ? array_map( static function ( $id ) { return array( 'station' => $id, 'label' => '', 'logo' => '' ); }, array_keys( BSC_TV_Stations::choices() ) ) : $config['rows'];
		foreach ( $selected as $selection ) {
			$id = $selection['station']; $brand = BSC_TV_Stations::brand( $id );
			$brand['name'] = $selection['label'] ?: $brand['name']; $brand['logo'] = $selection['logo'] ?: $brand['logo'];
			$base = $config['live_page'] ?: ( in_array( $id, array( 'main', 'fr' ), true ) ? BSC_TV_Display::LIVE_PAGE : ( $brand['url'] ?: BSC_TV_Display::LIVE_PAGE ) );
			$watch = BSC_TV_Studio::channel_url( $id, $base );
			$data = BSC_TV_Player::snapshot( $now, $id ); $current = $data['current']; $next = null;
			foreach ( $data['next'] as $candidate ) { if ( 'yes' === $config['include_music_next'] || empty( $candidate['music'] ) ) { $next = $candidate; break; } }
			$poll = min( $poll, $data['poll_after'] );
			foreach ( array( $current['end'] ?? 0, $next['start'] ?? 0 ) as $boundary ) { if ( $boundary > $now ) { $poll = min( $poll, $boundary - $now + 1 ); } }
			ob_start(); require __DIR__ . '/home-view.php'; $html = ob_get_clean();
			$rows[] = array( 'station' => $id, 'html' => $html );
		}
		return array( 'rows' => $rows, 'poll_after' => max( 5, min( 60, $poll ) ), 'server_time' => $now );
	}
	public static function card( $item, $phase, $config, $watch, $forecast = false, $now = null ) {
		$live = 'current' === $phase && ! empty( $item['live'] ); $music = ! empty( $item['music'] ); $waiting = ! empty( $item['standby'] ) && empty( $item['waiting_music'] );
		$badge = $live ? 'live' : ( $waiting ? 'waiting' : ( $music ? 'music' : $phase ) );
		$label = $config[ $badge . '_label' ];
		$link = 'watch' === $config['link_mode'] ? $watch : ( 'source' === $config['link_mode'] ? BSC_TV_Content::url( $item['url'] ?? '' ) : '' );
		$title = $item['title'] ?? ''; $image = 'yes' === $config['show_images'] ? BSC_TV_Content::url( $item['image'] ?? '' ) : '';
		$subminute = ! empty( $item['end'] ) && $item['end'] - ( $item['start'] ?? 0 ) < MINUTE_IN_SECONDS;
		$clock_format = 'seconds' === $config['time_precision'] || ( 'auto' === $config['time_precision'] && ( $music || $subminute ) ) ? 'H:i:s' : 'H:i';
		$format = ( wp_date( 'Y-m-d', $item['start'] ?? 0 ) === wp_date( 'Y-m-d', $now ?? time() ) ? '' : 'd/m · ' ) . $clock_format;
		?>
		<div class="bsc-tv-home__card bsc-tv-home__card--<?php echo esc_attr( $phase ); ?><?php echo $image ? ' bsc-tv-home__card--image' : ''; ?>">
			<?php if ( $image ) : ?><div class="bsc-tv-home__media" aria-hidden="true"><img src="<?php echo esc_url( $image ); ?>" alt="" loading="lazy" decoding="async"></div><?php endif; ?>
			<div class="bsc-tv-home__card-content">
				<div class="bsc-tv-home__eyebrow"><span class="bsc-tv-home__phase"><?php echo esc_html( $config[ $phase . '_label' ] ); ?></span>
				<?php if ( 'yes' === $config['show_badges'] && $badge !== $phase ) : ?><span class="bsc-tv-home__badge bsc-tv-home__badge--<?php echo esc_attr( $badge ); ?>"><?php echo esc_html( $label ); ?></span><?php endif; ?></div>
				<h3 class="bsc-tv-home__programme-title"><?php if ( $link ) : ?><a href="<?php echo esc_url( $link ); ?>"<?php echo 'source' === $config['link_mode'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html( $title ); ?></a><?php else : ?><?php echo esc_html( $title ); ?><?php endif; ?></h3>
				<?php if ( 'yes' === $config['show_creator'] && ! empty( $item['creator'] ) ) : ?><p class="bsc-tv-home__creator"><?php if ( 'yes' === $config['show_profile'] && ! empty( $item['profile_url'] ) ) : ?><a href="<?php echo esc_url( BSC_TV_Content::url( $item['profile_url'] ) ); ?>"><?php echo esc_html( $item['creator'] ); ?></a><?php else : ?><?php echo esc_html( $item['creator'] ); ?><?php endif; ?></p><?php endif; ?>
				<?php if ( 'yes' === $config['show_times'] && ! empty( $item['start'] ) ) : ?><p class="bsc-tv-home__time"><time datetime="<?php echo esc_attr( gmdate( DATE_ATOM, $item['start'] ) ); ?>"><?php echo esc_html( wp_date( $format, $item['start'] ) ); ?></time><?php if ( ! empty( $item['end'] ) ) : ?> – <?php echo esc_html( wp_date( $clock_format, $item['end'] ) ); ?><?php endif; ?><?php if ( $forecast ) : ?><span class="bsc-tv-home__forecast"><?php echo esc_html( $config['forecast_label'] ); ?></span><?php endif; ?></p><?php endif; ?>
			</div>
		</div>
		<?php
	}
	public static function rest() {
		$properties = array();
		foreach ( self::config( array() ) as $name => $default ) { if ( 'rows' !== $name ) { $properties[ $name ] = array( 'type' => 'string', 'maxLength' => 'live_page' === $name ? 2048 : 200 ); } }
		$properties['rows'] = array( 'type' => 'array', 'maxItems' => 20, 'items' => array( 'type' => 'object', 'properties' => array( 'station' => array( 'type' => 'string', 'maxLength' => 32 ), 'label' => array( 'type' => 'string', 'maxLength' => 100 ), 'logo' => array( 'type' => 'string', 'maxLength' => 2048 ) ), 'required' => array( 'station' ), 'additionalProperties' => false ) );
		register_rest_route( 'bsc-tv/v1', '/home', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'args' => array( 'options' => array( 'type' => 'object', 'properties' => $properties, 'additionalProperties' => false, 'default' => array() ) ), 'callback' => static function ( $request ) {
			$response = new WP_REST_Response( self::programme( $request['options'] ) ); $response->header( 'Cache-Control', 'no-store, max-age=0' ); return $response;
		} ) );
	}
	public static function render( $settings = array() ) {
		$settings = (array) $settings; $config = self::config( $settings ); $data = self::programme( $config );
		wp_enqueue_style( 'bsc-tv-home' ); wp_enqueue_script( 'bsc-tv-home' );
		$title = is_scalar( $settings['title'] ?? null ) ? sanitize_text_field( $settings['title'] ) : 'Vos chaînes craft beer';
		ob_start(); ?>
		<section class="bsc-tv-home" data-bsc-tv-home="<?php echo esc_url( rest_url( 'bsc-tv/v1/home' ) ); ?>" data-home-options="<?php echo esc_attr( wp_json_encode( $config ) ); ?>" data-home-poll="<?php echo esc_attr( $data['poll_after'] ); ?>" data-home-empty="Aucune chaîne sélectionnée pour ce widget." aria-label="<?php echo esc_attr( $title ?: 'BSC TV · En cours et à suivre' ); ?>">
			<?php if ( $title ) : ?><h2 class="bsc-tv-home__heading"><?php echo esc_html( $title ); ?></h2><?php endif; ?>
			<div class="bsc-tv-home__rows" data-home-rows><?php foreach ( $data['rows'] as $row ) { echo $row['html']; } // Escaped in home-view.php. ?><?php if ( ! $data['rows'] ) : ?><p class="bsc-tv-home__empty">Aucune chaîne sélectionnée pour ce widget.</p><?php endif; ?></div>
			<p class="bsc-tv-home__status" data-home-status role="status" aria-live="polite"></p>
		</section>
		<?php return ob_get_clean();
	}
}
