<?php
namespace Z77\Module\Backend\App\Config;

/**
 * Presentation-only map: view area (level-0 navigation entry) → icon sprite id, for the rows of
 * the topbar's view switcher. The sibling of {@see ModuleIcons}, in a class of its own because a
 * project may override that file whole. An area without an entry gets the neutral grid icon.
 */
class ViewAreaIcons
{
    private const MAP = [
        'frontend' => 'icon-globe',
        'backend'  => 'icon-monitor',
        'member'   => 'icon-users',
    ];

    private const FALLBACK = 'icon-grid';

    public static function forArea(string $key): string
    {
        return self::MAP[mb_strtolower(trim($key))] ?? self::FALLBACK;
    }
}
