<?php
defined( 'ABSPATH' ) || exit;

/** A request-local antenna context. Source discovery remains shared; clocks never are. */
final class BSC_TV_Stations {
	private static $current = 'main';
	private static $registry = null;
	const REGISTRY = 'bsc_tv_stations';
	const LOCK = 'bsc_tv_stations_lock';
	/** Stable IDs retain existing clocks, libraries, nonces and Elementor selections. */
	public static function registry() {
		if ( null !== self::$registry ) { return self::$registry; }
		$defaults = array(
			'main' => array( 'name' => 'Brewers Television World', 'label' => 'Chaîne 1 · BSC TV Monde', 'logo' => BSC_TV_URL . 'assets/media/station-world.png', 'url' => BSC_TV_Display::LIVE_PAGE, 'language' => 'all', 'color' => '#008c7a', 'archived' => false ),
			'fr' => array( 'name' => 'Brewers Television France', 'label' => 'Chaîne 2 · BSC TV Français', 'logo' => BSC_TV_URL . 'assets/media/station-fr.png', 'url' => BSC_TV_Display::FR_PAGE, 'language' => 'fr', 'color' => '#bd009f', 'archived' => false ),
		);
		foreach ( (array) get_option( self::REGISTRY, array() ) as $id => $row ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,31}$/D', $id ) || ! is_array( $row ) ) { continue; }
			$defaults[ $id ] = self::normalize( $row, $defaults[ $id ] ?? array() );
			// Upgrade the bundled placeholder at read time, without rewriting clocks or custom identities.
			if ( 'asia' === $id && BSC_TV_URL . 'assets/media/station-asia.svg' === $defaults[ $id ]['logo'] ) { $defaults[ $id ]['logo'] = BSC_TV_URL . 'assets/media/station-asia.png'; }
		}
		self::$registry = $defaults;
		return self::$registry;
	}
	public static function registry_changed( $option ) { if ( self::REGISTRY === $option ) { self::$registry = null; } }
	public static function normalize( $input, $old = array() ) {
		$language = is_string( $input['language'] ?? null ) ? strtolower( trim( $input['language'] ) ) : ( $old['language'] ?? 'all' );
		if ( ! preg_match( '/^(?:all|[a-z]{2,3}(?:[-_][a-z]{2})?)$/D', $language ) ) { $language = $old['language'] ?? 'all'; }
		$name = sanitize_text_field( is_scalar( $input['name'] ?? null ) ? $input['name'] : ( $old['name'] ?? '' ) );
		return array( 'name' => wp_html_excerpt( $name, 100, '' ), 'label' => $name === ( $old['name'] ?? '' ) ? ( $old['label'] ?? $name ) : $name,
			'logo' => BSC_TV_Content::url( is_scalar( $input['logo'] ?? null ) ? $input['logo'] : ( $old['logo'] ?? '' ) ),
			'url' => BSC_TV_Content::url( is_scalar( $input['url'] ?? null ) ? $input['url'] : ( $old['url'] ?? '' ) ),
			'language' => $language, 'color' => sanitize_hex_color( is_string( $input['color'] ?? null ) ? $input['color'] : ( $old['color'] ?? '' ) ) ?: '#008c7a', 'archived' => ! empty( $input['archived'] ) );
	}
	public static function choices() {
		$result = array();
		foreach ( self::registry() as $id => $row ) { if ( ! $row['archived'] ) { $result[ $id ] = $row['label']; } }
		return $result;
	}
	/** Internal mutation; HTTP entry points separately enforce administrator and nonce checks. */
	public static function manage( $operation, $id, $input = array() ) {
		$lock = BSC_TV_Content::lock( self::LOCK );
		if ( ! $lock ) { return new WP_Error( 'station_busy', 'Une modification des chaînes est en cours. Réessayez.' ); }
		try {
			wp_cache_delete( self::REGISTRY, 'options' );
			self::$registry = null;
			$rows = self::registry();
			if ( 'create' === $operation ) {
				if ( count( $rows ) >= 20 ) { return new WP_Error( 'station_limit', 'La limite est de 20 chaînes, corbeille comprise.' ); }
				if ( ! is_scalar( $input['name'] ?? null ) ) { return new WP_Error( 'station_name', 'Indiquez un nom de chaîne.' ); }
				$base = substr( sanitize_title( $input['name'] ), 0, 24 );
				$base = preg_replace( '/[^a-z0-9_-]/', '', $base );
				if ( ! $base || ! preg_match( '/^[a-z]/', $base ) ) { $base = 'tv-' . $base; }
				$id = $base; $suffix = 2;
				while ( isset( $rows[ $id ] ) ) { $id = $base . '-' . $suffix++; }
				$row = self::normalize( $input );
				$row['archived'] = false;
			} else {
				if ( ! isset( $rows[ $id ] ) ) { return new WP_Error( 'station_unknown', 'Chaîne TV inconnue.' ); }
				$row = $rows[ $id ];
				if ( 'save' === $operation ) { $row = self::normalize( $input, $row ); $row['archived'] = $rows[ $id ]['archived']; }
				elseif ( 'archive' === $operation ) {
					if ( ! $row['archived'] && count( self::choices() ) <= 1 ) { return new WP_Error( 'station_last', 'Conservez au moins une chaîne active.' ); }
					$row['archived'] = true;
				} elseif ( 'restore' === $operation ) { $row['archived'] = false; }
				else { return new WP_Error( 'station_operation', 'Opération inconnue.' ); }
			}
			if ( ! $row['name'] ) { return new WP_Error( 'station_name', 'Indiquez un nom de chaîne.' ); }
			$rows[ $id ] = $row;
			update_option( self::REGISTRY, $rows, false );
			if ( get_option( self::REGISTRY ) !== $rows ) { return new WP_Error( 'station_write', 'La modification n’a pas pu être enregistrée.' ); }
			self::invalidate_catalogues();
			do_action( 'bsc_tv_player_catalogue_changed' );
			return $id;
		} finally { BSC_TV_Content::unlock( self::LOCK, $lock ); }
	}
	public static function valid( $id ) { return is_string( $id ) && isset( self::choices()[ $id ] ); }
	public static function current() { return self::$current; }
	public static function default_id() { return array_key_first( self::choices() ) ?: 'main'; }
	public static function brand( $id ) {
		return self::registry()[ $id ] ?? array( 'name' => '', 'logo' => '', 'url' => '', 'language' => 'all', 'color' => '#008c7a', 'archived' => true );
	}
	public static function key( $key ) { return 'main' === self::$current ? $key : $key . '_station_' . self::$current; }
	public static function run( $id, $callback ) {
		if ( ! self::valid( $id ) ) { return new WP_Error( 'station_unknown', 'Chaîne TV inconnue.', array( 'status' => 400 ) ); }
		$previous = self::$current;
		self::$current = $id;
		try { return $callback(); } finally { self::$current = $previous; }
	}
	public static function any_enabled() {
		foreach ( self::choices() as $id => $label ) { if ( self::run( $id, static function () { return BSC_TV_Player::settings()['enabled']; } ) ) { return true; } }
		return false;
	}
	public static function snapshots() {
		$result = array();
		foreach ( self::choices() as $id => $label ) { $result[ $id ] = self::run( $id, static function () { return BSC_TV_Player::snapshot(); } ); }
		return $result;
	}
	public static function refresh_music() {
		foreach ( self::choices() as $id => $label ) { self::run( $id, array( 'BSC_TV_Music', 'daily' ) ); }
	}
	public static function invalidate_catalogues() {
		foreach ( self::choices() as $id => $label ) { self::run( $id, static function () { delete_transient( self::key( BSC_TV_Player::CACHE ) ); } ); }
	}
	public static function french( $language ) {
		if ( ! is_string( $language ) ) { return false; }
		$language = strtolower( remove_accents( trim( $language ) ) );
		return (bool) preg_match( '/^(fr(?:[-_][a-z]{2})?|fra|fre|francais|french)$/D', $language );
	}
	public static function source_key() { return 'bsc_tv_station_sources_' . self::$current; }
	public static function sources() { return (array) get_option( self::source_key(), array() ); }
	public static function language_matches( $language ) {
		$filter = self::brand( self::$current )['language'];
		if ( 'all' === $filter ) { return true; }
		if ( 'fr' === $filter ) { return self::french( $language ); }
		return is_string( $language ) && strtolower( strtok( str_replace( '_', '-', $language ), '-' ) ) === strtolower( strtok( str_replace( '_', '-', $filter ), '-' ) );
	}
	public static function allows_channel( $id, $data ) {
		$config = self::sources();
		return isset( $config['ids'] ) ? in_array( (int) $id, (array) $config['ids'], true ) : self::language_matches( $data['language'] ?? '' );
	}
	public static function allows_show( $data ) {
		return empty( $data['language'] ) || self::language_matches( $data['language'] );
	}
	public static function url( $kind = 'live', $id = null ) {
		$id = $id ?? self::$current;
		return admin_url( 'admin.php?page=' . self::slug( $kind, $id ) );
	}
	public static function slug( $kind, $id = null ) { $id = $id ?? self::$current; return 'bsc-tv-' . $kind . ( 'main' === $id ? '' : '-' . $id ); }
	public static function nonce( $action ) { return 'main' === self::$current ? $action : $action . ':' . self::$current; }
	public static function watch_url( $value, $station ) {
		$url = is_scalar( $value ) ? BSC_TV_Content::url( $value ) : '';
		$legacy = array( BSC_TV_Display::LIVE_PAGE, BSC_TV_Display::FR_PAGE );
		if ( $url && ! in_array( $url, $legacy, true ) ) { return $url; }
		$configured = self::run( $station, static function () { return BSC_TV_Player::settings()['watch_url']; } );
		return is_string( $configured ) && $configured && ! in_array( $configured, $legacy, true ) ? $configured : self::brand( $station )['url'];
	}
	public static function field( $action ) {
		echo '<input type="hidden" name="station" value="' . esc_attr( self::$current ) . '">';
		wp_nonce_field( self::nonce( $action ) );
	}
	public static function authorize( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Action réservée aux administrateurs.', '', array( 'response' => 403 ) ); }
		$id = wp_unslash( $_POST['station'] ?? 'main' );
		$shared = 'main' === $id && in_array( $action, array( 'bsc_tv_player_import', 'bsc_tv_player_import_key', 'bsc_tv_player_import_scope' ), true );
		if ( ! self::valid( $id ) && ! $shared ) { wp_die( 'Chaîne TV inconnue.', '', array( 'response' => 400 ) ); }
		self::$current = $id;
		check_admin_referer( self::nonce( $action ) );
	}
	public static function register() {
		foreach ( array( 'updated_option', 'added_option', 'deleted_option' ) as $hook ) { add_action( $hook, array( __CLASS__, 'registry_changed' ) ); }
		add_action( 'admin_post_bsc_tv_station_sources', array( __CLASS__, 'save_sources' ) );
		if ( is_admin() ) { require_once __DIR__ . '/stations-admin.php'; BSC_TV_Stations_Admin::register(); }
	}
	public static function banner( $kind ) {
		$id = self::$current; $color = self::brand( $id )['color'];
		echo '<div class="bsc-station-admin" style="border-left:6px solid ' . esc_attr( $color ) . ';padding:16px 20px;background:#fff;margin:16px 0"><h2 style="margin-top:0">' . esc_html( self::choices()[ $id ] ) . '</h2><p>Vous gérez la programmation, les réglages et la bibliothèque musicale de cette chaîne uniquement.</p><nav aria-label="Choisir la chaîne BSC TV">';
		foreach ( self::choices() as $target => $label ) { echo '<a class="button ' . ( $target === $id ? 'button-primary' : '' ) . '" href="' . esc_url( self::url( $kind, $target ) ) . '"' . ( $target === $id ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a> '; }
		echo '</nav><p><a href="' . esc_url( admin_url( 'admin.php?page=bsc-tv-stations' ) ) . '">Tableau de bord et gestion des chaînes</a> · <a href="' . esc_url( self::url( 'live' ) ) . '">Programmation et lecteur</a> · <a href="' . esc_url( self::url( 'music' ) ) . '">Musique et playlists</a></p><code>[bsc_tv_player station="' . esc_attr( $id ) . '"]</code> <code>[bsc_tv_day station="' . esc_attr( $id ) . '"]</code></div>';
	}
	public static function sources_form() {
		$count = 0;
		echo '<section id="bsc-station-sources"><details><summary><strong>Choisir les sources de cette chaîne</strong></summary><p>La sélection automatique suit la langue définie dans la gestion des chaînes. Une sélection manuelle remplace la liste des sources ; le filtre de langue des émissions reste appliqué.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bsc_tv_station_sources">';
		self::field( 'bsc_tv_station_sources' );
		echo '<table class="widefat striped"><thead><tr><th>Diffuser sur cette chaîne</th><th>Source</th><th>Langue déclarée</th></tr></thead><tbody>';
		foreach ( BSC_TV_Content::posts( BSC_TV_Content::CHANNEL ) as $post ) {
			$data = BSC_TV_Content::data( $post->ID ); $allowed = self::allows_channel( $post->ID, $data ); $count += (int) $allowed;
			echo '<tr><td><label><input type="checkbox" name="sources[]" value="' . esc_attr( $post->ID ) . '" ' . checked( $allowed, true, false ) . '> Diffuser cette source</label></td><td>' . esc_html( get_the_title( $post ) ) . '</td><td>' . esc_html( ( $data['language'] ?? '' ) ?: 'À renseigner / vérifier' ) . '</td></tr>';
		}
		echo '</tbody></table><p>' . esc_html( $count ) . ' source(s) sélectionnée(s). Les brouillons, restrictions d’âge et exclusions du lecteur restent respectés.</p><p><button class="button button-primary" name="operation" value="save">Enregistrer les sources</button> <button class="button" name="operation" value="auto">Revenir à la sélection automatique par langue</button></p></form></details></section>';
	}
	public static function save_sources() {
		self::authorize( 'bsc_tv_station_sources' );
		require_once __DIR__ . '/music-admin.php';
		$result = BSC_TV_Music_Admin::change( static function () {
			if ( 'auto' === ( $_POST['operation'] ?? '' ) ) { delete_option( self::source_key() ); }
			else {
				$public = array_map( 'intval', wp_list_pluck( BSC_TV_Content::posts( BSC_TV_Content::CHANNEL ), 'ID' ) );
				$ids = array_values( array_intersect( $public, array_map( 'absint', (array) ( $_POST['sources'] ?? array() ) ) ) );
				update_option( self::source_key(), array( 'ids' => $ids ), false );
			}
			self::invalidate_catalogues();
		}, true, false, true );
		set_transient( self::key( 'bsc_tv_player_notice_' . get_current_user_id() ), is_wp_error( $result ) ? $result->get_error_message() : 'Sources de la chaîne enregistrées et grille recalculée.', MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url() . '#bsc-station-sources' ); exit;
	}
}
