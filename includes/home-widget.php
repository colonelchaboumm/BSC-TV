<?php
defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;

final class BSC_TV_Home_Widget extends Elementor\Widget_Base {
	use BSC_TV_Widget_Style_Controls;
	public function get_name() { return 'bsc-tv-home'; }
	public function get_title() { return 'BSC TV — Accueil · En cours et à suivre'; }
	public function get_icon() { return 'eicon-post-list'; }
	public function get_categories() { return array( 'general' ); }
	public function get_style_depends() { return array( 'bsc-tv-home' ); }
	public function get_script_depends() { return array( 'bsc-tv-home' ); }
	protected function is_dynamic_content(): bool { return true; }
	protected function register_controls() {
		$root = '{{WRAPPER}} .bsc-tv-home';
		$this->start_controls_section( 'home_content', array( 'label' => 'Chaînes sur l’accueil' ) );
		$this->add_control( 'title', array( 'label' => 'Titre du widget', 'type' => Controls_Manager::TEXT, 'default' => 'Vos chaînes craft beer' ) );
		$this->add_control( 'channel_mode', array( 'label' => 'Chaînes affichées', 'type' => Controls_Manager::SELECT, 'default' => 'selection', 'options' => array( 'selection' => 'Ma sélection, dans l’ordre choisi', 'all' => 'Toutes les chaînes actives' ) ) );
		$repeater = new Elementor\Repeater();
		$repeater->add_control( 'station', array( 'label' => 'Chaîne TV', 'type' => Controls_Manager::SELECT, 'options' => BSC_TV_Stations::choices(), 'default' => BSC_TV_Stations::default_id() ) );
		$repeater->add_control( 'label', array( 'label' => 'Nom personnalisé, facultatif', 'type' => Controls_Manager::TEXT ) );
		$repeater->add_control( 'logo', array( 'label' => 'Logo personnalisé, facultatif', 'type' => Controls_Manager::MEDIA, 'description' => 'Sans remplacement, utilise le logo choisi dans le tableau de bord de cette chaîne.' ) );
		$this->add_control( 'rows', array( 'label' => 'Lignes des chaînes', 'type' => Controls_Manager::REPEATER, 'fields' => $repeater->get_controls(), 'default' => BSC_TV_Home::default_rows(), 'title_field' => '{{{ label || station }}}', 'prevent_empty' => false, 'condition' => array( 'channel_mode' => 'selection' ), 'description' => 'Ajoutez, retirez ou déplacez les lignes pour empiler vos chaînes. Une même chaîne n’apparaît qu’une fois.' ) );
		$this->add_control( 'live_page', array( 'label' => 'Page du live commune, facultative', 'type' => Controls_Manager::URL, 'options' => false, 'description' => 'Le lien ouvre automatiquement l’onglet de la chaîne. Par défaut : Le live pour World et France, puis la page définie pour chaque autre chaîne.' ) );
		$this->add_control( 'link_mode', array( 'label' => 'Lien des émissions', 'type' => Controls_Manager::SELECT, 'default' => 'watch', 'options' => array( 'watch' => 'Page du live · chaîne correspondante', 'source' => 'Plateforme du créateur', 'none' => 'Aucun lien' ) ) );
		$this->add_control( 'time_precision', array( 'label' => 'Précision des horaires', 'type' => Controls_Manager::SELECT, 'default' => 'auto', 'options' => array( 'auto' => 'Secondes pour la musique et les formats de moins d’une minute', 'minutes' => 'Minutes', 'seconds' => 'Secondes' ) ) );
		foreach ( array( 'show_station_name' => 'Nom sous le logo', 'show_watch_link' => 'Bouton Regarder la chaîne', 'show_next' => 'Programme suivant', 'show_images' => 'Images des émissions', 'show_times' => 'Horaires', 'show_creator' => 'Créateur', 'show_profile' => 'Lien du créateur vers BSC BDD', 'show_badges' => 'Badges LIVE, musique et attente', 'include_music_next' => 'Inclure les interludes dans le programme suivant' ) as $key => $label ) { $this->add_control( $key, array( 'label' => $label, 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) ); }
		foreach ( array( 'current_label' => 'En cours', 'next_label' => 'À suivre', 'live_label' => 'LIVE', 'music_label' => 'Music break', 'waiting_label' => 'En attendant le direct', 'watch_label' => 'Regarder la chaîne', 'empty_label' => 'La programmation arrive bientôt.', 'next_empty_label' => 'Programme suivant à confirmer.', 'disabled_label' => 'Cette chaîne est momentanément indisponible.', 'forecast_label' => 'Horaire prévu · selon la fin du direct' ) as $key => $value ) { $this->add_control( $key, array( 'label' => $value, 'type' => Controls_Manager::TEXT, 'default' => $value ) ); }
		$this->end_controls_section();

		$this->start_controls_section( 'home_layout', array( 'label' => 'Disposition et espaces', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'logo_size' => array( 'Largeur du grand logo', 48, 340 ), 'row_gap' => array( 'Espace entre les chaînes', 0, 100 ), 'gap' => array( 'Espace entre logo et cartes', 0, 80 ), 'height' => array( 'Hauteur minimale des cartes', 100, 700 ), 'radius' => array( 'Arrondis des cartes', 0, 60 ) ) as $name => $values ) { $this->add_responsive_control( 'home_' . $name, array( 'label' => $values[0], 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => $values[1], 'max' => $values[2] ) ), 'selectors' => array( $root => '--home-' . str_replace( '_', '-', $name ) . ': {{SIZE}}{{UNIT}};' ) ) ); }
		$this->bsc_dimensions( 'home_padding', 'Marges du widget', $root, 'padding' );
		$this->bsc_dimensions( 'home_row_padding', 'Marges des lignes', $root . ' .bsc-tv-home__row', 'padding' );
		$this->bsc_dimensions( 'home_card_padding', 'Marges intérieures des cartes', $root . ' .bsc-tv-home__card-content', 'padding' );
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'home_row_border', 'selector' => $root . ' .bsc-tv-home__row' ) );
		$this->add_group_control( Group_Control_Box_Shadow::get_type(), array( 'name' => 'home_row_shadow', 'selector' => $root . ' .bsc-tv-home__row' ) );
		$this->end_controls_section();
		$this->start_controls_section( 'home_colors', array( 'label' => 'Couleurs et cartes', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'surface' => 'Fond du widget', 'heading' => 'Titre du widget', 'brand-ink' => 'Nom de la chaîne', 'accent' => 'Accent BSC', 'card' => 'Fond du programme en cours', 'next-background' => 'Fond du programme suivant', 'ink' => 'Titres des émissions', 'muted' => 'Créateurs et horaires', 'overlay' => 'Voile sur les images', 'link-hover' => 'Liens au survol et au focus', 'live' => 'Point et mot LIVE', 'phase-background' => 'Fond En cours', 'phase-color' => 'Texte En cours', 'next-phase-background' => 'Fond À suivre', 'next-phase-color' => 'Texte À suivre' ) as $key => $label ) { $this->bsc_color( 'home_color_' . str_replace( '-', '_', $key ), $label, $root, '--home-' . $key ); }
		foreach ( array( 'current' => 'Carte du programme en cours', 'next' => 'Carte du programme suivant' ) as $key => $label ) {
			$selector = $root . ' .bsc-tv-home__card--' . $key;
			$this->add_control( 'home_' . $key . '_heading', array( 'label' => $label, 'type' => Controls_Manager::HEADING, 'separator' => 'before' ) );
			$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'home_' . $key . '_border', 'selector' => $selector ) );
			$this->add_group_control( Group_Control_Box_Shadow::get_type(), array( 'name' => 'home_' . $key . '_shadow', 'selector' => $selector ) );
			$this->bsc_color( 'home_' . $key . '_title_color', 'Couleur du titre', $selector . ' .bsc-tv-home__programme-title', 'color' );
		}
		$this->end_controls_section();
		$this->start_controls_section( 'home_logo_style', array( 'label' => 'Logo et images', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->bsc_color( 'home_logo_background', 'Fond derrière le logo', $root, '--home-logo-background' );
		$this->bsc_dimensions( 'home_logo_padding', 'Marges intérieures du logo', $root . ' .bsc-tv-home__logo', 'padding' );
		$this->bsc_dimensions( 'home_logo_radius', 'Arrondis du logo', $root . ' .bsc-tv-home__logo', 'border-radius', array( 'px', '%' ) );
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'home_logo_border', 'selector' => $root . ' .bsc-tv-home__logo' ) );
		$this->bsc_color( 'home_logo_line', 'Repère au-dessus du logo', $root . ' .bsc-tv-home__brand', 'border-top-color' );
		$this->add_responsive_control( 'home_logo_line_width', array( 'label' => 'Épaisseur du repère', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 20 ) ), 'selectors' => array( $root . ' .bsc-tv-home__brand' => 'border-top-width: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_control( 'home_image_fit', array( 'label' => 'Cadrage des images', 'type' => Controls_Manager::SELECT, 'options' => array( 'cover' => 'Remplir la carte', 'contain' => 'Image entière' ), 'selectors' => array( $root . ' .bsc-tv-home__media img' => 'object-fit: {{VALUE}};' ) ) );
		$this->end_controls_section();
		$this->start_controls_section( 'home_typography', array( 'label' => 'Typographies', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'heading' => 'Titre du widget', 'station-name' => 'Nom des chaînes', 'programme-title' => 'Titres des émissions', 'creator' => 'Créateurs', 'time' => 'Horaires', 'phase' => 'En cours et À suivre', 'badge' => 'Badges LIVE et musique' ) as $name => $label ) { $this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'home_' . str_replace( '-', '_', $name ) . '_typography', 'label' => $label, 'selector' => $root . ' .bsc-tv-home__' . $name ) ); }
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'home_next_title_typography', 'label' => 'Titre du programme suivant', 'selector' => $root . ' .bsc-tv-home__card--next .bsc-tv-home__programme-title' ) );
		$this->end_controls_section();
		$this->bsc_button_style( 'home_watch', 'Bouton Regarder la chaîne', $root . ' .bsc-tv-home__watch', '--home-watch', false, false );
		$this->start_controls_section( 'home_watch_text', array( 'label' => 'Texte et icône du bouton', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'home_watch_typography', 'selector' => $root . ' .bsc-tv-home__watch' ) );
		$this->bsc_color( 'home_watch_icon_color', 'Couleur de la flèche', $root . ' .bsc-tv-home__watch svg', 'color' );
		$this->end_controls_section();
	}
	protected function render() { echo BSC_TV_Home::render( $this->get_settings_for_display() ); /* Escaped by the home view. */ }
}
