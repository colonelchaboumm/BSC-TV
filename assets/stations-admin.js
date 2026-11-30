(() => {
	'use strict';
	for (const button of document.querySelectorAll('[data-station-logo-choose]')) {
		button.addEventListener('click', () => {
			if (!window.wp?.media) return;
			const frame = window.wp.media({ title: 'Logo de la chaîne TV', library: { type: 'image' }, multiple: false });
			frame.on('select', () => {
				const file = frame.state().get('selection').first().toJSON();
				button.closest('[data-station-logo]').querySelector('input').value = file.url || '';
			});
			frame.open();
		});
	}
})();
