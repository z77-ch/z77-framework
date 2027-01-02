<?php

namespace Z77\Module\Dms\Places;

use Z77\Module\Dms\Content\AreaPlace;
use Z77\Module\Dms\Content\AreaRefused;
use Z77\Module\Dms\Entities\Folder;

/**
 * Folders that stand at a place a RULE in code fixes: the folder of a content area
 * ({@see \Z77\Module\Dms\Content\ContentAreas}), the one folder of all preview pictures
 * ({@see \Z77\Module\Dms\Seo\PreviewFolder}). A request names the family ({@see PlaceFamilies}) and, where
 * the rule takes one, a name that the family checks; never a folder and never a path. The picker, the
 * save and the rename guard ask the same family.
 *
 * `$name` and `$part` mean what the family says they mean; what it does not know is {@see AreaRefused}.
 */
interface FixedPlaces
{
    public static function create(): self;

    /**
     * Where the folder stands or will stand, and what the person may do there. Makes nothing: what a GET asks.
     *
     * @throws AreaRefused
     */
    public function look(string $name, ?string $part = null): AreaPlace;

    /**
     * The folder for the person who puts something into it, made when it is missing and he may. Null = there
     * is none and he may make none. MUST NOT be called on a GET.
     *
     * @throws AreaRefused
     */
    public function open(string $name, ?string $part = null): ?Folder;

    /**
     * Find-only: null while nobody has stored anything there. What a save and a render ask.
     *
     * @throws AreaRefused
     */
    public function find(string $name, ?string $part = null): ?Folder;

    /** Why a folder keeps its name and its place: the German line of the rename or move dialog; null = not one of these. */
    public function claims(Folder $folder): ?string;
}
