<!DOCTYPE html>
<?php
/** Shell skeleton. Selected via layoutConfig `documentTpl`.
 *  Grid: topbar (spanning) + column 1 (orientation/subnav) | column 2 (main).
 *
 *  Column 3 was REMOVED 2026-08-08. It had never been in use: `data-col3` was hard-coded to
 *  "off", no `*.hc3.tpl.php` ever existed, and its mobile right-drawer had no trigger
 *  anywhere in the repo. Everything inside the content area — including a detail pane — is
 *  owned by the workspace (`.z77-split`) from now on, so there is exactly one way to put
 *  detail beside a list instead of two.
 *
 *  Column 1 stays drag-resizable, now through the SHARED `z77-split` handle contract
 *  (kernel/shared `split.js`) instead of shell.js's own hard-wired block. `data-z77-split-dir`
 *  is explicit here because the resizer is a grid overlay, not a flex sibling of the column.
 *  On mobile column 1 becomes a sandwich drawer (still shell.js).
 *
 *  The legacy `html-default-skeleton.tpl.php` is kept intact for one-line revert. */
/** @var string $bePalette */
/** @var string $beTheme */
/** @var float  $beFontScale */
?>
<html lang="de" class="be" data-be-palette="<?= e($bePalette) ?>" data-be-theme="<?= e($beTheme) ?>" style="--be-font-scale: <?= e($beFontScale) ?>">
<head>
    <?= $head ?? '' ?>
    <?= $css ?? '' ?>
    <?php if (!empty($kibotAssistant)): /* KI-Assistent (ADR-055): z77/kibot's panel, published to public/assets/kibot */ ?>
    <link rel="stylesheet" href="<?= e($kibotAssistant['style'] ?? '/assets/kibot/css/bot.css') ?>">
    <?php endif; ?>
    <?= $jsHead ?? '' ?>
</head>
<body class="backend">
    <?= $iconSprite ?? '' ?>
    <?= $systemBanner ?? '' ?>
    <?= $noindexBanner ?? '' ?>
    <?php $hasTabs = trim((string)($tabs ?? '')) !== ''; ?>
    <?php /* On a phone area switcher and column 1 (with its top selection) are ONE drawer
             (ADR-033 rev. 2026-09-28 / 2026-10-08): they slide in together from the menu icon —
             _shell.scss, mobile block. The action cell is NOT in the drawer: its button becomes
             a square icon at the right end of the band (pure CSS, the same element). */ ?>
    <div class="be-shell<?= !empty($shellBare) ? ' be-shell--bare' : '' ?>" data-shell data-z77-split-root>
        <?= $shellTopbar ?? '' ?>
        <?php /* Header-Band mit den Slots hc1 (über Spalte 1) + hc2 (über Spalte 2):
                 Controller/Action-Partials (Body-Sektionen `hc1`/`hc2`).

                 Das Band ist eine EIGENE Gitterzeile über beide Spalten, nicht je ein Kind seiner
                 Spalte. Es gehört zur Shell, nicht zum Bildschirm — und deshalb rendert es IMMER,
                 auch wenn beide Slots leer sind. (Vorher hing es an `$hasHead`: die vier
                 Bildschirme ohne Slots begannen 46px höher als alle anderen, ein Sprung beim
                 Wechseln.)

                 Warum eine eigene Zeile und nicht in den Spalten: hc1 trägt auf allen sieben
                 Bildschirmen, die ihn nutzen, die PRIMÄRE Aktion. Als Kind von Spalte 1 verschwand
                 die unter 767px mit der Spalte im Navigations-Drawer — hinter dem Burger, wo
                 niemand «Neu anlegen» sucht. Per CSS war das nicht zu retten: die Spalte trägt dort
                 ein `transform`, und ein transformierter Vorfahre ist auch für `position: fixed`
                 der Bezugsrahmen.

                 hc1 = the action cell: the MOST FREQUENT action of the selected navigation entry,
                 one inset button (ADR-033 rev. 2026-10-08). The band is as high as the top bar.

                 «Hilfe» of a LIST (HELP-003, owner 2026-10-20): when the controller attached its
                 help with `toolbar: true`, the trigger closes the toolbar at its right end — for
                 every list, whatever its toolbar template holds (or none) — and the top bar
                 shows none (`partials/shell/topbar`): one help button per page. */ ?>
        <div class="be-shell-band">
            <div class="be-shell-band__slot be-shell-band__slot--1" data-shell-slot="hc1"><?= $hc1 ?? '' ?></div>
            <div class="be-shell-band__slot be-shell-band__slot--2" data-shell-slot="hc2"><?= $hc2 ?? '' ?><?= !empty($helpBlock) && !empty($helpInToolbar) ? $this->partial('partials/helpTrigger', ['assistant' => $kibotAssistant ?? null], 'Z77\Shared') : '' ?></div>
        </div>
        <?php /* Reiter-Zeile (Slot `tabs`, B10 v1.17.0): WELCHE Ansicht eines Gegenstands man
                 sieht — eine Ebene ueber hc2, das die Werkzeuge der gewaehlten Ansicht traegt.

                 ⚠️ Anders als Band und Krumen-Zeile rendert diese Zeile NICHT immer. Sie gehoert
                 zum Bildschirm, nicht zur Schale: ein Bildschirm ohne Reiter soll keinen Rahmen
                 fuer eine Zeile bezahlen, die er nicht braucht. Ohne Zelle faellt die `auto`-Spur
                 auf null zusammen; leer gerendert zoege ihr `border-bottom` einen Strich unter
                 jeden Backend-Bildschirm. Alle anderen Zellen nennen ihre Gitterzeile selbst,
                 darum verschiebt das nichts.

                 Tab row and crumb line are WORK-SIDE rows (column 2 only, SHELL-RAIL-TOP-001,
                 owner 2026-11-21): the rail starts directly under the action cell, so their
                 former island cells over the rail are gone. */ ?>
        <?php /* trim(): eine Reiter-Vorlage, die sich selbst abschaltet, liefert Leerraum —
                 und Leerraum ist nicht empty(). Ungetrimmt entstuende eine leere Zeile mit Rahmen. */ ?>
        <?php if ($hasTabs): ?>
        <div class="be-shell-tabs">
            <div class="be-shell-tabs__slot be-shell-tabs__slot--2"><?= $tabs ?></div>
        </div>
        <?php endif; ?>
        <?php /* Crumb line (hc3, ADR-033): position and state, its own slim row —
                 renders ALWAYS for the same reason the band does (no height jump
                 between screens). A screen without an own hc3 template gets the
                 navigation-derived default. Its height is ONE token (`--shell-crumb`) and nothing in it
                 may grow it: the help trigger moved to the top bar (ADR-048 addendum,
                 owner 2026-10-08), so a page with help looks like one without. */ ?>
        <div class="be-shell-crumb">
            <div class="be-shell-crumb__slot be-shell-crumb__slot--2"><?= $hc3 ?? $this->partial('partials/shell/crumb', [
                'backendMenu' => $backendMenu ?? null,
            ]) ?></div>
        </div>
        <?php /* Rail-top selection (section `railSelect`, template `{action}.select`, ADR-033
                 rev. 2026-10-08): a choice that holds for the whole area (the fiscal year)
                 stands above the menu entries it applies to. Only when there is one — an
                 empty wrapper would draw a stray border at the top of every rail. trim() for
                 the same reason as the tab row: a template that switches itself off yields
                 whitespace. Inside column 1, so on a phone it rides along in the drawer. */ ?>
        <?php $railSelect = trim((string)($railSelect ?? '')); ?>
        <div class="be-shell-col be-shell-col--1" data-shell-col="l">
            <?php if (($crumbRoot ?? '') !== ''): /* «Dashboard», the way back (owner 2026-10-22) — the FIRST row of the rail, above selection and menu (SHELL-RAIL-TOP-001, owner 2026-11-21); '' on the dashboard itself */ ?>
            <a class="be-shell-home" href="<?= e($crumbRoot) ?>">Dashboard</a>
            <?php endif; ?>
            <?php if ($railSelect !== ''): ?>
            <div class="be-shell-select"><?= $railSelect ?></div>
            <?php endif; ?>
            <?= $subnav ?? '' ?>
        </div>
        <div class="be-shell-col be-shell-col--2">
            <?= $main ?? '' ?>
        </div>
        <div class="be-shell__resizer z77-split__handle" title="Breite ziehen"
             data-z77-split="--shell-c1" data-z77-split-min="190" data-z77-split-max="460"
             data-z77-split-dir="1"></div>
        <div class="be-shell__backdrop" data-shell-backdrop></div>
    </div>
    <?= is_string($flash ?? null) ? $flash : '' ?>
    <?= is_string($messages ?? null) ? $messages : '' ?>
    <dialog id="z77-popup" class="be-modal" data-z77-popup>
        <div class="be-modal__inner">
            <?php /* «?» left of ⤢ (ui-patterns U2, owner 2026-12-07): opens the help ABOVE the dialog, at the
                     section of the field focused last — the shell trigger's ringed «?». `hidden` until
                     core.js finds a help that applies to the dialog's fields (none on a plain question);
                     always the classic help, also with the KI-Assistent configured (no `data-kibot-open`). */ ?>
            <button type="button" class="be-modal__help" data-help-open data-popup-help hidden aria-label="Hilfe (F1)" title="Hilfe (F1)"><span aria-hidden="true">?</span></button>
            <button type="button" class="be-modal__fullscreen" data-popup-fullscreen aria-label="Vollbild umschalten" title="Vollbild">
                <svg class="be-icon be-modal__fs-icon be-modal__fs-icon--expand" width="15" height="15" aria-hidden="true"><use href="#icon-maximize"/></svg>
                <svg class="be-icon be-modal__fs-icon be-modal__fs-icon--compress" width="15" height="15" aria-hidden="true"><use href="#icon-minimize"/></svg>
            </button>
            <?php /* × like a window's title bar (owner 2026-10-22): a dialog closes on × or Esc at once,
                     without a question — only a WINDOW with entered data asks (core.js «windows»). */ ?>
            <button type="button" class="be-modal__close" data-popup-close aria-label="Schliessen" title="Schliessen">
                <svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#icon-x"/></svg>
            </button>
            <div class="z77-popup__body" data-z77-popup-body></div>
        </div>
    </dialog>
    <?= $jsFooter ?? '' ?>
    <?php if (!empty($kibotAssistant)): /* set by BackendAbstractController only when configured with a key (ADR-055) */ ?>
    <script src="<?= e($kibotAssistant['script'] ?? '/assets/kibot/js/bot.js') ?>" data-mode="panel" data-config="<?= e($kibotAssistant['config']) ?>" data-endpoint="<?= e($kibotAssistant['endpoint']) ?>" defer></script>
    <?php endif; ?>
</body>
</html>
