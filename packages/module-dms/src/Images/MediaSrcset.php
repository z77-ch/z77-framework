<?php

namespace Z77\Module\Dms\Images;

use Z77\Module\Dms\Blob\BlobStorage;
use Z77\Module\Dms\Entities\Document;
use Z77\Module\Dms\Services\DocumentService;

/**
 * The srcset of a DMS image — ONE rule for the content blocks ({@see \Z77\Module\Dms\Content\Renderer\MediaBlockRenderer})
 * and the {@see \mediaSrcset()} template helper, so a project template and a content block show
 * the same picture at the same widths (image-tool-bauplan §11, DMS-IMAGE-OUT-001 stage 4).
 *
 * Two kinds of document:
 *
 * - **Image-type document** (its profile names a `format`, {@see ImageProfile::isImageType()}):
 *   the candidates are exactly the type's sizes. They all have the type's aspect — the aspect of
 *   the slot — so a crop is the picture here, not «another picture». The Drive previews
 *   (`admin` `s`/`m`) are left out. When a configured size has no row («Fassungen fehlen») the
 *   answer is null: the original is never handed out instead (a 30 MB camera file in a tile is
 *   worse than a missing tile).
 * - **Legacy document** (everything else): unchanged — every variant with the original's
 *   proportions (the `s/m/l/xl` ladder and a project profile's width-only sizes; a `cover` crop
 *   never); when those stop below a content image while the original is larger (original
 *   preserved: only the thumbnail exists), the original joins.
 *
 * No gate here: the caller decides what is publicly delivered ({@see DocumentService::isPubliclyDelivered()}),
 * except {@see forPath()}, which is the helper's whole answer and gates itself.
 */
final class MediaSrcset
{
    /** The proportional size ladder of every image (ImageProfileRegistry `admin`). */
    private const LADDER = ['s', 'm', 'l', 'xl'];

    /** Below this width the variants are no content image: the original joins the srcset (legacy only). */
    private const CONTENT_WIDTH = 1024;

    /**
     * Source formats an image type computes (image-tool-bauplan §8 «eligible»). Interim — see
     * {@see imageTypeOf()}.
     */
    private const ELIGIBLE_EXT = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * @param ImageProfileRegistry|null $profiles null = read from the project config on the first
     *        document that names a profile (a legacy document without one never reads it)
     */
    public function __construct(
        private DocumentService $docs,
        private ?ImageProfileRegistry $profiles = null,
    ) {}

    /**
     * The srcset candidates, ascending by width, one per width.
     *
     * @return list<array{url: string, w: int, h: int}>|null
     *         null = an image-type document without all of its sizes (render nothing);
     *         [] = a legacy image without measured sizes (an SVG): the caller shows the original alone
     */
    public function candidates(Document $doc): ?array
    {
        $type = $this->imageTypeOf($doc);

        return $type !== null ? $this->typeCandidates($doc, $type) : $this->legacyCandidates($doc);
    }

    /**
     * The template bundle behind {@see \mediaSrcset()}: the document at the structural slug path
     * (`'front/kacheln/see.jpg'`, the path names the original), only when it is an image that
     * `/media` hands to anybody. `src` = the largest candidate (a browser without srcset gets
     * the sharpest one), `width`/`height` of it; `srcset` the `<url> <w>w` list; `alt` /
     * `caption` in the current request language ({@see DocumentService::imageForPath()}).
     * A legacy image without measured sizes (an SVG): `src` = the original, `srcset` = ''.
     * Values are raw — the template `e()`-escapes every one.
     *
     * @return array{src: string, srcset: string, width: ?int, height: ?int, alt: string, caption: string}|null
     */
    public function forPath(string $path): ?array
    {
        $segments = array_values(array_filter(explode('/', $path), static fn($s) => $s !== ''));
        $hit      = $this->docs->resolve($segments);
        if ($hit === null || $hit['variant'] !== BlobStorage::ORIGINAL) {
            return null;
        }
        $doc = $hit['document'];
        if ($doc->getKind() !== DocumentKind::Image->value || !$this->docs->isPubliclyDelivered($doc)) {
            return null;
        }
        $candidates = $this->candidates($doc);
        if ($candidates === null) {
            return null;
        }

        if ($candidates === []) {
            $url = $this->docs->publicUrl($doc);
            if ($url === null) {
                return null;
            }
            $src = ['url' => $url, 'w' => $doc->getWidth(), 'h' => $doc->getHeight()];
        } else {
            $src = end($candidates);
        }
        $texts = $this->docs->imageForPath($path);

        return [
            'src'     => $src['url'],
            'srcset'  => implode(', ', array_map(static fn(array $c): string => $c['url'] . ' ' . $c['w'] . 'w', $candidates)),
            'width'   => $src['w'],
            'height'  => $src['h'],
            'alt'     => $texts['alt'] ?? '',
            'caption' => $texts['caption'] ?? '',
        ];
    }

    /**
     * The image type the document's variants are computed for, or null for a legacy document.
     *
     * MERGE POINT with image-tool stage 3 (`Document.image`, the adapter's eligibility): until
     * stage 3 is merged this reads the document's stored profile name in its partition and
     * guesses the eligibility (§8: still JPEG / PNG / WebP, not «Original ausliefern»). An
     * animated WebP is not told apart here. At the merge, replace the guess by stage 3's own
     * eligibility predicate — NOT by «`image` record present»: a document whose computation
     * failed has no record and must still answer null, not its original (§11).
     */
    private function imageTypeOf(Document $doc): ?ImageProfile
    {
        $name     = $doc->getProfile();
        $folderId = $doc->getFolderId();
        if ($name === null || $folderId === null || $name === ImageProfileRegistry::ADMIN) {
            return null;
        }
        if ($doc->showOriginal() || !in_array(strtolower($doc->getExt()), self::ELIGIBLE_EXT, true)) {
            return null;
        }
        $ident = $this->docs->partitionIdentOf($folderId);
        if ($ident === null) {
            return null;
        }
        $this->profiles ??= ImageProfileRegistry::fromConfig();
        $type = $this->profiles->get($ident, $name);

        return $type !== null && $type->isImageType() ? $type : null;
    }

    /**
     * Every size of the type, or null when one is missing. Two sizes capped to the same width
     * (a source smaller than the type's largest size is never enlarged) give one candidate.
     *
     * @return list<array{url: string, w: int, h: int}>|null
     */
    private function typeCandidates(Document $doc, ImageProfile $type): ?array
    {
        $variants = $doc->getVariants();
        $byWidth  = [];
        foreach ($type->variantNames() as $name) {
            $meta = $variants[$name] ?? null;
            $w    = is_array($meta) ? (int) ($meta['w'] ?? 0) : 0;
            $h    = is_array($meta) ? (int) ($meta['h'] ?? 0) : 0;
            if ($w <= 0 || $h <= 0) {
                return null;
            }
            $url = $this->docs->publicUrl($doc, (string) $name);
            if ($url === null) {
                return null;
            }
            $byWidth[$w] ??= ['url' => $url, 'w' => $w, 'h' => $h];
        }
        if ($byWidth === []) {
            return null; // never [] for a type: the caller would read it as «show the original»
        }

        ksort($byWidth);
        return array_values($byWidth);
    }

    /**
     * Every variant with the original's proportions — a `cover` crop of a legacy profile would
     * show another picture at another width; the original joins when the variants stop short of
     * a content image.
     *
     * @return list<array{url: string, w: int, h: int}>
     */
    private function legacyCandidates(Document $doc): array
    {
        $width   = (int) $doc->getWidth();
        $height  = (int) $doc->getHeight();
        $byWidth = [];

        foreach ($doc->getVariants() as $name => $meta) {
            $w = is_array($meta) ? (int) ($meta['w'] ?? 0) : 0;
            $h = is_array($meta) ? (int) ($meta['h'] ?? 0) : 0;
            if ($w <= 0 || $h <= 0 || isset($byWidth[$w])) {
                continue;
            }
            $sameShape = $width > 0 && $height > 0
                ? abs($w / $h - $width / $height) <= 0.02 * ($width / $height)
                : in_array((string) $name, self::LADDER, true);
            if (!$sameShape) {
                continue;
            }
            $url = $this->docs->publicUrl($doc, (string) $name);
            if ($url !== null) {
                $byWidth[$w] = ['url' => $url, 'w' => $w, 'h' => $h];
            }
        }

        $largest = $byWidth === [] ? 0 : max(array_keys($byWidth));
        if ($byWidth !== [] && $largest < self::CONTENT_WIDTH && $width > $largest && $height > 0) {
            $url = $this->docs->publicUrl($doc);
            if ($url !== null) {
                $byWidth[$width] = ['url' => $url, 'w' => $width, 'h' => $height];
            }
        }

        ksort($byWidth);
        return array_values($byWidth);
    }
}
