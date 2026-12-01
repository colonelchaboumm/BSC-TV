<?php
defined( 'ABSPATH' ) || exit;

/** Broadcast stations share discovery, while each keeps its own clock and identity. */
final class BSC_TV_Stations_Admin {
	public static function register() {
		add_action( 'admin_menu', static function () { add_submenu_page( 'bsc-tv', 'Tableau de bord des chaînes', 'Tableau de bord · Chaînes', 'manage_options', 'bsc-tv-stations', array( __CLASS__, 'page' ) ); }, 15 );
		add_action( 'admin_post_bsc_tv_station_manage', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_bsc_tv_station_transitions', array( __CLASS__, 'transitions' ) );
		add_action( 'admin_enqueue_scripts', static function ( $hook ) {
			if ( false === strpos( $hook, 'bsc-tv-stations' ) ) { return; }
			wp_enqueue_media();
			wp_enqueue_style( 'bsc-tv-stations-admin', BSC_TV_URL . 'assets/stations-admin.css', array(), BSC_TV_VERSION );
			wp_enqueue_script( 'bsc-tv-music-admin', BSC_TV_URL . 'assets/music-admin.js', array(), BSC_TV_VERSION, true );
			wp_enqueue_script( 'bsc-tv-stations-admin', BSC_TV_URL . 'assets/stations-admin.js', array(), BSC_TV_VERSION, true );
		} );
	}
	private static function finish( $result ) {
		set_transient( 'bsc_tv_stations_notice_' . get_current_user_id(), array( is_wp_error( $result ) ? $result->get_error_message() : 'Modification enregistrée.', is_wp_error( $result ) ), MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=bsc-tv-stations' ) ); exit;
	}
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Action réservée aux administrateurs.', '', array( 'response' => 403 ) ); }
		$id = sanitize_key( wp_unslash( $_POST['station'] ?? '' ) );
		check_admin_referer( 'bsc_tv_station_manage:' . $id );
		$operation = sanitize_key( $_POST['operation'] ?? '' );
		$input = (array) wp_unslash( $_POST['station_config'] ?? array() );
		// Source/language changes rebuild only this station, under its normal clock lock.
		if ( 'save' === $operation && BSC_TV_Stations::valid( $id ) ) {
			$result = BSC_TV_Stations::run( $id, static function () use ( $id, $input ) {
				require_once __DIR__ . '/music-admin.php';
				$language_changed = BSC_TV_Stations::normalize( $input, BSC_TV_Stations::brand( $id ) )['language'] !== BSC_TV_Stations::brand( $id )['language'];
				return BSC_TV_Music_Admin::change( static function () use ( $id, $input ) { return BSC_TV_Stations::manage( 'save', $id, $input ); }, $language_changed, false, $language_changed );
			} );
		} else { $result = BSC_TV_Stations::manage( $operation, $id, $input ); }
		self::finish( $result );
	}
	public static function transitions() {
		BSC_TV_Stations::authorize( 'bsc_tv_station_transitions' );
		self::finish( self::update_transitions( (array) wp_unslash( $_POST['music'] ?? array() ) ) );
	}
	public static function update_transitions( $input ) {
		require_once __DIR__ . '/music-admin.php';
		$allowed = array_flip( array( 'animations_enabled', 'bundled_animation', 'bundled_ids', 'animation_ids' ) );
		$config = BSC_TV_Music::normalize( array_replace( BSC_TV_Music::settings(), array_intersect_key( $input, $allowed ) ) );
		$result = BSC_TV_Music_Admin::change( static function () use ( $config ) { update_option( BSC_TV_Stations::key( BSC_TV_Music::SETTINGS ), $config, false ); }, true );
		return $result;
	}
	/** No platform API request: the dashboard reads the same local clocks as the widgets. */
	public static function overview( $id ) {
		return BSC_TV_Stations::run( $id, static function () {
			$settings = BSC_TV_Player::settings();
			$snapshot = BSC_TV_Player::snapshot();
			$state = (array) get_option( BSC_TV_Stations::key( BSC_TV_Player::STATE ), array() );
			$statistics = BSC_TV_Player::statistics();
			$clips = BSC_TV_Music::clips();
			$ready = count( array_filter( $clips, static function ( $clip ) { return BSC_TV_Music::approved( $clip ) && BSC_TV_Music::in_selection( $clip ); } ) );
			return array( 'settings' => $settings, 'snapshot' => $snapshot, 'slots' => count( $state['plan'] ?? array() ), 'sources' => $statistics['sources'], 'replays' => $statistics['replays'], 'shorts' => $statistics['shorts'], 'ready' => $ready, 'clips' => count( $clips ), 'music' => BSC_TV_Music::settings() );
		} );
	}
	private static function input( $key, $label, $value, $type = 'text' ) {
		echo '<label class="bsc-stations-field"><span>' . esc_html( $label ) . '</span><input type="' . esc_attr( $type ) . '" name="station_config[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '"' . ( 'name' === $key ? ' required maxlength="100"' : '' ) . '></label>';
	}
	private static function form( $id, $row ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bsc-stations-form"><input type="hidden" name="action" value="bsc_tv_station_manage"><input type="hidden" name="station" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'bsc_tv_station_manage:' . $id );
		self::input( 'name', 'Nom de la chaîne', $row['name'] ?? '' );
		self::input( 'url', 'Page du lecteur sur le site', $row['url'] ?? '', 'url' );
		echo '<div data-station-logo>';
		self::input( 'logo', 'URL du logo', $row['logo'] ?? '', 'url' );
		echo '<button type="button" class="button" data-station-logo-choose>Choisir dans la médiathèque</button></div>';
		self::input( 'color', 'Couleur de repère dans l’administration', $row['color'] ?? '#008c7a', 'color' );
		self::input( 'language', 'Langue des programmes : all, fr, en, de…', $row['language'] ?? 'all' );
		echo '<p class="description">« all » accepte toutes les langues. Le code langue filtre les sources automatiques et les émissions dont la langue est connue. Les sources peuvent aussi être choisies dans la programmation.</p><button class="button button-primary" name="operation" value="' . ( $id ? 'save' : 'create' ) . '">' . ( $id ? 'Enregistrer la chaîne' : 'Créer la chaîne' ) . '</button></form>';
	}
	public static function animation_fields( $config ) {
		echo '<input type="hidden" name="music[animations_enabled]" value="0"><label><input type="checkbox" name="music[animations_enabled]" value="1" ' . checked( $config['animations_enabled'], true, false ) . '> Activer les transitions vidéo BSC pour cette chaîne</label><br><input type="hidden" name="music[bundled_animation]" value="0"><label><input type="checkbox" name="music[bundled_animation]" value="1" ' . checked( $config['bundled_animation'], true, false ) . '> Utiliser les animations fournies cochées ci-dessous</label><input type="hidden" name="music[bundled_ids][]" value="">';
		foreach ( BSC_TV_Music::animations( array( 'bundled_animation' => true ) ) as $asset ) {
			echo '<label class="bsc-stations-animation"><input type="checkbox" name="music[bundled_ids][]" value="' . esc_attr( $asset['id'] ) . '" ' . checked( in_array( $asset['id'], $config['bundled_ids'], true ), true, false ) . '> ' . esc_html( $asset['name'] ) . '</label>';
		}
		echo '<div data-music-animations><p>Animations personnalisées · vidéos de la médiathèque, jusqu’à 120 secondes.</p><input type="hidden" name="music[animation_ids][]" value="0"><ul data-animation-list>';
		foreach ( $config['animation_ids'] as $animation_id ) {
			$asset = BSC_TV_Music::animation_asset( $animation_id );
			echo '<li data-animation-item data-id="' . esc_attr( $animation_id ) . '"><input type="hidden" name="music[animation_ids][]" value="' . esc_attr( $animation_id ) . '"><span>' . esc_html( get_the_title( $animation_id ) . ( $asset ? ' · ' . $asset['duration'] . ' s' : ' · indisponible' ) ) . '</span> <button type="button" class="button" data-animation-remove>Retirer</button></li>';
		}
		echo '</ul><button type="button" class="button" data-animation-add>Ajouter des animations</button><p data-animation-status role="status"></p></div>';
		if ( $config['entry_video'] || $config['exit_video'] ) { echo '<p>Un remplacement fixe d’entrée ou de sortie est configuré : il reste prioritaire lorsque les transitions sont activées. Modifiez-le dans Musique → Identité visuelle.</p>'; }
	}
	private static function operation( $id, $operation, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bsc_tv_station_manage"><input type="hidden" name="station" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'bsc_tv_station_manage:' . $id );
		echo '<button class="button" name="operation" value="' . esc_attr( $operation ) . '">' . esc_html( $label ) . '</button></form>';
	}
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Action réservée aux administrateurs.', '', array( 'response' => 403 ) ); }
		echo '<div class="wrap bsc-stations-dashboard"><h1>BSC TV · Tableau de bord des chaînes</h1><p>Une programmation, un lecteur, une bibliothèque musicale et des transitions indépendants pour chaque chaîne. L’import des sources reste commun, une fois par jour.</p>';
		BSC_TV_Asia::notice();
		$notice = get_transient( 'bsc_tv_stations_notice_' . get_current_user_id() );
		if ( $notice ) { delete_transient( 'bsc_tv_stations_notice_' . get_current_user_id() ); echo '<div class="notice ' . ( $notice[1] ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( $notice[0] ) . '</p></div>'; }
		$report = (array) get_option( BSC_TV_Player_Daily::REPORT, array() );
		echo '<section class="bsc-stations-global"><h2>Import et maintenance communs</h2><p>Exécution : <strong>' . esc_html( BSC_TV_Server::enabled() ? 'Infomaniak · mode serveur' : 'Mode WordPress' ) . '</strong> · Historique : ' . esc_html( 'all' === BSC_TV_Player_Import::scope() ? 'complet avec reprise' : 'période récente' ) . '</p><p>Dernier bilan : ' . esc_html( $report['status'] ?? 'pas encore exécuté' ) . ( ! empty( $report['started_at'] ) ? ' · ' . esc_html( wp_date( 'd/m/Y H:i', $report['started_at'] ) ) : '' ) . '</p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=bsc-tv-imports' ) ) . '">Tâches Infomaniak et bilans détaillés</a></section><div class="bsc-stations-cards">';
		foreach ( BSC_TV_Stations::choices() as $id => $label ) {
			$row = BSC_TV_Stations::brand( $id ); $data = self::overview( $id );
			echo '<article class="bsc-stations-card" style="--station-color:' . esc_attr( $row['color'] ) . '"><header>';
			if ( $row['logo'] ) { echo '<img src="' . esc_url( $row['logo'] ) . '" alt="" loading="lazy">'; }
			echo '<div><h2>' . esc_html( $row['name'] ) . '</h2><code>' . esc_html( $id ) . '</code><p>' . esc_html( $data['settings']['enabled'] ? 'Lecteur activé' : 'Lecteur désactivé' ) . '</p></div></header><p class="bsc-stations-onair"><strong>En cours : </strong>' . esc_html( $data['snapshot']['current']['title'] ?? 'Aucun programme à l’antenne' ) . '</p><ul class="bsc-stations-stats"><li>' . esc_html( $data['sources'] ) . ' sources</li><li>' . esc_html( $data['replays'] ) . ' replays éligibles</li><li>' . esc_html( $data['shorts'] ) . ' formats ≤ 3 min</li><li>' . esc_html( $data['slots'] ) . ' créneaux préparés</li><li>' . esc_html( $data['ready'] . ' / ' . $data['clips'] ) . ' clips prêts</li></ul><nav aria-label="' . esc_attr( 'Gérer ' . $row['name'] ) . '">';
			foreach ( array( 'Programmation · 3 jours' => BSC_TV_Stations::url( 'live', $id ) . '#bsc-player-grid', 'Lecteur et réglages' => BSC_TV_Stations::url( 'live', $id ) . '#bsc-tv-player-settings', 'Sources' => BSC_TV_Stations::url( 'live', $id ) . '#bsc-station-sources', 'Musique et playlists' => BSC_TV_Stations::url( 'music', $id ) ) as $name => $url ) { echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a> '; }
			echo '</nav><details><summary>Identité et langue de la chaîne</summary>'; self::form( $id, $row ); echo '</details><details><summary>Transitions et animations BSC</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bsc_tv_station_transitions">';
			BSC_TV_Stations::run( $id, static function () { BSC_TV_Stations::field( 'bsc_tv_station_transitions' ); } );
			self::animation_fields( $data['music'] );
			echo '<p><button class="button button-primary">Enregistrer les transitions</button></p><p>Le programme en cours termine normalement. Les futures transitions sont recalculées avec leur durée complète.</p></form></details><p><code>[bsc_tv_player station="' . esc_attr( $id ) . '"]</code></p><details><summary>Retirer cette chaîne</summary><p>La corbeille retire cette chaîne des widgets, menus et tâches automatiques. Sa programmation, ses clips et ses réglages sont conservés pour une restauration.</p>';
			self::operation( $id, 'archive', 'Mettre la chaîne à la corbeille' ); echo '</details></article>';
		}
		echo '</div><section class="bsc-stations-global"><h2>Créer une chaîne TV</h2><p>La nouvelle chaîne démarre désactivée, avec une bibliothèque musicale vide. Ajoutez son widget à une page puis configurez ses sources et activez son lecteur.</p>'; self::form( '', array() ); echo '</section><section class="bsc-stations-global"><h2>Corbeille des chaînes</h2>';
		$count = 0; foreach ( BSC_TV_Stations::registry() as $id => $row ) { if ( ! $row['archived'] ) { continue; } ++$count; echo '<p><strong>' . esc_html( $row['name'] ) . '</strong> · <code>' . esc_html( $id ) . '</code></p>'; self::operation( $id, 'restore', 'Restaurer la chaîne' ); }
		if ( ! $count ) { echo '<p>Aucune chaîne dans la corbeille.</p>'; }
		echo '</section></div>';
	}
}
