<?php

namespace Z77\Module\Newsletter\Block\Builtin;

use Z77\Module\Newsletter\Block\MailRenderContext;
use Z77\Module\Newsletter\NewsletterView;

/**
 * «Bild» — a picked DMS photo over the full column (ADR-062 decision 11: a remote image, the
 * derived file of the module's public partition), optionally linked: a recipient link (select) or
 * an address. The text half: the link as «Bildbeschreibung (address)»; an unlinked photo has none.
 */
final class ImageBlock extends BuiltinBlock
{
    public function type(): string { return 'image'; }

    public function label(): string { return 'Bild'; }

    public function schema(): array
    {
        return [...self::imageFields(), self::linkField(), self::urlField()];
    }

    public function render(array $data, MailRenderContext $context): string
    {
        [$image, $width, $height] = $this->photo($data, $context, self::COLUMN);
        $img    = self::img($image, $width, $height, self::str($data, 'alt'));
        $target = $this->target($data, $context);

        return $target === null ? $img : '<a href="' . self::e($target) . '" style="text-decoration:none;">' . $img . '</a>';
    }

    public function renderText(array $data, MailRenderContext $context): ?string
    {
        $target = $this->target($data, $context);

        return $target === null ? '' : self::str($data, 'alt') . ' (' . $target . ')';
    }

    public function problems(array $data, NewsletterView $newsletter): array
    {
        return self::targetProblems($data, false);
    }
}
