<?php

/**
 * «Video zuordnen» in the Drive (documents.md DMS-VIDEO-TYPE-001, folder-key-bauplan stage 3c, board
 * «Videotyp Drive» V1, V2). What is load-bearing:
 *
 *   (A) the gates: every action is fetched (`#[Fetch]` = the global CSRF gate), POST where it changes
 *       something, ADMIN in the backend config, input only through the Request;
 *   (B) the assignment, pure: the proposal, the person's choice, a fresh file (a free size first, else
 *       in place of a stored one), one file one size, the sentence of an empty size, which plays nothing,
 *       the reason of a file that fits nowhere, the leading file is required;
 *   (C) the way there: the staged upload's command, the folders the upload window stages for, the parsing
 *       of what the browser sends;
 *   (D) a new video through the real Drive controller: the window as rendered, its parts again on a
 *       change, a frame, the token, a refusal, «Übernehmen», the taken name, closing without it;
 *   (E) «Video anpassen»: the stored video in the same window, a size added, a poster after «Übernehmen»,
 *       a stale window, rights;
 *   (F) several types: the select «Videotyp», the choice counts for the type it was made in;
 *   (G) the client: texts as text, no storage, the server's addresses.
 *
 * A temp installation (file persistence, no database, no HTTP server); request, session token and person
 * are fakes. What the browser does with the film (decoding, the frame, the slider) is checked by hand.
 *
 * Run: php tests/run.php dms-video-assign
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-video-assign: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
if (!extension_loaded('gd')) {
    fwrite(STDERR, "dms-video-assign: GD is needed (the posters).\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/TestMp4.php';

use Z77\Core\DI;
use Z77\Core\Http\Response\HtmlResponse;
use Z77\Core\Services\LayoutManager;
use Z77\Core\Services\MessageService;
use Z77\Core\Services\TemplateRenderer;
use Z77\Module\Backend\Ui\Controllers\Documents\DriveController;
use Z77\Module\Dms\Services\ChunkedUploadService;
use Z77\Module\Dms\Ui\ChunkedUploadTrait;
use Z77\Module\Dms\Ui\VideoAssignTrait;
use Z77\Module\Dms\Videos\VideoAssignment;
use Z77\Module\Dms\Videos\VideoType;
use Z77\Shared\Attributes\Fetch;
use Z77\Shared\Attributes\HttpMethod;
use Z77\Shared\ValueObjects\UploadedFile;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — {$got}" : '') . "\n"; }
}

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeTree($path . '/' . $entry);
        }
    }
    @rmdir($path);
}

$source = static fn (string $path): string => (string) file_get_contents($repo . '/packages/' . $path);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. The gates\n";
foreach ([
    [VideoAssignTrait::class, 'videoAction', 'GET'], [VideoAssignTrait::class, 'videoFrameAction', 'POST'],
    [VideoAssignTrait::class, 'videoApplyAction', 'POST'], [VideoAssignTrait::class, 'videoDiscardAction', 'POST'],
    [ChunkedUploadTrait::class, 'chunkStageAction', 'POST'],
] as [$trait, $method, $verb]) {
    $m     = new ReflectionMethod($trait, $method);
    $verbs = array_merge([], ...array_map(static fn (ReflectionAttribute $a): array => $a->newInstance()->methods, $m->getAttributes(HttpMethod::class)));
    check("A. {$method}: fetched, {$verb} only", $m->getAttributes(Fetch::class) !== [] && $verbs === [$verb], json_encode($verbs));
}
$acl = $source('module-backend/src/App/Config/backendConfig.inc.php');
foreach (['chunkStageAction', 'videoAction', 'videoFrameAction', 'videoApplyAction', 'videoDiscardAction'] as $method) {
    check("A. {$method}: ADMIN in the backend config", preg_match("/'{$method}'\\s*=>\\s*AuthRole::ADMIN,/", $acl) === 1);
}
check('A. input only through the Request', !preg_match('/\$_(POST|GET|FILES|SERVER)/', $source('module-dms/src/Ui/VideoAssignTrait.php')));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. The assignment\n";
$slider = ['fit' => 'cover', 'desktop' => ['w' => 1920, 'h' => 800], 'mobile' => ['w' => 720, 'h' => 1280, 'media' => '(max-width: 768px)']];
$cover  = VideoType::fromConfig('slider-video', $slider);
/** One file of the state as VideoTypeService describes it. */
$file = static function (VideoType $type, string $key, int $w, int $h, bool $stored = false): array {
    $fits = [];
    foreach ($type->sizes as $name => $size) {
        $fits[$name] = $size->judgeDimensions($w, $h) === null ? null : "{$w} × {$h}, verlangt mindestens {$size->width} × {$size->height}";
    }

    return ['key' => $key, 'name' => $key . '.mp4', 'w' => $w, 'h' => $h, 'bytes' => 100, 'duration' => 10.0, 'stored' => $stored, 'poster' => null, 'hints' => [], 'fits' => $fits, 'proposed' => $type->sizeFor($w, $h)];
};
$state = static fn (VideoType $type, array $files, array $assigned, ?string $leading = null): array => ['type' => $type, 'files' => array_column($files, null, 'key'), 'assigned' => $assigned, 'leading' => $leading];
$rowsOf = static fn (VideoAssignment $a): array => array_column(array_map(static fn (array $r): array => ['name' => $r['size']->name] + $r, $a->rows()), null, 'name');

$wide  = $file($cover, 'wide', 1920, 1080);
$phone = $file($cover, 'phone', 720, 1280);
$huge  = $file($cover, 'huge', 4000, 4000);
$small = $file($cover, 'small', 640, 360);
$a     = VideoAssignment::of($state($cover, [$wide, $phone], ['desktop' => 'wide', 'mobile' => 'phone']));
check('B. without a choice the server\'s proposal stands', $a->assigned === ['desktop' => 'wide', 'mobile' => 'phone']);
$r = $rowsOf($a);
check('B. … a size offers only the files that fit it', array_keys($r['desktop']['options']) === ['wide'] && array_keys($r['mobile']['options']) === ['phone']);
check('B. … nothing is missing', $r['desktop']['missing'] === null && $r['mobile']['missing'] === null && $r['desktop']['passes'] && !$r['desktop']['required']);
$a = VideoAssignment::of($state($cover, [$wide, $huge], ['desktop' => 'wide', 'mobile' => 'huge']), ['desktop' => 'huge', 'mobile' => 'huge']);
check('B. one file fills one size: the one named first keeps it', $a->assigned === ['desktop' => 'huge'], json_encode($a->assigned));
$a = VideoAssignment::of($state($cover, [$wide, $phone], ['desktop' => 'wide', 'mobile' => 'phone']), ['desktop' => 'phone', 'mobile' => 'gone', 'other' => 'wide']);
check('B. a choice that does not fit, a file that is gone, an unknown size: ignored', $a->assigned === []);
$a = VideoAssignment::of($state($cover, [$wide], ['desktop' => 'wide']));
$r = $rowsOf($a);
check('B. an empty size says only that it is missing; no other file stands in', $r['mobile']['missing'] === 'Grösse Mobile fehlt.' && $r['mobile']['key'] === null && $r['mobile']['file'] === null, (string) $r['mobile']['missing']);
$r = $rowsOf(VideoAssignment::of($state($cover, [$small], [])));
check('B. … without any file the same sentence', $r['desktop']['missing'] === 'Grösse Desktop fehlt.');
$contain = VideoType::fromConfig('tafel', ['fit' => 'contain'] + $slider);
$r = $rowsOf(VideoAssignment::of($state($contain, [$file($contain, 'wide', 1920, 1080)], ['desktop' => 'wide'])));
check('B. … `contain` changes nothing about it', $r['mobile']['missing'] === 'Grösse Mobile fehlt.', (string) $r['mobile']['missing']);
$stored = $file($cover, 'stored:desktop', 1920, 1080, true);
$a      = VideoAssignment::of($state($cover, [$stored, $phone], ['desktop' => 'stored:desktop'], 'desktop'), null, ['phone']);
check('B. a fresh file takes the free size', $a->assigned === ['desktop' => 'stored:desktop', 'mobile' => 'phone'], json_encode($a->assigned));
$a = VideoAssignment::of($state($cover, [$stored, $phone, $wide], ['desktop' => 'stored:desktop', 'mobile' => 'phone'], 'desktop'), null, ['wide']);
$r = $rowsOf($a);
check('B. … else it replaces the stored one, which stays on offer', $a->assigned['desktop'] === 'wide' && $r['desktop']['options']['stored:desktop'] === 'stored:desktop.mp4 (gespeichert)');
check('B. the leading file is required, another size is not', $r['desktop']['required'] && !$r['mobile']['required']);
$misfits = VideoAssignment::of($state($cover, [$wide, $small], ['desktop' => 'wide']))->misfits();
check('B. a file that fits nowhere: the reason of the size of its own orientation', $misfits === [['name' => 'small.mp4', 'reason' => '640 × 360, verlangt mindestens 1920 × 800']], json_encode($misfits, JSON_UNESCAPED_UNICODE));

// ═══════════════════════════════════════════════════════════════════════════════════
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-video-assign-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base . '/in', 0777, true);
register_shutdown_function(static function () use ($base): void {
    removeTree($base);
});
$site = $base . '/site';
realFlowSite($site, $repo, [
    ['id' => 9, 'username' => 'chef', 'name' => 'Max Muster', 'email' => 'max@example.ch', 'password_hash' => 'x', 'roles' => ['superUser'], 'sort_key' => 0],
]);
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n        'Z77\\\\Module\\\\Dms\\\\' => ['sourcePaths' => [ABS_BASE_PATH . '/project-override', \$packages . 'module-dms'], 'assetPaths' => [ABS_BASE_PATH . '/public/assets/dms']],",
    $finder
));
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
file_put_contents($site . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'dms' => array (),", $modules));
$override = $site . '/project-override/src/App/Config';
mkdir($override, 0777, true);
$other = ['fit' => 'cover', 'wide' => ['w' => 1600, 'h' => 900], 'small' => ['w' => 400, 'h' => 300, 'media' => '(max-width: 500px)']];
$write = static fn (string $name, array $front): int|false => file_put_contents("{$override}/{$name}.inc.php", "<?php\nreturn " . var_export(['front' => $front], true) . ";\n");
$write('imageProfilesConfig', ['default' => ['w400' => ['w' => 400]]]);
$write('videoTypesConfig', ['slider-video' => $slider, 'other-video' => $other]);
$write('folderTypesConfig', ['slot' => ['slider-video'], 'wahl' => ['slider-video', 'other-video']]);

$folder = static fn (int $id, ?int $parent, string $name, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
mkdir($site . '/data/documents', 0777, true);
file_put_contents($site . '/data/documents/folders.json', json_encode([
    $folder(1, null, 'Drive', ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'front', ['delivery_mode' => 'public']),
    $folder(3, 2, 'slot'),
    $folder(4, 2, 'wahl'),
    $folder(5, 2, 'frei'),
], JSON_PRETTY_PRINT));
$documentsFile = $site . '/data/documents/documents.json';
file_put_contents($documentsFile, '[]');
file_put_contents($site . '/data/documents/access_control.json', '[]');

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/php.log');

final class VideoAssignFakeAuth
{
    public static int $id = 9;
    public static string $role = 'superUser';

    public function getCurrentUser(): \Z77\Shared\Auth\AuthUser
    {
        return new \Z77\Shared\Auth\AuthUser(['id' => self::$id, 'user_name' => 'user' . self::$id, 'roles' => [self::$role], 'realm' => \Z77\Shared\Auth\AuthUser::REALM_BACKEND]);
    }
}
final class VideoAssignFakeRequest
{
    public static array $get = [];
    public static array $post = [];
    public static array $json = [];
    public static ?UploadedFile $file = null;

    public function getGetParameter(string $name): mixed { return self::$get[$name] ?? null; }
    public function getPostParameter(string $name): mixed { return self::$post[$name] ?? null; }
    public function getJsonBody(): array { return self::$json; }
    public function getUploadedFile(string $field): ?UploadedFile { return $field === 'frame' ? self::$file : null; }
    public function getModule(): string { return 'backend'; }
    public function getGroup(): string { return 'documents'; }
    public function getLanguage(): string { return 'de'; }
    public function isStateless(): bool { return true; }
}
final class VideoAssignFakeCsrf
{
    public function generateEntityToken(string $entity, int|string $id): string { return "token-{$entity}-{$id}"; }
    public function validateEntityToken(string $token, string $entity, int|string $id): bool { return $token === "token-{$entity}-{$id}"; }
    public function getToken(): string { return 'token'; }
}
final class VideoAssignFakeSession
{
    private array $values = [];

    public function get(string $key, mixed $default = null): mixed { return $this->values[$key] ?? $default; }
    public function set(string $key, mixed $value): void { $this->values[$key] = $value; }
    public function remove(string $key): void { unset($this->values[$key]); }
}
/** The backend's Drive controller; only the page around an answer is replaced. */
final class VideoAssignDrive extends DriveController
{
    public array $context = [];
    /** @var list<string> */
    public array $flashes = [];

    public function __construct()
    {
        $drive = $this;
        $this->layoutManager = new class extends LayoutManager {
            public function __construct() {}
            public function addPartials(array|string $partials, ?string $path = null, ?string $nameSpace = null, string $section = 'main', string $level = 'body'): void {}
            public function resolveJsPath(string $file, ?string $nameSpace = null): string { return "/assets/{$file}.js"; }
        };
        $this->messageService = new class ($drive) extends MessageService {
            public function __construct(private VideoAssignDrive $drive) {}
            public function pushFlash(string $type, string $text): void { $this->drive->flashes[] = "{$type}: {$text}"; }
        };
    }

    protected function html(array $context = []): HtmlResponse
    {
        $this->context = $context;

        return (new ReflectionClass(HtmlResponse::class))->newInstanceWithoutConstructor();
    }

    public function call(string $method, mixed ...$args): mixed
    {
        $this->flashes = [];

        return (new ReflectionMethod(DriveController::class, $method))->invoke($this, ...$args);
    }
}
DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('Translator', fn () => new \Z77\Core\Services\Translator(), true)
    ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
    ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ->set('Request', fn () => new VideoAssignFakeRequest(), true)
    ->set('SessionManager', fn () => new VideoAssignFakeSession(), true)
    ->set('CsrfService', fn () => new VideoAssignFakeCsrf(), true)
    ->set('AuthService', fn () => new VideoAssignFakeAuth(), true);
DI::getCacheManager()->setCacheDir($site . '/var/cache');

$n    = 0;
$temp = static function (string $name, string $bytes) use ($base, &$n): UploadedFile {
    $path = $base . '/in/' . (++$n) . '.tmp';
    file_put_contents($path, $bytes);

    return new UploadedFile($name, $path, strlen($bytes));
};
$frame = static function (int $w, int $h) use ($temp): UploadedFile {
    ob_start();
    imagejpeg(imagecreatetruecolor($w, $h), null, 80);

    return $temp('poster.jpg', (string) ob_get_clean());
};
$upload = static function (int $folderId, string $name, string $bytes) use ($temp): string {
    $chunks = ChunkedUploadService::create();
    $id     = $chunks->begin($folderId, $name, strlen($bytes));
    $chunks->append($id, 0, $temp('blob', $bytes), hash('sha256', $bytes));

    return $id;
};
$drive    = new VideoAssignDrive();
$request  = VideoAssignFakeRequest::class;
$private  = static fn (object $o, string $p): mixed => (new ReflectionProperty($o, $p))->getValue($o);
$commands = static fn (object $answer): array => $private($answer, 'commands');
$status   = static fn (object $answer): string => (string) $private($answer, 'status');
$values   = static fn (object $answer): array => (array) $private($answer, 'data');
$row      = static fn (int $id): array => array_column(json_decode((string) file_get_contents($documentsFile), true) ?: [], null, 'id')[$id] ?? [];
$count    = static fn (): int => count(json_decode((string) file_get_contents($documentsFile), true) ?: []);
$waiting  = static fn (): int => count(glob($site . '/data/dms/chunks/*/manifest.json') ?: []);
/** The window for GET parameters: its markup, or '' when none was answered. */
$window = static function (array $get) use ($drive, $request, $commands): array {
    $request::$get  = $get;
    $drive->context = [];
    $answer         = $drive->call('videoAction');
    $html           = $drive->context !== [] ? (new TemplateRenderer('Z77\\Module\\Dms'))->partial('Documents/DriveController/_video', $drive->context) : '';

    return [$html, $commands($answer), $answer];
};
$parts = static function (array $get) use ($window): string {
    [, $commands] = $window($get + ['part' => '1']);

    return implode('', array_column($commands, 'html'));
};
/** The key chosen in the select of a size, null without such a select. */
$chosen = static function (string $html, string $size): ?string {
    if (!preg_match('/<select[^>]*data-video-size="' . $size . '"[^>]*>(.*?)<\/select>/s', $html, $m)) {
        return null;
    }

    return preg_match('/<option value="([^"]*)" selected>/', $m[1], $o) ? $o[1] : 'none';
};

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. The way to the window\n";
$wideBytes  = TestMp4::bytes(1920, 1080, 'wide');
$phoneBytes = TestMp4::bytes(720, 1280, 'phone');
$one        = $upload(3, 'see-1920.mp4', $wideBytes);
$request::$post = ['upload_id' => $one];
$answer = $private($drive->call('chunkStageAction'), 'data');
check('C. the staged upload answers its id and the command for the window, marked `always`', $answer['ok'] === true && $answer['status'] === 'success' && $answer['data'] === ['id' => $one, 'name' => 'see-1920.mp4']
    && $answer['commands'] === [['action' => 'dms-video', 'id' => $one, 'url' => '/backend/documents/drive/video?folder=3', 'always' => true]], json_encode($answer, JSON_UNESCAPED_SLASHES));
check('C. … again the same, nothing is stored', $private($drive->call('chunkStageAction'), 'data') == $answer && $count() === 0);
$request::$post = ['upload_id' => $one, 'doc' => '7', 'region' => 'media-list'];
check('C. … dropped into the window of a stored video: that window, its region', $private($drive->call('chunkStageAction'), 'data')['commands'][0]['url'] === '/backend/documents/drive/video?doc=7&region=media-list');
$request::$post = ['upload_id' => $one, 'region' => '"><script>'];
check('C. … a region that is no plain name is dropped', !str_contains($private($drive->call('chunkStageAction'), 'data')['commands'][0]['url'], 'region'));
$request::$post = [];
check('C. the upload window stages for the folders with a video type only', $drive->call('videoTransport', [['id' => 2], ['id' => 3], ['id' => 4], ['id' => 5]]) === ['videoFolders' => [3, 4], 'folderField' => 'dms-upload-folder']);
$hex = str_repeat('a1', 16);
check('C. upload ids: 32 hex, each once', $drive->call('videoUploads', "{$hex},{$hex},../../x,,ABC") === [$hex] && $drive->call('videoUploads', ['x']) === []);
check('C. the choice: size and key, the first mention wins, a stored key keeps its colon', $drive->call('videoChoice', "mobile:{$hex},desktop:stored:desktop,mobile:zwei,leer:,:x") === ['mobile' => $hex, 'desktop' => 'stored:desktop'] && $drive->call('videoChoice', null) === []);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. A new video\n";
[$html, $cmds] = $window(['folder' => '3', 'uploads' => $one]);
check('D. the window: title, type line, the file in its size, its dimensions', str_contains($html, 'Slider video: Video zuordnen') && str_contains($html, 'Videotyp: Slider video · 1920 × 800, 720 × 1280 · MP4') && $chosen($html, 'desktop') === $one && str_contains($html, '1920 × 1080 · '), substr(strip_tags($html), 0, 300));
check('D. … the missing size as a sentence, nothing on how the page shows it', $chosen($html, 'mobile') === '' && str_contains($html, 'Grösse Mobile fehlt.') && !str_contains($html, 'Desktop-Datei'));
check('D. … the name proposed, no select «Videotyp» for one type', str_contains($html, 'name="name" value="see-1920"') && !str_contains($html, 'id="dms-video-type"'));
check('D. … a stage, large and small, and a tab only for the size with a file; the uploads for the script', substr_count($html, 'data-video-stage="desktop"') === 2 && substr_count($html, 'data-video-stage=') === 2
    && preg_match_all('/data-video-tab="([^"]*)"/', $html, $tabs) === 1 && $tabs[1] === ['desktop'] && substr_count($html, 'data-video-pane=') === 1 && str_contains($html, 'data-uploads="' . $one . '"'));
check('D. … the stage has the shape of the file, not of the size', substr_count($html, '--video-w:1920;--video-h:1080') === 2 && !str_contains($html, '--video-h:800'));
check('D. … nothing says how the website shows the film', !str_contains($html, 'Website'));
preg_match('/<script type="application\/json" data-video-data>(.*?)<\/script>/s', $html, $m);
$config = json_decode($m[1] ?? '', true);
check('D. … addresses and limits come from the server', ($config['urls']['window'] ?? '') === '/backend/documents/drive/video?folder=3' && ($config['folder'] ?? 0) === 3 && array_key_exists('doc', $config) && $config['doc'] === null && $config['frameMax'] > 0);
check('D. … its upload zone stages every file', str_contains($html, 'chunk-stage') && str_contains($html, 'data-upload-transport="dms-chunk"'));
check('D. … the scripts, then the upload component', array_column($cmds, 'action') === ['load-script', 'load-script', 'load-script', 'bind-upload'] && ($cmds[2]['init'] ?? '') === 'dms-video-assign');

$two  = $upload(3, 'see-mobile.mp4', $phoneBytes);
$tiny = $upload(3, 'x<b>.mp4', TestMp4::bytes(640, 360));
foreach ([$two, $tiny] as $id) {
    ChunkedUploadService::create()->stage($id);
}
$all  = "{$one},{$two},{$tiny}";
$html = $parts(['folder' => '3', 'uploads' => $all, 'fresh' => "{$two},{$tiny}", 'shown' => 'slider-video', 'assign' => "desktop:{$one}", 'name' => 'Mein "Film"']);
check('D. two more files: the parts again, the fresh one in the free size', $chosen($html, 'desktop') === $one && $chosen($html, 'mobile') === $two && str_contains($html, 'alle Grössen da'));
check('D. … the name typed meanwhile stays, escaped', str_contains($html, 'value="Mein &quot;Film&quot;"'));
check('D. … the file that fits nowhere with its reason, its name escaped', str_contains($html, '640 × 360') && !str_contains($html, 'x<b>') && str_contains($html, 'nicht gespeichert'));
$html = $parts(['folder' => '3', 'uploads' => $all, 'shown' => 'slider-video', 'assign' => "desktop:{$one}"]);
check('D. a size emptied: it stays empty, its sentence comes from the server', $chosen($html, 'mobile') === '' && str_contains($html, 'Grösse Mobile fehlt'));
$window(['folder' => '5', 'uploads' => $one]);
check('D. a folder without a video type: a message, no window', $drive->context === [] && str_starts_with($drive->flashes[0] ?? '', 'error: '), json_encode($drive->flashes));

$request::$post = ['upload_id' => $one];
$request::$file = $frame(1920, 1080);
check('D. a frame lies beside its file', $status($drive->call('videoFrameAction')) === 'success' && ChunkedUploadService::create()->staged([$one])[$one]['frame'] === true);
$request::$file = $frame(500, 500);
check('D. … one of another shape is refused without a flash', $status($drive->call('videoFrameAction')) === 'error' && $drive->flashes === []);
$request::$file = null;
check('D. … none at all too', $status($drive->call('videoFrameAction')) === 'error');

$apply = static function (array $body) use ($drive, $request): object {
    $request::$json = $body;

    return $drive->call('videoApplyAction');
};
$body = ['folder' => 3, 'entity_csrf' => 'token-folder-3', 'type' => 'slider-video', 'name' => 'See', 'assign' => ['desktop' => $one, 'mobile' => $two], 'second' => 2.4];
check('D. «Übernehmen» with a token of another folder: refused, nothing stored', $status($apply(['entity_csrf' => 'token-folder-5'] + $body)) === 'error' && $count() === 0);
$answer = $apply(['assign' => ['desktop' => $two]] + $body);
check('D. … a file that does not fit: the server refuses it, whatever the window sent', $status($answer) === 'error' && $count() === 0 && str_contains($drive->flashes[0] ?? '', '720 × 1280'), json_encode($drive->flashes, JSON_UNESCAPED_UNICODE));
$answer = $apply($body);
$vid    = (int) ($values($answer)['id'] ?? 0);
check('D. «Übernehmen»: one document with both sizes, the poster and its second', $status($answer) === 'success' && $count() === 1 && $row($vid)['display_name'] === 'See' && isset($row($vid)['variants']['mobile'], $row($vid)['variants']['poster-desktop']) && $row($vid)['video']['posterAt'] === 2.4, json_encode($drive->flashes, JSON_UNESCAPED_UNICODE));
check('D. … the panes follow, the window closes', in_array('close-modal', array_column($commands($answer), 'action'), true) && in_array('replace-html', array_column($commands($answer), 'action'), true) && ($values($answer)['seenAt'] ?? '') === $row($vid)['video']['at']);

$again = $upload(3, 'see-neu.mp4', TestMp4::bytes(1920, 900, 'again'));
ChunkedUploadService::create()->stage($again);
$answer = $apply(['assign' => ['desktop' => $again]] + $body);
check('D. the name is taken: a conflict with its sentence, nothing changed', $status($answer) === 'conflict' && str_contains($values($answer)['message'] ?? '', '«See» gibt es in diesem Ordner schon') && isset($row($vid)['variants']['mobile']));
$answer = $apply(['assign' => ['desktop' => $again], 'overwrite' => 'yes'] + $body);
check('D. … only a real `overwrite: true` replaces', $status($answer) === 'conflict');
$answer = $apply(['assign' => ['desktop' => $again], 'overwrite' => true] + $body);
check('D. … «Überschreiben»: the same document, the whole set is the new one', $status($answer) === 'success' && $values($answer)['id'] === $vid && $count() === 1 && !isset($row($vid)['variants']['mobile']));
check('D. the file that was not used waits', $waiting() === 1);
$request::$json = ['ids' => [$tiny, $one, 'nonsense', ['x']]];
check('D. closing takes it off the server, used and unknown ids are passed over', $status($drive->call('videoDiscardAction')) === 'success' && $waiting() === 0 && $count() === 1);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "E. «Video anpassen»\n";
$seen = static fn (): string => (string) $row($vid)['video']['at'];
[$html] = $window(['doc' => (string) $vid]);
check('E. the stored video in the same window: no name field, no way to drop the leading file', str_contains($html, 'Slider video: Video anpassen') && !str_contains($html, 'name="name"') && $chosen($html, 'desktop') === 'stored:desktop' && !preg_match('/data-video-size="desktop"[^>]*>(?:(?!<\/select>).)*keine Datei/s', $html));
check('E. … it plays from the gated preview', str_contains($html, 'data-url="/backend/documents/document/preview?id=' . $vid . '"') && !str_contains($html, '/media/'));
$add = $upload(3, 'see-handy.mp4', $phoneBytes);
ChunkedUploadService::create()->stage($add);
$html = $parts(['doc' => (string) $vid, 'uploads' => $add, 'fresh' => $add, 'shown' => 'slider-video', 'assign' => 'desktop:stored:desktop']);
check('E. a file dropped into it takes the missing size', $chosen($html, 'mobile') === $add && $chosen($html, 'desktop') === 'stored:desktop');
$old  = $seen();
$body = ['doc' => $vid, 'entity_csrf' => "token-document-{$vid}", 'type' => 'slider-video', 'assign' => ['desktop' => 'stored:desktop', 'mobile' => $add], 'seen_at' => $old, 'second' => 5];
check('E. the token of the folder does not open the document', $status($apply(['entity_csrf' => 'token-folder-3'] + $body)) === 'error');
check('E. a stamp of before: stale, nothing changed, the upload waits', $status($apply(['seen_at' => '2000-01-01 00:00:00'] + $body)) === 'stale' && $seen() === $old && $waiting() === 1);
$answer = $apply($body + ['frames' => 1]);
check('E. «Übernehmen» with posters to come: saved, the window stays', $status($answer) === 'success' && isset($row($vid)['variants']['mobile']) && $commands($answer) === [] && $values($answer)['seenAt'] === $seen());
$post = ['doc' => (string) $vid, 'entity_csrf' => "token-document-{$vid}", 'size' => 'desktop', 'second' => '5', 'seen_at' => $seen(), 'last' => '1'];
$request::$post = $post;
$request::$file = $frame(1920, 900);
$answer = $drive->call('videoFrameAction');
check('E. … the last poster brings the panes and closes it', $status($answer) === 'success' && isset($row($vid)['variants']['poster-desktop']) && (float) $row($vid)['video']['posterAt'] === 5.0 && in_array('close-modal', array_column($commands($answer), 'action'), true), json_encode([$drive->flashes, $row($vid)['video'] ?? null], JSON_UNESCAPED_UNICODE));
$request::$file = $frame(1920, 900);
$answer = $drive->call('videoFrameAction');
check('E. … one that is refused says why and closes it all the same', $status($answer) === 'error' && str_starts_with($drive->flashes[0] ?? '', 'error: Poster nicht geändert: ') && in_array('close-modal', array_column($commands($answer), 'action'), true), json_encode($drive->flashes, JSON_UNESCAPED_UNICODE));
$request::$post = ['entity_csrf' => 'token-folder-3'] + $post;
check('E. … another token: refused', $status($drive->call('videoFrameAction')) === 'error' && $drive->flashes === ['error: Invalid token']);
$request::$post = [];
$request::$file = null;
$doc     = \Z77\Module\Dms\Services\DocumentService::create()->get($vid);
$details = $drive->call('videoDetails', $doc);
check('E. the details: type and files', str_starts_with((string) $details['videoType'], 'Slider video · ') && count($details['videoSizes']) === 2 && $drive->call('videoUrlOf', $doc) === "/backend/documents/drive/video?doc={$vid}", json_encode($details, JSON_UNESCAPED_UNICODE));
[VideoAssignFakeAuth::$id, VideoAssignFakeAuth::$role] = [7, 'editor'];
$window(['doc' => (string) $vid]);
check('E. without `manage`: no entry, no window', $drive->call('videoUrlOf', $doc) === null && $drive->context === []);
check('E. … and no new video in a folder without `write`', $status($apply(['folder' => 3, 'entity_csrf' => 'token-folder-3', 'type' => 'slider-video', 'name' => 'x', 'assign' => []])) === 'error' && $count() === 1);
[VideoAssignFakeAuth::$id, VideoAssignFakeAuth::$role] = [9, 'superUser'];

// ═══════════════════════════════════════════════════════════════════════════════════
echo "F. Several types\n";
$film = $upload(4, 'wahl.mp4', TestMp4::bytes(1920, 1080, 'choice'));
ChunkedUploadService::create()->stage($film);
[$html] = $window(['folder' => '4', 'uploads' => $film]);
check('F. two types fit: the select «Videotyp»', str_contains($html, '<select id="dms-video-type" name="type"') && substr_count($html, '<option value="slider-video"') === 1 && substr_count($html, '<option value="other-video"') === 1);
$html = $parts(['folder' => '4', 'uploads' => $film, 'type' => 'other-video', 'shown' => 'slider-video', 'assign' => "desktop:{$film}"]);
check('F. another type chosen: its sizes, a fresh proposal', $chosen($html, 'wide') === $film && $chosen($html, 'desktop') === null && str_contains($html, 'data-type="other-video"'));
$window(['folder' => '4', 'uploads' => $film, 'type' => 'gibt-es-nicht']);
check('F. a type the folder does not list: refused', $drive->context === []);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "G. The client\n";
$js = $source('module-dms/res/assets/js/documents/video-assign.js');
check('G. no markup from data, no storage, no eval, no foreign address', !preg_match('/innerHTML|outerHTML|insertAdjacentHTML|localStorage|sessionStorage|eval\(|https?:/', $js));
check('G. an upload id is checked before it goes into an address', str_contains($js, '/^[0-9a-f]{32}$/.test(cmd.id)'));
check('G. an attribute the script reads is one the templates write', (static function () use ($js, $source): bool {
    $tpl = $source('module-dms/res/view/templates/Documents/DriveController/_video.tpl.php') . $source('module-dms/res/view/templates/Documents/DriveController/_videoPart.tpl.php');
    preg_match_all('/data-video-[a-z-]+/', $js, $m);
    foreach (array_unique($m[0]) as $name) {
        if (!str_contains($tpl, $name)) {
            echo "       missing: {$name}\n";

            return false;
        }
    }

    return true;
})());
check('G. the poster provider leaves a staged film alone', str_contains($source('module-dms/res/assets/js/documents/upload-poster.js'), 'Z77ChunkUpload.stages(file, form)'));

$log = is_file($base . '/php.log') ? (string) file_get_contents($base . '/php.log') : '';
$log = implode("\n", array_filter(explode("\n", $log), static fn (string $line): bool => trim($line) !== '' && !str_contains($line, 'media guard written')));
check('nothing else was written to the PHP error log', $log === '', substr($log, 0, 600));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
