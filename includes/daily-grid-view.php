<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ( 'yes' === $config['show_date'] ) : ?><p class="bsc-daily-grid__date"><time datetime="<?php echo esc_attr( wp_date( 'Y-m-d', $bounds[0] ) ); ?>"><?php echo esc_html( wp_date( 'l j F Y', $bounds[0] ) ); ?></time><span><?php echo esc_html( wp_timezone_string() ); ?></span></p><?php endif; ?>
<div class="bsc-daily-grid__scroll" role="region" tabindex="0" aria-label="<?php echo esc_attr( 'Grille du ' . wp_date( 'd/m/Y', $bounds[0] ) . ', défilement horizontal' ); ?>">
	<div class="bsc-daily-grid__canvas" style="--grid-hours:<?php echo esc_attr( $span / HOUR_IN_SECONDS ); ?>;">
		<div class="bsc-daily-grid__axis"><div class="bsc-daily-grid__corner">Chaînes</div><div class="bsc-daily-grid__hours">
			<?php for ( $hour = $bounds[0]; $hour < $bounds[1]; $hour += HOUR_IN_SECONDS ) : ?><time class="bsc-daily-grid__hour" style="--grid-left:<?php echo esc_attr( self::percent( 100 * ( $hour - $bounds[0] ) / $span ) ); ?>;" datetime="<?php echo esc_attr( gmdate( DATE_ATOM, $hour ) ); ?>" title="<?php echo esc_attr( wp_date( 'd/m/Y H:i T', $hour ) ); ?>"><?php echo esc_html( wp_date( 'H:i', $hour ) ); ?></time><?php endfor; ?>
			<?php if ( 'yes' === $config['show_now'] ) : ?><span class="bsc-daily-grid__now" aria-hidden="true"></span><?php endif; ?>
		</div></div>
		<?php foreach ( $rows as $station => $data ) :
			$brand = BSC_TV_Stations::brand( $station );
			$prefix = 'fr' === $station ? 'fr' : 'world';
			$watch_url = in_array( $station, array( 'main', 'fr' ), true ) ? $config[ $prefix . '_watch_url' ] : $brand['url'];
			$logo = in_array( $station, array( 'main', 'fr' ), true ) ? $config[ $prefix . '_logo' ] : $brand['logo'];
			$items = empty( $data['enabled'] ) ? array() : array_filter( $data['items'], static function ( $item ) use ( $config ) { return ( 'yes' === $config['show_past'] || 'past' !== $item['phase'] ) && ( 'yes' === $config['show_music'] || empty( $item['music'] ) ); } );
			$live = false;
			foreach ( $items as $item ) { if ( ! empty( $item['on_air'] ) && ! empty( $item['live'] ) ) { $live = true; } }
			?>
			<div class="bsc-daily-grid__row" data-grid-station="<?php echo esc_attr( $station ); ?>">
				<a class="bsc-daily-grid__station" href="<?php echo esc_url( $watch_url ); ?>"><img class="bsc-daily-grid__logo" src="<?php echo esc_url( $logo ); ?>" alt="" loading="lazy" decoding="async"><span class="bsc-daily-grid__station-name"><?php echo esc_html( $brand['name'] ); ?></span></a>
				<div class="bsc-daily-grid__track" role="group" aria-label="<?php echo esc_attr( $brand['name'] ); ?>">
					<?php if ( ! $data['enabled'] || ! $items ) : ?><p class="bsc-daily-grid__empty"><?php echo esc_html( $data['enabled'] ? 'Programmation non encore disponible pour cette journée.' : 'Cette chaîne est désactivée.' ); ?></p><?php endif; ?>
					<?php foreach ( $items as $item ) :
						$start = max( $bounds[0], $item['display_start'] );
						$end = min( $bounds[1], $item['display_end'] );
						if ( $end <= $start ) { continue; }
						$phase = ! empty( $item['on_air'] ) ? 'current' : $item['phase'];
						$is_live = ! empty( $item['live'] ) && ! empty( $item['on_air'] );
						$music = ! empty( $item['music'] );
						$label = $is_live ? 'LIVE' : ( $music ? 'Musique' : ( 'current' === $phase ? 'En cours' : ( 'past' === $phase ? 'Diffusé' : 'À venir' ) ) );
						$href = 'watch' === $config['link_mode'] ? $watch_url : ( 'source' === $config['link_mode'] ? BSC_TV_Content::url( $item['url'] ?? '' ) : '' );
						$tag = $href ? 'a' : 'div';
						$format = ! empty( $item['end'] ) && $end - $start < MINUTE_IN_SECONDS ? 'H:i:s' : 'H:i';
						$times = wp_date( $format, $start ) . ' – ' . ( $item['end'] ? wp_date( $format, $end ) : 'En direct' );
						$creator = $item['creator'] ?: ( $item['channel'] ?? '' );
						$profile = BSC_TV_Content::url( $item['profile_url'] ?? '' );
						$description = $item['title'] . ' · ' . $times . ( ! empty( $item['continued'] ) ? ' · Suite du programme précédent' : '' );
						?>
						<article class="bsc-daily-grid__item bsc-daily-grid__item--<?php echo esc_attr( $phase ); ?><?php echo $music ? ' bsc-daily-grid__item--music' : ''; ?><?php echo $is_live ? ' bsc-daily-grid__item--live' : ''; ?>" data-grid-key="<?php echo esc_attr( $station . ':' . $item['key'] . ':' . $item['start'] ); ?>" style="--grid-left:<?php echo esc_attr( self::percent( 100 * ( $start - $bounds[0] ) / $span ) ); ?>;--grid-width:<?php echo esc_attr( self::percent( 100 * ( $end - $start ) / $span ) ); ?>;"<?php echo ! empty( $item['on_air'] ) ? ' aria-current="true"' : ''; ?> title="<?php echo esc_attr( $description ); ?>">
							<<?php echo $tag; ?> class="bsc-daily-grid__link"<?php if ( $href ) : ?> href="<?php echo esc_url( $href ); ?>"<?php echo 'source' === $config['link_mode'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?><?php endif; ?> aria-label="<?php echo esc_attr( $description ); ?>">
								<span class="bsc-daily-grid__badge"><?php echo esc_html( $label ); ?></span><span class="bsc-daily-grid__times"><?php echo esc_html( $times ); ?></span>
								<?php if ( 'yes' === $config['show_images'] && ! empty( $item['image'] ) ) : ?><img class="bsc-daily-grid__image" src="<?php echo esc_url( $item['image'] ); ?>" alt="" loading="lazy" decoding="async"><?php endif; ?>
								<h3 class="bsc-daily-grid__title"><?php echo esc_html( $item['title'] ); ?></h3>
							</<?php echo $tag; ?>>
							<?php if ( 'yes' === $config['show_creators'] && $creator ) : ?><p class="bsc-daily-grid__creator"><?php if ( $profile ) : ?><a href="<?php echo esc_url( $profile ); ?>"><?php echo esc_html( $creator ); ?></a><?php else : ?><?php echo esc_html( $creator ); ?><?php endif; ?></p><?php endif; ?>
						</article>
					<?php endforeach; ?>
					<?php if ( 'yes' === $config['show_now'] ) : ?><span class="bsc-daily-grid__now" aria-hidden="true"></span><?php endif; ?>
				</div>
			</div>
			<?php if ( ! empty( $data['partial'] ) ) : ?><p class="bsc-daily-grid__notice"><?php echo esc_html( $brand['name'] . ' : la grille préparée est encore partielle pour cette journée. Les prochains passages de préparation compléteront la suite.' ); ?></p><?php endif; ?>
			<?php if ( $live ) : ?><p class="bsc-daily-grid__notice"><?php echo esc_html( $brand['name'] . ' : direct en cours, les programmes suivants reprendront selon la grille à sa fin.' ); ?></p><?php endif; ?>
		<?php endforeach; ?>
	</div>
</div>
