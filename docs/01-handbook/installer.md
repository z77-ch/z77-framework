# Installer — Automatic Project Setup

**Date:** 2026-04-06 · overview and flow checked against `Install::execute()` 2026-11-14
**Status:** `[DONE]`
**File:** `packages/kernel/core/src/Installer/Install.php`

---

## What is the Installer?

The installer is a Composer script that runs automatically after every `composer install` and `composer update`. It takes the project configuration from `composer.json` and:

1. Seeds `public/` (entry point, favicon, assets) on the first install; afterwards `public/` belongs to the developer and is only refreshed where a file is provably untouched ([ADR-024](../02-decisions/adr-024-asset-ownership-and-first-install-seed.md), [ADR-025](../02-decisions/adr-025-asset-drift-report-on-update.md), [ADR-026](../02-decisions/adr-026-opt-in-interactive-asset-deploy.md))
2. Creates the complete directory structure
3. Writes the generated config into `config/vendor/` (regenerated every run) and seeds the hand-maintained config into `config/client/` once ([ADR-036](../02-decisions/adr-036-config-split-vendor-client.md))
4. Seeds data files, the modules' navigation entries, the first admin, the project `CLAUDE.md` and a few safety files once

No manual setup is required after installation. The installer ensures every new project is immediately runnable.
The work-area detail (rules, known issues) is in [`../topics/installer.md`](../topics/installer.md).

---

## When Does It Run?

```json
"scripts": {
    "post-install-cmd": ["Z77\\Core\\Installer\\Install::run"],
    "post-update-cmd":  ["Z77\\Core\\Installer\\Install::run"]
}
```

Both hooks call the same method. `Install::run()` creates a fresh installer instance on every call — state is held in instance properties, so repeated calls are always clean.

---

## Configuration in `composer.json`

All installer configuration lives in the `extra` section of the project's `composer.json`:

```json
"extra": {
    "core-bootstrap": { ... },
    "core-module-manager": { ... },
    "directories": { ... }
}
```

### `core-bootstrap`

Controls the fundamental paths and behaviour of the framework.

| Key | Default | Description |
|---|---|---|
| `debug` | `false` (the skeleton sets `true`) | Enable debug mode (affects error display, cache behaviour) — written as the flag `var/state/debug.flag` |
| `cacheDebug` | `false` | Enable cache hit/miss logging |
| `timeZone` | `Europe/Zurich` | PHP timezone for date formatting in generated files |
| `htmlRoot` | `public` | Public web root directory name |
| `overrideDir` | `override` | Root directory for CE override files |
| `moduleDir` | `module` | Sub-directory name inside the override tree for modules |
| `assetDir` | `assets` | Asset directory name inside the web root |
| `tplDir` | `res/view/templates` | Template directory path relative to a module root |

> **No `cacheDir` key since ADR-035.** The page cache, the APCu stamp and the
> DEBUG / `noindex` flags live at fixed release-local paths (`var/cache`,
> `var/state`, published as `ABS_VAR_PATH` / `ABS_STATE_PATH`). They are part of
> the release-structure contract, not a project setting — a configurable path
> could be pointed back into a shared store, which is exactly the defect ADR-035
> removes. A leftover `cacheDir` in an installed `config/vendor/bootstrap.inc.php` is
> ignored; `.releases/check.php` warns about it.

**Example:**
```json
"core-bootstrap": {
    "debug": true,
    "timeZone": "Europe/Zurich",
    "htmlRoot": "public",
    "overrideDir": "override",
    "moduleDir": "module",
    "assetDir": "assets",
    "tplDir": "res/view/templates"
}
```

---

### `core-module-manager`

Defines the namespace convention for framework packages and modules.

| Key | Default | Description |
|---|---|---|
| `frameworkPrefix` | `Z77` | Top-level namespace of the framework (e.g. `Z77`) |
| `modulePrefix` | `Module` | Second-level namespace segment for modules (e.g. `Module`) |
| `defaultModule` | `frontend` | Module loaded when no route matches |

These two prefix values determine which namespaces count as framework (`Z77\*`) and which as modules (`Z77\Module\*`). The module list in `config/vendor/moduleManager.inc.php` is built from the **project's own** `autoload.psr-4` — every `Z77\Module\{Name}\` entry there is a module; a package in `vendor/` without such an entry is not ([`create-module.md`](create-module.md#how-a-module-is-discovered)).

**Example:**
```json
"core-module-manager": {
    "frameworkPrefix": "Z77",
    "modulePrefix": "Module",
    "defaultModule": "frontend"
}
```

---

### `directories`

Defines which directories the installer creates. All paths support placeholders (see below).

#### `moduleTree`

Directory structure created for each detected module. The installer iterates over every module namespace found in `autoload.psr-4` and creates this tree for each one.

```json
"moduleTree": {
    "controllers": "<*overrideDir*>/<moduleDir>/<*module*>/src/Ui/Controllers",
    "appConfig":   "<*overrideDir*>/<moduleDir>/<*module*>/src/App/Config",
    "domain": {
        "entities":     "<*overrideDir*>/<moduleDir>/<*module*>/src/Entities",
        "repositories": "<*overrideDir*>/<moduleDir>/<*module*>/src/Repositories",
        "validators":   "<*overrideDir*>/<moduleDir>/<*module*>/src/Validators",
        "services":     "<*overrideDir*>/<moduleDir>/<*module*>/src/Services"
    },
    "res": "<*overrideDir*>/<moduleDir>/<*module*>/<tplDir>"
}
```

Nested objects are supported — the installer recurses into them.

#### `publicAssetTree`

Directory structure created for public assets for each module. Only module namespaces (`Z77\Module\*`) get these directories.

```json
"publicAssetTree": {
    "asset_css":     "<htmlRoot>/<assetDir>/<*module*>/css",
    "asset_js":      "<htmlRoot>/<assetDir>/<*module*>/js",
    "asset_images":  "<htmlRoot>/<assetDir>/<*module*>/images",
    "asset_storage": "<htmlRoot>/storage"
}
```

#### `logs`

Log directory. Accepts a string or array of strings.

```json
"logs": "logs"
```

---

### Placeholders

Directory paths can contain two types of placeholders:

| Placeholder | Resolved From | Example Value |
|---|---|---|
| `<htmlRoot>` | `core-bootstrap.htmlRoot` | `public` |
| `<*overrideDir*>` | `core-bootstrap.overrideDir` + `frameworkPrefix` | `override/z77` |
| `<moduleDir>` | `core-bootstrap.moduleDir` | `module` |
| `<assetDir>` | `core-bootstrap.assetDir` | `assets` |
| `<tplDir>` | `core-bootstrap.tplDir` | `res/view/templates` |
| `<*module*>` | Module name derived from namespace | `frontend` |

Placeholders surrounded by `<*...*>` are dynamic (per-module values). Placeholders surrounded by `<...>` are static (from config).

---

## PSR-4 Autoload — Override Paths

The installer also reads the project's `autoload.psr-4` section to find the override directory paths:

```json
"autoload": {
    "psr-4": {
        "Z77\\Core\\":             ["override/z77/core/src/"],
        "Z77\\Shared\\":           ["override/z77/shared/src/"],
        "Z77\\Persistence\\":      ["override/z77/persistence/src/"],
        "Z77\\Module\\Frontend\\": ["override/z77/module/frontend/src/"]
    }
}
```

These paths serve two purposes:

1. **Override directories** — The installer creates the directories so they are ready to receive override files (CE principle).
2. **FileFinder config** — These paths become the `sourcePaths` entries in `fileFinder.inc.php`, telling the FileFinder where to look for override files before falling back to vendor.

Namespaces matching `Z77\Module\*` are additionally recognised as modules and get their own `moduleTree` and `publicAssetTree` directories.

---

## What the Installer Creates

### Copied Files — `public/`

The installer copies the entire `public/` directory from the `z77/kernel` package (`core/public/`) into the project's web root:

| File | Purpose |
|---|---|
| `index.php` | Application entry point — bootstraps the framework |
| `.htaccess` | Apache mod_rewrite: www redirect, HTTPS force, all requests → `index.php` |
| `favicon.ico`, `favicon.svg`, `favicon-96x96.png` | Browser favicon |
| `apple-touch-icon.png` | iOS home screen icon |
| `site.webmanifest` | Web app manifest |
| `web-app-manifest-192x192.png`, `web-app-manifest-512x512.png` | PWA icons |

Overwrite behaviour (independent of the `debug` flag):
- **First install** (`public/` does not exist) — the whole baseline is copied.
- **Every later run** — `public/` belongs to the developer (ADR-024). The installer refreshes only a
  file still byte-identical to the copy it published itself, adds a file `public/` never had, and
  takes back a published copy of a file the packages dropped (if unchanged). Everything else is
  listed as drift (ADR-025) and deployed only on an explicit yes per file in an interactive
  terminal (ADR-026); a non-interactive run names the stale files and changes nothing.

---

### Generated and Seeded Config Files — `config/`

Two tiers ([ADR-036](../02-decisions/adr-036-config-split-vendor-client.md)):

- **`config/vendor/`** — `bootstrap`, `moduleManager`, `fileFinder`. Generated from `composer.json`
  and the installed packages and **regenerated on every run** — never edit them by hand.
- **`config/client/`** — `auth`, `i18n`, `backup`, `mail`, `systemConfig`, `database` (and
  `geoip` when used). **Seed-once**: written with defaults when missing, never overwritten — they
  are the installation's own settings and hold credentials (never commit them).

A flat legacy `config/` is migrated automatically on the next run (generated leftovers
regenerated, seed-once files renamed so hand edits survive).

#### `config/vendor/bootstrap.inc.php`

The merged result of the defaults and the project's `core-bootstrap` config. Read by `Bootstrap` at startup.

```php
<?php
// Auto-generated by Z77 Core Installer
return [
    'debug'           => true,
    'timeZone'        => 'Europe/Zurich',
    'htmlRoot'        => 'public',
    'overrideDir'     => 'override',
    // ...
];
```

#### `config/vendor/moduleManager.inc.php`

The merged result of the defaults and the project's `core-module-manager` config, plus the auto-detected module list. Read by `ModuleManager` at startup.

```php
<?php
// Auto-generated by Z77 Core Installer
return [
    'frameworkPrefix' => 'Z77',
    'modulePrefix'    => 'Module',
    'modules' => [
        'frontend' => [],
    ],
];
```

The `modules` array is populated automatically from the module namespaces found in `autoload.psr-4`. No manual registration is required.

#### `config/client/auth.inc.php`

The merged result of the defaults and the project's `core-auth` config. Holds the installation-wide `passwordTier` (bound to the `Z77\Shared\Auth\PasswordTier` enum). See [`docs/topics/security.md`](../topics/security.md).

The same file holds the login limits (`loginFailuresPerUsernameIp`, `loginFailuresPerIp`) and, since 2026-11-20, how long a backend login lasts and whether a device may stay signed in: `sessionIdleMinutes` (60), `sessionLifetimeHours` (12), `rememberDevice` (true), `rememberDeviceDays` (30), `rememberSkipsSecondFactor` (true). The file is seed-once: an installation from before a key simply does not have it and runs on the default; add the key by hand to change it. A value that is no positive whole number (or no boolean) stops every page. Meaning of each key: [`docs/topics/login.md`](../topics/login.md) → «session lifetime and remembered device».

```php
<?php
// Auto-generated by Z77 Core Installer
return [
    'passwordTier' => 'strong',
];
```

#### `config/client/i18n.inc.php`

The merged result of the defaults and the project's `core-i18n` config — the system language policy (ADR-013).

```php
<?php
// Auto-generated by Z77 Core Installer
return [
    'defaultLanguage' => 'de',
    'languages'       => ['de', 'en', 'fr'],
];
```

---

### Seeded Data Files — `data/`

JSON files are written when missing only. If the file already exists it is never overwritten — these are live data files that the application writes to.
The installer walks **every installed package** for `*.default.json` files under its `data/`
(e.g. kernel `core/data/…`, module-dms `data/documents/folders.default.json`); on a path collision
the first package wins. Starter content is seeded on the first install only.

| File (examples) | Source default |
|---|---|
| `data/framework/routing/navigation.json` | `packages/kernel/core/data/framework/routing/navigation.default.json` |
| `data/framework/seo/metadata.json` | `packages/kernel/core/data/framework/seo/metadata.default.json` |

**Navigation seeds** ([ADR-050](../02-decisions/adr-050-module-navigation-seeds.md)): each module
brings its menu entries in `data/framework/routing/navigation.d/*.json`. Every run ADDS the
entries the installation's `navigation.json` does not hold yet and changes nothing that exists.

`data/framework/auth/backendUsers.json` is **not** seeded from a default — no credential is shipped (the framework is open source). The admin is created by `provisionAdmin()`: an interactive install prompts for a password; a non-interactive install writes a one-time `SETUP_TOKEN` under `data/framework/auth/` and defers admin creation to `/backend/system/setup/setup`. See [First Login](#first-login) and [`docs/topics/security.md`](../topics/security.md).

---

## First Login

How the first backend login works depends on whether the installer could ask for a password.

| Install | What exists afterwards | First login |
|---|---|---|
| interactive (a terminal on stdin) | the account `admin` (role `superUser`) with the password you typed | `/login`, user `admin` |
| non-interactive (`--no-interaction`, CI, an AI assistant's shell, `composer dev`, no terminal) | **no account**, a one-time token in `data/framework/auth/SETUP_TOKEN` | the setup screen first, then `/login` |

**After a non-interactive install:**

1. Read the token from `data/framework/auth/SETUP_TOKEN` on the server (a file, never served by
   the web server). Do not paste it anywhere else.
2. Open `/backend/system/setup/setup` (no friendly alias by design), enter the token, choose a
   username and password. The account gets the role `superUser`; the token is deleted.
3. Sign in at `/login`.

You don't need to remember the URL: while the token exists and no backend user does, the login
page shows «Noch kein Admin angelegt → Erstes Setup» with a link to the setup screen, and the
installer ends every run with the token file and the URL. Both disappear once the account
exists. The setup screen locks for good as soon as any backend user exists.

After the first login the backend dashboard shows «Ersteinrichtung», the next open setup steps as
links ([business-suite-setup.md §4](business-suite-setup.md#4-first-steps-in-the-backend)).

`composer dev` runs `composer install --no-interaction`, so it always takes the token path when
no account exists yet.

---

#### `config/vendor/fileFinder.inc.php`

The path map used by `FileFinder` to locate files at runtime. Contains the override paths first, then the vendor paths — this is what implements the CE (Client Extension) principle.

```php
<?php
// Auto-generated by Z77 Core Installer
// ABS_BASE_PATH, not dirname(__DIR__): __DIR__ resolves symlinks, so a
// symlinked config/ would anchor these paths in the link target's tree
// (the release layout does exactly that — see release-structure.md).
$vendorDir = ABS_BASE_PATH.'/vendor/';
$baseDir   = ABS_BASE_PATH.'/';

return [
    'resourceDir' => [
        'sourceDir' => 'src',
        'assetDir'  => 'assets',
        'tplDir'    => 'res/view/templates',
    ],
    'namespaces' => [
        'Z77\\Module\\Frontend\\' => [
            'sourcePaths' => [$baseDir.'override/z77/module/frontend', $vendorDir.'z77/module-frontend'],
            'assetPaths'  => [$baseDir.'public/assets/frontend', $baseDir.'public/assets/vendor/z77/module-frontend'],
        ],
        // ... more namespaces
    ],
];
```

The order of `sourcePaths` is significant: override paths come first, vendor paths come second. `FileFinder` uses this order to implement the override lookup.

---

### Created Directories

For a typical project with a `frontend` module, the installer creates:

```
override/
└── z77/
    ├── core/src/                              ← override for z77/kernel (Core)
    ├── shared/src/                            ← override for z77/kernel (Shared)
    ├── persistence/src/                       ← override for z77/kernel (Persistence)
    └── module/
        └── frontend/
            ├── src/                           ← override for z77/module-frontend
            │   ├── Ui/Controllers/
            │   ├── App/Config/
            │   └── Entities/ · Repositories/ · Validators/ · Services/
            └── res/view/templates/            ← template overrides

public/
└── assets/
    └── frontend/
        ├── css/
        ├── js/
        └── images/
    storage/

logs/
```

Directories that already exist are silently skipped.

---

## Execution Flow (Step by Step)

```
composer install
    │
    └── Install::run()
            │
            └── new Install($event)->execute()
                    │
                    ├── 1. Load config (extra → merge with defaults)
                    ├── 2. Validate mandatory config keys
                    │
                    ├── 3. Read PSR-4 paths from autoload (override dirs)
                    ├── 4. Build path maps (configPaths, publicAssetPaths)
                    │       ├── override paths from autoload.psr-4
                    │       └── vendor paths from installed packages
                    │
                    ├── 5. public/: first install → copy the baseline;
                    │       later runs → drift report, refresh untouched files only
                    │
                    ├── 6. Create directories
                    │       ├── Override dirs (from autoload.psr-4)
                    │       ├── Module tree (per module from directories.moduleTree)
                    │       ├── Public asset tree (per module from directories.publicAssetTree)
                    │       └── Logs dir
                    ├── 7. Seed cron/run.php (seed-once)
                    │
                    ├── 8. Migrate a flat config/ into config/vendor + config/client (once)
                    ├── 9. Write config/vendor/bootstrap + moduleManager (regenerated)
                    ├── 10. Seed config/client/auth, i18n, backup, mail, systemConfig, database (seed-once)
                    ├── 11. Write config/vendor/fileFinder.inc.php (regenerated)
                    ├── 12. Seed data files from every package's *.default.json (seed-once)
                    ├── 13. Add missing navigation entries from navigation.d seeds (ADR-050)
                    ├── 14. Provision the first admin (password prompt, or a one-time SETUP_TOKEN)
                    ├── 15. Write the DEBUG flag into var/state (ADR-035)
                    ├── 16. Seed deny .htaccess files into stores that must never be web-reachable
                    ├── 17. Seed the project CLAUDE.md (seed-once)
                    │
                    ├── 18. Notices: missing canonicalBaseUrl, demo installation (isDemo), asset drift, opt-in asset deploy
                    ├── 19. Offer `composer require --dev z77/docs` (interactive)
                    └── 20. While the first admin is pending: token file + setup URL (last lines)
```

The order is `Install::execute()`'s; read it there when in doubt.

---

## Adding a New Module

To add a new module to a project, add its override namespace to `autoload.psr-4`:

```json
"autoload": {
    "psr-4": {
        "Z77\\Module\\Blog\\": ["override/z77/module/blog/src/"]
    }
}
```

Then run:

```bash
composer install
```

The installer automatically:
- Creates the `override/z77/module/blog/src/` directory
- Creates the full `moduleTree` structure for `blog`
- Creates the `publicAssetTree` directories for `blog`
- Registers `blog` in `config/vendor/moduleManager.inc.php`
- Adds `blog` paths to `config/vendor/fileFinder.inc.php`

No other changes are required.

---

## Defaults Reference

If a key is missing from `composer.json`, the framework default is used:

| Key | Default |
|---|---|
| `debug` | `false` (the skeleton sets `true`) |
| `cacheDebug` | `false` |
| `timeZone` | `Europe/Zurich` |
| `htmlRoot` | `public` |
| `overrideDir` | `override` |
| `moduleDir` | `module` |
| `assetDir` | `assets` |
| `frameworkPrefix` | `Z77` |
| `modulePrefix` | `Module` |
| `defaultModule` | `frontend` |
| `tplDir` | `res/view/templates` |
