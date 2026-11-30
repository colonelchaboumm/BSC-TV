(() => {
	'use strict';
	const selector = '[data-bsc-daily-grid]';
	const widgets = new WeakMap();
	const active = new Set();
	const minimumDelay = 8000;
	let elementorBound = false;
	let started = false;
	const now = () => performance.now();
	const number = value => value !== null && value !== '' && typeof value !== 'boolean' && Number.isFinite(Number(value)) ? Number(value) : null;
	const pollDelay = value => Math.max(minimumDelay, Math.min(60000, (number(value) || 30) * 1000));

	function rootsIn(scope) {
		return [...(scope?.matches?.(selector) ? [scope] : []), ...(scope?.querySelectorAll?.(selector) || [])];
	}
	function endpoint(value) {
		try {
			const url = new URL(value, document.baseURI);
			const route = url.searchParams.get('rest_route');
			if (url.origin !== new URL(document.baseURI).origin || !['http:', 'https:'].includes(url.protocol) || url.username || url.password || url.hash) return null;
			if (route !== null ? route.replace(/\/$/, '') !== '/bsc-tv/v1/daily-grid' : !/\/bsc-tv\/v1\/daily-grid\/?$/.test(url.pathname)) return null;
			return url;
		} catch { return null; }
	}
	function isAvailable(state) { return !state.disposed && state.root.isConnected && state.visible && !document.hidden; }
	function hasFocus(state) { return state.content.contains(document.activeElement); }
	function status(state, message) { if (state.status && state.status.textContent !== message) state.status.textContent = message; }
	function hideBrokenImage(event) {
		if (event.target?.tagName === 'IMG') event.target.hidden = true;
	}
	function hideBrokenImages(state) {
		for (const image of state.content.querySelectorAll('img')) if (image.complete && !image.naturalWidth) image.hidden = true;
	}
	function updateNow(state) {
		const start = number(state.root.dataset.gridStart);
		const end = number(state.root.dataset.gridEnd);
		const timestamp = state.serverTime + (now() - state.serverAt) / 1000;
		const inside = start !== null && end > start && timestamp >= start && timestamp < end;
		const ratio = inside ? (timestamp - start) / (end - start) : 0;
		state.root.style.setProperty('--grid-now-left', `${ratio * 100}%`);
		for (const marker of state.content.querySelectorAll('.bsc-daily-grid__now')) marker.hidden = !inside;
		const jump = state.root.querySelector('[data-grid-jump]');
		if (jump) jump.disabled = !inside;
		return inside ? ratio : null;
	}
	function contexts(state) {
		const days = [...state.content.querySelectorAll('[data-grid-day]')];
		return days.length ? days.map(day => ({ key: day.dataset.gridDay, body: day, controls: day, scroll: day.querySelector('.bsc-daily-grid__scroll') })) : [{ key: '', body: state.content, controls: state.root, scroll: state.content.querySelector('.bsc-daily-grid__scroll') }];
	}
	function jumpToNow(state) {
		const ratio = updateNow(state), context = contexts(state)[0];
		const scroll = context?.scroll, track = context?.body.querySelector('.bsc-daily-grid__track'), station = context?.body.querySelector('.bsc-daily-grid__station');
		if (ratio === null || !scroll || !track) return;
		const labelWidth = station?.getBoundingClientRect().width || 0;
		const viewportWidth = Math.max(0, scroll.clientWidth - labelWidth);
		const left = Math.max(0, Math.min(scroll.scrollWidth - scroll.clientWidth, ratio * track.getBoundingClientRect().width - viewportWidth / 3));
		const behavior = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
		if (scroll.scrollTo) scroll.scrollTo({ left, behavior }); else scroll.scrollLeft = left;
		updateNavigation(state);
	}
	function updateNavigation(state) {
		for (const context of contexts(state)) {
			const scroll = context.scroll, maximum = scroll ? Math.max(0, scroll.scrollWidth - scroll.clientWidth) : 0;
			const previous = context.controls.querySelector('[data-grid-prev]'), next = context.controls.querySelector('[data-grid-next]');
			if (previous) previous.disabled = !scroll || scroll.scrollLeft <= 1;
			if (next) next.disabled = !scroll || scroll.scrollLeft >= maximum - 1;
		}
	}
	function scrollPage(state, direction, key) {
		const list = contexts(state), context = key ? list.find(day => day.key === key) : list[0];
		const scroll = context?.scroll;
		if (!scroll) return;
		const station = context.body.querySelector('.bsc-daily-grid__station');
		const width = Math.max(120, (scroll.clientWidth - (station?.getBoundingClientRect().width || 0)) * .85);
		const left = Math.max(0, Math.min(scroll.scrollWidth - scroll.clientWidth, scroll.scrollLeft + direction * width));
		const behavior = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
		if (scroll.scrollTo) scroll.scrollTo({ left, behavior }); else scroll.scrollLeft = left;
		updateNavigation(state);
	}
	function stop(state) {
		window.clearTimeout(state.timer);
		state.timer = null;
		state.controller?.abort();
	}
	function dispose(root) {
		const state = widgets.get(root);
		if (!state || state.disposed) return;
		state.disposed = true;
		stop(state);
		window.clearTimeout(state.focusTimer);
		state.observer?.disconnect();
		state.resizeObserver?.disconnect();
		root.removeEventListener('click', state.click);
		root.removeEventListener('scroll', state.scroll, true);
		root.removeEventListener('error', hideBrokenImage, true);
		state.content.removeEventListener('focusout', state.focusout);
		state.pending = null;
		active.delete(root);
		widgets.delete(root);
	}
	function schedule(state) {
		window.clearTimeout(state.timer);
		if (!isAvailable(state) || state.loading) return;
		const delay = Math.max(0, state.lastRequest + state.poll - now());
		state.timer = window.setTimeout(() => refresh(state), delay);
	}
	function applyData(state, data) {
		if (state.disposed || !state.root.isConnected) return;
		if (data.html !== state.lastHtml && hasFocus(state)) { state.pending = data; return; }
		state.pending = null;
		if (data.html !== state.lastHtml) {
			const positions = new Map(contexts(state).map(day => [day.key, day.scroll?.scrollLeft || 0]));
			state.content.innerHTML = data.html;
			for (const day of contexts(state)) if (day.scroll) day.scroll.scrollLeft = Math.max(0, Math.min(positions.get(day.key) || 0, day.scroll.scrollWidth - day.scroll.clientWidth));
			state.lastHtml = data.html;
			hideBrokenImages(state);
		}
		state.root.dataset.gridDate = data.date;
		state.root.dataset.gridStart = String(data.start);
		state.root.dataset.gridEnd = String(data.end);
		state.root.dataset.gridNow = String(data.server_time);
		state.root.dataset.gridPoll = String(data.poll_after);
		state.serverTime = data.server_time;
		state.serverAt = data.receivedAt;
		state.poll = pollDelay(data.poll_after);
		updateNow(state);
		updateNavigation(state);
	}
	async function refresh(state) {
		if (!state.root.isConnected) { dispose(state.root); return; }
		if (!isAvailable(state) || state.loading) return;
		if (now() - state.lastRequest < minimumDelay) { schedule(state); return; }
		state.loading = true;
		state.lastRequest = now();
		const controller = state.controller = new AbortController();
		const timeout = window.setTimeout(() => controller.abort(), 12000);
		try {
			const response = await fetch(state.url, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal });
			if (!response.ok) throw new Error('Programme unavailable');
			const data = await response.json();
			if (controller.signal.aborted || state.disposed || !state.root.isConnected) return;
			if (typeof data.html !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(data.date) || number(data.start) === null || number(data.end) === null || number(data.end) <= number(data.start) || number(data.server_time) === null) throw new Error('Invalid programme');
			applyData(state, { ...data, start: Number(data.start), end: Number(data.end), server_time: Number(data.server_time), poll_after: Math.max(5, Math.min(60, number(data.poll_after) || 30)), receivedAt: now() });
			status(state, '');
		} catch {
			if (isAvailable(state)) status(state, 'Actualisation indisponible. Nouvelle tentative automatique.');
		} finally {
			window.clearTimeout(timeout);
			if (state.controller === controller) state.controller = null;
			state.loading = false;
			schedule(state);
		}
	}
	function resume(state) {
		if (!isAvailable(state)) { stop(state); return; }
		updateNow(state);
		if (state.pending && !hasFocus(state)) applyData(state, state.pending);
		refresh(state);
	}
	function init(root) {
		if (widgets.has(root)) return widgets.get(root);
		const content = root.querySelector('[data-grid-content]');
		const url = endpoint(root.dataset.bscDailyGrid);
		if (!content || !url) return null;
		const state = { root, content, url, status: root.querySelector('[data-grid-status]'), visible: !window.IntersectionObserver, disposed: false, loading: false, lastRequest: -Infinity, lastHtml: content.innerHTML, poll: pollDelay(root.dataset.gridPoll), serverTime: number(root.dataset.gridNow) || Date.now() / 1000, serverAt: now(), pending: null };
		widgets.set(root, state);
		active.add(root);
		state.click = event => {
			const jump = event.target.closest?.('[data-grid-jump]');
			const button = event.target.closest?.('[data-grid-direction]');
			const date = button?.closest?.('[data-grid-day]')?.dataset.gridDay;
			if ((jump || button) && state.pending && !hasFocus(state)) applyData(state, state.pending);
			if (jump) jumpToNow(state);
			if (button && !button.disabled) scrollPage(state, button.dataset.gridDirection === 'next' ? 1 : -1, date);
		};
		state.scroll = event => { if (event.target.matches?.('.bsc-daily-grid__scroll')) updateNavigation(state); };
		state.focusout = () => {
			window.clearTimeout(state.focusTimer);
			state.focusTimer = window.setTimeout(() => { if (isAvailable(state) && state.pending && !hasFocus(state)) applyData(state, state.pending); }, 0);
		};
		root.addEventListener('click', state.click);
		root.addEventListener('scroll', state.scroll, true);
		root.addEventListener('error', hideBrokenImage, true);
		content.addEventListener('focusout', state.focusout);
		hideBrokenImages(state);
		updateNow(state);
		updateNavigation(state);
		if (window.ResizeObserver) { state.resizeObserver = new window.ResizeObserver(() => updateNavigation(state)); state.resizeObserver.observe(root); }
		if (window.IntersectionObserver) {
			state.observer = new window.IntersectionObserver(entries => {
				if (!root.isConnected) { dispose(root); return; }
				state.visible = entries.some(entry => entry.target === root && entry.isIntersecting);
				resume(state);
			}, { rootMargin: '100px' });
			state.observer.observe(root);
		} else resume(state);
		return state;
	}
	function scan(scope) { for (const root of rootsIn(scope)) init(root); }
	function cleanup() { for (const root of active) if (!root.isConnected) dispose(root); }
	function bindElementor() {
		if (elementorBound || !window.elementorFrontend?.hooks) return;
		window.elementorFrontend.hooks.addAction('frontend/element_ready/bsc-tv-daily-grid.default', scope => { cleanup(); scan(scope?.[0] || scope || document); });
		elementorBound = true;
	}
	function start() {
		if (started) return;
		started = true;
		scan(document);
		bindElementor();
		window.addEventListener('elementor/frontend/init', bindElementor);
		window.jQuery?.(window).on('elementor/frontend/init.bscDailyGrid', bindElementor);
		document.addEventListener('visibilitychange', () => { cleanup(); bindElementor(); for (const root of active) resume(widgets.get(root)); });
		window.addEventListener('resize', () => { for (const root of active) updateNavigation(widgets.get(root)); });
		if (window.MutationObserver) {
			new window.MutationObserver(records => {
				cleanup();
				for (const record of records) for (const node of record.addedNodes) if (node.nodeType === 1) scan(node);
			}).observe(document.documentElement, { childList: true, subtree: true });
		}
		window.setInterval(() => {
			cleanup();
			bindElementor();
			if (!window.MutationObserver) scan(document);
			if (!document.hidden) for (const root of active) { const state = widgets.get(root); if (state.visible) { updateNow(state); updateNavigation(state); } }
		}, 15000);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true }); else start();
})();
