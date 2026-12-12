# installer

2026-12-12

## entry

1. `packages/kernel/core/src/Installer/Install.php` — Composer post-install script; static `run()` is the entry point
2. `skeleton/composer.json` — project template, single source of truth for skeleton configuration
3. `packages/kernel/core/src/Config/bootstrap.default.inc.php` — default bootstrap config template

## file map

SOURCE=/packages/kernel/core/src/Installer/Install.php
SOURCE=/packages/kernel/shared/src/Auth/FirstAdminSetup.php
SOURCE=/packages/kernel/core/res/CLAUDE.project.md
SOURCE=/packages/kernel/core/res/htaccess-deny
SOURCE=/packages/kernel/core/cron/run.php
SOURCE=/packages/kernel/core/src/Config/bootstrap.default.inc.php
SOURCE=/packages/kernel/core/src/Config/moduleManager.default.inc.php
SOURCE=/packages/kernel/core/src/Config/systemConfig.default.inc.php
SOURCE=/packages/kernel/core/src/Config/database.default.inc.php
SOURCE=/packages/kernel/core/src/Config/auth.default.inc.php
SOURCE=/packages/kernel/core/src/Config/i18n.default.inc.php
SOURCE=/packages/kernel/core/src/Config/backup.default.inc.php
SOURCE=/packages/kernel/core/src/Config/mail.default.inc.php
SOURCE=/packages/kernel/core/public/index.php
SOURCE=/packages/kernel/core/public/.htaccess
SOURCE=/packages/kernel/core/data/framework/routing/navigation.default.json
SOURCE=/packages/kernel/core/data/framework/routing/navigation.d/kernel.json
SOURCE=/packages/kernel/shared/src/Import/NavigationSeeds.php
SOURCE=/tests/navigation-seeds.php
SOURCE=/tests/installer-starter-content.php
SOURCE=/packages/kernel/core/data/framework/seo/metadata.default.json
SOURCE=/skeleton/composer.json
SOURCE=/tests/fresh-install-setup.php
SOURCE=/tests/installer-admin-prompt.php
SOURCE=/tests/installer-asset-publish.php
SOURCE=/tests/installer-asset-cleanup.php
SOURCE=/tests/installer-module-tree.php
RUNTIME=/skeleton/var/state/published-assets.json

## mental model

Runs as a Composer post-install/post-update hook. Reads `extra` config from `composer.json`, scans all installed packages for those matching `frameworkPrefix` (Z77), processes only those. For each match: project directories are created, public assets copied, config files written (regenerated every install), and data files seeded (written once — never overwritten).

- Published public files carry a **publication record** (`var/state/published-assets.json`): the sha1 each file had when the installer wrote it. It is what separates «untouched since we published it» (refreshed silently on the next install, and deleted when the packages drop it) from «edited in this project» (never written and never deleted without consent) — INST-ASSET-DIFF-001 / INST-ASSET-002, [ADR-046](../02-decisions/adr-046-publication-record-for-public-files.md). It covers `res/assets` plus the entry files `index.php` and `.htaccess`, not the branding files.
- All failures throw `\RuntimeException` — no silent errors. Deliberately non-fatal (reported, the install goes on): a missing `CLAUDE.md` or deny template, a failed docs install, a refused `rmdir()` while pruning.
- `skeleton/composer.json` is the single source of truth for project configuration.
- `run()` is static (Composer requirement); creates `new self($event)` internally → instance pattern, no global state.

## entry point

```json
"scripts": {
    "post-install-cmd": ["Z77\\Core\\Installer\\Install::run"],
    "post-update-cmd":  ["Z77\\Core\\Installer\\Install::run"]
}
```

## execute() steps

| # | Method | Purpose |
|---|---|---|
| 1 | `loadConfig()` | merge `composer.json` extra with defaults |
| 2 | validate `frameworkPrefix` / `modulePrefix` | throw `\RuntimeException` if missing |
| 3 | `buildPaths()` | override paths first, vendor paths second (CE principle) |
| 4 | `copyFiles()` | `loadPublishedAssets()` reads the record (both modes). Then `public/` entry files (`core/public/`) → project web root + `recordEntryFiles()` — **first install only** (`public/` absent; ADR-024). On update (`public/` present) instead: `reportAssetDrift()` sorts the shipped assets into refreshable / changed / new (ADR-025) |
| 4b | `reportEntryFileDrift()` | update only: the same classification for `public/index.php` and `public/.htaccess` (INST-ASSET-ENTRY-001) |
| 4c | `deployUndisputedAssets()` | update only: write every file still byte-identical to the publication record, plus every file that is absent AND unrecorded — **no prompt, interactive and non-interactive alike** (INST-ASSET-DIFF-001). Saves the record in a `finally`, so an abort mid-loop still records what was written |
| 4d | `unpublishDroppedAssets()` | update only, the reverse direction (INST-ASSET-003): DELETE every published file the walked packages no longer ship while it is still byte-identical to the publication record, drop its record entry, prune the emptied dirs. No prompt — our own untouched copy is not a decision. Saves the record in a `finally` |
| 5 | `createDirectories()` | override dirs, moduleTree, logs (always) + publicAssetTree asset copy (**first install only**; every copied file enters the publication record) |
| 6 | `seedCronEntry()` | seed `cron/run.php` from the kernel template — **seed-once**: the cron entry for hosts whose panel takes one command and no `cd` (the starter `chdir()`s into the project and hands over to `vendor/bin/z77-run`), see [`jobs.md`](jobs.md) |
| 6b | `migrateConfigSplit()` | one-time flat→split migration (ADR-036): flat generated files deleted (rewritten below), flat seed-once files RENAMED into `config/client/` so hand edits survive; no-op on a split layout |
| 7 | `writeBootstrapConfig()` | → `config/vendor/bootstrap.inc.php` (ADR-036: generated tier) |
| 8 | `writeModuleManagerConfig()` | → `config/vendor/moduleManager.inc.php` |
| 9 | `writeAuthConfig()` | → `config/client/auth.inc.php` — **seed-once**: skipped if it already exists (INST-CONFIG-001) |
| 10 | `writeI18nConfig()` | → `config/client/i18n.inc.php` — **seed-once**: skipped if it already exists (INST-CONFIG-001) |
| 11 | `writeBackupConfig()` | → `config/client/backup.inc.php` — **seed-once**: backup policy (retention, excludes, dump settings), see [`backup.md`](backup.md) |
| 12 | `writeMailConfig()` | → `config/client/mail.inc.php` — **seed-once**: mail transport + sender identity (`enabled=true`, `transport='mail'`, empty `fromAddress` to fill per project), see [`mail.md`](mail.md) |
| 13 | `writeSystemConfig()` | → `config/client/systemConfig.inc.php` — **seed-once**: installation identity (`canonicalBaseUrl`, `baseCurrency`), NOT fed from `composer.json` (ADR-030). `canonicalBaseUrl` is seeded EMPTY (no default is possible): the setup and the backend work without it, frontend pages and mail links answer 500 until it is set (INST-FRESH-001) |
| 13b | `writeDatabaseConfig()` | → `config/client/database.inc.php` — **seed-once**: the ONE database connection (host, port, name, user, password; empty `name` = no database), read by the Doctrine driver and the `db` backup; like systemConfig NOT fed from `composer.json` (ADR-039 decision 4), see [`persistence-doctrine.md`](persistence-doctrine.md). Seeded `host` = `localhost` (Unix socket on Linux; on Windows set `127.0.0.1` by hand — DOCTRINE-HOST-001) |
| 14 | `writeFileFinderConfig()` | → `config/vendor/fileFinder.inc.php` |
| 15 | `writeDataFiles()` | seed `data/*.json` from EVERY installed framework package's data roots (skip if already exist; INST-SEED-001) — EXCEPT starter content (`STARTER_DATA_DIRS` = `content`): written only while `data/content/` is absent, i.e. on the first install; afterwards never again, so a deleted starter page does not come back and an existing installation gets no new starter pages (owner 2026-10-22, `tests/installer-starter-content.php`) |
| 15b | `seedNavigation()` | **navigation seeds** (ADR-050): collect every package's `data/framework/routing/navigation.d/*.json` (project override tier first, then `frameworkDataRoots()`; one file per name) and ADD to `data/framework/routing/navigation.json` each entry the installation does not hold — recognised by the import's identity (key → route → parent + ref, bijective; `NavigationSeeds::merge()` runs the `ImportPlanner`), parent by `parent_key`, appended after its siblings, next free id. Never changes, moves or removes an existing entry. Parent package missing, or ambiguous → `Skipped navigation entry «…» (file): reason`. Creates the file when absent; a corrupt file throws and is not touched. Same lock file + atomic replace as `FileStorage` |
| 16 | `provisionAdmin()` | create admin (interactive AND stdin a terminal) or write `SETUP_TOKEN` (otherwise, and when the bounded prompt gets no password — INST-PROMPT-EOF-001; one short line mid-run, the how-to is step 23) — skip if `backendUsers.json` exists |
| 17 | `writeDebugFlag()` | create/remove `var/state/debug.flag` per `debug` (release-local, ADR-035; creates `var/state/` if missing) |
| 18 | `seedDenyFiles()` | seed a deny `.htaccess` (`Require all denied`, from `core/res/htaccess-deny`) into `data/`, `config/`, `logs/` — **seed-once**, existing files never touched, missing dirs skipped (INST-DENY-001) |
| 19 | `seedProjectClaudeMd()` | seed `CLAUDE.md` (project context for AI assistants) from the kernel template — **seed-once**, never overwritten |
| 19aa | `reportUnregisteredModules()` | after «installation complete»: a WARNING listing every installed `Z77\Module\X\` package whose namespace is missing from the project's `autoload.psr-4`, each with the exact line to paste (INST-MODULE-UNREGISTERED-001); warning only |
| 19a | `reportMissingCanonicalBaseUrl()` | after «installation complete»: one coloured line naming `config/client/systemConfig.inc.php` while `canonicalBaseUrl` is empty (INST-FRESH-001) |
| 19b | `renderAssetWriteNotice()` | name every file written in step 4c and, through `renderAssetRemovalNotice()`, every file deleted in step 4d (plain lines — neither needed a decision, but a deploy log must show it) |
| 20 | `renderAssetDriftNotice()` | the ONE list of the files that still need a DECISION, as a coloured notice (ADR-025) — with the reason per file, in BOTH run modes; non-interactively it carries the closing guidance line |
| 21 | `promptAssetDeploy()` | **interactive only**: per-file, default-No (ADR-026). Non-interactive: does nothing — the notice above was the report, so no file is named twice |
| 21b | `savePublishedAssets()` | write `var/state/published-assets.json` when anything was published this run |
| 22 | `offerDocsInstall()` | opt-in `z77/docs` require-dev (interactive: ask, default **Yes**; non-interactive: print the manual command) |
| 23 | `reportPendingAdminSetup()` | **last output of the run**, only while a `SETUP_TOKEN` exists and `backendUsers.json` does not: a coloured headline, the token FILE and `/backend/system/setup/setup`, «the backend login page links to it» — never the token (INST-SETUP-HINT-001; lines from the static `pendingAdminSetupNotice()`) |

## frameworkPrefix filter

`getInstalledPackages()` iterates ALL installed packages (doctrine, symfony, etc.). Only namespaces starting with `frameworkPrefix` (`Z77`) are processed — everything else is silently skipped. Safe to add any third-party dependency.

## public asset installation

`createPublicAssets()` runs **only on the first install** (`public/` absent — see `## overwrite behaviour`) for **every** framework package whose vendor copy ships a `res/assets/` directory. Assets go into the **single, developer-owned tier** `public/{assetDir}/{module}` — there is no `public/assets/vendor/*` (ADR-024):

| Namespace | Vendor path (source) | Target |
|---|---|---|
| `Z77\Module\Frontend` | `vendor/z77/module-frontend/res/assets` | `public/{assetDir}/frontend` |
| `Z77\Module\Backend` | `vendor/z77/module-backend/res/assets` | `public/{assetDir}/backend` |
| `Z77\Shared` | `vendor/z77/kernel/shared/res/assets` | `public/{assetDir}/shared` |
| `Z77\Module\Dms`, `\Member`, `\Receipt`, `\Api` | `vendor/z77/module-*/res/assets` | `public/{assetDir}/{dms,member,receipt,api}` |
| `Z77\KiBot` | `vendor/z77/kibot/res/assets` | `public/{assetDir}/kibot` |
| `Z77\Core` / `Z77\Persistence`, modules without assets | _no `res/assets/`_ | silently skipped |

The target dir name is derived by `deriveAssetDirName($namespace)`: 3-segment namespaces whose middle segment is `modulePrefix` (`Z77\Module\Frontend`) use the third segment; all others (`Z77\Shared`) use the second; always lowercased.

On a fresh project the installer creates the `publicAssetTree` subdirectories (`css/`, `js/`, `images/`, …) with `<*module*>` resolved to that name, then copies `vendor/{package}/res/assets/` into `public/{assetDir}/{module}/` — and writes the sha1 of every copied file into the publication record. Once `public/` exists this step is skipped entirely; from then on the update path (`reportAssetDrift()` + `deployUndisputedAssets()` + `unpublishDroppedAssets()`) decides per file, and only a file that still matches the record, or that `public/` never had, is written — and only a file that still matches the record is deleted when the packages drop it.

To add assets to a future framework package: create `res/assets/` in that package. No installer changes needed.

## error handling

All failures throw `\RuntimeException` — no silent errors:

| Method | Throws on |
|---|---|
| `mkDirs()` | `mkdir()` failure |
| `writeFile()` | `mkdir()` or `file_put_contents()` failure |
| `copyFiles()` | source dir missing or individual file copy failure |
| `writeDataFile()` | source file unreadable |

## data files vs config files

| Type | Path | Behaviour |
|---|---|---|
| Config (regenerate) | `config/vendor/bootstrap.inc.php`, `config/vendor/moduleManager.inc.php`, `config/vendor/fileFinder.inc.php` | regenerated on every install; RELEASE-owned (ADR-036) — a function of `composer.json` + `vendor/`, rides with the release upload |
| Config (seed-once) | `config/client/i18n.inc.php`, `auth`, `backup`, `mail`, `systemConfig`, `database` (and hand-created `geoip`) | user-adjustable — written once, never overwritten (INST-CONFIG-001); INSTALLATION-owned (ADR-036) — in the release layout `config/client` is a symlink into `shared/` |
| Data | `data/**/*.json` from every installed framework package's `data/**/*.default.json` (`frameworkDataRoots()`) | written once — never overwritten |
| Data (navigation) | `data/framework/routing/navigation.json` | seeded once from `navigation.default.json`, then MERGED add-only by record from the packages' `navigation.d` seeds on every run (ADR-050) |
| Data (starter content) | `data/content/*.json` | the frontend starter pages (de + en): written on the FIRST install only (`data/content/` absent), then the customer's — never re-seeded per file |

> The blanket "config regenerated on every install" holds only for framework-controlled config (`bootstrap`, `moduleManager`, `fileFinder`) — those are fed from `composer.json`. Everything a developer or operator adjusts is seed-once. `systemConfig.inc.php` (ADR-030) is the strongest case: it holds what differs per INSTALLATION, so it is the one config file that is deliberately not fed from `composer.json` at all — that file is committed, and staging and production could then not differ.

Each generated config file carries a policy note in its header (`header()` + `NOTE_REGENERATE` / `NOTE_SEED_ONCE`): regenerate-always files warn "DO NOT EDIT — configure via composer.json"; seed-once files state they are safe to edit and never overwritten.

## admin provisioning

No credential is seeded — `backendUsers.default.json` does not exist (removed in
Phase 4; the framework is open source, so anything shipped is public). Instead
`provisionAdmin()` creates the first account at install time — with role
**`superUser`** (ADR-021: the installation/DMS governor; `admin` is a normal,
grant-managed role and is never provisioned; the username stays `admin`). It is
skipped whenever `data/framework/auth/backendUsers.json` already exists (re-install /
update never touch the user store).

| Context (`io->isInteractive()`) | Action |
|---|---|
| interactive and stdin a terminal (`stdinIsTerminal()`) | `provisionAdminInteractive()` — username `admin`, roles `['superUser']`, hidden password prompt (twice, must match), `PasswordPolicy::evaluate()` → store JSON with `password_weak` flag, bcrypt cost 12. At most `MAX_PASSWORD_ATTEMPTS` (3) rounds for an empty answer, a mismatch or a password veryStrong rejects; EOF (null answer, `MissingInputException`) ends at once — then nothing is written and the token path below runs |
| non-interactive, or stdin not a terminal, or no password read | `provisionSetupToken()` — write a random 32-byte hex `SETUP_TOKEN` under `data/framework/auth/` (never `public/`; an existing token is kept); no account until the token-gated `/backend/system/setup/setup` runs. Path and URL come from `Z77\Shared\Auth\FirstAdminSetup`, the source `SetupController` and the login page use too |

The store is written as plain JSON matching the `BackendUser` shape (snake_case) —
no DI / EntityManager boot at install time. The non-interactive path is consumed
by `SetupController` (first-run setup), which validates the token, creates the
account (also role `superUser`), and deletes the token. See [`security.md`](security.md).

## overwrite behaviour — public/ is seed-once (ADR-024)

`public/` (and `override/`) belong to the developer. The installer seeds the framework baseline
**only on the first install** — when `public/` does not exist yet:

| Situation | Behaviour |
|---|---|
| `public/` absent (fresh project) | seed the full baseline: entry files (`index.php`, `.htaccess`, favicons) + `res/assets` → `public/assets/{module}` |
| `public/` exists (any re-install / update) | **not seeded wholesale.** Per file (assets + `index.php` / `.htaccess`): identical to the publication record, or absent and unrecorded → **written silently** (INST-ASSET-DIFF-001); differs from the record, or no record → kept, offered per file on an interactive run (ADR-026) and named on a non-interactive one; absent but recorded → reported as removed here, never re-created; **no longer shipped** by a walked package and still identical to the record → **deleted silently** (INST-ASSET-002), anything else no longer shipped stays. The branding files (favicons, `site.webmanifest`) are never touched |

`copyFiles()` also skips any individual file that already exists (defensive). There is **no**
`debug`-driven overwrite and **no** unattended/"yes-to-all" force command (a blind force-copy is the
footgun that caused INST-ASSET-002). The installer writes into an existing `public/` on exactly two
paths: the automatic refresh of an asset that is **byte-identical to the copy the installer itself
published** (no developer work can be at stake — that is the whole point of the record), and the
interactive, per-file, default-No deploy prompt (ADR-026). It DELETES on exactly one: a file a
walked package no longer ships that is still byte-identical to the record — the same proof, used
the other way round (INST-ASSET-003). Everything else stays. To refresh the
framework baseline wholesale the developer deletes the target file(s) — or `public/` — and
re-installs, or starts a new project and migrates old data in.

`config/*.inc.php` and `data/` keep their own policies (regenerate-always / seed-once) — this
section is only about `public/`.

## publication record for published public files (INST-ASSET-DIFF-001, ADR-046)

`var/state/published-assets.json` — project-relative path → the sha1 the file had **when the
installer wrote it**:

```json
{
  "public/.htaccess":                   "1d4e…",
  "public/index.php":                   "9b20…",
  "public/assets/backend/css/base.css": "6f1c…",
  "public/assets/shared/js/core.js":    "a03b…"
}
```

- **Covers** every `res/assets` file plus the two framework-owned entry files `index.php` and
  `.htaccess`. NOT the branding files that share that directory (favicons, `site.webmanifest`) —
  see INST-ASSET-ENTRY-001 under `## known issues`.
- **Written by every path that publishes a file**: the first install (`createPublicAssets()` →
  `copyFiles(..., record: true)`, plus `recordEntryFiles()`), the automatic write and the
  interactive deploy (both through `deployAsset()`), and the adoption below — all via
  `recordPublishedAsset()` / `savePublishedAssets()`.
- **Where it lives and why.** Release-local runtime state under `var/state/` (ADR-035), next to
  `debug.flag` / `noindex.flag`: a fixed path, not a config key, gitignored, never uploaded by a
  deploy. It describes THIS installation's `public/` against THIS release's `vendor/` — exactly the
  ADR-035 criterion for release-local. It is **not** in `shared/`: it is derived state, rebuildable,
  and must never outlive the tree it describes.
- **It is a record, not a manifest.** It does not describe what the framework ships (that is
  `vendor/` itself, read live) — only what WE last wrote into `public/`. Nothing to maintain by
  hand, nothing to ship, nothing to version.
- **Missing, malformed or stale → never a silent write.** No file, unreadable file, broken JSON, or
  no entry for a given file → it counts as `unrecorded`: kept, never written silently, reported with
  «no publication record — provenance unknown». The record only ever *adds* confidence.
- **In sync ⇒ ours: the adoption rule, and the self-healing.** Whenever `public/` and `vendor/`
  hold the SAME bytes and the record does not already say so, the record is corrected — a missing
  entry and a WRONG entry are the same case. Both sides agree right now; that is a statement about
  the present, not a guess about the past, and nothing is written into `public/`. Two things follow:
  an installation from before the record needs no manual step, and a wrong entry cannot freeze a
  file. Without the second half, one aborted run, one hand copy from `vendor/` (which the installer
  itself advises) or one interactive `y` would leave a hash that never matches again — the file
  would count as «edited» at every future framework change and never be refreshed.
- **Crash-safe and atomic.** Both write loops save the record in a `finally`, so a copy that throws
  mid-way still leaves the record describing what was already written; `savePublishedAssets()`
  writes a `.tmp` file and `rename()`s it, so an interrupted write cannot leave a truncated record
  (which would read back as «unknown» for every file below the cut).
- **It grows by itself and shrinks only where the installer removed the file** (amended
  2026-10-10 by INST-ASSET-003; the original rule was "it only grows"). An entry is dropped in
  exactly two places, both inside a package asset tree the run actually WALKED: the file was
  deleted by `unpublishDroppedAssets()`, or it was already gone from disk. Both are statements
  about what we did or found, not guesses about `vendor/` — a disabled module, a half-installed
  tree or a renamed package is not walked at all (`is_dir($source)`), so none of its entries is
  ever considered. An entry for a path outside the walked trees (another module, the entry files)
  stays untouched. Dropping the entry is not optional: left behind it would classify the same
  name, the day a package ships it again, as «− removed here» and block it from ever being
  published.
- **Deleting it is safe**: in-sync files adopt a record again on the next install, and the
  currently-differing ones cost one round of prompts.

## file handling on update (ADR-025/026, INST-ASSET-DIFF-001, ADR-046)

Since `public/` is seed-once, a framework update that changes `core.js` / `base.css` would otherwise
be **invisible** — the `FileFinder` keeps serving the stale deployed copy, no error. On an update
(`public/` present) `classifyPublishedFile()` compares THREE values per file — the shipped file, the
deployed copy, and what the record says we last wrote — and sorts it into one of five outcomes.
`collectDroppedAssets()` then looks the same tree over the other way round (what the record holds
but the package no longer ships) and adds a sixth:

| Outcome | Condition | What happens |
|---|---|---|
| in sync | deployed copy identical to `vendor` | nothing to write; the record adopts/corrects the hash if it does not already match (see the adoption rule above) |
| `↻ refreshed` | differs from `vendor`, but sha1 **equals the record** | written immediately, **no prompt, in every run mode**; named afterwards |
| `+ published` | absent in `public/` **and unrecorded** | genuinely new — nobody can have edited what never existed here, so it is written unattended and recorded |
| `− removed here` | absent in `public/` but **recorded** | WE published it and it is gone: someone deleted it in this project. Never re-created on its own; reported, and asked once on an interactive run |
| `~ kept` | present, differs from the record (`edited`) or has no record (`unrecorded`) | never written on its own. Interactive: warned + asked, default No. Non-interactive: named, with the reason |
| `✖ unpublished` | no longer shipped by the walked package, on disk, **identical to the record** | deleted immediately, **no prompt, in every run mode**; the record entry is dropped, emptied dirs are pruned, the file is named afterwards (INST-ASSET-003) |

A file the package dropped that does NOT match the record (edited here, or never recorded) stays
and is deliberately **not named**: it can be the project's own file in its own `public/` directory,
and naming it would put it in every install log forever — the INST-ASSET-ENTRY-001 noise argument.
That is also why the drift walk cannot report it as drift: comparing new-vendor against
deployed-public cannot tell a dropped framework file from a developer-added one. Only the record
can, and only for the files it knows.

- `reportAssetDrift()` runs in the `else` branch of `execute()` (only when `public/` exists). It
  reuses `$this->publicAssetPaths` (built by `buildPaths()`) and `deriveAssetDirName()` to locate,
  per framework namespace, the vendor source `…/res/assets` and the deployed target
  `public/{assetDir}/{name}`; `reportEntryFileDrift()` does the same for the two entry files. Both
  only **collect** — they print nothing.
- `collectAssetDrift()` recurses the source tree and hands each file to `classifyPublishedFile()`;
  the entries carry `src` (vendor) + `dst` (public) alongside `display`, and a `~ kept` entry
  additionally carries `reason` (`edited` / `unrecorded`). It also notes every shipped file in
  `$shippedPublicFiles` (record keys) — the set `collectDroppedAssets()` subtracts from the record.
- `collectDroppedAssets($target, $assetName)` runs once per asset tree, and **only when that
  tree's vendor source existed this run**. It scans the record for keys under
  `public/{assetDir}/{name}/` that `$shippedPublicFiles` does not hold: on disk + hash matches →
  `$assetUnpublished` (delete), on disk + hash differs → left alone silently, already gone →
  `$assetForgotten` (drop the entry only). `isSafeRecordKey()` rejects a hand-edited key that
  could aim the delete out of the tree (`..`, absolute, drive letter, backslash).
- `deployUndisputedAssets()` performs the `↻ refreshed` + `+ published` writes right there — before
  the rest of the install — and saves the record in a `finally`.
- `unpublishDroppedAssets()` performs the `✖ unpublished` deletes right after it, drops those
  record entries (`forgetPublishedAsset()`), prunes the emptied directories up to (never
  including) the asset root (`pruneEmptyAssetDirs()` — cosmetic, a refused `rmdir()` is not an
  error), throws on a failing `unlink()`, and saves the record in a `finally`.
- `renderAssetWriteNotice()` prints those files as plain lines, and `renderAssetRemovalNotice()`
  the deleted ones; they needed no decision, but a deploy log must still show what changed under
  `public/`.
- `renderAssetDriftNotice()` is called near the **end of `execute()`** (after "installation
  complete") and prints what still needs a decision, as ONE notice with a solid coloured background
  (`<bg=yellow;fg=black>` Symfony Console / Composer IO inline style, lines padded to a uniform
  width). It is the **only** list of those files, in both run modes — non-interactively it carries
  the closing guidance line, so nothing is printed twice. Prints nothing when there is nothing to
  decide.

### opt-in per-file deploy (ADR-026)

After the notice, `promptAssetDeploy()` offers to write the still-undecided files into `public/`.

- **Interactive only.** In a non-interactive run (CI / deploy / `--no-interaction`) it returns
  immediately: the notice above already named every file and why it stays. Silence was the defect —
  «Asset deploy: nothing written» named nothing, and a stale `base.css` survived hours of installs
  unnoticed.
- **Default No.** Each file is a separate `askConfirmation(…, false)`. Blind Enter / "yes to all"
  reflex writes nothing — an explicit per-file `y` is required.
- `~ kept` → may be the developer's own edit or a **compiled build artefact** (CSS/JS from
  `override/…/scss`); the reason line plus a loud warning precedes `Overwrite public/ file? [y/N]`.
  Overwriting the wrong one is the INST-ASSET-002 footgun — hence warning + default No.
- `− removed here` → **not** a risk-free copy: the file was published here and deleted since, so
  restoring it undoes that deletion. Said plainly, then `Restore into public/? [y/N]`.
- `deployAsset()` does the copy: creates missing parent dirs, overwrites the target, enters the file
  into the publication record, throws `\RuntimeException` on failure. No "yes-to-all" flag, no
  `debug` auto-copy.
- What it still **cannot** tell: whether a `~ kept` file the record does not know was customized or
  merely hand-deployed. That is the `unrecorded` case, and it is reported as such — until the file
  happens to be in sync once, at which point the adoption rule settles it.

## deny .htaccess seed (INST-DENY-001)

`seedDenyFiles()` seeds `core/res/htaccess-deny` (`Require all denied`) as `.htaccess` into
`data/`, `config/`, `logs/` and `backup/` — the stores that must never be web-reachable
(`backup/` since 2026-12-11; it usually appears with the first backup run, which seeds the
same file itself — backup.md BACKUP-DENY-001). In the correct
layout (document root = `public/`) Apache never reads these files; the day a panel
misconfiguration or a project unpacked straight into htdocs puts the project root into the
web, they turn `data/framework/auth/SETUP_TOKEN` (admin takeover), the password hashes and
the mail credentials from URLs into 403s. Same alarm-not-fault philosophy as
`.releases/htaccess-deny` (the release-layout twin, written into `shared/` stores by
`deploy.php`/`switch.php`) — keep the functional blocks of the two files identical.

- **Seed-once** — an existing `.htaccess` in any of the four stores is never touched.
- **Never into a store served through `public/`** — a deny file inside `public/media`
  (= `shared/media` in the release layout) would 403 every image. The fixed `DENY_DIRS`
  list contains no such store; keep it that way.
- Only effective where `.htaccess` is honoured (Apache + `AllowOverride`); on nginx or
  `AllowOverride None` the correct document root remains the only defence.
- A missing directory is skipped (`logs/` and `backup/` are config-driven); a missing template is a
  reported packaging defect, not a fatal error.

## AI docs + project CLAUDE.md

Two pieces make a fresh project immediately workable with an AI coding assistant:

- **`seedProjectClaudeMd()`** — seeds `CLAUDE.md` into the project root from the kernel
  template `core/res/CLAUDE.project.md`. Content: docs pointer (`vendor/z77/docs`), CE
  override rules in short form, deployment note. **Seed-once**: as soon as the file
  exists it belongs to the developer and is never touched again. A missing template is
  reported (packaging defect) but does not break the install.
- **`offerDocsInstall()`** — offers the AI-optimized documentation package `z77/docs`
  (the monorepo `docs/` published as its own split package, version-matched to the
  framework) as **require-dev**, so `composer install --no-dev` deploys never carry it.
  Skipped entirely when the package is already installed or required. Interactive:
  one question, default **Yes** (deliberately inverted vs. the overwrite prompts —
  a yes only adds a dev dependency, nothing existing is touched), then a nested
  `composer require --dev z77/docs:^2.0` (same php + composer binary, rebuilt by
  `composerCommand()`). A failure is **non-fatal**: the install is already complete,
  the manual command is printed. Non-interactive: no question, no require — one hint
  line with the manual command.

## placeholders in directories config

| Placeholder | Type | Source |
|---|---|---|
| `<htmlRoot>` | static | `core-bootstrap.htmlRoot` |
| `<moduleDir>` | static | `core-bootstrap.moduleDir` |
| `<assetDir>` | static | `core-bootstrap.assetDir` |
| `<tplDir>` | static | `core-bootstrap.tplDir` |
| `<*overrideDir*>` | dynamic | `overrideDir + '/' + strtolower(frameworkPrefix)` |
| `<*module*>` | dynamic | per-package name derived from `autoload.psr-4` namespace via `deriveAssetDirName()` — covers modules AND non-module packages like `shared` |

## adding a module

Add to `autoload.psr-4` in `composer.json`, then `composer install`:

```json
"Z77\\Module\\Blog\\": ["override/z77/module/blog/src/"]
```

Installer creates the override dirs, registers the module in `moduleManager.inc.php`, adds paths to `fileFinder.inc.php`, seeds the module's `data/**/*.default.json` and merges its `navigation.d` seeds automatically. On an existing project (`public/` present) the new module's public assets are not seeded wholesale (ADR-024), but every one of its files is absent AND unrecorded, so the update path publishes it as `+ published` without a prompt (INST-ASSET-DIFF-001) — only the empty `publicAssetTree` subdirectories of the first install are not created.

## rules

- When shipping starter content (seeds the customer owns from the first install on and may delete — the frontend starter pages) → MUST place it under a `STARTER_DATA_DIRS` directory (`content/`), which the installer seeds only while that runtime directory is absent; MUST NOT rely on per-file seed-once for it (it re-creates a deleted page on the next update).
- When editing a runtime config in `config/*.inc.php` → MUST NOT edit manually (regenerated on every `composer install`) — EXCEPT the seed-once files in `config/client/` (`i18n`, `auth`, `backup`, `mail`, `systemConfig`, `database`), which MAY be edited by the developer (the installer never overwrites them once they exist)
- When changing a data file in `data/framework/**/*.json` → MUST be aware that the installer NEVER overwrites it after first install
- When touching public file deployment → MUST keep `public/` seed-once for everything the installer did not itself publish (ADR-024); MUST NOT add a `debug`-driven overwrite or an unattended / "yes-to-all" force command. Exactly TWO unattended writes into an existing `public/` are allowed (ADR-046), both from `deployUndisputedAssets()`: a file whose sha1 still equals the publication record, and a file that is absent AND unrecorded. Everything else MUST go through the interactive, per-file, default-No prompt (ADR-026, `promptAssetDeploy()`), which MUST stay interactive-only (`io->isInteractive()`).
- When a public file is written by the installer → MUST be entered into the publication record (`recordPublishedAsset()`), otherwise the next install treats it as a foreign edit and stops refreshing it.
- When `public/` and `vendor/` hold the same bytes → the record MUST be corrected whenever it says something else, missing entry and WRONG entry alike (`classifyPublishedFile()`); MUST NOT make the adoption conditional on the entry being absent — a stale hash would then never heal and would freeze the file as "edited" forever.
- When writing files into `public/` in a loop → MUST save the record in a `finally`; MUST NOT save only after the loop (an abort would leave files on disk that the record does not know).
- When writing the record → MUST write a temp file and `rename()` it; MUST NOT write in place (a truncated record reads back as "provenance unknown" for every file below the cut).
- When a published file is no longer shipped → MUST delete it ONLY while its sha1 still equals the publication record, and MUST drop its record entry in the same step; MUST NOT delete a file that differs from the record or has no record entry (it can be the project's own), MUST NOT name the kept ones (permanent log noise), and MUST NOT act on an asset tree whose vendor source was absent this run (`is_dir($source)` — a disabled, half-installed or renamed package says nothing about what is shipped).
- When deleting under `public/` → MUST stay inside the asset tree the record key was matched against (`isSafeRecordKey()` + the `public/{assetDir}/{name}/` prefix); MUST NOT touch the entry files, the branding files, another module's tree or anything outside `public/{assetDir}/`.
- When a record entry names a file the framework no longer ships → MUST leave it unless the installer itself removed that file, or found it already gone, while walking that package's asset tree; MUST NOT prune the record from one run's view of `vendor/` beyond those two cases.
- When a file is absent in `public/` → MUST consult the record before writing: unrecorded = genuinely new (write it), recorded = published here and deleted since (report as removed, MUST NOT re-create it on its own, and MUST NOT call restoring it risk-free).
- When a run is non-interactive → MUST NAME every file that keeps its current state, with the reason, in the drift notice; MUST NOT end with a bare "nothing written", and MUST NOT list the same file twice (INST-ASSET-DIFF-001).
- When choosing which entry files the record covers → MUST keep `RECORDED_ENTRY_FILES` to framework-owned code (`index.php`, `.htaccess`); MUST NOT add the branding files (favicons, `site.webmanifest`), which nearly every project replaces and which would then stand in every install log forever (INST-ASSET-ENTRY-001).
- When adding error handling in installer code → MUST throw `\RuntimeException`; MUST NOT silently swallow failures
- When a package namespace `Z77\Module\*` is installed → the installer MUST warn (not refuse) when the project's `autoload.psr-4` lacks it, naming the line to paste (`reportUnregisteredModules()`).
- When starting the dev server in a project → MUST bind `127.0.0.1:<port>` (`php -S 127.0.0.1:8080 -t public`); MUST NOT use `localhost` (Windows: IPv6 only).
- When changing skeleton configuration → MUST edit `skeleton/composer.json` (single source of truth)
- When the installer asks anything → MUST end on EOF: a re-asking loop MUST be bounded (`MAX_PASSWORD_ATTEMPTS`) and MUST stop at once on a null answer or `MissingInputException` (through `askHidden()` / `confirm()`, which catch only that exception); the password prompt MUST additionally require a terminal on stdin (`stdinIsTerminal()`), because Composer's own «interactive» is not enough (INST-PROMPT-EOF-001). No answer MUST fall to the safe side: `SETUP_TOKEN`, nothing written into `public/`, no docs require.
- When seeding auth data → MUST NOT ship a working credential in any `*.default.json`; the admin is provisioned by `provisionAdmin()` (interactive prompt) or deferred via `SETUP_TOKEN` (non-interactive). MUST write the token under `data/`, never `public/`.
- When changing the project context template (`core/res/CLAUDE.project.md`) → MUST keep the seeded `CLAUDE.md` seed-once; existing projects are never overwritten (the file belongs to the developer).
- When touching the docs offer (`offerDocsInstall()`) → MUST keep the nested `composer require` interactive-only (non-interactive prints the manual command), MUST keep a failure non-fatal, and MUST keep `z77/docs` a require-dev dependency (docs never reach a `--no-dev` production deploy).
- When touching the deny seed (`seedDenyFiles()` / `DENY_DIRS`) → MUST keep it seed-once, MUST NOT add a store served through `public/` (a deny file in `public/media` 403s every image — measured 2026-08-30 on a client project), and MUST keep `core/res/htaccess-deny` functionally identical to `.releases/htaccess-deny`.
- When the installer writes a file that carries a secret (the `SETUP_TOKEN`, `backendUsers.json`, a generated config in `config/vendor/` or `config/client/`) → MUST write it through `writePrivateFile()` (umask `0027`, `chmod 0640`, INST-PERMS-001); MUST NOT use the plain `writeFile()` for it

## known issues

- **INST-PERMS-001** — resolved 2026-12-12 (external review [EXT-OPS-03](../03-development/external-review/findings/09-install-cli-jobs-backup.md), owner decision). Don't assume a fresh install's secret files are private: the setup token, the interactive backend user store and the generated configs went through the generic `writeFile()`, so under a umask of `0022` a pending `SETUP_TOKEN` — the credential that claims the first admin — was readable by every local user who could traverse the parent directories. Now `writePrivateFile()` writes them under umask `0027` and sets `0640` right after (directories it creates become `0750`); Windows has no group/other bits, the `@chmod` result is not checked there. **Identities:** when deploy (SSH user), web (PHP) and cron run as different users, they MUST share one group that owns the project's stores (`shared/data`, `shared/config/client`, `shared/backup`) — `0640` gives that group read access and «others» none; where PHP runs as the account itself (cyon), nothing changes. **Private files:** `data/framework/auth/SETUP_TOKEN`, `data/framework/auth/backendUsers.json`, `config/client/*.inc.php` (database, mail, system, auth, i18n, backup), `config/vendor/*.inc.php`; the TOTP keys (`totp.key`, `0600`, TotpVault) and the backup files ([`backup.md`](backup.md) BACKUP-PERMS-001) have their own. Files written before 2026-12-12 keep their mode (backup.md pending). Not verified by a harness — the modes are POSIX-only.
- **SETUP-RACE-001** — resolved 2026-12-11 (security verification). Don't assume the token check alone makes the first-admin setup single-use: `SetupController` compared the submitted token with the file, stored the admin and only THEN deleted the file — two requests carrying the token at the same moment both passed and both created a `superUser`. Now `FirstAdminSetup::claimToken()` renames the token to a name only that request knows (atomic within a filesystem; the loser finds no file and gets «unavailable»), checks the claimed content again, and the controller stores the admin under the claim: `burnClaim()` after success, `releaseClaim()` (the token back) when storing throws. A request that dies holding the claim leaves no token — the installer issues a new one; `discardToken()` sweeps the leftover claim once a user exists. Verified: `tests/installer-admin-prompt.php` section F (not run).
- **INST-SETUP-HINT-001** — built 2026-11-20 (owner). Don't assume a developer reads the installer's middle: after a non-interactive install the token path stood once between the config lines and the composer output, and the developer who opened `/backend/` found only a login. Now `reportPendingAdminSetup()` ends the run (after the docs offer) while the setup is pending — token file, setup URL, «the backend login page links to it»; the mid-run line of `provisionSetupToken()` is down to one. «Pending» is read from disk (token present, `backendUsers.json` absent), so every later run repeats it until the admin exists; an interactive docs install runs the installer once more inside and prints it there too. The login-page side: [`login.md`](login.md) LOGIN-SETUP-HINT-001; the developer's walk-through: [`../01-handbook/installer.md` → First Login](../01-handbook/installer.md#first-login). Verified: `tests/installer-admin-prompt.php` section E (notice with token and no store, none with a store or without a token, never the token, `execute()` ends with it). Not seen in a real `composer install` run.
- **INST-MODULE-UNREGISTERED-001** — found by an install test 2026-11-19, **resolved 2026-11-19**. Don't assume an installed `z77/module-*` is active: a module is registered (`moduleManager.inc.php`, routes, migrations) only from the PROJECT's `autoload.psr-4` (`resolveModules()`), and a missing entry produced no message at all — just no screens and no tables. `reportUnregisteredModules()` now prints a WARNING after «installation complete», per package the exact `"Z77\Module\X\\": ["override/z77/module/x/src/"],` line. «Module» means the installer's sense: namespace `Z77\Module\*` (`kibot` = `Z77\KiBot`, `persistence-doctrine` = `Z77\Persistence\Doctrine` are plain packages and not reported). Warning only, nothing refused. Verified by `tests/installer-module-tree.php` section 4.
- **INST-DEV-IPV4-001** — found by an install test 2026-11-19, **resolved 2026-11-19**. Don't assume `php -S localhost:8080` answers on `http://127.0.0.1:8080`: on Windows `localhost` binds IPv6 only (`[::1]`) and the IPv4 address hangs. `skeleton/composer.json` `scripts.dev` and `skeleton/dev.bat` now bind `127.0.0.1:8080`; guarded by `tests/installer-module-tree.php` section 5.
- **INST-PROMPT-EOF-001** — found by a dry run 2026-11-19, **resolved 2026-11-19**. Don't assume Composer's `isInteractive()` means a person can answer: `composer dev --no-interaction` from an agent's Git Bash printed «Choose a password: / Password must not be empty.» 2,174 times and never started the server. **Cause, three parts:** (1) a script `@composer install` runs a NEW Composer process and never inherits `--no-interaction`; (2) Composer decides interactive by `Platform::isTty(STDIN)`, which answers true for every `MSYSTEM=MINGW*` shell even when stdin is a closed pipe; (3) on Windows the hidden prompt (Symfony's `hiddeninput.exe`) reads EOF as an EMPTY answer, not an error, and `promptNewPassword()` re-asked an empty answer without limit. **Fix:** `provisionAdmin()` asks only when stdin is a terminal (`stdinIsTerminal()`, `stream_isatty(STDIN)`), else it defers to the `SETUP_TOKEN` exactly like `--no-interaction`; the prompt is bounded (`MAX_PASSWORD_ATTEMPTS` = 3 rounds for empty / mismatch / too weak) and stops at once on a null answer or `MissingInputException` (EOF on Unix), then writes nothing and defers too; the two confirmations (asset deploy, docs offer) treat `MissingInputException` as «no answer» instead of failing the finished install. The skeleton's `dev` script now runs `@composer install --no-interaction` — a script that ends in a long-running server asks nothing; questions belong to an explicit `composer install`. Side effect: a person in a mintty Git Bash window (stdin a pipe, not a console) gets the `SETUP_TOKEN` instead of the password prompt — the safe side; the hidden prompt echoes there anyway. **verified:** `tests/installer-admin-prompt.php` (a child process with a closed stdin: nothing asked, token written / existing token kept; the bounded prompt; nothing written on give-up; `confirm()`).
- **INST-MODULETREE-001** — resolved 2026-11-15 (handbook review). Don't assume the per-module directories a new project gets were ever checked against the packages: `skeleton/composer.json` → `directories.moduleTree` created `src/Dom/Entities|Repositories|Validators|Services` and `src/App/Services`, folders no shipped module uses (they use `src/Entities`, `src/Repositories`, `src/Validators`, `src/Services`, config in `src/App/Config` — create-module.md). An override placed in the seeded folder never mapped onto a framework class. The skeleton now creates `src/Ui/Controllers`, `src/App/Config`, `src/Entities`, `src/Repositories`, `src/Validators`, `src/Services` and the template dir; the keys are named, not `a`–`d`. Only NEW projects are affected: the tree comes from the project's own `composer.json`, and `mkDirs()` only ever creates missing dirs — an existing project keeps its (empty) `src/Dom/…` folders until removed by hand. Verified by `tests/installer-module-tree.php` (real skeleton config through the real `createModuleTree()`, plus a guard that every `src/…` dir of the tree exists in a shipped module). Leftover outside the installer: `module-frontend/src/Dom/Entities/JsonContent.php` (unreferenced).
- **INST-CLAUDE-SEED-001** — noted 2026-11-15. The project `CLAUDE.md` is seed-once, so a rule change in `core/res/CLAUDE.project.md` reaches only new projects. Rule 5 changed 2026-09-29 («As little JavaScript as possible» → «JavaScript where it makes sense … never an attack surface»); the template carries it, the skeleton's own seeded (gitignored) `CLAUDE.md` was brought in line by hand. Existing client projects keep the old wording until their developer adopts it — a manual migration note, as for the other seed-once files.
- **INST-FRESH-001** — resolved 2026-09-22 (P2 exit check, findings S1–S3). Don't assume a fresh install needs no hand edit before it is fully usable: two seed-once values are deliberately left for the installation. (1) `canonicalBaseUrl` is empty — until 2026-09-22 that took down even `/backend/system/setup/setup`, and with status 200 (fixed in the framework: [`bootstrap.md`](bootstrap.md) BOOT-SETUP-001, BOOT-ERR-001). Now the setup and the backend run; frontend pages and mail links answer 500 until it is set. Where it is named: the installer prints one line naming `config/client/systemConfig.inc.php` and `canonicalBaseUrl` at the end of every run while the value is empty (`reportMissingCanonicalBaseUrl()`, seed-once file only read; checked by `tests/fresh-install-setup.php` through the static `canonicalBaseUrlNotice()`), and the backend Störer names it — but only AFTER login: the setup page and `/login` show no banner. (2) The database `host` is `localhost` — right on Linux (socket), ~2 s per request on Windows against a MariaDB bound to `127.0.0.1` ([`persistence-doctrine.md`](persistence-doctrine.md) DOCTRINE-HOST-001). Both files are seed-once: any change to a seed reaches only NEW installations; an existing installation keeps its file.
- **INST-ASSET-003** — measured 2026-10-10 on z77.ch, **resolved 2026-10-10** (first filed and committed under the id INST-ASSET-002 in `5721236` / `7c26b57` — that id already belonged to the 2026-07-14 clobber incident below; renamed the same day, the commit messages cannot be). Amends ADR-046 point 3 and 6 (addendum 2026-10-10, owner approval pending).
  Don't assume `public/assets/` mirrored the packages: the asset publish ADDED and REFRESHED, it
  never REMOVED, so a file a package dropped kept being published and served. Found with
  UPLOAD-001: the DMS deleted `documents/upload.js` + `.min.js`, and `public/assets/dms/js/documents/`
  still served both after a `composer update "z77/*"` (deleted by hand then). **Cause:** the whole
  update path was driven by the vendor tree — `collectAssetDrift()` walked what the packages ship
  and classified each file, so a path that had vanished from `vendor/` was never looked at by
  anything. The publication record held the one fact nobody read in that direction. Harmless while
  nothing references the leftover, dangerous the day the same name comes BACK with other content or
  a template still asks for it. **Fix:** `collectDroppedAssets()` reads the record the other way
  round — per asset tree, the recorded keys that this run's walk did NOT see. Still byte-identical
  to the record ⇒ ours, never hand-edited ⇒ `unpublishDroppedAssets()` deletes it, drops the record
  entry (so a returning file publishes as new instead of reading as «− removed here») and prunes
  the emptied dirs; already gone from disk ⇒ the dead entry is dropped, nothing else. Everything
  that differs from the record, or that the record never knew, stays and is not even named — it can
  be the project's own file, and naming it would stand in every install log forever. Scoped three
  ways: only a tree whose vendor source existed this run (a disabled / half-installed / renamed
  package is never walked), only keys under `public/{assetDir}/{name}/`, and only keys
  `isSafeRecordKey()` accepts. Worst case is bounded by design: a delete can only ever hit a copy
  identical to what we published, and the next install republishes it as new. **verified:**
  `tests/installer-asset-cleanup.php` (54 checks — delete/keep/edited/unrecorded, the returning
  file, missing vendor tree, entry files and foreign trees untouched, traversal keys, dir pruning,
  duplicate asset dir, abort mid-delete), plus `tests/installer-asset-publish.php` (53 checks) unchanged and green.
- `Install.php` is a single large class (ARCH-C, ~2 300 lines) — a split is planned (low priority, `## pending`).
- **INST-ASSET-001** — resolved 2026-05-17. Asset installation no longer module-only: `createPublicAssets()` now installs `res/assets/` from every framework package (modules + shared + any future non-module package). Previously the `Z77\Module\` filter silently dropped shared assets, so e.g. `packages/kernel/shared/res/assets/js/core.js` never reached `public/assets/shared/js/` via Composer install.
- **INST-ASSET-002** — resolved 2026-07-14 (ADR-024). `composer install` clobbered
  developer-owned public files: `createPublicAssets()` copied `vendor/{package}/res/assets/`
  into `public/assets/{module}/` on every install, and entry files (favicon etc.) were
  overwritten too (`debug=true` → always) — overwriting a project's compiled CSS/JS and its
  favicon (live incident 2026-07-13 on the reference project: header/mobile styling disappeared;
  `override/.../scss` untouched, a rebuild restored it). **Fix:** `public/` is seed-once —
  the installer deploys the framework baseline (entry files + `res/assets` →
  `public/assets/{module}`) **only when `public/` is absent** (first install); afterwards it
  never touches `public/`. The `debug`-driven overwrite (`shouldOverwrite()`) was removed and
  the dead `public/assets/vendor/*` tier dropped from `fileFinder` `assetPaths` (single tier).
  No force/publish command. Verified in skeleton (first install seeds; re-install leaves
  `public/` untouched; app serves). To refresh the baseline: delete `public/` + re-install, or
  new project + migrate.

- **INST-ASSET-DIFF-001** — added 2026-07-14 (ADR-025), **resolved 2026-09-24**. v1 was a read-only `vendor`↔`public` diff that stored nothing and therefore could not tell a framework change from a developer edit; it listed every differing file and asked per file (ADR-026), default No. Don't assume that was harmless: a **non-interactive `composer install` answers No to every prompt**, so a stale published copy survived every install and the run ended with «Asset deploy: nothing written» — naming nothing. Measured on z77.ch (P2 exit check): the packages are symlinked path repositories, so commit 29cda26's new backend CSS classes were live in `vendor/` at once while `public/assets/backend/css/base.css` stayed hours old — the one-line journal form rendered as a vertical stack, with no error anywhere. **Fix ([ADR-046](../02-decisions/adr-046-publication-record-for-public-files.md)):** a publication record (`var/state/published-assets.json`, see the section above) stores the sha1 of every file the installer writes into `public/`. An update then separates «still identical to what we published» and «never published here» → written **without a prompt, in every run mode** (`deployUndisputedAssets()`) from «edited here» / «no record» → kept, and named once with the reason. The protecting intent of ADR-024/026 is untouched: a file the project changed is still never overwritten without an explicit `y`. Verified by `tests/installer-asset-publish.php` (53 checks). Reviewed independently 2026-09-24; the review's findings are built in (self-healing adoption, `finally` + atomic record write, new vs. removed-here, one list per run, entry files). See [`../02-decisions/adr-025-asset-drift-report-on-update.md`](../02-decisions/adr-025-asset-drift-report-on-update.md).
- **INST-ASSET-DEPLOY-001** — added 2026-07-15 (ADR-026), amended 2026-09-23 by INST-ASSET-DIFF-001 (a file identical to the publication record is refreshed without a prompt; a non-interactive run now NAMES what it kept instead of saying nothing). Turns the ADR-025 drift report into an **opt-in, per-file deploy** on **interactive** updates: after the coloured notice, `promptAssetDeploy()` asks per file whether to copy it into `public/`, **default No**. `+ new` deploys plainly; `~ changed` is preceded by a footgun warning (may be the developer's own edit / a compiled build artefact). `deployAsset()` performs the copy (mkdir parents, overwrite target, throw on failure). **Non-interactive runs stay read-only** (CI / deploy — `public/` untouched), and there is **no** "yes-to-all" / `debug` auto-copy — an explicit per-file `y` is the only write path. Amends ADR-024 §3 / ADR-025's "never write into `public/`". Verified via a reflection harness (14 checks: colour banner, new-deployed, changed-not-overwritten-on-No, default-N writes nothing, non-interactive no prompts, changed=Yes overwrites). See [`../02-decisions/adr-026-opt-in-interactive-asset-deploy.md`](../02-decisions/adr-026-opt-in-interactive-asset-deploy.md).

- **INST-ASSET-ENTRY-001** — resolved 2026-09-24. Don't assume the entry files are outside the
  record: `public/index.php` and `public/.htaccess` are framework-owned code that used to be
  copied on the first install and never looked at again — not even reported — so a changed
  `index.php` reached no existing project and nobody was told. They now run through the same
  classifier as the assets (`RECORDED_ENTRY_FILES`, `reportEntryFileDrift()`,
  `recordEntryFiles()`). The branding files beside them (`favicon.ico`, `favicon.svg`,
  `favicon-96x96.png`, `apple-touch-icon.png`, `web-app-manifest-*.png`, `site.webmanifest`)
  are deliberately NOT covered: nearly every project replaces them, so they would differ from
  the shipped ones forever and stand in every single install log — permanent noise for files
  that change once a year. They stay first-install-only and are never touched again.
- **INST-ASSET-CRLF-001** — noted 2026-09-24, not built for. The record compares bytes, and
  today that is safe because the packages arrive as `path` repositories / dev junctions (the
  working tree itself). The day a project installs them from Packagist as dist archives, the
  shipped text files carry LF while a Windows checkout of `public/` may hold CRLF — every
  text asset would then differ from its published copy, count as `edited`, and never be
  refreshed again (the `~ kept` list would name every CSS and JS file on every install). Do
  not pre-build a normalisation: it would have to guess which files are text, and a normalising
  compare could call two genuinely different files equal. Revisit when the first project
  consumes `z77/*` from Packagist — the likely answer is a `.gitattributes` in the skeleton
  that keeps `public/` at LF, not a change in the installer. Partly here since 2026-11-01: the
  deploy build (`.releases/vendor-deploy.php`, packaging.md PKG-EXPORT-001) runs the installer
  again from exported commits (LF) after the linked install published the CRLF working tree. An
  unedited file is unaffected — `public/` still equals the record, so it is `↻ refreshed` to LF
  silently (and back on the next linked install); only a `~ kept` file meets the LF/CRLF
  difference, and it was kept anyway.

## pending

- **INST-ASSET-ORPHAN-001** (reported by a client project 2026-12-05, owner's go open) — `composer remove` of an optional module (module-member) leaves its published assets in `public/assets/<module>/`; the installer's asset cleanup removes stale files of INSTALLED modules only. Wanted: the publish step removes the asset folder of a module that is no longer installed.
- **INST-DEV-MEDIA-001** (reported from a client project 2026-12-04, owner's go open) — the dev server (`composer dev`, `php -S 127.0.0.1:8080 -t public`) serves a missing file under `public/` as 404 itself and never hands `/media/...` to `index.php` (no router script), so DMS images answer 404 locally while `public/.htaccess` routes them on a host. The project uses a scratch router that mirrors `.htaccess`. Wanted: a router script in the skeleton (`php -S … -t public public/router.php` or a shipped one) used by `scripts.dev` / `dev.bat`. *Also reported by studio-vonaarburg.ch 2026-12-09 as FW-16 (first part): `php -S` answers a static file under `public/media` itself and ignores `Range` — a video cannot seek locally, while `FileResponse` (the PHP path) answers `206`; a router that hands `/media` to `index.php` would cover that too. Dev only. The header part of FW-16 is `documents.md` DMS-MEDIA-PRAGMA-001.*
- **INST-NAV-UNREGISTERED-001 (2026-11-19, dry run; owner question)** — the installer seeded every business module's navigation entries although the modules' namespaces were missing from the project's `autoload.psr-4`. Not a doc error but two different sources: modules are registered (`moduleManager.inc.php`, routes, migrations) only from the PROJECT's `autoload.psr-4` (`additionalPsr4Paths`), while `writeDataFiles()` and `seedNavigation()` read `frameworkDataRoots()` — every INSTALLED package whose own psr-4 starts with `Z77`. So INSTALL-AI.md Step 3 «Without it: no screens, no routes, no tables» holds for routes and tables, but the menu (and the module's `data/` seeds) arrive anyway, the entries leading to unregistered routes. Whether the backend menu hides an entry whose route is not registered was not checked. Owner to decide: (a) seed data + navigation only for registered modules, or (b) keep seeding all installed packages and have the guide say «the menu entries appear, but lead nowhere until the line is added». Behaviour unchanged until then. **Investigated 2026-11-19 (not changed):** both `writeDataFiles()` and `seedNavigation()` take `frameworkDataRoots()` — ALL installed packages with a `Z77\` psr-4 — and the kernel (`Z77\Core` / `Shared`, not a `Module\*`), the `data/` starter content and per-module `*.default.json` (also read by modules that are registered later) all share that one root list. Filtering to the `moduleManager` set is cheap for navigation alone but then (1) the kernel's own entries (login/logout, starter pages) need an explicit exemption, (2) a module registered later gets its entries only on the next install (add-only merge makes that safe, but the data seeds, seed-once per file, would diverge from the navigation), (3) ADR-050's override tier and `NavigationSeedSource` (backend import) read the same roots, so the three would disagree. Not a silent fix; owner question stays: (a) filter both data and navigation, (b) keep, guide says «menu appears, leads nowhere until the line is added». Since 2026-11-19 the installer at least warns (INST-MODULE-UNREGISTERED-001), which makes (b) tolerable.
- **INST-NAV-SHARED-001 (2026-11-12, reported by the z77.ch session at the mobile-receipts deploy)** — `seedNavigation()` (step 15b) merges the packages' `navigation.d` seeds only into the LOCAL `data/framework/routing/navigation.json`. On a release layout whose `data/` is SHARED (`.releases/target.json` `shared`), the server's navigation never gets a new module's entries: z77.ch merged «Geräte», «Belegjournal», «Belegvorlagen», «Zahlungsarten» by an ad-hoc script over `NavigationSeeds::discover()` / `read()` / `merge()` on the release's vendor data roots. Wanted: a bin step (e.g. `vendor/bin/z77-nav-seed --data=<shared data dir>`, add-only like ADR-050, idempotent, dry-run first) the deploy can run against the shared data. Not built; to check first: the backend import's vendor source already folds the seeds in (ADR-050 §4, `NavigationSeedSource`) and plans a missing entry as `new` against the RUNNING installation's data — on the server that is the shared `data/`, so it may already be the manual route. Reminder for a consumer project adding a module: besides `require` + the path repo, the module's namespace MUST be in the project's `autoload.psr-4` («adding a module» above), else `moduleManager.inc.php` does not register it — no routes, no migrations seen by `z77-db`.
- **INST-OVERRIDE-ASSETS-001 (2026-11-11, reported by a client project's session; owner's go open)** — assets under a project's `override/…/res/assets` are never published by the installer (only package assets reach `public/assets`). Every project needs its own copy step (that project: a Node build script for the frontend, a PHP setup script for the backend). Wanted: a documented installer step (or a hook) for project-owned assets.
- **INST-CONFIG-001** (filed as a Packagist blocker; the split packages went public 2026-07-15 with it open) — classify the remaining framework-derived config targets `bootstrap.inc.php`, `moduleManager.inc.php`, `fileFinder.inc.php`: regenerate-always is likely correct, confirm each carries no developer-adjusted value. Done so far: `i18n.inc.php` and `auth.inc.php` seed-once, `public/` seed-once (ADR-024), data files file-level seed-once with the backend import as the merge answer (ADR-032), navigation add-only merge ([ADR-050](../02-decisions/adr-050-module-navigation-seeds.md)).
- ARCH-C: split `Install.php` into separate classes (low priority)
- Audited with INST-ASSET-DIFF-001 and deliberately left alone (seed-once or regenerated by design): `data/**/*.json`, the seed-once `config/client/*` files (ADR-032), the generated `config/vendor/*`, `cron/run.php`, the deny `.htaccess` files and the project `CLAUDE.md` — a framework change there is a manual migration note.
- **INST-DEV-PARALLEL-001 — `php -S` drops parallel requests** (reported by studio-vonaarburg.ch 2026-12-09 as FW-21; reject-candidate). PHP's built-in server answers one request at a time; parallel requests of a page (images, scripts, a fetch) wait or fail — the project reruns. `PHP_CLI_SERVER_WORKERS` helps on Linux / macOS only, not on Windows. Not a framework bug; at most a line in the dev-environment handbook. Owner's call: reject or document.
