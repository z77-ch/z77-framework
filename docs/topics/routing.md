# routing

2026-12-20

## entry

1. `packages/kernel/core/src/Http/Request.php` — URL parsing, language extraction, `runParsing()`
2. `packages/kernel/core/src/Routing/Router.php` — thin wrapper for navigation lookup
3. `packages/kernel/core/src/Controller/ControllerHandler.php` — controller/action resolution + `lock()`

## file map

SOURCE=/packages/kernel/core/src/Routing/Router.php
SOURCE=/packages/kernel/core/src/Routing/AliasPathResolver.php
SOURCE=/packages/kernel/core/src/Routing/PageCachePolicy.php
SOURCE=/packages/kernel/core/src/Services/NavigationUrlResolver.php
SOURCE=/packages/kernel/shared/src/Libraries/Cleaner/StringCleaner.php
SOURCE=/packages/kernel/core/src/Http/Request.php
SOURCE=/packages/kernel/core/src/Http/RequestMode.php
SOURCE=/packages/kernel/core/src/Controller/ControllerHandler.php
SOURCE=/packages/kernel/core/src/Exception/ErrorPage.php
SOURCE=/packages/kernel/shared/res/view/templates/errorPage.tpl.php
SOURCE=/packages/kernel/shared/res/assets/css/error-page.css
SOURCE=/packages/module-frontend/src/Ui/Controllers/Main/ErrorController.php
SOURCE=/tests/error-pages.php

## mental model

Routing runs once in `Bootstrap::pullUp()`. `Request::runParsing()` extracts the language prefix, then resolves the route with precedence **Reserved Routes → NavigationAlias → static navigation → convention** (ADR-015 + ADR-017 R3). Reserved routes are matched FIRST, before the Fetch short-circuit. **Since 2026-09-17 the alias question is asked before anything is translated** (amendment to ADR-014/ADR-015): `AliasPathResolver::resolve()` translates the segments only to look an alias up; a MISS resolves static navigation → convention on the segments **as requested**, untranslated, and without a 301 — there is no such thing as a localized technical URL any more. On an alias or reserved hit the trailing path segments are captured as content slugs (`getSlugs()`), and an alias only yields a remainder when it is flagged `accepts_slugs`. On hit: module/group/controller/action come from the matched route — no cascade. On miss or in Fetch mode: convention fallback maps URL segments positionally over 4 segments. `ControllerHandler` receives the resolved state and MUST be locked via `lock()` before `Dispatcher` runs.

- **Reserved Routes (highest precedence, ADR-017 R3)** are structural, framework-owned URL prefixes declared per module (`reservedRoutes` config key) and aggregated by `ModuleManager::getReservedRoutes()`. A prefix maps straight to a routing target (4-tuple); the trailing path becomes content slugs. They are matched **mode-independently** — before the Fetch short-circuit — because a reserved URL like `/media` is reached via `<img src>` (`Sec-Fetch-Mode: no-cors` → Fetch mode), not only by browser navigation; routing them only in Page mode would 404 embedded media. They are matched on raw post-language segments (folder/file slugs are structural, never language-translated). Used for delivery URLs that must NOT depend on a navigation/alias seed. A prefix declared by two modules is a fail-fast config error.

- **Stateless reserved routes (since 2026-09-02):** a reserved-route target MAY declare `'stateless' => true` (e.g. a future `/api`). `Request::isStateless()` then returns true and `Bootstrap::pullUp()` takes the stateless branch: no session, no locale/navigation logic, no page cache; `ApiKeyGuard` (bearer key → tenant via a declared `TenantKeyResolverInterface`) replaces `AccessGuard`, and the `ExceptionHandler` always answers the JSON API error envelope — never HTML. See [`bootstrap.md`](bootstrap.md) and `docs/03-development/api-envelope-v1-2026-09-02.md`. API actions are mode-agnostic: a server-to-server request carries no `Sec-Fetch-Mode` (→ Page mode), a browser fetch does (→ Fetch mode) — stateless actions MUST NOT carry `#[Fetch]`/`#[Page]` attributes.

- URL schema is 4 segments: `/module/group/controller/action` (since 2026-05-19, see ADR-005).
- Fetch mode always skips navigation lookup → uses convention routing directly.
- Per-controller `defaultAction` (since 2026-05-04, deviation-only since 2026-07-16): the module-level `defaultAction` is the convention (backend `list`); a controller entry configures only a deviation.
- Per-group `defaultController` (since 2026-05-19): each group declares its default controller in `groupDefaults`.
- `ControllerHandler::has*()` methods both validate AND set state (CQS trade-off by design).
- Old 3-segment URLs throw `NotFoundException` — strict, no redirect layer (see ADR-005).
- **NavigationAlias is the public URL layer (ADR-015).** A `NavigationAlias.path` maps a clean URL to a navigation; the path remainder after the matched alias is captured as **content slugs** and passed to the action via `Request::getSlugs()` — but only for an alias with `accepts_slugs` (since 2026-09-17; without it the alias matches its exact path and a remainder is a MISS → 404). The old per-entry `params`/friendly-`url` mechanism was removed (Phase 4). See [`navigation.md`](navigation.md#navigationalias--content-slugs-since-2026-06-08-adr-015).

- **A request that carries content slugs is never page-cached** (`PageCachePolicy`): `PageIdentity` has no slug dimension, so `/referenzen/a` and `/referenzen/b` would share one entry (ADR-015 D2, key-by-URL, still deferred).

## flow

```text
Bootstrap::pullUp()
  → Request::runParsing()
      1. extractLanguage()             strip /de/ or /fr/ prefix; throw InvalidRouteException if 2-char invalid lang
      2. matchReserved(segments)       longest-prefix reserved route (ModuleManager::getReservedRoutes)
              HIT  → assign 4-tuple from the reserved target; remainder → content slugs; RETURN
              (runs before the alias question AND before the Fetch short-circuit —
               mode-independent; reserved segments are never translated)
      3a. Fetch mode                   → parsePathSegments() directly (no nav lookup, NO translation)
      3b. Page mode + segments         → AliasPathResolver::resolve(segments, language)
              "is this an alias?" — non-default language: translate the segments, look the
              alias up by the translated path, then by the raw one; exact match, or prefix
              when the alias has accepts_slugs (remainder = content slugs, RAW)
              HIT  → enforceLocalizedForm()  301 to the single localized form of the ALIAS
                     PART if spelled differently (read methods, non-default language)
                     assign 4-tuple from the alias's navigation; remainder → content slugs
              MISS → segments stay AS REQUESTED (no translation, no 301)
                     Router::match(path) → NavigationService::findByPath()  (static nav, 4-tuple)
                       HIT  → assign 4-tuple from entry
                       MISS → parsePathSegments() (convention fallback)
      3c. Page mode + no segments      → parsePathSegments() (convention fallback → default module)
  → ControllerHandler::lock()          freeze resolved state
```

(Language-session reconciliation runs later, in `Dispatcher::execute()` — see [`i18n.md`](i18n.md).)

There is no blanket translation step any more: the former step 3
(`translateSlugsToCanonical()`, "localized → canonical for every segment before anything is
matched") was removed on 2026-09-17. Translation now happens INSIDE the alias question and
nowhere else — see [`translation.md`](translation.md) TRANS-ALIAS-001.

## routing strategies

| Strategy | Source | When |
|---|---|---|
| Reserved Route | `reservedRoutes` module config (`path prefix` → 4-tuple, longest-prefix; remainder = content slugs), aggregated by `ModuleManager::getReservedRoutes()` | structural framework-owned delivery URLs, mode-independent (`/media/{area}/…`); resolved before everything else |
| NavigationAlias | `navigation_aliases.json` (`path` → navigation; EXACT path by default, longest-prefix only with `accepts_slugs`, remainder = content slugs) | friendly/clean URLs (`/home`, `/login`), dynamic detail URLs (`/schweiz/stadt/basel` — alias `/schweiz/stadt`, `accepts_slugs` on) |
| Static navigation | `navigation.json` (canonical 4-tuple path) | direct canonical hit (`/frontend/main/index/home`) — matched on the segments as requested |
| Convention fallback | URL segments positional (4 segments) | alias + nav miss, Fetch mode, default routes |

Only the NavigationAlias row sees the slug table (and only in a non-default language, to ask the alias question). The other three resolve the segments as they arrive — a localized technical URL does not exist.

Nav-Hits use `assignModule` + `assignGroup` + `assignController` + `setAction` — no cascade. All four values come from the matched navigation. The canonical path is built on-the-fly in `Navigation::getCanonicalPath()`; the public URL is `NavigationService::urlFor()` (alias-aware).

## convention fallback (4 segments)

```text
/module/group/controller/action  → 4 segments, exact (assign + setAction, no cascade)
/module/group/controller         → controller's defaultAction (cascade)
/module/group                    → groupDefaults[group] + that controller's defaultAction (cascade)
/module                          → defaultGroup → groupDefaults[defaultGroup] + defaultAction (cascade)
/                                → defaultModule + defaultGroup + groupDefaults[defaultGroup] + defaultAction (cascade)
```

`parsePathSegments` has two branches (since 2026-05-20):

- **4 or more segments** → `assignModule` / `assignGroup` / `assignController` / `setAction`. No default cascade — explicit values from the URL win. Extra segments beyond index 3 are silently ignored.
- **0–3 segments** → `setDefaults()` then positional `setModule` / `setGroup` / `setController`. Each `set*` cascades into its next level's default (e.g. `setController` resolves `defaultAction` if no segment 3 follows).

Cascade order for partial URLs (positional segments 0–2):

```text
0 → setModule         module key      (cascades → setGroup(defaultGroup))
1 → setGroup          group key       (cascades → setController(defaultController))
2 → setController     controller key  (cascades → setAction(defaultAction))
```

- Last segment containing `.` (e.g. `/favicon.ico`): throws `FileNotFoundException`.
- Old 3-segment URLs (`/backend/login/login`, `/backend/navigation/list`): `NotFoundException` — no fallback to "treat segment 1 as controller in default group".
- Before 2026-05-20 the 4-segment branch also cascaded — `setController` would resolve a default action even when segment 3 was about to set an explicit one, causing premature `NotFoundException` for POST-only controllers (e.g. `SystemController::clearCacheAction`).

## per-group defaultController

`setGroup()` resolves the default controller in this order:
1. `groupDefaults[$group]` in module config — required for every declared group
2. `NotFoundException` if the group is not declared

```php
'defaultGroup'   => 'system',
'groupDefaults'  => [
    'system'  => 'dashboard',
    'content' => 'navigation',
    'users'   => 'user',
],
```

## per-controller defaultAction

`setController()` resolves default action in this order:
1. `controllers[$group][$Controller]['defaultAction']` in module config (controller-level, group-nested; the group's `'*'` wildcard entry when the controller has none) — configure ONLY deviations
2. Module-level `defaultAction` — the module's **convention** (backend: `list`, frontend: `home`; AUTH-B003, 2026-07-16)
3. `NotFoundException` if neither defined

A controller whose convention-resolved action method does not exist still 404s
(`setAction()` throws) — e.g. `/backend/system/system` (POST-only fetch
endpoints, no `listAction`) stays 404 by design (ADR-005).

The `controllers` map is nested by group (mirrors the controller namespace) so
base names only need to be unique within a group — see `backend.md` AUTH-B002 +
ADR-005 (revised 2026-06-02).

```php
'defaultAction' => 'list',                                     // module convention
'controllers' => [
    'system' => [
        'LoginController'     => ['defaultAction' => 'login',    ...],  // deviation
        'DashboardController' => ['defaultAction' => 'overview', ...],  // deviation
        // everything else inherits the `list` convention — no entry
    ],
]
```

## language extraction

- First path segment, exactly 2 alpha chars and a valid language → extracted, removed from segments.
- Exactly 2 chars but not valid → `InvalidRouteException` (prevents `/de` silently matching module "de").
- Default language: `I18n::getDefaultLanguage()` — config key `defaultLanguage` (`de` by default); the default language never carries a prefix.

## Request public API

```php
runParsing(): void          main entry — call once in Bootstrap::pullUp()
getModule(): string
getGroup(): string
getController(): string
getAction(): string
getSlugs(): list<string>    content slugs captured after a slug-accepting NavigationAlias or a reserved-route match (ADR-015, ADR-017 R3); [] otherwise / Fetch / convention
getLanguage(): string
getMethod(): string         lowercase: 'get', 'post', 'head', ...
isGet(): bool
isPost(): bool
isHead(): bool
isReadMethod(): bool        true for GET and HEAD
getMode(): RequestMode
hasQueryString(): bool
getGetParameter(string $key): mixed
getPostParameter(string $key): mixed
getIfNoneMatch(): ?string   raw If-None-Match header value
isStateless(): bool         true when a reserved route declared `stateless` matched
getPathWithoutLanguage(): string   canonical path without the language prefix (language-switch links)
getRawRequestUri(): string  the request target as sent, STILL PERCENT-ENCODED, query included (ROUTE-DECODE-001) — goes back into a link, Location or log line as is; never decode and reassemble it
```

Excerpt — the routing-relevant methods. `Request` also carries the HTTP-input accessors (uploads, JSON body, cookies, client IP, bearer token …); see [`security.md`](security.md) and [`fetch.md`](fetch.md).

## ControllerHandler

```php
hasController(string $module, string $group, string $controller): bool   // validates AND sets currentModule + currentGroup + currentControllerClassName
hasAction(string $action): bool                                          // validates AND sets currentActionMethod; public/protected, non-static, no required parameter only (ROUTE-ACTION-001)
lock(): void                                                             // freeze after routing — must call before Dispatcher
getCurrentModule(): string                                               // throws LogicException if not yet resolved
getCurrentGroup(): string                                                // throws LogicException if not yet resolved
getCurrentControllerClassName(): string                                  // throws LogicException if not yet resolved
getCurrentActionMethod(): string                                         // throws LogicException if not yet resolved
getCurrentControllerInstance(): object                                   // lazy — creates instance on first call
```

Safe to call `get*` only after `lock()`. The `group` argument feeds `Naming::toControllerClassName($prefix, $group, $controller)` — empty `$group` returns the flat-namespace form (used by genuinely flat modules; see ADR-005).

## RequestMode (enum)

| Mode | Trigger |
|---|---|
| `Page` | regular browser navigation (`Sec-Fetch-Mode: navigate` or absent) |
| `Fetch` | AJAX/partial request (any other `Sec-Fetch-Mode` value) |

`Fetch` mode skips navigation lookup → straight to convention routing. Accept-header fallback intentionally removed — the mode never decides API dispatch; API clients ride stateless reserved routes, where the mode is irrelevant.

## action constraints (attributes)

Actions can declare their expected `RequestMode` and HTTP method via PHP attributes on the action method. The `Dispatcher` reads them via Reflection BEFORE invoking the action and throws `NotFoundException` on violation.

| Attribute | Effect |
|---|---|
| `#[Fetch]` | Action requires `RequestMode::Fetch`. Page-mode (browser navigation) → 404. |
| `#[Page]` | Action requires `RequestMode::Page`. Fetch-mode (AJAX call) → 404. |
| `#[HttpMethod('POST', ...)]` | Action accepts only listed methods (variadic). Other methods → 404. |
| `#[Csrf]` | Write methods require a valid CSRF token (`X-CSRF-Token` header or `csrf_token` body field). Enforced by `AccessGuard` (not the Dispatcher); failure → Fetch: error envelope, Page: 303 to `/`. See [`security.md`](security.md) CSRF contract. |

Attributes are **opt-in**. Without any attribute the action handles dispatch itself (e.g. `LoginController::loginAction` branches on `isPost()` internally).

```php
use Z77\Shared\Attributes\Fetch;
use Z77\Shared\Attributes\HttpMethod;

#[Fetch, HttpMethod('POST')]
protected function clearCacheAction(): FetchResponse { ... }
```

Enforcement point: `Dispatcher::enforceActionConstraints()`. Error rendering: `ExceptionHandler::handle()` reads the `RequestMode` and serves the 404 page for Page or JSON 404 for Fetch (`format='auto'` default) — see «error pages».

Constraints and the guard run on the class name, before the controller is constructed — the instance is made only once nothing refused, right before `run()` (security.md DISPATCH-ORDER-001). PHP does not inherit attributes: a method redeclared in a subclass or over a trait method carries only its own. The dispatcher therefore throws a `LogicException` when a redeclaration lacks a `#[Csrf]`, `#[HttpMethod]`, `#[Fetch]`, `#[Page]` or `#[Stateless]` of the parent or trait declaration; an unchanged inherited method keeps its attributes and passes (ADR-006 amendment 2026-12-12, security.md CSRF-REDECLARE-001). A class-level `#[Stateless]` covers subclasses, like `#[UrlLanguage]`.

## exceptions thrown during routing

| Exception | When |
|---|---|
| `NotFoundException` | module, controller, or action not found → 404 |
| `FileNotFoundException` | last path segment contains `.` (static file hit) → 404 |
| `InvalidRouteException` | 2-char segment that is not a valid language code → 400 |
| `LocalizedRedirectException` | alias hit spelled differently from its localized form → 301 (`enforceLocalizedForm()`) |

All caught in `Bootstrap::pullUp()`: the three errors are forwarded to `ExceptionHandler::handle()`, `LocalizedRedirectException` is answered with a 301 `RedirectResponse` before dispatch.

Anything thrown later and caught nowhere (an action, a template, the dispatcher) reaches `ExceptionHandler::handleUncaught()` and answers **500** — also in DEBUG, where it used to go out as 200 (since 2026-09-22, [`bootstrap.md`](bootstrap.md) BOOT-ERR-001).

## error pages

What a request that ends without a page answers (since 2026-12-20, ROUTE-404-PAGE-001). The status
never changes: 404 stays 404, no redirect. `ExceptionHandler` decides status, format and headers;
`Z77\Core\Exception\ErrorPage` answers the markup.

| Who asks | Gets |
|---|---|
| a person, unknown address / page / entry on the website | 404 in the website's layout with the menu, in the language of the address |
| a person, unknown address below a view area with `public => false` (the backend) | 404, the **plain page**: no menu, no module, no message; byte for byte the same signed in and signed out; always German, link to `/backend` |
| a person, invalid route (`InvalidRouteException`) | 400, plain page |
| a person, an error nobody caught | 500, plain page |
| an embedded or machine-read file (`Request::isForAsset()`: by ending, unless `Sec-Fetch-Mode: navigate`) | 404, one short sentence; no layout is rendered |
| a fetch request | JSON `{error, code, details}`; in production `error` is the same short sentence, never the exception's message |
| a stateless route (/api) or action | the JSON envelope, unchanged |
| HEAD | status and headers, nothing rendered |

Every one of them is `no-store` and `noindex` (`X-Robots-Tag`) and carries the security headers when
it is HTML; none enters the page cache. With `display_errors` on (DEBUG) class, message, place and a
trace without arguments stand under the page (`<pre class="z77-error-details">`), escaped.

**The website's page** is `{defaultGroup}\ErrorController::notFound()` of the default module — a normal
page with a normal template, except that the method does not end in `Action`: no URL reaches it, so it
can never answer 200. `ErrorPage` turns the request over to it (`ControllerHandler::enterErrorPage()`,
`Request::enterErrorPage()`) and renders it like a `#[Stateless]` read: no session, nobody signed in,
no admin overlay, and the requested path dropped, so no link, canonical or language switch repeats it.
A page whose content is missing or not published, an unknown article or slug (`NotFoundException` in an
action) end there too.

**The plain page** needs nothing that may be what failed: no layout, session, database, config or
FileFinder. The template is found by its fixed path, its texts (de, en, fr) are constants in
`ErrorPage`, its stylesheet is a static file. It also stands in when the website's page cannot be
rendered — logged as «ErrorPage: the 404 page could not be rendered» —, also after a fatal, with the
status kept. When even `ErrorPage` cannot be loaded (a half-uploaded release), one sentence remains.

**A project's own page:**

| To change | Write |
|---|---|
| the words of the website's 404 | `override/z77/shared/res/i18n/<lang>.json`, keys `errorPage.notFound.label`, `.title`, `.text`, `.home` |
| its content | `override/z77/module/frontend/res/view/templates/Main/ErrorController/notFound.tpl.php` |
| the plain page (400, 500, backend, fallback) | `override/z77/shared/res/view/templates/errorPage.tpl.php` — copy the kernel's; the values arrive escaped (`$status`, `$language`, `$label`, `$title`, `$text`, `$linkUrl`, `$linkLabel`); call no function in it. When it fails the kernel's is taken |
| the look of the plain page | an own stylesheet linked from that template |

A project whose default module is not `module-frontend` gives it an `ErrorController` with a
`protected function notFound(): HtmlResponse` in its default group; without one the plain page is
shown. A layout that needs a session or a signed-in person (an account name in the header) MUST ask
`Request::isStateless()` first, else it throws here and the visitor gets the plain page.

Not covered: a missing `vendor/autoload.php` (PHP's own blank 500 — `index.php` holds no logic), and
whether a refused page reveals that it exists: an existing backend address signed out redirects to the
login, an unknown one answers 404 (existing behaviour, not changed).

## rules

- When calling any `ControllerHandler::get*()` method → MUST call `lock()` first (LogicException otherwise)
- When writing an action → MUST declare it `protected` (the convention) or `public`, non-static, without required parameters; a helper MUST NOT end in `Action` — a URL resolves every method that does, and only `private`, `static` or a required parameter keeps it out (ROUTE-ACTION-001)
- When configuring a controller in module config → MUST nest its entry under its URL-group key (`controllers[$group]['{Name}Controller']`); MUST set `defaultAction` there ONLY when it deviates from the module-level `defaultAction` convention (AUTH-B003) — a module without a module-level `defaultAction` MUST give every convention-reachable controller one (NotFoundException on convention URL otherwise)
- When declaring a group in module config → MUST list it in `groupDefaults` with its default controller (NotFoundException on convention URL otherwise)
- When constructing a backend URL in templates or JS → MUST use the 4-segment form `/{module}/{group}/{controller}/{action}` (e.g. `/backend/system/login/login`); MUST NOT use the old 3-segment form
- When registering a framework-owned structural delivery URL (e.g. `/media`) → MUST declare it as a reserved route (`reservedRoutes` in the module config, prefix → 4-tuple); MUST NOT seed a phantom navigation node + alias for it. The prefix MUST be unique across all modules (fail-fast otherwise)
- When declaring a session-less API route → MUST set `'stateless' => true` on the reserved-route target; its actions MUST NOT carry `#[Fetch]`/`#[Page]` (mode-agnostic) and MUST NOT resolve session-bound services (unregistered on that path — see [`bootstrap.md`](bootstrap.md))
- When handling a Fetch request → MUST skip navigation lookup; MUST use convention routing. Reserved routes are the exception — they are matched before the Fetch short-circuit (a reserved URL reached via `<img src>` is Fetch mode), so a reserved delivery URL MUST NOT rely on Page mode
- When the last path segment contains `.` → MUST throw `FileNotFoundException` (static file detection; checked in `parsePathSegments()`, i.e. on the convention path only)
- When a page needs a localized URL → MUST give it a `NavigationAlias` and localize the ALIAS path via the slug table; MUST NOT expect a technical path (`/{module}/{group}/{controller}/{action}`) to localize — since 2026-09-17 technical paths resolve as written in every language, and `/fr/frontend/main/index/situation` is a 404
- When an alias must serve a path remainder (a detail page) → MUST set `accepts_slugs` on it, and the action MUST answer an unknown slug or a wrong slug count with `NotFoundException`; MUST NOT rely on the old unconditional prefix match (`/kontakt/foo` is a 404 now) and MUST NOT translate the remainder — it arrives raw
- When an action finds nothing for its address → MUST throw `NotFoundException` (its message shows in DEBUG only, never to a visitor); MUST NOT build an own «not found» answer with status 200 or a redirect
- When a layout, partial or service used by the website's layout reads the session, the signed-in person or the CSRF token → MUST ask `Request::isStateless()` first: the 404 page and every `#[Stateless]` page are rendered without them (`PageEditing::available()` is the example)
- When building an internal URL in PHP or a template → MUST pass the canonical path through `localizedUrl()` (which asks `AliasPathResolver` whether it is an alias); MUST NOT prepend `/{lang}` by hand and MUST NOT translate single segments with `SlugTranslator` outside that resolver
- When an action accepts only a specific HTTP method or mode → SHOULD declare it via `#[Fetch]` / `#[Page]` / `#[HttpMethod(...)]`; MUST NOT duplicate the check with `if (!isPost())` inside the action
- When redeclaring an inherited or trait action → MUST repeat its guard attributes (`#[Csrf]`, `#[HttpMethod]`, `#[Fetch]`, `#[Page]`, `#[Stateless]`); the dispatcher fails fast with a `LogicException` otherwise (ADR-006 amendment 2026-12-12, CSRF-REDECLARE-001)
- When building a same-page link, a return path or a log line from the request → MUST use `Request::getRawRequestUri()` as it is (encoded as sent); MUST NOT decode it and put it back together — `?token=a%26b` stays `a%26b` (ROUTE-DECODE-001)

## see also

- [`../02-decisions/adr-005-module-architecture-and-url-grouping.md`](../02-decisions/adr-005-module-architecture-and-url-grouping.md) — full rationale for the 4-segment URL schema and group-aware namespace mapping
- [`../02-decisions/adr-006-action-constraints.md`](../02-decisions/adr-006-action-constraints.md) — attribute-based mode/method constraints for actions (2026-05-20)
- [`../02-decisions/adr-015-navigation-alias-and-content-slugs.md`](../02-decisions/adr-015-navigation-alias-and-content-slugs.md) — NavigationAlias precedence, content slugs, the model behind the alias-first inbound flow
- [`navigation.md`](navigation.md) — NavigationAlias + content-slug details, `matchAlias`/`urlFor`

## known issues

- **ROUTE-CASE-001** — resolved 2026-11-01 (framework-wide, found by the 2FA review). `Request` lower-cases a segment and PHP finds a method in any casing (`method_exists`), but the role lookup is exact: `/backend/system/backend-user/twoFactorReset` became `twofactorresetAction`, ran `twoFactorResetAction`, and its role entry was never read, so the controller's role decided. `ControllerHandler::resolveAction()` now hands on the declared name (`ReflectionMethod::getName()`), `resolveController()` the same for the class (`back-up` on a case-insensitive filesystem). Other casings of a URL keep working, for whoever may use the route. Nothing depended on the old behaviour: all 546 `*Action` methods of the framework and the projects already resolve to their declared name from their kebab URL, no navigation seed or `defaultAction` uses another form. Verified: `tests/backend-2fa.php` «URL casing».

- **ROUTE-ACTION-001** — resolved 2026-12-11 (found by a security verification). `ControllerHandler::resolveAction()` asked only `method_exists()`, so any method ending in `Action` was a route — also a private helper: `ProfileController::sectionAction(string $section, …)` answered `/member/main/profile/section` (it crashed there: the dispatcher calls from the parent class and passes no arguments, so no harm beyond a 500, but a private helper without parameters would have run). Now a private, a static, and a method with a required parameter do not resolve (404). Protected stays the norm — 487 framework actions are protected, so «public only» was not an option. The helper is renamed `shellActionFor()`. Verified: `tests/stateless-action.php` K1–K7 (source and unit, not run yet).

- **ROUTE-DECODE-001** — resolved 2026-12-12 (external review [EXT-KERNEL-02](../03-development/external-review/findings/03-kernel-request-response.md), owner decision). **What:** `Request` decoded the whole request target first and then parsed it as a URL behind an origin built from `Host`: an encoded `%3F` / `%23` ended the path (`/backend%3F/x` routed as `[backend]`, the rest ignored), an encoded `%2F` became a structural separator, the base path was stripped as a text prefix (`/shopping` under `/shop` became `ping`), and a Host `parse_url()` could not read (`a:99999`) raised a `TypeError`. A front server and the router could thus disagree about which path a request names. **Where:** `Request::setRawRequestUri()`, `setPathSegments()`, `removeBasePath()`, `runParsing()`; `requestOrigin()` / `parseUrl()` removed. **Decision:** the path is cut from the raw `REQUEST_URI` at the first `?` or `#` before any decoding, without Host; it is split on `/` (empty segments dropped, `"0"` kept), each segment is `rawurldecode`d; a segment that decodes to `/`, `\` or a control character (`\x00`–`\x1F`, `\x7F`) marks the request, and `runParsing()` throws `NotFoundException` (404, the routing path Bootstrap already catches); the base path is removed only as whole leading segments. The cleaning and casing of segments stay as they were (ROUTE-CLEAN-001, ROUTE-CASE-001). **`getRawRequestUri()` contract (owner):** the original request target as sent, still percent-encoded, query included — callers put it back as is: the frontend overlay's `returnPath`, the preview bar's live link, the member tenant switch's `back`, the member language links' query (`memberQuery`: `?token=a%26b` stays `a%26b`, it used to be decoded and reinserted as two parameters) and the API log (an encoded newline can no longer split a line). The dialog fallback (SEC-REDIRECT-002) reads only the last segment of it, which carries no encoding for a real action name. Verified: `tests/routing-alias-first.php` «request target» section — written, not run yet. *Not decided, left as is:* a literal or encoded dot segment (`.`, `..`, `%2e%2e`) still reaches a reserved route or a slug-accepting alias as a slug (the finding's «dot-segment policy for slug consumers»); a single segment like `/backend%3F` is cleaned to `backend` by ROUTE-CLEAN-001.

- **ROUTE-001** — resolved 2026-05-20. `parsePathSegments` always cascaded through `set*` methods even with 4 explicit segments, causing premature `defaultAction` resolution. Symptom: `/backend/system/system/clear-cache` (Fetch POST) threw `NotFoundException: No default action defined for controller: system`. Fixed by branching at 4-segment boundary — `assign*` + `setAction` without cascade.
- **ROUTE-002** — resolved 2026-05-20. POST-only actions checked `isPost()` internally and returned a `FetchResponse` with error status — on browser GET this rendered raw JSON. Replaced by declarative `#[Fetch, HttpMethod('POST')]` attributes, enforced in `Dispatcher::enforceActionConstraints()` BEFORE the action runs; `ExceptionHandler` renders HTML 404 in Page mode or JSON 404 in Fetch mode.
- **ROUTE-003** — resolved 2026-05-21, _superseded 2026-06-08 (ADR-015)_. Added `params` subset matching for same-route siblings. **Removed in Phase 4:** `params` is gone; same-route discrimination is now a content slug + alias path. `findByPath`/`resolveCurrent` match the bare 4-tuple; `$_GET` is no longer appended for routing.
- **ROUTE-RESERVED-001** — resolved 2026-06-23 (ADR-017 R3). Added the **Reserved-Route tier** as the highest routing precedence (`Request::matchReserved`, longest-prefix over `ModuleManager::getReservedRoutes()`), matched before NavigationAlias / static nav / convention AND before the Fetch short-circuit. `/media` moved from a phantom navigation node (id 26) + NavigationAlias (id 8) to a `reservedRoutes` entry; node 26 + alias 8 removed from the seeds (`packages/kernel/core/data/framework/routing/navigation*.default.json`) and the live skeleton. Since R4c the route is declared in `module-dms` (`dmsConfig`, `/media` → `dms/media/output/serve`) and served by `OutputController` (it was briefly `frontend/media/media/serve` + `MediaController` in R3, both now removed). The mode-independence is the point: an `<img src="/media/…">` request is Fetch mode, which previously skipped alias/nav lookup and 404'd via convention. Verified via throwaway CLI smoke (14 checks: `/media/foo/bar.pdf` resolves identically in Page + Fetch mode with slugs `[foo, bar.pdf]`, bare `/media` resolves with empty slugs, non-reserved `/nope/x` falls through to a `NotFoundException`, aggregated map exposes `/media`). **After deploying this change the APCu/page cache must be cleared** (the nav/alias JSON was edited directly, not through the entity manager, so auto-invalidation does not fire).
- **ROUTE-ALIAS-001** — resolved 2026-06-08 (ADR-015). Inbound routing gained **NavigationAlias precedence** (`Router::matchAlias`, longest-prefix) before static-navigation `findByPath` and convention fallback. The matched alias supplies the 4-tuple; trailing segments are captured as content slugs (`Request::getSlugs()`). Verified: `/home/alpha/beta` → home action with slugs `[alpha,beta]` (was 404 via convention). See `navigation.md` NAV-ALIAS-001. _(Since 2026-06-09 the longest-prefix matcher lives in `NavigationUrlResolver`; `Router::matchAlias` resolves its `navigationId` to a `Navigation` — see `navigation.md` NAV-RESOLVER-001.)_

- **ROUTE-ALIAS-002** — resolved 2026-09-17 (amendment to ADR-014 + ADR-015, build plan `docs/03-development/plan-alias-first-routing.md`). Inbound routing is **alias-first**: the blanket translation step (`Request::translateSlugsToCanonical()`) is gone, `Routing/AliasPathResolver` translates only to ask "is this an alias?", and a MISS resolves static navigation → convention on the segments as requested. Two defects were behind it: (1) a localized VALUE equal to a technical identifier — with `kontakt → contact` the fr endpoints `/fr/frontend/main/contact/get-form` and `/fr/frontend/main/contact/danke` were rewritten to `…/kontakt/…` and 404'd; (2) an alias matched as a prefix ALWAYS, so one page served unlimited URLs (`/kontakt/foo`) whose page-cache identity had no slug dimension. New: `NavigationAlias.accepts_slugs` (exact match by default), `enforceLocalizedForm()` (301 on the alias part only, `rawurlencode`d, query carried over) replacing `enforceLocalizedSlug()`, slug requests bypass the page cache, and the navigation/alias/router/resolver services moved into `Bootstrap::pullUpServices()` so `localizedUrl()` also works in a job or a mail. Deliberate behaviour changes: `/fr/frontend/main/index/lage` 200 without a 301 (was 301 → `…/situation`), `/fr/frontend/main/index/situation` 404 (was 200), `/kontakt/foo` 404 (was the contact page), a remainder is no longer translated. Verified: `php tests/routing-alias-first.php` (59 checks) + an end-to-end run of the request matrix against a real installation.

- **ROUTE-404-PAGE-001** — resolved 2026-12-20 (reported 2026-12-09 by the studio-vonaarburg.ch migration). An unknown address answered a bare «404 — Module not Found: <segment>», an uncaught error a bare «500»: no frame, no menu, an internal message in English, and no way for a project to give it a page. Now «error pages» above: the website's 404 in its own layout through `ErrorController::notFound()`, one plain page for everything else, both replaceable under `override/`; no config key. A project's own 404 handling (an action with the status set by itself, an own `ExceptionHandler`) keeps working: the names and signatures of `ExceptionHandler` are unchanged, and a project `Main/ErrorController` without `notFound()` only means the plain page. Found on the way: `PageEditing::available()` asked for `AuthService` on a stateless request, so a `#[Stateless]` page that prints stored page content (the website's footer) died — it answers «no» there now. Verified: `php tests/error-pages.php` (83 checks over PHP's built-in server).

- **ROUTE-GROUP-001** — resolved 2026-11-16 (found in the z77.ch error log, 8× since 2026-11-12). A module without a `defaultGroup` — `contact`, whose screens are mounted under `/backend/contact/…` and which deliberately has no URL of its own — answered a public `GET /contact`, `/contact/` or `/contact/contact` with **500**: `Request::setModule()` accepted the module and then called `ModuleManager::getDefaultGroup()`, which throws a `RuntimeException`. `setModule()` now accepts a module only when it has a `defaultGroup`; otherwise it throws `NotFoundException` → 404, the same as an unknown module. Verified by the z77.ch smoke after the release (`/contact`, `/contact/contact` → 404); `tests/routing-alias-first.php` unchanged green.

- **ROUTE-CONV-001** — open, existing behaviour (not introduced by ROUTE-ALIAS-002). Don't assume a convention URL is rejected when it carries more than 4 segments: `parsePathSegments()` branches at `count >= 4`, assigns segments 0–3 positionally and **silently ignores the surplus**, so `/frontend/main/index/home/whatever/else` answers 200 with the same page as `/frontend/main/index/home` — unlimited URLs for one cacheable page, and the page-cache identity is the same 4-tuple for all of them. Reserved routes and slug-accepting aliases hand a remainder to the action on purpose; the convention path has no such contract and should 404 instead. Not changed with the alias-first rework (deliberately out of scope).

- **ROUTE-CLEAN-001** — open, existing behaviour. Don't read "resolved as written" strictly on the convention path: the segment cleaners **rewrite instead of reject**. `Request::cleanAndTranslate()` runs `StringCleaner::cleanAlpha()` (module/group, strips everything but `a-z-_/`) or `cleanAlphaNum()` (controller/action) over each segment, so `/frontend2/main9/index/home` is cleaned to `frontend` / `main` / `index` / `home` and answers 200 — a second URL for the same page, again sharing its cache identity. The alias layer is unaffected (an alias path is compared literally); only module/group/controller/action segments pass a cleaner.

## pending

- **ROUTE-DYN-001** — dynamic friendly detail routes (`/schweiz/stadt/basel` → one action that resolves the entity). Core shipped via ADR-015 (NavigationAlias + content slugs, `matchAlias` with opt-in `accepts_slugs`, `getSlugs`, `urlFor`; navigation.md NAV-ALIAS-001, NAV-RESOLVER-001). Deferred until the first real detail-page controller exists (decision 2026-06-09), then built on the decided designs of ADR-015 §D2–D4: PageCache key `(language, localized URL path)` (D2); entity-slug translation from an indexed store fed by entities — the action's lookup, not a URL rewrite (D3, amended 2026-09-17); metadata from the entity via an override hook (D4). See [`navigation.md`](navigation.md), [`translation.md`](translation.md), [`metadata.md`](metadata.md).
- **Owed test runs of ROUTE-404-PAGE-001** (2026-12-20, owner decides): `uncaught-error-status`, `security-headers`, `layout-module` (their expectations were adapted, not run), `api-stateless-guard`, `stateless-action`, `page-cache`, `routing-alias-first`, `backend-access`, `state-changing-get`, `content-page-editor`, `translation-catalog`, `installer-asset-publish`.
- **ROUTE-REDIRECT-001 — no redirect layer: no old-URL 301 map, no host canonicalisation** (reported 2026-12-09 by the studio-vonaarburg.ch migration (the project works around it meanwhile; not urgent)). Checked in code: the only 301 is `Request::enforceLocalizedForm()` (the localized alias form); there is no redirect map and no host (www / apex, https) canonicalisation. A migrated project needs both for its old URLs and generates an `.htaccess` block instead. Undecided — owner's call.
