<?php

namespace Z77\Module\Newsletter\Block;

use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\RecipientView;

/**
 * What a {@see MailBlock} may ask while it renders one recipient's mail (ADR-062, contract v1).
 * Built by the framework's render pipeline — for the queued mail, the test mail and the preview
 * alike, so the preview is byte-identical to the queued body.
 *
 * The four methods are filled in **stage 2** (rendering, preview, test mail —
 * `docs/03-development/newsletter-bauplan.md`); until then they throw a `LogicException`. The
 * constructor is the framework's (internal) and may gain arguments in stage 2; a block never
 * builds a context.
 */
final class MailRenderContext
{
    /** @internal built by the render pipeline only */
    public function __construct(
        public readonly RecipientView  $recipient,
        public readonly NewsletterView $newsletter,
    ) {
        if ($recipient->newsletterId !== $newsletter->id) {
            throw new \InvalidArgumentException("Recipient {$recipient->id} belongs to newsletter {$recipient->newsletterId}, not to {$newsletter->id}.");
        }
    }

    /**
     * The recipient's link to a declared `newsletterLinks` entry: `CANONICAL_BASE_URL` + the
     * declared path with this recipient's token. An unknown name throws. Stage 2.
     */
    public function linkUrl(string $name): string
    {
        throw new \LogicException('not built yet: stage 2 (MailRenderContext::linkUrl)');
    }

    /** bold / italic / link, mail-safe. Stage 2. */
    public function text(string $markdown): string
    {
        throw new \LogicException('not built yet: stage 2 (MailRenderContext::text)');
    }

    /** url, width, height; null = not an image. Stage 2. */
    public function image(int $documentId): ?MailImage
    {
        throw new \LogicException('not built yet: stage 2 (MailRenderContext::image)');
    }

    /** 'primary' | 'text' | 'background'. Stage 2. */
    public function brand(string $key): string
    {
        throw new \LogicException('not built yet: stage 2 (MailRenderContext::brand)');
    }
}
