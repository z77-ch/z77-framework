<?php

namespace Z77\Module\Newsletter\Block;

/**
 * A content photo as a block puts it into the mail (ADR-062 decision 11): a REMOTE image, the
 * derived file (max 1200 px wide) in module-newsletter's own public partition on the
 * installation's canonical host. `width` and `height` are the derived file's — the `<img>` needs
 * both (mail.md image exception); `alt` comes from the block's own data. No recipient identifier
 * in the URL (a `?v=` token is allowed).
 *
 * Returned by {@see MailRenderContext::image()}; built by the framework (stage 2).
 */
final class MailImage
{
    /** @throws \InvalidArgumentException not an absolute http(s) URL, or a size below 1 px */
    public function __construct(
        public readonly string $url,
        public readonly int    $width,
        public readonly int    $height,
    ) {
        if (preg_match('~^https?://[^\s"\'<>]+$~i', $url) !== 1) {
            throw new \InvalidArgumentException("A mail image URL is an absolute http(s) URL without whitespace or quotes, got '{$url}'.");
        }
        if ($width < 1 || $height < 1) {
            throw new \InvalidArgumentException("A mail image has a width and a height of at least 1 px, got {$width} × {$height}.");
        }
    }
}
