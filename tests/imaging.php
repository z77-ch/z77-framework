<?php

/**
 * z77/imaging (CLI, offline, no DI, no DB) — the image computing core of the image tool
 * (image-tool-bauplan.md §5, stage 1).
 *
 * Runs the package's own engine checks (`packages/imaging/tests/engines.php`, the same script the
 * owner runs on a host) for the engines THIS machine has: A job and output validation, B container
 * inspection (Probe: formats, stored size, alpha, animation, ICC profile reader, pixel limit),
 * C engine selection, then one section per available engine — pipeline order, crop, never
 * enlarged, all eight orientations and the orientation contract, sharpening steps, transparency,
 * colours (sRGB-tagged, wide-gamut, 16-bit, CMYK where a fixture can be made), no metadata,
 * determinism, an undecodable source.
 *
 * vips and Imagick are not installed on the dev machine: their sections print «SKIPPED
 * (extension not loaded)» and count nothing. They are verified on the host with
 * `php84 engines.php --big` (45 MP, time and peak memory per engine). The 45 MP section never
 * runs here.
 *
 * All fixtures are made at run time with GD and hand-built bytes — no binary file.
 *
 * Run: php tests/imaging.php
 */

declare(strict_types=1);

use Z77\Imaging\Engines;

$package = dirname(__DIR__) . '/packages/imaging';
if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng') || !function_exists('imagejpeg')) {
    fwrite(STDERR, "imaging: the GD extension with PNG and JPEG support is missing (the fixtures need it).\n");
    exit(2);
}
require $package . '/tests/engines.php';

$work = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-imaging-' . getmypid();
imagingRemoveTree($work);
mkdir($work, 0777, true);
register_shutdown_function(static fn () => imagingRemoveTree($work));

$checks = new ImagingEngineChecks($work);
$checks->makeFixtures();
$checks->runGeneral();

$letters = ['vips' => 'V', 'imagick' => 'I', 'gd' => 'G'];
foreach (Engines::all() as $engine) {
    if (!$engine->available()) {
        echo "\n{$letters[$engine->name()]}. Engine {$engine->name()} — SKIPPED (extension not loaded; verified on the host by engines.php)\n";
        continue;
    }
    $checks->runEngine($engine, $letters[$engine->name()]);
}

$checks->printTimings();
echo "\n{$checks->pass} passed, {$checks->fail} failed\n";
exit($checks->fail === 0 ? 0 : 1);
