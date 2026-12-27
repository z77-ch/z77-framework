<?php

declare(strict_types=1);

namespace Z77\Imaging\Engine;

use Z77\Imaging\EncodeFailed;
use Z77\Imaging\Format;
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
 * The fallback engine: PHP's GD. It converts no colour profile (the result says so when the
 * source carries a non-sRGB one), resamples with its own filter (not Lanczos 3), writes JPEG with
 * 4:2:0 chroma (not selectable) and needs every bitmap inside PHP's memory_limit — estimated
 * before decoding, as module-dms' GdImageProcessor does.
 */
final class GdEngine implements Engine
{
    /** Bytes per pixel of a GD truecolor bitmap including overhead (module-dms GdImageProcessor). */
    private const BYTES_PER_PIXEL = 5;

    /** Share of the free memory a job may plan with. */
    private const MARGIN = 0.8;

    private const PNG_LEVEL = 6;

    public function name(): string
    {
        return 'gd';
    }

    public function available(): bool
    {
        return extension_loaded('gd') && function_exists('imagecreatetruecolor');
    }

    public function version(): string
    {
        return $this->available() && defined('GD_VERSION') ? (string) GD_VERSION : '';
    }

    public function convertsColours(): bool
    {
        return false;
    }

    public function reads(Format $format): bool
    {
        $info = $this->available() ? gd_info() : [];

        return match ($format) {
            Format::Jpeg => function_exists('imagecreatefromjpeg') && !empty($info['JPEG Support']),
            Format::Png  => function_exists('imagecreatefrompng') && !empty($info['PNG Support']),
            Format::Webp => function_exists('imagecreatefromwebp') && !empty($info['WebP Support']),
        };
    }

    public function writes(Format $format): bool
    {
        $info = $this->available() ? gd_info() : [];

        return match ($format) {
            Format::Jpeg => function_exists('imagejpeg') && !empty($info['JPEG Support']),
            Format::Png  => function_exists('imagepng') && !empty($info['PNG Support']),
            Format::Webp => function_exists('imagewebp') && !empty($info['WebP Support']),
        };
    }

    public function render(RenderPlan $plan): Result
    {
        $this->assertFits($plan);
        $image = $this->decode($plan->job->source, $plan->source);
        $image = $this->orient($image, $plan->job->orientation);

        $rendered = [];
        foreach ($plan->outputs as $planned) {
            $rendered[$planned->output->name] = $this->renderOne($image, $plan, $planned);
        }
        unset($image);

        return new Result($this->name(), $this->version(), !$plan->source->needsColourConversion(), $rendered);
    }

    public function hasTransparentPixel(string $path, SourceInfo $info): bool
    {
        if (!$this->fitsBitmaps($info->width * $info->height)) {
            throw new InsufficientMemory(sprintf(
                'GD: %dx%d does not fit the free memory to look for transparent pixels', $info->width, $info->height,
            ));
        }
        $image = $this->decode($path, $info);
        $width = imagesx($image);
        $height = imagesy($image);
        // Alpha in GD runs from 0 (opaque) to 127 (transparent); 254 of 255 is 0 here, so any alpha
        // bit set means a pixel below 254. The colour word is above 0xFFFFFF exactly then.
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (imagecolorat($image, $x, $y) > 0xFFFFFF) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Refuses before decoding when the bitmaps would not fit: the decoded source (twice while a
     * quarter turn runs), plus for the largest output its canvas, the copy the convolution makes,
     * the unsharpened copy kept beside transparent pixels and the buffer GD fills with a PNG.
     *
     * @throws InsufficientMemory
     */
    private function assertFits(RenderPlan $plan): void
    {
        $source = $plan->source->width * $plan->source->height;
        $quarter = in_array($plan->turn(), [90, 270], true);
        $largest = 0;
        foreach ($plan->outputs as $planned) {
            $copies = 1
                + ($planned->output->sharpen->gdCentre() !== null ? 1 : 0)
                + ($this->keepsAlpha($plan, $planned) && $planned->output->sharpen->gdCentre() !== null ? 1 : 0)
                + ($planned->output->format === Format::Png ? 1 : 0);
            $largest = max($largest, $copies * $planned->width * $planned->height);
        }
        $pixels = max($quarter ? 2 * $source : $source, $source + $largest);
        if (!$this->fitsBitmaps($pixels)) {
            throw new InsufficientMemory(sprintf(
                'GD: about %d MB of bitmaps for %dx%d do not fit the free memory under memory_limit %s',
                (int) ceil($pixels * self::BYTES_PER_PIXEL / 1e6),
                $plan->source->width,
                $plan->source->height,
                (string) ini_get('memory_limit'),
            ));
        }
    }

    private function fitsBitmaps(int $pixels): bool
    {
        $available = Memory::available();

        return $available === null || $pixels * self::BYTES_PER_PIXEL <= (int) ($available * self::MARGIN);
    }

    /** @throws UnsupportedSource */
    private function decode(string $path, SourceInfo $info): \GdImage
    {
        if (!$this->reads($info->format)) {
            throw new UnsupportedSource("GD on this machine cannot read {$info->format->value}");
        }
        $image = match ($info->format) {
            Format::Jpeg => @imagecreatefromjpeg($path),
            Format::Png  => @imagecreatefrompng($path),
            Format::Webp => @imagecreatefromwebp($path),
        };
        if (!$image instanceof \GdImage) {
            throw new UnsupportedSource('GD cannot decode the source: ' . (error_get_last()['message'] ?? 'unknown error'));
        }
        imagepalettetotruecolor($image);

        return $image;
    }

    /**
     * Stored to display orientation (EXIF 2.3, tag 0x0112), as module-dms' GdImageProcessor does it.
     * `imagerotate()` turns counter-clockwise; mirrors and the half turn work in place.
     *
     * @throws EncodeFailed when GD fails to turn
     */
    private function orient(\GdImage $image, int $orientation): \GdImage
    {
        switch ($orientation) {
            case 2: imageflip($image, IMG_FLIP_HORIZONTAL); return $image;
            case 3: imageflip($image, IMG_FLIP_BOTH);       return $image;
            case 4: imageflip($image, IMG_FLIP_VERTICAL);   return $image;
            case 5: imageflip($image, IMG_FLIP_HORIZONTAL); $angle = 90;  break; // transpose
            case 6:                                          $angle = 270; break; // a quarter clockwise
            case 7: imageflip($image, IMG_FLIP_HORIZONTAL); $angle = 270; break; // transverse
            case 8:                                          $angle = 90;  break; // a quarter counter-clockwise
            default: return $image;
        }
        // The transparent background keeps an alpha channel intact where the turn needs a fill.
        $turned = imagerotate($image, $angle, imagecolorallocatealpha($image, 0, 0, 0, 127));
        if ($turned === false) {
            throw new EncodeFailed('GD failed to turn the picture');
        }
        imagealphablending($turned, false);
        imagesavealpha($turned, true);

        return $turned;
    }

    private function keepsAlpha(RenderPlan $plan, PlannedOutput $planned): bool
    {
        return $plan->source->alpha && $planned->output->format->keepsAlpha();
    }

    /** @throws EncodeFailed */
    private function renderOne(\GdImage $image, RenderPlan $plan, PlannedOutput $planned): Rendered
    {
        $output = $planned->output;
        $alpha = $this->keepsAlpha($plan, $planned);
        $crop = $plan->crop;

        $canvas = imagecreatetruecolor($planned->width, $planned->height);
        if ($canvas === false) {
            throw new EncodeFailed("GD could not create the canvas for {$output->name}");
        }
        if ($alpha) {
            imagealphablending($canvas, false);          // copy the opacity instead of painting over
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        } else {
            imagefill($canvas, 0, 0, 0xFFFFFF);          // transparent parts become white
            imagealphablending($canvas, true);
        }
        // GD weighs colours by their opacity when it resamples; 1:1 is a plain copy.
        if ($planned->width === $crop->w && $planned->height === $crop->h) {
            imagecopy($canvas, $image, 0, 0, $crop->x, $crop->y, $crop->w, $crop->h);
        } else {
            imagecopyresampled($canvas, $image, 0, 0, $crop->x, $crop->y, $planned->width, $planned->height, $crop->w, $crop->h);
        }

        $centre = $output->sharpen->gdCentre();
        if ($centre !== null) {
            $soft = null;
            if ($alpha) {
                $soft = imagecreatetruecolor($planned->width, $planned->height);
                imagealphablending($soft, false);
                imagesavealpha($soft, true);
                imagecopy($soft, $canvas, 0, 0, 0, 0, $planned->width, $planned->height);
            }
            imagealphablending($canvas, false);
            imageconvolution($canvas, [[-1, -1, -1], [-1, $centre, -1], [-1, -1, -1]], $centre - 8, 0);
            if ($soft !== null) {
                $this->restoreEdges($canvas, $soft);
            }
            unset($soft);
        }

        $path = $planned->path;
        if ($output->format === Format::Jpeg) {
            imageinterlace($canvas, true);               // progressive
        }
        $written = match ($output->format) {
            Format::Jpeg => @imagejpeg($canvas, $path, (int) $output->quality),
            Format::Webp => @imagewebp($canvas, $path, (int) $output->quality),
            Format::Png  => @imagepng($canvas, $path, self::PNG_LEVEL),
        };
        unset($canvas);
        if ($written !== true || !is_file($path)) {
            throw new EncodeFailed("GD could not write {$output->name}.{$output->format->value}: " . (error_get_last()['message'] ?? 'unknown error'));
        }
        if ($output->format === Format::Jpeg) {
            JpegClean::file($path);
        }

        return new Rendered($output->name, $path, $planned->width, $planned->height, $output->format);
    }

    /**
     * Puts the unsharpened pixel back wherever the pixel or one of its eight neighbours is not
     * opaque: what lies under a transparent pixel is arbitrary and would show as a rim. Each
     * column of three is looked at once per row. (Lab `gd_restore_edges()`.)
     */
    private function restoreEdges(\GdImage $image, \GdImage $soft): void
    {
        $width = imagesx($soft);
        $height = imagesy($soft);
        for ($y = 0; $y < $height; $y++) {
            $rows = range(max(0, $y - 1), min($height - 1, $y + 1));
            $column = static function (int $x) use ($rows, $width, $soft): bool {
                if ($x >= $width) {
                    return true;
                }
                foreach ($rows as $row) {
                    if (imagecolorat($soft, $x, $row) > 0xFFFFFF) {
                        return false;
                    }
                }

                return true;
            };
            $before = true;
            $here = $column(0);
            for ($x = 0; $x < $width; $x++) {
                $after = $column($x + 1);
                if (!$before || !$here || !$after) {
                    imagesetpixel($image, $x, $y, imagecolorat($soft, $x, $y));
                }
                $before = $here;
                $here = $after;
            }
        }
    }
}
