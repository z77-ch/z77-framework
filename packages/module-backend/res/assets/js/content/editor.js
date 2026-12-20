/* z77 content block editor (modal)
 *
 * Loaded lazily via the `load-script` command from ContentController::edit().
 * Re-invoked on every popup open against the freshly mounted modal body.
 *
 * Contract (markup built server-side from each BlockRenderer::schema()):
 *   [data-ce-editor]                 editor root
 *   [data-ce-blocks]                 live block list (DOM order = block order)
 *   [data-ce-block] [data-type]      one block card; [data-key] = its slot key (ADR-044), written back
 *   [data-bf] [data-bk]              a top-level field (kind in data-bk)
 *   [data-bk="list"] [data-litem]    a list field (scalar | object items); [data-min]/[data-max]
 *                                    hide "+" at max and "×" at min (the server checks too)
 *     [data-ce-rows] > [data-ce-row] live rows; [data-bv] scalar / [data-bf-sub] object sub-field
 *     [data-ce-row-tpl]              <template> for a fresh row
 *     [data-ce-row-up] / [-down]     move an object row among its siblings (a gallery's order)
 *   [data-bk="multiselect"]          a group of checkboxes (no data-bf of their own): the ticked
 *                                    values, in option order, as a list (ADR-062 addendum, 2026-12-04)
 *   [data-bk="date"]                 <input type="date">, read as its value (`Y-m-d` or '')
 *   [data-bk="document"]             a DMS document id: the hidden input of the media field
 *                                    (module-dms `partials/mediaField`) — read as its value like
 *                                    any input; the picker's `set-value` and «Entfernen» fire
 *                                    `change`, which re-serialises. A cloned row's field gets a
 *                                    fresh id from documents/media-field.js at its click.
 *   [data-ce-raw]                    unknown-type block → emit its JSON verbatim
 *   [data-ce-tpl="<type>"]           <template> for a fresh block of that type
 *   [data-ce-add-hint="<type>"]      the sentence of a type under the add bar; only the chosen type's shows
 *   input[name="blocks"][data-ce-json]   hidden submit field (kept in sync; its first value is
 *                                    the loaded state — core.js «dirty forms» `settle()`)
 *
 *   [aria-invalid="true"]            a refused field, list or block, marked by the server in a form
 *                                    rendered after a refused save: the first one is scrolled to
 *                                    and focused; `label[for="<editor id>"]` («n Fehler») does it again
 *
 * Block field inputs carry NO `name` — the shared form collector ignores them;
 * only the hidden `blocks` field is posted, as the same JSON the server already
 * validates (ContentValidator). Single source: the visual editor.
 *
 * Blueprint mode (.ce--locked) needs no JS of its own: the server renders no
 * move/remove/add controls, and it re-imposes the slots on save anyway.
 */
(function () {
    'use strict';

    _Z77.scriptInit['content-editor'] = function (scope) {
        var editor = scope.querySelector('[data-ce-editor]');
        if (!editor) return;

        var blocks  = editor.querySelector('[data-ce-blocks]');
        var json    = editor.querySelector('[data-ce-json]');
        var preview = editor.querySelector('[data-ce-preview]');
        var empty   = editor.querySelector('[data-ce-empty]');
        var addType = editor.querySelector('[data-ce-add-type]');

        // A multiselect group → the ticked values, in option order (the stored list<string>).
        function readChoices(group) {
            var out = [];
            group.querySelectorAll('input[type="checkbox"]:checked').forEach(function (box) {
                out.push(box.value);
            });
            return out;
        }

        // One field's value by its kind — the same reading for a top-level field (data-bf) and
        // an object-row sub-field (data-bf-sub): a bool is its checked state (a switch has no
        // value attribute, so .value is always "on" — FW-13), a multiselect its ticked values,
        // anything else the input's value.
        function readValue(el) {
            var kind = el.getAttribute('data-bk');
            if (kind === 'bool') return !!el.checked;
            if (kind === 'multiselect') return readChoices(el);
            return el.value;
        }

        function readList(listEl) {
            var object = listEl.getAttribute('data-litem') === 'object';
            var rowsEl = listEl.querySelector('[data-ce-rows]');
            var out = [];
            if (!rowsEl) return out;
            Array.prototype.forEach.call(rowsEl.children, function (row) {
                if (!row.hasAttribute('data-ce-row')) return;
                if (object) {
                    var obj = {}, any = false;
                    row.querySelectorAll('[data-bf-sub]').forEach(function (s) {
                        var v = readValue(s);
                        obj[s.getAttribute('data-bf-sub')] = v;
                        if (Array.isArray(v) ? v.length > 0 : v !== '' && v !== false) any = true;
                    });
                    if (any) out.push(obj);
                } else {
                    var inp = row.querySelector('[data-bv]');
                    var v = inp ? inp.value : '';
                    if (v !== '') out.push(v);
                }
            });
            return out;
        }

        function readBlock(blockEl) {
            var raw = blockEl.getAttribute('data-ce-raw');
            if (raw !== null) {
                try { return JSON.parse(raw); } catch (e) { return null; }
            }
            var block = { type: blockEl.getAttribute('data-type') };
            var key = blockEl.getAttribute('data-key');
            if (key) block.key = key;
            blockEl.querySelectorAll('[data-bf]').forEach(function (f) {
                var key  = f.getAttribute('data-bf');
                var kind = f.getAttribute('data-bk');
                block[key] = kind === 'list' ? readList(f) : readValue(f);
            });
            return block;
        }

        function sync() {
            var out = [];
            Array.prototype.forEach.call(blocks.children, function (el) {
                if (!el.hasAttribute('data-ce-block')) return;
                var b = readBlock(el);
                if (b) out.push(b);
            });
            json.value = JSON.stringify(out);
            if (preview) preview.textContent = JSON.stringify(out, null, 2);
        }

        // min/max per list: a row count outside the bounds cannot be reached by clicking.
        function updateLimits(listEl) {
            var rows = listEl.querySelector('[data-ce-rows]');
            if (!rows) return;
            var count = rows.querySelectorAll(':scope > [data-ce-row]').length;
            var min = parseInt(listEl.getAttribute('data-min') || '0', 10);
            var max = parseInt(listEl.getAttribute('data-max') || '0', 10);
            var add = listEl.querySelector(':scope > [data-ce-row-add]');
            if (add) add.hidden = max > 0 && count >= max;
            rows.querySelectorAll(':scope > [data-ce-row] > [data-ce-row-remove]').forEach(function (btn) {
                btn.hidden = min > 0 && count <= min;
            });
        }

        function updateAllLimits() {
            editor.querySelectorAll('.ce-list').forEach(updateLimits);
        }

        function updateEmpty() {
            if (!empty) return;
            var has = blocks.querySelector('[data-ce-block]') !== null;
            empty.hidden = has;
        }

        function updateAddHint() {
            if (!addType) return;
            editor.querySelectorAll('[data-ce-add-hint]').forEach(function (hint) {
                hint.hidden = hint.getAttribute('data-ce-add-hint') !== addType.value;
            });
        }

        function cloneTemplate(tpl) {
            // <template>.content is inert; first element child is the card/row.
            return tpl.content.firstElementChild.cloneNode(true);
        }

        function addBlock() {
            if (!addType || !addType.value) return;
            var tpl = editor.querySelector('[data-ce-tpl="' + CSS.escape(addType.value) + '"]');
            if (!tpl) return;
            blocks.appendChild(cloneTemplate(tpl));
            updateEmpty();
            updateAllLimits();
            sync();
        }

        function addRow(listEl) {
            var tpl  = listEl.querySelector('[data-ce-row-tpl]');
            var rows = listEl.querySelector('[data-ce-rows]');
            if (!tpl || !rows) return;
            rows.appendChild(cloneTemplate(tpl));
            updateLimits(listEl);
            sync();
        }

        // The first fault of a refused save, in document order — a host's own field above the blocks
        // (the title) counts. A refusal that names no place: the form's first error message.
        function showFault() {
            var form  = json.form || editor;
            var fault = form.querySelector('[aria-invalid="true"]')
                || form.querySelector('[data-z77-field-error]:not(:empty)');
            if (!fault) return;

            // On a tab that is not shown (the newsletter window, `.be-radiotabs`): open it.
            var panel = fault.closest('.be-radiotabs__panel');
            var radio = panel && panel.parentNode.querySelector(':scope > .be-radiotabs__radio[data-tab="' + CSS.escape(panel.getAttribute('data-tab')) + '"]');
            if (radio) radio.checked = true;

            // The control itself; of a photo, a list or a block the first control a user works with
            // there. A block without any (its type is unknown) takes the focus itself.
            var controls = 'input:not([type="hidden"]):not([disabled]), select, textarea, a[href], button:not([hidden])';
            var place    = fault.closest('[data-z77-field-wrapper]') || fault;
            var inside   = place.querySelector('.ce-block__body') || place;
            var control  = fault.matches(controls) ? fault : inside.querySelector(controls);
            if (!control) {
                place.setAttribute('tabindex', '-1');
                control = place;
            }
            control.focus({ preventScroll: true });
            // A whole block is taller than the window: its head first. A field: in the middle, with
            // its label and its message.
            place.scrollIntoView({ block: inside === place ? 'center' : 'start' });
        }

        editor.addEventListener('click', function (e) {
            var t = e.target;
            if (t.closest('[data-ce-add]'))        { addBlock(); return; }
            if (t.closest('[data-ce-row-add]'))     { addRow(t.closest('.ce-list')); return; }

            var block = t.closest('[data-ce-block]');

            if (t.closest('[data-ce-remove]')) {
                if (block) { block.remove(); updateEmpty(); sync(); }
                return;
            }
            var moveUp = t.closest('[data-ce-row-up]');
            if (moveUp || t.closest('[data-ce-row-down]')) {
                var moved = t.closest('[data-ce-row]');
                var other = moved && (moveUp ? moved.previousElementSibling : moved.nextElementSibling);
                if (other && other.hasAttribute('data-ce-row')) {
                    if (moveUp) moved.parentNode.insertBefore(moved, other);
                    else moved.parentNode.insertBefore(other, moved);
                    sync();
                }
                return;
            }
            if (t.closest('[data-ce-row-remove]')) {
                var row = t.closest('[data-ce-row]');
                var list = t.closest('.ce-list');
                if (row) { row.remove(); if (list) updateLimits(list); sync(); }
                return;
            }
            if (t.closest('[data-ce-up]') && block) {
                var prev = block.previousElementSibling;
                if (prev) { blocks.insertBefore(block, prev); sync(); }
                return;
            }
            if (t.closest('[data-ce-down]') && block) {
                var next = block.nextElementSibling;
                if (next) { blocks.insertBefore(next, block); sync(); }
                return;
            }
        });

        // Any field edit re-serialises (ignore the add-type selector).
        editor.addEventListener('input', function (e) {
            if (e.target === addType) return;
            sync();
        });
        editor.addEventListener('change', function (e) {
            if (e.target === addType) { updateAddHint(); return; }
            sync();
        });

        updateEmpty();
        updateAllLimits();
        updateAddHint();
        sync();
        // The JSON just written is the loaded state, not an edit: a form that counts its unsaved
        // changes (core.js «dirty forms», the newsletter window) takes its base again.
        if (json.form && _Z77.core && _Z77.core.dirty && _Z77.core.dirty.settle) _Z77.core.dirty.settle(json.form);

        var summary = editor.id ? scope.querySelector('label[for="' + CSS.escape(editor.id) + '"]') : null;
        if (summary) summary.addEventListener('click', showFault);
        showFault();
    };
}());
