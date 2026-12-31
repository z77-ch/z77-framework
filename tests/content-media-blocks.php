<?php

/**
 * DMS image blocks harness (CLI, offline, no DI) — media-picker bauplan P2.
 *
 * What is load-bearing here:
 *
 *   (A) the `document` field kind checks only the SHAPE: a positive integer id (int or its
 *       plain digit string — the block editor posts strings), empty only when not required;
 *       `0`, a sign, a fraction, letters, blanks around, an array are refused; a scalar list
 *       of documents too. `shared` knows nothing of the DMS;
 *   (B) the schema of `media-image` / `media-gallery`: the fields render() reads, alt
 *       required, the document field of kind `document`; both registered in dmsConfig;
 *   (C) a publicly delivered image renders with srcset over its variants of the same
 *       proportions (the s/m/l/xl ladder, a crop never), sizes, width/height of the src,
 *       lazy; the URLs come from publicUrl() (version token);
 *   (D) nothing renders for what /media would not hand out: no id, unknown, deleted, not an
 *       image, protected (folder or own mode), inactive (document or folder chain);
 *   (E) author text is escaped (alt, caption), a link is scheme-gated;
 *   (F) a preserved original (thumbnail only) joins the srcset; an image without measured
 *       size renders its original alone; the original's token is the clean-copy token
 *       (publicOriginalToken), a variant's stays its own checksum prefix; an SVG has no clean
 *       copy, renders its original alone and keeps the checksum prefix (owner 2026-12-26);
 *   (G) the gallery skips a bad item and renders '' when none is left;
 *   (H) an image-type document (its profile names a `format`, image-tool-bauplan §11 / §13
 *       stage 4): the srcset is exactly the type's sizes — cropped to the slot's aspect, in the
 *       output format — without the Drive previews `s`/`m` and without the original; two sizes
 *       capped to one width give one candidate; a missing size («Fassungen fehlen») renders
 *       NOTHING (never the original); not eligible (GIF, «Original ausliefern»), a legacy profile
 *       or a stale profile name → the legacy rule unchanged;
 *   (I) `MediaSrcset::of()` behind the `mediaSrcset()` helper: the same candidates as the
 *       block, src = the largest, width/height of it, alt/caption in the request language,
 *       null for what /media would not hand out and for «Fassungen fehlen»; an SVG → its
 *       original with srcset ''; the helper only delegates.
 *
 * Run: php tests/content-media-blocks.php
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "content-media-blocks: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;

use Z77\Module\Dms\Content\Renderer\MediaBlockRenderer;
use Z77\Module\Dms\Content\Renderer\MediaGalleryRenderer;
use Z77\Module\Dms\Content\Renderer\MediaImageRenderer;
use Z77\Module\Dms\Entities\Document;
use Z77\Module\Dms\Entities\Folder;
use Z77\Module\Dms\Images\ImageProfile;
use Z77\Module\Dms\Images\ImageProfileRegistry;
use Z77\Module\Dms\Images\MediaSrcset;
use Z77\Module\Dms\Passes\MediaFile;
use Z77\Module\Dms\Passes\PassType;
use Z77\Module\Dms\Passes\PassTypeRegistry;
use Z77\Module\Dms\Repositories\DocumentRepository;
use Z77\Module\Dms\Repositories\FolderRepository;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Core\Libraries\Cache\DataCache;
use Z77\Shared\Content\BlockSchemaValidator;
use Z77\Shared\Content\InlineMarkdown;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? "\n       got: {$got}" : '') . "\n"; }
}

// ── (A) the `document` kind ─────────────────────────────────────────────────────────────

echo "(A) BlockSchemaValidator — kind document\n";
$v        = new BlockSchemaValidator();
$required = [['key' => 'documentId', 'label' => 'Bild', 'kind' => 'document', 'required' => true]];
$optional = [['key' => 'documentId', 'label' => 'Bild', 'kind' => 'document']];

foreach ([42, '42', 1, '9007199254'] as $ok) {
    check('id ' . var_export($ok, true) . ' is accepted', $v->errors(['documentId' => $ok], $required) === []);
}
foreach ([0, '0', -3, '-3', '+3', '4.2', 4.2, 'abc', '42a', ' 42', '42 ', '042', true, ['42'], '1234567890123456789'] as $bad) {
    $errors = $v->errors(['documentId' => $bad], $optional);
    check('value ' . json_encode($bad) . ' is refused, also when optional',
        count($errors) === 1 && str_contains($errors[0], 'keine gültige Dokument-Nummer'), implode(' | ', $errors));
}
$errors = $v->errors([], $required, 'Bild oben');
check('required: missing → «darf nicht leer sein» with context',
    $errors === ['Bild oben: «Bild» darf nicht leer sein.'], implode(' | ', $errors));
check('required: empty string → refused', count($v->errors(['documentId' => ''], $required)) === 1);
check('required: blanks only → refused', count($v->errors(['documentId' => '  '], $required)) === 1);
check('optional: missing / empty / null → no error',
    $v->errors([], $optional) === [] && $v->errors(['documentId' => ''], $optional) === []
    && $v->errors(['documentId' => null], $optional) === []);
check('documentId(): int, digit string, nothing else',
    BlockSchemaValidator::documentId(7) === 7 && BlockSchemaValidator::documentId('7') === 7
    && BlockSchemaValidator::documentId('x') === null && BlockSchemaValidator::documentId(0) === null);
$list = [['key' => 'ids', 'label' => 'Bilder', 'kind' => 'list', 'item' => 'document']];
$errors = $v->errors(['ids' => [3, '4', 'x', 0]], $list);
check('scalar list of documents: each item checked',
    count($errors) === 2 && str_contains($errors[0], 'Eintrag 3') && str_contains($errors[1], 'Eintrag 4'), implode(' | ', $errors));
$rows = [['key' => 'items', 'label' => 'Bilder', 'kind' => 'list', 'item' => $required]];
$errors = $v->errors(['items' => [['documentId' => '5'], ['documentId' => ''], ['documentId' => 'abc']]], $rows);
check('object list: required and shape per row',
    count($errors) === 2 && str_contains($errors[0], 'Eintrag 2, «Bild» darf nicht leer sein')
    && str_contains($errors[1], 'Eintrag 3, «Bild» ist keine gültige'), implode(' | ', $errors));
$shared = (string) file_get_contents(__DIR__ . '/../packages/kernel/shared/src/Content/BlockSchemaValidator.php');
check('shared validator knows nothing of the DMS', !str_contains($shared, 'Module\\Dms') && !str_contains($shared, 'DocumentService'));

// ── (B) schema + registration ───────────────────────────────────────────────────────────

echo "(B) schema() and registration\n";
$image   = new MediaImageRenderer();
$gallery = new MediaGalleryRenderer();
$keys    = static fn(array $schema): array => array_column($schema, 'kind', 'key');

check('media-image type', $image->type() === 'media-image');
check('media-image fields: documentId (document), alt, caption (text), link (url)',
    $keys($image->schema()) === ['documentId' => 'document', 'alt' => 'text', 'caption' => 'text', 'link' => 'url'],
    json_encode($keys($image->schema())));
$req = array_column($image->schema(), 'required', 'key');
check('media-image: documentId and alt required, caption and link not',
    !empty($req['documentId']) && !empty($req['alt']) && empty($req['caption']) && empty($req['link']));
check('media-image: the document field asks the picker for images', $image->schema()[0]['accept'] === 'image');
check('every descriptor has a German label', array_filter($image->schema(), static fn($f) => ($f['label'] ?? '') === '') === []);

check('media-gallery type', $gallery->type() === 'media-gallery');
$gs = $gallery->schema();
check('media-gallery: one list field `items`, at least one row',
    count($gs) === 1 && $gs[0]['key'] === 'items' && $gs[0]['kind'] === 'list' && $gs[0]['min'] === 1);
check('media-gallery item: documentId (document), alt, caption (text)',
    $keys($gs[0]['item']) === ['documentId' => 'document', 'alt' => 'text', 'caption' => 'text'], json_encode($keys($gs[0]['item'])));
$itemReq = array_column($gs[0]['item'], 'required', 'key');
check('media-gallery item: documentId and alt required', !empty($itemReq['documentId']) && !empty($itemReq['alt']) && empty($itemReq['caption']));

$errors = $v->errors(['documentId' => '10', 'alt' => '', 'link' => 'javascript:alert(1)'], $image->schema());
check('media-image block: missing alt and a bad link are reported', count($errors) === 2, implode(' | ', $errors));
$errors = $v->errors(['items' => [['documentId' => 10, 'alt' => 'A'], ['documentId' => '11', 'alt' => '']]], $gs);
check('media-gallery block: alt required per item', count($errors) === 1 && str_contains($errors[0], 'Eintrag 2, «Alt-Text'), implode(' | ', $errors));
check('media-gallery block: no item → refused', count($v->errors(['items' => []], $gs)) === 1);

$config = require __DIR__ . '/../packages/module-dms/src/App/Config/dmsConfig.inc.php';
check('dmsConfig registers both renderers under contentBlocks',
    ($config['contentBlocks'] ?? null) === [MediaImageRenderer::class, MediaGalleryRenderer::class]);
$frontend = require __DIR__ . '/../packages/module-frontend/src/App/Config/frontendConfig.inc.php';
check('… and the frontend does not', array_intersect($frontend['contentBlocks'], $config['contentBlocks']) === []);

// ── a DMS without DI: folders, documents, the service handed to the renderers ───────────

$folder = static function (int $id, ?int $parent, string $slug, ?string $mode, bool $active = true): Folder {
    $f = new Folder();
    (new ReflectionProperty(Folder::class, 'id'))->setValue($f, $id);
    $f->setParentId($parent);
    $f->setSlug($slug);
    $f->setDeliveryMode($mode);
    $f->setActive($active);
    return $f;
};
$folders = new class ([
    $folder(1, null, 'drive', null),
    $folder(2, 1, 'bilder', 'public'),
    $folder(3, 1, 'intern', 'protected'),
    $folder(4, 2, 'archiv', null, false),   // public by inheritance, but inactive
    $folder(5, 2, 'team', null),            // public by inheritance
    $folder(6, 2, 'kacheln', null),         // public by inheritance; image types of partition `bilder`
]) extends FolderRepository {
    public function __construct(private array $rows) {}
    public function findAll(): array { return $this->rows; }
    public function findDriveRoot(): ?Folder { return $this->rows[0]; }
};

$ladder = [
    's'     => ['w' => 160,  'h' => 120,  'ext' => 'jpg'],
    'm'     => ['w' => 480,  'h' => 360,  'ext' => 'jpg'],
    'l'     => ['w' => 1024, 'h' => 768,  'ext' => 'jpg'],
    'xl'    => ['w' => 2048, 'h' => 1536, 'ext' => 'jpg'],
    'thumb' => ['w' => 300,  'h' => 300,  'ext' => 'jpg'],   // a project `cover` crop
    'wide'  => ['w' => 1600, 'h' => 1200, 'ext' => 'jpg'],   // a project width-only size
];
$doc = static function (int $id, int $folderId, string $slug, array $set = []): Document {
    $d = new Document();
    (new ReflectionProperty(Document::class, 'id'))->setValue($d, $id);
    $d->setFolderId($folderId);
    $d->setSlug($slug);
    $d->setOriginalName("{$slug}.jpg");
    $d->setExt($set['ext'] ?? 'jpg');
    $d->setMimeType($set['mime'] ?? 'image/jpeg');
    $d->setKind($set['kind'] ?? 'image');
    $d->setChecksum(str_repeat((string) ($id % 10), 64));
    $d->setWidth(array_key_exists('w', $set) ? $set['w'] : 4000);
    $d->setHeight(array_key_exists('h', $set) ? $set['h'] : 3000);
    $d->setVariants($set['variants'] ?? []);
    $d->setDeliveryMode($set['mode'] ?? null);
    $d->setActive($set['active'] ?? true);
    $d->setDeletedAt($set['deleted'] ?? null);
    $d->setProfile($set['profile'] ?? null);
    $d->setShowOriginal($set['showOriginal'] ?? false);
    $d->setImage($set['image'] ?? []);
    $d->setAlt($set['alt'] ?? []);
    $d->setCaption($set['caption'] ?? []);
    return $d;
};
$documents = new class extends DocumentRepository {
    public array $rows = [];
    public function __construct() {}
    public function find(int|string $id): ?object { return $this->rows[(int) $id] ?? null; }
    public function findAll(): array { return array_values($this->rows); }
    public function findByFolder(?int $folderId): array { return array_values(array_filter($this->rows, static fn(Document $d) => $d->getFolderId() === $folderId)); }
};
foreach ([
    $doc(10, 2, 'see', ['variants' => $ladder]),
    $doc(11, 3, 'geheim', ['variants' => $ladder]),
    $doc(12, 2, 'weg', ['variants' => $ladder, 'deleted' => '2026-11-01T10:00:00+01:00']),
    $doc(13, 2, 'flyer', ['kind' => 'pdf', 'ext' => 'pdf', 'mime' => 'application/pdf', 'w' => null, 'h' => null]),
    $doc(14, 4, 'alt', ['variants' => $ladder]),
    $doc(15, 2, 'privat', ['variants' => $ladder, 'mode' => 'protected']),
    $doc(16, 5, 'original', ['w' => 3000, 'h' => 2000, 'variants' => ['s' => ['w' => 160, 'h' => 107, 'ext' => 'jpg']]]),
    $doc(17, 2, 'logo', ['ext' => 'svg', 'mime' => 'image/svg+xml', 'w' => null, 'h' => null]),
    $doc(18, 2, 'entwurf', ['variants' => $ladder, 'active' => false]),
    $doc(20, 2, 'karte', ['w' => null, 'h' => null]),
    $doc(19, 2, 'klein', ['w' => 800, 'h' => 600, 'variants' => [
        's' => ['w' => 160, 'h' => 120, 'ext' => 'jpg'], 'm' => ['w' => 480, 'h' => 360, 'ext' => 'jpg'],
        'l' => ['w' => 800, 'h' => 600, 'ext' => 'jpg'], 'xl' => ['w' => 800, 'h' => 600, 'ext' => 'jpg']]]),
] as $d) {
    $documents->rows[$d->getId()] = $d;
}

// Image types (stage 2 config shape) in partition `bilder`: a tile with a fixed aspect, a
// width-only gallery, and a legacy profile with a `cover` crop. An image-type document carries
// stage 3's `image` record (SaveService writes it also when the computation failed — then
// without the engine); a file the type does not compute has none.
$computed = ['crop' => null, 'cropAuto' => false, 'choice' => [], 'engine' => 'gd', 'engineVersion' => '2.3.3',
             'pipeline' => 1, 'colour' => true, 'by' => null, 'at' => '2026-12-28T10:00:00+00:00'];
$failed   = ['crop' => null, 'cropAuto' => false, 'choice' => [], 'by' => null, 'at' => '2026-12-28T10:00:00+00:00'];
$previews = ['s' => ['w' => 160, 'h' => 120, 'ext' => 'jpg'], 'm' => ['w' => 480, 'h' => 360, 'ext' => 'jpg']];
$tileRows = ['t550'  => ['w' => 550,  'h' => 800,  'ext' => 'webp', 'sum' => 'aaaa0550'],
             't1100' => ['w' => 1100, 'h' => 1600, 'ext' => 'webp', 'sum' => 'aaaa1100']];
foreach ([
    $doc(30, 6, 'kachel', ['profile' => 'tile', 'image' => $computed, 'variants' => $previews + $tileRows,
        'alt' => ['de' => 'Die Kachel', 'en' => 'The tile'], 'caption' => ['de' => 'Am <See>']]),
    $doc(31, 6, 'halb', ['profile' => 'tile', 'image' => $failed, 'variants' => $previews + ['t550' => $tileRows['t550']]]),
    $doc(32, 6, 'fehlt', ['profile' => 'tile', 'image' => $failed, 'variants' => $previews]),
    $doc(33, 6, 'klein', ['profile' => 'tile', 'image' => $computed, 'w' => 900, 'h' => 600, 'variants' => $previews + [
        't550'  => ['w' => 412, 'h' => 600, 'ext' => 'webp', 'sum' => 'bbbb0550'],
        't1100' => ['w' => 412, 'h' => 600, 'ext' => 'webp', 'sum' => 'bbbb1100']]]),
    $doc(34, 6, 'galerie', ['profile' => 'gallery', 'image' => $computed, 'variants' => $previews + [
        'g1300' => ['w' => 1300, 'h' => 975,  'ext' => 'webp', 'sum' => 'cccc1300'],
        'g3300' => ['w' => 3300, 'h' => 2475, 'ext' => 'webp', 'sum' => 'cccc3300']]]),
    $doc(35, 6, 'alt', ['profile' => 'legacy', 'variants' => $ladder]),
    $doc(36, 6, 'original', ['profile' => 'tile', 'showOriginal' => true, 'w' => 3000, 'h' => 2000,
        'variants' => ['s' => ['w' => 160, 'h' => 107, 'ext' => 'jpg']]]),
    $doc(37, 6, 'anim', ['profile' => 'tile', 'ext' => 'gif', 'mime' => 'image/gif', 'variants' => $ladder]),
    $doc(38, 6, 'verwaist', ['profile' => 'gibtsnicht', 'variants' => $ladder]),
    $doc(39, 3, 'intern', ['profile' => 'tile', 'image' => $computed, 'variants' => $previews + $tileRows]),
    $doc(40, 6, 'vorher', ['profile' => 'tile', 'variants' => $ladder]),
    $doc(41, 6, 'zurueck', ['profile' => 'legacy', 'image' => $computed, 'variants' => $ladder]),
] as $d) {
    $documents->rows[$d->getId()] = $d;
}
$registry = new ImageProfileRegistry(['bilder' => [
    'tile'    => ImageProfile::fromConfig('tile', ['format' => 'webp', 't550' => ['w' => 550, 'h' => 800], 't1100' => ['w' => 1100, 'h' => 1600]]),
    'gallery' => ImageProfile::fromConfig('gallery', ['format' => 'webp', 'g1300' => ['w' => 1300], 'g3300' => ['w' => 3300]]),
    'legacy'  => ImageProfile::fromConfig('legacy', ['thumb' => ['w' => 300, 'h' => 300, 'fit' => 'cover'], 'wide' => ['w' => 1600]]),
]]);

// Passed through unchanged (DMS-PASS-TYPE-001): the name is the type, no image record.
$stills = ['s' => ['w' => 160, 'h' => 90, 'ext' => 'gif'], 'm' => ['w' => 480, 'h' => 270, 'ext' => 'gif']];
foreach ([
    $doc(50, 6, 'wirbel', ['profile' => 'animation', 'ext' => 'gif', 'mime' => 'image/gif', 'w' => 960, 'h' => 540, 'variants' => $stills, 'alt' => ['de' => 'Der Wirbel'], 'caption' => ['de' => 'Im <See>']]),
    $doc(51, 6, 'kurzfilm', ['profile' => 'film', 'ext' => 'mp4', 'mime' => 'video/mp4', 'kind' => 'video', 'w' => 320, 'h' => 180]),
    $doc(52, 3, 'geheimwirbel', ['profile' => 'animation', 'ext' => 'gif', 'mime' => 'image/gif', 'variants' => $previews]),
    $doc(54, 6, 'aus', ['profile' => 'animation', 'ext' => 'gif', 'mime' => 'image/gif', 'active' => false]),
    $doc(53, 6, 'fremd', ['profile' => 'anderswo', 'ext' => 'gif', 'mime' => 'image/gif', 'variants' => $previews]),
] as $d) {
    $documents->rows[$d->getId()] = $d;
}
$passTypes = new PassTypeRegistry(['bilder' => ['animation' => PassType::fromConfig('animation', ['ext' => ['gif']]), 'film' => PassType::fromConfig('film', ['ext' => ['mp4']])],
    'intern' => ['anderswo' => PassType::fromConfig('anderswo', ['ext' => ['gif']])]]);

$svc = (new ReflectionClass(DocumentService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(DocumentService::class, 'passes'))->setValue($svc, $passTypes);
(new ReflectionProperty(DocumentService::class, 'folders'))->setValue($svc, $folders);
(new ReflectionProperty(DocumentService::class, 'documents'))->setValue($svc, $documents);
(new ReflectionProperty(DocumentService::class, 'cache'))->setValue($svc, new class extends DataCache {
    public function __construct() {}
    public function get(string $className, array $components) { return null; }
    public function set(string $className, array $components, $value, bool $cachePersist = false, ?int $ttl = null): void {}
});
(new ReflectionProperty(MediaBlockRenderer::class, 'documents'))->setValue(null, $svc);
$srcsets = new MediaSrcset($svc, $registry);
(new ReflectionProperty(MediaBlockRenderer::class, 'srcsets'))->setValue(null, $srcsets);

$md = new InlineMarkdown();

// ── (C) a public image ──────────────────────────────────────────────────────────────────

echo "(C) media-image renders a public image\n";
$html = $image->render(['type' => 'media-image', 'documentId' => 10, 'alt' => 'Der See'], $md);
check('figure + img with the block classes',
    str_starts_with($html, '<figure class="media-image"><img class="media-image__img" ') && str_ends_with($html, '></figure>'), $html);
check('srcset: s/m/l/xl and the proportional project size, ascending, version token',
    str_contains($html, 'srcset="/media/bilder/see.s.jpg?v=00000000 160w, /media/bilder/see.m.jpg?v=00000000 480w, '
        . '/media/bilder/see.l.jpg?v=00000000 1024w, /media/bilder/see.wide.jpg?v=00000000 1600w, /media/bilder/see.xl.jpg?v=00000000 2048w"'), $html);
check('a crop (other proportions) stays out', !str_contains($html, 'see.thumb.'), $html);
check('the original (4000 px) stays out', !str_contains($html, '/see.jpg'), $html);
check('src = the l variant, width/height of it', str_contains($html, 'src="/media/bilder/see.l.jpg?v=00000000" ') && str_contains($html, ' width="1024" height="768"'), $html);
check('sizes, lazy, async', str_contains($html, ' sizes="(max-width: 1024px) 100vw, 1024px"') && str_contains($html, ' loading="lazy" decoding="async"'), $html);
check('alt as given', str_contains($html, ' alt="Der See"'), $html);
check('no caption, no link → neither', !str_contains($html, 'figcaption') && !str_contains($html, '<a '), $html);
check('the id as the editor posts it (digit string) renders the same',
    $image->render(['documentId' => '10', 'alt' => 'Der See'], $md) === $html);
$html = $image->render(['documentId' => 19, 'alt' => 'K'], $md);
check('a small original: one candidate per width, src the largest',
    str_contains($html, 'srcset="/media/bilder/klein.s.jpg?v=99999999 160w, /media/bilder/klein.m.jpg?v=99999999 480w, /media/bilder/klein.l.jpg?v=99999999 800w"')
    && str_contains($html, 'src="/media/bilder/klein.l.jpg?v=99999999"') && str_contains($html, 'width="800" height="600"'), $html);

// ── (D) nothing for what /media would not hand out ──────────────────────────────────────

echo "(D) media-image renders nothing\n";
foreach ([
    'no id'                         => [],
    'a non-id'                      => ['documentId' => 'abc'],
    'id 0'                          => ['documentId' => 0],
    'an unknown document'           => ['documentId' => 404],
    'a deleted document'            => ['documentId' => 12],
    'not an image (PDF)'            => ['documentId' => 13],
    'a protected folder'            => ['documentId' => 11],
    'its own mode protected'        => ['documentId' => 15],
    'an inactive folder in the chain' => ['documentId' => 14],
    'an inactive document'          => ['documentId' => 18],
] as $label => $block) {
    $out = $image->render($block + ['alt' => 'x', 'caption' => 'y', 'link' => '/z'], $md);
    check("{$label} → ''", $out === '', $out);
}
check('the shared predicate agrees: protected and inactive are not publicly delivered',
    $svc->isPubliclyDelivered($documents->rows[10]) && !$svc->isPubliclyDelivered($documents->rows[11])
    && !$svc->isPubliclyDelivered($documents->rows[14]) && !$svc->isPubliclyDelivered($documents->rows[18])
    && !$svc->isPubliclyDelivered($documents->rows[12]));

// ── (E) escaping and the link gate ──────────────────────────────────────────────────────

echo "(E) author text escaped, link gated\n";
$html = $image->render(['documentId' => 10, 'alt' => '"><script>alert(1)</script>', 'caption' => '<b>Ufer</b> & **Steg**'], $md);
check('alt escaped', str_contains($html, 'alt="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"') && !str_contains($html, '<script'), $html);
check('caption escaped, plain text (no markdown)',
    str_contains($html, '<figcaption class="media-image__caption">&lt;b&gt;Ufer&lt;/b&gt; &amp; **Steg**</figcaption>'), $html);
$html = $image->render(['documentId' => 10, 'alt' => 'A', 'link' => '/kontakt?a=1&b=2'], $md);
check('a site link wraps the image, escaped',
    str_contains($html, '<a class="media-image__link" href="/kontakt?a=1&amp;b=2"><img ') && str_contains($html, '></a></figure>'), $html);
check('https link', str_contains($image->render(['documentId' => 10, 'alt' => 'A', 'link' => 'https://example.com/x'], $md), 'href="https://example.com/x"'));
foreach (['javascript:alert(1)', '//evil.example', 'data:text/html,x', ' JaVaScRiPt:x'] as $bad) {
    $out = $image->render(['documentId' => 10, 'alt' => 'A', 'link' => $bad], $md);
    check("link '{$bad}' → no link, image stays", !str_contains($out, '<a ') && str_contains($out, '<img '), $out);
}
// safeHref through LocalPath (CONTENT-LOCALPATH-001, owner 2026-12-12): a browser reads `/\host`
// and `/<TAB>/host` as `//host`.
foreach (['/\\evil.example', "/\t/evil.example", '/\\/evil.example'] as $bad) {
    $out = $image->render(['documentId' => 10, 'alt' => 'A', 'link' => $bad], $md);
    check('safeHref: link ' . json_encode($bad) . ' → no link, image stays', !str_contains($out, '<a ') && str_contains($out, '<img '), $out);
}

// ── (F) preserved original, unmeasured image ────────────────────────────────────────────

echo "(F) preserved original, image without size\n";
$html = $image->render(['documentId' => 16, 'alt' => 'O'], $md);
$cleanToken = DocumentService::publicOriginalToken(str_repeat('6', 64), 'image');
check('thumbnail only: the original joins the srcset and is the src',
    str_contains($html, 'srcset="/media/bilder/team/original.s.jpg?v=66666666 160w, /media/bilder/team/original.jpg?v=' . $cleanToken . ' 3000w"')
    && str_contains($html, 'src="/media/bilder/team/original.jpg?v=' . $cleanToken . '"') && str_contains($html, 'width="3000" height="2000"'), $html);
check('the original\'s token is the clean-copy token, not the checksum prefix',
    $cleanToken !== '66666666' && preg_match('/^[0-9a-f]{8}$/', $cleanToken) === 1, $cleanToken);
$html = $image->render(['documentId' => 20, 'alt' => 'Karte'], $md);
$cleanToken = DocumentService::publicOriginalToken(str_repeat('0', 64), 'image');
check('no size, no variants: the original alone, no srcset, no width',
    $html === '<figure class="media-image"><img class="media-image__img" src="/media/bilder/karte.jpg?v=' . $cleanToken . '" alt="Karte" loading="lazy" decoding="async"></figure>', $html);
$html = $image->render(['documentId' => 17, 'alt' => 'Logo'], $md);
check('no size, no variants (SVG): the original alone, no srcset, no width, the checksum token',
    $html === '<figure class="media-image"><img class="media-image__img" src="/media/bilder/logo.svg?v=77777777" alt="Logo" loading="lazy" decoding="async"></figure>'
    && $svc->isPubliclyDelivered($documents->rows[17]), $html);

// ── (G) gallery ─────────────────────────────────────────────────────────────────────────

echo "(G) media-gallery\n";
$html = $gallery->render(['type' => 'media-gallery', 'items' => [
    ['documentId' => 10, 'alt' => 'See', 'caption' => 'Am <Ufer>'],
    ['documentId' => 11, 'alt' => 'geschützt'],
    ['documentId' => 12, 'alt' => 'gelöscht'],
    'kein Objekt',
    ['documentId' => '', 'alt' => 'leer'],
    ['documentId' => '16', 'alt' => 'Original'],
]], $md);
check('wrapper + exactly the two good items, in list order',
    str_starts_with($html, '<div class="media-gallery"><figure class="media-gallery__item"><img class="media-gallery__img" ')
    && substr_count($html, '<figure class="media-gallery__item">') === 2
    && strpos($html, '/see.') < strpos($html, '/original.'), $html);
check('bad items leave no trace', !str_contains($html, 'geheim') && !str_contains($html, 'weg') && !str_contains($html, 'leer') && !str_contains($html, 'geschützt'), $html);
check('gallery sizes and the m variant as src (target 480)',
    str_contains($html, 'sizes="(max-width: 600px) 100vw, (max-width: 1024px) 50vw, 33vw"') && str_contains($html, 'src="/media/bilder/see.m.jpg?v=00000000"'), $html);
check('caption per item, escaped', str_contains($html, '<figcaption class="media-gallery__caption">Am &lt;Ufer&gt;</figcaption>'), $html);
check('no item left → the whole gallery is empty',
    $gallery->render(['items' => [['documentId' => 11, 'alt' => 'a'], ['documentId' => 404, 'alt' => 'b']]], $md) === '');
check('no items at all / not a list → empty',
    $gallery->render([], $md) === '' && $gallery->render(['items' => 'x'], $md) === '');

// ── (H) image types ─────────────────────────────────────────────────────────────────────

echo "(H) image-type documents\n";
$html = $image->render(['documentId' => 30, 'alt' => 'Kachel'], $md);
check('srcset = the type\'s sizes, cropped to the slot\'s aspect, WebP, their own tokens',
    str_contains($html, 'srcset="/media/bilder/kacheln/kachel.t550.webp?v=aaaa0550 550w, /media/bilder/kacheln/kachel.t1100.webp?v=aaaa1100 1100w"'), $html);
check('the Drive previews s/m stay out', !str_contains($html, 'kachel.s.') && !str_contains($html, 'kachel.m.'), $html);
check('the original stays out', !str_contains($html, '/kachel.jpg'), $html);
check('src = the first size at the target (1024 → t1100), width/height of it',
    str_contains($html, 'src="/media/bilder/kacheln/kachel.t1100.webp?v=aaaa1100" ') && str_contains($html, ' width="1100" height="1600"'), $html);
$html = $gallery->render(['items' => [['documentId' => 30, 'alt' => 'K']]], $md);
check('gallery target 480 → t550 as src', str_contains($html, 'src="/media/bilder/kacheln/kachel.t550.webp?v=aaaa0550"'), $html);
foreach (['a size missing' => 31, 'no size at all' => 32] as $label => $id) {
    $out = $image->render(['documentId' => $id, 'alt' => 'x'], $md);
    check("«Fassungen fehlen» ({$label}) → '' — never the original", $out === '', $out);
}
check('… and the gallery skips it',
    substr_count($gallery->render(['items' => [['documentId' => 31, 'alt' => 'a'], ['documentId' => 30, 'alt' => 'b']]], $md), '<figure class="media-gallery__item">') === 1);
check('… and the protected one renders nothing either', $image->render(['documentId' => 39, 'alt' => 'x'], $md) === '');
$html = $image->render(['documentId' => 33, 'alt' => 'K'], $md);
check('a small source: both sizes capped to 412 px → one candidate, no original',
    str_contains($html, 'srcset="/media/bilder/kacheln/klein.t550.webp?v=bbbb0550 412w"') && str_contains($html, 'width="412" height="600"')
    && !str_contains($html, '/klein.jpg'), $html);
$html = $image->render(['documentId' => 34, 'alt' => 'G'], $md);
check('a width-only type: its sizes, the original (4000 px) stays out',
    str_contains($html, 'srcset="/media/bilder/kacheln/galerie.g1300.webp?v=cccc1300 1300w, /media/bilder/kacheln/galerie.g3300.webp?v=cccc3300 3300w"')
    && !str_contains($html, 'galerie.m.') && !str_contains($html, '/galerie.jpg'), $html);
$html = $image->render(['documentId' => 35, 'alt' => 'L'], $md);
check('a legacy profile: unchanged rule (ladder + proportional size, the crop never)',
    str_contains($html, 'srcset="/media/bilder/kacheln/alt.s.jpg?v=55555555 160w, /media/bilder/kacheln/alt.m.jpg?v=55555555 480w, '
        . '/media/bilder/kacheln/alt.l.jpg?v=55555555 1024w, /media/bilder/kacheln/alt.wide.jpg?v=55555555 1600w, /media/bilder/kacheln/alt.xl.jpg?v=55555555 2048w"')
    && !str_contains($html, 'alt.thumb.'), $html);
$cleanToken = DocumentService::publicOriginalToken(str_repeat('6', 64), 'image');
$html = $image->render(['documentId' => 36, 'alt' => 'O'], $md);
check('an image type, «Original ausliefern»: the legacy rule — thumbnail + original',
    str_contains($html, 'srcset="/media/bilder/kacheln/original.s.jpg?v=66666666 160w, /media/bilder/kacheln/original.jpg?v=' . $cleanToken . ' 3000w"'), $html);
$html = $image->render(['documentId' => 37, 'alt' => 'A'], $md);
check('an image type, a GIF (not computed): the legacy rule', str_contains($html, 'anim.l.jpg?v=77777777 1024w'), $html);
$html = $image->render(['documentId' => 38, 'alt' => 'V'], $md);
check('a stale profile name: the legacy rule', str_contains($html, 'verwaist.xl.jpg?v=88888888 2048w'), $html);
$html = $image->render(['documentId' => 40, 'alt' => 'V'], $md);
check('an image-type profile but no `image` record (stored before stage 3, not rebuilt): the legacy rule',
    str_contains($html, 'vorher.xl.jpg?v=00000000 2048w') && str_contains($html, 'vorher.s.jpg'), $html);
$html = $image->render(['documentId' => 41, 'alt' => 'Z'], $md);
check('a record under a profile that is no image type (folder back to legacy, rebuilt): the legacy rule',
    str_contains($html, 'zurueck.xl.jpg?v=11111111 2048w'), $html);
check('candidates(): null for «Fassungen fehlen», [] for an SVG, a list otherwise',
    $srcsets->candidates($documents->rows[31]) === null && $srcsets->candidates($documents->rows[17]) === []
    && count($srcsets->candidates($documents->rows[30]) ?? []) === 2);
$noRegistry = new MediaSrcset($svc);
check('a document without a profile never reads the profile config', $noRegistry->candidates($documents->rows[10]) !== null);

$cleanToken = DocumentService::publicOriginalToken(str_repeat('0', 64), 'image');
$html = $image->render(['documentId' => 50, 'alt' => 'W'], $md);
check('a passed-through GIF: its original alone with its size, never a still preview',
    $html === '<figure class="media-image"><img class="media-image__img" src="/media/bilder/kacheln/wirbel.gif?v=' . $cleanToken . '" width="960" height="540" alt="W" loading="lazy" decoding="async"></figure>', $html);

// ── (I) the mediaSrcset() helper ────────────────────────────────────────────────────────

echo "(I) mediaSrcset() — MediaSrcset::of()\n";
\Z77\Core\DI::getInstance()->set('Request', new class {
    public function getLanguage(): string { return 'de'; }
}, true);
$img = $srcsets->of('bilder/kacheln/kachel.jpg');
check('image type: the bundle — src the largest, its width/height, the srcset of the block',
    $img === [
        'src'     => '/media/bilder/kacheln/kachel.t1100.webp?v=aaaa1100',
        'srcset'  => '/media/bilder/kacheln/kachel.t550.webp?v=aaaa0550 550w, /media/bilder/kacheln/kachel.t1100.webp?v=aaaa1100 1100w',
        'width'   => 1100,
        'height'  => 1600,
        'alt'     => 'Die Kachel',
        'caption' => 'Am <See>',
    ], json_encode($img));
check('values come raw (the template escapes)', ($img['caption'] ?? '') === 'Am <See>');
check('slashes around the path are tolerated', $srcsets->of('/bilder/kacheln/kachel.jpg/') === $img);
$img = $srcsets->of('bilder/see.jpg');
check('legacy: the same candidates as the content block',
    ($img['srcset'] ?? '') === '/media/bilder/see.s.jpg?v=00000000 160w, /media/bilder/see.m.jpg?v=00000000 480w, '
        . '/media/bilder/see.l.jpg?v=00000000 1024w, /media/bilder/see.wide.jpg?v=00000000 1600w, /media/bilder/see.xl.jpg?v=00000000 2048w'
    && $img['src'] === '/media/bilder/see.xl.jpg?v=00000000' && $img['width'] === 2048 && $img['height'] === 1536
    && $img['alt'] === '' && $img['caption'] === '', json_encode($img));
$img = $srcsets->of('bilder/logo.svg');
check('an SVG: its original, srcset \'\', no size',
    $img !== null && $img['src'] === '/media/bilder/logo.svg?v=77777777' && $img['srcset'] === '' && $img['width'] === null, json_encode($img));
foreach ([
    '«Fassungen fehlen»'        => 'bilder/kacheln/halb.jpg',
    'a protected folder'        => 'intern/geheim.jpg',
    'its own mode protected'    => 'bilder/privat.jpg',
    'an inactive chain'         => 'bilder/archiv/alt.jpg',
    'an inactive document'      => 'bilder/entwurf.jpg',
    'a deleted document'        => 'bilder/weg.jpg',
    'not an image (PDF)'        => 'bilder/flyer.pdf',
    'an unknown path'           => 'bilder/nichts.jpg',
    'a variant path'            => 'bilder/see.l.jpg',
    'the wrong ext'             => 'bilder/see.png',
    'an empty path'             => '',
] as $label => $path) {
    $out = $srcsets->of($path);
    check("{$label} → null", $out === null, json_encode($out));
}
foreach ([30 => 'bilder/kacheln/kachel.jpg', 10 => 'bilder/see.jpg', 17 => 'bilder/logo.svg'] as $id => $path) {
    check("by id {$id}: the answer of its path", $srcsets->of($id) !== null && $srcsets->of($id) === $srcsets->of($path), json_encode($srcsets->of($id)));
}
foreach (['«Fassungen fehlen»' => 31, 'a protected folder' => 11, 'its own mode protected' => 15, 'an inactive chain' => 14, 'an inactive document' => 18,
    'a deleted document' => 12, 'not an image (PDF)' => 13, 'an unknown id' => 404, 'id 0' => 0, 'digits as a string are a path' => '30'] as $label => $id) {
    check("by id, {$label} → null", $srcsets->of($id) === null, json_encode($srcsets->of($id)));
}
$files = new MediaFile($svc);
$file  = $files->of(50);
check('mediaFile(): address with the clean-copy token, type, mime, size, raw texts', $file === ['url' => '/media/bilder/kacheln/wirbel.gif?v=' . $cleanToken, 'type' => 'animation', 'mime' => 'image/gif', 'ext' => 'gif',
    'width' => 960, 'height' => 540, 'bytes' => $documents->rows[50]->getSizeBytes(), 'alt' => 'Der Wirbel', 'caption' => 'Im <See>'], json_encode($file));
check('mediaFile(): by its path the same, a film too', $files->of('bilder/kacheln/wirbel.gif') === $file && ($files->of(51)['mime'] ?? '') === 'video/mp4');
foreach (['an image type' => 30, 'a legacy picture' => 10, 'an SVG' => 17, 'a PDF' => 13, 'a passed file in a protected folder' => 52, 'an inactive one' => 54, 'one whose type only another partition has' => 53, 'an unknown id' => 404] as $label => $id) {
    check("mediaFile(): {$label} → null", $files->of($id) === null, json_encode($files->of($id)));
}
check('mediaSrcset(): a passed-through picture → null, not a set of its still previews', $srcsets->of(50) === null && $srcsets->of('bilder/kacheln/wirbel.gif') === null);
$helpers = (string) file_get_contents(__DIR__ . '/../packages/module-dms/src/helpers.php');
check('helpers.php: mediaSrcset(int|string $document): ?array delegates to MediaSrcset::of()',
    str_contains($helpers, 'function mediaSrcset(int|string $document): ?array') && str_contains($helpers, '->of($document)'));
check('helpers.php: mediaFile(int|string $document): ?array delegates to MediaFile::of()',
    str_contains($helpers, 'function mediaFile(int|string $document): ?array') && str_contains($helpers, '$files->of($document)'));
check('no <picture>: one image has one format (§11)', !str_contains((string) file_get_contents(__DIR__ . '/../packages/module-dms/src/Images/MediaSrcset.php'), '<picture'));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
