<?php
defined( 'ABSPATH' ) || exit;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
require_once __DIR__ . '/studio-controls.php';

/** New widget only. Its control IDs and styles never alter a standalone widget. */
final class BSC_TV_Studio_Widget extends Elementor\Widget_Base {
	use BSC_TV_Studio_Controls;
	private $studio_prefix = '';
	public function get_name() { return 'bsc-tv-studio'; }
	public function get_title() { return 'BSC TV — Télévision et programme multichaîne'; }
	public function get_icon() { return 'eicon-video-playlist'; }
	public function get_categories() { return array( 'general' ); }
	public function get_style_depends() { return array( 'bsc-tv-studio' ); }
	public function get_script_depends() { return array( 'bsc-tv-studio' ); }
	protected function is_dynamic_content(): bool { return true; }
	/** Prefix content dependencies, including negated conditions used by Elementor. */
	private function studio_args( $args ) {
		if ( isset( $args['condition'] ) ) { $condition = array(); foreach ( $args['condition'] as $name => $value ) { $condition[ $this->studio_prefix . $name ] = $value; } $args['condition'] = $condition; }
		return $args;
	}
	private function studio_control( $id, $args ) {
		if ( 'station' === $id ) { return; }
		$defaults = BSC_TV_Studio::defaults(); if ( array_key_exists( $this->studio_prefix . $id, $defaults ) && ! is_array( $args['default'] ?? null ) ) { $default = $defaults[ $this->studio_prefix . $id ]; $args['default'] = in_array( $args['type'], array( Controls_Manager::MEDIA, Controls_Manager::URL ), true ) ? array( 'url' => $default ) : ( 'no' === $default ? '' : $default ); }
		$this->add_control( $this->studio_prefix . $id, $this->studio_args( $args ) );
	}
	private function studio_responsive( $id, $args ) { $this->add_responsive_control( $this->studio_prefix . $id, $this->studio_args( $args ) ); }
	private function studio_section( $id, $args ) { $args['label'] = ( 'p_' === $this->studio_prefix ? 'Vidéo · ' : 'Programme · ' ) . $args['label']; $this->start_controls_section( $this->studio_prefix . $id, $this->studio_args( $args ) ); }
	private function studio_group( $type, $args ) { $args['name'] = $this->studio_prefix . $args['name']; $this->add_group_control( $type, $this->studio_args( $args ) ); }
	private function studio_tabs( $id ) { $this->start_controls_tabs( $this->studio_prefix . $id ); }
	private function studio_tab( $id, $args ) { $this->start_controls_tab( $this->studio_prefix . $id, $args ); }
	protected function register_controls() {
		$this->start_controls_section( 'studio_content', array( 'label' => 'Chaînes et présentation' ) );
		$this->add_control( 'title', array( 'label' => 'Titre général (facultatif)', 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$this->add_control( 'channels_heading', array( 'label' => 'Texte à gauche des chaînes', 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => 'Vos chaînes craft beer', 'dynamic' => array( 'active' => true ), 'description' => 'Laissez vide pour masquer ce texte. Sur mobile, il passe au-dessus des logos.' ) );
		$this->add_control( 'channel_mode', array( 'label' => 'Chaînes proposées', 'type' => Controls_Manager::SELECT, 'options' => array( 'selection' => 'Ma sélection', 'all' => 'Toutes les chaînes actives' ), 'default' => 'selection' ) );
		$this->add_control( 'channels', array( 'label' => 'Choix et ordre des chaînes', 'type' => Controls_Manager::SELECT2, 'multiple' => true, 'options' => BSC_TV_Stations::choices(), 'default' => BSC_TV_Studio::default_channels(), 'condition' => array( 'channel_mode' => 'selection' ) ) );
		$this->add_control( 'initial_station', array( 'label' => 'Chaîne ouverte au chargement', 'type' => Controls_Manager::SELECT, 'options' => BSC_TV_Stations::choices(), 'default' => 'main' ) );
		$repeater = new Elementor\Repeater();
		$repeater->add_control( 'station_id', array( 'label' => 'Chaîne', 'type' => Controls_Manager::SELECT, 'options' => BSC_TV_Stations::choices(), 'default' => 'main' ) );
		$repeater->add_control( 'label', array( 'label' => 'Nom personnalisé (facultatif)', 'type' => Controls_Manager::TEXT ) );
		$repeater->add_control( 'logo', array( 'label' => 'Logo personnalisé (facultatif)', 'type' => Controls_Manager::MEDIA ) );
		$this->add_control( 'channel_identity', array( 'label' => 'Personnaliser les logos et les noms', 'type' => Controls_Manager::REPEATER, 'fields' => $repeater->get_controls(), 'title_field' => '{{{ label || station_id }}}', 'description' => 'Sans remplacement, utilise le logo et le nom définis dans la gestion des chaînes. Les logos World et France sont déjà fournis.' ) );
		$this->end_controls_section();
		$root = '{{WRAPPER}} .bsc-studio';
		$this->start_controls_section( 'studio_channels_heading_style', array( 'label' => 'Texte à gauche des chaînes', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'studio_channels_heading_typography', 'label' => 'Typographie du texte', 'selector' => $root . ' .bsc-studio__channels-heading' ) );
		$this->add_control( 'studio_channels_heading_color', array( 'label' => 'Couleur du texte', 'type' => Controls_Manager::COLOR, 'selectors' => array( $root . ' .bsc-studio__channels-heading' => 'color: {{VALUE}};' ) ) );
		$this->add_responsive_control( 'studio_channels_heading_width', array( 'label' => 'Largeur de la zone de texte', 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px', '%' ), 'range' => array( 'px' => array( 'min' => 80, 'max' => 800 ), '%' => array( 'min' => 10, 'max' => 80 ) ), 'selectors' => array( $root . ' .bsc-studio__channels-heading' => '--studio-heading-width: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'studio_channels_heading_align', array( 'label' => 'Alignement du texte', 'type' => Controls_Manager::SELECT, 'options' => array( 'left' => 'Gauche', 'center' => 'Centre', 'right' => 'Droite' ), 'selectors' => array( $root . ' .bsc-studio__channels-heading' => 'text-align: {{VALUE}};' ) ) );
		$this->add_responsive_control( 'studio_chooser_gap', array( 'label' => 'Espace entre le texte et les chaînes', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 120 ) ), 'selectors' => array( $root . ' .bsc-studio__chooser' => 'gap: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'studio_channels_heading_margin', array( 'label' => 'Marges du texte', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em', '%' ), 'selectors' => array( $root . ' .bsc-studio__channels-heading' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->end_controls_section();
		$this->start_controls_section( 'studio_layout', array( 'label' => 'Disposition et conteneur', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control( 'studio_layout_mode', array( 'label' => 'Disposition', 'type' => Controls_Manager::SELECT, 'options' => array( 'minmax(0, var(--studio-player-width)) minmax(0, 1fr)' => 'Deux colonnes', 'minmax(0, 1fr)' => 'Une colonne' ), 'selectors' => array( $root . ' .bsc-studio__panel' => 'grid-template-columns: {{VALUE}};' ) ) );
		foreach ( array( 'width' => array( 'Largeur de la vidéo (%)', '--studio-player-width', 30, 80, '%' ), 'gap' => array( 'Espace entre vidéo et programme', '--studio-gap', 0, 120, 'px' ) ) as $id => $row ) { $this->add_responsive_control( 'studio_' . $id, array( 'label' => $row[0], 'type' => Controls_Manager::SLIDER, 'size_units' => array( $row[4] ), 'range' => array( $row[4] => array( 'min' => $row[2], 'max' => $row[3] ) ), 'selectors' => array( $root => $row[1] . ': {{SIZE}}{{UNIT}};' ) ) ); }
		$this->add_responsive_control( 'studio_order', array( 'label' => 'Vidéo à gauche / au-dessus', 'type' => Controls_Manager::SELECT, 'options' => array( '0' => 'Oui', '2' => 'Vidéo après le programme' ), 'selectors' => array( $root . ' .bsc-studio__player' => 'order: {{VALUE}};' ) ) );
		foreach ( array( 'background' => 'Fond général', 'color' => 'Couleur générale du texte', 'accent' => 'Couleur d’accent' ) as $key => $label ) { $this->add_control( 'studio_' . $key, array( 'label' => $label, 'type' => Controls_Manager::COLOR, 'selectors' => array( $root => '--studio-' . $key . ': {{VALUE}};' ) ) ); }
		$this->add_responsive_control( 'studio_padding', array( 'label' => 'Marges intérieures', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em', '%' ), 'selectors' => array( $root => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'studio_border', 'selector' => $root ) );
		$this->add_group_control( Group_Control_Box_Shadow::get_type(), array( 'name' => 'studio_shadow', 'selector' => $root ) );
		$this->add_responsive_control( 'studio_radius', array( 'label' => 'Arrondis', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 80 ) ), 'selectors' => array( $root => 'border-radius: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'studio_title_typography', 'selector' => $root . ' .bsc-studio__title' ) );
		$this->add_control( 'studio_title_color', array( 'label' => 'Couleur du titre général', 'type' => Controls_Manager::COLOR, 'selectors' => array( $root . ' .bsc-studio__title' => 'color: {{VALUE}};' ) ) );
		$this->add_control( 'studio_status_color', array( 'label' => 'Couleur des messages de changement', 'type' => Controls_Manager::COLOR, 'selectors' => array( $root => '--studio-status-color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'studio_status_typography', 'label' => 'Messages de changement de chaîne', 'selector' => $root . ' .bsc-studio__status' ) );
		$this->add_responsive_control( 'studio_day_max_height', array( 'label' => 'Hauteur maximale du programme avec défilement (facultatif)', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 250, 'max' => 1800 ) ), 'selectors' => array( $root . ' .bsc-studio__day' => 'max-height: {{SIZE}}{{UNIT}}; overflow-y: auto; scrollbar-width: thin;' ) ) );
		$this->end_controls_section();
		$this->start_controls_section( 'studio_channels_style', array( 'label' => 'Sélecteur de chaînes', 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'studio_labels', array( 'label' => 'Nom à côté du logo', 'type' => Controls_Manager::SELECT, 'options' => array( 'inline' => 'Afficher', 'none' => 'Masquer · logos uniquement' ), 'default' => 'inline', 'selectors' => array( $root . ' .bsc-studio__channel span' => 'display: {{VALUE}};' ) ) );
		$this->add_responsive_control( 'studio_logo_size', array( 'label' => 'Taille des logos', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 24, 'max' => 180 ) ), 'selectors' => array( $root => '--studio-logo-size: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'studio_channel_gap', array( 'label' => 'Espace entre les chaînes', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 60 ) ), 'selectors' => array( $root => '--studio-channel-gap: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'studio_channel_align', array( 'label' => 'Alignement', 'type' => Controls_Manager::SELECT, 'options' => array( 'flex-start' => 'Gauche', 'center' => 'Centre', 'flex-end' => 'Droite' ), 'selectors' => array( $root . ' .bsc-studio__channels' => 'justify-content: {{VALUE}};' ) ) );
		foreach ( array( '' => 'Normal', '-hover' => 'Survol et focus', '-active' => 'Chaîne sélectionnée' ) as $state => $label ) { foreach ( array( 'background' => 'Fond', 'color' => 'Texte', 'border' => 'Contour' ) as $property => $title ) { $this->add_control( 'studio_channel_' . ( $state ? ltrim( $state, '-' ) : 'normal' ) . '_' . $property, array( 'label' => $label . ' · ' . $title, 'type' => Controls_Manager::COLOR, 'selectors' => array( $root => '--studio-channel' . $state . '-' . $property . ': {{VALUE}};' ) ) ); } }
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'studio_channel_typography', 'selector' => $root . ' .bsc-studio__channel' ) );
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'studio_channel_border', 'selector' => $root . ' .bsc-studio__channel', 'exclude' => array( 'color' ) ) );
		$this->add_group_control( Group_Control_Box_Shadow::get_type(), array( 'name' => 'studio_channel_shadow', 'selector' => $root . ' .bsc-studio__channel' ) );
		$this->add_group_control( Group_Control_Border::get_type(), array( 'name' => 'studio_logo_border', 'selector' => $root . ' .bsc-studio__channel img' ) );
		$this->add_group_control( Group_Control_Box_Shadow::get_type(), array( 'name' => 'studio_logo_shadow', 'selector' => $root . ' .bsc-studio__channel img' ) );
		$this->add_responsive_control( 'studio_logo_radius', array( 'label' => 'Arrondis des logos', 'type' => Controls_Manager::SLIDER, 'range' => array( 'px' => array( 'min' => 0, 'max' => 90 ) ), 'selectors' => array( $root . ' .bsc-studio__channel img' => 'border-radius: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'studio_channels_margin', array( 'label' => 'Marges du sélecteur de chaînes', 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', 'em', '%' ), 'selectors' => array( $root . ' .bsc-studio__channels' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) );
		foreach ( array( 'padding' => 'Marges intérieures des boutons', 'border-radius' => 'Arrondis des boutons' ) as $property => $label ) { $this->add_responsive_control( 'studio_channel_' . str_replace( '-', '_', $property ), array( 'label' => $label, 'type' => Controls_Manager::DIMENSIONS, 'size_units' => array( 'px', '%' ), 'selectors' => array( $root . ' .bsc-studio__channel' => $property . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ) ) ); }
		$this->end_controls_section();
		$this->studio_prefix = 'p_'; $this->studio_player_controls();
		$this->studio_prefix = 'd_'; $this->studio_day_controls();
		$this->studio_prefix = '';
	}
	protected function render() { echo BSC_TV_Studio::render( $this->get_settings_for_display() ); }
}
