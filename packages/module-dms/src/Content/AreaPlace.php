<?php

namespace Z77\Module\Dms\Content;

use Z77\Module\Dms\Entities\Folder;

/**
 * Where a fixed folder stands, or will stand once its first file comes ({@see \Z77\Module\Dms\Places\FixedPlaces::look()}):
 * a content area's, or the one of the preview pictures.
 * Looking makes nothing: a GET shows the picker of an area whose folder does not exist yet from this.
 * True for the moment it was read; whoever stores something asks `open()`.
 */
final class AreaPlace
{
    /**
     * @param Folder|null  $folder       the folder; null = nobody has stored anything there yet
     * @param Folder|null  $nearest      the deepest folder on the way that exists, its own included;
     *                                   null = not even the partition does
     * @param string       $partition    the partition's ident, as `folderTypesConfig` names it
     * @param list<string> $path         slugs below the partition, the folder itself last
     * @param list<string> $missing      names of what does not exist yet, from the top down
     * @param string       $deliveryMode what the folder delivers, or will by inheritance
     * @param bool         $mayRead      the person may read there, or could once it is made
     * @param bool         $mayMake      the person may make the missing folders: `write` in the partition
     */
    public function __construct(
        public readonly ?Folder $folder,
        public readonly ?Folder $nearest,
        public readonly string $partition,
        public readonly array $path,
        public readonly array $missing,
        public readonly string $deliveryMode,
        public readonly bool $mayRead,
        public readonly bool $mayMake,
    ) {
    }
}
