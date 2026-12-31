/* z77 page editor — the website side (ADR-045 §4)
 *
 * Loaded ONLY when PageEditing::active() is true — a user with at least
 * `editor`, a full page, and the switch «Seite bearbeiten» on in the admin
 * overlay (AbstractFrontendController::html()). The same decision prints the
 * markers (PageContent). Visitors never get this file; neither does an editor
 * with the switch off.
 *
 * Contract (markup from the page templates):
 *   [data-content-edit="<slot editor URL>"]   root element of one blueprint slot,
 *   [data-content-edit-label="<slot label>"]  printed by ContentView::editAttribute()
 *
 * What it does:
 *   - one small pencil button per marked element, over its top-right corner
 *     (accessible name «<label> bearbeiten» via aria-label and title). The
 *     buttons live in their own fixed layer, NOT inside the marked element: the
 *     page's layout, its positioning contexts and :first-child rules stay as the
 *     visitor gets them. They follow the element on scroll/resize; an element
 *     that is not rendered (display:none, zero size) gets no visible button.
 *   - the button opens a modal with an <iframe> of the slot editor (a bare
 *     backend page with its own CSS — the site's stylesheet cannot reach it).
 *     Close: the × button, Esc, or the editor's «Abbrechen» (message
 *     z77:content-edit-close) — never a backdrop click (POPUP-CLOSE-001).
 *   - after a save the editor sends z77:content-saved (core command
 *     `post-message`) and this page reloads — what you then see is what the
 *     server renders from the stored document.
 *   Messages are accepted only from this page's own origin AND from the open
 *   iframe's window. A marker is taken only when its address is the slot
 *   editor (SLOT_EDITOR) on this page's own origin — the frame loads nothing else.
 *
 * Stacking (2026-09-22): the pencils sit in TWO fixed layers, both below the
 * admin overlay (z-index 2147483000 — its panel covers them):
 *   - .z77-ce-layer         pencils of elements in the page flow. z-index
 *                           `var(--z77-ce-z, 2147482999)`: a site sets
 *                           --z77-ce-z on :root to slot them into its own
 *                           layer order (below its menu, header and popups).
 *                           The framework cannot know those values.
 *   - .z77-ce-layer--fixed  pencils of elements that are position:fixed
 *                           themselves (a badge): always just below the admin
 *                           overlay, so a fixed element never hides its own
 *                           pencil. The hover outline lives here too.
 *   The edit dialog (.z77-ce-modal) stays above everything.
 *
 * Styles are injected here (class prefix z77-ce-, reset with `all: unset`): the
 * project loads none of the framework's stylesheets, and a site's own button or
 * link rules must not reach these controls.
 */
(function () {
    'use strict';

    var MSG_SAVED = 'z77:content-saved';
    var MSG_CLOSE = 'z77:content-edit-close';
    var MSG_BACK  = 'z77:content-edit-back';   // the other way: to a frame that carries LISTENS
    var LISTENS   = 'data-content-edit-back';

    /* The slot editor route — mirrors ContentView::SLOT_EDITOR (kernel/shared); change both
     * together. Only that page of this origin opens in the frame (CE-FRAME-ORIGIN-001). */
    var SLOT_EDITOR = '/backend/content/content/slot';

    var CSS = ''
        + '.z77-ce-layer{position:fixed;top:0;left:0;width:0;height:0;z-index:var(--z77-ce-z,2147482999)}'
        + '.z77-ce-layer--fixed{z-index:2147482999}'
        + '.z77-ce-btn{all:unset;box-sizing:border-box;position:fixed;display:inline-flex;align-items:center;'
        + 'justify-content:center;width:26px;height:26px;border-radius:999px;background:#1f2937;color:#fff;'
        + 'box-shadow:0 1px 4px rgba(0,0,0,.3);cursor:pointer;opacity:.7}'
        + '.z77-ce-btn svg{display:block;width:14px;height:14px;fill:none;stroke:currentColor;stroke-width:2;'
        + 'stroke-linecap:round;stroke-linejoin:round;pointer-events:none}'
        + '.z77-ce-btn:hover,.z77-ce-btn:focus-visible{opacity:1;background:#4f46e5}'
        + '.z77-ce-btn:focus-visible{outline:2px solid #fff;outline-offset:2px}'
        + '.z77-ce-btn[hidden]{display:none}'
        + '.z77-ce-frame{position:fixed;box-sizing:border-box;border:2px dashed #4f46e5;border-radius:4px;pointer-events:none}'
        + '.z77-ce-frame[hidden]{display:none}'
        + '.z77-ce-modal{all:unset;box-sizing:border-box;position:fixed;inset:0;z-index:2147483001;display:flex;'
        + 'align-items:center;justify-content:center;background:rgba(0,0,0,.45)}'
        + '.z77-ce-panel{position:relative;box-sizing:border-box;width:min(760px,96vw);height:min(calc(100vh - 6rem),900px);'
        + 'margin-top:2.5rem;background:#fff;border-radius:8px;box-shadow:0 20px 60px rgba(0,0,0,.35)}'
        + '.z77-ce-iframe{display:block;width:100%;height:100%;border:0;border-radius:8px;background:#fff}'
        // The close button sits IN the panel's top-right corner, over the editor header's
        // right padding (.be-modal__header keeps room for it) — where every backend dialog
        // carries its × (ADR-049 addendum 2026-10-22). It stays on the parent page, so a
        // slot that failed to load can still be closed. A window in the frame (the media picker)
        // fills it and has its own × at the same place: askClose() closes that one first.
        + '.z77-ce-close{all:unset;box-sizing:border-box;position:absolute;top:.6rem;right:.6rem;z-index:1;width:1.9rem;height:1.9rem;'
        + 'display:flex;align-items:center;justify-content:center;border-radius:.4rem;cursor:pointer;'
        + 'font:400 20px/1 system-ui,sans-serif;color:#6b7280;background:transparent}'
        + '.z77-ce-close:hover,.z77-ce-close:focus-visible{background:#e5e7eb}'
        + '.z77-ce-close:focus-visible{outline:2px solid #4f46e5;outline-offset:2px}';

    // Pencil (feather-style outline), decorative: the button carries the name.
    var PENCIL = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
        + '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>';

    var layer = null;        // pencils of elements in the page flow
    var fixedLayer = null;   // pencils of position:fixed elements + the outline
    var frame = null;
    var frameEl = null;      // the element the outline currently marks
    var items = [];          // {el, btn}
    var modal = null;        // {root, iframe, opener, overflow}
    var queued = false;

    function injectStyle() {
        var style = document.createElement('style');
        style.setAttribute('data-z77-ce', '');
        style.textContent = CSS;
        document.head.appendChild(style);
    }

    function overlaps(a, b) {
        return a.left < b.left + b.width && b.left < a.left + a.width
            && a.top < b.top + b.height && b.top < a.top + a.height;
    }

    /* Button over the element's top-right corner, kept inside the visible part
     * of the element while it is scrolled through. Two elements can share that
     * corner (a fixed badge over a section, a section inside a section): a
     * button that would cover one placed before it (DOM order) moves to its
     * left; with no room left, one row down. Returns the box it took, or null. */
    function place(item, taken) {
        var r = item.el.getBoundingClientRect();
        var visible = r.width > 0 && r.height > 0 && r.bottom > 0 && r.top < window.innerHeight;
        item.btn.hidden = !visible;
        if (!visible) return null;

        var box = { width: item.btn.offsetWidth, height: item.btn.offsetHeight };
        var right = Math.min(r.right, rightEdge()) - 8;
        box.top  = Math.min(Math.max(r.top, 0) + 8, r.bottom - box.height - 8);
        box.left = Math.max(r.left + 8, right - box.width);

        for (var i = 0; i < taken.length; i++) {
            if (!overlaps(box, taken[i])) continue;
            box.left = taken[i].left - box.width - 6;
            if (box.left < Math.max(r.left, 0) + 8) {
                box.left = Math.max(r.left + 8, right - box.width);
                box.top  = taken[i].top + taken[i].height + 6;
            }
            i = -1;   // re-check against every box taken so far
        }

        item.btn.style.top  = Math.round(box.top) + 'px';
        item.btn.style.left = Math.round(box.left) + 'px';
        return box;
    }

    /* Right limit for a button: the viewport, or the admin overlay's rail
     * (partials/adminOverlay, always present when this script is) — a slot
     * reaching the right edge would otherwise put its pencil under the rail. */
    function rightEdge() {
        var width = document.documentElement.clientWidth;
        var rail = document.querySelector('.z77-admin-overlay__rail');
        if (!rail) return width;
        var r = rail.getBoundingClientRect();
        return r.width > 0 ? Math.min(width, r.left) : width;
    }

    function placeAll() {
        queued = false;
        var taken = [];
        items.forEach(function (item) {
            var box = place(item, taken);
            if (box) taken.push(box);
        });
        // The outline is position:fixed too: it follows its element on scroll
        // and resize, or it would stay at the old viewport place (CE-FRAME-001).
        if (frameEl) showFrame(frameEl);
    }

    function schedule() {
        if (queued) return;
        queued = true;
        window.requestAnimationFrame(placeAll);
    }

    /* Dashed outline of the element while its button is hovered or focused. */
    function showFrame(el) {
        frameEl = el;
        var r = el.getBoundingClientRect();
        frame.style.top    = Math.round(r.top) + 'px';
        frame.style.left   = Math.round(r.left) + 'px';
        frame.style.width  = Math.round(r.width) + 'px';
        frame.style.height = Math.round(r.height) + 'px';
        frame.hidden = false;
    }

    function hideFrame() {
        frameEl = null;
        frame.hidden = true;
    }

    /* Focus draws the outline only when the browser shows a focus ring
     * (keyboard): closeModal() returns focus to the pencil also after a
     * mouse close, and that must not leave an outline behind. */
    function focusVisible(btn) {
        try {
            return btn.matches(':focus-visible');
        } catch (e) {
            return true;   // a browser without :focus-visible
        }
    }

    function open(url, label, opener) {
        if (modal) return;

        var root = document.createElement('div');
        root.className = 'z77-ce-modal';
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.setAttribute('aria-label', name(label));

        var panel = document.createElement('div');
        panel.className = 'z77-ce-panel';

        var iframe = document.createElement('iframe');
        iframe.className = 'z77-ce-iframe';
        iframe.title = name(label);
        iframe.src = url;

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'z77-ce-close';
        close.setAttribute('aria-label', 'Schliessen');
        close.textContent = '×';
        close.addEventListener('click', askClose);

        // No close on a backdrop click (framework rule POPUP-CLOSE-001, fetch.md):
        // a stray click or a text selection dragged out of the iframe would
        // discard the edit. Closing is deliberate: ×, Esc or «Abbrechen».

        panel.appendChild(iframe);
        panel.appendChild(close);
        root.appendChild(panel);
        document.body.appendChild(root);

        modal = {
            root: root,
            iframe: iframe,
            opener: opener,
            overflow: document.documentElement.style.overflow
        };
        document.documentElement.style.overflow = 'hidden';
        hideFrame();
        iframe.focus();
    }

    /* × and Esc of this page: one layer per press (CE-SLOT-ESC-001). Only the frame knows whether a
     * window, a dialog or a popover stands above its form: it takes that one off, or answers
     * MSG_CLOSE. A frame that does not listen (not loaded, a login page) is closed at once. */
    function askClose() {
        if (!modal) return;
        var doc = modal.iframe.contentDocument;   // null for another origin or an error page
        if (!doc || !doc.documentElement || !doc.documentElement.hasAttribute(LISTENS)) { closeModal(); return; }
        modal.iframe.contentWindow.postMessage({ type: MSG_BACK }, window.location.origin);
    }

    function closeModal() {
        if (!modal) return;
        var opener = modal.opener;
        document.documentElement.style.overflow = modal.overflow;
        modal.root.parentNode.removeChild(modal.root);
        modal = null;
        if (opener) opener.focus();
    }

    function onMessage(e) {
        if (!modal || e.origin !== window.location.origin || e.source !== modal.iframe.contentWindow) return;
        var type = e.data && e.data.type;
        if (type === MSG_SAVED) {
            window.location.reload();
        } else if (type === MSG_CLOSE) {
            closeModal();
        }
    }

    /* The marker's address as the frame may load it, or null: this page's origin and the
     * slot editor's path only (EXT-RENDER-04). A marker from project HTML or imported markup
     * that names anything else — another host, `javascript:`, another route — gets no pencil. */
    function editorUrl(value) {
        var u;
        try { u = new URL(value, window.location.href); } catch (e) { return null; }
        return u.origin === window.location.origin && u.pathname === SLOT_EDITOR ? u.href : null;
    }

    /* «<label> bearbeiten» — the accessible name of a pencil and its dialog. */
    function name(label) {
        return (label || 'Abschnitt') + ' bearbeiten';
    }

    function init() {
        var marked = document.querySelectorAll('[data-content-edit]');
        if (!marked.length) return;

        injectStyle();
        layer = document.createElement('div');
        layer.className = 'z77-ce-layer';
        fixedLayer = document.createElement('div');
        fixedLayer.className = 'z77-ce-layer z77-ce-layer--fixed';
        frame = document.createElement('div');
        frame.className = 'z77-ce-frame';
        frame.hidden = true;
        fixedLayer.appendChild(frame);

        Array.prototype.forEach.call(marked, function (el) {
            var url   = editorUrl(el.getAttribute('data-content-edit') || '');
            var label = el.getAttribute('data-content-edit-label') || '';
            if (!url) return;

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'z77-ce-btn';
            btn.innerHTML = PENCIL;
            btn.setAttribute('aria-label', name(label));
            btn.title = name(label);
            btn.addEventListener('click', function () { open(url, label, btn); });
            btn.addEventListener('mouseenter', function () { showFrame(el); });
            btn.addEventListener('focus', function () { if (focusVisible(btn)) showFrame(el); });
            btn.addEventListener('mouseleave', hideFrame);
            btn.addEventListener('blur', hideFrame);

            var fixed = window.getComputedStyle(el).position === 'fixed';
            (fixed ? fixedLayer : layer).appendChild(btn);
            items.push({ el: el, btn: btn });
        });

        document.body.appendChild(layer);
        document.body.appendChild(fixedLayer);
        placeAll();

        window.addEventListener('scroll', schedule, { passive: true });
        window.addEventListener('resize', schedule);
        window.addEventListener('load', schedule);
        if (typeof ResizeObserver === 'function') {
            var ro = new ResizeObserver(schedule);
            items.forEach(function (item) { ro.observe(item.el); });
        }

        window.addEventListener('message', onMessage);
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') askClose();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
