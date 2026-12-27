<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * What to compute: one source, the orientation the CALLER read, an optional crop, the outputs,
 * and where to write them. Everything a job needs is in it — the package knows no config.
 *
 * - `orientation` is the EXIF value 1..8. The package never reads the source's EXIF itself; it
 *   applies exactly this value (1 = as stored).
 * - `crop` is in display orientation; null = the whole picture.
 * - `workDir` must exist and be writable: outputs are written there as `<name>.<ext>`, and the
 *   engines put their temporary files there (vips intermediate files, Imagick's pixel cache).
 * - `engine` names one engine (`vips`, `imagick`, `gd`); null = the best this machine has
 *   ({@see Engines::best()}).
 */
final class Job
{
    /** @var list<Output> */
    public readonly array $outputs;

    /**
     * @param list<Output> $outputs
     * @throws InvalidJob
     */
    public function __construct(
        public readonly string $source,
        public readonly int $orientation,
        public readonly ?Rect $crop,
        array $outputs,
        public readonly string $workDir,
        public readonly ?string $engine = null,
    ) {
        if ($orientation < 1 || $orientation > 8) {
            throw new InvalidJob("orientation must be 1..8, got {$orientation}");
        }
        if ($outputs === []) {
            throw new InvalidJob('a job needs at least one output');
        }
        $names = [];
        foreach ($outputs as $output) {
            if (!$output instanceof Output) {
                throw new InvalidJob('outputs must be Output objects');
            }
            if (isset($names[strtolower($output->name)])) {
                // Case-insensitive: two names that differ only in case are one file on Windows.
                throw new InvalidJob("output name '{$output->name}' is used twice");
            }
            $names[strtolower($output->name)] = true;
        }
        if ($engine !== null && !in_array($engine, Engines::ORDER, true)) {
            throw new InvalidJob("unknown engine '{$engine}', expected one of " . implode(', ', Engines::ORDER));
        }
        $this->outputs = array_values($outputs);
    }
}
