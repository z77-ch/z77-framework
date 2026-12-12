<?php
namespace Z77\Module\Backend\Ui\Controllers\Service;

use Z77\Core\DI,
    Z77\Core\Http\RequestMode,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\FileResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Services\TemplateRenderer,
    Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Shared\Attributes\Fetch,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Backup\BackupRunningException,
    Z77\Shared\Backup\BackupService,
    Z77\Shared\Backup\BackupType
;

/**
 * Backend surface for the installation backups (docs/topics/backup.md): one
 * list screen with the three type sections (data / db / full), a per-type
 * "run now" trigger, and download / delete per archive. All logic lives in
 * {@see BackupService} (kernel, HTTP-free — shared with the CLI entry);
 * this is thin glue. SUPER_USER only — archives contain the user store.
 *
 * URL: /backend/service/backup/{action}. Mutations are Fetch POSTs (globally
 * CSRF-gated); delete additionally carries a per-archive entity token.
 */
class BackupController extends BackendAbstractController
{
    private const CSRF_SCOPE = 'backup';

    /**
     * Largest archive the browser download serves (BACKUP-DOWNLOAD-LIMIT-001). The bytes go
     * through PHP ({@see FileResponse}, ADR-017), and LiteSpeed on cyon cuts a dynamic response
     * at «Max Dynamic Response Body Size» (500 MB) — it appends its notice to the body and the
     * download looks complete, but the zip has no central directory. Measured 2026-10-16 on
     * a client installation: a 1.0 GB archive arrived as 524.6 MB. A restore is manual anyway, so a larger
     * archive is fetched by SFTP; the hub says where.
     */
    private const DOWNLOAD_LIMIT_BYTES = 500 * 1024 * 1024;

    private function service(): BackupService
    {
        return BackupService::fromProjectRoot(ABS_BASE_PATH);
    }

    /** Normalizes the `?type=` / body type token; null for anything unknown. */
    private function typeParam(?string $raw): ?BackupType
    {
        return BackupType::fromName($raw);
    }

    protected function listAction(): HtmlResponse
    {
        $service = $this->service();
        $history = $service->history();

        $sections = [];
        foreach (BackupType::cases() as $type) {
            $sections[] = [
                'type'    => $type->value,
                'entries' => $history->scan($type),
            ];
        }

        // The list's help (HELP-003): «Hilfe» at the right end of the toolbar — a page request only.
        if (DI::getRequest()->getMode() !== RequestMode::Fetch) {
            $this->help->attach('Service/BackupController/list.help', self::NAMESPACE, [], 'Hilfe: Backup', toolbar: true);
        }
        return $this->html([
            'sections'     => $sections,
            'dbConfigured' => $service->isDatabaseConfigured(),
        ]);
    }

    /** Runs one backup synchronously (a full backup can take a while). */
    #[Fetch, HttpMethod('POST')]
    protected function runAction(): FetchResponse
    {
        $body = DI::getRequest()->getJsonBody();
        $type = $this->typeParam($body['type'] ?? null);
        if ($type === null) {
            return $this->fetchError('Unbekannter Backup-Typ');
        }

        $service = $this->service();
        if ($type === BackupType::Db && !$service->isDatabaseConfigured()) {
            return $this->fetchError('Keine Datenbank konfiguriert (config/client/database.inc.php)');
        }

        set_time_limit(0);

        try {
            $entry = $service->run($type, 'manual');
        } catch (BackupRunningException) {
            // BACKUP-LOCK-001: the cron, a job or another admin is writing this type right now.
            return $this->fetchError('Es läuft bereits ein Backup dieses Typs — bitte warten, bis es fertig ist, und dann erneut sichern');
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            // InvalidArgumentException: a connection value the mysql option file cannot carry
            // (BACKUP-MYSQL-OPTIONS-001) — refused before any client runs.
            return $this->fetchError('Backup fehlgeschlagen: ' . $e->getMessage());
        }

        // In place (ADR-047 addendum 2026-10-10): the type's section is re-rendered — the new
        // row appears, the count follows, and archives the retention pruned in the same run go.
        // core.js wires the new rows' ⋮ (FETCH-ROW-001).
        $this->messageService->pushFlash('success', 'Backup «' . $entry->getFileName() . '» erstellt');
        return $this->fetch()->setStatus('success')->addCommand('replace-html', [
            'target' => '[data-backup-section="' . $type->value . '"]',
            'html'   => $this->sectionHtml($type),
        ]);
    }

    /** One type section rendered as the list renders it (`_section.tpl.php`). */
    private function sectionHtml(BackupType $type): string
    {
        $service = $this->service();
        return (new TemplateRenderer(self::NAMESPACE))->partial('Service/BackupController/_section', [
            'type'         => $type->value,
            'entries'      => $service->history()->scan($type),
            'dbConfigured' => $service->isDatabaseConfigured(),
        ]);
    }

    protected function downloadAction(): FileResponse|FetchResponse
    {
        $request = DI::getRequest();
        $type    = $this->typeParam($request->getGetParameter('type'));
        $file    = (string)$request->getGetParameter('file');

        $path = $type === null ? null : $this->service()->history()->resolvePath($type, $file);
        if ($path === null) {
            return $this->fetchError('Backup nicht gefunden');
        }
        // The hub shows no link above the limit; this guards a typed or bookmarked URL.
        if (filesize($path) > self::DOWNLOAD_LIMIT_BYTES) {
            return $this->fetchError('Backup grösser als 500 MB — bitte per SFTP holen');
        }

        return $this->file($path, basename($path), 'application/zip');
    }

    /** Per-row action hub (the list row's ⋮): download + delete for one archive. */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $request = DI::getRequest();
        $type    = $this->typeParam($request->getGetParameter('type'));
        $file    = (string)$request->getGetParameter('file');

        $path = $type === null ? null : $this->service()->history()->resolvePath($type, $file);
        if ($path === null) {
            return $this->fetchError('Backup nicht gefunden');
        }

        $size = (int) filesize($path);
        $response = $this->html([
            'type'     => $type->value,
            'fileName' => $file,
            'size'     => $size,
            // realpath: in a release layout `backup/` is a symlink into shared/ — the SFTP
            // client needs the path that survives the next release, not the release's own.
            'sftpPath' => $size > self::DOWNLOAD_LIMIT_BYTES ? (realpath($path) ?: $path) : null,
        ]);
        $this->layoutManager->addPartials('actions', 'Service/BackupController', self::NAMESPACE);
        return $response;
    }

    protected function confirmDeleteAction(): HtmlResponse|FetchResponse
    {
        $request = DI::getRequest();
        $type    = $this->typeParam($request->getGetParameter('type'));
        $file    = (string)$request->getGetParameter('file');

        if ($type === null || $this->service()->history()->resolvePath($type, $file) === null) {
            return $this->fetchError('Backup nicht gefunden');
        }

        $response = $this->html([
            'type'       => $type->value,
            'fileName'   => $file,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken(self::CSRF_SCOPE, $file),
        ]);
        $this->layoutManager->addPartials('confirmDelete', 'Service/BackupController', self::NAMESPACE);
        return $response;
    }

    #[Fetch, HttpMethod('POST')]
    protected function removeAction(): FetchResponse
    {
        $body = DI::getRequest()->getJsonBody();
        $type = $this->typeParam($body['type'] ?? null);
        $file = trim((string)($body['file'] ?? ''));
        if ($type === null || $file === '') {
            return $this->fetchError('Backup nicht gefunden');
        }

        $csrf = trim($body['entity_csrf'] ?? '');
        if (!DI::getCsrfService()->validateEntityToken($csrf, self::CSRF_SCOPE, $file)) {
            return $this->fetchError('Invalid token');
        }

        try {
            $this->service()->delete($type, $file);
        } catch (\RuntimeException $e) {
            return $this->fetchError('Löschen fehlgeschlagen: ' . $e->getMessage());
        }

        // In place (ADR-047 addendum 2026-10-10): the row goes, the section's count follows; a
        // section the delete empties is re-rendered whole, so it shows its empty text as on a
        // page load. pushFlash() (in place) BEFORE fetch(): fetch() takes the flashes pushed so
        // far into the envelope.
        $remaining = count($this->service()->history()->scan($type));
        $this->messageService->pushFlash('success', 'Backup «' . $file . '» gelöscht');
        $response = $this->fetch()->setStatus('success')->addCommand('close-modal');
        if ($remaining === 0) {
            $response->addCommand('replace-html', [
                'target' => '[data-backup-section="' . $type->value . '"]',
                'html'   => $this->sectionHtml($type),
            ]);
        } else {
            $response->removeRow('backup', $type->value . '/' . $file)
                ->addCommand('update-text', [
                    'target' => '[data-backup-count="' . $type->value . '"]',
                    'text'   => (string) $remaining,
                ]);
        }

        return $response;
    }
}
