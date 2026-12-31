<?php

/**
 * Upload harness (CLI, offline) — the upload component's contract (UPLOAD-001, owner
 * 2026-10-09): what the policy lets in, what the partial writes, and that the client's
 * hooks and the server's attributes are the SAME names.
 *
 * The three things that cannot be checked here need a browser and are listed in
 * `docs/topics/fetch.md`: the drag states, the progress bars and the parallel queue.
 * What IS checked is the part that silently rots — a renamed attribute on one side only.
 *
 * Run: php tests/upload-component.php
 */

spl_autoload_register(static function (string $class): void {
    $map = ['Z77\\Shared\\' => __DIR__ . '/../packages/kernel/shared/src/'];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

use Z77\Shared\Upload\ImageHint;
use Z77\Shared\Upload\UploadPolicy;
use Z77\Shared\ValueObjects\UploadedFile;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}\n"; }
}

function throws(string $label, callable $fn): void
{
    try {
        $fn();
        check($label . ' (throws)', false);
    } catch (\Throwable) {
        check($label . ' (throws)', true);
    }
}

/** A real temp file, so sniffMime() has something to look at. */
function fileWith(string $name, string $content, ?int $size = null, int $error = UPLOAD_ERR_OK): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'z77up');
    file_put_contents($tmp, $content);

    return new UploadedFile($name, $tmp, $size ?? filesize($tmp), 'application/octet-stream', $error);
}

$xml = "<?xml version=\"1.0\"?><Document xmlns=\"urn:iso:std:iso:20022\"/>";
// A REAL 1x1 PNG: the sniffer reads the IHDR, so hand-made «PNG» bytes come back as
// application/octet-stream and would prove nothing about an `image/*` rule.
$png = (string) base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg=='
);

echo "\npolicy — what comes in\n";
$camt = new UploadPolicy(
    endpoint: '/backend/finance/bank-import/upload',
    field:    'file',
    accept:   ['.xml'],
    maxBytes: 5 * 1024 * 1024,
    onConflict: UploadPolicy::CONFLICT_ERROR,
);
check('an .xml passes',              $camt->check(fileWith('camt054.xml', $xml)) === null);
check('a .jpg is refused by name',   $camt->check(fileWith('foto.jpg', $xml)) !== null);
check('too big names the limit',     str_contains((string) $camt->check(fileWith('big.xml', $xml, 9 * 1024 * 1024)), '5 MB'));
check('an empty file is refused',    $camt->check(fileWith('leer.xml', '')) !== null);
check('a transport error is refused', $camt->check(fileWith('x.xml', $xml, null, UPLOAD_ERR_INI_SIZE)) !== null);
check('no accept list = anything',   (new UploadPolicy(endpoint: '/u'))->check(fileWith('foto.jpg', $png)) === null);

$images = new UploadPolicy(endpoint: '/u', accept: ['image/*']);
check('image/* matches the SNIFFED type', $images->check(fileWith('logo.png', $png)) === null);
check('image/* refuses a renamed xml',     $images->check(fileWith('logo.png', $xml)) !== null);

echo "\npolicy — the limits\n";
check('maxBytes never exceeds the transport cap',
    (new UploadPolicy(endpoint: '/u', maxBytes: PHP_INT_MAX))->effectiveMaxBytes() === UploadPolicy::transportMaxBytes());
check('no maxBytes = the transport cap',
    (new UploadPolicy(endpoint: '/u'))->effectiveMaxBytes() === UploadPolicy::transportMaxBytes());
check('5 MB formats as «5 MB»',   UploadPolicy::formatBytes(5 * 1024 * 1024) === '5 MB');
check('900 KB formats as KB',     UploadPolicy::formatBytes(900 * 1024) === '900 KB');
check('a whole number keeps its zeros', array_map(UploadPolicy::formatBytes(...), [20 * 1048576, 100 * 1048576]) === ['20 MB', '100 MB']);
throws('an empty endpoint',       static fn() => new UploadPolicy(endpoint: ''));
throws('an unknown shape',        static fn() => new UploadPolicy(endpoint: '/u', shape: 'balloon'));
throws('an unknown conflict mode', static fn() => new UploadPolicy(endpoint: '/u', onConflict: 'maybe'));

echo "\npolicy — one endpoint, two shapes\n";
$cell = $camt->withShape('cell');
check('withShape keeps the endpoint',  $cell->endpoint === $camt->endpoint);
check('withShape keeps the limit',     $cell->effectiveMaxBytes() === $camt->effectiveMaxBytes());
check('withShape keeps the conflict mode', $cell->onConflict === $camt->onConflict);
check('withShape changes the shape',   $cell->shape === 'cell' && $camt->shape === 'drop');
$asked   = (new UploadPolicy(endpoint: '/u', before: '/u/info'))->withShape('cell');
$partial = (string) file_get_contents(dirname(__DIR__) . '/packages/kernel/shared/res/view/templates/partials/upload.tpl.php');
$script  = (string) file_get_contents(dirname(__DIR__) . '/packages/kernel/shared/res/assets/js/upload.js');
$inlinePartial = (string) file_get_contents(dirname(__DIR__) . '/packages/kernel/shared/res/view/templates/partials/uploadField.tpl.php');
check('the inline FIELD (`partials/uploadField`, owner 2026-11-19): one file that travels with its form — no form of its own, the component field look, the real file field hidden but the zone its label; the script shows the chosen name as text (never markup), offers «entfernen», takes a dropped file into the field and is bound again for the markup of a window',
    !str_contains($inlinePartial, '<form') && str_contains($inlinePartial, 'z77-upload z77-upload--field" data-upload-inline') && str_contains($inlinePartial, 'class="z77-upload__input"') && str_contains($inlinePartial, 'data-upload-zone')
    && str_contains($script, 'function bindInline(') && str_contains($script, 'name.textContent = file ? file.name') && !preg_match('/innerHTML\s*=/', $script) && str_contains($script, 'new DataTransfer()') && str_contains($script, "closest('[data-upload-inline]')"));
check('`before` (a window before the file dialog, cell shape): kept by withShape; the partial writes it as `data-window-open` on the cell\'s button only, the file field\'s id comes from the policy (`inputId()`, shape-specific) so the window\'s pick button can name it; the script opens that field\'s dialog from `[data-upload-pick]` and keeps the run\'s window in front while files upload',
    $asked->before === '/u/info' && $camt->before === '' && $asked->inputId() !== (new UploadPolicy(endpoint: '/u'))->inputId() && str_starts_with($asked->inputId(), 'z77-upload-')
    && str_contains($partial, '$policy->inputId()') && str_contains($partial, "\$shape === 'cell' && \$policy->before !== ''") && str_contains($partial, 'data-window-open="')
    && str_contains($script, "closest('[data-upload-pick]')") && str_contains($script, "form.querySelector('[data-upload-before]')"));

echo "\nthe attributes the client reads\n";
$attributes = $camt->attributes();
check('action is the endpoint',   ($attributes['action'] ?? '') === '/backend/finance/bank-import/upload');
check('data-upload names the shape', ($attributes['data-upload'] ?? '') === 'drop');
check('data-upload-max is bytes',  ($attributes['data-upload-max'] ?? '') === (string) (5 * 1024 * 1024));
check('data-upload-accept is joined', ($attributes['data-upload-accept'] ?? '') === '.xml');
check('data-upload-conflict travels', ($attributes['data-upload-conflict'] ?? '') === 'error');
check('single upload writes no multiple',
    !array_key_exists('data-upload-multiple', (new UploadPolicy(endpoint: '/u', multiple: false))->attributes()));

echo "\nboth sides use the same names\n";
// Line-ending neutral: `* text=auto` lets a Windows checkout (core.autocrlf=true) write CRLF,
// and the multi-line fragments below are written with "\n".
$src     = static fn (string $rel): string => str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . '/../' . $rel));
$js      = $src('packages/kernel/shared/res/assets/js/upload.js');
$partial = $src('packages/kernel/shared/res/view/templates/partials/upload.tpl.php');
$scss    = $src('packages/kernel/shared/res/scss/components/_upload.scss');

foreach (['data-upload', 'data-upload-max', 'data-upload-accept', 'data-upload-multiple', 'data-upload-conflict'] as $name) {
    check("{$name}: policy → js", str_contains($js, $name));
}
foreach (['data-upload-list', 'data-upload-summary', 'data-upload-bar', 'data-upload-count', 'data-upload-closing', 'data-upload-submit'] as $hook) {
    check("{$hook}: partial → js", str_contains($partial, $hook) && str_contains($js, $hook));
}

echo "\nthe fallback, and what the styles must carry\n";
check('the partial is a real multipart form',
    str_contains($partial, 'method="post"') && str_contains($partial, 'enctype="multipart/form-data"'));
check('a submit button exists without the script', str_contains($partial, 'data-upload-submit'));
check('the script hides it (is-scripted)',
    str_contains($js, 'is-scripted') && str_contains($scss, '.z77-upload.is-scripted .z77-upload__submit'));
check('the file input is a real input, labelled',
    str_contains($partial, 'type="file"') && str_contains($partial, '<label') && str_contains($partial, 'for="'));
check('the input is visually hidden, not display:none', str_contains($scss, 'clip-path: inset(50%)'));
foreach (['is-over', 'is-over-bad', 'is-busy'] as $state) {
    check("state .{$state} is styled", str_contains($scss, '.z77-upload.' . $state));
}
check('the row carries an icon AND a message slot',
    str_contains($scss, '.z77-upload-row__icon') && str_contains($scss, '.z77-upload-row__message')
    && str_contains($js, 'z77-upload-row__icon'));
check('reduced motion is honoured', str_contains($scss, 'prefers-reduced-motion'));

echo "\nthe queue's rules\n";
check('three files at a time',            str_contains($js, 'var PARALLEL = 3'));
check('XHR (progress needs it)',          str_contains($js, 'new XMLHttpRequest'));
check('the CSRF header is sent',          str_contains($js, 'X-CSRF-Token'));
check('commands run once, at the end',    str_contains($js, 'this.commands') && str_contains($js, 'handleEnvelope'));
check('a nested drop does not double up', str_contains($js, 'stopPropagation'));
check('«Ja» to the question really overwrites: the item remembers it and the queue sends it (the question came back for ever before)',
    str_contains($js, 'item.overwrite = true;') && str_contains($js, 'this.send(next, !!next.overwrite)'));
check('the four conflict modes are handled',
    str_contains($js, "'overwrite'") && str_contains($js, "'skip'") && str_contains($js, "'error'") && str_contains($js, "item.state = 'asking'"));
check('the run\'s summary flash goes out once: done() is reached from finish() AND pump(), a flag holds it, a new run re-opens it (hand check 2026-12-12: the toast came twice)',
    str_contains($js, '|| this.announced) return;') && str_contains($js, 'this.announced = true;') && substr_count($js, 'this.announced = false;') === 2);
check('a refusal shows the short state at the name and its reason in the wrapping message line — a long reason in the one-line status was cut off (hand check 2026-12-12)',
    str_contains($js, "state === 'error' ? _tr('js.upload.notSaved'") && str_contains($scss, 'overflow-wrap: anywhere'));
check('a long success sentence wraps below the name: the row is a wrapping flex, the outcome may break, the icon keeps its circle (UPLOAD-ROW-001)',
    preg_match('/\.z77-upload-row \{\s*display: flex;\s*flex-wrap: wrap;/', $scss) === 1
    && preg_match('/\.z77-upload-row__status \{[^}]*max-width: 100%;[^}]*overflow-wrap: anywhere;/', $scss) === 1
    && preg_match('/\.z77-upload-row__status \{[^}]*nowrap/', $scss) === 0
    && preg_match('/\.z77-upload-row__icon \{[^}]*flex: none;/', $scss) === 1);

echo "\nthe backend host binding\n";
$host = (string) file_get_contents(__DIR__ . '/../packages/module-backend/res/scss/components/_upload-host.scss');
$base = (string) file_get_contents(__DIR__ . '/../packages/module-backend/res/scss/base.scss');
$css  = __DIR__ . '/../packages/module-backend/res/assets/css/base.css';
check('the host binds the page accent, not the island one',
    str_contains($host, '--z77-up-accent:      var(--be-accent-page)'));
check('both partials are compiled into the bundle',
    str_contains($base, 'components/upload') && str_contains($base, "@use 'components/upload-host'"));
check('the compiled css carries the component', is_file($css) && str_contains((string) file_get_contents($css), 'z77-upload'));
check('the script is registered in the backend layout',
    str_contains((string) file_get_contents(__DIR__ . '/../packages/module-backend/src/Ui/Config/layoutConfig.inc.php'), "'name' => 'upload'"));

echo "\nfirst user: Zahlungseingänge\n";
$trait = (string) file_get_contents(__DIR__ . '/../packages/module-debtor/src/Ui/BankImportControllerTrait.php');
$act   = (string) file_get_contents(__DIR__ . '/../packages/module-debtor/res/view/templates/Backend/BankImportController/act.tpl.php');
$list  = (string) file_get_contents(__DIR__ . '/../packages/module-debtor/res/view/templates/Backend/BankImportController/listAction.tpl.php');
check('the policy lives in the controller',   str_contains($trait, 'function bankUploadPolicy'));
check('the server checks with it',            str_contains($trait, '$policy->check($file)'));
check('fetch mode answers an envelope',       str_contains($trait, 'RequestMode::Fetch') && str_contains($trait, "'status'   => 'ok'"));
check('page mode keeps flash + redirect',     str_contains($trait, 'pushFlashAfterRedirect') && str_contains($trait, '303'));
check('a camt.054 already imported is an error, never overwritten',
    str_contains($trait, 'CONFLICT_ERROR'));
check('the action cell is the cell shape',    str_contains($act, "withShape('cell')"));
// Owner 2026-10-10, after the live look: no upload box in the middle. The page keeps the
// drop AREA and the place the queue is moved to; the button in the cell is the surface.
check('the page has NO upload box of its own',   !str_contains($list, "partial('partials/upload'"));
check('the work area is still the drop target',  str_contains($list, 'data-upload-area'));
check('the moved queue keeps its tokens',
    str_contains($scss, '.z77-upload-queue') && str_contains($host, '.be .z77-upload-queue'));

echo "\nthe cell shape's run in a window (UPLOAD-DIALOG-001, owner 2026-11-17)\n";
$core = (string) file_get_contents(__DIR__ . '/../packages/kernel/shared/res/assets/js/core.js');
$pages = [
    'Zahlungseingänge'   => $list,
    'Kreditorenjournal'  => (string) file_get_contents(__DIR__ . '/../packages/module-creditor/res/view/templates/Backend/CreditorJournalController/listAction.tpl.php'),
    'Bankkonto'          => (string) file_get_contents(__DIR__ . '/../packages/module-financial/res/view/templates/Backend/BankMovementController/listAction.tpl.php'),
];
foreach ($pages as $screen => $tpl) {
    check("{$screen}: no inline progress container left in the page", !str_contains($tpl, 'data-upload-progress'));
}
check('the script no longer moves the queue into the page', !str_contains($js, "querySelector('[data-upload-progress]')"));
check('the window is core\'s own (one look per control kind): openNode, exported',
    str_contains($core, 'function openNode(node, opts)') && str_contains($core, 'openNode: openNode')
    && str_contains($js, 'windows.openNode(this.panel'));
check('openNode moves the node in — no markup from a string',
    preg_match('/function openNode\(node, opts\) \{(.*?)\n    \}/s', $core, $m) === 1
    && str_contains($m[1], ".appendChild(node)") && !str_contains($m[1], 'innerHTML'));
check('openNode uses the windows\' own layer, inert page, front and focus',
    isset($m[1]) && str_contains($m[1], '_container(_topHost())') && str_contains($m[1], '_inert(layer, true)') && str_contains($m[1], '_focusIn(win)'));
check('the queue panel carries the token root and takes summary + rows',
    str_contains($js, "this.panel.className = 'z77-upload-queue'") && str_contains($js, 'this.panel.appendChild(this.summary)')
    && str_contains($js, 'this.panel.appendChild(this.list)'));
check('«n von m» stands in the window title (the count moves into the heading)',
    str_contains($js, 'this.heading.appendChild(this.count)') && str_contains($js, '{ title: this.heading'));
check('a run starts the window; an open one comes to the front instead of a second one',
    str_contains($js, "this.show();\n        this.pump();") && str_contains($js, 'this.win && this.win.isConnected'));
check('a click on the button while the run lasts shows the window, not the file dialog',
    str_contains($js, "uploader.input.addEventListener('click'") && str_contains($js, '!uploader.pending()')
    && str_contains($js, 'e.preventDefault();' . "\n" . '                    uploader.show();'));
check('the button counts the run («3 / 20») and the label gives way only while busy',
    str_contains($partial, 'data-upload-running') && str_contains($partial, 'data-upload-label')
    && str_contains($js, "this.badge.textContent = settled + ' / ' + files")
    && str_contains($scss, '.z77-upload--cell.is-busy .z77-upload__cell-count { display: inline; }')
    && str_contains($scss, '.z77-upload--cell.is-busy .z77-upload__cell-label { display: none; }'));
check('«nicht schliessen» is not said inside the window (it may be closed, the run goes on)',
    str_contains($js, '!this.panel ? _tr(\'js.upload.keepOpen\''));
check('a new run in the window starts empty', str_contains($js, 'if (this.panel && !this.pending()) this.reset();'));
check('without core\'s windows the queue stays in the form', str_contains($js, "if (!(_Z77.core && _Z77.core.windows && _Z77.core.windows.openNode)) return;"));
check('drop and field keep their rows under the zone (only the cell shape goes to a window)',
    preg_match("/if \(uploader\.shape === 'cell'\) \{.*?uploader\.toWindow\(\);/s", $js) === 1 && substr_count($js, 'toWindow()') === 1);
check('the compiled css carries the window queue', is_file($css) && str_contains((string) file_get_contents($css), 'z77-upload__cell-count'));
check('the cell label is short',                 str_contains($trait, "'camt.054 Upload'"));
check('the phone hides the label the shell way', str_contains($partial, 'be-btn__label'));
check('the form fills the action cell',          str_contains($host, '.be-shell-band__slot--1 > .z77-upload--cell'));
check('the old hand-written file field is gone', !str_contains($list, 'id="bank-file"'));

echo "\ntwo caps (the Drive's case)\n";
$drive = new UploadPolicy(
    endpoint: '/backend/documents/drive/upload',
    field:    'files[]',
    maxBytes: 64 * 1024 * 1024,
    maxBytesPer: ['image/*' => 8 * 1024 * 1024],
);
$transport = UploadPolicy::transportMaxBytes();
check('a non-image keeps the general cap',
    $drive->maxBytesFor('film.mp4', 'video/mp4') === min(64 * 1024 * 1024, $transport));
check('an image gets the smaller cap',
    $drive->maxBytesFor('bild.png', 'image/png') === min(8 * 1024 * 1024, $transport));
check('the per-kind cap never exceeds the transport cap',
    (new UploadPolicy(endpoint: '/u', maxBytesPer: ['image/*' => PHP_INT_MAX]))->maxBytesFor('b.png', 'image/png') === $transport);
check('an extension pattern works too',
    (new UploadPolicy(endpoint: '/u', maxBytes: 9 * 1024 * 1024, maxBytesPer: ['.png' => 1024]))->maxBytesFor('b.png', '') === 1024);
check('the map travels as JSON for the client',
    json_decode((string) ($drive->attributes()['data-upload-max-per'] ?? ''), true) !== null);
check('withShape keeps the per-kind caps', $drive->withShape('cell')->maxBytesPer === $drive->maxBytesPer);
check('the image cap is what the row reports',
    str_contains((string) $drive->check(fileWith('bild.png', $png, 9 * 1024 * 1024)), '8 MB'));
check('the client resolves the same map', str_contains($js, 'data-upload-max-per') && str_contains($js, 'limitFor'));

echo "\nwhat only a module can add per file\n";
check('the component offers a field provider', str_contains($js, 'function provider(name, fn)') && str_contains($js, 'data-upload-extra'));
check('a provider failure is not the upload\'s', str_contains($js, ".catch(function () { return null; })"));
check('the partial passes the provider name', str_contains($partial, 'data-upload-extra'));
check('the partial renders the consumer\'s own fields inside the form', str_contains($partial, '$fields'));

echo "\nthe house envelope\n";
foreach (['duplicate', 'conflict', 'validation'] as $status) {
    check("status {$status} is handled", str_contains($js, "'" . $status . "'"));
}
check('data.message is read',            str_contains($js, 'data.message'));
check('flashes/messages reach core',     str_contains($js, 'answer.flashes') && str_contains($js, 'handleEnvelope'));
check('on a failed run only commands that leave the rows alone run (owner 2026-11-13)',
    str_contains($js, 'if (failed > 0) {') && str_contains($js, 'return self.leavesRows(cmd);')
    && preg_match("/leavesRows = function \(cmd\) \{\s*if \(!cmd \|\| cmd\.action !== 'replace-html'/", $js) === 1
    && str_contains($js, '!target.contains(this.form) && !(this.list && target.contains(this.list))'));
check('… and a command marked `always` (opt-in, the DMS video window): strictly true, nothing else runs it, the mark changes no other consumer',
    preg_match("/filter\(function \(cmd\) \{\s*if \(cmd && cmd\.always === true\) return true;\s*return self\.leavesRows\(cmd\);/", $js) === 1 && substr_count($js, '.always') === 1);
check('a refusal may carry a region update, a duplicate the choice of what is there — kept like the commands of a success', substr_count($js, 'this.keepCommands(answer.commands);') === 3
    && preg_match("/this\.keepCommands\(answer\.commands\);[^\n]*\n\s*this\.finish\(item, 'skipped'/", $js) === 1);
check('the reason of a duplicate goes into the row as text', str_contains($js, 'item.row.message.textContent = data.reason;'));
check('a success shows the message of the endpoint in the row, not a bare «fertig» (owner 2026-11-14)',
    str_contains($js, "'nicht gespeichert') : message;") && str_contains($js, 'item.row.text.textContent = label;') && !str_contains($js, "? 'fertig'"));
check('the last file\'s commands are kept BEFORE finish() reaches done() (hand check 2026-12-12)',
    preg_match("/this\.keepCommands\(answer\.commands\);\s*this\.finish\(item, 'done'/", $js) === 1);

echo "\nthe Drive gave up its own uploader\n";
$driveTrait = (string) file_get_contents(__DIR__ . '/../packages/module-dms/src/Ui/DriveControllerTrait.php');
$driveModal = (string) file_get_contents(__DIR__ . '/../packages/module-dms/res/view/templates/Documents/DriveController/_upload.tpl.php');
$posterFile = __DIR__ . '/../packages/module-dms/res/assets/js/documents/upload-poster.js';
check('documents/upload.js is gone',        !is_file(__DIR__ . '/../packages/module-dms/res/assets/js/documents/upload.js'));
check('its minified copy is gone',          !is_file(__DIR__ . '/../packages/module-dms/res/assets/js/documents/upload.min.js'));
check('its styles are gone',                !is_file(__DIR__ . '/../packages/module-dms/res/scss/components/_upload.scss'));
check('and are no longer imported',         !str_contains((string) file_get_contents(__DIR__ . '/../packages/module-dms/res/scss/dms.scss'), "components/upload"));
check('the Drive has an upload policy',     str_contains($driveTrait, 'function driveUploadPolicy'));
check('with both caps',                    str_contains($driveTrait, 'serverMaxBytes()') && str_contains($driveTrait, "'image/*' => UploadService::effectiveMaxUploadBytes()"));
check('conflicts still ASK in the Drive',   str_contains($driveTrait, 'CONFLICT_ASK'));
check('the modal renders the component',    str_contains($driveModal, "partial('partials/upload'"));
check('folder + original ride inside the form',
    str_contains($driveModal, "partial('partials/folderField'") && str_contains((string) file_get_contents(__DIR__ . '/../packages/module-dms/res/view/templates/partials/folderField.tpl.php'), "'name'       => 'folder_id'") && str_contains($driveModal, "name=\"show_original\"") && str_contains($driveModal, "'fields' => \$fields"));
check('the poster provider is the Drive\'s own', is_file($posterFile)
    && str_contains((string) file_get_contents($posterFile), "provider('dms-poster'"));
check('the modal asks for it',              str_contains($driveModal, "'extra'  => 'dms-poster'"));
check('the poster script is lazy-loaded + the popup is bound',
    str_contains($driveTrait, "documents/upload-poster") && str_contains($driveTrait, "'bind-upload'"));
check('success refreshes the panes and closes the modal', str_contains($driveTrait, 'paneRefresh($folderId'));
check('the component knows the bind-upload command', str_contains($js, "registerCommand('bind-upload'"));

echo "\nthe image hint before sending (UPLOAD-IMAGE-001, owner 2026-12-28)\n";
$tile = new ImageHint(width: 1100, height: 1600, opaque: true);
check('the hint\'s attribute names only what is asked',
    (new ImageHint(width: 3300))->attribute() === '{"width":3300}' && $tile->attribute() === '{"width":1100,"height":1600,"opaque":true}'
    && (new ImageHint(opaque: true))->attribute() === '{"opaque":true}');
check('the kinds it is not asked of: named only when there are some; the client leaves such a file queued, unread',
    (new ImageHint(width: 300, skip: ['gif', 'webp']))->attribute() === '{"width":300,"skip":["gif","webp"]}'
    && str_contains($js, "if (hint.skip.indexOf(item.file.name.split('.').pop().toLowerCase()) !== -1) return;\n        item.state = 'checking';")
    && str_contains($js, 'var skip   = Array.isArray(hint.skip) ? hint.skip : [];'));
throws('a hint that asks nothing', static fn() => new ImageHint());
throws('a size of 0 px',           static fn() => new ImageHint(width: 0));
$hinted = new UploadPolicy(endpoint: '/u', image: $tile);
check('without a hint the form carries no image attribute (the component behaves as before)',
    !array_key_exists('data-upload-image', (new UploadPolicy(endpoint: '/u'))->attributes()));
check('the policy writes the hint as `data-upload-image`, and withShape keeps it',
    ($hinted->attributes()['data-upload-image'] ?? '') === $tile->attribute() && $hinted->withShape('cell')->image === $tile);
check('the client reads the form\'s hint, a selected target option wins, per drop; only a hint starts the reading',
    str_contains($js, "this.form.getAttribute('data-upload-image')") && str_contains($js, "querySelector('select option[data-upload-image]:checked')")
    && str_contains($js, 'var hint = this.imageHint();') && str_contains($js, '} else if (hint) {' . "\n" . '                self.inspect(item, hint);'));
check('a row waits while its picture is read: «checking» is pending, so the run is not announced early and is not counted settled',
    str_contains($js, "return ['checking', 'queued', 'running', 'asking'].indexOf(item.state) === -1;") && str_contains($js, 'var pending = this.pending();')
    && str_contains($js, 'return !_settled(item);') && str_contains($js, 'this.run.filter(_settled).length') && str_contains($js, "if (item.state !== 'checking') return;   // cancelled meanwhile"));
check('the header is read, not decoded: the first bytes only, JPEG frame + EXIF turn, PNG colour type + tRNS, WebP VP8X / VP8L / VP8',
    str_contains($js, 'var HEAD_BYTES   = 512 * 1024;') && str_contains($js, 'file.slice(0, HEAD_BYTES)') && str_contains($js, '0x0112')
    && str_contains($js, "name === 'tRNS'") && str_contains($js, "kind === 'VP8X'") && str_contains($js, "kind === 'VP8L'") && str_contains($js, "kind === 'VP8 '"));
check('transparency as the server counts it (alpha below 254), decoded only for an alpha channel into an opaque target with the switch off, from the Blob itself — no blob: URL, no markup',
    str_contains($js, 'var opaque = hint.opaque && size.alpha && !free;') && str_contains($js, 'if (px[i] < 254) return true;')
    && str_contains($js, 'createImageBitmap(file,') && !str_contains($js, 'createObjectURL') && !preg_match('/innerHTML\s*=/', $js)
    && str_contains($js, "input[type=checkbox][data-upload-image-adjust]"));
check('a smaller picture is warned in the row\'s existing message line and still sent; a transparent one is refused there with the way out (the switch\'s own label)',
    str_contains($js, "item.row.message.classList.add('z77-upload-row__message--warn');") && preg_match("/message--warn'\);\s*\}\s*item\.state = 'queued';/", $js) === 1
    && str_contains($js, "self.finish(item, 'error', _tr('js.upload.imageAlpha'") && str_contains($js, 'adjust.labels[0].textContent'));
check('what cannot be read is sent: the endpoint decides', str_contains($js, "if (!size) return null;") && str_contains($js, "// A fault of the reading is not the upload's"));
$i18n = [];
foreach (['de', 'en', 'fr'] as $lang) {
    $i18n[$lang] = json_decode((string) file_get_contents(__DIR__ . '/../packages/kernel/shared/res/i18n/' . $lang . '.json'), true) ?: [];
}
check('the three texts in all three languages; German as decided, without «ß»',
    ($i18n['de']['js.upload.imageSmall'] ?? '') === '{$have} px, verlangt {$want} px'
    && ($i18n['de']['js.upload.imageAlpha'] ?? '') === 'Bild hat Transparenz, der Bildtyp verlangt JPG.'
    && ($i18n['de']['js.upload.imageAlphaWay'] ?? '') === 'Mit «{$switch}» PNG oder WebP wählen.'
    && array_reduce(['en', 'fr'], static fn (bool $ok, string $l): bool => $ok && isset($i18n[$l]['js.upload.imageSmall'], $i18n[$l]['js.upload.imageAlpha'], $i18n[$l]['js.upload.imageAlphaWay']), true)
    && !str_contains(implode('', [$i18n['de']['js.upload.imageSmall'] ?? '', $i18n['de']['js.upload.imageAlpha'] ?? '', $i18n['de']['js.upload.imageAlphaWay'] ?? '']), 'ß')
    && str_contains($js, "'{\$have} px, verlangt {\$want} px'"));
check('the warning colour: one modifier on the message line, bound to the backend\'s --be-warn, a refusal\'s colour wins; compiled',
    str_contains($scss, '.z77-upload-row__message--warn { color: var(--z77-up-warn') && str_contains($host, '--z77-up-warn:        var(--be-warn);')
    && str_contains($js, "item.row.message.classList.remove('z77-upload-row__message--warn');")
    && is_file($css) && str_contains((string) file_get_contents($css), 'z77-upload-row__message--warn'));
$closing = ['closingDone', 'closingIdentical', 'closingKept', 'closingCancelled', 'closingNotSaved', 'closingNothing'];
check('the closing line of a run (UPLOAD-RUN-001; its behaviour: upload-run-browser): its texts in all three languages, the German ones the script\'s own fallback, no «ß»; styled and compiled',
    array_reduce($closing, static fn (bool $ok, string $k): bool => $ok && isset($i18n['de']["js.upload.{$k}"], $i18n['en']["js.upload.{$k}"], $i18n['fr']["js.upload.{$k}"])
        && str_contains($js, "_tr('js.upload.{$k}', '" . $i18n['de']["js.upload.{$k}"] . "'") && !str_contains($i18n['de']["js.upload.{$k}"], 'ß'), true)
    && str_contains($scss, '.z77-upload__closing') && is_file($css) && str_contains((string) file_get_contents($css), 'z77-upload__closing'));
check('the status words stay the component\'s («hochgeladen», never «fertig»)', !str_contains($js, "'fertig'"));

echo "\n{$pass} ok, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
