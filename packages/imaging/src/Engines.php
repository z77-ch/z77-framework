<?php

declare(strict_types=1);

namespace Z77\Imaging;

use Z77\Imaging\Engine\Engine;
use Z77\Imaging\Engine\GdEngine;
use Z77\Imaging\Engine\ImagickEngine;
use Z77\Imaging\Engine\VipsEngine;

/**
 * Engine selection: vips > Imagick > GD, by capability — not by `extension_loaded()` alone.
 *
 * - vips and Imagick count only when they convert colour profiles (libvips with `icc_transform`,
 *   ImageMagick built with lcms). One that cannot is skipped: GD writes the same unconverted
 *   colours and is the honest fallback with its hint.
 * - An engine that cannot write a needed format (GD without WebP) is skipped.
 * - Detection reads PHP only; no `exec`.
 */
final class Engines
{
    /** Preference order; also the names a {@see Job} may give. */
    public const ORDER = ['vips', 'imagick', 'gd'];

    /** @return list<Engine> every engine the package knows, available or not, in preference order */
    public static function all(): array
    {
        return [new VipsEngine(), new ImagickEngine(), new GdEngine()];
    }

    /** @throws InvalidJob for an unknown name */
    public static function named(string $name): Engine
    {
        foreach (self::all() as $engine) {
            if ($engine->name() === $name) {
                return $engine;
            }
        }

        throw new InvalidJob("unknown engine '{$name}', expected one of " . implode(', ', self::ORDER));
    }

    /**
     * The best engine of this machine that writes every needed format.
     *
     * @throws FormatNotSupported when none does
     */
    public static function best(Format ...$needed): Engine
    {
        foreach (self::all() as $engine) {
            if (!$engine->available()) {
                continue;
            }
            if ($engine->name() !== 'gd' && !$engine->convertsColours()) {
                continue;
            }
            foreach ($needed as $format) {
                if (!$engine->writes($format)) {
                    continue 2;
                }
            }

            return $engine;
        }

        $names = implode(', ', array_unique(array_map(static fn (Format $f): string => $f->value, $needed)));

        throw new FormatNotSupported("no engine on this machine writes {$names}");
    }
}
