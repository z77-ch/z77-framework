<?php

declare(strict_types=1);

namespace Z77\Imaging\Engine;

use Z77\Imaging\EncodeFailed;
use Z77\Imaging\Format;
use Z77\Imaging\Imaging;
use Z77\Imaging\InsufficientMemory;
use Z77\Imaging\Internal\JpegClean;
use Z77\Imaging\Internal\Memory;
use Z77\Imaging\Internal\PlannedOutput;
use Z77\Imaging\Internal\RenderPlan;
use Z77\Imaging\Rendered;
use Z77\Imaging\Result;
use Z77\Imaging\SourceInfo;
use Z77\Imaging\UnsupportedSource;

/**
 * The second engine: ImageMagick through the PHP extension `imagick`. Counts as colour-capable
 * only when ImageMagick is built with lcms. Ported from the image lab's `prepare_imagick()`.
 *
 * WRITTEN WITHOUT ImageMagick AT HAND (the dev machine has GD only): verified by the host run of
 * `tests/engines.php`, not by the dev machine's harness.
 *
 * Measured on the host: a 45 MP JPEG took 25.7 s and 337 MB and ended in «Insufficient memory»
 * without a pixel cache on disk. From 24 MP on the pixels therefore stay on disk (in the job's
 * work directory) and the memory is left to the encoder; when it still does not suffice, the JPEG
 * is written baseline instead of progressive (noted on the output).
 */
final class ImagickEngine implements Engine
{
    /** From here on ImageMagick keeps the pixels on disk. */
    private const LARGE_PIXELS = 24_000_000;

    private const WEBP_EFFORT = 5;
    private const PNG_LEVEL = 6;

    public function name(): string
    {
        return 'imagick';
    }

    public function available(): bool
    {
        return extension_loaded('imagick') && class_exists(\Imagick::class);
    }

    public function version(): string
    {
        if (!$this->available()) {
            return '';
        }
        $text = (string) (\Imagick::getVersion()['versionString'] ?? '');

        return preg_match('/ImageMagick (\S+)/', $text, $m) === 1 ? $m[1] : $text;
    }

    /** ImageMagick converts profiles only with the lcms delegate. Unknown delegates count as none. */
    public function convertsColours(): bool
    {
        if (!$this->available()) {
            return false;
        }
        try {
            $options = (new \Imagick())->getConfigureOptions();
        } catch (\Throwable) {
            return false;
        }

        return str_contains(strtolower((string) ($options['DELEGATES'] ?? '')), 'lcms');
    }

    public function reads(Format $format): bool
    {
        return $this->knows($format);
    }

    public function writes(Format $format): bool
    {
        return $this->knows($format);
    }

    public function render(RenderPlan $plan): Result
    {
        $previousTemp = $this->useTemporaryPath($plan->job->workDir);
        try {
            $this->limit($plan->source->width * $plan->source->height);
            $master = $this->master($plan);
            $rendered = [];
            foreach ($plan->outputs as $planned) {
                $rendered[$planned->output->name] = $this->renderOne($master, $plan, $planned);
            }
            $master->clear();

            return new Result($this->name(), $this->version(), true, $rendered);
        } catch (\ImagickException $e) {
            throw $this->failure($e);
        } finally {
            $this->useTemporaryPath($previousTemp);
        }
    }

    public function hasTransparentPixel(string $path, SourceInfo $info): bool
    {
        try {
            $this->limit($info->width * $info->height);
            $image = $this->read($path, $info->format);
            if (!$image->getImageAlphaChannel()) {
                return false;
            }
            $range = $image->getImageChannelRange(\Imagick::CHANNEL_ALPHA);
            $image->clear();

            return (float) ($range['minima'] ?? \Imagick::getQuantum()) < 253.5 / 255 * \Imagick::getQuantum();
        } catch (\ImagickException $e) {
            throw $this->failure($e);
        }
    }

    private function knows(Format $format): bool
    {
        if (!$this->available()) {
            return false;
        }

        return \Imagick::queryFormats(match ($format) {
            Format::Jpeg => 'JPEG',
            Format::Webp => 'WEBP',
            Format::Png  => 'PNG',
        }) !== [];
    }

    /**
     * Keeps ImageMagick from filling the account's memory: it holds up to 16 bytes per pixel and
     * the JPEG encoder adds 6 for a progressive 4:4:4 file, so large pictures stay on disk. Mapped
     * files count as address space, so that limit is low as well. The limits outlive the request in
     * a reused process and are therefore set for every job.
     */
    private function limit(int $pixels): void
    {
        $large = $pixels >= self::LARGE_PIXELS;
        $limits = [
            'RESOURCETYPE_MEMORY' => ($large ? 128 : 768) * 1024 * 1024,
            'RESOURCETYPE_MAP'    => ($large ? 128 : 1536) * 1024 * 1024,
            'RESOURCETYPE_THREAD' => 2,
        ];
        foreach ($limits as $name => $value) {
            if (!defined(\Imagick::class . '::' . $name)) {
                continue;
            }
            try {
                \Imagick::setResourceLimit(constant(\Imagick::class . '::' . $name), $value);
            } catch (\Throwable) {
                // The host's own policy stays in force.
            }
        }
    }

    /**
     * Points ImageMagick's temporary files (the disk pixel cache) at the given directory and
     * returns the previous value, so the caller can put it back. Null = leave as it is.
     */
    private function useTemporaryPath(?string $dir): ?string
    {
        if ($dir === null || !method_exists(\Imagick::class, 'setRegistry')) {
            return null;
        }
        $previous = null;
        try {
            $value = \Imagick::getRegistry('temporary-path');
            $previous = is_string($value) && $value !== '' ? $value : null;
        } catch (\Throwable) {
            // Not set before.
        }
        \Imagick::setRegistry('temporary-path', $dir);

        return $previous ?? sys_get_temp_dir();
    }

    /** @throws UnsupportedSource */
    private function read(string $path, Format $format): \Imagick
    {
        $image = new \Imagick();
        try {
            // The prefix fixes the decoder, so no file can pick one of ImageMagick's many others;
            // [0] reads the first frame only.
            $image->readImage(match ($format) {
                Format::Jpeg => 'jpeg',
                Format::Webp => 'webp',
                Format::Png  => 'png',
            } . ':' . $path . '[0]');
        } catch (\ImagickException $e) {
            if (Memory::isMemoryError($e->getMessage())) {
                throw new InsufficientMemory('imagick: ' . $e->getMessage(), 0, $e);
            }
            throw new UnsupportedSource('imagick cannot decode the source: ' . $e->getMessage(), 0, $e);
        }

        return $image;
    }

    /** load → orient → crop → 16 to 8 bit → sRGB, without metadata. */
    private function master(RenderPlan $plan): \Imagick
    {
        $image = $this->read($plan->job->source, $plan->source->format);

        $turn = $plan->turn();
        if ($turn !== 0) {
            $image->rotateImage(new \ImagickPixel('none'), $turn);    // clockwise
        }
        if ($plan->mirror()) {
            $image->flopImage();
        }
        $image->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
        $image->setImagePage(0, 0, 0, 0);

        if (!$plan->whole()) {
            $c = $plan->crop;
            $image->cropImage($c->w, $c->h, $c->x, $c->y);
            $image->setImagePage(0, 0, 0, 0);
        }

        $image->setImageDepth(8);

        $profile = $image->getImageProfiles('icc', true)['icc'] ?? null;
        if ($profile !== null) {
            $image->setImageRenderingIntent(\Imagick::RENDERINGINTENT_RELATIVE);
            $srgb = (string) file_get_contents(Imaging::srgbProfile());
            if ($image->profileImage('icc', $srgb) === false) {
                throw new EncodeFailed('imagick: the conversion to sRGB failed');
            }
        } elseif (!in_array($image->getImageColorspace(), [\Imagick::COLORSPACE_SRGB, \Imagick::COLORSPACE_GRAY], true)) {
            // CMYK without a profile: ImageMagick's own formula (it has no built-in CMYK profile).
            $image->transformImageColorspace(\Imagick::COLORSPACE_SRGB);
        }
        // Profiles, EXIF, XMP, comments: gone. The outputs are untagged sRGB.
        $image->stripImage();

        return $image;
    }

    private function renderOne(\Imagick $master, RenderPlan $plan, PlannedOutput $planned): Rendered
    {
        $output = $planned->output;
        $crop = $plan->crop;
        $image = clone $master;
        $alpha = (bool) $image->getImageAlphaChannel();
        $keepAlpha = $alpha && $output->format->keepsAlpha();

        if ($alpha && !$keepAlpha) {
            $image->setImageBackgroundColor(new \ImagickPixel('white'));
            $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
        }
        // ImageMagick weighs colours by opacity itself when it resizes.
        if ($planned->width !== $crop->w || $planned->height !== $crop->h) {
            $image->resizeImage($planned->width, $planned->height, \Imagick::FILTER_LANCZOS, 1);
        }

        $unsharp = $output->sharpen->unsharp();
        if ($unsharp !== null) {
            $image = $keepAlpha
                ? $this->sharpenBesideOpaque($image, $unsharp)
                : $this->sharpenAll($image, $unsharp);
        }

        $notes = $this->encode($image, $planned, $keepAlpha);
        $image->clear();
        if ($output->format === Format::Jpeg) {
            JpegClean::file($planned->path);
        }

        return new Rendered($output->name, $planned->path, $planned->width, $planned->height, $output->format, $notes);
    }

    /** @param array{sigma: float, amount: float} $unsharp */
    private function sharpenAll(\Imagick $image, array $unsharp): \Imagick
    {
        $image->unsharpMaskImage(0, $unsharp['sigma'], $unsharp['amount'], 0);

        return $image;
    }

    /**
     * Sharpens the colour channels only where every pixel within two is fully opaque; the
     * unsharpened pixel stays elsewhere, and the opacity stays as it is. The sharpened copy gets
     * the mask (eroded opacity, 5 × 5) as its opacity and is laid over the unsharpened one.
     *
     * @param array{sigma: float, amount: float} $unsharp
     */
    private function sharpenBesideOpaque(\Imagick $image, array $unsharp): \Imagick
    {
        $soft = clone $image;
        $image->unsharpMaskImage(0, $unsharp['sigma'], $unsharp['amount'], 0, \Imagick::CHANNEL_RED | \Imagick::CHANNEL_GREEN | \Imagick::CHANNEL_BLUE);

        $mask = clone $soft;
        $mask->separateImageChannel(\Imagick::CHANNEL_ALPHA);      // grey: opaque = white
        $mask->morphology(\Imagick::MORPHOLOGY_ERODE, 1, \ImagickKernel::fromBuiltIn(\Imagick::KERNEL_SQUARE, '2'));
        $mask->thresholdImage(\Imagick::getQuantum() - 1);         // white only where fully opaque

        $image->compositeImage($mask, \Imagick::COMPOSITE_COPYOPACITY, 0, 0);
        $soft->compositeImage($image, \Imagick::COMPOSITE_OVER, 0, 0);
        $mask->clear();
        $image->clear();

        return $soft;
    }

    /**
     * JPEG progressive 4:4:4, WebP effort 5 with sharp chroma (`use-sharp-yuv`), PNG level 6 with
     * every row filter, 8 bit. A progressive JPEG that runs out of memory is written baseline:
     * optimised Huffman tables need the whole picture in memory just like progressive does, so only
     * giving up both helps.
     *
     * @return list<string> notes
     */
    private function encode(\Imagick $image, PlannedOutput $planned, bool $keepAlpha): array
    {
        $output = $planned->output;
        $image->setImageDepth(8);
        $image->setImageFormat(match ($output->format) {
            Format::Jpeg => 'jpeg',
            Format::Webp => 'webp',
            Format::Png  => 'png',
        });

        $quality = (int) $output->quality;
        if ($output->format === Format::Jpeg) {
            $image->setSamplingFactors(['1x1', '1x1', '1x1']);
            $image->setOption('jpeg:optimize-coding', 'true');
            $image->setOption('jpeg:dct-method', 'islow');
            $image->setInterlaceScheme(\Imagick::INTERLACE_JPEG);
            $image->setImageInterlaceScheme(\Imagick::INTERLACE_JPEG);
        } elseif ($output->format === Format::Webp) {
            $image->setOption('webp:method', (string) self::WEBP_EFFORT);
            $image->setOption('webp:use-sharp-yuv', 'true');
        } else {
            $image->setInterlaceScheme(\Imagick::INTERLACE_NO);
            $image->setImageInterlaceScheme(\Imagick::INTERLACE_NO);
            $image->setOption('png:compression-level', (string) self::PNG_LEVEL);
            $image->setOption('png:compression-filter', '5');       // the best filter for every row
            $image->setOption('png:exclude-chunks', 'date,tIME,tEXt,zTXt,iTXt,eXIf,bKGD');
            $quality = self::PNG_LEVEL * 10 + 5;                    // ImageMagick reads level · 10 + filter
        }
        $image->setCompressionQuality($quality);
        $image->setImageCompressionQuality($quality);

        // png24 always writes 8-bit RGB, png32 the same with alpha; plain png may turn to a palette.
        $coder = match ($output->format) {
            Format::Jpeg => 'jpeg',
            Format::Webp => 'webp',
            Format::Png  => $keepAlpha ? 'png32' : 'png24',
        };
        @unlink($planned->path);
        try {
            $image->writeImage($coder . ':' . $planned->path);

            return [];
        } catch (\ImagickException $e) {
            if ($output->format !== Format::Jpeg || !Memory::isMemoryError($e->getMessage())) {
                throw $e;
            }
            $image->setInterlaceScheme(\Imagick::INTERLACE_NO);
            $image->setImageInterlaceScheme(\Imagick::INTERLACE_NO);
            $image->setOption('jpeg:optimize-coding', 'false');
            @unlink($planned->path);
            $image->writeImage($coder . ':' . $planned->path);

            return [Rendered::NOTE_JPEG_BASELINE];
        }
    }

    private function failure(\ImagickException $e): \Z77\Imaging\ImagingException
    {
        return Memory::isMemoryError($e->getMessage())
            ? new InsufficientMemory('imagick: ' . $e->getMessage(), 0, $e)
            : new EncodeFailed('imagick: ' . $e->getMessage(), 0, $e);
    }
}
