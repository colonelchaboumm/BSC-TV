// Exercise the actual browser script with a deterministic DOM, clock and network.
import fs from 'node:fs/promises';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const script = await fs.readFile(new URL('../assets/daily-grid.js', import.meta.url), 'utf8');
let checks = 0;
function check(condition, label) { assert.ok(condition, label); checks++; }

function environment({ intersection = true, mutations = true, resizing = true, loading = false } = {}) {
  let clock = 0, timerId = 0, payload = null, mode = 'ok';
  const timers = new Map(), intervals = [], observers = [], mutationObservers = [], resizeObservers = [], hooks = new Map(), requests = [], roots = [], windowEvents = new Map(), documentEvents = new Map(), pending = [];
  let jqueryInit, reducedMotion = false;
  class Node {
    constructor(role = '', parent = null) { this.role = role; this.parent = parent; this.nodeType = 1; this.nodes = new Map(); this.events = new Map(); this.dataset = {}; this.hidden = false; this.disabled = false; this.isConnected = true; this.textContent = ''; this.style = { values: new Map(), setProperty(name, value) { this.values.set(name, value); } }; }
    querySelector(selector) { return this.nodes.get(selector) || null; }
    querySelectorAll(selector) { return this.collections?.[selector] || []; }
    contains(node) { for (; node; node = node.parent) if (node === this) return true; return false; }
    matches(selector) { return (selector === '[data-bsc-daily-grid]' && this.role === 'root') || (selector === '.bsc-daily-grid__scroll' && this.role === 'scroll'); }
    closest(selector) { for (let node = this; node; node = node.parent) if ((selector === '[data-grid-jump]' && node.role === 'jump') || (selector === '[data-grid-direction]' && ['previous', 'next'].includes(node.role))) return node; return null; }
    addEventListener(name, callback) { this.events.set(name, callback); }
    removeEventListener(name, callback) { if (this.events.get(name) === callback) this.events.delete(name); }
    dispatch(name, target = this) { this.events.get(name)?.({ target }); }
    getBoundingClientRect() { return { width: this.width || 0 }; }
    focus() { document.activeElement = this; }
    scrollTo(options) { this.scrollLeft = options.left; this.lastScroll = options; }
  }
  function fixture(url = 'https://bsc.example/wp-json/bsc-tv/v1/daily-grid?station=both') {
    const root = new Node('root');
    Object.assign(root.dataset, { bscDailyGrid: url, gridDate: '2026-11-29', gridStart: '0', gridEnd: '86400', gridNow: '43200', gridPoll: '30' });
    const content = new Node('content', root), jump = new Node('jump', root), status = new Node('status', root), previous = new Node('previous', root), next = new Node('next', root);
    root.nodes.set('[data-grid-content]', content); root.nodes.set('[data-grid-jump]', jump); root.nodes.set('[data-grid-status]', status);
    root.nodes.set('[data-grid-prev]', previous); root.nodes.set('[data-grid-next]', next);
    previous.dataset.gridDirection = 'previous'; next.dataset.gridDirection = 'next';
    const scene = { root, content, jump, status, previous, next, nextIcon: new Node('svg', next), replacements: 0, trackWidth: 3360, viewport: 800 };
    let html = 'Initial schedule';
    function buildView() {
      const scroll = new Node('scroll', content); scroll.scrollLeft = 0; scroll.clientWidth = scene.viewport; scroll.scrollWidth = scene.trackWidth + 150;
      const station = new Node('station', content); station.width = 150;
      const track = new Node('track', content); track.width = scene.trackWidth;
      const link = new Node('link', content), markers = [new Node('marker', content), new Node('marker', content)];
      content.nodes.set('.bsc-daily-grid__scroll', scroll); content.nodes.set('.bsc-daily-grid__track', track); content.nodes.set('.bsc-daily-grid__station', station);
      content.collections = { '.bsc-daily-grid__now': markers, img: [] };
      Object.assign(scene, { scroll, station, track, link, markers });
    }
    Object.defineProperty(content, 'innerHTML', { get() { return html; }, set(value) { html = value; scene.replacements++; buildView(); } });
    buildView();
    return scene;
  }
  class Observer {
    constructor(callback) { this.callback = callback; observers.push(this); }
    observe(root) { this.root = root; }
    disconnect() { this.disconnected = true; }
    visible(value = true) { this.callback([{ target: this.root, isIntersecting: value }]); }
  }
  class MutationObserver {
    constructor(callback) { this.callback = callback; mutationObservers.push(this); }
    observe() {}
    change(nodes = []) { this.callback([{ addedNodes: nodes }]); }
  }
  class ResizeObserver {
    constructor(callback) { this.callback = callback; resizeObservers.push(this); }
    observe(root) { this.root = root; }
    disconnect() { this.disconnected = true; }
  }
  const document = { baseURI: 'https://bsc.example/programme/', readyState: loading ? 'loading' : 'complete', documentElement: {}, hidden: false, activeElement: null, querySelectorAll: selector => selector === '[data-bsc-daily-grid]' ? roots : [], addEventListener(name, callback) { documentEvents.set(name, callback); } };
  const window = {
    ...(intersection ? { IntersectionObserver: Observer } : {}), ...(mutations ? { MutationObserver } : {}), ...(resizing ? { ResizeObserver } : {}),
    addEventListener(name, callback) { windowEvents.set(name, callback); },
    jQuery: () => ({ on(name, callback) { jqueryInit = callback; } }),
    setTimeout(callback, delay) { timers.set(++timerId, { callback, at: clock + delay }); return timerId; },
    clearTimeout(id) { timers.delete(id); }, setInterval(callback) { intervals.push(callback); },
    matchMedia: () => ({ matches: reducedMotion })
  };
  const response = data => ({ ok: true, async json() { return data; } });
  const data = (html = 'Updated schedule', extra = {}) => ({ html, date: '2026-11-29', server_time: 43200 + clock / 1000, start: 0, end: 86400, poll_after: 30, ...extra });
  const context = { document, window, URL, AbortController, performance: { now: () => clock }, async fetch(url, options) {
    const request = { url: String(url), options }; requests.push(request);
    if (mode === 'stall') await new Promise((resolve, reject) => options.signal.addEventListener('abort', () => reject(new Error('Aborted')), { once: true }));
    if (mode === 'late') return await new Promise(resolve => pending.push({ request, resolve }));
    if (mode === 'fail') throw new Error('Offline');
    if (mode === 'http') return { ok: false };
    return response(payload || data());
  } };
  const flush = async () => { for (let i = 0; i < 24; i++) await Promise.resolve(); };
  const advance = async milliseconds => {
    clock += milliseconds;
    for (const [id, timer] of [...timers]) if (timer.at <= clock) { timers.delete(id); timer.callback(); }
    await flush();
  };
  const scene = fixture(); roots.push(scene.root);
  return {
    scene, document, window, roots, requests, observers, mutationObservers, resizeObservers, hooks, pending, timers, data, fixture, flush, advance,
    async start() { vm.runInNewContext(script, context); if (loading) documentEvents.get('DOMContentLoaded')(); await flush(); },
    setData(value) { payload = value; }, setMode(value) { mode = value; }, setReducedMotion(value) { reducedMotion = value; },
    async visible(value = true, index = 0) { observers[index].visible(value); await flush(); },
    async tab(hidden) { document.hidden = hidden; documentEvents.get('visibilitychange')(); await flush(); },
    async heartbeat() { for (const callback of intervals) callback(); await flush(); },
    async resize() { for (const observer of resizeObservers) if (!observer.disconnected) observer.callback(); windowEvents.get('resize')?.(); await flush(); },
    async elementor() { window.elementorFrontend = { hooks: { addAction(name, callback) { hooks.set(name, callback); } } }; jqueryInit?.(); await flush(); },
    async add(scene) { roots.push(scene.root); hooks.get('frontend/element_ready/bsc-tv-daily-grid.default')([scene.root]); await flush(); },
    async mutation(nodes) { mutationObservers[0].change(nodes); await flush(); },
    async answerLate(index, value) { pending[index].resolve(response(value)); await flush(); }
  };
}

const app = environment({ loading: true }); await app.start();
const { scene } = app;
check(app.requests.length === 0 && app.observers.length === 1, 'A server-rendered offscreen grid starts without a network request');
await app.visible();
check(app.requests.length === 1 && scene.content.innerHTML === 'Updated schedule', 'Entering the viewport refreshes the daily grid');
check(app.requests[0].options.cache === 'no-store' && app.requests[0].options.credentials === 'same-origin' && app.requests[0].options.signal, 'Refreshes use cancellable fresh same-origin requests');
check(scene.root.style.values.get('--grid-now-left') === '50%' && scene.markers.every(marker => !marker.hidden), 'A server clock positions all current-time markers through one root variable');
check(scene.previous.disabled && !scene.next.disabled, 'At the beginning only the next-programmes arrow is enabled');
const navigationCalls = app.requests.length;
app.setReducedMotion(true); scene.root.dispatch('click', scene.nextIcon);
check(scene.scroll.scrollLeft === (800 - 150) * .85 && scene.scroll.lastScroll.behavior === 'auto' && !scene.previous.disabled, 'Clicking the next SVG scrolls one readable viewport and enables the previous arrow');
scene.root.dispatch('click', scene.previous);
check(scene.scroll.scrollLeft === 0 && scene.previous.disabled && app.requests.length === navigationCalls, 'Previous navigation returns to zero without fetching or reshuffling programmes');
scene.scroll.scrollLeft = scene.scroll.scrollWidth - scene.scroll.clientWidth; scene.root.dispatch('scroll', scene.scroll);
check(scene.next.disabled && !scene.previous.disabled, 'Touch or native scrollbar movement updates arrow states at the end of the day');
const endPosition = scene.scroll.scrollLeft; scene.root.dispatch('click', scene.next);
check(scene.scroll.scrollLeft === endPosition, 'A disabled next arrow cannot scroll beyond the final programme');
scene.scroll.scrollLeft = 0; scene.scroll.clientWidth = 4000; await app.resize();
check(scene.previous.disabled && scene.next.disabled, 'A resize that makes the entire day fit disables both arrows');
scene.scroll.clientWidth = 800; await app.resize(); app.setReducedMotion(false);
check(!scene.next.disabled && app.resizeObservers.length === 1, 'Elementor container resizing restores navigation when the grid overflows again');
await app.visible(false); await app.visible();
check(app.requests.length === 1, 'Viewport churn is throttled');
scene.scroll.scrollLeft = 950; const unchangedScroll = scene.scroll;
await app.advance(30000);
check(scene.replacements === 1 && scene.scroll === unchangedScroll && scene.scroll.scrollLeft === 950, 'Clock-only refreshes do not rebuild cards or change horizontal position');
app.setData(app.data('Changed schedule')); await app.advance(30000);
check(scene.content.innerHTML === 'Changed schedule' && scene.scroll.scrollLeft === 950, 'Changed schedules retain the horizontal scroll position');
scene.link.focus(); const focusedLink = scene.link; app.setData(app.data('Deferred schedule')); await app.advance(30000);
check(scene.content.innerHTML === 'Changed schedule' && app.document.activeElement === focusedLink, 'Focused content stays in place while a newer schedule waits');
scene.content.dispatch('focusout'); await app.advance(0);
check(scene.content.innerHTML === 'Changed schedule', 'Moving focus inside the timetable never applies a pending replacement');
app.document.activeElement = scene.jump; scene.content.dispatch('focusout'); await app.advance(0);
check(scene.content.innerHTML === 'Deferred schedule' && scene.scroll.scrollLeft === 950 && app.document.activeElement === scene.jump, 'Leaving the content applies the latest pending result without waiting another poll');
app.setReducedMotion(true); scene.root.dispatch('click', scene.jump);
const expected = ((Number(scene.root.dataset.gridNow) / 86400) * 3360) - (800 - 150) / 3;
check(Math.abs(scene.scroll.lastScroll.left - expected) < 2 && scene.scroll.lastScroll.behavior === 'auto', 'Now navigation accounts for the sticky station label and reduced motion');
app.setReducedMotion(false); scene.root.dispatch('click', scene.jump);
check(scene.scroll.lastScroll.behavior === 'smooth', 'Now navigation is smooth when the visitor permits motion');
const beforeHidden = app.requests.length; await app.tab(true); await app.advance(90000);
check(app.requests.length === beforeHidden, 'Hidden tabs do not poll');
app.setData(app.data('Returned schedule')); await app.tab(false);
check(scene.content.innerHTML === 'Returned schedule', 'Returning to the tab resumes fresh programme data');
await app.visible(false); const beforeOffscreen = app.requests.length; await app.advance(90000);
check(app.requests.length === beforeOffscreen, 'Offscreen grids do not poll');
await app.visible(); app.setMode('stall'); await app.advance(30000); const timeoutSignal = app.requests.at(-1).options.signal; await app.advance(12000);
check(timeoutSignal.aborted && scene.content.innerHTML === 'Returned schedule' && scene.status.textContent.includes('Nouvelle tentative'), 'A stalled request aborts after twelve seconds and retains the usable schedule');
app.setMode('ok'); app.setData(app.data('Recovered schedule')); await app.advance(18000);
check(scene.content.innerHTML === 'Recovered schedule' && scene.status.textContent === '', 'A timed-out refresh recovers automatically and clears its error message');
app.setMode('http'); await app.advance(30000);
check(scene.content.innerHTML === 'Recovered schedule' && scene.status.textContent !== '', 'HTTP failures preserve the last valid timetable');
app.setMode('ok'); app.setData({ html: 'Bad schedule', date: 'invalid', start: 0, end: 0, server_time: 'bad' }); await app.advance(30000);
check(scene.content.innerHTML === 'Recovered schedule', 'Malformed responses cannot replace the rendered schedule');
scene.scroll.scrollLeft = 2600; scene.trackWidth = 3220;
app.setData(app.data('Next day schedule', { date: '2026-11-30', start: 86400, end: 169200, server_time: 90000, poll_after: 5 })); await app.advance(30000);
check(scene.root.dataset.gridDate === '2026-11-30' && scene.root.dataset.gridEnd === '169200' && scene.scroll.scrollLeft === 2570, 'A day change updates its boundaries and clamps scroll to the new 23-hour canvas');
check(Math.abs(parseFloat(scene.root.style.values.get('--grid-now-left')) - 3600 / 82800 * 100) < .01, 'Daylight-saving day lengths use real epoch boundaries for the time marker');
app.setData(app.data('Day completed', { start: 0, end: 10, server_time: 11 })); await app.advance(8000);
check(scene.markers.every(marker => marker.hidden) && scene.jump.disabled, 'Outside the displayed day the time marker and Now action are disabled');
await app.elementor();
check(app.hooks.has('frontend/element_ready/bsc-tv-daily-grid.default'), 'Late Elementor initialization registers the daily grid hook');
delete app.window.IntersectionObserver;
app.setData(app.data('New Elementor schedule'));
const added = app.fixture('https://bsc.example/?rest_route=/bsc-tv/v1/daily-grid&station=fr'); await app.add(added);
check(added.content.innerHTML === 'New Elementor schedule' && app.requests.at(-1).url.includes('rest_route='), 'Elementor initializes a supplied root itself and supports plain WordPress REST URLs');
const initialCalls = app.requests.length;
for (const url of ['https://outside.example/wp-json/bsc-tv/v1/daily-grid', 'http://[', 'https://bsc.example/wp-json/bsc-tv/v1/import-daily', 'javascript:alert(1)', 'https://bsc.example/wp-json/bsc-tv/v1/daily-grid?rest_route=/bsc-tv/v1/import-daily', 'https://user:secret@bsc.example/wp-json/bsc-tv/v1/daily-grid']) await app.add(app.fixture(url));
check(app.requests.length === initialCalls, 'Other origins, credentials, malformed URLs, scripts and private routes never trigger a request');
const inserted = app.fixture(); await app.mutation([inserted.root]);
check(inserted.content.innerHTML === 'New Elementor schedule', 'A newly inserted grid is discovered without requiring an Elementor callback');
app.setMode('late'); await app.advance(30000); const detachedRequest = app.pending.find(item => item.request.url.includes('station=fr'));
added.root.isConnected = false; await app.mutation([]);
check(detachedRequest.request.options.signal.aborted && !added.root.events.has('click') && !added.root.events.has('scroll') && !added.content.events.has('focusout'), 'Removing a widget aborts work and releases its event listeners');
const addedHtml = added.content.innerHTML;
await app.answerLate(app.pending.indexOf(detachedRequest), app.data('Late response'));
check(added.content.innerHTML === addedHtml, 'Late responses cannot update a removed Elementor widget');
scene.root.isConnected = false; await app.mutation([]);
check(app.observers[0].disconnected, 'Removed grids disconnect their viewport observer');
check(app.resizeObservers[0].disconnected, 'Removed grids disconnect their navigation resize observer');

const fallback = environment({ intersection: false, mutations: false, resizing: false }); await fallback.start();
check(fallback.requests.length === 1, 'Browsers without IntersectionObserver initialize and refresh normally');
fallback.setMode('late'); await fallback.advance(30000); const hiddenSignal = fallback.requests.at(-1).options.signal; await fallback.tab(true);
check(hiddenSignal.aborted, 'Hiding the document also aborts an in-flight refresh');
await fallback.answerLate(0, fallback.data('Hidden late response'));
check(fallback.scene.content.innerHTML === 'Updated schedule', 'An aborted response is ignored even if the network returns it');
const fallbackAdded = fallback.fixture(); fallback.roots.push(fallbackAdded.root); fallback.setMode('ok'); fallback.setData(fallback.data('Fallback discovered schedule')); await fallback.tab(false); await fallback.heartbeat();
check(fallbackAdded.content.innerHTML === 'Fallback discovered schedule', 'The periodic fallback discovers inserted grids without MutationObserver');
const pendingNavigation = environment({ intersection: false }); await pendingNavigation.start();
pendingNavigation.scene.link.focus(); pendingNavigation.setData(pendingNavigation.data('Programme before navigation')); await pendingNavigation.advance(30000);
const oldNavigationScroll = pendingNavigation.scene.scroll;
pendingNavigation.document.activeElement = pendingNavigation.scene.next; pendingNavigation.setReducedMotion(true); pendingNavigation.scene.root.dispatch('click', pendingNavigation.scene.next);
check(pendingNavigation.scene.content.innerHTML === 'Programme before navigation' && pendingNavigation.scene.scroll !== oldNavigationScroll && pendingNavigation.scene.scroll.scrollLeft === (800 - 150) * .85, 'Arrow navigation applies a pending focused refresh first so replacing the old scroll cannot cancel the movement');
console.log(`OK ${checks} daily-grid browser checks.`);
