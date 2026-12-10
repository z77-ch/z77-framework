<?php
namespace Z77\Module\Backend\Ui\Controllers\System;

use Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Core\Services\AssetCleaner,
    Z77\Core\DI,
    Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Attributes\Fetch,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Attributes\Page,
    Z77\Shared\Listing\CardList,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\Column,
    Z77\Shared\ValueObjects\UserPreferences;

class SystemController extends BackendAbstractController
{
    #[Fetch, HttpMethod('POST')]
    protected function clearCacheAction(): FetchResponse
    {
        DI::getCacheManager()->clearAllApcu();
        DI::getCacheManager()->page()->clearAll();
        // Compiled PHP caches (Doctrine metadata under var/cache/doctrine/):
        // deleted AND invalidated in OPcache per file, or the include()d copy
        // outlives the file (ADR-039 decision 11). A no-op without the package.
        $generatedCount = count(DI::getCacheManager()->generatedPhp()->clearAll());
        $assetCount     = (new AssetCleaner())->clearAll();

        $this->messageService->pushFlash(
            'success',
            "Cache geleert (APCu + PageCache + {$generatedCount} generierte PHP-Dateien + {$assetCount} versionierte Assets)"
        );
        return $this->fetch()->setStatus('success');
    }

    #[Fetch, HttpMethod('POST')]
    protected function savePreferencesAction(): FetchResponse
    {
        $body = DI::getRequest()->getJsonBody();

        // Start from the stored preferences — this panel owns only the
        // appearance fields and must not drop others (e.g. partial_labels).
        $service = DI::getCurrentUserService();
        $prefs   = $service->getPreferences();
        $prefs->setPalette($body['palette'] ?? UserPreferences::DEFAULT_PALETTE);
        $prefs->setDarkMode((bool) ($body['darkMode'] ?? false));
        $prefs->setFontScale((float) ($body['fontScale'] ?? 1.0));

        $service->savePreferences($prefs);

        return $this->fetch()->setStatus('success');
    }

    /**
     * «Übernehmen» / «Standard wiederherstellen» of the column chooser «Spalten» of a standard list
     * (`partials/listColumns`, listing.md, table rule 7). A plain page-mode form POST — no
     * JavaScript (Rule 7); CSRF by #[Csrf]; EDITOR like save-preferences (backendConfig): every
     * backend user chooses his own columns. It does not know the list's definition and need not:
     * it stores inert strings of a checked shape, the definition judges them on read
     * (`ListDefinition::withHidden()`). Fields: `list`, `offered[]` (every choosable id of the
     * rendered view), `optional[]` (the offered ids of columns off by default — stored as SHOWN when
     * ticked, never as hidden), `show[]` (the ticked ones), `sorted` (the id of the column the list
     * is sorted by), `return`, or `reset`. Answer: 303 to `return` (a local path below /backend/),
     * whose search / sort of a column hidden now is dropped (ColumnChoice::returnPath()).
     */
    #[Page, HttpMethod('POST'), Csrf]
    protected function saveListColumnsAction(): RedirectResponse
    {
        $request = DI::getRequest();
        $listId  = $request->getPostParameter('list');
        $ids     = static fn(mixed $v): array => array_values(array_filter(is_array($v) ? $v : [], static fn($id) => is_string($id) && preg_match(Column::ID, $id) === 1));
        $offered = $ids($request->getPostParameter('offered'));
        $show    = $ids($request->getPostParameter('show'));
        $optional = $ids($request->getPostParameter('optional'));
        $sorted  = $request->getPostParameter('sorted');
        $service = DI::getCurrentUserService();
        $prefs   = $service->getPreferences();
        $hidden  = [];
        try {
            if (!is_string($listId)) {
                throw new \InvalidArgumentException('No list named');
            }
            if ($request->getPostParameter('reset') !== null) {
                $prefs->setHiddenListColumns($listId, null);
            } else {
                $stored      = $prefs->hiddenListColumns($listId);
                $storedShown = $prefs->shownListColumns($listId);
                $merged      = ColumnChoice::merge($stored, $offered, $show, $optional);
                $shown       = ColumnChoice::mergeShown($storedShown, $offered, $show, $optional);
                $prefs->setHiddenListColumns($listId, $merged, $shown);
                // Hidden by THIS save: newly hidden, or an optional column no longer shown.
                $hidden = array_values(array_unique([...array_diff($merged, $stored ?? []), ...array_diff($storedShown, $shown)]));
            }
            $service->savePreferences($prefs);
        } catch (\InvalidArgumentException) {
            // A hand-made POST or a cap reached — nothing is stored; the list shows as before.
            $this->messageService->pushFlash('error', 'Spaltenauswahl nicht gespeichert');
            $hidden = [];
        }

        return $this->redirect(ColumnChoice::returnPath($request->getPostParameter('return'), $hidden, is_string($sorted) ? $sorted : null), 303);
    }

    /**
     * The fold toggle of a card in a card list (`Z77\Shared\Listing\CardList`, owner 2026-12-10,
     * board «Inhalte-Karten» K11): stores per user whether card `card` of list `list` (both in the
     * query) is folded — the toggle is a checkbox with `data-fetch-toggle` (checked = open), so the
     * body is `{value}`. EDITOR like save-list-columns (backendConfig): every backend user folds his
     * own cards. It stores inert strings of a checked shape; the list renders what it knows. CSRF:
     * the global fetch check. Answers without a command — the card is folded by CSS already.
     */
    #[Fetch, HttpMethod('POST'), Csrf]
    protected function foldCardAction(): FetchResponse
    {
        $request = DI::getRequest();
        $listId  = $request->getGetParameter('list');
        $card    = $request->getGetParameter('card');
        $body    = $request->getJsonBody();
        $service = DI::getCurrentUserService();
        $prefs   = $service->getPreferences();
        try {
            if (!is_string($listId) || !is_string($card)) {
                throw new \InvalidArgumentException('No list or card named');
            }
            $prefs->setCardFolded($listId, $card, !(bool) ($body['value'] ?? true));
            $service->savePreferences($prefs);
        } catch (\InvalidArgumentException) {
            return $this->fetchError('Einklappen nicht gespeichert');
        }

        return $this->fetch()->setStatus('success');
    }

    #[Fetch, HttpMethod('POST')]
    protected function toggleDebugAction(): FetchResponse
    {
        // Release-local (ADR-035): toggling debug on the staging door must not put
        // production into debug mode. ABS_STATE_PATH is per release, `data/` is not.
        $flag     = ABS_STATE_PATH . '/debug.flag';
        $newState = !file_exists($flag);

        if ($newState) {
            $this->createFlag($flag);
        } else {
            $this->removeFlag($flag);
        }

        DI::getCacheManager()->clearAllApcu();
        DI::getCacheManager()->page()->clearAll();
        // The next request builds Doctrine's metadata for the new mode (files
        // in production, memory in DEBUG) — the old files must not survive in
        // OPcache either (ADR-039 decision 11).
        DI::getCacheManager()->generatedPhp()->clearAll();

        $this->messageService->pushFlash('success', $newState ? 'Entwickler-Modus aktiviert' : 'Entwickler-Modus deaktiviert');

        if (!$newState) {
            $missing = $this->findMissingMinJs();
            if ($missing) {
                $this->messageService->pushFlash(
                    'error',
                    'Fehlende minifizierte JS-Dateien: ' . implode(', ', $missing)
                    . ' — die Seite nutzt den unminifizierten Fallback. Build ausführen.'
                );
            }
        }

        return $this->fetch()
            ->setStatus('success')
            ->setData(['devMode' => $newState]);
    }

    /**
     * Checks every JS asset registered in the module-level layoutConfigs for a
     * missing .min.js variant. Warns the admin at the moment debug is switched
     * off — the moment the .min files become the served sources. Controller-level
     * addJs() registrations are not scanned; those are covered at request time by
     * the JavascriptManager fallback (unminified source + error log).
     *
     * @return string[] e.g. ['shell.min.js (Z77\Module\Backend)']
     */
    private function findMissingMinJs(): array
    {
        $missing = [];

        foreach (array_keys(DI::getFileFinder()->getAllNamespaces()) as $nameSpace) {
            $layoutConfig = DI::getConfigManager()->getArrayConfig(
                configName: 'Ui/Config/layoutConfig',
                nameSpace: $nameSpace,
                throwError: false
            );

            foreach ($layoutConfig->get('javascripts', []) as $javascript) {
                $name = $javascript['name'] ?? null;
                if ($name === null) {
                    continue;
                }
                $jsNameSpace = $javascript['nameSpace'] ?? $nameSpace;

                $found = DI::getFileFinder()->getFirstAssetMatch(
                    fileName: "js/{$name}.min.js",
                    nameSpace: $jsNameSpace,
                    throwError: false,
                    cachePersist: false
                );
                if ($found === null) {
                    $missing["{$jsNameSpace}|{$name}"] = "{$name}.min.js ({$jsNameSpace})";
                }
            }
        }

        return array_values($missing);
    }

    #[Fetch, HttpMethod('POST')]
    protected function toggleNoindexAction(): FetchResponse
    {
        // Release-local (ADR-035) — the staging door is the one that needs noindex,
        // and it must be able to carry it without taking production out of the index.
        $flag     = ABS_STATE_PATH . '/noindex.flag';
        $newState = !file_exists($flag);

        if ($newState) {
            $this->createFlag($flag);
        } else {
            $this->removeFlag($flag);
        }

        // Cached frontend pages bake the robots meta in — drop them so the new state serves.
        DI::getCacheManager()->clearAllApcu();
        DI::getCacheManager()->page()->clearAll();

        $this->messageService->pushFlash('success', $newState ? 'Website für Suchmaschinen gesperrt (noindex)' : 'Website für Suchmaschinen freigegeben');
        return $this->fetch()
            ->setStatus('success')
            ->setData(['noindex' => $newState]);
    }

    /**
     * Creates a state flag, parent directory included — loud on failure: a
     * swallowed mkdir/touch would flash "activated" while nothing on disk
     * changed.
     */
    private function createFlag(string $flag): void
    {
        $dir = dirname($flag);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Failed to create state directory: {$dir}");
        }
        if (!touch($flag)) {
            throw new \RuntimeException("Failed to create flag: {$flag}");
        }
    }

    private function removeFlag(string $flag): void
    {
        if (!unlink($flag)) {
            throw new \RuntimeException("Failed to remove flag: {$flag}");
        }
    }
}
