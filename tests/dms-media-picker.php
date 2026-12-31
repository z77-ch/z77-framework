<?php

/**
 * Media picker + media field harness (CLI, temp installation, PHP's built-in server) — bauplan
 * `docs/03-development/media-picker-bauplan.md` P1. What is load-bearing:
 *
 *   (A) `Ui\MediaField` alone: the target is a plain id or nothing, the root a folder id or a
 *       partition key, `accept` only what the picker knows, the address leaves out empty state;
 *   (B) the picker window through the real Bootstrap, Dispatcher, login and CSRF, as an admin
 *       with grants (no super-user bypass): the window attributes, the tree below the root
 *       without the folder the user may not read, the shown folder falls back to the root for an
 *       unreadable one, `accept=image` drops a PDF, `public=1` disables a protected, an inactive
 *       and a document with its own protected mode — with the reason, `public=0` does not, a
 *       root that is not there is refused (find-only: nothing is created);
 *       search by file name and pages of 50 in the shown folder (DMS-LISTS-001); beside it what the
 *       same change did to the trash (folder names only as far as readable) and the target folders;
 *   (C) the choice: the answer closes the window and fills `#<target>` — `set-value` with the id,
 *       `replace-html` of the thumbnail (the preview URL, variant s), `focus` — in the ORIGIN it
 *       was opened from; refused for a protected, an inactive, a PDF, an unreadable, an
 *       out-of-root and an unknown document;
 *   (D) the upload in the picker: through `UploadService::save()` into the shown folder, with
 *       the session's user as `createdBy`, the grid of that folder in the answer with the new
 *       image marked; refused into a non-public folder (`public=1`), for a PDF (`accept=image`),
 *       into an unreadable folder, a folder outside the root, without `write` — nothing stored;
 *   (E) the field partial (`partials/mediaField`): the hidden input, the address of «Auswählen»,
 *       the thumbnail of a chosen image, a missing one, the empty frame and its template;
 *   (F) `ModuleDrive::ensurePublic()`: makes the partition public, a second call writes nothing,
 *       a sealed partition is refused and stays sealed;
 *   (H) the shared upload helper `storeUpload()` under a member-realm identity (a project's
 *       mount, stood in by a script in the web root): stored, owner and `createdBy` null;
 *   (I) the upload into an image-type folder equipped like the Drive's (owner 2026-12-28): the
 *       line «Bildtyp: …», the component's image hint, «Bilder einzeln anpassen» and the
 *       «Bild anpassen» script — none of it in a legacy folder; the switch goes to the save path
 *       and answers `dms-adjust` naming the picker's grid; the dialog carries that region, and
 *       «Übernehmen» refreshes the grid and closes only the dialog (the Drive's panes without
 *       it); an editor reaches the dialog for his own upload, not the Drive.
 *
 *   (J) the picker of ONE folder (`slot`, DMS-FOLDER-KEY-001): the tabs, the type lines and labels,
 *       the element the field holds marked, a folder without a list a plain one (M), an unreadable one
 *       like an unknown one; «Aus dem Drive» offers what fits and names nothing the session may not
 *       read — no file, folder or number; «Übernehmen» copies (rights and fit asked again, once per
 *       original, texts carried, the source untouched) and chooses the copy; with «Bilder einzeln anpassen»,
 *       one switch on both tabs, the dialog opens on the source and only its «Übernehmen» stores the copy
 *       (DMS-DRIVE-TAKE-001): closed, forged, stale or sent twice, nothing is stored; the upload's target
 *       is the slot whatever the request names; the choice is judged by the slot;
 *       a picture uploaded again (popup-stack-bauplan stage 5): the existing one is chosen, with the
 *       switch after «Bild anpassen», which says that the change shows wherever it is used; not a type of
 *       the folder, not openly delivered, no `manage` for the switch: no id, no command, the reason;
 *       without a slot and in the Drive the answer as before;
 *   (K) the services behind it: `MediaField::refusal()` for a host's save, the judgement of a picture that
 *       was there, `copyFrom()` with its names, its record, its activity event, a sealed source, a JPG folder.
 *
 *   (L) films in the picker of one folder, as an editor (stage 4): an MP4 is staged on the picker's own
 *       endpoints and opens «Video zuordnen» over the picker; a new video is his, the field's video gets
 *       the next size, a colleague's too with `write` on the folder (owner 2026-12-30), which also replaces
 *       and removes a stored file there (owner 2026-12-31), never the leading one's place, nothing sealed or
 *       under retention; in the Drive all of it takes `manage`; forged requests — another folder, a video outside the
 *       slot, the Drive's actions, another person's upload, a file that is no film — store nothing.
 *
 *   (M) the picker of a content area (CONTENT-AREA-FOLDER-001 stage 2): `pick-area` takes a page and a slot,
 *       judged against the blueprint by every action, never the folder a request names; no GET makes the
 *       folder, the first upload, copy or film does, only for a person who may write; a folder without a list is plain storage (upload, choice, copy
 *       from the Drive); `accept` inside a slot, `video` too, on tiles, upload, choice, films and copy;
 *       no «Aus dem Drive», neither tab nor request, where no picture can be taken.
 *
 *   (N) kept stock in that picker (stage 4): the note on the tile, the click that computes and ends the
 *       mark, with `write` alone, «Bild anpassen» only with `manage`; what cannot be computed stays kept.
 *
 *   (P) pass-through types (DMS-PASS-TYPE-001): the line «Unverändert» in the picker and in the Drive's upload
 *       window, by `accept` too; a moving GIF and a film no video type judges are stored and chosen at once,
 *       without «Bild anpassen» or «Video zuordnen»; the refusals; never a source of «Aus dem Drive».
 *
 * Run: php tests/dms-media-picker.php
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-media-picker: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
if (!extension_loaded('gd')) {
    fwrite(STDERR, "dms-media-picker: GD is needed (an uploaded image gets its `s` thumbnail).\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/TestAnimation.php';
require_once __DIR__ . '/support/TestPng.php';
require_once __DIR__ . '/support/TestMp4.php';

use Z77\Core\DI;
use Z77\Core\Services\TemplateRenderer;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Ui\MediaField;
use Z77\Shared\Auth\AuthUser;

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

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(A) MediaField alone\n";
check('target: a plain id', MediaField::target('fld-1_a') === 'fld-1_a');
check('target: a selector or a leading digit is dropped', MediaField::target('#x') === '' && MediaField::target('a b') === '' && MediaField::target('1a') === '' && MediaField::target(['x']) === '');
check('root: a folder id or a partition key', MediaField::root('12') === '12' && MediaField::root('web') === 'web' && MediaField::root(' projekte ') === 'projekte');
check('root: anything else is the whole tree', MediaField::root('../x') === '' && MediaField::root('Web') === '' && MediaField::root(null) === '');
check('accept: image, video and nothing are known, the rest is refused', MediaField::accept('image') === 'image' && MediaField::accept('') === '' && MediaField::accept(null) === '' && MediaField::accept('video') === 'video' && MediaField::accept('audio') === null);
check('accepts: image only takes images, nothing takes all', MediaField::accepts('image', 'image') && !MediaField::accepts('image', 'pdf') && MediaField::accepts('', 'pdf') && MediaField::accepts('video', 'video') && !MediaField::accepts('video', 'image'));
check('url: empty state left out, public as 1', MediaField::url('/b/drive/pick', ['target' => 'f', 'root' => '', 'accept' => 'image', 'public' => true]) === '/b/drive/pick?target=f&accept=image&public=1');
check('newId: a valid target', MediaField::target(MediaField::newId()) !== '');

// ═══════════════════════════════════════════════════════════════════════════════════
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-media-picker-' . getmypid() . '-' . bin2hex(random_bytes(3));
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
    ['id' => 8, 'username' => 'leo', 'name' => 'Leo Muster', 'email' => 'leo.muster@example.ch', 'password_hash' => $hash, 'roles' => ['admin'], 'sort_key' => 2],
    ['id' => 6, 'username' => 'eddi', 'name' => 'Eddi Muster', 'email' => 'eddi.muster@example.ch', 'password_hash' => $hash, 'roles' => ['editor'], 'sort_key' => 3],
]);
// The DMS on the installation, with a project override for the image types (section I).
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n        'Z77\\\\Module\\\\Dms\\\\' => ['sourcePaths' => [ABS_BASE_PATH . '/project-override', \$packages . 'module-dms'], 'assetPaths' => [ABS_BASE_PATH . '/public/assets/dms']],",
    $finder
));
// The installer publishes the DMS assets into public/assets/dms; the «Bild anpassen» script is the
// one this harness loads (section I: the upload window and the dialog's `load-script`), beside `media-pick` (J)
// and the two of the films (L).
mkdir($site . '/public/assets/dms/js/documents', 0777, true);
foreach (['image-adjust.js', 'image-adjust.min.js', 'media-pick.js', 'media-pick.min.js', 'chunk-upload.js', 'chunk-upload.min.js', 'video-assign.js', 'video-assign.min.js', 'upload-poster.js', 'upload-poster.min.js'] as $asset) {
    copy($repo . '/packages/module-dms/res/assets/js/documents/' . $asset, $site . '/public/assets/dms/js/documents/' . $asset);
}
// One image type in the partition «Andere» (slug `andere`): JPG 3:2, largest 600 × 400 — given to its
// folder «Kacheln» by the config. The partition «Elemente» (sections J, K): a slot with two image types
// and a video type, one with a JPG type alone.
mkdir($site . '/project-override/src/App/Config', 0777, true);
file_put_contents($site . '/project-override/src/App/Config/imageProfilesConfig.inc.php', "<?php\nreturn " . var_export(['andere' => [
    'kachel' => ['format' => 'jpg', 't300' => ['w' => 300, 'h' => 200], 't600' => ['w' => 600, 'h' => 400]],
], 'elemente' => [
    'tile-hoch' => ['format' => 'webp', 't200' => ['w' => 200, 'h' => 300]],
    'tile-quer' => ['label' => 'Breite Kachel', 'format' => 'webp', 't150' => ['w' => 150, 'h' => 100], 't300' => ['w' => 300, 'h' => 200]],
    'nur-jpg'   => ['format' => 'jpg', 't300' => ['w' => 300, 'h' => 200]],
], 'content' => [
    'breit' => ['format' => 'webp', 't300' => ['w' => 300, 'h' => 200]],
]], true) . ";\n");
file_put_contents($site . '/project-override/src/App/Config/videoTypesConfig.inc.php', "<?php\nreturn " . var_export(['elemente' => [
    'tile-video' => ['label' => 'Kachel Video', 'fit' => 'cover', 'klein' => ['w' => 550, 'h' => 800], 'gross' => ['w' => 1100, 'h' => 1600, 'media' => '(min-width: 800px)']],
], 'content' => [
    'film' => ['klein' => ['w' => 550, 'h' => 800]],
]], true) . ";\n");
file_put_contents($site . '/project-override/src/App/Config/folderTypesConfig.inc.php', "<?php\nreturn " . var_export([
    'andere'   => ['kacheln' => ['kachel']],
    'elemente' => ['*/kachel' => ['tile-hoch', 'tile-quer', 'tile-video'], '*/jpg' => ['nur-jpg']],
    'content'  => ['start/teaser' => ['breit', 'film'], 'start/clip' => ['film'], 'start/bunt' => ['breit', 'film', 'animation'], 'start/roh' => ['rohfilm'], 'start/lottie' => ['breit', 'lottie']],
], true) . ";\n");
file_put_contents($site . '/project-override/src/App/Config/passTypesConfig.inc.php', "<?php\nreturn " . var_export(['content' => [
    'animation' => ['ext' => ['gif', 'webp'], 'maxBytes' => 4096],
    'rohfilm'   => ['label' => 'Kontaktfilm', 'ext' => ['mp4']],
    'lottie'    => ['ext' => ['json']],
]], true) . ";\n");
// The content page of section M, and one without a blueprint.
file_put_contents($site . '/project-override/src/App/Config/dmsConfig.inc.php', "<?php\nreturn ['contentBlueprints' => " . var_export(['start' => array_map(
    static fn (string $key): array => ['key' => $key, 'type' => 'media-gallery', 'label' => ucfirst($key)],
    ['galerie', 'teaser', 'clip', 'kopf', 'grossesBild', 'bunt', 'roh', 'lottie'],
)], true) . '] + require ' . var_export($repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php', true) . ";\n");
mkdir($site . '/data/content', 0777, true);
file_put_contents($site . '/data/content/notiz.de.json', json_encode(['slug' => 'notiz', 'language' => 'de', 'title' => 'Notiz', 'active' => true, 'blocks' => []]));
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
file_put_contents($site . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'dms' => array (),", $modules));

// The store. Webseite (key `web`) is public; Projekte inherits it; Intern is protected below it;
// Geheim is a partition erna may not read; Andere is a partition erna may write but outside `web`.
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
$seed(10, 3, 'bild', 'png', 'image/png', 'image', $png);
$seed(11, 3, 'bericht', 'pdf', 'application/pdf', 'pdf', $pdf);
$seed(12, 4, 'intern', 'png', 'image/png', 'image', $png);
$seed(13, 3, 'aus', 'png', 'image/png', 'image', $png, ['active' => false]);
$seed(14, 5, 'geheim', 'png', 'image/png', 'image', $png);
$seed(15, 3, 'privat', 'png', 'image/png', 'image', $png, ['delivery_mode' => 'protected']);
$seed(16, 6, 'anders', 'png', 'image/png', 'image', $png);
$seed(17, 8, 'kammerbild', 'png', 'image/png', 'image', $png, ['deleted_at' => '2026-11-03T23:30:00+00:00']); // 04.11. in Zürich
for ($i = 100; $i < 160; $i++) { // more than a page (folder Viele), every tenth «sommer»
    $seed($i, 7, 'foto-' . $i . ($i % 10 === 0 ? '-sommer' : ''), 'png', 'image/png', 'image', $png);
}
// Sources of «Aus dem Drive» (section J): 320 × 210 fits «Breite Kachel», 210 × 320 «Tile hoch».
$source = static function (int $id, int $folder, string $slug, int $w, int $h, array $extra = []) use ($seed): void {
    $seed($id, $folder, $slug, 'png', 'image/png', 'image', TestPng::bytes($w, $h), $extra + ['width' => $w, 'height' => $h, 'transparent' => false]);
};
$source(200, 3, 'scheune', 320, 210, ['alt' => ['de' => 'Eine Scheune'], 'caption' => ['de' => 'Die Scheune im Herbst']]);
$source(201, 3, 'turm', 210, 320);
$source(202, 5, 'geheim-gross', 321, 210);
$source(203, 4, 'schuppen', 322, 210);                                       // protected, readable
$source(204, 30, 'tresorbild', 323, 210);                                    // below a sealed folder
$source(205, 3, 'inaktiv-gross', 324, 210, ['active' => false]);
$source(206, 3, 'glas', 325, 210, ['transparent' => true]);                  // recorded as transparent
$source(207, 3, 'geloescht-gross', 326, 210, ['deleted_at' => '2026-11-03T10:00:00+00:00']);
$source(208, 31, 'im-inaktiven', 327, 210);                                  // below an inactive folder
$source(209, 8, 'kammer-gross', 328, 210);                                   // leo reads Kammer, not Geheim above it
$source(210, 3, 'knapp', 299, 199);                                          // one pixel too small for either type
$source(211, 24, 'nachbar', 330, 210, ['profile' => 'tile-quer']);           // an element of another slot
$source(212, 21, 'altes-element', 331, 210, ['profile' => 'tile-quer']);     // elements of the slot itself
$source(213, 21, 'ohne-typ', 332, 210);
$source(215, 21, 'geschuetzt', 333, 210, ['profile' => 'tile-quer', 'delivery_mode' => 'protected']); // in the slot, not delivered openly
$seed(214, 3, 'hausplan', 'gif', 'image/gif', 'image', "GIF89a\x40\x06\x40\x06\x00\x00\x00;", ['width' => 1600, 'height' => 1600]);
mkdir($site . '/data/documents', 0777, true);
file_put_contents($site . '/data/documents/documents.json', json_encode($rows, JSON_PRETTY_PRINT));
$folder = static fn (int $id, ?int $parent, string $name, ?string $mode = null, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => $mode, 'sort_key' => $id, 'parent_id' => $parent];
file_put_contents($site . '/data/documents/folders.json', json_encode([
    $folder(1, null, 'Drive', null, ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'Webseite', 'public', ['key' => 'web', 'system' => true]),
    $folder(3, 2, 'Projekte'),
    $folder(4, 2, 'Intern', 'protected'),
    $folder(5, 1, 'Geheim', null, ['key' => 'geheim', 'system' => true]),
    $folder(6, 1, 'Andere', 'public'),
    $folder(7, 2, 'Viele'),
    $folder(8, 5, 'Kammer'),
    $folder(9, 6, 'Kacheln'),
    $folder(20, 1, 'Elemente', 'public'),
    $folder(29, 20, 'Haus'),
    $folder(21, 29, 'Kachel'),
    $folder(22, 29, 'Kachel-2'),
    $folder(23, 29, 'Jpg'),
    $folder(28, 20, 'Hof'),
    $folder(24, 28, 'Kachel'),
    $folder(25, 28, 'Jpg', 'protected'),
    $folder(30, 2, 'Tresor', 'sealed'),
    $folder(31, 2, 'Still', null, ['active' => false]),
], JSON_PRETTY_PRINT));
$ace = static fn (int $id, int $folderId, string $user, string $rights): array => ['id' => $id, 'resource_type' => 'folder', 'resource_id' => $folderId, 'subject_type' => 'user', 'subject_id' => $user, 'rights' => $rights];
file_put_contents($site . '/data/documents/access_control.json', json_encode([
    $ace(1, 2, '7', 'write'),
    $ace(2, 6, '7', 'write'),
    $ace(3, 2, '8', 'read'),
    $ace(4, 8, '8', 'manage'),
    $ace(5, 9, '6', 'write'),
    $ace(6, 20, '7', 'write'),
    $ace(7, 21, '6', 'write'),  // eddi: the slot alone, nothing above it
    $ace(8, 20, '8', 'read'),
], JSON_PRETTY_PRINT));
$storeDocs    = static fn (): array => json_decode((string) file_get_contents($site . '/data/documents/documents.json'), true) ?: [];
$storeFolders = static fn (): array => json_decode((string) file_get_contents($site . '/data/documents/folders.json'), true) ?: [];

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

/** One browser: a cookie jar, redirects not followed. */
$browser = static function () use ($port): Closure {
    $cookies = [];
    return static function (string $path, array|string|null $post = null, array $headers = []) use (&$cookies, $port): array {
        $head = $headers;
        if ($cookies !== []) {
            $head[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v) => "{$k}={$v}", array_keys($cookies), $cookies));
        }
        $opts = ['ignore_errors' => true, 'timeout' => 60, 'follow_location' => 0, 'max_redirects' => 0, 'method' => $post === null ? 'GET' : 'POST'];
        if (is_string($post)) {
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
[$erna, $token, $st] = $login('erna');
check('a real login (erna, admin with grants)', $st === 200 && $token !== '', "{$st}");
[$chef, $chefToken] = $login('chef');
[$leo, $leoToken]   = $login('leo');

$fetchHeaders = static fn (string $t): array => ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $t];
$pick = static fn (Closure $who, string $t, array $q): array => $who('/backend/documents/drive/pick?' . http_build_query($q), null, $fetchHeaders($t));
$choose = static fn (Closure $who, string $t, array $fields): array => $who('/backend/documents/drive/pick', $fields, $fetchHeaders($t));
$multipart = static function (Closure $who, string $t, array $fields, string $filename, string $bytes, string $action = 'pick-upload') use ($fetchHeaders): array {
    $boundary = 'z77' . bin2hex(random_bytes(8));
    $body     = '';
    foreach ($fields as $name => $value) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
    }
    $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"files[]\"; filename=\"{$filename}\"\r\nContent-Type: application/octet-stream\r\n\r\n{$bytes}\r\n";
    $body .= "--{$boundary}--\r\n";
    return $who('/backend/documents/drive/' . $action, $body, array_merge($fetchHeaders($t), ["Content-Type: multipart/form-data; boundary={$boundary}"]));
};
$json = static fn (array $answer): array => (array) json_decode($answer[1], true);
$driveUpload = static fn (Closure $who, string $t, array $fields, string $name, string $bytes): array => $json($multipart($who, $t, $fields, $name, $bytes, 'upload'));
/** The grid item of document $id, or ''. */
$item = static function (string $html, int $id): string {
    return preg_match('#<button type="submit" form="[^"]+" name="doc" value="' . $id . '"[^>]*>.*?</button>#s', $html, $m) === 1 ? $m[0] : '';
};
$web = ['target' => 'fld1', 'root' => 'web', 'accept' => 'image', 'public' => '1'];

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(B) the picker window\n";
[$s, $html] = $pick($erna, $token, $web);
check('fetched: 200, the window root with mask, entity and title', $s === 200
    && str_contains($html, 'data-window="dms-pick"') && str_contains($html, 'data-window-entity="media-field:fld1"') && str_contains($html, 'data-window-title="Bild auswählen"'), "{$s} " . substr($html, 0, 300));
check('… only main (the fetch skeleton), no shell', !str_contains($html, '<html') && !str_contains($html, 'be-shell'));
check('… the tree below the root: Webseite, Projekte, Intern', str_contains($html, '>Webseite</a>') && str_contains($html, '>Projekte</a>') && str_contains($html, '>Intern</a>'));
check('… not Geheim, not Andere (outside the root)', !str_contains($html, '>Geheim</a>') && !str_contains($html, '>Andere</a>'));
check('… the shown folder is the root, with its delivery', str_contains($html, 'dms-pick__title">Webseite<') && str_contains($html, '>öffentlich<'));
check('… the upload component into it, bound by the envelope', str_contains($html, 'data-upload="drop"') && str_contains($html, 'action="/backend/documents/drive/pick-upload"')
    && str_contains($html, 'name="folder_id" value="2"') && str_contains($html, '"bind-upload"') && str_contains($html, 'data-upload-accept="image/*"'));
check('… the folder links load into the window, the state kept', str_contains($html, 'data-window-link') && str_contains($html, 'href="/backend/documents/drive/pick?target=fld1&amp;root=web&amp;accept=image&amp;public=1&amp;folder=3"'));

[, $html] = $pick($erna, $token, $web + ['folder' => 3]);
check('folder Projekte: the public image is a choice', ($b = $item($html, 10)) !== '' && !str_contains($b, 'disabled') && str_contains($b, '/backend/documents/document/preview?id=10&amp;variant=s'), $b);
check('… accept=image: the PDF is not listed', $item($html, 11) === '' && !str_contains($html, 'bericht.pdf'));
check('… an inactive image: disabled, «inaktiv»', str_contains($b = $item($html, 13), 'disabled') && str_contains($b, 'Nicht öffentlich (inaktiv)'), $b);
check('… an image with its own protected mode: disabled, «geschützt»', str_contains($b = $item($html, 15), 'disabled') && str_contains($b, 'Nicht öffentlich (geschützt)'), $b);
check('… the choose form carries the state and the CSRF field', str_contains($html, 'id="dms-pick-fld1-choose"') && str_contains($html, 'name="csrf_token" value="') && str_contains($html, 'name="target" value="fld1"'));

[, $html] = $pick($erna, $token, $web + ['folder' => 4]);
check('folder Intern (protected): its image disabled with the reason', str_contains($b = $item($html, 12), 'disabled') && str_contains($b, 'Nicht öffentlich (geschützt)'), $b);
check('… no upload there, the reason instead', !str_contains($html, 'data-upload=') && str_contains($html, 'liefert nicht öffentlich aus'));
[, $html] = $pick($erna, $token, ['public' => '0'] + $web + ['folder' => 4]);
check('public=0: the protected image is a choice, the upload is there', ($b = $item($html, 12)) !== '' && !str_contains($b, 'disabled') && str_contains($html, 'data-upload="drop"'), $b);

[, $html] = $pick($erna, $token, $web + ['folder' => 5]);
check('an unreadable folder asked: the root is shown, nothing of it', str_contains($html, 'dms-pick__title">Webseite<') && !str_contains($html, 'geheim'));
[, $html] = $pick($erna, $token, ['target' => 'fld1', 'accept' => 'image', 'public' => '1']);
check('no root: every readable partition, not Geheim', str_contains($html, '>Webseite</a>') && str_contains($html, '>Andere</a>') && !str_contains($html, '>Geheim</a>'));
[, $html] = $pick($chef, $chefToken, ['target' => 'fld1', 'accept' => 'image']);
check('… the super user sees Geheim', str_contains($html, '>Geheim</a>'));
[, $html] = $pick($erna, $token, ['root' => 'geheim'] + $web);
check('a root the user may not read: no folder, a note', !str_contains($html, '>Geheim</a>') && str_contains($html, 'Kein Ordner, den du sehen darfst'));
[, $html] = $pick($erna, $token, ['accept' => ''] + $web + ['folder' => 3]);
check('accept empty: the PDF is listed', $item($html, 11) !== '');

// Search and pages (DMS-LISTS-001): the shown folder only, in a region of its own per window.
$tiles = static fn (string $html): int => substr_count($html, ' name="doc" value="');
[, $html] = $pick($erna, $token, $web + ['folder' => 7]);
check('60 images: 50 tiles on page 1, a pager that reloads only the grid', $tiles($html) === 50 && str_contains($html, '60 Bilder · Seite 1 von 2') && str_contains($html, 'data-fetch-region="dms-pick-fld1-list"')
    && preg_match('#<a data-fetch-region-link[^>]*href="/backend/documents/drive/pick\?target=fld1&amp;root=web&amp;accept=image&amp;public=1&amp;folder=7&amp;page=2"#', $html) === 1, (string) $tiles($html));
check('… the upload stands outside that region, the choose form too', strpos($html, 'data-upload="drop"') < strpos($html, 'data-fetch-region=') && strpos($html, 'id="dms-pick-fld1-choose"') < strpos($html, 'data-fetch-region='));
[, $html] = $pick($erna, $token, $web + ['folder' => 7, 'page' => 2]);
check('… page 2: the other ten, in the editor\'s order', $tiles($html) === 10 && $item($html, 150) !== '' && $item($html, 149) === '');
[, $html] = $pick($erna, $token, $web + ['folder' => 7, 'f_name' => 'SOMMER']);
check('a search by file name: the six, the value back in the field, «Zurücksetzen»; a tile is still the choice', $tiles($html) === 6 && str_contains($html, 'name="f_name" value="SOMMER"') && str_contains($html, '>Zurücksetzen</a>') && !str_contains($b = $item($html, 110), 'disabled') && $b !== '', (string) $tiles($html));
check('… a folder link drops the search', str_contains($html, 'data-window-link') && preg_match('#href="[^"]*folder=3[^"]*f_name#', $html) === 0);
[, $html] = $pick($erna, $token, $web + ['f_name' => 'sommer']);
check('… the search stays in the shown folder: none in Webseite itself', $tiles($html) === 0 && !str_contains($html, 'foto-'));
[, $html] = $pick($erna, $token, $web + ['folder' => 3, 'f_name' => 'sommer']);
check('… no hit: «Kein Bild gefunden.», the search field stays', str_contains($html, 'Kein Bild gefunden.') && str_contains($html, 'name="f_name"'));

// The trash names a folder only as far as the user may read it (DMS-LISTS-001): leo manages «Kammer»
// below «Geheim», which he may not read.
[, $html] = $leo('/backend/documents/drive/trash', null, $fetchHeaders($leoToken));
check('trash: «Kammer» without the name of the folder above it; the deletion day in local time', str_contains($html, '>kammerbild.png</label>') && str_contains($html, '>Kammer</label>') && !str_contains($html, 'Geheim') && str_contains($html, '>04.11.2026</label>'), substr($html, 0, 600));
[, $html] = $leo('/backend/documents/drive/trash?f_folder=geheim', null, $fetchHeaders($leoToken));
check('… and the search does not betray it', !str_contains($html, 'kammerbild'));
[, $html] = $chef('/backend/documents/drive/trash?f_folder=geheim', null, $fetchHeaders($chefToken));
check('… the super user sees and finds the whole path', str_contains($html, 'Geheim › Kammer'));

// The target folder of the dialogs: the tree picker with exactly the folders offered before.
// Without the folders of «Elemente» and the two of section J (ids from 20).
$options = static function (string $html): array {
    preg_match('#<select class="be-tree-picker__select" name="folder_id".*?</select>#s', $html, $m);
    preg_match_all('#<option value="(\d*)"( selected)?>([^<]*)<#', $m[0] ?? '', $o, PREG_SET_ORDER);
    return array_filter(array_column(array_map(static fn (array $r): array => [$r[1], $r[3] . ($r[2] !== '' ? '*' : '')], $o), 1, 0), static fn (int|string $id): bool => (int) $id < 20, ARRAY_FILTER_USE_KEY);
};
$dialog = static fn (Closure $who, string $t, string $action): string => $who('/backend/documents/drive/' . $action, null, $fetchHeaders($t))[1];
$got = $options($dialog($erna, $token, 'move?id=10'));
check('move: the readable folders by their path, the current one chosen, not Geheim', $got === ['' => '– Ordner wählen –', 2 => 'Webseite', 3 => 'Webseite › Projekte*', 4 => 'Webseite › Intern', 7 => 'Webseite › Viele', 6 => 'Andere', 9 => 'Andere › Kacheln'], json_encode($got));
$got = $options($dialog($chef, $chefToken, 'folder-move?id=2'));
check('folder move: the folder itself and everything below it is not offered; «Wurzelbereich» = 0 for a partition', $got === [0 => 'Wurzelbereich*', 5 => 'Geheim', 8 => 'Geheim › Kammer', 6 => 'Andere', 9 => 'Andere › Kacheln'], json_encode($got));
check('bulk move: the same field, the open folder chosen; nothing open — the first folder, as the select did', ($options($dialog($erna, $token, 'bulk-move?ids=10&folder=3'))[3] ?? '') === 'Webseite › Projekte*'
    && ($options($dialog($erna, $token, 'bulk-move?ids=10'))[2] ?? '') === 'Webseite*');

$before = count($storeFolders());
$answer = $pick($erna, $token, ['root' => 'nichtda'] + $web);
check('a root that is not there: refused', ($json($answer)['status'] ?? '') === 'error', $answer[1]);
check('… find-only: no partition created', count($storeFolders()) === $before);
$answer = $pick($erna, $token, ['accept' => 'audio'] + $web);
check('an accept the picker does not know: refused', ($json($answer)['status'] ?? '') === 'error', $answer[1]);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(C) the choice\n";
$env = $json($choose($erna, $token, $web + ['doc' => 10, '_origin' => 'page']));
$cmd = array_column($env['commands'] ?? [], null, 'action');
check('success with id and name', ($env['status'] ?? '') === 'success' && ($env['data']['id'] ?? 0) === 10 && ($env['data']['name'] ?? '') === 'bild.png', json_encode($env));
check('… first close-modal (this window), then the field', array_column($env['commands'] ?? [], 'action') === ['close-modal', 'set-value', 'replace-html', 'focus'], json_encode(array_column($env['commands'] ?? [], 'action')));
check('… set-value: the hidden input of #fld1, the id', ($cmd['set-value']['target'] ?? '') === '#fld1 [data-media-field-input]' && ($cmd['set-value']['value'] ?? '') === '10' && ($cmd['set-value']['origin'] ?? '') === 'page');
check('… replace-html: the thumbnail, preview variant s and the name', ($cmd['replace-html']['target'] ?? '') === '#fld1 [data-media-field-thumb]'
    && str_contains($cmd['replace-html']['html'] ?? '', '/backend/documents/document/preview?id=10&amp;variant=s') && str_contains($cmd['replace-html']['html'] ?? '', 'bild.png')
    && str_contains($cmd['replace-html']['html'] ?? '', 'data-media-field-thumb') && !str_contains($cmd['replace-html']['html'] ?? '', 'data-empty'));
check('… focus back on «Auswählen …»', ($cmd['focus']['target'] ?? '') === '#fld1 [data-media-field-pick]');
$env = $json($choose($erna, $token, $web + ['doc' => 10, '_origin' => 'window:3']));
check('opened from a window: every field command in that window', array_values(array_unique(array_filter(array_column($env['commands'] ?? [], 'origin')))) === ['window:3'], json_encode($env['commands'] ?? []));
foreach ([12 => 'protected', 13 => 'inactive', 15 => 'own protected mode', 11 => 'a PDF with accept=image', 14 => 'unreadable', 16 => 'outside the root', 999 => 'unknown'] as $id => $label) {
    $env = $json($choose($erna, $token, $web + ['doc' => $id]));
    check("refused: {$label}", ($env['status'] ?? '') === 'error' && ($env['commands'] ?? []) === [], json_encode($env));
}
$env = $json($choose($erna, $token, ['public' => '0'] + $web + ['doc' => 12]));
check('public=0: the protected image is taken', ($env['status'] ?? '') === 'success' && ($env['data']['id'] ?? 0) === 12, json_encode($env));
$env = $json($choose($erna, $token, ['target' => ''] + $web + ['doc' => 10]));
check('no target: nothing to fill, refused', ($env['status'] ?? '') === 'error');
$answer = $erna('/backend/documents/drive/pick', $web + ['doc' => 10], ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest']);
check('a POST without the CSRF header is refused before the action', ($json($answer)['status'] ?? '') !== 'success' && !str_contains($answer[1], 'set-value'), $answer[0] . ' ' . substr($answer[1], 0, 200));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(D) the upload in the picker\n";
$count  = count($storeDocs());
$upload = static fn (Closure $who, string $t, array $fields, string $name, string $bytes): array => $multipart($who, $t, $fields + ['target' => 'fld1', 'root' => 'web', 'accept' => 'image', 'public' => '1'], $name, $bytes);
$env    = $json($upload($erna, $token, ['folder_id' => '3'], 'Neues Bild.png', TestPng::bytes(80, 50)));
$newId  = (int) ($env['data']['id'] ?? 0);
$row    = array_values(array_filter($storeDocs(), static fn (array $r): bool => (int) $r['id'] === $newId))[0] ?? [];
check('saved: success with the new id', ($env['status'] ?? '') === 'success' && $newId > 0, json_encode($env));
check('… in the shown folder, the user as createdBy, an image with its s thumbnail', (int) ($row['folder_id'] ?? 0) === 3 && (int) ($row['created_by'] ?? 0) === 7
    && ($row['kind'] ?? '') === 'image' && isset($row['variants']['s']), json_encode($row));
check('… an upload, not a generated file', ($row['source'] ?? 'upload') !== 'generated', (string) ($row['source'] ?? ''));
$grid = array_column($env['commands'] ?? [], null, 'action')['replace-html'] ?? [];
check('… the answer replaces the picker\'s grid, the new image marked', ($grid['target'] ?? '') === '#dms-pick-fld1 [data-dms-pick-grid]'
    && str_contains($grid['html'] ?? '', 'value="' . $newId . '"') && str_contains($grid['html'] ?? '', 'is-fresh') && str_contains($grid['html'] ?? '', 'form="dms-pick-fld1-choose"'));
check('… and scrolls to it', (array_column($env['commands'] ?? [], null, 'action')['scroll-to']['target'] ?? '') === '#dms-pick-fld1 [data-dms-pick-fresh]');
$env  = $json($upload($erna, $token, ['folder_id' => '7'], 'Letztes.png', TestPng::bytes(81, 50)));
$grid = (string) (array_column($env['commands'] ?? [], null, 'action')['replace-html']['html'] ?? '');
check('… into a folder with pages: the answer shows the page that holds the new image', str_contains($grid, 'is-fresh') && str_contains($grid, '61 Bilder · Seite 2 von 2') && $tiles($grid) === 11, (string) $tiles($grid));
$env = $json($choose($erna, $token, $web + ['doc' => $newId]));
check('… and is a choice at once (the folder is public)', ($env['status'] ?? '') === 'success', json_encode($env));

$count = count($storeDocs());
foreach ([
    ['into a non-public folder (public=1)', $erna, $token, ['folder_id' => '4'], 'x.png', TestPng::bytes(10, 10), 'nicht öffentlich'],
    ['a PDF with accept=image', $erna, $token, ['folder_id' => '3'], 'x.pdf', $pdf, 'nicht erlaubt'],
    ['into an unreadable folder', $erna, $token, ['folder_id' => '5'], 'y.png', TestPng::bytes(11, 10), 'nicht gefunden'],
    ['into a folder outside the root', $erna, $token, ['folder_id' => '6'], 'z.png', TestPng::bytes(12, 10), 'nicht gefunden'],
    ['without write (leo reads only)', $leo, $leoToken, ['folder_id' => '3'], 'w.png', TestPng::bytes(13, 10), 'darfst du nichts hochladen'],
    ['into the drive root', $chef, $chefToken, ['folder_id' => '1', 'root' => ''], 'r.png', TestPng::bytes(14, 10), 'nicht'],
] as [$label, $who, $t, $fields, $name, $bytes, $word]) {
    $env = $json($upload($who, $t, $fields, $name, $bytes));
    check("refused {$label}: the row's error", ($env['status'] ?? '') === 'error' && str_contains((string) ($env['data']['message'] ?? ''), $word), json_encode($env));
}
check('… nothing stored by any of them', count($storeDocs()) === $count);
[, $html] = $pick($leo, $leoToken, $web + ['folder' => 3]);
check('a reader without write: no upload in the window, the reason', !str_contains($html, 'data-upload=') && str_contains($html, 'darfst du nichts hochladen'));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(I) the upload into an image-type folder (owner 2026-12-28: equipped like the Drive's)\n";
$kachel = ['target' => 'fld2', 'root' => '6', 'accept' => 'image', 'public' => '1'];
[$s, $html] = $pick($erna, $token, $kachel + ['folder' => 9]);
$plain = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
check('folder Kacheln: the line «Bildtyp: …» of its type', $s === 200 && str_contains($html, 'Bildtyp: <span data-dms-image-type-text>Kachel · 600 × 400 · JPG</span>'), "{$s} " . substr($html, 0, 300));
check('… the component\'s image hint on the upload form: largest size, opaque (JPG)', str_contains($html, 'data-upload-image="') && str_contains($plain, 'data-upload-image="{"width":600,"height":400,"opaque":true}"'));
check('… «Bilder einzeln anpassen» inside the upload form (adjust_each, the component\'s switch)', preg_match('#<form class="z77-upload[^>]*>.*?name="adjust_each" value="1" data-upload-image-adjust.*?</form>#s', $html) === 1);
check('… no «Originalbild unverändert ausliefern»', !str_contains($html, 'show_original') && !str_contains($html, 'Originalbild'));
check('… the «Bild anpassen» script loaded with the window', str_contains($html, '"load-script"') && str_contains($html, 'image-adjust'));
check('… the grid reloads by its own address (refresh-region after «Bild anpassen»)', str_contains($html, 'data-fetch-region="dms-pick-fld2-list" data-fetch-region-src="/backend/documents/drive/pick?target=fld2&amp;root=6&amp;accept=image&amp;public=1&amp;folder=9"'));
[, $html] = $pick($erna, $token, $web + ['folder' => 3]);
check('a legacy folder: no line, no hint, no switch, no script', str_contains($html, 'data-upload="drop"') && !str_contains($html, 'data-upload-image') && !str_contains($html, 'name="adjust_each"')
    && !str_contains($html, 'Bildtyp:') && !str_contains($html, 'image-adjust'));

$kUpload = static fn (Closure $who, string $t, array $fields, string $name, string $bytes): array => $multipart($who, $t, $fields + $kachel, $name, $bytes);
$env  = $json($kUpload($erna, $token, ['folder_id' => '9', 'adjust_each' => '1'], 'Kachel eins.png', TestPng::bytes(90, 60)));
$kid  = (int) ($env['data']['id'] ?? 0);
$cmd  = array_column($env['commands'] ?? [], null, 'action');
$krow = array_values(array_filter($storeDocs(), static fn (array $r): bool => (int) $r['id'] === $kid))[0] ?? [];
check('switch on: saved into Kacheln with its image-type record', ($env['status'] ?? '') === 'success' && $kid > 0 && (int) ($krow['folder_id'] ?? 0) === 9 && !empty($krow['image']), json_encode($env));
check('… the grid as before, and «Bild anpassen» asked for, naming the picker\'s grid', ($cmd['replace-html']['target'] ?? '') === '#dms-pick-fld2 [data-dms-pick-grid]'
    && (int) ($cmd['dms-adjust']['id'] ?? 0) === $kid && ($cmd['dms-adjust']['url'] ?? '') === '/backend/documents/drive/adjust?region=dms-pick-fld2-list', json_encode($env['commands'] ?? []));
$env  = $json($kUpload($erna, $token, ['folder_id' => '9'], 'Kachel zwei.png', TestPng::bytes(120, 80)));
$kid2 = (int) ($env['data']['id'] ?? 0);
check('switch off: saved, no «Bild anpassen»', ($env['status'] ?? '') === 'success' && $kid2 > 0 && !in_array('dms-adjust', array_column($env['commands'] ?? [], 'action'), true), json_encode($env));
$env = $json($upload($erna, $token, ['folder_id' => '3', 'adjust_each' => '1'], 'Ohne Typ.png', TestPng::bytes(82, 50)));
check('switch posted into a legacy folder: saved, the server ignores it', ($env['status'] ?? '') === 'success' && !in_array('dms-adjust', array_column($env['commands'] ?? [], 'action'), true), json_encode($env));

$adjustDialog = static fn (Closure $who, string $t, string $query): array => $who('/backend/documents/drive/adjust?' . $query, null, $fetchHeaders($t));
[$s, $html] = $adjustDialog($erna, $token, 'ids=' . $kid . '&region=dms-pick-fld2-list');
check('the dialog for the queue: «Bild anpassen», the region in its form', $s === 200 && str_contains($html, 'data-dms-adjust') && str_contains($html, '<input type="hidden" name="region" value="dms-pick-fld2-list">'), "{$s} " . substr($html, 0, 300));
[, $bad] = $adjustDialog($erna, $token, 'ids=' . $kid . '&region=' . rawurlencode('x"] body [y'));
check('… a region that is no plain name is dropped', str_contains($bad, 'data-dms-adjust') && !str_contains($bad, 'name="region"'));
$apply = static function (Closure $who, string $t, string $html, int $id, ?string $region, array $crop = []) use ($fetchHeaders, $json): array {
    preg_match('/name="entity_csrf" value="([^"]+)"/', $html, $ec);
    preg_match('/name="seen_at" value="([^"]*)"/', $html, $sa);
    $body = $crop + ['id' => $id, 'entity_csrf' => $ec[1] ?? '', 'seen_at' => html_entity_decode($sa[1] ?? '', ENT_QUOTES), 'ids' => (string) $id,
        'crop_x' => '', 'crop_y' => '', 'crop_w' => '', 'crop_h' => '', 'format' => '', 'quality' => '', 'sharpen' => ''] + ($region !== null ? ['region' => $region] : []);
    preg_match('/data-fetch-post="([^"]+)"/', $html, $to); // its own address: a picture of the Drive carries the picker's state there
    return $json($who(html_entity_decode($to[1] ?? '/backend/documents/drive/adjust-apply', ENT_QUOTES), (string) json_encode($body), array_merge($fetchHeaders($t), ['Content-Type: application/json'])));
};
$env = $apply($erna, $token, $html, $kid, 'dms-pick-fld2-list');
check('«Übernehmen» from the picker: the grid reloads, only the dialog of this picture closes — no Drive panes', array_column($env['commands'] ?? [], 'action') === ['refresh-region', 'dms-adjust-close', 'dms-adjusted']
    && ($env['commands'][1]['id'] ?? null) === $kid
    && ($env['commands'][0]['name'] ?? '') === 'dms-pick-fld2-list', json_encode($env));
[, $html] = $adjustDialog($erna, $token, "ids={$kid},{$kid2}&region=dms-pick-fld2-list");
$env = $apply($erna, $token, $html, $kid, 'dms-pick-fld2-list', ['ids' => "{$kid},{$kid2}"]);
check('… a queue: no dialog in the answer, the script is told where the next picture is', array_column($env['commands'] ?? [], 'action') === ['refresh-region', 'dms-adjust-next']
    && $env['commands'][1] == ['action' => 'dms-adjust-next', 'id' => $kid, 'url' => "/backend/documents/drive/adjust?ids={$kid},{$kid2}&region=dms-pick-fld2-list&pos=1"], json_encode($env));
[$s, $h] = $adjustDialog($erna, $token, substr((string) strstr($env['commands'][1]['url'] ?? '', '?'), 1));
check('… and there it is', $s === 200 && str_contains($h, 'name="id" value="' . $kid2 . '"') && str_contains($h, '2 von 2'), (string) $s);
[, $html] = $adjustDialog($erna, $token, 'ids=' . $kid2);
$env = $apply($erna, $token, $html, $kid2, null);
check('… without a region (the Drive): the panes and the dialog closed, as before', !str_contains($html, 'name="region"')
    && in_array('.dms-drive__list', array_column($env['commands'] ?? [], 'target'), true) && in_array('close-modal', array_column($env['commands'] ?? [], 'action'), true), json_encode(array_column($env['commands'] ?? [], 'action')));

[$eddi, $eddiToken, $st] = $login('eddi');
$env  = $json($kUpload($eddi, $eddiToken, ['folder_id' => '9', 'adjust_each' => '1'], 'Eddis Kachel.png', TestPng::bytes(150, 100)));
$eid  = (int) ($env['data']['id'] ?? 0);
check('an editor (write on Kacheln): his upload asks for «Bild anpassen»', $st === 200 && ($env['status'] ?? '') === 'success' && in_array('dms-adjust', array_column($env['commands'] ?? [], 'action'), true), json_encode($env));
[$s, $html] = $adjustDialog($eddi, $eddiToken, 'ids=' . $eid . '&region=dms-pick-fld2-list');
check('… and reaches the dialog for it (EDITOR on the adjust actions, `manage` as owner)', $s === 200 && str_contains($html, 'data-dms-adjust'), "{$s} " . substr($html, 0, 300));
[$s, $html] = $adjustDialog($eddi, $eddiToken, 'ids=' . $kid);
check('… not for erna\'s picture (no manage): nothing to adjust', !str_contains($html, 'data-dms-adjust'), "{$s} " . substr($html, 0, 300));
[$s, $html] = $eddi('/backend/documents/drive/list', null, $fetchHeaders($eddiToken));
check('… the Drive itself stays closed to him', !str_contains($html, 'data-drive-scope'), "{$s} " . substr($html, 0, 200));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(J) the picker of one folder\n";
$slot  = ['target' => 'tile', 'slot' => '21', 'label' => 'Kachel', 'public' => '1'];
$tile  = static fn (string $html, int $id): string => preg_match('#<div class="dms-pick__item" data-dms-pick-tile="dms-pick-tile-zoom-' . $id . '">.*?</div>\s*</div>#s', $html, $m) === 1 ? $m[0] : '';
$drive = static fn (Closure $who, string $t, array $q = []): string => $pick($who, $t, $q + $slot + ['view' => 'drive'])[1];
$copy  = static fn (Closure $who, string $t, int $doc, array $q = []): array => $json($who('/backend/documents/drive/pick-copy', $q + $slot + ['doc' => (string) $doc], $fetchHeaders($t)));
$rowOf = static fn (int $id): array => array_values(array_filter($storeDocs(), static fn (array $r): bool => (int) $r['id'] === $id))[0] ?? [];
$actions = static fn (array $env): array => array_column($env['commands'] ?? [], 'action');
$docNamed = static fn (string $name, int $folder): int => (int) (array_values(array_filter($storeDocs(), static fn (array $r): bool => $r['original_name'] === $name && (int) $r['folder_id'] === $folder))[0]['id'] ?? 0);

[$s, $html] = $pick($erna, $token, $slot + ['value' => '212', 'root' => 'web', 'folder' => '3']);
check('the window: named after the field, mask and entity as without a slot', $s === 200 && str_contains($html, 'data-window="dms-pick"')
    && str_contains($html, 'data-window-entity="media-field:tile"') && str_contains($html, 'data-window-title="Kachel auswählen"'), "{$s} " . substr($html, 0, 400));
check('… no tree; the path leads to the folder, with its delivery', !str_contains($html, 'dms-pick__tree') && str_contains($html, '<span class="dms-pick__up">Elemente › Haus › </span><strong>Kachel</strong>') && str_contains($html, '>öffentlich<'));
check('… two tabs, «Hochladen» first and active', preg_match('#<nav class="be-viewtabs[^>]*>\s*<a class="be-viewtabs__tab is-active"[^>]*data-window-link aria-current="page">Hochladen</a>\s*<a class="be-viewtabs__tab" href="[^"]*view=drive"[^>]*>Aus dem Drive</a>#', $html) === 1);
check('… the type lines: a label from the config, else the name as words; the video\'s sizes in the order of the config', str_contains(strip_tags($html), 'Bildtypen: Tile hoch · 200 × 300 · WebP, Breite Kachel · 300 × 200 · WebP')
    && str_contains(strip_tags($html), 'Videotyp: Kachel Video · 550 × 800, 1100 × 1600 · MP4'), substr(strip_tags($html), 0, 600));
check('… the hint asks for the least of both types, not opaque', str_contains(html_entity_decode($html, ENT_QUOTES | ENT_HTML5), 'data-upload-image="{"width":200,"height":200}"'));
check('… the upload form names the slot and no other target; `root` and `folder` are not read', str_contains($html, 'name="slot" value="21"') && !str_contains($html, 'name="folder_id"') && !str_contains($html, 'name="root"') && !str_contains($html, 'name="accept"'));
check('… the element the field holds is marked', str_contains($b = $item($html, 212), 'is-fresh') && str_contains($b, 'aria-current="true"') && str_contains($b, '331 × 210'), $b);
check('… a document without a type of the folder is no choice', str_contains($b = $item($html, 213), 'disabled') && str_contains($b, 'Kein Typ dieses Ordners'), $b);
check('… both scripts and the help', str_contains($html, 'media-pick') && str_contains($html, 'image-adjust') && str_contains($html, 'Warum fehlt ein Bild?'));
[, $html] = $pick($erna, $token, ['label' => '<b>x</b>'] + $slot);
check('a hostile label is escaped', !str_contains($html, '<b>x</b>') && str_contains($html, '&lt;b&gt;x'));

[$s, $html] = $pick($erna, $token, ['slot' => '22'] + $slot);
check('a folder without a configured type: a plain folder with both tabs and the upload (section M)', $s === 200 && !str_contains($html, 'konfiguriert')
    && str_contains($html, 'data-upload=') && str_contains($html, 'be-viewtabs') && !str_contains($html, 'type-hint'), "{$s} " . substr(strip_tags($html), 0, 300));
$missing = [];
foreach (['5' => 'unreadable', '999' => 'unknown', '1' => 'the drive root', '21x' => 'no id'] as $id => $label) {
    $missing[$label] = trim(strip_tags(preg_match('#<div class="dms-pick .*?</div>#s', $pick($erna, $token, ['slot' => (string) $id] + $slot)[1], $m) === 1 ? $m[0] : ''));
}
check('an unreadable, an unknown and a malformed slot read alike', $missing['unreadable'] === 'Ablageort nicht gefunden.' && $missing['unknown'] === $missing['unreadable'] && $missing['no id'] === $missing['unreadable'], json_encode($missing, JSON_UNESCAPED_UNICODE));
[$s, $html] = $pick($eddi, $eddiToken, $slot);
check('an editor with the slot alone: the path names no folder he may not read', $s === 200 && str_contains($html, '<strong>Kachel</strong>') && !str_contains($html, 'Elemente') && !str_contains($html, 'Haus'), "{$s} " . substr(strip_tags($html), 0, 300));

$html = $drive($erna, $token);
check('«Aus dem Drive»: what fits is there, elements of other slots too', $tile($html, 200) !== '' && $tile($html, 201) !== '' && $tile($html, 206) !== '' && $tile($html, 211) !== '', substr(strip_tags($html), 0, 500));
$never = ['geheim', 'kammer', 'Geheim', 'Kammer', 'tresorbild', 'Tresor', 'inaktiv-gross', 'im-inaktiven', 'Still', 'geloescht', 'knapp', 'hausplan'];
check('… nothing unreadable, sealed, inactive, deleted, too small or of another format, by name or number', array_filter($never, static fn (string $w): bool => str_contains($html, $w)) === []
    && preg_match('/preview\?id=(202|204|205|207|208|209|210|214)\b/', $html) === 0, implode(', ', array_filter($never, static fn (string $w): bool => str_contains($html, $w))));
$b = $tile($html, 203);
check('… the tile: picture and info button open the enlargement, only «Übernehmen» submits', substr_count($b, 'popovertarget="dms-pick-tile-zoom-203" popovertargetaction="show"') === 2
    && substr_count($b, 'type="submit"') === 1 && str_contains($b, 'form="dms-pick-tile-copy" name="doc" value="203"') && str_contains($b, '>Übernehmen</button>'), $b);
check('… it names folder, size and «geschützt»; a public one not', str_contains($b, 'Webseite › Intern') && str_contains($b, '322 × 210') && str_contains($b, '>geschützt<') && !str_contains($tile($html, 200), 'geschützt'), $b);
check('… newest first', strpos($html, 'zoom-211"') < strpos($html, 'zoom-203"') && strpos($html, 'zoom-203"') < strpos($html, 'zoom-200"'));
check('… the folder filter offers the readable folders with such pictures', str_contains($html, '>Alle Ordner<') && preg_match('#href="[^"]*[?&;]in=3["&]#', $html) === 1 && preg_match('#[?&;]in=(5|8|30|31|7)["&]#', $html) === 0);
$html = $drive($erna, $token, ['in' => '2']);
check('folder filter: the folder and those below it', $tile($html, 200) !== '' && $tile($html, 203) !== '' && $tile($html, 211) === '' && str_contains($html, '>Zurücksetzen</a>'));
check('… a folder that is not offered filters nothing and is not told apart', str_contains($h = $drive($erna, $token, ['in' => '5']), 'zoom-211"') && !str_contains($h, '>Zurücksetzen</a>'));
$html = $drive($erna, $token, ['f_name' => 'SCHEU']);
check('search by file name', $tile($html, 200) !== '' && $tile($html, 201) === '' && str_contains($html, 'section-badge" title="Bilder">1<'));
check('… for a hidden one: the plain empty answer', str_contains($h = $drive($erna, $token, ['f_name' => 'geheim']), 'Kein passendes Bild gefunden.') && str_contains($h, 'section-badge" title="Bilder">0<'));
check('a JPG folder: a transparent picture is not offered', $tile($h = $drive($erna, $token, ['slot' => '23']), 206) === '' && $tile($h, 200) !== '' && $tile($h, 201) === '');
check('a folder that does not deliver publicly: no list, the reason', str_contains($h = $drive($erna, $token, ['slot' => '25']), 'liefert nicht öffentlich aus') && !str_contains($h, 'dms-pick__grid'));
$html = $drive($leo, $leoToken, ['slot' => '21']);
check('without write (leo): no list, the reason', str_contains($html, 'darfst du nichts hochladen') && !str_contains($html, 'dms-pick__grid'));

$count  = count($storeDocs());
$before = $rowOf(203);
foreach ([
    ['an unreadable picture', $erna, $token, 202, [], 'gibt es hier nicht'],
    ['an unknown one', $erna, $token, 999, [], 'gibt es hier nicht'],
    ['one below a sealed folder', $chef, $chefToken, 204, [], 'versiegelt'],
    ['a too small one', $erna, $token, 210, [], 'zu klein'],
    ['an inactive one', $erna, $token, 205, [], 'passt nicht'],
    ['a GIF', $erna, $token, 214, [], 'passt nicht'],
    ['a transparent one into a JPG folder', $erna, $token, 206, ['slot' => '23'], 'Transparenz'],
    ['into an unreadable folder', $erna, $token, 200, ['slot' => '5'], 'Ablageort nicht gefunden'],
    ['without a slot', $erna, $token, 200, ['slot' => ''], 'Ablageort nicht gefunden'],
    ['without write', $leo, $leoToken, 200, [], 'darfst du nichts hochladen'],
] as [$label, $who, $t, $doc, $q, $word]) {
    $env = $copy($who, $t, $doc, $q);
    check("«Übernehmen» refused: {$label}", ($env['status'] ?? '') !== 'success' && !isset(array_flip($actions($env))['dms-adjust']) && str_contains((string) json_encode($env, JSON_UNESCAPED_UNICODE), $word), json_encode($env, JSON_UNESCAPED_UNICODE));
}
check('… nothing stored by any of them', count($storeDocs()) === $count);
[$s] = $erna('/backend/documents/drive/pick-copy', $slot + ['doc' => '200'], ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest']);
check('… nor without the CSRF token', count($storeDocs()) === $count, (string) $s);

$says0 = static fn (array $env, string $word): bool => str_contains((string) json_encode($env, JSON_UNESCAPED_UNICODE), $word);
$region   = 'dms-pick-tile-list';
$sentence = 'Dieses Bild war schon im Ordner. Was du hier änderst, gilt überall, wo es verwendet wird.';
$env = $copy($erna, $token, 203);
$cid = (int) ($env['data']['id'] ?? 0);
$row = $rowOf($cid);
check('«Übernehmen», switch off: a new element in the slot, computed as the type its shape gives', ($env['status'] ?? '') === 'success' && $cid > 214 && (int) ($row['folder_id'] ?? 0) === 21 && ($row['profile'] ?? '') === 'tile-quer' && array_key_exists('t300', $row['variants'] ?? []), json_encode($env));
check('… chosen at once: the field is filled, the picker closes, nobody is asked', $actions($env) === ['close-modal', 'set-value', 'replace-html', 'focus'] && ($env['commands'][1]['value'] ?? '') === (string) $cid, json_encode($env['commands'] ?? []));
check('… owned by the person, the source named and untouched', (int) ($row['owner_id'] ?? 0) === 7 && (int) ($row['created_by'] ?? 0) === 7 && (int) ($row['meta']['copiedFrom'] ?? 0) === 203 && $rowOf(203) === $before);
$env = $copy($erna, $token, 203);
check('the same original again, switch off: the same element, chosen', (int) ($env['data']['id'] ?? 0) === $cid && in_array('set-value', $actions($env), true) && count($storeDocs()) === $count + 1, json_encode($env));
$env = $copy($erna, $token, 203, ['adjust_each' => '1']);
$cmd = array_column($env['commands'] ?? [], null, 'action');
check('… switch on: «Bild anpassen» for the existing one, told that it was there', ($cmd['dms-adjust'] ?? null) == ['action' => 'dms-adjust', 'id' => $cid, 'url' => '/backend/documents/drive/adjust?region=' . $region, 'known' => true]
    && ($cmd['dms-pick-fresh'] ?? null) == ['action' => 'dms-pick-fresh', 'region' => $region, 'id' => $cid, 'adjust' => true] && !isset($cmd['close-modal']) && count($storeDocs()) === $count + 1, json_encode($env));
[, $html] = $adjustDialog($erna, $token, "ids={$cid}&region={$region}&known={$cid}");
check('… the dialog says that the change shows everywhere, and that a protected original is public here', str_contains($html, $sentence) && str_contains($html, 'Das Original ist geschützt. Die Kopie wird öffentlich ausgeliefert.'));
[, $h] = $adjustDialog($erna, $token, 'ids=' . $cid);
check('… only there, not in the Drive', !str_contains($h, 'Das Original ist geschützt'));
$env = $apply($erna, $token, $html, $cid, $region, ['crop_x' => '4', 'crop_y' => '4', 'crop_w' => '300', 'crop_h' => '200']);
check('… applied: the picker hears which picture', $actions($env) === ['refresh-region', 'dms-adjust-close', 'dms-adjusted'] && ($env['commands'][1]['id'] ?? null) === $cid && ($env['commands'][2]['region'] ?? '') === $region && (int) ($env['commands'][2]['id'] ?? 0) === $cid, json_encode($env));
$env = $copy($eddi, $eddiToken, 212, ['adjust_each' => '1']);
check('… a colleague without `manage` on the existing one: chosen as it is, no dialog', $actions($env) === ['close-modal', 'set-value', 'replace-html', 'focus'] && ($env['commands'][1]['value'] ?? '') === '212' && count($storeDocs()) === $count + 1, json_encode($env, JSON_UNESCAPED_UNICODE));

// The switch on, a picture that is not in the folder: nothing is stored before «Übernehmen» of the dialog.
$stored = $storeDocs();
/** The dialog a `dms-adjust` command opens, as the script asks for it. */
$opened = static function (Closure $who, string $t, array $env) use ($adjustDialog, $actions): string {
    $c = array_column($env['commands'] ?? [], null, 'action')['dms-adjust'] ?? null;
    return $c === null ? '' : $adjustDialog($who, $t, substr((string) strstr($c['url'], '?'), 1) . '&ids=' . $c['id'])[1];
};
$island = static fn (string $html): array => preg_match('#<script type="application/json" data-adjust-data>(.*?)</script>#s', $html, $m) === 1 ? (array) json_decode($m[1], true) : [];
$jsonTo = static fn (Closure $who, string $t, string $url, array $body): array => $json($who($url, (string) json_encode($body), array_merge($fetchHeaders($t), ['Content-Type: application/json'])));
$env  = $copy($erna, $token, 200, ['adjust_each' => '1']);
$cmd  = array_column($env['commands'] ?? [], null, 'action');
check('switch on, a new picture: the dialog for the SOURCE, the picker waits for its copy', ($env['status'] ?? '') === 'success' && $actions($env) === ['dms-pick-fresh', 'dms-adjust']
    && ($cmd['dms-pick-fresh'] ?? null) == ['action' => 'dms-pick-fresh', 'region' => $region, 'id' => 200, 'adjust' => true, 'take' => true]
    && ($cmd['dms-adjust']['id'] ?? 0) === 200 && str_contains($cmd['dms-adjust']['url'] ?? '', "region={$region}&take=1&") && str_contains($cmd['dms-adjust']['url'] ?? '', 'slot=21'), json_encode($env));
$html = $opened($erna, $token, $env);
$cfg  = $island($html);
check('… it has the types of the field\'s folder, the frame of the one its shape gives, no wrong sentence', str_contains($html, 'data-dms-adjust') && str_contains($html, 'data-adjust-type') && ($cfg['target'] ?? null) == ['w' => 300, 'h' => 200]
    && !str_contains($html, 'Das Original ist geschützt') && !str_contains($html, $sentence), substr(strip_tags($html), 0, 400));
[, $h] = $adjustDialog($erna, $token, substr((string) strstr($cfg['urls']['type'] ?? '', '?'), 1) . 'tile-hoch');
check('… another «Bildtyp» of that folder', ($island($h)['target'] ?? null) == ['w' => 200, 'h' => 300], substr(strip_tags($h), 0, 300));
preg_match('/name="entity_csrf" value="([^"]+)"/', $html, $ec);
$values = ['id' => 200, 'entity_csrf' => $ec[1] ?? '', 'image_type' => 'tile-quer', 'crop_x' => '10', 'crop_y' => '5', 'crop_w' => '300', 'crop_h' => '200', 'format' => '', 'quality' => '', 'sharpen' => ''];
$env    = $jsonTo($erna, $token, $cfg['urls']['preview'] ?? '/', $values);
[$s, $bytes] = $erna((string) ($env['data']['ours']['url'] ?? '/'), null, []);
check('… its preview, and the files behind it', ($env['status'] ?? '') === 'success' && $s === 200 && strlen($bytes) === ($env['data']['ours']['bytes'] ?? -1), json_encode($env));
preg_match('/<img src="([^"]+)"[^>]*data-adjust-stage-img/', $html, $im);
[$s] = $erna(html_entity_decode($im[1] ?? '/', ENT_QUOTES), null, []);
check('… its large picture', $s === 200, (string) $s);
[, $h] = $adjustDialog($eddi, $eddiToken, substr((string) strstr($cmd['dms-adjust']['url'] ?? '', '?'), 1) . '&ids=202');
check('… not for a source the person may not read', !str_contains($h, 'data-dms-adjust') && str_contains($h, 'gibt es hier nicht'), substr($h, 0, 300));
foreach ([
    ['without `write` on the folder', $leo, $leoToken, 'ids=200&take=1&target=tile&slot=21&public=1', 'nichts hochladen'],
    ['a sealed source', $chef, $chefToken, 'ids=204&take=1&target=tile&slot=21&public=1', 'passt nicht'],
    ['one too small for the folder', $erna, $token, 'ids=210&take=1&target=tile&slot=21&public=1', 'passt nicht'],
    ['an unreadable folder', $erna, $token, 'ids=200&take=1&target=tile&slot=5', 'Ablageort nicht gefunden'],
    ['no folder at all', $erna, $token, 'ids=200&take=1', 'Ablageort nicht gefunden'],
    ['a folder that does not deliver publicly', $erna, $token, 'ids=200&take=1&target=tile&slot=25&public=1', 'liefert nicht öffentlich aus'],
] as [$label, $who, $t, $q, $word]) {
    [, $h] = $adjustDialog($who, $t, $q);
    check("… a forged address, {$label}: no dialog, the reason", !str_contains($h, 'data-dms-adjust') && $says0((array) json_decode($h, true), $word), substr($h, 0, 300));
    if ($who === $erna && str_starts_with($q, 'ids=200')) { // her token and stamp for picture 200 are right: the address alone is judged
        $env = $jsonTo($erna, $token, '/backend/documents/drive/adjust-apply?' . $q, ['region' => $region, 'seen_at' => $rowOf(200)['checksum']] + $values);
        check('… «Übernehmen» sent there: refused with it', ($env['status'] ?? '') !== 'success' && $says0($env, $word) && $storeDocs() === $stored, json_encode($env, JSON_UNESCAPED_UNICODE));
    }
}
$env = $jsonTo($erna, $token, $cfg['urls']['discard'] ?? '/', ['id' => 200, 'entity_csrf' => $ec[1] ?? '']);
check('… closed without «Übernehmen»: nothing was stored, no record touched', ($env['status'] ?? '') === 'success' && $storeDocs() === $stored, json_encode($env));
$env = $apply($erna, $token, preg_replace('/name="seen_at" value="[^"]*"/', 'name="seen_at" value="x"', $html), 200, $region, ['crop_x' => '10', 'crop_y' => '5', 'crop_w' => '300', 'crop_h' => '200']);
check('… the source got other bytes meanwhile: refused', ($env['status'] ?? '') === 'stale' && $storeDocs() === $stored, json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $apply($erna, $token, $html, 200, $region, ['crop_x' => '10', 'crop_y' => '5', 'crop_w' => '300', 'crop_h' => '200']);
$new = (int) ($env['data']['id'] ?? 0);
$row = $rowOf($new);
check('«Übernehmen» of the dialog makes the copy, with this crop and set by a person', count($storeDocs()) === count($stored) + 1 && (int) ($row['folder_id'] ?? 0) === 21 && (int) ($row['meta']['copiedFrom'] ?? 0) === 200 && (int) ($row['owner_id'] ?? 0) === 7
    && ($row['image']['crop'] ?? null) == ['x' => 10, 'y' => 5, 'w' => 300, 'h' => 200] && ($row['image']['cropAuto'] ?? null) === false && ($row['profile'] ?? '') === 'tile-quer' && isset($row['variants']['t300'], $row['variants']['t150']), json_encode($row));
check('… its dialog closes, the picker hears of the copy by its source; the source is as it was', $actions($env) === ['refresh-region', 'dms-adjust-close', 'dms-adjusted'] && ($env['commands'][1]['id'] ?? 0) === 200
    && $env['commands'][2] == ['action' => 'dms-adjusted', 'region' => $region, 'id' => $new, 'take' => 200] && $rowOf(200) == (array_column($stored, null, 'id')[200] ?? null), json_encode($env));
$env = $apply($erna, $token, $html, 200, $region, ['crop_x' => '0', 'crop_y' => '0', 'crop_w' => '300', 'crop_h' => '200']);
check('… once more from the same dialog: refused, no second copy, the first keeps its crop', $says0($env, 'inzwischen in diesem Ordner') && count($storeDocs()) === count($stored) + 1 && $rowOf($new) === $row, json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $json($choose($erna, $token, $slot + ['doc' => (string) $new]));
check('… its choice fills the field', in_array('set-value', $actions($env), true), json_encode($env));

[, $html] = $pick($erna, $token, $slot);
$tabs2 = static fn (string $html): array => preg_match_all('#<a class="be-viewtabs__tab[^"]*" href="([^"]*)"#', $html, $m) ? array_map(static fn (string $u): bool => str_contains($u, 'adjust_each=1'), $m[1]) : [];
$on    = static fn (string $html): ?bool => preg_match('#<input type="checkbox"[^>]*name="adjust_each"[^>]*>#', $html, $m) === 1 ? str_contains($m[0], ' checked') : null;
check('the switch: off when the picker opens, on both tabs', $on($html) === false && $on($drive($erna, $token)) === false && $tabs2($html) === [false, false]);
check('… on one tab, on the other', $on($pick($erna, $token, $slot + ['adjust_each' => '1'])[1]) === true && $on($h = $drive($erna, $token, ['adjust_each' => '1'])) === true && $tabs2($h) === [true, true]);
check('… inside the copy form', preg_match('#<form method="post" action="[^"]*pick-copy".*?name="adjust_each".*?</form>#s', $h) === 1);
check('… not where the folder has no image type', $on($drive($erna, $token, ['slot' => '22'])) === null);
[$s] = $chef('/backend/documents/drive/pick-copy', $slot + ['doc' => '201', 'csrf_token' => $chefToken]);
check('without the script: copied, back to the picker with the number', $s === 303 && count(array_filter($storeDocs(), static fn (array $r): bool => (int) ($r['meta']['copiedFrom'] ?? 0) === 201)) === 1, (string) $s);

$env = $json($choose($erna, $token, $slot + ['doc' => (string) $cid]));
check('the choice: fills the field and closes the picker', $actions($env) === ['close-modal', 'set-value', 'replace-html', 'focus'] && ($env['commands'][1]['value'] ?? '') === (string) $cid, json_encode($env));
foreach ([[200, 'a picture outside the slot', 'nicht im Ordner'], [213, 'one without a type', 'Kein Typ dieses Ordners'], [202, 'an unreadable one', 'gibt es hier nicht']] as [$id, $label, $word]) {
    $env = $json($choose($erna, $token, $slot + ['doc' => (string) $id]));
    check("… refused: {$label}", !in_array('set-value', $actions($env), true) && str_contains((string) json_encode($env, JSON_UNESCAPED_UNICODE), $word), json_encode($env, JSON_UNESCAPED_UNICODE));
}

$count = count($storeDocs());
$env   = $json($multipart($erna, $token, $slot + ['folder_id' => '3'], 'neu.png', TestPng::bytes(340, 220)));
$cmd   = array_column($env['commands'] ?? [], null, 'action');
check('upload: into the slot whatever folder the request names; the picker may choose it at once', ($env['status'] ?? '') === 'success' && (int) ($rowOf((int) ($env['data']['id'] ?? 0))['folder_id'] ?? 0) === 21
    && ($cmd['dms-pick-fresh']['adjust'] ?? null) === false && !isset($cmd['dms-adjust']) && str_contains($cmd['replace-html']['html'] ?? '', 'data-dms-pick-fresh'), json_encode($env));
$env = $json($multipart($erna, $token, $slot + ['adjust_each' => '1'], 'neu-2.png', TestPng::bytes(341, 220)));
check('… with «Bilder einzeln anpassen»: after that dialog', (array_column($env['commands'] ?? [], null, 'action')['dms-pick-fresh']['adjust'] ?? null) === true && in_array('dms-adjust', $actions($env), true), json_encode($env));
$env = $json($multipart($erna, $token, $slot, 'preisliste.pdf', $pdf));
check('… a PDF: what the folder takes, named', ($env['data']['message'] ?? '') === 'Dieser Ordner nimmt: Tile hoch, Breite Kachel, Kachel Video', json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $json($multipart($erna, $token, ['slot' => '22'] + $slot, 'x.png', TestPng::bytes(342, 220)));
check('… a folder without a type takes it as it is', ($env['status'] ?? '') === 'success' && (int) ($rowOf((int) ($env['data']['id'] ?? 0))['folder_id'] ?? 0) === 22 && count($storeDocs()) === $count + 3, json_encode($env));

// The same file again (popup-stack-bauplan stage 5, owner 2026-12-30): the picture that is there is chosen.
$count  = count($storeDocs());
$before = $storeDocs();
$fresh  = $docNamed('neu.png', 21);
$again  = static fn (Closure $who, string $t, array $q, string $name, string $bytes): array => $json($multipart($who, $t, $q + $slot, $name, $bytes));
$env = $again($erna, $token, [], 'neu.png', TestPng::bytes(340, 220));
$cmd = array_column($env['commands'] ?? [], null, 'action');
check('a picture that is already there, switch off: `duplicate`, and the existing one is chosen', ($env['status'] ?? '') === 'duplicate' && $fresh > 0 && ($env['data'] ?? null) == ['id' => $fresh, 'name' => 'neu.png']
    && ($cmd['dms-pick-fresh'] ?? null) == ['action' => 'dms-pick-fresh', 'region' => $region, 'id' => $fresh, 'adjust' => false] && !isset($cmd['dms-adjust']), json_encode($env));
check('… the grid shows it, marked, as after an upload', ($cmd['replace-html']['target'] ?? '') === '#dms-pick-tile [data-dms-pick-grid]' && str_contains($item($cmd['replace-html']['html'] ?? '', $fresh), 'data-dms-pick-fresh'), substr((string) json_encode($cmd['replace-html'] ?? null), 0, 300));
$env = $again($erna, $token, ['adjust_each' => '1'], 'neu.png', TestPng::bytes(340, 220));
$cmd = array_column($env['commands'] ?? [], null, 'action');
check('… switch on: «Bild anpassen» for the existing one, the choice waits for it', ($env['status'] ?? '') === 'duplicate' && ($cmd['dms-pick-fresh']['adjust'] ?? null) === true && ($cmd['dms-pick-fresh']['id'] ?? 0) === $fresh
    && ($cmd['dms-adjust'] ?? null) == ['action' => 'dms-adjust', 'id' => $fresh, 'url' => '/backend/documents/drive/adjust?region=' . $region, 'known' => true], json_encode($env));
[, $html] = $adjustDialog($erna, $token, "ids={$fresh}&region={$region}&known={$fresh}");
check('… the dialog says before «Übernehmen» that the change shows wherever the picture is used', str_contains($html, 'data-dms-adjust') && str_contains($html, $sentence) && str_contains($html, '<input type="hidden" name="known" value="' . $fresh . '">'), substr(strip_tags($html), 0, 300));
[, $h] = $adjustDialog($erna, $token, "ids={$fresh}&region={$region}");
check('… not for a picture that has just come in', str_contains($h, 'data-dms-adjust') && !str_contains($h, $sentence) && !str_contains($h, 'name="known"'));
[, $h] = $adjustDialog($erna, $token, "ids={$cid},{$fresh}&region={$region}&known={$fresh},999,x");
check('… in a queue only at the pictures that were there, and the next address keeps them', str_contains($h, '1 von 2') && !str_contains($h, $sentence)
    && str_contains(str_replace('\u0026', '&', $h), "ids={$cid},{$fresh}&region={$region}&known={$fresh}&pos=1"), substr($h, -1500));
$env = $apply($erna, $token, $h, $cid, $region, ['ids' => "{$cid},{$fresh}", 'known' => (string) $fresh, 'crop_x' => '4', 'crop_y' => '4', 'crop_w' => '300', 'crop_h' => '200']);
check('… after «Übernehmen» too', str_ends_with((string) (array_column($env['commands'] ?? [], null, 'action')['dms-adjust-next']['url'] ?? ''), "&known={$fresh}&pos=1"), json_encode($env));
$env = $apply($erna, $token, $html, $fresh, $region, ['crop_x' => '10', 'crop_y' => '5', 'crop_w' => '300', 'crop_h' => '200']);
check('… applied: the existing picture has the new crop, the picker hears of it', ($rowOf($fresh)['image']['crop'] ?? null) == ['x' => 10, 'y' => 5, 'w' => 300, 'h' => 200] && in_array('dms-adjusted', $actions($env), true), json_encode([$env, $rowOf($fresh)['image'] ?? null]));
check('… no second copy by any of it', count($storeDocs()) === $count);

$before = $storeDocs();
/** Today's answer and the reason: no id, no command. */
$plain = static fn (array $env, ?string $reason): bool => ($env['status'] ?? '') === 'duplicate' && array_keys($env['data'] ?? []) === ($reason === null ? ['name'] : ['name', 'reason'])
    && ($reason === null || $env['data']['reason'] === $reason) && ($env['commands'] ?? []) === [];
$env = $again($eddi, $eddiToken, [], 'neu.png', TestPng::bytes(340, 220));
check('a colleague\'s picture (`write`, no `manage`), switch off: chosen like by a click on its tile', ($env['data']['id'] ?? 0) === $fresh && in_array('dms-pick-fresh', $actions($env), true), json_encode($env));
$env = $again($eddi, $eddiToken, ['adjust_each' => '1'], 'neu.png', TestPng::bytes(340, 220));
check('… switch on: he may not adjust it, nothing is chosen, the row says why', $plain($env, 'Das vorhandene Bild darfst du nicht anpassen. Ein Klick darauf wählt es, wie es ist.'), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $again($erna, $token, [], 'ohne-typ.png', TestPng::bytes(332, 210));
check('one without a type of the folder: nothing chosen, the reason of its tile', $plain($env, 'Das vorhandene Bild ist hier nicht wählbar: Kein Typ dieses Ordners.'), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $again($erna, $token, ['adjust_each' => '1'], 'geschuetzt.png', TestPng::bytes(333, 210));
check('one that is not delivered openly, in a field that needs it: the same', $plain($env, 'Das vorhandene Bild ist hier nicht wählbar: Nicht öffentlich (geschützt).'), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $again($erna, $token, ['public' => '0'], 'geschuetzt.png', TestPng::bytes(333, 210));
check('… in a field that does not: chosen', ($env['data']['id'] ?? 0) === 215 && in_array('dms-pick-fresh', $actions($env), true), json_encode($env));
$env = $json($upload($erna, $token, ['folder_id' => '3'], 'bild.png', $png));
check('a picker without a slot: the answer as before, nothing chosen', $plain($env, null), json_encode($env));
$env = $driveUpload($chef, $chefToken, ['folder_id' => '21', 'adjust_each' => '1'], 'neu.png', TestPng::bytes(340, 220));
check('the Drive\'s own upload: the answer as before', $plain($env, null), json_encode($env));
check('… and none of these changed a document', $storeDocs() === $before);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(L) films in the picker of one folder\n";
$vSlot = ['target' => 'tile', 'slot' => '21', 'public' => '1'];
/** A request to one of the Drive controller's actions: the picker's state in the query, as the script sends it. */
$send = static function (Closure $who, string $t, string $action, array $query, array $fields = [], array $files = []) use ($fetchHeaders, $json): array {
    $boundary = 'z77' . bin2hex(random_bytes(8));
    $body     = '';
    foreach ($fields as $name => $value) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
    }
    foreach ($files as $name => $bytes) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"; filename=\"blob\"\r\nContent-Type: application/octet-stream\r\n\r\n{$bytes}\r\n";
    }
    [$s, $raw] = $who('/backend/documents/drive/' . $action . '?' . http_build_query($query), $body . "--{$boundary}--\r\n", array_merge($fetchHeaders($t), ["Content-Type: multipart/form-data; boundary={$boundary}"]));

    return ['http' => $s] + $json([$s, $raw]);
};
$begin = static fn (Closure $who, string $t, array $q, string $name, string $bytes, array $extra = [], string $action = 'pick-chunk-begin'): array
    => $send($who, $t, $action, $q, $extra + ['name' => $name, 'size' => (string) strlen($bytes)]);
/** begin, append, stage: the answer of the last one, with the upload id. */
$film = static function (Closure $who, string $t, array $q, string $name, string $bytes) use ($send, $begin): array {
    $id = (string) ($begin($who, $t, $q, $name, $bytes)['uploadId'] ?? '');
    $send($who, $t, 'pick-chunk-append', $q, ['upload_id' => $id, 'index' => '0', 'sha256' => hash('sha256', $bytes)], ['chunk' => $bytes]);

    return ['uploadId' => $id] + $send($who, $t, 'pick-chunk-stage', $q, ['upload_id' => $id]);
};
$videoWindow = static fn (Closure $who, string $t, array $q): array => $who('/backend/documents/drive/pick-video?' . http_build_query($q), null, $fetchHeaders($t));
$videoApply  = static function (Closure $who, string $t, array $q, string $html, array $body, string $action = 'pick-video-apply') use ($fetchHeaders, $json): array {
    preg_match('/name="entity_csrf" value="([^"]+)"/', $html, $ec);
    preg_match('/name="seen_at" value="([^"]*)"/', $html, $sa);
    $body += ['entity_csrf' => $ec[1] ?? '', 'seen_at' => html_entity_decode($sa[1] ?? '', ENT_QUOTES), 'type' => 'tile-video', 'second' => 1];

    return $json($who('/backend/documents/drive/' . $action . '?' . http_build_query($q), (string) json_encode($body), array_merge($fetchHeaders($t), ['Content-Type: application/json'])));
};
$waiting = static fn (): int => count(glob($site . '/data/dms/chunks/*/manifest.json') ?: []);
$says    = static fn (array $env, string $word): bool => str_contains((string) json_encode($env, JSON_UNESCAPED_UNICODE), $word);
$jpeg    = static function (int $w, int $h): string {
    ob_start();
    imagejpeg(imagecreatetruecolor($w, $h), null, 80);

    return (string) ob_get_clean();
};
$count = count($storeDocs());

[, $html] = $pick($eddi, $eddiToken, $slot);
preg_match('/data-upload-transport-config="([^"]*)"/', $html, $m);
$wire = (array) json_decode(html_entity_decode($m[1] ?? '', ENT_QUOTES | ENT_HTML5), true);
check('the upload zone: films alone go in pieces, to the picker\'s endpoints, and end staged', str_contains($html, 'data-upload-transport="dms-chunk"') && ($wire['prefix'] ?? '') === 'pick-' && ($wire['only'] ?? '') === '.mp4'
    && ($wire['always'] ?? false) === true && ($wire['finish'] ?? '') === 'chunk-stage' && ($wire['query'] ?? '') === 'target=tile&public=1&slot=21' && ($wire['chunkBytes'] ?? 0) > 0, json_encode($wire));
check('… its scripts, the hint; an empty field names no video', str_contains($html, 'chunk-upload') && str_contains($html, 'video-assign') && str_contains($html, 'grosse Dateien werden in Teilen übertragen') && !str_contains($html, 'data-dms-pick-video'));
[, $html] = $pick($erna, $token, ['slot' => '23'] + $slot);
check('… a folder without a video type: neither transport nor scripts', str_contains($html, 'data-upload="drop"') && !str_contains($html, 'data-upload-transport') && !str_contains($html, 'video-assign'));

$small = TestMp4::bytes(550, 800, 'small');
$large = TestMp4::bytes(1100, 1600, 'large');
$one   = $film($eddi, $eddiToken, $vSlot, 'hof-film.mp4', $small);
$fid   = $one['uploadId'];
$url   = '/backend/documents/drive/pick-video?target=tile&public=1&slot=21';
check('an editor\'s MP4 into the empty field: staged, the window asked for, the picker told of ONE film', ($one['status'] ?? '') === 'success' && $fid !== ''
    && ($one['commands'] ?? null) == [['action' => 'dms-video', 'id' => $fid, 'url' => $url, 'always' => true, 'region' => 'dms-pick-tile-list'], ['action' => 'dms-pick-fresh', 'region' => 'dms-pick-tile-list', 'video' => true]], json_encode($one));
check('… nothing stored yet', count($storeDocs()) === $count && $waiting() === 1);
$env = $send($eddi, $eddiToken, 'pick-chunk-stage', $vSlot + ['in_window' => '1'], ['upload_id' => $fid]);
check('… dropped into the open window: only the window hears of it', $actions($env) === ['dms-video'], json_encode($env));
[$s, $html] = $videoWindow($eddi, $eddiToken, $vSlot + ['uploads' => $fid]);
preg_match('/<script type="application\/json" data-video-data>(.*?)<\/script>/s', $html, $m);
$config = (array) json_decode($m[1] ?? '', true);
check('the window over the picker: a new video, the file in its size, the other one missing', $s === 200 && str_contains($html, 'Kachel Video: Video zuordnen') && str_contains($html, 'name="name" value="hof-film"')
    && preg_match('/data-video-size="klein".*?<option value="' . $fid . '" selected>/s', $html) === 1 && str_contains($html, 'Grösse Gross fehlt.'), "{$s} " . substr(strip_tags($html), 0, 300));
check('… every address is the picker\'s own, its zone too', ($config['urls']['window'] ?? '') === $url && preg_match('#drive/(video|chunk|upload)#', json_encode($config, JSON_UNESCAPED_SLASHES) . html_entity_decode($html, ENT_QUOTES | ENT_HTML5)) === 0
    && str_contains(html_entity_decode($html, ENT_QUOTES | ENT_HTML5), 'in_window=1') && str_contains($config['urls']['apply'] ?? '', 'pick-video-apply?target=tile'), json_encode($config['urls'] ?? []));
$env = $send($eddi, $eddiToken, 'pick-video-frame', $vSlot, ['upload_id' => $fid], ['frame' => $jpeg(550, 800)]);
check('… a frame lies beside the file', ($env['status'] ?? '') === 'success', json_encode($env));
$env = $videoApply($eddi, $eddiToken, $vSlot, $html, ['folder' => 3, 'name' => 'hof-film', 'assign' => ['klein' => $fid]]);
$vid = (int) ($env['data']['id'] ?? 0);
check('«Übernehmen»: one video in the slot, whatever folder the body names, owned by the editor', ($env['status'] ?? '') === 'success' && count($storeDocs()) === $count + 1 && (int) ($rowOf($vid)['folder_id'] ?? 0) === 21
    && (int) ($rowOf($vid)['owner_id'] ?? 0) === 6 && ($rowOf($vid)['profile'] ?? '') === 'tile-video' && isset($rowOf($vid)['variants']['poster-klein']), json_encode($env, JSON_UNESCAPED_UNICODE));
check('… the grid follows, the picker hears the id; the window closes itself, nothing names «the popup in front»', $actions($env) === ['refresh-region', 'dms-adjusted'] && $env['commands'][1] == ['action' => 'dms-adjusted', 'region' => 'dms-pick-tile-list', 'id' => $vid, 'video' => true], json_encode($env['commands'] ?? []));
$env = $json($choose($eddi, $eddiToken, $slot + ['doc' => (string) $vid]));
check('… and the choice fills the field', $actions($env) === ['close-modal', 'set-value', 'replace-html', 'focus'] && ($env['commands'][1]['value'] ?? '') === (string) $vid, json_encode($env));

$held = $vSlot + ['value' => (string) $vid];
[, $html] = $pick($eddi, $eddiToken, $slot + ['value' => (string) $vid]);
check('the field holds the video: the picker says that new ones add to it', str_contains($html, 'Neue Videos ergänzen «hof-film».'), substr(strip_tags($html), 0, 600));
[, $html] = $pick($eddi, $eddiToken, $slot + ['value' => '212']);
check('… not while it holds a picture', !str_contains($html, 'data-dms-pick-video'));
$two = $film($eddi, $eddiToken, $held, 'ganz-anders.mp4', $large);
check('an MP4 for it opens the window of that video', ($two['commands'][0]['url'] ?? '') === $url . '&value=' . $vid, json_encode($two));
[, $html] = $videoWindow($eddi, $eddiToken, $held + ['uploads' => $two['uploadId']]);
$html2 = html_entity_decode(implode('', array_column((array) ($json($videoWindow($eddi, $eddiToken, $held + ['uploads' => $two['uploadId'], 'fresh' => $two['uploadId'], 'part' => '1', 'shown' => 'tile-video', 'assign' => 'klein:stored:klein']))['commands'] ?? []), 'html')), ENT_QUOTES);
check('… the size proposed from its dimensions, the stored one kept, changeable', str_contains($html, 'Kachel Video: Video anpassen') && !str_contains($html, 'name="name"')
    && preg_match('/data-video-size="gross".*?<option value="' . $two['uploadId'] . '" selected>/s', $html) === 1 && preg_match('/data-video-size="klein".*?<option value="stored:klein" selected>/s', $html) === 1
    && preg_match('/data-video-size="gross".*?<option value="' . $two['uploadId'] . '" selected>/s', $html2) === 1, substr(strip_tags($html), 0, 400));
$both = ['doc' => $vid, 'assign' => ['klein' => 'stored:klein', 'gross' => $two['uploadId']]];
$env  = $videoApply($eddi, $eddiToken, $held, $html, ['seen_at' => 'vorher'] + $both);
check('… a stale window is told so', ($env['status'] ?? '') === 'stale', json_encode($env));
$env = $videoApply($eddi, $eddiToken, $vSlot, $html, $both);
check('… a document the field does not hold is refused', ($env['status'] ?? '') !== 'success' && $says($env, 'nicht das Video dieses Feldes') && !isset($rowOf($vid)['variants']['gross']), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $videoApply($eddi, $eddiToken, $held, $html, $both + ['frames' => 1]);
check('«Übernehmen»: the same document has both sizes', ($env['status'] ?? '') === 'success' && (int) ($env['data']['id'] ?? 0) === $vid && count($storeDocs()) === $count + 1 && isset($rowOf($vid)['video']['at'])
    && ($rowOf($vid)['video']['leading'] ?? '') === 'klein' && ($rowOf($vid)['width'] ?? 0) === 550 && isset($rowOf($vid)['variants']['gross'], $rowOf($vid)['variants']['poster-klein']) && array_keys((array) ($rowOf($vid)['video']['names'] ?? [])) == ['klein', 'gross'] && $actions($env) === [] && $waiting() === 0, json_encode([$env, $rowOf($vid)['variants'] ?? null], JSON_UNESCAPED_UNICODE));
preg_match('/name="entity_csrf" value="([^"]+)"/', $html, $ec);
$env = $send($eddi, $eddiToken, 'pick-video-frame', $held, ['doc' => (string) $vid, 'entity_csrf' => $ec[1] ?? '', 'size' => 'klein', 'second' => '2', 'seen_at' => (string) ($env['data']['seenAt'] ?? ''), 'last' => '1'], ['frame' => $jpeg(550, 800)]);
check('… the last poster chooses the video again; the window closes itself', ($env['status'] ?? '') === 'success' && $actions($env) === ['refresh-region', 'dms-adjusted'], json_encode($env, JSON_UNESCAPED_UNICODE));

// Forged requests: nothing past the picker's limits.
$docsBefore = json_encode($storeDocs());
foreach ([
    ['no slot', $eddi, $eddiToken, ['slot' => ''], 'x.mp4', 'Ablageort nicht gefunden'],
    ['an unreadable folder as the slot', $eddi, $eddiToken, ['slot' => '5'], 'x.mp4', 'Ablageort nicht gefunden'],
    ['a folder without a list', $erna, $token, ['slot' => '22'], 'x.mp4', 'kein Typ konfiguriert'],
    ['a folder without a video type', $erna, $token, ['slot' => '23'], 'x.mp4', 'Dieser Ordner nimmt'],
    ['a folder that is not public', $erna, $token, ['slot' => '25'], 'x.mp4', 'liefert nicht öffentlich aus'],
    ['no write on the slot', $leo, $leoToken, [], 'x.mp4', 'darfst du nichts hochladen'],
    ['a picture in pieces, past the upload policy', $eddi, $eddiToken, [], 'gross.png', 'nur Videos'],
    ['a script', $eddi, $eddiToken, [], 'x.php', 'nur Videos'],
] as [$label, $who, $t, $q, $name, $word]) {
    $env = $begin($who, $t, $q + $vSlot, $name, $small);
    check("begin refused: {$label}", ($env['ok'] ?? null) === false && !isset($env['uploadId']) && $says($env, $word), json_encode($env, JSON_UNESCAPED_UNICODE));
}
check('… nothing waits', $waiting() === 0);
$env = $begin($eddi, $eddiToken, $vSlot, 'x.mp4', $small, ['folder_id' => '9', 'overwrite' => '1']);
$sly = (string) ($env['uploadId'] ?? '');
$manifest = (array) json_decode((string) @file_get_contents("{$site}/data/dms/chunks/{$sly}/manifest.json"), true);
check('a posted folder and a posted overwrite are not read: begun for the slot', (int) ($manifest['folderId'] ?? 0) === 21 && ($manifest['overwrite'] ?? null) === false, json_encode($env));
foreach (['pick-chunk-append', 'pick-chunk-status', 'pick-chunk-stage', 'pick-chunk-abort'] as $action) {
    $env = $send($erna, $token, $action, $vSlot, ['upload_id' => $sly, 'index' => '0', 'sha256' => hash('sha256', $small)], ['chunk' => $small]);
    check("{$action}: another person's upload is unknown", ($env['ok'] ?? null) === false && $waiting() === 1, json_encode($env, JSON_UNESCAPED_UNICODE));
}
$send($eddi, $eddiToken, 'pick-chunk-abort', $vSlot, ['upload_id' => $sly]);
check('… its owner takes it back', $waiting() === 0);

$away = (string) ($begin($erna, $token, ['folder_id' => '1'], 'fremd.mp4', $small, ['folder_id' => '24'], 'chunk-begin')['uploadId'] ?? '');
$send($erna, $token, 'chunk-append', [], ['upload_id' => $away, 'index' => '0', 'sha256' => hash('sha256', $small)], ['chunk' => $small]);
$env = $send($erna, $token, 'pick-chunk-stage', $vSlot, ['upload_id' => $away]);
check('an upload begun for another folder: refused by the picker', $away !== '' && ($env['ok'] ?? null) === false && $says($env, 'anderen Ordner'), json_encode($env, JSON_UNESCAPED_UNICODE));
$send($erna, $token, 'chunk-stage', [], ['upload_id' => $away]);
$env = $send($erna, $token, 'pick-video-frame', $vSlot, ['upload_id' => $away], ['frame' => $jpeg(550, 800)]);
check('… no frame for it', ($env['status'] ?? '') === 'error', json_encode($env, JSON_UNESCAPED_UNICODE));
[, $h] = $videoWindow($erna, $token, $vSlot + ['uploads' => $away]);
check('… no window', !str_contains($h, 'data-dms-video '), substr($h, 0, 300));
$mine = $film($erna, $token, $vSlot, 'ernas.mp4', TestMp4::bytes(550, 800, 'erna'));
[, $h] = $videoWindow($erna, $token, $vSlot + ['uploads' => $mine['uploadId']]);
$env   = $videoApply($erna, $token, $vSlot, $h, ['name' => 'x', 'assign' => ['klein' => $away]]);
check('… and no «Übernehmen»', ($env['status'] ?? '') !== 'success' && $says($env, 'anderen Ordner'), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $videoApply($erna, $token, $vSlot, $h, ['name' => 'Ernas Film', 'assign' => ['klein' => $mine['uploadId']]]);
$eid = (int) ($env['data']['id'] ?? 0);
check('erna\'s own video lies in the slot', ($env['status'] ?? '') === 'success' && $eid > 0, json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $again($erna, $token, ['adjust_each' => '1'], (string) $rowOf($eid)['original_name'], TestMp4::bytes(550, 800, 'erna'));
check('the same film past its own way, at the picture upload: reported only, as before', $plain($env, null), json_encode([$env, $rowOf($eid)['original_name']], JSON_UNESCAPED_UNICODE));

// A colleague's video in the field (owner 2026-12-30): `write` on the slot is enough to add a size, to
// change a poster and (owner 2026-12-31) to replace or remove a stored file.
$foreign = $vSlot + ['value' => (string) $eid];
$bytesOf = static fn (int $id, string $file): string => (string) hash_file('sha256', $site . '/data/blobs/' . intdiv($id, 1000) . "/{$id}/{$file}.mp4");
$tokenIn = static fn (string $html): string => preg_match('/name="entity_csrf" value="([^"]+)"/', $html, $m) === 1 ? $m[1] : '';
[, $html] = $pick($eddi, $eddiToken, $slot + ['value' => (string) $eid]);
check('the field holds a colleague\'s video: new files add to it', str_contains($html, 'Neue Videos ergänzen «Ernas Film».'), substr(strip_tags($html), 0, 600));
$waits = $waiting();
$env   = $begin($leo, $leoToken, $foreign, 'x.mp4', $large);
check('… without `write` on the folder: refused before a byte is sent', ($env['ok'] ?? null) === false && $says($env, 'darfst du nichts hochladen') && $waiting() === $waits, json_encode($env, JSON_UNESCAPED_UNICODE));
[, $h] = $videoWindow($leo, $leoToken, $foreign);
check('… no window for it either', !str_contains($h, 'data-dms-video '), substr($h, 0, 300));
$sizes = static fn (string $html, string $size): string => preg_match('/data-video-size="' . $size . '".*?<\/select>/s', $html, $m) === 1 ? $m[0] : '';
$more  = $film($eddi, $eddiToken, $foreign, 'gross.mp4', $large);
[, $h] = $videoWindow($eddi, $eddiToken, $foreign + ['uploads' => $more['uploadId']]);
check('with `write`: the window of that video, the new file in the free size, the leading one cannot be taken away', str_contains($h, 'Kachel Video: Video anpassen') && preg_match('/data-video-size="gross".*?<option value="' . $more['uploadId'] . '" selected>/s', $h) === 1
    && str_contains($sizes($h, 'klein'), '<option value="stored:klein" selected>') && !str_contains($sizes($h, 'klein'), 'keine Datei'), substr(strip_tags($h), 0, 400));
$env = $videoApply($eddi, $eddiToken, $foreign, $h, ['doc' => $eid, 'assign' => ['klein' => 'stored:klein', 'gross' => $more['uploadId']]]);
check('… «Übernehmen» adds the size; the video stays the colleague\'s', ($env['status'] ?? '') === 'success' && isset($rowOf($eid)['variants']['gross']) && (int) ($rowOf($eid)['owner_id'] ?? 0) === 7 && (int) ($rowOf($eid)['video']['by'] ?? 0) === 6, json_encode($env, JSON_UNESCAPED_UNICODE));
$frame = ['doc' => (string) $eid, 'entity_csrf' => $tokenIn($h), 'size' => 'klein', 'second' => '2', 'seen_at' => (string) ($env['data']['seenAt'] ?? ''), 'last' => '1'];
$env   = $send($eddi, $eddiToken, 'pick-video-frame', $foreign, $frame, ['frame' => $jpeg(550, 800)]);
check('… and its poster', ($env['status'] ?? '') === 'success' && isset($rowOf($eid)['variants']['poster-klein']), json_encode($env, JSON_UNESCAPED_UNICODE));
$filesOfErna = [$bytesOf($eid, 'orig'), $bytesOf($eid, 'gross')];
$swap  = $film($eddi, $eddiToken, $foreign, 'andere.mp4', TestMp4::bytes(550, 800, 'other'));
[, $h] = $videoWindow($eddi, $eddiToken, $foreign + ['uploads' => $swap['uploadId']]);
check('a file for a size that has one: offered there and chosen, the stored one stays on offer', str_contains($sizes($h, 'klein'), '<option value="' . $swap['uploadId'] . '" selected>') && str_contains($sizes($h, 'klein'), '<option value="stored:klein">')
    && !str_contains($h, 'Diese Grösse hat schon eine Datei.'), substr(strip_tags($h), 0, 600));
check('… «keine Datei» at a stored size, not at the leading one', str_contains($sizes($h, 'gross'), '<option value="">keine Datei</option>') && !str_contains($sizes($h, 'klein'), 'keine Datei'), $sizes($h, 'gross'));
$docsBefore = json_encode($storeDocs());
$replace = ['doc' => $eid, 'assign' => ['klein' => $swap['uploadId'], 'gross' => 'stored:gross']];
$remove  = ['doc' => $eid, 'assign' => ['klein' => 'stored:klein']];
foreach (['replace' => $replace, 'remove' => $remove] as $label => $body) {
    $env = $videoApply($leo, $leoToken, $foreign, $h, $body);
    check("forged without `write` on the folder: {$label} is refused", ($env['status'] ?? '') === 'error' && $says($env, 'darfst du nichts hochladen'), json_encode($env, JSON_UNESCAPED_UNICODE));
}
$env = $videoApply($eddi, $eddiToken, $foreign, $h, ['doc' => $eid, 'assign' => ['gross' => 'stored:gross']]);
check('the leading file is not removed', ($env['status'] ?? '') === 'error' && $says($env, 'führende Datei'), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $videoApply($eddi, $eddiToken, $foreign, $h, ['doc' => $eid, 'assign' => ['klein' => '', 'gross' => '']]);
check('… nor every file', ($env['status'] ?? '') === 'error', json_encode($env, JSON_UNESCAPED_UNICODE));
$docsFile = $site . '/data/documents/documents.json';
$plainDocs = (string) file_get_contents($docsFile);
foreach (['under retention' => ['retention_until' => '2099-12-31'], 'sealed' => ['delivery_mode' => 'sealed']] as $label => $guard) {
    file_put_contents($docsFile, json_encode(array_map(static fn (array $d): array => (int) $d['id'] === $eid ? $guard + $d : $d, $storeDocs()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    $guarded = json_encode($storeDocs());
    foreach (['replaced' => $replace, 'reduced' => $remove] as $what => $body) {
        $env = $videoApply($eddi, $eddiToken, $foreign, $h, $body);
        check("a video {$label} is not {$what}", ($env['status'] ?? '') === 'error' && json_encode($storeDocs()) === $guarded, json_encode($env, JSON_UNESCAPED_UNICODE));
    }
    file_put_contents($docsFile, $plainDocs);
}
check('… record and files as before', json_encode($storeDocs()) === $docsBefore && [$bytesOf($eid, 'orig'), $bytesOf($eid, 'gross')] === $filesOfErna);
$env = $videoApply($eddi, $eddiToken, $foreign, $h, $replace);
check('with `write`: the stored file is replaced; the video stays the colleague\'s', ($env['status'] ?? '') === 'success' && $bytesOf($eid, 'orig') === hash('sha256', TestMp4::bytes(550, 800, 'other')) && $bytesOf($eid, 'gross') === $filesOfErna[1]
    && (int) ($rowOf($eid)['owner_id'] ?? 0) === 7 && (int) ($rowOf($eid)['video']['by'] ?? 0) === 6, json_encode($env, JSON_UNESCAPED_UNICODE));
[, $h] = $videoWindow($eddi, $eddiToken, $foreign);
$env   = $videoApply($eddi, $eddiToken, $foreign, $h, $remove);
check('… and a stored size removed, its file gone', ($env['status'] ?? '') === 'success' && !isset($rowOf($eid)['variants']['gross']) && !is_file($site . '/data/blobs/' . intdiv($eid, 1000) . "/{$eid}/gross.mp4") && isset($rowOf($eid)['video']['names']['klein']), json_encode($env, JSON_UNESCAPED_UNICODE));
$swap  = $film($erna, $token, $foreign, 'neu.mp4', TestMp4::bytes(550, 800, 'new'));
[, $h] = $videoWindow($erna, $token, $foreign + ['uploads' => $swap['uploadId']]);
$env   = $videoApply($erna, $token, $foreign, $h, ['doc' => $eid, 'assign' => ['klein' => $swap['uploadId']]]);
check('its uploader replaces the file, as before', ($env['status'] ?? '') === 'success' && $bytesOf($eid, 'orig') === hash('sha256', TestMp4::bytes(550, 800, 'new')), json_encode($env, JSON_UNESCAPED_UNICODE));

// Forged: a video outside the slot is not the field's, whatever the request says.
$yard  = ['slot' => '24'] + $vSlot;
$there = $film($erna, $token, $yard, 'nebenan.mp4', TestMp4::bytes(550, 800, 'yard'));
[, $h] = $videoWindow($erna, $token, $yard + ['uploads' => $there['uploadId']]);
$oid   = (int) ($videoApply($erna, $token, $yard, $h, ['name' => 'Nebenan', 'assign' => ['klein' => $there['uploadId']]])['data']['id'] ?? 0);
check('a video lies in another slot', $oid > 0 && (int) ($rowOf($oid)['folder_id'] ?? 0) === 24);
$docsBefore = json_encode($storeDocs());
$outside    = $vSlot + ['value' => (string) $oid];
$stray      = $film($eddi, $eddiToken, $outside, 'fremd.mp4', $large);
[, $h]      = $videoWindow($eddi, $eddiToken, $outside + ['uploads' => $stray['uploadId']]);
check('… named as the field\'s: the window is for a new video', str_contains($h, 'Video zuordnen') && !str_contains($h, 'Nebenan'), substr(strip_tags($h), 0, 300));
$env = $videoApply($eddi, $eddiToken, $outside, $h, ['doc' => $oid, 'assign' => ['klein' => 'stored:klein', 'gross' => $stray['uploadId']]]);
check('… «Übernehmen» into it is refused', ($env['status'] ?? '') === 'error' && $says($env, 'nicht das Video dieses Feldes'), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $send($eddi, $eddiToken, 'pick-video-frame', $outside, ['doc' => (string) $oid] + $frame, ['frame' => $jpeg(550, 800)]);
check('… its poster too', ($env['status'] ?? '') === 'error' && $says($env, 'nicht das Video dieses Feldes'), json_encode($env, JSON_UNESCAPED_UNICODE));
$json($eddi('/backend/documents/drive/pick-video-discard?' . http_build_query($vSlot), (string) json_encode(['ids' => [$stray['uploadId']]]), array_merge($fetchHeaders($eddiToken), ['Content-Type: application/json'])));

// In the Drive nothing changed: erna may write in the folder, eddi's video takes `manage`.
[, $h] = $erna('/backend/documents/drive/video?doc=' . $vid, null, $fetchHeaders($token));
check('the Drive\'s window of a colleague\'s video still takes `manage`', !str_contains($h, 'data-dms-video ') && str_contains($h, 'keine Verwaltungsrechte'), substr($h, 0, 300));
[, $h] = $videoWindow($erna, $token, $held);
$env   = $videoApply($erna, $token, [], $h, ['doc' => $vid, 'assign' => ['klein' => 'stored:klein', 'gross' => 'stored:gross']], 'video-apply');
check('… its «Übernehmen» as well', str_contains($h, 'data-dms-video ') && str_contains($h, 'keine Datei') && ($env['status'] ?? '') === 'error' && $says($env, 'fehlendes Recht'), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $videoApply($erna, $token, [], $h, ['doc' => $vid, 'assign' => ['klein' => 'stored:klein']], 'video-apply');
check('… removing a stored size there', ($env['status'] ?? '') === 'error' && $says($env, 'fehlendes Recht'), json_encode($env, JSON_UNESCAPED_UNICODE));
$swap = $film($erna, $token, $held, 'ersatz.mp4', TestMp4::bytes(550, 800, 'swap'));
$env  = $videoApply($erna, $token, [], $h, ['doc' => $vid, 'assign' => ['klein' => $swap['uploadId'], 'gross' => 'stored:gross']], 'video-apply');
check('… and replacing one', ($env['status'] ?? '') === 'error' && $says($env, 'fehlendes Recht'), json_encode($env, JSON_UNESCAPED_UNICODE));
$send($erna, $token, 'pick-chunk-abort', $vSlot, ['upload_id' => $swap['uploadId']]);
check('… every document as before', json_encode($storeDocs()) === $docsBefore);

$waits = $waiting();
$own = $film($eddi, $eddiToken, $vSlot, 'eddis.mp4', $large);
[, $h] = $videoWindow($eddi, $eddiToken, $vSlot + ['uploads' => $own['uploadId']]);
$env = $videoApply($eddi, $eddiToken, $vSlot, $h, ['name' => 'Ernas Film', 'overwrite' => true, 'assign' => ['gross' => $own['uploadId']]]);
check('a colleague\'s video is not replaced by its name with «Überschreiben»', ($env['status'] ?? '') !== 'success', json_encode($env, JSON_UNESCAPED_UNICODE));
check('… every document as before', json_encode($storeDocs()) === $docsBefore);
foreach (['chunk-begin', 'chunk-append', 'chunk-status', 'chunk-stage', 'chunk-finish', 'video-frame', 'video-apply', 'video-discard', 'upload'] as $action) {
    $env = $send($eddi, $eddiToken, $action, $vSlot, ['folder_id' => '21', 'name' => 'x.mp4', 'size' => '10', 'upload_id' => $own['uploadId']]);
    check("the Drive's {$action} stays closed to the editor", ($env['ok'] ?? false) !== true && ($env['status'] ?? '') !== 'success' && $waiting() === $waits + 1, json_encode($env, JSON_UNESCAPED_UNICODE));
}
[$s] = $eddi('/backend/documents/drive/pick-chunk-begin?' . http_build_query($vSlot), ['name' => 'x.mp4', 'size' => '10'], ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest']);
check('without the CSRF token nothing begins', $waiting() === $waits + 1, (string) $s);
$env = $json($eddi('/backend/documents/drive/pick-video-discard?' . http_build_query($vSlot), (string) json_encode(['ids' => [$own['uploadId'], $away]]), array_merge($fetchHeaders($eddiToken), ['Content-Type: application/json'])));
check('closing takes his upload off the server, not another person\'s', ($env['status'] ?? '') === 'success' && $waiting() === $waits && is_dir("{$site}/data/dms/chunks/{$away}"), json_encode($env));
check('the documents are as before', json_encode($storeDocs()) === $docsBefore);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(M) the picker of a content area, and a folder without types\n";
$area     = static fn (Closure $who, string $t, array $q): array => $who('/backend/documents/drive/pick-area?' . http_build_query($q), null, $fetchHeaders($t));
$bySlug   = static function (string $slug) use ($storeFolders): int {
    $id = 1;
    foreach (explode('/', $slug) as $part) {
        $id = (int) (array_values(array_filter($storeFolders(), static fn (array $f): bool => (int) $f['parent_id'] === $id && $f['slug'] === $part))[0]['id'] ?? -1);
    }
    return $id;
};
/** The window stands on an area: it carries page and slot, never a folder id. */
$onArea = static fn (string $html, string $page, string $slotKey = ''): bool => str_contains($html, 'name="area" value="' . $page . '"') && ($slotKey === '' ? !str_contains($html, 'name="area_slot"') : str_contains($html, 'name="area_slot" value="' . $slotKey . '"'))
    && !str_contains($html, 'name="slot"') && preg_match('/[?&;]slot=/', $html) === 0;
$words  = static fn (string $html): string => (string) preg_replace('/\s+/', ' ', strip_tags($html));
$plain  = ['target' => 'pic', 'area' => 'start', 'area_slot' => 'galerie', 'label' => 'Bild', 'public' => '1'];

// The way in: judged before anything is made.
$before = count($storeFolders());
foreach ([
    ['an unknown page', ['area' => 'nirgends'], '«nirgends»'],
    ['a slot the page does not have', ['area_slot' => 'hero'], '«hero»'],
    ['a slot that is no folder name', ['area_slot' => 'grossesBild'], '«grossesBild»'],
    ['a way up', ['area_slot' => '../galerie'], 'kann kein Ordner sein'],
    ['no slot', ['area_slot' => ''], 'es fehlt'],
    ['a list instead of a name', ['area' => ['start']], 'kann kein Ordner sein'],
    ['a content that is not there', ['area' => 'notizen', 'area_slot' => ''], 'gibt es nicht'],
    ['markup', ['area_slot' => '<b>x</b>'], '&lt;b&gt;x'],
] as [$label, $q, $word]) {
    [$s, $html] = $area($eddi, $eddiToken, $q + $plain);
    check("pick-area refused: {$label}: the sentence, nothing else", $s === 200 && str_contains($html, $word) && !str_contains($html, '<form') && !str_contains($html, 'be-viewtabs'), "{$s} " . substr($html, 0, 500));
}
[, $html] = $area($eddi, $eddiToken, ['accept' => 'bogus'] + $plain);
check('… an unknown `accept`', str_contains($html, 'Unbekannte Auswahl') && !str_contains($html, 'data-window='), substr($html, 0, 300));
check('… no folder made by any of them, not even the partition', count($storeFolders()) === $before);

// Looking makes nothing (security.md: a GET changes no state), and the window is there all the same.
$gone = static fn (): bool => count($storeFolders()) === $before && $bySlug('inhalte') === -1;
[$s, $html] = $area($eddi, $eddiToken, $plain + ['slot' => '21', 'folder' => '3', 'root' => 'web']);
check('«Auswählen …» on a new installation: the window stands, no folder is made, not even the partition', $s === 200 && $onArea($html, 'start', 'galerie') && $gone(), "{$s} " . count($storeFolders()) . ' ' . substr($words($html), 0, 300));
check('… a folder the request names changes nothing', !str_contains($html, 'value="21"') && !str_contains($html, 'name="root"') && !str_contains($html, 'name="folder"'));
check('… the picker\'s window: name, both tabs, no tree, the place it will have', str_contains($html, 'data-window="dms-pick"') && str_contains($html, 'data-window-entity="media-field:pic"') && str_contains($html, 'data-window-title="Bild auswählen"')
    && str_contains($html, '>Hochladen</a>') && str_contains($html, '>Aus dem Drive</a>') && !str_contains($html, 'dms-pick__tree') && str_contains($html, 'Inhalte › start › </span><strong>galerie</strong>') && str_contains($html, '>öffentlich<'), substr($html, 0, 600));
check('… the upload zone, an empty folder', str_contains($html, 'data-upload=') && str_contains($html, 'In diesem Ordner liegt noch keine Datei.') && !str_contains($html, 'type-hint'), substr($words($html), 0, 400));
[$s, $html] = $eddi('/backend/documents/drive/pick-area?' . http_build_query($plain), null, ['Sec-Fetch-Mode: navigate']);
check('… without the script: a page with the same picker', $s === 200 && str_contains($html, 'data-dms-pick=') && str_contains($html, '<html') && $gone(), "{$s} " . substr($html, 0, 200));
[, $html] = $area($eddi, $eddiToken, ['area' => 'notiz', 'area_slot' => ''] + $plain);
check('… a content document without a blueprint: its one folder', $onArea($html, 'notiz') && str_contains($html, 'Inhalte › </span><strong>notiz</strong>') && $gone(), substr($words($html), 0, 300));
[, $html] = $area($eddi, $eddiToken, ['area_slot' => 'teaser'] + $plain);
check('… the types of an area are known before its folder', str_contains($words($html), 'Bildtyp: Breit · 300 × 200 · WebP') && str_contains($words($html), 'Videotyp: Film · 550 × 800 · MP4') && str_contains($html, 'dms-chunk') && $gone(), substr($words($html), 0, 400));
$atTeaser = ['target' => 'pic', 'area' => 'start', 'area_slot' => 'teaser', 'public' => '1'];
$html = $pick($erna, $token, $atTeaser + ['view' => 'drive'])[1];
check('… «Aus dem Drive» by the list of the area to come', str_contains($html, 'zoom-200"') && !str_contains($html, 'zoom-210"') && $onArea($html, 'start', 'teaser') && $gone(), substr($words($html), 0, 400));
$html = $pick($erna, $token, $atTeaser + ['view' => 'drive', 'f_name' => 'scheune', 'page' => '1'])[1];
check('… its search', str_contains($html, 'zoom-200"') && !str_contains($html, 'zoom-203"') && $gone());
$html = $pick($eddi, $eddiToken, $atTeaser + ['f_name' => 'x'])[1];
check('… the folder\'s own search and refresh', $onArea($html, 'start', 'teaser') && $gone(), substr($words($html), 0, 300));

// A picker that can take no picture has no tab «Aus dem Drive»: pictures alone are offered there.
$tabs    = static fn (string $html): array => [str_contains($html, 'be-viewtabs'), str_contains($html, 'view=drive')];
$noDrive = static fn (string $html, string $sentence): bool => str_contains($html, $sentence) && !str_contains($html, 'data-dms-pick-source') && !str_contains($html, '-copy"') && !str_contains($html, 'be-viewtabs');
$atVideo = ['area_slot' => 'clip'] + $atTeaser;
foreach ([
    ['a folder of video types alone', $atVideo, 'Dieser Ordner nimmt nur Videos.'],
    ['… its video field', $atVideo + ['accept' => 'video'], 'Dieses Feld nimmt nur Videos.'],
    ['… its picture field', $atVideo + ['accept' => 'image'], 'Dieser Ordner nimmt nur Videos.'],
    ['a video field of a folder with both', $atTeaser + ['accept' => 'video'], 'Dieses Feld nimmt nur Videos.'],
    ['a video field of a folder without a list', $plain + ['accept' => 'video'], 'Dieses Feld nimmt nur Videos.'],
] as [$label, $q, $sentence]) {
    [$s, $html] = $pick($erna, $token, $q);
    check("no picture possible — {$label}: «Hochladen» alone, no tab bar", $s === 200 && $tabs($html) === [false, false] && str_contains($html, 'aria-label="Hochladen"') && str_contains($html, 'data-dms-pick-grid'), json_encode($tabs($html)) . ' ' . substr($words($html), 0, 300));
    [$s, $html] = $pick($erna, $token, $q + ['view' => 'drive', 'f_name' => 'scheune']);
    check('… asked for all the same: refused with the reason', $s === 200 && $noDrive($html, $sentence), substr($words($html), 0, 300));
    $env = $json($erna('/backend/documents/drive/pick-copy', $q + ['doc' => '200'], $fetchHeaders($token)));
    check('… «Übernehmen» too', $says($env, $sentence) && $gone(), json_encode($env, JSON_UNESCAPED_UNICODE));
}
foreach ([['a folder with both', $atTeaser], ['a folder with both, a picture field', $atTeaser + ['accept' => 'image']], ['no list, any file', $plain], ['no list, a picture field', $plain + ['accept' => 'image']]] as [$label, $q]) {
    $html = $pick($erna, $token, $q + ['view' => 'drive'])[1];
    check("a picture possible — {$label}: both tabs, the pictures as before", $tabs($html) === [true, true] && str_contains($html, 'zoom-200"') && str_contains($pick($erna, $token, $q)[1], '>Aus dem Drive</a>'), substr($words($html), 0, 300));
}

// Every action judges page and slot itself, and a refused request makes nothing.
$filmTo = static fn (array $q, array $fields, string $action): array => $json($eddi('/backend/documents/drive/' . $action . '?' . http_build_query($q), $fields, $fetchHeaders($eddiToken)));
foreach ([
    ['an unknown page', ['area' => 'nirgends'], '«nirgends»'],
    ['a slot the page does not have', ['area_slot' => 'hero'], '«hero»'],
    ['a way up', ['area_slot' => '../teaser'], 'kann kein Ordner sein'],
    ['no slot', ['area_slot' => ''], 'es fehlt'],
] as [$label, $q, $word]) {
    // `slot` and `folder_id` name a folder the person may write in: they must not help.
    $q += ['slot' => '21'] + $atTeaser;
    [, $html] = $pick($eddi, $eddiToken, $q);
    check("forged area, {$label}: the window", str_contains($html, $word) && !str_contains($html, '<form'), substr($html, 0, 300));
    $docsBefore = count($storeDocs());
    $answers = [
        'upload'       => $json($multipart($eddi, $eddiToken, $q + ['folder_id' => '21'], 'a.png', TestPng::bytes(320, 210))),
        'copy'         => $json($eddi('/backend/documents/drive/pick-copy', $q + ['doc' => '212'], $fetchHeaders($eddiToken))),
        'chunk-begin'  => $filmTo($q, ['name' => 'x.mp4', 'size' => '1000'], 'pick-chunk-begin'),
        'chunk-append' => $filmTo($q, ['upload_id' => str_repeat('a', 32), 'offset' => '0'], 'pick-chunk-append'),
        'chunk-status' => $json($eddi('/backend/documents/drive/pick-chunk-status?' . http_build_query($q + ['upload_id' => str_repeat('a', 32)]), null, $fetchHeaders($eddiToken))),
        'chunk-stage'  => $filmTo($q, ['upload_id' => str_repeat('a', 32)], 'pick-chunk-stage'),
        'chunk-abort'  => $filmTo($q, ['upload_id' => str_repeat('a', 32)], 'pick-chunk-abort'),
        'video'        => $json($videoWindow($eddi, $eddiToken, $q)),
        'video-frame'  => $filmTo($q, ['upload_id' => str_repeat('a', 32)], 'pick-video-frame'),
        'video-apply'  => $filmTo($q, [], 'pick-video-apply'),
        'video-discard' => $filmTo($q, [], 'pick-video-discard'),
    ];
    $open = array_keys(array_filter($answers, static fn (array $env): bool => ($env['ok'] ?? false) === true || ($env['status'] ?? '') === 'success' || !str_contains((string) json_encode($env, JSON_UNESCAPED_UNICODE), $word)));
    check('… every action refuses it with that sentence', $open === [], implode(' ', $open) . ' ' . json_encode($answers, JSON_UNESCAPED_UNICODE));
    $env = $json($choose($eddi, $eddiToken, $q + ['doc' => '212']));
    check('… the choice too; nothing made, nothing stored', ($env['status'] ?? '') !== 'success' && !in_array('set-value', $actions($env), true) && $gone() && count($storeDocs()) === $docsBefore, json_encode($env, JSON_UNESCAPED_UNICODE));
}
$env = $json($multipart($eddi, $eddiToken, ['accept' => 'image'] + $atTeaser, 'a.pdf', $pdf));
check('a file the field does not take makes no folder', ($env['status'] ?? '') === 'error' && $gone(), json_encode($env, JSON_UNESCAPED_UNICODE));
foreach ([[202, 'one she may not read', 'gibt es hier nicht'], [210, 'one that does not fit', 'passt nicht']] as [$id, $label, $word]) {
    $env = $json($erna('/backend/documents/drive/pick-copy', $atTeaser + ['doc' => (string) $id], $fetchHeaders($token)));
    check("… nor «Übernehmen» of {$label}", $says($env, $word) && $gone(), json_encode($env, JSON_UNESCAPED_UNICODE));
}
[$s] = $eddi('/backend/documents/drive/pick-copy', $atTeaser + ['doc' => '212'], ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest']);
check('… nor a request without the token', $gone(), (string) $s);
[$s] = $eddi('/backend/documents/drive/pick-copy?' . http_build_query($atTeaser + ['doc' => '212']), null, $fetchHeaders($eddiToken));
check('… nor a GET on it', $gone(), (string) $s);
$env = $filmTo(['area_slot' => 'clip'] + $atTeaser, ['name' => 'x.png', 'size' => '10'], 'pick-chunk-begin');
check('… nor a picture sent in pieces', ($env['ok'] ?? false) !== true && $gone(), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $filmTo($atTeaser, ['upload_id' => str_repeat('a', 32), 'offset' => '0'], 'pick-chunk-append');
check('… nor a piece of a film that never began', ($env['ok'] ?? false) !== true && $gone(), json_encode($env, JSON_UNESCAPED_UNICODE));

// The first file makes it.
$atGallery = ['area_slot' => 'galerie'] + $atTeaser;
$env     = $json($multipart($eddi, $eddiToken, $atGallery + ['folder_id' => '21'], 'erstes.png', TestPng::bytes(91, 61)));
$gallery = $bySlug('inhalte/start/galerie');
$first   = (int) ($env['data']['id'] ?? 0);
check('the first upload of an editor makes partition, page and area, and lies there', ($env['status'] ?? '') === 'success' && $gallery > 0 && count($storeFolders()) === $before + 3 && (int) ($rowOf($first)['folder_id'] ?? 0) === $gallery, json_encode($env, JSON_UNESCAPED_UNICODE));
$grid = (string) (array_values(array_filter($env['commands'] ?? [], static fn (array $c): bool => ($c['action'] ?? '') === 'replace-html'))[0]['html'] ?? '');
check('… the answer\'s grid shows it and goes on by the area', $item($grid, $first) !== '' && $onArea($grid, 'start', 'galerie') && str_contains($grid, 'area=start') && in_array('dms-pick-fresh', $actions($env), true), substr($grid, 0, 600));
$env = $json($multipart($eddi, $eddiToken, $atGallery, 'erstes.png', TestPng::bytes(91, 61)));
check('… the same picture again: the one that is there, no second folder', ($env['status'] ?? '') === 'duplicate' && (int) ($env['data']['id'] ?? 0) === $first && count($storeFolders()) === $before + 3, json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $json($choose($eddi, $eddiToken, $atGallery + ['doc' => (string) $first]));
check('… the choice by the area fills the field', in_array('set-value', $actions($env), true), json_encode($env));
$env = $json($choose($eddi, $eddiToken, $atGallery + ['doc' => '212']));
check('… not with a picture of another folder', !in_array('set-value', $actions($env), true), json_encode($env));
[, $html] = $area($eddi, $eddiToken, $plain + ['value' => (string) $first]);
check('the window again, on the folder that is there now', $onArea($html, 'start', 'galerie') && str_contains($item($html, $first), 'aria-current') && str_contains($html, '<strong>galerie</strong>') && count($storeFolders()) === $before + 3, substr($words($html), 0, 300));
$env  = $json($erna('/backend/documents/drive/pick-copy', $atTeaser + ['doc' => '200', 'adjust_each' => '1'], $fetchHeaders($token)));
$html = $opened($erna, $token, $env);
check('«Übernehmen» with the switch on: the dialog by the area, still no folder', in_array('dms-adjust', $actions($env), true) && $says($env, 'area_slot=teaser') && str_contains($html, 'data-dms-adjust') && count($storeFolders()) === $before + 3, json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $apply($erna, $token, $html, 200, 'dms-pick-pic-list', ['crop_x' => '10', 'crop_y' => '5', 'crop_w' => '300', 'crop_h' => '200']);
$cp  = (int) ($env['data']['id'] ?? 0);
check('… «Übernehmen» of the dialog makes the area\'s folder and puts the copy there', $cp > 0 && (int) ($rowOf($cp)['folder_id'] ?? 0) === $bySlug('inhalte/start/teaser') && ($rowOf($cp)['profile'] ?? '') === 'breit' && count($storeFolders()) === $before + 4 && in_array('dms-adjusted', $actions($env), true), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $json($choose($erna, $token, $atTeaser + ['doc' => (string) $cp]));
check('… the choice after «Bild anpassen» fills the field', in_array('set-value', $actions($env), true), json_encode($env, JSON_UNESCAPED_UNICODE));
$atClip = ['area_slot' => 'clip', 'accept' => 'video'] + $atTeaser;
$env    = $film($eddi, $eddiToken, $atClip, 'erster.mp4', TestMp4::bytes(550, 800, 'erster'));
check('the first film: its first piece makes the folder', ($env['ok'] ?? false) === true && $bySlug('inhalte/start/clip') > 0 && count($storeFolders()) === $before + 5 && $says($env, 'area_slot=clip') && !$says($env, '&slot='), json_encode($env, JSON_UNESCAPED_UNICODE));
[, $h] = $videoWindow($eddi, $eddiToken, $atClip + ['uploads' => $env['uploadId']]);
$env   = $videoApply($eddi, $eddiToken, $atClip, $h, ['type' => 'film', 'name' => 'Erster', 'assign' => ['klein' => $env['uploadId']]]);
check('… «Video zuordnen» stores it there', ($env['status'] ?? '') === 'success' && (int) ($rowOf((int) ($env['data']['id'] ?? 0))['folder_id'] ?? 0) === $bySlug('inhalte/start/clip'), json_encode($env, JSON_UNESCAPED_UNICODE));

// A folder without types: plain storage.
$p  = ['target' => 'pic', 'slot' => (string) $gallery, 'public' => '1'];
$up = static fn (array $q, string $name, string $bytes): array => $json($multipart($eddi, $eddiToken, $q + $p, $name, $bytes));
[, $html] = $pick($eddi, $eddiToken, $p);
check('no list: the upload is there, no type line, no switch, no film transport', str_contains($html, 'data-upload=') && !str_contains($html, 'type-hint') && !str_contains($html, 'name="adjust_each"') && !str_contains($html, 'dms-chunk')
    && str_contains($html, 'Dateien hierher ziehen'), substr($words($html), 0, 400));
$env = $up([], 'foto.png', TestPng::bytes(90, 60));
$pid = (int) ($env['data']['id'] ?? 0);
check('… a picture is stored with the standard sizes and may be chosen at once', ($env['status'] ?? '') === 'success' && (int) ($rowOf($pid)['folder_id'] ?? 0) === $gallery && in_array('dms-pick-fresh', $actions($env), true) && !in_array('dms-adjust', $actions($env), true), json_encode($env));
$env = $up([], 'liste.pdf', $pdf);
$fid = (int) ($env['data']['id'] ?? 0);
check('… a PDF too', ($env['status'] ?? '') === 'success' && $fid > 0, json_encode($env));
$env = $up([], 'film.mp4', TestMp4::bytes(550, 800, 'plain'));
$mid = (int) ($env['data']['id'] ?? 0);
check('… a film as a plain file', ($env['status'] ?? '') === 'success' && ($rowOf($mid)['kind'] ?? '') === 'video' && ($rowOf($mid)['profile'] ?? null) === null, json_encode($rowOf($mid)));
[, $html] = $pick($eddi, $eddiToken, $p);
check('… all three stand there, choosable', array_filter([$pid, $fid, $mid], static fn (int $id): bool => $item($html, $id) === '' || str_contains($item($html, $id), 'disabled')) === [], substr($words($html), 0, 400));
$env = $json($choose($eddi, $eddiToken, $p + ['doc' => (string) $fid]));
check('… the choice fills the field', $actions($env) === ['close-modal', 'set-value', 'replace-html', 'focus'], json_encode($env));
$env = $json($choose($eddi, $eddiToken, $p + ['doc' => '200']));
check('… one from another folder does not', !in_array('set-value', $actions($env), true), json_encode($env));

// `accept` inside the folder.
$img = ['accept' => 'image'] + $p;
$vid2 = ['accept' => 'video'] + $p;
[, $html] = $pick($eddi, $eddiToken, $img);
check('accept=image: only pictures, and every form carries it', $item($html, $pid) !== '' && $item($html, $fid) === '' && $item($html, $mid) === '' && str_contains($html, 'name="accept" value="image"') && str_contains($html, 'data-upload-accept="image/*"') && str_contains($html, 'Bilder hierher ziehen'));
[, $html] = $pick($eddi, $eddiToken, $vid2);
check('accept=video: only films', $item($html, $mid) !== '' && $item($html, $pid) === '' && $item($html, $fid) === '' && str_contains($html, 'data-upload-accept="video/*"') && str_contains($html, 'Videos hierher ziehen'));
$count = count($storeDocs());
foreach ([[$img, 'zwei.pdf', $pdf . 'x', 'a PDF for a picture field'], [$img, 'zwei.mp4', TestMp4::bytes(550, 800, 'zwei'), 'a film for a picture field'], [$vid2, 'zwei.png', TestPng::bytes(91, 60), 'a picture for a film field']] as [$q, $name, $bytes, $label]) {
    $env = $up($q, $name, $bytes);
    check("… upload refused: {$label}", ($env['status'] ?? '') === 'error' && count($storeDocs()) === $count, json_encode($env, JSON_UNESCAPED_UNICODE));
}
foreach ([[$img, $fid, 'a PDF for a picture field'], [$img, $mid, 'a film for a picture field'], [$vid2, $pid, 'a picture for a film field']] as [$q, $id, $label]) {
    $env = $json($choose($eddi, $eddiToken, $q + ['doc' => (string) $id]));
    check("… choice refused: {$label}", !in_array('set-value', $actions($env), true), json_encode($env));
}
$env = $up($vid2, 'drei.mp4', TestMp4::bytes(550, 800, 'drei'));
check('… a film for a film field is taken', ($env['status'] ?? '') === 'success', json_encode($env));
[, $html] = $pick($erna, $token, ['accept' => 'bogus'] + $slot);
check('… an unknown one is refused, also with a slot', str_contains($html, 'Unbekannte Auswahl') && !str_contains($html, 'data-window='), substr($html, 0, 200));

// «Aus dem Drive» into a folder without types (erna: the content partition is hers through the role admin).
$html = $drive($erna, $token, $p);
check('«Aus dem Drive» without types: every still picture, also a small and a transparent one, no GIF', $tile(str_replace('dms-pick-pic', 'dms-pick-tile', $html), 200) !== '' && str_contains($html, 'zoom-210"') && str_contains($html, 'zoom-206"') && !str_contains($html, 'zoom-214"') && !str_contains($html, 'zoom-202"') && !str_contains($html, 'zoom-204"') && !str_contains($html, 'zoom-205"'), substr($words($html), 0, 500));
$env = $copy($erna, $token, 210, $p);
$cp  = (int) ($env['data']['id'] ?? 0);
check('… «Übernehmen»: a copy in the folder, chosen at once', (int) ($rowOf($cp)['folder_id'] ?? 0) === $gallery && (int) ($rowOf($cp)['meta']['copiedFrom'] ?? 0) === 210 && in_array('set-value', $actions($env), true), json_encode($env));
$count = count($storeDocs());
foreach ([[214, $p, 'a GIF', 'JPG, PNG oder WebP'], [204, $p, 'one below a sealed folder', 'versiegelt'], [200, $vid2, 'for a film field', 'nimmt nur Videos']] as [$id, $q, $label, $word]) {
    $env = $copy($erna, $token, $id, $q);
    check("… refused: {$label}", $says($env, $word) && !in_array('set-value', $actions($env), true) && count($storeDocs()) === $count, json_encode($env, JSON_UNESCAPED_UNICODE));
}
check('… for a film field it is refused, also where the folder is there', $noDrive($drive($erna, $token, $vid2), 'Dieses Feld nimmt nur Videos.'));

// An area with types: `accept` on top of the list.
$typed = ['area_slot' => 'teaser'] + $plain;
[, $html] = $area($eddi, $eddiToken, $typed);
check('an area with an entry in the config: its types, as in every slot', str_contains($words($html), 'Bildtyp: Breit · 300 × 200 · WebP') && str_contains($words($html), 'Videotyp: Film · 550 × 800 · MP4') && str_contains($html, 'dms-chunk'), substr($words($html), 0, 400));
$tslot = ['target' => 'pic', 'slot' => (string) $bySlug('inhalte/start/teaser'), 'public' => '1'];
[, $html] = $area($eddi, $eddiToken, ['accept' => 'image'] + $typed);
check('… its picture field: the image types alone', str_contains($html, 'image-type-hint') && !str_contains($html, 'video-type-hint') && !str_contains($html, 'dms-chunk') && str_contains($html, 'name="adjust_each"'));
[, $html] = $area($eddi, $eddiToken, ['accept' => 'video'] + $typed);
check('… its film field: the video type alone', !str_contains($html, 'image-type-hint') && str_contains($html, 'video-type-hint') && str_contains($html, 'dms-chunk') && !str_contains($html, 'name="adjust_each"') && str_contains($html, 'accept=video'));
$env = $begin($eddi, $eddiToken, ['accept' => 'image'] + $tslot, 'x.mp4', $small);
check('… a film for the picture field does not begin', ($env['ok'] ?? false) !== true && $says($env, 'nimmt nur Bilder'), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $film($eddi, $eddiToken, ['accept' => 'video'] + $tslot, 'x.mp4', $small);
check('… for the film field it does', ($env['ok'] ?? false) === true && $says($env, 'pick-video'), json_encode($env, JSON_UNESCAPED_UNICODE));
$json($eddi('/backend/documents/drive/pick-video-discard?' . http_build_query($tslot), (string) json_encode(['ids' => [$env['uploadId']]]), array_merge($fetchHeaders($eddiToken), ['Content-Type: application/json'])));

// The person's rights in the partition.
$acl  = $site . '/data/documents/access_control.json';
$aces = (string) file_get_contents($acl);
$root = $bySlug('inhalte');
$give = static function (?string $right) use ($acl, $aces, $root, $site): void {
    $rows = array_filter(json_decode($aces, true), static fn (array $a): bool => (int) $a['resource_id'] !== $root);
    if ($right !== null) {
        $rows[] = ['id' => 800, 'resource_type' => 'folder', 'resource_id' => $root, 'subject_type' => 'role', 'subject_id' => 'editor', 'rights' => $right];
    }
    file_put_contents($acl, json_encode(array_values($rows), JSON_PRETTY_PRINT));
    removeTree($site . '/var/cache');
};
$give('read');
$before = count($storeFolders());
[, $html] = $area($eddi, $eddiToken, ['area_slot' => 'kopf'] + $plain);
$atKopf = ['area_slot' => 'kopf'] + $atTeaser;
$tries  = [
    $json($multipart($eddi, $eddiToken, $atKopf, 'nein.png', TestPng::bytes(92, 61))),
    $json($eddi('/backend/documents/drive/pick-copy', $atKopf + ['doc' => '212'], $fetchHeaders($eddiToken))),
    $filmTo($atKopf, ['name' => 'x.mp4', 'size' => '1000'], 'pick-chunk-begin'),
];
check('without `write`: upload, copy and film refused with the reason, no folder made', array_filter($tries, static fn (array $env): bool => !$says($env, 'Du darfst hier nichts hochladen')) === [] && count($storeFolders()) === $before, json_encode($tries, JSON_UNESCAPED_UNICODE));
[, $h] = $pick($eddi, $eddiToken, $atKopf + ['view' => 'drive']);
check('… «Aus dem Drive» shows the same sentence and offers nothing', str_contains($h, 'Du darfst hier nichts hochladen.') && !str_contains($h, 'data-dms-pick-tile'), substr($words($h), 0, 300));
check('without `write`, no folder yet: the sentence, none is made', str_contains($html, 'Für diesen Bereich gibt es noch keine Dateien. Du darfst hier nichts hochladen.') && !str_contains($html, '<form') && count($storeFolders()) === $before, substr($words($html), 0, 300));
[, $html] = $area($eddi, $eddiToken, $plain);
check('… the folder is there: its files choosable, no upload, the reason', $item($html, $pid) !== '' && !str_contains($item($html, $pid), 'disabled') && !str_contains($html, 'data-upload=') && str_contains($html, 'In diesen Ordner darfst du nichts hochladen.'));
$give('write');
$folderRows = (string) file_get_contents($site . '/data/documents/folders.json');
file_put_contents($site . '/data/documents/folders.json', json_encode(array_map(static fn (array $f): array => (int) $f['id'] === $root ? ['delivery_mode' => 'protected'] + $f : $f, $storeFolders()), JSON_PRETTY_PRINT));
removeTree($site . '/var/cache');
[, $html] = $area($eddi, $eddiToken, ['area_slot' => 'kopf'] + $plain);
$env      = $json($multipart($eddi, $eddiToken, $atKopf, 'nein.png', TestPng::bytes(92, 61)));
check('a partition that does not deliver openly: the window says so, the upload makes no folder', str_contains($html, 'liefert nicht öffentlich aus') && str_contains($html, '>geschützt<') && !str_contains($html, 'data-upload=') && $says($env, 'liefert nicht öffentlich aus') && count($storeFolders()) === $before, json_encode($env, JSON_UNESCAPED_UNICODE) . substr($words($html), 0, 300));
file_put_contents($site . '/data/documents/folders.json', $folderRows);
$give(null);
[, $html] = $area($eddi, $eddiToken, $plain);
[, $h]    = $area($eddi, $eddiToken, ['area_slot' => 'kopf'] + $plain);
check('without `read`: «nicht gefunden», with and without a folder', str_contains($html, 'Ablageort nicht gefunden.') && str_contains($h, 'Ablageort nicht gefunden.') && !str_contains($html . $h, 'galerie</strong>') && count($storeFolders()) === $before);
file_put_contents($acl, $aces);
removeTree($site . '/var/cache');
$areaDocs = ['pic' => $pid, 'pdf' => $fid, 'film' => $mid, 'slot' => $gallery];

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(N) kept stock in the picker of a content area\n";
$teaser = $bySlug('inhalte/start/teaser'); // types: breit (WebP 3:2), film
$kept   = ['kept' => '2026-12-30T08:00:00+00:00', 'transparent' => false];
$rows   = $storeDocs();
$source(900, $teaser, 'alt-eins', 340, 210, $kept);
$source(901, $teaser, 'alt-zwei', 341, 210, $kept);
$source(902, $teaser, 'falsch', 342, 210);                 // wrong type, not kept
$seed(903, $teaser, 'tanz', 'gif', 'image/gif', 'image', "GIF89a\x40\x06\x40\x06\x00\x00\x00;", $kept + ['width' => 1600, 'height' => 1600]);
$seed(904, $teaser, 'altfilm', 'mp4', 'video/mp4', 'video', TestMp4::bytes(550, 800, 'alt'), $kept);
$source(905, $gallery, 'alt-frei', 343, 210, $kept);
$source(906, $teaser, 'alt-drei', 344, 210, $kept);
file_put_contents($site . '/data/documents/documents.json', json_encode($rows, JSON_PRETTY_PRINT));
removeTree($site . '/var/cache');
$t    = ['target' => 'pic', 'slot' => (string) $teaser, 'public' => '1'];
$note = 'Alter Stand: wird beim Wählen neu berechnet';
$isKept = static fn (int $id): bool => ($rowOf($id)['kept'] ?? null) !== null;

[, $html] = $pick($eddi, $eddiToken, $t);
check('a kept picture is a choice and says what the click does', ($b = $item($html, 900)) !== '' && !str_contains($b, 'disabled') && str_contains($b, $note), $b);
check('… one that only has the wrong type is none', str_contains($b = $item($html, 902), 'disabled') && str_contains($b, 'Kein Typ dieses Ordners') && !str_contains($b, 'Alter Stand'), $b);
check('… a kept GIF and a kept film without a type of the list are none', str_contains($item($html, 903), 'disabled') && str_contains($item($html, 904), 'disabled'), $item($html, 903) . $item($html, 904));
check('… looking computes nothing', $isKept(900) && $rowOf(900)['variants'] === ['s' => ['w' => 60, 'h' => 40, 'bytes' => strlen($png), 'ext' => 'png']]);

$env = $json($choose($eddi, $eddiToken, $t + ['doc' => '900']));
check('the click of an editor with `write` alone: computed and chosen at once', $actions($env) === ['close-modal', 'set-value', 'replace-html', 'focus'] && !$isKept(900) && $rowOf(900)['profile'] === 'breit' && isset($rowOf(900)['variants']['t300']), json_encode([$env, $rowOf(900)]));
$env = $json($choose($erna, $token, $t + ['doc' => '901']));
check('… of one who may adjust: computed, «Bild anpassen» opens over the picker, not chosen yet', in_array('dms-pick-fresh', $actions($env), true) && in_array('dms-adjust', $actions($env), true) && in_array('refresh-region', $actions($env), true) && !in_array('set-value', $actions($env), true)
    && !$isKept(901) && $rowOf(901)['profile'] === 'breit' && ($rowOf(901)['image']['cropAuto'] ?? null) === true, json_encode($env));
$env = $json($choose($erna, $token, $t + ['doc' => '901']));
check('… the choice that follows its «Übernehmen» fills the field', in_array('set-value', $actions($env), true), json_encode($env));
foreach ([902 => 'the wrong type', 903 => 'the kept GIF', 904 => 'the kept film'] as $id => $label) {
    $state = $rowOf($id);
    $env   = $json($choose($erna, $token, $t + ['doc' => (string) $id]));
    check("… refused, nothing written: {$label}", !in_array('set-value', $actions($env), true) && $rowOf($id) === $state, json_encode($env, JSON_UNESCAPED_UNICODE));
}
[, $html] = $pick($eddi, $eddiToken, ['slot' => (string) $gallery] + $t);
check('a folder without a list: no note', ($b = $item($html, 905)) !== '' && !str_contains($b, 'disabled') && !str_contains($b, 'Alter Stand'), $b);
$state = $rowOf(905);
$env   = $json($choose($erna, $token, ['slot' => (string) $gallery] + $t + ['doc' => '905']));
check('… the click just chooses: nothing computed, still kept', in_array('set-value', $actions($env), true) && $rowOf(905) === $state, json_encode($env));

$state = $rowOf(906);
$files = array_map('hash_file', array_fill(0, 2, 'sha256'), glob($site . '/data/blobs/0/906/*') ?: []);
$env   = $copy($erna, $token, 906, ['target' => 'pic', 'slot' => '21', 'public' => '1']);
$cid   = (int) ($env['data']['id'] ?? 0);
check('«Aus dem Drive» of another picker: the copy is a new document, computed there, not kept', $cid > 0 && $cid !== 906 && (int) $rowOf($cid)['folder_id'] === 21 && $rowOf($cid)['profile'] === 'tile-quer' && !$isKept($cid), json_encode($env));
check('… the kept original is untouched', $rowOf(906) === $state && array_map('hash_file', array_fill(0, 2, 'sha256'), glob($site . '/data/blobs/0/906/*') ?: []) === $files);

$give('read');
[, $html] = $pick($eddi, $eddiToken, $t);
check('without `write` a kept picture is no choice, with the reason', str_contains($b = $item($html, 906), 'disabled') && str_contains($b, 'Schreibrecht'), $b);
$env = $json($choose($eddi, $eddiToken, $t + ['doc' => '906']));
check('… and a click sent all the same computes nothing', !in_array('set-value', $actions($env), true) && $rowOf(906) === $state, json_encode($env, JSON_UNESCAPED_UNICODE));
file_put_contents($acl, $aces);
removeTree($site . '/var/cache');
$keptDocs = ['slot' => $teaser, 'kept' => 906, 'wrong' => 902, 'film' => 904];

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(P) pass-through types\n";
$atBunt = ['target' => 'pic', 'area' => 'start', 'area_slot' => 'bunt', 'public' => '1'];
$atRoh  = ['area_slot' => 'roh'] + $atBunt;
$drop   = static fn (array $q, string $name, string $bytes): array => $json($multipart($erna, $token, $q, $name, $bytes));
[, $html] = $area($erna, $token, $atBunt);
check('the third line under the two others: what passes unchanged', preg_match('/Bildtyp: Breit · 300 × 200 · WebP\s+Videotyp: Film · 550 × 800 · MP4\s+Unverändert: Animation · GIF, WEBP · bis 4 KB/u', $words($html)) === 1, substr($words($html), 0, 500));
check('… the component is told which files its picture hint is not asked of', str_contains(html_entity_decode($html), '"width":300') && str_contains(html_entity_decode($html), '"skip":["gif","webp"]'));
[, $html] = $area($erna, $token, ['accept' => 'image'] + $atBunt);
check('… a picture field: the image line and the animation, no film', str_contains($html, 'Bildtyp:') && str_contains($html, 'Unverändert:') && !str_contains($html, 'Videotyp:'));
[, $html] = $area($erna, $token, ['accept' => 'video'] + $atBunt);
check('… a film field: neither picture nor animation', !str_contains($html, 'Bildtyp:') && !str_contains($html, 'Unverändert:') && str_contains($html, 'Videotyp:'));
[, $html] = $area($erna, $token, ['accept' => 'video'] + $atRoh);
check('a folder with a pass-through type alone: its line, the plain upload, no transport of a display video, no tab «Aus dem Drive»', str_contains($words($html), 'Unverändert: Kontaktfilm · MP4') && str_contains($html, 'data-upload=') && !str_contains($html, 'dms-chunk') && !str_contains($html, 'name="adjust_each"') && !str_contains($html, 'be-viewtabs'), substr($words($html), 0, 400));
[, $html] = $area($erna, $token, $atRoh + ['view' => 'drive']);
check('… that view asked all the same: the sentence', str_contains($html, 'Dieser Ordner nimmt nichts aus dem Drive.'), substr($words($html), 0, 300));

$env = $drop($atBunt + ['adjust_each' => '1'], 'tanz.gif', TestAnimation::gif(48, 27));
$gid = (int) ($env['data']['id'] ?? 0);
$cmd = array_column($env['commands'] ?? [], null, 'action');
check('a moving GIF, «Bilder einzeln anpassen» on: stored under its type, chosen at once, no window', ($env['status'] ?? '') === 'success' && ($rowOf($gid)['profile'] ?? '') === 'animation' && ($cmd['dms-pick-fresh']['adjust'] ?? null) === false && !isset($cmd['dms-adjust']) && !isset($cmd['dms-video']), json_encode($env));
[, $html] = $area($erna, $token, $atBunt);
check('… a tile like any other: preview, size, no mark', ($b = $item($html, $gid)) !== '' && !str_contains($b, 'disabled') && str_contains($b, '48 × 27') && str_contains($b, '<img') && !str_contains($b, 'Typ passt'), $b);
$env = $json($choose($erna, $token, $atBunt + ['doc' => (string) $gid]));
check('… the choice fills the field', in_array('set-value', $actions($env), true) && ($env['commands'][1]['value'] ?? '') === (string) $gid, json_encode($env));
$env = $json($choose($erna, $token, ['accept' => 'video'] + $atBunt + ['doc' => (string) $gid]));
check('… not of a film field', !in_array('set-value', $actions($env), true), json_encode($env));
$env = $drop($atBunt + ['adjust_each' => '1'], 'ruhig.png', TestPng::bytes(340, 220));
check('a still picture in the same run: its image type and «Bild anpassen»', in_array('dms-adjust', $actions($env), true) && ($rowOf((int) ($env['data']['id'] ?? 0))['profile'] ?? '') === 'breit', json_encode($env));
$env = $drop(['accept' => 'video'] + $atRoh, 'kontakt.mp4', TestMp4::bytes(320, 180, 'kontakt'));
$fid = (int) ($env['data']['id'] ?? 0);
$cmd = array_column($env['commands'] ?? [], null, 'action');
check('a film of any size where a type passes it: stored, chosen at once, no «Video zuordnen»', ($env['status'] ?? '') === 'success' && ($rowOf($fid)['profile'] ?? '') === 'rohfilm' && ($rowOf($fid)['video'] ?? []) === [] && ($cmd['dms-pick-fresh']['adjust'] ?? null) === false && !isset($cmd['dms-video']), json_encode($env));
$count = count($storeDocs());
foreach ([
    'a still GIF'            => [$atBunt, 'still.gif', TestAnimation::stillGif(20, 20), 'Dieser Ordner nimmt: Breit, Film, Animation (GIF, WEBP). Ein GIF ohne Bewegung geht hier nicht durch'],
    'a GIF above the limit'  => [$atBunt, 'gross.gif', TestAnimation::gif(48, 28) . str_repeat("\0", 5000), 'Animation: grösser als 4 KB.'],
    'text named .mp4'        => [$atRoh, 'falsch.mp4', 'nothing of a film', 'Dieser Ordner nimmt: Kontaktfilm (MP4)'],
    'an animation among films' => [$atRoh, 'tanz.gif', TestAnimation::gif(49, 27), 'Dieser Ordner nimmt: Kontaktfilm (MP4)'],
] as $label => [$q, $name, $bytes, $says_]) {
    $env = $drop($q, $name, $bytes);
    check("refused with the reason: {$label}", ($env['status'] ?? '') === 'error' && str_contains((string) json_encode($env, JSON_UNESCAPED_UNICODE), $says_) && count($storeDocs()) === $count, json_encode($env, JSON_UNESCAPED_UNICODE));
}
$bunt = $bySlug('inhalte/start/bunt');
$html = $drive($erna, $token, ['slot' => '21', 'f_name' => 'tanz']);
check('«Aus dem Drive» of another folder does not offer it', !str_contains($html, 'tanz.gif'), substr($words($html), 0, 300));
$env  = $drop($atBunt, 'wippe.webp', TestAnimation::webp(1200, 1700));
$wid  = (int) ($env['data']['id'] ?? 0);
$html = $drive($erna, $token, ['slot' => '21', 'f_name' => 'wippe']);
check('… nor an animated WebP large enough for its image type', ($rowOf($wid)['profile'] ?? '') === 'animation' && !str_contains($html, 'wippe.webp'), json_encode($env) . substr($words($html), 0, 300));
$count = count($storeDocs());
$env   = $copy($erna, $token, $wid, ['slot' => '21']);
check('… and the copy asked all the same is refused', ($env['status'] ?? '') === 'error' && count($storeDocs()) === $count, json_encode($env, JSON_UNESCAPED_UNICODE));

$rows = $storeDocs();
$seed(990, $bunt, 'alttanz', 'gif', 'image/gif', 'image', TestAnimation::gif(50, 30), $kept + ['width' => 50, 'height' => 30]);
file_put_contents($site . '/data/documents/documents.json', json_encode($rows, JSON_PRETTY_PRINT));
removeTree($site . '/var/cache');
[, $html] = $area($eddi, $eddiToken, $atBunt);
check('a kept moving GIF is a choice; nothing is announced to be computed', ($b = $item($html, 990)) !== '' && !str_contains($b, 'disabled') && str_contains($b, 'Alter Stand') && !str_contains($b, 'neu berechnet'), $b);
$env = $json($choose($eddi, $eddiToken, $atBunt + ['doc' => '990']));
check('… the click chooses it at once, under its type, the mark gone', in_array('set-value', $actions($env), true) && !in_array('dms-adjust', $actions($env), true) && !$isKept(990) && $rowOf(990)['profile'] === 'animation', json_encode($env));

$roh = $bySlug('inhalte/start/roh');
[$s, $html] = $chef('/backend/documents/drive/add?folder=' . $bunt, null, $fetchHeaders($chefToken));
$plainHtml  = html_entity_decode($html, ENT_QUOTES);
check('the Drive\'s upload window: the three lines of the target', $s === 200 && str_contains($words($html), 'Unverändert: Animation · GIF, WEBP · bis 4 KB') && str_contains($words($html), 'Bildtyp: Breit'), "{$s} " . substr($words($html), 0, 400));
check('… each folder option carries its own for the change of the target', str_contains($plainHtml, 'data-dms-pass-type="["Animation · GIF, WEBP · bis 4 KB"]"') && str_contains($plainHtml, 'data-dms-pass-type="["Kontaktfilm · MP4"]"') && substr_count($html, 'data-dms-pass-type="') === 2);
[, $html] = $chef('/backend/documents/drive/add?folder=' . $roh, null, $fetchHeaders($chefToken));
check('… a folder with a pass-through type alone: no «Originalbild unverändert ausliefern», no switch', preg_match('/data-dms-upload-original hidden/', $html) === 1 && preg_match('/data-dms-upload-adjust hidden/', $html) === 1 && preg_match('/data-dms-pass-type-hint>Unverändert: <span/', $html) === 1);
[, $html] = $chef('/backend/documents/drive/add?folder=' . $gallery, null, $fetchHeaders($chefToken));
check('… a folder without types: all three lines hidden, the switch for the original there', preg_match('/data-dms-pass-type-hint hidden/', $html) === 1 && preg_match('/data-dms-upload-original>/', $html) === 1);
$js = (string) file_get_contents($repo . '/packages/module-dms/res/assets/js/documents/drive.js');
check('… drive.js follows the target for the third line and counts it as a type', str_contains($js, "typeLines(option, 'pass')") && str_contains($js, "showTypeLines(form, 'pass', 'Unverändert', 'Unverändert', passes)") && str_contains($js, 'images.length + videos.length + passes.length > 0'));

$atLottie = ['area_slot' => 'lottie'] + $atBunt;
$again = static fn (array $env, int $id): bool => ($env['status'] ?? '') === 'duplicate' && ($env['data']['id'] ?? 0) === $id && $id > 0 && in_array('dms-pick-fresh', $actions($env), true) && !in_array('dms-adjust', $actions($env), true);
$env = $drop($atBunt + ['adjust_each' => '1'], 'tanz.gif', TestAnimation::gif(48, 27));
check('the same GIF again: the one that is there is chosen', $again($env, $gid), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $drop(['accept' => 'video'] + $atRoh, 'kontakt.mp4', TestMp4::bytes(320, 180, 'kontakt'));
check('… the same passed-through film', $again($env, $fid), json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $drop($atLottie + ['adjust_each' => '1'], 'tanz.json', TestAnimation::lottie(64, 36));
$lid = (int) ($env['data']['id'] ?? 0);
$cmd = array_column($env['commands'] ?? [], null, 'action');
check('a Lottie animation: stored under its type, chosen at once, no window', ($env['status'] ?? '') === 'success' && ($rowOf($lid)['profile'] ?? '') === 'lottie' && ($cmd['dms-pick-fresh']['adjust'] ?? null) === false && !isset($cmd['dms-adjust']), json_encode($env));
$env = $drop($atLottie, 'tanz.json', TestAnimation::lottie(64, 36));
check('… the same one again: chosen too', $again($env, $lid), json_encode($env, JSON_UNESCAPED_UNICODE));
[, $html] = $area($erna, $token, $atLottie);
check('… the line and the tile «JSON», a choice', str_contains($words($html), 'Unverändert: Lottie · JSON') && ($b = $item($html, $lid)) !== '' && !str_contains($b, 'disabled') && preg_match('/dms-pick__ext"[^>]*>json</i', $b) === 1, substr($words($html), 0, 300));
$env = $json($choose($erna, $token, $atLottie + ['doc' => (string) $lid]));
check('… the choice fills the field', in_array('set-value', $actions($env), true), json_encode($env));
[, $html] = $area($erna, $token, ['accept' => 'image'] + $atLottie);
check('… a picture field: neither the line nor the choice', !str_contains($html, 'Unverändert:') && (($b = $item($html, $lid)) === '' || str_contains($b, 'disabled')) && !in_array('set-value', $actions($json($choose($erna, $token, ['accept' => 'image'] + $atLottie + ['doc' => (string) $lid]))), true));
$env = $drop(['accept' => 'image'] + $atLottie, 'noch.json', TestAnimation::lottie(64, 37));
check('… and no upload into one', ($env['status'] ?? '') === 'error', json_encode($env, JSON_UNESCAPED_UNICODE));
$env = $drop($atLottie, 'skript.json', TestAnimation::lottie(64, 38, ['nm' => 'x', 'layers' => [['ty' => 4, 'ks' => ['x' => 'alert(1)']]]]));
check('… one with an expression: the reason', str_contains((string) json_encode($env, JSON_UNESCAPED_UNICODE), 'Die Animation enthält Skript (Expressions).'), json_encode($env, JSON_UNESCAPED_UNICODE));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(E) the field partial\n";
/** The session as AuthService gives it. */
final class PickerFakeAuth
{
    public function __construct(public AuthUser $user) {}
    public function getCurrentUser(): AuthUser { return $this->user; }
}
define('ABS_BASE_PATH', $site);
$auth = new PickerFakeAuth(new AuthUser(['id' => 7, 'user_name' => 'erna', 'roles' => ['admin'], 'realm' => AuthUser::REALM_BACKEND]));
DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
    ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ->set('AuthService', fn () => $auth, true);
DI::getCacheManager()->setCacheDir($site . '/var/cache');

$render = static fn (array $vars): string => (new TemplateRenderer(MediaField::NS))->partial('partials/mediaField', $vars);
$html = $render(['name' => 'project[image_id]', 'value' => 10, 'id' => 'proj-img', 'root' => 'web']);
check('the root carries the id and the field marker', str_contains($html, 'id="proj-img"') && str_contains($html, 'data-media-field '));
check('… the hidden input: the host\'s name, the id', preg_match('#<input type="hidden" name="project\[image_id\]" value="10" data-media-field-input>#', $html) === 1, $html);
check('… «Auswählen …» opens the picker for THIS field', str_contains($html, 'data-window-open="/backend/documents/drive/pick?target=proj-img&amp;root=web&amp;accept=image&amp;public=1"')
    && str_contains($html, 'data-media-field-pick'));
check('… the thumbnail of the chosen image (preview, variant s) and its name', str_contains($html, 'src="/backend/documents/document/preview?id=10&amp;variant=s"') && str_contains($html, '>bild.png<'));
check('… «Entfernen» and the empty frame as a template', str_contains($html, 'data-media-field-clear') && preg_match('#<template data-media-field-empty>\s*<span class="dms-media-field__thumb is-empty" data-media-field-thumb data-empty>#', $html) === 1, $html);
$html = $render(['name' => 'image_id', 'value' => null]);
check('no value: empty, a generated id in the address', preg_match('#id="(dms-mf-[0-9a-f]{8})"#', $html, $m) === 1 && str_contains($html, 'target=' . $m[1] . '&amp;')
    && str_contains($html, 'value="" data-media-field-input') && preg_match('#<div class="dms-media-field__body"[^>]*>\s*<span class="dms-media-field__thumb is-empty" data-media-field-thumb data-empty>#', $html) === 1, $html);
$html = $render(['name' => 'image_id', 'value' => 14, 'id' => 'x']);
check('an unreadable id: «nicht verfügbar», no name, the id kept', str_contains($html, 'is-missing') && !str_contains($html, 'geheim') && str_contains($html, 'value="14" data-media-field-input'));
$html = $render(['name' => 'image_id', 'value' => 5000, 'id' => 'x', 'public' => false, 'accept' => '']);
check('a deleted / unknown id: «nicht verfügbar»; public and accept left out of the address', str_contains($html, 'is-missing') && str_contains($html, 'pick?target=x"'));
$html = $render(['name' => 'image_id', 'id' => '"><script>', 'label' => '<b>Titelbild</b>']);
check('a hostile id is replaced, the label escaped', !str_contains($html, '<script>') && str_contains($html, '&lt;b&gt;Titelbild'));

$html = $render(['name' => 'tile_id', 'value' => 212, 'id' => 'tile', 'label' => 'Kachel', 'slot' => 21, 'root' => 'web']);
check('with a slot: the folder, the label and the value in the address, neither root nor accept', str_contains($html, 'data-window-open="/backend/documents/drive/pick?target=tile&amp;slot=21&amp;label=Kachel&amp;value=212&amp;public=1"'), $html);

$html = $render(['name' => 'image_id', 'value' => 10, 'id' => 'pic', 'label' => 'Bild', 'area' => ['slug' => 'start', 'slot' => 'teaser'], 'root' => 'web']);
check('with an area: page, slot, `accept`, label and value in the address, no folder', str_contains($html, 'data-window-open="/backend/documents/drive/pick-area?target=pic&amp;area=start&amp;area_slot=teaser&amp;accept=image&amp;label=Bild&amp;value=10&amp;public=1"'), $html);
$html = $render(['name' => 'video_id', 'id' => 'film', 'accept' => 'video', 'area' => ['slug' => 'notiz', 'slot' => null]]);
check('… a film field of a content without slots', str_contains($html, '/drive/pick-area?target=film&amp;area=notiz&amp;accept=video&amp;label=Video&amp;public=1"') && str_contains($html, '>Video</span>'), $html);

echo "(K) the slot's services\n";
check('refusal: an element of the slot passes', MediaField::refusal(212, ['slot' => 21]) === null, (string) MediaField::refusal(212, ['slot' => 21]));
check('… outside the slot, without a type, unknown, unreadable', str_contains((string) MediaField::refusal(200, ['slot' => 21]), 'nicht im Ordner') && str_contains((string) MediaField::refusal(213, ['slot' => 21]), 'Kein Typ')
    && str_contains((string) MediaField::refusal(999, ['slot' => 21]), 'das es gibt (Nr. 999)') && str_contains((string) MediaField::refusal(202, ['slot' => 21]), 'das es gibt (Nr. 202)'));
check('… without a slot: `accept` and the public rule', MediaField::refusal(10, ['accept' => 'image']) === null && str_contains((string) MediaField::refusal(11, ['accept' => 'image']), 'kein Bild')
    && str_contains((string) MediaField::refusal(12, ['accept' => 'image']), 'geschützt') && MediaField::refusal(12, ['accept' => 'image', 'public' => false]) === null);

check('… a folder without a list: every file of it; `accept` decides', MediaField::refusal($areaDocs['pdf'], ['slot' => $areaDocs['slot']]) === null && MediaField::refusal($areaDocs['pic'], ['slot' => $areaDocs['slot'], 'accept' => 'image']) === null
    && MediaField::refusal($areaDocs['film'], ['slot' => $areaDocs['slot'], 'accept' => 'video']) === null
    && str_contains((string) MediaField::refusal($areaDocs['pdf'], ['slot' => $areaDocs['slot'], 'accept' => 'image']), 'kein Bild')
    && str_contains((string) MediaField::refusal($areaDocs['pic'], ['slot' => $areaDocs['slot'], 'accept' => 'video']), 'kein Video')
    && str_contains((string) MediaField::refusal(200, ['slot' => $areaDocs['slot']]), 'nicht im Ordner'));
check('… `accept` on top of a list', MediaField::refusal(212, ['slot' => 21, 'accept' => 'image']) === null && str_contains((string) MediaField::refusal(212, ['slot' => 21, 'accept' => 'video']), 'kein Video')
    && MediaField::refusal(212, ['slot' => 21, 'accept' => 'bogus']) !== null);

$inTeaser = static fn (string $which, string $accept = ''): ?string => MediaField::refusal($keptDocs[$which], ['slot' => $keptDocs['slot'], 'accept' => $accept]);
check('… a kept picture passes without a type of the list, one with the wrong type and a kept film do not', $inTeaser('kept', 'image') === null && str_contains((string) $inTeaser('wrong'), 'Kein Typ') && str_contains((string) $inTeaser('film'), 'Kein Typ'), json_encode([$inTeaser('kept'), $inTeaser('wrong'), $inTeaser('film')], JSON_UNESCAPED_UNICODE));
check('… only in the folder it was taken over into', str_contains((string) MediaField::refusal($keptDocs['kept'], ['slot' => 21]), 'nicht im Ordner'));

/** The picker's judgement of a picture that was there, asked for any id: over HTTP `write` on the folder always includes `read` on what lies in it. */
final class PickerDuplicateHost
{
    use \Z77\Module\Dms\Ui\DriveControllerTrait;
    use \Z77\Module\Dms\Ui\MediaPickerTrait;

    public function why(int $id, bool $adjust = false): ?string
    {
        return $this->pickExistingRefusal($id, ['slot' => 21, 'public' => true], $adjust);
    }
}
$dup = new PickerDuplicateHost();
check('a picture that was there: chosen when the person may use it here', $dup->why(212) === null, (string) $dup->why(212));
check('… unreadable, unknown: one sentence without number or name', $dup->why(202) === 'Die vorhandene Datei darfst du nicht verwenden.' && $dup->why(999) === $dup->why(202), (string) $dup->why(202));
check('… from another folder: refused', $dup->why(200) !== null);
check('… `manage` is asked only with the switch', $dup->why(212, true) !== null && $dup->why(212) === null);

final class PickerActivityHook
{
    /** @var list<\Z77\Module\Dms\ValueObjects\ActivityEvent> */
    public static array $events = [];
    public function __invoke(\Z77\Module\Dms\ValueObjects\ActivityEvent $event): void { self::$events[] = $event; }
}
\Z77\Module\Dms\Services\ActivityLog::useHook(PickerActivityHook::class, static fn (): string => 'backend:7');
$docs   = DocumentService::create();
$copyOf = static fn (int $id, int $folder): object => \Z77\Module\Dms\Services\UploadService::create()->copyFrom($docs->get($id), $folder, 7);
$made   = $copyOf(200, 24);
check('copyFrom: name, alt and caption carried, the source named, public', $made->getDisplayName() === 'scheune.png' && $made->getAltMap() === ['de' => 'Eine Scheune'] && $made->getCaptionMap() === ['de' => 'Die Scheune im Herbst']
    && $made->getMeta() === ['copiedFrom' => 200] && $docs->isPubliclyDelivered($made), json_encode([$made->getDisplayName(), $made->getAltMap(), $made->getMeta()]));
check('… its original is the source\'s, byte for byte; the public one is a copy without metadata', $made->getChecksum() === $docs->get(200)->getChecksum()
    && count(glob($site . '/data/blobs/0/' . $made->getId() . '/orig-*') ?: []) === 1, json_encode(array_map(basename(...), glob($site . '/data/blobs/0/' . $made->getId() . '/*') ?: [])));
$e = PickerActivityHook::$events;
check('… computed around the centre, marked as automatic', ($made->getImage()['cropAuto'] ?? null) === true);
check('… one activity, `document.copied`, with target and source', count($e) === 1 && $e[0]->action === 'document.copied' && $e[0]->documentId === $made->getId() && $e[0]->folderId === 24 && $e[0]->sourceDocumentId === 200, json_encode($e));
check('… once more: the same document, no activity', $copyOf(200, 24)->getId() === $made->getId() && count(PickerActivityHook::$events) === 1);
$chefUser   = new AuthUser(['id' => 9, 'user_name' => 'chef', 'roles' => ['superUser'], 'realm' => AuthUser::REALM_BACKEND]);
$ernaUser   = $auth->user;
$auth->user = $chefUser;
$docs->rename(201, 'scheune.png');
$auth->user = $ernaUser;
$second = $copyOf(201, 24);
check('… a taken name counts up, nothing is overwritten', $second->getOriginalName() === 'scheune-2.png' && $second->getProfile() === 'tile-hoch' && $docs->get((int) $made->getId())->getChecksum() === $made->getChecksum(), $second->getOriginalName());
check('… an opaque picture into a JPG folder', $copyOf(200, 23)->getProfile() === 'nur-jpg');
$auth->user = $chefUser;
$why = '';
try { $copyOf(204, 24); } catch (\RuntimeException $x) { $why = $x->getMessage(); }
check('… a sealed one never, not even for the super user', str_contains($why, 'versiegelt'), $why);
$count = count($storeDocs());
$why   = '';
try { $copyOf($wid, $gallery); } catch (\RuntimeException $x) { $why = $x->getMessage(); }
check('… nor a passed-through file, also into a folder without types', str_starts_with($why, 'Dieses Bild lässt sich nicht übernehmen') && count($storeDocs()) === $count, $why);
\Z77\Module\Dms\Services\ActivityLog::reset();

$profile = static fn (array $cfg): \Z77\Module\Dms\Images\ImageProfile => \Z77\Module\Dms\Images\ImageProfile::fromConfig('kachel-hoch', $cfg + ['format' => 'webp']);
$upright = $profile(['t550' => ['w' => 550, 'h' => 800], 't1100' => ['w' => 1100, 'h' => 1600]]);
check('largest size and fit: the widest frame of the aspect inside the picture', $upright->largest()->name === 't1100' && $upright->fits(1100, 1600) && $upright->fits(6000, 1600) && !$upright->fits(6000, 1599) && !$upright->fits(1099, 6000));
check('… a type of widths alone asks for the width', $profile(['g' => ['w' => 800]])->fits(800, 10) && !$profile(['g' => ['w' => 800]])->fits(799, 5000));
check('label: the config\'s, else the name as words; an empty one throws', $upright->label() === 'Kachel hoch' && $profile(['label' => 'Hohe Kachel', 'g' => ['w' => 8]])->label() === 'Hohe Kachel'
    && (static function () use ($profile): bool { try { $profile(['label' => ' ', 'g' => ['w' => 8]]); } catch (\InvalidArgumentException) { return true; } return false; })());

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(F) ModuleDrive::ensurePublic\n";
$auth->user = new AuthUser(['id' => 0, 'user_name' => 'guest', 'roles' => [\Z77\Core\Config\AuthRole::GUEST]]);
$docs   = DocumentService::create();
$handle = $docs->forModule('projekte');
$rootId = (int) $handle->root()->getId();
$mode   = static fn (int $id): ?string => (array_values(array_filter($storeFolders(), static fn (array $f): bool => (int) $f['id'] === $id))[0] ?? [])['delivery_mode'] ?? null;
check('a new module partition delivers protected (inherited)', $mode($rootId) === null && $docs->effectiveFolderDeliveryMode($handle->root()) === 'protected');
$root = $handle->ensurePublic();
check('ensurePublic: the partition is public, in the store too', $root->getDeliveryMode() === 'public' && $mode($rootId) === 'public');
check('… a folder below it inherits public', $docs->effectiveFolderDeliveryMode($handle->folder('2026')) === 'public');
clearstatcache();
$file   = $site . '/data/documents/folders.json';
$bytes  = (string) file_get_contents($file);
touch($file, time() - 100);
clearstatcache();
$mtime  = filemtime($file);
$again  = DocumentService::create()->forModule('projekte')->ensurePublic();
clearstatcache();
check('… a second call: public, nothing written', $again->getDeliveryMode() === 'public' && filemtime($file) === $mtime && file_get_contents($file) === $bytes);

$sealed = array_map(static fn (array $f): array => (int) $f['id'] === $rootId ? ['delivery_mode' => 'sealed'] + $f : $f, $storeFolders());
file_put_contents($file, json_encode($sealed, JSON_PRETTY_PRINT));
removeTree($site . '/var/cache');
$threw = false;
try {
    DocumentService::create()->forModule('projekte')->ensurePublic();
} catch (\RuntimeException $e) {
    $threw = str_contains($e->getMessage(), 'sealed');
}
check('a sealed partition: refused, stays sealed', $threw && $mode($rootId) === 'sealed');

echo "(G) ModuleDrive::grantRole\n";
$acesOf = static fn (): array => array_values(array_filter(json_decode((string) file_get_contents($site . '/data/documents/access_control.json'), true) ?: [],
    static fn (array $a): bool => ($a['resource_type'] ?? '') === 'folder' && (int) ($a['resource_id'] ?? 0) === $rootId && ($a['subject_type'] ?? '') === 'role'));
$rightOf = static fn (string $role): array => array_column(array_filter($acesOf(), static fn (array $a): bool => $a['subject_id'] === $role), 'rights');
$drive = DocumentService::create()->forModule('projekte');
$drive->grantRole('editor', 'read');
check('a role ACE on the partition root', $rightOf('editor') === ['read'], json_encode($acesOf()));
$drive->grantRole('editor', 'write');
check('… raised, not duplicated', $rightOf('editor') === ['write'], json_encode($acesOf()));
$drive->grantRole('editor', 'read');
check('… never lowered', $rightOf('editor') === ['write'], json_encode($acesOf()));
$drive->grantRole('admin', 'manage');
check('… each role on its own', $rightOf('admin') === ['manage'] && $rightOf('editor') === ['write']);
$bad = 0;
foreach ([['editor', 'own'], ['', 'read'], ['a b', 'read']] as [$r, $x]) {
    try { $drive->grantRole($r, $x); } catch (\InvalidArgumentException) { $bad++; }
}
check('an unknown right or a malformed role name: refused', $bad === 3 && count($acesOf()) === 2);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "(H) the shared upload helper under a member session (EXT-DMS-02, DMS-UPLOAD-OWNER-001)\n";
// A project's member mount of DriveControllerTrait::storeUpload() — the helper the picker and the
// Drive share. No member route exists in the framework (the backend gates cap a member below its
// roles), so a script in the temp site's web root stands in for the project's controller: the
// identity exactly as AuthService::establishMemberIdentity() builds it (string id, member realm),
// the REAL HTTP upload (move_uploaded_file needs one), the real services behind it.
$aces   = json_decode((string) file_get_contents($site . '/data/documents/access_control.json'), true) ?: [];
$aces[] = ['id' => 900, 'resource_type' => 'folder', 'resource_id' => 3, 'subject_type' => 'role', 'subject_id' => 'customer', 'rights' => 'write'];
file_put_contents($site . '/data/documents/access_control.json', json_encode($aces, JSON_PRETTY_PRINT));
removeTree($site . '/var/cache');
$helper = var_export($repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php', true);
file_put_contents($site . '/public/z77-member-upload.php', <<<PHP
<?php
define('ABS_BASE_PATH', dirname(__DIR__));
require ABS_BASE_PATH . '/vendor/autoload.php';
require_once {$helper};

final class MemberUploadHost
{
    use \\Z77\\Module\\Dms\\Ui\\DriveControllerTrait;

    protected function fetch(): \\Z77\\Core\\Http\\Response\\FetchResponse
    {
        return new \\Z77\\Core\\Http\\Response\\FetchResponse();
    }
}

\$member = new \\Z77\\Shared\\Auth\\AuthUser(['id' => 'm-ab12', 'user_name' => 'Mia Muster', 'roles' => ['customer'], 'realm' => \\Z77\\Shared\\Auth\\AuthUser::REALM_MEMBER]);
\$auth   = new class (\$member) {
    public function __construct(private \\Z77\\Shared\\Auth\\AuthUser \$user) {}
    public function getCurrentUser(): \\Z77\\Shared\\Auth\\AuthUser { return \$this->user; }
};
\$request = new class {
    public function getPostParameter(string \$name): mixed { return null; }
};
\\Z77\\Core\\DI::getInstance(true)
    ->set('CacheManager', \\Z77\\Core\\Libraries\\CacheManager::class, true)
    ->set('FileFinder', fn (\$c) => new \\Z77\\Core\\Libraries\\FileFinder(\$c->get('CacheManager')), true)
    ->set('ConfigManager', fn (\$c) => new \\Z77\\Core\\Libraries\\ConfigManager(\$c->get('FileFinder'), \$c->get('CacheManager')), true)
    ->set('ModuleManager', fn (\$c) => new \\Z77\\Core\\Services\\ModuleManager(\$c->get('ConfigManager')), true)
    ->set('I18n', fn (\$c) => new \\Z77\\Core\\Services\\I18n(\$c->get('ConfigManager')), true)
    ->set('DataSourceResolver', fn () => new \\Z77\\Persistence\\Resolver\\DataSourceResolver(['file' => 'File']), true)
    ->set('UnifiedEntityManager', fn (\$c) => new \\Z77\\Persistence\\Resolver\\UnifiedEntityManager(\$c->get('DataSourceResolver')), true)
    ->set('AuthService', fn () => \$auth, true)
    ->set('Request', fn () => \$request, true);
\\Z77\\Core\\DI::getCacheManager()->setCacheDir(ABS_BASE_PATH . '/var/cache');

\$f    = \$_FILES['file'] ?? [];
\$file = new \\Z77\\Shared\\ValueObjects\\UploadedFile((string) (\$f['name'] ?? ''), (string) (\$f['tmp_name'] ?? ''), (int) (\$f['size'] ?? 0), '', (int) (\$f['error'] ?? UPLOAD_ERR_NO_FILE));
\$host = new MemberUploadHost();
try {
    (new ReflectionMethod(\$host, 'storeUpload'))
        ->invoke(\$host, \$file, 3, false, static fn (): \\Z77\\Core\\Http\\Response\\FetchResponse => new \\Z77\\Core\\Http\\Response\\FetchResponse())
        ->send();
} catch (\\Throwable \$e) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'thrown', 'data' => ['message' => get_class(\$e) . ': ' . \$e->getMessage()]]);
}
PHP);
$memberPdf = "%PDF-1.4\n" . bin2hex(random_bytes(40));
$boundary  = 'z77' . bin2hex(random_bytes(8));
$body      = "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"Mitglied.pdf\"\r\nContent-Type: application/pdf\r\n\r\n{$memberPdf}\r\n--{$boundary}--\r\n";
[$s, $raw] = $browser()('/z77-member-upload.php', $body, ["Content-Type: multipart/form-data; boundary={$boundary}"]);
$env   = (array) json_decode($raw, true);
$newId = (int) ($env['data']['id'] ?? 0);
$row   = array_values(array_filter($storeDocs(), static fn (array $r): bool => (int) $r['id'] === $newId))[0] ?? [];
check('a member-realm identity uploads through storeUpload(): success, no error', $s === 200 && ($env['status'] ?? '') === 'success' && $newId > 0, "{$s} {$raw}");
check('… owner and createdBy null (a member id never lands in the backend id space)',
    $row !== [] && ($row['created_by'] ?? null) === null && ($row['owner_id'] ?? null) === null && (int) ($row['folder_id'] ?? 0) === 3, json_encode($row));
check('… the helper derives createdBy like ChunkedUploadService (backend realm and an int id)',
    str_contains((string) file_get_contents($repo . '/packages/module-dms/src/Ui/DriveControllerTrait.php'), '$user !== null && $user->isBackendRealm() && is_int($user->getId()) ? $user->getId() : null'));

echo "\n{$pass} passed, {$fail} failed\n";
if ($fail > 0) {
    echo "server log:\n" . substr((string) @file_get_contents($base . '/server.log'), -3000) . "\n";
    echo "php log:\n" . substr((string) @file_get_contents($site . '/logs/php-error.log'), -3000) . "\n";
}
exit($fail > 0 ? 1 : 0);
