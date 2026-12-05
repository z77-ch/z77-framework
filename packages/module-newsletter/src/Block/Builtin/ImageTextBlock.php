<?php

namespace Z77\Module\Newsletter\Block\Builtin;

use Z77\Module\Newsletter\Block\MailRenderContext;
use Z77\Module\Newsletter\NewsletterView;

/**
 * «Bild und Text» — a photo (200 px) beside a heading and a text, the photo left or right; the
 * photo may link (recipient link or address). Two table cells, no media query: every client keeps
 * them side by side.
 */
final class ImageTextBlock extends BuiltinBlock
{
    private const IMAGE = 200;

    private const GAP = 20;

    public function type(): string { return 'image-text'; }

    public function label(): string { return 'Bild und Text'; }

    public function schema(): array
    {
        return [
            ...self::imageFields(),
            ['key' => 'heading', 'kind' => 'text', 'label' => 'Überschrift', 'maxLength' => 200],
            ['key' => 'text', 'kind' => 'textarea', 'label' => 'Text', 'required' => true, 'maxLength' => 2000, 'inline' => ['bold', 'italic', 'link', 'break']],
            ['key' => 'position', 'kind' => 'select', 'label' => 'Bild', 'options' => ['left' => 'links', 'right' => 'rechts'], 'default' => 'left'],
            self::linkField(),
            self::urlField(),
        ];
    }

    public function render(array $data, MailRenderContext $context): string
    {
        [$image, $width, $height] = $this->photo($data, $context, self::IMAGE);
        $img    = self::img($image, $width, $height, self::str($data, 'alt'));
        $target = $this->target($data, $context);
        if ($target !== null) {
            $img = '<a href="' . self::e($target) . '" style="text-decoration:none;">' . $img . '</a>';
        }
        $heading = self::str($data, 'heading');
        $copy    = ($heading !== '' ? '<p style="margin:0 0 6px;font-weight:bold;font-size:17px;line-height:1.3;">' . self::e($heading) . '</p>' : '')
            . '<p style="margin:0;">' . $context->text(self::str($data, 'text')) . '</p>';

        $imageCell = '<td width="' . self::IMAGE . '" valign="top" style="width:' . self::IMAGE . 'px;">' . $img . '</td>';
        $gapCell   = '<td width="' . self::GAP . '" style="width:' . self::GAP . 'px;font-size:0;line-height:0;">&nbsp;</td>';
        $textCell  = '<td valign="top" style="' . self::FONT . 'font-size:15px;line-height:1.55;color:' . $context->brand('text') . ';">' . $copy . '</td>';
        $cells     = self::str($data, 'position') === 'right' ? $textCell . $gapCell . $imageCell : $imageCell . $gapCell . $textCell;

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>' . $cells . '</tr></table>';
    }

    public function renderText(array $data, MailRenderContext $context): ?string
    {
        $target  = $this->target($data, $context);
        $heading = self::str($data, 'heading');
        $parts   = array_filter([
            $heading,
            $context->plainText(self::str($data, 'text')),
            $target !== null ? self::str($data, 'alt') . ' (' . $target . ')' : '',
        ], static fn(string $p): bool => $p !== '');

        return implode("\n\n", $parts);
    }

    public function problems(array $data, NewsletterView $newsletter): array
    {
        return self::targetProblems($data, false);
    }
}
