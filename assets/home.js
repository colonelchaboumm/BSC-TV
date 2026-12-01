(() => {
	'use strict';
	const instances = new WeakMap(), active = new Set();
	class HomeTV {
		constructor(root) {
			this.root = root; this.content = root.querySelector('[data-home-rows]'); this.status = root.querySelector('[data-home-status]');
			try {
				this.url = new URL(root.dataset.bscTvHome, document.baseURI);
				if (this.url.origin !== new URL(document.baseURI).origin || !['http:', 'https:'].includes(this.url.protocol) || !(/\/bsc-tv\/v1\/home\/?$/.test(this.url.pathname) || this.url.searchParams.get('rest_route') === '/bsc-tv/v1/home')) return;
				this.options = JSON.parse(root.dataset.homeOptions || '{}');
				if (!this.content || !this.status || !this.options || Array.isArray(this.options) || typeof this.options !== 'object') return;
			} catch { return; }
			this.visible = !window.IntersectionObserver; this.lastRequest = -Infinity; this.disposed = false;
			this.visibility = () => { if (document.hidden) window.clearTimeout(this.timer); else if (this.visible) this.refresh(); };
			this.focusout = () => queueMicrotask(() => { if (this.pending && !this.disposed) this.apply(this.pending); });
			document.addEventListener('visibilitychange', this.visibility); this.content.addEventListener('focusout', this.focusout);
			active.add(this);
			if (window.IntersectionObserver) {
				this.observer = new IntersectionObserver(entries => {
					this.visible = entries.some(entry => entry.isIntersecting);
					if (this.visible) this.refresh(); else window.clearTimeout(this.timer);
				}, {rootMargin:'200px'}); this.observer.observe(root);
			} else this.refresh();
		}
		schedule(seconds = 60) {
			window.clearTimeout(this.timer);
			if (!this.disposed && this.visible && !document.hidden) this.timer = window.setTimeout(() => this.refresh(), Math.max(5, Math.min(60, Number(seconds) || 60)) * 1000);
		}
		apply(rows) {
			this.pending = null;
			const wanted = new Set(); let cursor = this.content.firstElementChild;
			for (const row of rows) {
				wanted.add(row.station);
				const template = document.createElement('template'); template.innerHTML = row.html;
				const next = template.content.firstElementChild;
				if (!next?.matches('[data-home-station]') || next.dataset.homeStation !== row.station) continue;
				let existing = [...this.content.children].find(node => node.dataset.homeStation === row.station);
				if (!existing) { existing = next; this.content.insertBefore(existing, cursor); }
				else {
					for (const selector of ['[data-home-brand]', '[data-home-programmes]']) {
						const oldPart = existing.querySelector(selector), newPart = next.querySelector(selector);
						if (!oldPart || !newPart || oldPart.outerHTML === newPart.outerHTML) continue;
						if (oldPart.contains(document.activeElement)) { this.pending = rows; continue; }
						oldPart.replaceWith(newPart);
					}
					existing.setAttribute('aria-label', next.getAttribute('aria-label') || '');
					if (existing !== cursor) {
						if (existing.contains(document.activeElement)) this.pending = rows;
						else this.content.insertBefore(existing, cursor);
					}
				}
				cursor = existing.nextElementSibling;
			}
			for (const node of [...this.content.children]) {
				if (wanted.has(node.dataset.homeStation)) continue;
				if (node.contains(document.activeElement)) this.pending = rows; else node.remove();
			}
			if (!rows.length && !this.content.children.length) { const empty = document.createElement('p'); empty.className = 'bsc-tv-home__empty'; empty.textContent = this.root.dataset.homeEmpty; this.content.append(empty); }
		}
		async refresh() {
			if (!this.root.isConnected) { this.dispose(); return; }
			if (this.disposed || this.busy || !this.visible || document.hidden) return;
			if (performance.now() - this.lastRequest < 5000) { this.schedule(5); return; }
			this.busy = true; this.lastRequest = performance.now(); this.controller = new AbortController();
			const timeout = window.setTimeout(() => this.controller.abort(), 12000); let next = 60;
			try {
				const response = await fetch(this.url, {method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Content-Type':'application/json'},body:JSON.stringify({options:this.options}),signal:this.controller.signal});
				if (!response.ok) throw new Error('Unavailable');
				const data = await response.json();
				if (!Array.isArray(data.rows) || data.rows.length > 20 || data.rows.some(row => !row || !/^[a-z][a-z0-9_-]{0,31}$/.test(row.station) || typeof row.html !== 'string') || new Set(data.rows.map(row => row.station)).size !== data.rows.length) throw new Error('Invalid response');
				if (this.disposed || !this.root.isConnected) return;
				// Only escaped fragments from the same-origin homepage endpoint enter this view.
				this.apply(data.rows); this.status.textContent = ''; next = data.poll_after;
			} catch (error) {
				if (!this.disposed && error.name !== 'AbortError') this.status.textContent = 'Actualisation indisponible. Les programmes affichés sont conservés.';
			} finally { window.clearTimeout(timeout); this.busy = false; this.schedule(next); }
		}
		dispose() {
			if (this.disposed) return;
			this.disposed = true; window.clearTimeout(this.timer); this.controller?.abort(); this.observer?.disconnect();
			document.removeEventListener('visibilitychange', this.visibility); this.content?.removeEventListener('focusout', this.focusout);
			active.delete(this); instances.delete(this.root); this.pending = null;
		}
	}
	function init(scope = document) {
		const roots = [...scope.querySelectorAll('[data-bsc-tv-home]')]; if (scope.matches?.('[data-bsc-tv-home]')) roots.unshift(scope);
		for (const root of roots) if (!instances.has(root)) instances.set(root, new HomeTV(root));
	}
	let bound = false;
	function bindElementor() {
		if (bound || !window.elementorFrontend?.hooks) return;
		window.elementorFrontend.hooks.addAction('frontend/element_ready/bsc-tv-home.default', scope => init(scope[0] || document)); bound = true;
	}
	function start() {
		init(); bindElementor();
		if (window.MutationObserver) new MutationObserver(records => {
			for (const instance of [...active]) if (!instance.root.isConnected) instance.dispose();
			for (const record of records) for (const node of record.addedNodes) if (node.nodeType === 1) init(node);
		}).observe(document.body, {childList:true,subtree:true});
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true}); else start();
	window.addEventListener('elementor/frontend/init', bindElementor);
	if (window.jQuery) window.jQuery(window).on('elementor/frontend/init', bindElementor);
})();
