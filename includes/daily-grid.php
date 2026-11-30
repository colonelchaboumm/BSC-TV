<?php

defined( 'ABSPATH' ) || exit;

/** Registered broadcast clocks on stacked, local-day timelines. */
final class BSC_TV_Daily_Grid {

	public static function register() {
		wp_register_style( 'bsc-tv-daily-grid', BSC_TV_URL . 'assets/daily-grid.css', array(), BSC_TV_VERSION );
		wp_register_script( 'bsc-tv-daily-grid', BSC_TV_URL . 'assets/daily-grid.js', array(), BSC_TV_VERSION, true );
		add_shortcode( 'bsc_tv_daily_grid', static function ( $attributes ) { return self::render( (array) $attributes ); } );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
	}

	public static function config( $input ) {
		$input = (array) $input;
		$config = array( 'station' => in_array( $input['station'] ?? '', array_merge( array( 'both', 'all' ), array_keys( BSC_TV_Stations::choices() ) ), true ) ? $input['station'] : 'all' );
		$config['days'] = is_numeric( $input['days'] ?? null ) ? max( 1, min( 4, (int) $input['days'] ) ) : 4;
		foreach ( array( 'hide_empty_days', 'show_past', 'show_music', 'show_images', 'show_creators', 'show_date', 'show_now', 'show_navigation' ) as $name ) {
			$config[ $name ] = in_array( $input[ $name ] ?? 'yes', array( 'yes', '1', 1, true ), true ) ? 'yes' : 'no';
		}
		$config['link_mode'] = in_array( $input['link_mode'] ?? '', array( 'watch', 'source', 'none' ), true ) ? $input['link_mode'] : 'watch';
		$config['jump_label'] = is_scalar( $input['jump_label'] ?? null ) ? wp_html_excerpt( sanitize_text_field( $input['jump_label'] ), 100, '' ) : 'Maintenant';
		foreach ( array( 'world' => 'main', 'fr' => 'fr' ) as $prefix => $station ) {
			$brand = BSC_TV_Stations::brand( $station );
			foreach ( array( 'logo', 'watch_url' ) as $name ) {
				$value = $input[ $prefix . '_' . $name ] ?? '';
				$value = is_array( $value ) ? ( $value['url'] ?? '' ) : $value;
				$value = is_scalar( $value ) ? BSC_TV_Content::url( $value ) : '';
				$legacy = 'logo' === $name ? BSC_TV_URL . 'assets/media/station-' . ( 'fr' === $station ? 'fr' : 'world' ) . '.png' : ( 'fr' === $station ? BSC_TV_Display::FR_PAGE : BSC_TV_Display::LIVE_PAGE );
				if ( $legacy === $value ) { $value = ''; }
				$config[ $prefix . '_' . $name ] = $value ?: $brand[ 'logo' === $name ? 'logo' : 'url' ];
			}
		}
		return $config;
	}

	/** Collect only the already prepared public schedules; never query platforms. */
	public static function programme( $config, $now = null ) {
		$config = self::config( $config );
		$now = $now ?? time();
		$bounds = BSC_TV_Player::day_bounds( $now, wp_timezone_string() );
		$stations = 'all' === $config['station'] ? array_keys( BSC_TV_Stations::choices() ) : ( 'both' === $config['station'] ? array_values( array_intersect( array( 'main', 'fr' ), array_keys( BSC_TV_Stations::choices() ) ) ) : array( $config['station'] ) );
		$calendars = array(); $dates = array();
		$poll = max( 5, min( 60, $bounds[1] - $now + 1 ) );
		foreach ( $stations as $station ) {
			$calendars[ $station ] = BSC_TV_Stations::run( $station, static function () use ( $now, $config ) { return BSC_TV_Player::calendar_snapshots( $now, $config['days'] ); } );
			foreach ( $calendars[ $station ] as $date => $day ) { $dates[ $date ] = array( $day['day_start'], $day['day_end'] ); $poll = min( $poll, $day['poll_after'] ); }
		}
		$today = wp_date( 'Y-m-d', $now ); $html = ''; $shown = array();
		foreach ( $dates as $date => $limits ) {
			$rows = array(); $populated = false;
			foreach ( $calendars as $station => $days ) {
				$rows[ $station ] = $days[ $date ];
				foreach ( $days[ $date ]['items'] as $item ) { if ( ( 'yes' === $config['show_music'] || empty( $item['music'] ) ) && ( 'yes' === $config['show_past'] || 'past' !== $item['phase'] ) ) { $populated = true; break; } }
			}
			if ( $date !== $today && ! $populated && 'yes' === $config['hide_empty_days'] ) { continue; }
			$shown[] = $date;
			if ( 1 === $config['days'] ) { $html .= self::markup( $config, $rows, $now, $limits ); continue; }
			$view = $config; $view['show_date'] = 'no';
			if ( $date !== $today ) { $view['show_now'] = 'no'; }
			$label = $date === $today ? 'Aujourd’hui' : ( $date === wp_date( 'Y-m-d', $bounds[1] ) ? 'Demain' : wp_date( 'l', $limits[0] ) );
			$html .= '<section class="bsc-daily-grid__day" data-grid-day="' . esc_attr( $date ) . '" aria-label="' . esc_attr( wp_date( 'l j F Y', $limits[0] ) ) . '"><div class="bsc-daily-grid__day-header">';
			if ( 'yes' === $config['show_date'] ) { $html .= '<h3 class="bsc-daily-grid__day-title"><span>' . esc_html( $label ) . '</span><time datetime="' . esc_attr( $date ) . '">' . esc_html( wp_date( 'l j F Y', $limits[0] ) ) . '</time></h3><span class="bsc-daily-grid__day-zone">' . esc_html( wp_timezone_string() ) . '</span>'; }
			if ( 'yes' === $config['show_navigation'] ) { $html .= self::navigation( $date ); }
			$html .= '</div>' . self::markup( $view, $rows, $now, $limits ) . '</section>';
		}
		return array( 'html' => $html, 'date' => $today, 'dates' => $shown, 'start' => $bounds[0], 'end' => $bounds[1], 'server_time' => $now, 'poll_after' => $poll, 'timezone' => wp_timezone_string() );
	}

	public static function navigation( $date ) {
		return '<div class="bsc-daily-grid__navigation" role="group" aria-label="' . esc_attr( 'Parcourir les programmes du ' . $date ) . '"><button type="button" class="bsc-daily-grid__nav-button" data-grid-direction="previous" data-grid-prev aria-label="Programmes précédents" title="Programmes précédents" disabled><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 5-7 7 7 7"/></svg></button><button type="button" class="bsc-daily-grid__nav-button" data-grid-direction="next" data-grid-next aria-label="Programmes suivants" title="Programmes suivants"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 5 7 7-7 7"/></svg></button></div>';
	}

	/** A separate view also lets date and DST geometry be verified without a clock mutation. */
	public static function markup( $config, $rows, $now, $bounds ) {
		$config = self::config( $config );
		$span = max( 1, $bounds[1] - $bounds[0] );
		ob_start();
		require BSC_TV_DIR . 'includes/daily-grid-view.php';
		return ob_get_clean();
	}

	public static function percent( $value ) {
		return rtrim( rtrim( number_format( max( 0, min( 100, $value ) ), 6, '.', '' ), '0' ), '.' ) . '%';
	}

	public static function rest() {
		$args = array();
		foreach ( self::config( array() ) as $name => $value ) { $args[ $name ] = array( 'type' => is_int( $value ) ? 'integer' : 'string', 'maxLength' => 2048 ); }
		$args['days'] = array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 4 );
		$args['station']['enum'] = array_merge( array( 'both', 'all' ), array_keys( BSC_TV_Stations::choices() ) );
		$args['link_mode']['enum'] = array( 'watch', 'source', 'none' );
		foreach ( array( 'hide_empty_days', 'show_past', 'show_music', 'show_images', 'show_creators', 'show_date', 'show_now', 'show_navigation' ) as $name ) { $args[ $name ]['enum'] = array( 'yes', 'no', '1', '0', '' ); }
		register_rest_route( 'bsc-tv/v1', '/daily-grid', array( 'methods' => WP_REST_Server::READABLE, 'permission_callback' => '__return_true', 'args' => $args, 'callback' => static function ( $request ) {
			$response = new WP_REST_Response( self::programme( self::config( $request->get_query_params() ) ) );
			$response->header( 'Cache-Control', 'no-store, max-age=0' );
			return $response;
		} ) );
	}

	public static function render( $settings = array() ) {
		$settings = (array) $settings;
		if ( isset( $settings['station'] ) && ! in_array( $settings['station'], array( 'both', 'all' ), true ) && ! BSC_TV_Stations::valid( $settings['station'] ) ) { return '<p>Chaîne TV indisponible.</p>'; }
		$config = self::config( $settings );
		$data = self::programme( $config );
		wp_enqueue_style( 'bsc-tv-daily-grid' );
		wp_enqueue_script( 'bsc-tv-daily-grid' );
		$title = is_scalar( $settings['title'] ?? null ) ? sanitize_text_field( $settings['title'] ) : 'La grille TV';
		$url = add_query_arg( $config, rest_url( 'bsc-tv/v1/daily-grid' ) );
		$content_id = wp_unique_id( 'bsc-daily-grid-content-' );
		$position = self::percent( 100 * ( $data['server_time'] - $data['start'] ) / max( 1, $data['end'] - $data['start'] ) );
		ob_start();
		?>
		<section class="bsc-daily-grid" data-bsc-daily-grid="<?php echo esc_url( $url ); ?>" data-grid-date="<?php echo esc_attr( $data['date'] ); ?>" data-grid-start="<?php echo esc_attr( $data['start'] ); ?>" data-grid-end="<?php echo esc_attr( $data['end'] ); ?>" data-grid-now="<?php echo esc_attr( $data['server_time'] ); ?>" data-grid-poll="<?php echo esc_attr( $data['poll_after'] ); ?>" style="--grid-now-left:<?php echo esc_attr( $position ); ?>;" aria-label="<?php echo esc_attr( $title ?: 'Programme TV du jour' ); ?>">
			<?php if ( $title ) : ?><h2 class="bsc-daily-grid__heading"><?php echo esc_html( $title ); ?></h2><?php endif; ?>
			<?php if ( 'yes' === $config['show_now'] || ( 1 === $config['days'] && 'yes' === $config['show_navigation'] ) ) : ?><div class="bsc-daily-grid__toolbar">
				<?php if ( 'yes' === $config['show_now'] ) : ?><button type="button" class="bsc-daily-grid__jump" data-grid-jump aria-controls="<?php echo esc_attr( $content_id ); ?>"><?php echo esc_html( $config['jump_label'] ?: 'Maintenant' ); ?></button><?php endif; ?>
				<?php if ( 1 === $config['days'] && 'yes' === $config['show_navigation'] ) : ?><div class="bsc-daily-grid__navigation" role="group" aria-label="Parcourir les programmes">
					<button type="button" class="bsc-daily-grid__nav-button" data-grid-direction="previous" data-grid-prev aria-controls="<?php echo esc_attr( $content_id ); ?>" aria-label="Programmes précédents" title="Programmes précédents" disabled><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 5-7 7 7 7"/></svg></button>
					<button type="button" class="bsc-daily-grid__nav-button" data-grid-direction="next" data-grid-next aria-controls="<?php echo esc_attr( $content_id ); ?>" aria-label="Programmes suivants" title="Programmes suivants"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 5 7 7-7 7"/></svg></button>
				</div><?php endif; ?>
			</div><?php endif; ?>
			<div id="<?php echo esc_attr( $content_id ); ?>" data-grid-content><?php echo $data['html']; // Escaped by daily-grid-view.php. ?></div>
			<p class="bsc-daily-grid__status" data-grid-status role="status"></p>
		</section>
		<?php
		return ob_get_clean();
	}
}
