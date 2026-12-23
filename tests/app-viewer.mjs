#!/usr/bin/env node
/*
 * The app shell's shared picture viewer (module-api app-viewer.js, `_Z77.app.viewer`, owner
 * 2026-12-23). Offline, node only, no npm dependency: app-viewer.js runs in a node `vm` context
 * with a small fake DOM (elements, a document, a history with popstate) — just enough for the
 * viewer, nothing like a browser.
 *
 *   V  the geometry: scale clamp 1×–5×, fit (contain), pan clamp (the picture never leaves the
 *      view), zoom at a point keeps that point, pinch, the swipe decision, the double tap
 *   M  the markup contract: a click on an <img> in `data-app-gallery` (also one inserted later) or
 *      on a `data-app-zoom` one opens the viewer; another picture does not; the dialog's roles,
 *      «n / m», the caption from `alt`, loading and error text; `data-app-full-src` (owner
 *      2026-12-23) is loaded instead of `src` when it is a same-origin path, else ignored
 *   H  the history: opening pushes ONE entry; ×, Esc and a swipe down go back over it; the phone's
 *      BACK closes without a second back; focus returns to the tapped picture; the page beneath
 *      is locked and inert while open, free again after
 *   G  the gestures (pointer events): double tap toggles 2.5× / fit, a swipe pages, a drag on a
 *      zoomed picture pans and never pages, a pinch is clamped at 5×, arrows ← →
 *
 * What it cannot prove: how it feels on a phone (pinch, double tap, swipe, the back gesture on
 * iOS and Android), the rendering under the enforced CSP — that is the live check owed (api.md).
 * Run: node tests/app-viewer.mjs
 */

import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const SOURCE = readFileSync(join(ROOT, 'packages/module-api/res/assets/js/app-viewer.js'), 'utf8');

let pass = 0;
let fail = 0;
function check(label, ok, got) {
    if (ok) { pass++; console.log('  ok   ' + label); }
    else { fail++; console.log('  FAIL ' + label + (got !== undefined ? ' — ' + JSON.stringify(got) : '')); }
}
const near = (a, b) => Math.abs(a - b) < 1e-9;

// ── a fake DOM, just enough for the viewer ─────────────────────────────────

class ClassList {
    constructor(el) { this.el = el; }
    get list() { return this.el.className.split(/\s+/).filter(Boolean); }
    add(...names) { const a = this.list; names.forEach((n) => { if (!a.includes(n)) a.push(n); }); this.el.className = a.join(' '); }
    remove(...names) { this.el.className = this.list.filter((n) => !names.includes(n)).join(' '); }
    contains(name) { return this.list.includes(name); }
    toggle(name, force) { const on = force === undefined ? !this.contains(name) : !!force; if (on) this.add(name); else this.remove(name); return on; }
}

class El {
    constructor(tag, doc) {
        this.tagName = tag.toUpperCase();
        this.ownerDocument = doc;
        this.className = '';
        this.classList = new ClassList(this);
        this.attrs = {};
        this.children = [];
        this.parentNode = null;
        this.hidden = false;
        this.disabled = false;
        this.inert = false;
        this.style = {};
        this.listeners = {};
        this.textContent = '';
    }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    getAttribute(k) { return k in this.attrs ? this.attrs[k] : null; }
    hasAttribute(k) { return k in this.attrs; }
    removeAttribute(k) { delete this.attrs[k]; }
    appendChild(c) { if (c.parentNode) c.parentNode.removeChild(c); c.parentNode = this; this.children.push(c); return c; }
    removeChild(c) { this.children = this.children.filter((x) => x !== c); c.parentNode = null; return c; }
    contains(node) { for (let x = node; x; x = x.parentNode) if (x === this) return true; return false; }
    addEventListener(type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); }
    fire(type, ev = {}) { ev.type = type; ev.target = ev.target || this; (this.listeners[type] || []).forEach((fn) => fn(ev)); return ev; }
    focus() { this.ownerDocument.activeElement = this; }
    closest(sel) {
        const attr = /^\[([a-z-]+)\]$/.exec(sel);
        for (let x = this; x && x.tagName; x = x.parentNode) {
            if (attr && x.hasAttribute(attr[1])) return x;
        }
        return null;
    }
    querySelectorAll(sel) {
        const out = [];
        const walk = (e) => e.children.forEach((c) => { if (sel === 'img' && c.tagName === 'IMG') out.push(c); walk(c); });
        walk(this);
        return out;
    }
    getBoundingClientRect() { return { left: 0, top: 0, width: 400, height: 800 }; }
    setPointerCapture() {}
}

function boot() {
    const doc = { activeElement: null, listeners: {} };
    doc.createElement = (tag) => new El(tag, doc);
    doc.createElementNS = (ns, tag) => new El(tag, doc);
    doc.documentElement = new El('html', doc);
    doc.body = doc.documentElement.appendChild(new El('body', doc));
    doc.addEventListener = (type, fn) => { (doc.listeners[type] = doc.listeners[type] || []).push(fn); };
    doc.fire = (type, ev) => { ev.type = type; ev.defaultPrevented = false; ev.preventDefault = () => { ev.defaultPrevented = true; }; (doc.listeners[type] || []).forEach((fn) => fn(ev)); return ev; };

    const winListeners = {};
    const history = {
        entries: [{ state: null }], i: 0, viewerBacks: 0,
        get state() { return this.entries[this.i].state; },
        get length() { return this.entries.length; },
        pushState(state) { this.entries = this.entries.slice(0, this.i + 1); this.entries.push({ state: structuredClone(state) }); this.i++; },
        traverseBack() {
            setTimeout(() => {
                if (this.i === 0) return;
                this.i--;
                (winListeners.popstate || []).forEach((fn) => fn({ state: this.state }));
            }, 0);
        },
        back() { this.viewerBacks++; this.traverseBack(); }
    };
    const window = {
        history, setTimeout, clearTimeout,
        addEventListener: (type, fn) => { (winListeners[type] = winListeners[type] || []).push(fn); }
    };
    const ctx = { window, document: doc, console };
    vm.createContext(ctx);
    vm.runInContext(SOURCE, ctx);

    // A screen: a list (main) with a gallery of three pictures and a lone picture.
    const main = doc.body.appendChild(new El('main', doc));
    const gallery = main.appendChild(new El('div', doc));
    gallery.setAttribute('data-app-gallery', '');
    const picture = (src, alt) => {
        const img = new El('img', doc);
        img.setAttribute('src', src);
        img.src = 'http://app.test' + src;
        if (alt !== undefined) img.setAttribute('alt', alt);
        return img;
    };
    const pics = [picture('/api/v1/p?id=1', 'Riss in der Wand'), picture('/api/v1/p?id=2', 'Fleck'), picture('/api/v1/p?id=3')];
    pics.forEach((p) => gallery.appendChild(p));
    const plain = main.appendChild(picture('/api/v1/p?id=9', 'Logo'));
    const lone = main.appendChild(picture('/api/v1/p?id=7', 'Schlüssel'));
    lone.setAttribute('data-app-zoom', '');

    const viewer = vm.runInContext('_Z77.app.viewer', ctx);
    const root = () => doc.body.children.find((c) => c.classList.contains('za-viewer')) || null;
    const part = (cls) => { const r = root(); const find = (e) => { for (const c of e.children) { if (c.classList.contains(cls)) return c; const f = find(c); if (f) return f; } return null; }; return r ? find(r) : null; };
    const shown = () => { const s = part('za-viewer-stage'); return s ? s.children.find((c) => c.tagName === 'IMG') : null; };
    const transform = () => {
        const m = /translate\(-50%, -50%\) translate\((-?[\d.e-]+)px, (-?[\d.e-]+)px\) scale\(([\d.e-]+)\)/.exec((shown() || { style: {} }).style.transform || '');
        return m ? { x: +m[1], y: +m[2], scale: +m[3] } : null;
    };
    const load = (w = 4000, h = 3000) => { const img = shown(); img.naturalWidth = w; img.naturalHeight = h; img.fire('load'); };
    const click = (target) => doc.fire('click', { target });
    const key = (k, target) => doc.fire('keydown', { key: k, target: target || doc.activeElement });
    let t = 1000;
    const pointer = (type, id, x, y, extra = {}) => {
        t += extra.dt || 16;
        const ev = { pointerId: id, clientX: x, clientY: y, pointerType: 'touch', button: 0, timeStamp: t, preventDefault() {} };
        part('za-viewer-stage').fire(type, ev);
    };
    return { doc, window, history, viewer, gallery, pics, plain, lone, picture, root, part, shown, transform, load, click, key, pointer };
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 20));

// ── V: geometry ────────────────────────────────────────────────────────────
console.log('V. geometry');
{
    const { viewer } = boot();
    const g = viewer.geometry;
    const view = { w: 400, h: 800 };
    check('V1 scale clamp 1×–5×', g.clampScale(0.4) === 1 && g.clampScale(7) === 5 && g.clampScale(2) === 2 && g.MAX_SCALE === 5 && g.TAP_SCALE === 2.5);
    const base = g.fit({ w: 4000, h: 3000 }, view);
    check('V2 fit = contain: 4000×3000 into 400×800 → 400×300', near(base.w, 400) && near(base.h, 300), base);
    check('V2b fit of a picture without size → 0×0 (nothing to lay out)', g.fit({ w: 0, h: 0 }, view).w === 0);
    const c1 = g.clampPan({ x: 120, y: -90 }, base, 1, view);
    const c2 = g.clampPan({ x: 999, y: 999 }, base, 2.5, view);
    const c3 = g.clampPan({ x: -999, y: -999 }, base, 5, view);
    check('V3 pan clamp: at fit the picture stays centred; at 2.5× it moves at most to its edge (±300, height 750 < 800 → centred); at 5× ±800 / ±350',
        c1.x === 0 && c1.y === 0 && near(c2.x, 300) && c2.y === 0 && near(c3.x, -800) && near(c3.y, -350), { c1, c2, c3 });
    const z = g.zoomAt({ scale: 1, x: 0, y: 0 }, { x: 100, y: 50 }, 2.5, base, view);
    check('V4 zoom at a point keeps that picture point under it (x), y clamped while the picture is lower than the view',
        z.scale === 2.5 && near(z.x, -150) && z.y === 0 && near((100 - z.x) / z.scale, 100), z);
    check('V4b zoom beyond 5× stops at 5×', g.zoomAt({ scale: 4, x: 0, y: 0 }, { x: 0, y: 0 }, 40, base, view).scale === 5);
    const p1 = g.pinch({ scale: 1, x: 0, y: 0, mid: { x: 0, y: 0 }, dist: 100 }, { x: 0, y: 0 }, 250, base, view);
    const p2 = g.pinch({ scale: 1, x: 0, y: 0, mid: { x: 0, y: 0 }, dist: 100 }, { x: 0, y: 0 }, 1000, base, view);
    const p3 = g.pinch({ scale: 2, x: 0, y: 0, mid: { x: 0, y: 0 }, dist: 100 }, { x: 0, y: 0 }, 10, base, view);
    const p4 = g.pinch({ scale: 1, x: 0, y: 0, mid: { x: 50, y: 0 }, dist: 100 }, { x: 50, y: 0 }, 200, base, view);
    check('V5 pinch: ×2.5 with the fingers 2.5 times apart, clamped at 5× and at fit; the point under the fingers stays',
        p1.scale === 2.5 && p2.scale === 5 && p3.scale === 1 && p4.scale === 2 && near(p4.x, -50), { p1, p2, p3, p4 });
    const s = (dx, dy, ms) => g.swipe(dx, dy, ms, view);
    check('V6 swipe: left = next, right = prev past max(60 px, 18 % width); short and slow = nothing; a flick (≥ 30 px at ≥ 0.5 px/ms) pages',
        s(-80, 5, 400) === 'next' && s(80, -5, 400) === 'prev' && s(-50, 0, 500) === null && s(-40, 0, 50) === 'next' && s(40, 0, 50) === 'prev',
        [s(-80, 5, 400), s(80, -5, 400), s(-50, 0, 500), s(-40, 0, 50)]);
    check('V6b swipe down past max(80 px, 15 % height) closes; up never; a slow short one does not',
        s(5, 130, 400) === 'close' && s(0, -300, 100) === null && s(0, 100, 900) === null && s(0, 60, 60) === 'close',
        [s(5, 130, 400), s(0, -300, 100), s(0, 100, 900), s(0, 60, 60)]);
    check('V7 double tap: within 300 ms and 30 px of the last tap', g.isDoubleTap({ time: 0, x: 0, y: 0 }, { time: 200, x: 10, y: -10 })
        && !g.isDoubleTap({ time: 0, x: 0, y: 0 }, { time: 400, x: 0, y: 0 }) && !g.isDoubleTap({ time: 0, x: 0, y: 0 }, { time: 100, x: 50, y: 0 })
        && !g.isDoubleTap(null, { time: 0, x: 0, y: 0 }));
    const ok = ['/api/v1/p?id=1&size=full', '/x.jpg'];
    const bad = ['//evil.example/x.jpg', '/\\evil.example/x.jpg', 'javascript:alert(1)', 'data:image/png;base64,AAAA', 'blob:https://app.test/1',
        'https://evil.example/x.jpg', 'api/v1/p', ' /api/v1/p', '/api/v1/p x', '/api/v1/p\n', '', null, '/' + 'a'.repeat(2048)];
    check('V8 data-app-full-src: a same-origin path is taken as it is; //host, /\\host, any scheme (javascript:, data:, blob:, https:), a relative path, whitespace or control characters are refused',
        ok.every((v) => viewer.sameOriginPath(v) === v) && bad.every((v) => viewer.sameOriginPath(v) === null),
        bad.filter((v) => viewer.sameOriginPath(v) !== null));
}

// ── M: markup contract ─────────────────────────────────────────────────────
console.log('M. markup contract');
{
    const b = boot();
    const ev = b.click(b.plain);
    check('M1 a picture outside a gallery and without data-app-zoom opens nothing', b.root() === null && !ev.defaultPrevented && !b.viewer.isOpen());

    const open = b.click(b.pics[1]);
    const r = b.root();
    check('M2 a click on a gallery picture opens the viewer (click default prevented)', open.defaultPrevented && b.viewer.isOpen() && r && !r.hidden);
    check('M3 … a dialog: role="dialog", aria-modal="true", a label', r.getAttribute('role') === 'dialog' && r.getAttribute('aria-modal') === 'true' && r.getAttribute('aria-label') === 'Bildansicht');
    const close = b.part('za-viewer-close');
    check('M4 … the × is a real button with an accessible name, focus is on it',
        close.tagName === 'BUTTON' && close.type === 'button' && close.getAttribute('aria-label') === 'Schliessen' && b.doc.activeElement === close);
    check('M5 … «2 / 3», the caption from alt (textContent), «Bild wird geladen …» until the picture is there',
        b.part('za-viewer-count').textContent === '2 / 3' && !b.part('za-viewer-count').hidden
        && b.part('za-viewer-caption').textContent === 'Fleck' && b.part('za-viewer-status').textContent === 'Bild wird geladen …' && b.shown().hidden);
    check('M6 … the viewer loads the same src', b.shown().src === b.pics[1].src, b.shown().src);
    b.load();
    const tf = b.transform();
    check('M7 loaded: status gone, the picture shown, fitted (400×300 px through the CSSOM), at fit',
        b.part('za-viewer-status').hidden && !b.shown().hidden && b.shown().style.width === '400px' && b.shown().style.height === '300px'
        && tf && tf.scale === 1 && tf.x === 0 && tf.y === 0, { style: b.shown().style, tf });
    b.key('ArrowRight');
    check('M8 → shows the next picture; without alt no caption', b.part('za-viewer-count').textContent === '3 / 3' && b.part('za-viewer-caption').hidden);
    b.shown().fire('error');
    check('M9 a picture that fails: «Bild konnte nicht geladen werden.»', b.part('za-viewer-status').textContent === 'Bild konnte nicht geladen werden.' && !b.part('za-viewer-status').hidden);
    b.key('ArrowRight');
    check('M10 → at the last picture stays there; «Nächstes Bild» disabled', b.part('za-viewer-count').textContent === '3 / 3' && b.part('za-viewer-next').disabled);
    b.key('Escape');
    await settle();

    const later = b.gallery.appendChild(b.picture('/api/v1/p?id=4', 'Neu'));
    b.click(later);
    check('M11 a picture the screen inserted LATER opens too (delegation on the document) and joins its gallery: «4 / 4»',
        b.viewer.isOpen() && b.part('za-viewer-count').textContent === '4 / 4' && b.part('za-viewer-caption').textContent === 'Neu');
    b.key('Escape');
    await settle();

    b.click(b.lone);
    check('M12 a single data-app-zoom picture: no «n / m», no prev / next', b.viewer.isOpen() && b.part('za-viewer-count').hidden
        && b.part('za-viewer-prev').hidden && b.part('za-viewer-next').hidden && b.part('za-viewer-caption').textContent === 'Schlüssel');
    b.key('Escape');
    await settle();

    b.lone.setAttribute('tabindex', '0');
    const k = b.key('Enter', b.lone);
    check('M13 Enter on a focused marked picture opens it', k.defaultPrevented && b.viewer.isOpen());
    b.key('Escape');
    await settle();
    check('M14 one overlay only, however often it opens', b.doc.body.children.filter((c) => c.classList.contains('za-viewer')).length === 1);

    b.pics[0].setAttribute('data-app-full-src', '/api/v1/p?id=1&size=full');
    b.click(b.pics[0]);
    check('M15 data-app-full-src present: the viewer loads that larger picture, not the src', b.shown().src === '/api/v1/p?id=1&size=full', b.shown().src);
    b.key('ArrowRight');
    check('M16 … a picture without it: the src', b.shown().src === b.pics[1].src, b.shown().src);
    b.key('Escape');
    await settle();
    const refused = ['https://evil.example/x.jpg', 'javascript:alert(1)', 'data:image/png;base64,AAAA', '//evil.example/x.jpg', 'blob:https://app.test/1'];
    const loaded = [];
    for (const value of refused) {
        b.pics[0].setAttribute('data-app-full-src', value);
        b.click(b.pics[0]);
        loaded.push(b.shown().src);
        b.key('Escape');
        await settle();
    }
    check('M17 a foreign, javascript:, data:, //host or blob: value is ignored: the src is loaded', loaded.every((src) => src === b.pics[0].src), loaded);
}

// ── H: history, focus, the page beneath ────────────────────────────────────
console.log('H. history, focus, page');
{
    const b = boot();
    const main = b.doc.body.children.find((c) => c.tagName === 'MAIN');
    b.click(b.pics[0]);
    check('H1 opening pushes ONE history entry, marked as the viewer\'s', b.history.length === 2 && b.history.state && b.history.state.zaViewer === true, b.history.entries);
    check('H2 the page beneath is locked (no scroll) and inert', b.doc.documentElement.classList.contains('za-viewer-lock') && main.inert === true && b.root().inert === false);
    b.part('za-viewer-close').fire('click');
    check('H3 × closes at once and goes back over the entry (one history.back)', !b.viewer.isOpen() && b.root().hidden && b.history.viewerBacks === 1);
    await settle();
    check('H4 … the popstate of that back changes nothing; the entry is gone; the page is free again',
        !b.viewer.isOpen() && b.history.i === 0 && !b.doc.documentElement.classList.contains('za-viewer-lock') && main.inert === false);
    check('H5 … focus returns to the tapped picture (made focusable with tabindex -1)', b.doc.activeElement === b.pics[0] && b.pics[0].getAttribute('tabindex') === '-1');

    b.click(b.pics[1]);
    b.history.traverseBack(); // the phone's BACK button / gesture
    await settle();
    check('H6 the phone\'s BACK closes the viewer, without a second back of its own', !b.viewer.isOpen() && b.history.i === 0 && b.history.viewerBacks === 1);

    b.click(b.pics[1]);
    b.key('Escape');
    await settle();
    check('H7 Esc closes and goes back over the entry', !b.viewer.isOpen() && b.history.i === 0 && b.history.viewerBacks === 2);

    b.click(b.pics[2]);
    b.part('za-viewer-close').fire('click');
    b.click(b.pics[0]); // opened again before the back of the × arrived
    await settle();
    check('H8 opened again right after ×: the late popstate of that × does not close the new view', b.viewer.isOpen() && b.history.state && b.history.state.zaViewer === true);
    b.key('Escape');
    await settle();
    check('H9 … and its Esc leaves no stray entry', !b.viewer.isOpen() && b.history.i === 0, b.history);
}

// ── G: gestures ────────────────────────────────────────────────────────────
console.log('G. gestures');
{
    const b = boot();
    b.click(b.pics[0]);
    b.load();
    // Stage 400×800: its centre is (200, 400).
    b.pointer('pointerdown', 1, 300, 400);
    b.pointer('pointerup', 1, 300, 400);
    b.pointer('pointerdown', 1, 300, 400, { dt: 120 });
    b.pointer('pointerup', 1, 300, 400);
    let tf = b.transform();
    check('G1 a double tap zooms to 2.5× at the tapped point', tf && tf.scale === 2.5 && near(tf.x, -150) && tf.y === 0
        && b.root().classList.contains('za-viewer-zoomed'), tf);

    b.pointer('pointerdown', 1, 200, 400, { dt: 500 });
    b.pointer('pointermove', 1, 100, 400);
    b.pointer('pointermove', 1, -400, 400);
    b.pointer('pointerup', 1, -400, 400);
    tf = b.transform();
    check('G2 zoomed, a drag pans — clamped at the picture\'s edge (−300) — and never pages',
        tf && tf.scale === 2.5 && near(tf.x, -300) && b.part('za-viewer-count').textContent === '1 / 3', { tf, count: b.part('za-viewer-count').textContent });

    b.pointer('pointerdown', 1, 200, 400, { dt: 500 });
    b.pointer('pointerup', 1, 200, 400);
    b.pointer('pointerdown', 1, 200, 400, { dt: 100 });
    b.pointer('pointerup', 1, 200, 400);
    tf = b.transform();
    check('G3 a second double tap goes back to fit', tf && tf.scale === 1 && tf.x === 0 && tf.y === 0 && !b.root().classList.contains('za-viewer-zoomed'), tf);

    b.pointer('pointerdown', 1, 150, 400, { dt: 500 });
    b.pointer('pointerdown', 2, 250, 400);
    b.pointer('pointermove', 2, 1150, 400);
    b.pointer('pointermove', 1, -750, 400);
    tf = b.transform();
    check('G4 a pinch zooms, clamped at 5×', tf && tf.scale === 5, tf);
    b.pointer('pointerup', 2, 1150, 400);
    b.pointer('pointerup', 1, -750, 400);
    check('G5 … lifting the fingers neither pages nor counts as a tap', b.part('za-viewer-count').textContent === '1 / 3' && b.transform().scale === 5);

    b.key('Escape');
    await settle();
    b.click(b.pics[0]);
    b.load();
    b.pointer('pointerdown', 1, 300, 400, { dt: 500 });
    b.pointer('pointermove', 1, 200, 400);
    b.pointer('pointermove', 1, 100, 400);
    b.pointer('pointerup', 1, 100, 400);
    check('G6 at fit a swipe to the left shows the next picture', b.part('za-viewer-count').textContent === '2 / 3');
    b.load();
    b.pointer('pointerdown', 1, 100, 400, { dt: 500 });
    b.pointer('pointermove', 1, 200, 400);
    b.pointer('pointermove', 1, 300, 400);
    b.pointer('pointerup', 1, 300, 400);
    check('G7 … to the right the previous one', b.part('za-viewer-count').textContent === '1 / 3');
    b.load();
    b.pointer('pointerdown', 1, 100, 400, { dt: 500 });
    b.pointer('pointermove', 1, 300, 400);
    b.pointer('pointerup', 1, 300, 400);
    check('G8 … past the first picture it stays (no wrap)', b.part('za-viewer-count').textContent === '1 / 3' && b.viewer.isOpen());
    b.key('ArrowRight');
    b.key('ArrowLeft');
    check('G9 ← → page on desktop', b.part('za-viewer-count').textContent === '1 / 3');
    const before = b.history.viewerBacks;
    b.pointer('pointerdown', 1, 200, 300, { dt: 500 });
    b.pointer('pointermove', 1, 200, 400);
    b.pointer('pointermove', 1, 200, 500);
    b.pointer('pointerup', 1, 200, 500);
    check('G10 a swipe down at fit closes, back over the entry', !b.viewer.isOpen() && b.history.viewerBacks === before + 1);
    await settle();
    check('G11 … no stray entry', b.history.i === 0);
}

console.log(`\n${pass} passed, ${fail} failed`);
process.exit(fail === 0 ? 0 : 1);
