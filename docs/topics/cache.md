# cache

2026-12-12

## entry

1. `packages/kernel/core/src/Libraries/CacheManager.php` — facade exposing `data()`, `page()` + `generatedPhp()`
2. `packages/kernel/core/src/Libraries/Cache/DataCache.php` — APCu-backed key-value store
3. `packages/kernel/core/src/Routing/PageCachePolicy.php` — decides if a response can be cached

## file map

SOURCE=/packages/kernel/core/src/Libraries/CacheManager.php
SOURCE=/packages/kernel/core/src/Libraries/Cache/DataCache.php
SOURCE=/packages/kernel/core/src/Libraries/Cache/PageCache.php
SOURCE=/packages/kernel/core/src/Libraries/Cache/GeneratedPhpCache.php
SOURCE=/packages/kernel/core/src/Routing/PageCachePolicy.php
SOURCE=/packages/kernel/core/src/Routing/PageCacheDecision.php
SOURCE=/packages/kernel/core/src/Routing/PageCachePolicyMode.php
SOURCE=/packages/kernel/core/src/Http/Response/CacheMode.php
SOURCE=/packages/kernel/core/src/Http/Response/PageCacheStatus.php
SOURCE=/packages/kernel/core/src/Http/Response/Etag.php
SOURCE=/packages/kernel/core/src/Http/Response/HtmlResponse.php
SOURCE=/tests/apcu-stamp.php
SOURCE=/tests/page-cache.php

## mental model

Three independent pools behind one facade. `DataCache` is an APCu-backed key-value store for application data; `PageCache` is full-page HTML on disk; `GeneratedPhpCache` owns the directories of compiled PHP files other packages `include()` (Doctrine's metadata cache under `var/cache/doctrine/`, ADR-039 decision 11). `CacheManager` exposes them via `data()`, `page()` and `generatedPhp()`.

- `DataCache` batches writes into a local array and flushes to APCu once at request end via `flush()` — only while the pool's generation is still the one the request started with (CACHE-FLUSH-001); every APCu value carries that generation, and a read of another generation is a miss (CACHE-GEN-ENVELOPE-001).
- `GeneratedPhpCache` writes nothing itself: a package asks `dir($name)` for its directory (`$name` listed in `GeneratedPhpCache::DIRS`, today `doctrine`) and compiles into it; `clearAll()` calls `opcache_invalidate($file, true)` for every file FIRST — while the file still exists at that path; OPcache resolves the path through `realpath()`, and invalidating after `unlink()` leaves the compiled copy in place (verified with `opcache.validate_timestamps = 0`, harness B10–B12) — then moves the directory aside with one atomic `rename()` and deletes the moved tree, so a web request compiling metadata at the same moment writes into a fresh tree and a file that vanished meanwhile is not an error. A registered directory that is a symlink is refused (never delete outside `var/cache`); a directory that does not exist is a no-op, so «Cache leeren» works on an installation without the Doctrine package. Never `opcache_reset()` (shared hosting). Invalidation reaches the calling process tree's OPcache only — from the backend the one that matters, from the CLI usually none (persistence-doctrine.md DOCTRINE-CACHE-001). Release-local like the rest of `var/cache`.
- `PageCache` is auto-skipped in DEBUG, for editor and admin sessions (role >= EDITOR, ADR-045), while a flash or message waits for the visitor's next page (CACHE-FLASH-001), for non-GET/HEAD, for query strings, for a content preview (`ContentPreview::key()`), for requests carrying content slugs (the `PageIdentity` has no slug dimension), and in Fetch mode.
- Storing `null` in `DataCache` is forbidden — indistinguishable from a miss.
- `cachePersist` is always `false` in bootstrap config.

## DataCache

```php
$cache->get('ClassName', ['k1','k2']);             // null = miss
$cache->set('ClassName', ['k1'], $val, cachePersist: true);
$cache->flush();                                    // writes APCu, called at request end
$cache->clear('ClassName');
```

Key format: `Z77-apcu-pool-{hash}::{ClassName}::{k1}::{k2}` — `{hash}` = first 12 hex of `md5(ABS_BASE_PATH)`, one pool per installation AND per release (`ABS_BASE_PATH` is the resolved `releases/<name>`). Each component is `rawurlencode()`d — lossless (`a/b` and `a_b` are two keys) and a `:` becomes `%3A`, so a component cannot forge the `::` that `clear()` matches on (CACHE-KEY-ENCODE-001; until 2026-12-12 every other byte became `_`). No config key: the former bootstrap default `apcuCachePrefix` was never read and was removed 2026-11-15 (`tests/apcu-stamp.php` section 6)
Layers: local array → APCu

### no write-back of a stale read (the generation)

`flush()` runs at request end, long after the values were read. A request that read the DMS ACL index while another request revoked a grant (entity write → `clearAllApcu()`) used to store the old index again, and the revoked right lived on for the TTL. The pool therefore carries a **generation** (`{pool}::__generation`, a random token):

- the constructor remembers the generation the request starts with (one `apcu_add` + `apcu_fetch`);
- every `clear()` — class-level too — replaces it FIRST, then lists and deletes the keys;
- `flush()` writes only while the generation is unchanged, and deletes what it wrote when the generation changed during the writes (a key written after the clear's listing survived it);
- a request that cleared the pool itself (`clearAllApcu()`, the stamp sync) drops its in-process tiers with it and adopts the new generation, so what it reads afterwards is written as usual.

An evicted generation key counts as changed for a request in flight (it writes nothing) and is created again by the next one.

The fence on the writer is not enough on its own: a clear() replaces the generation BEFORE it deletes the keys, so a request starting in that gap would still read the old entries — and derive a new value (an effective right) from a revoked index, under a key the wipe has already passed. Therefore every APCu value is an **envelope** `['g' => generation, 'v' => value]`, and `get()` takes it only when `g` is the request's generation: an entry of another generation, or a value without an envelope (written before 2026-12-12), is a miss (CACHE-GEN-ENVELOPE-001). There is no write-back of a stale read and no read across generations. The retraction loop in `flush()` stays — it now only cleans up. Harness: `tests/apcu-stamp.php` section 7 (7g–7i the envelope).

### cross-process invalidation (the stamp)

APCu is per process tree: PHP-FPM has one pool, every CLI run (cron, `z77-run`, installer, harness) has its own that dies with the process. `apcu_delete()` from the CLI never reaches the FPM pool. The bridge is a file both sides see: `var/lib/apcu.stamp` — in the **shared** `var/lib` since 2026-12-12 (ADR-035 amendment, CACHE-STAMP-SHARED-001): the stamp follows the data, not the code. The pools stay per release, but every release writes the same shared `data/`; a write on the staging release, a cron on any release, or a rollback onto an old release whose pool is still warm must invalidate every release's pool. From 2026-09-01 to 2026-12-12 the stamp sat in the release-local `var/cache` and reached only its own release. `CacheManager::setCacheDir()` derives the path (`var/cache` → sibling `var/lib`) and creates `var/lib` when it is missing; in the release layout `deploy.php` makes it a link to `shared/var/lib`.

- `clearAllApcu()` wipes the caller's pool **and** touches the stamp — strictly monotonic (`max(now, mtime+1)`), because `filemtime` has one-second resolution.
- Two invalidators may still compute the same stamp value (read, compute, touch, no lock). Harmless: each one's data write precedes its stamp read, so a pool that synced to that value after the first touch reads data that already holds the second write, and an invalidator that read the stamp after the first touch computes a higher value (EXT-CACHE-02 part 1, owner 2026-12-12: not a bug).
- A touch that fails (an unwritable or dangling `var/lib`) does not stop the request — the data write already succeeded — but raises one `E_USER_WARNING` per process naming the stamp path: the other process trees keep their pool until the next successful touch (CACHE-STAMP-WARN-001).
- `CacheManager::setCacheDir()` (boot) calls `DataCache::setStampPath()`, which compares the stamp's mtime with the mtime stored under `{pool}::__stamp`. Different → the pool is wiped and re-marked. One `filemtime()` per request.
- Reads before `setCacheDir()` (bootstrap config, `FileFinder::config`) are served from the old pool once; those are config files, not entity data, and are refreshed by the wipe on the same request for everything loaded afterwards.
- Missing stamp (fresh install, `var/` wiped per ADR-034/ADR-035) = mtime 0 → one wipe, then normal.
- Harness: `php -d apc.enable_cli=1 tests/apcu-stamp.php` — the "cron" is a real child process with its own pool; section 8 two releases on one shared stamp, section 9 the warning.

## PageCache

| Aspect | Detail |
|---|---|
| Skip conditions | DEBUG, session role >= EDITOR (CACHE-ADMIN-001, widened by ADR-045), non-GET/HEAD, query string, content preview, content slugs, Fetch mode, module policy `enabled=false`, `ttl <= 0` |
| ETag | `filemtime` of cache file (an `int` — so the response carries `Last-Modified` too); `set()` dates the entry to `max(now, marker+1)`, so it is strictly increasing across invalidations, also within one second (PAGE-CACHE-GEN-001) |
| Path | `var/cache/pages/{lang}/{module}/{group}/{controller}/{action}.html` — inside the release (ADR-035), never shared |
| Generation | marker file `var/cache/pages.generation` (its mtime); `clearAll()` / `invalidate*()` move it FIRST (`max(now, old+1)`), then delete; the Dispatcher reads it before the action runs, `set()` refuses when it moved and takes its file back when it moved during the rename (PAGE-CACHE-GEN-001) |
| Links | deleting never descends into a link (symlink, NTFS junction) — the link is removed, its target left alone; a `pages/` root that is a link makes `clearAll()` throw |
| Failure | Dispatcher wraps `PageCache::set()` in try/catch — write failure must not kill request |
| Diagnostic header | `X-Z77-PageCache: HIT \| MISS \| BYPASS` on every 200 response (304 omits — status code is the signal) |

### decision flow

`PageCachePolicy::decide()` is the single source of truth — it returns one of three outcomes. The Dispatcher only executes them.

```text
PageCachePolicy::decide($request)
  │
  ├─ DEBUG=true                                              → NewPage  (BYPASS)
  ├─ session role >= EDITOR                                  → NewPage  (BYPASS)
  ├─ MessageService::hasPendingForPage() (flash/message)     → NewPage  (BYPASS)
  ├─ !GET && !HEAD                                           → NewPage  (BYPASS)
  ├─ hasQueryString()                                        → NewPage  (BYPASS)
  ├─ ContentPreview::key() !== null                          → NewPage  (BYPASS)
  ├─ getSlugs() !== []  (no slug dimension in PageIdentity)  → NewPage  (BYPASS)
  ├─ RequestMode::Fetch                                      → NewPage  (BYPASS)
  ├─ ModuleManager::getCachePolicy(): !enabled || ttl<=0     → NewPage  (BYPASS)
  │
  ├─ PageCache::getMtime() + If-None-Match matched           → PageFromClientCache  (304, no body)
  └─ otherwise                                               → PageFromCache        (HIT or MISS)

Dispatcher::resolveResponse(decision)
  │
  ├─ PageFromClientCache  → HtmlResponse::notModified($etag)      CacheMode: NotModified
  │                          (no X-Z77-PageCache header — 304 is the signal)
  │
  ├─ PageFromCache + PageCache::get() returns response → HIT       CacheMode: ServerCached
  │                          setCacheStatus(Hit)
  │
  ├─ PageFromCache + get() returns null → render + tryStore() → MISS  CacheMode: ServerCached
  │                          setCacheStatus(Miss)
  │                          generation() read before the render, handed to set()
  │                          tryStore() throws → fallback BYPASS
  │                          response hasFixedCacheMode() → not stored, mode + ETag kept, BYPASS
  │                          HTML contains the session CSRF token → not stored, NoStore, BYPASS
  │                          set() returns null (invalidated during the render) → NoStore, BYPASS
  │
  └─ NewPage              → render + setCacheMode(NoStore)         CacheMode: NoStore
                            setCacheStatus(Bypass)
```

### X-Z77-PageCache values

| Value | Meaning | Triggered by |
|---|---|---|
| `HIT` | Body loaded from PageCache file | `PageFromCache` + `PageCache::get()` returned a response |
| `MISS` | Cache miss → rendered fresh and stored | `PageFromCache` + `get()` was null, fallthrough to render + `tryStore()` |
| `BYPASS` | PageCache skipped or write failed | `NewPage` (DEBUG, editor/admin session, pending flash/message, POST, query, preview, slugs, fetch, policy disabled) OR a page that shows feedback / fixed its own mode OR a render carrying the session CSRF token OR an invalidation during the render OR `tryStore()` threw |

## module config

Three-level cascade: module → controller → action. Each level overrides only the keys it sets. Resolution in `ModuleManager::getCachePolicy()`. Controller and action keys are URL SEGMENTS (`Request::getController()` / `getAction()`), not class or method names.

```php
'cache' => ['enabled' => true, 'ttl' => 86400,
    'controllers' => ['contact' => ['ttl' => 600,
        'actions' => ['send' => ['enabled' => false]]]]]
```

| Config | Effect |
|---|---|
| missing `cache` key | `enabled=false`, `ttl=0` (default) → always BYPASS |
| `enabled=false` on the deepest level that sets `enabled` | BYPASS (a deeper `enabled=true` re-enables) |
| `enabled=true`, `ttl<=0` | BYPASS (invalid TTL) |
| `enabled=true`, `ttl>0` | cacheable, subject to runtime skip checks |

Current state:
- Frontend module (`frontendConfig.inc.php`): `enabled=true, ttl=86400`; `index` → `contact` / `check` disabled (CSRF token and per-user form state)
- Backend module (`backendConfig.inc.php`): `enabled=false` → backend pages are always BYPASS

## automatic invalidation on entity writes

Content-relevant entities opt in via the `#[Entity(..., invalidatesCache: true)]` attribute. `FileEntityManager` then clears both `DataCache` (APCu **and** its in-process local tier) and `PageCache` after a successful write (`flush()`, `remove()`, `reorder()`). Auth/log/statistics entities leave the flag at its `false` default and do **not** trigger invalidation.

```php
#[Entity('file', 'framework/routing/navigation.json', invalidatesCache: true)]  // Frontend content
class Navigation { ... }

#[Entity('file', 'framework/auth/backendUsers.json')]                              // no Frontend impact
class BackendUser { ... }
```

Marked today: `Navigation`, `NavigationAlias`, `MetaData`, `Content` (kernel) and the DMS entities `Document`, `Folder`, `AccessControlEntry`. Controllers MUST NOT call `cacheManager->clearAllApcu()` after a save — the entity manager owns that.

## controller-declared freshness (CACHE-FIX-001)

`HtmlResponse` owns the `Cache-Control` header: `sendHeaders()` writes it from
its own `CacheMode`, and the Dispatcher's NewPage branch sets that mode to
`NoStore` **after** the controller returned. Two consequences, both found the
hard way on 2026-08-16 in a client project's widget:

- A raw `header('Cache-Control: …')` inside a controller action is a **note to
  nobody**. It is overwritten before the response goes out. The widget carried
  `public, max-age=300` for months and delivered `no-store` the whole time,
  while code comment and spec claimed a five-minute cache.
- Some responses know their freshness better than the routing layer does. A
  server-rendered fragment that depends on stored data wants `public, no-cache`
  plus an ETag, so an unchanged state comes back as a 304 instead of 400 KB.

Therefore `HtmlResponse::fixCacheMode(CacheMode)` — same as `setCacheMode()`,
but it marks the mode as decided, and the Dispatcher then fills in nothing:

```php
return $response->fixCacheMode(CacheMode::ServerCached)->setEtag($stamp);
```

`HtmlResponse::notModified()` marks itself the same way. ⚠️ Without that the
304 turns into an empty **200**, and the browser takes the empty body for the
new content.

The Dispatcher only fills in what nobody claimed:

```php
if ($response instanceof HtmlResponse && !$response->hasFixedCacheMode()) {
    $response->setCacheMode(CacheMode::NoStore)->setCacheStatus(PageCacheStatus::Bypass);
}
```

Nothing changes for a page that says nothing — that is every existing page.

The MISS path respects the same mark: `Dispatcher::tryStore()` does not store a response with a fixed mode and leaves its mode and ETag alone (CACHE-FIX-002). Before, a fixed `NoStore` was stored and turned into `public` on a cacheable route.

### feedback is personal (CACHE-FLASH-001)

A flash or message belongs to ONE visitor's next page. Two places keep it out of the shared cache:

- `PageCachePolicy::decide()` returns `NewPage` while `MessageService::hasPendingForPage()` is true (session buffer or this request's in-place buffer). Without it a flash after a redirect was rendered into a MISS and stored, and on a HIT or a 304 it was not shown at all — it waited in the session for some later page.
- `AbstractBaseController::html()` fixes a page that consumed feedback to `NoStore` + `BYPASS` (`fixCacheMode()`), for what the action pushed while rendering.

### a cookie makes the answer private (CACHE-COOKIE-001)

`ServerCached` and `NotModified` mean `public, no-cache` — a shared cache (proxy, CDN) may store the answer with its headers. An answer that sets a cookie (a guest's first visit starts the session) would hand that session id to the next caller. `HtmlResponse::sendHeaders()` reads PHP's queued headers (`headers_list()`) and sends `private, no-cache` instead when a `Set-Cookie` is among them. The body and the page cache are unaffected; only who may keep the answer changes.

### an ETag is a time OR a hash

`$etag` is `int|string`, and the type says which it is:

| | int | string |
|---|---|---|
| Where from | the page cache's entry mtime | a controller that knows what its answer depends on |
| Sent | `ETag` **and** `Last-Modified` | `ETag` alone |

The distinction is the TYPE, not a guess at the value: `"1788604483"` is a
perfectly valid hash, and `gmdate()` over a hash puts `Last-Modified`
somewhere in 1970 — a header caches and tools do arithmetic with. The page
cache keys on mtime and keeps both validators; a fragment whose freshness
follows stored data (that client widget) stamps a content hash and gets the
ETag alone.

### reading `If-None-Match` — one place, four doors

`Etag::matches()` (`Core\Http\Response`) is the ONE reading of the header:
RFC 7232's comma-separated list, the `*` wildcard, the `W/` weak prefix, and
quoting. `Etag::header()` writes the value; only strong tags are emitted.

Four doors used to answer that question themselves, each differently
incomplete — `PageCachePolicy` (list, `*`, weak, but numeric tags only),
`ApiResponder` (weak + quoting, no list, no `*`), `FileResponse` (one exact
quoted string), and the client widget (quote stripping and nothing else). A
client sending what the RFC allows therefore got a 304 from one door and the
whole body from the next.

⚠️ A tag is **opaque**: `"007"` and `"7"` are different tags. The removed
`PageCachePolicy` version compared them as numbers and matched.

## rules

- When comparing a client's `If-None-Match` → MUST go through `Etag::matches()`; MUST NOT read the header or strip quotes in a door of its own (four incomplete readings, ETAG-ONE-001)
- When stamping a response with an ETag that is a content HASH → MUST pass it as a `string`; an `int` declares a point in time and yields a `Last-Modified` date
- When calling `DataCache::set()` → MUST NOT pass `null` as value (indistinguishable from miss)
- When implementing a controller that writes via `PageCache::set()` → MUST be wrapped in try/catch by Dispatcher; write failure MUST NOT kill the request
- When configuring a backend module → MUST set `'cache' => ['enabled' => false]`
- When editing bootstrap config → `cachePersist` MUST be `false` (config changes must take effect without cache clear)
- When an entity's writes must invalidate frontend caches → MUST set `invalidatesCache: true` on its `#[Entity]` attribute; MUST NOT call `cacheManager->clearAllApcu()` from controllers
- When invalidating APCu from anywhere → MUST go through `clearAllApcu()`; MUST NOT call `apcu_delete()`/`apcu_clear_cache()` directly — only `clearAllApcu()` advances the stamp that other process trees see (CACHE-CLI-001)
- When a package compiles PHP files it will `include()` (Doctrine metadata, generated code) → MUST take the directory from `CacheManager::generatedPhp()->dir($name)` with `$name` in `GeneratedPhpCache::DIRS`; MUST NOT compose a `var/cache/...` path of its own and MUST NOT delete such files without `opcache_invalidate()` — `clearAll()` is the one place that does both (ADR-039 decision 11)
- When «Cache leeren» or the DEBUG toggle grows a new step → MUST stay plain kernel PHP that works when the package owning the files is absent; MUST NOT make `module-backend` depend on Doctrine
- When deciding where cache-like state lives → `var/cache` and `var/state` MUST stay release-local; MUST NOT appear in `target.shared`, and MUST NOT be re-introduced as a config value (CACHE-RELEASE-001, ADR-035). `check.php` refuses all three. State that invalidates caches of the SHARED data (the APCu stamp) MUST live in the shared `var/lib` — it follows the data, not the code (CACHE-STAMP-SHARED-001, ADR-035 amendment 2026-12-12)
- When adding a dimension the rendered output depends on (a user role, a release, a tenant) → it MUST be part of the cache key or of a bypass; a `PageIdentity` that does not name it serves one visitor's page to another (three occurrences: CACHE-ADMIN-001, CACHE-CLI-001, CACHE-RELEASE-001)
- When adding a new entity that is NOT rendered into frontend pages (logs, statistics, auth) → MUST leave `invalidatesCache` at its `false` default
- When a controller wants a Cache-Control other than the default → MUST use `fixCacheMode()`, MUST NOT call `header('Cache-Control: …')` (CACHE-FIX-001: the raw header is overwritten by `HtmlResponse::sendHeaders()`); a fixed mode is never stored in the page cache (CACHE-FIX-002)
- When a page shows per-visitor feedback (flash, message) → MUST NOT enter the page cache; it renders through `html()`, which fixes it to `NoStore`, and the policy bypasses while feedback waits (CACHE-FLASH-001). MUST NOT render feedback into a page by a path that bypasses `html()`'s `_flashes` / `_messages`
- When an HTML answer may be stored as `public` → MUST NOT carry a `Set-Cookie`; `HtmlResponse::sendHeaders()` downgrades such an answer to `private` — a new cookie-setting path MUST queue its cookie before `send()` (CACHE-COOKIE-001)
- When persisting a value read from a source (`cachePersist: true`) → it is written at `flush()` only if no `clear()` ran since the request began, as an envelope of the request's generation; MUST NOT write to APCu around `DataCache` and MUST NOT read its keys with `apcu_fetch()` — a value outside the envelope is a miss (CACHE-FLUSH-001, CACHE-GEN-ENVELOPE-001)
- When invalidating rendered pages → MUST go through `PageCache::clearAll()` / `invalidate*()`; MUST NOT delete under `var/cache/pages` by hand from code — only those move the generation marker that stops an in-flight render from being stored afterwards (PAGE-CACHE-GEN-001)
- When writing the page cache from new code → MUST read `PageCache::generation()` before sourcing the render and pass it to `set()`; a `null` return means «invalidated meanwhile, do not keep» (PAGE-CACHE-GEN-001)
- When a page renders the session CSRF token (a public form) → its action MUST bypass the page cache in the module cache config (as `contact` / `check`); `Dispatcher::tryStore()` refuses such a render as a safety net, but a HIT stored before cannot be undone by it (PAGE-CACHE-TOKEN-001)
- When a response carries a session-granted view (an owner preview, a personalised fragment) → MUST stay `NoStore` and MUST NOT answer 304; a shared cache would hand it to the next caller
- When rendering session-dependent content for roles < EDITOR on a cacheable page → MUST NOT: only role >= EDITOR sessions bypass the PageCache (CACHE-ADMIN-001, widened from ADMIN by ADR-045 for the frontend editing buttons); guest and member renders MUST stay byte-identical. If member-specific markup ever lands on a cacheable page, the bypass MUST be widened to every logged-in session first

## see also

- [`bootstrap.md`](bootstrap.md) — DEBUG flag mechanism (toggling DEBUG flips every page to BYPASS or back)
- [`backend.md`](backend.md) — `SystemController::clearCacheAction()` + `toggleDebugAction()` (both clear APCu + PageCache + the generated PHP directories)
- [`persistence-doctrine.md`](persistence-doctrine.md) — the one writer into `generatedPhp()->dir('doctrine')` today, and `z77-db migrate` as the third caller of `clearAll()`; DOCTRINE-CACHE-001 on why a CLI clear does not reach the web OPcache
- [`persistence-file.md`](persistence-file.md) — `FileEntityManager` triggers auto-invalidation via `invalidatesCache`
- [`stats.md`](stats.md) — the web statistics hook sits in `Dispatcher::execute()` BEHIND `send()`, so a page-cache HIT and a 304 are counted like a fresh render; never inside `resolveResponse()`
- [`documents.md`](documents.md) — the DMS media-url resolve index (`DocumentService::folderSlugIndex`/`publicPathIndex`, template helper `mediaUrl()`) is a `DataCache` consumer dropped by the DMS `invalidatesCache` writes — no own invalidation

## known issues

- **CACHE-APCU-CLI-001** — resolved 2026-10-22 (reported from z77.ch on cyon, owner go). `php vendor/bin/z77-db status|migrate` warned «apcu_cache_info(): No APC info available»: on the CLI the APCu extension is loaded with `apc.enable_cli=0`, and `DataCache` guarded its `apcu_*` calls with `function_exists()` only. Every APCu call now goes through `DataCache::apcuOn()` (loaded AND `apcu_enabled()`, one answer per process); with APCu off the pool works from the local tier alone, as on a host without the extension. `DataCache` is the only `apcu_*` caller in the framework.
- **CACHE-ADMIN-001** — resolved 2026-07-18. `PageCachePolicy` had no user dimension (`PageIdentity` = language/module/group/controller/action), so an admin's cache-miss render was stored into the **shared** PageCache — including the frontend admin overlay (admin name, role, backend URL, route info), served to every visitor for up to TTL. Inverse symptom: with the guest version cached, a logged-in admin got the cached page (server hit or 304) **without** the overlay. Fix: `decide()` returns `NewPage` for session role >= ADMIN, right after the DEBUG check (`AuthService` injected via Bootstrap; session is started by `AccessGuard` before `decide()`). Guest/member caching unchanged — see the byte-identical rule above. Verified via CLI harness matrix (guest/member → `PageFromCache`, admin/superUser → `NewPage`, DEBUG unchanged). Bauplan: [`../03-development/pagecache-admin-bypass-bauplan.md`](../03-development/pagecache-admin-bypass-bauplan.md). **Widened 2026-09-22 (ADR-045 §4):** the threshold is now `hasAtLeast(AuthRole::EDITOR)` — an editor gets the admin overlay and (switch on) per-slot pencil buttons on frontend pages, which must neither enter the shared cache nor be missing on a cached hit. Partial labels and the overlay's routing info stay ADMIN-gated.
- **CACHE-INV001** — resolved. Stale-content-after-write fixed via `#[Entity(..., invalidatesCache: true)]`. `FileEntityManager` auto-clears `DataCache` + `PageCache` on `flush()`/`remove()`/`reorder()`. Removed 5 duplicated `clearAllApcu()` calls from `NavigationController`. End-to-end verified 2026-05-16.
- **CACHE-INV-002** — resolved 2026-06-29. `DataCache::clearAllApcu()` cleared only APCu (`apcu_clear_cache()`), not the in-process tiers (`$localCache`/`$toCache`). Since `clearAllApcu()` runs on every `invalidatesCache` entity write (`FileEntityManager`) and `$localCache` is read **before** APCu, a read-after-write in the **same** request returned the stale value (surfaced in the DMS R5 smoke: `grant` an ACE → `canRead()` still `false`). `clearAllApcu()` now also drops both in-process tiers. Cross-request flows (write in request A, read in request B) were never affected; within-request grant-then-read (e.g. the DMS management surface, R6) would have been. See [`documents.md`](documents.md) R5.
- **CACHE-CLI-001** — resolved 2026-08-29. Found in production (a client installation's cron): CLI and Web never share an APCu pool, so `ImportApplyJob` (CLI, writes `Navigation`/`NavigationAlias`/`MetaData`) ran `clearAllApcu()` against its own empty pool while the FPM pool kept `NavigationService::all`, `aliases-all`, `meta` etc. for up to `defaultTTL` (1 year). `PageCache::clearAll()` is disk-based and did work — the page was re-rendered from the stale APCu index. Never surfaced before because every content write came from the backend, i.e. the Web pool itself. Fix: the stamp file, see "cross-process invalidation" above. Verified by `tests/apcu-stamp.php` (child-process cron, same-second write, sibling installation untouched).
- **CACHE-RELEASE-001** — resolved 2026-09-01. `cacheDir` pointed at `lib/cache`, and `lib` was a `target.shared` entry, so `current` and `next` wrote into ONE page cache. `PageIdentity` keys on (language, module, group, controller, action) and has no release dimension: a page rendered on the staging door was a cache HIT for production for up to the TTL (86 400 s), and every test on `next` could read production's HTML instead of the release under test. The DEBUG bypass could not help — `debug.flag` sat in the shared `data/framework/`, so arming it on one door armed both (`display_errors` included); `SEO_NOINDEX` had the same defect. The admin bypass (CACHE-ADMIN-001) held, but only for the logged-in developer: any anonymous hit on the staging door (private window, crawler, preview link) filled the shared cache. Found by review before it produced an incident; `release-structure.md` had documented «clear the cache after bending current», which covers the switch but not the testing before it. Fix: `var/cache` + `var/state` are release-local and no longer configurable (ADR-035), `var/lib` (throttle) stays shared. Migration per installation — see [`../01-handbook/release-structure.md`](../01-handbook/release-structure.md). **Amended 2026-12-12 (CACHE-STAMP-SHARED-001):** the APCu stamp did not belong in `var/cache` — it moved to the shared `var/lib`.
- **CACHE-CLI-002** — decided 2026-08-29, superseded 2026-10-22 by CACHE-APCU-CLI-001 (the `apcu_enabled()` guard now exists). Original decision, kept for the reasoning: `DataCache` guards APCu calls with `function_exists('apcu_*')` only; with the extension loaded but `apc.enable_cli=0` the functions exist and emit `E_WARNING: apcu_store(): APC is not enabled` on every CLI run. Deliberately kept: the warning is the signal that a CLI process is running with a cache config nobody decided on. Silencing it (an `apcu_enabled()` guard) would hide exactly the state that surfaced CACHE-CLI-001. Route the noise, not the signal — cron output belongs in a log, not in a mail per minute.
- **CACHE-FILE-001** — resolved 2026-05-17. `DataCache::filePersistPath` removed. Was dead code (no call site used the JSON-file fallback). `DataCache` is now strictly two-tier (local → APCu). `set()` parameter `$filePersistPath`, `get()` parameter `$filePersistPath`, `setCacheDir()`, `$absCacheDir` and the file branch in `flush()` are all gone. `CacheManager::setCacheDir()` no longer hands `DataCache` a cache directory — it passes the directory to `PageCache` and `GeneratedPhpCache`, and to `DataCache` only the stamp file (`setStampPath()`, CACHE-CLI-001).
- **CACHE-FLASH-001** — resolved 2026-12-11 (security verification). A flash after a redirect (`pushFlashAfterRedirect()`) on a cacheable frontend page was rendered into a page-cache MISS and stored: the next visitors got the first visitor's feedback for up to the TTL. The reverse on a HIT or 304: the flash was not shown and waited in the session for some later page (E1). Fix: `PageCachePolicy` returns `NewPage` while `MessageService::hasPendingForPage()`; `html()` fixes a page that consumed feedback to `NoStore`. Not seen on a real installation.
- **CACHE-FIX-002** — resolved 2026-12-11. `Dispatcher::tryStore()` ignored `hasFixedCacheMode()`: on a cacheable route a response whose controller fixed `NoStore` (or its own ETag) was stored and re-stamped `ServerCached` with the mtime ETag. Now such a response is not stored and keeps what it declared (status `BYPASS`).
- **CACHE-COOKIE-001** — resolved 2026-12-11. A `ServerCached` / `NotModified` answer that set a cookie (a guest's first visit: `session_start()`) went out as `public, no-cache`, so a shared cache could store the session id with it. Now `private, no-cache` whenever a `Set-Cookie` is queued.
- **CACHE-FLUSH-001** — resolved 2026-12-11. `DataCache::flush()` wrote back at request end what the request had read before another request's `clearAllApcu()` — e.g. the DMS ACL index (`AclService`, `cachePersist: true`) from before a revoke, which then lived on for the TTL. Fix: the pool generation (see «no write-back of a stale read»). Harness `tests/apcu-stamp.php` section 7 — not yet run (owed).
- **CACHE-GEN-ENVELOPE-001** — resolved 2026-12-12 (external review [EXT-CACHE-01](../03-development/external-review/findings/06-caching.md), owner decision). CACHE-FLUSH-001 fenced the writer only: a request starting between a clear's generation swap and its key deletion read the old ACL index and could publish a right derived from it. Fix: the envelope (see «no write-back of a stale read»). Harness `tests/apcu-stamp.php` 7g–7i — written, not run yet.
- **CACHE-STAMP-WARN-001** — resolved 2026-12-12 (EXT-CACHE-02 part 2). A failed stamp touch was silent. Now one `E_USER_WARNING` per process with the path. Part 1 (the same stamp value from two invalidators) is not a bug — see «cross-process invalidation». Harness `tests/apcu-stamp.php` section 9 — written, not run yet.
- **CACHE-KEY-ENCODE-001** — resolved 2026-12-12 (EXT-CACHE-07). `generateKey()` replaced every byte outside `[A-Za-z0-9_.-]` with `_`, so distinct components shared one key. Now `rawurlencode()`. Harness `tests/apcu-stamp.php` section 6 — written, not run yet.
- **CACHE-STAMP-SHARED-001** — resolved 2026-12-12 (external review, challenge to ADR-035). The release-local stamp let a write on another release (staging, a cron not going through `current`) or a rollback onto a warm pool keep stale shared-data entries — DMS rights included. The stamp moved to `var/lib/apcu.stamp`. Harness `tests/apcu-stamp.php` section 8 — written, not run yet.
- **PAGE-CACHE-GEN-001** — resolved 2026-12-12 (EXT-CACHE-03, -04, -06). A render that started before an invalidation could be stored after it for a full TTL; two renders in one second shared an ETag; deleting followed links out of the cache. Fix: generation marker, dated entries, link-safe deletion (see the PageCache table). Harness `tests/page-cache.php` — written, not run yet. Not done: the body and its mtime are still read in two steps (`getMtime()`, then `file_get_contents()`) — a replacement in between can pair a body with the next entry's ETag, which is now always newer, so a client revalidates once more at worst.
- **PAGE-CACHE-TOKEN-001** — resolved 2026-12-12 (EXT-CACHE-05). A project mounting the public-form partial on a cacheable action stored one session's CSRF token for everyone. `Dispatcher::tryStore()` now refuses a render that contains the session token (BYPASS, one `error_log` line per process). Harness `tests/security-headers.php` D11 (source) — written, not run yet.
- **CACHE-DEBUG-REMOVED-001** — resolved 2026-12-12 (external review, challenge «APCu trust boundary»). `DataCache::debug()` / `CacheManager::debug()` had no stock caller and could dump the values of every APCu prefix on the host. Removed with their hit counters.

## pending

- **Owed runs (cache hardening 2026-12-12):** `php -d apc.enable_cli=1 tests/apcu-stamp.php` (sections 6, 7g–7i, 8, 9 new), `tests/page-cache.php` (new), `tests/security-headers.php` D11 — written, not run (the owner runs them).
- FEAT-MON001: `CacheMonitorService` — log APCu hits/misses, gated by `cacheDebug=true` in bootstrap, writes to `var/cache/cache-debug.log` (v1.1)
- FEAT-MON002: backend "Cache Monitor" view — show log + clear button (v1.1)
- **CACHE-ASSET-001 — the page cache keeps HTML that points at the previous CSS after a build** (reported by studio-vonaarburg.ch 2026-12-09 as FW-20). Checked in code: `PageCache` entries are invalidated by entity writes and controller freshness only, never by an asset change, so a cached page keeps the old stylesheet address after `npm run build:*` until the entry expires. In production a deploy is a new release with its own empty `var/cache/pages` (ADR-035), so this bites the development installation only. Workaround in the project: its build empties `var/cache/pages`. Undecided — owner's call (document «empty the page cache after a CSS build in dev», or skip the page cache while `DEBUG`).
