<?php

/**
 * The content editor's `document` fields (CLI, temp installation, PHP's built-in server) —
 * media-picker bauplan P2b. What is load-bearing:
 *
 *   (A) the editor (backend popup, fetch): kind `document` is THE media field — its hidden input
 *       carries `data-bf` / `data-bk="document"` and no `name` (only `blocks` is posted), top
 *       level (`media-image`) AND inside the gallery row `<template>` (`data-bf-sub`); object rows
 *       carry ↑ / ↓; the answer loads `documents/media-field` with the editor. «Auswählen …» names
 *       the AREA (CONTENT-AREA-FOLDER-001 stage 3): page and slot, or the document alone without a
 *       blueprint; a new document whose page the server does not know says «Nach dem ersten Speichern wählbar». Opening a form makes no
 *       folder, the first click does: the content partition (module key `content`, «Inhalte», public)
 *       and the area's folder;
 *   (B) the save judges a reference that is NEW in its area through `ContentExtensions::documents()`
 *       (module-dms `ContentDocuments`): a public image of the area's folder is taken; an unknown
 *       id, a PDF, a protected image, one of another folder, one the user may not read and a
 *       protected gallery item are refused with the reason, nothing written. (B2) A page with fixed
 *       areas: each compares its own SET of ids — another order asks nothing, a picture of another
 *       area is refused, a type is asked only where the folder has a list. (D2) A new page: its areas
 *       as soon as the server knows the slug, a second language, a slug changed after the choice;
 *   (C) a reference already STORED is not asked again: a document that turned inactive since
 *       does not block a save, a newly chosen inactive one is refused;
 *   (D) the slot editor (the bare page in the website's iframe): the script on the page, the
 *       field in the form, the same check on its save; the page links the host bundle only, and that
 *       bundle has every rule of «Bild anpassen» / «Video zuordnen», bound to the host (CE-ADJUST-CSS-001);
 *   (E) the content partition is made public ONLY when created (by the picker): a person's later «geschützt»
 *       stays; a project remaps it with `dmsConfig['moduleFolders']` (`content` → an existing
 *       partition), which is used as it is — never switched public.
 *
 * Run: php tests/content-media-editor.php
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "content-media-editor: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/TestPng.php';

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? "\n       got: {$got}" : '') . "\n"; }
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

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-content-media-' . getmypid() . '-' . bin2hex(random_bytes(3));
$site = $base . '/site';
mkdir($base, 0777, true);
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

$hash = password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]);
realFlowSite($site, $repo, [
    ['id' => 9, 'username' => 'chef', 'name' => 'Max Muster', 'email' => 'max.muster@example.ch', 'password_hash' => $hash, 'roles' => ['superUser'], 'sort_key' => 0],
    ['id' => 7, 'username' => 'erna', 'name' => 'Erna Muster', 'email' => 'erna.muster@example.ch', 'password_hash' => $hash, 'roles' => ['admin'], 'sort_key' => 1],
    ['id' => 8, 'username' => 'reto', 'name' => 'Reto Muster', 'email' => 'reto.muster@example.ch', 'password_hash' => $hash, 'roles' => ['editor'], 'sort_key' => 2],
]);
file_put_contents($site . '/config/i18n.inc.php', "<?php\nreturn ['defaultLanguage' => 'de', 'languages' => ['de', 'en']];\n");
// The DMS on the installation, with a project's override of its config (a blueprint, the remap).
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n        'Z77\\\\Module\\\\Dms\\\\' => array_merge_recursive(['sourcePaths' => [" . var_export($site . '/project-override', true) . "]], \$entry('module-dms')),",
    $finder
));
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
file_put_contents($site . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'dms' => array (),", $modules));
/** The project's dmsConfig: the framework's plus a blueprint and $extra; a fresh request reads it. */
$projectConfig = static function (array $extra = []) use ($site, $repo): void {
    @mkdir($site . '/project-override/src/App/Config', 0777, true);
    $extra += ['contentBlueprints' => ['galerie' => [
        ['key' => 'bild', 'type' => 'media-image', 'label' => 'Titelbild'],
        ['key' => 'fotos', 'type' => 'media-gallery', 'label' => 'Fotos'],
    ], 'archiv' => [
        ['key' => 'bild', 'type' => 'media-image', 'label' => 'Titelbild'],
    ], 'schau' => [
        ['key' => 'bild', 'type' => 'media-image', 'label' => 'Titelbild'],
    ], 'start' => [
        ['key' => 'slider', 'type' => 'media-gallery', 'label' => 'Slider'],
        ['key' => 'teasers', 'type' => 'media-gallery', 'label' => 'Teaser'],
        ['key' => 'grossesBild', 'type' => 'media-gallery', 'label' => 'Grosses Bild'],
        ['key' => 'bild', 'type' => 'media-image', 'label' => 'Bild'],
    ]]];
    file_put_contents($site . '/project-override/src/App/Config/dmsConfig.inc.php', "<?php\n\$c = require " . var_export($repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php', true) . ";\n"
        . 'return array_replace($c, ' . var_export($extra, true) . ");\n");
    removeTree($site . '/var/cache');
};
$projectConfig();
// The DMS's published assets (the installer's job on a real installation): the editor resolves
// `documents/media-field` from there.
$assets = $repo . '/packages/module-dms/res/assets';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($assets, FilesystemIterator::SKIP_DOTS)) as $asset) {
    $to = $site . '/public/assets/dms' . str_replace('\\', '/', substr($asset->getPathname(), strlen($assets)));
    if ($asset->isFile()) {
        @mkdir(dirname($to), 0777, true);
        copy($asset->getPathname(), $to);
    }
}

$png  = TestPng::bytes(60, 40);
$pdf  = "%PDF-1.4\n" . str_repeat('x', 91);
$rows = [];
$seed = static function (int $id, int $folder, string $slug, string $ext, string $mime, string $kind, string $bytes, array $extra = []) use ($site, &$rows, $png): void {
    mkdir("{$site}/data/blobs/0/{$id}", 0777, true);
    file_put_contents("{$site}/data/blobs/0/{$id}/orig.{$ext}", $bytes);
    $variants = [];
    if ($kind === 'image') {
        file_put_contents("{$site}/data/blobs/0/{$id}/s.png", $png);
        $variants = ['s' => ['w' => 60, 'h' => 40, 'bytes' => strlen($png), 'ext' => 'png']];
    }
    $rows[] = $extra + ['id' => $id, 'folder_id' => $folder, 'display_name' => "{$slug}.{$ext}", 'original_name' => "{$slug}.{$ext}", 'ext' => $ext, 'mime_type' => $mime,
        'kind' => $kind, 'size_bytes' => strlen($bytes), 'checksum' => hash('sha256', $bytes), 'active' => true, 'slug' => $slug, 'sort_key' => $id, 'variants' => $variants,
        'width' => $kind === 'image' ? 60 : null, 'height' => $kind === 'image' ? 40 : null];
};
$seed(10, 2, 'bild', 'png', 'image/png', 'image', $png);
$seed(11, 2, 'bericht', 'pdf', 'application/pdf', 'pdf', $pdf);
$seed(12, 3, 'intern', 'png', 'image/png', 'image', $png);
$seed(13, 2, 'zweites', 'png', 'image/png', 'image', $png);
$seed(14, 5, 'geheim', 'png', 'image/png', 'image', $png);
$seed(15, 2, 'drittes', 'png', 'image/png', 'image', $png);
$seed(33, 2, 'alter-stand', 'png', 'image/png', 'image', $png, ['kept' => '2026-12-30T08:00:00+00:00']);
foreach ([16, 17, 18, 20, 21, 22, 23, 30, 31, 32, 40] as $id) { // 17 and 18 stay here: stock from before the rule
    $seed($id, 2, 'bild-' . $id, 'png', 'image/png', 'image', $png);
}
mkdir($site . '/data/documents', 0777, true);
$docsFile    = $site . '/data/documents/documents.json';
$foldersFile = $site . '/data/documents/folders.json';
file_put_contents($docsFile, json_encode($rows, JSON_PRETTY_PRINT));
$folder = static fn (int $id, ?int $parent, string $name, ?string $mode = null, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => $mode, 'sort_key' => $id, 'parent_id' => $parent];
file_put_contents($foldersFile, json_encode([
    $folder(1, null, 'Drive', null, ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'Webseite', 'public', ['key' => 'web', 'system' => true]),
    $folder(3, 2, 'Intern', 'protected'),
    $folder(5, 1, 'Geheim', null, ['key' => 'geheim', 'system' => true]),
], JSON_PRETTY_PRINT));
file_put_contents($site . '/data/documents/access_control.json', json_encode([
    ['id' => 1, 'resource_type' => 'folder', 'resource_id' => 2, 'subject_type' => 'user', 'subject_id' => '7', 'rights' => 'write'],
], JSON_PRETTY_PRINT));
$readJson = static fn (string $file): array => json_decode((string) file_get_contents($file), true) ?: [];
$patch    = static function (string $file, int $id, array $fields) use ($readJson, $site): void {
    file_put_contents($file, json_encode(array_map(static fn (array $r): array => (int) $r['id'] === $id ? $fields + $r : $r, $readJson($file)), JSON_PRETTY_PRINT));
    removeTree($site . '/var/cache');
};
$partition = static function (string $key) use ($readJson, $foldersFile): ?array {
    foreach ($readJson($foldersFile) as $row) {
        if (($row['key'] ?? null) === $key) {
            return $row;
        }
    }
    return null;
};

// ── the server ─────────────────────────────────────────────────────────────────────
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
check('built-in server started', $sock !== false);

$browser = static function () use ($port): Closure {
    $cookies = [];
    return static function (string $path, array|string|null $post = null, array $headers = []) use (&$cookies, $port): array {
        $head = $headers;
        if ($cookies !== []) {
            $head[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v) => "{$k}={$v}", array_keys($cookies), $cookies));
        }
        $opts = ['ignore_errors' => true, 'timeout' => 60, 'follow_location' => 0, 'max_redirects' => 0, 'method' => $post === null ? 'GET' : 'POST'];
        if (is_string($post)) {
            $head[] = 'Content-Type: application/json';
            $opts['content'] = $post;
        } elseif ($post !== null) {
            $head[] = 'Content-Type: application/x-www-form-urlencoded';
            $opts['content'] = http_build_query($post);
        }
        $opts['header'] = implode("\r\n", $head);
        $body   = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, stream_context_create(['http' => $opts]));
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { $status = (int) $m[1]; continue; }
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            if (strtolower(trim($name)) === 'set-cookie' && preg_match('/^([^=]+)=([^;]*)/', trim($value), $c)) {
                $cookies[$c[1]] = $c[2];
            }
        }
        return [$status, $body];
    };
};
$login = static function (string $user) use ($browser): array {
    $b = $browser();
    [, $html] = $b('/login');
    preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m);
    $b('/backend/system/login/login', ['csrf_token' => $m[1] ?? '', 'username' => $user, 'password' => 'Passwort-Sehr-Lang-1']);
    [$s, $page] = $b('/backend/system/dashboard/overview');
    preg_match('/name="csrf-token" content="([^"]+)"/', $page, $t);
    return [$b, $t[1] ?? '', $s];
};
[$chef, $chefToken, $st] = $login('chef');
check('a real login (chef)', $st === 200 && $chefToken !== '', (string) $st);
[$erna, $ernaToken] = $login('erna');
[$reto, $retoToken] = $login('reto');

$fetch  = static fn (string $t): array => ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $t];
$get    = static fn (Closure $who, string $t, string $path): array => $who($path, null, $fetch($t));
$post   = static fn (Closure $who, string $t, string $path, array $body): array => $who($path, (string) json_encode($body), $fetch($t));
$json   = static fn (array $answer): array => (array) json_decode($answer[1], true);
/** A new document of $blocks, posted by $who: [answer, saved?]. */
$add = static function (Closure $who, string $t, string $slug, array $blocks) use ($post, $json, $site): array {
    $answer = $post($who, $t, '/backend/content/content/add', ['slug' => $slug, 'title' => 'Seite ' . $slug, 'active' => true, 'blocks' => json_encode($blocks)]);
    return [$answer, ($json($answer)['status'] ?? '') === 'success' && is_file("{$site}/data/content/{$slug}.de.json")];
};
$image   = static fn (string $id): array => ['type' => 'media-image', 'documentId' => $id, 'alt' => 'Ein Bild', 'caption' => '', 'link' => ''];
$gallery = static fn (array $ids): array => ['type' => 'media-gallery', 'items' => array_map(static fn (string $id): array => ['documentId' => $id, 'alt' => 'Bild ' . $id, 'caption' => ''], $ids)];
/** The `<template data-ce-tpl="$type">` of the editor, or ''. */
$template = static function (string $html, string $type): string {
    $at = strpos($html, '<template data-ce-tpl="' . $type . '">');
    if ($at === false) {
        return '';
    }
    $next = strpos($html, '<template data-ce-tpl="', $at + 1);
    return substr($html, $at, $next === false ? null : $next - $at);
};

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(A) the editor\n";
$folders  = static fn (): int => count($readJson($foldersFile));
$linkOf   = static fn (string $area): string => '#data-window-open="/backend/documents/drive/pick-area\?target=dms-mf-[0-9a-f]{8}&amp;' . preg_quote($area, '#') . '&amp;accept=image&amp;label=Bild&amp;public=1"#';
$bySlug   = static function (string $path) use ($readJson, $foldersFile, $partition): int {
    $id = (int) ($partition('content')['id'] ?? -1);
    foreach (explode('/', $path) as $part) {
        $id = (int) (array_values(array_filter($readJson($foldersFile), static fn (array $f): bool => (int) ($f['parent_id'] ?? 0) === $id && $f['slug'] === $part))[0]['id'] ?? -1);
    }
    return $id;
};
/** The click on «Auswählen …» in an area: the window, which makes no folder. */
$click    = static fn (Closure $who, string $t, string $page, ?string $slotKey = null): array
    => $get($who, $t, '/backend/documents/drive/pick-area?' . http_build_query(['target' => 'f1', 'area' => $page, 'area_slot' => $slotKey, 'accept' => 'image', 'label' => 'Bild', 'public' => '1']));
/** One file uploaded in that window: the answer. */
$upload   = static function (string $page, ?string $slotKey, string $name, string $bytes, ?array $as = null, string $public = '1') use (&$reto, &$retoToken, $fetch, $json): array {
    [$who, $t] = $as ?? [$reto, $retoToken];
    $boundary  = 'z77' . bin2hex(random_bytes(8));
    $body      = '';
    foreach (array_filter(['target' => 'f1', 'area' => $page, 'area_slot' => (string) $slotKey, 'accept' => 'image', 'public' => $public], static fn (string $v): bool => $v !== '') as $k => $v) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$k}\"\r\n\r\n{$v}\r\n";
    }
    $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"files[]\"; filename=\"{$name}\"\r\nContent-Type: application/octet-stream\r\n\r\n{$bytes}\r\n--{$boundary}--\r\n";
    return $json($who('/backend/documents/drive/pick-upload', $body, array_merge($fetch($t), ["Content-Type: multipart/form-data; boundary={$boundary}"])));
};
/** An area with its folder: made by a first picture, as a person does it. */
$dirOf    = static function (string $page, ?string $slotKey = null) use ($upload, $bySlug): int {
    static $n = 0;
    $n++;
    $upload($page, $slotKey, "Erstes-{$n}.png", TestPng::bytes(100 + $n, 50));
    return $bySlug($page . ($slotKey !== null ? '/' . $slotKey : ''));
};
$start = $folders();
[$s, $html] = $get($chef, $chefToken, '/backend/content/content/add');
check('the editor opens', $s === 200 && str_contains($html, 'data-ce-editor'), "{$s} " . substr($html, 0, 200));
$tpl  = $template($html, 'media-image');
check('media-image: THE media field, its input with data-bf + data-bk="document" and no name', str_contains($tpl, 'data-media-field ')
    && preg_match('#<input type="hidden" data-bf="documentId" data-bk="document" value="" data-media-field-input>#', $tpl) === 1, substr($tpl, 0, 600));
$gtpl = $template($html, 'media-gallery');
check('a new document has no folder yet: each media field says so and opens nothing, in a list row too', str_contains($tpl, '>Nach dem ersten Speichern wählbar</small>') && str_contains($gtpl, 'Nach dem ersten Speichern wählbar')
    && !str_contains($html, 'data-media-field-pick') && !str_contains($html, 'data-media-field-clear') && !str_contains($html, '/drive/pick'), substr($tpl, 0, 900));
check('kind `url` (media-image › link) is a text input: the browser must not refuse `/contact` (CE-URL-001)', preg_match('#<input type="text" inputmode="url" spellcheck="false" data-bf="link"#', $tpl) === 1
    && !str_contains($html, 'type="url"'), substr($tpl, 0, 900));
check('media-gallery: the row template holds a media field with data-bf-sub', preg_match('#<template data-ce-row-tpl>.*data-bf-sub="documentId" data-bk="document".*data-media-field-input.*</template>#s', $gtpl) === 1, substr($gtpl, 0, 400));
check('… the object row carries ↑ / ↓', str_contains($gtpl, 'data-ce-row-up') && str_contains($gtpl, 'data-ce-row-down'));
$envelope = preg_match('#<script type="application/json" data-z77-envelope>(.*?)</script>#s', $html, $e) === 1 ? (array) json_decode($e[1], true) : [];
$scripts  = array_values(array_filter($envelope['commands'] ?? [], static fn (array $c): bool => ($c['action'] ?? '') === 'load-script'));
$media    = array_values(array_filter($scripts, static fn (array $c): bool => str_contains((string) ($c['src'] ?? ''), '/documents/media-field')))[0] ?? [];
check('the answer loads documents/media-field with the editor (init dms-media-field, the popup body)', ($media['init'] ?? '') === 'dms-media-field'
    && ($media['scope'] ?? '') === '[data-z77-popup-body]' && count($scripts) === 2, json_encode($scripts));

[$answer, $saved] = $add($erna, $ernaToken, 'notiz', []);
check('a free document: saved without blocks', $saved, substr(strip_tags($answer[1]), 0, 300));
$open = static fn (Closure $who, string $t, string $slug): string => $get($who, $t, '/backend/content/content/edit?slug=' . $slug . '&language=de&variant=')[1];
$html = $open($erna, $ernaToken, 'notiz');
check('… now its media fields name the document as their area, no slot, no root', preg_match($linkOf('area=notiz'), $template($html, 'media-image')) === 1 && !str_contains($html, 'root=') && !str_contains($html, '>Nach dem ersten Speichern wählbar</small>'), substr($template($html, 'media-image'), 0, 900));
check('… the row a list clones carries it too', preg_match('#<template data-ce-row-tpl>.*?</template>#s', $template($html, 'media-gallery'), $row) === 1 && preg_match($linkOf('area=notiz'), $row[0]) === 1);

file_put_contents($site . '/data/content/start.de.json', json_encode(['slug' => 'start', 'language' => 'de', 'title' => 'Start', 'active' => true, 'blocks' => []]));
$html  = $open($erna, $ernaToken, 'start');
$cards = [];
foreach (preg_split('/(?=<div class="ce-block )/', $html) ?: [] as $part) {
    if (preg_match('/^<div class="ce-block [^>]*data-key="([^"]+)"/', $part, $m) === 1) {
        $cards[$m[1]] = $part;
    }
}
check('a page with fixed areas: each card its own, the empty row of its list too', array_keys($cards) === ['slider', 'teasers', 'grossesBild', 'bild']
    && preg_match('#<template data-ce-row-tpl>.*?</template>#s', $cards['slider'], $row) === 1 && preg_match($linkOf('area=start&amp;area_slot=slider'), $row[0]) === 1
    && substr_count($cards['teasers'], 'area_slot=teasers') > 0 && !str_contains($cards['teasers'], 'area_slot=slider') && str_contains($cards['bild'], 'area_slot=bild'), implode(',', array_keys($cards)) . ' ' . substr($cards['slider'] ?? '', 0, 900));
check('opening a form makes nothing: no partition, no folder', $partition('content') === null && $folders() === $start, json_encode($partition('content')));

[$s, $html] = $click($reto, $retoToken, 'notiz');
check('the first «Auswählen …», by an EDITOR: the window with its upload, still no partition and no folder', $s === 200 && str_contains($html, 'data-upload=') && str_contains($html, '<strong>notiz</strong>') && $partition('content') === null && $folders() === $start, "{$s} " . substr($html, 0, 300));
$noteDir = $dirOf('notiz');
$content = $partition('content');
$cid     = (int) ($content['id'] ?? 0);
check('his first picture: the content partition («Inhalte», public) and the document\'s folder', $noteDir > 0 && ($content['name'] ?? '') === 'Inhalte'
    && (int) ($content['parent_id'] ?? 0) === 1 && ($content['delivery_mode'] ?? null) === 'public', "{$s} " . json_encode($content));
// The editor role (owner 2026-11-11): the new partition grants `editor` write and `admin`
// manage — role ACEs match by exact name, so each role is granted on its own.
$aces    = $readJson($site . '/data/documents/access_control.json');
$roleAce = static fn (string $role): ?string => (array_values(array_filter($aces, static fn (array $a): bool => ($a['resource_type'] ?? '') === 'folder'
    && (int) ($a['resource_id'] ?? 0) === $cid && ($a['subject_type'] ?? '') === 'role' && ($a['subject_id'] ?? '') === $role))[0] ?? [])['rights'] ?? null;
check('… granted: `editor` write, `admin` manage on the new partition', $roleAce('editor') === 'write' && $roleAce('admin') === 'manage', json_encode($aces));
[, $html] = $click($reto, $retoToken, 'start', 'slider');
check('start › slider: the window names <content>/start/slider before it is there, two tabs, no folder tree', $bySlug('start') === -1 && str_contains($html, 'Inhalte › start › </span><strong>slider</strong>') && str_contains($html, '>In diesem Ordner</a>') && str_contains($html, '>Aus dem Drive</a>')
    && !str_contains($html, 'dms-pick__tree'), substr($html, 0, 400));
$up      = $upload('start', 'slider', 'Redaktor.png', TestPng::bytes(80, 50));
$slider  = $bySlug('start/slider');
$retoDoc = (int) ($up['data']['id'] ?? 0);
$docRow  = static fn (int $id): array => array_values(array_filter($readJson($docsFile), static fn (array $r): bool => (int) $r['id'] === $id))[0] ?? [];
check('… he uploads into it', $slider > 0 && ($up['status'] ?? '') === 'success' && $retoDoc > 0 && (int) ($docRow($retoDoc)['folder_id'] ?? 0) === $slider, json_encode($up));
[$s] = $get($reto, $retoToken, '/backend/documents/document/preview?id=' . $retoDoc . '&variant=s');
check('… and loads its thumbnail (document/preview is EDITOR)', $s === 200, (string) $s);
[$s] = $get($reto, $retoToken, '/backend/documents/drive/list');
check('… the Drive itself stays closed to him', $s !== 200, (string) $s);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(B) the save judges a reference that is new in its area\n";
$teasers = $dirOf('start', 'teasers');
$cover   = $dirOf('start', 'bild');
foreach ([10 => $noteDir, 11 => $noteDir, 13 => $noteDir, 15 => $noteDir, 16 => $noteDir, 20 => $slider, 21 => $slider, 22 => $slider, 23 => $slider, 30 => $teasers, 31 => $teasers, 40 => $cover] as $id => $dir) {
    $patch($docsFile, $id, ['folder_id' => $dir] + ($id === 16 ? ['delivery_mode' => 'protected'] : []));
}
/** The dialog opened and saved: the answer. */
$save = static function (Closure $who, string $t, string $slug, array $blocks) use ($open, $post): array {
    $html = $open($who, $t, $slug);
    preg_match('/name="entity_csrf" value="([^"]+)"/', $html, $c);
    preg_match('/name="entity_hash" value="([^"]+)"/', $html, $h);
    return $post($who, $t, '/backend/content/content/edit?slug=' . $slug . '&language=de&variant=', [
        'entity_csrf' => $c[1] ?? '', 'entity_hash' => $h[1] ?? '', 'title' => 'Titel ' . $slug, 'active' => true, 'blocks' => json_encode($blocks)]);
};
$ok      = static fn (array $answer): bool => ($json($answer)['status'] ?? '') === 'success';
$says    = static fn (array $answer, string $word): bool => !$ok($answer) && str_contains(html_entity_decode($answer[1], ENT_QUOTES), $word);
$stored  = static fn (string $slug): array => $readJson("{$site}/data/content/{$slug}.de.json")['blocks'] ?? [];
$short   = static fn (array $answer): string => substr((string) preg_replace('/\s+/', ' ', strip_tags($answer[1])), 0, 500);

[$answer, $saved] = $add($erna, $ernaToken, 'neu', [$image('10')]);
check('a new free document that names a picture (a crafted post): refused, nothing written', !$saved && $says($answer, 'Den Inhalt «neu» gibt es nicht'), $short($answer));
check('… its form keeps the choice locked', str_contains($answer[1], '>Nach dem ersten Speichern wählbar</small>') && !str_contains($answer[1], 'data-media-field-pick'));
$answer = $save($erna, $ernaToken, 'notiz', [$image('10')]);
check('a public image of the document\'s folder: saved', $ok($answer), $short($answer));
check('… the id stored as the editor sent it', ($stored('notiz')[0]['documentId'] ?? null) === '10', json_encode($stored('notiz')));
foreach ([
    ['an unknown id', [$image('999')], 'nennt kein Dokument, das es gibt (Nr. 999)'],
    ['a PDF', [$image('11')], 'Nr. 11 ist kein Bild'],
    ['a protected image', [$image('16')], 'Nr. 16: Nicht öffentlich (geschützt). Hier sind nur öffentlich ausgelieferte Dokumente wählbar'],
    ['an image of another folder', [$image('17')], 'Nr. 17 liegt nicht im Ordner dieses Feldes'],
    ['an image the user may not read (as if unknown)', [$image('14')], 'nennt kein Dokument, das es gibt (Nr. 14)'],
    ['a gallery with a protected item', [$gallery(['10', '16'])], 'Eintrag 2, «Bild» Nr. 16: Nicht öffentlich (geschützt)'],
] as [$label, $blocks, $message]) {
    $answer = $save($erna, $ernaToken, 'notiz', $blocks);
    check("refused: {$label}, with the reason, nothing written", $says($answer, $message) && ($stored('notiz')[0]['type'] ?? '') === 'media-image', $short($answer));
}
$answer = $save($erna, $ernaToken, 'notiz', [$image('10'), $gallery(['10', '13'])]);
check('a gallery of public images beside it: saved', $ok($answer), $short($answer));
$html = $open($erna, $ernaToken, 'notiz');
check('the editor shows the chosen image (preview, variant s)', str_contains($html, 'src="/backend/documents/document/preview?id=10&amp;variant=s"')
    && preg_match('#data-bf="documentId" data-bk="document" value="10" data-media-field-input#', $html) === 1);

echo "(B2) a page with fixed areas: every area by itself\n";
$page = static fn (array $slider, array $teasers, string $bild = '40', string $old = ''): array => [
    ['key' => 'slider'] + $gallery($slider), ['key' => 'teasers'] + $gallery($teasers),
    ['key' => 'grossesBild'] + $gallery([$old !== '' ? $old : '18']), ['key' => 'bild'] + $image($bild),
];
$old = static fn (array $blocks) => file_put_contents($site . '/data/content/start.de.json', json_encode(['slug' => 'start', 'language' => 'de', 'title' => 'Start', 'active' => true, 'blocks' => $blocks]));
$ids = static fn (string $key): array => array_column((array_values(array_filter($stored('start'), static fn (array $b): bool => ($b['key'] ?? '') === $key))[0] ?? [])['items'] ?? [], 'documentId');
// What was there before the rule: 17 lies in another folder and is the slider's stored picture; 18 is the one of an area whose key is no folder name.
$old($page(['17', '20'], ['30']));
$answer = $save($erna, $ernaToken, 'start', $page(['17', '20', (string) $retoDoc], ['30']));
check('«+ Eintrag» with the uploaded picture; the old stock beside it is not asked', $ok($answer) && $ids('slider') === ['17', '20', (string) $retoDoc], $short($answer));
$answer = $save($erna, $ernaToken, 'start', $page([(string) $retoDoc, '17', '20'], ['30']));
check('rows in another order: saved, nothing asked', $ok($answer) && $ids('slider') === [(string) $retoDoc, '17', '20'], $short($answer));
$answer = $save($erna, $ernaToken, 'start', $page(['17', '17'], ['30']));
check('… a picture from one row to another of the same area, a row gone', $ok($answer) && $ids('slider') === ['17', '17'], $short($answer));
$answer = $save($erna, $ernaToken, 'start', $page(['17'], ['30', '17']));
check('refused: the old picture of the slider in the teasers — an id is known only in its own area', $says($answer, 'Teaser: «Bilder» Eintrag 2, «Bild» Nr. 17 liegt nicht im Ordner dieses Feldes'), $short($answer));
$answer = $save($erna, $ernaToken, 'start', $page(['17', '30'], ['30']));
check('refused: a picture that lies in the folder of the other area', $says($answer, 'Slider: «Bilder» Eintrag 2, «Bild» Nr. 30 liegt nicht im Ordner'), $short($answer));
$answer = $save($erna, $ernaToken, 'start', $page(['17', '30'], ['20']));
check('… two areas that swap theirs: both refused', $says($answer, 'Nr. 30 liegt nicht') && $says($answer, 'Nr. 20 liegt nicht'), $short($answer));
$answer = $save($erna, $ernaToken, 'start', $page(['17'], ['30'], '40', '10'));
check('an area whose key is no folder name: a new picture is refused with that reason', $says($answer, 'Der Bereich «grossesBild» der Seite «start» kann kein Ordner sein'), $short($answer));
check('… nothing of the refused saves was written', $ids('slider') === ['17', '17'] && $ids('teasers') === ['30'] && $ids('grossesBild') === ['18'], json_encode($stored('start')));
$count = $folders();
[$answer, $saved] = $add($erna, $ernaToken, 'galerie', [['key' => 'bild'] + $image('10'), ['key' => 'fotos'] + $gallery(['10'])]);
check('an area nobody has stored anything in: refused, and the save makes no folder', !$saved && $says($answer, 'Titelbild: «Bild» Nr. 10 liegt nicht im Ordner') && $folders() === $count, $short($answer));

// The slot editor's teasers have types from here on: 31 has the type, 30 and 32 have not.
file_put_contents($site . '/project-override/src/App/Config/imageProfilesConfig.inc.php', "<?php\nreturn " . var_export(['content' => ['teaser-bild' => ['format' => 'webp', 't60' => ['w' => 60, 'h' => 40]]]], true) . ";\n");
file_put_contents($site . '/project-override/src/App/Config/folderTypesConfig.inc.php', "<?php\nreturn " . var_export(['content' => ['start/teasers' => ['teaser-bild']]], true) . ";\n");
$patch($docsFile, 31, ['profile' => 'teaser-bild']);
$patch($docsFile, 32, ['folder_id' => $teasers]);
$answer = $save($erna, $ernaToken, 'start', $page(['17'], ['30', '31']));
check('an area with types: a picture of the type is taken, the stored one without it stays', $ok($answer) && $ids('teasers') === ['30', '31'], $short($answer));
$answer = $save($erna, $ernaToken, 'start', $page(['17'], ['30', '32']));
check('… a new one without the type is refused', $says($answer, 'Nr. 32: Kein Typ dieses Ordners'), $short($answer));
$answer = $save($erna, $ernaToken, 'start', $page(['17'], ['30', '33']));
check('… a new KEPT one («Alter Stand») without the type is refused while it lies elsewhere', $says($answer, 'Nr. 33 liegt nicht im Ordner'), $short($answer));
$patch($docsFile, 33, ['folder_id' => $teasers]);
$answer = $save($erna, $ernaToken, 'start', $page(['17'], ['30', '33']));
check('… in the area\'s folder it is accepted, by its mark alone', $ok($answer) && $ids('teasers') === ['30', '33'] && ($docRow(33)['kept'] ?? null) !== null, $short($answer));
$answer = $save($erna, $ernaToken, 'start', $page(['17'], ['30', '32', '33']));
check('… the unkept one beside it is still refused', $says($answer, 'Nr. 32: Kein Typ dieses Ordners') && $ids('teasers') === ['30', '33'], $short($answer));
$answer = $save($erna, $ernaToken, 'start', $page(['17', '22'], ['30']));
check('… an area without types asks for none', $ok($answer), $short($answer));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(C) a stored reference is not asked again\n";
$patch($docsFile, 10, ['active' => false]);
$patch($docsFile, 15, ['active' => false]);
$answer = $save($erna, $ernaToken, 'notiz', [$image('10')]);
check('the stored image turned inactive: another change still saves', $ok($answer), $short($answer));
$answer = $save($erna, $ernaToken, 'notiz', [$image('10'), $image('15')]);
check('… a newly chosen inactive image is refused', $says($answer, 'Nr. 15: Nicht öffentlich (inaktiv)'), $short($answer));
$patch($docsFile, 10, ['active' => true]);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(D) the slot editor (the bare page)\n";
$old($page(['17', '20'], ['30']));
$slotUrl = '/backend/content/content/slot?slug=start&language=de&variant=&slot=slider';
[$s, $slotPage] = $chef($slotUrl);
check('the bare page: the media field script on the page', $s === 200 && preg_match('#<script[^>]+src="[^"]*/documents/media-field[^"]*\.js"#', $slotPage) === 1, $s . ' ' . substr($slotPage, 0, 300));
check('… the host bundle, not the Drive\'s own sheet', preg_match('#<link[^>]+href="[^"]*/base[^"/]*\.css"#', $slotPage) === 1 && preg_match('#<link[^>]+href="[^"]*/dms[^"/]*\.css"#', $slotPage) === 0);
$hostCss  = (string) file_get_contents($repo . '/packages/module-backend/res/assets/css/base.css');
$driveCss = (string) file_get_contents($repo . '/packages/module-dms/res/assets/css/dms.css');
$partials = implode("\n", array_map(static fn (string $name): string => (string) file_get_contents($repo . '/packages/module-dms/res/scss/components/' . $name . '.scss'), ['_image-adjust', '_video-assign']));
$partials = (string) preg_replace(['#/\*.*?\*/#s', '#//[^\n]*#'], '', $partials);
preg_match_all('/\.dms-(?:adjust|video)[a-z_-]*/', $partials, $classes);
$classes  = array_unique($classes[0]);
$missing  = array_filter($classes, static fn (string $class): bool => preg_match('/' . preg_quote($class, '/') . '(?![a-z_-])/', $hostCss) !== 1);
check('… which has every class of «Bild anpassen» / «Video zuordnen»', count($classes) > 30 && $missing === [], implode(' ', $missing));
check('… the Drive\'s sheet has none of them (they would load twice there)', $driveCss !== '' && preg_match('/\.dms-(?:adjust|video)/', $driveCss) === 0);
preg_match_all('/var\((--(?!video-)[a-z-]+)/', $partials, $reads);
$reads    = array_unique($reads[1]);
$bound    = preg_match('/\.be \.dms-adjust,\s*\.be \.dms-video\{([^}]*)\}/', $hostCss, $m) === 1 ? $m[1] : '';
$unbound  = array_filter($reads, static fn (string $token): bool => !str_starts_with($token, '--dms-adjust-') || preg_match('/' . $token . ':\s*var\(--/', $bound) !== 1);
check('… every token they read is their own and bound to the host', $reads !== [] && $unbound === [], implode(' ', $unbound));
check('… the closed dialog core.js copies for them, after the page body', preg_match('#<main[^>]* data-z77-popup>.*</main>.*<dialog class="be-modal" data-z77-popup-pattern>.*data-popup-close.*data-z77-popup-body.*</dialog>#s', $slotPage) === 1
    && preg_match('/ data-z77-popup>/', $slotPage) === 1 && !str_contains($slotPage, 'id="z77-popup"'));
check('… the row\'s field with its image, the row template with an empty field', str_contains($slotPage, 'data-bf-sub="documentId" data-bk="document" value="17" data-media-field-input')
    && preg_match('#<template data-ce-row-tpl>.*data-bf-sub="documentId" data-bk="document" value="" data-media-field-input#s', $slotPage) === 1);
preg_match_all('/data-window-open="([^"]+)"/', $slotPage, $links);
check('… every field on the one area of the slot', count($links[1]) === 3 && array_filter($links[1], static fn (string $u): bool => !str_contains($u, '/drive/pick-area?') || !str_contains($u, 'area=start&amp;area_slot=slider&amp;accept=image')) === [], implode(' ', $links[1]));
$slot = static function (array $items, array $more = []) use ($chef, $chefToken, $post, $gallery, $slotUrl): array {
    [, $html] = $chef($slotUrl);
    preg_match('/name="entity_csrf" value="([^"]+)"/', $html, $c);
    preg_match('/name="entity_hash" value="([^"]+)"/', $html, $h);
    return $post($chef, $chefToken, $slotUrl, ['entity_csrf' => $c[1] ?? '', 'entity_hash' => $h[1] ?? '', 'blocks' => json_encode([['key' => 'slider'] + $gallery($items), ...$more])]);
};
$patch($docsFile, 23, ['delivery_mode' => 'protected']);
$answer = $slot(['17', '23']);
check('slot save with a protected image: refused, the form again, its script with it', $says($answer, 'Nr. 23: Nicht öffentlich') && str_contains($answer[1], 'dms-media-field'), $short($answer));
$answer = $slot(['17', '30']);
check('… with a picture of another area: refused', $says($answer, 'Nr. 30 liegt nicht im Ordner'), $short($answer));
$answer = $slot(['21', '20', '17'], [['key' => 'teasers'] + $gallery(['999'])]);
check('slot save with a new picture of the area and another order: saved, the page told', $ok($answer) && str_contains($answer[1], 'z77:content-saved'), $short($answer));
check('… the slider in the new order, the other areas as they were', $ids('slider') === ['21', '20', '17'] && $ids('teasers') === ['30'] && $ids('grossesBild') === ['18'], json_encode($stored('start')));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(D2) a new page: its areas as soon as the server knows the slug\n";
$lockedText = '>Nach dem ersten Speichern wählbar</small>';
/** The areas the form's fields name, `page/slot`, each once. */
$areasOf = static function (string $html): array {
    preg_match_all('/data-window-open="[^"]*pick-area\?[^"]*?&amp;area=([^&"]*)(?:&amp;area_slot=([^&"]*))?/', $html, $m, PREG_SET_ORDER);
    return array_values(array_unique(array_map(static fn (array $one): string => $one[1] . (isset($one[2]) ? '/' . $one[2] : ''), $m)));
};
$is = static fn (string $slug, string $lang = 'de'): bool => is_file("{$site}/data/content/{$slug}.{$lang}.json");
[, $html] = $get($reto, $retoToken, '/backend/content/content/add?slug=galerie&documentScope=galerie');
check('the empty form knows no slug, and takes none from its address: locked', $areasOf($html) === [] && str_contains($html, $lockedText));
$count = $folders();
[$answer, $saved] = $add($reto, $retoToken, 'galerie', []);
check('step 1, the slug alone: refused for the required pictures; the form names the areas of that page, nothing is locked', !$saved && $says($answer, 'Titelbild: «Bild» darf nicht leer sein')
    && $areasOf($answer[1]) === ['galerie/bild', 'galerie/fotos'] && !str_contains($answer[1], $lockedText) && $folders() === $count, implode(' ', $areasOf($answer[1])));
$one = (int) ($upload('galerie', 'bild', 'Eins.png', TestPng::bytes(81, 50))['data']['id'] ?? 0);
$two = (int) ($upload('galerie', 'fotos', 'Zwei.png', TestPng::bytes(82, 50))['data']['id'] ?? 0);
$gal = [['key' => 'bild'] + $image((string) $one), ['key' => 'fotos'] + $gallery([(string) $two])];
[$answer, $saved] = $add($reto, $retoToken, 'galerie', $gal);
check('step 2, with the pictures uploaded there: the page is created', $one > 0 && $two > 0 && $saved, $short($answer));

$get($reto, $retoToken, '/backend/content/content/list?language=en');
[$answer] = $add($reto, $retoToken, 'galerie', []);
check('its second language: the same areas in the form', !$is('galerie', 'en') && $areasOf($answer[1]) === ['galerie/bild', 'galerie/fotos'], implode(' ', $areasOf($answer[1])));
check('… the same folder', str_contains($click($reto, $retoToken, 'galerie', 'bild')[1], 'Eins.png'));
[$answer] = $add($reto, $retoToken, 'galerie', $gal);
check('… created with the same pictures', $ok($answer) && $is('galerie', 'en'), $short($answer));
[$answer] = $add($reto, $retoToken, 'notiz', [$image('')]);
check('… of a content without a blueprint: its one folder', !$is('notiz', 'en') && $areasOf($answer[1]) === ['notiz'] && !str_contains($answer[1], $lockedText), implode(' ', $areasOf($answer[1])));
$get($reto, $retoToken, '/backend/content/content/list?language=de');

[$answer] = $add($reto, $retoToken, 'archiv', []);
$pic      = (int) ($upload('archiv', 'bild', 'Drei.png', TestPng::bytes(83, 50))['data']['id'] ?? 0);
$dir      = $bySlug('archiv/bild');
$block    = [['key' => 'bild'] + $image((string) $pic)];
[$answer] = $add($reto, $retoToken, 'schau', $block);
check('the slug changed after the choice: refused with a sentence at the field, the form is on the new page', $areasOf($answer[1]) === ['schau/bild'] && $says($answer, 'Nr. ' . $pic . ' liegt nicht im Ordner dieses Feldes. Bitte neu wählen.') && !$is('schau') && !$is('archiv'), $short($answer));
[$answer] = $add($reto, $retoToken, 'irgendwas', $block);
check('… to one that is no page yet: refused, locked, the picture can be taken out', $says($answer, 'kann hier nicht stehen') && !$is('irgendwas') && $areasOf($answer[1]) === [] && str_contains($answer[1], $lockedText) && str_contains($answer[1], 'data-media-field-clear'), $short($answer));
[$answer] = $add($reto, $retoToken, '', $block);
check('… to none: locked', !$ok($answer) && $areasOf($answer[1]) === [], $short($answer));
[$answer] = $add($reto, $retoToken, 'galerie', $gal);
check('… to one that is taken: locked', $says($answer, 'bereits vergeben') && $areasOf($answer[1]) === [], $short($answer));
check('… the picture stays in the folder of the first page', $dir > 0 && (int) ($docRow($pic)['folder_id'] ?? 0) === $dir);
[$answer] = $add($reto, $retoToken, 'archiv', $block);
check('… which takes it when that page is created after all', $ok($answer) && $is('archiv'), $short($answer));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(E) public only when created\n";
$patch($foldersFile, $cid, ['delivery_mode' => 'protected']);
$click($chef, $chefToken, 'notiz');
check('a person set the content partition protected: the picker leaves it so', ($partition('content')['delivery_mode'] ?? null) === 'protected');
$projectConfig(['moduleFolders' => ['content' => 'geheim']]);
$count = $folders();
$open($chef, $chefToken, 'notiz');
check('remapped (`moduleFolders`): opening the form makes nothing', $folders() === $count);
$click($chef, $chefToken, 'notiz');
check('… and so does «Auswählen …»', $folders() === $count);
$upload('notiz', null, 'Im-Tresor.png', TestPng::bytes(99, 50), [$chef, $chefToken]);
check('… the field asks for an open delivery, the partition has none: the upload makes nothing', $folders() === $count);
$up    = $upload('notiz', null, 'Im-Tresor.png', TestPng::bytes(99, 50), [$chef, $chefToken], '');
$made  = array_values(array_filter($readJson($foldersFile), static fn (array $f): bool => $f['slug'] === 'notiz' && (int) $f['parent_id'] === 5))[0] ?? [];
check('… without that demand the area lies in that partition', ($up['status'] ?? '') === 'success' && $folders() === $count + 1, json_encode($made));
check('… which is used as it is: not switched public', array_key_exists('delivery_mode', $partition('geheim') ?? []) && $partition('geheim')['delivery_mode'] === null);

echo "\n{$pass} passed, {$fail} failed\n";
if ($fail > 0) {
    echo "php log:\n" . substr((string) @file_get_contents($site . '/logs/php-error.log'), -3000) . "\n";
}
exit($fail > 0 ? 1 : 0);
