<?php
/** Four calendar dates read from real saved clocks, without time travel. */
define( 'WP_ADMIN', true );
require __DIR__ . '/daily-grid-integration.php';
$checks = 0;
function calendar_check( $value, $message ) { global $checks; ++$checks; if ( ! $value ) { throw new RuntimeException( $message ); } }
$now = time(); $calendar_end = BSC_TV_Player::day_bounds( $now, wp_timezone_string(), 4 )[1];
foreach ( array( 'main', 'fr' ) as $station ) { BSC_TV_Stations::run( $station, static function () {
	update_option( BSC_TV_Stations::key( BSC_TV_Player::SETTINGS ), array( 'enabled' => true, 'short_programmes' => 'mixed', 'repeat_hours' => 0 ), false );
} ); }
$defaults = BSC_TV_Daily_Grid::config( array() );
calendar_check( 4 === $defaults['days'] && 'all' === $defaults['station'] && 'yes' === $defaults['hide_empty_days'], 'The rebuilt grid defaults to all stations and today plus three future dates' );
$grid = BSC_TV_Daily_Grid::programme( $defaults, $now ); $dom = grid_dom( $grid['html'] );
calendar_check( 4 === count( $grid['dates'] ) && 4 === $dom->query( '//*[@data-grid-day]' )->length, 'The public view has four separate dated daily sections' );
calendar_check( 8 === $dom->query( '//*[@data-grid-station]' )->length, 'World and France occupy one row each on every date' );
calendar_check( 8 === $dom->query( '//button[@data-grid-direction]' )->length && 4 === $dom->query( '//*[@tabindex="0" and ' . grid_class( 'bsc-daily-grid__scroll' ) . ']' )->length, 'Every daily timeline has independent arrows and keyboard scrolling' );
calendar_check( 3 === $dom->query( '//*[' . grid_class( 'bsc-daily-grid__now' ) . ']' )->length, 'Only the current date has the shared now-marker for its axis and two station rows' );
foreach ( array( 'main', 'fr' ) as $station ) {
	BSC_TV_Stations::run( $station, static function () use ( $now, $calendar_end, $station ) {
		BSC_TV_Player::snapshot( $now );
		$before = get_option( BSC_TV_Stations::key( BSC_TV_Player::STATE ) );
		$days = BSC_TV_Player::calendar_snapshots( $now, 4 );
		$after = get_option( BSC_TV_Stations::key( BSC_TV_Player::STATE ) );
		calendar_check( $before === $after, $station . ': reading future dates never advances or rewrites the real broadcast clock' );
		$legacy = $before; unset( $legacy['plan_until'] );
		$legacy['plan'] = array_values( array_filter( $legacy['plan'], static function ( $row ) use ( $now ) { return $row['start'] < $now + 48 * HOUR_IN_SECONDS; } ) );
		$extended = BSC_TV_Player_Schedule::replenish( $legacy, BSC_TV_Player::media(), BSC_TV_Player::settings(), $now );
		calendar_check( $legacy['plan'] === array_slice( $extended['plan'], 0, count( $legacy['plan'] ) ) && end( $extended['plan'] )['end'] >= $calendar_end, $station . ': extending an older shorter queue preserves every saved timestamp' );
		calendar_check( count( $days ) === 4 && end( $after['plan'] )['end'] >= $calendar_end, $station . ': actual prepared programming reaches the end of the fourth calendar date' );
		$actual = BSC_TV_Player::day_snapshot( $now ); $first = reset( $days );
		calendar_check( $actual['items'] === $first['items'], $station . ': the first day is identical to the existing programme-of-the-day widget' );
		foreach ( array_values( $days ) as $i => $day ) {
			calendar_check( ! empty( $day['items'] ), $station . ': date ' . $i . ' contains real scheduled programmes' );
			if ( $i ) { calendar_check( ! array_filter( $day['items'], static function ( $item ) { return $item['on_air'] || 'current' === $item['phase']; } ), $station . ': a future day never labels its programmes as on air' ); }
			foreach ( $day['items'] as $item ) { calendar_check( $item['display_start'] >= $day['day_start'] && $item['display_end'] <= $day['day_end'], $station . ': cross-midnight programmes are clipped to their display date' ); }
		}
	} );
}
$request = new WP_REST_Request( 'GET', '/bsc-tv/v1/daily-grid' );
// Exercise a real current programme crossing midnight; the normal half-hour fixture never does.
BSC_TV_Stations::run( 'main', static function () use ( $now ) {
	$saved = get_option( BSC_TV_Player::STATE ); $clock = $saved;
	$late = BSC_TV_Player::day_bounds( $now, wp_timezone_string() )[1] - 300;
	$clock['vod']['start'] = $late; $clock['vod']['end'] = $late + 1800;
	$clock['plan'] = array(); $clock['aired'] = array();
	try {
		update_option( BSC_TV_Player::STATE, $clock, false );
		$dates = array_values( BSC_TV_Player::calendar_snapshots( $late, 4 ) );
		$continuation = array_values( array_filter( $dates[1]['items'], static function ( $item ) use ( $clock ) { return $item['start'] === $clock['vod']['start'] && $item['key'] === $clock['vod']['key']; } ) );
		calendar_check( count( $continuation ) === 1 && $continuation[0]['continued'] && 'future' === $continuation[0]['phase'] && ! $continuation[0]['on_air'], 'Tomorrow retains a midnight continuation without claiming it is on air today' );
		calendar_check( count( array_filter( $dates[0]['items'], static function ( $item ) { return $item['on_air']; } ) ) === 1, 'Only today marks the cross-midnight programme as current' );
	} finally { update_option( BSC_TV_Player::STATE, $saved, false ); }
} );
$request->set_param( 'days', 4 ); $response = rest_do_request( $request );
calendar_check( 200 === $response->get_status() && 4 === count( $response->get_data()['dates'] ), 'The REST refresh also returns all four dated grids' );
foreach ( array( 0, 5, 'bad', array( 4 ) ) as $bad ) { $request->set_param( 'days', $bad ); calendar_check( 400 === rest_do_request( $request )->get_status(), 'Invalid date counts are rejected before rendering' ); }
$single = BSC_TV_Daily_Grid::programme( array( 'station' => 'main', 'days' => 1 ), $now );
calendar_check( 1 === count( $single['dates'] ) && false === strpos( $single['html'], 'data-grid-day=' ), 'The original one-day presentation remains selectable' );
$no_music = BSC_TV_Daily_Grid::programme( array( 'days' => 4, 'show_music' => 'no' ), $now );
calendar_check( false === strpos( $no_music['html'], 'bsc-daily-grid__item--music' ), 'Music visibility applies consistently to every date' );
$disabled_saved = get_option( BSC_TV_Player::SETTINGS . '_station_fr' );
update_option( BSC_TV_Player::SETTINGS . '_station_fr', array( 'enabled' => false ), false );
$disabled = BSC_TV_Daily_Grid::programme( array( 'station' => 'fr', 'days' => 4, 'hide_empty_days' => 'yes' ), $now );
calendar_check( 1 === count( $disabled['dates'] ) && false === strpos( $disabled['html'], 'data-grid-key=' ), 'Empty future dates are hidden and a disabled station exposes no saved programmes' );
$visible_empty = BSC_TV_Daily_Grid::programme( array( 'station' => 'fr', 'days' => 4, 'hide_empty_days' => 'no' ), $now );
calendar_check( 4 === count( $visible_empty['dates'] ), 'Showing all four empty dates remains an explicit display option' );
update_option( BSC_TV_Player::SETTINGS . '_station_fr', $disabled_saved, false );

foreach ( array( '2027-03-26 22:30:00' => 23, '2027-10-29 22:30:00' => 25 ) as $date => $hours ) {
	$timestamp = ( new DateTimeImmutable( $date, new DateTimeZone( 'Europe/Paris' ) ) )->getTimestamp();
	$bounds = BSC_TV_Player::day_bounds( $timestamp, 'Europe/Paris', 4 );
	calendar_check( $bounds[1] === BSC_TV_Player_Schedule::horizon( $timestamp, 'Europe/Paris' ), 'The four-day preparation ends at local midnight over the ' . $hours . '-hour clock change' );
	$groups = BSC_TV_Player_Schedule::days( array(), $timestamp, 'Europe/Paris', 4 );
	calendar_check( 4 === count( $groups ) && in_array( $hours * HOUR_IN_SECONDS, array_map( static function ( $group ) { return $group['end'] - $group['start']; }, $groups ), true ), 'The four-day timeline preserves the real ' . $hours . '-hour date' );
}
$widget = Elementor\Plugin::instance()->widgets_manager->get_widget_types( 'bsc-tv-daily-grid' ); $stack = $widget->get_stack( false ); $controls = $stack['controls'] + ( $stack['style_controls'] ?? array() );
calendar_check( isset( $controls['days'], $controls['hide_empty_days'], $controls['grid_day_gap'], $controls['grid_day_title_typography_font_size'], $controls['grid_day_title_color'] ), 'Elementor exposes duration, empty-date visibility, spacing and daily-heading styles' );
calendar_check( ! count( $requests ), 'No future view performs a platform search or import' );
if ( getenv( 'BSC_TV_FOUR_DAY_PREVIEW' ) ) {
	$folder = getenv( 'BSC_TV_FOUR_DAY_PREVIEW' );
	file_put_contents( $folder . '/programme.json', wp_json_encode( $grid ) );
	file_put_contents( $folder . '/fragment.html', BSC_TV_Daily_Grid::render( array() ) );
}
echo "OK {$checks} four-day grid and clock checks.\n";
