#!/usr/bin/env node
/*
 * core.js windows in a real browser (headless Chrome / Edge over the DevTools protocol, node only,
 * no npm dependency) — WIN-002 (2026-11-11, the media picker, bauplan media-picker P1).
 *
 * A window opened while the shared popup (a MODAL <dialog>) is open must stand ABOVE it and be
 * usable: a modal dialog paints in the top layer and makes everything outside itself inert, so a
 * window in <body> was behind it, unreachable, and Esc closed the popup instead. core.js now
 * opens such a window in a layer INSIDE the dialog. What is load-bearing, with TRUSTED input
 * (Input.dispatchMouseEvent / dispatchKeyEvent — a synthetic event cannot prove inertness):
 *
 *   1  over the shared popup: the window opens inside the dialog, a hit test lands in it, a real
 *      click focuses its field, the popup's content is inert behind it; Esc and × close the
 *      window and not the popup, the popup is live again; a second Esc (no window left) closes
 *      the popup; closing the popup takes its window along and leaves nothing inert;
 *   2  over a page (unchanged): the window in <body>, the page inert, Esc closes it;
 *   3  over the bare page of the slot editor (html-bare-skeleton: the popup root is a <main>, not
 *      a dialog): the window opens, takes the focus, Esc closes it;
 *   6  a GET form[data-window-form="change"] inside a window (E16): «Anzeigen» re-renders the
 *      window in place, a choice at once, a focused date only when it loses the focus.
 *   7  «Hilfe ergänzen» (HELP-004, owner 2026-11-15): the pencil left of ⤢ only on a help whose
 *      template carries a same-origin `data-help-edit`; a real click opens the edit window ABOVE
 *      the docked and the full-screen help (its × is hit); the save's envelope closes the window
 *      and `help-addition` builds the section from its texts (no markup) and swaps it in the open help and
 *      the page's template; no paragraphs removes it.
 *   8  the kernel upload's `cell` shape runs its queue in a window (UPLOAD-DIALOG-001, owner 2026-11-17):
 *      chosen files open ONE window («PDF hochladen · n von m», the rows in it, nothing in the page);
 *      Esc closes it while the run goes on, the button counts «n / m», a click on it shows the window
 *      again (no file dialog); the run ends in the open window, the list behind refreshed; a new run
 *      starts its window empty.
 *   9  the pending state of every request (PENDING-001, owner 2026-11-20): a window opener, a sort
 *      link of a fetch region, a fetch form and a native form are locked at once with a spinner
 *      beside their text; the part that is replaced is aria-busy, inert at once and faded only after
 *      300 ms; the bar at the top edge only after 300 ms; a second click sends nothing; everything
 *      is released after the answer, after a network failure (with its message) and on the way
 *      back; a [data-no-pending] link shows nothing; prefers-reduced-motion stills the spinner.
 *  10  the help over the shared popup (ui-patterns U2, owner 2026-12-07): F1 in a popup field puts
 *      the help INSIDE the open dialog, a hit test lands in it, the field's section is marked, the
 *      dialog's × and «?» stay hit beside the docked help; «?» opens it at the last field; closing
 *      the dialog leaves it open in <body>, a popup opened later takes it along; no «?» in a
 *      field-less popup or on a page without help; a popup's own help (2FA) wins, and its stale
 *      content offers none once the popup is closed.
 *  11  the shared popup's «dirty forms» (owner 2026-12-08 D3): untouched, Esc and × close at once;
 *      typed, a real Esc (twice in a row) and × ask the windows' question, «Abbrechen» keeps the
 *      dialog, «OK» closes; a save's close-modal closes quietly; a window over the dirty dialog
 *      takes the Esc (no question, the typed value stays); a short confirm's «Abbrechen» never asks.
 *  12  the tree picker as a FORM FIELD in the shared popup (the «Verweis» of a navigation entry,
 *      NAV-REF-PICK-001, owner 2026-12-18): the script hides the select and shows the field; a real
 *      click opens the search; typed words find an entry on any level with its path; Enter writes
 *      its id into the select (a `change` follows, the form posts it), the field shows the
 *      shortened path, the popover closes and the popup stays; a node that only groups is no
 *      choice (Enter opens it); Esc closes the popover only; × and «– kein Verweis» clear it.
 *  13  the same field with a «none» value of its own (`0`), required, labelled and invalid (the
 *      article window's «Warengruppe», the group window's «Übergeordnete Gruppe», owner 2026-12-18):
 *      the error border on the field, a real click on the form's <label for> and on «1 Fehler»
 *      focuses the field, a required field offers no «none» row and no ×, a choice posts the id;
 *      the optional one's × writes `0`, its top level offers «none».
 *  14  a region that follows a field OUTSIDE itself ([data-fetch-region-field], «Inventur eröffnen»,
 *      owner 2026-12-19): a date field changed in several steps keeps its element, its focus and its
 *      value; after the pause ONE load carries both fields; the field inside reloads it at once.
 *  15  the tree picker as a field INSIDE such a region, in a window (the newsletter's «Gruppe», owner
 *      2026-12-20): searching reloads nothing, a choice reloads the region ONCE with the value, the focus
 *      stands on the field again; F1 on it opens the help section of its select; Esc closes the open tree and
 *      not the window — also after a click beside the rows.
 *  16  the upload's image hint before sending (UPLOAD-IMAGE-001, owner 2026-12-28), the hint on the selected
 *      target <option>: a picture smaller than its image type warns «2000 px, verlangt 3300 px» in the row's
 *      message line in the warning colour and is still sent; a PNG with one transparent pixel (in the
 *      second tile) into a JPG type is NOT sent, «nicht gespeichert» with the reason and the way out; a PNG
 *      whose alpha channel is opaque everywhere and a PDF go; with «Bilder einzeln anpassen» on the
 *      transparent one goes; a target without a hint warns nothing and refuses nothing (as before).
 *  17  the popup stack (POPUP-STACK-001, ADR-047 addendum 2026-12-30): a dirty form in the popup, a window
 *      over it, a popup answer asked for in that window — the answer stands in a further dialog in
 *      front, usable, and the form below keeps its element, its typed value and its dirty state; Esc
 *      closes one layer per press (also with no click before it) and asks for the topmost form only;
 *      close-modal closes the topmost only; script init and upload binding land in the topmost body;
 *      field errors are marked there; a third dialog by the same rule; the dialog is gone from the
 *      document afterwards and never outlives the one below; its help is the page's, never that of the
 *      form below; [data-popup-refresh] waits for ITS dialog; without a window over the popup a further
 *      answer replaces the content in place, as before.
 *  18  the media picker over a content form with the REAL DMS scripts (popup stack stage 2, POPUP-STACK-001): image-adjust,
 *      media-pick, media-field, video-assign, chunk-upload and upload.js on the real templates (rendered by
 *      `tests/support/dms-dialogs.php`, the grid is a stand-in), files chosen in the real file field. «Bild anpassen» /
 *      «Video zuordnen» stand in front; «Übernehmen» closes that dialog, the picker chooses and goes, the
 *      form keeps its typed value and has the element in its field; the same again from the same open form
 *      and picker; Esc; several pictures; pictures and a film in one run; the video window's own upload
 *      zone, its question «Video ersetzen», a stale one, the posters of a stored video; refused rows of
 *      the form stay in the form; a dialog closed while its «Übernehmen» runs: the late answer closes neither the form
 *      nor another dialog; the picker closed before its dialog arrives: nothing opens, the form is not touched; a picker on a page and the Drive's own dialogs keep the one shared dialog. The answers have the
 *      commands of the PHP actions, whose own behaviour the dms harnesses prove; needs `php` in the path.
 *      The page has only the backend's base.css, as «Inhalte» has: the look of both dialogs must come with it (CE-ADJUST-CSS-001).
 *  19  the website's page editor (popup stack stage 3, POPUP-STACK-001, CE-SLOT-ESC-001): the real `content-edit.js` opens the
 *      real `html-bare-skeleton` with the real `slot.js` in its iframe, a media field in the slot form. «Bild
 *      anpassen» / «Video zuordnen» stand in front inside the frame, the form keeps its element and its typed
 *      text, the choice lands in the field; a further one from the same form; the picker closed before its
 *      dialog arrives; Esc takes off one layer per press and closes the editor only when nothing stands above it
 *      (also with a popover open or a key a control has used); the editor's own ×, which lies over the ×
 *      of the picker, and an Esc on the page outside the frame do the same; with no window the answer replaces the page body, as before.
 *      The slot form is a stand-in; that the real page brings pattern and stylesheet: tests/content-media-editor.php (D).
 *
 * The pages are static (core.js + the backend's base.css, served by this script); the window's
 * content is a static answer. What it cannot prove: the server side — tests/dms-media-picker.php.
 *
 * Needs Chrome or Edge (or Z77_BROWSER=path). Exit 2 when none is found: a run without one has
 * verified nothing.
 * Run: node tests/core-js-windows-browser.mjs
 */

import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:http';
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { deflateSync } from 'node:zlib';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const CANDIDATES = [process.env.Z77_BROWSER,
    'C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    'C:/Program Files/Microsoft/Edge/Application/msedge.exe', '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/microsoft-edge'];
const BROWSER = CANDIDATES.find((p) => p && existsSync(p));
if (!BROWSER) {
    console.error('core-js-windows-browser: no browser found, set Z77_BROWSER.');
    process.exit(2);
}
console.log('browser: ' + BROWSER);

const head = '<!DOCTYPE html><html lang="de" class="be"><head><meta charset="utf-8"><meta name="csrf-token" content="x"><link rel="stylesheet" href="/base.css"></head>';
const followHits = [];
const FILES = {
    '/core.js':  ['application/javascript', readFileSync(join(ROOT, 'packages/kernel/shared/res/assets/js/core.js'))],
    '/base.css': ['text/css', readFileSync(join(ROOT, 'packages/module-backend/res/assets/css/base.css'))],
    '/win.html': ['text/html; charset=utf-8', '<div data-window="pick" data-window-entity="pick:1" data-window-title="Bild wählen"><p>Fenster</p><input id="inwin" name="q"></div>'],
    '/shell.html': ['text/html; charset=utf-8', head + '<body><div id="page"><p>Seite</p><button type="button" id="pageopener" data-window-open="/win.html">x</button></div>'
        + '<dialog id="z77-popup" class="be-modal" data-z77-popup><div class="be-modal__inner"><div class="z77-popup__body" data-z77-popup-body></div></div></dialog>'
        + '<script src="/core.js"></script></body></html>'],
    '/bare.html': ['text/html; charset=utf-8', head + '<body class="be-bare"><main class="be-bare__main" data-z77-popup><div class="be-bare__body" data-z77-popup-body>'
        + '<form><button type="button" id="opener" data-window-open="/win.html">Auswählen</button></form></div></main><script src="/core.js"></script></body></html>'],
    // WIN-003: a long page behind a window whose content is longer than the screen (the order
    // window over the order list), and a window opened from it (the customer picker).
    '/long.html': ['text/html; charset=utf-8', '<div data-window="order" data-window-entity="order:1" data-window-title="A-180321 · Support 2026">'
        + '<button type="button" id="childopener" data-window-open="/win.html">Kunde</button>'
        + Array.from({ length: 120 }, (_, i) => '<p>Zeile ' + i + '</p>').join('') + '</div>'],
    '/scroll.html': ['text/html; charset=utf-8', head + '<body><div id="page"><button type="button" id="pageopener" data-window-open="/long.html">Auftrag</button>'
        + Array.from({ length: 300 }, (_, i) => '<p>Liste ' + i + '</p>').join('') + '</div><script src="/core.js"></script></body></html>'],
    // DARK-NATIVE-001: what the browser draws itself (a native option list, a date picker)
    // follows the theme attribute.
    '/theme.html': ['text/html; charset=utf-8', head.replace('class="be"', 'class="be" data-be-theme="dark"') + '<body>'
        + '<label class="be-status-field"><span class="be-status-field__label">Status</span><select id="status"><option>Terminauftrag</option></select></label>'
        + '<input type="date" id="date" class="be-input"></body></html>'],
    // E16 (owner 2026-11-12): a GET form inside a window re-renders THAT window ([data-window-form]).
    // The answer echoes what it was asked for, so the test sees which load filled the window.
    '/post.html': (url) => {
        const cut = /^\d{4}-\d{2}-\d{2}$/.test(url.searchParams.get('cutoff') || '') ? url.searchParams.get('cutoff') : '2026-11-12';
        const k = url.searchParams.get('k') === 'b' ? 'b' : 'a';
        return ['text/html; charset=utf-8', '<div data-window="journal-post" data-window-entity="journal:open" data-window-title="Journal verbuchen">'
            + '<form method="get" action="/post.html" data-window-form="change"><input type="date" id="cutoff" name="cutoff" value="' + cut + '">'
            + '<select id="sel" name="k"><option' + (k === 'a' ? ' selected' : '') + '>a</option><option' + (k === 'b' ? ' selected' : '') + '>b</option></select>'
            + '<button type="submit" id="show">Anzeigen</button></form><p id="shown">' + cut + '|' + k + '</p></div>'];
    },
    '/postpage.html': ['text/html; charset=utf-8', head + '<body><div id="page"><button type="button" id="postopener" data-window-open="/post.html">Journal verbuchen</button></div><script src="/core.js"></script></body></html>'],
    // 14: a following region and a date field beside it; the answer echoes what it was asked for.
    '/follow.html': (url) => {
        followHits.push(url.search);
        const at = url.searchParams.get('at') || '-', g = url.searchParams.get('g') || 'a';
        return ['text/html; charset=utf-8', '<div data-window="follow" data-window-entity="follow:1" data-window-title="Folgen"><form>'
            + '<input type="date" id="at" name="at" value="2026-12-31" data-fetch-region-field="scope">'
            + '<div data-fetch-region="scope" data-fetch-region-src="/follow.html" data-fetch-region-follow><select id="g" name="g"><option' + (g === 'a' ? ' selected' : '') + '>a</option><option'
            + (g === 'b' ? ' selected' : '') + '>b</option></select><p id="echo">' + at.replace(/[^0-9-]/g, '') + '|' + (g === 'b' ? 'b' : 'a') + '</p></div></form></div>'];
    },
    // 15: the tree picker field in a following region (the markup `partials/treePicker` writes with `name`).
    '/followtree.html': (url) => {
        const g = /^[12]$/.test(url.searchParams.get('p[group]') || '') ? url.searchParams.get('p[group]') : 'all';
        if (url.search) followHits.push(url.searchParams.get('p[group]'));
        const label = { all: 'Alle', 1: 'Kunden', 2: 'Schweiz' }[g];
        const data = { value: g === 'all' ? null : Number(g), all: { label: 'Alle', value: 'all' }, nodes: [{ id: 1, parent: null, name: 'Kunden' }, { id: 2, parent: 1, name: 'Schweiz' }],
            text: { search: 'Suchen …', top: 'Alle', allIn: 'Alle in «%s»', open: 'Untergruppen öffnen', hits: '%d Treffer', max: '%d Treffer', none: 'Nichts gefunden.', level: '%d Einträge', foot: '' } };
        return ['text/html; charset=utf-8', '<div data-window="followtree" data-window-entity="followtree:1" data-window-title="Newsletter"><form id="ftform"></form>'
            + '<template data-help data-help-title="Hilfe: Newsletter"><section data-help-field="p-group"><h3>Gruppe</h3></section></template>'
            + '<div data-fetch-region="ft" data-fetch-region-src="/followtree.html" data-fetch-region-follow>'
            + '<div class="be-tree-picker be-tree-picker--field" id="ftp" data-tree-picker data-tree-picker-field><details class="be-tree-picker__details" hidden>'
            + '<summary class="be-tree-picker__field" id="ftp-field"><span class="be-tree-picker__value">' + label + '</span></summary><div data-tree-picker-fallback></div></details>'
            + '<select class="be-tree-picker__select" name="p[group]" id="ftsel" form="ftform" data-help-key="p-group" data-tree-picker-select>'
            + ['all', '1', '2'].map((v) => '<option value="' + v + '"' + (v === g ? ' selected' : '') + '>' + v + '</option>').join('') + '</select>'
            + '<script type="application/json" data-tree-picker-data>' + JSON.stringify(data) + '</script></div><p id="ftecho">' + g + '</p></div></div>'];
    },
    '/followtreepage.html': ['text/html; charset=utf-8', head + '<body><div id="page"><button type="button" id="ftopener" data-window-open="/followtree.html">Newsletter</button></div><script src="/core.js"></script></body></html>'],
    '/followpage.html': ['text/html; charset=utf-8', head + '<body><div id="page"><button type="button" id="followopener" data-window-open="/follow.html">Folgen</button></div><script src="/core.js"></script></body></html>'],
    // HELP-004: a page with two helps (one editable), the edit window, the save's envelope.
    '/helppage.html': ['text/html; charset=utf-8', head + '<body><div id="page"><button type="button" id="helptrigger" data-help-open data-help-trigger hidden>Hilfe</button></div>'
        + '<main><template data-help data-help-title="Hilfe: Dinge" data-help-topic="t1" data-help-edit="/helpedit.html?topic=t1"><h3>Dinge</h3><p>Alle Dinge.</p></template>'
        + '<template id="other" data-help data-help-title="Andere" data-help-topic="t2"><p>Ohne Ergänzung.</p></template>'
        + '<template id="foreign" data-help data-help-title="Fremd" data-help-topic="t3" data-help-edit="//evil.example/x"><p>Fremd.</p></template></main>'
        + '<script src="/core.js"></script></body></html>'],
    '/helpedit.html': ['text/html; charset=utf-8', '<div data-window="help-addition" data-window-entity="help-addition:t1" data-window-title="Hilfe ergänzen: Dinge" data-window-width="44rem">'
        + '<form method="post" action="/helpsave"><button type="submit" id="addsave">Speichern</button><textarea id="addtext" name="addition"></textarea></form></div>'],
    '/helpsave': ['application/json', JSON.stringify({ status: 'success', flashes: [], messages: [], commands: [{ action: 'close-window' },
        { action: 'help-addition', topic: 't1', title: 'Ergänzung', paragraphs: ['Hausregel <b>fett</b>\nZweite Zeile', 'Absatz 2'] }] })],
};
// ui-patterns U2 (owner 2026-12-07): the help over the shared popup. The popup as the backend
// skeleton writes it (with the «?» in its corner), a page help with field sections, a page field.
const POPUP = '<dialog id="z77-popup" class="be-modal" data-z77-popup><div class="be-modal__inner">'
    + '<button type="button" class="be-modal__help" data-help-open data-popup-help hidden aria-label="Hilfe (F1)" title="Hilfe (F1)"><span aria-hidden="true">?</span></button>'
    + '<button type="button" class="be-modal__fullscreen" data-popup-fullscreen aria-label="Vollbild umschalten" title="Vollbild">⤢</button>'
    + '<button type="button" class="be-modal__close" data-popup-close aria-label="Schliessen" title="Schliessen">×</button>'
    + '<div class="z77-popup__body" data-z77-popup-body></div></div></dialog>';
FILES['/helppopup.html'] = ['text/html; charset=utf-8', head + '<body><div id="page"><p>Kontakte</p><input id="pagefield" name="q"></div>'
    + '<main><template data-help data-help-title="Hilfe: Kontakte"><h3>Kontakte</h3><p>Die Liste.</p>'
    + '<section data-help-field="name"><h4>Name</h4><p>Der Name.</p></section>'
    + '<section data-help-field="consent"><h4>Einwilligung (woher)</h4><p>Woher sie stammt.</p></section></template></main>'
    + POPUP + '<script src="/core.js"></script></body></html>'];
FILES['/nohelp.html'] = ['text/html; charset=utf-8', head + '<body><div id="page"><p>Ohne Hilfe</p></div>' + POPUP + '<script src="/core.js"></script></body></html>'];
// UPLOAD-DIALOG-001 (owner 2026-11-17): the kernel upload's `cell` shape runs its queue in a window.
// The form is the markup `partials/upload` writes for that shape; the endpoint answers each file
// after a pause (so a run lasts long enough to close and reopen its window) with the per-file
// envelope and a `replace-html` of the page's list — as the Kreditorenjournal does.
FILES['/upload.js'] = ['application/javascript', readFileSync(join(ROOT, 'packages/kernel/shared/res/assets/js/upload.js'))];
FILES['/uploadpage.html'] = ['text/html; charset=utf-8', head + '<body><div class="be-shell-col--2" id="page">'
    + '<form class="z77-upload z77-upload--cell" method="post" enctype="multipart/form-data" action="/upload" data-upload="cell" data-upload-max="5242880" data-upload-conflict="error" data-upload-accept="application/pdf" data-upload-multiple="1">'
    + '<input type="hidden" name="csrf_token" value="x">'
    + '<input class="z77-upload__input" id="z77-upload-t" type="file" name="file" multiple accept="application/pdf" required>'
    + '<label class="be-btn be-btn--primary z77-upload__cell" for="z77-upload-t"><span class="z77-upload__arrow" aria-hidden="true">↑</span>'
    + '<span class="be-btn__label z77-upload__cell-label" data-upload-label>PDF hochladen</span><span class="z77-upload__cell-count" data-upload-running></span></label>'
    + '<ul class="z77-upload__list" data-upload-list hidden></ul>'
    + '<p class="z77-upload__summary" data-upload-summary hidden><span class="z77-upload__bar" aria-hidden="true"><span class="z77-upload__bar-fill" data-upload-bar></span></span><span class="z77-upload__count" data-upload-count></span></p>'
    + '<button class="be-btn be-btn--primary z77-upload__submit" type="submit" data-upload-submit>Hochladen</button></form>'
    + '<div id="journal">0 Rechnungen</div></div><script src="/core.js"></script><script src="/upload.js"></script></body></html>'];
// UPLOAD-IMAGE-001: the Drive's modal as `partials/upload` writes it (drop shape, the consumer's fields
// inside the form) — the folder select's option carries the image type's hint (`ImageHint::attribute()`).
FILES['/imagepage.html'] = ['text/html; charset=utf-8', head + '<body><div id="imgpage">'
    + '<form class="z77-upload z77-upload--drop" method="post" enctype="multipart/form-data" action="/imgupload" data-upload="drop" data-upload-max="52428800" data-upload-conflict="error" data-upload-multiple="1">'
    + '<input type="hidden" name="csrf_token" value="x">'
    + '<select name="folder_id" id="imgfolder"><option value="1">Ablage</option><option value="2" selected data-upload-image="{&quot;width&quot;:3300,&quot;opaque&quot;:true}">Kachel</option></select>'
    + '<label class="be-switch"><input type="checkbox" class="be-switch__input" name="adjust" value="1" id="imgadjust" data-upload-image-adjust>'
    + '<span class="be-switch__track"><span class="be-switch__thumb"></span></span><span class="be-switch__label">Bilder einzeln anpassen</span></label>'
    + '<input class="z77-upload__input" id="z77-upload-i" type="file" name="files[]" multiple required>'
    + '<label class="z77-upload__zone" for="z77-upload-i" data-upload-zone><span class="z77-upload__label">Dateien hierher ziehen</span></label>'
    + '<ul class="z77-upload__list" data-upload-list hidden></ul>'
    + '<p class="z77-upload__summary" data-upload-summary hidden><span class="z77-upload__bar" aria-hidden="true"><span class="z77-upload__bar-fill" data-upload-bar></span></span><span class="z77-upload__count" data-upload-count></span></p>'
    + '<button class="be-btn be-btn--primary z77-upload__submit" type="submit" data-upload-submit>Hochladen</button></form>'
    + '</div><script src="/core.js"></script><script src="/upload.js"></script></body></html>'];
const imgReceived = [];
// PENDING-001: answers that take their time, so the pending state can be seen.
const pendHits = { open: 0, post: 0 };
const PEND_REGION = (sorted) => '<div data-fetch-region="list" id="reg"><a id="sortlink" data-fetch-region-link href="/pend.html?sort=a">Name</a><p id="sorted">' + sorted + '</p></div>';
FILES['/pend.html'] = ['text/html; charset=utf-8', head + '<body><div id="messages"></div><div id="page">'
    + '<button type="button" class="be-btn be-btn--ghost" id="pendopen" data-window-open="/pendwin.html">Öffnen</button>'
    + PEND_REGION('-')
    + '<form id="fpost" data-fetch-post="/pendpost"><input name="x" value="1"><button type="submit" class="be-btn be-btn--primary" id="fpostsub">Speichern</button></form>'
    + '<form id="fdrop" data-fetch-post="/penddrop"><button type="submit" class="be-btn be-btn--primary" id="fdropsub">Senden</button></form>'
    + '<form id="fnav" method="post" action="/pendnav"><input name="y" value="2"><button type="submit" class="be-btn be-btn--confirm" id="fnavsub">Buchen</button></form>'
    + '<a id="dl" href="/pendfile" data-no-pending>Download</a> <a id="dl2" href="/pendfile" download>Datei</a></div>'
    + '<script>addEventListener("pageshow", function (e) { window.__persisted = e.persisted; });</script>'
    + '<script src="/core.js"></script></body></html>'];
function pendRoute(req, res, u) {
    const later = (ms, type, body) => setTimeout(() => { res.writeHead(200, { 'Content-Type': type }); res.end(body); }, ms);
    if (u.pathname === '/pend.html' && u.searchParams.get('sort')) { later(900, 'text/html; charset=utf-8', '<main>' + PEND_REGION(u.searchParams.get('sort')) + '</main>'); return true; }
    if (u.pathname === '/pendwin.html') { pendHits.open++; later(900, 'text/html; charset=utf-8', '<div data-window="pend" data-window-entity="pend:1" data-window-title="Warten"><p>Fenster</p></div>'); return true; }
    if (u.pathname === '/pendpost') { pendHits.post++; req.resume(); later(900, 'application/json', JSON.stringify({ status: 'success', flashes: [], messages: [] })); return true; }
    if (u.pathname === '/penddrop') { req.resume(); setTimeout(() => req.socket.destroy(), 400); return true; }
    if (u.pathname === '/pendnav') { req.resume(); later(1200, 'text/html; charset=utf-8', '<!DOCTYPE html><html><body><p id="landed">gebucht</p></body></html>'); return true; }
    if (u.pathname === '/pendfile') { res.writeHead(204); res.end(); return true; }   // no page follows, as with a download
    return false;
}
// 17: the popup stack. The window's button asks for a popup answer the way a controller sends it: HTML
// without data-window, its commands in the trailing envelope.
let stackRegionLoads = 0;
const STACK_UPLOAD = (id) => '<form id="' + id + '" class="z77-upload z77-upload--drop" method="post" enctype="multipart/form-data" action="/upload" data-upload="drop" data-upload-max="5242880" data-upload-conflict="error">'
    + '<input class="z77-upload__input" id="' + id + '-i" type="file" name="file" required><label class="z77-upload__zone" for="' + id + '-i" data-upload-zone><span class="z77-upload__label">Datei</span></label>'
    + '<ul class="z77-upload__list" data-upload-list hidden></ul><p class="z77-upload__summary" data-upload-summary hidden><span data-upload-bar></span><span data-upload-count></span></p><button type="submit" data-upload-submit>Hochladen</button></form>';
const STACK_FORM = '<form id="sform" data-dirty="clean"><div data-z77-field-wrapper><input id="stitle" name="title" value="Muster"></div><button type="submit" data-dirty-submit>Speichern</button>'
    + '<button type="button" id="sopener" data-window-open="/stackwin.html">Auswählen …</button></form>' + STACK_UPLOAD('supload');
const STACK_PAGE_HELP = '<template data-help data-help-title="Hilfe: Seite"><p>Die Seite.</p></template>';
const stackPage = (help) => ['text/html; charset=utf-8', head + '<body><div id="page"><p>Inhalte</p><button type="button" id="spageopener" data-window-open="/win.html">Fenster</button></div><main>' + help
    + '<button type="button" id="strigger" data-fetch-get="/stackform.html" data-popup-refresh="sreg">Bearbeiten</button>'
    + '<div data-fetch-region="sreg" data-fetch-region-src="/stackregion.html"><p>Liste</p></div></main>'
    + POPUP + '<script src="/core.js"></script><script src="/upload.js"></script></body></html>'];
FILES['/stack.html'] = stackPage(STACK_PAGE_HELP);
FILES['/stacknohelp.html'] = stackPage('');
FILES['/stackform.html'] = ['text/html; charset=utf-8', STACK_FORM];
FILES['/stackregion.html'] = () => { stackRegionLoads++; return ['text/html; charset=utf-8', '<div data-fetch-region="sreg" data-fetch-region-src="/stackregion.html"><p>Liste neu</p></div>']; };
FILES['/stackwin.html'] = ['text/html; charset=utf-8', '<div data-window="pick" data-window-entity="pick:9" data-window-title="Bild wählen"><input id="sinwin" name="q"><button type="button" id="sask" data-fetch-get="/stackadjust.html">Übernehmen</button></div>'];
FILES['/stackadjust.html'] = ['text/html; charset=utf-8', '<form id="aform" data-dirty="clean"><div data-z77-field-wrapper><input id="crop" name="title" value="1"></div><button type="submit" data-dirty-submit>Speichern</button>'
    + '<button type="button" id="aopener" data-window-open="/stackwin2.html">Weiter …</button><button type="button" id="aapply" data-fetch-get="/stackclose">Übernehmen</button></form>' + STACK_UPLOAD('aupload')
    + '<script type="application/json" data-z77-envelope>' + JSON.stringify({ commands: [
        { action: 'load-script', src: '/assets/stack/js/stack.js', init: 'stack', scope: '[data-z77-popup-body]' }, { action: 'bind-upload', selector: '[data-z77-popup-body]' }] }) + '</script>'];
FILES['/stackwin2.html'] = ['text/html; charset=utf-8', '<div data-window="pick2" data-window-entity="pick2:9" data-window-title="Zweites Fenster"><button type="button" id="sask2" data-fetch-get="/stackthird.html">Fragen</button></div>'];
FILES['/stackthird.html'] = ['text/html; charset=utf-8', '<form><input id="third" name="third"></form>'];
FILES['/stackclose'] = ['application/json', JSON.stringify({ status: 'success', flashes: [], messages: [], commands: [{ action: 'close-modal' }] })];
FILES['/assets/stack/js/stack.js'] = ['application/javascript', '_Z77.scriptInit = _Z77.scriptInit || {}; _Z77.scriptInit.stack = function (scope) { window.__scope = scope; };'];
// 18: the DMS scripts and templates. `dms` is the server's side: what the next answers are, and what came in.
const DMS_JS = 'packages/module-dms/res/assets/js/documents/';
for (const name of ['image-adjust', 'media-pick', 'media-field', 'video-assign', 'chunk-upload']) {
    FILES['/assets/dms/js/documents/' + name + '.js'] = ['application/javascript', readFileSync(join(ROOT, DMS_JS + name + '.js'))];
}
FILES['/dms/pic.svg'] = ['image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg" width="1100" height="1600"><rect width="1100" height="1600" fill="#777"/></svg>'];
FILES['/dms/grid'] = (u) => ['text/html; charset=utf-8', '<div class="dms-pick__list" data-fetch-region="' + u.searchParams.get('region') + '" data-fetch-region-src="/dms/grid?region=' + u.searchParams.get('region') + '" data-dms-pick-grid><p>Einträge neu</p></div>'];
const dms = { id: 100, stored: 0, there: 0, copies: 0, applyNext: [], windowFails: false, wait: {}, log: [] };
function dmsTpl(input) {
    const run = spawnSync('php', [join(ROOT, 'tests/support/dms-dialogs.php')], { input: JSON.stringify(input), encoding: 'utf8' });
    if (run.status !== 0) throw new Error('dms-dialogs.php: ' + (run.error || run.stderr || run.stdout));
    return run.stdout;
}
const dmsHtml = (html, commands) => html + '<script type="application/json" data-z77-envelope>' + JSON.stringify({ commands }) + '</script>';
const dmsLoad = (name, more = {}) => ({ action: 'load-script', src: '/assets/dms/js/documents/' + name + '.js', ...more });
const dmsBehind = (target, id, video) => {
    const region = 'dms-pick-' + target + '-list';
    return [{ action: 'refresh-region', name: region }, ...(video ? [] : [{ action: 'dms-adjust-close', id }]), { action: 'dms-adjusted', region, id, ...(video ? { video: true } : {}) }];
};
/* The answer of a choice. */
const dmsChosen = (target, id, origin) => {
    const f = '#' + target;
    return [{ action: 'close-modal' }, { action: 'set-value', target: f + ' [data-media-field-input]', value: String(id), origin },
        { action: 'replace-html', target: f + ' [data-media-field-thumb]', html: '<span class="dms-media-field__thumb is-doc" data-media-field-thumb>Nr. ' + id + '</span>', origin }, { action: 'focus', target: f + ' [data-media-field-pick]', origin }];
};
function dmsRoute(req, res, u) {
    const action = u.pathname.replace('/backend/documents/drive/', ''), q = u.searchParams;
    const target = q.get('target') || '';
    const out = (type, body) => { res.writeHead(200, { 'Content-Type': type }); res.end(body); };
    const html = (body) => out('text/html; charset=utf-8', body);
    const json = (body) => out('application/json', JSON.stringify({ status: 'success', flashes: [], messages: [], ...body }));
    const parts = [];
    req.on('data', (c) => parts.push(c));
    req.on('end', async () => {
        dms.log.push(action);
        if (dms.wait[action]) await sleep(dms.wait[action]);   // an answer that takes its time
        const raw = Buffer.concat(parts).toString('latin1');
        const field = (name) => { const m = new RegExp('name="' + name + '"\\r\\n\\r\\n([^\\r]*)').exec(raw); return m ? m[1] : null; };
        const body = raw[0] === '{' ? JSON.parse(raw) : {};
        if (action === 'pick' && req.method === 'GET') {
            html(dmsHtml(dmsTpl({ tpl: 'pick', target, origin: q.get('_origin') || '', drive: q.get('view') === 'drive', each: q.get('adjust_each') === '1' }), [...['image-adjust', 'media-pick', 'chunk-upload', 'video-assign'].map((n) => dmsLoad(n)), { action: 'bind-upload', selector: '#dms-pick-' + target }]));
        } else if (action === 'pick') {
            json({ commands: dmsChosen(field('target'), field('doc'), field('_origin')) });
        } else if (action === 'pick-upload') {
            const id = ++dms.id, region = 'dms-pick-' + field('target') + '-list', adjust = field('adjust_each') === '1';
            json({ commands: [{ action: 'dms-pick-fresh', region, id, adjust }, ...(adjust ? [{ action: 'dms-adjust', id, url: '/backend/documents/drive/adjust?region=' + region }] : [])] });
        } else if (action === 'pick-copy') {
            const source = Number(field('doc')), region = 'dms-pick-' + field('target') + '-list', url = '/backend/documents/drive/adjust?region=' + region;
            if (field('adjust_each') !== '1') json({ commands: dmsChosen(field('target'), dms.there || (dms.copies++, ++dms.id), field('_origin')) });
            else if (dms.there) json({ commands: [{ action: 'refresh-region', name: region }, { action: 'dms-pick-fresh', region, id: dms.there, adjust: true }, { action: 'dms-adjust', id: dms.there, url, known: true }] });
            else json({ commands: [{ action: 'dms-pick-fresh', region, id: source, adjust: true, take: true }, { action: 'dms-adjust', id: source, url: url + '&take=1' }] });
        } else if (action === 'adjust') {
            html(dmsHtml(dmsTpl({ tpl: 'adjust', ids: q.get('ids').split(','), pos: Number(q.get('pos') || 0), region: q.get('region'), known: q.get('known') || '', take: q.get('take') === '1' }), [dmsLoad('image-adjust', { init: 'dms-image-adjust', scope: '[data-z77-popup-body]' })]));
        } else if (action === 'adjust-preview') {
            json({ data: { original: { url: '/dms/pic.svg', bytes: 900000, cropped: true }, ours: { url: '/dms/pic.svg', bytes: 90000, w: 1100, h: 1600 } } });
        } else if (action === 'adjust-apply') {
            const ids = body.ids.split(','), next = ids.indexOf(String(body.id)) + 1;
            if (q.get('take') === '1') {   // only now the copy is stored
                const region = body.region, id = ++dms.id;
                dms.copies++;
                json({ commands: [{ action: 'refresh-region', name: region }, { action: 'dms-adjust-close', id: Number(body.id) }, { action: 'dms-adjusted', region, id, take: Number(body.id) }] });
            } else if (next < ids.length) json({ commands: [{ action: 'dms-adjust-next', id: body.id, url: '/backend/documents/drive/adjust?ids=' + body.ids + (body.region ? '&region=' + body.region : '') + '&pos=' + next }] });
            else if (!body.region) json({ commands: [{ action: 'close-modal' }] });   // the Drive: its panes follow, the dialog closes
            else json({ commands: dmsBehind(body.region.replace(/^dms-pick-(.*)-list$/, '$1'), Number(body.id)) });
        } else if (action === 'pick-chunk-begin') {
            out('application/json', JSON.stringify({ ok: true, uploadId: (++dms.id).toString(16).padStart(32, '0'), chunkBytes: 1048576 }));
        } else if (action === 'pick-chunk-append') {
            out('application/json', JSON.stringify({ ok: true }));
        } else if (action === 'pick-chunk-stage') {
            const url = '/backend/documents/drive/pick-video?target=' + target + '&slot=21' + (dms.stored ? '&value=' + dms.stored : '');
            json({ ok: true, commands: [{ action: 'dms-video', id: field('upload_id'), url, always: true, region: 'dms-pick-' + target + '-list' }, ...(q.get('in_window') ? [] : [{ action: 'dms-pick-fresh', region: 'dms-pick-' + target + '-list', video: true }])] });
        } else if (action === 'pick-video') {
            const input = { tpl: q.get('part') ? 'video-parts' : 'video', target, uploads: (q.get('uploads') || '').split(',').filter(Boolean), ...(q.get('value') ? { doc: Number(q.get('value')), url: '/dms/film.webm' } : {}) };
            if (dms.windowFails) json({ status: 'error' });
            else if (q.get('part')) json({ commands: JSON.parse(dmsTpl(input)) });
            else html(dmsHtml(dmsTpl(input), [dmsLoad('chunk-upload', { scope: '[data-z77-popup-body]' }), dmsLoad('image-adjust', { scope: '[data-z77-popup-body]' }), dmsLoad('video-assign', { init: 'dms-video-assign', scope: '[data-z77-popup-body]' }), { action: 'bind-upload', selector: '[data-z77-popup-body]' }]));
        } else if (action === 'pick-video-apply') {
            const next = dms.applyNext.shift();
            if (next) json({ status: next, data: { message: 'Der Name ist vergeben.' } });
            else { const id = dms.stored || ++dms.id; json({ data: { id, seenAt: 't' }, commands: body.frames > 0 ? [] : (target ? dmsBehind(target, id, true) : [{ action: 'close-modal' }]) }); }
        } else if (action === 'pick-video-frame') {
            json({ data: { seenAt: 'u' }, commands: field('last') === '1' ? dmsBehind(target, dms.stored, true) : [] });
        } else {
            json({});
        }
    });
}
let uploads = 0;
const server = createServer((req, res) => {
    if (req.url.startsWith('/backend/documents/drive/')) { dmsRoute(req, res, new URL(req.url, 'http://local')); return; }
    if (req.url.startsWith('/pend') && pendRoute(req, res, new URL(req.url, 'http://local'))) return;
    if (req.url === '/imgupload' && req.method === 'POST') {
        const parts = [];
        req.on('data', (c) => parts.push(c));
        req.on('end', () => {
            const name = /filename="([^"]*)"/.exec(Buffer.concat(parts).toString('latin1'));
            imgReceived.push(name ? name[1] : '?');
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ status: 'ok' }));
        });
        return;
    }
    if (req.url === '/upload' && req.method === 'POST') {
        req.resume();
        req.on('end', () => setTimeout(() => {
            const n = ++uploads;
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ status: 'ok', data: { message: 'im Journal (Nr. ' + n + ')' },
                commands: [{ action: 'replace-html', target: '#journal', html: '<div id="journal">' + n + ' Rechnungen</div>' }] }));
        }, 900));
        return;
    }
    const entry = FILES[req.url.split('?')[0]];
    const hit = typeof entry === 'function' ? entry(new URL(req.url, 'http://local')) : entry;
    if (!hit) { res.writeHead(404); res.end(); return; }
    res.writeHead(200, { 'Content-Type': hit[0] });
    res.end(hit[1]);
});
await new Promise((r) => server.listen(0, '127.0.0.1', r));
const BASE = 'http://127.0.0.1:' + server.address().port;

const profile = mkdtempSync(join(tmpdir(), 'z77-win-browser-'));
const debugPort = 9300 + Math.floor(Math.random() * 500);
const browser = spawn(BROWSER, ['--headless=new', '--disable-gpu', '--window-size=1280,900', '--remote-debugging-port=' + debugPort,
    '--user-data-dir=' + profile, '--no-first-run', '--disable-smooth-scrolling', 'about:blank'], { stdio: 'ignore' });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

let ws;
let seq = 0;
const pending = new Map();
function send(method, params = {}) {
    return new Promise((resolve) => { const i = ++seq; pending.set(i, resolve); ws.send(JSON.stringify({ id: i, method, params })); });
}
/* Section 19 works inside the page editor's iframe: then every expression and click means the frame. */
const FRAME = `document.querySelector('.z77-ce-iframe')`;
let inFrame = false;
async function ev(expr, top = !inFrame) {
    if (!top) expr = `(${FRAME} ? ${FRAME}.contentWindow.eval(${JSON.stringify(expr)}) : null)`;
    const r = await send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true });
    return r.exceptionDetails ? 'EXC ' + JSON.stringify(r.exceptionDetails.exception && r.exceptionDetails.exception.description) : r.result.value;
}
async function click(sel) {
    const p = await ev(`(function(){var e=document.querySelector(${JSON.stringify(sel)}); if(!e) return null; var r=e.getBoundingClientRect(); return [r.left+r.width/2, r.top+r.height/2];})()`);
    if (!p) return false;
    if (inFrame) {
        const at = await ev(`(function(){var r=${FRAME}.getBoundingClientRect(); return [r.left, r.top];})()`, true);
        p[0] += at[0];
        p[1] += at[1];
    }
    for (const type of ['mousePressed', 'mouseReleased']) {
        await send('Input.dispatchMouseEvent', { type, x: p[0], y: p[1], button: 'left', clickCount: 1 });
    }
    return true;
}
async function esc() {
    for (const type of ['rawKeyDown', 'keyUp']) {
        await send('Input.dispatchKeyEvent', { type, key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27, nativeVirtualKeyCode: 27 });
    }
}
async function f1() {
    for (const type of ['rawKeyDown', 'keyUp']) {
        await send('Input.dispatchKeyEvent', { type, key: 'F1', code: 'F1', windowsVirtualKeyCode: 112, nativeVirtualKeyCode: 112 });
    }
}
/* A trusted mouse wheel at a point (or the centre of an element), then a moment for the scroll. */
async function wheel(at, deltaY) {
    const p = typeof at === 'string'
        ? await ev(`(function(){var e=document.querySelector(${JSON.stringify(at)}); if(!e) return null; var r=e.getBoundingClientRect(); return [r.left+r.width/2, r.top+Math.min(r.height/2, 40)];})()`)
        : at;
    if (!p) return false;
    await send('Input.dispatchMouseEvent', { type: 'mouseWheel', x: p[0], y: p[1], deltaX: 0, deltaY });
    await sleep(250);
    return true;
}
async function until(expr, ms = 3000) {
    const end = Date.now() + ms;
    while (Date.now() < end) { if (await ev(expr)) return true; await sleep(50); }
    return false;
}

let pass = 0;
let fail = 0;
function check(label, ok, got) {
    if (ok) { pass++; console.log('  ok   ' + label); return; }
    fail++;
    console.log('  FAIL ' + label + (got !== undefined ? '\n       got: ' + JSON.stringify(got) : ''));
}
const WINDOWS = `document.querySelectorAll('[data-z77-window]').length`;
const ACTIVE = `document.activeElement && document.activeElement.id`;

try {
    let target = null;
    for (let i = 0; i < 100 && !target; i++) {
        try {
            const list = await (await fetch(`http://127.0.0.1:${debugPort}/json/list`)).json();
            target = list.find((t) => t.type === 'page');
        } catch { /* not up yet */ }
        if (!target) await sleep(100);
    }
    if (!target) throw new Error('the browser did not answer on its debugging port');
    ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((r) => ws.addEventListener('open', r));
    ws.addEventListener('message', (m) => {
        const d = JSON.parse(m.data);
        if (d.id && pending.has(d.id)) { pending.get(d.id)(d.result || d); pending.delete(d.id); }
    });
    await send('Page.enable');
    await send('Runtime.enable');

    console.log('1 a window over the shared popup (a modal <dialog>)');
    await send('Page.navigate', { url: BASE + '/shell.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.windows)`);
    await ev(`_Z77.core.popup.show('<form><input id="inpopup" name="title"><button type="button" id="opener" data-window-open="/win.html">Auswählen</button></form>', '/x')`);
    await click('#opener');
    check('the window opens inside the dialog', await until(`!!document.querySelector('dialog[open] [data-z77-window]')`));
    check('a hit test lands in the window, not on the dialog', await ev(`(function(){var w=document.querySelector('.z77-window'),r=w.getBoundingClientRect(),h=document.elementFromPoint(r.left+r.width/2,r.top+15);return !!h&&w.contains(h);})()`));
    await click('#inwin');
    check('a real click focuses a field in the window', await until(`${ACTIVE} === 'inwin'`), await ev(ACTIVE));
    check('the popup\'s content is inert behind it', await ev(`document.querySelector('.be-modal__inner').inert`));
    await esc();
    check('Esc closes the window …', await until(`${WINDOWS} === 0`), await ev(WINDOWS));
    check('… not the popup, which is live again', await ev(`document.querySelector('dialog').open && !document.querySelector('.be-modal__inner').inert`));
    await click('#inpopup');
    check('a field in the popup takes the focus again', await until(`${ACTIVE} === 'inpopup'`));
    await click('#opener');
    await until(`${WINDOWS} === 1`);
    await click('.z77-window__close');
    check('× closes the window, the popup stays', await until(`${WINDOWS} === 0`) && await ev(`document.querySelector('dialog').open`));
    await click('#opener');
    await until(`${WINDOWS} === 1`);
    await esc();
    await until(`${WINDOWS} === 0`);
    await esc();
    check('a second Esc (no window left) closes the popup', await until(`!document.querySelector('dialog').open`));
    await ev(`_Z77.core.popup.show('<form><button type="button" id="opener" data-window-open="/win.html">Auswählen</button></form>', '/x')`);
    await click('#opener');
    await until(`${WINDOWS} === 1`);
    await ev(`_Z77.core.popup.close()`);
    check('closing the popup takes its window along', await until(`${WINDOWS} === 0`), await ev(WINDOWS));
    check('… nothing stays inert', await ev(`document.querySelectorAll('[inert]').length`) === 0, await ev(`document.querySelectorAll('[inert]').length`));

    console.log('2 a window over a page');
    await click('#pageopener');
    check('the window opens in <body>', await until(`!!document.querySelector('body > [data-z77-windows] > [data-z77-window]')`));
    check('the page is inert', await ev(`document.getElementById('page').inert`));
    await esc();
    check('Esc closes it, the page is live', await until(`${WINDOWS} === 0 && !document.getElementById('page').inert`));

    console.log('3 a window over the bare page (the slot editor\'s iframe page)');
    await send('Page.navigate', { url: BASE + '/bare.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.windows)`);
    await click('#opener');
    check('the window opens', await until(`${WINDOWS} === 1`));
    await click('#inwin');
    check('a real click focuses a field in the window', await until(`${ACTIVE} === 'inwin'`));
    check('<main> is inert behind it', await ev(`document.querySelector('main').inert`));
    await esc();
    check('Esc closes it, <main> is live', await until(`${WINDOWS} === 0 && !document.querySelector('main').inert`));

    // WIN-003 (owner 2026-11-12, the order window over the order list): the wheel moved the page
    // behind and the window with it. A window stands fixed in the viewport, its content scrolls
    // inside, the page behind stays where it is while a window is open — and scrolls again after.
    console.log('4 a window over a long page stays put — the page behind does not scroll (WIN-003)');
    const PAGE_Y = `Math.round(window.scrollY)`;
    const WIN_TOP = (sel = '.z77-window') => `Math.round(document.querySelector(${JSON.stringify(sel)}).getBoundingClientRect().top)`;
    await send('Page.navigate', { url: BASE + '/scroll.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.windows)`);
    await click('#pageopener');
    await until(`${WINDOWS} === 1`);
    const top0 = await ev(WIN_TOP());
    for (let i = 0; i < 4; i++) await wheel('.z77-window__body', 1500);
    check('the wheel over the window scrolls its own content …', await ev(`document.querySelector('.z77-window__body').scrollTop`) > 0);
    check('… to its end and no further: the page behind stays, the window stays', await ev(PAGE_Y) === 0 && await ev(WIN_TOP()) === top0
        && await ev(`document.querySelector('[data-z77-windows]').scrollTop`) === 0, [await ev(PAGE_Y), await ev(WIN_TOP()), top0]);
    await wheel('.z77-window__head', 1500);
    check('the wheel over the title bar moves nothing', await ev(PAGE_Y) === 0 && await ev(WIN_TOP()) === top0, [await ev(PAGE_Y), await ev(WIN_TOP())]);
    await wheel([12, 450], 1500);
    check('the wheel over the backdrop moves nothing (scroll lock)', await ev(PAGE_Y) === 0 && await ev(WIN_TOP()) === top0, [await ev(PAGE_Y), await ev(WIN_TOP())]);
    await ev(`document.querySelector('.z77-window__body').scrollTop = 0`);
    await click('#childopener');
    check('a window opened from it lies over its parent', await until(`!!document.querySelector('[data-z77-window-parent]')`)
        && await ev(`(function(){var w=document.querySelector('[data-z77-window-parent]'),r=w.getBoundingClientRect(),h=document.elementFromPoint(r.left+r.width/2,r.top+r.height/2);return !!h&&w.contains(h);})()`));
    await wheel('[data-z77-window-parent]', 1500);
    check('the wheel over the child moves neither the page nor the parent', await ev(PAGE_Y) === 0 && await ev(WIN_TOP('[data-z77-window]:not([data-z77-window-parent])')) === top0);
    await esc();
    await until(`${WINDOWS} === 1`);
    await click('.z77-window__full');
    check('full screen covers the viewport', await until(`document.querySelector('.z77-window').classList.contains('is-full')`)
        && await ev(`(function(){var r=document.querySelector('.z77-window').getBoundingClientRect();return r.top===0&&Math.round(r.height)===innerHeight;})()`));
    for (let i = 0; i < 4; i++) await wheel('.z77-window__body', 1500);
    check('… and the wheel in it leaves the page where it was', await ev(PAGE_Y) === 0 && await ev(WIN_TOP()) === 0, [await ev(PAGE_Y), await ev(WIN_TOP())]);
    await click('.z77-window__full');
    await esc();
    await until(`${WINDOWS} === 0`);
    await wheel([640, 450], 600);
    check('the last window closed: the page scrolls again', await ev(PAGE_Y) > 0, await ev(PAGE_Y));
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 1, mobile: false });
    await ev(`window.scrollTo(0, 0)`);
    await click('#pageopener');
    await until(`${WINDOWS} === 1`);
    check('phone: the window covers the viewport', await ev(`(function(){var r=document.querySelector('.z77-window').getBoundingClientRect();return Math.round(r.top)===0&&Math.round(r.height)===innerHeight;})()`),
        await ev(`JSON.stringify(document.querySelector('.z77-window').getBoundingClientRect())`));
    for (let i = 0; i < 4; i++) await wheel('.z77-window__body', 1500);
    check('phone: the wheel scrolls the window\'s content, not the page', await ev(PAGE_Y) === 0 && await ev(WIN_TOP()) === 0
        && await ev(`document.querySelector('.z77-window__body').scrollTop`) > 0, [await ev(PAGE_Y), await ev(WIN_TOP())]);
    await esc();
    await until(`${WINDOWS} === 0`);
    await send('Emulation.clearDeviceMetricsOverride');

    // DARK-NATIVE-001 (owner 2026-11-12): the status select's option list was white on white in
    // the dark theme. What the browser draws (option list, date picker) follows `color-scheme`.
    console.log('5 native controls follow the theme (DARK-NATIVE-001)');
    await send('Page.navigate', { url: BASE + '/theme.html' });
    await until(`document.readyState === 'complete'`);
    const SCHEME = (sel) => `getComputedStyle(document.querySelector(${JSON.stringify(sel)})).colorScheme`;
    check('dark theme: the status select and a date input are drawn dark', await ev(SCHEME('#status')) === 'dark' && await ev(SCHEME('#date')) === 'dark',
        [await ev(SCHEME('#status')), await ev(SCHEME('#date'))]);
    await ev(`document.documentElement.setAttribute('data-be-theme', 'light')`);
    check('the theme switch to light: drawn light', await ev(SCHEME('#status')) === 'light' && await ev(SCHEME('#date')) === 'light');

    console.log('6 a GET form inside a window re-renders that window ([data-window-form], E16)');
    await send('Page.navigate', { url: BASE + '/postpage.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.windows)`);
    await click('#postopener');
    const SHOWN = `(document.getElementById('shown')||{}).textContent`;
    check('the window opens with the proposed date', await until(`${SHOWN} === '2026-11-12|a'`), await ev(SHOWN));
    await ev(`document.getElementById('cutoff').value = '2026-10-31'`);
    await click('#show');
    check('«Anzeigen» re-renders the window in place: the new date, still one window, the page not left',
        await until(`${SHOWN} === '2026-10-31|a'`) && await ev(WINDOWS) === 1 && await ev(`location.pathname`) === '/postpage.html', [await ev(SHOWN), await ev(WINDOWS), await ev(`location.pathname`)]);
    await ev(`(function(){var s=document.getElementById('sel'); s.value='b'; s.dispatchEvent(new Event('change',{bubbles:true}));})()`);
    check('a choice re-renders at once (the date kept)', await until(`${SHOWN} === '2026-10-31|b'`), await ev(SHOWN));
    await ev(`(function(){var d=document.getElementById('cutoff'); d.focus(); d.value='2026-09-30'; d.dispatchEvent(new Event('change',{bubbles:true}));})()`);
    await sleep(400);
    const typing = await ev(SHOWN);
    await ev(`document.getElementById('cutoff').blur()`);
    check('a date changed while it has the focus waits; leaving the field re-renders', typing === '2026-10-31|b' && await until(`${SHOWN} === '2026-09-30|b'`), [typing, await ev(SHOWN)]);
    await esc();
    await until(`${WINDOWS} === 0`);

    console.log('7 «Hilfe ergänzen»: the pencil, the edit window above the help, the swap (HELP-004)');
    await send('Page.navigate', { url: BASE + '/helppage.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.help) && !document.getElementById('helptrigger').hidden`);
    await click('#helptrigger');
    const HEAD = `Array.prototype.map.call(document.querySelector('.z77-help__head').children, function (c) { return c.className; }).join(' ')`;
    check('the help opens; its head: title, ✎, ⤢, ×', await until(`!!document.querySelector('[data-z77-help]')`)
        && await ev(HEAD) === 'z77-help__title z77-help__edit z77-help__full z77-help__close', await ev(HEAD));
    check('… the pencil opens the edit address as a window, labelled', await ev(`document.querySelector('[data-help-edit-open]').getAttribute('data-window-open')`) === '/helpedit.html?topic=t1'
        && await ev(`document.querySelector('[data-help-edit-open]').getAttribute('aria-label')`) === 'Hilfe ergänzen');
    await ev(`_Z77.core.help.open(document.getElementById('other'))`);
    check('a help without data-help-edit: no pencil', await ev(`document.querySelectorAll('[data-help-edit-open]').length`) === 0, await ev(HEAD));
    await ev(`_Z77.core.help.open(document.getElementById('foreign'))`);
    check('an edit address that is not a same-origin path: no pencil', await ev(`document.querySelectorAll('[data-help-edit-open]').length`) === 0);
    await click('#helptrigger');
    await click('[data-help-full]');
    check('the help in full screen', await until(`document.querySelector('[data-z77-help]').classList.contains('is-full')`));
    await click('[data-help-edit-open]');
    const HIT = (sel) => `(function(){var e=document.querySelector(${JSON.stringify(sel)}); if(!e) return false; var r=e.getBoundingClientRect(), h=document.elementFromPoint(r.left+r.width/2, r.top+r.height/2); return !!h && e.contains(h);})()`;
    check('a real click on ✎ opens the edit window — above the full-screen help (its × is hit)', await until(`${WINDOWS} === 1`) && await until(HIT('.z77-window__close')));
    await click('.z77-window__close');
    check('× closes it, the help stays', await until(`${WINDOWS} === 0`) && await ev(`!!document.querySelector('[data-z77-help]')`));
    await click('[data-help-full]');
    await click('[data-help-edit-open]');
    check('docked help: the edit window stands above it too (× and the textarea are hit)', await until(`${WINDOWS} === 1`)
        && await until(HIT('.z77-window__close')) && await ev(HIT('#addtext')));
    await click('#addtext');
    check('a real click focuses the textarea', await until(`${ACTIVE} === 'addtext'`), await ev(ACTIVE));
    await click('#addsave');
    const ADD = `(document.querySelector('.z77-help__body [data-help-addition] p')||{}).textContent`;
    check('«Speichern»: the window closes, the help shows the new addition as TEXT (heading, two paragraphs, a line break as <br>)',
        await until(`${WINDOWS} === 0`) && await until(`${ADD} === 'Hausregel <b>fett</b>Zweite Zeile'`)
        && await ev(`document.querySelectorAll('.z77-help__body [data-help-addition] b').length`) === 0
        && await ev(`document.querySelectorAll('.z77-help__body [data-help-addition] p').length`) === 2
        && await ev(`document.querySelectorAll('.z77-help__body [data-help-addition] p br').length`) === 1
        && await ev(`document.querySelector('.z77-help__body [data-help-addition] h4').textContent`) === 'Ergänzung', await ev(ADD));
    check('… the page\'s template of that topic carries it too (a reopened help shows it), the other help not',
        await ev(`!!document.querySelector('template[data-help-topic="t1"]').content.querySelector('[data-help-addition]')`)
        && await ev(`!document.getElementById('other').content.querySelector('[data-help-addition]')`));
    await ev(`_Z77.core.fetch.handleEnvelope({status:'success',flashes:[],messages:[],commands:[{action:'help-addition',topic:'t1',title:'Ergänzung',paragraphs:[]}]}, '/helpsave')`);
    check('no paragraphs: the addition is removed from the help and the template', await ev(`document.querySelectorAll('[data-help-addition]').length`) === 0
        && await ev(`!document.querySelector('template[data-help-topic="t1"]').content.querySelector('[data-help-addition]')`));
    await click('[data-help-close]');

    console.log('8 the upload\'s run in a window (UPLOAD-DIALOG-001, owner 2026-11-17)');
    let choosers = 0;
    ws.addEventListener('message', (m) => { if (JSON.parse(m.data).method === 'Page.fileChooserOpened') choosers++; });
    await send('Page.navigate', { url: BASE + '/uploadpage.html' });
    await until(`!!(window._Z77 && _Z77.upload && document.querySelector('form.is-scripted'))`);
    await send('Page.setInterceptFileChooserDialog', { enabled: true });
    const pdfs = Array.from({ length: 6 }, (_, i) => {
        const p = join(profile, 'rechnung-' + (i + 1) + '.pdf');
        writeFileSync(p, '%PDF-1.4\n% z77 test ' + i + '\n');
        return p;
    });
    const ROWS_IN_PAGE = `Array.prototype.filter.call(document.querySelectorAll('.z77-upload-row, .z77-upload__summary'), function (r) { return !r.closest('[data-z77-window]'); }).length`;
    const TITLE = `(document.querySelector('.z77-window__title')||{}).textContent`;
    const BADGE = `(function(){var b=document.querySelector('[data-upload-running]'); return getComputedStyle(b).display === 'none' ? '' : b.textContent;})()`;
    const LABEL_SHOWN = `getComputedStyle(document.querySelector('[data-upload-label]')).display !== 'none'`;
    check('bound: nothing of the queue in the page before a run', await ev(ROWS_IN_PAGE) === 0 && await ev(WINDOWS) === 0, await ev(ROWS_IN_PAGE));
    const doc = await send('DOM.getDocument', {});
    const input = await send('DOM.querySelector', { nodeId: doc.root.nodeId, selector: 'input[type=file]' });
    await send('DOM.setFileInputFiles', { nodeId: input.nodeId, files: pdfs });
    check('six PDFs chosen: ONE window opens with the six rows in it', await until(`${WINDOWS} === 1 && document.querySelectorAll('[data-z77-window] .z77-upload-row').length === 6`),
        [await ev(WINDOWS), await ev(`document.querySelectorAll('.z77-upload-row').length`)]);
    check('… «PDF hochladen · n von 6» in its title bar, the overall bar in its body, nothing in the page',
        /^PDF hochladen · \d von 6$/.test(await ev(TITLE)) && await ev(`!!document.querySelector('[data-z77-window] .z77-upload-queue > .z77-upload__summary')`)
        && await ev(ROWS_IN_PAGE) === 0, [await ev(TITLE), await ev(ROWS_IN_PAGE)]);
    check('… the window is the same one every record opens in (×, ⤢, the page inert behind it)',
        await ev(`!!document.querySelector('[data-z77-window] .z77-window__close') && !!document.querySelector('[data-z77-window] [data-window-full]') && document.getElementById('page').inert`));
    await esc();
    check('Esc closes it while the run lasts: no window, nothing of the run in the page, the page live again',
        await until(`${WINDOWS} === 0`) && await ev(ROWS_IN_PAGE) === 0 && await ev(`!document.getElementById('page').inert`), [await ev(WINDOWS), await ev(ROWS_IN_PAGE)]);
    check('… the button says the run goes on («n / 6») instead of its label', /^\d \/ 6$/.test(await ev(BADGE)) && !(await ev(LABEL_SHOWN)), await ev(BADGE));
    await click('.z77-upload__cell');
    check('a click on the button while the run lasts shows the window again — with its rows — and opens no file dialog',
        await until(`${WINDOWS} === 1 && document.querySelectorAll('[data-z77-window] .z77-upload-row').length === 6`) && choosers === 0,
        [await ev(WINDOWS), choosers]);
    check('the run finishes in the open window: «6 von 6», six rows done, the list behind refreshed, the window STAYS',
        await until(`(document.querySelector('.z77-window__title')||{}).textContent === 'PDF hochladen · 6 von 6'`, 8000)
        && await ev(`document.querySelectorAll('[data-z77-window] .z77-upload-row--done').length`) === 6
        && await until(`document.getElementById('journal').textContent === '6 Rechnungen'`) && await ev(WINDOWS) === 1,
        [await ev(TITLE), await ev(`document.getElementById('journal').textContent`)]);
    check('… the outcome stands at the file name as text', await ev(`document.querySelector('[data-z77-window] .z77-upload-row__status').textContent.indexOf('im Journal (Nr.') !== -1`));
    check('… the button shows its label again', await ev(LABEL_SHOWN) && await ev(BADGE) === '');
    await click('.z77-window__close');
    check('× closes it: the journal is visible, nothing of the run left in the page', await until(`${WINDOWS} === 0`) && await ev(ROWS_IN_PAGE) === 0);
    await click('.z77-upload__cell');
    check('after the run a click on the button opens the file dialog again', await until(`${WINDOWS} === 0`) && await (async () => { await sleep(300); return choosers === 1; })(), choosers);
    // The run's summary flash: the last file's `settle()` reaches `done()` through `finish()`
    // AND `pump()` — it must announce once (hand check 2026-12-12: the toast came twice).
    await ev(`(function(){window.__flashes=[];var f=_Z77.core.flash,o=f.show;f.show=function(t,x){window.__flashes.push(t+': '+x);return o.apply(this,arguments);};return true;})()`);
    await send('DOM.setFileInputFiles', { nodeId: input.nodeId, files: [pdfs[0]] });
    check('a new run starts its window empty: one row, «· n von 1»', await until(`${WINDOWS} === 1`)
        && await ev(`document.querySelectorAll('[data-z77-window] .z77-upload-row').length`) === 1 && /von 1$/.test(await ev(TITLE)), [await ev(TITLE)]);
    await until(`(document.querySelector('.z77-window__title')||{}).textContent === 'PDF hochladen · 1 von 1'`, 5000);
    await sleep(300);
    check('… its summary flash goes out ONCE, not once from finish() and again from pump()',
        await ev(`JSON.stringify(window.__flashes)`) === JSON.stringify(['success: Datei hochgeladen']), await ev(`JSON.stringify(window.__flashes)`));
    await esc();
    check('Esc closes the finished one', await until(`${WINDOWS} === 0`));

    console.log('9 the pending state of every request (PENDING-001, owner 2026-11-20)');
    const BAR = `document.documentElement.hasAttribute('data-z77-loading')`;
    const MARKED = (sel) => `(function(){var b=document.querySelector(${JSON.stringify(sel)}); return !!b && b.getAttribute('data-z77-pending') + '|' + !!b.querySelector('.z77-pending__spin') + '|' + (b.disabled === true || b.getAttribute('aria-disabled') === 'true');})()`;
    const FREE = (sel) => `(function(){var b=document.querySelector(${JSON.stringify(sel)}); return !!b && !b.hasAttribute('data-z77-pending') && !b.querySelector('.z77-pending__spin') && b.disabled !== true && !b.hasAttribute('aria-disabled');})()`;
    const REG = (prop) => `getComputedStyle(document.getElementById('reg')).${prop}`;
    await send('Page.navigate', { url: BASE + '/pend.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.pending && document.readyState === 'complete')`);
    await click('#pendopen');
    await sleep(80);
    check('a window opener: locked at once, a spinner beside its text («Öffnen» stays), no bar yet',
        await ev(MARKED('#pendopen')) === 'text|true|true' && await ev(`document.getElementById('pendopen').textContent`) === 'Öffnen' && !(await ev(BAR)),
        [await ev(MARKED('#pendopen')), await ev(BAR)]);
    await click('#pendopen');
    await sleep(400);
    check('… after 300 ms the bar at the top edge (html[data-z77-loading], body::after drawn)',
        await ev(BAR) && await ev(`getComputedStyle(document.body, '::after').position`) === 'fixed');
    check('… the window opens once (a second click sent nothing); opener released, the bar gone',
        await until(`${WINDOWS} === 1`) && pendHits.open === 1 && await until(FREE('#pendopen')) && await until(`!${BAR}`), [pendHits.open, await ev(FREE('#pendopen'))]);
    await esc();
    await until(`${WINDOWS} === 0`);

    await click('#sortlink');
    await sleep(80);
    check('a sort link of a fetch region: locked with a spinner; the region aria-busy and inert at once, NOT faded yet',
        await ev(MARKED('#sortlink')) === 'text|true|true' && await ev(`document.getElementById('reg').getAttribute('aria-busy')`) === 'true'
        && await ev(REG('pointerEvents')) === 'none' && await ev(REG('opacity')) === '1',
        [await ev(MARKED('#sortlink')), await ev(REG('opacity'))]);
    await sleep(600);
    check('… faded after 300 ms', Number(await ev(REG('opacity'))) < 1, await ev(REG('opacity')));
    check('… the answer swaps the region in: no aria-busy, the link free, the bar gone',
        await until(`document.getElementById('sorted').textContent === 'a'`) && await ev(`!document.getElementById('reg').hasAttribute('aria-busy')`)
        && await ev(FREE('#sortlink')) && await until(`!${BAR}`));

    await click('#fpostsub');
    await sleep(80);
    check('a fetch form: its submitter locked with a spinner, the form aria-busy',
        await ev(MARKED('#fpostsub')) === 'text|true|true' && await ev(`document.getElementById('fpost').getAttribute('aria-busy')`) === 'true');
    await click('#fpostsub');
    check('… a second click sends nothing; after the answer all is released',
        await until(`!document.getElementById('fpost').hasAttribute('aria-busy')`) && pendHits.post === 1 && await ev(FREE('#fpostsub')) && await until(`!${BAR}`), pendHits.post);

    await click('#fdropsub');
    check('a network failure: released, the message channel reports it',
        await until(`!document.getElementById('fdrop').hasAttribute('aria-busy')`) && await ev(FREE('#fdropsub')) && await until(`!${BAR}`)
        && await ev(`document.getElementById('messages').textContent.indexOf('Verbindungsfehler') !== -1`), await ev(`document.getElementById('messages').textContent`));

    await click('#dl');
    await click('#dl2');
    await sleep(450);
    check('a [data-no-pending] link and a `download` link: no pending state, no bar (no page follows them)',
        await ev(`!document.querySelector('[data-z77-pending]')`) && !(await ev(BAR)));

    await send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
    await click('#fpostsub');
    await sleep(80);
    check('prefers-reduced-motion: the spinner stands still', await ev(`getComputedStyle(document.querySelector('#fpostsub .z77-pending__spin')).animationName`) === 'none');
    await until(FREE('#fpostsub'));
    await send('Emulation.setEmulatedMedia', { features: [] });

    // While a POST navigation is pending, the DevTools protocol answers only after the new page
    // stands — so the old page writes down what it shows (sessionStorage survives the change).
    await ev(`sessionStorage.clear(); setTimeout(function () { sessionStorage.s80 = ${MARKED('#fnavsub')}; }, 80);`
        + ` setTimeout(function () { sessionStorage.s450 = String(${BAR}); }, 450); true`);
    await click('#fnavsub');
    const landed = await until(`!!document.getElementById('landed')`, 5000);
    check('a form the browser sends itself: its submitter locked with a spinner at once',
        await ev(`sessionStorage.s80`) === 'text|true|true', await ev(`sessionStorage.s80`));
    check('… the bar after 300 ms while the next page loads', await ev(`sessionStorage.s450`) === 'true', await ev(`sessionStorage.s450`));
    check('… the page change ends it', landed);
    await ev(`history.back()`);
    await until(`!!document.getElementById('fnavsub') && document.readyState === 'complete'`, 5000);
    await sleep(150);
    const persisted = await ev(`window.__persisted === true`);
    check('the way back (' + (persisted ? 'back-forward cache' : 'page loaded again') + '): the button free, no bar',
        await ev(FREE('#fnavsub')) && !(await ev(BAR)), await ev(MARKED('#fnavsub')));

    console.log('10 the help over the shared popup (ui-patterns U2, owner 2026-12-07)');
    const HELP_IN_DIALOG = `!!document.querySelector('dialog[open] > [data-z77-help]')`;
    const HELP_TITLE = `(document.querySelector('.z77-help__title')||{}).textContent`;
    const Q_HIDDEN = `document.querySelector('[data-popup-help]').hidden`;
    const HIT_IN = (sel) => `(function(){var e=document.querySelector(${JSON.stringify(sel)}); if(!e) return false; var r=e.getBoundingClientRect(), h=document.elementFromPoint(r.left+r.width/2, r.top+Math.min(r.height/2, 60)); return !!h && e.contains(h);})()`;
    const MARKED_SEC = (key) => `document.querySelector('.z77-help__body [data-help-field="${key}"]').classList.contains('is-help-hit')`;
    const FORM = '<form><div class="be-form__grid"><div class="be-form__field"><label for="name">Name</label><input id="name" name="name"></div>'
        + '<div class="be-form__field"><label for="consent">Einwilligung (woher)</label><input id="consent" name="consent"></div></div></form>';
    await send('Page.navigate', { url: BASE + '/helppopup.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.help && document.readyState === 'complete')`);
    await ev(`_Z77.core.popup.show(${JSON.stringify(FORM)}, '/x')`);
    check('a popup with fields on a page with help: the «?» shows in its corner', await ev(Q_HIDDEN) === false);
    await click('#consent');
    await f1();
    check('F1 in a popup field puts the help INSIDE the open dialog (above it, not under its backdrop)', await until(HELP_IN_DIALOG));
    check('… a hit test lands in the help', await ev(HIT_IN('.z77-help__body')));
    check('… at the field\'s section, marked', await until(MARKED_SEC('consent')));
    check('… the dialog moves beside the docked help: its × and «?» are still hit', await ev(HIT_IN('.be-modal__close')) && await ev(HIT_IN('.be-modal__help')),
        [await ev(`JSON.stringify(document.querySelector('dialog').getBoundingClientRect())`), await ev(`JSON.stringify(document.querySelector('[data-z77-help]').getBoundingClientRect())`)]);
    await click('[data-help-close]');
    check('the help\'s × closes it', await until(`!document.querySelector('[data-z77-help]')`));
    await click('.be-modal__help');
    check('a real click on «?» opens it again in the dialog, at the last field\'s section', await until(HELP_IN_DIALOG) && await until(MARKED_SEC('consent')));
    await ev(`_Z77.core.popup.close()`);
    check('closing the dialog leaves the help open, back in <body>', await until(`!!document.querySelector('body > [data-z77-help]')`)
        && await ev(`!document.querySelector('dialog').open`));
    await ev(`_Z77.core.popup.show(${JSON.stringify(FORM)}, '/x')`);
    check('an open help follows a popup that opens after it', await until(HELP_IN_DIALOG));
    await ev(`_Z77.core.popup.close()`);
    await until(`!!document.querySelector('body > [data-z77-help]')`);
    await click('[data-help-close]');
    await ev(`_Z77.core.popup.show('<p>Wirklich entfernen?</p><form><input type="hidden" name="csrf_token" value="x"><button type="submit">Entfernen</button></form>', '/x')`);
    check('a field-less popup (a plain question): no «?»', await ev(Q_HIDDEN) === true);
    await ev(`_Z77.core.popup.close()`);
    await ev(`_Z77.core.popup.show('<form><input id="code" name="code"></form><template data-help data-help-title="Hilfe: Zwei-Faktor-Schutz"><p>2FA</p></template>', '/x')`);
    await click('#code');
    await f1();
    check('a popup with its OWN help (the 2FA dialog): F1 shows that one, not the page\'s', await until(`${HELP_TITLE} === 'Hilfe: Zwei-Faktor-Schutz'`), await ev(HELP_TITLE));
    await ev(`_Z77.core.popup.close()`);
    await until(`!!document.querySelector('body > [data-z77-help]')`);
    await click('#pagefield');
    await f1();
    check('… once closed, its stale content offers no help: F1 in a page field shows the page\'s', await until(`${HELP_TITLE} === 'Hilfe: Kontakte'`), await ev(HELP_TITLE));
    await click('[data-help-close]');
    await send('Page.navigate', { url: BASE + '/nohelp.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.help && document.readyState === 'complete')`);
    await ev(`_Z77.core.popup.show(${JSON.stringify(FORM)}, '/x')`);
    check('a page without help: no «?», also with fields', await ev(Q_HIDDEN) === true);
    await ev(`_Z77.core.popup.close()`);

    console.log('11 the shared popup asks before it drops unsaved changes («dirty forms», owner 2026-12-08 D3)');
    // The page's confirm() answers what the test says and records the question (a native one
    // would block the page). The form is the contact dialog's shape: data-dirty="clean", its save.
    const DIRTY_FORM = '<form data-dirty="clean"><input id="dname" name="name" value="Muster"><button type="submit" data-dirty-submit>Speichern</button>'
        + '<button type="button" id="dopener" data-window-open="/win.html">Adresse</button></form>';
    const OPEN = `document.querySelector('dialog').open`;
    const ASKED = `window.__asked.length`;
    const showDirtyForm = async () => {
        await ev(`window.__asked = []; window.__answer = false; window.confirm = function (m) { window.__asked.push(m); return window.__answer; }`);
        await ev(`_Z77.core.popup.show(${JSON.stringify(DIRTY_FORM)}, '/x')`);
        await until(OPEN);
    };
    const typeInto = async (sel) => { await click(sel); await send('Input.insertText', { text: 'x' }); await until(`document.querySelector('form[data-dirty]').getAttribute('data-dirty') === 'dirty'`); };
    await showDirtyForm();
    await click('#dname');
    await esc();
    check('untouched: Esc closes the dialog at once, no question', await until(`!${OPEN}`) && await ev(ASKED) === 0, await ev(ASKED));
    await showDirtyForm();
    await click('.be-modal__close');
    check('untouched: × closes at once, no question', await until(`!${OPEN}`) && await ev(ASKED) === 0, await ev(ASKED));
    await showDirtyForm();
    await typeInto('#dname');
    await esc();
    await sleep(150);
    check('typed: a real Esc asks «Ungespeicherte Änderungen verwerfen?» — «Abbrechen» keeps the dialog',
        await ev(ASKED) === 1 && await ev(`window.__asked[0]`) === 'Ungespeicherte Änderungen verwerfen?' && await ev(OPEN), [await ev(ASKED), await ev(OPEN)]);
    await esc();
    await sleep(150);
    check('a second Esc right after (no click between) asks again — the browser\'s own close is never reached', await ev(ASKED) === 2 && await ev(OPEN), [await ev(ASKED), await ev(OPEN)]);
    await click('.be-modal__close');
    await sleep(150);
    check('typed: a real × asks too — «Abbrechen» keeps it', await ev(ASKED) === 3 && await ev(OPEN), [await ev(ASKED), await ev(OPEN)]);
    await ev(`window.__answer = true`);
    await esc();
    check('«OK» closes it', await until(`!${OPEN}`) && await ev(ASKED) === 4, await ev(ASKED));
    await showDirtyForm();
    await typeInto('#dname');
    await ev(`_Z77.core.fetch.handleEnvelope({ commands: [{ action: 'close-modal' }] }, '/x')`);
    check('after a save (close-modal): closes without a question', await until(`!${OPEN}`) && await ev(ASKED) === 0, await ev(ASKED));
    await showDirtyForm();
    await typeInto('#dname');
    await click('#dopener');
    await until(`${WINDOWS} === 1`);
    await esc();
    check('a window over the dirty dialog: Esc closes the window, no question about the dialog', await until(`${WINDOWS} === 0`) && await ev(ASKED) === 0 && await ev(OPEN),
        [await ev(WINDOWS), await ev(ASKED), await ev(OPEN)]);
    check('… the dialog keeps its typed value and stays dirty', await ev(`(function(){var v=document.getElementById('dname').value; return v.length === 7 && v.indexOf('x') >= 0;})()`)
        && await ev(`document.querySelector('form[data-dirty]').getAttribute('data-dirty')`) === 'dirty', await ev(`document.getElementById('dname').value`));
    await ev(`window.__answer = true`);
    await ev(`_Z77.core.popup.close()`);
    await until(`!${OPEN}`);
    await ev(`window.__asked = []; _Z77.core.popup.show('<p>Wirklich entfernen?</p><form><button type="submit">Entfernen</button><button type="button" id="dno" data-popup-close>Abbrechen</button></form>', '/x')`);
    await until(OPEN);
    await click('#dno');
    check('a short confirm\'s «Abbrechen» closes without a question', await until(`!${OPEN}`) && await ev(ASKED) === 0, await ev(ASKED));

    console.log('12 the tree picker as a form field in the shared popup (NAV-REF-PICK-001)');
    // The markup `partials/treePicker` writes with `name` (tests/navigation-ref-field.php checks it).
    const TP_DATA = { value: null, all: { label: '– kein Verweis' }, text: { search: 'Eintrag suchen …', top: 'Alle Bereiche', allIn: 'Verweis auf «%s»',
        open: 'Unterpunkte öffnen', hits: '%d Treffer in allen Stufen', max: 'die ersten %d Treffer in allen Stufen', none: 'Kein Eintrag gefunden.', level: '%d Einträge', foot: '', clear: 'Verweis entfernen' },
        nodes: [{ id: 'area:backend', parent: null, name: 'Backend', pick: false }, { id: 8, parent: 'area:backend', name: 'Login', note: '/backend/system/login/login' },
            { id: 'area:frontend', parent: null, name: 'Frontend', pick: false }, { id: 40, parent: 'area:frontend', name: 'Angebot', pick: false },
            { id: 41, parent: 40, name: 'Kurse', note: '/frontend/main/index/kurse' }, { id: 42, parent: 41, name: 'Yoga', note: '/frontend/main/index/yoga' }] };
    const TP_FORM = '<form id="navform"><input name="name" value="Zum Yoga"><div class="be-form__field" data-z77-field-wrapper>'
        + '<div class="be-tree-picker be-tree-picker--field" id="navigation-ref" data-tree-picker data-tree-picker-field>'
        + '<details class="be-tree-picker__details" hidden><summary class="be-tree-picker__field"><span class="be-tree-picker__value">– kein Verweis</span><span class="be-caret" aria-hidden="true"></span></summary>'
        + '<div class="be-tree-picker__panel be-tree-picker__fallback" aria-label="Verweis" data-tree-picker-fallback></div></details>'
        + '<button type="button" class="be-tree-picker__clear" data-tree-picker-clear title="Verweis entfernen" aria-label="Verweis: Verweis entfernen" hidden>×</button>'
        + '<select class="be-tree-picker__select" name="ref" aria-label="Verweis" data-tree-picker-select><option value="" selected>– kein Verweis</option>'
        + '<option value="8">Backend › Login (/backend/system/login/login)</option><option value="41">Frontend › Angebot › Kurse (/frontend/main/index/kurse)</option>'
        + '<option value="42">Frontend › Angebot › Kurse › Yoga (/frontend/main/index/yoga)</option></select>'
        + '<script type="application/json" data-tree-picker-data>' + JSON.stringify(TP_DATA).replace(/</g, '\\u003C') + '</script></div></div></form>';
    await send('Page.navigate', { url: BASE + '/shell.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.treePicker && document.readyState === 'complete')`);
    await ev(`window.__changes = 0; document.addEventListener('change', function (e) { if (e.target.name === 'ref') window.__changes++; })`);
    await ev(`_Z77.core.popup.show(${JSON.stringify(TP_FORM)}, '/x')`);
    const TP = `document.getElementById('navigation-ref')`;
    const TP_SEL = `document.querySelector('#navform select[name=ref]')`;
    const TP_SHOWN = `document.querySelector('#navigation-ref .be-tree-picker__value').textContent`;
    const TP_OPEN = `document.querySelector('#navigation-ref details').open`;
    const TP_ROWS = `[...document.querySelectorAll('#navigation-ref .be-tree-picker__row')].map(function (r) { var p = r.querySelector('.be-tree-picker__pick'); return p.tagName + ':' + p.textContent; }).join(' | ')`;
    const tpType = async (t) => { await send('Input.insertText', { text: t }); await sleep(120); };
    const tpKey = async (k, code, vk) => { for (const type of ['rawKeyDown', 'keyUp']) await send('Input.dispatchKeyEvent', { type, key: k, code, windowsVirtualKeyCode: vk, nativeVirtualKeyCode: vk }); await sleep(80); };
    const tpOpen = async () => { await click('#navigation-ref .be-tree-picker__field'); await until(TP_OPEN); await until(`document.activeElement && document.activeElement.type === 'search'`); };
    check('the script hides the select and shows the field', await until(`${TP}.hasAttribute('data-tree-picker-on')`)
        && await ev(`${TP_SEL}.hidden && !${TP}.querySelector('details').hidden && ${TP}.querySelector('.be-tree-picker__field').getBoundingClientRect().width > 200`),
        await ev(`[${TP_SEL}.hidden, ${TP}.querySelector('details').hidden]`));
    await click('#navigation-ref .be-tree-picker__field');
    check('a real click opens the popover, the focus in its search', await until(TP_OPEN) && await until(`document.activeElement && document.activeElement.type === 'search'`));
    check('the top level: «– kein Verweis», then the areas — a group is no choice (no button)', await ev(TP_ROWS) === 'BUTTON:– kein Verweis | SPAN:Backend | SPAN:Frontend', await ev(TP_ROWS));
    await tpType('yog');
    check('typing finds an entry on a deep level, with its address and its path', await until(`${TP_ROWS} === 'BUTTON:Yoga (/frontend/main/index/yoga)Frontend › Angebot › Kurse'`), await ev(TP_ROWS));
    await tpKey('Enter', 'Enter', 13);
    check('Enter writes its id into the select, a change follows', await until(`${TP_SEL}.value === '42'`) && await ev(`window.__changes`) === 1, [await ev(`${TP_SEL}.value`), await ev(`window.__changes`)]);
    check('… the field shows the shortened path, the full path as its title, × is there', await ev(TP_SHOWN) === 'Frontend › … › Yoga'
        && await ev(`${TP}.querySelector('summary').title`) === 'Frontend › Angebot › Kurse › Yoga' && await ev(`!${TP}.querySelector('[data-tree-picker-clear]').hidden`), await ev(TP_SHOWN));
    check('… the popover closes, the popup stays, the form posts `ref`, not the search', !await ev(TP_OPEN) && await ev(`document.querySelector('dialog').open`)
        && await ev(`(function(){var d=_z77CollectFormData(document.getElementById('navform')); return d.ref === '42' && Object.keys(d).join(',') === 'name,ref';})()`),
        await ev(`JSON.stringify(_z77CollectFormData(document.getElementById('navform')))`));
    await tpOpen();
    check('opened again: at the level of the choice, «Verweis auf «Kurse»» first, the choice marked',
        await until(`${TP_ROWS} === 'BUTTON:Verweis auf «Kurse» | BUTTON:Yoga (/frontend/main/index/yoga)'`) && await ev(`${TP}.querySelector('.be-tree-picker__pick[aria-current]').textContent.indexOf('Yoga') === 0`), await ev(TP_ROWS));
    await tpKey('Escape', 'Escape', 27);
    check('Esc closes the popover only — the popup stays', await until(`!${TP_OPEN}`) && await ev(`document.querySelector('dialog').open`) && await ev(`${TP_SEL}.value`) === '42');
    await tpOpen();
    await tpType('angebot');
    check('a group is found too (no choice, «›» opens it)', await until(`${TP_ROWS} === 'SPAN:AngebotFrontend'`), await ev(TP_ROWS));
    await tpKey('Enter', 'Enter', 13);
    check('Enter on a group opens it: its children, no «Verweis auf» row', await until(`${TP_ROWS} === 'BUTTON:Kurse (/frontend/main/index/kurse)'`) && await ev(`${TP_SEL}.value`) === '42', await ev(TP_ROWS));
    await tpKey('Escape', 'Escape', 27);
    await click('#navigation-ref [data-tree-picker-clear]');
    check('× clears it: the empty value, «– kein Verweis» shown, a change follows, × gone', await until(`${TP_SEL}.value === ''`)
        && await ev(TP_SHOWN) === '– kein Verweis' && await ev(`window.__changes`) === 2 && await ev(`${TP}.querySelector('[data-tree-picker-clear]').hidden`), [await ev(TP_SHOWN), await ev(`window.__changes`)]);
    await tpOpen();
    await tpType('login');
    await tpKey('Enter', 'Enter', 13);
    await until(`${TP_SEL}.value === '8'`);
    await tpOpen();
    await tpKey('ArrowLeft', 'ArrowLeft', 37);   // from the level of «Login» (Backend) up to the top
    const TP_NONE = `[...document.querySelectorAll('#navigation-ref .be-tree-picker__pick')].find(function (p) { return p.textContent === '– kein Verweis'; })`;
    check('«– kein Verweis» at the top level is a choice: back to the empty value', await until(`!!${TP_NONE}`)
        && (await ev(`${TP_NONE}.click(), true`)) && await until(`${TP_SEL}.value === ''`) && await ev(TP_SHOWN) === '– kein Verweis', await ev(TP_ROWS));
    await ev(`_Z77.core.popup.close()`);
    await until(`!document.querySelector('dialog').open`);

    console.log('13 the tree picker field with a «none» value of its own, required, labelled and invalid (the article\'s «Warengruppe», the group\'s «Übergeordnete Gruppe», 2026-12-18)');
    // The markup module-article's `partials/productGroupField` writes (tests/module-article.php F checks it).
    const GP_TEXT = { search: 'Gruppe suchen …', top: 'Alle Warengruppen', allIn: 'In «%s»', open: 'Untergruppen öffnen', hits: '%d Treffer in allen Stufen',
        max: 'die ersten %d Treffer in allen Stufen', none: 'Keine Gruppe gefunden.', level: '%d Gruppen', foot: '', clear: 'Warengruppe entfernen' };
    const GP_NODES = [{ id: 1, parent: null, name: 'Allgemein' }, { id: 2, parent: null, name: 'Dienstleistungen' }, { id: 3, parent: 2, name: 'Beratung' },
        { id: 6, parent: 3, name: 'Alt', note: 'inaktiv', pick: false }, { id: 7, parent: 6, name: 'Workshop' }];
    const gpField = (id, name, selectId, label, none, required, invalid, value) => {
        const data = { value, all: required ? { label: none, value: '0', pick: false } : { label: none, value: '0' }, nodes: GP_NODES, text: GP_TEXT };
        return '<div class="be-form__field" data-z77-field-wrapper><label for="' + selectId + '">' + label + '</label>'
            + '<div class="be-tree-picker be-tree-picker--field" id="' + id + '" data-tree-picker data-tree-picker-field>'
            + '<details class="be-tree-picker__details" hidden><summary class="be-tree-picker__field"><span class="be-tree-picker__value">' + none + '</span><span class="be-caret" aria-hidden="true"></span></summary>'
            + '<div class="be-tree-picker__panel be-tree-picker__fallback" aria-label="' + label + '" data-tree-picker-fallback></div></details>'
            + (required ? '' : '<button type="button" class="be-tree-picker__clear" data-tree-picker-clear title="x" aria-label="x" hidden>×</button>')
            + '<select class="be-tree-picker__select" name="' + name + '" id="' + selectId + '" aria-label="' + label + '"' + (invalid ? ' aria-invalid="true"' : '') + ' data-tree-picker-select>'
            + '<option value="0"' + (value === null ? ' selected' : '') + '>' + none + '</option><option value="1">Allgemein</option><option value="2">Dienstleistungen</option>'
            + '<option value="3">Dienstleistungen › Beratung</option><option value="7"' + (value === 7 ? ' selected' : '') + '>Dienstleistungen › Beratung › Alt › Workshop</option></select>'
            + '<script type="application/json" data-tree-picker-data>' + JSON.stringify(data).replace(/</g, '\\u003C') + '</script></div></div>';
    };
    const GP_FORM = '<form id="gpform" novalidate><label class="z77-form-actions__errors" id="gperrors" for="article-product_group">1 Fehler</label>'
        + gpField('article-product_group-picker', 'product_group', 'article-product_group', 'Warengruppe', '– wählen –', true, true, null)
        + gpField('group-parent_id-picker', 'parent_id', 'group-parent_id', 'Übergeordnete Gruppe', '– keine (oberste Ebene) –', false, false, 7) + '</form>';
    await ev(`_Z77.core.popup.show(${JSON.stringify(GP_FORM)}, '/x')`);
    const GP = `document.getElementById('article-product_group-picker')`;
    const GP_SEL = `document.getElementById('article-product_group')`;
    const GP_ROWS = `[...document.querySelectorAll('#article-product_group-picker .be-tree-picker__row')].map(function (r) { var p = r.querySelector('.be-tree-picker__pick'); return p.tagName + ':' + p.textContent; }).join(' | ')`;
    const GP_SUMMARY_FOCUSED = `document.activeElement === ${GP}.querySelector('summary')`;
    check('the required field: enhanced, «– wählen –» shown, no ×, the field drawn with the error border of an invalid input',
        await until(`${GP}.hasAttribute('data-tree-picker-on')`) && await ev(`${GP_SEL}.hidden`) && await ev(`${GP}.querySelector('.be-tree-picker__value').textContent`) === '– wählen –'
        && await ev(`!${GP}.querySelector('[data-tree-picker-clear]')`)
        && await ev(`(function () { var probe = document.createElement('span'); probe.style.color = 'var(--be-danger)'; document.body.appendChild(probe);
            var danger = getComputedStyle(probe).color; probe.remove();
            return getComputedStyle(${GP}.querySelector('.be-tree-picker__field')).borderTopColor === danger
                && getComputedStyle(document.querySelector('#group-parent_id-picker .be-tree-picker__field')).borderTopColor !== danger; })()`),
        await ev(`getComputedStyle(${GP}.querySelector('.be-tree-picker__field')).borderTopColor`));
    await click('label[for="article-product_group"]:not(#gperrors)');
    check('a real click on the form\'s <label for> focuses the field (the select is hidden)', await until(GP_SUMMARY_FOCUSED) && !await ev(`${GP}.querySelector('details').open`));
    await ev(`document.activeElement.blur()`);
    await click('#gperrors');
    check('… and so does «1 Fehler» (a label of the same select)', await until(GP_SUMMARY_FOCUSED));
    const gpOpen = async (sel) => { await click(sel + ' .be-tree-picker__field'); await until(`document.querySelector('${sel} details').open`); await until(`document.activeElement && document.activeElement.type === 'search' && !!document.activeElement.closest('${sel}')`); };
    await gpOpen('#article-product_group-picker');
    check('the top level offers no «– wählen –» row (the server refuses it): only the groups', await until(`${GP_ROWS} === 'BUTTON:Allgemein | BUTTON:Dienstleistungen'`), await ev(GP_ROWS));
    await tpType('work');
    check('a group under an inactive one is found with its path; the inactive one is in the path only',
        await until(`${GP_ROWS} === 'BUTTON:WorkshopDienstleistungen › Beratung › Alt'`), await ev(GP_ROWS));
    await tpKey('Enter', 'Enter', 13);
    check('Enter writes the group id into the select; the form posts `product_group`',
        await until(`${GP_SEL}.value === '7'`) && await ev(`_z77CollectFormData(document.getElementById('gpform')).product_group`) === '7', await ev(`${GP_SEL}.value`));
    await gpOpen('#article-product_group-picker');
    await tpKey('ArrowLeft', 'ArrowLeft', 37);
    await tpKey('ArrowLeft', 'ArrowLeft', 37);
    await tpKey('ArrowLeft', 'ArrowLeft', 37);
    check('… at the top again still no «– wählen –» row', await until(`${GP_ROWS} === 'BUTTON:Allgemein | BUTTON:Dienstleistungen'`), await ev(GP_ROWS));
    await tpKey('Escape', 'Escape', 27);
    const PP_SEL = `document.getElementById('group-parent_id')`;
    check('the parent field (not required): its group shown, × there', await ev(`document.querySelector('#group-parent_id-picker .be-tree-picker__value').textContent`) === 'Dienstleistungen › … › Workshop'
        && await ev(`!document.querySelector('#group-parent_id-picker [data-tree-picker-clear]').hidden`));
    await click('#group-parent_id-picker [data-tree-picker-clear]');
    check('× writes its OWN empty value «0» (not \'\'), «– keine (oberste Ebene) –» shown, the form posts parent_id=0',
        await until(`${PP_SEL}.value === '0'`) && await ev(`document.querySelector('#group-parent_id-picker .be-tree-picker__value').textContent`) === '– keine (oberste Ebene) –'
        && await ev(`_z77CollectFormData(document.getElementById('gpform')).parent_id`) === '0', await ev(`${PP_SEL}.value`));
    await gpOpen('#group-parent_id-picker');
    const PP_ROWS = `[...document.querySelectorAll('#group-parent_id-picker .be-tree-picker__pick')].map(function (p) { return p.tagName + ':' + p.textContent; }).join(' | ')`;
    check('… its top level offers «– keine (oberste Ebene) –» as a choice', await until(`${PP_ROWS} === 'BUTTON:– keine (oberste Ebene) – | BUTTON:Allgemein | BUTTON:Dienstleistungen'`), await ev(PP_ROWS));
    await tpKey('Escape', 'Escape', 27);
    await ev(`_Z77.core.popup.close()`);

    console.log('14 a region that follows a field outside itself ([data-fetch-region-field])');
    await send('Page.navigate', { url: BASE + '/followpage.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.windows && document.getElementById('followopener'))`);
    await click('#followopener');
    await until(`!!document.getElementById('at')`);
    followHits.length = 0;
    await ev(`(function () { window.__at = document.getElementById('at'); window.__at.focus(); window.__at.value = '2027-01-31';
        ['input', 'change', 'input', 'change'].forEach(function (t) { window.__at.dispatchEvent(new Event(t, { bubbles: true })); }); })()`);
    check('a date changed in several steps: ONE load after the pause, with both fields', await until(`document.getElementById('echo').textContent === '2027-01-31|a'`) && followHits.length === 1, followHits);
    check('… the date field is the same element, focused, its value kept', await ev(`document.getElementById('at') === window.__at && document.activeElement === window.__at && window.__at.value === '2027-01-31'`));
    await ev(`(function () { var g = document.getElementById('g'); g.value = 'b'; g.dispatchEvent(new Event('change', { bubbles: true })); })()`);
    check('the field inside reloads the region with the outside one, the date untouched', await until(`document.getElementById('echo').textContent === '2027-01-31|b'`) && await ev(`document.getElementById('at') === window.__at`) && followHits.length === 2, followHits);

    console.log('15 the tree picker field in a region that follows it (the newsletter\'s «Gruppe», 2026-12-20)');
    await send('Page.navigate', { url: BASE + '/followtreepage.html' });
    await until(`!!(window._Z77 && _Z77.core && _Z77.core.windows && document.getElementById('ftopener'))`);
    await click('#ftopener');
    const FT_OPEN = `document.querySelector('#ftp details').open`;
    const FT_WIN = `!!document.querySelector('[data-window="followtree"]')`;
    await until(`!!document.querySelector('#ftp[data-tree-picker-on]')`);
    followHits.length = 0;
    const ftOpen = async () => { await click('#ftp-field'); await until(FT_OPEN); await until(`document.activeElement && document.activeElement.type === 'search'`); };
    await ftOpen();
    await tpType('schw');
    await sleep(700);
    check('searching in the open tree reloads nothing (the region follows the select only)', followHits.length === 0 && await ev(FT_OPEN), followHits);
    await tpKey('Enter', 'Enter', 13);
    check('a choice reloads the region ONCE with its value', await until(`document.getElementById('ftecho').textContent === '2'`) && followHits.join(',') === '2', followHits);
    check('… and the focus stands on the field of the new content (the keyboard goes on)', await until(`document.activeElement && document.activeElement.id === 'ftp-field'`), await ev(`document.activeElement && (document.activeElement.id || document.activeElement.tagName)`));
    await f1();
    check('F1 on the field opens the help at the section of its select', await until(`!!document.querySelector('[data-z77-help] [data-help-field="p-group"].is-help-hit')`));
    await ev(`document.getElementById('ftp-field').focus()`);
    await ftOpen();
    await click('#ftp .be-tree-picker__foot');
    await esc();
    check('Esc after a click beside the rows closes the tree and not the window', await until(`!${FT_OPEN}`) && await ev(FT_WIN));

    console.log('16 the upload\'s image hint before sending (UPLOAD-IMAGE-001, owner 2026-12-28)');
    // A JPEG HEADER is enough: the component reads the frame header, it decodes no JPEG.
    const jpegHead = (w, h) => Buffer.from([0xFF, 0xD8, 0xFF, 0xC0, 0x00, 0x11, 0x08, h >> 8, h & 255, w >> 8, w & 255, 0x03,
        0x01, 0x22, 0x00, 0x02, 0x11, 0x01, 0x03, 0x11, 0x01, 0xFF, 0xD9]);
    const crc32 = (buf) => { let c = ~0; for (const b of buf) { c ^= b; for (let k = 0; k < 8; k++) c = c & 1 ? (c >>> 1) ^ 0xEDB88320 : c >>> 1; } return ~c >>> 0; };
    const pngChunk = (type, data) => {
        const t = Buffer.from(type, 'latin1'), len = Buffer.alloc(4), crc = Buffer.alloc(4);
        len.writeUInt32BE(data.length);
        crc.writeUInt32BE(crc32(Buffer.concat([t, data])));
        return Buffer.concat([len, t, data, crc]);
    };
    // A real RGBA PNG (colour type 6), opaque everywhere but the pixel `clear` (-1 = none).
    const rgbaPng = (size, clear) => {
        const ihdr = Buffer.alloc(13);
        ihdr.writeUInt32BE(size, 0); ihdr.writeUInt32BE(size, 4); ihdr[8] = 8; ihdr[9] = 6;
        const line = 1 + size * 4, raw = Buffer.alloc(size * line);
        for (let y = 0; y < size; y++) {
            for (let x = 0; x < size; x++) {
                const o = y * line + 1 + x * 4;
                raw[o] = 200; raw[o + 1] = 60; raw[o + 2] = 40; raw[o + 3] = y * size + x === clear ? 0 : 255;
            }
        }
        return Buffer.concat([Buffer.from([0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A]), pngChunk('IHDR', ihdr),
            pngChunk('IDAT', deflateSync(raw)), pngChunk('IEND', Buffer.alloc(0))]);
    };
    const pics = {
        'klein.jpg': jpegHead(2000, 1500),
        'gross.jpg': jpegHead(4000, 3000),
        'durchsichtig.png': rgbaPng(600, 600 * 600 - 1),   // the last pixel: in the second tile of 512
        'deckend.png': rgbaPng(600, -1),
        'bericht.pdf': Buffer.from('%PDF-1.4\n% z77 test\n'),
    };
    const picPath = (name) => join(profile, name);
    Object.keys(pics).forEach((name) => writeFileSync(picPath(name), pics[name]));
    const IMG_ROW = (name) => `(function(){var r=[].slice.call(document.querySelectorAll('.z77-upload-row')).filter(function(x){return x.querySelector('.z77-upload-row__name').textContent===${JSON.stringify(name)};}).pop();
        if(!r) return null; var m=r.querySelector('.z77-upload-row__message');
        return {state:r.classList.contains('z77-upload-row--done')?'done':(r.classList.contains('z77-upload-row--error')?'error':'open'),
            status:r.querySelectorAll('.z77-upload-row__status > span')[1].textContent, msg:m.hidden?'':m.textContent,
            warn:m.classList.contains('z77-upload-row__message--warn'), color:getComputedStyle(m).color};})()`;
    const SETTLED = `document.querySelectorAll('.z77-upload-row--done, .z77-upload-row--error').length`;
    const WARN_COLOUR = `(function(){var s=document.createElement('span'); s.style.color='var(--be-warn)'; document.querySelector('.z77-upload').appendChild(s); var c=getComputedStyle(s).color; s.remove(); return c;})()`;
    await send('Page.navigate', { url: BASE + '/imagepage.html' });
    await until(`!!(window._Z77 && _Z77.upload && document.querySelector('#imgpage form.is-scripted'))`);
    const imgDoc = await send('DOM.getDocument', {});
    const imgInput = await send('DOM.querySelector', { nodeId: imgDoc.root.nodeId, selector: '#z77-upload-i' });
    await send('DOM.setFileInputFiles', { nodeId: imgInput.nodeId, files: Object.keys(pics).map(picPath) });
    check('five files chosen into a JPG image type of 3300 px: all five rows settle', await until(`${SETTLED} === 5`, 8000), await ev(SETTLED));
    const small = await ev(IMG_ROW('klein.jpg'));
    check('a picture smaller than its image type: «2000 px, verlangt 3300 px» in the row\'s message line, in the warning colour — and still sent, «hochgeladen»',
        !!small && small.msg === '2000 px, verlangt 3300 px' && small.warn && small.color === await ev(WARN_COLOUR) && small.state === 'done' && small.status === 'hochgeladen'
        && imgReceived.includes('klein.jpg'), small);
    const big = await ev(IMG_ROW('gross.jpg'));
    check('… large enough: no message, sent', !!big && big.msg === '' && big.state === 'done' && imgReceived.includes('gross.jpg'), big);
    const clear = await ev(IMG_ROW('durchsichtig.png'));
    check('a PNG with ONE transparent pixel into a JPG type is not sent: «nicht gespeichert», the reason with the way out (the switch\'s own label)',
        !!clear && clear.state === 'error' && clear.status === 'nicht gespeichert' && !clear.warn
        && clear.msg === 'Bild hat Transparenz, der Bildtyp verlangt JPG. Mit «Bilder einzeln anpassen» PNG oder WebP wählen.'
        && !imgReceived.includes('durchsichtig.png'), [clear, imgReceived]);
    const solid = await ev(IMG_ROW('deckend.png'));
    check('… a PNG whose alpha channel is opaque everywhere is no transparent picture: sent, only the size warned',
        !!solid && solid.state === 'done' && solid.msg === '600 px, verlangt 3300 px' && imgReceived.includes('deckend.png'), solid);
    const pdf = await ev(IMG_ROW('bericht.pdf'));
    check('… a file that is no picture goes as ever, no message', !!pdf && pdf.state === 'done' && pdf.msg === '' && imgReceived.includes('bericht.pdf'), pdf);
    await ev(`document.getElementById('imgadjust').checked = true`);
    await send('DOM.setFileInputFiles', { nodeId: imgInput.nodeId, files: [picPath('durchsichtig.png')] });
    check('with «Bilder einzeln anpassen» on the transparent picture is sent (the Drive handles it), the size still warned',
        await until(`${SETTLED} === 6`, 5000) && await (async () => { const r = await ev(IMG_ROW('durchsichtig.png')); return r.state === 'done' && r.msg === '600 px, verlangt 3300 px'; })()
        && imgReceived.includes('durchsichtig.png'), [await ev(IMG_ROW('durchsichtig.png')), imgReceived]);
    await ev(`(function(){document.getElementById('imgadjust').checked = false; var s=document.getElementById('imgfolder'); s.value='1'; s.dispatchEvent(new Event('change',{bubbles:true})); return true;})()`);
    imgReceived.length = 0;
    await send('DOM.setFileInputFiles', { nodeId: imgInput.nodeId, files: [picPath('klein.jpg'), picPath('durchsichtig.png')] });
    check('a target without a hint (the other folder): nothing warned, nothing refused — as before',
        await until(`${SETTLED} === 8`, 5000) && await (async () => {
            const a = await ev(IMG_ROW('klein.jpg')), b = await ev(IMG_ROW('durchsichtig.png'));
            return a.state === 'done' && a.msg === '' && b.state === 'done' && b.msg === '';
        })() && imgReceived.length === 2, [await ev(IMG_ROW('klein.jpg')), await ev(IMG_ROW('durchsichtig.png')), imgReceived]);

    console.log('17 a popup above a window above a popup: the popup stack (POPUP-STACK-001, ADR-047 addendum 2026-12-30)');
    const DIALOGS = `document.querySelectorAll('dialog[open]').length`;
    const ROOTS = `document.querySelectorAll('[data-z77-popup]').length`;
    const LAST = `Array.prototype.slice.call(document.querySelectorAll('dialog[open]')).pop()`;
    const FORM_KEPT = `(function(){var f=document.getElementById('sform'), t=document.getElementById('stitle'); return !!f && f===window.__form && t.value.length===7 && t.value.indexOf('x')>=0 && f.getAttribute('data-dirty')==='dirty';})()`;
    const IN_WINDOW = `(function(){var w=document.querySelector('[data-z77-window]'); return !!w && w.contains(document.activeElement);})()`;
    const stackOpen = async (url = '/stack.html') => {
        await send('Page.navigate', { url: BASE + url });
        await until(`!!(window._Z77 && _Z77.core && _Z77.core.upload !== null && document.getElementById('strigger') && document.readyState === 'complete')`);
        await ev(`window.__asked = []; window.__answer = false; window.__scope = null; window.confirm = function (m) { window.__asked.push(m); return window.__answer; }; true`);
    };
    // The case: a content form with a typed change, the picker over it, «Bild anpassen» asked for in the picker.
    const stackCase = async () => {
        await stackOpen();
        await ev(`_Z77.core.popup.show(${JSON.stringify(STACK_FORM)}, '/x'); window.__form = document.getElementById('sform'); true`);
        await click('#stitle');
        await send('Input.insertText', { text: 'x' });
        await until(`document.getElementById('sform').getAttribute('data-dirty') === 'dirty'`);
        await click('#sopener');
        await until(`${WINDOWS} === 1`);
        await click('#sask');
        await until(`!!document.getElementById('crop')`);
        await sleep(100);
    };
    const typeCrop = async () => { await click('#crop'); await send('Input.insertText', { text: '2' }); await until(`document.getElementById('aform').getAttribute('data-dirty') === 'dirty'`, 1000); };

    await stackCase();
    check('the form below stays: the same element, the typed value, still dirty', await ev(FORM_KEPT), await ev(`(document.getElementById('stitle')||{}).value || 'the form is gone'`));
    check('the new content is in front: a hit test lands in it', await ev(HIT_IN('#crop')));
    await click('#crop');
    check('… and usable: a real click focuses its field', await until(`${ACTIVE} === 'crop'`, 800), await ev(ACTIVE));
    check('two dialogs, the window stands between them', await ev(DIALOGS) === 2 && await ev(WINDOWS) === 1, [await ev(DIALOGS), await ev(WINDOWS)]);
    check('the further dialog looks like the first: its class, one of each corner control, no copied id, no copied content', await ev(`(function(){
        var all=document.querySelectorAll('[data-z77-popup]'); if(all.length!==2) return false; var a=all[0], b=all[1];
        return a.className===b.className && b.id==='' && ['.be-modal__help','.be-modal__fullscreen','.be-modal__close','[data-z77-popup-body]'].every(function(q){return b.querySelectorAll(q).length===1;})
            && !b.querySelector('[data-z77-windows], #sform, [inert]') && document.querySelectorAll('#z77-popup').length===1;})()`));
    check('load-script: the init gets the body of the dialog in front', await until(`!!window.__scope && window.__scope.contains(document.getElementById('crop')) && !window.__scope.contains(document.getElementById('sform')) && !!document.getElementById('sform')`, 1500));
    check('bind-upload: the upload in front is bound, the one below is not touched', await ev(`!!document.getElementById('aupload')._z77Upload && !!document.getElementById('supload') && !document.getElementById('supload')._z77Upload`));
    await ev(`_Z77.core.fetch.handleEnvelope({ status: 'error', fields: { title: { valid: false, message: 'Pflichtfeld' } } }, '/x')`);
    check('a field error is marked in the dialog in front, not on the same name below', await ev(`document.getElementById('crop').getAttribute('aria-invalid') === 'true' && !!document.getElementById('stitle') && !document.getElementById('stitle').hasAttribute('aria-invalid')`));
    await typeCrop();
    await esc();
    await sleep(150);
    check('typed in front: Esc asks once; «Abbrechen» keeps every layer', await ev(ASKED) === 1 && await ev(DIALOGS) === 2 && await ev(WINDOWS) === 1, [await ev(ASKED), await ev(DIALOGS), await ev(WINDOWS)]);
    await click('dialog[data-z77-popup] ~ dialog[data-z77-popup] .be-modal__close');
    await sleep(150);
    check('… × asks once too', await ev(ASKED) === 2 && await ev(DIALOGS) === 2, [await ev(ASKED), await ev(DIALOGS)]);
    await ev(`window.__answer = true`);
    await esc();
    check('«OK»: only the dialog in front goes, the window and the form stay', await until(`${DIALOGS} === 1`, 1000) && await ev(WINDOWS) === 1 && await ev(FORM_KEPT) && await ev(ASKED) === 3,
        [await ev(DIALOGS), await ev(WINDOWS), await ev(ASKED)]);
    check('… it is gone from the document', await until(`${ROOTS} === 1`, 1000) && await ev(FORM_KEPT), await ev(ROOTS));
    check('… the focus is back in the window', await ev(IN_WINDOW), await ev(`document.activeElement && document.activeElement.outerHTML.slice(0, 80)`));
    await ev(`window.__asked = []; window.__answer = false; true`);
    await esc();
    check('second Esc: the window, without a question', await until(`${WINDOWS} === 0`, 1000) && await ev(DIALOGS) === 1 && await ev(ASKED) === 0 && await ev(FORM_KEPT), [await ev(WINDOWS), await ev(DIALOGS), await ev(ASKED)]);
    await esc();
    await sleep(150);
    check('third Esc: the form asks «Ungespeicherte Änderungen verwerfen?»', await ev(ASKED) === 1 && await ev(DIALOGS) === 1 && await ev(FORM_KEPT), [await ev(ASKED), await ev(DIALOGS)]);

    await stackCase();
    await typeCrop();
    await click('#aapply');
    check('close-modal (a save in front) closes the dialog in front only, no question', await until(`${DIALOGS} === 1 && ${ROOTS} === 1`, 1500) && await ev(WINDOWS) === 1 && await ev(ASKED) === 0 && await ev(FORM_KEPT),
        [await ev(DIALOGS), await ev(WINDOWS), await ev(ASKED)]);
    await click('#sinwin');
    check('… the window is live again', await until(`${ACTIVE} === 'sinwin'`, 1000), await ev(ACTIVE));
    await click('#sask');
    await until(`!!document.getElementById('crop')`, 1500);
    check('… and can ask again: a fresh dialog', await until(`${DIALOGS} === 2`, 1000) && await ev(FORM_KEPT), await ev(DIALOGS));
    await ev(`_Z77.core.popup.show('<form><input id="again" name="again"></form>', '/x')`);
    check('a further answer with no window over the dialog in front replaces ITS content, no third dialog', await ev(DIALOGS) === 2 && await ev(`!!document.getElementById('again') && !document.getElementById('crop')`) && await ev(FORM_KEPT), await ev(DIALOGS));
    await ev(`document.querySelector('[data-z77-popup]').close()`);
    check('closing the first dialog takes everything above it along, nothing stays inert', await until(`${DIALOGS} === 0 && ${WINDOWS} === 0 && ${ROOTS} === 1`, 1000) && await ev(`document.querySelectorAll('[inert]').length`) === 0,
        [await ev(DIALOGS), await ev(WINDOWS), await ev(ROOTS)]);

    // Chrome groups dialogs that were opened without a click or key between them: one close request
    // closes them all. So nothing here is clicked before the Esc.
    await stackOpen();
    await ev(`_Z77.core.popup.show(${JSON.stringify(STACK_FORM)}, '/x'); window.__form = document.getElementById('sform'); _Z77.core.windows.open('/stackwin.html').then(function () { return _Z77.core.fetch.get('/stackadjust.html'); }).then(function () { return true; })`);
    await until(`!!document.getElementById('crop')`);
    await esc();
    await sleep(200);
    check('opened without any click before (a long upload): one Esc closes the dialog in front only', await ev(DIALOGS) === 1 && await ev(WINDOWS) === 1 && await ev(`document.getElementById('sform') === window.__form && !document.getElementById('crop')`),
        [await ev(DIALOGS), await ev(WINDOWS)]);
    await esc();
    await sleep(200);
    check('… the next one the window only', await ev(DIALOGS) === 1 && await ev(WINDOWS) === 0, [await ev(DIALOGS), await ev(WINDOWS)]);

    await stackCase();
    await click('#aopener');
    await until(`!!document.getElementById('sask2')`, 1500);
    await click('#sask2');
    await until(`!!document.getElementById('third')`, 1500);
    check('a window over the second dialog asks for a popup: a third one, by the same rule', await ev(DIALOGS) === 3 && await ev(WINDOWS) === 2 && await ev(HIT_IN('#third')) && await ev(`!!document.getElementById('crop')`) && await ev(FORM_KEPT),
        [await ev(DIALOGS), await ev(WINDOWS)]);
    const peeled = [];
    for (let i = 0; i < 4; i++) { await esc(); await sleep(150); peeled.push([await ev(DIALOGS), await ev(WINDOWS)].join('/')); }
    check('… four Esc take off one layer each (dialogs/windows)', peeled.join(' ') === '2/2 2/1 1/1 1/0' && await ev(ASKED) === 0 && await ev(FORM_KEPT), peeled);

    await stackOpen();
    await ev(`_Z77.core.popup.show(${JSON.stringify(STACK_FORM + '<template data-help data-help-title="Hilfe: Formular"><p>Das Formular.</p></template>')}, '/x'); window.__form = document.getElementById('sform'); true`);
    await click('#sopener');
    await until(`${WINDOWS} === 1`);
    await click('#sask');
    await until(`!!document.getElementById('crop')`);
    await click('#crop');
    await f1();
    check('the help of a dialog without its own is the page\'s, not that of the form below, and stands in the dialog in front', await until(`${HELP_TITLE} === 'Hilfe: Seite'`, 1000) && await ev(`document.querySelector('[data-z77-help]').parentNode === ${LAST}`) && await ev(DIALOGS) === 2,
        [await ev(HELP_TITLE), await ev(DIALOGS)]);
    await esc();
    check('… closing that dialog hands the open help to the one below', await until(`${ROOTS} === 1 && ${DIALOGS} === 1 && !!document.querySelector('#z77-popup > [data-z77-help]')`, 1000) && await ev(WINDOWS) === 1, [await ev(ROOTS), await ev(WINDOWS)]);
    await stackOpen('/stacknohelp.html');
    await ev(`_Z77.core.popup.show(${JSON.stringify(STACK_FORM + '<template data-help data-help-title="Hilfe: Formular"><p>Das Formular.</p></template>')}, '/x'); true`);
    await click('#sopener');
    await until(`${WINDOWS} === 1`);
    await click('#sask');
    await until(`!!document.getElementById('crop')`);
    await sleep(100);
    check('… a page without help: no «?» in the dialog in front, the one below keeps its own', await ev(`(function(){var q=document.querySelectorAll('[data-popup-help]'); return q.length===2 && !q[0].hidden && q[1].hidden;})()`));

    await stackOpen();
    stackRegionLoads = 0;
    await click('#strigger');
    await until(`!!document.getElementById('sform')`);
    await click('#sopener');
    await until(`${WINDOWS} === 1`);
    await click('#sask');
    await until(`!!document.getElementById('crop')`);
    await click('#aapply');
    await until(`${DIALOGS} === 1 && ${ROOTS} === 1`, 1000);
    await sleep(200);
    const early = stackRegionLoads;
    await esc();
    await until(`${WINDOWS} === 0`);
    await esc();
    await until(`${DIALOGS} === 0`);
    await sleep(300);
    check('[data-popup-refresh] of the first dialog waits for the first dialog\'s close', early === 0 && stackRegionLoads === 1, [early, stackRegionLoads]);

    await stackOpen();
    await ev(`_Z77.core.popup.show(${JSON.stringify(STACK_FORM)}, '/x'); _Z77.core.popup.show('<form><input id="again" name="again"></form>', '/x')`);
    check('unchanged: with no window over the popup a further answer replaces its content in place', await ev(DIALOGS) === 1 && await ev(ROOTS) === 1 && await ev(`!document.getElementById('sform') && !!document.getElementById('again')`), [await ev(DIALOGS), await ev(ROOTS)]);
    await esc();
    await until(`${DIALOGS} === 0`);
    await click('#spageopener');
    await until(`${WINDOWS} === 1`);
    await ev(`_Z77.core.popup.show('<form><input id="again2" name="again"></form>', '/x')`);
    check('unchanged: a popup over a window of the PAGE is the one shared dialog', await ev(ROOTS) === 1 && await ev(DIALOGS) === 1 && await ev(HIT_IN('#again2')), await ev(ROOTS));
    await esc();
    check('… its Esc closes it, the window stays', await until(`${DIALOGS} === 0`, 1000) && await ev(WINDOWS) === 1, [await ev(DIALOGS), await ev(WINDOWS)]);

    console.log('18 the media picker over a content form, with the real DMS scripts (popup stack stage 2)');
    const DMS_FORM = '<form id="dform" data-dirty="clean"><input id="dtitle" name="title" value="Muster"><button type="submit" data-dirty-submit>Speichern</button>'
        + dmsTpl({ tpl: 'field', id: 'tile', slot: 21 }) + dmsTpl({ tpl: 'field', id: 'tile2', slot: 21 })
        + '<ul id="drows"><li class="z77-upload-row z77-upload-row--error">abgelehnt.pdf</li></ul></form>';
    FILES['/dms.html'] = ['text/html; charset=utf-8', head + '<body><div id="flash-messages"></div><div id="messages"></div><main>' + dmsTpl({ tpl: 'field', id: 'ptile', slot: 21 }) + '</main>'
        + POPUP + '<script src="/core.js"></script><script src="/upload.js"></script><script src="/assets/dms/js/documents/media-field.js"></script></body></html>'];
    for (const name of ['eins.jpg', 'zwei.jpg', 'drei.jpg']) writeFileSync(picPath(name), jpegHead(2200, 3200));
    for (const name of ['film.mp4', 'film-gross.mp4']) writeFileSync(picPath(name), Buffer.from('kein echter Film ' + name));
    const DFORM_KEPT = `(function(){var f=document.getElementById('dform'), t=document.getElementById('dtitle'); return !!f && f===window.__form && t.value.length===7 && t.value.indexOf('x')>=0 && f.getAttribute('data-dirty')==='dirty' && document.querySelector('[data-z77-popup]').open;})()`;
    const VALUE = (id) => `document.querySelector('#${id} [data-media-field-input]').value`;
    const ADJUST = `document.querySelectorAll('dialog[open] [data-dms-adjust]').length`;
    const VIDEO = `document.querySelectorAll('dialog[open] [data-dms-video]').length`;
    const layers = async () => [await ev(DIALOGS), await ev(WINDOWS), await ev(ADJUST), await ev(VIDEO)].join('/');   // dialogs / windows / «Bild anpassen» / «Video zuordnen»
    const isLayers = async (want, ms = 3000) => { const end = Date.now() + ms; while (Date.now() < end) { if (await layers() === want) return true; await sleep(50); } return false; };
    const steady = async (want) => { await sleep(300); return await layers() === want; };
    const choose = async (inside, names) => {
        const input = await send('Runtime.evaluate', { expression: `(${inFrame ? FRAME + '.contentDocument' : 'document'}).querySelector(${JSON.stringify(inside + ' input[type=file]')})` });
        await send('DOM.setFileInputFiles', { objectId: input.result.objectId, files: names.map(picPath) });
    };
    const pickOpen = async (id, each = true) => {
        await click('#' + id + ' [data-media-field-pick]');
        await until(`!!(document.querySelector('#dms-pick-${id} form.is-scripted') && _Z77.dmsMediaPick && _Z77.dms && _Z77.dms.collect && window.Z77ChunkUpload && _Z77.scriptInit['dms-video-assign'])`);
        if (each) await click('#dms-pick-' + id + ' .be-switch__track');
    };
    /* The second tab, and «Übernehmen» in the enlargement of one of its tiles. */
    const driveTab = async (id) => {
        await click('#dms-pick-' + id + ' .dms-pick__tabs a:last-child');
        await until(`!!document.querySelector('#dms-pick-${id} [data-dms-pick-source]')`);
    };
    const uploadTab = async (id) => {
        await click('#dms-pick-' + id + ' .dms-pick__tabs a:first-child');
        await until(`!!document.querySelector('#dms-pick-${id} form.is-scripted')`);
    };
    const take = async (id, source) => {
        const zoom = '#dms-pick-' + id + '-zoom-' + source;
        await click('[data-dms-pick-tile="' + zoom.slice(1) + '"] .dms-pick__take');
        await until(`document.querySelector('${zoom}').matches(':popover-open')`);
        await click(zoom + ' [name=doc]');
    };
    const formOpen = async () => {
        Object.assign(dms, { stored: 0, there: 0, copies: 0, applyNext: [], windowFails: false, wait: {}, log: [] });
        await send('Page.navigate', { url: BASE + '/dms.html' });
        await until(`!!(window._Z77 && _Z77.upload && _Z77.dmsMediaField && document.readyState === 'complete' && document.getElementById('ptile'))`);
        await ev(`window.__asked = []; window.__answer = true; window.confirm = function (m) { window.__asked.push(m); return window.__answer; }; _Z77.core.popup.show(${JSON.stringify(DMS_FORM)}, '/x'); window.__form = document.getElementById('dform'); true`);
        await click('#dtitle');
        await send('Input.insertText', { text: 'x' });
        await until(`document.getElementById('dform').getAttribute('data-dirty') === 'dirty'`);
    };
    const READY = `!!document.querySelector('dialog[open] [data-adjust-tag="ours"]') && document.querySelector('dialog[open] [data-adjust-tag="ours"]').textContent !== ''`;
    // The look of the two dialogs comes with the host bundle alone (CE-ADJUST-CSS-001); our side's tag follows the palette, light and dark.
    const ADJUST_LOOK = `(function(){
        var d = document.querySelector('dialog[open] [data-dms-adjust]'), html = document.documentElement, theme = html.getAttribute('data-be-theme');
        if (!d) return 'no dialog';
        var css = function (s) { return getComputedStyle(d.querySelector('.dms-adjust__' + s)); };
        var probe = document.createElement('span'); d.appendChild(probe);
        var tag = function (t) { html.setAttribute('data-be-theme', t); probe.style.background = 'var(--be-accent)'; return [css('tag--right').backgroundColor, getComputedStyle(probe).backgroundColor]; };
        var light = tag('light'), dark = tag('dark');
        probe.remove();
        if (theme === null) html.removeAttribute('data-be-theme'); else html.setAttribute('data-be-theme', theme);
        var ok = css('frame').position === 'absolute' && css('frame').boxShadow.indexOf('9999px') > 0 && css('mat').backgroundColor === 'rgb(226, 226, 226)'
            && css('viewer').position === 'relative' && css('viewer').backgroundColor === 'rgb(122, 122, 122)' && css('layer').position === 'absolute' && css('divider').width === '2px'
            && light[0] === light[1] && dark[0] === dark[1] && light[0] !== dark[0];
        return ok ? 'ok' : JSON.stringify([css('frame').position, css('frame').boxShadow, css('mat').backgroundColor, css('viewer').backgroundColor, css('layer').position, css('divider').width, light, dark]);
    })()`;
    const VIDEO_LOOK = `(function(){
        var s = document.querySelector('dialog[open] [data-dms-video] .dms-video__stage'), c = s && getComputedStyle(s);
        return !c ? 'no stage' : c.position === 'relative' && c.overflow === 'hidden' && c.backgroundColor === 'rgb(226, 226, 226)' ? 'ok' : [c.position, c.overflow, c.backgroundColor].join(' ');
    })()`;
    const ADJUST_TITLE = `(document.querySelector('dialog[open] [data-adjust-title]')||{}).textContent`;

    await formOpen();
    await pickOpen('tile');
    await choose('#dms-pick-tile', ['eins.jpg']);
    check('a picture uploaded in the picker: «Bild anpassen» in front, picker and form behind it', await isLayers('2/1/1/0') && await until(READY) && await ev(HIT_IN('[data-dms-adjust]')) && await ev(DFORM_KEPT), await layers());
    check('… with its look on a page that has only the host bundle: frame, comparison, tag in light and dark', await ev(ADJUST_LOOK) === 'ok', await ev(ADJUST_LOOK));
    await click('[data-adjust-apply]');
    check('«Übernehmen»: dialog and picker go, the picture is in the field, the form kept its input, no question', await isLayers('1/0/0/0') && await until(`${VALUE('tile')} === '${dms.id}'`, 1500) && await ev(DFORM_KEPT) && await ev(ASKED) === 0,
        [await layers(), await ev(VALUE('tile')), await ev(ASKED)]);
    await pickOpen('tile2');
    await choose('#dms-pick-tile2', ['zwei.jpg']);
    check('a second field of the SAME open form: its «Bild anpassen» comes too', await isLayers('2/1/1/0'), await layers());
    await until(READY);
    await click('[data-adjust-apply]');
    check('… and fills that field, the first one stays', await until(`${VALUE('tile2')} === '${dms.id}'`, 1500) && await ev(VALUE('tile')) === String(dms.id - 1) && await ev(DFORM_KEPT), [await ev(VALUE('tile')), await ev(VALUE('tile2'))]);

    await formOpen();
    await pickOpen('tile');
    await choose('#dms-pick-tile', ['eins.jpg']);
    await isLayers('2/1/1/0');
    await until(READY);
    await esc();
    check('Esc in «Bild anpassen»: only it goes, nothing is chosen, its preview files are discarded', await isLayers('1/1/0/0') && await steady('1/1/0/0') && await ev(VALUE('tile')) === '' && await ev(DFORM_KEPT) && dms.log.includes('adjust-discard'), [await layers(), dms.log]);
    await choose('#dms-pick-tile', ['zwei.jpg']);
    check('… a further upload in the same open picker asks for its dialog again', await isLayers('2/1/1/0') && await until(READY), await layers());
    await esc();
    await isLayers('1/1/0/0');
    await driveTab('tile');
    await take('tile', 11);
    check('«Aus dem Drive» → «Übernehmen», standing on that tab: the dialog in front', await isLayers('2/1/1/0') && await until(READY), await layers());
    await click('[data-adjust-apply]');
    check('… applied: that picture is in the field', await until(`${VALUE('tile')} === '${dms.id}'`, 1500) && await isLayers('1/0/0/0') && await ev(DFORM_KEPT), [await ev(VALUE('tile')), await layers()]);

    // One file per field: whatever way it came in, it is chosen and the picker closes (owner 2026-12-31).
    const SWITCH = (id) => `document.querySelector('#dms-pick-${id} input[name="adjust_each"]').checked`;
    await formOpen();
    await pickOpen('tile', false);
    await choose('#dms-pick-tile', ['eins.jpg']);
    check('upload, switch off: chosen at once, the picker closes, no dialog', await isLayers('1/0/0/0') && await until(`${VALUE('tile')} !== ''`, 1500) && await ev(VALUE('tile')) === String(dms.id) && !dms.log.includes('adjust') && await ev(DFORM_KEPT), [await ev(VALUE('tile')), await layers(), dms.log]);
    await pickOpen('tile', false);
    await driveTab('tile');
    check('«Aus dem Drive»: the switch is there, off', await ev(SWITCH('tile')) === false);
    await take('tile', 11);
    check('… switch off: the copy is chosen, the picker closes, no dialog', await isLayers('1/0/0/0') && await until(`${VALUE('tile')} === '${dms.id}'`, 1500) && dms.copies === 1 && !dms.log.includes('adjust') && await ev(DFORM_KEPT), [await ev(VALUE('tile')), await layers(), dms.copies, dms.log]);

    await formOpen();
    await pickOpen('tile');
    await driveTab('tile');
    check('the switch set on the first tab stands on «Aus dem Drive» too, no question asked', await ev(SWITCH('tile')) === true && await ev(ASKED) === 0, [await ev(SWITCH('tile')), await ev(ASKED)]);
    await click('#dms-pick-tile .be-switch__track');
    await uploadTab('tile');
    check('… switched off there, off on the first', await ev(SWITCH('tile')) === false);
    await driveTab('tile');
    await click('#dms-pick-tile .be-switch__track');
    await take('tile', 11);
    check('… on: «Bild anpassen» for the picture of the Drive, nothing stored yet', await isLayers('2/1/1/0') && await until(READY) && dms.copies === 0, [await layers(), dms.copies]);
    await esc();
    check('… closed without «Übernehmen»: no copy, the field empty, the picker stays on its tab', await isLayers('1/1/0/0') && await steady('1/1/0/0') && dms.copies === 0 && !dms.log.includes('adjust-apply') && await ev(VALUE('tile')) === ''
        && await ev(`!!document.querySelector('#dms-pick-tile [data-dms-pick-source]')`) && await ev(SWITCH('tile')) === true, [await layers(), dms.copies, dms.log]);
    await take('tile', 12);
    await isLayers('2/1/1/0');
    await until(READY);
    await click('[data-adjust-apply]');
    check('… another one, «Übernehmen»: ONE copy, in the field, dialog and picker gone', await isLayers('1/0/0/0') && await until(`${VALUE('tile')} === '${dms.id}'`, 1500) && dms.copies === 1 && await ev(DFORM_KEPT), [await ev(VALUE('tile')), await layers(), dms.copies]);

    await formOpen();
    dms.there = 88;
    await pickOpen('tile');
    await driveTab('tile');
    await take('tile', 11);
    check('a picture that is in the folder already: its own dialog, told so', await isLayers('2/1/1/0') && await until(READY) && await ev(`document.querySelector('dialog[open] [data-dms-adjust] input[name="known"]').value`) === '88', await layers());
    await click('[data-adjust-apply]');
    check('… applied: that one is in the field, no copy', await until(`${VALUE('tile')} === '88'`, 1500) && await isLayers('1/0/0/0') && dms.copies === 0, [await ev(VALUE('tile')), dms.copies]);
    await pickOpen('tile2', false);
    await driveTab('tile2');
    await take('tile2', 11);
    check('… switch off: chosen as it is', await until(`${VALUE('tile2')} === '88'`, 1500) && await isLayers('1/0/0/0') && dms.copies === 0, [await ev(VALUE('tile2')), dms.copies]);

    await formOpen();
    await pickOpen('tile');
    await driveTab('tile');
    dms.wait = { adjust: 900 };
    await take('tile', 11);
    for (let i = 0; i < 60 && !dms.log.includes('adjust'); i++) await sleep(50);
    await esc();
    await sleep(1200);
    check('the picker closed before the dialog arrives: nothing opens, nothing is stored', dms.log.includes('adjust') && await layers() === '1/0/0/0' && dms.copies === 0 && await ev(VALUE('tile')) === '' && await ev(DFORM_KEPT), [await layers(), dms.copies]);
    dms.wait = {};

    await formOpen();
    await pickOpen('tile');
    await choose('#dms-pick-tile', ['eins.jpg', 'zwei.jpg', 'drei.jpg']);
    const counted = [];
    for (let i = 1; i <= 3; i++) {
        await until(`String(${ADJUST_TITLE}).indexOf('${i} von 3') > 0 && ${READY}`);
        counted.push([await ev(ADJUST_TITLE), await layers()].join(' '));
        await click('[data-adjust-apply]');
    }
    check('three pictures: «1 von 3» to «3 von 3» in ONE dialog in front', counted.every((c, i) => c.includes((i + 1) + ' von 3') && c.endsWith('2/1/1/0')), counted);
    check('… afterwards the picker stays, nothing is chosen', await isLayers('1/1/0/0') && await steady('1/1/0/0') && await ev(VALUE('tile')) === '' && await ev(DFORM_KEPT), [await layers(), await ev(VALUE('tile'))]);

    await formOpen();
    await pickOpen('tile');
    await choose('#dms-pick-tile', ['film.mp4']);
    check('a film: «Video zuordnen» in front, picker and form behind it', await isLayers('2/1/0/1') && await ev(HIT_IN('[data-dms-video]')) && await ev(DFORM_KEPT), await layers());
    check('… with its look from the host bundle: the stage', await ev(VIDEO_LOOK) === 'ok', await ev(VIDEO_LOOK));
    check('… a refused row in the form below stays in the form', await ev(`document.querySelectorAll('#drows .z77-upload-row--error').length`) === 1 && await ev(`document.querySelectorAll('[data-video-zone] [data-upload-list] .z77-upload-row--error').length`) === 0);
    check('… its own upload zone is bound', await until(`!!document.querySelector('[data-video-zone] form.is-scripted')`, 1500));
    await choose('[data-video-zone]', ['film-gross.mp4']);
    check('… and takes a further film into the open window', await until(`!!document.querySelector('[data-video-size="gross"]') && document.querySelector('[data-video-size="gross"]').value.length === 32`) && await layers() === '2/1/0/1', [await layers(), dms.log]);
    dms.applyNext = ['conflict'];
    await click('[data-video-apply]');
    check('… the name is taken: «Video ersetzen» stands over it', await isLayers('2/2/0/1') && await until(HIT_IN('[data-video-overwrite]'), 1000), await layers());
    await click('[data-video-overwrite]');
    check('«Überschreiben»: the video is in the field, dialog and picker gone, the form kept its input', await until(`${VALUE('tile')} === '${dms.id}' || ${VALUE('tile')} === '${dms.id + 1}'`) && await isLayers('1/0/0/0') && await steady('1/0/0/0') && await ev(DFORM_KEPT), [await ev(VALUE('tile')), await layers()]);

    await formOpen();
    await pickOpen('tile');
    await choose('#dms-pick-tile', ['film.mp4']);
    await isLayers('2/1/0/1');
    await until(`!!document.querySelector('[data-video-zone] form.is-scripted')`);
    dms.applyNext = ['stale'];
    await ev(`window.__video = document.querySelector('[data-dms-video]'); true`);
    await click('[data-video-apply]');
    check('changed meanwhile: the window is drawn anew in the same dialog', await until(`!!document.querySelector('dialog[open] [data-dms-video]') && document.querySelector('dialog[open] [data-dms-video]') !== window.__video`) && await layers() === '2/1/0/1' && await ev(DFORM_KEPT), await layers());
    await until(`!!document.querySelector('[data-video-zone] form.is-scripted')`);
    dms.applyNext = ['stale'];
    dms.windowFails = true;
    await click('[data-video-apply]');
    check('… and cannot be drawn any more: only this dialog closes', await isLayers('1/1/0/0') && await steady('1/1/0/0') && await ev(DFORM_KEPT), await layers());
    dms.windowFails = false;
    await choose('#dms-pick-tile', ['film.mp4']);
    check('… a further film in the same open picker asks again', await isLayers('2/1/0/1'), await layers());
    await esc();
    check('Esc: only «Video zuordnen» goes, its upload is taken back', await isLayers('1/1/0/0') && await steady('1/1/0/0') && await ev(DFORM_KEPT) && dms.log.filter((a) => a === 'pick-video-discard').length === 2, [await layers(), dms.log]);
    await choose('#dms-pick-tile', ['eins.jpg', 'film.mp4']);
    const mixed = [];
    for (let i = 0; i < 2; i++) { await isLayers(i ? (mixed[0] === '2/1/1/0' ? '2/1/0/1' : '2/1/1/0') : '2/1/1/0', i ? 3000 : 1500); mixed.push(await layers()); await esc(); await sleep(100); }
    check('a picture and a film in one run: one dialog after the other', mixed.slice().sort().join(' ') === '2/1/0/1 2/1/1/0' && await isLayers('1/1/0/0') && await ev(DFORM_KEPT), mixed);

    // A stored video: its poster is taken from the film after «Übernehmen» and sent last; that answer closes the dialog.
    const film = await ev(`new Promise(function (resolve) {
        var c = document.createElement('canvas'); c.width = 64; c.height = 96; var x = c.getContext('2d'), n = 0, data = [];
        var rec = new MediaRecorder(c.captureStream(25), { mimeType: 'video/webm' });
        rec.ondataavailable = function (e) { data.push(e.data); };
        rec.onstop = function () { var r = new FileReader(); r.onload = function () { resolve(r.result.split(',')[1]); }; r.readAsDataURL(new Blob(data)); };
        var t = setInterval(function () { x.fillStyle = n % 2 ? '#a33' : '#33a'; x.fillRect(0, 0, 64, 96); if (++n > 15) { clearInterval(t); rec.stop(); } }, 40);
        rec.start(); })`);
    FILES['/dms/film.webm'] = ['video/webm', Buffer.from(String(film), 'base64')];
    await formOpen();
    dms.stored = 55;
    await pickOpen('tile');
    await choose('#dms-pick-tile', ['film.mp4']);
    await isLayers('2/1/0/1');
    await until(`!!document.querySelector('.dms-video__stage video') && document.querySelector('.dms-video__stage video').readyState >= 2`);
    await click('[data-video-apply]');
    check('a stored video whose poster is sent after «Übernehmen»: the last poster closes ITS dialog only, the form stays', await until(`${VALUE('tile')} === '55'`) && dms.log.includes('pick-video-frame') && await isLayers('1/0/0/0') && await steady('1/0/0/0') && await ev(DFORM_KEPT),
        [await layers(), await ev(`(document.querySelector('#tile [data-media-field-input]')||{}).value`), dms.log]);

    await formOpen();
    await ev(`document.querySelector('[data-z77-popup]').close()`);
    await pickOpen('ptile');
    await choose('#dms-pick-ptile', ['eins.jpg']);
    check('unchanged: a picker on a page: the one shared dialog', await isLayers('1/1/1/0') && await until(READY) && await ev(ROOTS) === 1, [await layers(), await ev(ROOTS)]);
    await click('[data-adjust-apply]');
    check('… and the choice in the field of the page', await until(`${VALUE('ptile')} === '${dms.id}'`, 1500) && await isLayers('0/0/0/0'), [await ev(VALUE('ptile')), await layers()]);

    // «Übernehmen» takes its time and the person closes the dialog meanwhile: the late answer.
    const DIALOG_READY = { 'eins.jpg': READY, 'film.mp4': `!!document.querySelector('[data-video-zone] form.is-scripted')` };
    const APPLY = { 'eins.jpg': '[data-adjust-apply]', 'film.mp4': '[data-video-apply]' };
    const lateApply = async (id, name, stacked) => {
        await pickOpen(id);
        await choose('#dms-pick-' + id, [name]);
        await until(`${DIALOGS} === ${stacked ? 2 : 1} && ${DIALOG_READY[name]}`);
        await sleep(200);
        dms.wait = { 'adjust-apply': 1500, 'pick-video-apply': 1500 };
        await click(APPLY[name]);
        await sleep(200);
        await esc();
        await until(`${DIALOGS} === ${stacked ? 1 : 0}`, 800);
    };
    for (const name of ['eins.jpg', 'film.mp4']) {
        const what = name === 'eins.jpg' ? '«Bild anpassen»' : '«Video zuordnen»';
        await formOpen();
        await lateApply('tile', name, true);
        const during = await layers();
        await until(`${WINDOWS} === 0`);
        check(what + ' closed while its «Übernehmen» runs: the late answer leaves the form with its input, the element is chosen', during === '1/1/0/0' && await steady('1/0/0/0') && await ev(DFORM_KEPT) && await ev(VALUE('tile')) !== '' && await ev(ASKED) === 0,
            [during, await layers(), await ev(`(document.querySelector('#tile [data-media-field-input]')||{}).value`)]);
        await formOpen();
        await lateApply('tile', name, true);
        await choose('#dms-pick-tile', [name]);
        const next = name === 'eins.jpg' ? '2/1/1/0' : '2/1/0/1';
        const second = await isLayers(next, 1000);
        const answered = dms.log.length;
        await sleep(1800);
        check('… the dialog of the next file, opened meanwhile, stays open over its picker, nothing is chosen for it', second && await layers() === next && await ev(VALUE('tile')) === '' && await ev(DFORM_KEPT), [second, await layers(), dms.log.slice(answered)]);
        await formOpen();
        await ev(`document.querySelector('[data-z77-popup]').close()`);
        await lateApply('ptile', name, false);
        check('… over a page: nothing but the choice happens', await until(`${VALUE('ptile')} !== ''`) && await isLayers('0/0/0/0') && await ev(ROOTS) === 1, [await layers(), await ev(VALUE('ptile'))]);
        // The Drive's own upload: no picker, no window; its answers keep `close-modal`.
        await formOpen();
        await ev(`document.querySelector('[data-z77-popup]').close(); true`);
        await ev(`_Z77.core.fetch.handleEnvelope({ status: 'success', commands: ['chunk-upload', 'image-adjust', 'video-assign'].map(function (n) { return { action: 'load-script', src: '/assets/dms/js/documents/' + n + '.js' }; }) }, '/x')`);
        await until(`!!(_Z77.dms && _Z77.dms.collect && _Z77.scriptInit['dms-video-assign'])`);
        await ev(name === 'eins.jpg' ? `_Z77.core.fetch.handleEnvelope({ status: 'success', commands: [{ action: 'dms-adjust', id: 5, url: '/backend/documents/drive/adjust' }] }, '/x')`
            : `_Z77.core.fetch.handleEnvelope({ status: 'success', commands: [{ action: 'dms-video', id: 'a'.repeat(32), url: '/backend/documents/drive/pick-video?folder=21' }] }, '/x')`);
        const drive = await isLayers(name === 'eins.jpg' ? '1/0/1/0' : '1/0/0/1') && await until(DIALOG_READY[name]);
        await click(APPLY[name]);
        check('unchanged: ' + what + ' in the Drive closes after «Übernehmen»', drive && await isLayers('0/0/0/0') && await ev(ROOTS) === 1, [drive, await layers()]);
    }

    // The picker is gone before its dialog arrives: nothing opens, the form is not touched.
    const FLASHES = `document.getElementById('flash-messages').textContent`;
    const alone = async (label, asked) => {
        const before = await layers();
        await sleep(2300);
        check(label, before === '1/0/0/0' && await layers() === '1/0/0/0' && await ev(DFORM_KEPT) && await ev(ASKED) === 0 && dms.log.includes(asked), [before, await layers(), await ev(ASKED), dms.log]);
    };
    const escTwice = async () => { await sleep(200); await esc(); await sleep(200); await esc(); await sleep(200); };
    await formOpen();
    await pickOpen('tile');
    dms.wait = { 'pick-upload': 1500 };
    await choose('#dms-pick-tile', ['eins.jpg']);
    await sleep(300);
    await esc();
    await sleep(200);
    await alone('the picker closed while a picture uploads: no «Bild anpassen», the form stays', 'pick-upload');
    await click('#tile2 [data-media-field-pick]');
    dms.wait = {};
    await isLayers('1/1/0/0');
    await until(`!!document.querySelector('#dms-pick-tile2 form.is-scripted')`);
    await click('#dms-pick-tile2 .be-switch__track');
    await choose('#dms-pick-tile2', ['zwei.jpg']);
    check('… a later upload in a picker of the same form asks for its own picture only', await isLayers('2/1/1/0') && await until(READY) && String(await ev(ADJUST_TITLE)).indexOf(' von ') === -1, [await layers(), await ev(ADJUST_TITLE)]);
    await formOpen();
    await pickOpen('tile');
    dms.wait = { 'pick-chunk-stage': 1500 };
    await choose('#dms-pick-tile', ['film.mp4']);
    await sleep(300);
    await esc();
    await sleep(200);
    await alone('… while a film uploads: no «Video zuordnen», the form stays', 'pick-chunk-stage');
    check('… and it is said that the film is not saved', String(await ev(FLASHES)).includes('Video nicht gespeichert.'), await ev(FLASHES));
    for (const [name, action] of [['eins.jpg', 'adjust'], ['film.mp4', 'pick-video']]) {
        await formOpen();
        await pickOpen('tile');
        dms.wait = { [action]: 1500 };
        await choose('#dms-pick-tile', [name]);
        for (let n = 0; n < 60 && !dms.log.includes(action); n++) await sleep(50);
        await sleep(200);
        await esc();
        await sleep(200);
        await alone('… while the dialog itself is on its way (' + name + ')', action);
    }
    const runOfTwo = async () => {
        await formOpen();
        await pickOpen('tile');
        await choose('#dms-pick-tile', ['eins.jpg', 'zwei.jpg']);
        await isLayers('2/1/1/0');
        await until(READY);
        await sleep(200);
    };
    await runOfTwo();
    dms.wait = { 'adjust-apply': 1500 };
    await click('[data-adjust-apply]');
    await escTwice();
    await alone('dialog and picker closed while «Übernehmen» runs, a next picture follows: nothing opens, the form stays', 'adjust-apply');
    await runOfTwo();
    dms.wait = { adjust: 1500 };
    await click('[data-adjust-next]');
    await escTwice();
    await alone('… while «Nächstes Bild» is on its way', 'adjust');
    await runOfTwo();
    dms.wait = { 'adjust-apply': 1500 };
    await click('[data-adjust-apply]');
    await sleep(200);
    await esc();
    await sleep(2300);
    check('only the dialog closed, the picker stands: the next picture comes, as before', await layers() === '2/1/1/0' && String(await ev(ADJUST_TITLE)).includes('2 von 2') && await ev(DFORM_KEPT), [await layers(), await ev(ADJUST_TITLE)]);
    await runOfTwo();
    dms.wait = { 'adjust-apply': 2500 };
    await click('[data-adjust-apply]');
    await sleep(200);
    await esc();
    await isLayers('1/1/0/0');
    await choose('#dms-pick-tile', ['drei.jpg']);
    await isLayers('2/1/1/0', 1500);
    const third = await ev(`document.querySelector('dialog[open] [data-dms-adjust] input[name="id"]').value`);
    await sleep(3000);
    check('… and does not replace the dialog of a picture uploaded meanwhile', third === String(dms.id) && await ev(`document.querySelector('dialog[open] [data-dms-adjust] input[name="id"]').value`) === third, [third, await layers(), await ev(ADJUST_TITLE)]);
    dms.wait = {};
    await esc();
    check('… it follows after that one', await until(`String(${ADJUST_TITLE}).indexOf('2 von 2') > 0`) && await isLayers('2/1/1/0'), [await layers(), await ev(ADJUST_TITLE)]);
    for (const answer of ['stale', 'conflict']) {
        await formOpen();
        await pickOpen('tile');
        await choose('#dms-pick-tile', ['film.mp4']);
        await isLayers('2/1/0/1');
        await until(DIALOG_READY['film.mp4']);
        await sleep(200);
        dms.applyNext = [answer];
        dms.wait = { 'pick-video-apply': 1500 };
        await click('[data-video-apply]');
        await escTwice();
        await alone('«Video zuordnen» and picker closed while «Übernehmen» runs, the answer is «' + answer + '»: nothing opens, the form stays', 'pick-video-apply');
        check('… and it is said that the video is not saved', String(await ev(FLASHES)).includes('Video nicht gespeichert.'), await ev(FLASHES));
    }
    await formOpen();
    await pickOpen('tile');
    await choose('#dms-pick-tile', ['film.mp4']);
    await isLayers('2/1/0/1');
    await until(DIALOG_READY['film.mp4']);
    await sleep(200);
    dms.applyNext = ['stale'];
    dms.wait = { 'pick-video': 1500 };
    await click('[data-video-apply]');
    await escTwice();
    await alone('… while the window is on its way to be drawn anew', 'pick-video-discard');

    // The Drive: a queue over no picker, and a form of the Drive opened meanwhile.
    await formOpen();
    await ev(`document.querySelector('[data-z77-popup]').close(); _Z77.core.fetch.handleEnvelope({ status: 'success', commands: [{ action: 'load-script', src: '/assets/dms/js/documents/image-adjust.js' }] }, '/x')`);
    await until(`!!(_Z77.dms && _Z77.dms.collect)`);
    await ev(`_Z77.core.fetch.handleEnvelope({ status: 'success', commands: [5, 6].map(function (id) { return { action: 'dms-adjust', id: id, url: '/backend/documents/drive/adjust' }; }) }, '/x')`);
    await isLayers('1/0/1/0');
    await until(READY);
    await click('[data-adjust-apply]');
    check('unchanged: the Drive\'s queue goes on in its one dialog', await until(`String(${ADJUST_TITLE}).indexOf('2 von 2') > 0 && ${READY}`) && await layers() === '1/0/1/0' && await ev(ROOTS) === 1, [await layers(), await ev(ADJUST_TITLE)]);
    await esc();
    await isLayers('0/0/0/0');
    await ev(`_Z77.core.fetch.handleEnvelope({ status: 'success', commands: [5, 6].map(function (id) { return { action: 'dms-adjust', id: id, url: '/backend/documents/drive/adjust' }; }) }, '/x')`);
    await isLayers('1/0/1/0');
    await until(READY);
    dms.wait = { 'adjust-apply': 1500 };
    await click('[data-adjust-apply]');
    await sleep(200);
    await esc();
    await isLayers('0/0/0/0');
    await ev(`_Z77.core.popup.show('<form id="other" data-dirty="clean"><input id="otherfield" name="n" value="getippt"></form>', '/x')`);
    await sleep(2300);
    check('a form opened in the Drive meanwhile is not replaced by the next picture', await ev(`!!document.getElementById('otherfield')`) && await layers() === '1/0/0/0', await layers());
    dms.wait = {};
    await esc();
    check('… which follows when that form is closed', await isLayers('1/0/1/0'), await layers());

    console.log('19 the website\'s page editor: the same in its iframe (popup stack stage 3)');
    dms.wait = {};
    const SLOT_URL = '/backend/content/content/slot';
    FILES['/content-edit.js'] = ['application/javascript', readFileSync(join(ROOT, 'packages/module-frontend/res/assets/js/content-edit.js'))];
    FILES['/slot.js'] = ['application/javascript', readFileSync(join(ROOT, 'packages/module-backend/res/assets/js/content/slot.js'))];
    FILES['/editor.css'] = ['text/css', readFileSync(join(ROOT, 'packages/module-backend/res/assets/css/content/editor.css'))];
    const slotPage = (main) => ['text/html; charset=utf-8', dmsTpl({ tpl: 'bare', main,
        head: '<meta charset="utf-8"><meta name="csrf-token" content="x">' + ['base', 'editor'].map((n) => '<link rel="stylesheet" href="/' + n + '.css">').join(''),
        jsFooter: ['core', 'upload', 'slot'].map((n) => '<script src="/' + n + '.js" defer></script>').join('') + '<script src="/assets/dms/js/documents/media-field.js" defer></script>' })];
    const SLOT_FORM = '<form class="ce-slot" id="slotform" data-fetch-post="' + SLOT_URL + '"><div class="be-modal__header"><h2 class="be-modal__title">Bearbeiten: Kopf</h2></div>'
        + '<div class="be-modal__body"><input id="slottext" name="text" value="Muster"><input id="slotuses" name="uses">' + dmsTpl({ tpl: 'field', id: 'tile', slot: 21 }) + dmsTpl({ tpl: 'field', id: 'tile2', slot: 21 })
        + '<button type="button" id="slotpop" popovertarget="slotpopover">Auswahl</button><div id="slotpopover" popover>offen</div></div></form>';
    FILES[SLOT_URL] = slotPage(SLOT_FORM);
    FILES['/site.html'] = ['text/html; charset=utf-8', '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"></head><body><div id="slotarea" style="height:300px" data-content-edit="' + SLOT_URL + '?slug=home&language=de&variant=&slot=kopf" data-content-edit-label="Kopf">Kopf</div><script src="/content-edit.js"></script></body></html>'];
    const EDITOR = `document.querySelectorAll('.z77-ce-modal').length`;
    const editorIs = async (n) => { await sleep(200); return await ev(EDITOR, true) === n; };
    const SLOT_KEPT = `(function(){var f=document.getElementById('slotform'), t=document.getElementById('slottext'); return !!f && f===window.__form && t.value.length===7 && t.value.indexOf('x')>=0;})()`;
    const editorOpen = async () => {
        inFrame = false;
        Object.assign(dms, { stored: 0, there: 0, copies: 0, applyNext: [], windowFails: false, wait: {}, log: [] });
        await send('Page.navigate', { url: BASE + '/site.html' });
        await until(`document.readyState === 'complete' && !!document.querySelector('.z77-ce-btn')`);
        await click('.z77-ce-btn');
        inFrame = true;
        await until(`!!(document.readyState === 'complete' && window._Z77 && _Z77.upload && _Z77.dmsMediaField && document.getElementById('slotform'))`);
        await ev(`window.__asked = []; window.__answer = true; window.confirm = function (m) { window.__asked.push(m); return window.__answer; }; window.__form = document.getElementById('slotform'); true`);
        await click('#slottext');
        await send('Input.insertText', { text: 'x' });
    };
    const state = async () => [await layers(), await ev(EDITOR, true), await ev(SLOT_KEPT)];

    await editorOpen();
    check('the editor stands in its frame, a text is changed', await ev(SLOT_KEPT) && await editorIs(1) && await ev(ROOTS) === 1, [await state(), await ev(ROOTS)]);
    check('… its popup is the page itself, and so is the body a command names', await ev(`document.querySelector('[data-z77-popup]').tagName === 'MAIN' && _Z77.core.popup.root().tagName === 'MAIN' && _Z77.core.popup.find('[data-z77-popup-body]').contains(document.getElementById('slotform'))`));
    await pickOpen('tile');
    await choose('#dms-pick-tile', ['eins.jpg']);
    check('a picture uploaded in the picker: «Bild anpassen» in front, picker and slot form behind it', await isLayers('1/1/1/0') && await until(READY) && await ev(HIT_IN('[data-dms-adjust]')) && await ev(SLOT_KEPT), await state());
    check('… with its look from the host bundle', await ev(ADJUST_LOOK) === 'ok', await ev(ADJUST_LOOK));
    check('… inside the frame, whole', await ev(`(function(){var d=document.querySelector('dialog[open]'); if(!d) return false; var r=d.getBoundingClientRect(); return r.left>=0&&r.top>=0&&r.right<=innerWidth&&r.bottom<=innerHeight&&r.width>300;})()`),
        await ev(`(function(){var d=document.querySelector('dialog[open]'); if(!d) return null; var r=d.getBoundingClientRect(); return [r.left,r.top,r.right,r.bottom,innerWidth,innerHeight];})()`));
    check('… with the look and the corner controls of the backend\'s dialog, without a copied id', await ev(`(function(){var d=document.querySelector('dialog[open]'); return !!d && d.className==='be-modal' && d.id==='' && !d.hasAttribute('data-z77-popup-pattern') && !!d.querySelector('.be-modal__close[data-popup-close]') && !!d.querySelector('[data-popup-fullscreen]');})()`));
    await click('[data-adjust-apply]');
    check('«Übernehmen»: dialog and picker go, the picture is in the field, the changed text is still there', await isLayers('0/0/0/0') && await until(`${VALUE('tile')} === '${dms.id}'`, 1500) && await ev(SLOT_KEPT) && await editorIs(1), [await state(), await ev(VALUE('tile'))]);
    check('… the dialog is gone from the document, nothing stays inert', await until(`${ROOTS} === 1 && document.querySelectorAll('[inert]').length === 0`, 1000), await ev(ROOTS));
    await pickOpen('tile2');
    await choose('#dms-pick-tile2', ['zwei.jpg', 'drei.jpg']);
    await isLayers('1/1/1/0');
    await until(`String(${ADJUST_TITLE}).indexOf('1 von 2') > 0 && ${READY}`);
    await click('[data-adjust-apply]');
    check('two pictures for a second field: the next one in the same dialog', await until(`String(${ADJUST_TITLE}).indexOf('2 von 2') > 0 && ${READY}`) && await layers() === '1/1/1/0' && await ev(SLOT_KEPT), await state());
    await click('dialog[open] .be-modal__close');
    check('… × closes it only, the picker stays', await isLayers('0/1/0/0') && await editorIs(1) && await ev(SLOT_KEPT), await state());
    await driveTab('tile2');
    await take('tile2', 11);
    check('«Aus dem Drive» → «Übernehmen», standing on that tab: the dialog in front', await isLayers('1/1/1/0') && await until(READY) && await ev(SLOT_KEPT) && dms.copies === 0, await state());
    await esc();
    check('… closed without «Übernehmen»: nothing stored, the picker stays', await isLayers('0/1/0/0') && await steady('0/1/0/0') && dms.copies === 0 && await editorIs(1) && await ev(SLOT_KEPT), [await state(), dms.copies]);
    await take('tile2', 12);
    await isLayers('1/1/1/0');
    await until(READY);
    await click('[data-adjust-apply]');
    check('… applied: that picture is in the field, the first field keeps its own', await until(`!!document.querySelector('#tile2') && ${VALUE('tile2')} === '${dms.id}'`, 1500) && await isLayers('0/0/0/0') && await ev(`!!${VALUE('tile')}`) && await ev(SLOT_KEPT), await state());
    await pickOpen('tile', false);
    await driveTab('tile');
    await take('tile', 11);
    check('… switch off: chosen at once, the picker closes, the editor stays', await isLayers('0/0/0/0') && await until(`${VALUE('tile')} === '${dms.id}'`, 1500) && dms.copies === 2 && await editorIs(1) && await ev(SLOT_KEPT), [await state(), dms.copies]);

    await editorOpen();
    await pickOpen('tile');
    await choose('#dms-pick-tile', ['film.mp4']);
    check('a film: «Video zuordnen» in front, its own upload zone bound', await isLayers('1/1/0/1') && await until(`!!document.querySelector('[data-video-zone] form.is-scripted')`, 1500) && await ev(HIT_IN('[data-dms-video]')) && await ev(SLOT_KEPT), await state());
    dms.applyNext = ['conflict'];
    await click('[data-video-apply]');
    check('… the name is taken: «Video ersetzen» stands over it', await isLayers('1/2/0/1') && await until(HIT_IN('[data-video-overwrite]'), 1000), await state());
    await click('[data-video-overwrite]');
    check('«Überschreiben»: the video is in the field, the changed text is still there', await until(`!!document.querySelector('#tile') && Number(${VALUE('tile')}) > 100`) && await isLayers('0/0/0/0') && await steady('0/0/0/0') && await ev(SLOT_KEPT) && await editorIs(1), await state());

    await editorOpen();
    await pickOpen('tile');
    await esc();
    check('Esc with the picker open closes only the picker, the editor stays', await isLayers('0/0/0/0', 1000) && await editorIs(1) && await ev(SLOT_KEPT), await state());
    await esc();
    check('… the next Esc, with nothing above the form, closes the editor', await editorIs(0));

    await editorOpen();
    await pickOpen('tile');
    await choose('#dms-pick-tile', ['eins.jpg']);
    await isLayers('1/1/1/0');
    await until(READY);
    const framePeel = [];
    for (let i = 0; i < 3; i++) { await esc(); await sleep(250); framePeel.push(await ev(EDITOR, true) ? (await layers()) : 'closed'); }
    check('Esc with «Bild anpassen» open: one layer per press — the dialog, the picker, the editor', framePeel.join(' ') === '0/1/0/0 0/0/0/0 closed', framePeel);

    await editorOpen();
    await ev(`_Z77.core.windows.open('/stackwin.html').then(function () { return _Z77.core.fetch.get('/stackadjust.html'); }).then(function () { return true; })`);
    await until(`!!document.getElementById('crop')`);
    await click('#crop');
    await send('Input.insertText', { text: '2' });
    await ev(`window.__answer = false`);
    await esc();
    await sleep(200);
    check('typed in the dialog in front: Esc asks once, «Abbrechen» keeps every layer and the editor', await ev(ASKED) === 1 && await ev(DIALOGS) === 1 && await ev(WINDOWS) === 1 && await editorIs(1), [await ev(ASKED), await state()]);
    await ev(`window.__answer = true`);
    await esc();
    check('… «OK» closes it only, the focus is back in the window', await until(`${DIALOGS} === 0`, 1000) && await ev(WINDOWS) === 1 && await until(IN_WINDOW, 500) && await editorIs(1), [await state(), await ev(`document.activeElement && document.activeElement.tagName`)]);

    await editorOpen();
    await click('#slotpop');
    await until(`!!document.querySelector(':popover-open')`);
    await esc();
    check('Esc that closes an open popover keeps the editor', await until(`!document.querySelector(':popover-open')`, 1000) && await editorIs(1));
    await ev(`document.getElementById('slotuses').addEventListener('keydown', function (e) { if (e.key === 'Escape') e.preventDefault(); }); true`);
    await click('#slotuses');
    await esc();
    check('… so does one that a control in the form has used', await editorIs(1));

    await editorOpen();
    await pickOpen('tile');
    dms.wait = { adjust: 900 };
    await choose('#dms-pick-tile', ['eins.jpg']);
    for (let i = 0; i < 60 && !dms.log.includes('adjust'); i++) await sleep(50);
    await esc();
    await sleep(1300);
    check('the picker closed before «Bild anpassen» arrives: nothing opens, the form stays', dms.log.includes('adjust') && await layers() === '0/0/0/0' && await ev(SLOT_KEPT) && await editorIs(1), await state());
    dms.wait = {};

    // The website's side: its × and its Esc, pressed with the focus on the page. `HIT_X`: a click on the picker's × lands on the editor's.
    const outside = async (act) => { inFrame = false; await act(); inFrame = true; await sleep(250); };
    const siteEsc = () => outside(async () => { await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: 20, y: 450, button: 'left', clickCount: 1 }); await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: 20, y: 450, button: 'left', clickCount: 1 });
        await ev(`document.activeElement && document.activeElement.blur(); window.focus(); true`); await esc(); });
    const siteX = () => outside(() => click('.z77-ce-close'));
    const outerPeel = async (press, times) => { const seen = []; for (let i = 0; i < times; i++) { await press(); seen.push(await ev(EDITOR, true) ? await layers() + (await ev(SLOT_KEPT) ? '' : ' text lost') : 'closed'); } return seen.join(' '); };
    const X_AT = `(function(){var r=document.querySelector('[data-z77-window] .z77-window__close').getBoundingClientRect(); return [r.left+r.width/2, r.top+r.height/2];})()`;

    await editorOpen();
    await pickOpen('tile');
    const xAt = await ev(X_AT);
    check('the editor\'s × lies over the × of the picker', await ev(`(function(){var f=${FRAME}.getBoundingClientRect(), e=document.elementFromPoint(f.left+${xAt[0]}, f.top+${xAt[1]}); return !!e && e.className==='z77-ce-close';})()`, true), xAt);
    await click('[data-z77-window] .z77-window__close');
    check('… a click there closes the picker only: the editor and the changed text stay', await isLayers('0/0/0/0', 1000) && await editorIs(1) && await ev(SLOT_KEPT), await state());
    await siteX();
    check('… the next one, with nothing above the form, closes the editor', await editorIs(0));

    await editorOpen();
    await pickOpen('tile');
    await siteEsc();
    check('Esc outside the frame with the picker open closes the picker only', await isLayers('0/0/0/0', 1000) && await editorIs(1) && await ev(SLOT_KEPT), await state());
    await siteEsc();
    check('… the next one closes the editor', await editorIs(0));

    for (const [name, press] of [['the editor\'s ×', siteX], ['Esc outside the frame', siteEsc]]) {
        await editorOpen();
        await pickOpen('tile');
        await choose('#dms-pick-tile', ['eins.jpg']);
        await isLayers('1/1/1/0');
        await until(READY);
        const peeled = await outerPeel(press, 3);
        check(name + ' with «Bild anpassen» open: the dialog, the picker, the editor', peeled === '0/1/0/0 0/0/0/0 closed', peeled);
    }

    await editorOpen();
    await ev(`_Z77.core.windows.open('/stackwin.html').then(function () { return _Z77.core.fetch.get('/stackadjust.html'); }).then(function () { return true; })`);
    await until(`!!document.getElementById('crop')`);
    await click('#crop');
    await send('Input.insertText', { text: '2' });
    await ev(`window.__answer = false`);
    await siteX();
    check('typed in the dialog in front: the editor\'s × asks once, «Abbrechen» keeps every layer', await editorIs(1) && await ev(ASKED) === 1 && await ev(DIALOGS) === 1 && await ev(WINDOWS) === 1, [await ev(ASKED), await state()]);

    await editorOpen();
    await ev(`document.getElementById('slotpopover').showPopover(); true`);
    await outside(async () => { await ev(`document.activeElement && document.activeElement.blur(); window.focus(); true`); await esc(); });
    check('Esc outside the frame with a popover open closes the popover, the editor stays', await editorIs(1) && await ev(`!document.querySelector(':popover-open')`));

    await editorOpen();
    await ev(`window.postMessage({ type: 'z77:content-edit-back' }, window.location.origin); true`);
    check('the frame takes the request from the website\'s window only', await editorIs(1));
    await ev(`window.location.href = '/stack.html'; true`);
    await until(`!!(document.readyState === 'complete' && !document.getElementById('slotform') && window._Z77)`);
    await siteX();
    check('another page in the frame (a login after the session ended): × closes the editor as before', await editorIs(0));

    await editorOpen();
    await ev(`_Z77.core.popup.show('<form class="ce-slot" id="again"><input id="againfield" name="text"></form>', '/x')`);
    check('unchanged: with no window over the form an answer (a failed save) replaces the page body in place', await ev(DIALOGS) === 0 && await ev(ROOTS) === 1 && await ev(`!document.getElementById('slotform') && document.querySelector('main').contains(document.getElementById('againfield'))`), await state());
    inFrame = false;
} catch (e) {
    fail++;
    console.log('  FAIL ' + (e && e.message ? e.message : e));
}

console.log(`\n${pass} passed, ${fail} failed`);
try { ws && ws.close(); } catch { /* gone */ }
browser.kill();
server.close();
await sleep(300);
try { rmSync(profile, { recursive: true, force: true }); } catch { /* the browser may still hold a file */ }
process.exit(fail ? 1 : 0);
