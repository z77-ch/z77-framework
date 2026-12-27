<?php

declare(strict_types=1);

namespace Z77\Imaging\Internal;

use Z77\Imaging\Format;
use Z77\Imaging\Imaging;
use Z77\Imaging\InvalidJob;
use Z77\Imaging\Job;
use Z77\Imaging\Rect;
use Z77\Imaging\SourceInfo;

/**
 * A job checked against its source: display size, the resolved crop, the final size and path of
 * every output. What an engine gets — it computes, it decides nothing.
 *
 * @internal
 */
final class RenderPlan
{
    /** EXIF orientation as [turn clockwise in degrees, then mirror left to right]. */
    private const STEPS = [
        1 => [0, false], 2 => [0, true], 3 => [180, false], 4 => [180, true],
        5 => [90, true], 6 => [90, false], 7 => [270, true], 8 => [270, false],
    ];

    /** @param list<PlannedOutput> $outputs */
    private function __construct(
        public readonly Job $job,
        public readonly SourceInfo $source,
        public readonly int $displayWidth,
        public readonly int $displayHeight,
        public readonly Rect $crop,
        public readonly array $outputs,
    ) {
    }

    /** @throws InvalidJob */
    public static function build(Job $job, SourceInfo $source): self
    {
        $sideways = $job->orientation >= 5;
        $width = $sideways ? $source->height : $source->width;
        $height = $sideways ? $source->width : $source->height;

        $crop = $job->crop ?? new Rect(0, 0, $width, $height);
        if ($crop->x + $crop->w > $width || $crop->y + $crop->h > $height) {
            throw new InvalidJob(sprintf(
                'crop %d,%d %dx%d lies outside the picture of %dx%d (display orientation)',
                $crop->x, $crop->y, $crop->w, $crop->h, $width, $height,
            ));
        }

        $workDir = rtrim(str_replace('\\', '/', $job->workDir), '/');
        $outputs = [];
        foreach ($job->outputs as $output) {
            [$w, $h] = self::size($output->name, $output->width, $output->height, $crop);
            if ($output->format === Format::Webp && max($w, $h) > Imaging::WEBP_MAX_SIDE) {
                throw new InvalidJob(sprintf(
                    'output %s: WebP stores at most %d px per side, the output would be %dx%d',
                    $output->name, Imaging::WEBP_MAX_SIDE, $w, $h,
                ));
            }
            $outputs[] = new PlannedOutput($output, $w, $h, $workDir . '/' . $output->name . '.' . $output->format->value);
        }

        return new self($job, $source, $width, $height, $crop, $outputs);
    }

    /** Clockwise turn in degrees (0, 90, 180, 270) the job's orientation asks for. */
    public function turn(): int
    {
        return self::STEPS[$this->job->orientation][0];
    }

    /** Whether the picture is mirrored left to right AFTER the turn. */
    public function mirror(): bool
    {
        return self::STEPS[$this->job->orientation][1];
    }

    /** Whether the crop is the whole picture. */
    public function whole(): bool
    {
        return $this->crop->x === 0 && $this->crop->y === 0
            && $this->crop->w === $this->displayWidth && $this->crop->h === $this->displayHeight;
    }

    /**
     * Final size of one output: width only = the crop's aspect; width and height must show the
     * crop's aspect (rounding may cost 1 px on either side); never larger than the crop.
     *
     * @return array{0: int, 1: int}
     * @throws InvalidJob
     */
    private static function size(string $name, int $width, ?int $height, Rect $crop): array
    {
        if ($height === null) {
            return $width >= $crop->w
                ? [$crop->w, $crop->h]
                : [$width, max(1, (int) round($crop->h * $width / $crop->w))];
        }
        $sameShape = abs($crop->h * $width / $crop->w - $height) <= 1
            || abs($crop->w * $height / $crop->h - $width) <= 1;
        if (!$sameShape) {
            throw new InvalidJob(sprintf(
                'output %s: %dx%d does not have the aspect of the crop %dx%d (more than 1 px off)',
                $name, $width, $height, $crop->w, $crop->h,
            ));
        }

        return $width >= $crop->w || $height >= $crop->h ? [$crop->w, $crop->h] : [$width, $height];
    }
}
