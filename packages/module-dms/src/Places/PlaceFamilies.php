<?php

namespace Z77\Module\Dms\Places;

use Z77\Module\Dms\Content\ContentAreas;
use Z77\Module\Dms\Entities\Folder;
use Z77\Module\Dms\Seo\PreviewFolder;

/**
 * The families of fixed folders, a closed map in code: what a request may say in `place`
 * ({@see \Z77\Module\Dms\Ui\MediaSlotTrait::pickAreaAction()}) and whom a rename or move asks. Not config:
 * a parameter that could name a path could write into any (owner 2026-12-30).
 */
final class PlaceFamilies
{
    /** The folder of a content area; what a request without `place` means. */
    public const CONTENT = 'content';

    /** The one folder of the preview pictures of the SEO metadata. */
    public const SEO_PREVIEW = 'seo-preview';

    /** @var array<string, class-string<FixedPlaces>> */
    private const FAMILIES = [
        self::CONTENT     => ContentAreas::class,
        self::SEO_PREVIEW => PreviewFolder::class,
    ];

    /** The family of that name, or null: there is none. */
    public static function of(string $family): ?FixedPlaces
    {
        $class = self::FAMILIES[$family] ?? null;

        return $class === null ? null : $class::create();
    }

    /** Why a folder keeps its name and its place: the first family that claims it; null = none does. */
    public static function claims(Folder $folder): ?string
    {
        foreach (self::FAMILIES as $class) {
            if (($why = $class::create()->claims($folder)) !== null) {
                return $why;
            }
        }

        return null;
    }
}
