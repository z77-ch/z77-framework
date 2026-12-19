<?php
namespace Z77\Module\Backend\Ui\Controllers\Service;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\FileResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Module\Backend\Ui\Controllers\BackendAbstractController
;

/**
 * Service › Protokolle › Logs: the files in `logs/`, to download (owner 2026-12-15). Nothing is shown, changed or
 * deleted here; what a log means is for its own screen or the person who opens the file.
 *
 * SUPER_USER on every action (`backendConfig`): the files hold personal data, and an error trace can
 * hold anything. A file is served only when it stands in the list this class builds itself, so the
 * `file` parameter never becomes a path. `logs/stats` is left out: its raw lines are promised to
 * live seven days (stats.md), a downloaded copy would not.
 *
 * URL: /backend/service/log-file/{list,download}.
 */
class LogFileController extends BackendAbstractController
{
    private const DIR = 'logs';

    /** Directories below `logs/` whose files are not offered. */
    private const HIDDEN_DIRS = ['stats'];

    /** Same reason and value as {@see BackupController::DOWNLOAD_LIMIT_BYTES}: the host cuts a larger answer. */
    private const DOWNLOAD_LIMIT_BYTES = 500 * 1024 * 1024;

    protected function listAction(): HtmlResponse
    {
        $this->help->attach('Service/LogFileController/list.help', self::NAMESPACE, [], 'Hilfe: Logs', toolbar: true);

        return $this->html(['files' => $this->files(), 'limit' => self::DOWNLOAD_LIMIT_BYTES]);
    }

    protected function downloadAction(): FileResponse|FetchResponse
    {
        $name = DI::getRequest()->getGetParameter('file');
        $file = is_string($name) ? ($this->files()[$name] ?? null) : null;
        if ($file === null) {
            return $this->fetchError('Datei nicht gefunden');
        }
        // The list shows no link above the limit; this guards a typed or bookmarked URL.
        if ($file['size'] > self::DOWNLOAD_LIMIT_BYTES) {
            return $this->fetchError('Datei grösser als 500 MB — bitte per SFTP holen');
        }

        // `kibot/x.log` → `kibot-x.log`: the directory stays readable in the download folder.
        return $this->file($file['path'], str_replace('/', '-', $name), 'text/plain');
    }

    /**
     * The log files in `logs/` and one level below, the last written first.
     *
     * @return array<string, array{path: string, size: int, changed: int}> name relative to `logs/` => file
     */
    private function files(): array
    {
        $base  = ABS_BASE_PATH . '/' . self::DIR;
        $files = [];
        foreach (array_merge(glob($base . '/*') ?: [], glob($base . '/*/*') ?: []) as $path) {
            $name = substr($path, strlen($base) + 1);
            if (in_array(dirname($name), self::HIDDEN_DIRS, true) || !preg_match('/\.(log|jsonl)(\.\d+)?$/', $name) || !is_file($path)) {
                continue;
            }
            $files[$name] = ['path' => $path, 'size' => (int) filesize($path), 'changed' => (int) filemtime($path)];
        }
        uasort($files, static fn(array $a, array $b): int => $b['changed'] <=> $a['changed']);

        return $files;
    }
}
