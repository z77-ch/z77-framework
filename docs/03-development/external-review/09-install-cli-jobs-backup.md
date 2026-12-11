# Review pack 09 — Install, CLI, jobs and backups

**Status:** `[CURRENT]`
**Date:** 2026-12-11
**Area code:** `OPS`

The area where one weakness exposes the whole installation at once: the first-admin setup,
what lies in or near the document root, the CLI binaries and the cron runner, the job queue,
backups and the restore, the deploy scripts, and where secrets are stored. All paths are
repo-relative.

---

## 1. Scope

**Installer and first-admin setup**

- `packages/kernel/core/src/Installer/Install.php` — Composer installer; `provisionAdmin()` (l. 2050), `provisionSetupToken()` (l. 2199), `seedDenyFiles()` + `DENY_DIRS` (l. 1980, l. 57), `writeFile()` (l. 2433), `seedCronEntry()`, `writeDebugFlag()`, the seed-once config writers.
- `packages/kernel/shared/src/Auth/FirstAdminSetup.php` — token path, read, discard, «pending» rule (one source for installer, setup, login).
- `packages/module-backend/src/Ui/Controllers/System/SetupController.php` — GUEST route `/backend/system/setup/setup`: gates, token compare, admin creation.
- `packages/module-backend/res/view/templates/System/SetupController/setupAction.tpl.php` — the setup form.
- `packages/module-backend/src/Ui/Controllers/System/LoginController.php` — only the setup hint while setup is pending.
- `packages/kernel/shared/src/Validators/BackendUserValidator.php` — validation of the first account.
- `packages/module-backend/src/App/Config/backendConfig.inc.php` — the backend ACL: `SetupController` GUEST, `service` group SUPER_USER, `SystemController` (debug toggle) ADMIN, backup jobs `runAs`.

**Document root and web-reachable folders**

- `packages/kernel/core/public/index.php` — front-controller trampoline; derives `ABS_BASE_PATH` from `DOCUMENT_ROOT`.
- `packages/kernel/core/public/.htaccess` — rewrite rules seeded into `public/`.
- `packages/kernel/core/res/htaccess-deny` and `.releases/htaccess-deny` — the deny-all twins.
- `skeleton/composer.json` — `htmlRoot`, `directories` (which folders a project gets and where).
- `packages/kernel/core/src/Session/SessionManager.php` — session dir `var/lib/sessions` (0700 + deny file).
- `packages/kernel/shared/src/Stats/StatsRecorder.php` — runtime deny file for `logs/`.
- `packages/kernel/core/src/Libraries/Cache/PageCache.php` — page-cache directory creation.

**CLI entry points and cron**

- `packages/kernel/bin/z77-run` — the single cron runner (ADR-031).
- `packages/kernel/bin/z77-backup` — backup CLI (ADR-028).
- `packages/kernel/bin/z77-restore` — restore CLI (SQL dump into the configured database).
- `packages/kernel/core/cron/run.php` — template of the seeded `cron/run.php` starter.

**Job queue**

- `packages/kernel/shared/src/Jobs/JobRunner.php` — one pass: reclaim, schedules, claim, execute, prune, heartbeat.
- `packages/kernel/shared/src/Jobs/JobQueue.php`, `JobLock.php`, `JobSchedules.php`, `ScheduleExpression.php`, `JobContext.php`, `BackupJob.php`.
- `packages/kernel/shared/src/Entities/JobRun.php`, `JobSchedule.php` — stored under `data/framework/jobs/`.
- `packages/module-backend/src/Ui/Controllers/Service/JobController.php` — backend: enqueue, schedule, retry, remove.

**Backup and restore**

- `packages/kernel/shared/src/Backup/BackupService.php` — run, excludes, backup root, retention, dump.
- `packages/kernel/shared/src/Backup/BackupHistory.php` — `FILE_PATTERN`, `resolvePath()` (the traversal guard).
- `packages/kernel/shared/src/Backup/ZipArchiver.php` — archive walk, link following, `.tmp`-then-rename.
- `packages/kernel/shared/src/Backup/RestoreService.php`, `MysqlRestorer.php`, `MysqlDumper.php`, `MysqlDefaultsFile.php` — dump and restore, credentials file.
- `packages/kernel/core/src/Config/backup.default.inc.php` — seed-once backup policy.
- `packages/module-backend/src/Ui/Controllers/Service/BackupController.php` — backend: run, download, delete (SUPER_USER).
- `packages/kernel/shared/src/Import/ImportStaging.php`, `packages/module-backend/src/Ui/Controllers/Service/ImportController.php` — the one backend path that takes data files into the store (SUPER_USER); read only as far as file names and paths go.

**Deploy scripts** — `.releases/deploy.php`, `switch.php`, `check.php`, `lib.php`, `vendor-deploy.php`, `RULES.md`, `target.example.json`, `sftp.example.json`. Do not look for a real `target.json` / `sftp.json`; only the examples belong to the review.

**Config and secrets**

- `packages/kernel/core/src/Config/mail.default.inc.php`, `database.default.inc.php`, `systemConfig.default.inc.php`, `auth.default.inc.php` — seed-once templates of `config/client/*` (SMTP and DB credentials live there).
- `packages/kernel/shared/src/Libraries/ConfigLocator.php` — `config/vendor` → `config/client` → `config/` resolution (ADR-036).
- `packages/kernel/shared/src/Auth/TotpVault.php` — TOTP key files under `data/framework/{auth,member}/totp.key`.
- `packages/kibot/src/KeyStore.php`, `packages/kibot/src/Config.php` — the API key file (`paths.keyFile`).
- `packages/kernel/shared/src/GeoIp/GeoIpUpdateJob.php` — licence key in a download URL.
- `packages/module-backend/src/Ui/Controllers/Service/EmailSettingsController.php` — mail settings screen.
- `packages/module-backend/src/Ui/Controllers/System/SystemController.php` — `toggleDebugAction()` (l. 137).
- `packages/kernel/core/src/Exception/ExceptionHandler.php`, `packages/kernel/core/src/autoload/debug/php/Functions.php` (`setOwnExceptionHandler()`), `packages/kernel/core/src/Bootstrap.php` (DEBUG, `display_errors`).

## 2. Context to read first

> A behaviour that an ADR or topic rule decides deliberately is not a finding — unless you think the decision itself is unsafe; then say so as a separate "challenge" item.

Topic docs (single source of truth per area):

- `docs/topics/installer.md` — «admin provisioning», «deny .htaccess seed (INST-DENY-001)», «rules», «known issues».
- `docs/topics/security.md` — «install / setup model (agreed 2026-06-02)», «backups (2026-07-16)», «rules», «known issues» (SEC-001, SEC-002), «pending».
- `docs/topics/login.md` — LOGIN-SETUP-HINT-001; the session-directory paragraph (LOGIN-SESSION-001).
- `docs/topics/jobs.md` — «mental model», «flow», «rules», «known issues».
- `docs/topics/backup.md` — «mental model», «backend surface», «restore — CLI only, and asymmetric on purpose», «cron», «rules», «known issues».
- `docs/topics/bootstrap.md` — «DEBUG flag mechanism», «config layout (ADR-036 split)», «uncaught errors», «known issues» (BOOT-CONFIG-001).
- `docs/01-handbook/installer.md` — «First Login», «What the Installer Creates».
- `docs/01-handbook/release-structure.md` — «The layout», «How the `current` / `next` mechanism works», «Before you use this on another host», «What must NOT be done».
- `.releases/RULES.md` — the binding deploy rules (rules 1–10).

ADRs in `docs/02-decisions/`:

- ADR-021 — SUPER_USER is the governor; the first account gets that role.
- ADR-024 (narrowed by ADR-046) — `public/` is developer-owned, seed-once.
- ADR-028 — one Composer-bin binary per CLI task; **shell access = permission**; a token-gated URL trigger was rejected.
- ADR-030 — `systemConfig` is a seed-once file per installation, not in `composer.json`.
- ADR-031 — the job trigger stays CLI; `flock()` per job key; `CRON_JOB` is an identity, not a gate; the backend only enqueues.
- ADR-034 / ADR-035 — `var/` is disposable runtime state, excluded from backups as a whole; `var/cache` and `var/state` are release-local, `var/lib` shared.
- ADR-036 — `config/vendor` (generated, rides with the release) vs `config/client` (hand-maintained, shared).
- ADR-039 — `config/client/database.inc.php` is the one DB connection config (dump and restore use it).

Rules from `CLAUDE.md` that apply here:

- CE-first: a project overrides under `override/` and never edits `vendor/`.
- Config = one semantically named place per setting; a scope records only its deviation.
- HTTP input only through `Request`; every action returns a typed `Response` via a helper.
- JavaScript is never an attack surface: no secret the server trusts in script-readable storage.
- Deploy server: nothing above the project root named in `.releases/target.json` is listed, copied, written or deleted; uploads go into `releases/<name>` only, never over `current`, `next` or `shared/`.

Deliberate decisions (not findings unless challenged): no restore button in the backend (backup.md «restore»); the CLI binaries have no HTTP auth (ADR-028); the deny `.htaccess` files are an alarm, the correct document root is the primary defence (INST-DENY-001); three deleting jobs ship a schedule (JOBS-SCHED-001); archives above 500 MB show their server path instead of a link (BACKUP-DOWNLOAD-LIMIT-001); a backend backup runs synchronously in the request.

## 3. Threat model

- **Anonymous visitor:** races or guesses the first-run setup on a fresh install, or fetches files below the project root when the document root or the web server (nginx, `AllowOverride None`) is not what the docs assume.
- **Another account on a shared host:** reads or writes files of this installation (setup token, user store, `config/client/*`, archives, cache) through file permissions.
- **Backend user:** an ADMIN who flips installation-wide switches, or a SUPER_USER who downloads, deletes or imports files and feeds the CLI a crafted archive or dump.
- **Someone who can write a job row** (`data/framework/jobs/queue.json`) or the deploy config.
- **Must hold:** only the holder of the on-disk token creates exactly one first admin; no secret or personal data is served over HTTP; no HTTP request runs a job or a CLI task; archives and restores never write outside their target; deploy scripts never act outside `<root>/releases/<name>` and the declared signposts.

## 4. Concrete questions

1. **Setup race and token lifecycle.** `SetupController::setupAction()` (l. 43) checks `userExists()` (a `findAll()`), `handlePost()` compares with `hash_equals` (l. 77), persists and flushes (l. 98–99), then `FirstAdminSetup::discardToken()` (l. 102, `@unlink`, result ignored). Can two concurrent POSTs with the valid token both pass gate 1 and create two `superUser` accounts? What if the unlink fails (file owned by another user)? Can anything later reopen the setup — e.g. an unreadable or emptied `backendUsers.json` makes `findAll()` return `[]` while a token is still on disk? `Install::provisionAdmin()` tests `file_exists(backendUsers.json)`, the controller tests `findAll() !== []`: can the two «no admin yet» tests disagree in a way that matters?
2. **Secrets at rest on a shared host.** `Install::writeFile()` (l. 2433) uses `mkdir(0755)` and `file_put_contents` under the process umask for `SETUP_TOKEN`, `backendUsers.json` and the seed-once `config/client/*`; `BackupService::ensureDir()` (l. 387) uses 0775; `PageCache.php:127` uses 0777. Under a typical umask, which of these can another local account read (token → admin takeover) or write (a planted cached page)?
3. **What is web-reachable.** `DENY_DIRS` is `data`, `config`, `logs`, `backup` (`Install.php:57`; `backup` added 2026-12-11); the session dir gets its own deny file. For a FLAT installation (no release layout, no project-root `.htaccess`) whose document root is the project root, and for a server that ignores `.htaccess`: which of `backup/` (archive names follow `BackupHistory::FILE_PATTERN`, a timestamp to the second), `var/lib/*`, `var/cache/*`, `override/`, `cron/`, `vendor/` (including standalone PHP entry files such as `vendor/z77/kibot/public/bot.php`) can be fetched or executed? Does `core/public/.htaccess` itself refuse anything (dotfiles, backup copies) inside `public/`?
4. **No HTTP path to CLI or jobs.** The three binaries and `cron/run.php` check `PHP_SAPI`. Confirm no route calls `JobRunner::run()`, `RestoreService` or a CLI binary. `JobController::runAction()` enqueues with an empty payload (l. 186), while `JobRunner::execute()` merges the ENTRY payload over the registry payload (l. 300): can request data reach `JobQueue::enqueue()`'s `$payload` anywhere (callers: `JobSchedules`, `ImportController`, `CreditorIntakeJob`, `ZipBundleService`, `OutboxService`, `NewsletterSending`), and which job payload keys (`BackupJob` `type`, `ChunkCleanupJob` `hours`, `MemberCleanupJob`, `GeoIpUpdateJob` `force`) would matter to someone who can write a queue row?
5. **Locking and what a crash leaves behind.** `JobLock::path()` (l. 149) sanitises the key; `reclaimAbandoned()` (`JobRunner.php:211`) needs an old `startedAt` and no held lock. In the release layout `data/` is shared between `current` and `next`: can runners of two releases (different code) claim the same queue at once, and what happens to an entry running across a switch? If a backup process is killed, `BackupService::runDbBackup()` / `runFullBackup()` (l. 261, l. 293) leave a plain `<archive>.zip.sql` dump and `ZipArchiver` a `.zip.tmp` in `backup/<type>/` — names that neither the history scan nor retention ever see. Are such leftovers ever removed, and where are they reachable?
6. **Archive contents.** A `data` archive carries `data/framework/auth/backendUsers.json` and both `totp.key` files next to the TOTP ciphertexts; a `full` archive carries `config/client/*` (DB and SMTP passwords, GeoIP licence key) and every dot-directory in the project root (`.git`, `.vscode`, `.env`), since `fullExcludes` names only `vendor`, `node_modules`, `backup`, `var`. `ZipArchiver::addTree()` (l. 105) follows directory links with a realpath visited set: can a link inside the project make a full archive pull in files outside the project root? Is any of this a problem given that archives are SUPER_USER-only and stored outside `htmlRoot`?
7. **Restore from an untrusted source.** `RestoreService::sqlFrom()` (l. 214) copies the chosen zip entry into a `tempnam()` file — confirm no entry name ever becomes a path (no traversal). `resolveSource()` (l. 124) accepts any `.zip` / `.sql` path, and the dump is executed as SQL (by design, CLI only). `MysqlDefaultsFile::write()` (l. 25) escapes only `"` in the password and nothing in `host` / `user`: what does a value with a backslash or a newline do to the defaults file? `ImportStaging::stageInboxFile()` (l. 56) takes a file name from the request: does `assertBasename()` hold?
8. **Secrets rendered back.** Does any backend screen (`EmailSettingsController`, the mail health check, dashboard, job screen notes built from `$e->getMessage()` in `JobRunner.php:149–156`) render an SMTP password, DB password, API key or licence key? `toggleDebugAction()` (`SystemController.php:137`) was ADMIN and is SUPER_USER since 2026-12-11 (`backendConfig.inc.php`), and DEBUG is installation-wide: with it on, an anonymous visitor's error gets `setOwnExceptionHandler()`'s box with `getTraceAsString()` — can trace arguments carry a secret (e.g. `SmtpTransport::__construct()`'s `$password`, which is not `#[\SensitiveParameter]`) or the config paths?
9. **Deploy scripts.** `releases_target()` (`lib.php:271`) checks that `root` is absolute; the release name is checked against `target.release_name` with an unanchored `preg_match` plus `/` and `..` (`lib.php:318`, `deploy.php:46`); `target.shared` entries are shell-quoted but not checked for `..` or a leading `/` before `mkdir`/`ln -s` on the server (`deploy.php:214–222`); `deploy.php:263` interpolates `$host` and `$root` unquoted inside a double-quoted remote `echo`. Can any value reach a command or a path outside `<root>`, or make `--replace` (`rm -rf "releases/$REL"`, `deploy.php:173`) hit something other than one release? Treat `target.json` as developer-committed input and say whether you think it needs validating.

## 5. Known open issues to skip

- **SEC-002** (security.md) — `ExceptionHandler` gates traces on `display_errors`, not on `DEBUG`; the boot phase before `Bootstrap` sets `display_errors` can leak paths and traces. Pending fix «Error handler».
- **Docroot/deny hardening, nginx part** (security.md `## pending`, INST-DENY-001) — the deny files work only where `.htaccess` is honoured; nginx has no shipped equivalent.
- **BACKUP-LIB-001** (backup.md) — `fullExcludes` is seed-once; installations whose config still names `lib` archive all of `var/` (session files, throttle counters) until edited by hand.
- **RESTORE-001** (backup.md `## pending`) — a real restore against a MariaDB has not been run yet; the DB step is faked in the harness.
- **JOBS-001 / JOBS-002 / JOBS-003** (jobs.md) — no preemptive stop of a job; `state = running` survives a crash (the lock is the evidence); a backend click only queues.
- **jobs.md `## pending`** — `JobSchedules::enqueueDue()` moves a schedule on while the previous entry is still open, so a stuck job silently skips slots.
- **BOOT-CONFIG-001 / BOOT-CONFIG-002** (bootstrap.md) — a project override of a module config (including `backendConfig`, the ACL) REPLACES the whole file, so it misses later framework entries (e.g. a new SUPER_USER gate).
- **INST-ASSET-ORPHAN-001** (installer.md `## pending`) — after `composer remove` of a module its published assets stay in `public/assets/<module>/`.
- **INST-DEV-MEDIA-001 / INST-DEV-PARALLEL-001** (installer.md `## pending`) — PHP's built-in dev server; development only, out of scope.

## Already fixed — known, skip

All of these were found by our own security verification and fixed on 2026-12-11 (commits `eaa362b3`, `46a7513b`). You may still check that a fix is complete (a gap in the fix itself is a finding), but do **not** report the original finding again. Where a question in section 4 describes one of these, treat the question as answered and look for what the fix missed.

| # | Fixed |
|---|---|
| 1 | The first-admin setup token is claimed atomically by rename; two concurrent POSTs can no longer both create a `superUser` (question 1) — SETUP-RACE-001, [`installer.md`](../../topics/installer.md). |
| 2 | `backup/` gets a deny `.htaccess` (run and installer; `DENY_DIRS` now includes it, question 3) — BACKUP-DENY-001, [`backup.md`](../../topics/backup.md). |
| 3 | Dumps and `.tmp` archives left by aborted backup runs are swept after a day (question 5) — BACKUP-ORPHAN-001, [`backup.md`](../../topics/backup.md). |
| 4 | Toggling DEBUG is SUPER_USER only (question 8) — owner decision 2026-12-11, [`security.md`](../../topics/security.md). |

---

## 6. Output format

Write `docs/03-development/external-review/findings/09-install-cli-jobs-backup.md`. Do not change code, tests or docs. Use this format, with IDs `EXT-OPS-<nn>`:

```markdown
# Findings — 09 install-cli-jobs-backup

Reviewer: <agent / model>, date: <YYYY-MM-DD>, commit: <short hash reviewed>

## Findings

### EXT-OPS-01 — <one-line title>
- **Severity:** critical | high | medium | low | info
- **Location:** `path/to/File.php:123` (more lines if needed)
- **What is wrong:** …
- **Attack / failure scenario:** concrete inputs → wrong result (who does what, what happens)
- **Suggested fix:** …
- **Confidence:** certain | likely | unsure

### EXT-OPS-02 — …

## Challenges to decisions

A behaviour an ADR or topic rule decides on purpose is not a finding. If you think the
decision itself is unsafe, list it here: the ADR / rule, why you think it is unsafe, the
scenario, what you would decide instead.

## Checked and fine

A short list of what you checked and found sound (one line each), so we know what was
covered — including the pack's questions that turned out fine.
```

Severity guide: see [`README.md`](README.md) (critical = anonymous code execution, another
account, all data; high = role exceeded or secret / personal data leaks; medium = needs an
unusual precondition or a second weakness; low = defence in depth missing; info = observation).
