<?php
defined( 'ABSPATH' ) || exit;

/** Local, resumable starter selection. Collection stays in the shared daily hosting job. */
final class BSC_TV_Asia {
	const REPORT = 'bsc_tv_asia_setup';
	const LOCK = 'bsc_tv_asia_setup_lock';
	const VERSION = 1;
	const ID = 'asia';

	public static function register() {
		// Run before the station menus are built, including on an ordinary plugin update.
		add_action( 'admin_menu', array( __CLASS__, 'ensure' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'ensure' ) );
	}
	public static function manifest() { return json_decode( file_get_contents( BSC_TV_DIR . 'data/asia.json' ), true ); }
	private static function key( $base ) { return $base . '_station_' . self::ID; }
	private static function failure( $report, $message ) {
		$report['status'] = 'partial'; $report['error'] = $message;
		update_option( self::REPORT, $report, false );
		return new WP_Error( 'asia_setup', $message );
	}
	public static function ensure() {
		if ( ! current_user_can( 'manage_options' ) ) { return new WP_Error( 'asia_permission', 'Action réservée aux administrateurs.' ); }
		$report = (array) get_option( self::REPORT, array() );
		if ( self::VERSION === ( $report['version'] ?? 0 ) ) { return $report; }
		$lock = BSC_TV_Content::lock( self::LOCK );
		if ( ! $lock ) { return new WP_Error( 'asia_busy', 'La préparation de la chaîne Asie est en cours.' ); }
		try {
			$report = (array) get_option( self::REPORT, array() );
			if ( self::VERSION === ( $report['version'] ?? 0 ) ) { return $report; }
			$manifest = self::manifest();
			if ( empty( $manifest['channels'] ) || empty( $manifest['music'] ) ) { return self::failure( $report, 'La sélection Asie est indisponible.' ); }
			$registry_lock = BSC_TV_Content::lock( BSC_TV_Stations::LOCK );
			if ( ! $registry_lock ) { return self::failure( $report, 'Une modification des chaînes est en cours. La préparation reprendra à la prochaine visite de l’administration.' ); }
			try {
				BSC_TV_Stations::registry_changed( BSC_TV_Stations::REGISTRY );
				$rows = BSC_TV_Stations::registry();
				// An existing custom or archived station belongs to its editor; never repurpose it.
				if ( isset( $rows[ self::ID ] ) && ( empty( $report['owned'] ) || $rows[ self::ID ]['archived'] ) ) {
					$report = array( 'version' => self::VERSION, 'status' => 'existing', 'at' => time() );
					update_option( self::REPORT, $report, false ); return $report;
				}
				if ( ! isset( $rows[ self::ID ] ) ) {
					if ( count( $rows ) >= 20 ) { return self::failure( $report, 'La limite de 20 chaînes est atteinte. Libérez un emplacement pour préparer Asie.' ); }
					// An explicit empty list prevents a temporary fallback to the World catalogue.
					add_option( 'bsc_tv_station_sources_asia', array( 'ids' => array() ), '', false );
					add_option( self::key( BSC_TV_Player::SETTINGS ), array( 'enabled' => true, 'recent' => 'rotation', 'repeat_hours' => 6, 'max_channel_streak' => 2, 'short_programmes' => 'mixed', 'live_priority' => true, 'watch_url' => BSC_TV_Display::LIVE_PAGE . '?bsc_tv_channel=asia' ), '', false );
					$bands = array();
					foreach ( array( 'morning' => array( 'BSC Asia · Y2K Morning', '06:00', '10:00' ), 'day' => array( 'BSC Asia · Asian & World 2000s', '10:00', '18:00' ), 'evening' => array( 'BSC Asia · Y2K Hits', '18:00', '00:00' ), 'night' => array( 'BSC Asia · Y2K Night', '00:00', '06:00' ) ) as $id => $band ) {
						$bands[ $id ] = array( 'name' => $band[0], 'start' => $band[1], 'end' => $band[2], 'category' => $id, 'enabled' => true );
					}
					add_option( self::key( BSC_TV_Music::SETTINGS ), array( 'enabled' => true, 'flexible' => true, 'threshold' => 40, 'year_min' => 2000, 'year_max' => 2009, 'region_filter' => 'asia_world', 'bands' => $bands ), '', false );
					$report['owned'] = true; $report['status'] = 'installing';
					update_option( self::REPORT, $report, false );
					$rows[ self::ID ] = array( 'name' => 'Brewers Television Asia', 'label' => 'Chaîne Asie · BSC TV', 'logo' => BSC_TV_URL . 'assets/media/station-asia.png', 'url' => BSC_TV_Display::LIVE_PAGE . '?bsc_tv_channel=asia', 'language' => 'all', 'color' => '#d94136', 'archived' => false );
					update_option( BSC_TV_Stations::REGISTRY, $rows, false );
					if ( ! BSC_TV_Stations::valid( self::ID ) ) { return self::failure( $report, 'La chaîne Asie n’a pas pu être enregistrée.' ); }
				}
			} finally { BSC_TV_Content::unlock( BSC_TV_Stations::LOCK, $registry_lock ); }
			require_once __DIR__ . '/admin.php';
			$index = self::channel_index(); $ids = array(); $held = array();
			foreach ( $manifest['channels'] as $row ) {
				$matches = array();
				foreach ( array_merge( array( $row['url'] ), $row['aliases'] ) as $url ) { $matches = array_merge( $matches, $index[ BSC_TV_Content::channel_identity( 'youtube', $url ) ] ?? array() ); }
				$matches = array_unique( $matches );
				if ( ! $matches ) {
					$row += array( 'platform' => 'youtube', 'notes' => 'Sélection Asie vérifiée le ' . $manifest['checked_at'] . '. Source vidéo ; prochains directs à confirmer par la plateforme.', 'keywords' => 'craft beer, bière artisanale, Asie' );
					$file = fopen( 'php://temp', 'w+b' );
					$fields = array( 'name', 'url', 'platform', 'country', 'language', 'source', 'activity', 'notes', 'keywords' );
					fputcsv( $file, $fields, ',', '"', '' ); fputcsv( $file, array_map( static function ( $field ) use ( $row ) { return $row[ $field ]; }, $fields ), ',', '"', '' ); rewind( $file );
					$result = BSC_TV_Admin::import_csv( stream_get_contents( $file ), 'channels', true ); fclose( $file );
					if ( is_wp_error( $result ) || ! empty( $result['invalid'] ) ) { return self::failure( $report, 'Une source asiatique n’a pas pu être préparée : ' . $row['name'] ); }
					$index = self::channel_index();
					$matches = $index[ BSC_TV_Content::channel_identity( 'youtube', $row['url'] ) ] ?? array();
					if ( ! $matches ) { return self::failure( $report, 'Une source asiatique n’a pas pu être enregistrée : ' . $row['name'] ); }
				}
				foreach ( $matches as $id ) { if ( BSC_TV_Content::public_channel( $id ) ) { $ids[] = (int) $id; } else { $held[] = $row['name']; } }
			}
			$ids = array_values( array_unique( $ids ) );
			$selection = (array) get_option( 'bsc_tv_station_sources_asia', array() );
			if ( ( $selection['ids'] ?? null ) === ( $report['source_ids'] ?? array() ) ) { update_option( 'bsc_tv_station_sources_asia', array( 'ids' => $ids ), false ); }
			$report['source_ids'] = $ids; $report['held_sources'] = array_values( array_unique( $held ) );
			update_option( self::REPORT, $report, false );
			$music = self::seed_music( $manifest['music'] );
			if ( is_wp_error( $music ) ) { return self::failure( $report, $music->get_error_message() ); }
			$report += array( 'copied_music' => $music['copied'] );
			$report['music_references'] = count( $manifest['music'] ); $report['checked_at'] = $manifest['checked_at'];
			$report['version'] = self::VERSION; $report['status'] = 'ready'; $report['at'] = time(); unset( $report['error'] );
			update_option( self::REPORT, $report, false );
			BSC_TV_Stations::run( self::ID, static function () { BSC_TV_Music::invalidate(); delete_transient( BSC_TV_Stations::key( BSC_TV_Player::CACHE ) ); } );
			return $report;
		} finally { BSC_TV_Content::unlock( self::LOCK, $lock ); }
	}
	private static function channel_index() {
		$index = array();
		// Identity lookup includes protected sources; public eligibility is checked separately.
		foreach ( get_posts( array( 'post_type' => BSC_TV_Content::CHANNEL, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', BSC_TV_Content::ARCHIVED ), 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'update_post_term_cache' => false ) ) as $post ) {
			$data = BSC_TV_Content::data( $post->ID );
			if ( 'youtube' !== ( $data['platform'] ?? '' ) || empty( $data['url'] ) ) { continue; }
			$index[ BSC_TV_Content::channel_identity( 'youtube', $data['url'] ) ][] = $post->ID;
		}
		return $index;
	}
	private static function seed_music( $seeds ) {
		$existing = array(); $copied = 0;
		// Include trash and inactive records: editorial removal must survive a resumed install.
		foreach ( get_posts( array( 'post_type' => BSC_TV_Music::POST, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'trash' ), 'posts_per_page' => 1000, 'meta_query' => array( array( 'key' => BSC_TV_Music::META, 'value' => 's:7:"station";s:4:"asia";', 'compare' => 'LIKE' ) ) ) ) as $post ) {
			$clip = (array) get_post_meta( $post->ID, BSC_TV_Music::META, true ); $existing[ $clip['youtube_id'] ?? '' ] = true; $copied += (int) ! empty( $clip['asia_origin'] );
		}
		$references = array_column( $seeds, null, 'youtube_id' );
		foreach ( BSC_TV_Stations::choices() as $station => $label ) {
			if ( self::ID === $station || $copied >= 100 ) { continue; }
			foreach ( BSC_TV_Stations::run( $station, array( 'BSC_TV_Music', 'clips' ) ) as $id => $clip ) {
				$year = (int) ( $clip['year'] ?? 0 ); $video = $clip['youtube_id'] ?? '';
				if ( $copied >= 100 || isset( $existing[ $video ] ) || ! BSC_TV_Music::approved( $clip ) || $year < 2000 || $year > 2009 ) { continue; }
				unset( $clip['id'] );
				$clip['station'] = self::ID; $clip['asia_origin'] = $station . ':' . $id; $clip['asia_original_region'] = $clip['region'] ?? 'other';
				$clip['region'] = $references[ $video ]['region'] ?? ( 'asia' === ( $clip['region'] ?? '' ) ? 'asia' : 'world' );
				$result = self::insert_clip( $clip ); if ( is_wp_error( $result ) ) { return $result; }
				$existing[ $video ] = true; ++$copied;
			}
		}
		foreach ( $seeds as $clip ) {
			if ( isset( $existing[ $clip['youtube_id'] ] ) ) { continue; }
			$clip += array( 'station' => self::ID, 'url' => 'https://www.youtube.com/watch?v=' . $clip['youtube_id'], 'categories' => array( 'morning', 'day', 'evening', 'night' ), 'duration' => 0, 'image' => '', 'active' => false, 'official' => true, 'rights' => 'pending', 'rights_note' => '', 'availability' => 'unchecked', 'checked_at' => 0 );
			$result = self::insert_clip( $clip ); if ( is_wp_error( $result ) ) { return $result; }
		}
		return array( 'copied' => $copied );
	}
	private static function insert_clip( $clip ) {
		$id = wp_insert_post( array( 'post_type' => BSC_TV_Music::POST, 'post_status' => 'publish', 'post_title' => wp_slash( $clip['artist'] . ' — ' . $clip['title'] ), 'meta_input' => array( BSC_TV_Music::META => wp_slash( $clip ) ) ), true );
		return $id && ! is_wp_error( $id ) ? $id : new WP_Error( 'asia_music', 'Un clip de la sélection Asie n’a pas pu être enregistré.' );
	}
	public static function notice() {
		$report = (array) get_option( self::REPORT, array() );
		if ( ! $report ) { return; }
		if ( ! empty( $report['error'] ) ) { echo '<div class="notice notice-warning"><p>' . esc_html( $report['error'] ) . '</p></div>'; return; }
		if ( 'ready' !== ( $report['status'] ?? '' ) || ! BSC_TV_Stations::valid( self::ID ) ) { return; }
		echo '<section class="bsc-stations-global"><h2>Chaîne Asie · Sélection de départ</h2><p>' . esc_html( count( $report['source_ids'] ?? array() ) ) . ' sources vidéo sélectionnées · ' . esc_html( $report['music_references'] ?? 0 ) . ' références musicales Asie + international, années 2000–2009. Les émissions et les métadonnées des clips seront récupérées au prochain import quotidien commun. Les nouveaux clips restent à valider dans la bibliothèque Asie.</p>';
		if ( ! empty( $report['held_sources'] ) ) { echo '<p>Sources déjà retirées ou en brouillon, conservées en l’état : ' . esc_html( implode( ', ', $report['held_sources'] ) ) . '.</p>'; }
		echo '<a class="button" href="' . esc_url( BSC_TV_Stations::url( 'live', self::ID ) . '#bsc-station-sources' ) . '">Sources et programmation Asie</a> <a class="button" href="' . esc_url( BSC_TV_Stations::url( 'music', self::ID ) ) . '">Musique Asie · années 2000</a></section>';
	}
}
