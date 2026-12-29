<?php

namespace Z77\Module\Dms\Videos;

/**
 * A video type (DMS-VIDEO-TYPE-001, video-type-bauplan §5): the sizes a display video of a folder
 * has, each delivered as one finished MP4 — the server converts nothing. Immutable value object
 * assembled from the project's `videoTypesConfig.inc.php` ({@see VideoTypeRegistry}). `fit` belongs
 * to the type: a page gets one `object-fit` for the whole video.
 */
final class VideoType
{
    /** A set is staged within the open chunked uploads one person may hold. */
    public const MAX_SIZES = 8;

    private const KEY_FIT = 'fit';

    /**
     * @param array<string, VideoSize> $sizes size name => size, in the order of the config; exactly
     *                                        one without `media` (the base)
     */
    public function __construct(
        public readonly string $name,
        public readonly array $sizes,
        public readonly ?string $fit = null,
    ) {
        // The characters Folder::setProfile() keeps — any other name would be dropped there in silence.
        if (preg_match('/^[a-z0-9_-]+$/iD', $name) !== 1) {
            throw new \InvalidArgumentException("VideoType '{$name}': a type name takes letters, digits, '_' and '-' only.");
        }
        if (!VideoSize::isFit($fit)) {
            throw new \InvalidArgumentException("VideoType '{$name}': 'fit' must be 'cover' or 'contain', got '{$fit}'.");
        }
        if (count($sizes) > self::MAX_SIZES) {
            throw new \InvalidArgumentException("VideoType '{$name}': " . count($sizes) . ' sizes, at most ' . self::MAX_SIZES . ' are possible.');
        }

        $bases = [];
        foreach ($sizes as $size) {
            if ($size->fit !== $fit) {
                throw new \InvalidArgumentException("VideoType '{$name}': size '{$size->name}' has another 'fit' than its type.");
            }
            if ($size->media === null) {
                $bases[] = $size->name;
            }
        }
        if (count($bases) !== 1) {
            throw new \InvalidArgumentException(
                "VideoType '{$name}': exactly one size must have no 'media' (the base for every other screen), found "
                . ($bases === [] ? 'none' : implode(', ', $bases)) . '.'
            );
        }
    }

    /**
     * Build a type from its config block, e.g.
     * `fromConfig('slider', ['fit' => 'cover', 'mobile' => ['w' => 720, 'h' => 1280, 'media' => '(max-width: 768px)'], 'desktop' => ['w' => 1920, 'h' => 800]])`.
     * Every key but `fit` is a size; null reads as «not set». Anything else throws.
     */
    public static function fromConfig(string $name, array $cfg): self
    {
        $fit = $cfg[self::KEY_FIT] ?? null;
        unset($cfg[self::KEY_FIT]);
        if (!VideoSize::isFit($fit)) {
            throw new \InvalidArgumentException("VideoType '{$name}': 'fit' must be 'cover' or 'contain', got " . var_export($fit, true) . '.');
        }

        $sizes = [];
        foreach ($cfg as $key => $sizeCfg) {
            if (!is_array($sizeCfg)) {
                throw new \InvalidArgumentException("VideoType '{$name}': unknown key '{$key}' — beside 'fit' every key is a size with a config array.");
            }
            try {
                $sizes[(string) $key] = VideoSize::fromConfig((string) $key, $sizeCfg, $fit);
            } catch (\InvalidArgumentException $e) {
                throw new \InvalidArgumentException("VideoType '{$name}': " . $e->getMessage(), 0, $e);
            }
        }

        return new self($name, $sizes, $fit);
    }

    /** The name as the Drive shows it: a type has no label of its own. */
    public function label(): string
    {
        return ucfirst($this->name);
    }

    /** What a folder of this type answers to everything it does not take; `$reason` = why this file. */
    public function refusal(string $reason = ''): string
    {
        return rtrim("Dieser Ordner nimmt nur Videos (MP4) vom Typ «{$this->label()}» auf. {$reason}");
    }

    /**
     * A proposal which file fills which size: from the largest file down, each takes the largest
     * free size it passes. A person may change it; it stores nothing.
     *
     * @param array<string, VideoInfo> $files key => what the probe read
     * @return array<string, string> size => key of its file; sizes without a file are absent
     */
    public function suggest(array $files): array
    {
        $sizes = $this->sizes;
        uasort($sizes, static fn (VideoSize $a, VideoSize $b): int => $b->width * $b->height <=> $a->width * $a->height);
        uasort($files, static fn (VideoInfo $a, VideoInfo $b): int => $b->width * $b->height <=> $a->width * $a->height);

        $taken = [];
        foreach ($files as $key => $info) {
            foreach ($sizes as $name => $size) {
                if (!isset($taken[$name]) && $size->judge($info) === null) {
                    $taken[$name] = (string) $key;
                    break;
                }
            }
        }

        return $taken;
    }

    /** Why a file fits no size of the type, one reason per size: «Desktop: 640 × 360, verlangt …». */
    public function reasons(VideoInfo $info): string
    {
        if (!$info->isAccepted()) {
            return $info->message();
        }
        $reasons = [];
        foreach ($this->sizes as $size) {
            $reason = $size->judge($info);
            if ($reason !== null) {
                $reasons[] = "{$size->label()}: {$reason}";
            }
        }

        return $reasons === [] ? '' : implode('; ', $reasons) . '.';
    }
}
