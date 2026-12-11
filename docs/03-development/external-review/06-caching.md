# Review pack 06 — Caching

**Status:** `[CURRENT]`
**Date:** 2026-12-11

Area code: **`CACHE`**. Page cache, data cache (APCu), HTTP caching headers on private
responses, runtime cache state under `var/`. Focus: one visitor's or one installation's data
reaching another, and authorization that stays valid after it was revoked.

---

## 1. Scope

Read these; all paths are repo-relative and exist on `main`.

**Page cache — decision, store, delivery**

| File | Role |
|---|---|
| `packages/kernel/core/src/Routing/PageCachePolicy.php` | `decide()`: BYPASS (`NewPage`) / 304 (`PageFromClientCache`) / HIT-or-MISS (`PageFromCache`) — the single decision point |
| `packages/kernel/core/src/Routing/PageCacheDecision.php`, `PageCachePolicyMode.php` | Decision value object and its three modes |
| `packages/kernel/core/src/Libraries/Cache/PageCache.php` | Disk store `var/cache/pages/{lang}/{module}/{group}/{controller}/{action}.html`, expiry header line, atomic write, invalidation |
| `packages/kernel/core/src/Libraries/Cache/PageIdentity.php` | The cache key (5 routing components) and its path-character guard |
| `packages/kernel/core/src/Routing/Dispatcher.php` | Order guard → language → `decide()` → `resolveResponse()` / `tryStore()`; shutdown `flush()` of the data cache |
| `packages/kernel/core/src/Services/ModuleManager.php` (`getCachePolicy()`, ~l. 596) | Module → controller → action cascade of `cache.enabled` / `ttl` |
| `packages/module-frontend/src/App/Config/frontendConfig.inc.php` (`'cache'`, ~l. 124) | The only module with the page cache on; `contact` / `check` excluded |
| `packages/kernel/core/src/Controller/AbstractBaseController.php` (`html()`, ~l. 164–215) | Puts `csrfToken`, consumed flashes / messages, help into EVERY page context |
| `packages/module-frontend/src/Ui/Controllers/AbstractFrontendController.php` | Editor/admin overlay (session data) injected into frontend pages |
| `packages/kernel/core/src/Http/Request.php` (`hasQueryString()`, `getIfNoneMatch()`, `getBaseUrl()`, `getRawRequestUri()`) | Request parts the decision and the render read |
| `packages/kernel/shared/src/Content/ContentPreview.php` | Preview key (query parameter) → bypass |

**HTTP caching headers**

| File | Role |
|---|---|
| `packages/kernel/core/src/Http/Response/HtmlResponse.php`, `CacheMode.php`, `PageCacheStatus.php` | `Cache-Control` from `CacheMode`; `fixCacheMode()`; `notModified()`; `X-Z77-PageCache` |
| `packages/kernel/core/src/Http/Response/Etag.php` | The one `If-None-Match` reading |
| `packages/kernel/core/src/Http/Response/FileResponse.php`, `BytesResponse.php`, `ByteSourceResponse.php`, `RedirectResponse.php`, `JsonResponse.php`, `FetchResponse.php` | Cache headers on file, byte, redirect and JSON answers |
| `packages/module-dms/src/Ui/Controllers/Media/OutputController.php` (`serveAction()`) | `/media`: `public, max-age=31536000, immutable` vs `private, no-cache` |
| `packages/module-dms/src/Services/DocumentService.php` (`serve()`, ~l. 398) | ETag = checksum + variant, default `private, no-cache` |
| `packages/kernel/core/src/Session/SessionManager.php` (`startSession()`) | Session started on every stateful request; no explicit `session_cache_limiter` |

**Data cache (APCu) and its consumers**

| File | Role |
|---|---|
| `packages/kernel/core/src/Libraries/CacheManager.php` | Facade `data()` / `page()` / `generatedPhp()`, `clearAllApcu()` |
| `packages/kernel/core/src/Libraries/Cache/DataCache.php` | Local tier → APCu, pool prefix `md5(ABS_BASE_PATH)`, deferred `flush()`, cross-process stamp `var/cache/apcu.stamp` |
| `packages/kernel/core/src/Libraries/Cache/GeneratedPhpCache.php` | Directories of compiled PHP that other packages `include()` (Doctrine metadata) |
| `packages/kernel/persistence/src/File/FileEntityManager.php` (`persist()`/`flush()`/`remove()`/`reorder()`) | Auto-invalidation for `#[Entity(..., invalidatesCache: true)]` |
| `packages/kernel/core/src/Libraries/ConfigManager.php`, `FileFinder.php` | Configs and resolved file paths cached in APCu (`cachePersist` defaults to `true`) |
| `packages/kernel/core/src/Services/NavigationService.php`, `NavigationUrlResolver.php` | Navigation tree, metadata, alias index in APCu |
| `packages/module-dms/src/Services/AclService.php` | **Authorization in APCu**: folder index, ACE index, effective right per principal |
| `packages/module-dms/src/ValueObjects/Principal.php` | What identifies a principal in the ACL cache key |
| `packages/kernel/shared/src/Mail/Mailer.php` | Reads `config/mail` (SMTP credentials) through `ConfigManager` |
| `packages/kernel/core/src/Bootstrap.php` (~l. 100–155) | `cachePersist: false` for bootstrap/system config, `DEBUG` from `var/state/debug.flag`, `setCacheDir()`, DEBUG wipe |
| `packages/module-backend/src/Ui/Controllers/System/SystemController.php` | «Cache leeren» / DEBUG toggle |
| `tests/apcu-stamp.php` | Harness for the stamp and pool separation (read it, do not run it) |

---

## 2. Context to read first

- `docs/topics/cache.md` — whole file; especially `## mental model`, `### cross-process invalidation (the stamp)`, `### decision flow`, `## automatic invalidation on entity writes`, `## controller-declared freshness (CACHE-FIX-001)`, `## rules`, `## known issues`, `## pending`.
- `docs/03-development/pagecache-admin-bypass-bauplan.md` — why only role ≥ ADMIN (now ≥ EDITOR) bypasses, and the deliberate «Bewusst NICHT» (no member bypass, no per-user variants).
- `docs/topics/routing.md` — where the cache sits; `## known issues` ROUTE-CONV-001, ROUTE-CLEAN-001, ROUTE-DYN-001.
- `docs/topics/bootstrap.md` — boot order, stateless branch (no page cache), rule on `getBaseUrl()` vs `Host` (SEC-005).
- `docs/topics/security.md` — `## CSRF contract + public-form protection`, `## stateless reads`, rule on `partials/csrfField` («only for a signed-in user or a page the page cache never stores»).
- `docs/topics/documents.md` — DMS delivery modes, `## known issues` DMS-MEDIA-PRAGMA-001.
- `docs/topics/login.md` — `auth_user` session slot, `auth_epoch` (how a role change reaches a running session).
- `docs/topics/persistence-architecture.md` — ARCH-A002 (identity map differs per driver).
- `docs/01-handbook/architecture.md` → «Request lifecycle»; `docs/01-handbook/release-structure.md`.

ADRs that decide this area (`docs/02-decisions/`):

- **ADR-004** — Dispatcher separates route resolution from execution; the cache check lives in the Dispatcher.
- **ADR-015** §D2 — cache key = localized URL is decided but deferred; until then slug pages are never cached.
- **ADR-017** — DMS delivery modes `public` / `protected` / `sealed`; ACL only for `protected`.
- **ADR-034 / ADR-035** — runtime state under `var/`; `var/cache` and `var/state` release-local, `var/lib` shared.
- **ADR-039** decision 11 — Doctrine metadata cache under `var/cache/doctrine/`, cleared via `GeneratedPhpCache`.
- **ADR-045** §4 — editors bypass the page cache (frontend editing buttons).
- **ADR-013 / ADR-056** — URL language vs account language; the cache keys on the rendered language.

Non-negotiable rules from `CLAUDE.md` that touch this area:

- Rule 3 — every action returns a typed `Response` via a helper; the response owns its headers.
- Rule 4 — HTTP input only through `Request`.
- Rule 7 — the server re-checks everything; no secret in script-readable storage.
- Rule 1 — projects override under `override/`; a project can change module cache configs.

> A behaviour that an ADR or topic rule decides deliberately is not a finding — unless you think the decision itself is unsafe; then say so as a separate "challenge" item.

Decided on purpose (challenge, do not report as a finding): guest and member renders share one
cache entry (byte-identical rule); no `Host` in the key because absolute URLs come from
`canonicalBaseUrl`; any query string, slug, preview or Fetch request bypasses; HTML is
`public, no-cache` + ETag (server keeps authority, «Strategy A» in `CacheMode`); APCu
invalidation is coarse (whole installation pool on any `invalidatesCache` write); APCu entries
live up to 1 year and rely on that invalidation; the APCu pool is separated per installation
by a path hash, not configured.

---

## 3. Threat model

- **Anonymous visitor:** tries to poison a shared page-cache entry through an unkeyed input (header, cookie, odd query, extra path segments) or to read another visitor's cached render.
- **Signed-in member / guest with session state:** their render (flash message, CSRF token, member-specific markup, account language) must never be stored and served to others; an editor's or admin's overlay never either.
- **Co-tenant on a shared host:** another installation or account on the same PHP pool must not read or overwrite this installation's APCu entries or cached files, and must not learn secrets from them.
- **Downgraded or blocked user:** a revoked role, ACE or account must stop granting access at once, not after an APCu TTL, a race, or a missed cross-process invalidation.
- Must hold: a stored page is a pure function of its `PageIdentity`; private answers are never storable by a shared cache; no authorization decision is served from a cache entry older than the last change to its inputs.

---

## 4. Questions

1. **Session data in a stored page.** `AbstractBaseController::html()` (~l. 186, 193–194) puts the session's `csrfToken` and the *consumed* flashes/messages into every page context; `Dispatcher::resolveResponse()` (l. 272–284) stores whatever the MISS render produced. For a guest or member on a cacheable frontend action: can a flash pushed «after redirect», a CSRF token (e.g. a `form` content block / `partials/publicForm` on an action other than `contact`, or a project template), or any other session value end up in `var/cache/pages/...` and be served to the next visitor? Is the per-action `enabled => false` in `frontendConfig.inc.php` the only guard?
2. **`fixCacheMode()` vs. the store.** `Dispatcher::tryStore()` (l. 334–354) stores and forces `ServerCached` without looking at `hasFixedCacheMode()`. On a cacheable route, does a controller that declared `fixCacheMode(CacheMode::NoStore)` (cache.md rule «session-granted view MUST stay NoStore») still get its HTML stored and served to others?
3. **Unkeyed inputs.** The key is `PageIdentity` (language, module, group, controller, action). `Request::hasQueryString()` (l. 750) is `!empty($_GET)` — what about a query PHP parses to an empty `$_GET` (`?`, `?&`, `?=x`) or extra path segments (ROUTE-CONV-001)? Does any code on the render path read the raw URI, `QUERY_STRING`, `Host`, `X-Forwarded-*`, `Accept-Language` or a cookie and write it into the HTML? Does `adoptAccountLanguage()` (Dispatcher l. 167–189) change the keyed language for a signed-in user on a cacheable module?
4. **304 and revalidation.** `PageCachePolicy::decide()` (l. 103–109) answers 304 from the entry mtime alone. Is the order of checks (EDITOR bypass at l. 53 before the 304) sufficient for every session that renders differently? Any issue with `If-None-Match: *`, HEAD, or a 304 after the entry was invalidated?
5. **`public` plus a session cookie.** `SessionManager::startSession()` (l. ~77) starts a session on every stateful request without `session_cache_limiter('')`; `HtmlResponse::sendHeaders()` (l. 206–210) then sends `Cache-Control: public, no-cache`. Can a first-visit response carry `Set-Cookie` together with `public`, so a shared cache / CDN stores and replays one visitor's session id? What do `Pragma` / `Expires` from PHP's limiter do next to it?
6. **Private non-HTML answers.** `JsonResponse` and `FetchResponse` send no `Cache-Control` of their own. Is every backend / member JSON, fetch and redirect answer non-storable without relying on the host's `session.cache_limiter`? For `/media`: `OutputController::serveAction()` (l. 83) sends `public, max-age=31536000, immutable` on a path-addressed URL — what happens to browser and proxy copies when a document is switched `public` → `protected`, deactivated, or replaced under the same path? Do protected answers (`private, no-cache`, ETag = checksum) check the ACL before a 304?
7. **APCu isolation and contents.** The pool prefix (`DataCache::poolPrefixFor()`, l. 60–63) separates names, not access. List what persists into APCu: `ConfigManager::getArrayConfig()/getBaseConfig()` default `cachePersist: true` (l. 23–28, 54–59) — module configs including the ACL role maps, and `config/mail` read by `Mailer.php` (l. 31) including the SMTP password (compare `packages/persistence-doctrine/src/Bootstrap.php` l. 61, which opts out for `config/database`). On a host where several accounts share one PHP pool, can a co-tenant read these? `DataCache::debug()` (l. 282–303) fetches every key on the host, not only this pool's. Can `generateKey()` (l. 68–79), which maps disallowed characters to `_`, make two distinct components collide?
8. **Stale authorization in the ACL cache.** `AclService` caches the folder index, the ACE index (l. 250–295) and the effective right per `userId + md5(roles)` (l. 76–90, 333–339) for the default TTL (1 year); invalidation is the whole pool on a DMS entity write (`FileEntityManager`, l. 42–98). (a) `DataCache::flush()` (l. 138–149) runs at shutdown and writes values computed earlier in the request without re-checking the stamp: can a request that loaded the ACE index before a concurrent revoke write the old index back after the revoke's `clearAllApcu()`, so the revoked right survives until the next write? (b) Does a role downgrade or account block change the principal's roles (and thus the key) on the next request, given the roles come from the session (`login.md`, `auth_epoch`)? (c) Which writes to ACL inputs bypass `FileEntityManager` (CLI import, Doctrine-backed entities — see the comment in `packages/module-mandator/src/Logo/LogoService.php`, direct file edits)?
9. **Cross-process stamp.** `touchStamp()` (l. 236–248) silently gives up when the stamp cannot be written; a cron that does not run through `current` resolves a different `ABS_BASE_PATH`, hence another pool prefix and another stamp. What is the worst outcome for authorization or navigation data in each case, and is it observable?
10. **Runtime files under `var/`.** `PageCache::set()` creates directories with `mkdir(..., 0777, true)` (l. 240) and a temp file with default mode; `GeneratedPhpCache` holds PHP that is `include()`d. Who can write `var/cache/pages` and `var/cache/doctrine` on a shared host (umask), is `var/` ever inside the document root, and does any path reach `PageCache` / `GeneratedPhpCache` without the `PageIdentity` / `DIRS` guard? Within one request: can the per-request `AuthService` user or the Doctrine identity map (ARCH-A002) serve a stale role or ACE after a grant / revoke in the same request?

Then report anything else you find in the scope above.

---

## 5. Known open issues — skip these

| ID | Topic | Gist |
|---|---|---|
| CACHE-ASSET-001 | cache.md | Cached page keeps the previous CSS address after an asset build (dev installations) |
| CACHE-B001 | backend.md | `cache.controllers` map is flat (not group-nested) and keyed by URL segment; latent |
| ROUTE-CONV-001 | routing.md | Surplus path segments on a convention URL are ignored → many URLs share one cache identity |
| ROUTE-CLEAN-001 | routing.md | Segment cleaners rewrite instead of reject → second URL, same cache identity |
| ROUTE-DYN-001 / ADR-015 D2 | routing.md | Key-by-URL deferred; slug pages are never cached meanwhile |
| MEM-002 | member.md | Member markup on a cacheable page needs the bypass widened first |
| DMS-MEDIA-PRAGMA-001 | documents.md | Public `/media` PHP fallback also carries `Pragma: no-cache` / past `Expires` from the session limiter |
| SEC-FE-CSRF-META-001 | security.md | Frontend head has no `csrf-token` meta; adding one interacts with the page cache |
| security.md `## pending` | security.md | «Reject a mismatching Host» deliberately not built; future `systemConfig` editor must clear APCu + page cache |
| STATS-001 | stats.md | A 304 is counted although the page is marked `data-stats="off"` |
| DOCTRINE-CACHE-001 | persistence-doctrine.md | A CLI `migrate` does not invalidate the web process's OPcache |
| DOCTRINE-MIG-005 | persistence-doctrine.md | CLI and PHP-FPM may run as different users over `var/cache/doctrine/` |
| ARCH-A002 | persistence-architecture.md | Identity-map behaviour differs between File and Doctrine driver |

---

## Already fixed — known, skip

All of these were found by our own security verification and fixed on 2026-12-11 (commits `eaa362b3`, `46a7513b`). You may still check that a fix is complete (a gap in the fix itself is a finding), but do **not** report the original finding again. Where a question in section 4 describes one of these, treat the question as answered and look for what the fix missed.

| # | Fixed |
|---|---|
| 1 | A flash is no longer rendered into a stored page, and a HIT or 304 no longer swallows one (question 1, 4) — CACHE-FLASH-001, [`cache.md`](../../topics/cache.md). |
| 2 | A fixed cache mode (`fixCacheMode(NoStore)`) is respected by the page store (question 2) — CACHE-FIX-002, [`cache.md`](../../topics/cache.md). |
| 3 | A session-starting answer is `private`, so a shared cache cannot store the session id (question 5) — CACHE-COOKIE-001, [`cache.md`](../../topics/cache.md). |
| 4 | `DataCache::flush()` no longer writes back data read before another request's invalidation, e.g. a revoked ACE (question 8a) — CACHE-FLUSH-001, [`cache.md`](../../topics/cache.md). |
| 5 | `config/client/mail.inc.php` is read through `MailConfig::load()` and never persisted to APCu, so the SMTP password is not in shared APCu (question 7) — MAIL-CONFIG-001, [`mail.md`](../../topics/mail.md). |

---

## 6. Output format

Write `docs/03-development/external-review/findings/06-caching.md`. Do not change code, tests
or other docs. Use this format:

```markdown
# Findings — 06 caching

Reviewer: <agent / model>, date: <YYYY-MM-DD>, commit: <short hash reviewed>

## Findings

### EXT-CACHE-01 — <one-line title>
- **Severity:** critical | high | medium | low | info
- **Location:** `path/to/File.php:123` (more lines if needed)
- **What is wrong:** …
- **Attack / failure scenario:** concrete inputs → wrong result (who does what, what happens)
- **Suggested fix:** …
- **Confidence:** certain | likely | unsure

### EXT-CACHE-02 — …

## Challenges to decisions

A behaviour an ADR or topic rule decides on purpose is not a finding. If you think the
decision itself is unsafe, list it here: the ADR / rule, why you think it is unsafe, the
scenario, what you would decide instead.

## Checked and fine

A short list of what you checked and found sound (one line each), so we know what was
covered — including the pack's questions that turned out fine.
```

Severity guide:

| Severity | Meaning |
|---|---|
| critical | Anonymous attacker gets code execution, another account, all data, or can forge bookkeeping |
| high | A signed-in user exceeds their role; secret or personal data leaks; a ledger rule can be broken |
| medium | Needs an unusual precondition or a second weakness; denial of service with modest effort |
| low | Defence in depth missing; hard to exploit |
| info | Observation, no direct risk |
