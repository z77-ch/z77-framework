<?php

namespace Z77\Module\Dms\Types;

use Z77\Module\Dms\Images\ImageProfile;
use Z77\Module\Dms\Videos\VideoInfo;
use Z77\Module\Dms\Videos\VideoType;

/**
 * The image and video types a folder allows (DMS-FOLDER-KEY-001, folder-key-bauplan §2, §3.1): one
 * entry of the project's `folderTypesConfig.inc.php`, its names resolved to their definitions.
 * Immutable; {@see FolderTypeRegistry::listFor()} hands it out. What is not in the list is refused.
 *
 * The type of a file is chosen by its content: the caller knows the file's kind and asks
 * {@see imageTypeFor()} for a still picture, {@see videoTypeFor()} for the MP4 files of a run. Null
 * means that the list takes no such file.
 */
final class FolderTypeList
{
    /** Two aspects count as equally near below this difference (of logarithms): 0.6875 and 1/0.6875 from a square. */
    private const ASPECT_EPSILON = 1e-9;

    /** @var array<string, ImageProfile> name => image type, in the order of the config */
    public readonly array $imageTypes;

    /** @var array<string, VideoType> name => video type, in the order of the config */
    public readonly array $videoTypes;

    /**
     * @param string                       $path  the path of the config entry the list comes from, placeholders as written
     * @param list<ImageProfile|VideoType> $types in the order of the config
     */
    public function __construct(public readonly string $path, array $types)
    {
        $images = [];
        $videos = [];
        foreach ($types as $type) {
            if ($type instanceof VideoType) {
                $videos[$type->name] = $type;
            } else {
                $images[$type->name] = $type;
            }
        }
        $this->imageTypes = $images;
        $this->videoTypes = $videos;
    }

    /** Whether the folder allows the type, image or video. */
    public function has(string $name): bool
    {
        return isset($this->imageTypes[$name]) || isset($this->videoTypes[$name]);
    }

    /**
     * The image type for a picture by its shape, `$width` / `$height` in display orientation: a type
     * of the same orientation (upright, landscape, square) with the nearest aspect; else a type
     * without a fixed aspect; else the nearest aspect of all. The earlier name wins a tie.
     */
    public function imageTypeFor(int $width, int $height): ?ImageProfile
    {
        if ($width < 1 || $height < 1) {
            throw new \InvalidArgumentException("FolderTypeList: a picture needs positive dimensions, got {$width} × {$height}.");
        }

        $best     = null;
        $bestRank = [];
        foreach ($this->imageTypes as $type) {
            $aspect = $type->aspect();
            // Compared as a ratio: twice as wide is as far away as half as wide.
            $distance = $aspect === null ? 0.0 : abs(log($width / $height / $aspect));
            $group    = match (true) {
                $aspect === null                           => 1,
                ($aspect <=> 1.0) === ($width <=> $height) => 0,
                default                                    => 2,
            };
            if ($best === null
                || $group < $bestRank[0]
                || ($group === $bestRank[0] && $distance < $bestRank[1] - self::ASPECT_EPSILON)) {
                $best     = $type;
                $bestRank = [$group, $distance];
            }
        }

        return $best;
    }

    /**
     * The video type for the files of one run: the one whose sizes take the most of them
     * ({@see VideoType::suggest()}), the earlier name on a tie; null = no file passes a size of any type.
     *
     * @param array<string, VideoInfo> $files key => what the probe read
     */
    public function videoTypeFor(array $files): ?VideoType
    {
        $best  = null;
        $taken = 0;
        foreach ($this->videoTypes as $type) {
            $count = count($type->suggest($files));
            if ($count > $taken) {
                $best  = $type;
                $taken = $count;
            }
        }

        return $best;
    }
}
