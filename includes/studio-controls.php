<?php
defined( 'ABSPATH' ) || exit;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;

/** Independent appearance controls, adapted from the existing widgets in 1.32.0.
 * Separate prefixed IDs let the composite expose every player/list setting.
 * Existing widget classes and saved settings are not modified.
 */
trait BSC_TV_Studio_Controls {
	private function size( $name, $label, $variable, $min, $max, $default = null, $condition = array() ) {
		$args = array( 'label' => $label, 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => $min, 'max' => $max ) ), 'selectors' => array( '{{WRAPPER}} .bsc-player' => $variable . ': {{SIZE}}{{UNIT}};' ) );
		if ( $condition ) {
			$args['condition'] = $condition;
		}
		if ( null !== $default ) {
			$args['default'] = array( 'size' => $default, 'unit' => 'px' );
		}
		$this->studio_responsive( $name, $args );
	}

	private function bsc_dimensions( $name, $label, $selector, $property, $units = array( 'px', 'em', '%' ) ) {
		$this->studio_responsive( $name, array( 'label' => $label, 'type' => \Elementor\Controls_Manager::DIMENSIONS, 'size_units' => $units, 'selectors' => array( $selector => $property . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
	}

	private function bsc_color( $name, $label, $selector, $property ) {
		$this->studio_control( $name, array( 'label' => $label, 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => array( $selector => $property . ': {{VALUE}};' ) ) );
	}

	private function bsc_button_style( $name, $label, $selector, $variable, $icons = false, $disabled = true ) {
		$this->studio_section( $name . '_style', array( 'label' => $label, 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		$this->studio_tabs( $name . '_states' );
		$states = array( 'normal' => 'Normal', 'hover' => 'Survol et focus', 'active' => 'Actif' );
		if ( $disabled ) { $states['disabled'] = 'Désactivé / chargement'; }
		foreach ( $states as $state => $state_label ) {
			$this->studio_tab( $name . '_' . $state . '_tab', array( 'label' => $state_label ) );
			$suffix = 'normal' === $state ? '' : '-' . $state;
			$this->bsc_color( $name . '_' . $state . '_color', $icons ? 'Couleur de l’icône' : 'Couleur du texte', $selector, $variable . $suffix . '-color' );
			$this->bsc_color( $name . '_' . $state . '_background', 'Couleur du fond', $selector, $variable . $suffix . '-background' );
			if ( 'normal' === $state ) {
				$this->studio_group( \Elementor\Group_Control_Border::get_type(), array( 'name' => $name . '_border', 'selector' => $selector ) );
				$this->studio_group( \Elementor\Group_Control_Box_Shadow::get_type(), array( 'name' => $name . '_shadow', 'selector' => $selector ) );
			} else {
				$pseudo = array( 'hover' => ':is(:hover, :focus-visible)', 'active' => ':is(:active, [aria-pressed="true"])', 'disabled' => ':disabled' );
				$this->bsc_color( $name . '_' . $state . '_border', 'Couleur du contour', $selector . $pseudo[ $state ], 'border-color' );
			}
			if ( 'disabled' === $state ) {
				$this->studio_control( $name . '_disabled_opacity', array( 'label' => 'Opacité', 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 1, 'step' => .05 ) ), 'selectors' => array( $selector . ':disabled' => 'opacity: {{SIZE}};' ) ) );
			}
			$this->end_controls_tab();
		}
		$this->end_controls_tabs();
		$this->bsc_dimensions( $name . '_padding', 'Marges intérieures', $selector, 'padding' );
		$this->bsc_dimensions( $name . '_radius', 'Arrondis', $selector, 'border-radius', array( 'px', '%' ) );
		$this->bsc_color( $name . '_focus_color', 'Repère du focus clavier', $selector . ':focus-visible', 'outline-color' );
		if ( $icons ) {
			foreach ( array( 'size' => array( 'Taille du bouton', 24, 120 ), 'icon_size' => array( 'Taille de l’icône', 10, 64 ) ) as $key => $args ) {
				$this->studio_responsive( $name . '_' . $key, array( 'label' => $args[0], 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => $args[1], 'max' => $args[2] ) ), 'selectors' => array( $selector => '--bsc-player-control-' . str_replace( '_', '-', $key ) . ': {{SIZE}}{{UNIT}};' ) ) );
			}
		}
		$this->end_controls_section();
	}
	private function bsc_caption_styles( $root ) {
		$this->studio_section( 'player_captions_style', array( 'label' => 'Langues des sous-titres', 'tab' => \Elementor\Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'color' => 'Texte du choix de langue', 'label-color' => 'Libellé Sous-titres', 'background' => 'Fond', 'border' => 'Contour' ) as $key => $label ) { $this->bsc_color( 'caption_' . str_replace( '-', '_', $key ), $label, $root . ' .bsc-player__caption-languages', '--bsc-caption-' . $key ); }
		foreach ( array( 'width' => array( 'Largeur du choix de langue', 100, 500 ), 'radius' => array( 'Arrondis', 0, 40 ) ) as $key => $value ) { $this->studio_responsive( 'caption_' . $key, array( 'label' => $value[0], 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => $value[1], 'max' => $value[2] ) ), 'selectors' => array( $root . ' .bsc-player__caption-languages' => '--bsc-caption-' . $key . ': {{SIZE}}{{UNIT}};' ) ) ); }
		$this->studio_group( \Elementor\Group_Control_Typography::get_type(), array( 'name' => 'caption_typography', 'label' => 'Typographie', 'selector' => $root . ' .bsc-player__caption-languages' ) );
		$this->end_controls_section();
	}
	private function studio_player_controls() {
		$root = '{{WRAPPER}} .bsc-player';
		$this->studio_section( 'player_content', array( 'label' => 'BSC TV 24/7' ) );
		$this->studio_control( 'station', array( 'label' => 'Chaîne TV à diffuser', 'type' => Controls_Manager::SELECT, 'default' => 'main', 'options' => BSC_TV_Stations::choices(), 'description' => 'Chaque chaîne possède sa programmation, sa musique et son horloge indépendantes.' ) );
		$this->studio_control( 'title', array( 'label' => 'Titre du widget', 'type' => Controls_Manager::TEXT, 'default' => 'BSC TV · Live 24/7' ) );
		$this->studio_control( 'logo', array( 'label' => 'Logo fixe BSC TV', 'type' => Controls_Manager::MEDIA ) );
		foreach ( array( 'logo' => 'Logo BSC TV', 'avatar' => 'Avatar BSC BDD', 'poster' => 'Image de l’émission avant lecture', 'creator' => 'Nom du créateur', 'profile' => 'Lien vers sa fiche BSC BDD', 'title' => 'Titre de l’émission', 'next' => 'Programme suivant', 'progress' => 'Progression', 'times' => 'Horaires', 'on_air' => 'Badge ON AIR', 'live' => 'Badge LIVE', 'new' => 'Badge NOUVEAUTÉ', 'premiere' => 'Badge PREMIÈRE', 'replay' => 'Badge REDIFFUSION' ) as $key => $label ) {
			$this->studio_control( 'show_' . $key, array( 'label' => $label, 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		}
		$this->studio_control( 'show_publication', array( 'label' => 'Date de parution à côté de REDIFFUSION', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'condition' => array( 'show_replay' => 'yes' ) ) );
		$this->studio_control( 'start_mode', array( 'label' => 'Démarrage de la vidéo', 'type' => Controls_Manager::SELECT, 'options' => array( 'auto' => 'Automatique quand le lecteur est visible', 'click' => 'Après un clic sur Lecture' ), 'default' => 'auto', 'description' => 'Le navigateur peut demander un clic pour autoriser la lecture avec le son.' ) );
		$this->studio_control( 'muted', array( 'label' => 'Démarrer sans son', 'description' => 'Désactivé par défaut : le son est actif. Un clic peut être nécessaire pour autoriser la lecture.', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '' ) );
		$this->studio_control( 'player_help', array( 'type' => Controls_Manager::RAW_HTML, 'raw' => 'La programmation se règle dans BSC TV → Le live et les autorisations dans les fiches des chaînes et émissions. Les logos et métadonnées restent hors du lecteur officiel. L’icône Lecture permet de démarrer si le navigateur bloque la lecture automatique.', 'content_classes' => 'elementor-panel-alert elementor-panel-alert-info' ) );
		$this->studio_control( 'show_captions', array( 'label' => 'Bouton CC et langues YouTube', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->studio_control( 'captions_default', array( 'label' => 'Activer les sous-titres au démarrage', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '', 'condition' => array( 'show_captions' => 'yes' ) ) );
		$this->studio_control( 'captions_language', array( 'label' => 'Langue de sous-titres souhaitée', 'type' => Controls_Manager::TEXT, 'default' => 'auto', 'condition' => array( 'show_captions' => 'yes' ), 'description' => 'auto : langue d’origine. Exemples : fr, en, de, es, pt-BR. Le visiteur choisit parmi les pistes et traductions réellement proposées par YouTube.' ) );
		$this->end_controls_section();

		$this->studio_section( 'player_transition', array( 'label' => 'Animation entre les programmes' ) );
		$this->studio_control( 'transition_enabled', array( 'label' => 'Afficher l’animation pendant le chargement', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->studio_control( 'transition_mode', array( 'label' => 'Animations de lancement', 'type' => Controls_Manager::SELECT, 'default' => 'library', 'options' => array( 'library' => 'Bibliothèque BSC · tirage aléatoire', 'custom' => 'Une vidéo fixe personnalisée' ), 'condition' => array( 'transition_enabled' => 'yes' ), 'description' => 'Lune et Manège remplacent l’ancienne animation unique. Ajoutez les futures animations dans Musique → Identité visuelle de la chaîne choisie. Elles sont disponibles même si les interludes musicaux sont désactivés.' ) );
		$this->studio_control( 'transition_video', array( 'label' => 'Animation fixe personnalisée', 'type' => Controls_Manager::MEDIA, 'media_types' => array( 'video' ), 'condition' => array( 'transition_enabled' => 'yes', 'transition_mode' => 'custom' ), 'description' => 'Utilisée uniquement en mode vidéo fixe. Sans vidéo valide, reprend la bibliothèque BSC. Lecture en boucle sans son jusqu’au démarrage du programme.' ) );
		$this->studio_control( 'transition_timeout', array( 'label' => 'Attente maximale avant de montrer le lecteur (secondes)', 'type' => Controls_Manager::NUMBER, 'min' => 5, 'max' => 60, 'default' => 20, 'condition' => array( 'transition_enabled' => 'yes' ), 'description' => 'L’animation s’efface aussi immédiatement en cas de lecture bloquée ou d’erreur.' ) );
		$this->end_controls_section();

		$this->studio_section( 'player_music', array( 'label' => 'Interludes musicaux' ) );
		$this->studio_control( 'show_music', array( 'label' => 'Afficher le badge MUSIC BREAK', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->studio_control( 'show_music_meta', array( 'label' => 'Afficher le titre et l’artiste du clip', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->studio_control( 'music_help', array( 'type' => Controls_Manager::RAW_HTML, 'raw' => 'Activation, validation des clips, horaires et identité se règlent dans BSC TV → Music Interludes. Le même lecteur et la même antenne sont conservés.' ) );
		$this->end_controls_section();
		$this->studio_section( 'player_music_style', array( 'label' => 'Style des interludes musicaux', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'background' => 'Fond des transitions', 'color' => 'Texte des transitions', 'badge' => 'Badge MUSIC BREAK' ) as $key => $label ) { $this->studio_control( 'music_' . $key, array( 'label' => $label, 'type' => Controls_Manager::COLOR, 'selectors' => array( $root => '--bsc-player-music-' . $key . ': {{VALUE}};' ) ) ); }
		$this->size( 'music_logo_size', 'Taille du logo de transition', '--bsc-player-music-logo-size', 40, 400 );
		$this->studio_group( Group_Control_Typography::get_type(), array( 'name' => 'music_text_typography', 'label' => 'Texte des transitions', 'selector' => $root . ' [data-music-text]' ) );
		$this->end_controls_section();

		$this->studio_section( 'player_style', array( 'label' => 'Lecteur et habillage', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->studio_responsive( 'ratio', array( 'label' => 'Format du lecteur', 'type' => Controls_Manager::SELECT, 'options' => array( '16 / 9' => '16:9', '4 / 3' => '4:3', '21 / 9' => '21:9' ), 'default' => '16 / 9', 'selectors' => array( $root => '--bsc-player-ratio: {{VALUE}};' ) ) );
		$this->studio_control( 'poster_fit', array( 'label' => 'Cadrage de l’image avant lecture', 'type' => Controls_Manager::SELECT, 'options' => array( 'cover' => 'Remplir l’écran', 'contain' => 'Afficher l’image entière' ), 'default' => 'contain', 'condition' => array( 'show_poster' => 'yes' ), 'selectors' => array( $root => '--bsc-player-poster-fit: {{VALUE}};' ) ) );
		$this->studio_control( 'transition_fit', array( 'label' => 'Cadrage de l’animation', 'type' => Controls_Manager::SELECT, 'options' => array( 'contain' => 'Afficher toute l’animation', 'cover' => 'Remplir l’écran' ), 'default' => 'contain', 'condition' => array( 'transition_enabled' => 'yes' ), 'selectors' => array( $root => '--bsc-player-transition-fit: {{VALUE}};' ) ) );
		$this->size( 'gap', 'Espacements', '--bsc-player-gap', 0, 48 );
		$this->size( 'radius', 'Arrondi du conteneur', '--bsc-player-radius', 0, 48 );
		foreach ( array( 'surface' => 'Fond du widget', 'ink' => 'Titres et créateur', 'muted' => 'Horaires et messages', 'accent' => 'Commandes, liens et progression', 'live' => 'Badge et point LIVE' ) as $key => $label ) {
			$this->studio_control( 'color_' . $key, array( 'label' => $label, 'type' => Controls_Manager::COLOR, 'selectors' => array( $root => '--bsc-player-' . $key . ': {{VALUE}};' ) ) );
		}
		foreach ( array( 'heading' => 'Titre du widget', 'show' => 'Titre de l’émission', 'creator' => 'Créateur', 'next' => 'Programme suivant', 'times' => 'Horaires', 'source' => 'Lien vers la plateforme' ) as $key => $label ) {
			$this->studio_group( Group_Control_Typography::get_type(), array( 'name' => 'player_' . $key . '_typography', 'label' => $label, 'selector' => $root . ' .bsc-player__' . $key ) );
		}
		$this->studio_responsive( 'padding', array( 'label' => 'Marges intérieures', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em', '%' ), 'selectors' => array( $root => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'player_border', 'selector' => $root ) );
		$this->studio_group( Group_Control_Box_Shadow::get_type(), array( 'name' => 'player_shadow', 'selector' => $root ) );
		$this->end_controls_section();

		$this->studio_section( 'player_toolbar_style', array( 'label' => 'Barre de commandes et volume', 'tab' => Controls_Manager::TAB_STYLE ) );
		$toolbar = $root . ' .bsc-player__controls';
		$this->bsc_color( 'toolbar_background', 'Fond de la barre', $toolbar, 'background-color' );
		$this->bsc_dimensions( 'toolbar_padding', 'Marges intérieures', $toolbar, 'padding' );
		$this->bsc_dimensions( 'toolbar_radius', 'Arrondis', $toolbar, 'border-radius', array( 'px', '%' ) );
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'toolbar_border', 'selector' => $toolbar ) );
		$this->studio_group( Group_Control_Box_Shadow::get_type(), array( 'name' => 'toolbar_shadow', 'selector' => $toolbar ) );
		$this->size( 'controls_gap', 'Espacement entre les commandes', '--bsc-player-controls-gap', 0, 48 );
		$this->studio_responsive( 'toolbar_align', array( 'label' => 'Alignement', 'type' => Controls_Manager::SELECT, 'options' => array( 'flex-start' => 'À gauche', 'center' => 'Centré', 'flex-end' => 'À droite', 'space-between' => 'Réparti' ), 'selectors' => array( $toolbar => 'justify-content: {{VALUE}};' ) ) );
		$this->bsc_color( 'volume_color', 'Couleur du curseur de volume', $root, '--bsc-player-volume-color' );
		$this->bsc_color( 'volume_label_color', 'Couleur du texte Volume', $root . ' .bsc-player__volume', 'color' );
		$this->size( 'volume_width', 'Largeur du curseur de volume', '--bsc-player-volume-width', 40, 240 );
		$this->studio_group( Group_Control_Typography::get_type(), array( 'name' => 'volume_typography', 'label' => 'Texte Volume', 'selector' => $root . ' .bsc-player__volume' ) );
		$this->end_controls_section();
		$this->bsc_button_style( 'player_buttons', 'Boutons · style commun', $toolbar . ' button', '--bsc-player-control', true );
		foreach ( array( 'pause' => 'Bouton Lecture / Pause', 'mute' => 'Bouton Son', 'fullscreen' => 'Bouton Plein écran', 'captions' => 'Bouton CC · sous-titres' ) as $key => $label ) {
			$this->bsc_button_style( 'player_button_' . $key, $label, $toolbar . ' [data-player-' . $key . ']', '--bsc-player-control', true );
		}
		$this->bsc_button_style( 'player_source', 'Lien vers la plateforme', $root . ' .bsc-player__source', '--bsc-player-source', false, false );
		$this->bsc_caption_styles( $root );
		$this->studio_section( 'player_provider_style', array( 'label' => 'Logo de la plateforme', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->size( 'provider_size', 'Taille du logo', '--bsc-player-provider-size', 12, 64 );
		$this->bsc_color( 'provider_youtube_color', 'Couleur du logo YouTube', $root . ' [data-player-provider="youtube"] path:first-child', 'fill' );
		$this->bsc_color( 'provider_twitch_color', 'Couleur du logo Twitch', $root . ' [data-player-provider="twitch"] path', 'fill' );
		$this->end_controls_section();

		$this->studio_section( 'player_crt_style', array( 'label' => 'Écran bombé et CRT', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->studio_control( 'curve_enabled', array( 'label' => 'Activer le verre bombé sur l’image', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '', 'selectors' => array( $root => '--bsc-player-curve: 1;' ) ) );
		$this->size( 'curve_depth', 'Profondeur du relief', '--bsc-player-curve-depth', 4, 48, 22, array( 'curve_enabled' => 'yes' ) );
		$this->size( 'curve_radius', 'Courbure du verre', '--bsc-player-curve-radius', 0, 100, 44, array( 'curve_enabled' => 'yes' ) );
		$this->studio_control( 'curve_corner_color', array( 'label' => 'Couleur à l’extérieur des arrondis', 'description' => 'Rogne l’image dans les coins selon la courbure choisie. Sans couleur définie, reprend le fond du widget.', 'type' => Controls_Manager::COLOR, 'condition' => array( 'curve_enabled' => 'yes' ), 'selectors' => array( $root => '--bsc-player-corner-color: {{VALUE}};' ) ) );
		$this->studio_control( 'curve_color', array( 'label' => 'Teinte de l’ombre du verre', 'type' => Controls_Manager::COLOR, 'condition' => array( 'curve_enabled' => 'yes' ), 'selectors' => array( $root => '--bsc-player-curve-color: {{VALUE}};' ) ) );
		$this->studio_control( 'crt_enabled', array( 'label' => 'Activer le filtre CRT sur l’image', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => '', 'selectors' => array( $root => '--bsc-player-crt: 1;' ) ) );
		$this->studio_responsive( 'crt_intensity', array( 'label' => 'Intensité de l’effet', 'type' => Controls_Manager::SLIDER, 'size_units' => array( '%' ), 'range' => array( '%' => array( 'min' => 0, 'max' => 100 ) ), 'default' => array( 'size' => 35, 'unit' => '%' ), 'condition' => array( 'crt_enabled' => 'yes' ), 'selectors' => array( $root => '--bsc-player-crt-intensity: {{SIZE}};' ) ) );
		$this->size( 'crt_spacing', 'Espacement des lignes', '--bsc-player-crt-spacing', 2, 10, 4, array( 'crt_enabled' => 'yes' ) );
		$this->size( 'crt_glow', 'Rayon de la lueur', '--bsc-player-crt-glow', 0, 60, 18, array( 'crt_enabled' => 'yes' ) );
		$this->studio_control( 'crt_color', array( 'label' => 'Teinte de la lueur', 'type' => Controls_Manager::COLOR, 'condition' => array( 'crt_enabled' => 'yes' ), 'selectors' => array( $root => '--bsc-player-crt-color: {{VALUE}};' ) ) );
		$this->studio_control( 'crt_help', array( 'type' => Controls_Manager::RAW_HTML, 'raw' => 'Effets fixes superposés à l’image, désactivés par défaut. Le verre bombé ajoute des reflets et des ombres ; le filtre CRT ajoute des lignes et une trame RVB. Les clics traversent ces effets pour atteindre les commandes du lecteur. Le plein écran propre à YouTube ou Twitch ne conserve pas ces calques.', 'content_classes' => 'elementor-panel-alert elementor-panel-alert-info' ) );
		$this->end_controls_section();

		$this->studio_section( 'player_logo_style', array( 'label' => 'Logo fixe BSC TV', 'tab' => Controls_Manager::TAB_STYLE, 'condition' => array( 'show_logo' => 'yes' ) ) );
		$this->size( 'logo_size', 'Taille', '--bsc-player-logo-size', 24, 240 );
		$this->studio_responsive( 'logo_position', array( 'label' => 'Position dans l’en-tête', 'type' => Controls_Manager::SELECT, 'default' => '0', 'options' => array( '0' => 'Avant le titre', '3' => 'Après le titre et les badges' ), 'selectors' => array( $root . ' .bsc-player__logo' => 'order: {{VALUE}};' ) ) );
		$this->studio_control( 'logo_opacity', array( 'label' => 'Opacité', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 1, 'step' => 0.05 ) ), 'selectors' => array( $root => '--bsc-player-logo-opacity: {{SIZE}};' ) ) );
		$this->studio_control( 'logo_background', array( 'label' => 'Fond', 'type' => Controls_Manager::COLOR, 'selectors' => array( $root . ' .bsc-player__logo' => 'background: {{VALUE}};' ) ) );
		$this->studio_responsive( 'logo_margin', array( 'label' => 'Marges', 'type' => Controls_Manager::DIMENSIONS, 'selectors' => array( $root . ' .bsc-player__logo' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'player_logo_border', 'selector' => $root . ' .bsc-player__logo' ) );
		$this->end_controls_section();

		$this->studio_section( 'player_avatar_style', array( 'label' => 'Avatar du créateur', 'tab' => Controls_Manager::TAB_STYLE, 'condition' => array( 'show_avatar' => 'yes' ) ) );
		$this->size( 'avatar_size', 'Taille', '--bsc-player-avatar-size', 20, 140 );
		$this->studio_control( 'avatar_shape', array( 'label' => 'Forme', 'type' => Controls_Manager::SELECT, 'default' => '50%', 'options' => array( '50%' => 'Ronde', '0' => 'Carrée' ), 'selectors' => array( $root => '--bsc-player-avatar-radius: {{VALUE}};' ) ) );
		$this->studio_responsive( 'avatar_position', array( 'label' => 'Position', 'type' => Controls_Manager::SELECT, 'default' => '0', 'options' => array( '0' => 'Avant le créateur', '2' => 'Après le créateur' ), 'selectors' => array( $root . ' .bsc-player__avatar' => 'order: {{VALUE}};' ) ) );
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'player_avatar_border', 'selector' => $root . ' .bsc-player__avatar' ) );
		$this->studio_group( Group_Control_Box_Shadow::get_type(), array( 'name' => 'player_avatar_shadow', 'selector' => $root . ' .bsc-player__avatar' ) );
		$this->end_controls_section();

		$this->studio_section( 'player_badges_style', array( 'label' => 'Badges de diffusion', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'on_air' => 'ON AIR', 'live' => 'LIVE', 'new' => 'NOUVEAUTÉ', 'premiere' => 'PREMIÈRE', 'replay' => 'REDIFFUSION', 'publication' => 'Date de parution' ) as $badge => $label ) {
			foreach ( array( 'color' => 'Texte', 'background' => 'Fond' ) as $property => $property_label ) {
				$this->studio_control( 'badge_' . $badge . '_' . $property, array( 'label' => $label . ' · ' . $property_label, 'type' => Controls_Manager::COLOR, 'selectors' => array( $root . ' .bsc-player__badge--' . $badge => $property . ': {{VALUE}};' ) ) );
			}
		}
		$this->studio_group( Group_Control_Typography::get_type(), array( 'name' => 'player_badges_typography', 'label' => 'Typographie des badges', 'selector' => $root . ' .bsc-player__badge' ) );
		$this->studio_group( Group_Control_Typography::get_type(), array( 'name' => 'player_publication_typography', 'label' => 'Typographie de la date de parution', 'selector' => $root . ' .bsc-player__badge--publication' ) );
		$this->bsc_dimensions( 'player_badges_padding', 'Marges intérieures', $root . ' .bsc-player__badge', 'padding' );
		$this->bsc_dimensions( 'player_badges_radius', 'Arrondis', $root . ' .bsc-player__badge', 'border-radius', array( 'px', '%' ) );
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'player_badges_border', 'selector' => $root . ' .bsc-player__badge' ) );
		$this->bsc_color( 'player_live_dot_color', 'Couleur du point LIVE', $root . ' .bsc-player__badge--live::before', 'background-color' );
		$this->end_controls_section();

		$this->studio_section( 'player_screen_style', array( 'label' => 'Cadre de l’écran', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->bsc_color( 'screen_background', 'Fond de l’écran sans vidéo', $root . ' .bsc-player__screen', 'background-color' );
		$this->bsc_color( 'screen_frame_background', 'Fond du cadre', $root . ' .bsc-player__screen-wrap', 'background-color' );
		$this->bsc_dimensions( 'screen_frame_padding', 'Marges intérieures du cadre', $root . ' .bsc-player__screen-wrap', 'padding' );
		$this->bsc_dimensions( 'screen_frame_radius', 'Arrondis du cadre', $root . ' .bsc-player__screen-wrap', 'border-radius', array( 'px', '%' ) );
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'screen_frame_border', 'selector' => $root . ' .bsc-player__screen-wrap' ) );
		$this->studio_group( Group_Control_Box_Shadow::get_type(), array( 'name' => 'screen_frame_shadow', 'selector' => $root . ' .bsc-player__screen-wrap' ) );
		$this->studio_control( 'controls_style_help', array( 'type' => Controls_Manager::RAW_HTML, 'raw' => 'Ces styles personnalisent les commandes et l’habillage BSC TV. L’intérieur des lecteurs YouTube et Twitch reste géré par les plateformes.' ) );
		$this->end_controls_section();

		$this->studio_section( 'player_text_style', array( 'label' => 'Textes et progression', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'heading' => 'Titre du widget', 'show' => 'Titre de l’émission', 'creator' => 'Créateur', 'times' => 'Horaires', 'message' => 'Messages' ) as $key => $label ) {
			$this->bsc_color( 'player_text_' . $key, $label, $root . ' .bsc-player__' . $key, 'color' );
		}
		$this->bsc_color( 'player_profile_color', 'Lien BSC BDD · normal', $root . ' .bsc-player__profile', 'color' );
		$this->bsc_color( 'player_profile_hover_color', 'Lien BSC BDD · survol et focus', $root . ' .bsc-player__profile:is(:hover, :focus-visible)', 'color' );
		$this->bsc_color( 'player_next_color', 'Titre du programme suivant', $root . ' .bsc-player__next strong', 'color' );
		$this->bsc_color( 'progress_color', 'Couleur de la progression', $root, '--bsc-player-progress-color' );
		$this->bsc_color( 'progress_background', 'Fond de la progression', $root, '--bsc-player-progress-background' );
		$this->size( 'progress_height', 'Hauteur de la progression', '--bsc-player-progress-height', 2, 24 );
		$this->end_controls_section();
	}
	private function studio_day_controls() {
		$root = '{{WRAPPER}} .bsc-day';
		$this->studio_section( 'day_content', array( 'label' => 'Programme de la journée' ) );
		$this->studio_control( 'station', array( 'label' => 'Chaîne TV à diffuser', 'type' => Controls_Manager::SELECT, 'default' => 'main', 'options' => BSC_TV_Stations::choices(), 'description' => 'Chaque chaîne possède sa programmation, sa musique et son horloge indépendantes.' ) );
		$this->studio_control( 'title', array( 'label' => 'Titre du widget', 'type' => Controls_Manager::TEXT, 'default' => 'Au programme aujourd’hui' ) );
		$this->studio_control( 'page_size', array( 'label' => 'Programmes par chargement', 'type' => Controls_Manager::NUMBER, 'default' => 5, 'min' => 1, 'max' => 50, 'description' => 'Le programme en cours reste visible en plus de cette limite.' ) );
		$this->studio_control( 'show_music', array( 'label' => 'Afficher les musiques programmées', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->studio_control( 'show_music_timing', array( 'label' => 'Détailler les horaires des clips et les animations BSC', 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes', 'condition' => array( 'show_music' => 'yes' ) ) );
		$this->studio_control( 'music_label', array( 'label' => 'Libellé des interludes musicaux', 'type' => Controls_Manager::TEXT, 'default' => 'MUSIC BREAK', 'condition' => array( 'show_music' => 'yes' ) ) );
		$this->studio_control( 'time_precision', array( 'label' => 'Précision des horaires', 'type' => Controls_Manager::SELECT, 'default' => 'auto', 'options' => array( 'auto' => 'Secondes pour la musique et les programmes de moins d’une minute', 'seconds' => 'Toujours afficher les secondes', 'minutes' => 'Toujours afficher les minutes' ) ) );
		foreach ( array( 'show_past' => 'Programmes déjà diffusés', 'show_date' => 'Date et fuseau du site', 'show_times' => 'Horaires', 'show_images' => 'Vignettes des émissions', 'show_channel' => 'Nom de la chaîne', 'show_creator' => 'Nom du créateur', 'show_profile' => 'Lien vers sa fiche BSC BDD', 'show_badges' => 'État de diffusion et point LIVE' ) as $key => $label ) {
			$this->studio_control( $key, array( 'label' => $label, 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'show_past' === $key ? '' : 'yes' ) );
		}
		$this->studio_control( 'link_mode', array( 'label' => 'Lien sur le titre de l’émission', 'type' => Controls_Manager::SELECT, 'default' => 'source', 'options' => array( 'source' => 'Plateforme d’origine', 'watch' => 'Page du live sur votre site', 'none' => 'Aucun lien' ) ) );
		$this->studio_control( 'watch_url', array( 'label' => 'Page du live', 'type' => Controls_Manager::URL, 'condition' => array( 'link_mode' => 'watch' ) ) );
		foreach ( array( 'current_label' => 'En cours', 'live_label' => 'LIVE', 'past_label' => 'Diffusé', 'future_label' => 'À venir', 'more_label' => 'Afficher plus', 'empty_label' => 'Aucun programme prévu aujourd’hui.', 'disabled_label' => 'Le lecteur est désactivé.' ) as $key => $value ) {
			$this->studio_control( $key, array( 'label' => $value, 'type' => Controls_Manager::TEXT, 'default' => $value ) );
		}
		$this->studio_control( 'day_help', array( 'type' => Controls_Manager::RAW_HTML, 'raw' => 'Cette liste suit BSC TV → Le live dans le fuseau du site. Elle s’actualise automatiquement sans rechercher de nouvelles vidéos.', 'content_classes' => 'elementor-panel-alert elementor-panel-alert-info' ) );
		$this->end_controls_section();

		$this->studio_section( 'day_style', array( 'label' => 'Liste et couleurs', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->studio_control( 'day_color_music', array( 'label' => 'Badge et repère musical', 'type' => Controls_Manager::COLOR, 'selectors' => array( $root => '--bsc-day-music: {{VALUE}};' ) ) );
		foreach ( array( 'surface' => 'Fond du widget', 'row' => 'Fond des lignes', 'current' => 'Fond du programme en cours', 'ink' => 'Titres', 'muted' => 'Horaires et informations', 'accent' => 'Liens et programme en cours', 'line' => 'Séparateurs', 'live' => 'Point et badge LIVE' ) as $key => $label ) {
			$this->studio_control( 'day_color_' . $key, array( 'label' => $label, 'type' => Controls_Manager::COLOR, 'selectors' => array( $root => '--bsc-day-' . $key . ': {{VALUE}};' ) ) );
		}
		foreach ( array( 'gap' => array( 'Espacement des lignes', 0, 48 ), 'row_gap' => array( 'Espacement dans une ligne', 0, 48 ), 'image_width' => array( 'Largeur des vignettes', 40, 240 ), 'time_width' => array( 'Largeur des horaires', 45, 160 ), 'radius' => array( 'Arrondi des lignes', 0, 40 ) ) as $name => $values ) {
			$this->studio_responsive( 'day_' . $name, array( 'label' => $values[0], 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => $values[1], 'max' => $values[2] ) ), 'selectors' => array( $root => '--bsc-day-' . str_replace( '_', '-', $name ) . ': {{SIZE}}{{UNIT}};' ) ) );
		}
		foreach ( array( 'padding' => 'Marges du widget', 'row_padding' => 'Marges des lignes' ) as $name => $label ) {
			$this->studio_responsive( 'day_' . $name, array( 'label' => $label, 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em', '%' ), 'selectors' => array( 'row_padding' === $name ? $root . ' .bsc-day__item' : $root => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		}
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'day_border', 'selector' => $root ) );
		$this->studio_group( Group_Control_Box_Shadow::get_type(), array( 'name' => 'day_shadow', 'selector' => $root ) );
		$this->bsc_dimensions( 'day_container_radius', 'Arrondis du widget', $root, 'border-radius', array( 'px', '%' ) );
		$this->end_controls_section();

		$this->studio_section( 'day_rows_style', array( 'label' => 'Lignes des programmes', 'tab' => Controls_Manager::TAB_STYLE ) );
		$row = $root . ' .bsc-day__item';
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'day_row_border', 'selector' => $row ) );
		$this->studio_group( Group_Control_Box_Shadow::get_type(), array( 'name' => 'day_row_shadow', 'selector' => $row ) );
		$this->bsc_color( 'day_row_hover_background', 'Fond au survol et au focus', $row . ':is(:hover, :focus-within)', 'background-color' );
		$this->bsc_color( 'day_row_hover_border', 'Contour au survol et au focus', $row . ':is(:hover, :focus-within)', 'border-color' );
		$current = $row . '.bsc-day__item--current';
		$this->studio_control( 'day_current_heading', array( 'label' => 'Programme en cours', 'type' => Controls_Manager::HEADING, 'separator' => 'before' ) );
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'day_current_border', 'selector' => $current ) );
		$this->studio_group( Group_Control_Box_Shadow::get_type(), array( 'name' => 'day_current_shadow', 'selector' => $current ) );
		$this->bsc_dimensions( 'day_current_radius', 'Arrondis du programme en cours', $current, 'border-radius', array( 'px', '%' ) );
		$this->bsc_color( 'day_current_title_color', 'Titre du programme en cours', $current . ' .bsc-day__title', 'color' );
		$this->end_controls_section();

		$this->studio_section( 'day_images_style', array( 'label' => 'Vignettes et icône de remplacement', 'tab' => Controls_Manager::TAB_STYLE ) );
		$image = $root . ' .bsc-day__image';
		$this->bsc_color( 'day_image_background', 'Fond des vignettes', $image, 'background-color' );
		$this->bsc_color( 'day_image_icon_color', 'Couleur de l’icône sans image', $image . ' span', 'color' );
		$this->studio_responsive( 'day_image_icon_size', array( 'label' => 'Taille de l’icône', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 10, 'max' => 80 ) ), 'selectors' => array( $image . ' span' => 'font-size: {{SIZE}}{{UNIT}};' ) ) );
		$this->studio_responsive( 'day_image_ratio', array( 'label' => 'Format des vignettes', 'type' => Controls_Manager::SELECT, 'options' => array( '16 / 9' => '16:9', '4 / 3' => '4:3', '1 / 1' => 'Carré' ), 'selectors' => array( $image => 'aspect-ratio: {{VALUE}};' ) ) );
		$this->studio_control( 'day_image_fit', array( 'label' => 'Cadrage des images', 'type' => Controls_Manager::SELECT, 'options' => array( 'cover' => 'Remplir', 'contain' => 'Image entière' ), 'selectors' => array( $image . ' img' => 'object-fit: {{VALUE}};' ) ) );
		$this->bsc_dimensions( 'day_image_radius', 'Arrondis', $image, 'border-radius', array( 'px', '%' ) );
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'day_image_border', 'selector' => $image ) );
		$this->studio_group( Group_Control_Box_Shadow::get_type(), array( 'name' => 'day_image_shadow', 'selector' => $image ) );
		$this->end_controls_section();

		$this->studio_section( 'day_links_style', array( 'label' => 'Textes et liens', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'heading' => 'Titre du widget', 'title' => 'Titre de l’émission sans lien', 'date' => 'Date et fuseau', 'channel' => 'Chaîne', 'creator' => 'Créateur sans lien', 'times' => 'Heure de fin', 'note' => 'Informations et musique' ) as $key => $label ) {
			$this->bsc_color( 'day_text_' . $key, $label, $root . ' .bsc-day__' . $key, 'color' );
		}
		$this->bsc_color( 'day_text_time_start', 'Heure de début', $root . ' .bsc-day__times time', 'color' );
		foreach ( array( 'title' => 'Titre de l’émission', 'creator' => 'Créateur BSC BDD' ) as $key => $label ) {
			$this->bsc_color( 'day_link_' . $key . '_color', $label . ' · normal', $root . ' .bsc-day__' . $key . ' a', 'color' );
			$this->bsc_color( 'day_link_' . $key . '_hover', $label . ' · survol et focus', $root . ' .bsc-day__' . $key . ' a:is(:hover, :focus-visible)', 'color' );
		}
		$this->end_controls_section();

		$this->studio_section( 'day_badges_style', array( 'label' => 'Badges et point LIVE', 'tab' => Controls_Manager::TAB_STYLE ) );
		$badge = $root . ' .bsc-day__badge';
		foreach ( array( 'current' => 'En cours', 'live' => 'LIVE', 'future' => 'À venir', 'past' => 'Diffusé', 'music' => 'MUSIC BREAK' ) as $key => $label ) {
			$this->bsc_color( 'day_badge_' . $key . '_color', $label . ' · texte', $badge . '--' . $key, 'color' );
			$this->bsc_color( 'day_badge_' . $key . '_background', $label . ' · fond', $badge . '--' . $key, 'background-color' );
		}
		$this->bsc_dimensions( 'day_badge_padding', 'Marges intérieures', $badge, 'padding' );
		$this->bsc_dimensions( 'day_badge_radius', 'Arrondis', $badge, 'border-radius', array( 'px', '%' ) );
		$this->studio_group( Group_Control_Border::get_type(), array( 'name' => 'day_badge_border', 'selector' => $badge ) );
		$this->bsc_color( 'day_live_dot_color', 'Couleur du point LIVE', $badge . '--live::before', 'background-color' );
		$this->studio_responsive( 'day_live_dot_size', array( 'label' => 'Taille du point LIVE', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 3, 'max' => 24 ) ), 'selectors' => array( $badge . '--live::before' => 'inline-size: {{SIZE}}{{UNIT}}; block-size: {{SIZE}}{{UNIT}};' ) ) );
		$this->end_controls_section();

		$this->bsc_button_style( 'day_more_button', 'Bouton Afficher plus', $root . ' .bsc-day__more', '--bsc-day-button' );
		$this->studio_section( 'day_more_layout', array( 'label' => 'Position du bouton Afficher plus', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->studio_responsive( 'day_more_align', array( 'label' => 'Alignement', 'type' => Controls_Manager::SELECT, 'options' => array( 'left' => 'À gauche', 'center' => 'Centré', 'right' => 'À droite' ), 'selectors_dictionary' => array( 'left' => '0 auto 0 0', 'center' => '0 auto', 'right' => '0 0 0 auto' ), 'selectors' => array( $root . ' .bsc-day__more' => 'margin: {{VALUE}}; margin-block-start: var(--bsc-day-more-gap, 16px);' ) ) );
		$this->studio_responsive( 'day_more_gap', array( 'label' => 'Espace avant le bouton', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 80 ) ), 'selectors' => array( $root => '--bsc-day-more-gap: {{SIZE}}{{UNIT}};' ) ) );
		$this->studio_responsive( 'day_more_width', array( 'label' => 'Largeur du bouton', 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px', '%' ), 'range' => array( 'px' => array( 'min' => 80, 'max' => 700 ), '%' => array( 'min' => 10, 'max' => 100 ) ), 'selectors' => array( $root . ' .bsc-day__more' => 'width: {{SIZE}}{{UNIT}}; max-width: 100%;' ) ) );
		$this->end_controls_section();

		$this->studio_section( 'day_typography', array( 'label' => 'Typographies', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'heading' => 'Titre du widget', 'date' => 'Date du jour', 'title' => 'Titres des émissions', 'times' => 'Horaires', 'channel' => 'Chaînes', 'creator' => 'Créateurs', 'badge' => 'Badges', 'more' => 'Bouton Afficher plus' ) as $key => $label ) {
			$selector = $root . ' .bsc-day__' . $key;
			if ( 'times' === $key ) { $selector .= ', ' . $root . ' .bsc-day__times time'; }
			$this->studio_group( Group_Control_Typography::get_type(), array( 'name' => 'day_' . $key . '_typography', 'label' => $label, 'selector' => $selector ) );
		}
		$this->end_controls_section();
	}
}
