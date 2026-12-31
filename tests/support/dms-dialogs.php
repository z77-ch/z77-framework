<?php

/**
 * The DMS templates of the media picker and its two dialogs, rendered without an installation — for
 * `tests/core-js-windows-browser.mjs` section 18 and `tests/upload-run-browser.mjs` D, so the real scripts meet the markup they are written
 * for and not a copy of it. Reads one JSON object from stdin, writes the HTML:
 *
 *   {tpl: 'field', id, slot}                        partials/mediaField
 *   {tpl: 'pick', target, origin, drive, each}      _pickSlot, its grid a stand-in with the same hooks; `drive` = the tab «Aus dem Drive» with two tiles, `each` = the switch on
 *   {tpl: 'adjust', ids, pos, region, known, notice, take}  _adjust of the picture `ids[pos]`; the last three may be left out; `take` = not copied yet
 *   {tpl: 'video', uploads, doc, url, name}         _video; `doc` = a stored video that plays `url`
 *   {tpl: 'video-parts', uploads, name}             the three parts of _videoPart as a JSON list
 *   {tpl: 'bare', main, head, jsFooter}             module-backend's html-bare-skeleton around `main` (section 19)
 *
 * Only the view data is made up here; what the controllers put into it is proven by
 * `dms-media-picker.php`, `dms-image-adjust.php` and `dms-video-assign.php`.
 */

$repo = str_replace('\\', '/', dirname(__DIR__, 2));
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/TestTranslator.php';

use Z77\Core\Services\TemplateRenderer;
use Z77\Module\Dms\Entities\Document;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\Parsers;
use Z77\Shared\Upload\UploadPolicy;

define('ABS_BASE_PATH', __DIR__ . '/no-installation'); // the translator looks for a runtime layer there: none
\Z77\Tests\Support\TestTranslator::install([$repo . '/packages/kernel/shared', $repo . '/packages/module-dms']);

const DRIVE = '/backend/documents/drive';
const DMS   = 'Z77\\Module\\Dms';

/** The renderer with the two packages' own templates, without a FileFinder over an installation. */
$renderer = new class ($repo) extends TemplateRenderer {
    public function __construct(private string $repo)
    {
        parent::__construct(DMS);
    }

    public function partial(string $path, array $context = [], ?string $nameSpace = null): string
    {
        if ($path === 'Documents/DriveController/_pickGrid') {
            return '<div class="dms-pick__list" data-fetch-region="' . e($context['region']) . '" data-fetch-region-src="/dms/grid?region=' . e($context['region']) . '" data-dms-pick-grid><p>Einträge</p></div>';
        }

        $package = match ($nameSpace) {
            'Z77\\Shared' => 'kernel/shared', 'Z77\\Module\\Backend' => 'module-backend', default => 'module-dms',
        };

        return $this->render($this->repo . '/packages/' . $package . '/res/view/templates/' . $path . '.tpl.php', $context);
    }
};

$in     = (array) json_decode((string) stream_get_contents(STDIN), true);
$region = ($in['region'] ?? '') !== '' ? (string) $in['region'] : null; // null = the Drive's own dialog
$chunks = static fn (string $target, bool $inWindow): array => [
    'base' => DRIVE, 'chunkBytes' => 1048576, 'max' => 104857600, 'prefix' => 'pick-', 'only' => '.mp4', 'always' => true, 'finish' => 'chunk-stage',
    'query' => 'target=' . $target . '&slot=21' . ($inWindow ? '&in_window=1' : ''),
];

if ($in['tpl'] === 'bare') {
    echo $renderer->partial('html-bare-skeleton', ['bePalette' => 'p', 'beTheme' => 'light', 'beFontScale' => 1.0,
        'main' => $in['main'], 'head' => $in['head'], 'jsFooter' => $in['jsFooter']], 'Z77\\Module\\Backend');
} elseif ($in['tpl'] === 'field') {
    echo $renderer->partial('partials/mediaField', ['id' => $in['id'], 'name' => $in['id'], 'value' => null, 'label' => 'Bild ' . $in['id'], 'slot' => $in['slot']]);
} elseif ($in['tpl'] === 'pick') {
    $target = (string) $in['target'];
    $keep   = ['target' => $target, 'slot' => '21', '_origin' => (string) $in['origin']];
    $find   = (new ListDefinition('dms-pick-source', [Column::search('f_name', 'Dateiname', '1fr', 'newest', Parsers::text())], 'newest', 200))->read([]);
    echo $renderer->partial('Documents/DriveController/_pickSlot', [
        'target' => $target, 'keep' => $keep, 'pickUrl' => DRIVE . '/pick', 'rootDomId' => 'dms-pick-' . $target, 'region' => 'dms-pick-' . $target . '-list',
        'formId' => 'dms-pick-' . $target . '-form', 'window' => true, 'title' => 'Bild auswählen', 'refusal' => null, 'drive' => !empty($in['drive']), 'adjustEach' => !empty($in['each']), 'sourceTab' => true, 'uploadNote' => null,
        'folder' => ['id' => 21, 'name' => 'Kachel', 'up' => [], 'mode' => 'public'], 'imageLine' => ['Kachel · 1100 × 1600 · JPG'], 'videoLine' => ['Kachel Video'], 'videoNote' => null,
        'uploadPolicy' => new UploadPolicy(endpoint: DRIVE . '/pick-upload', field: 'files', multiple: true), 'videoTransport' => $chunks($target, false),
        'grid' => ['region' => 'dms-pick-' . $target . '-list'], 'csrfToken' => 'x',
        'sources' => empty($in['drive']) ? null : [
            'items'  => array_map(static fn (int $id): array => ['id' => $id, 'name' => 'quelle-' . $id . '.jpg', 'ext' => 'JPG', 'thumbUrl' => null, 'largeUrl' => null, 'dims' => '2200 × 3200', 'path' => 'Fotos', 'protected' => false], [11, 12]),
            'nodes'  => [], 'in' => null, 'list' => $find, 'paging' => $find->paging(2), 'domId' => 'dms-pick-' . $target, 'formId' => 'dms-pick-' . $target . '-copy',
            'pickUrl' => DRIVE . '/pick', 'keep' => $keep + ['view' => 'drive'],
        ],
    ]);
} elseif ($in['tpl'] === 'adjust') {
    $ids = array_map(intval(...), $in['ids']);
    $pos = (int) $in['pos'];
    $doc = new Document(['displayName' => 'Bild ' . $ids[$pos], 'width' => 2200, 'height' => 3200, 'sizeBytes' => 900000]);
    (new ReflectionProperty(Document::class, 'id'))->setValue($doc, $ids[$pos]); // the persistence layer's to set
    $url = DRIVE . '/adjust?ids=' . implode(',', $ids) . ($region !== null ? '&region=' . $region : '') . '&pos=';
    echo $renderer->partial('Documents/DriveController/_adjust', ['adjust' => [
        'doc' => $doc, 'type' => null, 'aspect' => 1100 / 1600, 'target' => ['w' => 1100, 'h' => 1600], 'inShape' => true, 'transparent' => false,
        'crop' => ['x' => 0, 'y' => 0, 'w' => 2200, 'h' => 3200], 'choice' => ['format' => null, 'quality' => null, 'sharpen' => null],
        'defaults' => ['format' => 'jpg', 'quality' => ['jpg' => 60, 'webp' => 75], 'sharpen' => 'medium'], 'formats' => ['jpg', 'webp', 'png'], 'qualities' => [60, 75, 90],
        'seenAt' => 's', 'typeLabel' => 'Kachel', 'counter' => count($ids) > 1 ? ($pos + 1) . ' von ' . count($ids) : '', 'file' => 'Bild ' . $ids[$pos], 'idsCsv' => implode(',', $ids),
        'nextUrl' => $pos + 1 < count($ids) ? $url . ($pos + 1) : null, 'typeOptions' => [], 'typeChosen' => false, 'typeUrl' => $url . $pos . '&type=', 'region' => $region, 'known' => (string) ($in['known'] ?? ''), 'notice' => $in['notice'] ?? null,
        'stageUrl' => '/dms/pic.svg', 'applyUrl' => DRIVE . '/adjust-apply' . (!empty($in['take']) ? '?take=1' : ''), 'previewUrl' => DRIVE . '/adjust-preview', 'discardUrl' => DRIVE . '/adjust-discard', 'entityCsrf' => 'x',
    ]]);
} else {
    $target  = (string) ($in['target'] ?? 'tile');
    $uploads = $in['uploads'];
    $stored  = isset($in['doc']);
    $keys    = $stored ? ['stored:klein'] : $uploads;
    $q       = '?target=' . $target . '&slot=21' . ($stored ? '&value=' . (int) $in['doc'] : '');
    $rows    = [];
    foreach (['klein' => [550, 800], 'gross' => [1100, 1600]] as $size => [$w, $h]) {
        $key    = array_shift($keys);
        $rows[] = [
            'name' => $size, 'label' => ucfirst($size), 'w' => $w, 'h' => $h, 'key' => $key, 'options' => $key !== null ? [$key => $key] : [], 'required' => false, 'passes' => true,
            'facts' => '', 'hints' => [], 'missing' => $key === null ? 'Grösse ' . ucfirst($size) . ' fehlt.' : null, 'fileW' => $w, 'fileH' => $h, 'duration' => 1.0,
            'url' => $stored && $key !== null ? (string) $in['url'] : null, 'poster' => null,
        ];
    }
    $vm = [
        'stored' => $stored, 'name' => (string) ($in['name'] ?? 'film'), 'type' => 'tile-video', 'typeLabel' => 'Kachel Video', 'typeLine' => 'Kachel Video', 'types' => [['name' => 'tile-video', 'line' => 'Kachel Video']],
        'rows' => $rows, 'missing' => array_values(array_filter(array_column($rows, 'missing'))), 'misfits' => [], 'seenAt' => 's', 'posterAt' => $stored ? 0.0 : null,
        'docId' => $stored ? (int) $in['doc'] : null, 'folderId' => 21, 'region' => null, 'entityCsrf' => 'x', 'frameMax' => 8388608, 'uploads' => $uploads, 'transport' => $chunks($target, true),
        'urls' => ['window' => DRIVE . '/pick-video' . $q, 'frame' => DRIVE . '/pick-video-frame' . $q, 'apply' => DRIVE . '/pick-video-apply' . $q, 'discard' => DRIVE . '/pick-video-discard' . $q],
        'uploadPolicy' => new UploadPolicy(endpoint: DRIVE . '/pick-upload', field: 'files[]', multiple: true, accept: ['.mp4'], label: 'Dateien hierher ziehen'),
    ];
    if ($in['tpl'] === 'video') {
        echo $renderer->partial('Documents/DriveController/_video', ['video' => $vm]);
    } else {
        echo json_encode(array_map(static fn (string $part): array => ['action' => 'replace-html', 'target' => '#dms-video-' . $part,
            'html' => $renderer->partial('Documents/DriveController/_videoPart', ['part' => $part, 'video' => $vm])], ['head', 'sizes', 'misfits']));
    }
}
