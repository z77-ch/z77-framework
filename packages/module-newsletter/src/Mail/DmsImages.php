<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Module\Dms\Entities\Document;
use Z77\Module\Dms\Images\GdImageProcessor;
use Z77\Module\Dms\Images\ProcessedVariant;
use Z77\Module\Dms\Images\VariantSpec;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\ModuleDrive;
use Z77\Module\Dms\Services\SaveRequest;
use Z77\Module\Newsletter\Block\MailImage;

/**
 * The content photos of a newsletter (ADR-062 decision 11, owner option C) — the ONE class of
 * module-newsletter that names module-dms (the `LogoDrive` pattern of module-mandator).
 *
 * A picked DMS document becomes a REMOTE image of the installation's canonical host: a DERIVED
 * file in the module's own public partition {@see KEY} («Newsletter»), one folder per newsletter
 * («Newsletter <id>»), at most {@see MAX_WIDTH} px wide, re-encoded (the GD pass writes a new file,
 * so the original's metadata never travels). Derived ONCE per newsletter and document: the file is
 * found again by its generated name (`bild-<document id>.<ext>`) in the newsletter's folder, so
 * every recipient, the preview, the test mail and a re-send carry the same URL — `/media/…` with
 * the `?v=` token, on `CANONICAL_BASE_URL`, no recipient identifier in it (mail.md, the newsletter
 * exception).
 *
 * What may be picked: a live IMAGE document that `/media` already hands out openly
 * (`isPubliclyDelivered()`) — a protected photo is never copied into the public partition — in a
 * format every mail client shows (JPEG, PNG, GIF). Anything else is no mail image ({@see refusal()}
 * says why; {@see image()} answers null).
 *
 * The partition is made public by `ensurePublic()` only when THIS call created it (documents.md:
 * never on every use — a person's later «geschützt» stays, and then the images answer null).
 * Writes are the trusted system path (`saveGenerated()`, no session principal): the gate is the
 * newsletter screen's role and the send click.
 *
 * @internal
 */
final class DmsImages implements ImageSource
{
    /** The DMS module key of the derived photos — a public partition of its own. */
    public const KEY  = 'newsletter';
    public const NAME = 'Newsletter';

    /** The widest a derived photo gets (2× the 600 px layout). */
    public const MAX_WIDTH = 1200;

    /** Formats every mail client shows. */
    private const MAIL_FORMATS = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'];

    /** @var array<string, MailImage|null> "<newsletter>:<document>" => the answer, once per process */
    private array $memo = [];

    private ?DocumentService $documents = null;

    private ?ModuleDrive $drive = null;

    public function __construct(private string $baseUrl)
    {
    }

    public static function available(): bool
    {
        return class_exists(DocumentService::class);
    }

    public function refusal(int $documentId): ?string
    {
        $doc = $documentId > 0 ? $this->documents()->get($documentId) : null;
        if (!$doc instanceof Document) {
            return "Bild Nr. {$documentId} gibt es nicht (mehr).";
        }
        if ($doc->getKind() !== 'image') {
            return "Nr. {$documentId} ist kein Bild.";
        }
        if (!isset(self::MAIL_FORMATS[strtolower($doc->getExt())])) {
            return "Bild Nr. {$documentId} ist ein " . strtoupper($doc->getExt()) . ' — ein Mailprogramm zeigt nur JPEG, PNG und GIF sicher an.';
        }
        if (!$this->documents()->isPubliclyDelivered($doc)) {
            return "Bild Nr. {$documentId} ist nicht öffentlich ausgeliefert — ein Newsletter zeigt nur öffentliche Bilder.";
        }

        return null;
    }

    public function image(int $newsletterId, int $documentId): ?MailImage
    {
        $key = $newsletterId . ':' . $documentId;
        if (!array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $this->resolve($newsletterId, $documentId);
        }

        return $this->memo[$key];
    }

    private function resolve(int $newsletterId, int $documentId): ?MailImage
    {
        if ($newsletterId < 1 || $this->baseUrl === '' || $documentId < 1) {
            return null;
        }
        $name = 'bild-' . $documentId . '.';

        // Derived before (an earlier recipient, the preview, another process): that file, whatever
        // became of the original since — every recipient of one newsletter sees the same photo.
        $existing = $this->documents()->findModule(self::KEY);
        if ($existing !== null) {
            $folder = $existing->folder(self::NAME . ' ' . $newsletterId);
            foreach ($this->documents()->listByFolder((int) $folder->getId()) as $derived) {
                if (str_starts_with($derived->getOriginalName(), $name)) {
                    return $this->mailImage($existing, $derived, $derived->getWidth(), $derived->getHeight());
                }
            }
        }

        if ($this->refusal($documentId) !== null) {
            return null;
        }
        $drive   = $this->drive();
        $folder  = $drive->folder(self::NAME . ' ' . $newsletterId);
        $variant = $this->derive($documentId);
        if ($variant === null) {
            return null;
        }
        $ext     = $variant->ext === 'jpeg' ? 'jpg' : $variant->ext;
        $derived = $drive->saveGenerated($variant->bytes, new SaveRequest(
            // A generated name: nothing of the picked document's name reaches a path or a slug.
            originalName: $name . $ext,
            mimeType:     self::MAIL_FORMATS[$ext],
            folderId:     (int) $folder->getId(),
            displayName:  'Newsletter ' . $newsletterId . ' Bild ' . $documentId,
            // The derived file IS the mail size: no further size ladder, only the Drive's thumbnail.
            showOriginal: true,
        ));

        return $this->mailImage($drive, $derived, $variant->width, $variant->height);
    }

    /** The picked document's public file, scaled to at most MAX_WIDTH and re-encoded; null when GD cannot read it. */
    private function derive(int $documentId): ?ProcessedVariant
    {
        $doc  = $this->documents()->get($documentId);
        $url  = $doc instanceof Document ? $this->documents()->publicUrl($doc) : null;
        $path = $url !== null ? $this->documents()->publicFileForPath($url) : null;
        $bytes = $path !== null && is_file($path) ? @file_get_contents($path) : false;
        if ($bytes === false || $bytes === '') {
            return null;
        }
        $variants = (new GdImageProcessor())->generate($bytes, $doc->getExt(), [new VariantSpec('mail', self::MAX_WIDTH)]);

        return $variants['mail'] ?? null;
    }

    private function mailImage(ModuleDrive $drive, Document $derived, ?int $width, ?int $height): ?MailImage
    {
        $url = $drive->publicUrl((int) $derived->getId());
        if ($url === null || ($width ?? 0) < 1 || ($height ?? 0) < 1) {
            error_log("newsletter: derived image {$derived->getId()} has no public address or no size — the partition '" . self::KEY . "' is not public any more?");

            return null;
        }

        return new MailImage(rtrim($this->baseUrl, '/') . $url, (int) $width, (int) $height);
    }

    private function documents(): DocumentService
    {
        return $this->documents ??= DocumentService::create();
    }

    private function drive(): ModuleDrive
    {
        if ($this->drive === null) {
            $this->drive = $this->documents()->forModule(self::KEY, self::NAME);
            if ($this->drive->created()) {
                $this->drive->ensurePublic();
            }
        }

        return $this->drive;
    }
}
