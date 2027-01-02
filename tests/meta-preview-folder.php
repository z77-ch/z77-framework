<?php

/**
 * The one folder of the SEO preview pictures, its image type and the picker's way in
 * (metadata.md META-PREVIEW-IMAGE-001, meta-preview-image-bauplan §3.3), through the real services and the
 * real backend on a temp installation (file persistence, no database). What is load-bearing:
 *
 *   (A) the built-in type and list: JPG 1200 × 630, the size alone is the project's and taken strictly, the
 *       two names are refused in the project's own files, a remapped partition takes both along, and an
 *       installation that configured nothing gets no health line from it;
 *   (B) the folder: a constant path, found by slug, made by `open()` only and for an admin only; a fresh
 *       partition is public, an existing one stays as it is;
 *   (C) the guard: nobody renames or moves it; its list cannot be assigned away;
 *   (D) the picker: `place=seo-preview` is all a request says; no GET makes anything, a folder, a slot or an
 *       area beside it is not read, an unknown place is refused by every action, the first upload or copy
 *       makes the folder and is computed as the type; an editor reads and stores nothing there.
 *
 * Run: php tests/run.php meta-preview-folder
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "meta-preview-folder: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
if (!extension_loaded('gd')) {
    fwrite(STDERR, "meta-preview-folder: GD is needed (the pictures are computed).\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/TestPng.php';
require_once __DIR__ . '/support/TestMp4.php';

use Z77\Core\DI;
use Z77\Module\Dms\Content\AreaRefused;
use Z77\Module\Dms\Images\ImageProfileRegistry;
use Z77\Module\Dms\Places\PlaceFamilies;
use Z77\Module\Dms\Seo\PreviewFolder;
use Z77\Module\Dms\Services\FolderChangeRefused;
use Z77\Module\Dms\Services\FolderService;
use Z77\Module\Dms\Types\FolderRules;
use Z77\Module\Dms\Types\FolderTypeRegistry;
use Z77\Shared\Auth\AuthUser;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — {$got}" : '') . "\n"; }
}

final class PreviewFakeAuth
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
        ->set('AuthService', fn () => new PreviewFakeAuth(), true);
    DI::getCacheManager()->setCacheDir(ABS_BASE_PATH . '/var/cache');
}

$base   = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-meta-preview-folder-' . getmypid() . '-' . bin2hex(random_bytes(3));
$server = null;
register_shutdown_function(static function () use ($base, &$server): void {
    if (is_resource($server)) {
        proc_terminate($server);
        for ($i = 0; $i < 20 && proc_get_status($server)['running']; $i++) {
            usleep(100_000);
        }
    }
    removeTree($base);
});
$site = $base . '/site';
mkdir($site, 0777, true);
$hash = password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]);
realFlowSite($site, $repo, [
    ['id' => 7, 'username' => 'adina', 'name' => 'Adina Muster', 'email' => 'adina.muster@example.ch', 'password_hash' => $hash, 'roles' => ['admin'], 'sort_key' => 1],
    ['id' => 6, 'username' => 'eddi', 'name' => 'Eddi Muster', 'email' => 'eddi.muster@example.ch', 'password_hash' => $hash, 'roles' => ['editor'], 'sort_key' => 2],
]);
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n        'Z77\\\\Module\\\\Dms\\\\' => ['sourcePaths' => [ABS_BASE_PATH . '/project-override', \$packages . 'module-dms'], 'assetPaths' => [ABS_BASE_PATH . '/public/assets/dms']],",
    $finder
));
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
file_put_contents($site . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'dms' => array (),", $modules));
mkdir($site . '/public/assets/dms/js/documents', 0777, true);
foreach (glob($repo . '/packages/module-dms/res/assets/js/documents/*.js') ?: [] as $asset) {
    copy($asset, $site . '/public/assets/dms/js/documents/' . basename($asset));
}
$override = $site . '/project-override/src/App/Config';
mkdir($override, 0777, true);
/** The project's own DMS files; `dmsConfig` is the package's with $dms on top and $without left out. */
$project = static function (array $dms = [], array $profiles = [], array $lists = [], array $without = []) use ($override, $repo, $site): void {
    file_put_contents($override . '/dmsConfig.inc.php', "<?php\nreturn array_diff_key(array_replace(require " . var_export($repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php', true)
        . ', ' . var_export($dms, true) . '), ' . var_export(array_flip($without), true) . ");\n");
    file_put_contents($override . '/imageProfilesConfig.inc.php', "<?php\nreturn " . var_export($profiles, true) . ";\n");
    file_put_contents($override . '/folderTypesConfig.inc.php', "<?php\nreturn " . var_export($lists, true) . ";\n");
    removeTree($site . '/var/cache');
    boot();
};

mkdir($site . '/data/documents', 0777, true);
$foldersFile = $site . '/data/documents/folders.json';
$docsFile    = $site . '/data/documents/documents.json';
$aclFile     = $site . '/data/documents/access_control.json';
$reset = static function (array $folders = [], array $aces = [], array $docs = []) use ($foldersFile, $docsFile, $aclFile): void {
    $folder = static fn (int $id, ?int $parent, string $name, string $slug, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => $slug, 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
    file_put_contents($foldersFile, json_encode([$folder(1, null, 'Drive', 'drive', ['key' => 'drive', 'system' => true]), ...array_map(static fn (array $f): array => $folder(...$f), $folders)], JSON_PRETTY_PRINT));
    file_put_contents($docsFile, json_encode($docs));
    file_put_contents($aclFile, json_encode(array_map(
        static fn (array $a, int $i): array => ['id' => $i + 1, 'resource_type' => 'folder', 'resource_id' => $a[0], 'subject_type' => 'role', 'subject_id' => $a[1], 'rights' => $a[2]],
        $aces,
        array_keys($aces)
    )));
    boot();
};
$rows  = static fn (): array => json_decode((string) file_get_contents($foldersFile), true);
$docs  = static fn (): array => json_decode((string) file_get_contents($docsFile), true) ?: [];
$rowOf = static fn (int $id): array => array_column($docs(), null, 'id')[$id] ?? [];
$path  = static function (int $id) use ($rows): string {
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
    } catch (AreaRefused | FolderChangeRefused | \InvalidArgumentException $e) {
        return $e->getMessage();
    } catch (\Throwable $e) {
        return $e::class . ': ' . $e->getMessage();
    }
};

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/php.log');
$reset();
$project();

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. The type and the list\n";
$type = ImageProfileRegistry::fromConfig()->get('seo', 'preview');
check('A. without a word in the project: «Vorschaubild», JPG, one size 1200 × 630, quality 80', $type !== null && $type->isImageType() && $type->label() === 'Vorschaubild' && $type->format === 'jpg'
    && $type->quality === ['jpg' => 80] && count($type->variants) === 1 && $type->largest()->width === 1200 && $type->largest()->height === 630);
$list = FolderTypeRegistry::fromConfig()->listFor('seo', ['vorschaubilder']);
check('A. the folder takes this one type and nothing else', $list !== null && array_keys($list->imageTypes) === ['preview'] && $list->videoTypes === [] && $list->passTypes === []);
check('A. the partition and its other folders have no list', FolderTypeRegistry::fromConfig()->listFor('seo', []) === null && FolderTypeRegistry::fromConfig()->listFor('seo', ['anderes']) === null);
check('A. … nor the same path in another partition', FolderTypeRegistry::fromConfig()->listFor('front', ['vorschaubilder']) === null && ImageProfileRegistry::fromConfig()->get('front', 'preview') === null);
check('A. it is no image type of the project: the health check asks for nothing', !ImageProfileRegistry::fromConfig()->hasImageType());

$project(['previewImageSize' => ['w' => 1600, 'h' => 900]]);
$type = ImageProfileRegistry::fromConfig()->get('seo', 'preview');
check('A. the project\'s size, the rest unchanged', $type->largest()->width === 1600 && $type->largest()->height === 900 && $type->format === 'jpg' && $type->quality === ['jpg' => 80]);
$project([], [], [], ['previewImageSize']);
check('A. a project file without the key: 1200 × 630', ImageProfileRegistry::fromConfig()->get('seo', 'preview')->largest()->width === 1200);
foreach (['one side' => ['w' => 1200], 'a string' => ['w' => '1200', 'h' => 630], 'zero' => ['w' => 0, 'h' => 630], 'a third key' => ['w' => 1200, 'h' => 630, 'q' => 90], 'no array' => 1200, 'a list' => [1200, 630]] as $what => $size) {
    $project(['previewImageSize' => $size]);
    check("A. a malformed size throws and names its key: {$what}", str_contains($refused(static fn () => ImageProfileRegistry::fromConfig()), "dmsConfig['previewImageSize']"), $refused(static fn () => ImageProfileRegistry::fromConfig()));
}
$webp = ['format' => 'webp', 'x' => ['w' => 10]];
$project([], ['seo' => ['preview' => $webp]]);
check('A. the type cannot be redefined; the sentence names the key for the size', str_contains($refused(static fn () => ImageProfileRegistry::fromConfig()), 'previewImageSize'));
$project([], ['seo' => ['eigenes' => $webp], 'front' => ['preview' => $webp]], ['seo' => ['*' => ['eigenes'], 'logos' => ['eigenes']]]);
check('A. the project\'s other types there, and its own `preview` elsewhere, are free', ImageProfileRegistry::fromConfig()->names('seo') === ['eigenes', 'preview'] && ImageProfileRegistry::fromConfig()->get('front', 'preview')->format === 'webp' && ImageProfileRegistry::fromConfig()->hasImageType());
check('A. … a `*` of the project does not reach the folder', array_keys(FolderTypeRegistry::fromConfig()->listFor('seo', ['vorschaubilder'])->imageTypes) === ['preview'] && array_keys(FolderTypeRegistry::fromConfig()->listFor('seo', ['logos'])->imageTypes) === ['eigenes']);
$project([], ['seo' => ['eigenes' => $webp]], ['seo' => ['vorschaubilder' => ['eigenes']]]);
check('A. the folder\'s list cannot be redefined', str_contains($refused(static fn () => FolderTypeRegistry::fromConfig()), 'preview pictures'), $refused(static fn () => FolderTypeRegistry::fromConfig()));
$project(['moduleFolders' => ['seo' => 'web']]);
check('A. a remapped partition takes type and list along', ImageProfileRegistry::fromConfig()->get('web', 'preview') !== null && ImageProfileRegistry::fromConfig()->get('seo', 'preview') === null && FolderTypeRegistry::fromConfig()->listFor('web', ['vorschaubilder']) !== null);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. The folder\n";
$project();
$reset();
$preview = static fn (): PreviewFolder => PreviewFolder::create();
foreach (['a name' => ['start', null], 'a part' => ['', 'slider'], 'a way up' => ['../content', null]] as $what => $names) {
    $got = [$refused(fn () => $preview()->look(...$names)), $refused(fn () => $preview()->find(...$names)), $refused(fn () => $preview()->open(...$names))];
    check("B. it takes no name — {$what}: refused by all three", $got === array_fill(0, 3, 'Der Ordner der Vorschaubilder hat keine Bereiche.'), json_encode($got, JSON_UNESCAPED_UNICODE));
}
$place = $preview()->look();
check('B. looking and finding make nothing, not even the partition', $place->folder === null && $preview()->find() === null && count($rows()) === 1);
check('B. … and say where it will stand', $place->partition === 'seo' && $place->path === ['vorschaubilder'] && $place->missing === ['SEO', 'vorschaubilder'] && $place->deliveryMode === 'public');
foreach ([['editor'], ['member'], []] as $roles) {
    PreviewFakeAuth::$roles = $roles;
    $reset();
    $place = $preview()->look();
    check('B. role ' . json_encode($roles) . ': reads nothing there, makes nothing', !$place->mayRead && !$place->mayMake && $preview()->open() === null && count($rows()) === 1);
}
PreviewFakeAuth::$roles = ['admin'];
$reset();
$made = $preview()->open();
check('B. an admin on a new installation: seo/vorschaubilder', $made !== null && $path((int) $made->getId()) === 'seo/vorschaubilder' && count($rows()) === 3, json_encode(array_column($rows(), 'slug')));
$root = array_values(array_filter($rows(), static fn (array $f): bool => ($f['key'] ?? null) === 'seo'))[0] ?? [];
check('B. the fresh partition «SEO»: public, admins manage, nobody else', ($root['name'] ?? '') === 'SEO' && ($root['delivery_mode'] ?? '') === 'public'
    && array_column(json_decode((string) file_get_contents($aclFile), true), 'rights', 'subject_id') === ['admin' => 'manage']);
check('B. asked again: the same folder, once', $preview()->open()?->getId() === $made->getId() && $preview()->find()?->getId() === $made->getId() && count($rows()) === 3);
check('B. what it says about its files', array_keys(FolderRules::create()->of((int) $made->getId())->list?->imageTypes ?? []) === ['preview']);
PreviewFakeAuth::$roles = ['superUser'];
$reset([[2, 1, 'Suche', 'suche', ['key' => 'seo', 'delivery_mode' => 'protected']], [3, 2, 'vorschaubilder', 'alt'], [4, 2, 'Bilder', 'vorschaubilder']]);
check('B. found by slug, not by name; an existing partition stays as people set it', $preview()->open()?->getId() === 4 && count($rows()) === 4 && array_column($rows(), 'delivery_mode', 'id')[2] === 'protected' && json_decode((string) file_get_contents($aclFile), true) === []);
check('B. the families are a closed list', PlaceFamilies::of('seo-preview') instanceof PreviewFolder && PlaceFamilies::of('seo') === null && PlaceFamilies::of('') === null && PlaceFamilies::of(PreviewFolder::class) === null);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. The guard\n";
$reset([[2, 1, 'SEO', 'seo', ['key' => 'seo']], [3, 2, 'vorschaubilder', 'vorschaubilder'], [4, 2, 'logos', 'logos'], [5, 1, 'Kunden', 'kunden'], [6, 5, 'vorschaubilder', 'vorschaubilder'], [7, 3, 'alt', 'alt']]);
$folders  = static fn (): FolderService => FolderService::create();
$sentence = 'Dieser Ordner gehört zu den Vorschaubildern der Metadaten. Sein Name und sein Platz sind fest.';
check('C. not renamed, also empty, also by a super user', $refused(fn () => $folders()->rename(3, 'Bilder')) === $sentence, $refused(fn () => $folders()->rename(3, 'Bilder')));
check('C. not moved', $refused(fn () => $folders()->move(3, 5)) === $sentence);
check('C. nothing was written', array_column($rows(), 'slug', 'id')[3] === 'vorschaubilder' && array_column($rows(), 'parent_id', 'id')[3] === 2);
check('C. beside it, below it and the same name elsewhere: free', $refused(fn () => $folders()->rename(4, 'Zeichen')) === '' && $refused(fn () => $folders()->rename(7, 'Archiv')) === '' && $refused(fn () => $folders()->rename(6, 'Fotos')) === '');
check('C. another type cannot be assigned to it', str_contains($refused(fn () => $folders()->setProfile(3, 'preview')), 'nicht hier'));
check('C. deleted when empty, and made again', $refused(fn () => $folders()->delete(7)) === '' && $refused(fn () => $folders()->delete(3)) === '' && $preview()->find() === null && $path((int) $preview()->open()?->getId()) === 'seo/vorschaubilder');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. The picker\n";
// Webseite: public, readable for both; a picture that fits, one that is too small.
$blob = static function (int $id, int $folder, string $slug, int $w, int $h) use ($site): array {
    $bytes = TestPng::bytes($w, $h);
    mkdir("{$site}/data/blobs/0/{$id}", 0777, true);
    file_put_contents("{$site}/data/blobs/0/{$id}/orig.png", $bytes);
    file_put_contents("{$site}/data/blobs/0/{$id}/s.png", TestPng::bytes(60, 40));

    return ['id' => $id, 'folder_id' => $folder, 'display_name' => "{$slug}.png", 'original_name' => "{$slug}.png", 'ext' => 'png', 'mime_type' => 'image/png', 'kind' => 'image',
        'size_bytes' => strlen($bytes), 'checksum' => hash('sha256', $bytes), 'active' => true, 'slug' => $slug, 'sort_key' => $id, 'width' => $w, 'height' => $h, 'transparent' => false,
        'variants' => ['s' => ['w' => 60, 'h' => 40, 'bytes' => 100, 'ext' => 'png']]];
};
$reset([[2, 1, 'Webseite', 'webseite', ['key' => 'web', 'delivery_mode' => 'public']]], [[2, 'admin', 'write'], [2, 'editor', 'write']], [$blob(100, 2, 'haus', 1300, 700), $blob(101, 2, 'klein', 300, 200)]);

$probe = stream_socket_server('tcp://127.0.0.1:0');
$port  = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
fclose($probe);
mkdir($base . '/sessions');
$server = proc_open(
    [PHP_BINARY, '-d', 'apc.enabled=0', '-d', 'opcache.enable=0', '-d', 'session.save_path=' . $base . '/sessions', '-d', 'display_errors=0', '-d', 'log_errors=1',
     '-S', "127.0.0.1:{$port}", '-t', $site . '/public', $site . '/router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $base . '/server.log', 'w'], 2 => ['file', $base . '/server.log', 'a']],
    $serverPipes,
    $site
);
$deadline = microtime(true) + 10;
do {
    usleep(100_000);
    $sock = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2);
} while ($sock === false && microtime(true) < $deadline);
if ($sock !== false) {
    fclose($sock);
}

/** One browser: a cookie jar, redirects not followed. */
$browser = static function () use ($port): Closure {
    $cookies = [];

    return static function (string $path, array|string|null $post = null, array $headers = []) use (&$cookies, $port): array {
        $head = $headers;
        if ($cookies !== []) {
            $head[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v) => "{$k}={$v}", array_keys($cookies), $cookies));
        }
        $opts = ['ignore_errors' => true, 'timeout' => 60, 'follow_location' => 0, 'max_redirects' => 0, 'method' => $post === null ? 'GET' : 'POST'];
        if (is_array($post)) {
            $head[] = 'Content-Type: application/x-www-form-urlencoded';
            $post   = http_build_query($post);
        }
        if ($post !== null) {
            $opts['content'] = $post;
        }
        $opts['header'] = implode("\r\n", $head);
        $body   = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, stream_context_create(['http' => $opts]));
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            } elseif (preg_match('/^set-cookie:\s*([^=]+)=([^;]*)/i', $line, $c)) {
                $cookies[$c[1]] = $c[2];
            }
        }

        return [$status, $body];
    };
};
$login = static function (string $user) use ($browser): array {
    $b = $browser();
    preg_match('/name="csrf_token" value="([^"]+)"/', $b('/login')[1], $m);
    $b('/backend/system/login/login', ['csrf_token' => $m[1] ?? '', 'username' => $user, 'password' => 'Passwort-Sehr-Lang-1']);
    [$s, $page] = $b('/backend/system/dashboard/overview');
    preg_match('/name="csrf-token" content="([^"]+)"/', $page, $t);

    return [$b, ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . ($t[1] ?? '')], $s];
};
[$adina, $asAdina, $st] = $login('adina');
[$eddi, $asEddi, $se]   = $login('eddi');
check('D. two real logins', $st === 200 && $se === 200, "{$st} {$se}");

$drive  = '/backend/documents/drive/';
$words  = static fn (string $html): string => (string) preg_replace('/\s+/', ' ', strip_tags($html));
$json   = static fn (array $answer): array => (array) json_decode($answer[1], true);
$names  = static fn (array $env): array => array_column($env['commands'] ?? [], 'action');
$upload = static function (Closure $who, array $headers, array $fields, string $filename, string $bytes) use ($drive, $json): array {
    $boundary = 'z77' . bin2hex(random_bytes(8));
    $body     = '';
    foreach ($fields as $name => $value) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
    }
    $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"files[]\"; filename=\"{$filename}\"\r\nContent-Type: application/octet-stream\r\n\r\n{$bytes}\r\n--{$boundary}--\r\n";

    return $json($who($drive . 'pick-upload', $body, [...$headers, "Content-Type: multipart/form-data; boundary={$boundary}"]));
};
$q    = ['target' => 'pic', 'place' => 'seo-preview', 'accept' => 'image', 'label' => 'Vorschaubild', 'public' => '1'];
$gone = static fn (): bool => count($rows()) === 2 && count($docs()) === 2;
$byPlace = static fn (string $html): bool => str_contains($html, 'name="place" value="seo-preview"') && !str_contains($html, 'name="slot"') && !str_contains($html, 'name="area"') && !str_contains($html, 'name="root"')
    && !str_contains($html, 'name="folder"') && preg_match('/[?&;](slot|area|root|folder)=/', $html) === 0;

[$s, $html] = $adina($drive . 'pick-area?' . http_build_query($q), null, $asAdina);
check('D. «Auswählen …» on a new installation: the window stands and nothing is made', $s === 200 && str_contains($html, 'data-window-title="Vorschaubild auswählen"') && $gone(), "{$s} " . substr($words($html), 0, 300));
check('D. … the place it will have, the type, both tabs, the switch, no tree', str_contains($words($html), 'SEO › vorschaubilder') && str_contains($words($html), 'Bildtyp: Vorschaubild · 1200 × 630 · JPG')
    && str_contains($html, '>Hochladen</a>') && str_contains($html, '>Aus dem Drive</a>') && str_contains($html, 'name="adjust_each"') && !str_contains($html, 'dms-pick__tree'), substr($words($html), 0, 500));
check('D. … it carries the place and no folder', $byPlace($html));
[, $forged] = $adina($drive . 'pick-area?' . http_build_query($q + ['slot' => '2', 'folder' => '2', 'root' => 'web', 'area' => 'start', 'area_slot' => 'slider']), null, $asAdina);
check('D. a slot, folder, root and area beside it change nothing', $byPlace($forged) && str_contains($words($forged), 'SEO › vorschaubilder') && $gone(), substr($words($forged), 0, 300));
[, $html] = $adina($drive . 'pick?' . http_build_query($q + ['view' => 'drive', 'adjust_each' => '1']), null, $asAdina);
check('D. «Aus dem Drive»: what fits 1200 × 630, the switch too, nothing made', str_contains($html, 'zoom-100"') && !str_contains($html, 'zoom-101"') && str_contains($html, 'name="adjust_each"') && $gone(), substr($words($html), 0, 300));

foreach (['unknown' => 'seo', 'empty' => '', 'a path' => '../web'] as $what => $name) {
    $bad  = ['place' => $name, 'slot' => '2', 'folder_id' => '2', 'area' => 'start'] + $q;
    $html = $adina($drive . 'pick-area?' . http_build_query($bad), null, $asAdina)[1];
    $envs = [
        'upload' => $upload($adina, $asAdina, $bad, 'a.png', TestPng::bytes(1300, 700)),
        'copy'   => $json($adina($drive . 'pick-copy', $bad + ['doc' => '100'], $asAdina)),
        'choice' => $json($adina($drive . 'pick', $bad + ['doc' => '100'], $asAdina)),
    ];
    $open = array_keys(array_filter($envs, static fn (array $e): bool => ($e['status'] ?? '') === 'success' || in_array('set-value', $names($e), true)));
    check("D. another place — {$what}: refused by the window and every action, nothing made", str_contains($html, 'Ablageort nicht gefunden.') && !str_contains($html, '<form') && $open === [] && $gone(), implode(' ', $open) . ' ' . json_encode($envs, JSON_UNESCAPED_UNICODE));
}
$html = $eddi($drive . 'pick-area?' . http_build_query($q), null, $asEddi)[1];
$env  = $upload($eddi, $asEddi, $q, 'a.png', TestPng::bytes(1300, 700));
$copy = $json($eddi($drive . 'pick-copy', $q + ['doc' => '100'], $asEddi));
check('D. an editor: no place, no upload, no copy, nothing made', str_contains($html, 'Ablageort nicht gefunden.') && !str_contains($html, '<form') && ($env['status'] ?? '') === 'error' && ($copy['status'] ?? '') !== 'success' && $gone(), json_encode([$env, $copy], JSON_UNESCAPED_UNICODE));
foreach (['a PDF' => ['a.pdf', "%PDF-1.4\n" . str_repeat('x', 91)], 'a film' => ['a.mp4', TestMp4::bytes(550, 800, 'x')]] as $what => [$file, $bytes]) {
    $env = $upload($adina, $asAdina, $q, $file, $bytes);
    check("D. {$what}: refused, no folder made", ($env['status'] ?? '') === 'error' && $gone(), json_encode($env, JSON_UNESCAPED_UNICODE));
}
$adina($drive . 'pick-copy', $q + ['doc' => '100'], ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest']);
check('D. without the token nothing is made', $gone());

$env = $upload($adina, $asAdina, $q + ['folder_id' => '2', 'slot' => '2'], 'titel.png', TestPng::bytes(1400, 800));
$id  = (int) ($env['data']['id'] ?? 0);
$row = $rowOf($id);
check('D. the first upload makes the folder and lies there, whatever folder it names', ($env['status'] ?? '') === 'success' && $path((int) ($row['folder_id'] ?? 0)) === 'seo/vorschaubilder' && count($rows()) === 4, json_encode($env, JSON_UNESCAPED_UNICODE));
$og = array_intersect_key($row['variants']['og'] ?? [], ['w' => 1, 'h' => 1, 'ext' => 1]);
check('D. … computed as the type: a JPG of 1200 × 630', ($row['profile'] ?? '') === 'preview' && $og == ['w' => 1200, 'h' => 630, 'ext' => 'jpg'], json_encode($row['variants'] ?? null));
check('D. … chosen at once by the script', in_array('dms-pick-fresh', $names($env), true));
$env = $json($adina($drive . 'pick', $q + ['doc' => (string) $id], $asAdina));
check('D. the choice closes the picker and fills the field', array_slice($names($env), 0, 2) === ['close-modal', 'set-value'], json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $json($adina($drive . 'pick', $q + ['doc' => '100'], $asAdina));
check('D. … not with a picture of another folder', !in_array('set-value', $names($env), true));
$env = $json($adina($drive . 'pick-copy', $q + ['doc' => '100'], $asAdina));
$cp  = (int) ($env['data']['id'] ?? 0);
check('D. «Übernehmen»: a copy in the folder, chosen; the original stays', $cp > 101 && ($rowOf($cp)['folder_id'] ?? 0) === ($row['folder_id'] ?? 1) && ($rowOf($cp)['profile'] ?? '') === 'preview' && ($rowOf(100)['folder_id'] ?? 0) === 2 && in_array('set-value', $names($env), true), json_encode($env, JSON_UNESCAPED_UNICODE));
[, $html] = $adina($drive . 'pick-area?' . http_build_query($q + ['value' => (string) $id]), null, $asAdina);
check('D. opened again on the folder that is there now: still by the place', $byPlace($html) && str_contains($html, 'aria-current') && count($rows()) === 4, substr($words($html), 0, 300));
$html = $eddi($drive . 'pick-area?' . http_build_query($q), null, $asEddi)[1];
check('D. an editor still sees nothing of it', str_contains($html, 'Ablageort nicht gefunden.') && !str_contains($html, 'titel'));
check('D. no PHP error in the server log', preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', (string) file_get_contents($base . '/server.log')) === 0, substr((string) file_get_contents($base . '/server.log'), -600));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
