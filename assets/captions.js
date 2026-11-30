(() => {
	'use strict';
	const language = value => typeof value === 'string' && /^[a-z]{2,3}(?:-[a-z0-9]{2,8}){0,3}$/i.test(value) ? value.toLowerCase() : '';
	const label = (value, fallback) => typeof value === 'string' && value.trim() ? value.slice(0, 120) : fallback;
	/** Use only caption options exposed by the current official YouTube player. */
	window.BSCTVCaptions = class {
		constructor(root) {
			this.button = root.querySelector('[data-player-captions]');
			this.select = root.querySelector('[data-player-caption-language]');
			this.languages = root.querySelector('[data-player-caption-languages]');
			this.preference = { enabled: root.dataset.captionsDefault === '1', language: language(root.dataset.captionsLanguage), translate: false, kind: '', name: '' };
			this.tracks = []; this.translations = []; this.available = false; this.timers = []; this.signature = '';
			this.toggle = () => { if (!this.button?.disabled && this.player) { this.preference.enabled = !this.preference.enabled; this.apply(); this.render(); } };
			this.change = () => {
				const option = this.choices?.get(this.select.value); if (!option) return;
				this.preference = { enabled: true, language: option.language, translate: option.translate, kind: option.kind || '', name: option.name || '' };
				this.apply(); this.render();
			};
			this.button?.addEventListener('click', this.toggle); this.select?.addEventListener('change', this.change);
			this.render();
		}
		params() {
			return this.button ? { cc_load_policy: this.preference.enabled ? 1 : 0, ...(this.preference.language ? { cc_lang_pref: this.preference.language } : {}) } : {};
		}
		export() { return { ...this.preference }; }
		restore(value) {
			if (!value || typeof value.enabled !== 'boolean') return;
			this.preference = { enabled: value.enabled, language: language(value.language), translate: value.translate === true, kind: typeof value.kind === 'string' ? value.kind.slice(0, 40) : '', name: typeof value.name === 'string' ? value.name.slice(0, 120) : '' };
			this.applied = ''; this.apply(); this.render();
		}
		attach(player) {
			this.detach(); if (!this.button || this.disposed) return;
			this.player = player; this.refresh();
			for (const delay of [500, 1500, 3500]) this.timers.push(window.setTimeout(() => { if (!this.disposed && this.player === player) this.refresh(); }, delay));
		}
		detach() {
			for (const timer of this.timers) window.clearTimeout(timer);
			this.timers = []; this.player = null; this.tracks = []; this.translations = []; this.applied = ''; this.ready = false; this.signature = ''; this.render();
		}
		setAvailable(available) { if (this.available !== available) { this.available = available; this.render(); } }
		refresh() {
			if (!this.player || this.disposed) return;
			try {
				const options = this.player.getOptions?.('captions');
				this.ready = Array.isArray(options) && options.includes('track') && options.includes('tracklist') && typeof this.player.setOption === 'function';
				const tracks = this.ready ? this.player.getOption('captions', 'tracklist') : [];
				this.tracks = Array.isArray(tracks) ? tracks.filter(track => track && language(track.languageCode)).slice(0, 200) : [];
				const translations = this.ready && options.includes('translationLanguages') ? this.player.getOption('captions', 'translationLanguages') : [];
				this.translations = Array.isArray(translations) ? translations.filter(track => track && language(track.languageCode)).slice(0, 250) : [];
				this.apply();
			} catch { this.ready = false; this.tracks = []; this.translations = []; }
			this.render();
		}
		baseTrack() { return this.tracks.find(track => track.is_default || track.isDefault) || this.tracks[0]; }
		selection() {
			const preferred = this.preference.language;
			const matches = this.tracks.filter(track => language(track.languageCode) === preferred);
			const native = matches.find(track => (track.kind || '') === this.preference.kind && (track.name || '') === this.preference.name) || matches[0];
			if (native && !this.preference.translate) return { track: native, value: 'track:' + this.tracks.indexOf(native) };
			const base = this.baseTrack(), translation = this.translations.find(track => language(track.languageCode) === preferred);
			if (preferred && base && base.is_translateable !== false && translation) return { track: { ...base, translationLanguage: translation }, value: 'translate:' + language(translation.languageCode) };
			return native ? { track: native, value: 'track:' + this.tracks.indexOf(native) } : { track: base, value: 'auto' };
		}
		apply() {
			if (!this.player || !this.ready || !this.tracks.length) return;
			const selected = this.selection();
			const signature = JSON.stringify([this.preference.enabled, selected.value, selected.track?.languageCode, selected.track?.kind]);
			if (signature === this.applied) return;
			this.applied = signature;
			try { this.player.setOption('captions', 'track', this.preference.enabled ? { ...selected.track } : {}); }
			catch { this.applied = ''; this.ready = false; }
		}
		render() {
			if (!this.button) return;
			const usable = this.available && this.ready && this.tracks.length > 0;
			this.button.hidden = !this.available; this.button.disabled = !usable;
			this.button.setAttribute('aria-pressed', String(!!usable && this.preference.enabled));
			const title = !usable ? 'Sous-titres indisponibles pour cette vidéo' : (this.preference.enabled ? 'Désactiver les sous-titres' : 'Activer les sous-titres');
			this.button.setAttribute('aria-label', title); this.button.title = title;
			if (this.languages) this.languages.hidden = !usable || !this.preference.enabled;
			if (!this.select || !usable) return;
			const rows = this.tracks.map((track, i) => ({ value: 'track:' + i, language: language(track.languageCode), translate: false, kind: track.kind || '', name: track.name || '', text: label(track.displayName || track.languageName || track.name, track.languageCode) + (track.kind === 'asr' ? ' · générés automatiquement' : '') }));
			const base = this.baseTrack();
			if (base?.is_translateable !== false) for (const track of this.translations) rows.push({ value: 'translate:' + language(track.languageCode), language: language(track.languageCode), translate: true, text: label(track.languageName || track.displayName || track.name, track.languageCode) });
			const signature = JSON.stringify(rows);
			if (signature !== this.signature) {
				this.signature = signature; this.choices = new Map([['auto', { language: '', translate: false }]]);
				const automatic = document.createElement('option'); automatic.value = 'auto'; automatic.textContent = 'Automatique · langue d’origine';
				const native = document.createElement('optgroup'); native.label = 'Langues de la vidéo';
				const translated = document.createElement('optgroup'); translated.label = 'Traduction automatique YouTube';
				for (const row of rows) { const option = document.createElement('option'); option.value = row.value; option.textContent = row.text; (row.translate ? translated : native).append(option); this.choices.set(row.value, row); }
				this.select.replaceChildren(automatic, native, ...(rows.some(row => row.translate) ? [translated] : []));
			}
			this.select.value = this.selection().value;
		}
		dispose() { this.disposed = true; this.detach(); this.button?.removeEventListener('click', this.toggle); this.select?.removeEventListener('change', this.change); }
	};
})();
