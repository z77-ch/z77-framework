# Findings — 09 install-cli-jobs-backup

Reviewer: Codex / GPT-6, date: 2026-12-12, commit: `166efc18`

Static review of the working tree. No setup, restore, deploy, HTTP probe or test harness was run. Host permissions, PHP configuration and remote filesystem behavior were not measured.

## Findings

### EXT-OPS-01 — Restore can accept a partially extracted SQL dump

- **Severity:** high
- **Location:** `packages/kernel/shared/src/Backup/RestoreService.php:172`, `:185`, `:253–279`; `packages/kernel/shared/src/Backup/MysqlRestorer.php:32`, `:44–55`.
- **What is wrong:** The restore discards the result of `stream_copy_to_stream()` and accepts any nonempty output file. It has the ZIP entry metadata available but does not verify that the extracted dump is complete before passing it to the restorer. The default restorer drops existing tables before importing.
- **Attack / failure scenario:** A full temporary volume or a read failure leaves a nonempty prefix of a dump. A subsequent restore can replace current tables with a partial snapshot. If the prefix ends at a statement boundary, the database client's status alone need not reveal the loss. The default safety backup offers a recovery copy if it succeeded.
- **Suggested fix:** Verify a successful complete copy against the entry size and integrity information, check flush and close, and delete the incomplete temporary file on every failure before invoking MySQL.
- **Confidence:** certain for the missing check and destructive ordering. The result of any particular partial import depends on the dump and client.

### EXT-OPS-02 — Independent backup entry points share filenames within the same second

- **Severity:** high
- **Location:** `packages/kernel/shared/src/Backup/BackupService.php:155–183`, `:279–285`, `:309–322`; `packages/kernel/shared/src/Backup/ZipArchiver.php:61`, `:157`, `:178–186`; `packages/module-backend/src/Ui/Controllers/Service/BackupController.php:93`; `packages/kernel/bin/z77-backup:91`; `packages/kernel/shared/src/Backup/RestoreService.php:181–182`.
- **What is wrong:** The archive name depends only on backup type and wall-clock time to the second. Every process derives the same SQL scratch file, temporary ZIP, final ZIP and metadata paths. The runner's per-job lock does not cover the direct CLI, manual backend runs or the safety backup taken by restore.
- **Attack / failure scenario:** A scheduled backup and a restore safety backup of the same type start in the same second. One process can truncate, publish or remove files the other process still uses. The final archive and its metadata can describe different runs, and the safety backup cannot be relied on as a distinct snapshot.
- **Suggested fix:** Coordinate publication and retention per type in the shared backup root. Reserve a unique final identity for each run and give each run its own private scratch files. Preserve history support for existing archive names.
- **Confidence:** certain for the shared paths and separate entry points. The resulting files depend on interleaving.

### EXT-OPS-03 — Setup tokens and credential files inherit host permissions

- **Severity:** high
- **Location:** `packages/kernel/core/src/Installer/Install.php:2143`, `:2204–2210`, `:2436–2445`; `packages/kernel/shared/src/Backup/BackupService.php:279`, `:309`, `:408`.
- **What is wrong:** The setup token, interactive backend user store and installer-generated config use a generic file writer without a private creation mode. The backup directory uses `0775` subject to the umask, and the SQL scratch file is created beside the archive without an application-enforced private mode.
- **Attack / failure scenario:** Under a Unix umask of `0022`, a newly created token file written by the generic writer can be readable by unrelated local users if its parent directories allow traversal. While setup is pending this exposes the credential required to claim the first admin account. Config files with populated secrets and database dumps require the same protection.
- **Suggested fix:** Establish restrictive permissions at creation for secret files and backup scratch space. Document the dedicated group and permissions when deploy, web and cron run under separate identities. Include existing installations in the permissions check.
- **Confidence:** certain for the generic writer. Effective access depends on the filesystem, ACLs, umask and parent directories.

### EXT-OPS-04 — A linked backup entry can pull in files outside the installation

- **Severity:** medium
- **Location:** `packages/kernel/shared/src/Backup/ZipArchiver.php:63–73`, `:105–143`; `packages/kernel/shared/src/Backup/BackupService.php:305–319`; `docs/topics/backup.md` (BACKUP-SYMLINK-001).
- **What is wrong:** The archive walk uses resolved directory paths to prevent cycles. It does not check containment for resolved file or directory targets. Excludes apply to the name in the archive, so a second name for an excluded tree can also evade the exclusion. Following declared release links into `shared/` is required.
- **Attack / failure scenario:** A project contains a symlink or junction to a neighboring directory that the backup identity can read. A full archive can include data belonging to another application, and that data can then leave the host with the archive.
- **Suggested fix:** Keep support for the release layout and explicitly allow the resolved project tree and the declared shared stores. Use a component-aware boundary check for both files and directories and apply sensitive exclusions to real targets as well as archive names.
- **Confidence:** certain for the missing containment check. Access to data outside the intended tree requires a link and filesystem read permission.

### EXT-OPS-05 — Deployment config paths are trusted beyond their declared roots

- **Severity:** medium
- **Location:** `.releases/lib.php:271–298`, `:318`, `:341–346`; `.releases/deploy.php:46`, `:80–83`, `:116–134`, `:213–244`, `:258–264`.
- **What is wrong:** The config loader converts `shared` and `release_dirs` entries to strings without validating their path components. Packaging checks whether each local directory exists, and remote linking quotes values as shell arguments, yet neither constrains the resolved paths to its intended tree. The configured regex supplies the full-match behavior for the release name. A separate diagnostic embeds raw config values in remote shell source.
- **Attack / failure scenario:** A typo in developer-maintained config can pack a directory outside the checkout or cause the link step to act outside the selected release. Shell quoting protects the link arguments from shell parsing, while the filesystem still resolves parent components and existing links.
- **Suggested fix:** Validate all configured path lists before packaging or contacting the remote host. Reject noncanonical relative components and collisions in shared store names, enforce an independently safe release-name component, verify containment on both machines, and pass diagnostic text to the shell as data.
- **Confidence:** certain for the missing checks. Remote effects depend on config, path layout and deploy account permissions.

### EXT-OPS-06 — MySQL option files can change valid credentials during serialization

- **Severity:** medium
- **Location:** `packages/kernel/shared/src/Backup/MysqlDefaultsFile.php:19–31`; `packages/kernel/shared/src/Backup/MysqlRestorer.php:41–57`.
- **What is wrong:** The writer escapes double quotes in the password and writes host and user unquoted. MySQL interprets backslash escapes in values and treats physical line breaks as option-file syntax. [MySQL option-file syntax](https://dev.mysql.com/doc/refman/8.4/en/option-files.html#option-file-syntax)
- **Attack / failure scenario:** A valid password contains a literal backslash sequence. The application connects with the configured password, while the backup or restore client receives a different value and cannot authenticate. Raw line breaks can also produce an invalid option file.
- **Suggested fix:** Serialize all string fields using one option-file encoder, or reject unsupported input explicitly before invoking the client. Check MySQL and MariaDB compatibility for supported punctuation and control characters.
- **Confidence:** certain for the serialization mismatch with the documented MySQL grammar. No database client was run.

## Challenges to decisions

- **Installation-wide DEBUG.** Restricting the switch to SUPER_USER governs who can enable it. Public requests still receive traces while it is enabled, and trace arguments depend on PHP's settings and annotations. The SMTP transport is a sensitive boundary. Keep argument values out of public errors and make detailed diagnostics available through an authenticated channel. This is separate from the already recorded pre-bootstrap issue SEC-002.
- **Full archive scope.** A full backup intentionally includes the project tree, and a data archive may hold both encrypted TOTP data and its keys. A default full archive can include local dotfiles and workspace metadata. Consider documenting that both archive types carry credentials and explicitly excluding development metadata or encrypting exported backups.
- **Job payload precedence.** Registry payload defaults deliberately sit below a queued entry's payload. Backup type and cleanup settings are operational policy. Keep these fields outside request-derived payloads and consider validating allowed overrides by job and enqueue source.
- **Wrong document root.** The documented primary control is routing the site to `public/`. With the project root served, a web server that ignores the deny files can expose data, backups, logs and installation state. Standalone PHP under vendor can bypass framework routing if the file is executable and its own bootstrap succeeds. The seeded public rewrite rules do not provide a general dotfile or backup-copy deny policy. The nginx equivalent is already tracked.

## Checked and fine

- The normal first-admin path checks CSRF, compares the token, atomically renames and rechecks the claimed file, then checks for a user again before persisting. A killed request holding the claim follows the documented fail-closed recovery via the installer. The installer checks file existence, whereas setup queries the user store, so a deliberately emptied store and a surviving token require operator attention.
- `z77-run`, `z77-backup`, `z77-restore` and the seeded cron wrapper check for CLI. The backend job and import actions examined enqueue work with empty payloads. The manual backup route invokes the shared backup service directly by design.
- Claim and per-job `flock` locks live in shared `data/` across releases on a filesystem with working lock semantics. A running job holds the lock through the switch. Reclaim requires both an old running entry and a free job lock.
- A subsequent backup of the same type sweeps SQL and ZIP scratch files older than the documented cutoff. The backup root has a seeded Apache deny file. Neither mechanism supplies filesystem permissions or a cleanup schedule when that backup type never runs again.
- Restore writes the chosen ZIP stream to a generated temporary path, so the entry name does not select the output path. Import staging validates a basename and uses its own lock.
