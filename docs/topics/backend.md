# backend

2026-12-20

## entry

1. `packages/module-backend/src/Ui/Controllers/BackendAbstractController.php` — base class for all backend controllers: auto-injects `userPreferences`, `bePalette`, `beTheme` into context
2. `packages/kernel/shared/src/Services/CurrentUserService.php` — per-request cache for `BackendUser` entity + preferences logic
3. `packages/module-backend/src/Ui/Controllers/System/SystemController.php` — clear-cache, debug-toggle, save-preferences
4. `packages/module-backend/src/App/Config/backendConfig.inc.php` — module config (default group, group defaults, access deviations per controller, jobs, dashboard contributor, import whitelist); the role hierarchy itself is `AuthRole` (kernel)
5. `packages/module-backend/src/Ui/Controllers/System/BackendUserController.php` — user administration (flat list, add/edit/delete, drag&drop reorder)

## file map

SOURCE=/packages/module-backend/src/App/Config/backendConfig.inc.php
SOURCE=/packages/module-backend/src/Ui/Config/layoutConfig.inc.php
SOURCE=/packages/module-backend/res/view/templates/html-guest-skeleton.tpl.php
SOURCE=/packages/module-backend/src/Ui/Config/System/loginControllerConfig.inc.php
SOURCE=/packages/module-backend/src/Ui/Config/System/setupControllerConfig.inc.php
SOURCE=/packages/module-backend/src/Ui/Controllers/BackendAbstractController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/AbstractTreeEntityController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/DashboardController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/SystemController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/LoginController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/System/SetupController.php
SOURCE=/packages/module-backend/res/view/templates/System/SetupController/setupAction.tpl.php
SOURCE=/packages/module-backend/src/Ui/Controllers/Content/NavigationController.php
SOURCE=/packages/module-backend/src/Ui/Controllers/Content/MetaDataController.php
SOURCE=/packages/module-backend/res/view/templates/Content/NavigationController/listAction.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Content/MetaDataController/listAction.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Content/MetaDataController/edit.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Content/MetaDataController/confirmDelete.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/DashboardController/overviewAction.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/DashboardController/overview.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Backend/Guide/backendBasics.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Backend/Guide/usersAndRoles.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/BackendUserController/list.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/BackendUserController/edit.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/BackendUserController/twoFactor.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/BackupController/list.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/JobController/list.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/ImportController/list.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/FormLogController/list.help.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/StatsController/list.help.tpl.php
SOURCE=/packages/module-backend/src/Ui/Controllers/Service/LogFileController.php
SOURCE=/packages/module-backend/res/view/templates/Service/LogFileController/listAction.tpl.php
SOURCE=/packages/module-backend/res/view/templates/Service/LogFileController/list.help.tpl.php
SOURCE=/packages/module-backend/src/Ui/DashboardBoard.php
SOURCE=/packages/module-backend/src/Dashboard/ServiceDashboard.php
SOURCE=/packages/module-backend/src/Dashboard/ProjectHealthDashboard.php
SOURCE=/packages/kernel/shared/src/ProjectHealth/ProjectChecks.php
SOURCE=/packages/kernel/shared/src/ProjectHealth/ProjectCheck.php
SOURCE=/packages/kernel/shared/src/ProjectHealth/SetupCheck.php
SOURCE=/packages/kernel/shared/src/ProjectHealth/CheckCategory.php
SOURCE=/tests/project-health.php
SOURCE=/tests/project-health-fresh.php
SOURCE=/packages/module-backend/res/scss/components/_overview.scss
SOURCE=/packages/kernel/shared/src/Dashboard/DashboardContributors.php
SOURCE=/packages/kernel/shared/src/Dashboard/DashboardContributor.php
SOURCE=/packages/kernel/shared/src/Dashboard/DashboardEntry.php
SOURCE=/packages/kernel/shared/src/Dashboard/Severity.php
SOURCE=/tests/backend-dashboard.php
SOURCE=/packages/module-backend/res/view/templates/partials/subnav.tpl.php
SOURCE=/packages/module-backend/res/view/templates/partials/shell/topbar.tpl.php
SOURCE=/packages/module-backend/res/view/templates/partials/shell/crumb.tpl.php
SOURCE=/packages/module-backend/src/Ui/BackendMenu.php
SOURCE=/packages/kernel/shared/src/Navigation/MenuConditions.php
SOURCE=/packages/kernel/shared/src/Navigation/MenuCondition.php
SOURCE=/tests/backend-access.php
SOURCE=/tests/backend-menu-conditions.php
SOURCE=/packages/module-backend/res/view/templates/html-shell-skeleton.tpl.php
SOURCE=/packages/kernel/shared/res/assets/js/core.js
SOURCE=/packages/kernel/shared/res/assets/js/panel-toggle.js
SOURCE=/packages/kernel/shared/src/Controller/RouteInfoTrait.php
SOURCE=/packages/module-frontend/src/Ui/Controllers/AbstractFrontendController.php
SOURCE=/packages/module-frontend/res/view/templates/partials/adminOverlay.tpl.php
SOURCE=/packages/module-frontend/src/Ui/Controllers/Main/AdminPanelController.php
SOURCE=/packages/module-frontend/res/scss/admin-overlay.scss
SOURCE=/packages/module-backend/res/assets/js/appearance.js
SOURCE=/packages/module-backend/res/scss/components/_list.scss
SOURCE=/packages/module-backend/res/assets/js/navigation/list.js
SOURCE=/packages/module-backend/src/Ui/Controllers/System/BackendUserController.php
SOURCE=/packages/module-backend/res/view/templates/System/BackendUserController/listAction.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/BackendUserController/edit.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/BackendUserController/confirmDelete.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/BackendUserController/_row.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/BackendUserController/twoFactor.tpl.php
SOURCE=/packages/module-backend/res/view/templates/System/BackendUserController/confirmTwoFactorReset.tpl.php
SOURCE=/packages/module-backend/src/TwoFactor/BackendTwoFactor.php
SOURCE=/tests/backend-2fa.php
SOURCE=/packages/module-backend/res/assets/js/backend-user/list.js
SOURCE=/packages/module-backend/res/assets/js/password-meter.js
SOURCE=/packages/kernel/shared/src/Validators/BackendUserValidator.php
SOURCE=/packages/kernel/shared/src/Entities/BackendUser.php
SOURCE=/tests/backend-user-identities.php
SOURCE=/packages/kernel/shared/src/Auth/PasswordPolicy.php
SOURCE=/packages/kernel/shared/src/ValueObjects/UserPreferences.php
SOURCE=/packages/module-backend/src/App/Config/Palettes.php

## mental model

The backend is the admin UI. URL schema is 4 segments — `/backend/{group}/{controller}/{action}` (see ADR-005). Default group is `system` (set in `backendConfig`); each declared group has a default controller in `groupDefaults`; the default action is the module-level convention `list` — a controller config entry states only a **deviation** (role or defaultAction; AUTH-B003, see [`routing.md`](routing.md)). Layout follows the Werkbank design: topbar (area switcher, environment switcher, help, avatar) + the band (action cell, toolbar) + crumb row + rail (left tree, `partials/subnav`) + work area, see [`backend-screen.md`](../01-handbook/backend-screen.md). The service panel (avatar) exposes Info (routing context), the «Schnell-Einstellungen» Debug-Toggle, Noindex-Toggle (site-wide crawl block, see [`metadata.md`](metadata.md) SEO-NOINDEX-001) and Clear-Cache (each only when `canReach()` allows it — ADMIN), «Aussehen» (dark mode, palette, font size), «Zwei-Faktor-Schutz» and «Abmelden». The Noindex-Toggle live-updates its indicator AND the persistent shell Störer (`#js-noindex-banner`) via `system/cache.js`. Störer bands share one component (`.be-shell-banner`, [`css-backend.md`](css-backend.md)) and one body slot each; the second user is the missing installation identity (`systemBanner`, ADR-030) — it has no toggle and is rendered only when it applies.

- The shell's own Fetch endpoints live in `SystemController` (clear-cache, toggle-debug, toggle-noindex, save-preferences) under group `system`; every screen controller answers its own fetches (dialogs, rows, ⋮ menus).
- Controllers are organised into group subdirectories: `Ui/Controllers/System/` (`Dashboard`, `System`, `Login`, `Setup`, `BackendUser`, `Assistant`, `Help`, `ApiAppUser`), `Ui/Controllers/Content/` (`Content`, `MetaData`, `Translation`, `Navigation`, `NavigationAlias`), `Ui/Controllers/Service/` (`Backup`, `EmailSettings`, `FormLog`, `Import`, `Job`, `Stats`, `Outbox`, `MemberAccounts`), and the thin mounts of other modules under `Finance/`, `Order/`, `Contact/`, `Documents/` (ADR-018). `BackendAbstractController` and `AbstractTreeEntityController` stay flat in `Ui/Controllers/`.
- User preferences (palette, dark-mode, font scale) are persisted server-side per `BackendUser`. `CurrentUserService` caches `BackendUser` per request.
- Palette + theme are applied via `data-be-palette` / `data-be-theme` attributes on the `<html>` element — written server-side by `BackendAbstractController::html()` from `userPreferences`. CSS selectors in `_colors.scss` activate the matching token set on first paint (no FOUC, no JS needed).
- `appearance.js` updates the same `<html>` data-attributes on user clicks (instant CSS switch via selectors), then POSTs to `/backend/system/system/save-preferences` for persistence (fire-and-forget). No JS-side token mirror — `_colors.scss` is single source of truth.
- Backend JS: shared `core.js` (fetch + flash/message + popup + field validation + envelope dispatch — see [`fetch.md`](fetch.md)) + shared `panel-toggle.js` (generic, data-attribute dropdown/collapse toggle — drives the topbar environment switcher, the avatar service panel, and the avatar "Info"/"Aussehen" collapsibles) + `appearance.js` + `system/cache.js` + `shell.js`; per-screen scripts are added with `addJs()` (e.g. `backend-user/list`, `navigation/list`). There is no inline script and no `partials/footer.tpl.php` any more (see [`css-backend.md`](css-backend.md) «JavaScript»).
- Action-specific CSS/JS is registered in the controller via `addCss()`/`addJs()` (called after `$this->html()`). No inline `<style>` or `<script>` blocks in templates.
- **The menu follows the access config (ADR-045 §2).** `BackendAbstractController::html()` builds `backendMenu` (`BackendMenu::forCurrentUser()`) for a logged-in user; topbar, subnav and crumb render only what it returns. An entry is shown when `AuthService::canReach()` — the same resolution AccessGuard applies — lets the user open its target — and, opt-in, the data condition a module registered for that route says the entry makes sense (`menuConditions`, 2026-11-24); see «menu follows access» below. Dashboard cards and the service-panel switches (`shellTools`: debug / noindex / clear-cache) use the same check.
- **The active section** comes from the navigation cursor, not from the controller: `BackendMenu::activeSection()` (topbar module switcher, `partials/subnav.tpl.php` → `children()`), `activeTrail()` (crumb, tab title). A screen without its own menu entry names its place with `NAV_CURSOR` (NAV-CURSOR-001). The `'activeSection'` context key that `DashboardController` still passes is read by no template (left over from the removed `header.tpl.php`).

## groups

Backend groups exist for UI organisation only — they are NOT business-domain boundaries (see ADR-005 §11).

| Group | Default controller | Purpose |
|---|---|---|
| `system` | `dashboard` | Technical/system UI: dashboard, login/logout/2FA/password reset, first-run setup, user management (`backend-user`), app users (`api-app-user`, module-api mount), the KI-Assistent endpoints, the service-panel switches (cache, debug, noindex, appearance) |
| `content` | `navigation` | Content management (menu section «Webseiten»): content documents, SEO metadata (see [`metadata.md`](metadata.md)), translations, navigation and its aliases. A stylesheet editor is not built |
| `service` | `backup` | Installation service tools (topbar section «Service»): backups (SUPER_USER, see [`backup.md`](backup.md)), jobs (SUPER_USER, [`jobs.md`](jobs.md)), data import (SUPER_USER, [`import.md`](import.md)), e-mail settings (ADMIN, see [`mail.md`](mail.md)), the form log with the country blocklist (ADMIN, [`forms.md`](forms.md)), the web statistics (ADMIN, [`stats.md`](stats.md)), the mail outbox «Postausgang» (ADMIN, module-mailing mount, see [`mailing.md`](mailing.md)) and the member accounts (ADMIN, module-member mount, no seed entry) |
| `finance` | `tax-code` | Business master data and bookkeeping of the order/debtor/financial plan (ADR-040), all thin mounts of other modules: tax codes (`tax-code`, module-vat, [`vat.md`](vat.md)); chart of accounts, fiscal years, journal, change log, the ledger reports and the VAT returns (`account`, `fiscal-year`, `journal`, `change-log`, `report`, `vat-return` — read-only since 2026-11-24, stage S1b, module-financial, [`financial.md`](financial.md); `report` has no list — `defaultAction` `trial-balance`, a deviation entry in `backendConfig`); debtors, invoices, invoice journal, dunning, payment receipts and the debtor master data (`debtor`, `debtor-profile`, `invoice`, `invoice-journal`, `dunning`, `bank-import`, `payment-terms`, `payment-target`, `dunning-level`, module-debtor, [`debtor.md`](debtor.md)); receipts (`receipt-journal`, `receipt-template`, `payment-method`, module-receipt); the mandator (`mandator`, module-mandator, [`mandator.md`](mandator.md); ONE record, `defaultAction` `edit`). Resolves only in projects that install the owning module |
| `documents` | `drive` | The DMS Drive and the byte delivery (`drive`, `document` — mounts of module-dms, see [`documents.md`](documents.md)); `document` defaults to `preview` (deviation entry), the Drive's media picker is EDITOR |
| `contact` | `contact` | Contacts with typed addresses and the address types (fragments of `module-contact`, see [`contact.md`](contact.md)). Proposed group, not owner-confirmed yet |
| `order` | `order` | Order processing (P7 slim, `p7-order-plan.md` §3): the orders (`order`, the group default — fragment of `module-order`, see [`order.md`](order.md)), the article master and product groups (`article`, `product-group` — fragments of `module-article`, see [`article.md`](article.md)), the order statuses (`order-status`, module-order). Resolves only in projects that install the owning module |

## controllers

| Controller | Group | Default action | Notes |
|---|---|---|---|
| `DashboardController` | `system` | `overview` | Entry page after login, role EDITOR (every backend user lands here, ADR-045). Built per ADR-052 (see «dashboard» below): one tile per visible menu section (`DashboardBoard::tilesFrom(BackendMenu)`, the same menu instance the shell renders), the modules' entries from the `dashboard` registry, each kept only when `canReach()` allows its target, the pending list below the tiles; short help attached (`overview.help`). The former `CARDS` constant is gone. URL: `/backend/system/dashboard/overview`. |
| `LoginController` | `system` | `login` | Extends `AbstractBaseController` (NOT a security controller); see [`login.md`](login.md). URL: `/backend/system/login/login`, alias `/login`. |
| `SystemController` | `system` | n/a (POST-only) | Fetch endpoints only (no HTML render). No config entry — the `list` convention resolves `/backend/system/system` to a `listAction` that does not exist → 404 by design (ADR-005 §SystemController Default Action; mechanism updated by AUTH-B003). |
| `AssistantController` | `system` | n/a (Fetch-only) | The KI-Assistent (ADR-055): `config` (GET JSON) + `ask` (POST SSE), role EDITOR — every logged-in backend user. 404 while the assistant is not configured. Wiring in `Ui/Assistant/BackendAssistant`, details in [`kibot.md`](kibot.md) «backend KI-Assistent». |
| `ApiAppUserController` | `system` | `list` | Stammdaten › System › App-Benutzer (module-api, ADR-058 A9; replaced «Geräte» 2026-11-12): a thin ADR-018-pattern mount of `ApiAppUserControllerTrait` that hands in `BackendUserController::roleLabels()` — standard list (tabs Aktiv · Alle), «+ App-Benutzer» (window: person picker, app e-mail proposed from the person, function switches by minimum role), the app user's window (devices with «Sperren …», «Deaktivieren …» / «Aktivieren …»). No own role entry: the module role ADMIN; per app user the actor rule (`ApiDeviceAccess`, read-only for a person above the actor). Layout `Ui/Config/System/apiAppUserControllerConfig.inc.php`. URL: `/backend/system/api-app-user/{list,actions,add,edit,confirm-deactivate,deactivate,confirm-activate,activate,confirm-revoke,revoke}`. Navigation seed key `app-benutzer` in `module-api.json`. Reachable only in projects that install z77/module-api. See [`api.md`](api.md) «backend screen «App-Benutzer»». |
| `NavigationController` | `content` | `list` | Navigation ELEMENT CRUD: list (the shared navigation screen, grouped by config render-slots) / add / edit / confirmDelete / remove + `moveAction` (DnD tree mutation via `parentId` + `sortKey`) + `checkFieldAction` for blur-based field validation (see [`fetch.md`](fetch.md), [`entity-data-handling.md`](entity-data-handling.md)). URL: `/backend/content/navigation/list`. Render-slots + view areas are config (ADR-022) — there is no group controller. |
| `MetaDataController` | `content` | `list` | Per-page SEO `MetaData` CRUD. `list` is "by navigation point", scoped to **public** environments (module config `'public' => true`) and grouped by level-0 environment, with a `?env` filter bar. add / edit / confirmDelete / remove. URL: `/backend/content/meta-data/{action}` (multi-word kebab segment). Identity (navigation_id, language) immutable on edit. See [`metadata.md`](metadata.md). |
| `TranslationController` | `content` | `list` | i18n catalog editor: UI strings + route slugs (the two `data/framework/i18n/` families). `list` shows both as tables; a shared `?kind=ui\|slug` add / edit / confirmDelete / remove modal. Persistence + slug validation in the `TranslationCatalog` core service (NOT an `#[Entity]`). URL: `/backend/content/translation/{action}`. See [`translation.md`](translation.md) TRANS-TOOL-001. |
| `BackupController` | `service` | `list` | Installation backups (data / db / full): history per type (directory scan), run / download / confirmDelete / remove + `actionsAction` hub. Thin glue over the kernel `BackupService` (shared with the CLI entry). ALL actions `SUPER_USER`. URL: `/backend/service/backup/{action}`. See [`backup.md`](backup.md). |
| `EmailSettingsController` | `service` | `list` | Form-mail settings editor (EmailService v2). List mirrors the navigation/backend-user layout: `be-tree--hub` rows with an inline **active switch** (`toggle-active`, only where an override exists) + the ⋮ **actions hub** (`actions` → edit / confirm-reset). Per form key the effective to/cc/subject + routeKey routing; entity override vs. config seed with origin «Backend» / «Backend (inaktiv)» / «Config». Reset behind a confirm modal. Role ADMIN (module default — no config entry; owner decision E1). URL: `/backend/service/email-settings/{action}`. Navigation seed key `email` («E-Mail» under Service, `kernel.json`). See [`mail.md`](mail.md). |
| `FormLogController` | `service` | `list` | The geo-guard surface: every submit of every geo-guarded public form (country, outcome, identity, origin) with two tallies and the lines as a standard list (`FormLogListing`, filter «Formular» `?form=` in the toolbar, 2026-12-20), and EDITS the country blocklist from them: `confirm-block` / `block` / `confirm-unblock` / `unblock`, entity-CSRF guarded, reason prefilled from the tally (window named). Logic + templates live HERE (like `BackupController` — log and blocklist are kernel data, no ADR-018 mount). An unreadable blocklist renders as a visible failure state («Regel ist AUS»), never a 500 — the write side still throws. Role ADMIN (module default — the page shows IPs and, where a form opted in, addresses). URL: `/backend/service/form-log/{action}`. Navigation seed key `form-log` («Formular-Protokoll» under Service, `kernel.json`). See [`forms.md`](forms.md) / [`geoip.md`](geoip.md). |
| `LogFileController` | `service` | `list` | Service › Protokolle › Logs: the files in `logs/` and one level below, last written first, to download (`download?file=`); nothing is shown, changed or deleted. `logs/stats` is left out (its raw lines live seven days, [`stats.md`](stats.md)). The parameter must name a file of the list, it never becomes a path; over 500 MB only by SFTP (BACKUP-DOWNLOAD-LIMIT-001). ALL actions `SUPER_USER`. Not a standard list: a short directory scan |
| `OutboxController` | `service` | `list` | The mail outbox «Postausgang» (module-mailing, ADR-053): a thin ADR-018-pattern mount of `OutboxControllerTrait` — standard list with the tabs Wartend · Gesendet · Fehlgeschlagen · Alle, bands (sending not configured / job not queued with «Versand starten» / cron heartbeat stale), row ⋮ context menu (Anzeigen · Erneut senden · Abbrechen), the mail window (HTML in a sandboxed `srcdoc` iframe). Layout `Ui/Config/Service/outboxControllerConfig.inc.php`. Role ADMIN (module default, no config entry). URL: `/backend/service/outbox/{list,actions,detail,retry,cancel,start}`. Navigation seed key `outbox` in `module-mailing.json`. Reachable only in projects that install z77/module-mailing. See [`mailing.md`](mailing.md). |
| `BackendUserController` | `system` | `list` | Stammdaten › System › Benutzer: the backend accounts — flat list with drag & drop order, «+ Benutzer» (window), row ⋮ (Bearbeiten · 2FA zurücksetzen · Löschen). ADMIN; the own-account 2FA actions EDITOR, the 2FA reset SUPER_USER (`backendConfig`). See «user management» below and [`login.md`](login.md). Help: `list.help`, `edit.help`. |
| `AccessLogController` | `system` | `list` | Service › Protokolle › Anmeldeprotokoll: the sign-in log of backend, member and app, read only, filters «Ergebnis» and «Bereich». ADMIN. See [`access-log.md`](access-log.md). |
| `SetupController` | `system` | `setup` | Token-gated first-run admin creation, GUEST; see «first-run setup» below. |
| `ContentController` | `content` | `list` | Webseiten › Inhalte: the content documents (list, window editor, variants, publish, versions, the page editor on the website). EDITOR; deleting ADMIN. See [`content.md`](content.md). |
| `NavigationAliasController` | `content` | `list` | Webseiten › Navigation › Nav Alias: the URL aliases of navigation entries (list, add, edit, delete). ADMIN. URL `/backend/content/navigation-alias/{action}` (the seed stores the controller as `navigation_alias`, seed key `nav-alias`). See [`navigation.md`](navigation.md). |
| `JobController` | `service` | `list` | Service › Jobs: every job the modules declare, with schedule switch, ▶ «Jetzt starten», row ⋮ («Zeitplan setzen …» / «Zeitplan ändern …», «Jetzt starten»), the queue («Wartet», «Entfernen») and the last 25 runs («Verlauf», «Nochmals» on a failed one); the runner heartbeat stands in the toolbar, a dead runner adds the cron line to paste. SUPER_USER. See [`jobs.md`](jobs.md). Help: `list.help`. |
| `ImportController` | `service` | `list` | Service › Import (ADR-032): «Plan berechnen» over the framework defaults or an inbox file, per-record decisions, «Übernehmen» (as a job above 50 marked records) / «Verwerfen». SUPER_USER. See [`import.md`](import.md). Help: `list.help`. |
| `StatsController` | `service` | `list` | Service › Statistik: the month report, the token link for the client and «Bericht … senden»; `report` is the GUEST link door behind `/stats/report/{token}` (reserved route). ADMIN. See [`stats.md`](stats.md). Help: `list.help`. |
| `HelpController` | `system` | n/a (`edit` only) | «Hilfe ergänzen» (owner 2026-11-15, ADR-048 + ADR-055 addenda): `GET\|POST /backend/system/help/edit?topic=<topic id>` opens the window with one textarea — the installation's own text to that help, stored as `data/help/<topic id>.txt` (`HelpAddition`), shown below the help and part of the KI-Assistent's knowledge. Opened from the ✎ in the help window's head, which core.js shows only when `BackendAbstractController::html()` set `HelpService::editAt()` (`HelpController::isEditor()` + `canReach`). ADMIN (`ROLE`, re-checked in the action). Details in [`kibot.md`](kibot.md) «Additions». |
| `MemberAccountsController` | `service` | `list` | Mount of `AccountsControllerTrait` (module-member, ADR-018): the member accounts. ADMIN. No navigation seed entry — a project adds the menu entry itself. Reachable only with z77/module-member. See [`member.md`](member.md). |

`NavigationController` extends **`AbstractTreeEntityController`** (which extends `BackendAbstractController`): it provides the generic `moveAction` (resolve → cycle-guard → `TreeService::reorderInto` → renumber old group → persist) once; the subclass supplies `treeRepo()`, `treeService()`, and the entity-specific `applyMovePolicy()` (cross-slot + ref-parent guards). `NavigationGroupController` was removed with `NavigationGroup` (ADR-022); the base is kept as the reuse seam for future tree-entity controllers. Mechanics vs. policy — see [`tree.md`](tree.md) / ADR-009.

## menu follows access

ADR-045 §2: one source of truth for «who sees what» — the module access config.
`BackendMenu` (module-backend, `Ui/BackendMenu.php`) wraps `NavigationService` for
one user and one slot (`backend-main`):

| Entry | Shown when |
|---|---|
| leaf with a target (module/group/controller/action) | `AuthService::canReach()` allows the target (empty action = the controller's default action) AND the menu condition of that route, if one is registered, says visible |
| ref entry | its target entry is shown (a ref to a ref or to a missing entry: hidden) |
| entry with children (section, opener) | at least one child is shown — its own target is not asked (the subnav never links an opener), so neither is a condition on the opener's route |
| leaf without target and without ref | never (it leads nowhere; was an inert span before) |

**Menu conditions — the data half (owner 2026-11-24).** Access decides who MAY open a page; a
menu condition decides whether the entry makes SENSE for this installation's data («MWST-Abrechnungen»
for a mandator that settles no VAT). Opt-in, module-agnostic:

| Piece | Where | Does |
|---|---|---|
| `MenuCondition` | kernel `Z77\Shared\Navigation` | one method `visible(): bool`, no-arg constructor, reaches its services through DI |
| `MenuConditions` | kernel `Z77\Shared\Navigation` | registry: config key `menuConditions` (`'module/group/controller/action' => class`) + extension files `App/Config/menuConditionsConfig.inc.php`; a bad entry throws naming module/file; `visible(m, g, c, a)` — no condition → true; a condition instantiated only when its route is asked, answered once per instance; two conditions on one route must both say yes; a throwing condition → logged (`error_log`), counts as visible |
| `BackendMenu::allows()` | module-backend | `canReach()` FIRST, then the route's condition — so a hidden entry behaves exactly like an unreachable one: no rail / topbar entry, its refs hidden, a section without visible pages hidden, the section URL and the environment switcher skip it, its `href()` is `''`, the dashboard tiles (`DashboardBoard::tilesFrom()`, built from the same menu) leave it out, the crumb and the tab title (`activeTrail()`) stop at its parent |

- **Keyed by ROUTE, never by seed key or record id** — installations hold their own navigation
  records (moved, renamed, copied by hand); the route as the entry stores it (`module/group/controller/action`,
  kebab-case) is what they all lead to. An installation record that leaves the action EMPTY
  (= default action) is not matched by a condition registered for `…/list`.
- **Not security, not the page.** AccessGuard and the page are untouched: a typed URL of a hidden
  entry opens the page, which explains itself (the VAT return: «Der Mandant ist nicht
  mehrwertsteuerpflichtig …»). The navigation editor (Webseiten › Navigation) lists every record
  as before — it does not build `BackendMenu`.
- **Cost:** the menu builds one registry per request (`forCurrentUser()`); a condition runs only
  when the menu reaches its entry for a user who may open it (a section stops at its first visible
  child), at most once. First user: module-financial's `Ui\VatReturnMenuCondition` (financial.md).
- Harness: `tests/backend-menu-conditions.php` (no database).

- The section URL (topbar, module switcher) is the first page in it the user may open (`NavigationService::resolveFirstNavigable($entry, $allows)`), the environment switcher's backend URL likewise (`getViewAreas($allows)`) — unless the environment declares an entry page: `viewAreaEntry` in its module config ([module, group, controller, action]; the backend: the dashboard, owner 2026-10-22) wins when `$allows` lets the user reach it, so the frontend admin overlay's «Backend» lands on the dashboard, not on the first menu page (since the menu reorder that was the order list) — `ModuleManager::getViewAreaEntry()`, a malformed entry throws naming the module. Both predicate parameters are optional; without one the service behaves as before (frontend admin overlay).
- The pure halves `BackendMenu::allowsIn()` + `visibleIn()` take the lookups as callables — `tests/backend-access.php` checks them over the real `backendConfig` without DI.
- Visibility is not security. AccessGuard still refuses every route the menu hides; a hand-typed URL of a hidden screen redirects to `/login` as before.
- A project that overrides `topbar`, `subnav` or `crumb` with a copy that still walks `$navigationService` shows the unfiltered menu — the templates now read `$backendMenu`.

## dashboard

ADR-052 (built 2026-10-22, board `dashboard-bauplan`). The entry page knows no module: tiles
come from the menu, entries from a registry, access from `canReach()`.

- **The one bare screen** (owner 2026-10-22, «eine Ausnahme und Entscheidung für das Dashboard»): `DashboardController` passes `shellBare` → the skeleton adds `be-shell--bare`, band and crumb row collapse, the page starts right under the top bar. No other screen may use it — every other screen starts at the same height (band + crumb always render). The head: «Angemeldet als: {login} – {BackendUser::name} · dd.mm.yyyy». The title «Übersicht» above it is hidden visually since 2026-11-27 (owner: it read as a crumb line) — still the page's `<h1>` for screen readers.
- **The dashboard's rail lists its tiles** (owner 2026-11-27): the dashboard stands in no menu section, so `partials/subnav` had nothing to show. `DashboardController` passes `railSections` (name + first-page URL of every tile, the same access-filtered list the tiles come from); the subnav renders one row per tile with the tile's glyph (`ModuleIcons::forSection`), no header. Every other screen leaves `railSections` unset and gets the section tree as before. The top bar's module zone names the dashboard «Dashboard» (`activeSection` 'overview' → `partials/shell/topbar`; «Menü» only on a screen outside every section, owner 2026-11-27).
- **The tile head is an accent band** (owner 2026-11-27): `.be-tile__head` bleeds through the tile's padding over its whole width, ground `--be-accent`, ink `--be-on-accent-page`; the glyph sits in an outlined square, «+ Neu» is inverted (ink as ground). Below a 1700px viewport «+ Neu» shows only the «+» (the label pushed the title into an ellipsis); the label stays for screen readers, the `title` shows it on hover. `_overview.scss`.

| Piece | Where | Does |
|---|---|---|
| `DashboardContributors` | kernel `Z77\Shared\Dashboard` | registry: config key `dashboard` (list of classes) + extension files `App/Config/dashboardConfig.inc.php`; bad entry throws naming module/file; `entriesFor($user)` isolates each contributor (throws → logged, ONE line «Pendenzen aus Modul «…» nicht verfügbar») |
| `DashboardContributor` | kernel | `entries(AuthUser $user): iterable<DashboardEntry>`, no-arg constructor |
| `DashboardEntry` | kernel | `pending(Severity, label, route, query, count?, Money amount?)` · `create(label, route, opens: page\|window\|dialog)` · `figure(label, count, route, query = [], link = true)` (2026-11-22, DASH-FIGURE-001) · `notice(Severity, label)` (2026-12-15: no target, no access check — the contributor decides who gets it) · `unavailable(label)` |
| `Severity` | kernel | `Urgent` «dringend», `Todo` «zu erledigen» — nothing else |
| `DashboardBoard` | module-backend `Ui` | `tilesFrom(BackendMenu)` (one tile per visible section: name, first-page URL, visible leaf pages as links, routes of all visible pages) · `build(tiles, entries, reachable)` pure: canReach filter, placement by route (exact, else same controller), badges, creates, figures, pending list urgent-first |
| `ServiceDashboard` | module-backend `Dashboard` | backup older than `maxAgeDays` (backup policy, default 1) or none → todo; failed job runs of 7 days → urgent; a demo installation → todo for the SUPER_USER, without a target (`DashboardEntry::notice()`: the switch is a line in a file, no screen) |
| `ProjectHealthDashboard` | module-backend `Dashboard` | THE bridge to the project checks (2026-11-19, [`project-health-bauplan.md`](../03-development/project-health-bauplan.md#ersteinrichtung-setup-checks)): setup checks in `order()`, only the first N open ones (`dashboardSetupSteps`, optional `backendConfig` key, default 3), a step behind the limit not asked; a check whose target the user cannot reach is skipped without a slot; health checks unlimited; a throwing check → «Projekt-Prüfung «id» nicht verfügbar» in its slot. `entriesFrom(registry, reachable, n)` is pure. A setup step may open its target as a WINDOW (2026-11-20): `SetupCheck::opens()` → `DashboardEntry::pending(…, opens: OPEN_WINDOW)` → the row and the tile badge carry `data-window-open` (ADR-047; the href stays — without the script the page). First user: `mandator.logo` → the logo window |
| `ProjectChecks` / `ProjectCheck` / `SetupCheck` / `CheckCategory` | kernel `Z77\Shared\ProjectHealth` | registry: config key `projectChecks` (list of classes) + extension files `App/Config/projectChecksConfig.inc.php`, ids unique (`<module>.<what>`); a check: `id`, `category` (Setup / Health), `order`, `target`, `severity`, `label`, `isOpen`; `SetupCheck` = Setup + todo |

**First setup («Ersteinrichtung», owner 2026-11-19).** A fresh business suite shows, in setup
order, only the next three open steps — «Kontenplan übernehmen», «Mandant erfassen»,
«Geschäftsjahr eröffnen», then «Artikel erfassen» … — each a derived check of its module
(the slot table and the contract for new checks: the bauplan above). Built: financial (chart,
fiscal year, bank accounts ×2, opening), mandator (mandator + accounts, logo), article (first
article). Tested by `tests/project-health.php` (the rule) and `tests/project-health-fresh.php` (a
fresh install end to end: every module registered, real `canReach()`, the first admin's roles).

Contributors of the first stage (each module's topic doc has its own list):

| Module | Entry | Weight | Target |
|---|---|---|---|
| debtor | Rechnungen überfällig (count + open amount) | urgent | Debitoren `?view=overdue` |
| debtor | Mahnvorschlag bereit | todo | Mahnungen |
| debtor | Zahlungseingänge nicht verbucht | todo | Zahlungseingänge |
| debtor | Rechnungsentwürfe nicht fakturiert | todo | Rechnungen |
| debtor | Faktura-Journal nicht verbucht / gesperrt (neu fakturieren) | todo / urgent | Faktura-Journal |
| debtor | Kein Zahlungsziel mit IBAN | todo | Zahlungsziele |
| order | Aufträge bereit zur Verrechnung (Termin / Geliefert) | todo | Aufträge `?view=confirmed` / `delivered` |
| order | Offerten nachfassen | todo | Aufträge `?view=new` |
| order | + Neuer Auftrag | create (window) | `/backend/order/order/add` |
| contact | + Neuer Kontakt | create (dialog) | `/backend/contact/contact/add` |
| financial | Kein offenes Geschäftsjahr für heute (only while a year exists; none at all = the setup step «Geschäftsjahr eröffnen») | urgent | Geschäftsjahre |
| financial | Geschäftsjahr ab {1. des nächsten Monats} nicht eröffnet (last month of the year) | todo | Geschäftsjahre |
| mandator | MWST-pflichtig ohne UID («Mandant nicht erfasst» is the setup step «Mandant erfassen» since 2026-11-19) | todo | Mandant |
| backend (project checks) | the next open setup steps (see «First setup» above) | todo | each step's screen |
| backend (service) | Noch kein Backup / Letztes Backup vor N Tagen | todo | Backup (SUPER_USER) |
| backend (service) | Jobs fehlgeschlagen (7 Tage) | urgent | Jobs (SUPER_USER) |
| mailing | E-Mails fehlgeschlagen (count) | urgent | Postausgang `?view=failed` |
| mailing | E-Mails warten seit über einer Stunde (count) | todo | Postausgang |

Owner decisions 2026-10-22: the pending list stands BELOW the tiles; no action bar — «+ Neu» in
the tile head; amounts shown for overdue invoices; no counters where nothing is to be done (no
info kind; quotes and drafts are todos); backup daily — warning after 1 day (`maxAgeDays`,
configurable in `config/client/backup.inc.php`). «Zuletzt bearbeitet» is a later stage. The «no
info kind» point was reversed by the owner on 2026-11-22: a tile may show figures (below).

**Figures — stock numbers that are not open work (DASH-FIGURE-001, owner 2026-11-22, ADR-052
addendum).** «es dürfen Zahlen gezeigt werden ohne Pendenz»: a contributor may yield
`DashboardEntry::figure(label, count, route, query = [], link = true)` — e.g. «12 Mandanten ·
2 ruhend». A figure is NOT pending: never a badge, never a row of the pending list, never in
«N offen», no weight. The route is required and does what it does for every entry — places the
figure on the tile whose section holds the page and is what `canReach()` asks (a user who may not
open the page sees no number of it); a figure no tile holds is dropped, like a create entry. The
link is optional: `link: false` renders plain text, the route still places and filters. All
figures of a tile stand in ONE quiet sub line under the tile head (`.be-tile__figures`), joined by
« · », in registration order; the line never wraps, a long one ends in «…» (full text in the
title) — the guard against a dashboard full of counters. The label is finished by the contributor
(singular / plural is its choice); the tile shows «{count} {label}». ONE cheap COUNT per figure,
no cache. No stock module delivers a figure; a tile without figures renders as before. A project
adds one in `override/…/App/Config/dashboardConfig.inc.php` (a list of classes):

```php
final class ClientFiguresDashboard implements DashboardContributor   // a project's own list page
{
    public function entries(AuthUser $user): iterable
    {
        yield DashboardEntry::figure('Mandanten', $this->countAll(), ['backend', 'office', 'client', 'list']);
        yield DashboardEntry::figure('ruhend', $this->countDormant(), ['backend', 'office', 'client', 'list'], ['view' => 'dormant']);
    }
}
```

- Placement follows the MENU: «Geschäftsjahre» and «Mandant» hang under «Stammdaten» in the
  shipped navigation, so the fiscal-year and mandator entries are badges there, not on «Finanzen».
- Badges link to the same target as the pending row. The pending row says where: «tile › menu
  page» (the page is omitted when it is named like the tile).
- The template decides nothing: weights wear the shared `.badge--danger` / `.badge--warning`.

## SystemController endpoints

| Action | Method | Purpose |
|---|---|---|
| `clearCacheAction` | POST | Clears APCu (`CacheManager::clearAllApcu`), `PageCache::clearAll`, the generated PHP directories (`CacheManager::generatedPhp()->clearAll()` — Doctrine's compiled metadata under `var/cache/doctrine/`, every file deleted AND invalidated in OPcache; a no-op without the package, see [`cache.md`](cache.md)) and versioned assets (`AssetCleaner::clearAll` with 30s grace). The flash names the counts. |
| `toggleDebugAction` | POST | SUPER_USER only (owner 2026-12-11: DEBUG is installation-wide and shows traces to every visitor; the service-panel switch is hidden from an admin by the same `canReach()`). Toggles DEBUG by creating/deleting `var/state/debug.flag` (release-local since ADR-035 — the staging door can be in debug mode while production is not) (see [`bootstrap.md`](bootstrap.md)), then clears APCu + PageCache + the generated PHP directories so stale entries from the previous DEBUG state cannot be served (Doctrine compiles its metadata to files only when DEBUG is off — ADR-039 decision 11). |
| `toggleNoindexAction` | POST | Toggles the site-wide crawl block by creating/deleting `var/state/noindex.flag` (release-local since ADR-035 — `next` can carry `noindex` without taking production out of the index) (constant `SEO_NOINDEX`, see [`bootstrap.md`](bootstrap.md) / [`metadata.md`](metadata.md) SEO-NOINDEX-001), then clears APCu + PageCache so cached frontend pages re-render with/without the `robots` meta. Returns `data.noindex`. |
| `toggleDebugAction` (min-check) | — | On switching debug OFF it additionally scans all module-level `layoutConfig` JS entries for missing `.min.js` variants and flashes the admin the list (JS-MIN-FALLBACK-001, see [`stylesheet.md`](stylesheet.md)). |
| `savePreferencesAction` | POST | Persists the appearance fields into `UserPreferences` on the `BackendUser` JSON — starts from the stored preferences so fields owned elsewhere (e.g. `partial_labels`, PARTIAL-LABELS-002, `list_columns`) survive. |
| `saveListColumnsAction` | POST (page, `#[Csrf]`) | The column chooser «Spalten» of a standard list (kernel `partials/listColumns`, listing.md, table rule 7): stores the user's hidden column ids of ONE list in `UserPreferences` `list_columns` (or removes them — `reset`), then 303 back to the list (`return`, a local path below `/backend/`). EDITOR like `savePreferencesAction` (backendConfig) — every backend user chooses his own columns. A plain form POST, no JavaScript (2026-12-08, list-columns C1). |

The former `togglePartialLabelsAction` (global `partial-labels.flag`) was removed
2026-07-18 — the partial-label overlay is now a per-user preference toggled in the
frontend admin overlay (see [`view-layer.md`](view-layer.md) partial labels).

## user preferences

`UserPreferences` is a value object (`palette`, `dark_mode`, `font_scale`, `partial_labels` — the latter a per-viewArea map for the partial-label overlay, see [`view-layer.md`](view-layer.md) —, `content_edit`, and `list_columns` — list id → the column ids the user HIDES in that standard list, deviation-only: no key = no choice; at most 40 ids per list, 100 lists; written by `saveListColumnsAction`, read by `Listing\ColumnChoice::apply()`, listing.md). Stored in `BackendUser::$preferences` (serialized via `#[Entity]` to `backendUsers.json`). `CurrentUserService` provides per-request caching — `BackendUser` is loaded once and reused. Controllers MUST NOT load `BackendUser` directly for preferences. A controller updating preferences MUST start from `getPreferences()` and set only its own fields — building a fresh `UserPreferences` from request data drops fields owned by other surfaces.

```php
// BackendAbstractController::html() auto-injects three context vars:
$context['userPreferences'] = DI::getCurrentUserService()->getPreferences();
$context['bePalette']       = $context['userPreferences']->getPalette();             // e.g. 'schwarzweiss' (the default since 2026-11-26)
$context['beTheme']         = $context['userPreferences']->isDarkMode() ? 'dark' : 'light';
```

```php
// html-shell-skeleton.tpl.php renders them as <html> attributes:
<html lang="de" data-be-palette="<?= e($bePalette) ?>" data-be-theme="<?= e($beTheme) ?>">
```

| Component | Role |
|---|---|
| `UserPreferences` (value object) | `palette` + `dark_mode` + `font_scale` + `partial_labels` + `content_edit` + `list_columns` + `toArray()` |
| `BackendUser::$preferences` | array field, serialized via `#[Entity]` |
| `CurrentUserService` | per-request cache for `BackendUser`; owns `getPreferences()` + `savePreferences()` |
| `Palettes::all()` | catalog of selectable palettes (id + display name + accent for the picker buttons) |
| `BackendAbstractController::html()` | auto-injects `userPreferences`, `bePalette`, `beTheme`, `beFontScale` into every HTML context |
| `html-shell-skeleton.tpl.php` | renders `data-be-palette` / `data-be-theme` on `<html>` — CSS selectors in `_colors.scss` activate the matching token set |
| `_colors.scss` | single source of truth for palette + theme token values (`[data-be-palette="..."]` / `[data-be-theme="dark"]` selectors) |
| `appearance.js` | live palette/dark toggle and the font-size slider (85–115 %, step 5, default 100 on a 16px root — `UserPreferences::FONT_SCALE_MIN/MAX` clamps on read and write, [`css-backend.md`](css-backend.md) FONT-SCALE-LINEAR-001 / FONT-FLAT-001); sets `<html>` data-attributes (instant switch) + POSTs to save endpoint |
| `SystemController::savePreferencesAction()` | persists `UserPreferences` via `CurrentUserService::savePreferences()` |
| `SystemController::saveListColumnsAction()` | persists one list's column choice (`list_columns`) the same way — the page-mode POST of `partials/listColumns` |

## clear-cache flow

```text
POST /backend/system/system/clear-cache
→ SystemController::clearCacheAction()
  → CacheManager::clearAllApcu()
  → PageCache::clearAll()
  → CacheManager::generatedPhp()->clearAll()  (Doctrine metadata under var/cache/doctrine/, OPcache-invalidated per file)
  → AssetCleaner::clearAll()  (30s grace, includes .map files)
  → MessageService::pushFlash('success', 'Cache geleert (...)')
  → $this->fetch()->setStatus('success')
```

Without cache-clear, a `PageCache` hit on a page that uses unchanged assets won't re-render → won't pick up new asset versions → old URL served. Functionally correct, but appears stale. Accepted by design.

## installation name (topbar)

Between the module switcher and the right cluster the topbar names the installation —
`installationName` from systemConfig, or, unset (the seed), the host of `canonicalBaseUrl`
(`localhost:8077`, `kunde.ch`); both empty renders nothing. See
[`bootstrap.md`](bootstrap.md) for the key and why it is not a constant. The value is read in
`BackendAbstractController::installationLabel()` and reaches the shell as `installationName`,
beside `headerUser` and `shellTools`. On a demo installation the word «Demo» stands beside it
(`isDemo`, owner 2026-12-15, [`bootstrap.md`](bootstrap.md)).

It replaced the search / command field on 2026-09-24, which was wired to nothing and promised
a `⌘K` palette that does not exist (TOPBAR-SEARCH-001 in [`css-backend.md`](css-backend.md)).
A backend tab looks identical in every project; with several open, nothing said which one was
being edited. When the command palette is built it returns as an ICON in the right cluster, not
as a field holding the widest place in the shell.

## browser tab title

`partials/head/seo.tpl.php` builds `<title>` as **`{installation} · {screen}`** — e.g.
`localhost:8077 · Journal`, `Kunde AG (Test) · Backup`. Until 2026-09-24 every backend page
said «Backend», which is useless with several tabs open and was finding 8 of the P2 exit check
(FIN-PRINT-001 in [`financial.md`](financial.md), where it also hit the printed reports).

- **The installation comes first** because a browser truncates a tab title from the RIGHT: the
  part that must survive the cut is which project this is.
- **The screen** is the `MetaData` title when a screen set one, otherwise the last entry of
  `BackendMenu::activeTrail()` — the same walk the crumb renders, so tab and crumb can never
  name the screen differently. Neither: «Backend» (login, first-run setup, a screen outside
  the menu).
- The installation part is absent before login: the shell context is built for a logged-in
  user only, so `/login` and the setup stay «Backend» and a client's name is not shown to an
  unauthenticated visitor.

## service panels (topbar)

The topbar's view switcher («Ansicht wechseln» — the icon alone, css-backend.md) and the avatar service panel are click-toggle
dropdowns driven by the shared, data-attribute `panel-toggle.js` (`Z77\Shared`) —
no per-panel JS.

- **Contract:** `[data-panel-root]` wraps a `[data-panel-trigger]` button and its
  `[data-panel]` element (markup carries the `hidden` attribute). Click toggles the
  panel (`hidden` + `aria-expanded`, optional ring via `data-panel-open-class`); a
  click outside any open panel or `Esc` closes; a click on a link / `[role=menuitem]`
  inside closes the panel and lets navigation proceed.
- **Collapsibles:** `[data-collapse-trigger]` (with `aria-controls`) toggles a
  `[data-collapse]` body — used by the avatar "Info" and "Aussehen" sections.
- Both panels start `hidden`. `.backend-topbar__env-menu` carries
  `&[hidden]{display:none}` so its class `display:flex` does not override the
  attribute (this was the "always open" bug).
- **Avatar "Info" section** shows the current routing context — module / controller
  / action / loaded `{Controller}/{action}.tpl.php` — from `routeInfo()` (shared
  `RouteInfoTrait`), injected by `BackendAbstractController::html()` as `routeInfo`.

## frontend admin overlay

Editors and admins (role >= editor since ADR-045, admin before) get the way
from the site to the backend and out on every full frontend page, via a
right-edge hover overlay.

- `AbstractFrontendController` (frontend base controller) injects it in `html()`
  ONLY when `PageEditing::available()` — role >= editor AND the request is `Page`
  mode: adds the `admin-overlay` CSS + the `partials/adminOverlay` partial into the
  body slot `adminOverlay` (rendered by the frontend `html-default-skeleton`). Guests
  and members get no markup, no CSS, no data.
- What it offers follows the access rules, decided in the controller (view-models
  `overlayUser`, `viewAreas`, `overlayForm`, `overlayEdit`, `overlayInfo`,
  `overlayDev`; the partial makes no role check):

  | Section | Who |
  |---|---|
  | identity (initials, name, role; rail «admin» / «redaktion») | editor and up |
  | «Umgebung»: each view area linked to the first page the user may open; an area without one is left out | editor and up, filtered like the backend menu: `getViewAreas()` with `NavigationService::entryAllowedIn()` over `AuthService::canReach()` (MENU-ACCESS-001); an editor's «Backend» leads to the content list |
  | «Inhalt»: switch «Seite bearbeiten» (page editor, see [`content.md`](content.md) «Editing on the page») | editor and up |
  | «Info»: routing info | admin and up |
  | «Entwicklung»: partial labels, only under DEBUG | admin and up |
  | «Abmelden» | editor and up |
- The switches are plain form POSTs (hidden CSRF + return path) to
  `AdminPanelController` (module-frontend), 303 back to the same page:
  `toggleContentEditAction` role EDITOR, `togglePartialLabelsAction` role ADMIN
  (`frontendConfig`: the controller is ADMIN, the one action is lowered). A project
  that overrides the whole `frontendConfig` MUST repeat this entry — without it the
  group wildcard decides (a client project had both toggles on GUEST until 2026-09-22).
- The backend shell's environment switcher is the other half: `BackendMenu::viewAreas()`
  lists «Frontend» for an editor too (its first page is GUEST), so the way back to
  the site exists from both sides.
- Reveal is pure CSS (`:hover` / `:focus-within`), no JS. The CSS
  (`admin-overlay.scss` → standalone `admin-overlay.css`) is **isolated**: it
  defines its own tokens + font on `.z77-admin-overlay` and does NOT `@use` the
  frontend tokens, so it overrides the frontend look completely.
- Routing info reuses the same shared `RouteInfoTrait`.
- Under DEBUG an extra section «Entwicklung» renders: the per-user partial-label
  toggle — a plain form POST (hidden CSRF + return path) to
  `AdminPanelController::togglePartialLabelsAction` (module-frontend, role ADMIN
  via frontendConfig), 303 back to the same page. See [`view-layer.md`](view-layer.md)
  partial labels (PARTIAL-LABELS-002).
- Cache safety: editor and admin sessions never participate in the shared
  PageCache (`PageCachePolicy` returns `NewPage` for role >= EDITOR since
  ADR-045, >= ADMIN before) — the overlay can neither be stored into visitor
  pages nor be missing on a cached hit. See [`cache.md`](cache.md) CACHE-ADMIN-001.

## user management (BackendUserController)

`/backend/system/backend-user/list` — administers `BackendUser` accounts. Flat list
(no hierarchy), mirrors the navigation modal/fetch pattern WITHOUT the tree
machinery: it extends `BackendAbstractController` directly (not
`AbstractTreeEntityController`).

- `BackendUser` gained a `sortKey` (plain int, server-controlled — not via
  `TreeNodeTrait`, no `parentId`). New users get `nextSortKey()` (appended);
  the list orders by it. `moveAction` does a flat reorder: `{entry_id, new_index}`
  → renumber `sortKey` densely among the rest, persist changed rows.
- Edit form fields: `username` (`#[Clean('text')]`, validated unique on submit),
  `password` (plaintext, transient — hashed bcrypt cost 12; blank on edit = keep),
  `roles` (checkboxes `name="roles"` → array; validated against `AuthRole` keys),
  `initials` (`#[Clean('text')]`, optional avatar initials — see below),
  `name` (`#[Clean('text')]`, optional full name «Max Muster», max `BackendUser::NAME_LENGTH` = 80,
  `validateName`; shown on the dashboard as «Angemeldet als: admin – Max Muster», owner 2026-10-22;
  a `backendUsers.json` written before the field has no key and reads ''),
  `email` (`#[Clean('email')]`, label «E-Mail für Passwort-Reset», optional: the recovery address of
  «Passwort vergessen», [`login.md`](login.md) LOGIN-RESET-001; `validateEmail`: deliverable, at most
  `BackendUser::EMAIL_LENGTH` = 254, unique across users case-insensitively, the blur check is
  format-only; separate from the sender identities below, which stay display data).
  `passwordHash` / `roles` / `sortKey` are re-set server-side after
  `mapFromArray` — never trusted from the body. `authEpoch` has no setter at all, so a body cannot reach it.
- **Roles** (owner 2026-11-01, login.md «second factor»): against the actor's roles in the STORE, nobody grants a role above his own level (the form offers only what he may grant, `rolesRefusal()` is the gate), and an account above his level is out of reach: no edit form, no save, no delete, the row ⋮ says why. The same level stays editable. The last SUPER_USER cannot be demoted, checked in one lock with the write (`keepingASuperUser()`). Reordering the list (`moveAction`) is not gated by this: it moves a row, it changes nothing about the account. A changed role raises the target's stamp, so his sessions end; the actor changing his own keeps his session. A new user's stamp is `time()`, and deleting ends the user's reset link and guard file. A changed own password or role also changes this session's id, so a copied cookie ends with the other sessions.
- **Second factor** (login.md BACKEND-2FA-001): the section «Zwei-Faktor-Schutz» in the form shows only on the user's OWN row, with the status and a button that opens the dialog `two-factor` in the same popup (`twoFactor.tpl.php`: QR, key, password, code; or the code that switches it off, posting to `two-factor-enable` / `two-factor-disable`). The avatar panel's «Konto» section opens the same dialog (`shellTools['twoFactor']`, by `canReach()`), so an editor, who has no user list, reaches it too; the three actions are lowered to EDITOR in `backendConfig` and take no id from the request. Another user's form shows nothing of it. The row ⋮ offers «2FA zurücksetzen» (`confirm-two-factor-reset`, `two-factor-reset`, SUPER_USER in `backendConfig`) when `totpResetRefusal()` has nothing against it: actor SUPER_USER, target not the actor, target has 2FA; the actions ask it again. `totpSecret`, `totpActivatedAt`, `totpLastStep` have no setter, so a body cannot reach them. No screen of its own and no canvas board: a section and two dialogs. **Not seen in a browser.**
- **Saving a new password** (login.md LOGIN-RESET-001) raises the user's session stamp, so his other
  sessions end; the user changing his OWN password keeps the session he is in
  (`AuthService::renewSessionStamp()`). A new password or a new `email` also ends his open reset link.
- **Remembered devices** (login.md LOGIN-REMEMBER-001, 2026-11-20): a new password or changed roles
  also end every device the user ticked «Auf diesem Gerät angemeldet bleiben» on — the raised stamp
  does it, the form removes the rows (`RememberedDevices::revokeQuietly()`); deleting a user removes
  them too. There is no device list in the user form yet (login.md pending).
- **Sender identities** (owner decision 2026-10-23 — a staff member sends mail in his own name):
  `BackendUser::$senderIdentities`, JSON key `sender_identities`, a list of 0..n rows
  `{name, email}` + `phone` when set (2026-11-13 — the closing block of a document mail names it,
  mail.md «the e-mail standard») (`Z77\Shared\Mail\SenderIdentity`), the FIRST is the default; a
  file written before the field reads `[]`, a row without `phone` reads ''. The edit form's section «Absender für E-Mails» shows them as rows
  (core.js «rows»: `[data-rows="identity"]`, `<template data-row-template="identity">`, «+ Absender»,
  × per row, no grip; columns Anzeigename · E-Mail · Telefon). The fields are parallel ONE-bracket
  maps `identity_name[k]` / `identity_email[k]` / `identity_phone[k]` — a fetch form nests one bracket level only (`_z77CollectFormData`), and the
  container prefix `identity` matches neither name, so the rows keep their keys (server rows
  `0…n-1`, added ones `n1…`) and the posted order is the shown order. The controller REBUILDS the
  list after `mapFromArray` with `SenderIdentity::listFromForm()` (empty rows dropped, text / email
  cleaned) — the body's own `sender_identities` is never trusted. `BackendUserValidator::
  validateSenderIdentities()`: per row a display name (≤ 80, no CR/LF `"` `\` `<` `>` `@`) and a
  deliverable address (`MailAddress::isDeliverable()`, ≤ 254), an optional phone (≤ 40, one line), no address twice, at most
  `BackendUser::SENDER_IDENTITIES_MAX` = 10; ONE field error «Absender n: …», the «n Fehler» link
  targets that row (`invalidSenderIdentity()`). What an identity does to a mail: mail.md «sender
  identities». Verified: `tests/backend-user-identities.php` (44 checks, offline). **Not seen in a
  browser.**
- **Avatar initials**: `BackendUser::$initials` is optional user-entered display data
  (2–3 chars, `#[Clean('text')]`, `validateInitials` enforces the length only when
  non-empty). It maps straight from the form (NOT security-relevant, no server re-set).
  `BackendAbstractController::html()` fills `headerUser['initials']` from
  `CurrentUserService::getBackendUser()->getInitials()` when set, otherwise derives it
  from the username (first two letters, uppercased) — the previous behaviour. Existing
  users without the field keep the derived initials until one is entered. The topbar +
  service-panel avatars render this single `headerUser['initials']` string.
- `BackendUserValidator` overrides `executeValidation()` to also check the transient
  `password` (not an entity field). Live blur-check is format-only (no repo) —
  uniqueness runs on submit where the loaded entity excludes itself.
- **Password strength**: on add/edit the password is evaluated via
  `Z77\Shared\Auth\PasswordPolicy` (length + blocklist, NOT composition) using the
  installation-wide `PasswordTier` (resolved via `BackendAbstractController::passwordTier()`).
  Weak sets `BackendUser::passwordWeak` (drives the every-login nag). It is
  **allowed, never blocked — EXCEPT** under tier `veryStrong`, where
  `BackendUserValidator` adds a field error (hard block on save). See
  [`security.md`](security.md) (PWD-POLICY-001). The edit form shows a live strength
  meter (`password-meter.js`, hint only; min length passed via `data-z77-password-min`).
- **Delete protection** (`deleteBlockReason`, enforced in both `confirmDelete`
  and `remove`): the logged-in user may not delete their own account, and at
  least one **admin-capable** account must remain. Admin-capable = role LEVEL
  `>= AuthRole::ADMIN` in the hierarchy (`isAdminCapable`), NOT the literal
  `admin` role or a username — a `superUser` outranks an admin and counts too.
  (Mirrors `AuthService::hasSufficientRole`.)
- CSS/UI: uses the shared backend list hub — `.be-list` / `.be-tree--hub` in
  `base.css` (flat rows, no tree depth/toggle). The old per-page `navigation/list.css`
  + `.be-nav-*` were consolidated away (CSS-LIST-CONSOLIDATION-001). Row actions run
  through the `⋮` hub (`actionsAction` → `actions.tpl.php`), not inline buttons
  (LIST-ACTIONS-HUB-001, see [`css-backend.md`](css-backend.md)). `backend-user/list.js`
  handles the flat DnD.
- The "Benutzer" navigation entry (seed key `benutzer` in the kernel seed `navigation.d/kernel.json`, under Stammdaten › System) points here:
  `/backend/system/backend-user/list` (was the placeholder `/backend/users/user/list`;
  the unused `users` group + its `groupDefaults` entry were removed).

## first-run setup (SetupController)

`/backend/system/setup/setup` — token-gated first-run admin creation for
**non-interactive** installs (the installer wrote a `SETUP_TOKEN` instead of
prompting). Registered with `AuthRole::GUEST` (no admin exists yet); self-locks
once a user exists; deletes the token after creating the admin. Full-page render
(like the login page) reusing the same `PasswordPolicy` + `password-meter.js`
(self-inits on DOM ready when statically included). No friendly `/setup` alias by
design. Owned by [`security.md`](security.md) — see it for the gating rules.

## help (ADR-048, ADR-055)

The screens of this module carry help templates beside their templates; they are also the
KI-Assistent's knowledge (`HelpKnowledge` indexes every `*.help.tpl.php` under the module's
`res/view/templates/`). Lists attach `list.help` with `toolbar: true` on a page request only
(`RequestMode::Fetch` excluded, HELP-003); windows and dialogs attach theirs without.

| Screen | Help template | Attached in |
|---|---|---|
| Übersicht | `System/DashboardController/overview.help` | `overviewAction()` |
| Benutzer (list, window, own 2FA dialog) | `System/BackendUserController/{list,edit,twoFactor}.help` | `listAction()`, `edit()`, `twoFactorAction()` |
| Backup, Jobs, Import, Formular-Protokoll, Statistik, Logs | `Service/{Backup,Job,Import,FormLog,Stats,LogFile}Controller/list.help` | each `listAction()` |
| E-Mail | `Service/EmailSettingsController/list.help` | see [`mail.md`](mail.md) |
| Webseiten screens | `Content/*/{list,edit,createVariant}.help` | see [`content.md`](content.md), [`navigation.md`](navigation.md) |
| — (base knowledge, no screen) | `Backend/Guide/backendBasics.help` («Arbeiten im Backend»: sign-in, menu, lists, ⋮, windows, help and «Hilfe ergänzen», avatar menu, «Cache leeren»), `Backend/Guide/usersAndRoles.help` («Benutzer, Rollen und Rechte»), `Backend/Guide/website.help` («Webseite pflegen») | not attached — found by the index |

**Help in a dialog** (ui-patterns U2, owner 2026-12-07, ADR-048 addendum): a modal dialog with
fields shows a ringed «?» in its corner, left of ⤢ (`html-shell-skeleton`, `.be-modal__help`,
`[data-popup-help]`); it and F1 in a field open the help ABOVE the dialog — inside the open
`<dialog>`, at the field's section — and the dialog moves left beside the docked help so ×, ⤢,
«?» and its fields stay reachable. The dialog's own help wins (the 2FA dialog), else the page's
(a list's `list.help` explains its dialogs' fields). Closing the dialog leaves the help open
beside the list. Without a help or without a field (a plain question) there is no «?». Always
the classic help, also with the KI-Assistent configured. **Known limits (not built):** a help
the user dragged wider than 26rem can still cover the dialog's edge (he moved it; drag or close
it); on a phone the help is full screen and is closed to return to the dialog; a help already
open when a dialog of the MEMBER area opens joins it only at the next F1 (only the shared popup
calls `follow()`).

No help on purpose: the guest pages (login, code, forgot, reset, setup — the guest skeleton has
no help trigger; the guide covers them), the confirm dialogs (their body states the
consequence — no field, so no «?»), the job schedule dialog (its hint lists the forms), the «Hilfe ergänzen» window
(its notice and hint say all; `backendBasics.help` explains the pencil). The mounted screens of other
modules (App-Benutzer, Postausgang, member accounts, Finance/Order/Contact/Documents) carry the
help of their owning module.

## rules

- When a module's backend FRAGMENT (a `…ControllerTrait` mounted by a thin host controller, ADR-018) needs a header slot or a tab row → MUST ship the partial in the fragment's own module and add it from the trait with `$this->layoutManager->addPartials($name, $path, $nameSpace, 'hc1' | 'hc2' | 'tabs' | 'railSelect')` after `html()` (`railSelect` = the selection at the top of the rail, ADR-033 rev. 2026-10-08 — the fiscal year); MUST NOT put `{action}.act|hc1|toolbar|hc2|tabs|select` files for it under module-backend's templates — the auto-loader resolves those in the backend namespace only and ties the slot to one mount (the financial screens follow this; module-vat and module-contact still carry host files, pending in `financial.md`)
- When adding a new backend controller (HTML or Fetch) → MUST extend `BackendAbstractController`; MUST be placed inside the matching group subdirectory (`System/`, `Content/`, …) with the namespace `Z77\Module\Backend\Ui\Controllers\{Group}`; `userPreferences` is auto-injected; MUST NOT load `BackendUser` manually for preferences
- When adding a backend controller that matches the module baseline (ADMIN role, `list` default action) → MUST NOT add a `controllers` entry in `backendConfig.inc.php` — the fallback chain covers it (deviation-only, AUTH-B003). An entry is added ONLY for a deviation: looser/stricter role (GUEST login/setup, SUPER_USER backup) or a different defaultAction (dashboard `overview`, document `preview`). New groups still go into `groupDefaults`.
- When constructing a backend URL in templates or JS → MUST use the 4-segment form `/backend/{group}/{controller}/{action}` (e.g. `/backend/system/login/login`, `/backend/content/navigation/list`); MUST NOT use the old 3-segment form
- When adding action-specific CSS or JS → MUST register via `$this->layoutManager->addCss()` / `addJs()` in the controller action after calling `$this->html()`; MUST NOT use inline `<style>` or `<script>` blocks in templates
- When adding a backend Fetch endpoint → MUST return a `FetchResponse` envelope via `$this->fetch()` (see [`fetch.md`](fetch.md), [`messages.md`](messages.md))
- When a backend controller needs another role than the module baseline (ADMIN) → MUST register the deviation in `backendConfig.inc.php` (`controllerRole` or `actions`), and only the deviation (AUTH-B003)
- When rendering backend navigation (topbar, subnav, crumb, a new menu partial) → MUST read `$backendMenu` (`sections()`, `activeSection()`, `children()`, `href()`); MUST NOT walk `$navigationService` directly or check a role in the template — the menu would show links the access config refuses (ADR-045, HEADER-AUTH-001)
- When a backend screen shows a button/card/link to another backend route → MUST decide its visibility in the controller with `AuthService::canReach()` and hand the template a boolean or a filtered list; MUST NOT hard-code a role (the content list's «Löschen» is `canDelete`, the dashboard entries are filtered in `DashboardBoard::build()`)
- When a menu entry makes no sense for some installations' DATA (no VAT liability, a feature switched off) → MUST register a `MenuCondition` for the entry's ROUTE under the module config key `menuConditions` (a project: `App/Config/menuConditionsConfig.inc.php` in `override/`), cheap (what the request holds or one record by id) and visible in every case the page can explain; MUST NOT key it by seed key or record id, MUST NOT filter in a shell template or a copied `topbar` / `subnav`, and MUST NOT turn the hidden page into a 403 / 404 — the page answers a typed URL with its own message
- When a module wants a FIRST-SETUP step on the dashboard («… erfassen», derived from its data) → MUST add a `SetupCheck` under its config key `projectChecks` with a slot of the «Ersteinrichtung» table ([`project-health-bauplan.md`](../03-development/project-health-bauplan.md#ersteinrichtung-setup-checks)), ONE cheap query in `isOpen()`; MUST NOT add it as a `DashboardContributor` line (it would bypass the setup order and the limit) nor keep the same statement in the module's contributor (no line twice); MUST NOT edit `ProjectHealthDashboard`. When the step's fix is a WINDOW (an ADR-047 action that also renders as a page) → override `SetupCheck::opens()` with `DashboardEntry::OPEN_WINDOW` and keep `target()` on that action (the tile is found by controller); a pending line never opens as a dialog (`pending()` refuses `OPEN_DIALOG`)
- When a module wants something on the dashboard (open work, a «+ Neu» button) → MUST add a `DashboardContributor` under its config key `dashboard` (a project: `App/Config/dashboardConfig.inc.php` in `override/`), yield `DashboardEntry::pending()` / `::create()` naming only the TARGET route, ONE cheap aggregate per entry and nothing when nothing is to be done; MUST NOT name a menu section, check access itself, load a list to count it, or edit `DashboardController` (ADR-052)
- When a dashboard tile is to show a stock number that is not open work («12 Mandanten») → MUST yield `DashboardEntry::figure()` naming the page the number belongs to (route required — it places and filters; `link: false` for plain text), with the finished label and ONE cheap COUNT; MUST NOT disguise it as a `pending()` todo, and MUST NOT turn real open work into a figure (DASH-FIGURE-001, ADR-052 addendum 2026-11-22). All figures of a tile share ONE sub line — a module that needs more numbers needs a screen
- When a pending entry links to a list → the link MUST land on rows that match its number (an existing view/filter of that list, e.g. Debitoren `?view=overdue`, the order tab `?view=delivered`); MUST NOT link a count to an unfiltered list that shows other rows
- When adding interactive UI logic → MUST stay hand-written vanilla JS (MUST NOT introduce a JS build pipeline); reusable cross-page behaviour goes in a shared/module JS file (e.g. `panel-toggle.js`) loaded via `layoutConfig` `javascripts`, a page-specific script is its own file under `res/assets/js/` registered with `addJs()` after `html()` and minified (`npm run build:js`, [`js-build.md`](js-build.md)); MUST NOT write an inline script
- When the shell shows a control that nothing implements (a palette, a filter, a switch «for later») → MUST leave it out until its handler exists; MUST NOT ship a button, a shortcut badge or a field as a placeholder — chrome that looks like a control and does nothing costs every user one attempt and every reader one search for the handler (TOPBAR-SEARCH-001)
- When a screen needs a way back to the dashboard → MUST NOT add a «Dashboard» link of its own — the shell skeleton puts the «Dashboard» link as the FIRST row of the rail (`.be-shell-home`, above the rail-top selection and the menu — owner 2026-11-21, [`css-backend.md`](css-backend.md) SHELL-RAIL-TOP-001; until then in the crumb row's rail cell) from `crumbRoot` (set in `BackendAbstractController::html()` when the user may reach the dashboard; `DashboardController` passes `''`, the root carries no crumb to itself — owner 2026-10-22)
- When a screen or a partial needs to name WHERE one stands (a crumb, a title, a heading) → MUST take it from `BackendMenu::activeTrail()`; MUST NOT walk the navigation a second time — two walks drift apart and the tab ends up naming another screen than the crumb
- When a topbar/panel needs a click-dropdown or a collapsible → MUST use the `panel-toggle.js` data-attribute contract (`data-panel-root` / `data-panel-trigger` / `data-panel`, or `data-collapse-trigger` / `data-collapse`); MUST NOT hand-write per-panel toggle JS
- When a panel element starts `hidden` but a class sets its `display` → MUST add `&[hidden]{display:none}` so the attribute wins (the UA `[hidden]` rule is overridden by any class `display` declaration)
- For popup modals (`be-modal`): the `.be-modal__body` is the ONLY scroll region — the flex chain (dialog → `.be-modal__inner` → `.z77-popup__body` → the injected panel root, whatever element it is → `.be-modal__body{flex:1;min-height:0;overflow-y:auto}`) MUST stay intact, every link a `min-height:0` flex column, or the body overflows the dialog's `overflow:hidden` (clipped, no scroll). A generic `[data-popup-fullscreen]` button in the skeleton dialog toggles `[data-fullscreen]` on the popup root (handled in the shared popup channel beside `[data-popup-close]`); applies to ALL popups. MUST NOT set an inline `max-width` on the `<dialog>` — CSS owns sizing so the `[data-fullscreen]` variant can override it.
- When a frontend controller renders pages → MUST extend `AbstractFrontendController` (not `AbstractBaseController`) so editors and admins get the admin overlay; the overlay MUST stay gated by `PageEditing::available()` (role >= editor + `Page` mode), its sections by the access rules (view areas via `entryAllowedIn()`/`canReach()`, routing info and dev tools ADMIN), decided in the controller, never in the partial
- When module chrome needs the current routing context (module/controller/action/template) → MUST `use Z77\Shared\Controller\RouteInfoTrait`; MUST NOT add it to the core `AbstractBaseController`
- When adding or changing a framework JS/CSS asset → MUST get it into `skeleton/public/assets/{ns}` before it resolves (the `FileFinder` reads `public/assets`, not `res/assets`). `public/` is **seed-once** (ADR-024): a plain `composer install` only seeds when `public/` is absent, so it will NOT update an already-deployed file — delete the file (or `skeleton/public`) and `composer install -d skeleton` to re-seed, or copy `res/assets/...` → `public/assets/{ns}/...` by hand
- When a backend user is removed → MUST call the kernel's `AccountRemovedListeners::announce()` with the removed identity (realm `backend`, its id), after it is really gone, never with the session removing it; other modules declare under `accountRemovedListeners` what they clear (e.g. the DMS's ZIP bundles); a failure there is logged and stops no removal.
- When the login screens' logo is to change → it is the mandator's login logo (the logo window «Firmenlogo», else its e-mail logo — 2026-11-20) through `partials/brandMark` with `'logo' => true` (kernel `Site\BrandLogo`, config key `brandLogo`); MUST upload it in the window or override the partial in the project, never a login template — [`login.md`](login.md) LOGIN-LOGO-001.

## see also

- [`routing.md`](routing.md) — 4-segment URL schema, convention fallback, group resolution
- [`../02-decisions/adr-005-module-architecture-and-url-grouping.md`](../02-decisions/adr-005-module-architecture-and-url-grouping.md) — rationale for groups + URL schema
- [`login.md`](login.md) — `AuthService`, role hierarchy, `AccessGuard`
- [`access-log.md`](access-log.md) — the screen «Anmeldeprotokoll» and what the user administration writes into it
- [`fetch.md`](fetch.md) — `FetchResponse` + CSRF
- [`bootstrap.md`](bootstrap.md) — DEBUG flag mechanism
- [`stylesheet.md`](stylesheet.md) — `AssetCleaner`, versioning, cache-clear
- [`css-backend.md`](css-backend.md) — Werkbank design tokens / SCSS sources
- [`../02-decisions/adr-009-tree-entity-naming-and-controller-split.md`](../02-decisions/adr-009-tree-entity-naming-and-controller-split.md) — why navigation element + group are two controllers; multi-word kebab controller URLs
- [`metadata.md`](metadata.md) — `MetaDataController` (SEO metadata CRUD), the `'public'` view-area flag, and the read path injected as `$metaData`
- [`../02-decisions/adr-052-backend-dashboard-registry.md`](../02-decisions/adr-052-backend-dashboard-registry.md) — the dashboard registry: key, entry kinds, weights, placement by route, `canReach()`, failure isolation, no cache
- [`backup.md`](backup.md) — `maxAgeDays`, the backup policy key the dashboard's backup warning reads

## known issues

- **DASH-SETUP-FRESH-001** (2026-11-20, owner's fresh install on a second PC; investigated, the cause on that PC is not confirmed): the dashboard showed «Mandant erfassen» and «Zahlungsziel mit IBAN erfassen», but not «Kontenplan übernehmen» / «Geschäftsjahr eröffnen», although the chart was empty (the KMU offer appeared) — it sent him to a step that needs the chart first. **Not reproduced on the current code:** a full fresh install (every module package registered, migrated empty schema, the first admin with `[superUser]` as `SetupController` and the installer create him) shows «Kontenplan übernehmen», «Mandant erfassen», «Geschäftsjahr eröffnen» — through `ProjectHealthDashboard::entries()` and through the real `/backend/system/dashboard/overview` after setup token and login over HTTP. All 13 shipped checks are registered, each target is a real controller action, reachable for `[superUser]` and `[admin]` (every `finance` / `order` / `service` target resolves to the module role ADMIN), none for an editor. **Reproduced exactly when `financial` is not a registered module** (absent from `config/vendor/moduleManager.inc.php` — no `Z77\Module\Financial\` line in the project's `autoload.psr-4`, [`installer.md`](installer.md) INST-MODULE-UNREGISTERED-001): financial's five checks are not in the registry, `vat.accounts` stays silent (no chart to compare against), `mandator.accounts` counts only empty fields → «Mandant erfassen», «Zahlungsziel mit IBAN erfassen», «Artikel erfassen» — the owner's picture; the menu still offers «Kontenplan», because navigation seeds come from every installed package (INST-NAV-UNREGISTERED-001). Without a registered financial the migrations create no `account` table, so on that PC the module list must have changed between the dashboard and the KMU adoption (e.g. the psr-4 line added after the installer's warning) — to confirm with that project's `composer.json`, `config/vendor/moduleManager.inc.php` and `logs/php-error.log`. Why the tests stayed green: `tests/project-health.php` M builds its own registry (phase-A modules only) and its own role resolver, and always registers financial — it never asked the real bridge. `tests/project-health-fresh.php` (2026-11-20) asks the real path and prints the table check → target → reachable. Side note: with `DEBUG` off, the APCu copy of the `moduleManager` config persisted by the first request holds every module config loaded in it (TTL 1 year), and the installer does not advance the APCu stamp — a changed module list or module config reaches a running web process only after «Cache leeren» (in DEBUG every request clears APCu; a release switch gets a new pool). Owner to decide: (a) a dashboard health line «Modul installiert, aber nicht registriert» (the runtime twin of the installer warning), (b) INST-NAV-UNREGISTERED-001.
- **DASHBOARD-001** (2026-10-22, ADR-052): built and covered by `tests/backend-dashboard.php` (43 checks: entry, registry + extension, isolation, placement + access over the real backendConfig, service, every contributor's count on a throwaway schema; 2026-11-22 +9 for figures, section F, DASH-FIGURE-001 — the tile template rendered offline). NOT seen in a browser at build time. Don't assume the «+ Neuer Kontakt» dialog's save answer behaves on the dashboard as on the list — it answers `insertRow('contact', …)` + `close-modal` for a list that is not on this page (the row command finds no target, the flash and the close should still run); the «+ Neuer Auftrag» window has no `data-origin` here. To check in the browser.
- **BE-INLINE-001** (2026-10-13, review §2, Rule 7): the two inline handlers of the backend are gone — the stats page's link field (`Service/StatsController/listAction.tpl.php`, was `onclick="this.select()"`) carries `data-select-on-focus`, «Bericht drucken» in `_report.tpl.php` (was `onclick="window.print()"`) is `<button data-print hidden>`, both served by core.js `_Z77.core.triggers` (fetch.md). The client's link page (`/stats/report/{token}`) loads no script, so there the button stays hidden and the browser's own print menu prints. A dialog or ⋮ hub URL opened as a page now answers 303 to its list instead of 500 — for every backend screen, by the kernel (fetch.md MODAL-PAGE-001).
- **BE-USER-UI-001** (2026-10-10, ADR-049 revision / ADR-047 addendum, forms-actions review rows 31, 32, 36): the user dialogs carry their actions in the shared row `partials/modalActions` — the edit form under the header with the «n Fehler» link (ids `bu-*`), the delete confirm (no input field) at the bottom (`end`), the not-found / blocked messages and the ⋮ hub their «Schliessen» under the header (the hub is a context menu since MENU-001, 2026-10-22; «Schliessen» gone since the ADR-049 addendum 2026-12-08 — the × closes). Save answers in place with the list's own row partial (`_row.tpl.php`): `replaceRow('backend-user', id)` for an edit, `insertRow` into `[data-entity-list="backend-user"]` (appended — a new user gets the last sortKey) for a create; delete answers `removeRow`; in-place flash. core.js wires the ⋮ (FETCH-ROW-001); the drag & drop of `backend-user/list.js` listens on the list body and reads `data-user-id`, so a row brought in later takes part (the row carries `draggable="true"` itself).
- ARCH-P002 — resolved. `UserPreferences` moved to `Z77\Shared\ValueObjects\`.
- BUG-P001 — resolved. `Naming::toCamelCase` fixed; `BackendUser` save round-trip works again.
- **ARCH-B001** — resolved. `AuthService::savePreferences()` and `getPreferences()` removed. `login()` no longer accepts `UserPreferences`. Preference session writes/reads are now the controller's responsibility.
- User-preferences round-trip verified (Chrome + Firefox, 2026-05-15): palette + dark mode persist across logout/login and across browsers for the same user.
- **TOPBAR-ENV-001** — resolved 2026-05-30. Umgebungs-Switcher war immer offen: `.backend-topbar__env-menu{display:flex}` überschrieb das `hidden`-Attribut, sodass das (damals inline in `footer.tpl.php` vorhandene) Toggle die Sichtbarkeit nicht steuern konnte. Fix: `&[hidden]{display:none}` (Attribut gewinnt) + Avatar-/Umgebungs-Toggle in das shared `panel-toggle.js` konsolidiert (Klick-Toggle + Outside/Esc-Close, data-attribut-getrieben). **Wichtig:** das alte Inline-Toggle in `footer.tpl.php` musste entfernt werden — sonst banden beide Handler denselben Button und der Doppel-Klick-Toggle hob sich auf (Panel öffnete „nicht"). `footer.tpl.php` hält jetzt nur noch den Hamburger.
- **TOPBAR-INFO-001** — resolved 2026-05-30. Avatar-Panel hat eine aufklappbare „Info"-Sektion (Modul/Controller/Action/geladenes Template) via `RouteInfoTrait` + `data-collapse`.
- **FE-ADMIN-OVERLAY-001** — resolved 2026-05-30. Frontend-Admin-Overlay (Umgebung + Info + Logout) via neuem `AbstractFrontendController`, rollen-gated (`hasAtLeast(ADMIN)` + Page-Mode), isoliertes kompiliertes `admin-overlay.css` (eigene Tokens/Font, übersteuert Frontend). Hover-Reveal rein CSS.
- **FE-OVERLAY-LOGIC-001** — resolved 2026-07-07. `partials/adminOverlay.tpl.php` trug denselben Konventionsverstoss wie der alte Backend-Header: es griff auf das `AuthUser`-Security-Objekt zu und entschied die Sichtbarkeit im Template (`$authUser->hasAtLeast(ADMIN)`, `getUserName()`, `getHighestRole()`). Fix analog HEADER-AUTH-001: `AbstractFrontendController::html()` injiziert ein plaines `overlayUser` view-model (`initials`/`name`/`role`) NUR für Admins im Page-Mode (Auth-Entscheidung im Controller); das Template nutzt nur noch diese Strings + eine reine Daten-Präsenz-Zeile `if (empty($overlayUser)) return;` (kein Security-Objekt mehr, kein `hasAtLeast`-Gate). Das Partial wird weiter cross-module über `addPartials(..., self::NAMESPACE, 'adminOverlay')` geladen — die Namespace-Signatur trägt das. Gleichzeitig die verwaiste flache `partials/head.tpl.php` (nicht verdrahtet — `layoutConfig` nutzt `partials/head/*`; enthielt direktes `htmlspecialchars`) gelöscht.
- **AUTH-B002** — resolved 2026-06-02. Access-control `controllers` map was keyed by controller **base name** only, and `AuthService::resolveRoleForCurrentController()` looked it up without the group — two controllers sharing a base name across groups would have collided on one key (silent PHP array overwrite) and resolved the wrong role (security-relevant). Fixed by nesting `controllers` by group in `backendConfig` + `frontendConfig` (`controllers[$group][$controllerBaseName]`), removing the now-redundant per-entry `'group'` field, and making `AuthService` + `ModuleManager::getDefaultActionForController()` group-aware (callers `Request::setController`, `LoginController` redirect pass the group). Dead `ModuleManager::getRole()` (no callers, read the old flat map) deleted. Verified live: `/login` + frontend pages 200 for guests (nested GUEST/wildcard resolves), protected + convention-fallback backend routes 302 → `/login`. Same root cause as the ADR-005 template-nesting revision. Follow-up: CACHE-B001 (pending).
- **ROLE-DEF-001** — resolved 2026-06-03. `BackendUserController::ROLE_LABELS` no longer defines the role SET: the offered roles + order are derived from `AuthRole::getRoleHierarchy()` (SSOT) via the new `roleLabels()` method, which iterates the core hierarchy (highest first) and looks up a German label per *existing* role (fallback = the role key). `ROLE_LABELS` is now a presentation-only label dictionary — a stale entry for a removed role is simply never read, and a new core role appears automatically (with its key until labeled). Decision: labels stay in the module, role set from core. See [`login.md`](login.md) role system.
- **HEADER-AUTH-001** — resolved 2026-06-04. Topbar (Logo, Modul-Tabs, Umgebungs-Switcher, Avatar/Service-Panel) fehlte auf `/backend/content/content/list` komplett. Ursache: `header.tpl.php` brach via `if (empty($authUser) || !$authUser->isLoggedIn()) return;` ab, und `authUser` wurde NICHT zentral injiziert — jeder Controller musste es selbst übergeben; `ContentController` tat das nie. Doppelter Konventionsverstoss: Security-Entscheidung + Zugriff auf das `AuthUser`-Objekt im Template, obwohl die Auth bereits am Dispatch geregelt ist (`Dispatcher` → `AccessGuard::enforce()` VOR der Action; jeder Backend-Controller `controllerRole ADMIN`, nur login/setup GUEST). Fix: `BackendAbstractController::html()` injiziert ein plain `headerUser` view-model (`initials`/`name`/`role`) NUR wenn eingeloggt (Auth-Entscheidung im Controller); das Template nutzt nur noch diese Strings + eine reine Daten-Präsenz-Zeile `if (empty($headerUser)) return;` (kein Security-Objekt mehr). Redundante `authUser`-Zeile in `NavigationController`/`NavigationGroupController`/`LoginController` entfernt (Dashboard + BackendUser behalten `authUser`, deren Templates nutzen es für Begrüssung bzw. `$isSelf`). Restpunkt: login/setup-Skeleton (LAYOUT-B001), danach entfällt auch der Präsenz-Check.
- **MODAL-SCROLL-001** — resolved 2026-06-04. Popup-Edit-Fenster konnten nicht scrollen: `.be-modal__body` hatte zwar `overflow-y:auto; flex:1`, aber die Flex-Kette brach an `.z77-popup__body` + der injizierten `<form>` (normale Blocks) → der Body bekam keine begrenzte Höhe und wurde vom `overflow:hidden` des Dialogs abgeschnitten statt gescrollt. Fix: `.z77-popup__body` + `> form` als `min-height:0`-Flex-Spalten, `.be-modal__body{min-height:0}`. Gleichzeitig **Fullscreen-Toggle** für ALLE Popups: generischer `[data-popup-fullscreen]`-Button im Skeleton-Dialog → schaltet `[data-fullscreen]` am Popup-Root (im shared Popup-Channel neben `[data-popup-close]`; Reset beim Schliessen). Inline `max-width` am `<dialog>` entfernt → CSS steuert die Grösse (damit die Fullscreen-Variante übersteuern kann). `core.min.js` chirurgisch mitgepatcht (terser-Stil erhalten).
- **MODAL-SCROLL-002** — resolved 2026-08-11. Gleiche Ursache wie MODAL-SCROLL-001, andere Bruchstelle: der Fix von damals nannte das Element (`.z77-popup__body > form`), aber nicht jedes Panel hat ein `<form>` als Wurzel. Panels mit einem Struktur-Wrapper (`.dms-trash` im DMS-Papierkorb, ebenso `.be-actions`, `.dms-actions`, `.dms-edit`) fielen aus der Kette → `.be-modal__body` bekam keine begrenzte Höhe, der Inhalt wurde vom `overflow:hidden` des Dialogs abgeschnitten (Papierkorb nicht scrollbar). Fix in `_modal.scss`: Selektor auf `.z77-popup__body > *` verallgemeinert — die Flex-Kette hängt nicht mehr am Elementnamen des Panel-Roots. Geprüft: alle Popup-Templates rendern genau EIN Wurzel-Element (kein Panel injiziert `header`/`body`/`footer` als Geschwister), sonst würde `> *` den Header mitwachsen lassen. Keins der vier Wrapper hat eigenes CSS.
- **APPEARANCE-PIPELINE-001** — resolved 2026-05-27. Per-User-CSS-Generierung aus `BackendAbstractController::postExecute()` entfernt; `user-preferences.css.tpl.php` gelöscht. Palette/Theme-Wechsel jetzt über `data-be-palette` / `data-be-theme` Attribute am `<html>` (Server-rendered initial, `appearance.js` setzt sie bei Klick um — sofortige CSS-Selektor-Aktivierung). Token-Werte einzig in `_colors.scss`. Entfernt: inline `<script>` im Skeleton (localStorage-Sync), `TOKENS`-Hash + `_apply()` in `appearance.js` (187 → 77 Zeilen), `postExecute()`-Hook im Backend. Siehe auch [`css-backend.md`](css-backend.md).

- **LAYOUT-B001** — resolved 2026-07-04. login + setup (both GUEST, full-page) now render through a dedicated chrome-less skeleton instead of the authenticated shell. New `res/view/templates/html-guest-skeleton.tpl.php` (only `$main` + flash/messages, no topbar/subnav/preview/footer/header-slots); the self-contained `.be-guest` wrapper (`components/_guest.scss`) fills the viewport and centers the `.login`/setup card, independent of the media-gated `layout/*.scss`. Selected per controller via `documentTpl` override in `src/Ui/Config/System/loginControllerConfig.inc.php` + `setupControllerConfig.inc.php` (applied on top of the module `layoutConfig`, last `documentTpl` wins). Revert = delete the two config files. **Restpunkt (bewusst offen):** the module `layoutConfig` still registers the chrome partials for every backend controller (`applyLayoutConfig` is append-only — a controller config cannot *unset* a section), so for a GUEST the shell topbar/subnav still render (to empty output — topbar self-skips on absent `headerUser`) and are simply not echoed by the guest skeleton. Therefore the `if (empty($headerUser)) return;` guard in `partials/shell/topbar.tpl.php` **stays** — the target of removing it entirely would need `removeSection()` (decided against) or a bigger config-loader change. Also fixed in the same pass: the login/setup form-control overrides in `_login.scss` had been dead since the `.form`→`.be-form` / `.btn`→`.be-btn` migration (CSS-LIST-CONSOLIDATION-001) — they targeted `.form__control` / `.btn--primary`, so the inputs blended into the card (same `--be-surface`). Renamed to `.be-form__control` / dropped the now-redundant button + focus-ring overrides (base is palette/theme-aware). See [`css-backend.md`](css-backend.md) GUEST-SKELETON-001.

- **FE-OVERLAY-EDITOR-001** — built 2026-09-22 (ADR-045 §4 addendum, `feat/editor-panel`). Reported by Peter on `next` as «Redaktor»: an editor had no overlay (it was ADMIN-gated) and so no way from the site to the backend or to log out, and the «Bearbeiten» text buttons sat on every page as soon as he was logged in. Now: overlay from EDITOR with access-filtered view areas (the access half of the menu rule moved from `BackendMenu::allowsIn()` to `NavigationService::entryAllowedIn()` so the frontend module can use it without depending on module-backend; `allowsIn()` delegates), a switch «Seite bearbeiten» (off by default) and pencil icons instead of text buttons. Routing info and dev tools stay ADMIN. Verified in a client installation (curl + headless Edge, test users editor/admin). The switch classes were renamed from `__dev-toggle`/`__dev-switch`/`__dev-thumb`/`__dev-form` to `__toggle`/`__switch`/`__thumb`/`__form` (both switches use them).
- **MENU-ACCESS-001** — built 2026-09-22 (ADR-045 §2). Before, the backend menu was not filtered by role: a user below a target's role saw the link and got the login redirect on click. Now `BackendMenu` filters topbar, module switcher, subnav, crumb, environment switcher, dashboard cards and the service-panel switches through `AuthService::canReach()`. Not exercised in a browser at build time (no runnable skeleton in the worktree) — verified by `tests/backend-access.php` (resolution + tree rule) and `php -l`.
- **AUTH-B003** — resolved 2026-07-16. `backendConfig.inc.php` `controllers` map slimmed to **deviation-only**: entries exist solely for GUEST (`LoginController`, `SetupController`), SUPER_USER (`BackupController`), and defaultAction deviations (`DashboardController` → `overview`, `DocumentController` → `preview`). Everything else inherits `moduleRole: ADMIN` (fallback chain `actionRole → controllerRole → moduleRole` in `AuthService::resolveRoleForCurrentController`) and the new module-level `defaultAction: 'list'` convention (consumed by `getDefaultActionForController`'s existing module fallback — zero code change). A forgotten controller/action defaults to ADMIN, never to open; `/backend/system/system` still 404s (convention resolves `list`, the method does not exist → `setAction()` throws). A commented full-schema example stays in the config for developers. **Trigger was a real CE incident:** a project had to copy the whole `backendConfig` into `override/` to add one controller — the copy then shadowed the framework's `service`-group addition (file overrides REPLACE, they do not merge) and needed a manual re-sync. With deviation-only there is no reason to override the file for a plain ADMIN controller at all. Role matrix verified in the skeleton (guest 302, admin blocked from backup with 302, superUser full access, convention-list URLs 200). Config-tier merging itself was raised and deliberately NOT pursued (owner decision 2026-07-16: overrides are the developer's domain, the framework never reaches into them).

## pending

- **Owed test run: `backend-dashboard`** — `ServiceDashboard::entries()` got the demo line (`isDemo`, 2026-12-15); the line itself is checked in `tests/fresh-install-setup.php`, the dashboard harness was not run. Run it with the next change here.

- **SETUP-CHECKS-001 — «Ersteinrichtung» phase B and the browser** (2026-11-19): the registry, the bridge and the setup checks of financial / mandator / article are built and covered by `tests/project-health.php`; open are the setup checks 4 (vat), 5 (debtor, replaces its «Kein Zahlungsziel mit IBAN»), 7 (receipt), 9 (mail, module-backend), 10 (creditor AI key) — contract and slots in [`project-health-bauplan.md`](../03-development/project-health-bauplan.md#ersteinrichtung-setup-checks). NOT seen in a browser; the help «Übersicht» names the setup steps. Owner to confirm: step 12 fires only with a CLOSED predecessor (P5), his list said «while a previous year exists».
- **A fetch to a backend page without a session ends in «Nicht gefunden (404)» (reported 2026-11-02, not urgent):** `backendConfig` `loginUrl` is `/login`, and `AccessGuard` redirects there, while the fetch that followed got a 404 in a project's viewer. Only seen without a sign-in, in that viewer. To check: whether `/login` should be the backend's real login path, and whether a fetch without a session should answer an envelope with a redirect, which would change every fetch without a session (see view-layer.md LAYOUT-FETCH-SKEL-001).
- **CACHE-B001** — `cache.controllers` map (page-cache TTL per controller) is still flat / not group-nested, and `ModuleManager::getCachePolicy()` looks it up by the URL-form controller segment while the access-control map uses PascalCase base names — two separate pre-existing inconsistencies in the same map. Currently empty in both module configs (no live data), so it is latent + performance-only (a collision yields a wrong cache TTL, not a security issue). Fix together with the key-form mismatch in a focused cache pass: nest `cache.controllers` by group and align the key form. Deliberately excluded from the AUTH-B002 fix to avoid mixing a security change with an unrelated cache key-form bug. See [`cache.md`](cache.md).
- **Not built: notifications (the bell).** The top bar's bell («Benachrichtigungen») had no handler — against the rule «a control that nothing implements stays out» (TOPBAR-SEARCH-001). Removed 2026-11-15 (owner: «Glocke raus bis wir sie brauchen») with its CSS (`.backend-topbar__bell` in `_shell.scss`); the `icon-bell` sprite symbol stays for its return. Open work is shown on the dashboard. The bell comes back together with a notification feature, not before. Test: `tests/state-changing-get.php` (the shell renders no bell).
- **Not built: backend-wide search / command palette** (TOPBAR-SEARCH-001 — returns as an icon when built) and a stylesheet editor for the website.
- **Service panel label of «Cache leeren»** reads «APCu-Cache zurücksetzen», but `clearCacheAction()` also clears the page cache, the generated PHP (Doctrine) and the versioned assets — the sub-label understates it (template text, owner to word).
- **Member accounts have no menu entry.** `MemberAccountsController` (`/backend/service/member-accounts/list`) is mounted, but no navigation seed ships an entry for it; a project adds one by hand.
- **HELP-DOCS-001 — help documentation partly outdated** (reported by studio-vonaarburg.ch 2026-12-09 as FW-22: the `toolbar` argument of `HelpService::attach()` and `data-help-field`). Checked here: ADR-048 (its 2026-10-20 addendum: `attach(…, toolbar: true)`; «Sections per field»: `data-help-field`), `backend.md` «help» and `backend-screen.md` describe both as built; ADR-048's main example still shows `attach()` without `toolbar`. Which pages the project read is not named — ask the project, then correct those. Workaround in the project: none needed.
