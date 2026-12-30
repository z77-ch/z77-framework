<?php
namespace Z77\Module\Backend\App;

use Z77\Core\Config\AuthRole;
use Z77\Module\Backend\Remember\DeviceBridge;

return [
    'defaultGroup'  => 'system',
    'groupDefaults' => [
        'system'    => 'dashboard',
        'content'   => 'navigation',
        'documents' => 'drive',
        'service'   => 'backup',
        // Business master data of the order/debtor/financial plan (ADR-040):
        // tax codes (module-vat), chart of accounts and fiscal years
        // (module-financial); invoices later. The mounts resolve only in
        // projects that install the owning module.
        'finance'   => 'tax-code',
        // Contacts with typed addresses (module-contact, plan §4a) — the
        // party debtor and order share. Same mount pattern as `finance`.
        'contact'   => 'contact',
        // Order processing (P7 slim, `p7-order-plan.md` §3): Aufträge › Aufträge (module-order) is
        // the group's default; the article master (module-article) and the order statuses join
        // it. The mounts resolve only in projects that install the modules.
        'order'     => 'order',
        // Newsletter › Newsletter / Marketing-Datensätze (module-newsletter, ADR-062 stage 5). Same mount pattern.
        'newsletter' => 'newsletter',
    ],
    // View area: this module owns a layout and is a top-level UI environment.
    // The environment identity is the module key; its display label + navigation
    // slots live here in config (not an editable entity). See ADR-022.
    'viewArea'      => true,
    // Display label of this environment (was the NavigationGroup env-row label).
    'viewAreaLabel' => 'Backend',
    // Entry page of this environment — where a switch INTO it lands (the frontend admin overlay's
    // «Backend», owner 2026-10-22: the dashboard, as after the login). [module, group, controller,
    // action]; used when the user may reach it, else the first menu page (NavigationService).
    'viewAreaEntry' => ['backend', 'system', 'dashboard', 'overview'],
    // Navigation slots (render areas) of this environment: ordered map slotKey → label.
    // Full slug = `{moduleKey}-{slotKey}` (e.g. `backend-main`). `main` = topbar
    // sections/sidebar; `auth` = login/logout routing entries (not rendered in UI).
    // See ADR-022.
    'navSlots'      => [
        'main' => 'Sektionen',
        'auth' => 'Authentifizierung',
    ],
    // Not public: the admin backend is never indexed and carries no SEO metadata
    // (excluded from the backend metadata list). See docs/topics/metadata.md.
    'public'        => false,
    'loginUrl'      => '/login',
    // «Auf diesem Gerät angemeldet bleiben» (login.md LOGIN-REMEMBER-001): gives a remembered
    // device its backend identity back before AccessGuard reads it. Whether the feature is ON is
    // installation policy (`config/client/auth.inc.php` → `rememberDevice`), not this line —
    // without the line the login offers no checkbox and no device cookie is accepted.
    'authBridges'   => [DeviceBridge::class],
    'moduleRole'    => AuthRole::ADMIN,
    // Convention: a controller without a configured defaultAction resolves to
    // `list` (module-level fallback in getDefaultActionForController). Configure
    // a defaultAction only when a controller DEVIATES (dashboard → overview).
    // A controller without a matching action method still 404s (setAction).
    'defaultAction' => 'list',
    'cache'         => [
        'enabled' => false,
    ],
    // The groups of Webseiten › Inhalte (owner 2026-12-09, board «Inhalte» variant B, F7): a FIXED
    // list, key → label, in the order the content dialog offers them — no free text (a typo would
    // open a group of its own). The KEY ORDER is also the order of the cards on the screen (one card
    // per group, «Ohne Gruppe» last — owner 2026-12-10, board «Inhalte-Karten» K14): a project that
    // wants «Shop» second puts it second. The key is stored once per content, for all its languages
    // (`ContentGroup`, data/content_groups/<slug>.json, with the content's place in its card), the
    // label is shown; rename a label freely, but a removed key moves its contents into the card
    // «Ohne Gruppe» until they are saved again (in any language). A project replaces the whole list in its copy of this
    // config (`override/z77/module/backend/src/App/Config/backendConfig.inc.php`); an empty list
    // hides the field in the dialog. Defaults derived from the framework's own starter contents
    // (pages, legal texts, the footer) plus mail texts kept as contents. docs/topics/content.md.
    'contentGroups' => [
        'pages' => 'Seiten',
        'legal' => 'Rechtliches',
        'parts' => 'Bausteine',
        'mails' => 'Mails',
    ],
    // Access-control config is nested by group, mirroring the controller
    // namespace (`Ui/Controllers/{Group}/{Controller}`). Lookup:
    // controllers[$group][$controllerBaseName] (AuthService, ModuleManager).
    // See ADR-005 (revised 2026-06-02) + backend.md AUTH-B002/AUTH-B003.
    //
    // DEVIATION-ONLY (AUTH-B003): an entry exists ONLY when a controller
    // deviates from the module baseline. Everything unlisted inherits
    // `moduleRole` (ADMIN — a forgotten controller/action is never open) and
    // the module `defaultAction` convention (`list`). Do NOT restate ADMIN
    // per controller/action — that is redundancy that drifts.
    //
    // Full schema, for when a deviation needs it:
    //
    // '{group}' => [
    //     '{Name}Controller' => [
    //         'defaultAction'  => 'overview',          // only when not `list`
    //         'controllerRole' => AuthRole::SUPER_USER, // only when not moduleRole
    //         'actions'        => [
    //             'publicThingAction' => AuthRole::GUEST, // per-action override
    //             '*'                 => AuthRole::ADMIN, // action wildcard
    //         ],
    //     ],
    // ],
    'controllers'   => [
        'system' => [
            // GUEST — the login screen must be reachable without auth.
            'LoginController' => [
                'defaultAction'  => 'login',
                'controllerRole' => AuthRole::GUEST,
            ],
            // GUEST — first-run admin setup for non-interactive installs (no admin
            // exists yet). Self-gates via SETUP_TOKEN and locks once a user exists.
            // See SetupController / security.md.
            'SetupController' => [
                'defaultAction'  => 'setup',
                'controllerRole' => AuthRole::GUEST,
            ],
            // Entry page after login — deviates from the `list` convention, and
            // every backend user lands here, the editor included (ADR-045).
            'DashboardController' => [
                'defaultAction'  => 'overview',
                'controllerRole' => AuthRole::EDITOR,
            ],
            // POST-only fetch endpoints; NO defaultAction on purpose: the `list`
            // convention resolves /backend/system/system to a listAction that does
            // not exist → 404 by design (ADR-005). The shell calls
            // save-preferences on every page (appearance panel), so it follows the
            // lowest backend role; cache/noindex stay ADMIN (ADR-045). Debug is SUPER_USER (owner
            // 2026-12-11): DEBUG is installation-wide and shows traces to every visitor. The column
            // chooser «Spalten» of every standard list (listing.md, table rule 7) stores the
            // user's OWN choice — the same lowest role.
            'SystemController' => [
                'actions' => [
                    'savePreferencesAction' => AuthRole::EDITOR,
                    'saveListColumnsAction' => AuthRole::EDITOR,
                    // The fold toggle of a card list (CardList, owner 2026-12-10): the user's own cards.
                    'foldCardAction'        => AuthRole::EDITOR,
                    'toggleDebugAction'     => AuthRole::SUPER_USER,
                ],
            ],
            // The KI-Assistent (ADR-055): every logged-in backend user may ask — the lowest
            // backend role, like save-preferences. Fetch-only config + ask; NO defaultAction
            // on purpose (the `list` convention → no listAction → 404).
            'AssistantController' => [
                'controllerRole' => AuthRole::EDITOR,
            ],
            // The user list stays ADMIN. Every backend user manages the 2FA of his OWN account
            // (no id from the request); the reset for a lost device is the governor's (login.md
            // BACKEND-2FA-001). The action re-checks the reset's rule too.
            'BackendUserController' => [
                'actions' => [
                    'twoFactorAction'             => AuthRole::EDITOR,
                    'twoFactorEnableAction'       => AuthRole::EDITOR,
                    'twoFactorDisableAction'      => AuthRole::EDITOR,
                    'confirmTwoFactorResetAction' => AuthRole::SUPER_USER,
                    'twoFactorResetAction'        => AuthRole::SUPER_USER,
                ],
            ],
            // Stammdaten › System › App-Benutzer (module-api, ADR-058 A9): no own entry on
            // purpose — the module role ADMIN is the rule (only an admin manages app users);
            // the trait adds the actor rule per app user (ApiDeviceAccess::mayActFor()).
        ],
        'content' => [
            // The content editor is the editor's workplace (ADR-045): list, edit,
            // add, variants, publish and restoring a version — editors may write
            // live, every live save keeps the previous state as a version.
            // Deleting (a document, a variant, a version) stays ADMIN: only the
            // admin removes that safety net. slotAction (the page editor on the
            // website, ADR-045 §4) is EDITOR through the controllerRole below.
            'ContentController' => [
                'controllerRole' => AuthRole::EDITOR,
                'actions'        => [
                    'confirmDeleteAction' => AuthRole::ADMIN,
                    'removeAction'        => AuthRole::ADMIN,
                ],
            ],
        ],
        'finance' => [
            // The ledger reports (module-financial, plan §5.5) have no list —
            // the trial balance is their first page.
            'ReportController' => [
                'defaultAction' => 'trial-balance',
            ],
            // The mandator (module-mandator, owner E1) is ONE record — its
            // page is the edit form, there is no list.
            'MandatorController' => [
                'defaultAction' => 'edit',
            ],
            // Reopening a closed fiscal year is ADMIN — the owner's decision (2026-09-30),
            // pinned here on purpose although it equals the module role today: a project
            // that opens the finance screens to a bookkeeper (a lower controllerRole) must
            // not hand out «Wieder öffnen» with it. A deliberate exception to AUTH-B003.
            'FiscalYearController' => [
                'actions' => [
                    'confirmReopenAction' => AuthRole::ADMIN,
                    'reopenAction'        => AuthRole::ADMIN,
                ],
            ],
            // Lifting a posted VAT return («Aufheben», the emergency brake) is ADMIN — owner decision
            // 2 of 2026-11-25, pinned here like «Wieder öffnen» above: a project that opens the
            // finance screens to a bookkeeper hands out «MWST buchen» with them, never «Aufheben».
            'VatReturnController' => [
                'actions' => [
                    'confirmLiftAction' => AuthRole::ADMIN,
                    'liftAction'        => AuthRole::ADMIN,
                ],
            ],
            // ── VAT return wave 3, W3-A (S3 screens) ──
            // «Korrigiert Periode» of the Sammelbuchung — a correction entry is an admin's (owner S3-1),
            // pinned like «Aufheben»: `correctionAction` is no method (the dispatcher never routes it);
            // `JournalControllerTrait::journalMayCorrect()` asks `canReach(…, 'correction')`, the form shows
            // the field and the server accepts a corrected period only then.
            'JournalController' => [
                'actions' => [
                    'correctionAction' => AuthRole::ADMIN,
                ],
            ],
            // ── end W3-A ──
        ],
        'documents' => [
            // Byte delivery only (Drive preview/thumbnail + download) — deviates
            // from the `list` convention only. The preview is EDITOR: the media
            // field shows the chosen image's thumbnail in the content editor.
            'DocumentController' => [
                'defaultAction' => 'preview',
                'actions'       => [
                    'previewAction' => AuthRole::EDITOR,
                ],
            ],
            // The Drive stays ADMIN; its media picker (MEDIA-PICK-001) is EDITOR —
            // editors choose and upload content images (owner 2026-11-11). This is
            // the coarse first line only: what an editor sees and where he may
            // upload is the DMS ACL (`ContentDocuments` grants `editor` write on
            // the «Inhalte» partition it creates).
            // «Bild anpassen» is EDITOR as well: the picker's upload opens it for the pictures
            // just uploaded (owner 2026-12-28, the picker equipped like the Drive). The gate is
            // `manage` on the document (ImageAdjustService) — an editor reaches the pictures he
            // owns or was granted `manage` on, nothing of the Drive besides.
            'DriveController' => [
                'actions' => [
                    'pickAction'          => AuthRole::EDITOR,
                    'pickAreaAction'      => AuthRole::EDITOR,
                    'pickUploadAction'    => AuthRole::EDITOR,
                    'pickCopyAction'      => AuthRole::EDITOR,
                    'adjustAction'        => AuthRole::EDITOR,
                    'adjustApplyAction'   => AuthRole::EDITOR,
                    'adjustPreviewAction' => AuthRole::EDITOR,
                    'adjustStageAction'   => AuthRole::EDITOR,
                    'adjustFileAction'    => AuthRole::EDITOR,
                    'adjustDiscardAction' => AuthRole::EDITOR,
                    // «Video zuordnen» and the staged upload before it are ADMIN like the Drive's other
                    // `chunk-*` actions, pinned: they write files, and a project that opens the Drive to
                    // its editors does not hand them along by accident. Editors reach films through the
                    // picker's own actions alone (`pickChunk*`, `pickVideo*`, MediaVideoTrait): each runs the
                    // picker's checks first, then the same services.
                    'chunkStageAction'    => AuthRole::ADMIN,
                    'videoAction'         => AuthRole::ADMIN,
                    'videoFrameAction'    => AuthRole::ADMIN,
                    'videoApplyAction'    => AuthRole::ADMIN,
                    'videoDiscardAction'  => AuthRole::ADMIN,
                    'pickChunkBeginAction'   => AuthRole::EDITOR,
                    'pickChunkAppendAction'  => AuthRole::EDITOR,
                    'pickChunkStatusAction'  => AuthRole::EDITOR,
                    'pickChunkStageAction'   => AuthRole::EDITOR,
                    'pickChunkAbortAction'   => AuthRole::EDITOR,
                    'pickVideoAction'        => AuthRole::EDITOR,
                    'pickVideoFrameAction'   => AuthRole::EDITOR,
                    'pickVideoApplyAction'   => AuthRole::EDITOR,
                    'pickVideoDiscardAction' => AuthRole::EDITOR,
                ],
            ],
        ],
        // Installation service tools. Backups contain the whole user store
        // (backendUsers.json) and possibly DB dumps — SUPER_USER on every action
        // (inherited from controllerRole; ADR-021 governance, docs/topics/backup.md).
        'service' => [
            'BackupController' => [
                'controllerRole' => AuthRole::SUPER_USER,
            ],
            // Deciding WHEN a job runs is installation governance: a job runs
            // with the role its module declares and may delete data (ADR-031).
            'JobController' => [
                'controllerRole' => AuthRole::SUPER_USER,
            ],
            // Data import (ADR-032): adopts shipped/foreign records into the
            // installation's data — writes navigation, aliases, metadata.
            // Installation governance like backup/jobs.
            'ImportController' => [
                'controllerRole' => AuthRole::SUPER_USER,
            ],
            // The files in `logs/`: personal data, and an error trace can hold anything.
            'LogFileController' => [
                'controllerRole' => AuthRole::SUPER_USER,
            ],
            // Statistics report (docs/topics/stats.md): the page and «jetzt
            // senden» are ADMIN (module baseline). `reportAction` is the LINK
            // door behind the reserved route /stats/report/{token} — GUEST,
            // because the client has no login; the token is the access check
            // (ReportToken, inside the action), exactly like the DMS output.
            'StatsController' => [
                'actions' => [
                    'reportAction' => AuthRole::GUEST,
                ],
            ],
        ],
        // Newsletter (module-newsletter, ADR-062 decision 9): the EDITOR writes and sends — the
        // module's role, below this module's ADMIN baseline. The mounts resolve only in projects
        // that install the module.
        'newsletter' => [
            'NewsletterController'            => ['controllerRole' => AuthRole::EDITOR],
            'NewsletterSubscribersController' => ['controllerRole' => AuthRole::EDITOR],
            // The public sign-ups (ADR-064, owner 2026-12-18): ADMIN, this module's baseline — no
            // controllerRole here. «Freigeben …» gives somebody else's yes and «Nochmals versuchen …»
            // creates it, so both are pinned although they equal the baseline: a project that opens the list
            // to its EDITOR with a controllerRole (then also «Mail erneut senden …» and «Verwerfen …») does
            // not hand these two along by accident. It opens them here too, one by one, if it wants to.
            'NewsletterSignUpsController' => [
                'actions' => [
                    'releaseAction' => AuthRole::ADMIN,
                    'repeatAction'  => AuthRole::ADMIN,
                ],
            ],
        ],
    ],

    // The statistics report link (docs/topics/stats.md, ReportToken::LINK_PATH):
    // `/stats/report/{token}` — the token is the one content slug. A reserved
    // route so the address carries no `/backend`; it stays in THIS module
    // because the backend is neither counted by the statistic nor page-cached.
    'reservedRoutes' => [
        '/stats/report' => [
            'module'     => 'backend',
            'group'      => 'service',
            'controller' => 'stats',
            'action'     => 'report',
        ],
    ],

    // The backend dashboard (ADR-052): this module's pending work and «+ Neu» buttons —
    // module-backend collects every module's `dashboard` list (`DashboardContributors`).
    // ProjectHealthDashboard is the ONE bridge to the project checks (`projectChecks`, project-health
    // bauplan D1): the next open first-setup steps and the health findings. Optional key
    // `dashboardSetupSteps` (int ≥ 1, default 3 — ProjectHealthDashboard::DEFAULT_SETUP_STEPS):
    // how many open setup steps the dashboard shows at once. Not set here on purpose (Rule 2).
    'dashboard' => [
        \Z77\Module\Backend\Dashboard\ServiceDashboard::class,
        \Z77\Module\Backend\Dashboard\ProjectHealthDashboard::class,
    ],

    // This module's setup step (project-health bauplan, step 9): the kernel mail has no module
    // config, module-backend owns the service screen «E-Mail» — sender missing, transport `file`
    // or mail switched off.
    'projectChecks' => [\Z77\Module\Backend\ProjectHealth\MailSenderCheck::class],

    // Importable entities (ADR-032): the whitelist the backend data import
    // works on — aggregated by ModuleManager::getImportEntities(). The screen
    // only ever offers these; an entity class never comes from a request.
    'importEntities' => [
        \Z77\Shared\Entities\Navigation::class,
        \Z77\Shared\Entities\NavigationAlias::class,
        \Z77\Shared\Entities\MetaData::class,
    ],

    // Background jobs (ADR-031). The services themselves live in the kernel,
    // but jobs are declared per MODULE and this module owns the service section
    // that operates them — so the entries sit here. A project without the
    // backend keeps the manual CLI entry (`vendor/bin/z77-backup`).
    //
    // Backup: one class, three keys — the type travels in the payload. No
    // 'defaultSchedule': how often an installation is backed up, and how much
    // disk that may cost, is the operator's call. The schedule is switched on
    // in the backend, not by installing a package.
    'jobs' => [
        'backup-data' => [
            'class'       => \Z77\Shared\Jobs\BackupJob::class,
            'label'       => 'Backup: Daten',
            'runAs'       => AuthRole::SUPER_USER,
            'maxAttempts' => 2,
            'payload'     => ['type' => 'data'],
        ],
        'backup-db' => [
            'class'       => \Z77\Shared\Jobs\BackupJob::class,
            'label'       => 'Backup: Datenbank',
            'runAs'       => AuthRole::SUPER_USER,
            'maxAttempts' => 2,
            'payload'     => ['type' => 'db'],
        ],
        'backup-full' => [
            'class'       => \Z77\Shared\Jobs\BackupJob::class,
            'label'       => 'Backup: Gesamtprojekt',
            'runAs'       => AuthRole::SUPER_USER,
            'maxAttempts' => 2,
            'payload'     => ['type' => 'full'],
        ],
        // Applies the CURRENT import plan (ADR-032) — queued from the import
        // screen for bulk sets a web request must not carry. No payload: the
        // plan store is the single source. maxAttempts 1: a stale plan must
        // never be retried against data that moved.
        'import-apply' => [
            'class'       => \Z77\Shared\Jobs\ImportApplyJob::class,
            'label'       => 'Import: Plan anwenden',
            'runAs'       => AuthRole::SUPER_USER,
            'maxAttempts' => 1,
        ],
        // The form log's broom (geo guard, see docs/topics/forms.md). No
        // 'defaultSchedule': it DELETES the installation's data, so an
        // operator switches it on — the delete-vs-schedule rule, same as
        // member-cleanup.
        'form-log-cleanup' => [
            'class'       => \Z77\Shared\Forms\FormLogSweepJob::class,
            'label'       => 'Formular-Protokoll-Bereinigung',
            'runAs'       => AuthRole::CRON_JOB,
            'maxAttempts' => 2,
        ],
        // The rests of «Passwort vergessen» (login.md LOGIN-RESET-001): removes expired and used
        // reset entries from data/framework/auth/passwordResets.json. No 'defaultSchedule': it
        // deletes, so an operator switches it on (jobs.md, delete-vs-schedule rule) — every new
        // forgot request sweeps the same entries, so the file stays clean while it is off.
        'password-reset-cleanup' => [
            'class'       => \Z77\Module\Backend\Jobs\PasswordResetCleanupJob::class,
            'label'       => 'Passwort-Reset-Reste',
            'runAs'       => AuthRole::CRON_JOB,
            'maxAttempts' => 2,
        ],
        // Web statistics (docs/topics/stats.md): folds the raw day files into
        // the month's aggregate and DELETES raw files after 7 days and
        // aggregates after 24 months. ⚠️ SHIPS a schedule although it deletes
        // the installation's data (owner decision E1, 2026-09-23 — jobs.md
        // JOBS-SCHED-001): here the deletion IS the privacy promise the site
        // makes («Rohdaten werden nach 7 Tagen gelöscht»). Without a schedule
        // the raw lines — one visitor key per line — pile up for months until
        // someone remembers the switch; that is the worse risk. The same kind
        // of exception as geoip-update below (a duty, not a convenience), and
        // the seeded record belongs to the operator afterwards: switching it
        // off in Service → Jobs survives every update (ADR-031 decision 4).
        // 04:40 — after the day's last visitor, before the report mail (step 2).
        'stats-rollup' => [
            'class'           => \Z77\Shared\Stats\StatsRollupJob::class,
            'label'           => 'Statistik-Verdichtung',
            'runAs'           => AuthRole::CRON_JOB,
            'maxAttempts'     => 2,
            'defaultSchedule' => 'daily@04:40',
        ],
        // Mails the link to last month's statistics report (stats.md, Bauplan
        // step 2). No 'defaultSchedule': a job that writes OUTWARD is switched
        // on by a human, like form-log-cleanup. Suggested monthly@1,06:00 —
        // after the rollup of 04:40 has folded the month's last day.
        // Recipients: emailConfig form key 'statsReport' (backend override wins).
        'stats-report-mail' => [
            'class'       => \Z77\Shared\Stats\StatsReportMailJob::class,
            'label'       => 'Statistik-Bericht per Mail',
            'runAs'       => AuthRole::CRON_JOB,
            'maxAttempts' => 2,
        ],
        // ⚠️ SHIPS a schedule, and that is not a violation of the rule above:
        // this job replaces a file it downloaded itself, and doing so is a
        // LICENCE OBLIGATION (GeoLite EULA: keep current, destroy the
        // previous version within 30 days). A duty that waits for an operator
        // to remember it is not a duty being met. Weekly, although the fetch
        // only fires past `maxAgeDays` (30): the schedule is the knock on the
        // door, the age is the answer — a just-expired database is renewed
        // within days instead of within a month.
        //
        // Registered HERE because the geo guard is a kernel capability of
        // every public form (PublicFormHandler::withGeoGuard()), operated
        // from this module's service section. It used to be registered by
        // module-member; a project override of memberConfig that still
        // carries the entry double-declares the key — fail-fast — and must
        // drop it.
        'geoip-update' => [
            'class'           => \Z77\Shared\GeoIp\GeoIpUpdateJob::class,
            'label'           => 'GeoIP-Datenbank erneuern',
            'runAs'           => AuthRole::CRON_JOB,
            'maxAttempts'     => 2,
            'defaultSchedule' => 'weekly@mon,04:20',
        ],
    ],
];
