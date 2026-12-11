# Review pack 03 — Kernel: request and response

**Status:** `[CURRENT]`
**Date:** 2026-12-11
**Area code:** `KERNEL`

How one HTTP request becomes one response: front controller, request parsing and routing,
dispatch with action constraints, CSRF, the typed responses, security headers and error
output. Role logic (AccessGuard's ACL, sessions) is pack 01; file delivery itself is pack 04;
template escaping and client JavaScript are pack 05; the page cache is pack 06. Look at those
only where this area hands something to them.

---

## 1. Scope

Read these. All paths are repo-relative and exist at the reviewed commit.

| File | Role |
|---|---|
| `packages/kernel/core/public/index.php` | Front controller; resolves the release root from `DOCUMENT_ROOT`, boots, dispatches |
| `packages/kernel/core/src/Bootstrap.php` | `__construct()`: error handlers, `DEBUG` from `var/state/debug.flag`, `display_errors`; `pullUp()`: routing, then the choice of branch (stateful / stateless route / `#[CapabilityPost]` / cross-origin door / `#[Stateless]`) and the guard per branch |
| `packages/kernel/core/src/Http/Request.php` | The only reader of HTTP input: URI decoding, language prefix, reserved routes, alias → static nav → convention, `RequestMode`, Host/base URL, CSRF header, client IP, cookies, the session-free markers |
| `packages/kernel/core/src/Http/RequestMode.php` | `Page` / `Fetch`, decided by `Sec-Fetch-Mode` |
| `packages/kernel/core/src/Routing/AliasPathResolver.php`, `Router.php` | Alias lookup (translation only inside it), static navigation match |
| `packages/kernel/core/src/Services/ModuleManager.php` | `getReservedRoutes()`, `hasModule()`, `hasGroup()`, `getNamespacePrefix()`, default group/controller/action |
| `packages/kernel/core/src/Controller/ControllerHandler.php` | Segment → controller class (`resolveController`) and action method (`resolveAction`), `lock()` |
| `packages/kernel/shared/src/Libraries/Convention/Naming.php` | `toControllerClassName()`, `toActionMethod()`, `toCamelCase()`, `toNamespaceString()` |
| `packages/kernel/shared/src/Libraries/Cleaner/StringCleaner.php` | `cleanAlpha()` / `cleanAlphaNum()` applied to route segments |
| `packages/kernel/core/src/Routing/Dispatcher.php` | `enforceActionConstraints()`, guard, language reconciliation, page-cache decision, `run()`, `send()` |
| `packages/kernel/core/src/Controller/AbstractBaseController.php` | `run()` / `execute()` (calls the action), response helpers, `dialogPageFallback()` (303), `html()` context (CSRF token, SEO links) |
| `packages/kernel/shared/src/Attributes/` — `HttpMethod`, `Fetch`, `Page`, `Csrf`, `Stateless`, `CapabilityPost`, `CrossOriginPost`, `UrlLanguage` | Declarative action constraints |
| `packages/kernel/core/src/Http/Security/CsrfService.php` | Session token, `validate()`, entity-scoped HMAC tokens |
| `packages/kernel/core/src/Services/AccessGuard.php` | **Only** `enforce()` lines 48–67 and `enforceCsrfAttribute()` (where CSRF is enforced); the role part is pack 01 |
| `packages/kernel/core/src/Services/StatelessAction.php`, `StatelessGuard.php`, `CapabilityPostAction.php`, `CapabilityPostGuard.php`, `CrossOriginPostDoor.php`, `CrossOriginPostGuard.php`, `RequestGuardInterface.php` | Session-free branches and their guards |
| `packages/kernel/core/src/Http/Response/` — `HtmlResponse`, `FetchResponse`, `JsonResponse`, `RedirectResponse`, `NoContentResponse`, `VoidResponse`, `SecurityHeaders` | Typed responses and the header set |
| `packages/kernel/core/src/Http/Response/` — `FileResponse`, `BytesResponse`, `ByteSourceResponse`, `DeliveryPolicy` | Headers only (`Content-Disposition`, type, CSP); delivery logic is pack 04 |
| `packages/kernel/core/src/Exception/ExceptionHandler.php` (+ the exception classes beside it) | `handle()` (404/400 and stateless JSON), `handleUncaught()`, `handleShutdown()` |
| `packages/kernel/core/src/autoload/debug/php/Functions.php` | `setOwnExceptionHandler()`, the DEBUG error box |
| `packages/kernel/core/src/autoload/prod/php/Helper.php` | `localizedUrl()` (internal URL building) |
| `packages/kernel/core/src/Session/SessionManager.php` | Cookie parameters only (`Secure` detection); the session model is pack 01 |

Redirect callers outside the kernel, for question 6 only:
`packages/kernel/shared/src/Listing/ColumnChoice.php` (`returnPath()`),
`packages/module-frontend/src/Ui/Controllers/Main/AdminPanelController.php` (`return`; `safeReturnPath()` is gone, now `packages/kernel/shared/src/Security/LocalPath.php`),
`packages/module-member/src/Ui/Controllers/Main/ProfileController.php` (`mandantAction()`, `back`),
`packages/module-debtor/src/Ui/CustomerPickerTrait.php`, `InvoiceControllerTrait.php`, `DunningControllerTrait.php` (`*Back()` helpers).

Harnesses that state the intended behaviour (read them, they are evidence, not scope):
`tests/routing-alias-first.php`, `tests/form-post-csrf.php`, `tests/csrf-service.php`,
`tests/state-changing-get.php`, `tests/security-headers.php`, `tests/uncaught-error-status.php`,
`tests/stateless-action.php`, `tests/cross-origin-post.php`.

---

## 2. Context to read first

**Topic docs** (`docs/topics/`, single source of truth per area):

- `routing.md` — `## mental model`, `## flow`, `## convention fallback (4 segments)`,
  `## language extraction`, `## action constraints (attributes)`, `## exceptions thrown during routing`, `## known issues`.
- `security.md` — `## mental model` (secure-by-default; the Host header and `DEBUG` are never the
  security control), `## CSRF contract + public-form protection`, `## cross-origin POST door`,
  `## stateless reads`, `## capability POST`, `## rules`, `## known issues` (SEC-002, SEC-005,
  SEC-006, SEC-007, SEC-GET-001, SEC-JSONPOST-001, SEC-HEAD-001), `## pending`.
- `fetch.md` — `## CSRF — synchronizer token pattern`, `## CSRF — entity-scoped token`, `## rules`.
- `bootstrap.md` — `## DEBUG flag mechanism`, `## uncaught errors`, `## rules`, `## known issues`.
- `docs/01-handbook/architecture.md` — `## Request lifecycle`;
  `docs/01-handbook/conventions.md` — `### Naming transformations`, `### HTTP Input`, `### CSRF token — two levels`.

**ADRs** (`docs/02-decisions/`):

- ADR-001 — bootstrap loads only framework infrastructure.
- ADR-003 — every action returns a typed `Response` through a helper.
- ADR-004 — route resolution (Request/ControllerHandler) separated from execution (Dispatcher).
- ADR-005 — 4-segment URL `/module/group/controller/action`, group-aware namespaces, no 3-segment fallback.
- ADR-006 — action constraints as PHP attributes (`#[Fetch]`, `#[Page]`, `#[HttpMethod]`); violation → 404.
- ADR-013 / ADR-014 / ADR-015 — language prefix whitelist; slug translation only inside the alias
  question; NavigationAlias with opt-in `accepts_slugs`; content slugs.
- ADR-017 (R3) — reserved routes, matched first and mode-independently.
- ADR-030 — `canonicalBaseUrl` in `systemConfig`; `Request::getBaseUrl()` throws when empty, never falls back to Host.
- ADR-062 decision 10 — the capability POST (no session CSRF on a POST whose authority is a path token).

**Non-negotiable rules** (`CLAUDE.md`, «Key Rules»):

- CE-first: projects override under `override/`, never edit `vendor/` — an override can replace a framework controller class.
- HTTP input only through `Request` — no `$_SERVER` / `$_POST` / `$_GET` elsewhere (`index.php` is the documented exception).
- Every action returns a typed `Response` via a helper, never `new …Response`.
- Name transformations only through `Naming` (routing, class, method names).
- JavaScript is never an attack surface: the server re-checks everything; a CSP restricts scripts to the own origin.
- A state-changing request needs POST plus a CSRF check; nothing changes on a GET (`security.md` SEC-GET-001 names the deliberate exceptions).

A behaviour that an ADR or topic rule decides deliberately is not a finding — unless you think the decision itself is unsafe; then say so as a separate "challenge" item.

Deliberate decisions in this area, for orientation: Host is used for routing but never for
links (`requestOrigin()` vs `getBaseUrl()`); the client IP is `REMOTE_ADDR` only, no trusted-proxy
list; the mode comes from `Sec-Fetch-Mode` with no `Accept` fallback; fetch POSTs are CSRF-checked
globally (header only), page-mode POSTs opt in via `#[Csrf]` or validate in-action; HSTS is not
sent by default; the page CSP is report-only; `X-Z77-Release` discloses the release name on purpose.

---

## 3. Threat model

- **Anonymous visitor** crafting paths, query strings, methods and headers (`Host`,
  `Sec-Fetch-Mode`, `X-CSRF-Token`, `Content-Type`): must not reach a method that is not an
  action, a controller outside its module/group, a session-free branch for a protected action,
  internals in an error page, or a redirect to a foreign host.
- **Cross-site attacker** riding a signed-in backend user or member (session cookie `SameSite=Lax`):
  no state change without a valid token, in any mode, method or content type.
- **Signed-in member or low-role backend user**: must not widen their reach through routing
  (casing, aliases, convention paths) — the role check itself is pack 01.
- What must hold: one URL resolves to exactly one declared action; every write is token-checked;
  every redirect target is same-site; error output with `DEBUG` off reveals nothing.

---

## 4. Questions

1. **Non-action methods.** `ControllerHandler::resolveAction()` (lines 62–83) accepts any
   `method_exists()` hit for `Naming::toActionMethod($segment)`, and `AbstractBaseController::execute()`
   (lines 123–130) calls it from inside the class. Can a URL reach a private or protected helper whose
   name ends in `Action`, an inherited method of an abstract base or a trait, or a method with required
   parameters? What does the visitor see then?
2. **Controller class resolution.** `resolveController()` (lines 90–109) builds the class from
   `getNamespacePrefix($module)` + group + `Naming::toCamelCase($controller)` and checks only
   `class_exists()`. Can a segment produce an abstract class, a class that is not an
   `AbstractBaseController`, or a class in another module or namespace? Can a module that has no URL of
   its own (a business module mounted under `/backend`) be reached through the 4-segment branch of
   `Request::parsePathSegments()`, which uses `assignModule()` and not `setModule()`?
3. **Inheritance of constraints.** `Dispatcher::enforceActionConstraints()` (lines 237–255) and
   `AccessGuard::enforceCsrfAttribute()` read attributes from the resolved `ReflectionMethod` only, and
   PHP attributes are not inherited. If a project override or a host controller re-declares an action
   without repeating `#[Csrf]` / `#[HttpMethod]` / `#[Fetch]`, does anything notice? Same question for
   class-level `#[Stateless]` in `StatelessAction::applies()` on a subclass.
4. **CSRF coverage.** `AccessGuard::enforce()` (lines 52–60) checks the header only for
   `Fetch && isPost()`; `enforceCsrfAttribute()` covers `#[Csrf]` on non-read methods. Which
   state-changing requests fall outside both: a page-mode POST to an action without `#[HttpMethod]`
   that branches on `isPost()`, a fetch-mode PUT/PATCH/DELETE, a multipart upload, a browser that sends
   no `Sec-Fetch-Mode`? Is the token in `CsrfService` rotated when the identity changes (login, logout,
   `SessionManager::regenerate()`), and can `validateEntityToken()` be satisfied before the session
   holds a token?
5. **Mode chosen by the client.** `Request::resolveRequestMode()` (lines 541–556) takes
   `Sec-Fetch-Mode` as sent. The mode decides alias/navigation lookup, `#[Fetch]` / `#[Page]`, the
   global CSRF check, fragment vs. page rendering and the error format. Is there a request where
   choosing the other mode yields a weaker path (a page-mode POST into an action written for fetch, a
   fragment where a page with a check was expected)?
6. **Redirect targets.** `RedirectResponse::send()` writes `Location` verbatim. Trace every target
   derived from input: `AbstractBaseController::dialogPageFallback()` (lines 96–121, built from the
   percent-decoded `getRawRequestUri()`), `Request::enforceLocalizedForm()`, `urlWithoutLanguage()`,
   `applyLanguageSession()`, `AccessGuard::buildRedirect()` (`loginUrl`, stored `access.origin`),
   `FetchResponse::setRedirect()`, and the module validators listed in §1. Can any of them yield
   `//host`, `/\host`, a control character, or a scheme?
7. **Decoding before parsing.** `Request::setRawRequestUri()` applies `rawurldecode()` (line 609)
   before `parseUrl()` runs `parse_url(requestOrigin() . $uri)` (lines 594–604) and before the split in
   `setPathSegments()`. What do `%2F`, `%3F`, `%23`, `%2E%2E`, and a `Host` header containing `/`, `?`,
   `#` or `@` do to the segments — can the application route a different path than the web server or a
   proxy saw? Do `.` / `..` segments reach `getSlugs()` on reserved routes and aliases (the dot check in
   `parsePathSegments()` is convention-only)? Does `removeBasePath()` (lines 991–1002) need a segment boundary?
8. **Host and scheme.** Apart from `requestOrigin()` and `getHost()`, does any `Host`- or URI-derived
   value reach a link, a redirect, a cache key or a stored page (e.g. `getRawRequestUri()` rendered as a
   return path by `AbstractFrontendController` and `AbstractMemberController`)? `Request::isHttps()` and
   `SessionManager` read only `$_SERVER['HTTPS']`: what happens behind a TLS-terminating proxy?
9. **Error output.** `ExceptionHandler::handle()` prints `getTraceAsString()` into HTML when
   `display_errors` is on (line 72) and returns `getTrace()` as `details` in JSON (line 63);
   `handleUncaught()` and the DEBUG box in `setOwnExceptionHandler()` print message and trace too. With
   `DEBUG` legitimately on a public host, what does an anonymous visitor get, and can request input be
   reflected unescaped into that HTML? With `DEBUG` off, does any 4xx/5xx path still carry internals?
10. **Header set per response type.** `SecurityHeaders::send()` (lines 40–54) skips any header
    already set. Which answers go out without the set or without a `Cache-Control` of their own
    (`RedirectResponse`, the Bootstrap 301, `FetchResponse::send()`, `JsonResponse`,
    `NoContentResponse`, the JSON branches of `ExceptionHandler`)? Does any of them carry user-specific
    data that a shared cache could keep? Is `DeliveryPolicy::apply()`'s `Content-Disposition` filename
    safe against quotes and non-ASCII?

---

## 5. Known open issues — skip these

Already recorded; report them only if you see a worse consequence than the entry states.

| ID | Where | Gist |
|---|---|---|
| ROUTE-CONV-001 | `routing.md` | Convention path ignores segments beyond the fourth: unlimited URLs for one page, one cache identity |
| ROUTE-CLEAN-001 | `routing.md` | Segment cleaners rewrite instead of reject (`/frontend2/main9/…` → `frontend/main/…`) |
| ROUTE-404-PAGE-001 | `routing.md` | Bare 404 without page frame; message «Module not Found: <segment>» shown to visitors; no project 404 hook |
| ROUTE-REDIRECT-001 | `routing.md` | No redirect map, no host (www/apex, https) canonicalisation |
| SEC-002 + pending «Error handler» | `security.md` | Error output gated on `display_errors`, not `DEBUG`; boot phase before `Bootstrap` sets it |
| pending «Reject a mismatching Host» | `security.md` | No 400/421 for a Host other than `canonicalBaseUrl`; deliberately not built |
| SEC-HEAD-001 residuals + pending «Enforcing the page CSP» | `security.md` | Page CSP report-only; HSTS off by default; JSON/fetch answers without the HTML header set; `.htaccess` wins over the config file |
| SEC-FE-CSRF-META-001 | `security.md` | Frontend head renders no `csrf-token` meta |
| CROSS-ORIGIN-001 | `security.md` | `FormStamp` not single-use; shared per-IP budget; clock-hour window; `Sec-Fetch-Mode` forgeable by non-browsers; exceptions without CORS headers |
| pending «Capability POST — an HTML error answer» | `security.md` | Errors on capability branches answer JSON to humans (accepted) |
| SEC-004 residual | `security.md` | Behind a reverse proxy all clients share one `REMOTE_ADDR` (no trusted-proxy concept by decision) |

---

## Already fixed — known, skip

All of these were found by our own security verification and fixed on 2026-12-11 (commits `eaa362b3`, `46a7513b`). You may still check that a fix is complete (a gap in the fix itself is a finding), but do **not** report the original finding again. Where a question in section 4 describes one of these, treat the question as answered and look for what the fix missed.

| # | Fixed |
|---|---|
| 1 | A private, protected, static or parameter-requiring method ending in `Action` is no longer routable (question 1) — ROUTE-ACTION-001, [`routing.md`](../../topics/routing.md). |
| 2 | Eleven add actions now carry `#[Csrf]` (question 4) — SEC-JSONPOST-001 (amended), [`security.md`](../../topics/security.md). |
| 3 | Open redirect via `/\host` (`AdminPanelController` `return`, `ProfileController::mandantAction()` `back`, `LoginFlow::landingUrl()`, `SiteLogo`); one check, `Z77\Shared\Security\LocalPath` (question 6, those callers only) — SEC-REDIRECT-001, [`security.md`](../../topics/security.md). |
| 4 | A session-starting answer is no longer `Cache-Control: public` (question 5/10) — CACHE-COOKIE-001, [`cache.md`](../../topics/cache.md). |
| 5 | The error page escapes the stack trace (question 9); the `display_errors` gate itself stays open as SEC-002 — SEC-SCRIPT-DATA-001, [`security.md`](../../topics/security.md). |
| 6 | Toggling DEBUG is SUPER_USER only (was ADMIN; question 9) — owner decision 2026-12-11, [`security.md`](../../topics/security.md), [`backend.md`](../../topics/backend.md). |

---

## 6. Output format

Write exactly one file: `docs/03-development/external-review/findings/03-kernel-request-response.md`.
Do not change code, tests or other docs. Use this format (from the folder's `README.md`):

```markdown
# Findings — 03 kernel-request-response

Reviewer: <agent / model>, date: <YYYY-MM-DD>, commit: <short hash reviewed>

## Findings

### EXT-KERNEL-01 — <one-line title>
- **Severity:** critical | high | medium | low | info
- **Location:** `path/to/File.php:123` (more lines if needed)
- **What is wrong:** …
- **Attack / failure scenario:** concrete inputs → wrong result (who does what, what happens)
- **Suggested fix:** …
- **Confidence:** certain | likely | unsure

### EXT-KERNEL-02 — …

## Challenges to decisions

A behaviour an ADR or topic rule decides on purpose is not a finding. If you think the
decision itself is unsafe, list it here: the ADR / rule, why you think it is unsafe, the
scenario, what you would decide instead.

## Checked and fine

A short list of what you checked and found sound (one line each), so we know what was
covered — including the pack's questions that turned out fine.
```

Severity guide: **critical** — anonymous attacker gets code execution, another account, all data,
or can forge bookkeeping; **high** — a signed-in user exceeds their role, secret or personal data
leaks, a ledger rule can be broken; **medium** — needs an unusual precondition or a second weakness,
or denial of service with modest effort; **low** — defence in depth missing, hard to exploit;
**info** — observation, no direct risk.

Answer every question in §4, either as a finding or as a line under «Checked and fine».
