<?php

/**
 * The folder of a content area (content.md CONTENT-AREA-FOLDER-001, content-area-folder-bauplan §3 e, f,
 * i, j), through the real services on a temp installation (file persistence, no database). What is
 * load-bearing:
 *
 *   (A) the names: only a declared page and slot that ARE folder names; everything else is refused with a
 *       sentence and creates nothing, not even the partition;
 *   (B) the folder: `<partition>/<slug>/<slot key>`, found by slug and not by name, once; a fresh partition
 *       is set up, an existing one stays; a free content document has one folder;
 *   (C) the person's way: a missing folder is made only for one who may write; the find makes none;
 *   (D) four processes at once end in one folder;
 *   (E) the guard: nobody renames or moves the folder of a page or an area, everything else is free;
 *   (F) a remapped partition: the page claims a folder people made there; nothing is switched;
 *   (G) the health check for names that cannot be a folder.
 *
 * Run: php tests/run.php content-area-folder
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "content-area-folder: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';

use Z77\Core\DI;
use Z77\Module\Dms\Content\AreaRefused;
use Z77\Module\Dms\Content\ContentAreas;
use Z77\Module\Dms\Content\ContentDocuments;
use Z77\Module\Dms\Entities\Folder;
use Z77\Module\Dms\ProjectHealth\ContentAreasCheck;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\FolderChangeRefused;
use Z77\Module\Dms\Services\FolderService;
use Z77\Shared\Auth\AuthUser;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — {$got}" : '') . "\n"; }
}

final class AreaFakeAuth
{
    /** @var list<string> */
    public static array $roles = ['superUser'];

    public function getCurrentUser(): AuthUser
    {
        return new AuthUser(['id' => 9, 'user_name' => 'wer', 'roles' => self::$roles, 'realm' => AuthUser::REALM_BACKEND]);
    }
}

function removeTree(string $path): void
{
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $full = $path . '/' . $entry;
        is_dir($full) && !is_link($full) ? removeTree($full) : @unlink($full);
    }
    @rmdir($path);
}

/** The services on the installation, as a request finds them. */
function boot(): void
{
    DI::getInstance(true)
        ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
        ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
        ->set('Translator', fn () => new \Z77\Core\Services\Translator(), true)
        ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
        ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
        ->set('AuthService', fn () => new AreaFakeAuth(), true);
    DI::getCacheManager()->setCacheDir(ABS_BASE_PATH . '/var/cache');
}

// One of the processes of section D: waits for the common moment, asks for the folder, says its id.
if (($argv[1] ?? '') === '--worker') {
    define('ABS_BASE_PATH', $argv[2]);
    boot();
    $areas = ContentAreas::create();
    while (microtime(true) < (float) $argv[3]) {
        usleep(200);
    }
    echo $areas->folder('start', 'slider')->getId();
    exit(0);
}

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-area-folder-' . getmypid() . '-' . bin2hex(random_bytes(3));
register_shutdown_function(static function () use ($base): void {
    removeTree($base);
});
$site = $base . '/site';
mkdir($site, 0777, true);
realFlowSite($site, $repo, []);
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n        'Z77\\\\Module\\\\Dms\\\\' => ['sourcePaths' => [ABS_BASE_PATH . '/project-override', \$packages . 'module-dms'], 'assetPaths' => [ABS_BASE_PATH . '/public/assets/dms']],",
    $finder
));
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
file_put_contents($site . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'dms' => array (),", $modules));
mkdir($site . '/project-override/src/App/Config', 0777, true);
$project = static function (array $moduleFolders, array $more = []) use ($site, $repo): void {
    $blueprints = $more + [
        'start' => [
            ['key' => 'slider', 'type' => 'media-gallery', 'label' => 'Slider'],
            ['key' => 'teaser-2', 'type' => 'media-image', 'label' => 'Teaser'],
            ['key' => 'text', 'type' => 'text', 'label' => 'Text'],
            ['key' => 'imageText', 'type' => 'media-image', 'label' => 'Bild und Text'],
        ],
        'ueber_uns' => [['key' => 'bild', 'type' => 'media-image', 'label' => 'Bild']],
        'projekte'  => [['key' => 'kopf', 'type' => 'media-image', 'label' => 'Kopf']],
    ];
    file_put_contents($site . '/project-override/src/App/Config/dmsConfig.inc.php', "<?php\nreturn array_replace(require " . var_export($repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php', true)
        . ', ' . var_export(['contentBlueprints' => $blueprints, 'moduleFolders' => $moduleFolders], true) . ");\n");
};
$project([]);
mkdir($site . '/data/content', 0777, true);
file_put_contents($site . '/data/content/impressum.de.json', json_encode(['slug' => 'impressum', 'language' => 'de', 'title' => 'Impressum', 'active' => true, 'blocks' => []]));

$foldersFile = $site . '/data/documents/folders.json';
mkdir($site . '/data/documents', 0777, true);
$reset = static function (array $folders = [], array $aces = []) use ($site, $foldersFile): void {
    $folder = static fn (int $id, ?int $parent, string $name, string $slug, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => $slug, 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
    file_put_contents($foldersFile, json_encode([$folder(1, null, 'Drive', 'drive', ['key' => 'drive', 'system' => true]), ...array_map(static fn (array $f): array => $folder(...$f), $folders)], JSON_PRETTY_PRINT));
    file_put_contents($site . '/data/documents/documents.json', '[]');
    file_put_contents($site . '/data/documents/access_control.json', json_encode(array_map(
        static fn (array $a, int $i): array => ['id' => $i + 1, 'resource_type' => 'folder', 'resource_id' => $a[0], 'subject_type' => 'role', 'subject_id' => $a[1], 'rights' => $a[2]],
        $aces,
        array_keys($aces)
    )));
    boot();
};
$rows = static fn (): array => json_decode((string) file_get_contents($foldersFile), true);
$path = static function (int $id) use ($rows): string {
    $all  = array_column($rows(), null, 'id');
    $path = [];
    for ($cur = $all[$id] ?? null; $cur !== null && $cur['parent_id'] !== null; $cur = $all[$cur['parent_id']] ?? null) {
        array_unshift($path, $cur['slug']);
    }

    return implode('/', $path);
};
$refused = static function (callable $work): string {
    try {
        $work();
        return '';
    } catch (AreaRefused | FolderChangeRefused $e) {
        return $e->getMessage();
    } catch (\Throwable $e) {
        return $e::class . ': ' . $e->getMessage();
    }
};

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/php.log');
$reset();

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. The names\n";
$areas = ContentAreas::create();
foreach ([
    'a page nobody declared or wrote'      => [['gibtsnicht'], 'gibt es nicht'],
    'a slot of such a page'                => [['gibtsnicht', 'slider'], 'keine festen Bereiche'],
    'a slot the page does not have'        => [['start', 'hero'], 'keinen Bereich'],
    'a declared page without its slot'     => [['start'], 'es fehlt'],
    'an empty slot'                        => [['start', ''], 'kann kein Ordner sein'],
    'a slot that is no folder name'        => [['start', 'imageText'], '«imageText»'],
    'a page that is no folder name'        => [['ueber_uns', 'bild'], '«ueber_uns»'],
    'a free document with a slash'         => [['news/2026'], 'kann kein Ordner sein'],
    'a way up'                             => [['start', '../slider'], 'kann kein Ordner sein'],
    'a line break behind the name'         => [["start\n", 'slider'], 'kann kein Ordner sein'],
    'a line break behind the slot'         => [['start', "slider\n"], 'kann kein Ordner sein'],
    'a slot on a document without a blueprint' => [['impressum', 'slider'], 'keine festen Bereiche'],
] as $what => [$area, $says]) {
    $got = [$refused(fn () => $areas->folder(...$area)), $refused(fn () => $areas->find(...$area)), $refused(fn () => $areas->open(...$area))];
    check("A. {$what}: refused by all three, with a sentence", str_contains($got[0], $says) && !str_contains($got[0], 'Exception') && $got === [$got[0], $got[0], $got[0]], json_encode($got, JSON_UNESCAPED_UNICODE));
}
check('A. a long, unprintable name comes back short and harmless', strlen($refused(fn () => $areas->folder(str_repeat("\x07ü", 5000), 'x'))) < 200);
check('A. nothing was created, not even the partition', count($rows()) === 1);
check('A. the find of a declared area creates nothing either', $areas->find('start', 'slider') === null && count($rows()) === 1);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. The folder\n";
$slider = $areas->folder('start', 'slider');
$root   = array_values(array_filter($rows(), static fn (array $f): bool => ($f['key'] ?? null) === ContentDocuments::MODULE_KEY))[0] ?? [];
check('B. inhalte/start/slider, name = slug = key', $path((int) $slider->getId()) === 'inhalte/start/slider' && $slider->getName() === 'slider', $path((int) $slider->getId()));
check('B. the fresh partition: public, editors write, admins manage', ($root['delivery_mode'] ?? '') === 'public'
    && array_column(json_decode((string) file_get_contents($site . '/data/documents/access_control.json'), true), 'rights', 'subject_id') == ['editor' => 'write', 'admin' => 'manage']);
check('B. asked again, found: the same folder, nothing new', $areas->folder('start', 'slider')->getId() === $slider->getId() && ContentAreas::create()->find('start', 'slider')?->getId() === $slider->getId() && count($rows()) === 4);
check('B. another slot lies beside it, under the same page folder', $areas->folder('start', 'teaser-2')->getParentId() === $slider->getParentId());
check('B. a content document without a blueprint: one folder', $path((int) $areas->folder('impressum')->getId()) === 'inhalte/impressum');
check('B. the picker root of the content images is the same partition', (new ContentDocuments())->pickerRoot() === (string) $root['id']);

$reset([[2, 1, 'Inhalte', 'inhalte', ['key' => 'content']], [3, 2, 'start', 'startseite'], [4, 2, 'Startseite', 'start'], [5, 4, 'slider', 'slider-alt'], [6, 4, 'Bühne', 'slider']]);
check('B. found by slug, not by name', ContentAreas::create()->folder('start', 'slider')->getId() === 6 && count($rows()) === 6);
$made = ContentAreas::create()->folder('start', 'teaser-2');
check('B. a missing slot goes under the page folder with the slug', $made->getParentId() === 4 && $made->getSlug() === 'teaser-2');
$stored = array_column($rows(), null, 'id')[2];
check('B. an existing partition stays as people set it', $stored['delivery_mode'] === null && $stored['name'] === 'Inhalte' && json_decode((string) file_get_contents($site . '/data/documents/access_control.json'), true) === []);
$drive = DocumentService::create()->forModule(ContentDocuments::MODULE_KEY);
foreach (['', 'Gross', 'a/b', "x\n"] as $bad) {
    $count = count($rows());
    $threw = false;
    try {
        $drive->folderAt('gut', $bad);
    } catch (\InvalidArgumentException) {
        $threw = true;
    }
    check('B. folderAt() refuses ' . json_encode($bad) . ' before the first folder', $threw && count($rows()) === $count);
}

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. The person\n";
AreaFakeAuth::$roles = ['editor'];
$reset([[2, 1, 'Inhalte', 'inhalte', ['key' => 'content']], [3, 2, 'start', 'start'], [4, 3, 'slider', 'slider']], [[2, 'editor', 'read']]);
check('C. without write: the folder that is there, none that is missing', ContentAreas::create()->open('start', 'slider')?->getId() === 4 && ContentAreas::create()->open('start', 'teaser-2') === null && count($rows()) === 4);
$reset([[2, 1, 'Inhalte', 'inhalte', ['key' => 'content']]], [[2, 'editor', 'write']]);
check('C. with write: made', $path((int) ContentAreas::create()->open('start', 'slider')?->getId()) === 'inhalte/start/slider');
$reset();
check('C. an editor on a new installation: the partition is set up for him, the folder made', $path((int) ContentAreas::create()->open('start', 'slider')?->getId()) === 'inhalte/start/slider');
AreaFakeAuth::$roles = ['member'];
$reset();
check('C. somebody without the grant: the folder is not made', ContentAreas::create()->open('start', 'slider') === null && count(array_filter($rows(), static fn (array $f): bool => $f['slug'] === 'start')) === 0);
AreaFakeAuth::$roles = ['superUser'];

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. Four at once\n";
$reset([[2, 1, 'Inhalte', 'inhalte', ['key' => 'content']]]);
$start = microtime(true) + 1.5;
$procs = $pipes = $ids = [];
for ($i = 0; $i < 4; $i++) {
    $procs[$i] = proc_open([PHP_BINARY, __FILE__, '--worker', $site, (string) $start], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
}
foreach ($procs as $i => $proc) {
    $ids[$i] = stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]);
    proc_close($proc);
}
$tree = array_count_values(array_column($rows(), 'slug'));
check('D. every process got the same folder', count(array_unique($ids)) === 1 && ctype_digit((string) $ids[0]), json_encode($ids));
check('D. there is one page folder and one area folder', ($tree['start'] ?? 0) === 1 && ($tree['slider'] ?? 0) === 1 && $path((int) $ids[0]) === 'inhalte/start/slider', json_encode($tree));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "E. The guard\n";
$reset([
    [2, 1, 'Inhalte', 'inhalte', ['key' => 'content']], [3, 2, 'start', 'start'], [4, 3, 'slider', 'slider'], [5, 3, 'ablage', 'ablage'], [6, 4, 'start', 'start'],
    [7, 2, 'downloads', 'downloads'], [8, 1, 'Kunden', 'kunden'], [9, 8, 'start', 'start'], [10, 9, 'slider', 'slider'],
]);
$folders = static fn (): FolderService => FolderService::create();
check('E. an area is not renamed, also not by a super user, also empty', $refused(fn () => $folders()->rename(4, 'Bühne')) === 'Dieser Ordner gehört zum Bereich «Slider» der Seite «start». Sein Name und sein Platz sind fest.', $refused(fn () => $folders()->rename(4, 'Bühne')));
check('E. … also not to a name with the same slug', $refused(fn () => $folders()->rename(4, 'Slider')) !== '');
check('E. … and not moved', $refused(fn () => $folders()->move(4, 7)) !== '');
check('E. the page folder likewise', str_starts_with($refused(fn () => $folders()->rename(3, 'Titel')), 'Dieser Ordner gehört zur Seite «start».') && $refused(fn () => $folders()->move(3, 7)) !== '');
check('E. nothing was written', array_column($rows(), 'slug', 'id')[4] === 'slider' && array_column($rows(), 'parent_id', 'id')[4] === 3 && array_column($rows(), 'name', 'id')[4] === 'slider');
check('E. the unchanged name, the same place: no refusal', $refused(fn () => $folders()->rename(4, 'slider')) === '' && $refused(fn () => $folders()->move(4, 3)) === '');
check('E. a folder in a page that is no slot, one below an area, one beside: free', $refused(fn () => $folders()->rename(5, 'Archiv')) === '' && $refused(fn () => $folders()->rename(6, 'Alt')) === '' && $refused(fn () => $folders()->rename(7, 'Dateien')) === '');
check('E. the same path in another partition: free', $refused(fn () => $folders()->rename(10, 'Bühne')) === '' && $refused(fn () => $folders()->move(9, 7)) === '');
check('E. an empty area is deleted and comes back', $refused(fn () => $folders()->delete(6)) === '' && $refused(fn () => $folders()->delete(4)) === '' && $path((int) ContentAreas::create()->folder('start', 'slider')->getId()) === 'inhalte/start/slider');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "F. A remapped partition\n";
$project(['content' => 'web']);
removeTree($site . '/var/cache');
$reset([[2, 1, 'Webseite', 'webseite', ['key' => 'web', 'delivery_mode' => 'protected']], [3, 2, 'Projekte', 'projekte'], [4, 2, 'Inhalte', 'inhalte']]);
$head = ContentAreas::create()->folder('projekte', 'kopf');
check('F. the page «projekte» takes the folder people made there', $head->getParentId() === 3 && $path((int) $head->getId()) === 'webseite/projekte/kopf');
check('F. … whose name is fixed from now on', str_contains($refused(fn () => $folders()->rename(3, 'Referenzen')), '«projekte»'));
check('F. the partition stays as it was: no new one, no delivery switched, no grant', count($rows()) === 5 && array_column($rows(), 'delivery_mode', 'id')[2] === 'protected' && json_decode((string) file_get_contents($site . '/data/documents/access_control.json'), true) === []);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "G. The health check\n";
$check = new ContentAreasCheck();
check('G. open: the slot and the page that name no folder', $check->isOpen() && str_ends_with($check->label(), 'Seite «start», Bereich «imageText» · Seite «ueber_uns», Bereich «bild»'), $check->label());
$project([], ['start' => [['key' => 'slider', 'type' => 'media-gallery'], ['key' => 'freierText', 'type' => 'text']], 'ueber_uns' => [['key' => 'text', 'type' => 'text']]]);
removeTree($site . '/var/cache');
boot();
check('G. closed: only blocks without a document field have such names', !$check->isOpen(), $check->label());
check('G. registered in the package', in_array(ContentAreasCheck::class, (require $repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php')['projectChecks'], true) && $check->target() === ['backend', 'documents', 'drive', 'list']);

$log = is_file($base . '/php.log') ? (string) file_get_contents($base . '/php.log') : '';
check('G. no PHP warning on the way', $log === '', substr($log, 0, 400));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
