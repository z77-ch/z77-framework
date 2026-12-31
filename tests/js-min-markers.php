<?php

/**
 * Minified-JS freshness harness (CLI, offline, no dependency) — does every
 * `*.min.js` carry what its source carries?
 *
 * Production serves `name.min.js`, debug serves `name.js` (js-build.md). A
 * stale `.min.js` is invisible in debug mode and silent in production: the
 * page works, only the newer behaviour is missing (review 2026-10-13, K1 —
 * `core.min.js` lacked `data-submit-navigate`, the row wiring and the focus
 * keeping for five days).
 *
 * The `.min.js` is written by the owner's editor (open the source in VS Code,
 * save → the minify-on-save extension writes the `.min.js` beside it; owner
 * decision 2026-10-13, js-build.md). This harness is the check that the save
 * happened. What it does:
 *
 *   - MARKERS (fail): for the sources listed below, every marker must stand in
 *     the source (else the list is stale — update it here) AND in the
 *     `.min.js` (else the min is stale — re-save the source in VS Code).
 *     Markers are strings a minifier keeps: string literals, property names,
 *     top-level names. A local function name (`_wiredFragment`) is NOT one —
 *     it is mangled away in every correct build.
 *   - VENDOR (fail): a file with `@z77-js: vendor` in its first line is a
 *     third-party build shipped minified; its `.min.js` must be a byte copy —
 *     never minified again (lottie stringifies its own functions).
 *   - NO MIN (warn): a source without a `.min.js` runs on the unminified
 *     fallback in production (JavascriptManager logs a warning per request).
 *   - OLDER (warn): a `.min.js` with an older mtime than its source. A hint
 *     only — a checkout or a copy sets mtimes at will.
 *
 * Exit 1 on any failure. Run: php tests/js-min-markers.php
 */

$root = str_replace('\\', '/', realpath(__DIR__ . '/..'));

/*
 * The marker list — small on purpose: one or two per feature whose absence in
 * production was (or would be) silent. Add a marker when such a feature is
 * added; remove it when the feature goes.
 */
const MARKERS = [
    'packages/kernel/shared/res/assets/js/core.js' => [
        '_z77CollectFormData',      // top-level name the templates call — mangled = broken pages
        'data-submit-navigate',     // SUBMIT-NAV-001 (2026-10-10)
        'submitNavigate',
        'dialog[open]',             // a listener's reload waits while someone is at work (2026-11-02)
        '_z77Busy',                 // busy guard against double submits (H2, 2026-10-13)
        'unusable',                 // windows / error pages through the envelope (2026-10-13)
        'js.requestFailed',
        'navigateFallback',         // FETCH-NAV-001: a failed load navigates to http(s) / relative only (2026-12-11)
        'data-select-on-focus',     // small triggers instead of inline handlers (2026-10-13)
        'data-print',
        'data-fill-url',            // a choice fills its row — the order line's article (2026-10-15)
        'data-price-mode-shown',    // a price-mode switch re-converts the rows (2026-10-18)
        'set-value',                // the debtor's price mode set on a customer choice (2026-10-18)
        'data-prefill',             // set-value «untouched» — the Betreffname follows a customer choice (2026-10-21)
        'data-rate-keep-label',     // the invoice editor's MWST codes keep their labels under «dated rates» (2026-10-19)
        'data-tree-picker-data',    // the tree picker's JSON island — the article list's group filter (2026-10-18)
        'data-pick-search',         // «Artikel wählen …»: the pick list's keys (2026-10-19)
        'data-window-with',         // … the order's date and price mode ride along to the picker
        'add-row',                  // … «+ Artikel»: the chosen article lands in a new row
        'data-rows-enter',          // Enter in the positions moves on, never saves (owner 2026-11-12)
        '_z77FillCommitted',        // … the article's fill asked on Enter is not asked again on blur
        'data-balance-change',      // «Neu» follows the typed quantity — the window «Lagerbewegung» (2026-12-19)
        'data-help-key',            // HELP-002
        'refresh-region',           // ADR-047 windows
        'data-menu-open',           // the row ⋮ as a context menu (owner 2026-10-22)
        'data-z77-menu',
        'data-kibot-ready',         // a window's help button as the KI-Assistent opener (ADR-055, 2026-10-25)
        'data-fetch-live',          // the live listener (FETCH-LIVE-001, 2026-11-01)
        'stop-live',
        'X-Z77-Live',               // … its questions do not count as activity on an idle clock
        '.size',                    // … a select compared with what the browser selects by itself (2026-11-03)
        ':modal',                   // WIN-002: a window opened over the shared popup lives inside the dialog (2026-11-11)
        'data-help-edit-open',      // «Hilfe ergänzen»: the pencil in the help window (HELP-004, 2026-11-15)
        'help-addition',            // … the save's command swaps the addition in
        'reload refresh-region refresh-window', // a live answer's region / window reload waits while someone is at work (2026-11-15)
        'openNode',                 // a window around client-held content — the upload's queue (UPLOAD-DIALOG-001, 2026-11-17)
        'data-z77-pending',         // the pending state of every request: the control (PENDING-001, 2026-11-20)
        'data-z77-loading',         // … the bar at the top edge
        'data-no-pending',          // … the opt-out (a download)
        'pageshow',                 // … released on a back-forward-cache restore
        'data-popup-help',          // the dialog's «?» and the help above the open dialog (ui-patterns U2, 2026-12-07)
        'data-dirty-locks-title',   // a control waits while its form holds unsaved changes — «Testmail …» (owner 2026-12-08)
        '_z77DirtyLocked',
        'x.invalid',                // a redirect follows http(s) only, a load-script the own origin only (Rule 7, 2026-12-11)
        'same-origin',              // every framework request is mode same-origin (JS-SAME-ORIGIN-001, 2026-12-12)
        '([^<]*)<\/script>\s*$',     // only the trailing envelope is dispatched (JS-ENVELOPE-TAIL-001, 2026-12-12)
        'currentScript',            // load-script only below the asset root read from core.js's own tag (JS-LOADSCRIPT-PATH-001, 2026-12-12)
        'data-row-hints',           // the server's hint per row — «verfügbar 18 Fl.» (P7b stage 6, 2026-12-19)
        'data-z77-popup-level',     // the popup stack: a further dialog above a window over the popup (POPUP-STACK-001, 2026-12-30)
        'data-z77-popup-pattern',   // … on the bare page, copied from the closed pattern (stage 3, 2026-12-30)
    ],
    'packages/module-frontend/res/assets/js/content-edit.js' => [
        '/backend/content/content/slot', // a marker opens only the slot editor of the own origin (CE-FRAME-ORIGIN-001, 2026-12-12)
        'z77:content-edit-back',    // its × and Esc close the layer in front inside the frame first (CE-SLOT-ESC-001, 2026-12-31)
    ],
    'packages/module-frontend/res/assets/js/lottie-figure.js' => [
        'aspectRatio',              // the shadow DOM built through the DOM, no innerHTML (Rule 7, 2026-12-11)
    ],
    'packages/kernel/shared/res/assets/js/upload.js' => [
        'data-upload-transport',    // another wire for big files — the DMS chunked upload (F3, 2026-10-31)
        'data-upload-transport-config',
        'js.upload.overwriteAsk',   // its texts in the reader's language (ADR-056, 2026-11-07)
        'data-upload-running',      // the cell shape's queue runs in a window, the button counts (UPLOAD-DIALOG-001, 2026-11-17)
        'openNode',
        '.always',                  // a command that runs although another file was refused (DMS-VIDEO-TYPE-001, 2026-12-29)
        'popup.find',               // bind-upload binds the popup in front (POPUP-STACK-001, 2026-12-30)
        'data-upload-closing',      // the line beside the bar at the end of a run (UPLOAD-RUN-001, 2026-12-30)
        'js.upload.closingNothing',
        '.prompt.remove',           // a cancelled file is never sent, also not by a late «Ja» (UPLOAD-CANCEL-001, 2026-12-31)
    ],
    'packages/module-backend/res/assets/js/content/slot.js' => [
        'popoverOpen',              // Esc closes the page editor only when nothing stands above the form (CE-SLOT-ESC-001, 2026-12-30)
        'z77:content-edit-back',    // … also when the website's × or Esc asks (2026-12-31)
    ],
    'packages/module-member/res/assets/js/shell.js' => [
        'member.js.themeNotSaved',  // its two messages in the reader's language (ADR-056, 2026-11-07)
        'busy.guard',               // the pause switch through the shared busy guard (PENDING-001, 2026-11-20)
    ],
    'packages/module-dms/res/assets/js/documents/chunk-upload.js' => [
        'Z77ChunkUpload',           // the standalone API a project page calls (F3, 2026-10-31)
        'dms-chunk',                // the upload component's transport
        'chunk-status',             // resume after a broken chunk
        'dms.js.upload.finishLost', // its messages in the reader's language (ADR-056, 2026-11-07)
        'chunk-stage',              // a film for a video type ends in the staging area (DMS-VIDEO-TYPE-001, 2026-12-29)
        '.only',                    // the picker sends films alone this way, to its own endpoints (2026-12-29)
        '.prefix',
    ],
    'packages/module-dms/res/assets/js/documents/chunk-download.js' => [
        'Z77ChunkDownload',         // the standalone API a project page calls (DMS-CHUNK-DL-001, 2026-10-31)
        'chunk-download-sw',        // the service worker beside it (save path a)
        '__z77-download/',          // its synthetic download URL
        'showSaveFilePicker',       // save path b
        'body.error',               // a refused piece shows the server's reason (DMS-ZIP-001)
        'dms.js.download.changed',  // its messages in the reader's language (ADR-056, 2026-11-07)
    ],
    'packages/module-dms/res/assets/js/documents/chunk-download-sw.js' => [
        '__z77-download/',          // the only URLs the worker answers
        'z77-download-ping',        // keep-alive while it streams
    ],
    'packages/module-dms/res/assets/js/documents/drive.js' => [
        'data-dms-chunk-download',  // a large document's Download goes in pieces (DMS-CHUNK-DL-001)
    ],
    'packages/module-dms/res/assets/js/documents/image-adjust.js' => [
        'dms-adjust',               // the upload run's queue for «Bild anpassen» — Drive and media picker (2026-12-28)
        'dms-adjust-close',         // … «Übernehmen» over a picker closes the dialog of its picture only (POPUP-STACK-001, 2026-12-30)
        'dms-adjust-next',          // … the next picture of a queue opens only where it may stand (POPUP-STACK-001, 2026-12-30)
        '.collect',                 // … shared with «Video zuordnen», one window at a time (2026-12-29)
        'popup.root',               // … which waits for the dialog in front, not the first popup (POPUP-STACK-001, 2026-12-30)
    ],
    'packages/module-dms/res/assets/js/documents/video-assign.js' => [
        'dms-video-assign',         // «Video zuordnen», its load-script init (DMS-VIDEO-TYPE-001, 2026-12-29)
        'data-video-second',        // … and the poster moment
        'popup.root',               // refused rows and the closing are those of the dialog in front only (POPUP-STACK-001, 2026-12-30)
    ],
    'packages/module-backend/res/assets/js/content/editor.js' => [
        'data-ce-row-up',           // a gallery's image order: ↑ / ↓ of an object row (media picker P2b, 2026-11-11)
        'aria-invalid="true"',      // a refused save goes to the first faulty field (BLOCK-FAULT-001, 2026-12-20)
    ],
    'packages/module-dms/res/assets/js/documents/media-field.js' => [
        'data-media-field-clear',   // «Entfernen» of the media field (media picker P1, 2026-11-11)
        'dms-media-field',          // … its load-script init, which re-keys a cloned field
        'searchParams.has',         // the picker of one folder is told what the field holds (2026-12-29)
    ],
    'packages/module-dms/res/assets/js/documents/media-pick.js' => [
        'dms-pick-fresh',           // a new element of the picker's folder is chosen (DMS-FOLDER-KEY-001, 2026-12-29)
        'dms-adjusted',             // … after its «Bild anpassen»
        'cmd.video',                // … or its «Video zuordnen»
        'data-dms-pick-tile',       // the enlargement by hover
    ],
    'packages/module-api/res/assets/js/app.js' => [
        'X-Z77-App',                // the device channel's mandatory header (ADR-057)
        'Idempotency-Key',          // a submission's key, kept for every resend (E7)
        'z77:app-edit',             // a refused queue entry opened for correction
        'devices/verify',           // the code sign-in (ADR-058)
        'Erst senden oder verwerfen', // no sign-out while the queue holds unsent entries (ADR-058)
        'Von einem anderen Zugang erfasst', // a capture goes out only under its own app user (S1)
        'Diesen wartenden Eintrag verwerfen', // a WAITING entry can be discarded too, also offline (owner 2026-11-12)
        'X-Z77-App-User',           // a queued send names its app user, the server checks it (API-QUEUE-OWNER-001)
        'app_user_mismatch',        // … and the 409 that keeps the entry as «foreign»
    ],
    'packages/module-api/res/assets/js/app-viewer.js' => [
        'data-app-gallery',         // the shared picture viewer's markup contract (owner 2026-12-23)
        'zaViewer',                 // … its history entry: the phone's BACK closes the viewer
        'data-app-full-src',        // … the larger picture a screen may name (same-origin path only)
        'Bild konnte nicht geladen werden.', // … and the error text of a picture that failed
    ],
    'packages/module-api/res/assets/js/app-sw.js' => [
        'z77-app-v3',               // the shell cache (v3: only real css/js kept); /api is never cached
    ],
    'packages/module-receipt/res/assets/js/app/receipt.js' => [
        'data-receipt-template',    // the tiles (E2)
        'payment_method',           // «Bezahlt mit» (E10)
        'image/jpeg',               // the photo scaled to JPEG on the phone (B3, T2)
    ],
];

const VENDOR_MARKER = '@z77-js: vendor';

$pass = 0;
$fail = 0;
$warn = 0;
function check(string $label, bool $ok, string $hint = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; return; }
    $fail++;
    echo "  FAIL {$label}" . ($hint !== '' ? "\n       → {$hint}" : '') . "\n";
}
function warn(string $label): void
{
    global $warn;
    $warn++;
    echo "  warn {$label}\n";
}

/** Every `*.js` (not `*.min.js`) under `packages/**\/res/assets/js`. @return list<string> relative paths */
function sources(string $root): array
{
    $found = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/packages', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $path = str_replace('\\', '/', $file->getPathname());
        if (!str_contains($path, '/res/assets/js/') || !str_ends_with($path, '.js') || str_ends_with($path, '.min.js')) {
            continue;
        }
        if (str_contains($path, '/node_modules/')) {
            continue;
        }
        $found[] = substr($path, strlen($root) + 1);
    }
    sort($found);
    return $found;
}

echo "markers\n";
foreach (MARKERS as $source => $markers) {
    $src = @file_get_contents($root . '/' . $source);
    $min = @file_get_contents($root . '/' . substr($source, 0, -3) . '.min.js');
    check("{$source} exists", $src !== false, 'the marker list names a file that is gone — update tests/js-min-markers.php');
    if ($src === false) continue;
    check("{$source} has a .min.js", $min !== false, "open {$source} in VS Code and save it");
    if ($min === false) continue;
    foreach ($markers as $marker) {
        if (!str_contains($src, $marker)) {
            check("marker «{$marker}» in the source", false, "the source no longer has it — update the marker list in tests/js-min-markers.php");
            continue;
        }
        check("«{$marker}» in " . basename($source, '.js') . '.min.js', str_contains($min, $marker),
            "stale .min.js — re-save {$source} in VS Code (minify on save)");
    }
}

echo "\nall sources\n";
foreach (sources($root) as $source) {
    $srcPath = $root . '/' . $source;
    $minPath = substr($srcPath, 0, -3) . '.min.js';
    $src     = (string) file_get_contents($srcPath);

    if (!is_file($minPath)) {
        warn("{$source}: no .min.js — production serves the source (open it in VS Code and save)");
        continue;
    }

    if (str_contains(substr($src, 0, 400), VENDOR_MARKER)) {
        check("{$source}: vendor build, .min.js is a byte copy", $src === file_get_contents($minPath),
            'copy the source over its .min.js — never minify a vendor build again (js-build.md)');
        continue;
    }

    if (filemtime($minPath) < filemtime($srcPath)) {
        warn("{$source}: .min.js is older than the source — re-save it in VS Code if the source changed");
    } else {
        $pass++;
    }
}

echo "\n{$pass} passed, {$fail} failed, {$warn} warnings\n";
exit($fail > 0 ? 1 : 0);
