#!/usr/bin/env node
/*
 * The app's offline queue (module-api app.js, `_Z77.app.queue`) — security review S1 of the
 * app-user sign-in (ADR-058). Offline, node only, no npm dependency: app.js runs in a node `vm`
 * context with an in-memory IndexedDB stub and a fetch stub — just enough for the queue, nothing
 * like a browser.
 *
 *   S1  an entry is stamped with the app user signed in now; flush() sends only the entries of
 *       that app user — the waiting captures of another person (signed in earlier on this
 *       browser) never go out under the new sign-in; an entry without a stamp is foreign too;
 *       nobody signed in = nothing is sent
 *   S2  a queued send names its app user (`X-Z77-App-User`); the server's 409 `app_user_mismatch`
 *       keeps the entry and reloads the page; `me` answering another app user than the queue's
 *       (a sign-in switched in another tab) reloads the page and nothing is sent
 *       (API-QUEUE-OWNER-001)
 *
 * What it cannot prove: the start page's cards and the sign-in redirect — those need a browser.
 * Run: node tests/app-queue.mjs
 */

import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const SOURCE = readFileSync(join(ROOT, 'packages/module-api/res/assets/js/app.js'), 'utf8');

let pass = 0;
let fail = 0;
function check(label, ok, got) {
    if (ok) { pass++; console.log('  ok   ' + label); }
    else { fail++; console.log('  FAIL ' + label + (got !== undefined ? '\n       got: ' + JSON.stringify(got) : '')); }
}

/** An IndexedDB that keeps two object stores in memory; requests answer on the next tick. */
function fakeIndexedDB() {
    const data = { kv: new Map(), queue: new Map() };
    const later = (fn) => setTimeout(fn, 0);
    const request = (result) => {
        const req = { result: undefined, onsuccess: null };
        later(() => { req.result = result(); if (req.onsuccess) req.onsuccess(); });
        return req;
    };
    const db = {
        objectStoreNames: { contains: () => true },
        transaction(name) {
            const tx = { oncomplete: null, onerror: null, onabort: null, error: null };
            const map = data[name];
            tx.objectStore = () => ({
                get: (key) => request(() => map.get(key)),
                put: (value, key) => request(() => { map.set(key !== undefined ? key : value.key, structuredClone(value)); }),
                delete: (key) => request(() => { map.delete(key); }),
                clear: () => request(() => { map.clear(); }),
                getAll: () => request(() => [...map.values()].map((v) => structuredClone(v)))
            });
            setTimeout(() => setTimeout(() => { if (tx.oncomplete) tx.oncomplete(); }, 0), 0);
            return tx;
        }
    };
    return {
        data,
        open() {
            const req = { result: db, onsuccess: null, onerror: null, onupgradeneeded: null };
            later(() => { if (req.onsuccess) req.onsuccess(); });
            return req;
        }
    };
}

function boot() {
    const sent = [];
    const idb = fakeIndexedDB();
    const document = {
        body: { getAttribute: () => '' }, // no page: the shell does not start itself
        querySelector: () => null,
        querySelectorAll: () => [],
        addEventListener: () => {},
        dispatchEvent: () => {}
    };
    const window = { indexedDB: idb, setTimeout, clearTimeout, location: { replace: (url) => sent.push('redirect ' + url) } };
    const ctx = {
        window, document, console, setTimeout, structuredClone,
        CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init && init.detail; } },
        FormData: class { constructor() { this.parts = []; } append(k, v) { this.parts.push([k, v]); } },
        Blob: class { constructor(parts, opts) { this.parts = parts; this.type = opts && opts.type; } },
        fetch: (url, init) => {
            sent.push(init.headers['Idempotency-Key']);
            return Promise.resolve({ status: 200, headers: { get: () => null }, json: () => Promise.resolve({ ok: true }) });
        },
        navigator: { onLine: true }
    };
    vm.createContext(ctx);
    vm.runInContext(SOURCE, ctx);
    return { app: vm.runInContext('_Z77.app', ctx), sent, idb };
}

const entry = (key, created) => ({ key, screen: 'receipt', endpoint: 'receipts', fields: { amount: '1.00' }, file: null, created, state: 'waiting' });

console.log('S1. the queue belongs to the browser, an entry to its app user');
{
    const { app, sent, idb } = boot();
    app.queue.owner('7');
    await app.queue.add(entry('k-anna-1', 1));
    check('S1a add() stamps the entry with the app user signed in now', idb.data.queue.get('k-anna-1')?.appUser === '7', idb.data.queue.get('k-anna-1'));

    // Bert signs in on the same browser; Anna's capture is still waiting.
    app.queue.owner('9');
    await app.queue.add(entry('k-bert-1', 2));
    idb.data.queue.set('k-legacy', entry('k-legacy', 0)); // waiting from before the stamp existed
    await app.queue.flush();
    check('S1b flush() sends only the entries of the app user signed in now — Anna\'s capture does not go out under Bert',
        JSON.stringify(sent) === JSON.stringify(['k-bert-1']), sent);
    check('S1c … the foreign entries stay waiting (to be discarded), Bert\'s is gone (confirmed)',
        idb.data.queue.has('k-anna-1') && idb.data.queue.has('k-legacy') && !idb.data.queue.has('k-bert-1'), [...idb.data.queue.keys()]);
    check('S1d isMine(): Anna\'s and the unstamped entry are foreign to Bert',
        !app.queue.isMine(idb.data.queue.get('k-anna-1')) && !app.queue.isMine(idb.data.queue.get('k-legacy')));

    // Anna signs in again: her capture goes now.
    app.queue.owner('7');
    await app.queue.flush();
    check('S1e back under Anna, her capture goes out — the unstamped one still never', sent.at(-1) === 'k-anna-1' && !sent.includes('k-legacy'), sent);

    app.queue.owner(null);
    const before = sent.length;
    await app.queue.add(entry('k-none', 3));
    await app.queue.flush();
    check('S1f nobody signed in: nothing is sent', sent.length === before, sent);
}

/**
 * The start page's shell with its queue (API-QUEUE-OWNER-001): `me` answers what `meAs.id` says,
 * a POST answers `postAnswer`. Records the POSTs (key + X-Z77-App-User) and the redirects.
 */
function bootShell() {
    const posts = [];
    const redirects = [];
    const docHandlers = {};
    const meAs = { id: '7' };
    let postAnswer = { status: 200, body: { ok: true } };
    const idb = fakeIndexedDB();
    const document = {
        body: { getAttribute: (name) => (name === 'data-app-page' ? 'start' : '') },
        visibilityState: 'visible',
        querySelector: () => null,
        querySelectorAll: () => [],
        addEventListener: (type, fn) => { (docHandlers[type] = docHandlers[type] || []).push(fn); },
        dispatchEvent: () => {}
    };
    const window = {
        indexedDB: idb, setTimeout, clearTimeout,
        setInterval: () => 0, // the 30 s flush is driven by hand here
        addEventListener: () => {},
        location: { replace: (url) => redirects.push(url) }
    };
    const ctx = {
        window, document, console, setTimeout, structuredClone,
        CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init && init.detail; } },
        FormData: class { constructor() { this.parts = []; } append(k, v) { this.parts.push([k, v]); } },
        Blob: class { constructor(parts, opts) { this.parts = parts; this.type = opts && opts.type; } },
        fetch: (url, init) => {
            if (init.method === 'GET') {
                const body = { device: { id: '3', label: 'Phone', owner: 'X', appUser: meAs.id, scopes: [] } };
                return Promise.resolve({ status: 200, headers: { get: () => null }, json: () => Promise.resolve(body) });
            }
            posts.push({ key: init.headers['Idempotency-Key'], appUser: init.headers['X-Z77-App-User'] });
            return Promise.resolve({ status: postAnswer.status, headers: { get: () => null }, json: () => Promise.resolve(postAnswer.body) });
        },
        navigator: { onLine: true }
    };
    vm.createContext(ctx);
    vm.runInContext(SOURCE, ctx);
    return {
        app: vm.runInContext('_Z77.app', ctx), idb, posts, redirects, meAs,
        answerPost: (a) => { postAnswer = a; },
        fire: (type) => (docHandlers[type] || []).forEach((fn) => fn())
    };
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 50));

console.log('S2. the queue names its app user; a sign-in switched elsewhere stops it (API-QUEUE-OWNER-001)');
{
    const { app, idb, posts, redirects, meAs, answerPost } = bootShell();
    await settle(); // start(): me → app user 7 owns the queue
    idb.data.queue.set('k-x-1', { ...entry('k-x-1', 1), appUser: '7' });
    await app.queue.flush();
    check('S2a a queued send names the entry\'s app user (X-Z77-App-User)',
        posts.length === 1 && posts[0].key === 'k-x-1' && posts[0].appUser === '7', posts);

    // The server finds the cookie signed in as another app user: 409 app_user_mismatch.
    idb.data.queue.set('k-x-2', { ...entry('k-x-2', 2), appUser: '7' });
    answerPost({ status: 409, body: { error: { code: 'app_user_mismatch', message: '' } } });
    await app.queue.flush();
    check('S2b 409 app_user_mismatch: the entry stays untouched in the queue (not refused, not removed)',
        idb.data.queue.get('k-x-2')?.state === 'waiting' && !idb.data.queue.get('k-x-2')?.error, idb.data.queue.get('k-x-2'));
    check('S2c … the page starts anew, and nothing is anybody\'s any more (no second send)',
        redirects.includes('/app/') && app.queue.ownerId() === null && posts.length === 2, { redirects, posts });
}
{
    const { app, idb, posts, redirects, meAs, fire } = bootShell();
    await settle(); // owner 7
    idb.data.queue.set('k-x-3', { ...entry('k-x-3', 3), appUser: '7' });
    meAs.id = '9';               // signed in as another app user in another tab
    fire('visibilitychange');    // back in front → recheck()
    await settle();
    await app.queue.flush();
    check('S2d `me` answers another app user after owner 7: recheck reloads the page and flush sends nothing',
        redirects.includes('/app/') && posts.length === 0 && idb.data.queue.has('k-x-3'), { redirects, posts });
    const allowed = await app.shell.allows('receipt.capture');
    check('S2e … and allows() says no (reload, no action under the other sign-in)', allowed === false && posts.length === 0);
}

console.log(`\n${pass} passed, ${fail} failed`);
process.exit(fail === 0 ? 0 : 1);
