# access-log

2026-12-15

## entry

1. `packages/kernel/shared/src/Auth/AccessLog.php` — the one way into the log: `write()`; the screen reads `recent()`
2. `packages/module-backend/src/Ui/System/AccessLogListing.php` — the screen's columns, filters and the German words for events and details
3. `packages/kernel/shared/src/Alert/ErrorAlarm.php` — the mail for an error 500 (its sister for the sign-in doors: `AccessAlarm.php`)

## file map

SOURCE=/packages/kernel/shared/src/Auth/AccessLog.php
SOURCE=/packages/kernel/shared/src/Auth/AccessNameResolver.php
SOURCE=/packages/kernel/shared/src/Alert/AccessAlarm.php
SOURCE=/packages/kernel/shared/src/Alert/ErrorAlarm.php
SOURCE=/packages/kernel/shared/res/view/templates/emails/accessAlarm.tpl.php
SOURCE=/packages/kernel/shared/res/view/templates/emails/errorAlarm.tpl.php
SOURCE=/packages/kernel/shared/src/Config/emailConfig.inc.php
SOURCE=/packages/kernel/core/src/Http/AfterResponse.php
SOURCE=/packages/kernel/core/src/Exception/ExceptionHandler.php
SOURCE=/packages/kernel/shared/src/Services/AuthService.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/AccessLogController.php
SOURCE=/packages/module-backend/src/Ui/System/AccessLogListing.php
SOURCE=/packages/module-backend/src/Ui/System/AccessLogNames.php
SOURCE=/packages/module-backend/res/view/templates/System/AccessLogController/listAction.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/AccessLogController/list.hc2.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/AccessLogController/list.help.tpl.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/LoginController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/BackendUserController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/SetupController.php
SOURCE=/packages/module-backend/src/Remember/DeviceBridge.php
SOURCE=/packages/module-backend/src/PasswordReset/PasswordRecovery.php
SOURCE=/packages/module-backend/src/TwoFactor/BackendTwoFactor.php
SOURCE=/packages/module-member/src/Services/MemberLog.php
SOURCE=/packages/module-member/src/Services/MemberAccessNames.php
SOURCE=/packages/module-member/src/Services/LoginFlow.php
SOURCE=/packages/module-member/src/Services/MemberAuth.php
SOURCE=/packages/module-api/src/Services/ApiAppLogin.php
SOURCE=/packages/module-api/src/Services/ApiAppUsers.php
SOURCE=/packages/module-api/src/Services/ApiAccessNames.php
SOURCE=/packages/module-api/src/Ui/Controllers/Main/GatewayController.php
SOURCE=/packages/kernel/core/data/framework/routing/navigation.d/kernel.json
SOURCE=/tests/access-log.php
RUNTIME=/logs/access-2026-12.jsonl
RUNTIME=/logs/access-refused-2026-12.jsonl

## mental model

Three questions, three places (owner 2026-12-15): REQUESTS are counted by the statistic ([`stats.md`](stats.md)),
SIGN-INS are logged here, ERRORS are reported by mail. The log holds every door where a person signs in —
backend, member, app — and every change to who may sign in. It is bookkeeping, never a gate: it decides
nothing, throws nothing, and a full disk costs a line, not a sign-in.

- **Two monthly files.** `logs/access-YYYY-MM.jsonl` holds what happened, `logs/access-refused-YYYY-MM.jsonl`
  what was refused. An attack must not bury the real sign-ins, nor use up the screen's read budget.
- **A line:** `at`, `event`, `realm` (`backend` | `member` | `app`), `user` (id or null), `name` (the backend
  user name at that moment; null for the other realms), `actor` (backend user id when somebody else did it),
  `detail` (a short technical key), `ip`, `device` («Chrome auf Windows», not the raw user agent).
- **Names are asked when the list is read.** Member and app lines hold the id only. The module declares who
  knows the name: `accessLogNames` (realm → class implementing `AccessNameResolver`) in its module config, or in
  the additive file `App/Config/accessLogNamesConfig.inc.php`. Account gone → «Mitglied 17 (gelöscht)»; nobody to
  ask → «Mitglied 17», because «gelöscht» would then be a guess.
- **Bounds of the refused file.** A refusal where a password or code was JUDGED is never dropped per address: the
  doors' own limits bound it, and dropping it would let junk hide the real guess. `throttled` / `locked` (nothing
  was judged): one line per address (IPv6: /64), door and hour. On top 500 refused lines per realm and hour, then
  ONE line `log.capped`. Counters in `var/lib/throttle/accesslog`; no counter → the line is written.
- **Expiry without a job.** The write that starts a new monthly file deletes the months past 365 days, of both
  kinds, by the month in the file's name.
- **The alarm mails are after the answer** (`AfterResponse`) and go to whoever is named under Service › E-Mail.

## events

| Event | Written in | Detail |
|---|---|---|
| backend `login` | `AuthService::login()` — every backend door passes it, a project's own too | `password` / `code` / `device` |
| backend `logout` | `AuthService::logout()`, only when a backend identity was there | |
| backend `login.refused` | `LoginController::handlePost()` | `password` / `unknown-user` / `throttled` |
| backend `login.pending` | `LoginController`, `DeviceBridge`: password or device right, code outstanding | `password` / `device` |
| backend `code.refused` | `BackendTwoFactor::spend()` — login, reset form, switching off | `wrong` / `locked` / `unavailable` |
| backend `password.refused` | `BackendUserController`: wrong password when switching 2FA on | |
| backend `device.refused` / `device.reused` | `DeviceBridge`: the cookie fits no device / a replaced token came again | |
| backend `password.requested` / `password.changed` | `PasswordRecovery::request()`, only when a link went out / after the save | changed: `link` / `form` |
| backend `totp.on` / `totp.off` / `totp.reset` | `BackendTwoFactor` (its `error_log` lines stay) | |
| backend `user.created` / `user.roles` / `user.email` / `user.deleted` | `BackendUserController` after the save; first admin: `SetupController` | roles; `old → new`; `setup` |
| member `login` / `logout` / `logout.all` / `totp.on` / `totp.off` / `device.remove` | forwarded by `MemberLog::write()`; resuming through a remembered device is a `login` too (`MemberAuth::resume()`) | as there; `remembered` |
| member `code.refused` | `LoginFlow::confirmTotp()` | `wrong` / `locked` / `unavailable` |
| member `login.refused` | `LoginFlow::request()`: this origin is over its mail limit | `throttled` |
| app `login` / `login.refused` | `ApiAppLogin::verify()` | `code` / `throttled` |
| app `user.created` / `user.off` / `user.on` | `ApiAppUsers` | |
| any `log.capped` | `AccessLog`: further refusals of this hour are not written | |

The wrong code that closes the door answers «locked» to the person; in the log it is `wrong`, because it was judged.

**Not recorded, on purpose:** page views (who looked at what would be surveillance of staff), a session that runs
out by the clock, a dead or twice-clicked member link. The machine API has no sign-in; its requests stay in
`logs/api.log` ([`api.md`](api.md)).

## screen

Service › Protokolle › Anmeldeprotokoll (owner 2026-12-19: beside the other logs, not under Stammdaten — that is data one
maintains; an installation from before keeps its entry where it is until someone moves it in Webseiten › Navigation),
`/backend/system/access-log/list`, read only, module role ADMIN. A standard list
([`listing.md`](listing.md)), action cell empty, toolbar with the filters «Ergebnis» and «Bereich». Two named exceptions:

- **Search and paging work over files**, not in a database: over what `AccessLog::recent()` returns, at most the last
  4 MB per kind (for a normal installation the whole year). When older lines are missing, the line under the title says so.
- **The order is fixed, newest first.** No title sorts (`partials/listHead` with `sortable` false); `sort` and `dir` in the
  address change nothing.

## alarm mails

| Entry (Service › E-Mail) | When | Says | At most |
|---|---|---|---|
| `accessAlarm` | 20 refused attempts in one realm within a clock hour, counted BEFORE the log's bounds | how many, which door, where to look | one per realm in 6 hours |
| `accessAlarm` | `device.reused` | that the user's sessions and remembered devices were ended | once per device |
| `errorAlarm` | an uncaught error, a fatal, an error the API gateway caught (all answer 500) | class, file and line, path, time | one per file and line in 6 hours, 10 an hour in all |

Both entries ship without a recipient: nobody named = nobody told. No mail holds an address, a name, an error message or
a query string; in the path, a part that looks like a token or a mail address is replaced by «…». A counter that cannot be
written = no mail. `errorAlarm` is silent with DEBUG on.

**What `errorAlarm` cannot tell:** an error before DI and config exist (a missing config after a deploy), usually an
exhausted memory limit, CLI and jobs (their runs stand under Service › Jobs). The PHP error log stays the full record.
**What `accessAlarm` cannot tell:** an attack spread thin (19 attempts in each hour), and 19 + 19 on both sides of a full hour.

Not `AlertService` ([`alert.md`](alert.md)): that one reports the start and the end of an outage; an attack or a single
error has no end to report.

## privacy paragraph for projects

The log holds personal data (IP address, device, time, the backend user's name). A project puts this into its privacy text,
in its own words and checked by whoever is responsible for that text:

> Bei jeder Anmeldung und jedem abgewiesenen Anmeldeversuch speichern wir Zeitpunkt, IP-Adresse, Art des Geräts und, falls
> bekannt, das betroffene Konto. Das dient der Sicherheit der Konten. Diese Angaben werden nach 12 Monaten gelöscht. In
> Datensicherungen bleiben sie erhalten, bis die jeweilige Sicherung gelöscht wird.

The last sentence belongs there: a full backup takes `logs/` along, so a line lives as long as the backup that holds it
([`backup.md`](backup.md)).

## rules

- When a new sign-in door is built, or a new way to change who may sign in → MUST call `AccessLog::write()` at the one place every way passes, after the save succeeded; MUST NOT put it into a controller when a service below is passed by all
- When writing a line → MUST NOT pass a password, code, token, cookie, e-mail address or anything the visitor typed; an unknown user name is `detail` `unknown-user` with `user` and `name` null (people type the password into the wrong field)
- When a member or app line is written → MUST pass the id only, never a name; the name is asked on reading, so a deleted account leaves no name behind
- When a new `event` or `detail` is introduced → MUST add its German word to `AccessLogListing` and a row to «events»; a refusal MUST be listed in `AccessLog::REFUSED`, else it lands among the sign-ins and raises no alarm
- When a refusal judged a password or code → MUST NOT use `throttled` / `locked` as its detail: these two are bounded per address
- When the record is widened (a field, a longer retention) → MUST change the privacy paragraph and tell the projects; the retention sentence on the screen says 12 months
- When something is to happen after the answer → MUST use `AfterResponse::run()`; MUST NOT assume the visitor is free on every host: without PHP-FPM or LiteSpeed the connection stays open until the job is done
- When code catches an error itself and answers 500 → MUST call `ErrorAlarm::raise($e)`, because the kernel's handler never sees it
- When a project has its own `emailConfig` → MUST copy the entries `accessAlarm` and `errorAlarm`, else nobody can be named and no mail goes out

## known issues

- ACCESS-LOG-PROXY-001: don't assume the address is the visitor's behind a reverse proxy — it is the connection's (`Request::getClientIp()`, no header), the same as for the throttles.
- ACCESS-LOG-TOTP-001: don't assume every wrong 2FA code is here — a wrong code while SETTING UP 2FA (backend and member) and a member's wrong code when switching it off in the profile write no line; the person is signed in already.
- ACCESS-LOG-RETENTION-001: don't assume an idle installation sweeps — files past the year are deleted by the first event of a new month; an installation where nobody signs in keeps its old files until somebody does.

## pending

- **To see on the real host:** name a recipient for both entries, provoke one error 500 and one mail each; check that the page is not held up by the mail (PHP-FPM / LiteSpeed).

## see also

- [`login.md`](login.md) — the backend's doors, the throttle, the remembered device and the second factor whose events stand here
- [`member.md`](member.md) — `MemberLog`, the account history the six member events are forwarded from
- [`api.md`](api.md) — the app sign-in and the gateway that catches its own errors
- [`mail.md`](mail.md) — `recipientsOnly`, the kind of entry both alarm mails use
- [`alert.md`](alert.md) — outage alerting with start and end, the other kind of operator mail
- [`bootstrap.md`](bootstrap.md) — «uncaught errors», where `errorAlarm` is raised
- [`listing.md`](listing.md) — the standard list this screen is an exception to in two points
- [`../03-development/access-log-bauplan.md`](../03-development/access-log-bauplan.md) — the plan and its review
