/**
 * _Z77.app.viewer — the full-screen picture viewer of the app shell (owner 2026-12-23), shared by
 * every module screen. A screen writes markup only, no code of its own:
 *
 *   <div data-app-gallery>                       every <img> in it opens the viewer, which pages
 *       <img src="/api/v1/…?id=1" alt="Riss">    through the gallery's pictures in document order
 *   </div>
 *   <img src="/api/v1/…?id=2" data-app-zoom>     a single picture outside a gallery
 *   <img src="…&size=s" data-app-full-src="/api/v1/…?id=3">   optional on any of them: the viewer
 *                                                loads this larger picture instead of `src` — a
 *                                                same-origin path only, anything else is ignored
 *
 * The click is caught on the document (event delegation), so a picture a screen inserts later — a
 * list built from the gateway — opens without any binding. The viewer loads the same `src` (the
 * browser cache serves it), fits it to the screen, and offers: pinch and wheel zoom (1× to 5×),
 * double-tap / double-click (2.5× at the point, back to fit), pan with one finger or the mouse while
 * zoomed (clamped: the picture never leaves the screen), swipe left / right (not zoomed) and ← → for
 * the next / previous picture, close by ×, Esc, a swipe down (not zoomed) or the phone's BACK — opening
 * pushes one history entry, and × / Esc go back over it, so no stray entry stays. The page beneath
 * does not scroll and is `inert` while open; focus goes to × and back to the picture on close.
 *
 * Rule 7 and the enforced app CSP: DOM nodes and `textContent` only (the caption is the image's
 * `alt`), no `style=` attribute — sizes and transforms are set through the CSSOM (`el.style.*`),
 * which `style-src 'self'` allows; the picture is an ordinary same-origin `<img>` (`img-src
 * 'self'`, no `blob:`). Nothing here decides access: the gateway answers the picture or refuses it.
 */
var _Z77 = _Z77 || {};
_Z77.app = _Z77.app || {};

_Z77.app.viewer = (function () {
    var MAX_SCALE = 5;
    var TAP_SCALE = 2.5;
    var TAP_MOVE_PX = 10;      // more movement than this is a drag, not a tap
    var DOUBLE_TAP_MS = 300;
    var DOUBLE_TAP_PX = 30;
    var SWIPE_MIN_PX = 60;     // a swipe pages at max(60 px, 18 % of the width) …
    var SWIPE_RATIO = 0.18;
    var CLOSE_MIN_PX = 80;     // … closes downward at max(80 px, 15 % of the height) …
    var CLOSE_RATIO = 0.15;
    var FLICK_PX = 30;         // … or as a flick: at least 30 px at 0.5 px/ms
    var FLICK_SPEED = 0.5;
    var ANIM_MS = 220;

    // ── geometry (pure; exposed for tests/app-viewer.mjs) ───────────────────

    function clampScale(scale) {
        return Math.min(MAX_SCALE, Math.max(1, scale));
    }

    /** One axis: a picture smaller than the view stays centred, a larger one covers the view. */
    function clampAxis(t, base, scale, view) {
        var over = (base * scale - view) / 2;
        if (!(over > 0)) return 0;
        return Math.max(-over, Math.min(over, t));
    }

    /** The offset of the picture's centre from the view's centre, kept so the picture never leaves the view. */
    function clampPan(t, base, scale, view) {
        return { x: clampAxis(t.x, base.w, scale, view.w), y: clampAxis(t.y, base.h, scale, view.h) };
    }

    /** The size that fits the natural picture into the view (contain). */
    function fit(natural, view) {
        if (!(natural.w > 0 && natural.h > 0 && view.w > 0 && view.h > 0)) return { w: 0, h: 0 };
        var r = Math.min(view.w / natural.w, view.h / natural.h);
        return { w: natural.w * r, h: natural.h * r };
    }

    /**
     * Zoom to `scale` keeping the picture point under `p` (view-centre coordinates) where it is.
     * state = {scale, x, y}; the result is clamped.
     */
    function zoomAt(state, p, scale, base, view) {
        var s = clampScale(scale);
        var k = s / state.scale;
        var t = clampPan({ x: p.x - k * (p.x - state.x), y: p.y - k * (p.y - state.y) }, base, s, view);
        return { scale: s, x: t.x, y: t.y };
    }

    /**
     * Two fingers: the picture point that was under the start midpoint follows the midpoint now,
     * scaled by the change of the fingers' distance. start = {scale, x, y, mid, dist}.
     */
    function pinch(start, mid, dist, base, view) {
        var s = clampScale(start.dist > 0 ? start.scale * dist / start.dist : start.scale);
        var ux = (start.mid.x - start.x) / start.scale;
        var uy = (start.mid.y - start.y) / start.scale;
        var t = clampPan({ x: mid.x - s * ux, y: mid.y - s * uy }, base, s, view);
        return { scale: s, x: t.x, y: t.y };
    }

    /**
     * What a one-finger drag on an unzoomed picture means when it ends: 'next' (to the left),
     * 'prev' (to the right), 'close' (down), or null (snap back).
     */
    function swipe(dx, dy, ms, view) {
        var ax = Math.abs(dx);
        var ay = Math.abs(dy);
        var fast = function (d) { return d >= FLICK_PX && ms > 0 && d / ms >= FLICK_SPEED; };
        if (ax > ay) {
            if (ax >= Math.max(SWIPE_MIN_PX, view.w * SWIPE_RATIO) || fast(ax)) return dx < 0 ? 'next' : 'prev';
            return null;
        }
        if (dy > 0 && (dy >= Math.max(CLOSE_MIN_PX, view.h * CLOSE_RATIO) || fast(dy))) return 'close';
        return null;
    }

    /** A tap {time, x, y} right after the previous one, close to it. */
    function isDoubleTap(prev, tap) {
        if (!prev) return false;
        var dt = tap.time - prev.time;
        return dt >= 0 && dt <= DOUBLE_TAP_MS && Math.abs(tap.x - prev.x) <= DOUBLE_TAP_PX && Math.abs(tap.y - prev.y) <= DOUBLE_TAP_PX;
    }

    /**
     * `data-app-full-src` taken only as a path of this origin: `/…`, never `//host`, `/\host`, a
     * scheme (`javascript:`, `data:`, `blob:`, `https:`), whitespace or a control character. null =
     * not usable, the viewer falls back to the picture's `src`.
     */
    function sameOriginPath(value) {
        if (typeof value !== 'string' || value.length > 2048) return null;
        if (!/^\/(?![\/\\])/.test(value) || /[\\\s\u0000-\u001f\u007f]/.test(value)) return null;
        return value;
    }

    var geometry = {
        clampScale: clampScale, clampPan: clampPan, fit: fit, zoomAt: zoomAt, pinch: pinch,
        swipe: swipe, isDoubleTap: isDoubleTap, MAX_SCALE: MAX_SCALE, TAP_SCALE: TAP_SCALE
    };

    // ── state ──────────────────────────────────────────────────────────────

    var ui = null;          // the overlay's nodes, built on the first open
    var _open = false;
    var _items = [];        // the gallery's <img> elements
    var _index = 0;
    var _opener = null;     // the tapped picture — focus goes back to it
    var _img = null;        // the viewer's own <img> of the current picture
    var _loaded = false;
    var _base = { w: 0, h: 0 };
    var _view = { w: 0, h: 0, left: 0, top: 0 };
    var _state = { scale: 1, x: 0, y: 0 };
    var _pushed = false;    // our history entry is on the stack
    var _skipPops = 0;      // popstates caused by our own history.back()
    var _inerted = [];
    var _pointers = {};
    var _gesture = null;
    var _lastTap = null;
    var _animTimer = 0;

    // ── markup ─────────────────────────────────────────────────────────────

    function el(tag, cls) {
        var node = document.createElement(tag);
        if (cls) node.className = cls;
        return node;
    }

    function icon(id) {
        var ns = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('class', 'za-icon');
        svg.setAttribute('aria-hidden', 'true');
        var use = document.createElementNS(ns, 'use');
        use.setAttribute('href', '#' + id);
        svg.appendChild(use);
        return svg;
    }

    function button(cls, label, iconId, onClick) {
        var b = el('button', 'za-viewer-button ' + cls);
        b.type = 'button';
        b.setAttribute('aria-label', label);
        b.title = label;
        b.appendChild(icon(iconId));
        b.addEventListener('click', onClick);
        return b;
    }

    function build() {
        var root = el('div', 'za-viewer');
        root.hidden = true;
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.setAttribute('aria-label', 'Bildansicht');
        var stage = el('div', 'za-viewer-stage');
        var status = el('p', 'za-viewer-status');
        status.setAttribute('role', 'status');
        var count = el('p', 'za-viewer-count');
        var caption = el('p', 'za-viewer-caption');
        var prev = button('za-viewer-prev', 'Vorheriges Bild', 'za-i-back', function () { go(-1); });
        var next = button('za-viewer-next', 'Nächstes Bild', 'za-i-forward', function () { go(1); });
        var close = button('za-viewer-close', 'Schliessen', 'za-i-close', function () { closeViewer(); });
        root.appendChild(stage);
        root.appendChild(status);
        root.appendChild(count);
        root.appendChild(caption);
        root.appendChild(prev);
        root.appendChild(next);
        root.appendChild(close);

        stage.addEventListener('pointerdown', onDown);
        stage.addEventListener('pointermove', onMove);
        stage.addEventListener('pointerup', onUp);
        stage.addEventListener('pointercancel', onUp);
        stage.addEventListener('wheel', onWheel, { passive: false });
        root.addEventListener('dragstart', function (event) { event.preventDefault(); });

        document.body.appendChild(root);
        ui = { root: root, stage: stage, status: status, count: count, caption: caption, prev: prev, next: next, close: close };
    }

    // ── which pictures ─────────────────────────────────────────────────────

    /** The picture a click or key landed on, when it is marked for the viewer. */
    function pick(target) {
        if (!target || target.tagName !== 'IMG' || !target.getAttribute('src')) return null;
        if (ui && ui.root.contains(target)) return null;
        if (target.hasAttribute('data-app-zoom') || target.closest('[data-app-gallery]')) return target;
        return null;
    }

    /** The pictures of the tapped one's gallery (the nearest), in document order; alone without one. */
    function members(img) {
        var gallery = img.closest('[data-app-gallery]');
        if (!gallery) return [img];
        return Array.prototype.filter.call(gallery.querySelectorAll('img'), function (i) {
            return i.getAttribute('src') && i.closest('[data-app-gallery]') === gallery;
        });
    }

    // ── open, show, close ──────────────────────────────────────────────────

    function open(img) {
        if (!img || _open) return;
        if (!ui) build();
        _items = members(img);
        _index = Math.max(0, _items.indexOf(img));
        _opener = img;
        _open = true;
        lockPage(true);
        ui.root.hidden = false;
        pushEntry();
        show(_index);
        ui.close.focus();
    }

    function show(index) {
        _index = index;
        var source = _items[index];
        if (_img && _img.parentNode) _img.parentNode.removeChild(_img);
        _loaded = false;
        _state = { scale: 1, x: 0, y: 0 };
        _gesture = null;
        _pointers = {};
        _lastTap = null;
        ui.root.classList.remove('za-viewer-zoomed');
        status('Bild wird geladen …');

        var img = el('img', 'za-viewer-img');
        img.alt = source.getAttribute('alt') || '';
        img.draggable = false;
        img.hidden = true;
        img.addEventListener('load', function () {
            if (img !== _img) return;
            _loaded = true;
            status('');
            img.hidden = false;
            layout();
        });
        img.addEventListener('error', function () {
            if (img !== _img) return;
            status('Bild konnte nicht geladen werden.');
        });
        _img = img;
        ui.stage.appendChild(img);
        // The DOM property, as for `src`: a larger picture when the screen names one.
        img.src = sameOriginPath(source.getAttribute('data-app-full-src')) || source.currentSrc || source.src;

        var many = _items.length > 1;
        ui.count.hidden = !many;
        ui.count.textContent = many ? (index + 1) + ' / ' + _items.length : '';
        ui.caption.textContent = img.alt;
        ui.caption.hidden = img.alt === '';
        ui.prev.hidden = !many;
        ui.next.hidden = !many;
        ui.prev.disabled = index === 0;
        ui.next.disabled = index === _items.length - 1;
    }

    function status(message) {
        ui.status.textContent = message;
        ui.status.hidden = message === '';
    }

    function go(step) {
        var to = _index + step;
        if (!_open || to < 0 || to >= _items.length) {
            settle();
            return;
        }
        show(to);
    }

    /** ×, Esc, a swipe down: closes and takes our history entry back off the stack. */
    function closeViewer() {
        if (!_open) return;
        hide();
        if (_pushed) {
            _pushed = false;
            if (window.history.state && window.history.state.zaViewer) {
                _skipPops++;
                window.history.back();
            }
        }
    }

    /** Closes the overlay only — what the phone's BACK does (the entry is gone already). */
    function hide() {
        if (!_open) return;
        _open = false;
        window.clearTimeout(_animTimer);
        ui.root.hidden = true;
        ui.root.classList.remove('za-viewer-zoomed', 'za-viewer-anim');
        if (_img) {
            _img.removeAttribute('src');
            if (_img.parentNode) _img.parentNode.removeChild(_img);
        }
        _img = null;
        _items = [];
        _pointers = {};
        _gesture = null;
        lockPage(false);
        var opener = _opener;
        _opener = null;
        if (opener && document.documentElement.contains(opener)) {
            if (!opener.hasAttribute('tabindex')) opener.setAttribute('tabindex', '-1');
            try { opener.focus({ preventScroll: true }); } catch (e) { opener.focus(); }
        }
    }

    // ── history: the phone's BACK closes the viewer ────────────────────────

    function pushEntry() {
        try {
            window.history.pushState({ zaViewer: true }, '');
            _pushed = true;
        } catch (e) {
            _pushed = false;
        }
    }

    function onPopState() {
        if (_skipPops > 0) {
            _skipPops--;
            return;
        }
        if (_open) {
            _pushed = false;
            hide();
        }
    }

    // ── the page beneath ───────────────────────────────────────────────────

    function lockPage(on) {
        document.documentElement.classList.toggle('za-viewer-lock', on);
        if (on) {
            Array.prototype.forEach.call(document.body.children, function (child) {
                if (child === ui.root || child.inert) return;
                child.inert = true;
                _inerted.push(child);
            });
        } else {
            _inerted.splice(0).forEach(function (child) { child.inert = false; });
        }
    }

    // ── layout and transform ───────────────────────────────────────────────

    function measure() {
        var r = ui.stage.getBoundingClientRect();
        _view = { w: r.width, h: r.height, left: r.left, top: r.top };
    }

    function layout() {
        measure();
        if (!_img || !_loaded) return;
        _base = fit({ w: _img.naturalWidth, h: _img.naturalHeight }, _view);
        _img.style.width = _base.w + 'px';
        _img.style.height = _base.h + 'px';
        _state = { scale: 1, x: 0, y: 0 };
        apply();
    }

    function apply() {
        if (!_img) return;
        _img.style.transform = 'translate(-50%, -50%) translate(' + _state.x + 'px, ' + _state.y + 'px) scale(' + _state.scale + ')';
        ui.root.classList.toggle('za-viewer-zoomed', _state.scale > 1.001);
    }

    function animate(on) {
        window.clearTimeout(_animTimer);
        ui.root.classList.toggle('za-viewer-anim', on);
        if (on) _animTimer = window.setTimeout(function () { ui.root.classList.remove('za-viewer-anim'); }, ANIM_MS + 30);
    }

    /** Back to a resting place: fit when hardly zoomed, else inside the clamp. */
    function settle() {
        if (_state.scale <= 1.01) {
            _state = { scale: 1, x: 0, y: 0 };
        } else {
            var t = clampPan(_state, _base, _state.scale, _view);
            _state = { scale: _state.scale, x: t.x, y: t.y };
        }
        animate(true);
        apply();
    }

    // ── gestures (Pointer Events: touch, pen and mouse alike) ──────────────

    /** A pointer's position relative to the view's centre. */
    function point(event) {
        return { x: event.clientX - _view.left - _view.w / 2, y: event.clientY - _view.top - _view.h / 2 };
    }

    function active() {
        return Object.keys(_pointers).map(function (id) { return _pointers[id]; });
    }

    /** One finger. After a pinch (`afterPinch`) it only pans: never a tap, never a swipe. */
    function startDrag(p, time, afterPinch) {
        _gesture = { kind: 'drag', start: p, t0: { x: _state.x, y: _state.y }, time: time, moved: afterPinch, afterPinch: afterPinch, axis: null };
    }

    function startPinch() {
        var two = active().slice(0, 2);
        _gesture = {
            kind: 'pinch',
            start: {
                scale: _state.scale, x: _state.x, y: _state.y,
                mid: { x: (two[0].x + two[1].x) / 2, y: (two[0].y + two[1].y) / 2 },
                dist: Math.hypot(two[0].x - two[1].x, two[0].y - two[1].y)
            }
        };
    }

    function onDown(event) {
        if (event.pointerType === 'mouse' && event.button !== 0) return;
        event.preventDefault();
        if (ui.stage.setPointerCapture) {
            try { ui.stage.setPointerCapture(event.pointerId); } catch (e) { /* the pointer is gone already */ }
        }
        if (active().length === 0) measure();
        animate(false);
        _pointers[event.pointerId] = point(event);
        var n = active().length;
        if (n === 1) startDrag(_pointers[event.pointerId], event.timeStamp, false);
        else if (n === 2 && _loaded) startPinch();
    }

    function onMove(event) {
        if (!_pointers[event.pointerId] || !_gesture) return;
        event.preventDefault();
        _pointers[event.pointerId] = point(event);

        if (_gesture.kind === 'pinch') {
            var two = active().slice(0, 2);
            if (two.length < 2) return;
            _state = pinch(_gesture.start,
                { x: (two[0].x + two[1].x) / 2, y: (two[0].y + two[1].y) / 2 },
                Math.hypot(two[0].x - two[1].x, two[0].y - two[1].y), _base, _view);
            apply();
            return;
        }

        var p = _pointers[event.pointerId];
        var dx = p.x - _gesture.start.x;
        var dy = p.y - _gesture.start.y;
        if (!_gesture.moved && Math.hypot(dx, dy) < TAP_MOVE_PX) return;
        _gesture.moved = true;

        if (_state.scale > 1.001) {
            var t = clampPan({ x: _gesture.t0.x + dx, y: _gesture.t0.y + dy }, _base, _state.scale, _view);
            _state = { scale: _state.scale, x: t.x, y: t.y };
        } else if (!_gesture.afterPinch) {
            // Unzoomed: the picture follows the finger along one axis, as a hint of the swipe.
            if (!_gesture.axis) _gesture.axis = Math.abs(dx) > Math.abs(dy) ? 'x' : 'y';
            var edge = (dx > 0 && _index === 0) || (dx < 0 && _index === _items.length - 1);
            _state = _gesture.axis === 'x'
                ? { scale: 1, x: edge ? dx / 3 : dx, y: 0 }
                : { scale: 1, x: 0, y: Math.max(0, dy) };
        }
        apply();
    }

    function onUp(event) {
        if (!_pointers[event.pointerId]) return;
        var p = _pointers[event.pointerId];
        delete _pointers[event.pointerId];
        var left = active();
        var gesture = _gesture;
        if (!gesture) return;

        if (gesture.kind === 'pinch') {
            if (left.length >= 2) {
                startPinch(); // a third finger lifted: go on with the two that stay
            } else if (left.length === 1) {
                startDrag(left[0], event.timeStamp, true); // one finger stays: it pans on, never a tap
            } else {
                _gesture = null;
                settle();
            }
            return;
        }
        if (left.length > 0) return;
        _gesture = null;

        if (!gesture.moved) {
            if (event.type !== 'pointerup') return;
            var tap = { time: event.timeStamp, x: p.x, y: p.y };
            if (isDoubleTap(_lastTap, tap)) {
                _lastTap = null;
                toggleZoom(p);
            } else {
                _lastTap = tap;
            }
            return;
        }
        _lastTap = null;
        if (gesture.afterPinch || gesture.axis === null || _state.scale > 1.001) {
            settle();
            return;
        }
        var what = swipe(p.x - gesture.start.x, p.y - gesture.start.y, event.timeStamp - gesture.time, _view);
        if (what === 'next') go(1);
        else if (what === 'prev') go(-1);
        else if (what === 'close') closeViewer();
        else settle();
    }

    function toggleZoom(p) {
        if (!_loaded) return;
        _state = _state.scale > 1.01 ? { scale: 1, x: 0, y: 0 } : zoomAt(_state, p, TAP_SCALE, _base, _view);
        animate(true);
        apply();
    }

    function onWheel(event) {
        event.preventDefault();
        if (!_loaded || _gesture) return;
        measure();
        var delta = event.deltaY * (event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? _view.h : 1);
        _state = zoomAt(_state, point(event), _state.scale * Math.exp(-delta * 0.0015), _base, _view);
        if (_state.scale <= 1.001) _state = { scale: 1, x: 0, y: 0 };
        animate(false);
        apply();
    }

    // ── keyboard ───────────────────────────────────────────────────────────

    function onKey(event) {
        if (!_open) {
            if ((event.key === 'Enter' || event.key === ' ') && pick(event.target)) {
                event.preventDefault();
                open(event.target);
            }
            return;
        }
        switch (event.key) {
            case 'Escape':
            case 'Esc':
                event.preventDefault();
                closeViewer();
                break;
            case 'ArrowLeft':
                event.preventDefault();
                go(-1);
                break;
            case 'ArrowRight':
                event.preventDefault();
                go(1);
                break;
            case 'Tab':
                trapTab(event);
                break;
        }
    }

    /** Tab stays among the viewer's buttons (the page beneath is inert, this covers older browsers). */
    function trapTab(event) {
        var buttons = [ui.prev, ui.next, ui.close].filter(function (b) { return !b.hidden && !b.disabled; });
        if (buttons.length === 0) return;
        var at = buttons.indexOf(document.activeElement);
        var to = event.shiftKey ? (at <= 0 ? buttons.length - 1 : at - 1) : (at === -1 || at === buttons.length - 1 ? 0 : at + 1);
        event.preventDefault();
        buttons[to].focus();
    }

    // ── wiring: once, on the document ──────────────────────────────────────

    document.addEventListener('click', function (event) {
        if (_open) return;
        var img = pick(event.target);
        if (!img) return;
        event.preventDefault();
        open(img);
    });
    document.addEventListener('keydown', onKey);
    window.addEventListener('popstate', onPopState);
    window.addEventListener('resize', function () {
        if (_open) layout();
    });

    return {
        /** Opens the viewer on a picture of a gallery (or a single `data-app-zoom` one) — the click does this already. */
        open: function (img) { if (pick(img)) open(img); },
        close: closeViewer,
        isOpen: function () { return _open; },
        geometry: geometry,
        sameOriginPath: sameOriginPath
    };
})();
