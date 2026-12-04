(() => {
	'use strict';
	const selector = '[data-bsc-tv-guide]';
	const guides = new WeakMap();
	const active = new Set();
	let elementorBound = false;

	function showGroups({ content, groupsVisible }) {
		const groups = content.querySelectorAll('[data-guide-week]');
		groups.forEach((group, index) => { group.hidden = index >= groupsVisible; });
		const button = content.querySelector('[data-guide-more]');
		if (!button) return;
		const days = groups[groupsVisible]?.querySelectorAll('[data-guide-day]').length || 0;
		button.hidden = days === 0;
		button.textContent = days === 1 ? 'Afficher la prochaine date' : `Afficher les ${days} prochaines dates`;
	}
	function hideBrokenImage(event) {
		if (event.target instanceof HTMLImageElement) event.target.hidden = true;
	}
	function dispose(root) {
		const state = guides.get(root);
		if (!state || state.disposed) return;
		state.disposed = true;
		state.controller?.abort();
		state.observer?.disconnect();
		window.clearTimeout(state.focusTimer);
		root.removeEventListener('error', hideBrokenImage, true);
		state.content.removeEventListener('click', state.click);
		state.content.removeEventListener('focusout', state.focusout);
		state.pending = null;
		active.delete(root);
		guides.delete(root);
	}
	function init(root) {
		if (guides.has(root)) return guides.get(root);
		const content = root.querySelector('[data-guide-content]');
		if (!content) return null;
		let url;
		try {
			url = new URL(root.dataset.bscTvGuide, document.baseURI);
			if (url.origin !== new URL(document.baseURI).origin || !['http:', 'https:'].includes(url.protocol) || !(/\/bsc-tv\/v1\/programme\/?$/.test(url.pathname) || url.searchParams.get('rest_route') === '/bsc-tv/v1/programme')) return null;
		} catch { return null; }
		const state = { root, content, url, loading: false, disposed: false, lastRequest: -Infinity, lastHtml: content.innerHTML, groupsVisible: 1, visible: !window.IntersectionObserver, pending: null };
		guides.set(root, state);
		active.add(root);
		root.addEventListener('error', hideBrokenImage, true);
		state.click = event => {
			if (!event.target.closest('[data-guide-more]')) return;
			const nextDate = content.querySelector('[data-guide-week][hidden] [data-guide-date]');
			if (!nextDate) return;
			state.groupsVisible += 1;
			showGroups(state);
			nextDate.focus();
		};
		content.addEventListener('click', state.click);
		state.focusout = () => {
			window.clearTimeout(state.focusTimer);
			state.focusTimer = window.setTimeout(() => {
				if (state.pending !== null && !content.contains(document.activeElement)) applyData(state, state.pending);
			}, 0);
		};
		content.addEventListener('focusout', state.focusout);
		for (const image of content.querySelectorAll('img')) if (image.complete && !image.naturalWidth) image.hidden = true;
		showGroups(state);
		if (window.IntersectionObserver) {
			state.observer = new window.IntersectionObserver(entries => {
				if (!root.isConnected) { dispose(root); return; }
				state.visible = entries.some(entry => entry.isIntersecting);
				if (state.visible) refresh(root);
			}, { rootMargin: '200px' });
			state.observer.observe(root);
		}
		return state;
	}
	function applyData(state, html) {
		if (state.disposed || !state.root.isConnected) return;
		const { content } = state;
		if (content.contains(document.activeElement)) { state.pending = html; return; }
		state.pending = null;
		if (state.lastHtml === html) return;
		const scrolls = new Map(Array.from(content.querySelectorAll('[data-guide-day]'), day => [day.dataset.guideDay, day.querySelector('.bsc-guide__scroll')?.scrollLeft || 0]));
		content.innerHTML = html;
		showGroups(state);
		for (const day of content.querySelectorAll('[data-guide-day]')) {
			const grid = day.querySelector('.bsc-guide__scroll');
			if (grid) grid.scrollLeft = scrolls.get(day.dataset.guideDay) || 0;
		}
		state.lastHtml = html;
	}
	async function refresh(root) {
		if (!root.isConnected) { dispose(root); return; }
		const state = init(root);
		if (!state || state.loading || state.disposed || !state.visible || document.hidden) return;
		if (performance.now() - state.lastRequest < 5000) return;
		state.loading = true;
		state.lastRequest = performance.now();
		const controller = state.controller = new AbortController();
		const timeout = window.setTimeout(() => controller.abort(), 12000);
		try {
			const response = await fetch(state.url, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
			if (!response.ok) return;
			const data = await response.json();
			if (state.disposed || !root.isConnected || typeof data.html !== 'string') return;
			if (state.lastHtml === data.html) { state.pending = null; return; }
			applyData(state, data.html);
		} catch {
			// Keep the visible schedule until WordPress is available again.
		} finally {
			window.clearTimeout(timeout);
			state.loading = false;
		}
	}
	function rootsIn(scope) { return [...(scope.matches?.(selector) ? [scope] : []), ...scope.querySelectorAll(selector)]; }
	function refreshAll() {
		for (const root of active) if (!root.isConnected) dispose(root);
		if (!document.hidden) for (const root of rootsIn(document)) refresh(root);
	}
	function bindElementor() {
		if (elementorBound || !window.elementorFrontend?.hooks) return;
		window.elementorFrontend.hooks.addAction('frontend/element_ready/bsc-tv-guide.default', scope => {
			for (const root of rootsIn(scope[0] || document)) { init(root); refresh(root); }
		});
		elementorBound = true;
	}
	function start() {
		refreshAll();
		bindElementor();
		window.jQuery?.(window).on('elementor/frontend/init', bindElementor);
		window.setInterval(refreshAll, 60000);
		document.addEventListener('visibilitychange', refreshAll);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true }); else start();
})();
