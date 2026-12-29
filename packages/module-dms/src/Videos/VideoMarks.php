<?php

namespace Z77\Module\Dms\Videos;

use Z77\Module\Dms\Entities\Document;

/**
 * The marks of a display video in the Drive (DMS-VIDEO-TYPE-001, video-type-bauplan §11), the twin of
 * {@see \Z77\Module\Dms\Images\ImageMarks}: derived on display, never stored.
 *
 *  - «Videotyp des Ordners geändert» — the document's `profile` is not the folder's video type: the video was
 *    moved into another folder or restored into one that changed meanwhile, or the config lost the type
 *    (a folder that holds videos does not change its type). The files stay as they are, the other
 *    marks would compare with the wrong type;
 *  - «Grösse Mobile fehlt» — sizes of the type without a file (a missing one falls back at delivery);
 *  - «Kleiner als Videotyp» — a stored file no longer passes the check of its size (the config grew);
 *  - «Standbild fehlt» — a stored file of a configured size without a poster.
 */
final class VideoMarks
{
    public const TYPE_CHANGED = 'type-changed';
    public const MISSING      = 'missing';
    public const SMALLER      = 'smaller';
    public const POSTER       = 'poster';

    /**
     * @param VideoType|null $effective the folder's video type now ({@see \Z77\Module\Dms\Services\SaveService::effectiveVideoType()})
     * @return array<string, string> mark => German label; empty for every document that is no display video
     */
    public static function of(Document $doc, ?VideoType $effective): array
    {
        $set = VideoSet::of($doc);
        if ($set === null || $doc->isDeleted()) {
            return [];
        }
        if ($effective === null || $doc->getProfile() !== $effective->name) {
            return [self::TYPE_CHANGED => 'Videotyp des Ordners geändert'];
        }

        $missing = [];
        $smaller = false;
        $bare    = false;
        foreach ($effective->sizes as $name => $size) {
            $file = $set->files[$name] ?? null;
            if ($file === null) {
                $missing[] = $size->label();
                continue;
            }
            $smaller = $smaller || $size->judgeDimensions($file['w'], $file['h']) !== null;
            $bare    = $bare || $file['poster'] === null;
        }

        return array_filter([
            self::MISSING => match (count($missing)) {
                0       => null,
                1       => "Grösse {$missing[0]} fehlt",
                default => 'Grössen ' . implode(', ', $missing) . ' fehlen',
            },
            self::SMALLER => $smaller ? 'Kleiner als Videotyp' : null,
            self::POSTER  => $bare ? 'Standbild fehlt' : null,
        ]);
    }
}
