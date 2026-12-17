<?php

namespace Z77\Module\Newsletter\Block;

use Z77\Module\Newsletter\Mail\MailEnvironment;
use Z77\Module\Newsletter\Mail\NewsletterRenderer;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Tokens\RecipientTokens;

/**
 * What a {@see MailBlock} may ask while it renders one recipient's mail (ADR-062, contract v1).
 * Built by the framework's render pipeline — for the queued mail, the test mail and the preview
 * alike, so the preview is byte-identical to the queued body.
 *
 * Filled in stage 2 (2026-12-05). The constructor is the framework's (internal): a block never
 * builds a context. Without a render environment (the stage-1 shape, a harness) the methods throw a
 * `LogicException`.
 *
 * TOKENS in a link: the recipient row's own (`link` purpose for a recipient link) — a TEST mail
 * carries `test` tokens of its test row instead; the PREVIEW of a draft renders for a transient
 * recipient with id 0 (ADR-062 addendum 8), which has no row to derive from: its links carry the
 * inert {@see RecipientTokens::PREVIEW_TOKEN}, which resolves to nothing.
 */
final class MailRenderContext
{
    /** A recipient link of a real send. */
    public const PURPOSE_SEND = 'send';

    /** A test mail: every token of it is a `test` token. */
    public const PURPOSE_TEST = 'test';

    /**
     * @internal built by the render pipeline only
     * @param string $purpose {@see PURPOSE_SEND} | {@see PURPOSE_TEST}
     */
    public function __construct(
        public readonly RecipientView  $recipient,
        public readonly NewsletterView $newsletter,
        private ?MailEnvironment $environment = null,
        private ?RecipientTokens $tokens = null,
        private string $purpose = self::PURPOSE_SEND,
    ) {
        if ($recipient->newsletterId !== $newsletter->id) {
            throw new \InvalidArgumentException("Recipient {$recipient->id} belongs to newsletter {$recipient->newsletterId}, not to {$newsletter->id}.");
        }
        if ($purpose !== self::PURPOSE_SEND && $purpose !== self::PURPOSE_TEST) {
            throw new \InvalidArgumentException("Unknown render purpose '{$purpose}' (send|test).");
        }
    }

    /**
     * The recipient's link to a declared `newsletterLinks` entry: `CANONICAL_BASE_URL` + the
     * declared path with this recipient's token. An unknown name throws.
     *
     * @throws \OutOfBoundsException no module declares $name
     * @throws \RuntimeException     `CANONICAL_BASE_URL` is empty (a link would point nowhere)
     */
    public function linkUrl(string $name): string
    {
        $env = $this->environment();
        if (!$env->links->has($name)) {
            throw new \OutOfBoundsException("Der Link «{$name}» ist nicht deklariert (newsletterLinks).");
        }

        return $env->links->url($name, $this->baseUrl(), $this->token(RecipientTokens::PURPOSE_LINK));
    }

    /**
     * The unsubscribe page or its one-click POST for this recipient (ADR-062 decision 10) — the
     * layout's foot and the `List-Unsubscribe` header. `$path` holds `{token}`.
     *
     * @internal the layout's, not a block's
     */
    public function unsubscribeUrl(string $path): string
    {
        return $this->baseUrl() . str_replace('{token}', rawurlencode($this->token(RecipientTokens::PURPOSE_UNSUBSCRIBE)), $path);
    }

    /**
     * The page where this recipient switches advertising on or off (ADR-063 decision 17) — the target
     * «Werbung ein- / ausschalten» of the built-in button and image; a project's block may offer it too.
     *
     * @throws \RuntimeException `CANONICAL_BASE_URL` is empty (a link would point nowhere)
     */
    public function advertisingUrl(): string
    {
        return $this->baseUrl() . str_replace('{token}', rawurlencode($this->token(RecipientTokens::PURPOSE_ADVERTISING)), NewsletterRenderer::ADVERTISING_PAGE);
    }

    /**
     * bold / italic / link, mail-safe: escaped first, then `<strong>`, `<em>`, `<a>` (absolute
     * http(s) / mailto, a site path on `CANONICAL_BASE_URL`) and `<br>`.
     *
     * @throws \InvalidArgumentException a link target holding a placeholder
     */
    public function text(string $markdown): string
    {
        return $this->environment()->text->html($markdown);
    }

    /**
     * The same text for the plain-text half — the links as «label (address)», exactly as many as
     * {@see text()} writes (`URI_COUNT_ODD`). Stage-2 addition for `renderText()`.
     *
     * @throws \InvalidArgumentException a link target holding a placeholder
     */
    public function plainText(string $markdown): string
    {
        return $this->environment()->text->text($markdown);
    }

    /**
     * A typed address as a mail needs it — absolute http(s) / mailto as typed, a site path `/…` on
     * `CANONICAL_BASE_URL`; null = not usable in a mail. Stage-2 addition for a block's URL field.
     *
     * @throws \InvalidArgumentException the address holds a placeholder (refused, ADR-062)
     */
    public function url(string $typed): ?string
    {
        return $this->environment()->text->target($typed);
    }

    /** url, width, height of the picked document's derived mail image; null = not an image. */
    public function image(int $documentId): ?MailImage
    {
        return $this->environment()->images->image($this->newsletter->id, $documentId);
    }

    /** 'primary' | 'text' | 'background' — a hex colour. @throws \InvalidArgumentException an unknown key */
    public function brand(string $key): string
    {
        return $this->environment()->brand[$key] ?? throw new \InvalidArgumentException("Unknown brand value '{$key}' (primary|text|background).");
    }

    private function token(string $purpose): string
    {
        if ($this->recipient->id === 0) {
            return RecipientTokens::PREVIEW_TOKEN;
        }
        if ($this->tokens === null) {
            throw new \LogicException('MailRenderContext: built without the newsletter\'s tokens.');
        }

        return $this->tokens->token($this->recipient->id, $this->purpose === self::PURPOSE_TEST ? RecipientTokens::PURPOSE_TEST : $purpose);
    }

    private function baseUrl(): string
    {
        $base = $this->environment()->baseUrl;
        if ($base === '') {
            throw new \RuntimeException('CANONICAL_BASE_URL ist leer — ein Link im Newsletter würde ins Leere zeigen.');
        }

        return $base;
    }

    private function environment(): MailEnvironment
    {
        return $this->environment ?? throw new \LogicException('MailRenderContext: built without a render environment (the render pipeline builds it).');
    }
}
