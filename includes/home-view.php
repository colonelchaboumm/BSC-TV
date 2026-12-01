<?php defined( 'ABSPATH' ) || exit; ?>
<article class="bsc-tv-home__row" data-home-station="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $brand['name'] ); ?>">
	<div class="bsc-tv-home__brand" data-home-brand>
		<a class="bsc-tv-home__logo" href="<?php echo esc_url( $watch ); ?>" aria-label="<?php echo esc_attr( 'Regarder ' . $brand['name'] ); ?>"><?php if ( $brand['logo'] ) : ?><img src="<?php echo esc_url( $brand['logo'] ); ?>" alt="<?php echo esc_attr( $brand['name'] ); ?>" loading="lazy" decoding="async"><?php else : ?><span><?php echo esc_html( $brand['name'] ); ?></span><?php endif; ?></a>
		<?php if ( 'yes' === $config['show_station_name'] ) : ?><p class="bsc-tv-home__station-name"><?php echo esc_html( $brand['name'] ); ?></p><?php endif; ?>
		<?php if ( 'yes' === $config['show_watch_link'] ) : ?><a class="bsc-tv-home__watch" href="<?php echo esc_url( $watch ); ?>"><?php echo esc_html( $config['watch_label'] ); ?><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></a><?php endif; ?>
	</div>
	<div class="bsc-tv-home__programmes<?php echo 'yes' !== $config['show_next'] ? ' bsc-tv-home__programmes--single' : ''; ?>" data-home-programmes>
		<?php if ( $data['enabled'] && $current ) { self::card( $current, 'current', $config, $watch, false, $now ); } else { ?><div class="bsc-tv-home__card bsc-tv-home__card--empty"><div class="bsc-tv-home__card-content"><span class="bsc-tv-home__phase"><?php echo esc_html( $config['current_label'] ); ?></span><p class="bsc-tv-home__empty"><?php echo esc_html( $data['enabled'] ? $config['empty_label'] : $config['disabled_label'] ); ?></p></div></div><?php } ?>
		<?php if ( 'yes' === $config['show_next'] ) { if ( $data['enabled'] && $next ) { self::card( $next, 'next', $config, $watch, ! empty( $current['live'] ), $now ); } else { ?><div class="bsc-tv-home__card bsc-tv-home__card--empty"><div class="bsc-tv-home__card-content"><span class="bsc-tv-home__phase"><?php echo esc_html( $config['next_label'] ); ?></span><p class="bsc-tv-home__empty"><?php echo esc_html( $data['enabled'] ? $config['next_empty_label'] : $config['disabled_label'] ); ?></p></div></div><?php } } ?>
	</div>
</article>
