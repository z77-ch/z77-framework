# access-log-bauplan.md — sign-in log for every door, alarm mail for failures

**Status (2026-12-15):** BUILT 2026-12-15, released as 2.5.0, 22 harnesses green. The plan was reviewed by a
second agent (verdict «build with changes»); the findings were checked against the code and worked in, see section 6. Owner order 2026-12-15: no board, build it, for
members, backend users and anything else that signs in. Division of labour in his words:
requests are counted by the statistic, sign-ins are logged, errors are reported by mail.
The single source of truth is now [`docs/topics/access-log.md`](../topics/access-log.md); where the two differ, it is right.

## 1. Today

| Door | Recorded today |
|---|---|
| Backend (`LoginController`, `DeviceBridge`, `AuthService::login()`) | nothing about a sign-in; `LoginThrottle` counts failures for 15 minutes; 2FA on/off/reset are lines in the PHP error log |
| Member (`LoginFlow`, `MemberAuth::resume()`) | `MemberLog`: login, logout, 2FA, device, account changes; 365 days; file only; no failures; resuming through a remembered device is not recorded |
| App (`ApiAppLogin::verify()`) | `lastLoginAt` and the device rows; failures not at all |
| Machine API (tenant key) | every request in `logs/api.log` — no sign-in exists, stays as it is |
| Uncaught errors (500) | PHP error log; nobody is told |

These three are all sign-in doors of the framework.

## 2. Part A — the log

### A1 `Z77\Shared\Auth\AccessLog` (kernel), shape and rules of `FormLog` / `MemberLog`

- Bookkeeping, never a gate. **Nothing throws**; a full disk costs a line, never a sign-in.
- JSON lines, appended with `LOCK_EX`, monthly files, expiry = file deletion.
  **Two files:** `logs/access-YYYY-MM.jsonl` (what happened) and
  `logs/access-refused-YYYY-MM.jsonl` (what was refused). An attack must not bury the real
  sign-ins or use up the read budget of the screen.
- Line: `at`, `event`, `realm` (`backend` | `member` | `app`), `user` (id or null), `name`
  (backend username at that moment, else null), `actor` (backend user id when someone else did
  it, else null), `detail` (short technical key), `ip`, `device` (`DeviceLabel::fromUserAgent()`,
  not the raw user agent).
- IP and user agent come from `Request`, never from a superglobal; without a request → null.
- **Never in a line:** password, code, token, cookie, e-mail address, and **the text typed as
  user name when no such user exists** (people type the password into the wrong field): such a
  line has `user` null, `detail` `unknown-user`.
- Member and app lines carry the id only, no name (rule of `MemberLog`): after the account is
  deleted the line no longer says who it was.
- **What is bounded (review 1).** A refused line where a password or code was really JUDGED is not
  bounded per address: the doors' own limits bound it (`LoginThrottle`, `TotpGuard`, the app's 20
  verifies per hour), and dropping it would let twenty junk attempts hide the real guesses. A
  `throttled` / `locked` line: one per address (IPv6: /64), door and hour. On top a cap per REALM
  of 500 refused lines per hour, so noise at a public door cannot blind the backend's lines; when
  it is reached, ONE line `log.capped` says so. Counters in `var/lib/throttle/accesslog`; a counter
  that cannot be written → the line is written. Successful events are never limited.
- `recent()` reads the tail of the monthly files up to 4 MB per file kind (about 17 000 lines, for a
  normal installation the whole year).
- **Expiry without a job (review 3):** the write that starts a new monthly file deletes the months
  past `RETENTION_DAYS = 365`. An installation with its own `backendConfig` would have no job, and a
  switched-off job would break the promise.

### A2 Events and the one place that writes each

| Event | Written in | detail |
|---|---|---|
| `login` (backend) | `AuthService::login()` — every backend door passes it, a project's own too | `password` / `code` / `device` |
| `logout` (backend) | `AuthService::logout()`, only when a backend identity was there | |
| `login.refused` | `LoginController::handlePost()` | `password` / `unknown-user` / `throttled` |
| `code.refused` (backend) | `BackendTwoFactor::spend()` — covers login, reset form, switching off | `wrong` / `locked` / `unavailable` |
| `login.pending` | `LoginController::handlePost()`: password right, code outstanding; `DeviceBridge` likewise | `password` / `device` |
| `password.refused` | `BackendUserController::twoFactorEnableAction()` wrong password | |
| `device.reused` | `DeviceBridge::endEverythingOf()`, before the user lookup | |
| `device.refused` | `DeviceBridge::restore()`: the cookie fits no device | |
| `password.requested` | `PasswordRecovery::request()`, only when a link went out | |
| `password.changed` | `LoginController::handleResetPost()` after the flush; `BackendUserController` only after `keepingASuperUser()` returned true | `link` / `form` |
| `user.email` | `BackendUserController` save: the recovery address changed (a takeover path); without the address | |
| `totp.on` / `totp.off` / `totp.reset` | `BackendTwoFactor` (the existing `error_log` lines stay, three harness checks read them) | |
| `user.created` / `user.roles` / `user.deleted` | `BackendUserController`; first admin: `SetupController` | roles: `old → new` |
| member `login`, `logout`, `logout.all`, `totp.on`, `totp.off`, `device.remove` | `MemberLog::write()` forwards these six, one place; the actor (`operator`) becomes the id of the signed-in backend user | as there |
| member `login` via remembered device | `MemberAuth::resume()` through `MemberLog` (new) | `remembered` |
| member `code.refused` | `LoginFlow::confirmTotp()` | `wrong` / `locked` / `unavailable` |
| member `login.refused` | `LoginFlow::request()`, origin over its limit | `throttled` |
| app `login` | `ApiAppLogin::verify()` beside `recordLogin()` | `code` |
| app `login.refused` | `ApiAppLogin::verify()` | `code` / `throttled` |
| app `user.created` / `user.off` / `user.on` | `ApiAppUsers::create()` / `switchOff()` / `reactivate()` | |

Not recorded, on purpose: every page view (statistic counts requests; who looked at what would
be surveillance of staff), a session that runs out by the clock (nobody does anything, it is
noticed only at the next request), a dead or twice-clicked member link (daily noise).

`MemberLog` stays the member's account history; the six forwarded events stand in both files,
deliberately: two purposes (what happened to this account / who signs in here). `MemberLog` reads the
IP through `Request` from now on, like everything else.

### A3 Screen «Anmeldeprotokoll»

- `module-backend`, `System/AccessLogController::listAction`, read only, role `ADMIN`.
- Navigation: kernel seed, key `access-log`, parent `stammdaten-system`, behind «Benutzer».
- Standard list as in `backend-screen.md` and `listing.md` (pattern: `ChangeLogListing` and its
  templates), not the older table of the form log. Columns: Zeitpunkt, Ereignis, Benutzer,
  Bereich, IP-Adresse, Gerät, Detail. Newest first.
- Toolbar filters, not tabs (backend-screen.md rule 6: the columns do not change): «Ergebnis» (Alle /
  Erfolgreich / Abgewiesen) and «Bereich» (Alle / Backend / Mitglieder / App).
- The list reads files, not a table: column search and paging work over what `recent()` returns, the
  order is fixed newest first. When the 4 MB cut something off, the screen says so. A named
  exception in the topic doc.
- Names: live for member and app through a resolver the module declares in its own config
  (`accessLogNames` → realm → class implementing `Z77\Shared\Auth\AccessNameResolver`): the
  question the log answers is WHO, and a bare member id answers nothing. No resolver or account
  gone → «Mitglied 17 (gelöscht)». `module-backend` knows neither module. Asked once per id shown.
- Every value through `e()`. Help text as for every list; the toolbar line says only count and
  retention.

## 3. Part B — mails

Both use the `recipientsOnly` pattern of `backendCodeLock` (Service › E-Mail). No recipient =
nobody is told.

- **B1 `accessAlarm`:** (a) 20 refused attempts within an hour in one realm, counted in a counter of its own
  BEFORE any bound of the log: at most one mail per realm in 6 hours; (b) `device.reused`: at once. Text:
  how many, which door, where to look. No addresses, no names. Sent after the response where the host can
  (`deferToShutdown()` of `ApiAppLogin`, moved to a shared helper).
- **B2 `errorAlarm`:** an uncaught error or fatal (`ExceptionHandler::handleUncaught()` /
  `handleShutdown()`) and the 500 of the API gateway, which catches its errors itself
  (`GatewayController`). Class, file and line, path without query string, time. **Not** the exception
  message (may hold data), only «Details im Fehlerlog». Same file and line: one mail per 6 hours; at most
  10 per hour in all. Never with `DEBUG` on (asked inside the hook, the constant may not exist yet). Own
  try/catch, a re-entry flag, no counter = no mail, after the answer.
  **What it cannot tell:** an error before DI and config exist (a missing config after a deploy), out of
  memory, CLI and jobs (those have their own run list under Service › Jobs). The error log stays the full
  record.
- Both use `FileThrottle`, not `AlertService` (that one reports the start and end of an outage). They are
  German mails with a template each, like the other notices of the backend.

A project with its own `emailConfig` must copy both entries — upgrade note in the changelog.

## 4. Documents

`docs/topics/access-log.md` (new, plus trigger map), `login.md`, `member.md`, `api.md`,
`mail.md`, `security.md`, `backend.md`, `navigation.md`, `CHANGELOG.md`, a privacy paragraph for
projects (it must say that backups keep `logs/` for as long as the backup lives).

## 5. Tests (proposal, the owner decides before any run)

New harness `access-log`: line shape, unknown user name never stored, two files, a judged guess never
dropped, caps, sweep,
no throw on a read-only directory, alarm threshold, error mail without message. Existing ones
touched: `backend-2fa`, `backend-password-reset`, `backend-remember-device`, `navigation-seeds`,
`uncaught-error-status`, member and app sign-in.

## 6. Review 2026-12-15 — what changed

1. The quota per address could hide real guesses → only `throttled` / `locked` lines are bounded.
2. The error mail: `handle()` only answers 404/400, so no hook there; the API gateway added; the blind
   spots are named.
3. The sweep job → expiry inside the log.
4. View tabs → toolbar filters; the search over a file window is a named exception.
5. Events added: address change, password right but no code, unknown device cookie, app users.
6. Alarm mail: one per 6 hours, no addresses.
7. Kept against the advice: the name resolver (without it the log does not say who).
