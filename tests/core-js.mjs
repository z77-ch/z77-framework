#!/usr/bin/env node
/*
 * core.js behaviour harness (offline, node only, no npm dependency).
 *
 * Loads packages/kernel/shared/res/assets/js/core.js into a node `vm` context with a
 * small stub DOM — just enough for the paths under test, nothing like a browser — and
 * checks behaviour that a static grep cannot see (review 2026-10-13, §6):
 *
 *   F  _z77CollectFormData: scalars, bracket names, keyed single switch (`roles[debtor]`),
 *      checkbox groups, radios, disabled fields and buttons left out
 *   B  busy guard: a second submit while the first runs is ignored, aria-busy and the
 *      disabled submitter are released in finally — after success AND after failure
 *   W  wire(): a double submit of a `data-fetch-post` form sends ONE request
 *   R  fetch regions: an older answer arriving after a newer one does not win; the
 *      swapped content is wired
 *   C  close-modal from a window that is gone closes nothing else
 *   X  windows: a 403 envelope / a 500 page never lands as text in a window; an HTML answer
 *      dispatches only its TRAILING envelope (X5, JS-ENVELOPE-TAIL-001)
 *   T  tree picker: index (roots, children, path), the search over all levels (every word
 *      in the path, one in the own name, order, limit), marks; no HTML from strings
 *   P  price mode: rows convert with their own rate (net ↔ gross, half away from zero);
 *      dated rates on a code picker ([data-rate-keep-label] — the invoice editor)
 *   S  line sums: an empty quantity counts 1 in a lump-sum row (option[data-sum-single]); «balance»;
 *      a group's closing row «Total {Titel}» (S3–S4, owner 2026-12-22)
 *   K  the article picker's parts: pick-list steps, the `add-row` and `focus` commands (a clone
 *      of the template, `__i__` replaced, the value + change, the focus), the window context
 *      (data-window-with, autofocus, Esc), no HTML from strings
 *   M  the row ⋮ as a context menu ([data-menu-open], owner 2026-10-22): one GET, one menu in
 *      <body> placed at the ⋮ (below / above, opening right / left), keys (↑/↓/Home/End/Tab), Esc,
 *      a click outside, the same ⋮ again, one at a time, an item first then close, a scroll,
 *      a stale answer, an error envelope, a switch row that keeps it open — against core.js AND
 *      the hand-patched core.min.js
 *   L  the live listener ([data-fetch-live], FETCH-LIVE-001): interval and floor, no overlap, a
 *      hidden tab waits and asks on return, a closed dialog, a removed or replaced element,
 *      stop-live, 204, silent retry on network / 5xx / 429, the end on 401 / 403 / 404 / an error
 *      envelope / HTML (no popup, no jump), the stale answer, one listener per element; its
 *      moves (reload, redirect, refresh-region / -window) wait while someone is at work
 *   E  Enter in the rows ([data-rows-enter], owner 2026-11-12): never a submit; on like Tab
 *      (skipping the indent, disabled / read-only / tabindex -1 / unshown fields); the article
 *      asks its «fill» first, then the quantity (no second ask on the blur's change); after the
 *      last field of the last row a new row; textarea, Shift / Ctrl, IME and a container without
 *      the attribute left alone
 *   G  a GET form in a window ([data-window-form], owner decision E16): re-renders its window
 *      (fields as the query, origin kept, the latest load wins), ="change" (a choice at once, a
 *      typed field on its blur), outside a window it opens one, refresh-window, what is not taken
 *   A  «alle» in a list head ([data-check-all], owner 2026-11-16): revealed by init, ticks /
 *      clears every enabled row of its form, a row's change sets it (checked / indeterminate);
 *      a SAVING selection ([data-check-all-post], owner 2026-12-09): ONE POST {value}, no row
 *      ticked, busy guard, refused → the rows again; the other pages count ([data-check-all-more])
 *      — against core.js AND core.min.js
 *   D  «dirty forms»: a control that waits for the save ([data-dirty-locks], owner 2026-12-08 —
 *      «Testmail …»): locked with its own title while the form is dirty, its click swallowed,
 *      given back as rendered when clean; new content takes the form's state — against core.js
 *      AND core.min.js
 *   H  row hints ([data-row-hints], P7b stage 6): one POST when the typing rests, every row in
 *      order; the field marked, the text its title; the same rows not asked twice, an older answer never wins; quiet when
 *      it fails — against core.js AND core.min.js
 *   R4 a region answer's embedded envelope: its commands run after the swap (the newsletter's
 *      tab count), its flashes do not; R5/R6 only the TRAILING envelope counts, one in the middle
 *      of the markup is content (JS-ENVELOPE-TAIL-001)
 *   Q  the shared popup asks before it drops unsaved changes («dirty forms», owner 2026-12-08 D3):
 *      × / [data-popup-close] and Esc (keydown, the native `cancel`) ask the windows' ONE question
 *      only while a form[data-dirty="dirty"] stands in it; clean, a short confirm and a save's
 *      `close-modal` close quietly; a used Esc, a window over the dialog and its own close controls
 *      are not the popup's — against core.js AND core.min.js
 *   U  addresses from the envelope (Rule 7): a redirect follows http(s) only, absolute or
 *      relative (no `javascript:` / `data:`, and says so); `load-script` appends a script from
 *      the page's own origin only, and only below the asset root (core.js's own first path segment,
 *      fallback /assets/ — JS-LOADSCRIPT-PATH-001); a fetch
 *      region or a window that fails to load falls back to a page load of its address under the
 *      same check; every framework request is mode same-origin, a foreign region href never swaps
 *      (JS-SAME-ORIGIN-001) — against core.js AND core.min.js
 *
 * What it cannot prove: layout, focus, real event order — those need a browser.
 * Run: node tests/core-js.mjs
 */

import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const SOURCE = readFileSync(join(ROOT, 'packages/kernel/shared/res/assets/js/core.js'), 'utf8');
// The context menu (M) runs against the minified build too: core.min.js is patched by hand (js-build.md).
const MIN_SOURCE = readFileSync(join(ROOT, 'packages/kernel/shared/res/assets/js/core.min.js'), 'utf8');

let pass = 0;
let fail = 0;
function check(label, ok, got) {
    if (ok) { pass++; console.log('  ok   ' + label); return; }
    fail++;
    console.log('  FAIL ' + label + (got !== undefined ? '\n       got: ' + JSON.stringify(got) : ''));
}
const tick = () => new Promise((r) => setTimeout(r, 0));

// ── stub DOM ────────────────────────────────────────────────────────────────
class El {
    constructor(tag = 'div', props = {}) {
        this.tagName = tag.toUpperCase();
        this.attrs = {};
        this.children = [];
        this.listeners = {};
        this.textContent = '';
        this.parentNode = null;
        this.nodeType = 1;
        this.classList = { _s: new Set(), add: (c) => this.classList._s.add(c), remove: (c) => this.classList._s.delete(c),
            contains: (c) => this.classList._s.has(c), toggle: (c, on) => (on ?? !this.classList._s.has(c)) ? this.classList._s.add(c) : this.classList._s.delete(c) };
        this.style = { setProperty() {}, removeProperty() {} };
        this.dataset = {};
        this.qsa = {};          // selector → list, set by a test
        Object.assign(this, props);
    }
    setAttribute(n, v) { this.attrs[n] = String(v); }
    getAttribute(n) { return n in this.attrs ? this.attrs[n] : null; }
    hasAttribute(n) { return n in this.attrs; }
    removeAttribute(n) { delete this.attrs[n]; }
    toggleAttribute(n) { if (n in this.attrs) delete this.attrs[n]; else this.attrs[n] = ''; }
    appendChild(c) { this.children.push(c); c.parentNode = this; return c; }
    insertBefore(c) { return this.appendChild(c); }
    removeChild(c) { this.children = this.children.filter((x) => x !== c); c.parentNode = null; return c; }
    replaceWith(n) { this.replacedBy = n; this.isConnected = false; n.isConnected = true; }
    addEventListener(t, fn) { (this.listeners[t] = this.listeners[t] || []).push(fn); }
    dispatch(t, e) { (this.listeners[t] || []).forEach((fn) => fn(e)); }
    querySelectorAll(sel) { return this.qsa[sel] || []; }
    querySelector(sel) { return (this.qsa[sel] || [])[0] || null; }
    getClientRects() { return this.noBox ? [] : [{}]; }
    closest() { return null; }
    cloneNode() { return new El(this.tagName, { type: this.type }); }
    contains(x) { return x === this; }
    matches() { return false; }
    focus() {}
}

// opts.currentScript / opts.scriptTags: core.js's own <script src> as the browser reports it while
// the file runs — the load-script asset root is read from it (JS-LOADSCRIPT-PATH-001).
function makeContext(src = SOURCE, opts = {}) {
    const timers = [];
    const messages = new El('div');
    const flashes = new El('div');
    const body = new El('body');
    const document = new El('#document', {
        body,
        documentElement: new El('html', { clientWidth: 1000 }),
        activeElement: null,
        createElement: (t) => new El(t),
        getElementById: (id) => (id === 'messages' ? messages : id === 'flash-messages' ? flashes : null),
    });
    if (opts.currentScript) document.currentScript = new El('script', { src: opts.currentScript });
    if (opts.scriptTags) document.qsa['script[src]'] = opts.scriptTags.map((u) => new El('script', { src: u }));
    const location = { href: 'http://test/page', origin: 'http://test', assign(u) { this.href = u; }, reload() {} };
    const fetchQueue = [];
    const ctx = {
        document, location, console, URL, URLSearchParams, Promise, JSON, Array, Object, String,
        CSS: { escape: (s) => String(s).replace(/["\\]/g, '\\$&') },
        history: { state: null, replaceState(_s, _t, u) { ctx.history.last = u; } },
        setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
        getComputedStyle: () => ({ overflowY: 'auto' }),
        innerWidth: 1000,
        addEventListener() {},
        navigator: {},
        // Every fetch() is parked until the test answers it: fetchQueue[i].answer(response).
        fetch: (url, init) => new Promise((resolve, reject) => fetchQueue.push({ url, init, answer: resolve, fail: reject })),
        DOMParser: class { parseFromString(html) { return ctx.parsed[html] || new El('#doc'); } },
        parsed: {},
    };
    ctx.window = ctx;
    vm.createContext(ctx);
    vm.runInContext(src, ctx, { filename: src === SOURCE ? 'core.js' : 'core.min.js' });
    return { ctx, document, messages, flashes, fetchQueue, timers };
}

function response({ status = 200, type = 'text/html', body = '' }) {
    return {
        ok: status >= 200 && status < 300,
        status,
        headers: { get: (h) => (h.toLowerCase() === 'content-type' ? type : null) },
        text: () => Promise.resolve(typeof body === 'string' ? body : JSON.stringify(body)),
        json: () => Promise.resolve(typeof body === 'string' ? JSON.parse(body) : body),
    };
}

// ── F: _z77CollectFormData ──────────────────────────────────────────────────
console.log('F  _z77CollectFormData');
{
    const { ctx } = makeContext();
    const field = (p) => Object.assign({ name: '', type: 'text', value: '', checked: false, disabled: false, tagName: 'INPUT' }, p);
    const elements = [
        field({ name: 'name', value: 'Muster AG' }),
        field({ name: 'value[de]', value: 'Hallo' }),
        field({ name: 'value[fr]', value: 'Salut' }),
        field({ name: 'roles[debtor]', type: 'checkbox', checked: true }),
        field({ name: 'active', type: 'checkbox', checked: false }),
        field({ name: 'tags', type: 'checkbox', value: 'a', checked: true }),
        field({ name: 'tags', type: 'checkbox', value: 'b', checked: false }),
        field({ name: 'tags', type: 'checkbox', value: 'c', checked: true }),
        field({ name: 'kind', type: 'radio', value: 'x', checked: false }),
        field({ name: 'kind', type: 'radio', value: 'y', checked: true }),
        field({ name: 'locked', value: 'no', disabled: true }),
        field({ name: 'op', type: 'submit', value: 'save', tagName: 'BUTTON' }),
    ];
    const form = { elements, querySelectorAll: (sel) => (sel === 'input[type=checkbox][name]' ? elements.filter((e) => e.type === 'checkbox') : []) };
    const data = JSON.parse(JSON.stringify(ctx._z77CollectFormData(form)));
    check('F1 a scalar arrives as is', data.name === 'Muster AG', data.name);
    check('F2 bracket names nest (value[de] → value.de)', data.value && data.value.de === 'Hallo' && data.value.fr === 'Salut', data.value);
    check('F3 a single keyed switch nests (roles[debtor] → roles.debtor = true)', data.roles && data.roles.debtor === true && !('roles[debtor]' in data), data);
    check('F4 a single plain switch is a boolean', data.active === false, data.active);
    check('F5 a checkbox group is the list of checked values', JSON.stringify(data.tags) === '["a","c"]', data.tags);
    check('F6 a radio group sends the checked value', data.kind === 'y', data.kind);
    check('F7 a disabled field is left out', !('locked' in data), data);
    check('F8 a button is left out', !('op' in data), data);
}

// ── B: busy guard ───────────────────────────────────────────────────────────
console.log('B  busy guard');
{
    const { ctx } = makeContext();
    const busy = ctx._Z77.core.busy;
    const owner = new El('form');
    const button = new El('button', { disabled: false });
    let sent = 0, settle;
    const first = busy.guard(owner, button, () => { sent++; return new Promise((r) => { settle = r; }); });
    check('B1 the first send goes out', sent === 1 && first !== null);
    check('B2 the owner carries aria-busy="true"', owner.getAttribute('aria-busy') === 'true');
    check('B3 the submitter is disabled while it runs', button.disabled === true);
    const second = busy.guard(owner, button, () => { sent++; return Promise.resolve(); });
    check('B4 a second send while busy is ignored (null, nothing sent)', second === null && sent === 1);
    settle();
    await first;
    check('B5 released after success: no aria-busy, submitter enabled', !owner.hasAttribute('aria-busy') && button.disabled === false && !busy.isBusy(owner));

    const failing = busy.guard(owner, button, () => Promise.reject(new Error('net')));
    await failing.catch(() => {});
    check('B6 released after a failure too (finally)', !busy.isBusy(owner) && button.disabled === false);

    const pre = new El('button', { disabled: true });
    await busy.guard(owner, pre, () => Promise.resolve());
    check('B7 a control that was disabled before stays disabled', pre.disabled === true);
}

// ── W: wire() — a double submit sends one request ───────────────────────────
console.log('W  wire() double submit');
{
    const { ctx, fetchQueue } = makeContext();
    const form = new El('form', { elements: [], dataset: { fetchPost: '/backend/contact/contact/add' } });
    form.querySelectorAll = (sel) => (sel === 'input[type=checkbox][name]' ? [] : []);
    const container = new El('div');
    container.qsa['[data-fetch-post]'] = [form];
    ctx._Z77.core.wire(container);
    const submitter = new El('button', { disabled: false });
    const ev = () => ({ preventDefault() { this.prevented = true; }, submitter });
    const e1 = ev(), e2 = ev();
    form.dispatch('submit', e1);
    form.dispatch('submit', e2);
    check('W1 two submits → one request', fetchQueue.length === 1, fetchQueue.length);
    check('W2 the second submit is still prevented (no native page post)', e2.prevented === true);
    check('W3 the form is aria-busy, the submitter disabled', form.getAttribute('aria-busy') === 'true' && submitter.disabled === true);
    fetchQueue[0].answer(response({ type: 'application/json', body: { status: 'success', flashes: [], messages: [] } }));
    await tick(); await tick(); await tick();
    check('W4 after the answer the form is free again', !form.hasAttribute('aria-busy') && submitter.disabled === false);
    form.dispatch('submit', ev());
    check('W5 a later submit goes out again', fetchQueue.length === 2, fetchQueue.length);
}

// ── R: fetch regions — the latest answer wins, the new content is wired ─────
console.log('R  fetch regions');
{
    const { ctx, fetchQueue } = makeContext();
    const region = new El('section', { isConnected: true });
    region.setAttribute('data-fetch-region', 'list');
    const older = new El('section'), newer = new El('section');
    const kebab = new El('button', { dataset: { fetchGet: '/x/actions?id=1' } });
    newer.qsa['[data-fetch-get]'] = [kebab];
    const docOld = new El('#doc'); docOld.qsa['[data-fetch-region="list"]'] = [older];
    const docNew = new El('#doc'); docNew.qsa['[data-fetch-region="list"]'] = [newer];
    ctx.parsed = { OLD: docOld, NEW: docNew };

    const p1 = ctx._Z77.core.region.load(region, 'http://test/list?page=1');
    const p2 = ctx._Z77.core.region.load(region, 'http://test/list?page=2');
    fetchQueue[1].answer(response({ body: 'NEW' }));
    await p2;
    fetchQueue[0].answer(response({ body: 'OLD' }));
    await p1;
    check('R1 the newer answer is in (page=2)', region.replacedBy === newer, region.replacedBy && region.replacedBy === older ? 'older' : null);
    check('R2 the address bar follows the newer load only', ctx.history.last === 'http://test/list?page=2', ctx.history.last);
    check('R3 the swapped content is wired (its ⋮ has a click listener)', (kebab.listeners.click || []).length === 1);
}
{
    // R4: the answer's embedded envelope — commands after the swap, no flashes (owner 2026-12-08).
    const { ctx, fetchQueue } = makeContext();
    const region = new El('section', { isConnected: true });
    region.setAttribute('data-fetch-region', 'newsletter-live-list');
    const fresh = new El('section');
    const body = '<div data-fetch-region="newsletter-live-list"></div>';
    const docFresh = new El('#doc'); docFresh.qsa['[data-fetch-region="newsletter-live-list"]'] = [fresh];
    ctx.parsed = { [body]: docFresh };
    const env = { flashes: [{ type: 'success', text: 'nicht zeigen' }], commands: [{ action: 'replace-html', target: '[data-nl-tabcount="7"]', html: '<span>57</span>' }] };
    const seen = [], flashes = [];
    ctx._Z77.core.fetch.registerCommand('replace-html', (p) => seen.push({ p, swapped: region.replacedBy === fresh }));
    ctx._Z77.core.flash.show = (_t, text) => flashes.push(text);
    const loading = ctx._Z77.core.region.load(region, 'http://test/recipients?id=7&source=liste');
    // As HtmlResponse writes it: JSON_HEX_TAG, no `<` / `>` inside the block (SEC-SCRIPT-DATA-001).
    const hexed = JSON.stringify(env).replace(/</g, '\\u003C').replace(/>/g, '\\u003E');
    fetchQueue[0].answer(response({ body: body + '<script type="application/json" data-z77-envelope>' + hexed + '</script>' }));
    await loading;
    check('R4 a region answer\'s embedded envelope: the region swapped from the markup WITHOUT the envelope, then its commands run (the tab count replaced) — its flashes stay out (a region load is quiet)',
        region.replacedBy === fresh && seen.length === 1 && seen[0].swapped && seen[0].p.target === '[data-nl-tabcount="7"]' && flashes.length === 0,
        { seen: seen.length, flashes });
}
{
    // R5: only the TRAILING envelope counts (JS-ENVELOPE-TAIL-001, owner 2026-12-12) — an
    // envelope-shaped block inside the markup is content, never dispatched.
    const { ctx, fetchQueue } = makeContext();
    const region = new El('section', { isConnected: true });
    region.setAttribute('data-fetch-region', 'tail');
    const fresh = new El('section');
    const fake = '<script type="application/json" data-z77-envelope>' + JSON.stringify({ commands: [{ action: 'replace-html', target: '#fake', html: 'x' }] }) + '</script>';
    const markup = '<div data-fetch-region="tail">' + fake + '</div>';
    const docFresh = new El('#doc'); docFresh.qsa['[data-fetch-region="tail"]'] = [fresh];
    ctx.parsed = { [markup]: docFresh };
    const seen = [];
    ctx._Z77.core.fetch.registerCommand('replace-html', (p) => seen.push(p.target));
    const loading = ctx._Z77.core.region.load(region, 'http://test/tail');
    fetchQueue[0].answer(response({ body: markup + '<script type="application/json" data-z77-envelope>'
        + JSON.stringify({ commands: [{ action: 'replace-html', target: '#real', html: 'y' }] }) + '</script>\n' }));
    await loading;
    check('R5 an envelope-shaped block in the middle of the markup is ignored — only the trailing one is dispatched',
        region.replacedBy === fresh && seen.length === 1 && seen[0] === '#real', seen);
    const onlyMiddle = ctx._Z77.core.fetch.extractEnvelope(markup + '<p>after</p>');
    check('R6 a block that is not at the end is no envelope (markup unchanged)', onlyMiddle.envelope === null && onlyMiddle.html === markup + '<p>after</p>');
}

// ── C: close-modal from a window that is gone ───────────────────────────────
console.log('C  close-modal');
{
    const { ctx, document } = makeContext();
    let closed = 0;
    const popup = new El('dialog', { open: true, close() { closed++; } });
    popup.qsa['[data-z77-popup-body]'] = [new El('div')];
    document.qsa['[data-z77-popup]'] = [popup];
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'close-modal' }] }, '/x', { window: '7' });
    check('C1 a request from a window that is gone does not close the open popup', closed === 0, closed);
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'close-modal' }] }, '/x');
    check('C2 from the page it closes the popup', closed === 1, closed);
}

// ── X: windows never show an error as content ───────────────────────────────
console.log('X  windows: status and envelope');
{
    const { ctx, fetchQueue, messages, timers } = makeContext();
    const opened = ctx._Z77.core.windows.open('/backend/contact/contact/edit?id=1');
    fetchQueue[0].answer(response({ status: 403, type: 'application/json', body: { status: 'error', redirect: { url: '/backend/system/login/login' } } }));
    const win = await opened;
    check('X1 a 403 envelope opens no window', win === null, win);
    timers.forEach((t) => t.fn());
    check('X2 its redirect runs (expired session → login)', ctx.location.href === '/backend/system/login/login', ctx.location.href);

    ctx.location.href = 'http://test/page';
    const opened2 = ctx._Z77.core.windows.open('/backend/contact/contact/edit?id=2');
    fetchQueue[1].answer(response({ status: 500, body: '<h1>500</h1><pre>trace</pre>' }));
    const win2 = await opened2;
    const text = messages.children.map((m) => m.children[0] && m.children[0].textContent).join(' | ');
    check('X3 a 500 page opens no window', win2 === null, win2);
    check('X4 it becomes one error message with the status', /HTTP 500/.test(text) && !/trace/.test(text), text);

    // X5: an HTML answer (popup / window content) dispatches only its TRAILING envelope
    // (JS-ENVELOPE-TAIL-001, owner 2026-12-12); the block in the middle stays markup.
    const shown = [], flashed = [];
    ctx._Z77.core.fetch.registerEnvelopeHandler('html', (html) => shown.push(html));
    ctx._Z77.core.flash.show = (_t, t) => flashed.push(t);
    const fake = '<script type="application/json" data-z77-envelope>{"flashes":[{"type":"error","text":"fake"}]}</script>';
    const getting = ctx._Z77.core.fetch.get('/backend/x');
    fetchQueue[2].answer(response({ body: '<p>a</p>' + fake + '<p>b</p><script type="application/json" data-z77-envelope>{"flashes":[{"type":"success","text":"real"}]}</script>\n' }));
    await getting;
    check('X5 only the trailing envelope is dispatched, the one in the middle stays in the markup',
        flashed.length === 1 && flashed[0] === 'real' && shown.length === 1 && shown[0] === '<p>a</p>' + fake + '<p>b</p>', { flashed, shown });
}

// ── T: tree picker — the pure parts (index, search, marks) ─────────────────
console.log('T  tree picker');
{
    const { ctx } = makeContext();
    const tp = ctx._Z77.core.treePicker;
    const nodes = [
        { id: 1, parent: null, name: 'Handelswaren' },
        { id: 2, parent: 1, name: 'Elektronik' },
        { id: 3, parent: 2, name: 'Speicher' },
        { id: 4, parent: 3, name: 'SD-Cards' },
        { id: 5, parent: 3, name: 'USB-Sticks' },
        { id: 6, parent: null, name: 'Wein' },
        { id: 7, parent: 6, name: 'Weisswein' },
        { id: 8, parent: 7, name: 'Wallis' },
        { id: 9, parent: 6, name: 'Rotwein' },
        { id: 10, parent: 9, name: 'Wallis' },
        { id: 11, parent: 99, name: 'Waise' },
        { id: 12, parent: 8, name: 'Weisswallis Spezial' },
    ];
    const idx = tp.index(nodes);
    const names = (list) => list.map((n) => n.name + ':' + n.id).join(',');
    check('T1 index: the roots in order (a node whose parent is missing counts as a root), the children per parent',
        names(idx.kids['']) === 'Handelswaren:1,Wein:6,Waise:11' && names(idx.kids['3']) === 'SD-Cards:4,USB-Sticks:5' && !idx.kids['4'], Object.keys(idx.kids));
    check('T2 index: the path of a node, the root first', idx.path['4'].map((n) => n.name).join(' › ') === 'Handelswaren › Elektronik › Speicher › SD-Cards');
    const sd = tp.search(idx, 'sd');
    check('T3 search: a part of a name on any level', names(sd.nodes) === 'SD-Cards:4' && sd.total === 1, names(sd.nodes));
    const ww = tp.search(idx, 'weiss wallis');
    check('T4 search, several words: every word in the path, at least one in the own name — the Wallis under Weisswein, not the one under Rotwein; a node with ALL words in its own name comes first, even when deeper',
        names(ww.nodes) === 'Weisswallis Spezial:12,Wallis:8', names(ww.nodes));
    const wein = tp.search(idx, 'wein');
    check('T5 search order: shallow first, then by name', names(wein.nodes) === 'Wein:6,Rotwein:9,Weisswein:7', names(wein.nodes));
    check('T6 search: a word only in the path is no hit by itself («elektronik» finds the group, not its children)', names(tp.search(idx, 'elektronik').nodes) === 'Elektronik:2');
    check('T7 search: the limit cuts the list, the total stays', tp.search(idx, 'w', 2).nodes.length === 2 && tp.search(idx, 'w', 2).total > 2);
    check('T8 search: an empty query finds nothing', tp.search(idx, '   ').total === 0);
    check('T9 marks: the words in the name, sorted, case-insensitive, overlaps dropped',
        JSON.stringify(tp.marks('Weisswein Wallis', 'wallis weiss')) === '[[0,5],[10,16]]'
        && JSON.stringify(tp.marks('SD-Cards', 'sd-c sd')) === '[[0,4]]' && JSON.stringify(tp.marks('Wein', '')) === '[]',
        [tp.marks('Weisswein Wallis', 'wallis weiss'), tp.marks('SD-Cards', 'sd-c sd')]);
    const from = SOURCE.indexOf('/* ── tree picker'), to = SOURCE.indexOf('/* ── small triggers');
    check('T10 the tree picker section builds no HTML from strings (no innerHTML / outerHTML / insertAdjacentHTML / eval — Rule 7)',
        from > 0 && to > from && !/innerHTML|outerHTML|insertAdjacentHTML|eval\(/.test(SOURCE.slice(from, to)));
}

// ── P: price mode + dated rates on a code picker (the invoice editor, owner 2026-10-19) ──
console.log('P  price mode, dated rates');
{
    const { ctx, document } = makeContext();
    ctx.Event = class { constructor(type, init) { this.type = type; this.bubbles = !!(init && init.bubbles); } };
    const option = (value, label, rate) => {
        const o = new El('option', { value, textContent: label });
        if (rate !== undefined) o.setAttribute('data-rate', rate);
        return o;
    };
    const fired = (el) => { el.events = []; el.dispatchEvent = (e) => el.events.push(e.type); return el; };
    // A row: price field + the MWST code select (label = the CODE, `data-rate` = the rate).
    const row = (price, code) => {
        const r = new El('div');
        const field = fired(new El('input', { value: price }));
        const select = fired(new El('select'));
        select.options = [option('', '–'), option('UN', 'UN', '8.1'), option('RE', 'RE', '2.6'), option('XX', 'XX')];
        select.selectedIndex = Math.max(0, select.options.findIndex((o) => o.value === code));
        select.setAttribute('data-rate-keep-label', '');
        r.qsa['[data-price-mode-price]'] = [field];
        r.qsa['[data-price-mode-rate]'] = [select];
        return { r, field, select };
    };
    const rows = [row('20.00', 'UN'), row('0.05', 'UN'), row('100.00', 'RE'), row('50.00', 'XX'), row('', 'UN')];
    const form = new El('form');
    const mode = fired(new El('select', { value: 'gross' }));
    mode.matches = (sel) => sel === 'select[data-price-mode-select]';
    mode.closest = (sel) => (sel === '[data-price-mode]' ? form : null);
    const shown = fired(new El('input', { value: 'net' }));
    form.qsa['[data-price-mode-select]'] = [mode];
    form.qsa['[data-price-mode-shown]'] = [shown];
    form.qsa['[data-row]'] = rows.map((x) => x.r);
    ctx._Z77.core.priceMode.bind();
    const settle = async () => { for (let i = 0; i < 6; i++) await tick(); };
    document.dispatch('change', { target: mode });
    await settle();
    check('P1 net → gross converts each row with ITS rate, cents half away from zero (20.00 → 21.62 at 8.1 %, 0.05 → 0.05, 100.00 → 102.60 at 2.6 %); a row without a rate and an empty price stay; the shown mode follows',
        rows.map((x) => x.field.value).join(' ') === '21.62 0.05 102.60 50.00 ' && shown.value === 'gross' && rows[0].field.events.includes('input'),
        rows.map((x) => x.field.value));
    mode.value = 'net';
    document.dispatch('change', { target: mode });
    await settle();
    check('P2 and back gross → net (21.62 → 20.00, 102.60 → 100.00)', rows.map((x) => x.field.value).join(' ') === '20.00 0.05 100.00 50.00 ' && shown.value === 'net',
        rows.map((x) => x.field.value));

    // Dated rates on the same select: the rate follows the service date, the label (the code) stays.
    const island = new El('script', { textContent: JSON.stringify({ UN: [['2011-01-01', '8'], ['2018-01-01', '7.7'], ['2024-01-01', '8.1']] }) });
    island.setAttribute('data-rate-schedule', 'invoice-vat');
    island.setAttribute('data-rate-date', 'service_from invoice_date');
    const dated = new El('form', { elements: { namedItem: (n) => (n === 'service_from' ? { value: '' } : n === 'invoice_date' ? { value: '2018-06-30' } : null) } });
    island.closest = (sel) => (sel === 'form' ? dated : null);
    const select = rows[0].select;
    const plain = fired(new El('select'));
    plain.options = [option('UN', '8.1 %', '8.1')];
    plain.selectedIndex = 0;
    dated.qsa['select[data-rate-schedule-ref="invoice-vat"]'] = [select, plain];
    ctx._Z77.core.datedRates.apply(island);
    check('P3 dated rates: the service date empty → the invoice date (2018) decides — UN 7.7 on both selects; [data-rate-keep-label] keeps the code «UN», the plain one shows «7.7 %»; a changed rate fires change',
        select.options[1].getAttribute('data-rate') === '7.7' && select.options[1].textContent === 'UN' && plain.options[0].textContent === '7.7 %'
        && select.events.includes('change'), [select.options[1].getAttribute('data-rate'), select.options[1].textContent, plain.options[0].textContent]);
}

// ── S: line sums — a lump sum counts once (the invoice editor's type, owner 2026-11-12) ──
console.log('S  line sums');
{
    const { ctx } = makeContext();
    const sumRow = (qty, price, discount, single) => {
        const r = new El('div');
        const out = new El('span');
        r.qsa['[data-sum-qty]'] = [new El('input', { value: qty })];
        r.qsa['[data-sum-price]'] = [new El('input', { value: price })];
        r.qsa['[data-sum-discount]'] = [new El('input', { value: discount })];
        r.qsa['[data-sum-amount]'] = [out];
        if (single) r.qsa['option[data-sum-single]:checked'] = [new El('option')];
        return { r, out };
    };
    const rows = [sumRow('', '10.00', '', false), sumRow('', '50.00', '10', true), sumRow('2', '10.00', '', false), sumRow('3', '5.00', '', true)];
    const scope = new El('div');
    const net = new El('span'), gross = new El('span');
    scope.qsa['[data-row]'] = rows.map((x) => x.r);
    scope.qsa['[data-sum-net]'] = [net];
    scope.qsa['[data-sum-gross]'] = [gross];
    ctx._Z77.core.sums.update(scope);
    check('S1 an empty quantity counts 1 only in a row whose selected option is [data-sum-single] (a lump sum: 50.00 less 10 % → 45.00); a service row without a quantity counts nothing; a typed quantity always counts (3 × 5.00)',
        rows.map((x) => x.out.textContent).join('|') === '|45.00|20.00|15.00' && net.textContent === '80.00' && gross.textContent === '80.00',
        [rows.map((x) => x.out.textContent), net.textContent]);
}

{
    const { ctx } = makeContext();
    const balance = (direction, base, change) => {
        const row = new El('div', { attrs: { 'data-balance': direction } });
        const out = new El('output', { attrs: { 'data-balance-negative': 'neg' } });
        row.qsa['[data-balance-base]'] = [new El('output', { value: base })];
        row.qsa['[data-balance-change]'] = [new El('input', { value: change })];
        row.qsa['[data-balance-result]'] = [out];
        ctx._Z77.core.balance.update(row);
        return out.value + (out.classList.contains('neg') ? '!' : '');
    };
    const got = [balance('1', '48', '36'), balance('-1', '14.25', '0.750'), balance('1', '61', '−1'), balance('-1', '−2', '1,5'),
        balance('1', "1'200", "1'000.125"), balance('1', '−0.5', '0.5'), balance('1', '', '3'), balance('1', '5', ''), balance('1', '5', '1.2345')];
    check('S2 «balance»: direction, sign, comma, grouping, whole thousandths, no trailing zeros, a negative result wears the class; nothing without a base or a number',
        got.join('|') === "84|13.5|60|−3.5!|2'200.125|0|||", got);
}

// ── S3–S4: a group's closing row «Total {Titel}» (owner 2026-12-22) ──
{
    const { ctx } = makeContext();
    const inserted = [];
    const box = new El('div');
    box.insertBefore = (el, ref) => { inserted.push({ el, ref }); el.parentNode = box; return el; };
    const row = ({ qty, price, child, mark, title }) => {
        const r = new El('div');
        const out = new El('span', { textContent: 'stale' });
        if (qty !== undefined) {
            r.qsa['[data-sum-qty]'] = [new El('input', { value: qty })];
            r.qsa['[data-sum-price]'] = [new El('input', { value: price })];
        }
        r.qsa['[data-sum-amount]'] = [out];
        r.qsa['[data-row-indent]'] = [new El('input', { type: 'checkbox', checked: !!child })];
        if (mark) r.qsa['[data-sum-group]'] = [mark];
        if (title !== undefined) r.qsa['[data-sum-title]'] = [new El('textarea', { value: title })];
        r.parentNode = box;
        return { r, out };
    };
    // A head (the order window's hidden type) with a price typed by mistake: it counts nothing.
    const head = row({ qty: '1', price: '99', mark: new El('input'), title: '  Montage \nam Ort' });
    const a = row({ qty: '2', price: '10.00', child: true });
    const t = row({ child: true });                                   // a text line beneath the group
    const top = row({ qty: '1', price: '5.00' });                     // not indented: closes the group
    const empty = row({ mark: new El('option', { selected: true }), title: 'Leer' });   // the invoice editor's type, chosen
    const other = row({ qty: '1', price: '7.00', mark: new El('option', { selected: false }), title: 'Kein Kopf' });
    const loose = row({ qty: '1', price: '3.00', child: true });      // indented under a priced line, no group
    t.r.nextSibling = top.r;
    const stale = new El('div');
    stale.parentNode = box;
    box.children = [stale];
    const totalEl = () => {
        const el = new El('div');
        el.qsa['[data-sum-group-title]'] = [new El('span')];
        el.qsa['[data-sum-group-amount]'] = [new El('span')];
        return el;
    };
    const tpl = new El('template', { content: { firstElementChild: { cloneNode: () => totalEl() } } });
    const scope = new El('div');
    const net = new El('span');
    const all = [head, a, t, top, empty, other, loose];
    scope.qsa['[data-row]'] = all.map((x) => x.r);
    scope.qsa['[data-sum-net]'] = [net];
    scope.qsa['template[data-sum-group-template]'] = [tpl];
    scope.qsa['[data-sum-group-total]'] = [stale];
    ctx._Z77.core.sums.update(scope);
    const one = inserted[0];
    check('S3 a group: the head counts no amount (its cell emptied), the indented lines after it are summed; the old closing row goes, ONE clone after the group\'s LAST line (a text line) with the first line of the title and the sum; a chosen group without lines gets none; an unchosen group option is a plain line',
        head.out.textContent === '' && a.out.textContent === '20.00' && !box.children.includes(stale) && inserted.length === 1
            && one.ref === top.r && one.el.qsa['[data-sum-group-title]'][0].textContent === 'Montage'
            && one.el.qsa['[data-sum-group-amount]'][0].textContent === '20.00'
            && other.out.textContent === '7.00' && net.textContent === '35.00',
        [head.out.textContent, a.out.textContent, inserted.length, one && one.el.qsa['[data-sum-group-title]'][0].textContent, net.textContent]);

    // Without the template (a document that cannot change): the server's rows stay as rendered.
    const kept = new El('div');
    kept.parentNode = box;
    box.children = [kept];
    inserted.length = 0;
    delete scope.qsa['template[data-sum-group-template]'];
    scope.qsa['[data-sum-group-total]'] = [kept];
    ctx._Z77.core.sums.update(scope);
    check('S4 without template[data-sum-group-template] the closing rows stay as the server drew them (nothing removed, nothing inserted)',
        box.children.includes(kept) && inserted.length === 0, [box.children.length, inserted.length]);
}

// ── K: the article picker's parts — pick list, add-row, focus, window context (owner 2026-10-19) ──
console.log('K  pick list, add-row, window context');
{
    const { ctx, document } = makeContext();
    ctx.Event = class { constructor(type, init) { this.type = type; this.bubbles = !!(init && init.bubbles); } };
    const fired = (el) => { el.events = []; el.dispatchEvent = (e) => el.events.push(e.type); return el; };
    const step = ctx._Z77.core.pickList.step;
    check('K1 pick list: ↓ from none → the first, ↑ from none → the last; a step stops at the ends; no items → none',
        step(-1, 1, 3) === 0 && step(-1, -1, 3) === 2 && step(0, 1, 3) === 1 && step(2, 1, 3) === 2 && step(0, -1, 3) === 0 && step(-1, 1, 0) === -1);

    // add-row: the template cloned into the box, `__i__` replaced (also in href / data-window-open),
    // the value written into the field the server named + `change` (so «fill» runs), the focus set.
    const box = fired(new El('div', { attrs: { 'data-rows': 'rows' } }));
    const article = fired(new El('input', { value: '' }));
    const qty = new El('input');
    let focused = null;
    qty.focus = () => { focused = qty; };
    const link = new El('a', { attrs: { href: '/p/article-pick?target=order-row-__i__-article', 'data-window-open': '/p/article-pick?target=order-row-__i__-article' } });
    const row = new El('div', { attrs: { 'data-row': '' } });
    row.qsa['*'] = [article, qty, link];
    row.qsa['[data-fill-url]'] = [article];
    row.qsa['[data-sum-qty]'] = [qty];
    const tpl = new El('template', { content: { firstElementChild: { cloneNode: () => row } } });
    tpl.closest = () => box;
    box.qsa['template[data-row-template="article"]'] = [tpl];
    document.qsa['[data-rows="rows"]'] = [box];
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'add-row', target: '[data-rows="rows"]', kind: 'article', values: { '[data-fill-url]': 'SD-32' }, focus: '[data-sum-qty]' }] }, '/x');
    check('K2 add-row: a clone of the template appended, `__i__` → a unique key in href and data-window-open, the article field takes the number and fires change, the quantity takes the focus, the box fires input',
        box.children[0] === row && /target=order-row-n\d+-article$/.test(link.getAttribute('href')) && link.getAttribute('data-window-open') === link.getAttribute('href')
        && article.value === 'SD-32' && article.events.includes('change') && focused === qty && box.events.includes('input'),
        [box.children.length, link.getAttribute('href'), article.value, article.events, box.events]);
    const before = box.children.length;
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'add-row', target: '[data-rows="rows"]', kind: 'text' }] }, '/x');
    check('K3 add-row without such a template adds nothing', box.children.length === before);

    const field = new El('input');
    let got = false;
    field.focus = () => { got = true; };
    document.qsa['#order-row-3-quantity'] = [field];
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'focus', target: '#order-row-3-quantity' }] }, '/x');
    check('K4 focus: the named field takes the focus', got);

    const from = SOURCE.indexOf('/* ── pick list'), to = SOURCE.indexOf('/* ── small triggers');
    check('K5 the pick list builds no HTML and runs no code from strings (Rule 7); Enter clicks the server\'s button, typing submits the search form',
        from > 0 && to > from && !/innerHTML|outerHTML|insertAdjacentHTML|eval\(/.test(SOURCE.slice(from, to))
        && SOURCE.slice(from, to).includes('active.click()') && SOURCE.slice(from, to).includes('form.requestSubmit()'));
    check('K6 windows: [data-window-with] fields ride along at the click, [autofocus] takes the focus, an Esc a control used itself keeps the window; a tree picker in a region reloads the region; a region keeps what was typed',
        SOURCE.includes("open(_withFields(opener, opener.getAttribute('data-window-open'))") && SOURCE.includes("win.querySelectorAll('[autofocus]')") && SOURCE.includes("!el.closest('[popover]')")
        && SOURCE.includes("e.key !== 'Escape' || e.defaultPrevented") && SOURCE.includes("if (inRegion) pick.setAttribute('data-fetch-region-link', '')")
        && SOURCE.includes('if (pick) pick.click();') && !SOURCE.includes('window.location.assign(link.href)') && SOURCE.includes('el.value = typed;'));

    check('K6a an open popover (a list\'s column search) keeps Esc and the click outside to itself: the window under it stays (owner 2026-12-19 — a picker\'s cells open that search); what was open is read at the press, before the browser closes it',
        SOURCE.includes('!all().length || _popoverOpen()) return;') && SOURCE.includes("document.addEventListener('pointerdown', function () { popoverAtPress = _popoverOpen(); }, true);")
        && SOURCE.includes('if (!closedPopover && e.target.isConnected'));

    // «+ Artikel» keeps the picker open (owner 2026-10-20): add-row without `focus` hands the
    // focus back to where it was (the picker's button), not into the new row behind.
    const pickBtn = new El('button');
    pickBtn.isConnected = true;
    let back = false;
    pickBtn.focus = () => { back = true; };
    const prevActive = document.activeElement;
    document.activeElement = pickBtn;
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'add-row', target: '[data-rows="rows"]', kind: 'article', values: { '[data-fill-url]': 'SD-64' } }] }, '/x');
    document.activeElement = prevActive;
    check('K7 add-row without `focus`: the row is added and the focus goes back to the element that had it (the picker stays usable)',
        back && article.value === 'SD-64', [back, article.value]);
    check('K8 windows: [data-window-dismiss] closes a chooser on a click outside it (not on the message channels, not on a removed target); wire() enhances tree pickers and publishes the action bar\'s height (--z77-form-actions-h)',
        SOURCE.includes("w.querySelector('[data-window-dismiss]')") && SOURCE.includes("e.target.closest('#messages, #flash-messages, [data-z77-help]')")
        && /_Z77\.core\.wire = function[\s\S]{0,600}_Z77\.core\.treePicker\.init\(container\);\s*_Z77\.core\.stickyTop\.init\(container\);/.test(SOURCE)
        && SOURCE.includes("setProperty('--z77-form-actions-h', (bar.offsetHeight + top) + 'px')"));

    // set-value `untouched` (the «Betreffname» of a new document, owner 2026-10-21): written only
    // while the field still holds its data-prefill; the new value becomes the data-prefill.
    const label = fired(new El('input', { value: 'Projekt', attrs: { 'data-prefill': 'Projekt' } }));
    document.qsa['#subject-label'] = [label];
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'set-value', target: '#subject-label', value: 'Referenz', untouched: true }] }, '/x');
    const followed = label.value === 'Referenz' && label.getAttribute('data-prefill') === 'Referenz' && label.events.includes('change');
    label.value = 'Eigenes';
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'set-value', target: '#subject-label', value: 'Projekt', untouched: true }] }, '/x');
    const kept = label.value === 'Eigenes' && label.getAttribute('data-prefill') === 'Referenz';
    const plain = fired(new El('input', { value: 'x' }));
    document.qsa['#no-prefill'] = [plain];
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'set-value', target: '#no-prefill', value: 'y', untouched: true }] }, '/x');
    check('K9 set-value untouched: an untouched field follows (data-prefill moves with it), a typed one keeps its value, a field without data-prefill is never written',
        followed && kept && plain.value === 'x', [label.value, label.getAttribute('data-prefill'), plain.value]);
}

// ── M: the row ⋮ as a context menu (owner 2026-10-22) — source AND the hand-patched core.min.js ──
console.log('M  context menu ([data-menu-open])');
for (const [label, src] of [['core.js', SOURCE], ['core.min.js', MIN_SOURCE]]) {
    const { ctx, document, fetchQueue, timers, flashes } = makeContext(src);
    const menu = ctx._Z77.core.menu;
    const body = document.body;
    document.documentElement.clientWidth = 1000;
    ctx.innerHeight = 600;
    const ITEMS = 'a[href], button:not([disabled]), input[type="checkbox"]:not([disabled])';
    const ACTS = 'a[href], button';
    const focusable = (el) => { el.focus = () => { document.activeElement = el; }; return el; };
    const trigger = (url, rect) => {
        const t = focusable(new El('button', { isConnected: true }));
        t.setAttribute('data-menu-open', url);
        t.setAttribute('aria-expanded', 'false');
        t.closest = (sel) => (sel === '[data-menu-open]' ? t : null);
        t.getBoundingClientRect = () => rect;
        return t;
    };
    // The menu box core.js builds: three items (the second a data-fetch-get), a note; a stub layout size.
    let made = [];
    document.createElement = (tag) => {
        const el = new El(tag, { offsetWidth: 192, offsetHeight: 100, isConnected: true });
        if (tag === 'div') {
            const item = (url) => {
                const b = focusable(new El('button', { isConnected: true, dataset: url ? { fetchGet: url } : {} }));
                b.closest = (sel) => (sel === ITEMS || sel === ACTS ? b : null);
                return b;
            };
            el.items = [item(''), item('/backend/x/edit?id=1'), item('')];
            // A real switch row (the Drive's «Aktiv»): focusable, but not an action that closes.
            el.switch = focusable(new El('input', { isConnected: true, type: 'checkbox' }));
            el.switch.closest = (sel) => (sel === ITEMS ? el.switch : null);
            el.qsa[ITEMS] = el.items;
            el.qsa['[data-fetch-get]'] = [el.items[1]];
            el.note = new El('p', { isConnected: true });
            el.contains = (x) => x === el || el.items.includes(x) || x === el.note || x === el.switch;
            made.push(el);
        }
        return el;
    };
    menu.bind();
    const click = (target) => { const e = { target, preventDefault() { this.prevented = true; } }; document.dispatch('click', e); return e; };
    const key = (target, k) => { const e = { key: k, target, preventDefault() { this.prevented = true; }, stopPropagation() { this.stopped = true; } }; return e; };
    const answer = async (i, body) => { fetchQueue[i].answer(response(body)); for (let n = 0; n < 4; n++) await tick(); };
    const outside = new El('main', { isConnected: true });
    outside.closest = () => null;
    const HUB = '<div class="be-menu" role="menu"><button role="menuitem">A</button></div>';

    const a = trigger('/backend/x/actions?id=1', { left: 300, right: 324, top: 100, bottom: 124 });
    click(a);
    check(`M1 [${label}] a click on the ⋮ sends one GET in fetch mode to its URL`,
        fetchQueue.length === 1 && fetchQueue[0].url === '/backend/x/actions?id=1' && fetchQueue[0].init.headers['X-Requested-With'] === 'XMLHttpRequest', fetchQueue.map((q) => q.url));
    await answer(0, { body: HUB });
    let box = made[0];
    check(`M2 [${label}] the answer opens ONE menu in <body>, the ⋮ aria-expanded, the first item focused`,
        body.children.length === 1 && body.children[0] === box && box.innerHTML === HUB && box.getAttribute('data-z77-menu') === ''
        && a.getAttribute('aria-expanded') === 'true' && document.activeElement === box.items[0] && menu.isOpen(), [body.children.length, a.attrs]);
    check(`M3 [${label}] placed below the ⋮, opening to the right — left edges aligned (fixed, from its rect; owner «eher unten rechts»)`, box.style.left === '300px' && box.style.top === '126px', [box.style.left, box.style.top]);

    const down = key(box.items[0], 'ArrowDown');
    box.dispatch('keydown', down);
    const atSecond = document.activeElement === box.items[1];
    box.dispatch('keydown', key(box.items[1], 'End'));
    const atEnd = document.activeElement === box.items[2];
    box.dispatch('keydown', key(box.items[2], 'ArrowDown'));
    const wrapped = document.activeElement === box.items[0];
    box.dispatch('keydown', key(box.items[0], 'ArrowUp'));
    const wrappedUp = document.activeElement === box.items[2];
    box.dispatch('keydown', key(box.items[2], 'Home'));
    check(`M4 [${label}] ↓ / End / ↓ wraps / ↑ wraps / Home move the focus over the items`,
        down.prevented && atSecond && atEnd && wrapped && wrappedUp && document.activeElement === box.items[0]);

    const esc = key(box.items[0], 'Escape');
    document.dispatch('keydown', esc);
    check(`M5 [${label}] Esc closes it (prevented — a window or dialog below keeps the key), the focus back on the ⋮`,
        body.children.length === 0 && !menu.isOpen() && esc.prevented && esc.stopped && a.getAttribute('aria-expanded') === 'false' && document.activeElement === a);

    click(a);
    await answer(1, { body: HUB });
    box = made[1];
    document.activeElement = box.items[0];
    click(outside);
    check(`M6 [${label}] a click outside closes it, the focus is not pulled back`, body.children.length === 0 && document.activeElement !== a);

    click(a);
    await answer(2, { body: HUB });
    click(a);
    check(`M7 [${label}] a second click on the same ⋮ closes it (no new request)`, body.children.length === 0 && fetchQueue.length === 3, fetchQueue.length);

    const b = trigger('/backend/x/actions?id=2', { left: 300, right: 324, top: 200, bottom: 224 });
    click(a);
    await answer(3, { body: HUB });
    const first = made[made.length - 1];
    click(b);
    const goneAtOnce = !body.children.includes(first);
    await answer(4, { body: HUB });
    check(`M8 [${label}] one at a time: another ⋮ closes the first at once and opens its own`,
        goneAtOnce && body.children.length === 1 && body.children[0] === made[made.length - 1]
        && a.getAttribute('aria-expanded') === 'false' && b.getAttribute('aria-expanded') === 'true');

    box = made[made.length - 1];
    const tCount = timers.length;
    box.items[1].dispatch('click', {});       // the item's own listener (wire(): data-fetch-get)
    click(box.items[1]);                      // … then the click reaches the document
    const stillOpen = body.children.length === 1;
    timers.slice(tCount).forEach((t) => t.fn());
    check(`M9 [${label}] an item click runs the item first (its data-fetch-get GET — the dialog), then closes the menu, the focus on the ⋮`,
        fetchQueue.length === 6 && fetchQueue[5].url === '/backend/x/edit?id=1' && stillOpen && body.children.length === 0 && document.activeElement === b, fetchQueue.map((q) => q.url));

    const near = trigger('/backend/x/actions?id=3', { left: 950, right: 974, top: 560, bottom: 584 });
    click(near);
    await answer(6, { body: HUB });
    box = made[made.length - 1];
    check(`M10 [${label}] no room below → it opens above; no room on the right → it opens to the left (right edges aligned)`,
        box.style.top === '458px' && box.style.left === '782px', [box.style.top, box.style.left]);
    box.dispatch('keydown', key(box.items[0], 'Tab'));
    check(`M11 [${label}] Tab closes it and gives the focus back to the ⋮`, body.children.length === 0 && document.activeElement === near);

    click(a);
    await answer(7, { body: HUB });
    document.dispatch('scroll', { target: made[made.length - 1].note });
    const keptOnInnerScroll = body.children.length === 1;
    document.dispatch('scroll', { target: outside });
    check(`M12 [${label}] a scroll inside the menu keeps it; a scroll outside closes it (a fixed box must not float away from its row)`,
        keptOnInnerScroll && body.children.length === 0);

    const count = made.length;
    click(a);
    click(b);
    await answer(8, { body: HUB });
    const staleDropped = made.length === count;
    await answer(9, { body: HUB });
    check(`M13 [${label}] a slow answer for a replaced request opens nothing; the latest one opens`,
        staleDropped && body.children.length === 1 && b.getAttribute('aria-expanded') === 'true');
    document.dispatch('keydown', key(outside, 'Escape'));

    click(a);
    await answer(10, { status: 404, type: 'application/json', body: { status: 'error', flashes: [{ type: 'error', text: 'Backup nicht gefunden' }], messages: [] } });
    check(`M14 [${label}] an error envelope opens no menu; its flash is shown`,
        body.children.length === 0 && !menu.isOpen() && flashes.children.some((f) => f.children[0] && f.children[0].textContent === 'Backup nicht gefunden'));

    click(a);
    await answer(11, { body: HUB });
    box = made[made.length - 1];
    box.qsa[ITEMS] = [box.switch].concat(box.items);
    document.activeElement = box.items[2];
    box.dispatch('keydown', key(box.items[2], 'ArrowDown'));
    const switchFocused = document.activeElement === box.switch;
    const before = timers.length;
    click(box.switch);
    timers.slice(before).forEach((t) => t.fn());
    check(`M15 [${label}] a switch row (the Drive's «Aktiv») takes the focus in the ↑/↓ round and keeps the menu open when it toggles`,
        switchFocused && body.children.length === 1 && menu.isOpen());
    document.dispatch('keydown', key(outside, 'Escape'));
}

// ── L: the live listener — asks while it is wanted, stays silent when it fails ──────────
console.log('L  live listener');
{
    const json = (body) => response({ type: 'application/json', body: { status: 'success', ...body } });
    const settle = async () => { for (let i = 0; i < 6; i++) await tick(); };
    const setup = (attrs = {}, src = SOURCE) => {
        const made = makeContext(src);
        const el = new El('div', { isConnected: true });
        el.setAttribute('data-fetch-live', '/status');
        Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
        const box = new El('div');
        box.qsa['[data-fetch-live]'] = [el];
        made.ctx._Z77.core.live.init(box);
        // Runs the timers that are due and forgets them, as the browser would.
        const fire = () => made.timers.splice(0).forEach((t) => t.fn());
        return { ...made, el, box, fire };
    };

    {
        const { fetchQueue, timers, el, box, ctx, fire } = setup({ 'data-fetch-live-every': '30' });
        check('L1 no request before the first interval', fetchQueue.length === 0);
        check('L2 the interval comes from the attribute', timers.length === 1 && timers[0].ms === 30000, timers[0] && timers[0].ms);
        ctx._Z77.core.live.init(box);
        check('L3 wiring the same element twice starts one listener', timers.length === 1, timers.length);
        fire();
        check('L4 the request: GET in fetch mode, never from a cache', fetchQueue.length === 1
            && fetchQueue[0].url === '/status' && fetchQueue[0].init.headers['X-Requested-With'] === 'XMLHttpRequest'
            && fetchQueue[0].init.headers['X-Z77-Live'] === '1'
            && fetchQueue[0].init.cache === 'no-store' && !fetchQueue[0].init.method);
        check('L5 no next question while the answer is out (no overlap)', timers.length === 0, timers.length);
        fetchQueue[0].answer(response({ status: 204, type: '' }));
        await settle();
        check('L6 204: nothing happens, the next question is scheduled', timers.length === 1 && el.isConnected);
    }
    check('L7 no interval given → the default 10 s', setup().timers[0].ms === 10000);
    check('L8 below the floor → 5 s', setup({ 'data-fetch-live-every': '1' }).timers[0].ms === 5000);
    {
        const { ctx, timers } = makeContext();
        ctx._Z77.core.live.init(new El('div'));
        check('L9 nothing in the markup → no timer', timers.length === 0);
    }

    {
        const { ctx, document, fetchQueue, timers, fire } = setup();
        ctx._Z77.core.live.bind();
        document.hidden = true;
        fire();
        check('L10 a hidden tab sends nothing', fetchQueue.length === 0 && timers.length === 0);
        document.dispatch('visibilitychange');
        check('L11 still hidden: a stray event sends nothing', fetchQueue.length === 0);
        document.hidden = false;
        document.dispatch('visibilitychange');
        check('L12 back on the tab: it asks at once', fetchQueue.length === 1);
        document.dispatch('visibilitychange');
        check('L13 …and once', fetchQueue.length === 1);
    }
    {
        const { fetchQueue, timers, el, fire } = setup();
        el.closest = (sel) => (sel === 'dialog:not([open])' ? new El('dialog') : null);
        fire();
        check('L14 inside a closed dialog: no request, it looks again later', fetchQueue.length === 0 && timers.length === 1);
    }
    {
        const { fetchQueue, timers, el, fire } = setup();
        el.isConnected = false;
        fire();
        check('L15 out of the document: no request, no further timer', fetchQueue.length === 0 && timers.length === 0);
    }

    {
        const { document, fetchQueue, timers, el, fire } = setup();
        const target = new El('div');
        document.qsa['#progress'] = [target];
        fire();
        fetchQueue[0].answer(json({ commands: [{ action: 'update-text', target: '#progress', text: '40 %' }] }));
        await settle();
        check('L16 the answer\'s commands run, the controller names the target', target.textContent === '40 %', target.textContent);
        check('L17 …and it goes on', timers.length === 1);
        document.qsa['#self'] = [el];
        fire();
        fetchQueue[1].answer(json({ commands: [{ action: 'stop-live', target: '#self' }] }));
        await settle();
        check('L18 stop-live: the attribute is gone, no further question', !el.hasAttribute('data-fetch-live') && timers.length === 0);
    }
    {
        const { document, fetchQueue, timers, el, fire } = setup();
        const target = new El('div');
        document.qsa['#progress'] = [target];
        fire();
        el.isConnected = false;
        fetchQueue[0].answer(json({ commands: [{ action: 'update-text', target: '#progress', text: 'stale' }] }));
        await settle();
        check('L19 closed while the request ran: its commands do not run, it ends', target.textContent === '' && timers.length === 0);
    }
    {
        // The controller replaced the listener: the old one ends and the fragment's own one runs.
        const { document, fetchQueue, timers, el, fire } = setup();
        const parent = new El('div');
        const fresh = new El('div');
        fresh.setAttribute('data-fetch-live', '/status2');
        parent.replaceChild = () => { el.isConnected = false; fresh.isConnected = true; };
        el.parentNode = parent;
        document.qsa['#self'] = [el];
        const content = new El('#fragment', { childNodes: [fresh] });
        content.qsa['[data-fetch-live]'] = [fresh];
        const createElement = document.createElement;
        document.createElement = (t) => (t === 'template' ? new El('template', { content }) : createElement(t));
        fire();
        fetchQueue[0].answer(json({ commands: [{ action: 'replace-html', target: '#self', html: '<div></div>' }] }));
        await settle();
        check('L20 a replaced listener hands over: one timer, the fragment\'s', timers.length === 1, timers.length);
        fire();
        check('L21 …which asks its own URL', fetchQueue[1] && fetchQueue[1].url === '/status2', fetchQueue[1] && fetchQueue[1].url);
    }

    // A listener's reload or redirect waits while someone is at work (owner 2026-11-02).
    {
        const { ctx, document, fetchQueue, timers, fire } = setup();
        const moved = [];
        ctx.location.reload = () => moved.push('reload');
        document.qsa['dialog[open]'] = [new El('dialog')];
        const target = new El('div');
        document.qsa['#progress'] = [target];
        fire();
        fetchQueue[0].answer(json({ commands: [
            { action: 'update-text', target: '#progress', text: 'fertig' },
            { action: 'reload' },
        ] }));
        await settle();
        check('L30 an open dialog: the reload waits', moved.length === 0, moved.length);
        check('L31 …the rest of the answer ran', target.textContent === 'fertig', target.textContent);
        const calm = () => timers.filter((t) => t.ms === 2000);
        check('L32 …one calm check, and the listener goes on', calm().length === 1 && timers.length === 2, timers.length);
        calm()[0].fn();
        check('L33 still open: still no reload, it looks again', moved.length === 0 && calm().length === 2, calm().length);
        document.qsa['dialog[open]'] = [];
        calm()[1].fn();
        check('L34 dialog closed: the reload happens, once', moved.length === 1, moved.length);
    }
    {
        const { ctx, document, fetchQueue, timers, fire } = setup();
        const moved = [];
        ctx.location.reload = () => moved.push('reload');
        document.qsa['form[data-dirty="dirty"]'] = [new El('form')];
        fire();
        fetchQueue[0].answer(json({ commands: [{ action: 'reload' }] }));
        await settle();
        fire();
        fetchQueue[1].answer(json({ commands: [{ action: 'reload' }] }));
        await settle();
        const calm = timers.filter((t) => t.ms === 2000);
        check('L35 unsaved changes: the reload waits, a second answer adds no second wait', moved.length === 0 && calm.length === 1, calm.length);
        document.qsa['form[data-dirty="dirty"]'] = [];
        calm[0].fn();
        check('L36 saved: one reload', moved.length === 1, moved.length);
    }
    {
        const { ctx, document, fetchQueue, fire } = setup();
        const moved = [];
        ctx.location.reload = () => moved.push('reload');
        const closed = new El('form');
        closed.closest = (sel) => (sel === 'dialog:not([open])' ? new El('dialog') : null);
        document.qsa['form[data-dirty="dirty"]'] = [closed];
        fire();
        fetchQueue[0].answer(json({ commands: [{ action: 'reload' }] }));
        await settle();
        check('L36.1 unsaved changes in a closed dialog: reload', moved.length === 1, moved.length);
    }
    {
        const { ctx, document, fetchQueue, timers, fire } = setup();
        const moved = [];
        ctx.location.reload = () => moved.push('reload');
        const typed = new El('input', { type: 'text', value: 'halb getippt', defaultValue: '' });
        const hidden = new El('input', { type: 'hidden', value: 'x', defaultValue: '' });
        document.qsa['input, textarea, select'] = [hidden, typed];
        fire();
        fetchQueue[0].answer(json({ commands: [{ action: 'reload' }] }));
        await settle();
        check('L37 a typed field in a form nobody tracks: the reload waits', moved.length === 0);
        typed.value = '';
        timers.filter((t) => t.ms === 2000)[0].fn();
        check('L38 back to its loaded value, a hidden field does not count: reload', moved.length === 1, moved.length);
    }
    // A select counts as changed only against what the browser selects by itself (FETCH-LIVE-001,
    // client-a.example 2026-11-03: a finished job stood at 83 % for ever behind a select without `selected`).
    for (const [label, src] of [['core.js', SOURCE], ['core.min.js', MIN_SOURCE]]) {
        const opt = (selected, defaultSelected = false, disabled = false) =>
            new El('option', { selected, defaultSelected, matches: (sel) => sel === ':disabled' && disabled });
        const select = (options, props = {}) => new El('select', { options, multiple: false, size: 0, ...props });
        const inClosedDialog = (field) => { field.closest = (sel) => (sel === 'dialog:not([open])' ? new El('dialog') : null); return field; };
        const cleaned = (type, value, defaultValue, clean) => new El('input', { type, value, defaultValue,
            cloneNode: () => ({ set value(v) { this.read = clean(v); }, get value() { return this.read; } }) });
        const fileInput = (value) => new El('input', { type: 'file', value, defaultValue: 'stray',
            cloneNode: () => ({ set value(v) { throw new Error('InvalidStateError: ' + v); } }) });
        const cases = [
            ['a single select without `selected`, untouched: first option', select([opt(true), opt(false)]), false],
            ['… the first enabled option, the disabled one before it skipped', select([opt(false, false, true), opt(true)]), false],
            ['… the user picked another one', select([opt(false), opt(true)]), true],
            ['… the user picked the disabled first one by script', select([opt(true, false, true), opt(false)]), true],
            ['two `selected` in a single select, untouched: the last one wins', select([opt(false, true), opt(true, true)]), false],
            ['… the user went to the earlier one', select([opt(true, true), opt(false, true)]), true],
            ['a marked option, untouched', select([opt(false), opt(true, true)]), false],
            ['… the user went back to the first', select([opt(true), opt(false, true)]), true],
            ['a list (size 5) without `selected`, untouched: nothing selected', select([opt(false), opt(false)], { size: 5 }), false],
            ['… the user picked one', select([opt(true), opt(false)], { size: 5 }), true],
            ['a multiple select, nothing selected, untouched', select([opt(false), opt(false)], { multiple: true }), false],
            ['… one picked', select([opt(false), opt(true)], { multiple: true }), true],
            ['… two marked, both still selected', select([opt(true, true), opt(true, true)], { multiple: true }), false],
            ['… two marked, one taken away', select([opt(true, true), opt(false, true)], { multiple: true }), true],
            ['… one marked, another added', select([opt(true, true), opt(true)], { multiple: true }), true],
            ['a select without options', select([]), false],
            // The browser's clean-up of a value, as Edge shows it (2026-11-03).
            ['a range without `value`, untouched', cleaned('range', '50', '', () => '50'), false],
            ['… moved', cleaned('range', '70', '', () => '50'), true],
            ['a color without `value`, untouched', cleaned('color', '#000000', '', () => '#000000'), false],
            ['a color in capitals, untouched', cleaned('color', '#ffffff', '#FFFFFF', (v) => v.toLowerCase()), false],
            ['… changed', cleaned('color', '#000000', '#FFFFFF', (v) => v.toLowerCase()), true],
            ['a file input, nothing picked, with a stray `value`: never written to', fileInput(''), false],
            ['… a file picked', fileInput('C:\fakepath\a.pdf'), true],
            // A closed dialog is put away (owner 2026-11-03): the field counts again when it opens.
            ['a typed field in a closed dialog', inClosedDialog(new El('input', { type: 'text', value: 'x', defaultValue: '' })), false],
            ['a changed select in a closed dialog', inClosedDialog(select([opt(false), opt(true)])), false],
        ];
        for (const [i, [name, field, waits]] of cases.entries()) {
            const { ctx, document, fetchQueue, fire } = setup({}, src);
            const moved = [];
            ctx.location.reload = () => moved.push('reload');
            document.qsa['input, textarea, select'] = [field];
            fire();
            fetchQueue[0].answer(json({ commands: [{ action: 'reload' }] }));
            await settle();
            check(`L38.${i + 1} [${label}] ${name}: ${waits ? 'the reload waits' : 'reload'}`, moved.length === (waits ? 0 : 1), moved.length);
        }
    }
    {
        const { ctx, document, fetchQueue, timers, fire } = setup();
        document.qsa['dialog[open]'] = [new El('dialog')];
        fire();
        fetchQueue[0].answer(json({ redirect: { url: '/weiter' } }));
        await settle();
        timers.filter((t) => t.ms === 0).forEach((t) => t.fn());
        check('L39 a redirect waits the same way', ctx.location.href === 'http://test/page', ctx.location.href);
        document.qsa['dialog[open]'] = [];
        timers.filter((t) => t.ms === 2000)[0].fn();
        timers.filter((t) => t.ms === 0).forEach((t) => t.fn());
        check('L40 …and happens when the dialog is closed', ctx.location.href === '/weiter', ctx.location.href);
    }
    {
        const { ctx, fetchQueue, fire } = setup();
        const moved = [];
        ctx.location.reload = () => moved.push('reload');
        fire();
        fetchQueue[0].answer(json({ commands: [{ action: 'reload' }] }));
        await settle();
        check('L41 nobody at work: the reload happens at once', moved.length === 1, moved.length);
    }
    {
        // An ordinary fetch the user started is not touched: only the listener holds.
        const { ctx, document } = makeContext();
        const moved = [];
        ctx.location.reload = () => moved.push('reload');
        document.qsa['dialog[open]'] = [new El('dialog')];
        ctx._Z77.core.fetch.handleEnvelope({ status: 'success', commands: [{ action: 'reload' }] }, '/x');
        check('L42 a reload from the user\'s own action stays immediate', moved.length === 1, moved.length);
    }
    {
        // A list that updates itself (owner 2026-11-15, creditor journal): a region or window
        // reload from a listener waits like a reload — a ticked row or a typed search stays.
        const { ctx, document, fetchQueue, timers, fire } = setup();
        const loaded = [];
        ctx._Z77.core.region.load = (_region, url) => loaded.push(url);
        document.qsa['[data-fetch-region="journal"]'] = [new El('div')];
        document.qsa['form[data-dirty="dirty"]'] = [new El('form')];
        fire();
        fetchQueue[0].answer(json({ commands: [{ action: 'refresh-region', name: 'journal' }] }));
        await settle();
        check('L43 someone at work: the region reload waits', loaded.length === 0, loaded.length);
        document.qsa['form[data-dirty="dirty"]'] = [];
        timers.filter((t) => t.ms === 2000)[0].fn();
        check('L44 …and happens when the work is done, once', loaded.length === 1, loaded.length);
    }
    {
        const { ctx } = makeContext();
        const reloaded = [];
        const win = new El('div');
        ctx._Z77.core.windows.byId = (id) => (id === 'w7' ? win : null);
        ctx._Z77.core.windows.reload = (w) => reloaded.push(w);
        ctx._Z77.core.fetch.handleEnvelope({ status: 'success', commands: [{ action: 'refresh-window' }] }, '/live', { window: 'w7' });
        check('L45 refresh-window without `window`: the window the answer came from', reloaded.length === 1 && reloaded[0] === win, reloaded.length);
    }
    // A switch that saves itself is no unsaved work (FETCH-LIVE-TOGGLE-001, z77.ch 2026-11-17: the
    // creditor journal's «KI-Erkennung» flipped once, and the list's own refresh after «Jetzt
    // erkennen» waited for ever — the row stayed «in Arbeit …» until F5).
    for (const [label, src] of [['core.js', SOURCE], ['core.min.js', MIN_SOURCE]]) {
        const toggled = async (answer) => {
            const env = setup({}, src);
            const loaded = [];
            env.ctx._Z77.core.region.load = (_region, url) => loaded.push(url);
            env.document.qsa['[data-fetch-region="journal"]'] = [new El('div')];
            const sw = new El('input', { type: 'checkbox', checked: false, defaultChecked: false, disabled: false, dataset: { fetchToggle: '/ai-switch' } });
            env.document.qsa['input, textarea, select'] = [sw];
            const box = new El('div');
            box.qsa['[data-fetch-toggle]'] = [sw];
            env.ctx._Z77.core.wire(box);
            sw.checked = true;
            sw.dispatch('change');
            env.fetchQueue[0].answer(answer);
            await settle();
            env.timers.splice(0).filter((t) => t.ms !== 2000).forEach((t) => t.fn());   // the listener's turn
            env.fetchQueue[1].answer(json({ commands: [{ action: 'refresh-region', name: 'journal' }] }));
            await settle();
            return { sw, loaded, post: env.fetchQueue[0] };
        };
        const on = await toggled(json({}));
        check(`L46 [${label}] a stored switch: its new state is its loaded state`, on.post.init.method === 'POST' && on.sw.checked === true && on.sw.defaultChecked === true, on.sw.defaultChecked);
        check(`L47 [${label}] …so the listener's region reload afterwards runs at once`, on.loaded.length === 1, on.loaded.length);
        const refused = await toggled(response({ status: 403, type: 'application/json', body: { status: 'error', flashes: [{ type: 'error', text: 'Nein' }] } }));
        check(`L48 [${label}] a refused switch goes back, its loaded state unchanged, nothing held`, refused.sw.checked === false && refused.sw.defaultChecked === false && refused.loaded.length === 1, refused.loaded.length);
    }

    const retries = [
        ['a network failure', (q) => q.fail(new Error('net'))],
        ['a 500', (q) => q.answer(response({ status: 500, type: 'application/json', body: { status: 'error', flashes: [{ type: 'error', text: 'x' }] } }))],
        ['a 503 page', (q) => q.answer(response({ status: 503, body: 'down' }))],
        ['a 429', (q) => q.answer(response({ status: 429, body: 'slow' }))],
        ['a broken body', (q) => q.answer(response({ type: 'application/json', body: '{broken' }))],
    ];
    for (const [label, act] of retries) {
        const { fetchQueue, timers, messages, flashes, fire } = setup();
        fire();
        act(fetchQueue[0]);
        await settle();
        check(`L22 ${label}: silent, asks again`, timers.length === 1 && messages.children.length === 0 && flashes.children.length === 0);
    }
    const ends = [
        ['a 401', (q) => q.answer(response({ status: 401, type: 'application/json', body: { status: 'error', redirect: { url: '/login' } } }))],
        ['a 403', (q) => q.answer(response({ status: 403, type: 'application/json', body: { status: 'error', flashes: [{ type: 'error', text: 'x' }] } }))],
        ['a 404', (q) => q.answer(response({ status: 404, body: 'gone' }))],
        ['the login page (an expired session)', (q) => q.answer(response({ body: '<html>login</html>' }))],
    ];
    for (const [label, act] of ends) {
        const { ctx, fetchQueue, timers, messages, flashes, fire } = setup();
        let popups = 0;
        ctx._Z77.core.popup.show = () => { popups++; };
        fire();
        act(fetchQueue[0]);
        await settle();
        check(`L23 ${label}: ends, silent, no popup, no jump`, timers.length === 0 && popups === 0
            && messages.children.length === 0 && flashes.children.length === 0 && ctx.location.href === 'http://test/page');
    }
    {
        const { fetchQueue, timers, flashes, fire } = setup();
        fire();
        fetchQueue[0].answer(response({ type: 'application/json', body: { status: 'error', flashes: [{ type: 'error', text: 'Nicht möglich' }] } }));
        await settle();
        check('L24 an error envelope: its flash once, then it ends', flashes.children.length === 1 && timers.length === 0);
    }
}

// ── E: Enter in the rows ([data-rows-enter], owner 2026-11-12) ──────────────
// The owner's browser test: Enter in the article number saved at once (implicit submission) while
// «fill» was still asking — a mixed row was stored. Enter in a row now moves on and never submits.
console.log('E  Enter in the rows');
{
    const FIELDS = 'input, select, textarea';
    const FIRST = 'input:not([type="hidden"]):not([type="checkbox"]), textarea, select';
    const settle = async () => { for (let i = 0; i < 6; i++) await tick(); };
    const setup = (attrs = { 'data-rows': 'rows', 'data-rows-enter': 'article' }) => {
        const env = makeContext();
        const { ctx, document } = env;
        ctx.Event = class { constructor(type, init) { this.type = type; this.bubbles = !!(init && init.bubbles); } };
        ctx._Z77.core.rows.bind();
        ctx._Z77.core.fill.bind();
        const box = new El('div', { attrs: { ...attrs } });
        box.events = [];
        box.dispatchEvent = (e) => box.events.push(e.type);
        const field = (row, tag, props = {}, attrs = {}) => {
            const el = new El(tag, Object.assign({ type: tag === 'input' ? 'text' : tag, value: '', defaultValue: '' }, props));
            Object.assign(el.attrs, attrs);
            el.closest = (sel) => (sel === '[data-row]' || sel === '[data-fill-scope]' ? row : null);
            el.matches = (sel) => (sel === ':disabled' ? !!el.disabled : /^\[[\w-]+\]$/.test(sel) && el.hasAttribute(sel.slice(1, -1)));
            el.focus = () => { document.activeElement = el; };
            el.dispatchEvent = () => {};
            return el;
        };
        const makeRow = () => {
            const row = new El('div', { attrs: { 'data-row': '' } });
            const f = {
                hidden: field(row, 'input', { type: 'hidden' }),
                indent: field(row, 'input', { type: 'checkbox' }, { 'data-row-indent': '' }),
                article: field(row, 'input', {}, { 'data-fill-url': '/o/article-defaults' }),
                code: field(row, 'input'),
                text: field(row, 'textarea', {}, { 'data-fill-key': 'text' }),
                qty: field(row, 'input', {}, { 'data-sum-qty': '' }),
                unit: field(row, 'input', {}, { 'data-fill-key': 'unit' }),
                price: field(row, 'input', {}, { 'data-fill-key': 'price' }),
                discount: field(row, 'input'),
                rate: field(row, 'select', { disabled: true, tabIndex: -1 }),
            };
            row.qsa[FIELDS] = Object.values(f);
            row.qsa['[data-sum-qty]'] = [f.qty];
            row.qsa['[data-fill-key]'] = [f.text, f.unit, f.price];
            box.appendChild(row);
            return { row, f };
        };
        const template = () => {
            const row = new El('div', { attrs: { 'data-row': '' } });
            const first = field(row, 'input', {}, { 'data-fill-url': '/o/article-defaults' });
            row.qsa['*'] = [first];
            row.qsa[FIRST] = [first];
            const tpl = new El('template', { content: { firstElementChild: { cloneNode: () => row } } });
            tpl.closest = () => box;
            box.qsa['template[data-row-template="article"]'] = [tpl];
            return { row, first };
        };
        const enter = (target, mods = {}) => {
            const e = Object.assign({ key: 'Enter', target, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } }, mods);
            document.dispatch('keydown', e);
            return e;
        };
        return { ...env, box, makeRow, template, enter };
    };

    {
        const { document, makeRow, enter } = setup();
        const a = makeRow(), b = makeRow();
        document.activeElement = a.f.unit;
        const e1 = enter(a.f.unit);
        check('E1 Enter in a one-line field of a row: no submit (prevented), the focus on the next field (like Tab)',
            e1.defaultPrevented && document.activeElement === a.f.price);
        enter(a.f.code);
        check('E2 the code → the text (a textarea is a stop)', document.activeElement === a.f.text);
        const e3 = enter(a.f.discount);
        check('E3 the last field of a row → the first field of the next row; the disabled tabindex -1 rate, the hidden field and the indent checkbox skipped',
            e3.defaultPrevented && document.activeElement === b.f.article);
        a.f.price.readOnly = true;
        enter(a.f.unit);
        const readOnlySkipped = document.activeElement === a.f.discount;
        b.f.unit.noBox = true;
        b.f.price.tabIndex = -1;
        enter(b.f.qty);
        check('E4 skipped too: a read-only field, a field not shown (no box), a tabindex -1 field',
            readOnlySkipped && document.activeElement === b.f.discount);
        document.activeElement = a.f.text;
        const e5 = enter(a.f.text);
        check('E5 a textarea keeps Enter (a line break): not prevented, the focus stays', !e5.defaultPrevented && document.activeElement === a.f.text);
        document.activeElement = a.f.unit;
        const mods = [{ shiftKey: true }, { ctrlKey: true }, { altKey: true }, { metaKey: true }].map((m) => enter(a.f.unit, m));
        check('E6 Shift / Ctrl / Alt / Meta + Enter in a one-line field: no submit (prevented), but no move either (lead decision 2026-11-12)',
            mods.every((e) => e.defaultPrevented) && document.activeElement === a.f.unit);
        const ime = [{ isComposing: true }, { keyCode: 229 }].map((m) => enter(a.f.unit, m));
        check('E6b an IME composition is left to the browser (not prevented, no move)',
            ime.every((e) => !e.defaultPrevented) && document.activeElement === a.f.unit);
    }

    {
        const { document, box, makeRow, template, enter } = setup();
        makeRow();
        const b = makeRow();
        const t = template();
        document.activeElement = b.f.discount;
        const shifted = enter(b.f.discount, { shiftKey: true });
        check('E6c Shift+Enter in the last field of the last row: prevented, no new row',
            shifted.defaultPrevented && box.children.length === 2 && document.activeElement === b.f.discount);
        const e = enter(b.f.discount);
        check('E7 the last field of the last row: a new row of the container\'s kind (data-rows-enter) appended, its first field focused, the box fires input',
            e.defaultPrevented && box.children.length === 3 && box.children[2] === t.row && document.activeElement === t.first && box.events.includes('input'),
            [box.children.length, box.events]);
    }

    {
        const { document, box, makeRow, enter } = setup();
        const a = makeRow();
        document.activeElement = a.f.discount;
        const e = enter(a.f.discount);
        check('E8 no template (a booked document): Enter still never submits, nothing added, the focus stays',
            e.defaultPrevented && box.children.length === 1 && document.activeElement === a.f.discount);
    }

    {
        const { document, fetchQueue, makeRow, enter } = setup();
        const a = makeRow();
        a.f.article.value = 'SD-32';
        document.activeElement = a.f.article;
        const e = enter(a.f.article);
        check('E9 Enter in the article with a new number: no submit, the fill asks, the focus waits for the answer',
            e.defaultPrevented && fetchQueue.length === 1 && fetchQueue[0].url.includes('value=SD-32') && document.activeElement === a.f.article,
            fetchQueue.map((q) => q.url));
        fetchQueue[0].answer(response({ type: 'application/json', body: { status: 'success', data: { fill: { text: 'Brot', unit: 'Stk', price: '3.50' } } } }));
        await settle();
        check('E10 the answer fills the row, then the focus lands on the quantity', a.f.text.value === 'Brot' && a.f.price.value === '3.50' && document.activeElement === a.f.qty,
            [a.f.text.value, a.f.price.value]);
        document.dispatch('change', { target: a.f.article });
        check('E11 the blur\'s change after the Enter does not ask a second time', fetchQueue.length === 1, fetchQueue.length);
        a.f.article.value = 'SD-33';
        document.dispatch('change', { target: a.f.article });
        check('E12 a later change (typed + Tab, the picker) still asks', fetchQueue.length === 2, fetchQueue.length);
    }

    {
        const { document, fetchQueue, makeRow, enter } = setup();
        const a = makeRow();
        a.f.article.value = a.f.article.defaultValue = 'SD-32';
        document.activeElement = a.f.article;
        const e = enter(a.f.article);
        await settle();
        check('E13 Enter in an unchanged article: no ask, straight to the quantity', e.defaultPrevented && fetchQueue.length === 0 && document.activeElement === a.f.qty);
        a.f.article.value = 'SD-64';
        document.activeElement = a.f.article;
        enter(a.f.article);
        document.activeElement = a.f.discount;   // tabbed on while the fill asks
        fetchQueue[0].answer(response({ type: 'application/json', body: { status: 'success', data: { fill: { text: 'Milch' } } } }));
        await settle();
        check('E14 moved on while the fill asked: the answer fills, the focus is left where the user is',
            a.f.text.value === 'Milch' && document.activeElement === a.f.discount);
        document.activeElement = a.f.article;
        enter(a.f.article);
        await settle();
        check('E15 Enter again on the value asked last: no second ask', fetchQueue.length === 1 && document.activeElement === a.f.qty, fetchQueue.length);
    }

    {
        const { document, makeRow, enter } = setup({ 'data-rows': 'identity' });
        const a = makeRow();
        document.activeElement = a.f.unit;
        const e = enter(a.f.unit);
        check('E16 a [data-rows] without data-rows-enter (the backend user\'s senders) keeps the form\'s Enter', !e.defaultPrevented && document.activeElement === a.f.unit);
    }
}

// ── G: a GET form in a window ([data-window-form], owner decision E16, 2026-11-12) ──────────
console.log('G  GET form in a window');
{
    const { ctx, document, fetchQueue } = makeContext();
    // FormData over the stub form's `pairs` (+ the submitter), as the browser builds it.
    ctx.FormData = class {
        constructor(form, sub) { this.pairs = form.pairs.slice(); if (sub && sub.name) this.pairs.push([sub.name, sub.value]); }
        forEach(fn) { this.pairs.forEach(([k, v]) => fn(v, k)); }
    };
    ctx._Z77.core.windows.bind();
    const body = new El('div'), title = new El('span'), head = new El('header');
    const win = new El('section', { isConnected: true });
    win.setAttribute('data-z77-window', '4');
    win.qsa = { '.z77-window__body': [body], '.z77-window__title': [title], '.z77-window__head': [head] };
    win._z77Origin = 'region:receipt-journal-find-list';
    document.qsa['[data-z77-windows] > [data-z77-window]'] = [win];
    const inWin = (sel) => (sel === '[data-z77-window]' ? win : null);
    let submitted = 0;
    const form = new El('form', { action: 'http://test/j/confirm-post', pairs: [['cutoff', '2026-11-30'], ['empty', '']], requestSubmit() { submitted++; }, closest: inWin });
    form.setAttribute('method', 'get');
    form.setAttribute('data-window-form', 'change');
    const submit = (target, submitter = null) => {
        const e = { target, submitter, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } };
        document.dispatch('submit', e);
        return e;
    };
    const e1 = submit(form);
    check('G1 inside a window: the GET form is taken (no page load), its fields as the query (an empty one left out), the window\'s origin kept',
        e1.defaultPrevented && fetchQueue.length === 1 && fetchQueue[0].url === 'http://test/j/confirm-post?cutoff=2026-11-30&_origin=region%3Areceipt-journal-find-list', fetchQueue.map((f) => f.url));
    form.pairs = [['cutoff', '2026-10-31']];
    submit(form);
    fetchQueue[1].answer(response({ body: '<div data-window="journal-post">NEW</div>' }));
    await tick(); await tick(); await tick();
    fetchQueue[0].answer(response({ body: '<div data-window="journal-post">OLD</div>' }));
    await tick(); await tick(); await tick();
    check('G2 the latest load fills the window — an older answer arriving after it is dropped; the window remembers the new address',
        body.innerHTML === '<div data-window="journal-post">NEW</div>' && /cutoff=2026-10-31/.test(win._z77Src), [body.innerHTML, win._z77Src]);

    const select = new El('select', { form });
    document.dispatch('change', { target: select });
    const date = new El('input', { type: 'date', form, isConnected: true });
    document.activeElement = date;
    document.dispatch('change', { target: date });
    const whileTyping = submitted;
    document.dispatch('focusout', { target: date });
    check('G3 data-window-form="change": a choice submits at once; a typed date only when it loses the focus (typing is never cut off)',
        whileTyping === 1 && submitted === 2, [whileTyping, submitted]);
    // A disabled field is no choice: a picker above the window may still write one that waits for unsaved changes.
    document.dispatch('change', { target: new El('input', { type: 'hidden', form, disabled: true }) });
    check('G3b a DISABLED field (`data-dirty-locks`: the window holds unsaved changes) submits nothing, so nothing typed is lost', submitted === 2, submitted);
    form.setAttribute('data-window-form', '');
    document.dispatch('change', { target: select });
    check('G4 without ="change" a field change sends nothing', submitted === 2, submitted);

    const before = fetchQueue.length;
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'refresh-window', window: '4' }] }, '/x');
    check('G5 refresh-window: the window loads its last address again', fetchQueue.length === before + 1 && fetchQueue[before].url === win._z77Src, fetchQueue[before] && fetchQueue[before].url);

    const pageForm = new El('form', { action: 'http://test/inv/confirm-finalize', pairs: [['doc', '1'], ['doc', '2']] });
    pageForm.setAttribute('data-window-form', '');
    const e2 = submit(pageForm, new El('button', { name: 'op', value: 'go' }));
    const opened = fetchQueue[fetchQueue.length - 1].url;
    check('G6 outside a window the same submit OPENS its answer as a window: every value (a list of ticked rows), the submitter\'s name/value, origin page',
        e2.defaultPrevented && opened === 'http://test/inv/confirm-finalize?doc=1&doc=2&op=go&_origin=page', opened);

    const postForm = new El('form', { action: 'http://test/x', pairs: [] });
    postForm.setAttribute('method', 'post');
    postForm.setAttribute('data-window-form', '');
    const blank = new El('form', { action: 'http://test/x.pdf', pairs: [] });
    blank.setAttribute('data-window-form', '');
    blank.setAttribute('target', '_blank');
    const plain = new El('form', { action: 'http://test/x', pairs: [] });
    const n = fetchQueue.length;
    check('G7 not taken: a POST form, a form into another tab, a GET form without the attribute (the browser sends them)',
        !submit(postForm).defaultPrevented && !submit(blank).defaultPrevented && !submit(plain).defaultPrevented && fetchQueue.length === n);

    const from = SOURCE.indexOf('function formUrl('), to = SOURCE.indexOf('function _submitForm(');
    check('G8 the GET-form path builds no HTML and runs no code from strings (Rule 7)',
        from > 0 && to > from && !/innerHTML|outerHTML|insertAdjacentHTML|eval\(/.test(SOURCE.slice(from, to)));
}

// ── A: «alle» in a list head ([data-check-all], owner 2026-11-16 — the Kreditorenjournal) ──
console.log('A  check all');
{
    const { ctx, document } = makeContext();
    ctx.Event = class { constructor(type) { this.type = type; } };
    ctx._Z77.core.checkAll.bind();
    const label = new El('label', { hidden: true });
    const head = new El('input', { type: 'checkbox', checked: false, indeterminate: false, hidden: false, matches: (s) => s === 'input[data-check-all]', closest: (s) => (s === 'label' ? label : null) });
    head.setAttribute('data-check-all', 'creditor-selection');
    const changed = [];
    const row = (checked, disabled = false) => {
        const r = new El('input', { type: 'checkbox', checked, disabled, matches: () => false });
        r.dispatchEvent = (e) => { changed.push(r); document.dispatch(e.type, { target: r }); };
        return r;
    };
    const rows = [row(false), row(true), row(false), row(false, true)];
    const form = new El('form', { id: 'creditor-selection', elements: rows });
    rows.forEach((r) => { r.form = form; });
    document.getElementById = (id) => (id === 'creditor-selection' ? form : null);
    document.qsa['input[data-check-all]'] = [head];
    const container = new El('div');
    container.qsa['input[data-check-all]'] = [head];
    ctx._Z77.core.checkAll.init(container);
    check('A1 init reveals «alle» (its label is rendered hidden — no dead control without the script) and shows a partial selection as indeterminate',
        !label.hidden && head.indeterminate && !head.checked, [label.hidden, head.indeterminate, head.checked]);
    head.checked = true;
    document.dispatch('change', { target: head });
    check('A2 ticking «alle» ticks every enabled row of its form (a change event per changed row), a disabled row stays; «alle» checked, not indeterminate',
        rows.slice(0, 3).every((r) => r.checked) && !rows[3].checked && changed.length === 2 && head.checked && !head.indeterminate, [rows.map((r) => r.checked), changed.length, head.checked]);
    rows[1].checked = false;
    document.dispatch('change', { target: rows[1] });
    check('A3 clearing one row sets «alle» to indeterminate', head.indeterminate && !head.checked);
    head.checked = false;
    document.dispatch('change', { target: head });
    check('A4 clearing «alle» clears every row', rows.every((r) => !r.checked) && !head.checked && !head.indeterminate, rows.map((r) => r.checked));
    const from = SOURCE.indexOf('_Z77.core.checkAll ='), to = SOURCE.indexOf('_Z77.core.stickyTop =');
    check('A5 «check all» builds no HTML and runs no code from strings (Rule 7); wire() reveals it in swapped content',
        from > 0 && to > from && !/innerHTML|outerHTML|insertAdjacentHTML|eval\(/.test(SOURCE.slice(from, to)) && SOURCE.includes('_Z77.core.checkAll.init(container)'));
}

// ── A6–A10: a SAVING selection ([data-check-all-post], owner 2026-12-09 — the newsletter's recipients) ──
for (const [name, src] of [['core.js', SOURCE], ['core.min.js', MIN_SOURCE]]) {
    const { ctx, document, fetchQueue } = makeContext(src);
    ctx.Event = class { constructor(type) { this.type = type; } };
    ctx._Z77.core.checkAll.bind();
    const label = new El('label', { hidden: true });
    const head = new El('input', { type: 'checkbox', checked: false, indeterminate: false, hidden: false, matches: (s) => s === 'input[data-check-all]', closest: (s) => (s === 'label' ? label : null) });
    head.setAttribute('data-check-all', 'newsletter-live-select-7');
    head.setAttribute('data-check-all-post', '/backend/newsletter/newsletter/exclude-all?id=7&f_name=a');
    head.setAttribute('data-check-all-more', '2 1');
    const changed = [];
    const row = (checked, disabled = false) => {
        const r = new El('input', { type: 'checkbox', checked, disabled, matches: () => false });
        r.dispatchEvent = (e) => { changed.push(r); document.dispatch(e.type, { target: r }); };
        return r;
    };
    const rows = [row(true), row(true), row(false, true)];
    const form = new El('form', { id: 'newsletter-live-select-7', elements: rows });
    rows.forEach((r) => { r.form = form; });
    document.getElementById = (id) => (id === 'newsletter-live-select-7' ? form : null);
    document.qsa['input[data-check-all]'] = [head];
    const container = new El('div');
    container.qsa['input[data-check-all]'] = [head];
    ctx._Z77.core.checkAll.init(container);
    check(`A6 [${name}] the rows of the OTHER pages count (data-check-all-more «2 1»): every row shown ticked, one elsewhere not → indeterminate; the box is no work of its own (defaultChecked follows)`,
        head.indeterminate && !head.checked && head.defaultChecked === false, [head.indeterminate, head.checked]);
    head.setAttribute('data-check-all-more', '2 0');
    document.dispatch('change', { target: rows[0] });
    check(`A7 [${name}] … all of the set ticked → checked`, head.checked && !head.indeterminate && head.defaultChecked === true, [head.checked, head.indeterminate]);
    head.checked = false;
    document.dispatch('change', { target: head });
    const sent = fetchQueue[0];
    check(`A8 [${name}] unticking a saving «alle» ticks NO row (no change event) and sends ONE POST {value:false} to its url, CSRF header and fetch mode — the server picks the rows`,
        fetchQueue.length === 1 && changed.length === 0 && rows[0].checked && rows[1].checked
        && sent.url === '/backend/newsletter/newsletter/exclude-all?id=7&f_name=a' && sent.init.method === 'POST' && sent.init.body === '{"value":false}'
        && 'X-CSRF-Token' in sent.init.headers && sent.init.headers['X-Requested-With'] === 'XMLHttpRequest',
        [fetchQueue.length, changed.length, sent && sent.url, sent && sent.init.body]);
    document.dispatch('change', { target: head });
    check(`A9 [${name}] a second change while the first request runs sends nothing (busy guard)`, fetchQueue.length === 1, fetchQueue.length);
    sent.answer(response({ type: 'application/json', body: { status: 'error', flashes: [], messages: [] } }));
    for (let n = 0; n < 4; n++) await tick();
    check(`A10 [${name}] refused → the box shows the rows again (checked: all of the set is still ticked)`, head.checked && !head.indeterminate, [head.checked, head.indeterminate]);
}

// ── D: «dirty forms» — a control that waits for the save ([data-dirty-locks], owner 2026-12-08) ──
console.log('D  dirty locks');
for (const [name, src] of [['core.js', SOURCE], ['core.min.js', MIN_SOURCE]]) {
    const { ctx, document } = makeContext(src);
    ctx.Event = class { constructor(type) { this.type = type; } };
    const field = new El('input', { name: 'subject', value: '', type: 'text' });
    const form = new El('form', { id: 'nl-form-7', elements: [field] });
    form.setAttribute('data-dirty', 'clean');
    field.form = form;
    const lockTitle = 'Erst speichern. Die Testmail zeigt den gespeicherten Stand';
    const lockCtl = (title) => {
        const a = new El('a');
        a.closest = (s) => (s === '[data-dirty-locks]' ? a : null);
        a.setAttribute('data-dirty-locks', 'nl-form-7');
        a.setAttribute('data-dirty-locks-title', lockTitle);
        if (title !== null) a.setAttribute('title', title);
        return a;
    };
    const test = lockCtl('Sofort eine Testmail an eine Adresse');
    document.qsa['form[data-dirty]'] = [form];
    document.qsa['[data-dirty-locks]'] = [test];
    document.qsa['[data-dirty-locks="nl-form-7"]'] = [test];
    document.qsa['#nl-form-7'] = [form];
    document.getElementById = (id) => (id === 'nl-form-7' ? form : null);
    ctx._Z77.core.dirty.bind();
    const click = () => {
        const e = { target: test, prevented: false, stopped: false, preventDefault() { this.prevented = true; }, stopImmediatePropagation() { this.stopped = true; } };
        document.dispatch('click', e);
        return e;
    };
    check('D1 [' + name + '] a clean form: the control as rendered (no aria-disabled, its own title), its click passes',
        test.getAttribute('aria-disabled') === null && test.getAttribute('title') === 'Sofort eine Testmail an eine Adresse' && !click().prevented,
        [test.getAttribute('aria-disabled'), test.getAttribute('title')]);
    field.value = 'Hallo';
    document.dispatch('input', { target: field });
    const locked = click();
    check('D2 [' + name + '] a typed change: the form dirty, the control aria-disabled with ITS sentence as title, its click swallowed (preventDefault + stopImmediatePropagation — before the window opener)',
        form.getAttribute('data-dirty') === 'dirty' && test.getAttribute('aria-disabled') === 'true' && test.getAttribute('title') === lockTitle && locked.prevented && locked.stopped,
        [form.getAttribute('data-dirty'), test.getAttribute('aria-disabled'), test.getAttribute('title'), locked.prevented]);
    // New content rendered while the form is dirty (a window part replaced): it waits at once.
    const fresh = lockCtl(null);
    const container = new El('div');
    container.qsa['[data-dirty-locks]'] = [fresh];
    ctx._Z77.core.dirty.track(container);
    check('D3 [' + name + '] a control that arrives while its form is dirty waits at once (the form looked up in the document)',
        fresh.getAttribute('aria-disabled') === 'true' && fresh.getAttribute('title') === lockTitle, [fresh.getAttribute('aria-disabled'), fresh.getAttribute('title')]);
    field.value = '';
    document.dispatch('input', { target: field });
    check('D4 [' + name + '] set back to the loaded value: clean, the control as rendered again (aria-disabled removed, its own title back), its click passes',
        form.getAttribute('data-dirty') === 'clean' && test.getAttribute('aria-disabled') === null && test.getAttribute('title') === 'Sofort eine Testmail an eine Adresse' && !click().prevented,
        [form.getAttribute('data-dirty'), test.getAttribute('aria-disabled'), test.getAttribute('title')]);
    // A form control («Mail anzeigen für»): a swallowed click does not stop a select — it is disabled too.
    const pick = new El('select');
    pick.disabled = false;
    pick.setAttribute('data-dirty-locks', 'nl-form-7');
    pick.setAttribute('data-dirty-locks-title', lockTitle);
    const box = new El('div');
    box.qsa['[data-dirty-locks]'] = [pick];
    ctx._Z77.core.dirty.track(box);
    document.qsa['[data-dirty-locks="nl-form-7"]'] = [test, pick];
    field.value = 'Neu';
    document.dispatch('input', { target: field });
    const whileDirty = pick.disabled === true && pick.getAttribute('aria-disabled') === 'true';
    field.value = '';
    document.dispatch('input', { target: field });
    check('D6 [' + name + '] a select that waits is disabled (not only aria-disabled); clean again → enabled, no aria-disabled',
        whileDirty && pick.disabled === false && pick.getAttribute('aria-disabled') === null,
        [whileDirty, pick.disabled, pick.getAttribute('aria-disabled')]);
}
{
    const from = SOURCE.indexOf('_Z77.core.dirty ='), to = SOURCE.indexOf('_Z77.core.rows =');
    const part = SOURCE.slice(from, to);
    check('D5 the lock listens in the CAPTURE phase (before data-window-open on the bubble phase) and builds no HTML (Rule 7)',
        from > 0 && to > from && /addEventListener\('click',[\s\S]*?closest\('\[data-dirty-locks\]'\)[\s\S]*?\}, true\);/.test(part) && !/innerHTML|outerHTML|insertAdjacentHTML|eval\(/.test(part));
}

// ── H: the server's hint per row ([data-row-hints], P7b stage 6) ────────────
console.log('H  row hints');
for (const [name, src] of [['core.js', SOURCE], ['core.min.js', MIN_SOURCE]]) {
    const { ctx, document, fetchQueue, timers, flashes, messages } = makeContext(src);
    ctx.clearTimeout = (id) => { if (timers[id - 1]) timers[id - 1].fn = null; };
    const rest = () => { const due = timers.splice(0).filter((t) => t.fn); due.forEach((t) => t.fn()); return due; };
    const settle = async () => { for (let i = 0; i < 6; i++) await tick(); };
    const meta = new El('meta'); meta.setAttribute('content', 'tok');
    document.qsa['meta[name="csrf-token"]'] = [meta];
    const box = new El('div', { attrs: { 'data-rows': 'rows', 'data-row-hints': '/o/stock-hints?id=5' }, isConnected: true });
    box.matches = (s) => s.includes('[data-row-hints]');
    box.closest = () => box;
    const row = (values) => {
        const el = new El('div', { attrs: { 'data-row': '' } });
        const fields = Object.entries(values).map(([key, value]) => {
            const f = new El('input', { attrs: { 'data-row-hint-key': key }, value });
            f.matches = (s) => s.includes('[data-row-hint-key]');
            f.closest = (s) => (s === '[data-row-hints]' ? box : null);
            return f;
        });
        el.qsa['[data-row-hint-key]'] = fields;
        if (fields.length) el.qsa['[data-row-hint]'] = [fields[1]];
        box.appendChild(el);
        return { el, fields };
    };
    const marks = (r) => ['data-warn', 'title', 'aria-description'].map((n) => r.fields[1].getAttribute(n));
    const none = (r) => marks(r).every((v) => v === null);
    const a = row({ article: 'W-1', quantity: '2' }), t = row({}), b = row({ article: 'W-1', quantity: '9' });
    box.appendChild(new El('template'));
    ctx._Z77.core.rowHints.bind();
    const type = (f, v) => { f.value = v; document.dispatch('input', { target: f }); };
    const answer = async (i, hints) => { fetchQueue[i].answer(response({ type: 'application/json', body: { hints } })); await settle(); };

    type(a.fields[1], '1'); type(a.fields[1], '12'); document.dispatch('input', { target: new El('input') });
    const before = fetchQueue.length;
    const due = rest();
    const sent = fetchQueue[0];
    check('H1 [' + name + '] typing asks ONCE, when it rests (300 ms): one same-origin POST with the token and every row in order — its watched fields, a row without any as {}',
        before === 0 && due.length === 1 && due[0].ms === 300 && fetchQueue.length === 1 && sent.url === '/o/stock-hints?id=5' && sent.init.method === 'POST' && sent.init.mode === 'same-origin' && sent.init.headers['X-CSRF-Token'] === 'tok'
        && sent.init.body === '{"rows":[{"article":"W-1","quantity":"12"},{},{"article":"W-1","quantity":"9"}]}', [before, due.length, sent && sent.init.body]);
    await answer(0, ['', '', '<b>verfügbar 3 Fl.</b>']);
    check('H2 [' + name + '] the row\'s field is marked (data-warn), the text its hover title and its aria-description — as attributes, never markup; a row with nothing to say stays unmarked, the typed value is left alone',
        none(a) && JSON.stringify(marks(b)) === '["","<b>verfügbar 3 Fl.</b>","<b>verfügbar 3 Fl.</b>"]' && b.fields[1].innerHTML === undefined && b.fields[1].value === '9' && t.fields.length === 0, marks(b));
    document.dispatch('change', { target: a.fields[1] }); rest();
    check('H3 [' + name + '] the same rows are not asked twice (the blur\'s change after the typing)', fetchQueue.length === 1);
    type(b.fields[1], '8'); rest();
    type(b.fields[1], '1'); rest();
    await answer(2, ['', '', '']);
    await answer(1, ['', '', 'verfügbar 3 Fl.']);
    check('H4 [' + name + '] an older answer never wins; an empty text takes mark, title and description away', fetchQueue.length === 3 && none(b));
    box.children.splice(0, 1);
    document.dispatch('input', { target: box }); rest();
    check('H5 [' + name + '] a row removed, added or moved (the container\'s own input) asks again', fetchQueue.length === 4 && fetchQueue[3].init.body === '{"rows":[{},{"article":"W-1","quantity":"1"}]}');
    fetchQueue[3].answer(response({ status: 403, type: 'text/html', body: 'no' })); await settle();
    document.dispatch('input', { target: box }); rest();
    const again = fetchQueue.length === 5;
    fetchQueue[4].fail(new Error('net')); await settle();
    check('H6 [' + name + '] a refusal or a lost connection is quiet — no flash, no message, the marks as they are — and the next change asks again',
        again && flashes.children.length === 0 && messages.children.length === 0 && none(b) && ctx.location.href === 'http://test/page');
    box.isConnected = false;
    type(b.fields[1], '5'); rest();
    check('H7 [' + name + '] a window closed meanwhile asks nothing', fetchQueue.length === 5);
}

// ── Q: the shared popup asks before it drops unsaved changes (owner 2026-12-08, D3 stage 1) ──
console.log('Q  popup close and dirty forms');
for (const [name, src] of [['core.js', SOURCE], ['core.min.js', MIN_SOURCE]]) {
    const { ctx, document } = makeContext(src);
    const QUESTION = 'Ungespeicherte Änderungen verwerfen?';
    const asked = [];
    let answer = false;
    ctx.confirm = (msg) => { asked.push(msg); return answer; };
    let closed = 0;
    const root = new El('dialog', { open: true });
    root.close = () => { closed++; root.open = false; };
    root.qsa['[data-z77-popup-body]'] = [new El('div')];
    document.qsa['[data-z77-popup]'] = [root];
    const dirtyForm = new El('form');
    const setDirty = (on) => { root.qsa['form[data-dirty="dirty"]'] = on ? [dirtyForm] : []; };
    const setWindow = (on) => { root.qsa['[data-z77-windows] > [data-z77-window]'] = on ? [new El('div')] : []; };
    const reset = (dirty) => { asked.length = 0; closed = 0; root.open = true; answer = false; setDirty(dirty); setWindow(false); };
    ctx._Z77.core.popup.bindBackdrop();
    // A click target: `closest(sel)` answers for the selectors it is given.
    const target = (hits) => ({ closest: (s) => (hits.includes(s) ? {} : null) });
    const clickX = (hits = ['[data-popup-close]']) => root.dispatch('click', { target: target(hits) });
    const key = (k, pre = false) => {
        const e = { key: k, defaultPrevented: pre, prevented: false, preventDefault() { this.prevented = true; this.defaultPrevented = true; } };
        document.dispatch('keydown', e);
        return e;
    };
    const cancel = (cancelable = true) => {
        const e = { cancelable, defaultPrevented: false, prevented: false, preventDefault() { this.prevented = true; this.defaultPrevented = true; } };
        root.dispatch('cancel', e);
        return e;
    };

    reset(false);
    clickX();
    check('Q1 [' + name + '] clean (untouched, a new record too): × closes at once, no question', closed === 1 && asked.length === 0, { closed, asked });

    reset(true);
    clickX();
    check('Q2 [' + name + '] dirty: × asks the windows\' question; «Abbrechen» keeps the dialog open', asked.length === 1 && asked[0] === QUESTION && closed === 0 && root.open, { closed, asked });
    reset(true);
    answer = true;
    clickX();
    check('Q3 [' + name + '] dirty, «OK»: the dialog closes after the one question', asked.length === 1 && closed === 1, { closed, asked });

    reset(true);
    ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'close-modal' }] }, '/x');
    check('Q4 [' + name + '] a save\'s close-modal closes the dirty-looking dialog without a question (force)', closed === 1 && asked.length === 0, { closed, asked });

    // A short confirm has no form[data-dirty]: its «Abbrechen» / «Nein» is a [data-popup-close].
    reset(false);
    clickX();
    check('Q5 [' + name + '] a short confirm\'s «Abbrechen» never asks', closed === 1 && asked.length === 0, { closed, asked });

    reset(true);
    const esc = key('Escape');
    check('Q6 [' + name + '] dirty, Esc: the keydown is taken (the browser does not close), the question; «Abbrechen» stays open',
        esc.prevented && asked.length === 1 && asked[0] === QUESTION && closed === 0, { prevented: esc.prevented, closed, asked });
    reset(true);
    answer = true;
    key('Escape');
    check('Q7 [' + name + '] dirty, Esc, «OK»: closes', closed === 1 && asked.length === 1, { closed, asked });
    reset(false);
    const escClean = key('Escape');
    check('Q8 [' + name + '] clean, Esc: left to the browser (not prevented, no question)', !escClean.prevented && asked.length === 0 && closed === 0, { prevented: escClean.prevented, asked });
    reset(true);
    const used = key('Escape', true);
    check('Q9 [' + name + '] an Esc a control already used (a tree picker\'s popover, a window over the dialog) is not the popup\'s', asked.length === 0 && closed === 0 && !used.prevented, { asked, closed });
    reset(true);
    setWindow(true);
    const overWin = key('Escape');
    check('Q10 [' + name + '] a window stands over the dialog: its Esc, not the dialog\'s question', asked.length === 0 && closed === 0 && !overWin.prevented, { asked, closed });
    reset(false);
    key('Enter');
    check('Q11 [' + name + '] another key is not looked at', asked.length === 0 && closed === 0, { asked, closed });

    reset(true);
    const c1 = cancel(true);
    check('Q12 [' + name + '] dirty, a native cancel (a close request without the keydown): prevented and asked', c1.prevented && asked.length === 1 && closed === 0, { prevented: c1.prevented, asked });
    reset(true);
    const c2 = cancel(false);
    check('Q13 [' + name + '] a cancel the browser does not let be prevented: no question for a dialog that goes anyway', !c2.prevented && asked.length === 0, { prevented: c2.prevented, asked });
    reset(false);
    const c3 = cancel(true);
    check('Q14 [' + name + '] clean, a native cancel: left alone', !c3.prevented && asked.length === 0, { prevented: c3.prevented, asked });

    reset(true);
    clickX(['[data-popup-close]', '[data-z77-window]']);
    check('Q15 [' + name + '] a [data-popup-close] inside a window over the dialog: neither closes nor asks about the dialog', closed === 0 && asked.length === 0, { closed, asked });

    // ONE question: a dirty window asks with the very same words.
    reset(false);
    const win = new El('div');
    win.setAttribute('data-z77-window', '9');
    win.qsa['form[data-dirty="dirty"]'] = [new El('form')];
    const kept = ctx._Z77.core.windows.close(win) === false;
    check('Q16 [' + name + '] a dirty window asks the same question as the popup (one wording, dirty.confirmDiscard)',
        kept && asked.length === 1 && asked[0] === QUESTION && typeof ctx._Z77.core.dirty.confirmDiscard === 'function', { kept, asked });
}

// ── U: addresses from the envelope (Rule 7) ─────────────────────────────────
console.log('U  redirect, load-script and fallback addresses');
for (const [name, src] of [['core.js', SOURCE], ['core.min.js', MIN_SOURCE]]) {
    const { ctx, document, messages, timers, fetchQueue } = makeContext(src);
    document.head = new El('head');
    const follow = (url) => {
        ctx.location.href = 'http://test/page';
        timers.length = 0;
        ctx._Z77.core.fetch.handleEnvelope({ redirect: { url } }, '/x');
        timers.forEach((t) => t.fn());
        return ctx.location.href;
    };
    check('U1 [' + name + '] a relative redirect is followed', follow('/weiter') === '/weiter');
    check('U2 [' + name + '] an https redirect to another host too', follow('https://pay.example.ch/a') === 'https://pay.example.ch/a');
    const before = messages.children.length;
    for (const bad of ['javascript:alert(1)', ' JavaScript:alert(1)', 'data:text/html,x', 'vbscript:x', '']) {
        check('U3 [' + name + '] a redirect to ' + JSON.stringify(bad) + ' is not followed', follow(bad) === 'http://test/page');
    }
    check('U4 [' + name + '] …and says so', messages.children.length > before, messages.children.length - before);

    const load = (srcUrl) => {
        const n = document.head.children.length;
        ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'load-script', src: srcUrl }] }, '/x');
        return document.head.children.length > n;
    };
    check('U5 [' + name + '] load-script from the own origin appends the script', load('/assets/backend/js/edit.js'));
    for (const bad of ['https://evil.example/x.js', '//evil.example/x.js', 'data:text/javascript,alert(1)', 'javascript:alert(1)']) {
        check('U6 [' + name + '] load-script ' + JSON.stringify(bad) + ' is refused', !load(bad));
    }

    // The navigation fallbacks: a region / a window that cannot load navigates to its address
    // — an address from the page markup, checked like a redirect (owner 2026-12-11).
    const regionFallback = async (url) => {
        ctx.location.href = 'http://test/page';
        const region = new El('section', { isConnected: true });
        region.setAttribute('data-fetch-region', 'fallback');
        const loading = ctx._Z77.core.region.load(region, url);
        fetchQueue[fetchQueue.length - 1].fail(new Error('offline'));
        await loading;
        return ctx.location.href;
    };
    const windowFallback = async (url) => {
        ctx.location.href = 'http://test/page';
        const opening = ctx._Z77.core.windows.open(url);
        fetchQueue[fetchQueue.length - 1].fail(new Error('offline'));
        await opening;
        return ctx.location.href;
    };
    check('U7 [' + name + '] a region that fails to load navigates to its relative address', await regionFallback('/liste?page=2') === '/liste?page=2');
    check('U8 [' + name + '] a window that fails to load navigates to its relative address', await windowFallback('/backend/contact/contact/edit?id=1') === '/backend/contact/contact/edit?id=1');
    const beforeFallback = messages.children.length;
    for (const bad of ['javascript:alert(1)', ' JavaScript:alert(1)', 'data:text/html,x']) {
        check('U9 [' + name + '] a failed region load never navigates to ' + JSON.stringify(bad), await regionFallback(bad) === 'http://test/page');
        check('U10 [' + name + '] a failed window load never navigates to ' + JSON.stringify(bad), await windowFallback(bad) === 'http://test/page');
    }
    check('U11 [' + name + '] …and says so', messages.children.length >= beforeFallback + 6, messages.children.length - beforeFallback);

    // load-script only from the own asset tree (JS-LOADSCRIPT-PATH-001, owner 2026-12-12). No core.js
    // tag in this context → the fallback root /assets/.
    for (const bad of ['/media/x.js', '/backend/content/content/slot.js', '/assets/../backend/x.js', '/assets/backend/js/edit.css', '/assets/.js']) {
        check('U12 [' + name + '] load-script ' + JSON.stringify(bad) + ' (own origin, outside /assets/…/*.js) is refused', !load(bad));
    }
    // The root is core.js's own first path segment (assetDir is configurable, Rule 2): from
    // document.currentScript, else from a <script src> ending in core(_at-…)(.min).js.
    for (const [how, opts] of [['currentScript', { currentScript: 'http://test/static/shared/js/core_at-1702.min.js' }],
        ['a script tag', { scriptTags: ['/static/shared/js/other.js', '/static/shared/js/core.js'] }]]) {
        const other = makeContext(src, opts);
        other.document.head = new El('head');
        const loadIn = (srcUrl) => {
            const n = other.document.head.children.length;
            other.ctx._Z77.core.fetch.handleEnvelope({ commands: [{ action: 'load-script', src: srcUrl }] }, '/x');
            return other.document.head.children.length > n;
        };
        check('U12 [' + name + '] asset root /static/ from ' + how + ': /static/backend/js/edit.js loads', loadIn('/static/backend/js/edit.js'));
        check('U12 [' + name + '] …and /assets/backend/js/edit.js is refused there', !loadIn('/assets/backend/js/edit.js'));
        check('U12 [' + name + '] …and /static/../backend/x.js is refused', !loadIn('/static/../backend/x.js'));
    }

    // Every framework request is same-origin (JS-SAME-ORIGIN-001, owner 2026-12-12): the init says
    // so, and a browser that enforces it refuses a foreign address before anything is sent.
    const parked = ctx.fetch;
    ctx.fetch = (url, init) => {
        const u = new URL(url, ctx.location.href);
        if (init && init.mode === 'same-origin' && u.origin !== ctx.location.origin) {
            return Promise.reject(new TypeError('cross-origin request refused'));
        }
        return parked(url, init);
    };
    const inits = [];
    const spy = ctx.fetch;
    ctx.fetch = (url, init) => { inits.push({ url, init }); return spy(url, init); };
    await ctx._Z77.core.fetch.get('https://other.example/x');
    await ctx._Z77.core.fetch.post('https://other.example/x', { a: 1 });
    await ctx._Z77.core.fetch.postForm('https://other.example/x', {});
    check('U13 [' + name + '] get / post / postForm to https://other.example/x ask with mode same-origin',
        inits.length === 3 && inits.every((i) => i.init && i.init.mode === 'same-origin'), inits.map((i) => i.init && i.init.mode));
    ctx.location.href = 'http://test/page';
    const foreign = new El('section', { isConnected: true });
    foreign.setAttribute('data-fetch-region', 'foreign');
    const queued = fetchQueue.length;
    await ctx._Z77.core.region.load(foreign, 'https://other.example/list');
    check('U14 [' + name + '] a region with a foreign href does not swap (the request never leaves)',
        foreign.replacedBy === undefined && fetchQueue.length === queued && inits[inits.length - 1].init.mode === 'same-origin');
    ctx.fetch = parked;
}

// ── V: the clipboard copies what the element shows (COPY-002) ───────────────
console.log('V  clipboard');
for (const [name, src] of [['core.js', SOURCE], ['core.min.js', MIN_SOURCE]]) {
    const { ctx, document } = makeContext(src);
    const written = [];
    const said = [];
    ctx.isSecureContext = true;
    ctx.getSelection = () => null;
    ctx.navigator.clipboard = { writeText: (t) => { written.push(t); return Promise.resolve(); } };
    ctx._Z77.core.flash.show = (type) => said.push(type);
    const chip = new El('button', { value: '', textContent: ' {briefanrede} ' });   // a button HAS a `value`: empty
    const field = new El('textarea', { value: 'https://example.ch/', textContent: 'old', focus() {}, select() {} });
    const copy = ctx._Z77.core.clipboard.copy;
    check('V1 [' + name + '] a button copies its text, not its empty value', await copy(chip) === true && written[0] === '{briefanrede}' && said[0] === 'success', written);
    check('V2 [' + name + '] a field copies its value', await copy(field) === true && written[1] === 'https://example.ch/', written);
    check('V3 [' + name + '] nothing to copy: nothing written, no «Kopiert»', await copy(new El('button', { value: '' })) === false && written.length === 2 && said[2] === 'error', { written, said });
    ctx.isSecureContext = false;   // plain http: the text travels in the copy event
    const events = [];
    document.removeEventListener = (t, fn) => { document.listeners[t] = (document.listeners[t] || []).filter((x) => x !== fn); };
    document.execCommand = () => { (document.listeners.copy || []).forEach((fn) => fn({ clipboardData: { setData: (t, v) => events.push(t + ':' + v) }, preventDefault() {} })); return true; };
    check('V4 [' + name + '] over plain http the same text goes into the copy event', await copy(chip) === true && events[0] === 'text/plain:{briefanrede}', events);
}

console.log('\n' + pass + ' passed, ' + fail + ' failed');
process.exit(fail ? 1 : 0);
