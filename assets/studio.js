(() => {
	'use strict';
	const instances = new Map();
	const endpoint = (value, route) => {
		try { const url = new URL(value, document.baseURI); return url.origin === location.origin && ['http:', 'https:'].includes(url.protocol) && (url.pathname.replace(/\/$/, '').endsWith(`/bsc-tv/v1/${route}`) || url.searchParams.get('rest_route') === `/bsc-tv/v1/${route}`) ? url : null; } catch { return null; }
	};
	const lifecycle = (root, action, detail = {}) => {
		for (const name of ['player', 'day']) window.BSCTVStudioLifecycle?.[name]?.[action]?.(root, detail);
	};
	class Studio {
		constructor(root) {
			this.root = root; this.panel = root.querySelector('[data-studio-panel]'); this.status = root.querySelector('[data-studio-status]');
			this.buttons = [...root.querySelectorAll('[data-studio-channel]')]; this.station = root.dataset.studioStation;
			this.url = endpoint(root.dataset.bscStudio, 'studio'); this.generation = 0;
			try { this.options = JSON.parse(root.dataset.studioOptions); } catch { return; }
			if (!this.url || !this.panel || !this.status || !this.options || typeof this.options !== 'object' || Array.isArray(this.options)) return;
			this.click = event => { const button = event.target.closest('[data-studio-channel]'); if (this.buttons.includes(button)) this.change(button); };
			this.keys = event => {
				const index = this.buttons.indexOf(event.target); if (index < 0) return;
				if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); if (!event.repeat) this.change(this.buttons[index]); return; }
				let next;
				if (event.key === 'ArrowRight') next = (index + 1) % this.buttons.length;
				if (event.key === 'ArrowLeft') next = (index - 1 + this.buttons.length) % this.buttons.length;
				if (event.key === 'Home') next = 0; if (event.key === 'End') next = this.buttons.length - 1;
				if (next !== undefined) { event.preventDefault(); this.buttons.forEach(button => { button.tabIndex = -1; }); this.buttons[next].tabIndex = 0; this.buttons[next].focus(); }
			};
			root.addEventListener('click', this.click); root.addEventListener('keydown', this.keys);
			lifecycle(root, 'mount');
			// The URL also restores the requested tab when a page cache served another initial channel.
			const requested = new URL(location.href).searchParams.get('bsc_tv_channel');
			const target = this.buttons.find(button => button.dataset.studioChannel === requested);
			if (target && requested !== this.station) this.change(target);
		}
		async change(button) {
			if (this.disposed || !this.url) return;
			const station = button.dataset.studioChannel;
			this.controller?.abort(); const generation = ++this.generation;
			if (station === this.station) { this.pending = false; this.status.textContent = ''; this.busy(false); return; }
			const controller = new AbortController(); this.controller = controller; const timeout = setTimeout(() => controller.abort(), 15000);
			this.pending = true; this.busy(true, station); this.status.textContent = 'Changement de chaîne…';
			try {
				const response = await fetch(this.url.toString(), { method: 'POST', credentials: 'same-origin', cache: 'no-store', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ station, options: this.options }), signal: controller.signal });
				if (!response.ok) throw new Error('Unavailable');
				const data = await response.json();
				if (this.disposed || generation !== this.generation || !this.root.isConnected) return;
				if (data.station !== station || typeof data.html !== 'string' || data.html.length > 1000000) throw new Error('Invalid response');
				const template = document.createElement('template'); template.innerHTML = data.html;
				const player = template.content.querySelector('[data-bsc-player]'), day = template.content.querySelector('[data-bsc-day]');
				const playerURL = player && endpoint(player.dataset.bscPlayer, 'player'), dayURL = day && endpoint(day.dataset.bscDay, 'day');
				if (!playerURL || !dayURL || playerURL.searchParams.get('station') !== station || dayURL.searchParams.get('station') !== station) throw new Error('Mismatched channel');
				// wp_unique_id restarts per HTTP request. Keep AJAX fragments unique across widgets.
				const ids = new Map();
				for (const element of template.content.querySelectorAll('[id]')) { const old = element.id; element.id = `${this.panel.id}-${generation}-${old}`; ids.set(old, element.id); }
				for (const element of template.content.querySelectorAll('[aria-controls], [aria-labelledby], [aria-describedby], [for]')) {
					for (const name of ['aria-controls', 'aria-labelledby', 'aria-describedby', 'for']) if (element.hasAttribute(name)) element.setAttribute(name, element.getAttribute(name).split(/\s+/).map(id => ids.get(id) || id).join(' '));
				}
				const playback = {};
				// Synchronous disposal destroys the old provider and local audio before mounting the next one.
				lifecycle(this.root, 'unmount', { playback });
				this.panel.replaceChildren(template.content);
				this.station = station; this.root.dataset.studioStation = station;
				try { const address = new URL(location.href); address.searchParams.set('bsc_tv_channel', station); history.replaceState(history.state, '', address); } catch { /* Navigation state must not interrupt playback. */ }
				for (const item of this.buttons) { const selected = item === button; item.setAttribute('aria-selected', String(selected)); item.tabIndex = selected ? 0 : -1; }
				this.panel.setAttribute('aria-labelledby', button.id);
				lifecycle(this.root, 'mount', { playback, play: this.options.p_start_mode === 'auto' || !!playback.joined });
				this.status.textContent = `${typeof data.name === 'string' ? data.name : button.textContent.trim()} · programme du jour actualisé.`;
			} catch {
				if (!this.disposed && generation === this.generation) this.status.textContent = 'Changement indisponible. La chaîne actuelle reste affichée ; réessayez.';
			} finally {
				clearTimeout(timeout);
				if (!this.disposed && generation === this.generation) { this.pending = false; this.busy(false); }
			}
		}
		busy(value, station = '') {
			this.panel.setAttribute('aria-busy', String(value));
			for (const button of this.buttons) button.classList.toggle('is-loading', value && button.dataset.studioChannel === station);
		}
		dispose() {
			if (this.disposed) return; this.disposed = true; ++this.generation; this.controller?.abort();
			this.root.removeEventListener('click', this.click); this.root.removeEventListener('keydown', this.keys);
			lifecycle(this.root, 'unmount'); instances.delete(this.root);
		}
	}
	function init(scope = document) {
		for (const [root, instance] of instances) if (!root.isConnected) instance.dispose();
		const roots = [...scope.querySelectorAll('[data-bsc-studio]')]; if (scope.matches?.('[data-bsc-studio]')) roots.unshift(scope);
		for (const root of roots) if (!instances.has(root)) instances.set(root, new Studio(root));
	}
	let bound = false;
	function bindElementor() {
		if (bound || !window.elementorFrontend?.hooks) return;
		window.elementorFrontend.hooks.addAction('frontend/element_ready/bsc-tv-studio.default', scope => init(scope[0] || document)); bound = true;
	}
	function start() {
		init(); bindElementor(); window.jQuery?.(window).on('elementor/frontend/init', bindElementor);
		if (window.MutationObserver && document.body) new MutationObserver(() => { for (const [root, instance] of instances) if (!root.isConnected) instance.dispose(); }).observe(document.body, { childList: true, subtree: true });
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true }); else start();
})();
