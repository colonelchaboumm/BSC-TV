<?php

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;

/** One daily timeline for each selected BSC TV station. */
final class BSC_TV_Daily_Grid_Widget extends Elementor\Widget_Base {

	use BSC_TV_Widget_Style_Controls;

	public function get_name() { return 'bsc-tv-daily-grid'; }
	public function get_title() { return 'BSC TV — Grille TV par chaîne'; }
	public function get_icon() { return 'eicon-posts-grid'; }
	public function get_categories() { return array( 'general' ); }
	public function get_style_depends() { return array( 'bsc-tv-daily-grid' ); }
	public function get_script_depends() { return array( 'bsc-tv-daily-grid' ); }
	protected function is_dynamic_content(): bool { return true; }

	protected function register_controls() {
		$root = '{{WRAPPER}} .bsc-daily-grid';
		$world = BSC_TV_Stations::brand( 'main' );
		$france = BSC_TV_Stations::brand( 'fr' );

		$this->start_controls_section( 'grid_content', array( 'label' => 'Programme TV sur plusieurs jours' ) );
		$this->add_control( 'title', array( 'label' => 'Titre du widget', 'type' => Controls_Manager::TEXT, 'default' => 'La grille TV' ) );
		$this->add_control( 'station', array(
			'label' => 'Chaînes à afficher',
			'type' => Controls_Manager::SELECT,
			'default' => 'all',
			'options' => array( 'both' => 'World et France · une ligne par chaîne', 'all' => 'Toutes les chaînes · une ligne par chaîne' ) + BSC_TV_Stations::choices(),
		) );
		$this->add_control( 'days', array( 'label' => 'Nombre de journées à afficher', 'type' => Controls_Manager::SELECT, 'default' => '4', 'options' => array( '1' => 'Aujourd’hui', '2' => 'Aujourd’hui et demain', '3' => 'Aujourd’hui et les deux prochains jours', '4' => 'Aujourd’hui et les trois prochains jours' ) ) );
		foreach ( array(
			'hide_empty_days' => 'Masquer les journées futures sans programme',
			'show_past' => 'Afficher aussi les programmes déjà diffusés',
			'show_music' => 'Afficher les interludes musicaux',
			'show_images' => 'Afficher les images des émissions',
			'show_creators' => 'Afficher les créateurs et leurs fiches BSC BDD',
			'show_date' => 'Afficher la date et le fuseau du site',
			'show_now' => 'Afficher le repère et le bouton Maintenant',
			'show_navigation' => 'Afficher les flèches de défilement horizontal',
		) as $name => $label ) {
			$this->add_control( $name, array( 'label' => $label, 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		}
		$this->add_control( 'jump_label', array( 'label' => 'Texte du bouton Maintenant', 'type' => Controls_Manager::TEXT, 'default' => 'Maintenant', 'condition' => array( 'show_now' => 'yes' ) ) );
		$this->add_control( 'link_mode', array(
			'label' => 'Destination du lien des émissions',
			'type' => Controls_Manager::SELECT,
			'default' => 'watch',
			'options' => array( 'watch' => 'Page du live de la chaîne sur votre site', 'source' => 'Plateforme d’origine', 'none' => 'Aucun lien' ),
		) );
		$this->add_control( 'world_watch_url', array( 'label' => 'Page du live World', 'type' => Controls_Manager::URL, 'options' => array( 'url' ), 'default' => array( 'url' => $world['url'] ), 'condition' => array( 'link_mode' => 'watch', 'station' => array( 'both', 'all', 'main' ) ) ) );
		$this->add_control( 'fr_watch_url', array( 'label' => 'Page du live France', 'type' => Controls_Manager::URL, 'options' => array( 'url' ), 'default' => array( 'url' => $france['url'] ), 'condition' => array( 'link_mode' => 'watch', 'station' => array( 'both', 'all', 'fr' ) ) ) );
		$this->add_control( 'world_logo', array( 'label' => 'Logo World', 'type' => Controls_Manager::MEDIA, 'default' => array( 'url' => $world['logo'] ), 'condition' => array( 'station' => array( 'both', 'all', 'main' ) ) ) );
		$this->add_control( 'fr_logo', array( 'label' => 'Logo France', 'type' => Controls_Manager::MEDIA, 'default' => array( 'url' => $france['logo'] ), 'condition' => array( 'station' => array( 'both', 'all', 'fr' ) ) ) );
		$this->add_control( 'grid_help', array( 'type' => Controls_Manager::RAW_HTML, 'raw' => 'Chaque journée affiche une ligne par antenne, selon sa programmation dans BSC TV → Le live. Aujourd’hui et les trois journées suivantes sont affichés par défaut. Utilisez les flèches de chaque jour ou faites défiler horizontalement pour parcourir les horaires. Dans Style → Dimensions et contours, augmentez la largeur d’une heure pour agrandir les programmes.', 'content_classes' => 'elementor-panel-alert elementor-panel-alert-info' ) );
		$this->end_controls_section();

		$this->start_controls_section( 'grid_colors', array( 'label' => 'Couleurs de la grille', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array(
			'surface' => 'Fond du widget',
			'ink' => 'Titres et noms des chaînes',
			'muted' => 'Horaires et informations',
			'line' => 'Lignes horaires et séparateurs',
			'card' => 'Fond des émissions',
			'current' => 'Fond du programme en cours',
			'music' => 'Fond des interludes musicaux',
			'accent' => 'Liens et repère Maintenant',
			'live' => 'Point et badge LIVE',
		) as $name => $label ) {
			$this->bsc_color( 'grid_color_' . $name, $label, $root, '--grid-' . $name );
		}
		$this->end_controls_section();

		$this->start_controls_section( 'grid_layout', array( 'label' => 'Dimensions et contours', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array(
			'label_width' => array( 'Largeur de la colonne des chaînes', 80, 260 ),
			'hour_width' => array( 'Largeur d’une heure', 120, 1440 ),
			'row_height' => array( 'Hauteur d’une ligne', 90, 300 ),
			'logo_size' => array( 'Taille des logos', 24, 120 ),
			'row_gap' => array( 'Espace entre les chaînes', 0, 48 ),
			'radius' => array( 'Arrondi de la grille', 0, 60 ),
			'card_radius' => array( 'Arrondi des émissions', 0, 40 ),
		) as $name => $values ) {
			$this->add_responsive_control( 'grid_' . $name, array( 'label' => $values[0], 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => $values[1], 'max' => $values[2] ) ), 'selectors' => array( $root => '--grid-' . str_replace( '_', '-', $name ) . ': {{SIZE}}{{UNIT}};' ) ) );
		}
		$this->add_responsive_control( 'grid_day_gap', array( 'label' => 'Espace entre les journées', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 8, 'max' => 100 ) ), 'selectors' => array( $root => '--grid-day-gap: {{SIZE}}{{UNIT}};' ) ) );
		$this->bsc_dimensions( 'grid_padding', 'Marges intérieures du widget', $root, 'padding' );
		$this->bsc_dimensions( 'grid_margin', 'Marges extérieures du widget', $root, 'margin' );
		$this->bsc_dimensions( 'grid_container_radius', 'Arrondis du widget', $root, 'border-radius', array( 'px', '%' ) );
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'grid_border', 'selector' => $root ) );
		$this->add_group_control( Group_Control_Box_Shadow::get_type(), array( 'name' => 'grid_shadow', 'selector' => $root ) );
		$this->end_controls_section();

		$this->start_controls_section( 'grid_cards_style', array( 'label' => 'Cartes des programmes', 'tab' => Controls_Manager::TAB_STYLE ) );
		$card = $root . ' .bsc-daily-grid__item';
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'grid_card_border', 'selector' => $card ) );
		$this->add_group_control( Group_Control_Box_Shadow::get_type(), array( 'name' => 'grid_card_shadow', 'selector' => $card ) );
		$this->bsc_dimensions( 'grid_card_padding', 'Marges intérieures des cartes', $card, 'padding' );
		$this->bsc_color( 'grid_card_hover_background', 'Fond au survol et au focus', $card . ':is(:hover, :focus-within)', 'background-color' );
		$this->bsc_color( 'grid_card_hover_border', 'Contour au survol et au focus', $card . ':is(:hover, :focus-within)', 'border-color' );
		$this->bsc_color( 'grid_card_link_hover', 'Liens au survol et au focus', $root . ' .bsc-daily-grid__link:is(:hover, :focus-visible)', 'color' );
		$this->bsc_color( 'grid_creator_link_hover', 'Liens des créateurs au survol et au focus', $root . ' .bsc-daily-grid__creator a:is(:hover, :focus-visible)', 'color' );
		$this->end_controls_section();

		$this->bsc_button_style( 'grid_jump', 'Bouton Maintenant', $root . ' .bsc-daily-grid__jump', '--grid-jump' );
		$this->bsc_button_style( 'grid_nav', 'Flèches de défilement', $root . ' .bsc-daily-grid__nav-button', '--grid-nav', true );

		$this->start_controls_section( 'grid_typography', array( 'label' => 'Typographies', 'tab' => Controls_Manager::TAB_STYLE ) );
		foreach ( array( 'heading' => 'Titre du widget', 'date' => 'Date et fuseau', 'title' => 'Titres des émissions', 'times' => 'Horaires des émissions', 'station-name' => 'Noms des chaînes', 'creator' => 'Créateurs', 'badge' => 'Badges', 'jump' => 'Bouton Maintenant' ) as $name => $label ) {
			$selector = $root . ' .bsc-daily-grid__' . $name;
			if ( 'times' === $name ) { $selector .= ', ' . $root . ' .bsc-daily-grid__times time'; }
			$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'grid_' . str_replace( '-', '_', $name ) . '_typography', 'label' => $label, 'selector' => $selector ) );
		}
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'grid_day_title_typography', 'label' => 'Titres des journées', 'selector' => $root . ' .bsc-daily-grid__day-title' ) );
		$this->bsc_color( 'grid_day_title_color', 'Couleur des titres de journée', $root . ' .bsc-daily-grid__day-title', 'color' );
		$this->end_controls_section();
	}

	protected function render() {
		echo BSC_TV_Daily_Grid::render( $this->get_settings_for_display() ); // Escaped by daily-grid.php.
	}
}
