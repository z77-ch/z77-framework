# jobs

2026-12-07

## entry

1. `packages/kernel/shared/src/Jobs/JobRunner.php` — one cron pass: schedules → queue → execution
2. `packages/kernel/shared/src/Jobs/JobResult.php` — the return type that carries both throttling and slicing
3. `packages/kernel/bin/z77-run` — the single cron entry per installation

## file map

SOURCE=/packages/kernel/shared/src/Jobs/Job.php
SOURCE=/packages/kernel/shared/src/Jobs/JobContext.php
SOURCE=/packages/kernel/shared/src/Jobs/JobResult.php
SOURCE=/packages/kernel/shared/src/Jobs/JobOutcome.php
SOURCE=/packages/kernel/shared/src/Jobs/JobRunner.php
SOURCE=/packages/kernel/shared/src/Jobs/JobQueue.php
SOURCE=/packages/kernel/shared/src/Jobs/JobLock.php
SOURCE=/packages/kernel/shared/src/Jobs/JobSchedules.php
SOURCE=/packages/kernel/shared/src/Jobs/ScheduleExpression.php
SOURCE=/packages/kernel/shared/src/Jobs/BackupJob.php
SOURCE=/packages/kernel/shared/src/Entities/JobRun.php
SOURCE=/packages/kernel/shared/src/Entities/JobSchedule.php
SOURCE=/packages/kernel/bin/z77-run
SOURCE=/packages/kernel/core/cron/run.php
SOURCE=/packages/kernel/core/src/Services/ModuleManager.php
SOURCE=/packages/module-backend/src/Ui/Controllers/Service/JobController.php
SOURCE=/packages/module-backend/res/view/templates/Service/JobController/listAction.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/JobController/_job.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/JobController/_queue.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/JobController/_jobState.tpl.php
SOURCE=/packages/module-member/src/Jobs/MemberCleanupJob.php
SOURCE=/packages/kernel/shared/src/GeoIp/GeoIpUpdateJob.php
SOURCE=/packages/kernel/shared/src/Stats/StatsRollupJob.php
SOURCE=/packages/module-mailing/src/Jobs/MailOutboxJob.php
SOURCE=/packages/module-backend/src/Jobs/PasswordResetCleanupJob.php
SOURCE=/packages/module-dms/src/Jobs/ZipPrepareJob.php
SOURCE=/packages/module-dms/src/Jobs/ZipCleanupJob.php

RUNTIME=/skeleton/data/framework/routing/navigation.json

## mental model

Cron calls `vendor/bin/z77-run` once a minute — one line per installation, everything else configured in the application. The runner finds the project by walking UP from the working directory; where the host's cron panel takes one command and no `cd` (cyon), the installer-seeded `cron/run.php` is the entry — it sits physically in the project, `chdir()`s into it and hands over (in the release layout it is called through the `current` switch, see [`release-structure.md`](../01-handbook/release-structure.md)). A pass boots `Bootstrap::__construct()` + `pullUpServices()` (no request, no router, no session), turns due schedules into queue entries, works the queue until its time budget is spent, and exits. A healthy pass exits SILENTLY, idle or busy (idle since 2026-08-28; busy since 2026-11-15, owner: «cron soll generell nur mailen wenn es einen fehler feststellt oder abstürzt»): cron mails every run that produces output, so only a failed or crashed job, a schedule problem or a boot failure prints — on STDERR, the pass's lines plus a summary (`JobRunner::run()` counts `failed` and `problems`); what ran is on the job screen, proof that the cron runs is the heartbeat, not a mail. A job returns `JobResult::again($cursor, $notBefore)` to continue later; the same value covers throttling (delay in the future) and slicing (delay zero). Execution happens ONLY in the runner — the backend queues, it never runs.

- **One entry gets at most one slice per pass.** `again()` is the job stating it is finished for this pass; restarting it would spin hundreds of no-op slices.
- **The cursor is opaque.** An offset, a last-seen id, a batch number — only the job knows. The runner stores it verbatim.
- **The time budget is advisory.** PHP cannot interrupt a job without `pcntl`, so `JobContext::hasTimeLeft()` is a question the job must ask itself.
- **Two locks, different holding times.** Short on the queue file (one writer), long per job key (a mailing and a backup run at the same time). `maxParallel` caps concurrency, default 3.
- **`flock()`, never a state field.** An OS lock dies with its process, so a crashed run frees it. `JobRun::state = running` is display and crash detection only.
- **A queue entry stores a KEY, not a class or a script path** — resolved against `ModuleManager::getJobs()`, so a backend form can only pick from what a module offered.
- **`AuthRole::CRON_JOB` is an identity, not a gate** (realm `AuthUser::REALM_CRON`). It authorizes nothing: whoever starts the runner can already do anything the process can.
- **The heartbeat is the operator's proof.** Without `data/framework/jobs/last-pass.json` being fresh, a missing cron line and an idle queue look identical on screen.

## flow

```text
php vendor/bin/z77-run
  1. project root (getcwd() upwards, or --project=)
  2. new Bootstrap()            → config, DI, DEBUG, timezone, CANONICAL_BASE_URL
  3. pullUpServices()           → modules, i18n, translation, persistence, mail
  4. reclaim abandoned          → 'running' + no lock held → back to 'queued', attempts++
  5. [claim lock] seed schedules from defaultSchedule, enqueue the due ones
  6. loop while budget and maxParallel allow:
       [claim lock] pick a due entry not yet handled this pass
       → take jobs/{jobKey}.lock, or skip
       → state = running, startedAt
       → Job::run(JobContext)          [job lock held]
       → done   : finish
          again : store cursor, availableAt = now + notBefore, back to queued
          failed: attempts++, backoff, or failed at maxAttempts
       → release the job lock
  7. prune finished entries, write the heartbeat, exit 0
```

## registering a job

```php
// in a module config
'jobs' => [
    'member-cleanup' => [
        'class'           => MemberCleanupJob::class,
        'label'           => 'Member-Bereinigung',
        'runAs'           => AuthRole::CRON_JOB,
        'maxAttempts'     => 3,
        'payload'         => [],          // merged UNDER the entry's payload
        'defaultSchedule' => 'daily@03:15',  // omit for anything that deletes (three exceptions: JOBS-SCHED-001)
    ],
],
```

## schedule expressions

| Form | Meaning |
|---|---|
| `every:15m` / `every:2h` | interval measured from the last run |
| `hourly@:20` | every hour at minute 20 |
| `daily@03:15` | every day at 03:15 |
| `weekly@mon,03:15` | every Monday at 03:15 |
| `monthly@1,06:00` | on the 1st of every month at 06:00 — day 1–28 only, so every month has it (added 2026-09-26 for `stats-report-mail`) |

Only `every:` consults the last run; the wall-clock forms do not. Deliberately not cron syntax — see ADR-031 for the reasoning.

## config — `config/jobs.inc.php` (optional, seed-once)

`maxParallel` (3) | `timeBudget` (50 s) | `staleAfter` (900 s) | `keepRuns` (50)

**Deliberate exception to the ADR-036 split (owner 2026-11-19, JOBS-CONFIG-PATH-001):** the file stays at the flat path `config/jobs.inc.php`, not in `config/vendor/` or `config/client/` — it is the installation's job-schedule override, read by the runner directly; moving it would need a migration of every installation for no gain.

## rules

- When writing a job → MUST implement `Z77\Shared\Jobs\Job`, MUST be constructible with no arguments and no HTTP context, and MUST tolerate being called again with the cursor it returned
- When a job may run longer than the time budget → MUST check `JobContext::hasTimeLeft()` and return `JobResult::again($cursor)`; a job that never asks overruns the pass and only the job lock limits the damage
- When a job needs to pause between batches → MUST express it as `JobResult::again($cursor, $notBefore)`; MUST NOT `sleep()` inside the job (it holds its lock and burns the pass)
- When registering a job → MUST declare it under a module's `jobs` key with a unique key (duplicate = fail-fast); MUST NOT put a class name or script path into a queue entry
- When a job deletes data → MUST NOT ship a `defaultSchedule`; the operator switches it on. ⚠️ This is about the INSTALLATION's data, not a job's own downloaded artefact: `geoip-update` replaces the file it fetched itself and does ship a schedule, because keeping it current is a licence obligation. A duty that waits to be switched on is not a duty being met — a job that both deletes and must run is two jobs (the split `member-cleanup` / `geoip-update` is the worked example). ⚠️ Second exception, same kind (JOBS-SCHED-001): `stats-rollup` deletes the installation's raw statistics lines AND ships `daily@04:40`, because that deletion is the privacy promise the site makes — a duty again, not a convenience. ⚠️ Third exception, same kind (JOBS-SCHED-001, owner 2026-11-02): `dms-zip-cleanup` ships `daily@03:50`, because an expired ZIP bundle's manifest holds file names and possibly an address, removing personal data on time is a duty, and it deletes only the job's own expired manifests, never a document. Any further exception MUST name its duty in the config comment, in the job's topic and in ADR-031's addendum; MUST NOT be argued from convenience («the operator will forget»)
- When guarding against a double start → MUST use the job lock (`JobLock`); MUST NOT rely on `JobRun::state`, which survives a crashed process
- When storing anything about a run → MUST put it in the queue entry or a lock file under `data/framework/jobs`; MUST NOT put transient runtime state into `systemConfig` (a restore would resurrect it)
- When the backend triggers a job → MUST enqueue and let the runner execute it; MUST NOT run a job inside the request
- When a job needs more rights than the cron default → MUST raise `runAs` in the module config, MUST NOT bypass an ACL inside the job
- When the host's cron panel cannot `cd` → MUST call the seeded `cron/run.php` (through `current` in the release layout); MUST NOT reach the project as `--project=…/current/..` — POSIX resolves the symlink component first, so that path names `releases/`, and the failure surfaces as a job-lock mkdir error far from the cause
- When a data or full backup is taken → MUST keep `data/framework/jobs` excluded (`BackupService::DATA_EXCLUDES`); it moves while the archive is written (backup.md BACKUP-JOBS-001)

## see also

- [`../02-decisions/adr-031-job-queue-and-cron-runner.md`](../02-decisions/adr-031-job-queue-and-cron-runner.md) — the binding decisions and the rejected alternatives
- [`../02-decisions/adr-028-cli-entry-point.md`](../02-decisions/adr-028-cli-entry-point.md) — why the trigger is CLI and not a URL
- [`bootstrap.md`](bootstrap.md) — `pullUpServices()`, the HTTP-free half the runner boots
- [`backup.md`](backup.md) — the three backup jobs and why the job directory is excluded from archives
- [`member.md`](member.md) — `member-cleanup`, the first ported job
- [`mailing.md`](mailing.md) — `mail-outbox` (module-mailing): the throttle as `again(cursor, notBefore: pauseSeconds)` — 10 mails per slice, a minute's pause — instead of a `sleep()`; NO `defaultSchedule`, `OutboxService` enqueues it when mails are added (an idle schedule would print every pass); a row still `sending` at the start of a slice counts as interrupted because the job lock proves its process dead
- [`stats.md`](stats.md) — `stats-rollup`: folds the raw statistics into monthly aggregates and deletes (raw after 7 days, aggregates after 24 months) — ships `daily@04:40` although it deletes, the JOBS-SCHED-001 exception
- [`login.md`](login.md) — `password-reset-cleanup` («Passwort-Reset-Reste», backendConfig): removes expired and used reset entries; NO `defaultSchedule` because it deletes, and every new forgot request runs the same sweep, so the file stays clean while the job is off
- [`documents.md`](documents.md) — DMS-ZIP-001: `dms-zip-prepare` slices one file across passes, its cursor (with the hash state) lives in the bundle's manifest, not in the entry, and a new bundle queues it unless an entry is still WAITING, because a running one may have scanned before that manifest existed; a pass takes a lease on the bundle it works on and gives up on any write where the bundle is no longer its own, it stops at `hasTimeLeft()`, and it reads manifest heads, never all manifests; a bundle without a live holder is queued again by its owner's next look or any next opening. `dms-zip-cleanup` sweeps expired manifests and leftovers, and ships `daily@03:50`, the third exception of JOBS-SCHED-001; `dms-zip-prepare` has no schedule. The gate enforces the expiry whether a job runs or not
- [`debtor.md`](debtor.md) — `debtor-bank-link` («Debitoren-Bankabgleich», module-debtor, ADR-061 stage C3b): links the camt.054 entries to their camt.053 collective credit when the statement is read AFTER the camt.054 (financial's import knows no owner); ships `every:1m` like `creditor-intake` because it deletes nothing; three reads when idle, nothing read without module-financial
- [`creditor.md`](creditor.md) — `creditor-intake` («Kreditoren-Eingang», module-creditor): reads the intake folder into the Kreditorenjournal AND recognises every invoice marked «Erkennung ausstehend» — the recognition (pdftotext, the AI) runs in this job only, never in a request, because a shared host's web PHP may forbid `proc_open()` (CREDITOR-RECOG-WEB-001); the upload and «Jetzt erkennen» queue it only when no entry WAITS (`CreditorIntakeJob::queue()`, the DMS-ZIP-001 reasoning); a further AI step per slice only while 30 s of the budget are left (`JobContext::getSecondsLeft()`, owner 2026-11-15 — an AI call may overrun the slice, the per-job lock prevents an overlap); ships `every:1m` (owner 2026-11-15) because it deletes no installation record (a file leaves the folder only after the DMS holds its verified copy, a refused one stays in `failed/`); claims a file by `rename()` into `.work/`, so a crashed pass is taken up again by the next; a healthy run is silent like every job's (CREDITOR-INTAKE-CRON-001, resolved 2026-11-15)
- [`newsletter.md`](newsletter.md) — `newsletter` (module-newsletter, `every:1m`, deletes nothing) sends; `newsletter-retention` anonymises the recipient rows 12 months after a send ended and ships NO schedule (it removes data — ADR-062 decision 15); `signup-retention` («Anmeldungen aufräumen») deletes sign-up requests 30 days after an unconfirmed submit / 12 months after the confirmation, NO schedule either, and every new request sweeps with the same rule (ADR-064 decision 19)
- [`packaging.md`](packaging.md) — PKG-005: a new binary needs `composer update` in the project, not just a deploy

## known issues

- **JOBS-UI-ROW-001** (2026-10-10, owner at the live look: «dieser Zickzack muss besser werden … jetzt einreihen ist ein Hilfsbutton, nur als Icon … heisst jetzt Job starten»). **One line per job.** `_job.tpl.php` is a single hub row (`be-tree--lead-switch`): the schedule on/off switch (an empty slot while there is no schedule) · ⋮ · label with the key as `.be-tree__key` · the state line · `.be-tree__tools` with «Modul · Rolle» and the ▶ button (`icon-play`, `.be-icon-btn`, accessible name «Jetzt starten») that queues the job — a helper action in a row is an icon alone. «Zeitplan setzen» left the row: the ⋮ hub (`actions.tpl.php`, `actionsAction`) offers «Zeitplan setzen / ändern …» → the schedule DIALOG (`schedule.tpl.php`, `scheduleAction` GET renders it, POST saves, answers `replaceRow('job')` + `close-modal`; the accepted forms are the field's hint, `SCHEDULE_HELP`) and «Jetzt starten». The second line under each job and the section hint are gone. Verified: `php -l`, render of the partials. **Not verified live.**
- **JOBS-UI-ACTIONS-001** (2026-10-10, ADR-047 addendum / forms-actions review rows 26–29): no action on the job screen reloads any more. Every answer replaces the job's row (`_job.tpl.php`, `replaceRow('job', key)` — state line, the schedule field, the switch appearing / going), and «Jetzt einreihen», «Nochmals» and «Entfernen» also replace the queue part (`_queue.tpl.php`, `[data-job-queue]`: «Wartet» + «Verlauf»), `JobController::boardAnswer`. core.js wires the forms and the switch they bring (FETCH-ROW-001). The row-bound placement stays (ADR-033). Don't assume the heartbeat status in the toolbar refreshes — it is read on page load only.
- **JOBS-001**: don't assume the runner can stop a job at its deadline — it cannot. `pcntl` is absent on shared hosting, so the budget is cooperative. A job ignoring `hasTimeLeft()` runs to completion and delays the next pass for its own key only.
- **JOBS-002**: don't assume `JobRun::state = running` means a process is alive. It survives a fatal, a kill and a reboot. The job lock is the evidence; `JobQueue::abandoned()` requires both an old `startedAt` AND no held lock.
- **JOBS-003**: don't assume a backend click runs a job. It queues one. On an installation without the cron line nothing is ever picked up — which is what the heartbeat banner on the job screen exists to reveal.
- **JOBS-SCHED-001** (owner decisions 2026-09-23 and 2026-11-02): don't assume «a job that deletes ships no schedule» has one exception. It has three, and all are DUTIES, not conveniences. `dms-zip-cleanup` (owner 2026-11-02: «it must not lie there for ever»: an expired ZIP bundle's manifest holds file names and possibly an address, nothing else clears them when nobody opens a bundle again, and it deletes only its own expired manifests; [`documents.md`](documents.md) DMS-ZIP-001), `geoip-update` (licence obligation: keep the database current, destroy the old copy) and `stats-rollup` (the site's privacy text promises «Rohdaten werden nach 7 Tagen gelöscht» — a promise nobody switched on is a promise broken, and raw lines carrying a daily visitor key piling up for months is the worse risk than a scheduled delete). The rule itself stands: it protects the installation's records (`member-cleanup`, `form-log-cleanup` stay operator-switched). What makes an exception is a duty that the deletion FULFILS — legal or promised to the visitor — and the operator's power to switch the seeded schedule off (ADR-031 decision 4: the record belongs to the operator after the seed, so an update never switches it back on). Recorded in the config comment of each job, in [`stats.md`](stats.md) STATS-007 / [`geoip.md`](geoip.md), and in ADR-031's addendum of 2026-09-23.
- **JOBS-004** — resolved 2026-08-08. The job list's action controls (queue / set schedule / toggle) overlapped: they sat in a `.be-tree__row` of a `.be-tree--hub` container, which is an explicit 6-column grid (`1rem 2.4rem 1.6rem …`), so each form auto-placed into a narrow icon column. Action rows are plain flex divs now; the `remove`/`retry` forms that DO belong into a row carry `grid-column: 6`. Same defect and same fix as the import screen ([`import.md`](import.md) IMP-005). Verified by a DOM audit over both templates (no `form`/`select` under a `.be-tree__row` without an explicit column).

## pending

- **JOBS-UI-ROW-001** — not verified live: the one-line job row (switch | ⋮ | label `key` | state | Modul · Rolle ▶), the ⋮ hub, the schedule dialog, the ▶ icon button — the owner's look is open.
- Per installation: an existing project gets the «Jobs» navigation entry (seed-once, node id 28) only through backend → Service → Import → «Framework-Standarddaten» (ADR-032, [`import.md`](import.md)) — assign the keyless containers once, accept. Fallback where the framework predates the import screen: create it by hand in the navigation UI.
- `JobSchedules::enqueueDue()` moves a schedule on even when the previous entry is still open, so a run that is permanently stuck silently skips its slots. Acceptable while the job screen shows the open entry; revisit if a "missed run" report is ever wanted.
