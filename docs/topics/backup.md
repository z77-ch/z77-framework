# backup

2026-12-12

## entry

1. `packages/kernel/shared/src/Backup/BackupService.php` — orchestration: run one backup, write the meta sidecar, apply retention; its policy defaults are the seed-once `packages/kernel/core/src/Config/backup.default.inc.php` (retention, excludes, `dump` block — the database connection itself is `database.default.inc.php`, ADR-039)
2. `packages/module-backend/src/Ui/Controllers/Service/BackupController.php` — backend surface (group `service`), thin glue over the service
3. `packages/kernel/bin/z77-backup` — CLI/cron entry (ADR-028), same service underneath; the way BACK is `packages/kernel/bin/z77-restore` over `packages/kernel/shared/src/Backup/RestoreService.php` — one SQL dump into the installation's database, CLI only (see «restore»)

## file map

SOURCE=/packages/kernel/shared/src/Backup/BackupService.php
SOURCE=/packages/kernel/shared/src/Backup/BackupRunningException.php
SOURCE=/packages/kernel/shared/src/Backup/BackupType.php
SOURCE=/packages/kernel/shared/src/Backup/BackupEntry.php
SOURCE=/packages/kernel/shared/src/Backup/BackupHistory.php
SOURCE=/packages/kernel/shared/src/Backup/ZipArchiver.php
SOURCE=/packages/kernel/shared/src/Backup/RetentionPolicy.php
SOURCE=/packages/kernel/shared/src/Backup/DbDumperInterface.php
SOURCE=/packages/kernel/shared/src/Backup/MysqlDumper.php
SOURCE=/packages/kernel/shared/src/Backup/MysqlDefaultsFile.php
SOURCE=/packages/kernel/shared/src/Backup/DbRestorerInterface.php
SOURCE=/packages/kernel/shared/src/Backup/MysqlRestorer.php
SOURCE=/packages/kernel/shared/src/Backup/RestoreService.php
SOURCE=/packages/kernel/core/src/Config/backup.default.inc.php
SOURCE=/packages/kernel/core/src/Config/database.default.inc.php
SOURCE=/packages/kernel/bin/z77-backup
SOURCE=/packages/kernel/bin/z77-restore
SOURCE=/packages/kernel/shared/src/Jobs/BackupJob.php
SOURCE=/packages/module-backend/src/Ui/Controllers/Service/BackupController.php
SOURCE=/packages/module-backend/res/view/templates/Service/BackupController/listAction.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/BackupController/list.act.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/BackupController/_section.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/BackupController/actions.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/BackupController/confirmDelete.tpl.php
SOURCE=/tests/zip-archiver-symlinks.php
SOURCE=/tests/backup-retention.php
SOURCE=/tests/backup-restore.php

## mental model

One HTTP-free kernel service (`Z77\Shared\Backup\BackupService`) with two thin
frontends: the backend screen `/backend/service/backup/list` (new group
`service`, topbar section «Service») and the CLI `php vendor/bin/z77-backup
{data|db|full}` for cron. Three backup types:

| Type | Source | Notes |
|---|---|---|
| `data` | the whole `data/` tree | includes `backendUsers.json` — hence the SUPER_USER gate |
| `db` | SQL dump (v1: `mysqldump` via {@see MysqlDumper}) | only when `config/client/database.inc.php` names a database — the ONE connection config, shared with the Doctrine driver (ADR-039 decision 4); otherwise UI shows "not configured", CLI no-ops with exit 0. `backup.inc.php` → `dump` holds only the `mysqldump` binary and an optional read-only backup user (`user` / `password`, null = the application user) |
| `full` | project root minus `fullExcludes`, plus the SQL dump as `database/{name}.sql` when `database.inc.php` names a database (since 2026-10-09) | «full» means the whole installation — files AND relational data; a dump failure fails the run, a missing database makes it the file tree alone. `vendor/`/`node_modules/` are regenerable from the lock files; `.git`/`.vscode`/`.claude` are development metadata, partly credentials (default since 2026-12-12, BACKUP-SCOPE-001); `var/` is scratch space the installation rebuilds by itself; the backup root itself is ALWAYS excluded (recursion guard). `logs/` stays IN — it carries the form log, which is a record — except `logs/stats/`, the raw statistics lines (`BackupService::FIXED_EXCLUDES`, in code, not configurable): they carry a daily visitor key and are deleted after seven days by `stats-rollup`, and an archive that kept them for months would break that promise ([`stats.md`](stats.md), owner decision E2 2026-09-23) |

`var/` (called `lib/` before ADR-035) is excluded as a WHOLE TREE, not member by
member. It is the installation's scratch space — the page cache (`var/cache/pages`),
the throttle counters (`var/lib/throttle/*`), the session files (`var/lib/sessions`, login.md LOGIN-SESSION-001) — and the rule is «everything below
`var/` may be deleted at any moment without losing information». Naming the tree
means a future `var/something` is covered the day it appears; the list that named
`lib/cache` alone did not cover `lib/throttle` and put every counter into the
full archive (BACKUP-LIB-001).

Storage: `{project}/backup/{type}/YYYY-MM-DD_HHMMSS_{type}.zip` + a
`*.meta.json` sidecar (trigger manual|cron, duration, status, file count, and
`skipped_outside` when a link out of the installation was not followed). Beside
the type directories the root holds one lock file per type (`.data.lock`,
`.db.lock`, `.full.lock`, never deleted) — see «one run per type» below.
The backup root lives in the project root, NEVER under `htmlRoot` — archives
are not web-reachable. **The file system is the single source of truth**
(ADR-025 philosophy): the history view is a directory scan
(`BackupHistory::scan()`), size and time come from the archive file, only run
details from the sidecar. There is no central history file that could drift.

- `ZipArchiver` writes to `*.zip.<random>.tmp` (per run since 2026-12-12) and renames on success — an aborted run
  never leaves a file the scan would list (the name pattern also filters it out).
- Directory links are FOLLOWED, with a realpath visited set (since 2026-08-28,
  BACKUP-SYMLINK-001): in the release layout
  ([`release-structure.md`](../01-handbook/release-structure.md)) `data/`,
  `config/` and `public/media` inside a release are links into `shared/`, and
  a full backup archives what is behind them, under the link-side names. Two
  names for one tree pack it once, a cycle terminates, a dangling link is
  skipped. A flat installation has no links and behaves exactly as before.
- Following is BOUNDED (since 2026-12-12, BACKUP-SYMLINK-002): every file and
  directory is resolved, and only targets inside the allowed roots are packed —
  the project root and, in the release layout (`<base>/releases/<name>`), the
  layout's `<base>/shared/`. The runtime has no copy of `.releases/target.json`,
  so the shared root is derived from the layout, not read from the `shared`
  list. A link anywhere else (a neighbouring application, a home directory) is
  skipped, listed in the sidecar's `skipped_outside` and logged. The excludes
  apply to the resolved target too: an excluded tree reached under a second name
  stays out.
- Retention runs after every successful backup, decided by `RetentionPolicy`
  (pure, harness-tested). Two forms per type: an INTEGER keeps the newest N
  (`0` = unlimited; code default 10/10/5), an ARRAY is TIERED — e.g.
  `['last' => 2, 'daily' => 7, 'weekly' => 4, 'monthly' => 12]`: all of the
  last days, one per ISO week, one per month, thinning with age. The tiered
  form exists for LATE DISCOVERY: change something today, notice it ten days
  later — under «newest N» every kept archive already carries the mistake,
  under tiers a clean weekly/monthly state survives. `last` protects the
  manual backup taken right before a risky change from the same-day
  scheduled run; a misspelled tier name THROWS (silently losing a tier of
  history is the failure mode this topic avoids); timestamps come from the
  archive NAME, never mtime (a copy resets mtime — the GEOIP-002 lesson).
  The seeded default is tiered since 2026-08-28; existing installations
  carry their integer config until edited (seed-once — the BACKUP-LIB-001
  shape).
- `BackupHistory::FILE_PATTERN` doubles as the traversal guard: download and
  delete resolve ONLY file names matching the archive contract, and the type
  token in the name must match the requested type.
- `config/client/backup.inc.php` is **seed-once** (INST-CONFIG-001 class, like
  auth/i18n): `writeBackupConfig()` writes it on first install, never again.
- The CLI resolves the project root from the working directory (or
  `--project=`), deliberately not from its own path — in monorepo development
  `vendor/z77/kernel` is a path-repo symlink (ADR-028).

## backend surface

`/backend/service/backup/{action}` — group `service` (`groupDefaults:
service → backup`), section «Service» in the topbar (navigation seeds `service` /
`backup` in the kernel's `navigation.d/kernel.json`; the installer adds a missing
seed entry to an existing installation too, ADR-050). All actions `AuthRole::SUPER_USER`.

| Action | Kind | Purpose |
|---|---|---|
| `listAction` | HTML | three type sections, history rows, per-type "Jetzt sichern" (inline `data-fetch-post` form) |
| `runAction` | Fetch POST | run one backup synchronously (`set_time_limit(0)`); service errors become flash errors |
| `downloadAction` | GET | archive as `FileResponse` (`application/zip`, delivery=php — cyon has no X-Sendfile); refused above 500 MB (BACKUP-DOWNLOAD-LIMIT-001) |
| `actionsAction` | Fetch GET | the ⋮ context menu (`data-menu-open`, MENU-001 in fetch.md, owner 2026-10-22): download link + delete; above 500 MB no link, a short line with the server path for SFTP instead |
| `confirmDeleteAction` / `removeAction` | Fetch | modal + per-archive entity CSRF token (scope `backup`); answers IN PLACE (BACKUP-UI-ACTIONS-001) |

**Download limit (BACKUP-DOWNLOAD-LIMIT-001, 2026-10-16).** The download streams through PHP,
and LiteSpeed on cyon cuts every dynamic response at «Max Dynamic Response Body Size»
(500 MB): it appends its notice to the body, the browser reports a finished download, and
the zip has no central directory — Windows refuses to open it. Measured on a client
installation: a 1.0 GB `data` archive arrived as 524.6 MB. Shared hosting cannot raise the limit, and a
restore is manual anyway (see below), so above `DOWNLOAD_LIMIT_BYTES` (500 MiB, the same
MB the list shows) the hub shows the archive's real server path (`realpath()`, i.e. under
`shared/` in a release layout) for SFTP instead of a link, and `downloadAction` refuses a
typed URL. Splitting archives or chunked range downloads were considered and not built.

One section = `_section.tpl.php`, rendered by the list and by `removeAction`. A row carries
`data-entity="backup:<type>/<file>"`, the badge `data-backup-count="<type>"`, the section
`data-backup-section="<type>"`.

## restore — CLI only, and asymmetric on purpose

```text
php vendor/bin/z77-restore                       lists the archives that carry a dump
php vendor/bin/z77-restore 2026-10-09_170846_full.zip
php vendor/bin/z77-restore /path/from/nas/z77ch.sql
php vendor/bin/z77-restore <source> --yes --keep-tables
```

`Z77\Shared\Backup\RestoreService` reads ONE SQL dump back into the
installation's database; `MysqlRestorer` (the `mysql` client, credentials
through the shared `MysqlDefaultsFile`, never the command line) is the
engine behind `DbRestorerInterface`.

**Why there is no button.** Taking a backup is a read: it runs from cron and has
two frontends. A restore destroys the current state, so it has ONE — the CLI,
where the project root is in front of you and shell access is the authorization
model (ADR-028). The backend surface stops at creating and downloading an
archive. The day that is not enough, the gate is DEBUG + `SUPER_USER` + the
database name typed back, in that order, and not before someone has missed it
while working.

Three safeguards, by design not switchable:

| Safeguard | Why |
|---|---|
| The TARGET is never an argument — host, database and credentials come from `config/client/database.inc.php` (ADR-039) | a `--host` / `--database` switch is what turns a dev tool into the one that reaches production |
| A `db` backup of the current state runs FIRST, and its failure aborts the restore | a restore whose predecessor could not be saved is the one nobody can undo |
| The confirmation is the DATABASE NAME typed back (`--yes` for scripts) | a y/n question is answered by reflex, a name is not |

`--keep-tables` reads the dump on top of what is there; the default drops every
existing table first (`FOREIGN_KEY_CHECKS=0`, so the order does not matter), so
the result IS the archive and not a merge of two schemas — a `mysqldump` file
carries `CREATE TABLE` for what it knows and says nothing about a table that
exists only here.

The source may be an archive of this installation (name resolved through
`BackupHistory`, pattern + type checked) or any `.zip` / `.sql` file on the
machine — the second case is why this exists: a dump from the other computer
arrives as a file. Inside a `.zip` the dump is `database/{name}.sql` (what a
`full` archive carries since 2026-10-09) or the single `.sql` entry (`db`
archives); several candidates with none preferred is refused, not guessed. A
restored dump carries `schema_migration`, so `z77-db` sees the schema as current
— no migration run follows an import.

## cron

```text
# cyon control panel → cron job (daily data backup):
cd /home/USER/public_html/project && php vendor/bin/z77-backup data
```

One line of output per run (cron-mail friendly), exit 0 = ok / 1 = error.
`db` without a configured database prints a note and exits 0, so the same
cron line works on every installation. Authorization model: shell access =
permission — no token, no HTTP (ADR-028).

Since ADR-031 the same three types are also available as JOBS (`backup-data`,
`backup-db`, `backup-full`, declared in `backendConfig`, all served by
`Z77\Shared\Jobs\BackupJob` with the type in the payload). A schedule set in the
backend then runs them through the single `z77-run` cron line, with history and
failures visible on the job screen. `z77-backup` stays for the manual call —
both go through `BackupService`. No backup job ships a `defaultSchedule`: how
often an installation is backed up, and how much disk that costs, is the
operator's call.

A backup job cannot be sliced (`ZipArchive` writes one archive in one call, no
resume point), so a large `full` run overruns the runner's time budget by
design — the job lock stops a second copy, `maxParallel` keeps other jobs
moving.

## one run per type, private files

**One run per type (BACKUP-LOCK-001).** `BackupService::run()` takes a non-blocking
`flock` on `<backupRoot>/.<type>.lock` before it names the archive. The job runner's
per-job lock covers only scheduled runs; the CLI, the backend button and the restore's
safety backup reach `run()` directly, so the coordination lives in the service. A second
run of the same type is refused with `BackupRunningException`: the CLI prints it and
exits 1, the backend shows «Es läuft bereits ein Backup dieses Typs …» as an error, a job
fails with the message, and a restore stops before anything is dropped. Under the lock
the archive name is reserved — a second run within the same second takes the next free
second, so the name format, the history and retention stay unchanged. Every run writes
its own scratch files: `<final>.zip.<random>.sql` (the dump) and
`<final>.zip.<random>.tmp` (the archive before the rename); `sweepOrphans()` matches both
the new and the old names.

**Private at creation (BACKUP-PERMS-001).** The type directories are created `0750`;
the dump and the scratch archive are written under `umask(0077)` (the dump client
inherits it), the finished archive is set to `0640`. The installer writes its secret
files `0640` too ([`installer.md`](installer.md) INST-PERMS-001). When deploy, web and
cron run as different users, they share ONE group that owns `shared/backup` (and
`shared/data`, `shared/config/client`): the group may read the archives, «others» never.
Archives written before 2026-12-12 keep the mode they were created with.

**What an archive carries (BACKUP-SCOPE-001).** Both archive types carry credentials:
a `data` archive holds `backendUsers.json` (password hashes), the member stores, the
ENCRYPTED TOTP secrets AND the keys that decrypt them (`data/framework/auth/totp.key`,
`data/framework/member/totp.key`, `TotpVault`), so the
encryption protects nothing once the archive has left; a `full` archive holds all of
that plus `config/client/` with every secret (database, SMTP, API keys) and the SQL dump.
An archive is stored and transferred like the credentials themselves: never into a
shared folder, a mail or an unencrypted cloud drive; offsite copies encrypted.

## dashboard

`maxAgeDays` (backup policy, `config/client/backup.inc.php`; default 1 — owner 2026-10-22: daily) — after how many days without a new backup of ANY type the backend dashboard shows «Letztes Backup vor N Tagen» (or «Noch kein Backup»), read through `BackupService::maxAgeDays()` / `latest()` by module-backend's `Dashboard\ServiceDashboard` ([ADR-052](../02-decisions/adr-052-backend-dashboard-registry.md)). Visible only to whoever may open the backup screen (SUPER_USER, `canReach()`). Seed-once: an installation whose config predates 2026-10-22 has no key and falls back to 1.

## rules

- When adding backup behaviour → MUST go into `Z77\Shared\Backup\*` (kernel, HTTP-free) so UI and CLI stay two thin frontends over one implementation; MUST NOT put backup logic into the controller or the bin script
- When changing where archives are stored → MUST keep the backup root outside `htmlRoot` (archives contain `data/framework/auth/backendUsers.json`) and MUST keep the recursion guard (backup root excluded from `full`)
- When serving an archive through the browser → MUST keep the `DOWNLOAD_LIMIT_BYTES` guard in both the hub and `downloadAction`; a PHP-streamed body over the host's dynamic-response limit arrives truncated without an error (BACKUP-DOWNLOAD-LIMIT-001)
- When resolving a submitted archive name (download/delete) → MUST go through `BackupHistory::resolvePath()` (pattern + type check); MUST NOT concatenate request input into a path
- When creating the backup root → MUST go through `BackupService::ensureDir()`, which seeds the kernel's deny file (`core/res/htaccess-deny`) as `.htaccess` into the root, seed-once, and fails the run when it cannot (BACKUP-DENY-001); the installer guards `backup/` too (`Install::DENY_DIRS`)
- When a run writes a file beside its archive (the dump, the `.tmp` archive) → MUST give it a per-run name (`<final>.zip.<random>.sql` / `.tmp`, BACKUP-LOCK-001), MUST remove it in `finally` AND leave a dead run's leftover to `sweepOrphans()` (`*.zip*.sql` / `*.zip*.tmp` older than a day, swept at the start of every run — BACKUP-ORPHAN-001); MUST NOT lower the age below the longest possible run
- When touching the run flow → MUST keep every failure a thrown `\RuntimeException` (installer error-model) and MUST keep the `.tmp`-then-rename write so aborted runs leave no listable archive. The one exception is `MysqlDefaultsFile`'s `\InvalidArgumentException` for a value an option file cannot carry (BACKUP-MYSQL-OPTIONS-001) — `BackupController`, `BackupJob` and `z77-backup` / `z77-restore` MUST catch it next to `\RuntimeException`
- When adding a database engine → MUST implement `DbDumperInterface`; credentials MUST NOT appear on the command line (process list) — use a defaults file or environment, like `MysqlDumper`
- When the dump needs the connection → MUST take it from `config/client/database.inc.php` (`BackupService::fromProjectRoot()` reads it through `ConfigLocator` with the project root passed explicitly, next to the backup config); MUST NOT add host, database name or credentials to `backup.inc.php` — the `dump` block records only the binary and a deviating backup user (Rule 2, ADR-039 decision 4)
- When `mysqldump` is not found → MUST put its directory on the machine's PATH (Windows: `C:\Program Files\MariaDB 10.6\bin`, user PATH is enough for `php -S`; cyon has it); MUST NOT write a machine path into `dump.mysqldump` of `config/client/backup.inc.php` — the working copy and its config are synced across machines, the binary's location is not (BACKUP-DUMP-PATH-001). The config key exists for a host where the binary is reachable only by path, never for a dev machine
- When changing what `full` packs → MUST keep the dump inside the same archive (`database/{name}.sql`, through `ZipArchiver::zipDirectory()` `$extraFiles`) whenever a database is configured, and MUST keep a dump failure fatal for the run — a full archive without the database restores a project that looks complete and has lost its invoices
- When adding a CLI entry that names an archive → MUST set the time zone from `config/vendor/bootstrap.inc.php` `timeZone` (as `z77-backup` does) before the first `date()` — retention reads the name, and a booted frontend stamps it in the installation's zone (BACKUP-TZ-001)
- When exposing backup actions in the backend → MUST keep every action `AuthRole::SUPER_USER` (the archive IS the user store) and mutations Fetch-POST (global CSRF) + per-archive entity token
- When adding another CLI task → MUST follow ADR-028 (own `bin/` script in the owning package, Composer `bin`, boot only what it needs)
- When changing what a `data` or `full` archive contains → MUST keep `data/framework/jobs` excluded (`BackupService::DATA_EXCLUDES`, applied to both types and NOT configurable); it is transient runtime state and it changes while the archive is being written (BACKUP-JOBS-001)
- When changing what a `data` or `full` archive contains → MUST keep `data/framework/import` excluded (`BackupService::DATA_EXCLUDES`, same standing): the import staging area and persisted import plans are transient — restored elsewhere they would resurrect a half-decided import against data that no longer matches its fingerprints ([`import.md`](import.md))
- When changing what a `data` or `full` archive contains → MUST keep `data/dms/zips` excluded (`BackupService::DATA_EXCLUDES`, same standing): ZIP bundles of the Drive are personal manifests with an expiry, rewritten while a job counts their checksums, and nothing is lost by leaving them out, a bundle is made again in a click ([`documents.md`](documents.md) DMS-ZIP-001)
- When a directory must stay out of every full archive for a reason that is not the operator's to weigh (personal data with a retention promise — `logs/stats`) → MUST add it to `BackupService::FIXED_EXCLUDES` (appended in code, unconditionally); MUST NOT put it into `DEFAULT_EXCLUDES` / `backup.default.inc.php` alone — that is a seed-once copy and never reaches an existing installation (BACKUP-LIB-001, twice)
- When changing what retention keeps → MUST go through `RetentionPolicy` (pure names-in/names-out, so `tests/backup-retention.php` can replay timelines) and MUST preserve the late-discovery property: some kept archive predates a mistake that is N days old; MUST NOT let any retention config delete the just-written archive (the newest name always survives — asserted in the harness)
- When touching the archive walk → the descent MUST stay PATH-BASED (`scandir` + `is_dir`) and MUST keep the realpath visited set next to it — the pair in `ZipArchiver::addTree()`. MUST NOT swap it back to `RecursiveDirectoryIterator`: without `FOLLOW_SYMLINKS` a linked directory is a silent leaf, and WITH the flag a Windows junction still is (its directory entry reports type «unknown» — measured, BACKUP-SYMLINK-001). Following without the set recurses forever on a cycle; the set without following changes nothing
- When adding a directory of disposable runtime state → MUST follow ADR-034: put it under `var/` (page cache, release switches, throttle counters live there) and MUST NOT add it to `fullExcludes` — the whole `var` tree is already named, and a second entry would only start the maintained-list problem again (BACKUP-LIB-001). The test is «may this be deleted while the installation is serving requests?»; if no, it does not belong under `var/` and the decision is its location, not its exclude.
- When choosing the level under `var/` → state that describes THIS release's code or THIS door's behaviour MUST be release-local (`var/cache`, `var/state`); state that must survive a release switch MUST go under `var/lib` (a signpost into `shared/var/lib`) — ADR-035. Both stay inside the excluded tree either way.

- When adding an entry point that takes a backup (CLI, button, job, a safety backup before a destructive step) → MUST go through `BackupService::run()`, which holds the type lock (BACKUP-LOCK-001); MUST NOT build an archive past it, and MUST report `BackupRunningException` as «already running», not as a failure of the archive
- When naming a new archive → MUST reserve it under the type lock (`reserveArchivePath()`); MUST NOT change the name format — history, download/delete and retention read the time from the name
- When restoring from a ZIP → MUST prove the extracted dump complete (bytes copied, `fflush`/`fclose`, size and CRC32 against the entry) BEFORE the restorer runs, and MUST delete the file on any miss (BACKUP-RESTORE-VERIFY-001); MUST NOT accept «non-empty» as complete — the restorer drops every table first
- When writing a backup file → MUST create it private (dump and scratch archive under `umask(0077)`, archive `0640`, directories `0750`, BACKUP-PERMS-001); MUST NOT widen a mode for convenience — a different identity gets access through the shared group
- When following links in the archive walk → MUST check the RESOLVED target of every file and directory against the allowed roots (project root + the release layout's `shared/`) and MUST apply the excludes to the resolved target as well as to the name (BACKUP-SYMLINK-002); MUST NOT add a root that is not part of the installation
- When writing a value into a mysql option file → MUST go through `MysqlDefaultsFile::encode()` (double-quoted, `\` → `\\`, `"` → `\"`) and MUST refuse a control character before any client runs (BACKUP-MYSQL-OPTIONS-001); MUST NOT write a value unquoted
- When handing an archive to someone or something (download, SFTP, offsite copy) → MUST treat it as credentials (BACKUP-SCOPE-001): both types carry secrets, the `data` archive the TOTP data AND its key
- When exposing restore → MUST keep it CLI-only (`bin/z77-restore`, `RestoreService`); MUST NOT add a backend action for it without the DEBUG + `SUPER_USER` + typed-database-name gate, and MUST NOT give the CLI a `--host` / `--database` / `--user` switch: the target is `config/client/database.inc.php`, always (see «restore»)
- When changing the restore flow → MUST keep the safety `db` backup in front of it and MUST keep its failure fatal; MUST NOT make the dropping of existing tables the non-default (a merge of two schemas looks like a successful restore)
- When adding a database engine to the restore path → MUST implement `DbRestorerInterface` and MUST pass credentials through `MysqlDefaultsFile`-style defaults files (never argv, process list); the dumper's rule applies unchanged
- When a restore needs the `mysql` client → MUST resolve it via PATH (`dump.mysql`, default `mysql`), same rule and same reason as `mysqldump` (BACKUP-DUMP-PATH-001)

## known issues

- **BACKUP-RESTORE-VERIFY-001** — resolved 2026-12-12 (external review [EXT-OPS-01](../03-development/external-review/findings/09-install-cli-jobs-backup.md), owner decision). Don't assume a non-empty extracted dump is a complete one: `RestoreService` discarded the result of `stream_copy_to_stream()` and accepted any non-empty file, and the default restorer drops every table before it reads the dump — a full temp volume or a read error left a prefix that replaced the database. Now `extractVerified()` checks the bytes copied, `fflush`/`fclose`, the size on disk against the entry's `size` and the CRC32 (`hash_file('crc32b')`) against the entry's `crc`; any miss deletes the temporary file and throws «Restore refused, nothing was dropped …». Verified: `tests/backup-restore.php` «restore verifies the extracted dump» (written, not run yet).
- **BACKUP-LOCK-001** — resolved 2026-12-12 (external review [EXT-OPS-02](../03-development/external-review/findings/09-install-cli-jobs-backup.md), owner decision). Don't assume the job lock serialises backups: it covers scheduled runs only, while the CLI, the backend and the restore's safety backup called `run()` directly, and every process derived the same scratch dump, temporary ZIP, final ZIP and sidecar from the type and the second — two runs in one second could truncate or publish each other's files. Now one `flock` per type in the backup root (refused: `BackupRunningException`), the final name reserved under it (next free second), per-run scratch names. Verified: `tests/backup-restore.php` «backup lock and scratch files» (written, not run yet).
- **BACKUP-PERMS-001** — resolved 2026-12-12 (external review [EXT-OPS-03](../03-development/external-review/findings/09-install-cli-jobs-backup.md), owner decision). Don't assume the host's umask keeps a dump private: the backup directory was created `0775` and the dump beside the archive inherited the umask (`0644` under `0022`). Now directories `0750`, dump and scratch archive under `umask(0077)`, archive `0640`. Windows knows no group/other bits; there the modes are no-ops. Existing archives keep their mode — see pending. Verified: `tests/backup-restore.php` «backup permissions» (POSIX only; written, not run yet).
- **BACKUP-SYMLINK-002** — resolved 2026-12-12 (external review [EXT-OPS-04](../03-development/external-review/findings/09-install-cli-jobs-backup.md), owner decision). Don't assume following links stays inside the installation: BACKUP-SYMLINK-001 followed every link, so a link to a neighbouring directory the backup user can read put another application's data into the full archive, and an excluded tree reached under a second name evaded its exclude. Now containment on resolved paths (project root + the layout's `shared/`), excludes on resolved targets too, skipped names in the sidecar. A development checkout that links a package directory from outside the project (other than through `vendor/`, which is excluded by name) now finds it in `skipped_outside` instead of the archive. Verified: `tests/zip-archiver-symlinks.php` 6–9 (written, not run yet).
- **BACKUP-MYSQL-OPTIONS-001** — resolved 2026-12-12 (external review [EXT-OPS-06](../03-development/external-review/findings/09-install-cli-jobs-backup.md), owner decision). Don't assume the option file hands the client the configured password: only `"` was escaped and host/user went unquoted, while the MySQL/MariaDB reader interprets `\n`, `\t`, `\s`, `\\` … and ends a value at a line break — a valid password with a backslash sequence failed in `mysqldump`/`mysql` while the application connected fine. Now one encoder for every value (double-quoted, `\` and `"` escaped); a control character is refused with `\InvalidArgumentException` before any client runs. Verified: `tests/backup-restore.php` «mysql option file» (written, not run yet; no real client run).
- **BACKUP-SCOPE-001** — documented 2026-12-12 (external review, challenge «Full archive scope» in [09-install-cli-jobs-backup](../03-development/external-review/findings/09-install-cli-jobs-backup.md), owner decision). Don't assume a `data` archive is harmless because the TOTP secrets in it are encrypted — the key is in the same archive. Both types carry credentials (see «one run per type, private files»). `.git`, `.vscode`, `.claude` are default excludes of the full archive (`BackupService::DEFAULT_EXCLUDES` and the seed `backup.default.inc.php`); seed-once, so an existing installation adds them by hand (pending). Encrypting archives at creation was considered and not built.

- **BACKUP-DENY-001** — resolved 2026-12-11 (security verification). Don't assume `backup/` is guarded like `data/`: it held the archives (password hashes, mail credentials, the SQL dump) beside `data/` in the project root without a deny file — a document root pointing at the project root served them. Now `BackupService::ensureDir()` seeds the deny `.htaccess` into the backup root on every run (seed-once; a write failure fails the run), and `backup` is in the installer's `DENY_DIRS` (seeded there only when the directory exists at install time). Only where `.htaccess` is honoured; the correct document root stays the defence (installer.md INST-DENY-001). Verified: `tests/backup-restore.php` «backup run guards» (not run).
- **BACKUP-ORPHAN-001** — resolved 2026-12-11 (security verification). Don't assume a killed run cleans up: the dump `…zip.sql` and the `.tmp` archive are removed in `finally`, which a timeout, an OOM or a deploy never reaches — the whole database lay in plain text in `backup/<type>/`, invisible to the history and to retention. Now every run sweeps `*.zip.sql` / `*.zip.tmp` older than a day (`ORPHAN_AGE_SECONDS`) from its type directory first; a run in progress keeps its own. Dumping under `var/` instead was rejected: the orphan would still lie there, outside any deny file. Verified: `tests/backup-restore.php` «backup run guards» (not run).

- **BACKUP-UI-ACTIONS-001** (2026-10-10, ADR-049 revision / ADR-047 addendum): the dialogs carry their actions in the shared row `partials/modalActions` — the ⋮ hub its «Schliessen» under the header (the hub is a context menu since MENU-001, 2026-10-22), the delete confirm (no input field) at the bottom (`end`, placed AFTER the body). No action reloads the screen any more: «Daten sichern» answers `replace-html` of the type's section (`_section.tpl.php` — the new row, the count, and archives the retention pruned in the same run); the delete answers `removeRow` + the section count (`update-text`), or the re-rendered section when it empties. core.js wires the ⋮ of rows a command brings in (FETCH-ROW-001). Don't assume the split menu of the action cell closes by itself after a run — it used to vanish with the reload.
- **RESTORE-001** — built 2026-10-09. **The way back exists, and it is not a button.** `RestoreService` + `MysqlRestorer` + `bin/z77-restore` read one dump into the configured database: safety `db` backup first (failure aborts), existing tables dropped unless `--keep-tables`, confirmation by typing the database name (`--yes` for scripts), source = an archive of this installation or any `.zip`/`.sql` path. Written for the case in `docs/_local/handoff-2026-10-09-*`: a dump travels from one machine to the other and `mysql -u … < dump.sql` plus «unpack the zip by hand» was the only way in. The backend has NO restore action — deliberately (see «restore»); the owner's reservation that a restore button is the most dangerous action in the installation is the reason, and it stands until working with the CLI shows it is missing. Verified: `tests/backup-restore.php`, 22 checks (source resolution incl. refusals, which `.sql` is taken out of a `full` / `db` archive, `--keep-tables` and the binary reaching the restorer, empty dump, several candidates, temp-file cleanup, listing) — the DATABASE step is faked there, since it needs a running MariaDB. Live: the listing was exercised against z77.ch (3 archives, target `z77ch`); **a real restore has NOT been run yet** — PC 2 has no MariaDB, and `z77-backup db` fails there for the same reason, so the engine step waits for the machine setup in the handoff.

- **BACKUP-LIB-001**: don't assume a changed default reaches an existing installation. `fullExcludes` used to name `lib/cache` instead of `lib`, so when the throttle counters moved to `lib/throttle` (2026-08-25) they were back inside every full archive. `config/client/backup.inc.php` is seed-once — the installer writes it once and NEVER overwrites it — so changing `DEFAULT_EXCLUDES` and `backup.default.inc.php` only fixes installations that do not exist yet. Every existing installation carries its own copy and needs the line edited by hand; the client installations of that time are done — working copies AND servers, 2026-08-25, nothing open. This is the general shape, not a one-off: any seed-once default that changes needs a per-installation pass, and the change is silent until someone opens an archive and finds what should not be in it. **It happened again on 2026-09-01 (ADR-035):** the tree was renamed `lib` → `var`, so every installation whose seed-once `config/client/backup.inc.php` still says `lib` now excludes a directory that does not exist and archives all of `var/` instead. Same manual pass, working copies AND servers; `.releases/check.php` warns about it since. Two occurrences make the shape clear: a seed-once default is a copy, and a copy does not follow.

- **BACKUP-SYMLINK-001** — resolved 2026-08-28. Don't assume a directory walk sees what `is_dir()` sees. The old `RecursiveDirectoryIterator` walk treated a linked directory as a silent leaf — `hasChildren()` answered from the LINK view (no descend), `isFile()` from the TARGET view (not a file) — so a full backup of a release layout archived the code and dropped everything behind `data/`, `config/`, `logs/`, `public/media` and `public/storage`: no error, no hint, `status: ok` in the sidecar. Found on cyon while measuring the release structure; the «Daten» type was never affected (there the link is the SOURCE argument, which path resolution follows on open). Fixed by replacing the iterator with the explicit path-based descent + realpath visited set (see rules). `FOLLOW_SYMLINKS` alone was tried first and is NOT enough: a Windows junction reports directory-entry type «unknown», and the flag consults exactly that. Verified: `tests/zip-archiver-symlinks.php`, 9 checks — flat tree and linked tree produce the identical name set, excludes apply behind links, a twice-linked tree packs once, a cycle terminates, a dangling link is skipped.
- **BACKUP-DB-001** (2026-09-21, ADR-039): don't assume the `db` type reads a `database` block from `config/client/backup.inc.php` any more — the connection moved to `config/client/database.inc.php`, one file for the Doctrine driver and the dump. A leftover `database` array in the backup config makes the `db` type throw (naming the move) rather than dump a database nobody maintains there — `data` and `full` run regardless; `'database' => null`, the seeded default, is ignored. No installation had a `db` backup configured at the move; a future one is migrated by hand — the same seed-once shape as BACKUP-LIB-001.
- **BACKUP-DUMP-PATH-001** (2026-10-09): don't assume `'mysqldump' => 'mysqldump'` finds the binary on a Windows dev machine — the MariaDB MSI does not put `bin\` on the PATH, and the `db` type failed with «mysqldump nicht gefunden» on z77.ch while the connection itself was read correctly. The first fix — the absolute path in `config/client/backup.inc.php` — was wrong by shape: that file travels with the synced working copy, so the next machine inherits a path that is right only here. Resolved by the PATH rule above; the config stays the seeded default on every installation. A dev machine that has not done the PATH step fails loudly, not silently.
- **BACKUP-TZ-001** — resolved 2026-10-09. Don't assume `z77-backup` and the backend name an archive from the same clock. The CLI boots nothing, so `date()` ran in php.ini's zone (UTC on a stock install) and the archive was named two hours behind the backend's — `last`/`daily` retention compares names, not mtimes, and would have treated the two as if they were one clock. Fixed in the bin script: `timeZone` from `config/vendor/bootstrap.inc.php` is set before the run. `BackupJob` was never affected — `z77-run` boots the kernel.
- **BACKUP-JOBS-001**: don't assume a data backup may contain `data/framework/jobs` — it must not, for two independent reasons. It is transient runtime state, so a restore would resurrect a queue of work from whenever the archive was taken (same argument that keeps a running job out of systemConfig, [`bootstrap.md`](bootstrap.md)). And it MOVES mid-archive: `ZipArchive` reads file contents at `close()`, not at `addFile()`, so `queue.json` being rename-replaced by the very backup job that is running fails the whole archive with `ZipArchive::close(): Read error`. Found 2026-08-07 when the backup types became jobs; fixed via `DATA_EXCLUDES`, applied to `data` and appended unconditionally to `fullExcludes` (the configured list is the operator's, this entry is not).

## pending

- **Add `.git`, `.vscode`, `.claude` to every existing installation's `fullExcludes`** (BACKUP-SCOPE-001, 2026-12-12): `config/client/backup.inc.php` is seed-once, the new defaults reach only new installations — working copies AND servers, by hand (the BACKUP-LIB-001 pass). Owner question: should they rather be `FIXED_EXCLUDES` (appended in code, reach every installation, but the operator can no longer take one back)?
- **Tighten the modes of existing installations** (BACKUP-PERMS-001 / INST-PERMS-001, 2026-12-12): archives, `config/client/*.inc.php`, `backendUsers.json` and a pending `SETUP_TOKEN` written before 2026-12-12 keep the mode they were created with. One-time `chmod` per server (`find shared/backup -type f -exec chmod 640 {} +`, `chmod 750` on the directories, `chmod 640` on the config files) — or a check in `.releases/check.php`; not built.

- **Run a real restore once** (RESTORE-001): `php vendor/bin/z77-restore <db archive>` against z77.ch, then `z77-db` must report the schema as current and the backend must come up. Needs a machine with MariaDB (PC 2 had none on 2026-10-09; a local `z77ch_main` answered `z77-db status` on 2026-11-12). Not run yet as far as git shows.

## see also

- [`../02-decisions/adr-028-cli-entry-point.md`](../02-decisions/adr-028-cli-entry-point.md) — why a dedicated Composer-bin binary per CLI task
- [`../02-decisions/adr-031-job-queue-and-cron-runner.md`](../02-decisions/adr-031-job-queue-and-cron-runner.md) — the job queue the three backup types are scheduled through
- [`../02-decisions/adr-034-disposable-runtime-state-under-lib.md`](../02-decisions/adr-034-disposable-runtime-state-under-lib.md) — why the tree is excluded as a whole, and the three-category test that decides what may live there (the directory itself is `var/` since ADR-035)
- [`../02-decisions/adr-035-release-local-runtime-state-under-var.md`](../02-decisions/adr-035-release-local-runtime-state-under-var.md) — the `lib/` → `var/` rename and the release-local split; the seed-once problem below applies to it a second time
- [`stats.md`](stats.md) — `logs/stats`, the one fixed exclude below `logs/`: raw statistics lines with a seven-day retention promise, and the transition of files written before 2026-09-23 (STATS-008)
- [`security.md`](security.md) — role gate + storage placement of the archives
- [`installer.md`](installer.md) — `writeBackupConfig()` seed-once config
- [`backend.md`](backend.md) — group/controller conventions the backup surface follows
