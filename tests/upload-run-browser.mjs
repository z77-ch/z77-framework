#!/usr/bin/env node
/*
 * The end of an upload run in a real browser (headless Chrome / Edge over the DevTools protocol, node
 * only, no npm dependency) — UPLOAD-RUN-001, popup-stack-bauplan stage 4. The real `upload.js`,
 * `core.js` and `partials/upload` (rendered by `tests/support/upload-partial.php`); the endpoint is a
 * stand-in that answers by the file's name. Files are chosen in the real file field.
 *
 *   A  the bar and the text have ONE notion of settled: a file cancelled half-way counts full;
 *   B  the closing line beside the bar: what became of a run that stored nothing new, no flash
 *      «0 Dateien hochgeladen»; a mixed run; none after a plain success or a refusal; gone when the next
 *      run starts; a flash says it where the line is not on the screen (the `cell` window closed);
 *   C  a run is judged by its own rows: after a refused file a later good one keeps its commands, its
 *      count and its flash, the refused row stays; within ONE run a refusal still holds them back.
 *
 *   D  the media picker of one folder and a picture that is already there (stage 5), with the real DMS
 *      scripts and templates (`tests/support/dms-dialogs.php`): chosen at once, or after «Bild anpassen»;
 *      several files choose nothing; a refused one says why in its row.
 *
 *   E  «Abbrechen» before the file is sent (UPLOAD-CANCEL-001): while a field provider prepares it, while it
 *      waits for its turn, at the question «Überschreiben?», in a module's transport that does not stop —
 *      the file is not sent (again), its row stays «abgebrochen», the run counts it so.
 *
 * What it cannot prove: any answer of the real endpoints (`tests/dms-media-picker.php` does); in A to C
 * the commands are probes.
 *
 * Needs Chrome or Edge (or Z77_BROWSER=path) and `php` in the path. Exit 2 when one is missing.
 * Run: node tests/upload-run-browser.mjs
 */

import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:http';
import { existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const BROWSER = [process.env.Z77_BROWSER,
    'C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    'C:/Program Files/Microsoft/Edge/Application/msedge.exe', '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/microsoft-edge'].find((p) => p && existsSync(p));
if (!BROWSER) { console.error('upload-run-browser: no browser found, set Z77_BROWSER.'); process.exit(2); }
if (spawnSync('php', ['-v']).status !== 0) { console.error('upload-run-browser: no php in the path.'); process.exit(2); }

function partial(policy) {
    const r = spawnSync('php', [join(ROOT, 'tests/support/upload-partial.php')], { input: JSON.stringify(policy), encoding: 'utf8' });
    if (r.status !== 0 || !r.stdout.includes('data-upload-summary')) throw new Error('partials/upload did not render: ' + r.stdout + r.stderr);
    return r.stdout;
}
const page = (policy) => '<!DOCTYPE html><html lang="de" class="be"><head><meta charset="utf-8"><meta name="csrf-token" content="x"><link rel="stylesheet" href="/base.css"></head>'
    + '<body><div id="flash-messages"></div><main>' + partial({ endpoint: '/run', accept: ['.png'], maxBytes: 20971520, ...policy }) + '</main>'
    + '<script src="/core.js"></script><script src="/upload.js"></script><script src="/probe.js"></script></body></html>';
const held = (attributes) => page({}).replace('data-upload="drop"', 'data-upload="drop" ' + attributes).replace('<script src="/probe.js">', '<script src="/hold.js"></script><script src="/probe.js">');
const posted = [];   // the names that reached the endpoint
const FILES = {
    '/core.js':     ['application/javascript', readFileSync(join(ROOT, 'packages/kernel/shared/res/assets/js/core.js'))],
    '/upload.js':   ['application/javascript', readFileSync(join(ROOT, 'packages/kernel/shared/res/assets/js/upload.js'))],
    '/base.css':    ['text/css', readFileSync(join(ROOT, 'packages/module-backend/res/assets/css/base.css'))],
    // The command a DMS answer would carry (neither `always` nor `replace-html`), and every flash.
    '/probe.js':    ['application/javascript', `window.__ran = []; window.__flashes = [];
        _Z77.core.fetch.registerCommand('probe', function (cmd) { __ran.push(cmd.name); });
        (function () { var show = _Z77.core.flash.show; _Z77.core.flash.show = function (type, text) { __flashes.push(type + ': ' + text); return show.apply(this, arguments); }; })();`],
    '/drop.html':   ['text/html; charset=utf-8', page({})],
    '/single.html': ['text/html; charset=utf-8', page({ multiple: false })],
    '/cell.html':   ['text/html; charset=utf-8', page({ shape: 'cell', label: 'Bild hochladen' })],
    // E: a field provider that is through when the test says so, and a transport that ignores its signal.
    '/hold.js':     ['application/javascript', `window.__held = {}; window.__carried = {};
        _Z77.upload.provider('hold', function (file) { return new Promise(function (go) { __held[file.name] = function () { go({ poster: new Blob(['x'], { type: 'image/jpeg' }) }); }; }); });
        _Z77.upload.transport('deaf', { accepts: function () { return true; }, max: function () { return 20971520; }, send: function (file) { return new Promise(function (go) {
            __carried[file.name] = function () { go({ status: 'ok', commands: [{ action: 'probe', name: file.name }] }); }; }); } });`],
    '/extra.html':  ['text/html; charset=utf-8', held('data-upload-extra="hold"')],
    '/deaf.html':   ['text/html; charset=utf-8', held('data-upload-transport="deaf" data-upload-transport-config="{}"')],
};
// D: the picker over a page, its answers with the commands of the PHP actions.
const DMS_BASE = '/backend/documents/drive/';
const dms = { log: [], fresh: 100 };
function dmsTpl(input) {
    const r = spawnSync('php', [join(ROOT, 'tests/support/dms-dialogs.php')], { input: JSON.stringify(input), encoding: 'utf8' });
    if (r.status !== 0) throw new Error('dms-dialogs.php: ' + r.stdout + r.stderr);
    return r.stdout;
}
for (const name of ['image-adjust', 'media-pick', 'media-field']) FILES['/assets/dms/js/documents/' + name + '.js'] = ['application/javascript', readFileSync(join(ROOT, 'packages/module-dms/res/assets/js/documents/' + name + '.js'))];
FILES['/dms/pic.svg'] = ['image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg" width="1100" height="1600"><rect width="1100" height="1600" fill="#777"/></svg>'];
FILES['/dms/grid'] = ['text/html; charset=utf-8', '<div class="dms-pick__list" data-fetch-region="dms-pick-tile-list" data-fetch-region-src="/dms/grid" data-dms-pick-grid><p>Einträge neu</p></div>'];
FILES['/dms.html'] = ['text/html; charset=utf-8', '<!DOCTYPE html><html lang="de" class="be"><head><meta charset="utf-8"><meta name="csrf-token" content="x"><link rel="stylesheet" href="/base.css"></head>'
    + '<body><div id="flash-messages"></div><div id="messages"></div><main>' + dmsTpl({ tpl: 'field', id: 'tile', slot: 21 }) + '</main>'
    + '<dialog id="z77-popup" class="be-modal" data-z77-popup><div class="be-modal__inner"><button type="button" class="be-modal__close" data-popup-close aria-label="Schliessen">×</button><div class="z77-popup__body" data-z77-popup-body></div></div></dialog>'
    + '<script src="/core.js"></script><script src="/upload.js"></script><script src="/assets/dms/js/documents/media-field.js"></script><script src="/probe.js"></script></body></html>'];
const KNOWN = 'Dieses Bild war schon im Ordner. Was du hier änderst, gilt überall, wo es verwendet wird.';
const REASON = 'Das vorhandene Bild ist hier nicht wählbar: Kein Typ dieses Ordners.';
function dmsRoute(req, res) {
    const u = new URL(req.url, 'http://local');
    const action = u.pathname.slice(DMS_BASE.length), q = u.searchParams, region = 'dms-pick-tile-list';
    const json = (body) => { res.writeHead(200, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ status: 'success', ...body })); };
    const html = (body, commands) => { res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' }); res.end(body + '<script type="application/json" data-z77-envelope>' + JSON.stringify({ commands }) + '</script>'); };
    const load = (name, more = {}) => ({ action: 'load-script', src: '/assets/dms/js/documents/' + name + '.js', ...more });
    const parts = [];
    req.on('data', (c) => parts.push(c));
    req.on('end', () => {
        const raw = Buffer.concat(parts).toString('latin1');
        const field = (name) => (new RegExp('name="' + name + '"\\r\\n\\r\\n([^\\r]*)').exec(raw) || [])[1] || '';
        const body = raw[0] === '{' ? JSON.parse(raw) : {};
        dms.log.push(req.method + ' ' + action + u.search);
        if (action === 'pick' && req.method === 'GET') html(dmsTpl({ tpl: 'pick', target: 'tile', origin: 'page' }), [load('image-adjust'), load('media-pick'), { action: 'bind-upload', selector: '#dms-pick-tile' }]);
        else if (action === 'pick') json({ commands: [{ action: 'close-modal' }, { action: 'set-value', target: '#tile [data-media-field-input]', value: field('doc'), origin: 'page' }] });
        else if (action === 'pick-upload') {
            const name = (/filename="([^"]*)"/.exec(raw) || [])[1] || '?', adjust = field('adjust_each') === '1';
            const there = /^doppelt-(\d+)/.exec(name);
            if (/^verweigert/.test(name)) return json({ status: 'duplicate', data: { name, reason: REASON } });
            const id = there ? Number(there[1]) : ++dms.fresh;
            json({ status: there ? 'duplicate' : 'success', data: { id, name }, commands: [{ action: 'dms-pick-fresh', region, id, adjust },
                ...(adjust ? [{ action: 'dms-adjust', id, url: DMS_BASE + 'adjust?region=' + region, ...(there ? { known: true } : {}) }] : [])] });
        } else if (action === 'adjust') {
            const ids = q.get('ids').split(','), pos = Number(q.get('pos') || 0), known = q.get('known') || '';
            html(dmsTpl({ tpl: 'adjust', ids, pos, region, known, notice: known.split(',').includes(ids[pos]) ? KNOWN : null }), [load('image-adjust', { init: 'dms-image-adjust', scope: '[data-z77-popup-body]' })]);
        } else if (action === 'adjust-preview') json({ data: { original: { url: '/dms/pic.svg', bytes: 900000, cropped: true }, ours: { url: '/dms/pic.svg', bytes: 90000, w: 1100, h: 1600 } } });
        else if (action === 'adjust-apply') {
            const ids = body.ids.split(','), next = ids.indexOf(String(body.id)) + 1;
            json({ commands: next < ids.length ? [{ action: 'dms-adjust-next', id: body.id, url: DMS_BASE + 'adjust?ids=' + body.ids + '&region=' + region + (body.known ? '&known=' + body.known : '') + '&pos=' + next }]
                : [{ action: 'refresh-region', name: region }, { action: 'dms-adjust-close', id: Number(body.id) }, { action: 'dms-adjusted', region, id: Number(body.id) }] });
        } else json({});
    });
}
const ANSWERS = [
    [/^doppelt/, () => ({ status: 'duplicate' })],
    [/^vergeben/, () => ({ status: 'conflict' })],
    [/^abgelehnt/, () => ({ status: 'error', message: 'Der Server nimmt sie nicht' })],
    [/./, (name) => ({ status: 'ok', commands: [{ action: 'probe', name }] })],
];
let wait = 0;
const server = createServer((req, res) => {
    if (req.url.startsWith(DMS_BASE)) { dmsRoute(req, res); return; }
    if (req.url === '/run' && req.method === 'POST') {
        const parts = [];
        req.on('data', (c) => parts.push(c));
        req.on('error', () => { /* cancelled */ });
        req.on('end', () => setTimeout(() => {
            const name = (/filename="([^"]*)"/.exec(Buffer.concat(parts).toString('latin1')) || [])[1] || '?';
            posted.push(name);
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify(ANSWERS.find(([like]) => like.test(name))[1](name)));
        }, wait));
        return;
    }
    const hit = FILES[req.url.split('?')[0]];
    res.writeHead(hit ? 200 : 404, hit ? { 'Content-Type': hit[0] } : {});
    res.end(hit ? hit[1] : undefined);
});
await new Promise((r) => server.listen(0, '127.0.0.1', r));
const BASE = 'http://127.0.0.1:' + server.address().port;

const profile = mkdtempSync(join(tmpdir(), 'z77-upload-run-'));
const browser = spawn(BROWSER, ['--headless=new', '--disable-gpu', '--window-size=1280,900', '--remote-debugging-port=0',
    '--user-data-dir=' + profile, '--no-first-run', 'about:blank'], { stdio: 'ignore' });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

let ws;
let seq = 0;
const pending = new Map();
const send = (method, params = {}) => new Promise((resolve) => { const i = ++seq; pending.set(i, resolve); ws.send(JSON.stringify({ id: i, method, params })); });
async function ev(expr) {
    const r = await send('Runtime.evaluate', { expression: expr, returnByValue: true, awaitPromise: true });
    return r.exceptionDetails ? 'EXC ' + JSON.stringify(r.exceptionDetails.exception && r.exceptionDetails.exception.description) : r.result.value;
}
async function until(expr, ms = 5000) {
    const end = Date.now() + ms;
    while (Date.now() < end) { if (await ev(expr) === true) return true; await sleep(30); }
    return false;
}
async function click(expr) {
    const p = await ev(`(function(){var e=${expr}; if(!e) return null; e.scrollIntoView({block:'center'}); var r=e.getBoundingClientRect(); return [r.left+r.width/2, r.top+r.height/2];})()`);
    if (!Array.isArray(p)) return false;
    for (const type of ['mousePressed', 'mouseReleased']) await send('Input.dispatchMouseEvent', { type, x: p[0], y: p[1], button: 'left', clickCount: 1 });
    return true;
}

let pass = 0;
let fail = 0;
function check(label, ok, got) {
    if (ok) { pass++; console.log('  ok   ' + label); return; }
    fail++;
    console.log('  FAIL ' + label + (got !== undefined ? ' — ' + JSON.stringify(got) : ''));
}

function file(name, bytes = 64) {
    const p = join(profile, name);
    writeFileSync(p, Buffer.alloc(bytes, 1));
    return p;
}
async function open(url) {
    await send('Page.navigate', { url: BASE + url });
    if (!await until(`!!(window.__ran && document.querySelector('form.is-scripted'))`)) throw new Error(url + ' is not bound');
}
async function choose(...files) {
    const doc = await send('DOM.getDocument', {});
    const input = await send('DOM.querySelector', { nodeId: doc.root.nodeId, selector: 'input[type=file]' });
    await ev(`window.__flashes = []; window.__ran = []; true`);
    await send('DOM.setFileInputFiles', { nodeId: input.nodeId, files });
}
const ROW = (name) => `[].slice.call(document.querySelectorAll('.z77-upload-row')).filter(function(r){return r.querySelector('.z77-upload-row__name').textContent===${JSON.stringify(name)};})[0]`;
const STATE = `(function(){var l=document.querySelector('[data-upload-closing]'), c=document.querySelector('[data-upload-count]'), f=document.querySelector('form[data-upload]');
    return {bar: document.querySelector('[data-upload-bar]').style.width, count: c.textContent, line: l && l.getClientRects().length ? l.textContent : '',
        flashes: window.__flashes, ran: window.__ran, busy: f.classList.contains('is-busy')};})()`;
/** Waits for the end of the run (its count says so), then what the person sees. */
async function ended(count) {
    const there = await until(`document.querySelector('[data-upload-count]').textContent === ${JSON.stringify(count)} && !document.querySelector('form[data-upload]').classList.contains('is-busy')`);
    await sleep(100);
    return { there, ...await ev(STATE) };
}
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

try {
    let port = 0;
    let target = null;
    for (let i = 0; i < 150 && !target; i++) {
        try {
            port = port || Number(readFileSync(join(profile, 'DevToolsActivePort'), 'utf8').split('\n')[0]);
            target = (await (await fetch(`http://127.0.0.1:${port}/json/list`)).json()).find((t) => t.type === 'page');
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
    await send('Network.enable');

    console.log('A. the bar and a cancelled file');
    await open('/drop.html');
    const slow = (bytes) => send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: bytes });
    await slow(400 * 1024);
    await choose(file('gross-1.png', 1500000), file('gross-2.png', 1500000));
    const PART = `parseInt(${ROW('gross-1.png')}.querySelector('.z77-upload-row__fill').style.width, 10)`;
    const under = await until(`${PART} > 0 && ${PART} < 80`);
    check('two large files run, the first is under way', under, await ev(PART));
    await click(ROW('gross-1.png') + `.querySelector('.z77-upload-row__cancel')`);
    check('one cancelled: its row says so, the other goes on', await until(`${ROW('gross-1.png')}.classList.contains('z77-upload-row--cancelled')`)
        && await ev(`document.querySelector('[data-upload-count]').textContent`) === '1 von 2 · nicht schliessen', await ev(STATE));
    await slow(-1);
    let s = await ended('2 von 2');
    check('both settled: «2 von 2» and the bar at its end', s.there && s.bar === '100%', s);
    check('the line beside the bar says what became of the two', s.line === '1 hochgeladen, 1 abgebrochen', s);
    check('the flash counts the stored one', same(s.flashes, ['success: Datei hochgeladen']), s.flashes);

    console.log('B. the closing line');
    await open('/drop.html');
    await choose(file('doppelt.png'));
    s = await ended('1 von 1');
    check('one duplicate: «Nichts Neues hochgeladen: 1 schon vorhanden» beside the bar', s.line === 'Nichts Neues hochgeladen: 1 schon vorhanden', s);
    check('… and no flash at all, so none «0 Dateien hochgeladen»', s.there && same(s.flashes, []), s.flashes);
    await sleep(5300);
    check('… it still stands when a flash would have gone', (await ev(STATE)).line === s.line && s.line !== '', await ev(STATE));
    await choose(file('gut.png'));
    s = await ended('1 von 1');
    check('the next run takes it away; a plain success has no line, the flash says it', s.line === '' && same(s.flashes, ['success: Datei hochgeladen']), s);
    wait = 1200;
    await choose(file('doppelt-2.png'), file('langsam.png'));
    await until(`${ROW('langsam.png')}.querySelector('.z77-upload-row__status').textContent.indexOf('100 %') === 0`);
    await click(ROW('langsam.png') + `.querySelector('.z77-upload-row__cancel')`);
    s = await ended('2 von 2');
    wait = 0;
    check('a duplicate and a cancelled one: both are named', s.line === 'Nichts Neues hochgeladen: 1 schon vorhanden, 1 abgebrochen' && same(s.flashes, []), s);
    await choose(file('vergeben.png'));
    await until(`!!document.querySelector('.z77-upload-row__prompt')`);
    await click(`document.querySelectorAll('.z77-upload-row__prompt button')[1]`);
    s = await ended('1 von 1');
    check('«Überschreiben?» — «Nein»: another file has the name, so not «schon vorhanden»', s.line === 'Nichts Neues hochgeladen: 1 nicht überschrieben', s);
    await open('/drop.html');
    await choose(file('abgelehnt.png'));
    s = await ended('1 von 1');
    check('only a refusal: its row and the lasting error flash say it, no line', s.line === '' && same(s.flashes, ['error: 1 Datei nicht übernommen, der Grund steht bei der Datei']), s);
    await open('/cell.html');
    wait = 800;
    await choose(file('doppelt.png'));
    await until(`!!document.querySelector('.z77-window__close')`);
    await click(`document.querySelector('.z77-window__close')`);
    check('the `cell` window closed while the run lasts: a flash says it instead', await until(`window.__flashes.length > 0`)
        && same(await ev(`window.__flashes`), ['info: Nichts Neues hochgeladen: 1 schon vorhanden']), await ev(`window.__flashes`));
    await choose(file('doppelt.png'));
    await until(`!document.querySelector('form[data-upload]').classList.contains('is-busy')`);
    check('… left open, the line stands in it', await until(`(function(){var l=document.querySelector('[data-z77-window] [data-upload-closing]'); return !!l && l.getClientRects().length > 0 && l.textContent === 'Nichts Neues hochgeladen: 1 schon vorhanden';})()`)
        && same(await ev(`window.__flashes`), []), await ev(`window.__flashes`));
    wait = 0;

    console.log('C. a refused file of an earlier run');
    await open('/drop.html');
    await choose(file('notiz.txt'));
    s = await ended('1 von 1');
    check('a wrong type is refused in its row, the run has ended (the zone is not left dimmed)', s.there && !s.busy && s.bar === '100%', s);
    await choose(file('gut.png'));
    s = await ended('1 von 1');
    check('the good one after it: its command runs', same(s.ran, ['gut.png']), s);
    check('… its flash and its count are its own', s.there && same(s.flashes, ['success: Datei hochgeladen']), s);
    check('… the refused row stays, with its reason', await ev(`(function(){var r=${ROW('notiz.txt')}; var m=r.querySelector('.z77-upload-row__message'); return !m.hidden && m.textContent;})()`) === 'nicht erlaubt (.png)');
    await choose(file('abgelehnt.png'), file('gut-2.png'));
    s = await ended('2 von 2');
    check('refused and good in ONE run: the command is held back as before', s.there && same(s.ran, []) && s.flashes.length === 1, s);
    await choose(file('gut-3.png'), file('gut-4.png'));
    s = await ended('2 von 2');
    check('the run after it: both commands, «2 Dateien hochgeladen»', same([...s.ran].sort(), ['gut-3.png', 'gut-4.png']) && same(s.flashes, ['success: 2 Dateien hochgeladen']), s);
    await open('/single.html');
    await choose(file('doppelt.png'));
    await ended('1 von 1');
    await choose(file('gut.png'));
    s = await ended('1 von 1');
    check('one file at a time: the earlier duplicate keeps its own outcome when the next is chosen', same(s.ran, ['gut.png'])
        && await ev(`${ROW('doppelt.png')}.querySelectorAll('.z77-upload-row__status > span')[1].textContent`) === 'identisch, schon vorhanden', s);

    console.log('D. the media picker and a picture that is already in its folder');
    const VALUE = `document.querySelector('#tile [data-media-field-input]').value`;
    const PICKER = `!!document.getElementById('dms-pick-tile')`;
    const DIALOG = `document.querySelector('dialog[open] [data-dms-adjust]')`;
    const NOTICE = `(function(){var n=${DIALOG} && ${DIALOG}.querySelector('.be-form__hint--warn'); return n && n.getClientRects().length ? n.textContent : '';})()`;
    const TITLE = `(${DIALOG} ? ${DIALOG}.querySelector('[data-adjust-title]').textContent : '')`;
    const READY = `!!${DIALOG} && ${DIALOG}.querySelector('[data-adjust-tag="ours"]').textContent !== ''`;
    const picker = async (each) => {
        await send('Page.navigate', { url: BASE + '/dms.html' });
        await until(`!!(window._Z77 && _Z77.upload && _Z77.dmsMediaField && document.readyState === 'complete' && document.getElementById('tile'))`);
        await click(`document.querySelector('#tile [data-media-field-pick]')`);
        await until(`!!(document.querySelector('#dms-pick-tile form.is-scripted') && _Z77.dmsMediaPick && _Z77.dms && _Z77.dms.collect)`);
        if (each) await click(`document.querySelector('#dms-pick-tile .be-switch__track')`);
    };
    const seen = async () => ({ value: await ev(VALUE), picker: await ev(PICKER), title: await ev(TITLE), notice: await ev(NOTICE) });
    await picker(false);
    await choose(file('gut.png'));
    check('a fresh picture, for comparison: chosen, the picker goes', await until(`${VALUE} === '101' && !${PICKER}`), await seen());
    await picker(false);
    await choose(file('doppelt-41.png'));
    check('row 14, switch off: the existing picture is in the field, the picker goes', await until(`${VALUE} === '41' && !${PICKER}`) && !await ev(`!!${DIALOG}`), await seen());
    await picker(true);
    await choose(file('doppelt-41.png'));
    check('row 15, switch on: «Bild anpassen» for the existing picture, nothing chosen yet', await until(READY) && await ev(`${DIALOG}.querySelector('input[name="id"]').value`) === '41' && await ev(VALUE) === '' && await ev(PICKER), await seen());
    check('… its row in the picker says «identisch, schon vorhanden»', await ev(`${ROW('doppelt-41.png')}.querySelectorAll('.z77-upload-row__status > span')[1].textContent`) === 'identisch, schon vorhanden');
    check('… the dialog says that the change shows wherever it is used', await ev(NOTICE) === KNOWN, await seen());
    await click(`document.querySelector('dialog[open] [data-adjust-apply]')`);
    check('… «Übernehmen»: it is in the field, dialog and picker go', await until(`${VALUE} === '41' && !${PICKER} && !${DIALOG}`), await seen());
    await picker(true);
    await choose(file('doppelt-41.png'));
    await until(READY);
    await click(`document.querySelector('dialog[open] [data-popup-close]')`);
    await until(`!${DIALOG}`);
    await sleep(200);
    check('… closed without «Übernehmen»: nothing chosen, the picker stays', await ev(VALUE) === '' && await ev(PICKER) && !await ev(`!!${DIALOG}`), await seen());
    await picker(false);
    await choose(file('doppelt-41.png'), file('neu.png'));
    s = await ended('2 von 2');
    await sleep(200);
    check('a duplicate and a fresh one in ONE run, switch off: nothing chosen, as with two fresh ones', s.there && await ev(VALUE) === '' && await ev(PICKER), await seen());
    await picker(true);
    await choose(file('doppelt-41.png'), file('neu.png'));
    const turns = [];
    for (const n of [1, 2]) {
        await until(`${TITLE}.indexOf('${n} von 2') > 0 && ${READY}`);
        turns.push([await ev(TITLE), await ev(`${DIALOG} && ${DIALOG}.querySelector('input[name="id"]').value`), await ev(NOTICE)]);
        await click(`document.querySelector('dialog[open] [data-adjust-apply]')`);
    }
    await until(`!${DIALOG}`);
    await sleep(200);
    check('… switch on: ONE dialog «1 von 2», «2 von 2», the sentence only at the picture that was there', turns.length === 2 && turns[0][0].includes('1 von 2') && turns[1][0].includes('2 von 2')
        && turns.every((t) => (t[1] === '41') === (t[2] === KNOWN)) && turns.some((t) => t[1] === '41'), turns);
    check('… afterwards nothing is chosen, the picker stays', await ev(VALUE) === '' && await ev(PICKER), await seen());
    await picker(false);
    await choose(file('verweigert.png'));
    s = await ended('1 von 1');
    const why = await ev(`(function(){var r=${ROW('verweigert.png')}, m=r.querySelector('.z77-upload-row__message'); return [r.querySelectorAll('.z77-upload-row__status > span')[1].textContent, m.getClientRects().length ? m.textContent : ''];})()`);
    check('one the server does not let him use: the row keeps its text and says why, nothing is chosen', same(why, ['identisch, schon vorhanden', REASON]) && await ev(VALUE) === '' && await ev(PICKER), [why, await seen()]);
    console.log('E. «Abbrechen» before the file is sent');
    const SAYS = (name) => `${ROW(name)}.querySelectorAll('.z77-upload-row__status > span')[1].textContent`;
    const GONE = (name) => `${ROW(name)}.classList.contains('z77-upload-row--cancelled') && !${ROW(name)}.classList.contains('z77-upload-row--done') && ${SAYS(name)} === 'abgebrochen'`;
    const cancel = (name) => click(ROW(name) + `.querySelector('.z77-upload-row__status .z77-upload-row__cancel')`);
    const through = async (...names) => { for (const name of names) await ev(`__held[${JSON.stringify(name)}](); true`); };
    await open('/extra.html');
    posted.length = 0;
    await choose(file('film.png'));
    check('a file is being prepared, nothing is sent yet', await until(`!!__held['film.png'] && ${SAYS('film.png')} === 'wird vorbereitet'`) && same(posted, []), posted);
    await cancel('film.png');
    s = await ended('1 von 1');
    check('cancelled: the run ends at once, the line counts it as cancelled, no flash', s.there && s.bar === '100%' && s.line === 'Nichts Neues hochgeladen: 1 abgebrochen' && same(s.flashes, []), s);
    await through('film.png');
    await sleep(300);
    s = await ev(STATE);
    check('… the preparation is through: the file is not sent, its row and the line stay', same(posted, []) && await ev(GONE('film.png')) && s.line === 'Nichts Neues hochgeladen: 1 abgebrochen' && same(s.ran, []) && same(s.flashes, []), [posted, await ev(SAYS('film.png')), s]);
    const five = ['a.png', 'b.png', 'c.png', 'd.png', 'e.png'];
    await choose(...five.map((name) => file(name)));
    await until(`Object.keys(__held).length > 1`);
    await sleep(150);
    const first = (await ev(`Object.keys(__held)`)).filter((name) => five.includes(name));
    const waiting = five.filter((name) => !first.includes(name));
    check('five files: some are prepared, the others wait for their turn', first.length > 0 && waiting.length > 1, [first, waiting]);
    await cancel(waiting[waiting.length - 1]);
    await cancel(first[0]);
    check('… one cancelled while it is prepared gives its turn to the next', await until(`!!__held[${JSON.stringify(waiting[0])}]`, 1000), await ev(`Object.keys(__held)`));
    const rest = five.filter((name) => name !== first[0] && name !== waiting[waiting.length - 1]);
    await through(first[0]);
    for (const name of rest) { await until(`!!__held[${JSON.stringify(name)}]`, 1500); await ev(`__held[${JSON.stringify(name)}] && __held[${JSON.stringify(name)}](); true`); }
    s = await ended('5 von 5');
    await sleep(200);
    check('… the two cancelled ones are not sent, the three others are', same([...posted].sort(), rest) && same([...s.ran].sort(), rest), [posted, s]);
    check('… line, flash and rows say so', s.line === '3 hochgeladen, 2 abgebrochen' && same(s.flashes, ['success: 3 Dateien hochgeladen']) && await ev(GONE(first[0])) && await ev(GONE(waiting[waiting.length - 1])), s);
    await open('/drop.html');
    posted.length = 0;
    await choose(file('vergeben.png'));
    await until(`!!document.querySelector('.z77-upload-row__prompt')`);
    await cancel('vergeben.png');
    s = await ended('1 von 1');
    check('«Abbrechen» at the question «Überschreiben?»: the question goes with it', await ev(GONE('vergeben.png')) && await ev(`!document.querySelector('.z77-upload-row__prompt')`) && s.line === 'Nichts Neues hochgeladen: 1 abgebrochen', s);
    await click(`document.querySelector('.z77-upload-row__prompt button')`);
    await sleep(300);
    check('… so no «Ja» can send it after all', same(posted, ['vergeben.png']) && await ev(GONE('vergeben.png')), [posted, await ev(SAYS('vergeben.png'))]);
    await open('/deaf.html');
    await choose(file('teil.png'));
    await until(`!!__carried['teil.png']`);
    await cancel('teil.png');
    await ev(`__carried['teil.png'](); true`);
    s = await ended('1 von 1');
    check('a transport that answers after the cancel: the row stays «abgebrochen», its command does not run', await ev(GONE('teil.png')) && same(s.ran, []) && s.line === 'Nichts Neues hochgeladen: 1 abgebrochen', s);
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
