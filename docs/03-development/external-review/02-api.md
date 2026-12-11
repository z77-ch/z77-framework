# Review pack 02 — API

**Status:** `[CURRENT]`
**Date:** 2026-12-11
**Area code:** `API` — findings are numbered `EXT-API-<nn>`.

The stateless JSON gateway behind `/api`: machine callers with a bearer key (tenant / connection),
phones and browsers on the device channel (HttpOnly cookie), app users who sign in by an e-mail
code, scopes with a minimum role, `Idempotency-Key`, and the kernel pieces the path relies on.
Read the general frame first: [`README.md`](README.md).

---

## 1. Scope

Read these; everything else only when a question leads there. Paths are repo-relative.

**Kernel — the stateless path and the guard**

| File | Role |
|---|---|
| `packages/kernel/core/src/Services/ApiKeyGuard.php` | The guard chain: bearer → `apiKeyResolver`, else device cookie → `apiDeviceResolver`, else 401; the anonymous door `ANONYMOUS_SLUGS`; Origin / `X-Z77-App` rule; unauth throttle |
| `packages/kernel/core/src/Bootstrap.php` (≈ lines 332–395) | Picks the branch (cross-origin door, capability POST, stateless read, else `ApiKeyGuard`) and leaves session services unregistered |
| `packages/kernel/core/src/Routing/Dispatcher.php` (`execute()`) | guard → action on the stateless branch, no page cache |
| `packages/kernel/core/src/Http/Request.php` | `getBearerToken`, `getCookie`, `getOrigin`, `getHost`, `isAppRequest`, `getIdempotencyKey`, `getClientIp`, `isHttps`, `getJsonBody`, `getAllUploadedFiles` |
| `packages/kernel/core/src/Http/Response/ApiResponder.php`, `JsonResponse.php`, `Etag.php` | `ApiResult` → wire: status, error envelope, `Cache-Control`, ETag / 304 |
| `packages/kernel/core/src/Services/StatelessAction.php`, `StatelessGuard.php` | `#[Stateless]` reads: guest only, GET/HEAD only |
| `packages/kernel/core/src/Services/CapabilityPostAction.php`, `CapabilityPostGuard.php` | `#[CapabilityPost]`: one token-in-path POST without session or cookies |
| `packages/kernel/shared/src/Attributes/Stateless.php`, `CapabilityPost.php` | The two marks |
| `packages/kernel/shared/src/Api/` (`ApiRequest`, `ApiResult`, `ApiServiceInterface`, `ScopedApiServiceInterface`, `ApiLog`) | Service contract, scope declaration, request log |
| `packages/kernel/shared/src/Auth/ApiPrincipal.php` | Who called: machine (`tenantId`, `keyRef`) or device (`deviceId`, `appUserId`, scopes); `label()` |
| `packages/kernel/shared/src/Auth/TenantKeyResolverInterface.php`, `DeviceKeyResolverInterface.php` | The two resolver seams |
| `packages/kernel/shared/src/Auth/LoginCodeStore.php` | One-time codes: one record per request, 5 tries, 15 min, judged under `flock` |
| `packages/kernel/shared/src/Throttle/FileThrottle.php` | Fixed-window counters per key (`var/lib/throttle`) |

**module-api**

| File | Role |
|---|---|
| `packages/module-api/src/App/Config/apiConfig.inc.php` | `/api` route (`stateless: true`, cache off), `/app` routes, `apiDeviceResolver`, roles |
| `packages/module-api/src/Ui/Controllers/Main/GatewayController.php` | The one action: version/endpoint, throttle, method + scope check (`access()`), idempotency, dispatch, log |
| `packages/module-api/src/Services/ServiceRegistry.php` | endpoint → service; `health`, `devices` built in |
| `packages/module-api/src/Services/DevicesService.php` | `devices/login`, `verify`, `me`, `logout` |
| `packages/module-api/src/Services/ApiAppLogin.php` | Code request and verify: limits per /64 and per address, mails after the response, 2 s floor |
| `packages/module-api/src/Services/ApiDevices.php` | Device cookie issue / resolve (every request) / revoke / cap |
| `packages/module-api/src/Services/ApiAppUsers.php` | App users: live person + scope filter, admin writes (actor rule, lock) |
| `packages/module-api/src/Services/ApiDeviceScopes.php` | `apiDeviceScopes` declarations, minimum role per realm, `filter()` |
| `packages/module-api/src/Services/IdempotencyStore.php` | Key → fingerprint → stored result, 24 h, locked while the service runs |
| `packages/module-api/src/Ui/ApiDeviceAccess.php` | Actor rule (`governs()`, `mayActFor()`) |
| `packages/module-api/src/Ui/ApiAppUserControllerTrait.php`, `ApiAppUserWindow.php` | Backend screen «App-Benutzer»: create, edit, deactivate, block a device |
| `packages/module-api/src/Entities/ApiAppUser.php`, `ApiDevice.php` | The two file entities |
| `packages/module-api/src/Ui/Controllers/App/AppController.php` | `/app` shell pages, enforced CSP |
| `packages/module-api/res/assets/js/app.js` | Client: `X-Z77-App`, Idempotency keys, offline queue stamped per app user |

**A business target reached through the API**

| File | Role |
|---|---|
| `packages/module-receipt/src/Api/DeviceOnlyTarget.php`, `ReceiptsService.php`, `ReceiptTemplatesService.php`, `PaymentMethodsService.php` | Receipt capture by phone (`receipt.capture`), device-only |
| `packages/module-receipt/src/Services/ReceiptCaptureService.php` (`capture()`, `captureKey`) | Where the device's `Idempotency-Key` becomes the receipt's capture key |
| `packages/module-backend/src/Ui/Controllers/System/ApiAppUserController.php` | Mounts the trait in the backend |

Out of scope here (own packs): backend/member login and sessions (01), CSRF and the general
kernel request path (03), upload handling and DMS storage of the receipt photo (04).

## 2. Context to read first

- [`docs/topics/api.md`](../../topics/api.md) — sections «mental model», «endpoints (v1)»,
  «app users and the code sign-in (ADR-058)», «app shell `/app`», «rules», «known issues», «pending».
- [`docs/topics/security.md`](../../topics/security.md) — «stateless reads», «capability POST»,
  «cross-origin POST door» (the branch order in Bootstrap), «rules», «known issues».
- [`docs/topics/bootstrap.md`](../../topics/bootstrap.md) «mental model» and
  [`docs/topics/routing.md`](../../topics/routing.md) (stateless reserved routes, the D2 cache
  collision) — what is (not) registered on the stateless path.
- [ADR-057](../../02-decisions/adr-057-api-device-channel.md) — device channel: cookie, CSRF rule,
  scopes per method, principal as data, idempotency, the `/app` addendum.
- [ADR-058](../../02-decisions/adr-058-app-users-email-code-login.md) — app users, code sign-in,
  security rules, **accepted residual risks** (section «Consequences»).
- [`app-user-bauplan.md`](../app-user-bauplan.md) §4 (binding security rules) and §10 (what the
  internal review changed); [`api-envelope-v1-2026-09-02.md`](../api-envelope-v1-2026-09-02.md)
  «Authentication», «Device channel», «Status codes»; [`api-module-review-2026-09-02.md`](../api-module-review-2026-09-02.md)
  (earlier internal adversarial review).
- ADR-029 / ADR-037 decide the member/tenant model of module-member, not the API's tenants: the API
  tenant comes only from the project's `apiKeyResolver`.

Non-negotiable rules from [`CLAUDE.md`](../../../CLAUDE.md) that apply:

- **CE-first:** a project overrides `apiConfig` (the override REPLACES the package file), never edits `vendor/`.
- **Typed responses:** actions return a typed `Response`; API services return `ApiResult`, mapped only by `ApiResponder`.
- **HTTP input only through `Request`:** no `$_SERVER` / `$_POST` / `$_COOKIE` outside it; services read `ApiRequest`.
- **JS never an attack surface:** authorization lives on the server; no secret in script-readable storage; no `innerHTML` with data.
- **Config = one semantically named source:** scopes are declared by the module that owns the target (`apiDeviceScopes`).
- **ADRs take precedence:** a new anonymous call needs an owner decision.

A behaviour that an ADR or topic rule decides deliberately is not a finding — unless you think the decision itself is unsafe; then say so as a separate "challenge" item.

## 3. Threat model

- **Anonymous internet client:** must get nothing past `devices/login|verify`; must not learn whether an address is an app user's; must not guess a code within practical limits, fill the disk or log, or mail strangers.
- **Holder of one tenant's bearer key / one app user's device:** must not read or write another tenant's or app user's data, exceed the device's live scopes, or get another caller's stored answer.
- **Stolen, blocked or deactivated device; demoted or deleted person:** loses access on the next request, not at cookie expiry.
- **Cross-site / sibling-origin page or a compromised script on the same site:** must not drive the device channel, plant or fix cookies, or make captures go out under another person.
- **Backend ADMIN:** may manage app users only within the actor rule and the scopes person and actor can hold.

## 4. Questions

1. **Anonymous door.** `ApiKeyGuard::enforce()` (≈ 73–110) passes `principal = null` only for
   `isAnonymousRequest()` (156); `GatewayController::access()` (170–198) is the second lock. Can any
   other method, path spelling (trailing slash, case, encoded slug, extra slug) or a HEAD reach a
   service with a null principal? Related: on an installation that declares no `apiKeyResolver`
   (the package config ships none, `apiConfig.inc.php` ≈ 89), what does a request carrying any
   `Authorization: Bearer …` produce (`resolver()` ≈ 234–251), and is it throttled and logged
   before that point?
2. **Device-channel CSRF and cookie scope.** `appOriginDenied()` (173–187) compares `Origin` with
   the raw `Host` header (`Request::getHost()`). Can a cross-origin page (sibling subdomain, other
   scheme or port) make a cookie-authenticated write? The cookies are `Path=/api`, without a
   `__Host-` prefix (`ApiDevices::cookieHeader()` ≈ 221, `ApiAppLogin::nonceCookieHeader()` ≈ 188):
   can a sibling subdomain plant `z77_api_device` or `z77_api_login` to sign a victim's browser in
   as the attacker or fix the nonce? Since any same-origin script can call `/api` with
   `X-Z77-App: 1`, what does an XSS anywhere on the site (frontend, backend) reach — and which part
   of the S1 rule (captures of one app user never sent under another) is enforced by the server
   rather than only by `app.js`?
3. **Code store.** `LoginCodeStore::verify()` (121–178): is a code usable only with the nonce of
   the request that issued it, counted and spent under the lock, single-use when several verifies
   race — including `issue()`'s `sweep()` (219) unlinking a record a verify holds open, and the
   tombstone-then-unlink step? Can any path reset or skip the try counter (a failed rewrite,
   `expires` vs file mtime)?
4. **Guessing bound and anti-oracle.** `ApiAppLogin::request()` (114–139) and `withinEmailLimits()`
   (214–239): with many source /64s, is the per-address limit (5/h, 15/day) the effective bound on
   records that carry a subject, and does it hold in every path? Does anything observable —
   status, body, `Set-Cookie`, timing with and without early finish, the 429 per /64, files under
   `var/lib/api/login*`, log lines — tell an app user's address from another, or an active from an
   inactive one? Does `verify()` (148–185) answer identically for every failure kind?
5. **Liveness of revocation.** `ApiDevices::resolve()` (101–129) runs on every device request.
   Does a block (`ApiAppUserControllerTrait::revokeAction()` ≈ 310), a deactivation
   (`ApiAppUsers::switchOff()` ≈ 328), a deleted person (`ApiAppUserAccountListener`) or a role
   reduction (`ApiDeviceScopes::filter()`) bite on the very next request — or can a cache (entity
   manager identity map, file storage cache, APCu) serve a stale device or app user row? Is the
   S3 race (verify vs. deactivate, closed by `reactivate()` ≈ 286) closed in every order?
6. **Scopes and machine callers.** `GatewayController::access()` lets a machine principal past
   every scope by design; a device needs the named scope. Does every `ScopedApiServiceInterface`
   that acts for a person refuse a machine caller (`DevicesService` `me`/`logout`,
   `module-receipt` `DeviceOnlyTarget::refused()`)? Can a device reach a non-scoped service, or a
   method/sub-path the service did not name (HEAD is asked as GET)? Can a scope the app user holds
   but no module declares any more still pass?
7. **Idempotency.** `IdempotencyStore::run()` (40–93) keys by `sha256(label . key)` with
   `ApiPrincipal::label()` (`tenant`, `tenant:keyRef`, `device:<id>`). Can a replay return another
   caller's stored answer (label collision between a machine tenant and a device, a revoked device
   id)? What does `GatewayController::fingerprint()` (243–256) leave out? Can a stored answer hold
   a secret header? Downstream, `ReceiptCaptureService::capture()` looks the key up as
   `captureKey` via `ReceiptRepository::findByCaptureKey()` (224) — is that lookup bound to the
   device or app user, or can one device receive another's receipt data by sending its key?
8. **Tenant isolation, machine channel.** `ApiRequest::$tenantId` is set from the principal in
   `GatewayController::handleAction()` (74–85). Is there any path where request input (header,
   query, slug, body) selects or overrides the tenant, or where one principal's answer is cached
   and served to another (route `cache.enabled: false`, stateless branch without page cache,
   ETag / 304 in `ApiResponder::respond()`)? Is the throttle key per connection free of collisions?
9. **Administration.** `ApiAppUsers::create()` / `update()` / `assignable()` (≈ 195–390) and the
   trait's writing actions (each `#[Csrf]`): can an ADMIN grant a scope the person's or his own role does not
   reach, act for a person above him, or re-enable a disabled switch by a forged post
   (`ApiAppUserWindow::keep()`)? Does any caller of `ApiDevices::revoke()` skip the actor rule?
   Does `update()` leave the entity half-changed when the e-mail check throws?
10. **Kernel branch order.** In `Bootstrap` (≈ 332–395) the cross-origin door is evaluated before
    the `isStateless()` checks that guard the other two marks. Can a `#[CrossOriginPost]`,
    `#[CapabilityPost]` or `#[Stateless]` mark — on the gateway or on a project controller mounted
    under a stateless route — replace `ApiKeyGuard` by a weaker guard? Is any session-bound service
    resolvable on the stateless path? Does `/app` (`AppController`) render anything a signed-out
    visitor should not see?

## 5. Known open issues — skip these

Already recorded; report only if you find them worse than described.

| ID | Gist |
|---|---|
| API-012 | `z77_api_login` / `z77_api_device` lack `Secure` behind a TLS-terminating proxy that does not pass the HTTPS environment |
| API-013 | The nonce cookie is not cleared after a successful verify (record already spent) |
| API-014 | The «actor could hold the scope» check asks the backend realm only — open with members as app users |
| API-015 | Members as app users not built (`linkedPerson()` answers null for a member) |
| API-011 | Screen not seen in a browser; deferred mail after `fastcgi_finish_request()` and the 2 s floor not tested on a real server |
| API-008 | App shell not tested on real phones; a phone that sends no request keeps showing its last known tiles until it asks `devices/me` again |
| API-002 / API-003 | Broker project's key aging watch not verified; v1 payload fields not pinned by a contract test |
| RECEIPT-KEY-001 (`receipt.md`) | A repeated `capture_key` returns the existing receipt even when the repeat carries other values |
| SEC-002 (`security.md`) | Error output gated on `display_errors`, not `DEBUG`; boot phase before Bootstrap sets it |
| CROSS-ORIGIN-001 / SEC-004 (`security.md`) | `FileThrottle` windows are fixed (up to twice a limit across a boundary); behind a reverse proxy all clients share one `REMOTE_ADDR` |
| security.md «pending» | Rejecting a mismatching `Host` is deliberately not built |
| ADR-058 «Consequences» | Accepted while scopes are capture-only: mailbox compromise = app access; online guessing at the stated rate; code relay by social engineering; lockout of NEW sign-ins by flooding a known address; no TOTP; the 400-day cookie on an unlocked phone; equal-rank ADMINs can change each other's app e-mail (old address notified); a send slower than the floor is measurable where the response cannot finish early |

## Already fixed — known, skip

All of these were found by our own security verification and fixed on 2026-12-11 (commits `eaa362b3`, `46a7513b`). You may still check that a fix is complete (a gap in the fix itself is a finding), but do **not** report the original finding again. Where a question in section 4 describes one of these, treat the question as answered and look for what the fix missed.

| # | Fixed |
|---|---|
| 1 | A Bearer request on an installation without `apiKeyResolver` answers the throttled 401 instead of a 500 (question 2/3 area) — API-GUARD-001, [`api.md`](../../topics/api.md). |
| 2 | A receipt capture key is answered only to the device that used it; another device gets 422 `capture_key` (question on `findByCaptureKey()`) — RECEIPT-CAPTURE-KEY-001, [`receipt.md`](../../topics/receipt.md). The unique index on `capture_key` alone stays by owner decision. |

---

## 6. Output format

Write `docs/03-development/external-review/findings/02-api.md`. Do not change code, tests or
other docs. Use exactly this format:

```markdown
# Findings — 02 API

Reviewer: <agent / model>, date: <YYYY-MM-DD>, commit: <short hash reviewed>

## Findings

### EXT-API-01 — <one-line title>
- **Severity:** critical | high | medium | low | info
- **Location:** `path/to/File.php:123` (more lines if needed)
- **What is wrong:** …
- **Attack / failure scenario:** concrete inputs → wrong result (who does what, what happens)
- **Suggested fix:** …
- **Confidence:** certain | likely | unsure

### EXT-API-02 — …

## Challenges to decisions

A behaviour an ADR or topic rule decides on purpose is not a finding. If you think the
decision itself is unsafe, list it here: the ADR / rule, why you think it is unsafe, the
scenario, what you would decide instead.

## Checked and fine

A short list of what you checked and found sound (one line each), so we know what was
covered — including the pack's questions that turned out fine.
```

Severity guide: see [`README.md`](README.md) («Severity guide»). Answer every question of
section 4 either as a finding, a challenge, or a line under «Checked and fine».
