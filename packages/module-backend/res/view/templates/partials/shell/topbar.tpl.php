<?php
use Z77\Module\Backend\App\Config\ModuleIcons;
use Z77\Module\Backend\App\Config\Palettes;
use Z77\Module\Backend\App\Config\ViewAreaIcons;
use Z77\Shared\Build\BuildInfo;

/** @var \Z77\Module\Backend\Ui\BackendMenu|null $backendMenu  the menu as this user may see it (ADR-045) */
/** @var array{initials:string,name:string,role:string}|null $headerUser */
/** @var array{debug:bool,noindex:bool,clearCache:bool}|null $shellTools  which service switches this user may use */
/** @var \Z77\Shared\ValueObjects\UserPreferences|null $userPreferences */
/** @var string $navSlot */
/** @var string|null $installationName  what this installation calls itself — systemConfig, else the host */
/** @var bool|null $isDemo  a demo installation: its PDFs are stamped (systemConfig) */
// Data-presence check only — no chrome without an authenticated user (mirrors the old header).
if (empty($headerUser) || empty($backendMenu)) return;

$palettes = Palettes::all();
$initials = $headerUser['initials'];
$role     = $headerUser['role'];
$devMode  = DEBUG;
$noindex  = SEO_NOINDEX;
$tools    = $shellTools ?? ['debug' => false, 'noindex' => false, 'clearCache' => false];
$installation = trim((string)($installationName ?? ''));

// Visible sections only, each with the URL of its first page this user may open.
// The zone names WHERE one is (owner 2026-11-27): the active section, on the dashboard «Dashboard»
// (it stands in no section — DashboardController passes `activeSection` 'overview'); «Menü» only
// on a screen outside both.
$sections    = $backendMenu->sections();
$activeLabel = ($activeSection ?? '') === 'overview' ? 'Dashboard' : 'Menü';
$activeUrl   = '';
foreach ($sections as $item) {
    if ($item['active']) {
        $activeLabel = $item['section']->getName();
        $activeUrl   = $item['url'];
        break;
    }
}
?>
<header class="be-shell-topbar">

    <!-- Module switcher (backend nav top-groups) — replaces __brand -->
    <div class="be-shell-topbar__mod">
        <div class="be-shell-mod" data-panel-root>
            <?php if ($activeUrl !== ''): ?>
            <a class="be-shell-mod__name" href="<?= e($activeUrl) ?>" title="Zur Standard-Seite des Bereichs"><?= e($activeLabel) ?></a>
            <?php else: ?>
            <span class="be-shell-mod__name" aria-disabled="true"><?= e($activeLabel) ?></span>
            <?php endif; ?>
            <button type="button" class="be-shell-mod__apps" data-panel-trigger aria-haspopup="true" aria-expanded="false" aria-label="Bereiche">
                <svg class="be-icon" width="16" height="16" aria-hidden="true"><use href="#icon-grid"/></svg>
            </button>
            <div class="be-shell-mod__panel" hidden data-panel role="menu" aria-label="Bereich wechseln">
                <div class="be-shell-mod__grid">
                    <?php foreach ($sections as $item):
                        $url  = $item['url'];
                        $name = $item['section']->getName();
                        $icon = ModuleIcons::forSection($name);
                        $cls  = 'be-shell-mod__tile' . ($item['active'] ? ' be-shell-mod__tile--active' : '');
                    ?>
                    <?php if ($url !== ''): ?>
                    <a class="<?= e($cls) ?>" href="<?= e($url) ?>" role="menuitem"<?= $item['active'] ? ' aria-current="true"' : '' ?>>
                        <span class="be-shell-mod__ico"><svg class="be-icon" width="18" height="18" aria-hidden="true"><use href="#<?= e($icon) ?>"/></svg></span>
                        <span class="be-shell-mod__label"><?= e($name) ?></span>
                    </a>
                    <?php else: ?>
                    <span class="<?= e($cls) ?> be-shell-mod__tile--inert" aria-disabled="true">
                        <span class="be-shell-mod__ico"><svg class="be-icon" width="18" height="18" aria-hidden="true"><use href="#<?= e($icon) ?>"/></svg></span>
                        <span class="be-shell-mod__label"><?= e($name) ?></span>
                    </span>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Sandwich (mobile) — toggles the left column drawer -->
    <button type="button" class="be-shell-topbar__burger" data-shell-drawer="l" aria-label="Navigation öffnen" aria-expanded="false">
        <svg class="be-icon" width="18" height="18" aria-hidden="true"><use href="#icon-menu"/></svg>
    </button>

    <!-- Which installation this is (left-aligned at the content column) -->
    <div class="be-shell-topbar__mid">
        <?php if ($installation !== ''): ?>
        <span class="be-shell-topbar__install" title="Diese Installation"><?= e($installation) ?></span>
        <?php endif; ?>
        <?php if (!empty($isDemo)): ?>
        <span class="badge" title="Demo-Installation: Alle PDFs tragen den Stempel «Demo», der Zahlteil eine Muster-IBAN">Demo</span>
        <?php endif; ?>
    </div>

    <!-- Right cluster — always visible -->
    <div class="be-shell-topbar__right">
        <?php /* The view switcher: the glyph alone, in the square frame of the help button beside it
                 (owner 2026-12-15) — one is in the backend whenever this bar shows, so a word would
                 only repeat that. The menu names the views and marks the current one. */ ?>
        <div class="backend-topbar__env-wrap" data-panel-root>
            <button type="button" class="backend-topbar__env" title="Ansicht wechseln" aria-label="Ansicht wechseln"
                    data-panel-trigger aria-haspopup="true" aria-expanded="false">
                <svg class="be-icon" width="18" height="18" aria-hidden="true"><use href="#icon-view-switch"/></svg>
            </button>
            <div class="backend-topbar__env-menu" hidden data-panel role="menu" aria-label="Ansicht wechseln">
                <?php foreach ($backendMenu->viewAreas() as $va): ?>
                <a href="<?= e($va['url']) ?>" role="menuitem"
                   class="backend-topbar__env-item<?= $va['active'] ? ' backend-topbar__env-item--active' : '' ?>"<?= $va['active'] ? ' aria-current="true"' : '' ?>>
                    <svg class="be-icon" width="18" height="18" aria-hidden="true"><use href="#<?= e(ViewAreaIcons::forArea($va['key'])) ?>"/></svg>
                    <span class="backend-topbar__env-item-label"><?= e($va['label']) ?></span>
                    <?php if ($va['active']): ?><svg class="be-icon" width="16" height="16" aria-hidden="true"><use href="#icon-check"/></svg><?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php /* Context help (ADR-048 addendum, owner 2026-10-08): only where the controller
                 attached help — the crumb line no longer carries a trigger. A list's help stands
                 in its toolbar instead (`helpInToolbar`, HELP-003 — the shell skeleton). With the
                 KI-Assistent configured the trigger is its opener (`kibotAssistant`, ADR-055). */ ?>
        <?= !empty($helpBlock) && empty($helpInToolbar) ? $this->partial('partials/helpTrigger', ['assistant' => $kibotAssistant ?? null], 'Z77\Shared') : '' ?>

        <?php /* No notification bell until notifications exist (owner 2026-11-15, «Glocke raus bis
                 wir sie brauchen») — it had no handler. It returns with them (backend.md pending). */ ?>

        <div class="backend-topbar__avatar-wrap" data-panel-root>
            <button class="backend-topbar__avatar" data-panel-trigger
                    data-panel-open-class="backend-topbar__avatar--open"
                    aria-label="Benutzermenü öffnen" aria-expanded="false" aria-haspopup="true"><?= e($initials) ?></button>

            <div class="backend-service-panel" hidden data-panel aria-label="Benutzermenü">
                <div class="backend-service-panel__identity">
                    <div class="backend-service-panel__avatar"><?= e($initials) ?></div>
                    <div>
                        <div class="backend-service-panel__name"><?= e($headerUser['name']) ?></div>
                        <div class="backend-service-panel__meta"><?= e($role) ?> · z77 Backend</div>
                    </div>
                </div>

                <div class="backend-service-panel__divider"></div>

                <?php if (!empty($routeInfo)): ?>
                <div class="backend-service-panel__section">
                    <button type="button" class="backend-service-panel__section-toggle" data-collapse-trigger aria-expanded="false" aria-controls="js-info-body">
                        Info
                        <svg class="be-icon backend-service-panel__section-chevron" width="10" height="10" aria-hidden="true"><use href="#icon-chevron-down"/></svg>
                    </button>
                    <dl id="js-info-body" class="backend-service-panel__info be-font-cap" data-collapse hidden>
                        <div class="backend-service-panel__info-row"><dt>Modul</dt><dd><?= e($routeInfo['module']) ?></dd></div>
                        <div class="backend-service-panel__info-row"><dt>Controller</dt><dd><?= e($routeInfo['controller']) ?></dd></div>
                        <div class="backend-service-panel__info-row"><dt>Action</dt><dd><?= e($routeInfo['action']) ?></dd></div>
                        <div class="backend-service-panel__info-row"><dt>Template</dt><dd><?= e($routeInfo['template']) ?></dd></div>
                    </dl>
                </div>
                <div class="backend-service-panel__divider"></div>
                <?php endif; ?>

                <?php if ($tools['debug'] || $tools['noindex'] || $tools['clearCache']): ?>
                <div class="backend-service-panel__section">
                    <div class="backend-service-panel__section-label">Schnell-Einstellungen</div>
                    <?php if ($tools['debug']): ?>
                    <button type="button" id="js-debug-toggle" data-url="/backend/system/system/toggle-debug" class="backend-service-panel__row">
                        <span class="backend-service-panel__row-icon"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-edit"/></svg></span>
                        <span class="backend-service-panel__row-body">
                            <span class="backend-service-panel__row-label">Entwickler-Modus</span>
                        </span>
                        <span id="js-debug-indicator" class="backend-service-panel__toggle<?= $devMode ? ' backend-service-panel__toggle--on' : '' ?>" aria-hidden="true"><span class="backend-service-panel__toggle-thumb"></span></span>
                    </button>
                    <?php endif; ?>
                    <?php if ($tools['noindex']): ?>
                    <button type="button" id="js-noindex-toggle" data-url="/backend/system/system/toggle-noindex" class="backend-service-panel__row">
                        <span class="backend-service-panel__row-icon"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-search"/></svg></span>
                        <span class="backend-service-panel__row-body">
                            <span class="backend-service-panel__row-label">Suchmaschinen-Sperre</span>
                        </span>
                        <span id="js-noindex-indicator" class="backend-service-panel__toggle<?= $noindex ? ' backend-service-panel__toggle--on' : '' ?>" aria-hidden="true"><span class="backend-service-panel__toggle-thumb"></span></span>
                    </button>
                    <?php endif; ?>
                    <?php if ($tools['clearCache']): ?>
                    <button type="button" id="js-clear-cache" data-url="/backend/system/system/clear-cache" class="backend-service-panel__row">
                        <span class="backend-service-panel__row-icon"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-trash"/></svg></span>
                        <span class="backend-service-panel__row-body">
                            <span class="backend-service-panel__row-label">Cache leeren</span>
                        </span>
                        <span class="backend-service-panel__row-badge">Jetzt</span>
                    </button>
                    <?php endif; ?>
                </div>

                <div class="backend-service-panel__divider"></div>
                <?php endif; ?>

                <div class="backend-service-panel__section">
                    <button type="button" id="js-appearance-toggle" class="backend-service-panel__section-toggle" aria-expanded="false" aria-controls="js-appearance-body">
                        Aussehen
                        <svg class="be-icon backend-service-panel__section-chevron" width="10" height="10" aria-hidden="true"><use href="#icon-chevron-down"/></svg>
                    </button>
                    <div id="js-appearance-body" hidden>
                        <button type="button" id="js-dark-toggle" class="backend-service-panel__row">
                            <span class="backend-service-panel__row-icon"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-moon"/></svg></span>
                            <span class="backend-service-panel__row-body">
                                <span class="backend-service-panel__row-label">Dark Mode</span>
                            </span>
                            <span id="js-dark-indicator" class="backend-service-panel__toggle<?= !empty($userPreferences) && $userPreferences->isDarkMode() ? ' backend-service-panel__toggle--on' : '' ?>" aria-hidden="true"><span class="backend-service-panel__toggle-thumb"></span></span>
                        </button>
                        <div class="backend-service-panel__palette-grid">
                            <?php foreach ($palettes as $pl): ?>
                            <button type="button" class="backend-service-panel__palette-btn<?= !empty($userPreferences) && $userPreferences->getPalette() === $pl['id'] ? ' backend-service-panel__palette-btn--active' : '' ?>"
                                    data-palette-btn="<?= e($pl['id']) ?>" title="<?= e($pl['name']) ?>">
                                <span class="backend-service-panel__palette-dot" style="background:<?= e($pl['accent']) ?>"></span>
                                <?= e($pl['name']) ?>
                            </button>
                            <?php endforeach; ?>
                        </div>
                        <div class="backend-service-panel__row backend-service-panel__font-row">
                            <span class="backend-service-panel__row-icon"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-type"/></svg></span>
                            <div class="backend-service-panel__row-body">
                                <span class="backend-service-panel__row-label">Schriftgrösse</span>
                                <div class="backend-service-panel__font-slider">
                                    <span class="backend-service-panel__font-slider-a">A</span>
                                    <input type="range" id="js-font-scale" class="backend-service-panel__font-range" min="85" max="115" step="5"
                                           value="<?= (int) round((!empty($userPreferences) ? $userPreferences->getFontScale() : 1.0) * 100) ?>">
                                    <span class="backend-service-panel__font-slider-a backend-service-panel__font-slider-a--lg">A</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="backend-service-panel__divider"></div>

                <div class="backend-service-panel__section">
                    <div class="backend-service-panel__section-label">Konto</div>
                    <?php if (!empty($tools['twoFactor'])): ?>
                    <button type="button" class="backend-service-panel__row" role="menuitem" data-fetch-get="/backend/system/backend-user/two-factor">
                        <span class="backend-service-panel__row-icon"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-lock"/></svg></span>
                        <span class="backend-service-panel__row-body">
                            <span class="backend-service-panel__row-label">Zwei-Faktor-Schutz</span>
                        </span>
                    </button>
                    <?php endif; ?>
                    <form method="post" action="/backend/system/login/logout">
                        <?= $this->partial('partials/csrfField', [], 'Z77\Shared') ?>
                        <button type="submit" class="backend-service-panel__row backend-service-panel__row--danger">
                            <span class="backend-service-panel__row-icon"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-logout"/></svg></span>
                            <span class="backend-service-panel__row-body">
                                <span class="backend-service-panel__row-label">Abmelden</span>
                            </span>
                        </button>
                    </form>
                </div>

                <?php
                // The release of the installed vendor/ — never a number written here (it
                // read "1.0.0" for months): from the deploy stamp (git tag), else from
                // Composer (a project on Packagist). Neither = development checkout — say
                // that rather than a stale deploy date. The commit is in the tooltip.
                $build      = BuildInfo::current();
                $packaged   = $build?->has(BuildInfo::FRAMEWORK) ? null : BuildInfo::packagedVersion();
                $buildLeft  = 'z77 · ' . ($packaged ?? $build?->label(BuildInfo::FRAMEWORK) ?? 'Entwicklung');
                $buildRight = '';
                $buildTitle = $packaged !== null
                    ? 'Von Composer installiert (Packagist), ohne Deploy-Stempel.'
                    : 'Kein Deploy-Stempel — dieses vendor/ zeigt auf den Arbeitsbaum.';
                // The installation root, resolved: PHP expands symlinks in
                // __FILE__, so under a release structure this names
                // releases/<name>, not current/ — the one line that proves
                // WHICH release answers, without an ssh session. After a
                // switch it is also the OPcache tell-tale: an old path here
                // means the entry point was not touched (release-structure.md).
                $buildDir   = defined('ABS_BASE_PATH') ? 'Verzeichnis: ' . ABS_BASE_PATH : '';

                if ($build === null) {
                    $buildTitle .= $buildDir !== '' ? "\n" . $buildDir : '';
                } else {
                    $stand      = $build->date(BuildInfo::FRAMEWORK);
                    $buildRight = $stand !== '' ? 'Stand ' . $stand : '';
                    $titleLines = [];
                    foreach ($build->sources() as $source) {
                        $titleLines[] = $source . ': ' . ($build->commit($source) ?? 'unbekannt')
                            . ($build->branch($source) !== null ? ' (' . $build->branch($source) . ')' : '')
                            . ($build->isDirty($source) ? ' — mit lokalen Aenderungen gebaut' : '');
                    }
                    if ($build->builtAt() !== null) {
                        $titleLines[] = 'vendor/ gebaut am ' . date('d.m.Y H:i', $build->builtAt());
                    }
                    if ($buildDir !== '') {
                        $titleLines[] = $buildDir;
                    }
                    $buildTitle = implode("\n", $titleLines);
                }
                ?>
                <div class="backend-service-panel__footer" title="<?= htmlspecialchars($buildTitle, ENT_QUOTES) ?>">
                    <span><?= htmlspecialchars($buildLeft, ENT_QUOTES) ?></span>
                    <?php if ($buildRight !== ''): ?><span><?= htmlspecialchars($buildRight, ENT_QUOTES) ?></span><?php endif; ?>
                </div>
            </div>
        </div>
    </div>

</header>
