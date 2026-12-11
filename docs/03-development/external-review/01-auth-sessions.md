# Review pack 01 — Auth and sessions

**Status:** `[CURRENT]`
**Date:** 2026-12-11
**Area code:** `AUTH` — findings are numbered `EXT-AUTH-<nn>`.

Every way a browser becomes somebody: the backend password login with its throttle, the
session and its two clocks, optional backend TOTP, «angemeldet bleiben» (remembered devices),
«Passwort vergessen», the role gate in front of every action, and the member door
(passwordless magic link, registration, invitation, member TOTP, device keys, tenant choice).
Read the general frame first: [`README.md`](README.md).

**Out of scope** (own packs): the first-admin setup token (`SetupController`, `FirstAdminSetup`,
`Install::provisionAdmin()`) → pack 09; the API's app-user e-mail-code login, device channel and
bearer keys → pack 02; CSRF mechanics, routing and the dispatcher in general → pack 03; page
cache leaks → pack 06; DMS folder ACLs → pack 04. Follow a question into those files when it
leads there, but report it here only when the weakness is in sign-in, session or role.

---

## 1. Scope

Paths are repo-relative. Read these; everything else only when a question leads there.

**Kernel — identity, session, role gate**

| File | Role |
|---|---|
| `packages/kernel/shared/src/Services/AuthService.php` | `canLogin` / `passedSecondFactor` / `restoredFromDevice` / `login` / `logout`; `getCurrentUser` with stamp check and both clocks; `requiredRole`, `hasSufficientRole`, `canReach`; member-realm projection |
| `packages/kernel/core/src/Services/AccessGuard.php` | Pipeline gate: Fetch-POST CSRF, `#[Csrf]`, auth bridges, role check, redirect to `loginUrl` |
| `packages/kernel/core/src/Session/SessionManager.php` | Session start, cookie flags, strict mode, own save path, `regenerate()` |
| `packages/kernel/core/src/Config/AuthRole.php` | Role names and levels; `rolesSatisfy()` |
| `packages/kernel/core/src/Controller/ControllerHandler.php` | Resolves URL segments to the declared class/method names the role lookup uses |
| `packages/kernel/core/src/Http/Security/CsrfService.php` | Session-global token, entity tokens |
| `packages/kernel/core/src/Http/Request.php` | `resolveRequestMode()`, `getJsonBody()`, `getClientIp()`, `isLiveRequest()` |
| `packages/kernel/shared/src/Auth/AuthUser.php`, `CurrentUserService.php` (`Services/`) | The ACL identity, realms `backend` / `member`; realm check before an id is mapped to a `BackendUser` |
| `packages/kernel/shared/src/Auth/SessionPolicy.php`, `packages/kernel/core/src/Config/auth.default.inc.php` | Idle / absolute clock, remember-device settings |
| `packages/kernel/shared/src/Auth/LoginThrottle.php`, `packages/kernel/shared/src/Throttle/FileThrottle.php` | Password throttle (username+IP, IP), fixed windows, fail open |
| `packages/kernel/shared/src/Auth/Totp.php`, `TotpGuard.php`, `TotpVault.php` | RFC 6238, per-account lock and failure counter, AES-256-GCM secret at rest |
| `packages/kernel/shared/src/Auth/DeviceCookie.php`, `DeviceLabel.php`, `PasswordPolicy.php` | Cookie carrier for both doors; device label; password classification (only as far as it guards login/reset) |
| `packages/kernel/shared/src/Entities/BackendUser.php`, `Repositories/BackendUserRepository.php` | Account, `auth_epoch` (no setter), `totp_*`; lookup by username / recovery identifier |

**module-backend — the password door**

| File | Role |
|---|---|
| `packages/module-backend/src/Ui/Controllers/System/LoginController.php` | `loginAction` / `handlePost`, `codeAction`, `logoutAction`, `forgotAction`, `resetAction`, `completeLogin`, post-login redirect |
| `packages/module-backend/src/TwoFactor/BackendTwoFactor.php`, `TotpCheck.php` | Enrolment, judge-in-one-lock, replay refusal, admin reset, fail closed |
| `packages/module-backend/src/Remember/DeviceBridge.php`, `RememberedDevices.php`, `DeviceRedeem.php` | Device cookie → identity; redeem with rotation, 60 s grace, copy detection |
| `packages/module-backend/src/PasswordReset/PasswordRecovery.php`, `PasswordResetTokens.php` | Forgot form, token issue / peek / consume under lock |
| `packages/module-backend/src/Ui/Controllers/System/BackendUserController.php` | User create/edit, role grant limits (`mayGrant`, `isAboveActor`, `keepingASuperUser`), own 2FA on/off, admin 2FA reset |
| `packages/module-backend/src/App/Config/backendConfig.inc.php` | `moduleRole` ADMIN, lowered controllers/actions (GUEST, EDITOR), SUPER_USER actions, `authBridges`, `loginUrl` |

**module-member — the passwordless door**

| File | Role |
|---|---|
| `packages/module-member/src/App/Config/memberConfig.inc.php` | Routes and roles (`moduleRole` GUEST, profile CUSTOMER), hooks, limits |
| `packages/module-member/src/Services/MemberAuthBridge.php`, `MemberAuth.php`, `MemberSession.php` | Member session → `auth_user` projection; idle clock; one identity per browser |
| `packages/module-member/src/Services/LoginFlow.php`, `TokenService.php`, `PendingLogins.php`, `MemberThrottle.php` | Magic link: request, redeem, approve-for-other-device, poll, member TOTP step |
| `packages/module-member/src/Services/DeviceKeys.php`, `DeviceCookie.php` | Member device keys (rolling 90 days, no rotation of the secret) |
| `packages/module-member/src/Services/TotpSetup.php`, `TotpCodeCheck.php`, `MemberTotp.php` | Member TOTP on / off / operator reset |
| `packages/module-member/src/Services/RegistrationFlow.php`, `InvitationFlow.php`, `MemberAccounts.php`, `AccountDeletion.php` | Register → confirm → activate (roles granted), invitation redeem / join, deletion |
| `packages/module-member/src/Services/TenantChoice.php` | Usable references from `membershipHook`; `choose()` / `activeRef()` |
| `packages/module-member/src/Ui/Controllers/Main/LoginController.php`, `LogoutController.php`, `ProfileController.php`, `RegisterController.php`, `ConfirmController.php` | The member actions |
| `packages/module-member/src/Ui/AccountsControllerTrait.php`, `packages/module-backend/src/Ui/Controllers/Service/MemberAccountsController.php` | Operator side: activate, reject, member TOTP reset |

Harnesses that show the intended behaviour (read, do not run): `tests/backend-2fa.php`,
`tests/backend-password-reset.php`, `tests/backend-remember-device.php`, `tests/backend-access.php`,
`tests/member-2fa.php`, `tests/member-idle-clock.php`, `tests/state-changing-get.php`, `tests/form-post-csrf.php`.

---

## 2. Context to read first

**Topic docs** (single source of truth per area):

- `docs/topics/login.md` — «mental model», «role system», «flows» (all of them), «session storage», «second factor» incl. «every way to a backend identity», «session lifetime and remembered device», «rules», «known issues», «pending».
- `docs/topics/member.md` — «mental model», «flow», «rules», «known issues» (MEM-0xx, MEMBER-2FA-001), «pending».
- `docs/topics/security.md` — «mental model», «CSRF contract + public-form protection», «rules», «known issues» (SEC-003, SEC-004, SEC-007, SEC-GET-001, SEC-JSONPOST-001, SEC-SESSION-001), «pending».
- `docs/topics/backend.md` — «user management», AUTH-B002 / AUTH-B003 (role map by group, `moduleRole` as restrictive baseline).

**ADRs** (`docs/02-decisions/`):

- ADR-029 — member session and the framework ACL; second decision: the member session is projected into `auth_user` (realm `member`, role `customer`).
- ADR-037 / ADR-038 — one account, several references; the member module knows no reference, the project's `membershipHook` decides, the acting reference comes from the session (038 supersedes 037's data home).
- ADR-045 §1–§2 — role `editor` (50), and the menu follows the same role config as the gate.
- ADR-021 — SUPER_USER as governor (backup, jobs, import, 2FA reset).
- ADR-056 — the account's language travels with the member identity.
- ADR-030 — `canonicalBaseUrl`: every mailed link (reset, magic link) is built from it, never from `Host`.
- ADR-006 — action constraints `#[HttpMethod]`, `#[Fetch]`, `#[Csrf]` (opt-in).
- ADR-005 (AUTH-B002 row) — the access map is nested by group, keys are short class names.
- ADR-034 / ADR-035 — counters and sessions live under `var/lib` (disposable, shared across releases).

**Non-negotiable rules** (`CLAUDE.md` → «Key Rules»):

- CE-first: a project overrides config/controllers/templates under `override/`; framework code in `vendor/` is never edited.
- HTTP input only through `Request` (`DI::getRequest()`), never `$_SERVER` / `$_POST` / `$_GET` in a controller.
- Every action returns a typed `Response` through a helper, never a directly instantiated one.
- JavaScript is never an attack surface: authorization lives on the server; no secret in script-readable storage.
- Config = one semantically named place: login/session settings live in `config/client/auth.inc.php` via `SessionPolicy` / `LoginThrottle`.
- A role is lowered in module config (deviation only), never re-checked with `hasAtLeast()` inside a controller.

A behaviour that an ADR or topic rule decides deliberately is not a finding — unless you think the decision itself is unsafe; then say so as a separate "challenge" item.

---

## 3. Threat model

- **Anonymous web visitor:** guesses passwords, TOTP codes, reset / magic-link / device tokens; replays or races one-time tokens; forges `Host`; plants a session id; makes a signed-in user's browser send requests (cross-site, or same-site from a sibling subdomain).
- **Member (customer, level 15):** tries to reach backend routes or another member's account / reference; a stolen member cookie.
- **Backend editor / admin with limited rights:** tries to exceed his role (grant a higher role, touch an account above him, reset someone's 2FA, keep rights after a demotion); a stolen backend cookie or device cookie.
- **Compromised client script** on the same origin: must not obtain a session, device token or TOTP secret.
- **Must hold:** no identity without the required proof (password, + code where 2FA is on, or a redeemed device token issued after both); one-time tokens are single-use under concurrency; a password change, role change, 2FA switch-on or admin reset ends the user's other sessions and devices; the role gate and the menu agree; the two realms never mix ids or levels.

---

## 4. Questions

1. **Member identity in the ACL.** `AuthService::hasSufficientRole()` (`AuthService.php:38`) does not look at the realm, and `MemberAuthBridge::sync()` (`MemberAuthBridge.php:50-59`) projects `MemberAccount::getRoles()` unfiltered through `establishMemberIdentity()` (`AuthService.php:362`). Is there any path (activation, `MemberAccounts::activate()`, an `activationHook`, an invitation, an operator action, a hand-edited store) by which a member-realm identity carries a level ≥ EDITOR and so passes a backend route (`backendConfig` `moduleRole` ADMIN)? Related: every reader of the acting reference must go through `TenantChoice::activeRef()` (`TenantChoice.php:172`), which re-checks the session value against `membershipHook` — does any reader take `member.activeTenantRef` raw?
2. **Route → role lookup.** Can any URL spelling (casing, dashes, alias, language prefix, a group-level `'*'` entry, an action wildcard) make `AuthService::resolveRoleForCurrentController()` (`AuthService.php:61`) read a different config key than the method `ControllerHandler` (`ControllerHandler.php:62-103`) actually runs? Note that `memberConfig.inc.php:221` sets `moduleRole` GUEST (the backend uses ADMIN as the restrictive baseline): what does an unlisted controller or action in the member module, or in a project override of it, resolve to?
3. **Account creation without a token.** `BackendUserController::addAction()` → `edit()` (`BackendUserController.php:128-163`) validates the entity token only for an existing user and carries no `#[Fetch]` / `#[Csrf]`; `AccessGuard::enforce()` (`AccessGuard.php:52-60`) checks the session token only for Fetch-mode POSTs, and `Request::resolveRequestMode()` treats a missing or `navigate` `Sec-Fetch-Mode` as Page. Can a page-mode POST with a JSON-shaped body (`getJsonBody()` does not check the content type) create a user with any role the actor may grant? Compare SEC-JSONPOST-001 (security.md), which closed the same pattern in three other actions; check the other actions in scope for it too.
4. **Session id and token across identity changes.** `AuthService::login()` regenerates (`AuthService.php:324`), `logout()` (`:341`) only removes `auth_user`, and `CsrfService` keeps one token for the session's lifetime. Is the id regenerated on every change of identity (password login, code page, device restore, `renewSessionStamp()`, `MemberSession::start()` / `end()`, backend logout)? Does anything issued before a change (`csrf.token`, `access.origin`, `auth.totp_enrolment`, `member.*` keys, a pending marker) stay usable after it in a way that matters?
5. **Stamp and clocks.** `AuthService::sessionIsCurrent()` (`AuthService.php:198-212`) answers true when the user store throws. Which failures reach that branch, and can an old session (after a password change or demotion) keep backend access through it? `withinSessionClocks()` (`:223-242`) moves `seen_at` on every request, including the live listener's polls (`Request::isLiveRequest()`, which only `MemberAuth::create()` honours): does an open backend tab with a `data-fetch-live` region keep the 60-minute idle clock from running out?
6. **Second factor on every path.** Can any path reach `AuthService::login()` for a TOTP account without a code in this browser — `LoginController::handlePost()` (`:282-331`), `codeAction()` / `finishSecondFactor()` (`:63-97`), `DeviceBridge::restore()` (`DeviceBridge.php:70-139`)? In particular the pending marker `auth.second_factor_pending`: can a marker written by the device door (`device: true`, `DeviceBridge.php:124-135`) or by the password form be consumed by the other in a way that remembers a device or skips a check, and is `pendingUser()`'s re-read (`LoginController.php:104-121`) enough when a reset or an admin 2FA reset lands inside its 5 minutes?
7. **Remembered device.** In `RememberedDevices::redeem()` (`RememberedDevices.php:82-131`) a known selector with any non-current validator is `REUSED` → `DeviceBridge::endEverythingOf()` raises the user's stamp. Who can produce that outcome on purpose, how often, and at what cost to the owner? The bridge counts its attempts under the pseudo-username `"\x01device-token"` in the same `LoginThrottle` (`LoginThrottle.php:70-87`) as the password form: can device traffic or a crafted username shift the real login limits?
8. **Password reset.** Is `PasswordResetTokens::consume()` (`PasswordResetTokens.php:74-90`) single-use under concurrency, including against `issue()` (which drops the user's other rows) and `purge()` running beside it? `LoginController::handleResetPost()` (`:194-245`) judges the TOTP code before `consume()`; `LoginThrottle::forgive()` (`LoginThrottle.php:105-109`) then deletes the whole per-IP counter of the resetting address: can a user who controls his own recovery mailbox reset his password (3/h) to restart the IP counter and keep spraying passwords at other usernames?
9. **Member one-time tokens.** `TokenService::redeemToken()` (`TokenService.php:208-226`) is find → `setUsedAt()` → `flush()` without a lock — the pattern login.md's rules forbid for the backend reset token. Can two concurrent requests redeem one login link (`LoginFlow::redeem()` / `approve()`, `LoginFlow.php:290-318`, `391-433`) or one invitation (`InvitationFlow::redeem()` / `redeemAsJoin()`, `InvitationFlow.php:367-416`, `480-499`; the return value of `redeemToken()` is not checked there) and get two sessions, a session plus an approval, or two joins?
10. **Member session lifetime and a stolen member cookie.** Member sessions carry no stamp: `MemberAuth::current()` (`MemberAuth.php:52-68`) only checks that the account exists, and `MemberSession` has a sliding 2 h idle clock and no absolute one. Do sessions in OTHER browsers end after «Alle abmelden» (`ProfileController::deviceRemoveAllAction()` → `DeviceKeys::revokeAll()`), an operator TOTP reset, or a TOTP switch-on? Can a stolen member session switch TOTP on with a secret it generated itself (`TotpSetup::confirm()`, `TotpSetup.php:89-127`, no proof beyond that code) and thereby lock the owner out of the magic-link login — and is the owner told?

---

## 5. Known open issues — do not report again

Each is already recorded as a weakness or residual risk. Report only if you find it is worse
than written, and then say so.

| ID (topic doc) | Gist |
|---|---|
| LOGIN-SESSION-001 (login.md) | First deploy signs everyone out once; a fetch after the clock ran out gets the guard's redirect instead of a login prompt; a non-`files` session handler keeps the host's store; a bad `auth.inc.php` value stops every page; the collector runs on 1 request in 100 |
| LOGIN-REMEMBER-001 (login.md) | A remembered device skips the code by default (30 days); a copy used within 60 s of the owner passes as a second tab; a lost answer looks like a copy and ends all sessions; the cookie restores on a cross-site GET (Lax); the throttle fails open; backups hold the hashes; no device list yet |
| BACKEND-2FA-001 (login.md) | Anyone with the password can lock the owner out for 15 min; an abandoned login counts as a failure; a spent code counts as a failure; switching 2FA off ends no session; a stolen session works until a stamp-raising event; reset consumed then save fails; `totp.key` sits in `data/` and in backups; dead counters fail closed |
| LOGIN-RESET-001 (login.md) | Forgot-form timing differs for existing accounts; anyone knowing a username can use up its 3 mails/h; the login tells unknown usernames by timing (no `password_verify`); the token reaches access logs via the query string |
| Owner decisions open (login.md `## pending`) | Fetch after expiry → envelope?; device 30 days fixed vs rolling; a token copy ends all vs one device; device cookie path `/` vs `/backend`; recovery address not asked at setup |
| SEC-004 (security.md) | Fixed window lets up to 2× the limit through at the boundary; behind a reverse proxy all clients share one `REMOTE_ADDR`; unwritable counters → login not limited (on purpose); old counter files stay |
| Stronger backend auth (security.md `## pending`) | No 2FA mandate, no passkeys / WebAuthn, no magic link for the backend |
| MEMBER-2FA-001 (member.md) | Anyone with a valid link can lock the member out for 15 min; a spent code counts as a failure; a project's own `memberConfig` gets default issuer / limits |
| MEM-004 | A deleted device-key cookie leaves an entry that cannot be cleaned server-side (cap only) |
| MEM-007 (decision) | `ConfirmController` flips `registered → confirmed` on a GET; confirmation grants no access |
| MEM-008 | Device-key restore rewrites the whole `accounts.json` |
| MEM-009 | One identity per browser: a backend login ends the member session and its device key, and vice versa |
| MEM-011 | Login mail limits are silent; behind a reverse proxy all members share the per-IP counter |
| MEM-013 | A new session (incl. device-key resume) forgets the chosen reference and falls back to the first available |
| MEM-015 | The invitation redemption page shows the link holder whether the address has an account |
| MEM-016 | A paused person can still sign in; no operator block on the account exists |
| MEM-018 | `isRequestingBrowser()` proves only one direction; the confirmation page keeps both choices |
| member.md `## pending` | `HTTP_USER_AGENT`, `REMOTE_ADDR`, `HTTPS` still read from `$_SERVER` in `LoginFlow`, `DeviceKeys`, `MemberLog`, `RegistrationFlow`, `DeviceCookie` (not via `Request`); `canonicalBaseUrl` must be set per installation |

---

## Already fixed — known, skip

All of these were found by our own security verification and fixed on 2026-12-11 (commits `eaa362b3`, `46a7513b`). You may still check that a fix is complete (a gap in the fix itself is a finding), but do **not** report the original finding again. Where a question in section 4 describes one of these, treat the question as answered and look for what the fix missed.

| # | Fixed |
|---|---|
| 1 | Eleven add actions (incl. `BackendUserController::addAction()`, question 3) now carry `#[Csrf]`, with a source scan — SEC-JSONPOST-001 (amended), [`security.md`](../../topics/security.md). |
| 2 | Member one-time tokens are redeemed under an exclusive lock (question 9) — MEM-TOKEN-RACE-001, [`member.md`](../../topics/member.md). |
| 3 | The backend idle clock no longer counts live polls (`withinSessionClocks()` leaves `seen_at` alone, question 5) — FETCH-LIVE-001, [`fetch.md`](../../topics/fetch.md). |
| 4 | Open redirect via `/\host` in `LoginFlow::landingUrl()` and the member tenant switcher `back` (now checked after CSRF, through `LocalPath`) — SEC-REDIRECT-001 / MEM-REDIRECT-001, [`security.md`](../../topics/security.md), [`member.md`](../../topics/member.md). |

---

## 6. Output format

Write `docs/03-development/external-review/findings/01-auth-sessions.md`, and nothing else:

```markdown
# Findings — 01 auth-sessions

Reviewer: <agent / model>, date: <YYYY-MM-DD>, commit: <short hash reviewed>

## Findings

### EXT-AUTH-01 — <one-line title>
- **Severity:** critical | high | medium | low | info
- **Location:** `path/to/File.php:123` (more lines if needed)
- **What is wrong:** …
- **Attack / failure scenario:** concrete inputs → wrong result (who does what, what happens)
- **Suggested fix:** …
- **Confidence:** certain | likely | unsure

### EXT-AUTH-02 — …

## Challenges to decisions

A behaviour an ADR or topic rule decides on purpose is not a finding. If you think the
decision itself is unsafe, list it here: the ADR / rule, why you think it is unsafe, the
scenario, what you would decide instead.

## Checked and fine

A short list of what you checked and found sound (one line each), so we know what was
covered — including the pack's questions that turned out fine.
```

Severity as in [`README.md`](README.md): critical = anonymous attacker gets another account or
all data; high = a signed-in user exceeds his role, or secret / personal data leaks; medium =
needs an unusual precondition or a second weakness; low = defence in depth missing; info =
observation. Answer every question of section 4, either as a finding or under «Checked and fine».
