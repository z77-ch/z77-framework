<?php
/**
 * Service › Protokolle › Logs — the files in `logs/`, to download. A short fixed list (listing.md), no standard
 * list: a directory scan of a few dozen files, the last written first. One action per row, so its
 * icon stands in the leading cell (backend-screen.md §4).
 *
 * @var array<string, array{path: string, size: int, changed: int}> $files name => file
 * @var int $limit largest file the browser download serves
 */
use Z77\Shared\Upload\UploadPolicy;

// What a file is, by its name; a project's own file has no words here.
$about = static function (string $name): string {
    foreach ([
        'php-error'        => 'Technische Fehler',
        'access-refused-'  => 'Abgewiesene Anmeldungen',
        'access-'          => 'Anmeldungen',
        'member-'          => 'Mitgliederkonten',
        'form-'            => 'Öffentliche Formulare',
        'api.log'          => 'API-Aufrufe',
        'kibot/kibot-chat' => 'KI-Assistent, Gespräche',
        'kibot/kibot-api'  => 'KI-Assistent, Fehler',
        'kibot/creditor-ai' => 'KI-Erkennung der Rechnungen',
    ] as $start => $words) {
        if (str_starts_with($name, $start)) {
            return $words;
        }
    }
    return '';
};
?>
<div class="be-list">
    <div class="be-list__section">
        <div class="be-list__section-header">
            <h2 class="be-list__section-title">Logs</h2>
            <span class="be-list__section-badge" title="Dateien"><?= count($files) ?></span>
        </div>
        <?php if ($files === []): ?>
        <p class="be-list__empty">Noch keine Logdateien.</p>
        <?php else: ?>
        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop"
                 style="--be-list-cols:    2rem minmax(12rem, 1fr) minmax(10rem, 1fr) 9rem 6rem;
                        --be-list-cols-sm: 2rem minmax(10rem, 1fr) 9rem 6rem;
                        --be-list-cols-xs: 2rem minmax(6rem, 1fr) 9rem">
                <div class="be-list__head">
                    <span class="be-list__col" aria-label="Herunterladen"></span>
                    <span class="be-list__col">Datei</span>
                    <span class="be-list__col" data-priority="3">Inhalt</span>
                    <span class="be-list__col">Geändert</span>
                    <span class="be-list__col be-list__col--num" data-priority="2">Grösse</span>
                </div>
                <?php foreach ($files as $name => $file): ?>
                <div class="be-list__item">
                    <div class="be-list__row">
                        <?php if ($file['size'] <= $limit): ?>
                        <span class="be-list__cell"><a class="be-icon-btn" href="/backend/service/log-file/download?file=<?= e(rawurlencode($name)) ?>" data-no-pending title="Herunterladen" aria-label="<?= e($name) ?> herunterladen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-download"/></svg></a></span>
                        <?php else: ?>
                        <span class="be-list__cell be-list__cell--muted" title="Grösser als 500 MB — bitte per SFTP holen">—</span>
                        <?php endif; ?>
                        <span class="be-list__cell be-list__cell--mono" title="<?= e($name) ?>"><?= e($name) ?></span>
                        <span class="be-list__cell be-list__cell--muted" data-priority="3"><?= e($about($name)) ?></span>
                        <span class="be-list__cell be-list__cell--muted"><?= e(date('d.m.Y H:i', $file['changed'])) ?></span>
                        <span class="be-list__cell be-list__cell--muted be-list__cell--num" data-priority="2"><?= e(UploadPolicy::formatBytes($file['size'])) ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
