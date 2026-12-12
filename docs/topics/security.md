# security

2026-12-12

## entry

1. `packages/kernel/shared/src/Auth/PasswordPolicy.php` — single source of truth for password strength (length + blocklist, NOT composition)
2. `packages/module-backend/src/Ui/Controllers/System/LoginController.php` — login + the every-login weak-password nag
3. `packages/kernel/core/src/Installer/Install.php` — `provisionAdmin()`: admin provisioning at install (interactive hidden prompt vs. non-interactive setup token, redeemed by `SetupController` at `/backend/system/setup/setup`)

## file map

SOURCE=/packages/kernel/shared/src/Auth/PasswordPolicy.php
SOURCE=/packages/kernel/shared/src/Auth/PasswordTier.php
SOURCE=/packages/kernel/shared/src/Auth/LoginThrottle.php
SOURCE=/packages/kernel/shared/src/Auth/Totp.php
SOURCE=/packages/kernel/shared/src/Auth/TotpGuard.php
SOURCE=/packages/kernel/shared/src/Auth/TotpVault.php
SOURCE=/packages/kernel/shared/src/Auth/LoginCodeStore.php
SOURCE=/tests/login-code-store.php
SOURCE=/packages/module-member/src/Services/TotpCodeCheck.php
SOURCE=/packages/module-backend/src/TwoFactor/BackendTwoFactor.php
SOURCE=/packages/kernel/shared/src/Throttle/FileThrottle.php
SOURCE=/packages/module-backend/src/PasswordReset/PasswordRecovery.php
SOURCE=/packages/module-backend/src/PasswordReset/PasswordResetTokens.php
SOURCE=/packages/kernel/core/src/Config/auth.default.inc.php
SOURCE=/packages/kernel/shared/src/Validators/BackendUserValidator.php
SOURCE=/packages/module-backend/res/assets/js/password-meter.js
SOURCE=/packages/kernel/shared/src/Entities/BackendUser.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/BackendUserController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/LoginController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/SetupController.php
SOURCE=/packages/kernel/shared/src/Auth/FirstAdminSetup.php
SOURCE=/packages/module-backend/res/view/templates/System/SetupController/setupAction.tpl.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/SystemController.php
SOURCE=/packages/kernel/core/src/Installer/Install.php
SOURCE=/packages/kernel/core/src/Services/AccessGuard.php
SOURCE=/packages/kernel/core/src/Http/Security/CsrfService.php
SOURCE=/packages/kernel/shared/src/Forms/FormGuard.php
SOURCE=/packages/kernel/shared/src/Attributes/Csrf.php
SOURCE=/packages/kernel/shared/res/view/templates/partials/csrfField.tpl.php
SOURCE=/packages/kernel/core/src/Session/SessionManager.php
SOURCE=/packages/kernel/shared/src/Auth/SessionPolicy.php
SOURCE=/packages/kernel/shared/src/Auth/DeviceCookie.php
SOURCE=/packages/module-backend/src/Remember/RememberedDevices.php
SOURCE=/packages/module-backend/src/Remember/DeviceBridge.php
SOURCE=/tests/backend-remember-device.php
SOURCE=/packages/kernel/core/src/Exception/ExceptionHandler.php
SOURCE=/packages/kernel/core/src/Http/Response/DeliveryPolicy.php
SOURCE=/packages/kernel/core/src/Http/Response/SecurityHeaders.php
SOURCE=/packages/kernel/core/src/Http/Response/HtmlResponse.php
SOURCE=/packages/module-api/src/Ui/Controllers/App/AppController.php
SOURCE=/tests/security-headers.php
SOURCE=/tests/app-shell.php
SOURCE=/tests/file-delivery-policy.php
SOURCE=/tests/file-delivery-browser.php
SOURCE=/tests/state-changing-get.php
SOURCE=/tests/form-post-csrf.php
SOURCE=/packages/kernel/shared/src/Attributes/Stateless.php
SOURCE=/packages/kernel/shared/src/Attributes/CapabilityPost.php
SOURCE=/packages/kernel/core/src/Services/StatelessAction.php
SOURCE=/packages/kernel/core/src/Services/StatelessGuard.php
SOURCE=/packages/kernel/core/src/Services/CapabilityPostAction.php
SOURCE=/packages/kernel/core/src/Services/CapabilityPostGuard.php
SOURCE=/tests/stateless-action.php
SOURCE=/tests/support/real-flow-server.php
RUNTIME=/skeleton/config/client/auth.inc.php
RUNTIME=/skeleton/config/client/securityHeaders.inc.php
RUNTIME=/skeleton/data/framework/auth/backendUsers.json
RUNTIME=/skeleton/data/framework/auth/backendDevices.json
RUNTIME=/skeleton/var/lib/sessions/

## mental model

z77 is open source — anything shipped is public, including the default admin hash. Security therefore follows **secure-by-default**, NOT environment detection: the app must not be usable with a known credential, and the environment (`debug` flag, `Host` header) is never the security control (debug can legitimately run on a public server; the Host header is attacker-controllable). Two pillars: (1) the admin is **provisioned at install** — never shipped — interactively (password prompt) or, when non-interactive, deferred to a token-gated first-run setup; (2) passwords follow a **modern policy** (length + blocklist, NOT composition) that **allows weak passwords but nags on every login** — usability without a forgotten-flag footgun.

- Strength = length + blocklist + trivial-pattern + context (username/site). NIST SP 800-63B: composition rules are rejected (they mislabel passphrases as weak and `Password1!` as strong). The min length is NOT hardcoded — it comes from the installation-wide `PasswordTier` (`config/client/auth.inc.php` key `passwordTier`), which is the SSOT for each tier's min length and block/nag behaviour (e.g. `strong`≈12, `veryStrong` blocks — illustrative only; see `PasswordTier::minLength()` / `blocksWeak()` for the actual values).
- `PasswordPolicy` itself only classifies (length + blocklist) — it never blocks. `BackendUser.passwordWeak` is computed when the password is set (cannot be derived from the bcrypt hash → stored) and drives the persistent every-login nag. **Exception:** under `veryStrong` the callers turn a weak verdict into a hard block on save (`BackendUserValidator` adds a field error; the installer re-prompts). `notStrong`/`strong` only nag.
- The configured tier is resolved once per controller via `BackendAbstractController::passwordTier()` (reads `config/auth`); the installer resolves it from its merged `authConfig`. Both funnel through `PasswordTier::fromName()`: an ABSENT value → the safe `strong` default, an unknown NON-EMPTY value (typo) → **fatal `\ValueError`** — fail-loud / fail-secure, never a silent downgrade of a security setting. The default in `auth.default.inc.php` is bound to the enum (`PasswordTier::Strong->value`), so a typo in the default itself is a fatal at load time too.
- The live meter (`password-meter.js`) mirrors the policy as a hint; the tier's min length is passed to it via the `data-z77-password-min` attribute. The server policy is the authority on save.
- bcrypt cost 12 for hashing.
- **The session model (2026-11-20, LOGIN-SESSION-001 / LOGIN-REMEMBER-001, detail in [`login.md`](login.md)).**
  One PHP session per browser, cookie HttpOnly + SameSite=Lax (+ Secure on HTTPS), lifetime 0,
  strict mode, a new id at every change of identity. Its files are the installation's own
  (`var/lib/sessions`, shared across releases, `0700`, outside the document root and the backups),
  not the host's shared session directory, and its collector is switched on for that path. How
  long a BACKEND login lasts is decided by the framework on every request — idle 60 minutes,
  absolute 12 hours (`SessionPolicy`, `config/client/auth.inc.php`) — never by the collector.
  Ending a user's sessions from elsewhere is the stamp (`auth_epoch`), there is no session list.
  «Auf diesem Gerät angemeldet bleiben» adds a second credential: the device cookie
  `z77_backend_device` (selector + 256-bit validator, only the validator's SHA-256 stored,
  rotated on every use, a replaced value presented again ends the user's sessions and devices,
  bound to the stamp, 30 days fixed). It is issued only after a complete login, the code
  included, and by default it stands for the code too (`rememberSkipsSecondFactor`).
- **The phone's sign-in (ADR-058)** is a third door beside the backend and the member login: an
  app user receives a 6-digit code by mail and types it in the z77 App, no password. ONE factor
  (the mailbox) — hence capture-only scopes (P4). Its credentials are two cookies on `Path=/api`,
  both HttpOnly + SameSite=Strict (+ Secure on HTTPS): the request nonce `z77_api_login` (15 min)
  and the device cookie `z77_api_device` (400 days, only `sha256(secret)` stored). Anti-oracle as
  the member login: the same 202 and a record for every address; one generic refusal for every
  code; a mail failure is never answered. Tries are counted under a file lock
  (`LoginCodeStore`, kernel), not by `FileThrottle`. An anonymous door must not mint a file
  per caller-chosen value nor carry a caller-chosen text into an operator mail: the per-address
  counters, the cap marker and the operator alert exist only for an app user's address, and
  every mail goes out after the response (security review M1). Details and the accepted residual risks:
  [`api.md`](api.md) «app users», ADR-058.

## install / setup model (agreed 2026-06-02)

| Install context | Admin creation | Password |
|---|---|---|
| interactive | created immediately by installer (`Install::provisionAdminInteractive`) | prompted (hidden, twice), policy-evaluated → `password_weak` |
| non-interactive (CI / FTP / panel) | deferred — installer writes `SETUP_TOKEN` to `data/`, no admin | entered at `/backend/system/setup/setup` (`SetupController`) |

- Provisioning runs once: if `backendUsers.json` already exists it is never touched (re-install / update). The environment (`debug`, host) is NOT a factor — security is by default, not by detection.
- The provisioned role is **`superUser`** (ADR-021, both paths — installer AND `SetupController`): the first account is the installation/DMS governor. `admin` (level 80) is a normal, grant-managed role and is never provisioned; in the DMS the ACL bypass applies to `superUser` only.
- `SETUP_TOKEN` lives under `data/framework/auth/` (filesystem-only, never `public/`) → "proof of server access" gates setup, defeating the public first-in-first-win race (analogous to GitLab's `initial_root_password`). Random 32-byte hex via `random_bytes`.
- `SetupController` gates every request in order: (1) a user already exists → permanently **locked** (and any stale token is discarded); (2) no token on disk → **unavailable**; (3) submitted token must equal the on-disk token (`hash_equals`). On success the admin is persisted, the token is **deleted** (single-use), and the visitor is redirected to `/login`. Reachable without auth via `AuthRole::GUEST` (no admin exists yet).
- No friendly `/setup` alias by design: a one-shot bootstrap route must not live in the user-editable runtime navigation (`navigation.json`). The canonical 4-segment URL is used and printed by the installer.
- Token path, setup URL and the «pending» rule (token on disk, no user) live in ONE place, `Z77\Shared\Auth\FirstAdminSetup`: the installer, `SetupController` and the login page read them there. While the setup is pending, `/login` links to it and names the token FILE (login.md LOGIN-SETUP-HINT-001), and the installer ends its run with the same (installer.md INST-SETUP-HINT-001). That tells a stranger only what a GET on the setup screen already answers (no admin yet); the token is never rendered or printed.
- No default credential is ever shipped in any `*.default.json` — `backendUsers.default.json` was removed (Phase 4).
- The installer writes `config/client/auth.inc.php` (from `auth.default.inc.php` merged with composer extra `core-auth`, like `bootstrap.inc.php`) — `writeAuthConfig()`. The interactive admin prompt is tier-aware: under `veryStrong` it re-prompts until the password passes; otherwise it accepts a weak one with a warning and sets `password_weak`.

## backups (2026-07-16)

Backups are a security surface: the `data` and `full` archives contain the
complete user store (`data/framework/auth/backendUsers.json` — bcrypt hashes),
the `db` archive a full SQL dump. Consequences (owned by
[`backup.md`](backup.md), summarized here):

- Archives live under `{project}/backup/` — in the project root, NEVER under
  `htmlRoot`, so they are not web-reachable; download only through
  `/backend/service/backup/download` (`FileResponse`).
- The whole backend surface (`BackupController`, group `service`) is
  `AuthRole::SUPER_USER` on every action (ADR-021 governance).
- The CLI entry (`vendor/bin/z77-backup`, ADR-028) has no HTTP auth by design:
  shell access = permission (whoever can run PHP against the project files can
  read them anyway). There is deliberately no token-gated backup URL.
- DB credentials for the dump pass through a short-lived `0600` defaults file,
  never the command line (process-list exposure) — see `MysqlDumper`.

## CSRF contract + public-form protection (2026-07-18)

The CSRF token (`CsrfService`, session-bound, `$csrfToken` auto-injected into
every `html()` context) travels on ONE of two paths, checked by `AccessGuard`:

| Path | Token transport | Check |
|---|---|---|
| Fetch write (JS `fetch()`: POST, PUT, PATCH, DELETE …) | **`X-CSRF-Token` header** | global — every Fetch request with a non-read method (not GET/HEAD), unconditional (CSRF-METHOD-001, since 2026-12-12; POST only before) |
| Page-mode POST (form submit) | hidden field **`csrf_token`** | opt-in via the `#[Csrf]` action attribute (header also accepted) |

- `#[Csrf]` (Z77\Shared\Attributes, enforced in `AccessGuard::enforce()` before
  the action, write methods only): failure → Fetch = error envelope, Page = 303
  to `/`. Actions that want a friendly failure UX (message + form re-render,
  e.g. a public contact form) validate in-action via `CsrfService` instead —
  both are legitimate; pick per endpoint.
- Consumers of `#[Csrf]`: the backend page forms and their confirm dialogs
  (debtor, order, article, receipt, financial journal, mandator, API app users,
  `partials/postConfirm`), the frontend overlay's `AdminPanelController` actions,
  «Kontakt anlegen», «Konto anlegen», «Geschäftsjahr eröffnen» (SEC-JSONPOST-001).
  In-action: both logouts (a refused logout gets a page, never silence) and every
  public form through `PublicFormHandler` (UX). Origin: CONTACT-CHECK-001 — a client
  project's fetch() sent the token only in the body and every blur check died at the
  guard; see `docs/03-development/review-email-service-usage.md`.

**FormGuard** (`Z77\Shared\Forms\FormGuard`, extracted from a client project's
contact form): session-based abuse protection for public forms, per form key
(`FormGuard::forKey('contact')`) — time-trap (`armTimeTrap()` on render,
idempotent so a re-render does not restart the window / `isTooFast()` on submit
/ `disarmTimeTrap()` once the submit completed), per-session rate limit (`recordSend()` /
`isRateLimited()`, sliding 1-h window). No confirmation flag — the PRG target is
a thank-you page of its own ([`forms.md`](forms.md), PUBLIC-FORM-004).
Honeypot names are declared per form
(`FormDefinition::honeypots()`, default `website`/`fax`). Convention on bot
detection (honeypot OR too fast): pretend success, send nothing. Not a DI
singleton — built per key like `Mailer::create()`.

Since 2026-07-20 app code does **not** call `FormGuard` directly: a public form
is declared as a `FormDefinition` and `PublicFormHandler` runs the whole cascade
(CSRF → bot → validate → rate limit → send → PRG) in the fixed order above —
see [`forms.md`](forms.md). `FormGuard` stays the mechanics underneath and is
still the right tool for a non-form endpoint that needs the same protections.

## cross-origin POST door (2026-11-28)

CROSS-ORIGIN-POST-001 (owner decision 2026-11-28, first user: a client project's property
widget embedded on foreign sites, the visitor's enquiry form). A form on a FOREIGN site posts
to ONE action of this installation: the visitor has no session here and no CSRF token, and the
browser sends no cookie across sites (`SameSite=Lax`). Measured before the build: a cross-origin
`fetch()` died at the global Fetch CSRF check, a classic cross-site `<form>` (Page mode) reached
the action unchecked, and every answer set a session cookie.

**Two keys, one door.** The action method carries `#[CrossOriginPost]` AND the module config
names the same action: `'crossOriginPosts' => ['main/widget/enquiry' => OriginPolicy::class]`
(`group/controller/action` of the URL → a `CrossOriginPolicyInterface` class of the project).
`CrossOriginPostDoor::policyFor()` reads both after the route is locked; either one alone, a
policy class without the interface, an `#[HttpMethod]` other than exactly `POST`, `#[Csrf]` /
`#[Page]` / `#[Stateless]` on the door, or a required role other than `guest` THROWS — the door
has no AccessGuard, so a protected action would run without a login (role check added
2026-11-29, owner). The framework ships no door (fence: `tests/cross-origin-post.php` E).

**Stateless.** Bootstrap marks the request (`Request::enterCrossOriginPost()`, then
`isStateless()` is true) before any session service is registered: no `session_start()`, no
cookie, no page cache, no language session, no visit count, errors as JSON
(`ExceptionHandler`). `AbstractBaseController::run()` does not resolve `MessageService` /
`HelpService` there. The action MUST answer with `$this->json()`; `CrossOriginPostGuard::finish()`
throws on anything else.

**`CrossOriginPostGuard`** replaces `AccessGuard` and checks before the action, first failure answers:

| # | Check | Refusal (`reason`) |
|---|---|---|
| 0 | per-IP throttle, 20 per hour per address (/64 for IPv6), `var/lib/throttle/cross-origin/` — counts EVERY request that reaches the door, refusals included (owner 2026-11-28) | 429 `throttled` + `Retry-After` |
| 1 | POST | 405 `method` |
| 2 | Fetch mode (`Sec-Fetch-Mode` present, not `navigate`; cors and no-cors pass) | 403 `mode` |
| 3 | `Content-Type: application/x-www-form-urlencoded` (parameters allowed) | 415 `content_type` |
| 4 | `Content-Length` present, ≤ 16 KB | 413 `too_large` |
| 5 | `Origin` present and `scheme://host[:port]` (lowercased; no Referer fallback; `null` refused) | 403 `origin` |
| 6 | the project's policy allows the origin | 403 `origin_denied` |
| 7 | `FormStamp` in the body field `z77_stamp`, for this route, 3 s – 2 h old | 403 `stamp` |

Every answer of the door — refusal and success — carries `Access-Control-Allow-Origin` (`*`
before step 6, the checked origin from then on; the action's own value is replaced),
`Vary: Origin`, `Cache-Control: no-store`, `Access-Control-Expose-Headers: Retry-After` (so the
foreign form can read a 429's wait, owner 2026-11-28), never `Access-Control-Allow-Credentials`. A refusal
body is `{"status":"error","reason":"…"}`. No preflight: `OPTIONS` stays the 404 of
`#[HttpMethod('POST')]`, and the door asks for no header of its own — a urlencoded POST without
custom headers is a CORS simple request.

**`FormStamp`** (`Z77\Shared\Security`) replaces the CSRF token: `{issuedAt}.{HMAC-SHA256}` over
the route and the time, key `stampKey` (≥ 32 characters) in `config/client/cross-origin.inc.php`,
machine-local, never in git. No key → the door is shut (step 7 refuses everything). The project
issues it where it hands out the form (`FormStamp::fromConfig()->issue('main/widget/enquiry')`).
⚠️ Not single-use — see known issues CROSS-ORIGIN-001.

**The project's part:** the policy (which origins may post, from its own data), issuing the
stamp, a throttle per widget / form with a daily cap, field validation, storage, the JSON answer.

## stateless reads (2026-11-29)

STATELESS-GET-001 (owner decision 2026-11-29, first user: the same client project's widget, whose
GETs set `PHPSESSID` and left a session file on every call although its privacy text says the
widget sets no cookie). An anonymous READ runs without a session: no `session_start()`, no
`Set-Cookie`, no session file, no page cache, no language session, no visit count, errors as JSON.

**One mark, `#[Stateless]`** (`Z77\Shared\Attributes`), on a method or on a class. On a class it
covers every action of the controller and its «action not found» answer. One key is enough for
`#[Stateless]` itself: it takes capabilities away (session, cookie, write methods) and opens no
method a guest could not already use. Its sibling `#[CapabilityPost]` ([below](#capability-post-2026-12-05))
is different: it ALSO opens a write — a POST without a session CSRF check — and is therefore
method-only, checked structurally and named in the fence. `StatelessAction::applies()` reads
`#[Stateless]` in Bootstrap after the route lock, at the same place as the cross-origin door, and
THROWS when the action's required role is not `guest` (the branch has no AccessGuard and no login
check), or when the same method also carries `#[CrossOriginPost]`, `#[CapabilityPost]`, `#[Csrf]` or
an `#[HttpMethod]` that allows a write. A `#[CrossOriginPost]` or `#[CapabilityPost]` method inside a
marked class takes its own branch. `StatelessGuard` answers every method but GET / HEAD with 405
(`Allow: GET, HEAD`). The framework ships exactly one stateless action, the newsletter's
unsubscribe page `UnsubscribeController::pageAction` (ADR-062 decision 10); the fence
(`tests/stateless-action.php` F1) names it and fails on any other.

**Every helper works, with a session-free context.** `html()` renders as usual — layout, a
fragment in fetch mode, navigation (resolved without the session's ref memory), language, site,
SEO, i18n — but `csrfToken` is empty and there are no flashes, messages, help block or front-end
admin overlay. `fetch()` gives the envelope without flashes and messages: the same bytes as a
stateful answer without feedback (a frozen client on a foreign site reads one, harness D). An HTML
answer is `no-store` unless the action fixed its own freshness (an ETag fragment). `json()`,
`bytes()`, `file()`, `noContent()`, `redirect()` are unchanged. CORS stays the action's own.
What reaches for a session itself — `DI::getAuthService()`, `getCsrfService()`,
`getMessageService()`, `partials/csrfField` — fails fast: those services are not registered.

**What stays with a session:** anything that knows who is looking. A preview for a signed-in
owner is an action WITHOUT the mark (on a controller that is not marked), or it carries its own
signed token. There is deliberately no «a session when a cookie comes»: it would make «maybe a
session» a state of every session-bound service.

## capability POST (2026-12-05)

Owner decision 2026-12-05, after a critical review of the newsletter's stage 4 (ADR-062 decision
10). A capability link — a newsletter's unsubscribe link, a project's recipient link — is a GET page
(`#[Stateless]`) and a separate POST whose ONLY authority is an unguessable token in its own path.
Before this mark that POST ran the normal stateful path: AccessGuard, the auth bridges (member
bridge, device cookie read), `session_start()`, `Set-Cookie`, a session file — for a scanner
following `List-Unsubscribe` too — and a fetch-mode one-click POST died at the global fetch CSRF
check. All against the rule below.

**`#[CapabilityPost]`** (`Z77\Shared\Attributes`) puts ONE action method on the session-free branch of
`#[Stateless]` and lets it take a POST. `CapabilityPostAction::applies()` reads it in Bootstrap after
the route lock, FIRST (before the door), and THROWS — a config error, never a 403 at run time — when:
the mark sits on a CLASS; the same method also carries `#[Csrf]`, `#[CrossOriginPost]`, `#[Stateless]`,
`#[Fetch]`, `#[Page]` or `#[HttpMethod]` (the mark defines the methods; the branch serves both modes,
a webmail's one-click may come as fetch); the required role is not `guest`. On a `stateless` reserved
route (`/api`) the mark is ignored — the ApiKeyGuard stays, as for `#[Stateless]`.

**What the kernel does on this branch** (`Request::enterCapabilityPost()`, `CapabilityPostGuard`):

| # | Step | Answer |
|---|---|---|
| 0 | the request's cookies are DROPPED before anything else runs: `$_COOKIE = []`, no `HTTP_COOKIE` in `$_SERVER` / `$_ENV`, `$_REQUEST` rebuilt from GET + POST — `getCookie()`, `DeviceCookie::read()`, an auth bridge read nothing | — |
| 1 | GET, HEAD, POST | 405 `method`, `Allow: GET, HEAD, POST` |
| 2 | exactly ONE path slug after the action (`Request::getSlugs()`), at least `CapabilityPostGuard::MIN_TOKEN_LENGTH` = 32 characters (128 bits as hex, 192 as base64url; the newsletter's tokens have ≥ 45) | 404 `not_found` |
| 3 | a POST body `application/x-www-form-urlencoded` or `multipart/form-data` (what a form and RFC 8058 send) | 415 `content_type` |

No session service is registered (no AccessGuard, no auth bridge, no CSRF service, no
`session_start()`, no `Set-Cookie`, no session file, no page cache, no visit count). A refusal is
`{"status":"error","reason":"…"}` with `Cache-Control: no-store`. An HTML answer of the action is
`no-store` (as on the stateless branch), a redirect gets `Cache-Control: no-store` too
(`CapabilityPostGuard::finish()`). `html()` builds the session-free context of `#[Stateless]`. The
slug comes from a reserved route or a NavigationAlias; in fetch mode only a reserved route captures
slugs (`Request::runParsing()`), so a capability POST that must take a fetch-mode one-click lives
on a reserved route (the newsletter's do).

**Errors answer as JSON.** Like every session-free branch, an exception in the action (a 500, the
404 of a missing action) goes through `ExceptionHandler`'s stateless envelope
(`{"error":{"code":…,"message":…}}`, `no-store`) — a human who clicked the link sees JSON, not a
page. Known and accepted (owner 2026-12-05); the action renders its own pages for the cases it
knows (invalid token 404, refusal 409, missing consent 400). Also JSON: the guard's 404 for a
truncated token.

**What the kernel cannot do:** tell a valid token from a long string. The action resolves the token
from its path ITSELF on every request (the GET proved nothing) and decides on that alone; replay
protection (a second POST, a mail client's one-click after the button) is the action's — make the
write idempotent. Listeners and services called from the action run WITHOUT a session: no current
user, no flash, no cookie. `getenv('HTTP_COOKIE')` / `getallheaders()` may still see the raw header
under some SAPIs — no framework code reads those, an action MUST NOT either.

**Users:** the newsletter's `UnsubscribeController::confirmAction` (`/abmelden/bestaetigen/<token>`,
unsubscribes only with the RFC 8058 body `List-Unsubscribe=One-Click`, else 400). Fence:
`tests/stateless-action.php` F1 names it. Harnesses: `tests/stateless-action.php` G–J (attribute,
guard, cookie drop, the Dispatcher branch), `tests/module-newsletter.php` H (the real stack: no
`Set-Cookie`, no session file, a request with a session and a device cookie leaves that session
untouched and the action sees no cookie).

## rules

- When a project JS posts to a Fetch-mode endpoint → MUST send the CSRF token as the `X-CSRF-Token` header (`AccessGuard` checks ONLY the header on the global fetch path); a body copy alone dies at the guard (CONTACT-CHECK-001). The same for PUT, PATCH and DELETE — the global check covers every non-read method (CSRF-METHOD-001).
- When a controller redeclares an inherited or trait action → MUST repeat its guard attributes (`#[Csrf]`, `#[HttpMethod]`, `#[Fetch]`, `#[Page]`, `#[Stateless]`); PHP does not inherit attributes, and the dispatcher throws a `LogicException` on a redeclaration that drops one (CSRF-REDECLARE-001, ADR-006 amendment 2026-12-12).
- When an action changes state → MUST carry `#[HttpMethod('POST')]` (or, for a page that also shows a form, save only in its POST branch) and a CSRF check; MUST NOT change anything on a GET, also not behind a confirmation in the link: any page can fire a GET with an image tag, and a prefetch or a mail scanner fires it unasked (SEC-GET-001; the exceptions are named there).
- When a logout's token does not fit → MUST answer a page with a fresh token and a button; MUST NOT end in a silent redirect (SEC-GET-001).
- When a partial renders a page-mode form → MUST take the token from `partials/csrfField`, which reads the service; only for a signed-in user or a page the page cache never stores.
- When an action reads `getJsonBody()` on a POST → the global Fetch check does not cover it unless it carries `#[Fetch]`: a request without the fetch header reaches it as a page POST. MUST carry `#[Fetch]`, `#[Csrf]` or an entity token; three add forms had none, eleven more were found on 2026-12-11 (SEC-JSONPOST-001).
- When redirecting to or loading a path taken from a request or config → MUST pass it through `LocalPath::isLocal()` / `orDefault()`; MUST NOT check `str_starts_with('/')` / `!'//'` by hand (SEC-REDIRECT-001).
- When a login, confirm or invite link is redeemed → MUST redeem under an exclusive lock so it works once, also concurrently ([`member.md`](member.md) MEM-TOKEN-RACE-001), and MUST act (a session, a hook, a notice, an account) only when that locked redemption returned the token — a page check before it (`inspect()`) proves nothing about the moment of redemption (MEM-INVITE-REDEEM-001); the first-admin `SETUP_TOKEN` is claimed by an atomic rename (`FirstAdminSetup::claimToken`, SETUP-RACE-001, [`installer.md`](installer.md)).
- When a store of secrets or dumps sits in the install tree → MUST carry a deny `.htaccess`: `data/`, `config/`, `logs/`, `backup/` (`backup/` is also seeded by `BackupService::ensureDir`, BACKUP-DENY-001).
- When walking up the DMS folder chain → MUST be bounded by `Folder::MAX_CHAIN` and fail closed beyond it; a way out of a sealed area is ADMIN/SUPER_USER only ([`documents.md`](documents.md) DMS-DEPTH-001, DMS-SEAL-MOVE-001).
- When throttling a public form or the KI-Bot by address → MUST use `REMOTE_ADDR` only (via `Request::getClientIp()`), IPv6 per /64, with a daily cap, and fail closed when the counter store fails ([`forms.md`](forms.md) FORM-IP-001, [`kibot.md`](kibot.md) KIBOT-IP-001); the KI-Bot also has a global daily cap across all addresses that bounds the AI provider bill (`limits.globalMaxPerDay`, [`kibot.md`](kibot.md) KIBOT-GLOBAL-001).
- When a generated posting uses a user-chosen account, Soll or Haben → MUST use `GrossEntryBuilder::chosenAccount()` / `ReceiptFields::chosenAccount()`, and a posting from stored data MUST ask `moduleOnlyRefusal()` again: the ledger checks the module-only flag on manual entries only ([`financial.md`](financial.md) FIN-MODULE-ONLY-001).
- When the machine API has no tenant resolver → it MUST fail closed with 401 through the unauth throttle, no exception, no unthrottled log line per call (API-GUARD-001).
- When adding a page-mode POST endpoint → MUST protect it against CSRF: `#[Csrf]` attribute (reject semantics) or in-action `CsrfService::validate` (friendly-UX semantics); the hidden field MUST be named `csrf_token` (matches the auto-injected `$csrfToken`). **Exception «capability POST»** ([ADR-062](../02-decisions/adr-062-newsletter-module.md) decision 10, 2026-12-04; the mark since 2026-12-05): a POST whose ONLY authority is an unguessable token in its own path (a newsletter recipient link, the unsubscribe link) needs no session CSRF — CSRF protects ambient authority (a cookie), and a cross-site attacker would need the token. It MUST carry `#[CapabilityPost]` ([capability POST](#capability-post-2026-12-05)) — the kernel then runs it without a session and with every cookie dropped; its authority MUST come ONLY from the token in its path, which it MUST resolve again on every request (the kernel checks only the token's shape, never its validity); it MUST NOT grant a role, set a device key or start a session. MUST NOT be used for an own form without a token (that is `PublicFormHandler` with its session time-trap and rate limit) nor for a form on a foreign site (that is the [cross-origin door](#cross-origin-post-door-2026-11-28)). Replay protection is the action's business (an idempotent write); listeners and services it calls run without a session. Its GET is a separate `#[Stateless]` action that changes nothing.
- When building a public form → MUST declare it as a `FormDefinition` and run it through `PublicFormHandler` ([`forms.md`](forms.md)), which applies the `FormGuard` mechanics (time-trap / rate-limit) and the honeypot convention (bot detected → pretend success, send nothing); MUST NOT hand-roll session keys or the cascade. For a non-form endpoint that needs the same protections, `FormGuard::forKey()` stays the direct tool.
- When provisioning the admin at install → MUST generate it (interactive: hidden password prompt; non-interactive: write a one-time `SETUP_TOKEN` under `data/`); MUST NOT ship a working default credential in any `*.default.json`.
- When handling backup archives → MUST keep them outside `htmlRoot` and MUST keep every backend backup action `SUPER_USER`-gated; archive names from request input MUST resolve through `BackupHistory::resolvePath()` (see [`backup.md`](backup.md)).
- When setting or changing a password anywhere (installer, `BackendUserController`, setup) → MUST evaluate via `PasswordPolicy` (passing the configured `PasswordTier`) and persist the resulting `passwordWeak` flag; MUST NOT reject a weak password UNLESS the tier is `veryStrong` (the only tier that hard-blocks on save). For `notStrong`/`strong` the policy nags, never blocks.
- When resolving the active password tier → MUST read it via `BackendAbstractController::passwordTier()` (runtime) or `PasswordTier::fromName($this->authConfig['passwordTier'])` (installer); MUST NOT hardcode a min length. `PasswordPolicy`/`PasswordTier` stay pure (no config/DI access) — the tier is passed IN.
- When parsing a security-relevant config value into a typed value (e.g. `PasswordTier::fromName`) → MUST treat an absent value as the safe default but MUST throw on an unknown non-empty value; MUST NOT silently fall back (a typo must not quietly weaken the policy). Bind the shipped default to the enum (`PasswordTier::Strong->value`) so even the default cannot be a stray string.
- When judging password strength → MUST use `PasswordPolicy` (length from `PasswordTier` + blocklist); MUST NOT add character-class composition scoring (`score()`-style upper/lower/digit/special counting).
- When changing another backend account or a role → MUST check the actor against the store: nobody grants or edits above his own level, the last SUPER_USER stays one ([`login.md`](login.md) «second factor»).
- When limiting login attempts → MUST go through `LoginThrottle` (failures per username+IP AND per IP, keyed on `REMOTE_ADDR` via `Request::getClientIp()`); MUST NOT lock on the username alone: anyone could lock any user out.
- When something must sign a backend user in without the password (a remembered device) → MUST pass the login throttle first, redeem a single-use, rotating token whose hash alone is stored (`RememberedDevices::redeem()`), read the user again and compare `auth_epoch`, and establish the identity through `AuthService::login()` (new session id); MUST NOT put a user id, a role or anything the server trusts as such into a cookie, and MUST NOT log the cookie value.
- When a backend login must end after a time → MUST be one of the two clocks of `SessionPolicy`, checked per request from timestamps in the session; MUST NOT be left to `session.gc_maxlifetime`, the cookie's lifetime or the host's cleanup.
- When adding a new installation-wide auth-policy setting → MUST add it to `config/client/auth.inc.php` (default in `packages/kernel/core/src/Config/auth.default.inc.php`, generated by `Install::writeAuthConfig`); MUST NOT put per-user auth properties (e.g. 2FA enablement) there — those belong on the `BackendUser` entity (see roadmap).
- When storing a TOTP secret → MUST store the `TotpVault` ciphertext, one key file per door (`data/framework/member/totp.key`, `data/framework/auth/totp.key`); MUST NOT log it or hold it in plaintext, also not in the session during an enrolment.
- When a logged-in user has `passwordWeak` set → MUST push the nag via `messageService->pushMessageAfterRedirect('error', …)` on the post-login redirect; MUST NOT suppress it after the first login.
- When writing the setup token → MUST place it under `data/` (filesystem-readable only); MUST NOT write it under `public/` (would be web-reachable and re-open the race).
- When gating setup (`SetupController`, `/backend/system/setup/setup`) → MUST refuse once any user exists (locked) AND require a matching on-disk token (`hash_equals`); MUST delete the token after the admin is created (single-use). MUST NOT expose setup via a friendly `/setup` alias in `navigation.json` (a one-shot bootstrap route stays out of user-editable runtime navigation).
- When a file reaches a browser → MUST go through `FileResponse` / `BytesResponse` / `ByteSourceResponse`: `DeliveryPolicy` is an allowlist on the type, sets nosniff and the sandbox, and no caller can opt out. A new response class that sends file bytes MUST apply it too. A file under `public/` is served by the web server by extension, past this policy: anything user-supplied there MUST be on a safe extension list with a guard. Hand-placed developer files beside the DMS partitions are the developer's and stay untouched; a file placed in a DMS partition by hand gets no type rule (DMS-ACTIVE-001, [`documents.md`](documents.md)).
- When something answers with an HTML document → MUST go through `HtmlResponse` or call `SecurityHeaders::send()` after its `Content-Type`, as the error pages do; a stricter value an action sets first stays (`no-referrer` on the reset page).
- When a page area of the framework itself is built to run under an ENFORCED CSP (today: the app shell `/app`, `AppController::CSP`, ADR-057 addendum) → MUST set that one `Content-Security-Policy` in the action BEFORE the answer (`SecurityHeaders::send()` keeps it and sends no second one), MUST keep its templates free of inline script, `style=` and `on…=` and MUST prove it with a real-stack harness (`tests/app-shell.php`); MUST NOT weaken `SecurityHeaders::DEFAULTS` for it.
- When a project needs another security header value, or none, or one more → MUST write only the deviation into `config/client/securityHeaders.inc.php` (header name => value, null switches off); MUST NOT send it from a template or a controller: a second `Content-Security-Policy` is added to the first by the browser, it does not replace it. A `Header always set` in `public/.htaccess` wins over that file (SEC-HEAD-001).
- When an action must end every session of a member account (sign-out of all devices, a change of the second factor) → MUST raise the account's session generation (`MemberAccount::bumpSessionEpoch()`, a `#[Counter]`); a session stays only through `MemberSession::renewEpoch()`. MUST NOT rely on removing device keys alone: a live session does not need its key (MEM-SESSION-EPOCH-001).
- When a member-realm identity is projected → its roles stay below `member`; `AuthService::establishMemberIdentity()` drops the rest. MUST NOT put a backend-level role on a member account and expect it to count (MEM-REALM-CAP-001, ADR-029 amendment 2026-12-12).
- When a credential is judged by a short code (the app sign-in, later a member code) → MUST use `LoginCodeStore` (one record per request with a nonce cookie, count-compare-spend under `flock`); MUST NOT key a record by the account or let a new request replace an old one (anyone could lock a known address out), MUST NOT count tries with `FileThrottle` (ADR-058).
- When rendering an error page with `DEBUG` off → MUST show a generic page without file paths or stack traces (see SEC-002).
- When a form on a FOREIGN site must post to this installation → MUST open exactly that action as a cross-origin POST door: `#[CrossOriginPost]` + `#[HttpMethod('POST')]` on the method AND its entry in the module's `crossOriginPosts` with a `CrossOriginPolicyInterface` class; MUST answer with `$this->json()`, MUST throttle per form / widget in the action, MUST hand the form a `FormStamp`. MUST NOT open a door for a form of the own site (that is `PublicFormHandler`), MUST NOT add a door to a framework package, MUST NOT answer `OPTIONS` or ask the foreign form for a custom header ([cross-origin POST door](#cross-origin-post-door-2026-11-28), CROSS-ORIGIN-POST-001).
- When an anonymous read must not start a session (a widget, a public feed) → MUST mark it `#[Stateless]` on the method or the controller class; its required role MUST be `guest`, it MUST serve GET / HEAD only. MUST NOT read the session, the user or a CSRF token in it (they are not there), MUST NOT mark an action that shows something only a signed-in person may see — that one is a separate, unmarked action. MUST NOT build a «session only when a cookie comes» ([stateless reads](#stateless-reads-2026-11-29), STATELESS-GET-001).

## see also

- [`login.md`](login.md) — `AuthService`, `AccessGuard`, role hierarchy, login flow that pushes the nag
- [`backend.md`](backend.md) — `BackendUserController` user management (password meter + weak-flag on add/edit)
- [`installer.md`](installer.md) — install flow, data-file seeding, debug flag
- [`messages.md`](messages.md) — `pushMessageAfterRedirect` persistent channel used by the nag
- [`forms.md`](forms.md) — `PublicFormHandler`: the standard cascade that applies `FormGuard` + the in-action CSRF check for every public form
- [`api.md`](api.md) — the app users' e-mail-code sign-in (ADR-058): device and nonce cookies, the anonymous door, `LoginCodeStore`
- [`member.md`](member.md) — the customer login: the TOTP door the backend's shares its kernel classes with, the magic link this topic's roadmap can reuse, and where SEC-005 bites hardest (MEM-006)

## known issues

- **CROSS-ORIGIN-001**: don't assume a `FormStamp` is single-use — it is stateless, so within its 2 h the same stamp can be sent again (CROSS-ORIGIN-POST-001). The guard's per-IP throttle and the action's own throttle per form / widget are the answer; a replay store would bring back state the door has not got. Also: an exception in the action (a 500 or the 404 of `OPTIONS`) answers through `ExceptionHandler` without CORS headers — the foreign page sees «Failed to fetch», not a reason. The per-IP throttle counts every request, refusals included (owner 2026-11-28, after this check: it counted only passes at first) — so whoever shares an address (a NAT, an office, one /64) can spend the budget of the others with refused posts; and its window is the clock hour (`FileThrottle`), so around the hour change up to twice the limit gets through in a row. Don't assume a script is stopped by step 2: `Sec-Fetch-Mode` is a header a non-browser client can set; for it only the stamp and the throttles hold. Verified 2026-11-28 in a browser (headless Edge, foreign origin → the client project's widget enquiry, real stack at `f49abbb9`): cors with a valid stamp 200, readable, ACAO = origin, no `Set-Cookie`, no session in the action; no-cors reaches the action (opaque); no stamp and a stamp under 3 s → 403 `stamp`; a foreign origin → 403 `origin_denied`, readable; a classic `<form>` → 403 `mode`, action not reached; `OPTIONS` → 404, the POST never sent; `text/plain` → 415, over 16 KB → 413; calls 21 and 22 → 429; never `Allow-Credentials`; one stamp accepted three times. Then `Retry-After` was not readable by the foreign page; since the same day the door sends `Access-Control-Expose-Headers: Retry-After` (harness only, not looked at in a browser again).
- **SEC-SESSION-001** — resolved 2026-11-20 (owner: signed out after about ten minutes on the production host). `SessionManager` set neither a save path nor a lifetime: the session files lay in the host's shared session directory and died by its garbage collection, and no timeout of the framework's own existed — a session lived as long as the collector happened to leave it. Now: own directory `var/lib/sessions`, collector on, `gc_maxlifetime` from the policy, idle and absolute clocks enforced per request; plus the device token for «angemeldet bleiben». Review against this topic (2026-11-20): session id regenerated at the password login, the code page, the device restore and the device's pending marker (fixation); the login POST's CSRF check unchanged, the checkbox is one more field of that form; the device restore needs no token because it changes nothing but the owner's own sign-in, and a cross-site POST carries no Lax cookie; cookie flags as the session's; hashes compared with `hash_equals`, the selector too; validator 256 bit from `random_bytes`; no cookie value in a log line (harness checks the bridge's source and the real log); logout stays POST + token and is the only thing that removes a device on request (a GET on it removes nothing, SEC-GET-001); the device is issued after the code and `AuthService::login()` still refuses an account with 2FA unless the caller says the factor is covered (BACKEND-2FA-001); the setup-token flow is untouched. Detail, residual risks and what was not seen on a real host: [`login.md`](login.md) LOGIN-SESSION-001, LOGIN-REMEMBER-001. Harness: `tests/backend-remember-device.php`.- **DMS-ACTIVE-001** — resolved 2026-11-02. Stored XSS through file delivery: an uploaded HTML, SVG or XHTML ran on the application's domain, with the session of whoever opened it, and in a public folder from a static copy with no login. Three lines: `DeliveryPolicy` at output, a static copy only for a safe extension with a safe MIME, a versioned guard per DMS partition that removes old copies provably made by the DMS. Hand-placed files outside a partition are not touched. A rule making everything in a partition plain text broke the images on a real host and is gone (2026-11-02), so a file placed in a partition by hand is served as the web server would. After a deploy one request to a non-existent `/media/...` path repairs an installation whose Drive nobody opened. Detail, verification and what is not verified (the guard on a real Apache): [`documents.md`](documents.md).
- **SEC-JSONPOST-001** — resolved 2026-11-02, found by a review. `ContactControllerTrait::addAction`, `AccountControllerTrait::addAction` and `FiscalYearControllerTrait::openAction` read a JSON body and checked no token: the global check covers Fetch POSTs, and a request without `Sec-Fetch-Mode` is a page POST. A POST with the session cookie created a contact, an account or a fiscal year. `SameSite=Lax` already stopped a cross-site one, this was the second line missing. All three carry `#[Csrf]` now; core.js sends the token as a header, so the forms work as before. A scan of every action found no others. Verified: `tests/form-post-csrf.php`, the real stack on a real MariaDB.
  **Amended 2026-12-11:** the claim «a scan of every action found no others» was wrong — eleven add actions (BackendUser, AddressType, Content, MetaData, NavigationAlias, Navigation, Translation, DunningLevel, PaymentTarget, PaymentTerms, TaxCode) read a JSON body with no token on the add branch (their shared add/edit helper checks an entity token only when editing). All carry `#[Csrf]` now. `tests/form-post-csrf.php` CSRF-SCAN-1…4 scans the source: every add/create/new/open action and every action reading a POST carries `#[Csrf]`/`#[Fetch]`/`#[CapabilityPost]` or checks a token.
- **SEC-REDIRECT-001** — resolved 2026-12-11. `AdminPanelController` (`return`) and `ProfileController::mandantAction` (`back`) accepted `/\host`, which a browser follows as `//host`; `mandant` read `back` before its CSRF check. One check now: `Z77\Shared\Security\LocalPath` (exactly one leading `/`, no backslash, no whitespace/control character, no quote or `<>`), used by both, `LoginFlow::landingUrl()` and `SiteLogo`. Verified: `tests/state-changing-get.php` REDIR-O1–O4, REDIR-M1–M5.
- **SEC-REDIRECT-002** — resolved 2026-12-12 (external review [EXT-KERNEL-01](../03-development/external-review/findings/03-kernel-request-response.md), owner decision). What: the dialog fallback (a dialog action opened as a page → 303 to its list, [`fetch.md`](fetch.md) MODAL-PAGE-001) built its `Location` from the decoded raw request path, while routing drops empty segments and cleans the names. `//backend@1.2.3.4/content/navigation/add` routes to `backend/content/navigation/add` and answered `Location: //backend@1.2.3.4/content/navigation/list` — a network-path redirect to another host for a signed-in backend user. Where: `packages/kernel/core/src/Controller/AbstractBaseController.php` `dialogPageFallback()`. Decision: the target is built from the resolved route — `/` + language prefix (only when the URL carried one and the account does not decide the language, ADR-056) + module / group / controller + `/list`, each segment `rawurlencode`d — and passes `LocalPath::isLocal()`, else the existing `LayoutManagerException`; the «last path segment names the action» check stays, so an alias spelling still fails as before. Verified: `tests/modal-page.php` P6–P8 (P1–P5 adapted to the route stub) — written, not run yet.
- **MEM-INVITE-REDEEM-001** — resolved 2026-12-12 (external review [EXT-AUTH-01](../03-development/external-review/findings/01-auth-sessions.md), owner decision). What: `InvitationFlow::redeem()` called the project's `joinHook` and the operator notice even when the locked `TokenService::redeemToken()` refused (a revocation or a second submit had won the token since `inspect()`), and the new-account branch had already inserted the account. Where: `packages/module-member/src/Services/InvitationFlow.php`, all three call sites (new account, «already holds», join). Decision: a non-null redemption is the precondition for the hook and the notice; on null the new-account branch deletes the account it just created (`registerFromInvite`) — no orphan in the operator's queue, no announcement (it never had a session) — and every branch answers `DEAD`. Verified: `tests/member-operator-invite.php` (F) F5–F9 — written, not run yet.
- **MEM-SESSION-EPOCH-001** — resolved 2026-12-12 (external review [EXT-AUTH-02](../03-development/external-review/findings/01-auth-sessions.md), owner decision «ja auf allen Geräten abmelden»). What: «Alle Geräte abmelden» removed the device keys only; a live member session was checked against the account's existence and its idle clock, so a copied session cookie stayed signed in. TOTP on, off and the operator reset left other sessions alive too. Where: `MemberAccount::$sessionEpoch` (`session_epoch`, no setter, `#[Counter]`), `MemberSession::start()` stamps it, `MemberAuth::current()` ends a session whose stamp differs (a valid device key may then start a fresh one, as after the idle timeout); `DeviceKeys::revokeAll()` raises it and `ProfileController::deviceRemoveAllAction()` ends its own session and lands on the login. Decision: sign-out of all devices ends EVERY session, the initiating one included; switching 2FA on or off raises the generation and keeps the session that did it (`MemberSession::renewEpoch()`, new stamp, new id) — on/off as the backend's switch-on (login.md «second factor»), off going one step further than the backend's; the operator reset keeps none and also clears the device keys (MEM-TOTP-KEYS-001). Old rows and sessions read 0: a deploy signs nobody out. The success message (`member.profile.allRemoved`) already said «jeder Zugang verlangt wieder einen Anmelde-Link» and now holds. Verified: `tests/member-idle-clock.php` (S) S1–S9, `tests/member-2fa.php` (D) D5–D7, D11, `tests/state-changing-get.php` — written, not run yet.
- **MEM-TOTP-KEYS-001** — resolved 2026-12-12 (external review [EXT-AUTH-03](../03-development/external-review/findings/01-auth-sessions.md), owner decision). What: a device key issued before the member switched 2FA on still resumed a session under the stronger policy without the new factor. Where: `TotpSetup::confirm()` and `TotpSetup::resetByOperator()` — `setDeviceKeys([])` on the account read fresh, in the same write as the generation raise, under the existing guard lock. Decision: switching on clears every remembered key, the member ticks «angemeldet bleiben» again at the next login; the operator's reset of an active factor clears them too (owner 2026-12-12) — both as the backend, whose switch-on and reset end remembered devices through its stamp. Verified: `tests/member-2fa.php` (D) D3–D4, D8–D10 — written, not run yet.
- **MEM-TOTP-NOTIFY-001** — resolved 2026-12-12 (external review [EXT-AUTH-04](../03-development/external-review/findings/01-auth-sessions.md), owner decision: no extra mailbox proof). What: a factor change produced a log line and an in-session message only; someone holding a member session could bind his own authenticator unnoticed. Where: `TotpSetup::notify()` — mail `emails/totp-changed` (on / off / reset), in the account's language (`member.mail.totp.*`, de/fr/en), no link, never throws (a lost mail is a log line); sent on switch-on, removal and the operator's reset of an active factor. Decision: a notice to the account address instead of a fresh mailbox proof for the enrolment, analogous to the backend's «2FA wurde eingerichtet». Verified: `tests/member-2fa.php` (D) D1–D2, D12 and (C) — written, not run yet.
- **MEM-REALM-CAP-001** — resolved 2026-12-12 (external review, challenge to [ADR-029](../02-decisions/adr-029-member-session-and-framework-acl.md) in [01-auth-sessions](../03-development/external-review/findings/01-auth-sessions.md), owner decision). What: the member projection accepted the account's role list as-is, and the gate compares levels across realms, so a project hook putting a backend-level role on a member account would open backend routes. Where: `packages/kernel/shared/src/Services/AuthService.php` `establishMemberIdentity()`. Decision: the member realm never carries a role whose level is at or above `AuthRole::MEMBER`; such roles are dropped with one log line per projection, unknown roles stay (level 0 at the gate). ADR-029 amendment 2026-12-12. Verified: `tests/backend-access.php` (gate section) — written, not run yet.
- **SEC-CACHE-FLASH-001** — resolved 2026-12-11: a flash was rendered into a shared cached page, and on a HIT or 304 it was not shown at all → [`cache.md`](cache.md) CACHE-FLASH-001, CACHE-FIX-002.
- **SEC-CACHE-COOKIE-001** — resolved 2026-12-11: a session-starting answer was `public`, so a shared cache could store the session id → [`cache.md`](cache.md) CACHE-COOKIE-001.
- **SEC-ACL-FLUSH-001** — resolved 2026-12-11: a revoked DMS right could be rewritten to APCu by a request already in flight → [`cache.md`](cache.md) CACHE-FLUSH-001.
- **SEC-MAIL-APCU-001** — resolved 2026-12-11: the SMTP password was persisted in shared APCu → [`mail.md`](mail.md) MAIL-CONFIG-001.
- **SEC-SCRIPT-DATA-001** — resolved 2026-12-11: JSON-LD and the envelope inside `<script>` are hex-escaped; the error trace is escaped. (SEC-002, the `display_errors` gate, stays open.)
- **SEC-JS-SINK-001** — resolved 2026-12-11: the `innerHTML` in `lottie-figure.js` is gone ([`lottie.md`](lottie.md) LOTTIE-DOM-001); redirect accepts http(s) only; `load-script` same-origin only; the navigation fallbacks of a failed fetch region or window load follow http(s) / relative only (`navigateFallback`, [`fetch.md`](fetch.md) FETCH-NAV-001) (Rule 7).
- **API-VERIFY-RECHECK-001** — resolved 2026-12-12 (external review [EXT-API-01](../03-development/external-review/findings/02-api.md), owner decision). What: a code verify that had found the app user active could issue its device after a deactivation AND a reactivation had both run — the new row was in neither revocation pass (S3 covered one deactivation only). Where: `packages/module-api/src/Services/ApiAppLogin.php` `verify()`. Decision: after `devices->issue()` the app user is read again; gone, inactive or `changed_at` different from the first read → the new device is revoked and the answer is the generic failure. Residual risk recorded in ADR-058 Consequences: `changed_at` has seconds resolution. No harness (no seam between the first read and the issue).
- **API-QUEUE-OWNER-001** — resolved 2026-12-12 (external review [EXT-API-02](../03-development/external-review/findings/02-api.md), owner decision «robust variant»). What: a queued capture carried no app user; a sign-in switched in another tab during a flush could book it to the new app user. Where: `packages/module-api/res/assets/js/app.js` (`send()` adds `X-Z77-App-User: <entry.appUser>`; on 409 `app_user_mismatch` the entry stays untouched and the page reloads; `recheck()` / `allows()` reload when `me` names another app user than the queue's), `GatewayController` (compares the header with `principal->appUserId` before idempotency and dispatch), `Request::getExpectedAppUser()`. Decision: the header is a precondition, the principal stays the authority; envelope v1 addition (error code `app_user_mismatch`, 409); ADR-058 amended. Verified: `tests/api-device-channel.php` C16d–C16e, `tests/app-queue.mjs` S2a–S2e — written, not run yet.
- **API-IDEM-NAMESPACE-001** — resolved 2026-12-12 (external review [EXT-API-03](../03-development/external-review/findings/02-api.md), owner decision). What: the idempotency namespace was `ApiPrincipal::label()` — a machine connection of tenant `device` with keyRef `3` and device 3 both read `device:3` and shared each other's stored answers; the machine throttle key `key:tenant:ref` was ambiguous too. Where: `GatewayController::idempotencyScope()` (`json_encode([d|m, tenantId, keyRef, deviceId])`), throttle key `'key:' . json_encode([tenantId, keyRef])`. Decision: the label stays for the log only. Deploy side effect: stored records and connection counters orphan once (CHANGELOG). Verified: `tests/api-device-channel.php` C16a — written, not run yet.
- **API-LOG-ANON-001** — resolved 2026-12-12 (external review [EXT-API-04](../03-development/external-review/findings/02-api.md), owner decision). What: the device channel's 403s (missing `X-Z77-App`, missing or foreign `Origin`) and anonymous calls throttled downstream wrote an `api.log` line each, outside the 30/h budget of the 401s. Where: `ApiKeyGuard::appOriginDenied()` (each denial `unauthThrottled() ?? forbidden(…)`), `GatewayController::handleAction()` (no line for a 429 without a principal). Decision: the same anonymous budget for 401 and 403. Verified: `tests/api-device-channel.php` B22–B23 — written, not run yet.
- **API-IDEM-LOCK-001** — resolved 2026-12-12 (external review [EXT-API-05](../03-development/external-review/findings/02-api.md), owner decision). What: the record file is the key's lock, but a failed run unlinked its empty file and the sweep unlinked old files without a lock — a waiting request could then serialise on a file the next one no longer saw. Where: `packages/module-api/src/Services/IdempotencyStore.php`. Decision: no unlink after a failed run (empty = «not stored», swept after 24 h); the sweep takes `LOCK_EX|LOCK_NB`, skips a held file and re-reads the age under the lock; a failed or short `fwrite` leaves the file empty and logs. Not done: a lock separate from the response file (the review's proposal). Verified: `tests/api-device-channel.php` C16f–C16h — written, not run yet.
- **API-IDEM-FINGERPRINT-001** — resolved 2026-12-12 (external review [EXT-API-06](../03-development/external-review/findings/02-api.md), owner decision). What: the fingerprint left out the query and each file's upload status and used partial JSON, so a changed query or upload state replayed the first answer. Where: `GatewayController::fingerprint()` — method, path, query, body, files (name, size, sha256, error), `serialize()`. Decision: ADR-057 §8 amended; api.md rule: a service on the principal path must not put a secret into a response header (the store keeps headers 24 h). Deploy side effect: a resend in flight at deploy time may get 409 for up to 24 h. Verified: `tests/api-device-channel.php` C16b–C16c — written, not run yet.
- **API-CODE-SPENT-001** — resolved 2026-12-12 (external review [EXT-API-07](../03-development/external-review/findings/02-api.md), owner decision). What: the correct-code branch returned the subject even when the tombstone write failed; `forgetSubject` counted a record as spent without checking its rewrite. Where: `packages/kernel/shared/src/Auth/LoginCodeStore.php`. Decision: success only once the tombstone is written (else null + log line); `forgetSubject` logs a failed rewrite and does not count it (the unlink is still tried). Verified: `tests/login-code-store.php` E1–E2 (source fence) — written, not run yet.
- **API-COOKIE-DUP-001** — resolved 2026-12-12 (external review, challenge to [ADR-057](../02-decisions/adr-057-api-device-channel.md) «cookie and origin boundaries» in [02-api](../03-development/external-review/findings/02-api.md), owner decision). What: a sibling host under the parent domain can plant a `z77_api_device` the browser sends beside the real one; PHP keeps the first of two equal names silently. Where: `Request::countCookie()` (raw `Cookie` header, names compared as PHP stores them), `ApiKeyGuard::enforce()` → 401 when the device cookie appears more than once (throttled like a failed credential). Decision: duplicate refusal instead of a `__Host-` cookie; name and `Path=/api` stay; ADR-057 amendment 2026-12-12. Verified: `tests/api-stateless-guard.php` G1–G3 — written, not run yet.
- **CROSS-ORIGIN-STATELESS-001** — resolved 2026-12-12 (external review, challenge «cross-origin POST door precedence» in [02-api](../03-development/external-review/findings/02-api.md), owner decision). What: a correctly declared door on a reserved stateless route would select the door's policy before the route's own guard (e.g. the API's credentials). Where: `CrossOriginPostDoor::policyFor()` — throws a `LogicException` when the request is already stateless. Decision: a door never sits on a reserved stateless route; a config error, fail fast. Verified: `tests/cross-origin-post.php` E2 — written, not run yet.
- **DMS-CHUNK-SPACE-001** — resolved 2026-12-12 (external review [EXT-DMS-01](../03-development/external-review/findings/04-upload-dms-files.md), owner decision). What: concurrent chunked uploads could fill the installation's disk — each one only checked its own size at begin. Where: `packages/module-dms/src/Services/ChunkedUploadService.php` `begin()` / `append()`, config `maxOpenChunkedUploadsPerPerson` in `dmsConfig.inc.php`. Decision: `append()` checks the free-space floor for the rest still to come (507 `dms.upload.noSpace`, nothing recorded); `begin()` refuses an 11th open upload of the same person (429 `dms.upload.tooManyOpen`, default 10). A storage quota per installation / person is a feature, recorded in [`documents.md`](documents.md) `## pending`. Verified: `tests/dms-chunked-upload.php` (K) — written, not run yet.
- **DMS-UPLOAD-OWNER-001** — resolved 2026-12-12 (external review [EXT-DMS-02](../03-development/external-review/findings/04-upload-dms-files.md), owner decision). What: the multipart picker/Drive upload wrote a member's string id into the backend-only `created_by`. Where: `packages/module-dms/src/Ui/DriveControllerTrait.php` `storeUpload()`. Decision: `createdBy` = the backend user's int id, null for any other realm — the same derivation as `ChunkedUploadService`. Verified: `tests/dms-media-picker.php` (H), a real member upload through the built-in server — written, not run yet.
- **DMS-CONFLICT-HIDDEN-001** — resolved 2026-12-12 (external review [EXT-DMS-03](../03-development/external-review/findings/04-upload-dms-files.md), owner decision). What: a member upload answered «duplicate» vs «name conflict» against an inactive document, which revealed that it exists and what it contains. Where: `packages/module-dms/src/Services/UploadService.php` `store()`. Decision: for a non-backend identity an existing document outside the active chain answers only the name conflict (no checksum comparison); a backend user keeps the duplicate answer. Verified: `tests/dms-activity.php` (H) — written, not run yet.
- **FILE-RESPONSE-HEAD-001** — resolved 2026-12-12 (external review [EXT-DMS-05](../03-development/external-review/findings/04-upload-dms-files.md), owner decision). What: `FileResponse` read the conditional headers from the superglobals, sent a body on HEAD and honoured a Range regardless of `If-Range`. Where: `packages/kernel/core/src/Http/Response/FileResponse.php`, `ByteSourceResponse.php`, `ByteRange::underIfRange()`, `Request::getIfRange()`; the ZIP bundle applies the same rule before its entry gate (`ZipBundleService::serve()`). Decision: headers come from `DI::getRequest()`; HEAD ignores Range and opens no file; a Range counts only when `If-Range` is absent or equals the strong ETag (RFC 9110 §13.1.5), otherwise the whole representation. Verified: `tests/file-response-range.php` (H), (I), (U) — written, not run yet.
- **DMS-PUBLIC-CACHE-001** — resolved 2026-12-12 (external review, challenge «ADR-017 public materialization and cache lifetime» in [04-upload-dms-files](../03-development/external-review/findings/04-upload-dms-files.md), owner decision). What: public delivery promised one year and `immutable`, so a document turned private stayed reusable in caches. Where: `DocumentService::PUBLIC_CACHE_CONTROL` (`public, max-age=86400`), used by the PHP path (`OutputController`, `serve()`) and written into the partition guard `.htaccess` (`partitionGuardBody()`). Decision: one day, no `immutable`, the `?v=` checksum token stays; the new guard body replaces every guard on the next sweep. [ADR-017](../02-decisions/adr-017-document-management-ownership-acl-and-delivery.md) amendment 2026-12-12. Verified: `tests/dms-active-content.php`, `tests/dms-active-content-flow.php` — written, not run yet.
- **DMS-DELIVERY-ACTIVE-001** — resolved 2026-12-12 (external review, challenge «ADR-017 management delivery» in [04-upload-dms-files](../03-development/external-review/findings/04-upload-dms-files.md), owner decision). What: the management preview/download ignored the active state, so a project member controller mounting the trait would deliver inactive documents. Where: `DocumentService::serveFor()`. Decision: a non-backend identity needs the active chain (404 otherwise, fail closed); the backend keeps managing inactive files. Extends [`documents.md`](documents.md) DMS-ZIP-INACTIVE-001. Verified: `tests/dms-activity.php` (H) — written, not run yet.
- **LOCALFILES-REMOVED-001** — resolved 2026-12-12 (external review, challenge «LocalFiles input contract» in [04-upload-dms-files](../03-development/external-review/findings/04-upload-dms-files.md), owner decision). What: `LocalFiles::path()` read any readable file under the installation root and had no stock consumer. Where: removed `packages/kernel/shared/src/Files/LocalFiles.php`, `LocalFileResolver.php`, `packages/module-dms/src/Files/MediaFileResolver.php` and the `localFileResolvers` config key. Decision: removed rather than constrained; `DocumentService::publicFileForPath()` stays (used by module-newsletter `Mail\DmsImages`). A project calling `LocalFiles::path()` must move to its own reader.
- **Notes 2026-12-11:** toggle-debug is SUPER_USER (owner); the backend idle clock ignores live polls ([`fetch.md`](fetch.md) FETCH-LIVE-001); [`routing.md`](routing.md) ROUTE-ACTION-001. Also fixed under their own IDs: FIN-MODULE-ONLY-001, BANK-IMPORT-DUP-001 (the camt.054 MsgId dedup is per file; a cross-message re-delivery with the same tx_ref, amount, currency and value date is classified unmatched, never auto-booked), API-GUARD-001, RECEIPT-CAPTURE-KEY-001 (receipt idempotency is per device, matching the gateway's per-principal `IdempotencyStore`; a foreign key is refused and the other device's receipt is not disclosed).
- **SEC-GET-001** — resolved 2026-11-02. The backend and member logout were GET links: an image tag on any page signed a user out, and a device key died with the member's. Both sign out only on a POST with the session's token, with a form button in the backend topbar, the frontend overlay and the member's account panel. **Amended the same day, after a review:** the first version was `#[HttpMethod('POST'), Csrf]`, and Abmelden failed silently: a stale tab whose PHP session had gone ended in a 303 to `/` with no word, a device key and its cookie stayed, the next visit was signed in; and every plain-shape member page (`partials/shell/header`) rendered an empty token. Now a GET and a POST whose token does not fit get a small page, «Sitzung abgelaufen: bitte Abmelden bestätigen» (on a GET «Bitte Abmelden bestätigen»), with a fresh token; its button signs out, device key included. The same page for a GET is simpler than a 404, and a bookmark or a project's old link has a way out. **It signs nobody out by itself:** a cross-site POST carries no cookie (session and device cookie are `SameSite=Lax`), and even with one it only gets the page, which cannot be framed from elsewhere. Forms in partials take their token from `partials/csrfField`, from the service, so no caller can forget it, and `CsrfService::getToken()` treats an empty stored value as absent. They stand only on signed-in pages, which the page cache never stores; the harness checks a guest's cached page holds none. The member's `device-remove`, `device-remove-all`, `totp-remove`, `konto`, `loeschen` and `mandant` carry `#[HttpMethod('POST')]` too (they refused a GET in the action before, except the fetch branches, which only the attribute closes). Searched every other module's actions by their source: nothing else changes state on a GET; the `remove` / `delete` / `toggle` / `reset` actions are POST by attribute or branch, the `confirm*` actions only render. **Still a GET on purpose:** `ConfirmController` (MEM-007), the login link in the requesting browser (`member.md`, the session cookie is the proof), `frontend/main/stats/event` (one count), a language or view choice remembered in the session (`setContentEditLanguage`, `?via=`, a URL's language prefix), which change no record. Verified: `tests/state-changing-get.php` through the real stack (GET changes nothing, POST without token refused, POST with it works, each action; both shell shapes, the stale session with and without a device key, a POST without cookies); the rows compared with the old links by computed style in headless Edge. Not seen on a real installation.
- **Lottie expressions** — resolved 2026-11-02 ([`lottie.md`](lottie.md) LOTTIE-NOEVAL-001). `module-frontend`'s player was the full build, which evaluates expressions inside the JSON with `eval`: a page playing a Lottie file from a DMS folder ran what that file held, on the page's origin, for whoever could write to the folder. It is the light build of the same version now, no `eval`, no `new Function`; an expression in a file is ignored and the property stands still. So a project with such a file bakes it into keyframes and puts it into the DMS FIRST, then takes the framework.
- **SEC-HEAD-001** — resolved 2026-11-02 (owner, hardening H3), except the page CSP, which only observes. `SecurityHeaders` sends the set from `HtmlResponse::sendHeaders()` and from the error pages, one place, so a controller's page, a page-cache miss, a hit, a 304 and a HEAD all carry it (the cache stores the body only, the headers come fresh, so a changed project file counts for cached pages at once). **Enforced:** `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-Frame-Options: SAMEORIGIN`, `Content-Security-Policy: frame-ancestors 'self'`. **Only observes:** `Content-Security-Policy-Report-Only: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'`, without a report URL: a violation is a line in the browser's console, nothing is blocked. `style-src` keeps `'unsafe-inline'` for the `style=` attributes of the templates. A file answer stays `DeliveryPolicy`'s alone, JSON and fetch answers stay as they were: a browser neither frames nor sniffs them into a page, and `JsonResponse` is the stateless API's path too, so it would not be trivially shared.
  **HSTS is deliberately not sent:** a browser remembers it for as long as it says, up to a year, so one installation without working HTTPS on every host it answers for is unreachable for whoever visited once, and nothing on the server takes that back. A project that knows its hosts adds it: `'Strict-Transport-Security' => 'max-age=31536000'` in `config/client/securityHeaders.inc.php`, the one place a project's values live. Header name => value, null or '' switches one off, only the deviation goes in; the file is optional and not seeded, and a file that throws or returns no array costs a log line, not the page, as does an entry without a name (ignored) or a value of another type (the default stays). It is `config/client`, so it survives a release switch.
  **What the observing CSP would block on the framework's own pages,** seen in headless Edge's console through the real stack: backend login, forgot form, dashboard, user list with its add dialog and the 2FA dialog, navigation and content list, DMS Drive, member login, profile, devices and 2FA setup with its QR data URI, a frontend page with a Lottie, the contact form, the frontend overlay: only **`module-frontend/res/view/templates/partials/head/fonts.tpl.php:1`**, the Google Fonts stylesheet (`style-src`, `fonts.googleapis.com`) and with it the font files (`font-src`, `fonts.gstatic.com`), on every frontend page — **removed 2026-11-15** (owner decision, CSS-FRONTEND-FONTS-001). **The framework's templates hold no executable inline script and no `on*=` handler or `javascript:` URL.** The `<script>` blocks in them are data, which a CSP does not stop: `module-debtor/.../InvoiceController/form.tpl.php:351`, `module-order/.../OrderController/edit.tpl.php:478`, `kernel/shared/.../partials/treePicker.tpl.php:103`, `module-frontend/.../partials/head/structured-data.tpl.php:6`, `HtmlResponse.php` (the envelope), `HtmlView.php:142` (i18n). The Lottie player holds no `eval` any more (LOTTIE-NOEVAL-001). **Not walked:** the mailing outbox's preview iframe (its mail's images would be `img-src`), a PDF or video preview in the Drive, the assistant panel, a project's own templates. Before this CSP is ever enforced: decide about the fonts, watch a real installation's console, and read a project's templates.
  **A project's `public/.htaccess` wins:** a `Header always set` of the same name replaces the header PHP sent, each arrives once, and the `.htaccess` value holds whatever `securityHeaders.inc.php` says. Measured on a real Apache for a page without a login, a 404 and a 302; a signed-in page and a file download were not measured. So a value belongs in one of the two: either drop the line from `.htaccess` and set it in `securityHeaders.inc.php`, or know that the file has no say over that header.
  Verified: `tests/security-headers.php` through the real stack, each header exactly once on every path, the file's three moves; `tests/backend-password-reset.php` keeps its `no-referrer`. The uncaught-error branch is proved by its source (`tests/uncaught-error-status.php` checks the status, not these headers). **Don't assume framing from another domain still works:** a site embedded in another domain's iframe stops rendering; that project sets `Content-Security-Policy` and `X-Frame-Options` in its file. Not seen on a real installation.
- **MEMBER-2FA-001** — resolved 2026-11-02: the member's TOTP rejects a spent code, judges every code in one lock per account, removal goes through the guard, a running setup waits in the session, dead counters fail closed, the login mail has an IP limit, the issuer comes from configuration. Detail: [`member.md`](member.md).
- **Backend 2FA** — built 2026-11-01, optional per user, TOTP only: [`login.md`](login.md) BACKEND-2FA-001 with its residual risks. Verified by `tests/backend-2fa.php`; confirmed by the owner on a real installation on 2026-11-02, release from framework commit 3662e38 (2FA and «Passwort vergessen»; what that does not cover: login.md `## pending`). The code lock fails closed on dead counters, by the owner's decision, while `LoginThrottle` keeps failing open: the second factor has no limit without its counter, the password keeps its bcrypt. How to read and fix it: login.md «code refused».
- **SEC-001** — resolved 2026-06-02 (Phase 4). No credential is shipped anymore: `backendUsers.default.json` was removed and `Install::provisionAdmin()` creates the admin at install (interactive: hidden password prompt; non-interactive: one-time `SETUP_TOKEN` under `data/`, admin deferred to `/backend/system/setup/setup`). Was CWE-1392 / OWASP A07.
- **`config/client/auth.inc.php` tenants** — introduced for `passwordTier` (PWD-POLICY-001, resolved). Since 2026-11-01 it also holds the login thresholds (SEC-004): `loginFailuresPerUsernameIp`, `loginFailuresPerIp`. Who is told when the backend refuses 2FA codes on dead counters is not here: Service → E-Mail, entry `backendCodeLock` (login.md). The file is seed-once, so an existing installation does not have them and runs on the defaults in `LoginThrottle` (`auth.default.inc.php` is bound to the same constants, one value in one place); add a key only to deviate. NOTE: per-user auth properties (e.g. `secondFactor`) do NOT belong here; they live on the `BackendUser` entity (see roadmap below). Only a global *mandate* could ever be a config key.
- **DISPATCH-ORDER-001** — resolved 2026-12-12 (external review [EXT-KERNEL-03](../03-development/external-review/findings/03-kernel-request-response.md), owner decision). What: `Dispatcher::execute()` constructed the controller before the action constraints and the guard ran, so a project constructor with side effects ran for a refused method, a CSRF failure or a missing role. Where: `packages/kernel/core/src/Routing/Dispatcher.php`. Decision: constraints, `#[UrlLanguage]` and the guard read the class name by reflection; the instance is made only in `runAction()`, right before `run()`, once nothing refused. Verified: `tests/stateless-action.php` (L) L1–L3 — written, not run yet.
- **SESSION-CACHE-LIMITER-001** — resolved 2026-12-12 (external review [EXT-KERNEL-04](../03-development/external-review/findings/03-kernel-request-response.md), owner decision). What: a stateful JSON or Fetch answer (the backend assistant's carries the CSRF token) sets no cache policy of its own; its `no-store` came from PHP's session cache limiter, i.e. from the host's php.ini — `public` or `private` there made it storable. Where: `SessionManager::startSession()`. Decision: `session_cache_limiter('nocache')` is pinned before `session_start()`; `HtmlResponse` and the file responses still set their own `Cache-Control`. A later decision for an empty limiter (DMS-MEDIA-PRAGMA-001, [`documents.md`](documents.md)) must bring a per-response policy for JSON/Fetch with it. Verified: `tests/security-headers.php` (D) D10, a server started with `-d session.cache_limiter=public` — written, not run yet.
- **DEBUG-STATELESS-001** — resolved 2026-12-12 (external review [EXT-KERNEL-05](../03-development/external-review/findings/03-kernel-request-response.md), owner decision). What: in DEBUG the error and the shutdown callbacks suppressed their HTML box in Fetch mode only; a stateless API client without `Sec-Fetch-Mode` (Page mode) got a box with a path in its JSON. Where: `packages/kernel/core/src/autoload/debug/php/Functions.php`. Decision: all three callbacks use the exception handler's decision, stateless (`Request::isStateless()`) or Fetch; on a stateless request a warning and a fatal are logged only — no box, no envelope message ([`fetch.md`](fetch.md) DEBUG-FETCH-001 for Fetch). Verified: `tests/uncaught-error-status.php` case `debug-stateless-warning` — written, not run yet.
- **CSRF-METHOD-001** — resolved 2026-12-12 (external review, challenge to ADR-006 in [03-kernel-request-response](../03-development/external-review/findings/03-kernel-request-response.md), owner decision). What: the global Fetch token check covered POST only; a Fetch PUT, PATCH or DELETE reached an action without `#[Csrf]` with no token check. No bundled action was exposed (the Fetch-only ones write only under `isPost()`). Where: `AccessGuard::enforce()`. Decision: every Fetch request with a non-read method (`!Request::isReadMethod()`) needs `X-CSRF-Token`. Verified: `tests/form-post-csrf.php` CSRF-SCAN-4 (holds the guard by source), CSRF-SCAN-5 (a `#[Fetch]`-only action reads its body only under `isPost()`), Fetch PUT / DELETE / PATCH without the header → the guard's envelope — written, not run yet.
- **CSRF-REDECLARE-001** — resolved 2026-12-12 (external review, challenge to ADR-006 in [03-kernel-request-response](../03-development/external-review/findings/03-kernel-request-response.md), owner decision). What: PHP does not inherit attributes — a subclass or a trait host redeclaring an action without `#[Csrf]`, `#[HttpMethod]`, `#[Fetch]`, `#[Page]` or `#[Stateless]` silently dropped the guard; a class-level `#[Stateless]` did not reach an unmarked subclass. Where: `Dispatcher::assertGuardAttributesKept()` (from `enforceActionConstraints()`), `StatelessAction::applies()`. Decision: a redeclaration missing a guard attribute of the parent or trait declaration throws a `LogicException` naming method and attribute (fail fast, a 500 — the mistake is in the code); an unchanged inherited or trait method passes; the class-level `#[Stateless]` walks the parent classes like `#[UrlLanguage]`. [ADR-006](../02-decisions/adr-006-action-constraints.md) amendment 2026-12-12. A scan of the 414 bundled actions found no redeclaration that drops one. Verified: `tests/stateless-action.php` (L) L4–L9 — written, not run yet.
- **ROUTE-DECODE-001** — resolved 2026-12-12 (external review [EXT-KERNEL-02](../03-development/external-review/findings/03-kernel-request-response.md), owner decision) → [`routing.md`](routing.md) ROUTE-DECODE-001. In short: the request target is split before decoding and without Host, a segment decoding to `/`, `\` or a control character is a 404, the base path goes only as whole segments, and `getRawRequestUri()` returns the target still encoded. `Request::requestOrigin()` is gone — the only `HTTP_HOST` read left is `Request::getHost()` (compares only, SEC-005).
- **SEC-002** (open): don't assume the error handler hides internals in production — `ExceptionHandler` gates trace output on `ini_get('display_errors')`, NOT the framework `DEBUG` flag; a prod server with `display_errors=On` leaks full filesystem paths + stack traces. The uncaught-error handler added 2026-09-22 (`ExceptionHandler::handleUncaught()`, BOOT-ERR-001) follows the same gate — with `display_errors` off it answers a generic 500 without message or trace; `Bootstrap` sets `display_errors` from `DEBUG`, so the gap is the boot phase before that line.
- **SEC-003** — resolved 2026-07-17. `SessionManager::startSession()` now sets explicit cookie params before `session_start()`: `HttpOnly`, `SameSite=Lax` (CSRF defense-in-depth — PHP's ini default for samesite is EMPTY), `Secure` when the request is HTTPS (same detection as `Request::isHttps()`, which reads only PHP's `HTTPS` marker — a TLS-terminating proxy MUST make the server set `HTTPS=on`, same as API-012; otherwise the session cookie goes out without `Secure`, see [`release-structure.md`](../01-handbook/release-structure.md) «Requirements»), plus `session.use_strict_mode=1` (rejects uninitialized ids — session fixation). Hardcoded sensible defaults, deliberately NO config keys (no settings on stock); found in a client project's contact-form best-practice review.
- **SEC-004** — resolved 2026-11-01. `LoginController::handlePost()` runs through `LoginThrottle` (over `FileThrottle`, `var/lib/throttle/login`): 5 failures per username+IP and 30 per IP in 15 minutes; over a limit the neutral «Zu viele Fehlversuche, bitte in 15 Minuten erneut versuchen.» and no `password_verify`. The attempt is reserved BEFORE the check and handed back on success (`FileThrottle::release()`, new), so parallel guesses cannot slip past the limit; success clears username+IP (`forget()`), a password reset also the IP counter. Verified: `tests/backend-password-reset.php`. Don't assume: the window is fixed, so a run across its boundary gets up to twice the limit; behind a reverse proxy all clients share one REMOTE_ADDR and the 30 per IP count for everyone; with unwritable counters (a dangling `var/lib`) the login is NOT limited and logs so — fails open on purpose, a broken disk must not lock the operator out of the backend. Counter files of past windows stay until `var/lib` is wiped (a `FileThrottle` property, one tiny file per address and window).
- **SEC-007** — resolved 2026-11-01. `CsrfService::validate()` passed an empty token for a session that held none, because `hash_equals('', '')` is true; it now refuses `''` itself, for every caller. No legitimate submit changes: every form comes from `html()`, which issues the token first, and `AccessGuard` already refused an empty header or field. The in-action callers (`PublicFormHandler`, member login, profile and register, `SetupController`) were the ones exposed. Verified: `tests/csrf-service.php`.
- **SEC-005** — resolved 2026-08-07. Generated absolute URLs used to come from `$_SERVER['HTTP_HOST']`, a client-supplied header, with no trusted-host concept in the framework. Two reachable consequences: a magic-link mail built under a forged Host carried an attacker-owned link (genuine mail, real installation → token exfiltration), and `buildSeoLinks()` rendered canonical/hreflang from the same source into pages the `PageCache` keys **by path only** — so a single forged request poisoned what every later visitor was served. Now one seam: `canonicalBaseUrl` (bootstrap config then, `systemConfig` since SEC-006) → `Request::getBaseUrl()`, used by the member mail links and the SEO set; the dead `url_origin()` preBoot helper (which additionally trusted `HTTP_X_FORWARDED_HOST`) is gone. Two `HTTP_HOST` reads remain, neither builds a URL that leaves the request: `Request::requestOrigin()`, which routing uses deliberately — whichever host answered is the one whose paths must resolve — and `Request::getHost()`, which only compares (the statistic's internal-referer test, `ApiKeyGuard`'s origin check, ADR-057). *Since 2026-12-12 routing no longer reads Host and `requestOrigin()` is gone (ROUTE-DECODE-001): `getHost()` is the only read left.*
- **SEC-006** — resolved 2026-08-07 by ADR-030. There is no header fallback left: `canonicalBaseUrl` lives in `config/client/systemConfig.inc.php` (seed-once, per installation), `Bootstrap` publishes it as `CANONICAL_BASE_URL`, and `Request::getBaseUrl()` **throws** when it is empty rather than guessing. Loading tolerates the empty value on purpose — a fatal at boot would take the backend down, i.e. the surface an operator needs to fix it — so the failure lands at the point of use: a cron aborts instead of mailing links that point nowhere, and the backend shell shows a persistent Störer until the value is set. Each installation must fill it in once (`https://example.ch`); it is deliberately not in `composer.json`, which is committed and could therefore not differ between staging and production.
  **Amended 2026-09-22 (BOOT-SETUP-001, [`bootstrap.md`](bootstrap.md)):** «the backend shell shows a Störer» did not hold — `AbstractBaseController::html()` built the SEO set eagerly for every page, so the backend and the first-run setup died on the throw. The SEO set is now built on first read (`SeoLinks`); only pages that print a canonical (the frontend head) need the origin. The protection is unchanged: no Host fallback, no empty canonical — a frontend page without `canonicalBaseUrl` answers 500. The Störer appears only AFTER login (the setup page and `/login` show none); before that, the installer's closing line names the file and the key (`installer.md` INST-FRESH-001).

## pending

- **Capability POST — an HTML error answer for a page** (suggested by a client project 2026-12-05): an exception behind a capability page (e.g. a project's `/bestellung/<token>`) reaches the customer as the framework's JSON error — accepted in «capability POST» above, but a human sees JSON. An HTML error page for page-mode capability actions would be nicer. Low priority, not designed.
- **Capability POST — a real mail client's one-click** (built 2026-12-05): the harness proves the branch on PHP's built-in server; not yet seen: Gmail's / Outlook's RFC 8058 POST against a deployed installation (no `Set-Cookie`, 303, the suppression row), and a scanner following `List-Unsubscribe` (GET → 303, no cookie) in the access log of a real host.
- **Stateless reads — the look on a real stack** (STATELESS-GET-001, built 2026-11-29): with the client project's widget marked, every widget GET (versions, list, detail, the enquiry form, an unknown key, a 404) answers without `Set-Cookie` and leaves no file in `var/lib/sessions`; `/versions` byte for byte as before; a fragment through `html()` renders. The project's harness fences «no answer carries `Set-Cookie`».
- **Error handler** (fixes SEC-002) — branch on the framework `DEBUG` flag; generic production page without paths/traces, also in the boot phase before `Bootstrap` sets `display_errors`.
- **Reject a mismatching `Host`** (optional hardening on top of SEC-005, deliberately not built) — 400/421 when `Host` differs from `canonicalBaseUrl`. Breaks apex-vs-www and staging setups, so it needs its own opt-in switch and a migration story. Not urgent.
- **Backend editor for `systemConfig`** — SUPER_USER-gated, so `canonicalBaseUrl` can be corrected without a deploy (ADR-030 leaves the file hand-maintained for now). Must clear APCu + page cache on write, like the debug/noindex toggles.
- **Enforcing the page CSP** — it only observes (SEC-HEAD-001); `/app` already runs under its own enforced CSP (`AppController::CSP`). The Google Fonts link in `partials/head/fonts` is gone (owner 2026-11-15, CSS-FRONTEND-FONTS-001) — the framework's pages now load nothing from a foreign origin; still needed: a look at a real installation's console, and a project's own templates read first.
- **Docroot/deny hardening, nginx part** — Apache is done (INST-DENY-001, [`installer.md`](installer.md)); equivalent nginx `location` deny snippets are only documentation-by-hand.
- **Stronger backend auth, still open** (owner decisions 2026-09-22; built so far: «Passwort vergessen» LOGIN-RESET-001 and optional TOTP BACKEND-2FA-001, see [`login.md`](login.md)): passwordless sign-in by magic link, the way «selectable per user», a 2FA *mandate* (global/role-level, the only part that could ever be a config key), Passkeys/WebAuthn, and asking the recovery e-mail at setup. The `module-member` link and TOTP services are reusable ([`member.md`](member.md), [ADR-029](../02-decisions/adr-029-member-session-and-framework-acl.md)).
- **SEC-FE-CSRF-META-001 — the frontend head renders no `csrf-token` meta** (reported by studio-vonaarburg.ch 2026-12-09 as FW-18). Checked in code: the backend and member heads render `<meta name="csrf-token">` (`partials/head/meta`), the frontend's does not — public forms carry their token as a hidden `csrf_token` input (`public-form.js`), so a project script on a frontend page that posts through the fetch contract (which reads the meta) has no token. Workaround in the project: its own head partial with the meta. Undecided — owner's call (the meta in the frontend head for non-stateless pages, or document the partial as the project's job).
