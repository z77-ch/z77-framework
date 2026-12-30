<?php

/**
 * `partials/upload` rendered without an installation — for `tests/upload-run-browser.mjs`, so
 * `upload.js` meets the markup it is written for and not a copy of it. Reads one JSON object from
 * stdin (the named arguments of `UploadPolicy`), writes the form.
 */

$repo = str_replace('\\', '/', dirname(__DIR__, 2));
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/TestTranslator.php';

define('ABS_BASE_PATH', __DIR__ . '/no-installation'); // the translator looks for a runtime layer there: none
\Z77\Tests\Support\TestTranslator::install([$repo . '/packages/kernel/shared']);

$policy = new \Z77\Shared\Upload\UploadPolicy(...json_decode((string) stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR));
require $repo . '/packages/kernel/shared/res/view/templates/partials/upload.tpl.php';
