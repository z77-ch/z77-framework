<?php

namespace Z77\Module\Dms\Seo;

use Z77\Core\Libraries\Seo\PreviewImages as PreviewStore;
use Z77\Module\Dms\Entities\Document;
use Z77\Module\Dms\Images\DocumentKind;
use Z77\Module\Dms\Images\MediaSrcset;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Ui\MediaField;

/**
 * The DMS as the store of the preview pictures of the SEO metadata (META-PREVIEW-IMAGE-001), declared in
 * `dmsConfig['seoPreviewImages']` and asked by the kernel's {@see \Z77\Core\Libraries\Seo\PagePreview} and by
 * the metadata window. A stored id counts only for a picture of {@see PreviewFolder} that `/media` delivers to
 * anybody and that is computed as the folder's type: never an original, never an address that would answer 404.
 */
final class PreviewImages implements PreviewStore
{
    private DocumentService $documents;

    /** The folder's id; 0 while nobody has stored a picture. */
    private ?int $folder = null;

    public function __construct()
    {
        $this->documents = DocumentService::create();
    }

    public function image(int $documentId, string $language): ?array
    {
        $doc = $this->documents->get($documentId);
        if (!$doc instanceof Document || $doc->getKind() !== DocumentKind::Image->value || $doc->getFolderId() !== $this->folder() || !$this->documents->isPubliclyDelivered($doc)) {
            return null;
        }
        // Another type's or a take-over's sizes are not the preview format (both are marked in the Drive).
        if ($doc->getProfile() !== PreviewFolder::TYPE || $doc->getImage() === [] || $doc->isKept()) {
            return null;
        }
        $sizes = (new MediaSrcset($this->documents))->candidates($doc);
        if ($sizes === null || $sizes === []) {
            return null;
        }
        $largest = end($sizes);

        return ['url' => $largest['url'], 'width' => $largest['w'], 'height' => $largest['h'], 'alt' => (string) ($doc->getAltMap()[$language] ?? '')];
    }

    public function refusal(int $documentId): ?string
    {
        $why = MediaField::refusal($documentId, ['slot' => $this->folder(), 'accept' => 'image', 'public' => true]);
        if ($why === null && $this->image($documentId, '') === null) {
            $why = 'Nr. ' . $documentId . ' hat noch nicht die Grösse der Vorschaubilder. Bitte im Drive neu rechnen oder ein anderes wählen.';
        }

        return $why === null ? null : 'Vorschaubild ' . $why;
    }

    /** Looked up only: neither a page nor a save makes the folder. */
    private function folder(): int
    {
        return $this->folder ??= (int) PreviewFolder::create()->find()?->getId();
    }
}
