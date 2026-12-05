<?php

namespace Z77\Module\Newsletter\Block\Builtin;

use Z77\Module\Newsletter\Block\MailRenderContext;

/** «Überschrift» — a heading in one of three sizes, plain text (placeholders allowed). */
final class HeadingBlock extends BuiltinBlock
{
    private const SIZES = ['h1' => 26, 'h2' => 21, 'h3' => 17];

    public function type(): string { return 'heading'; }

    public function label(): string { return 'Überschrift'; }

    public function schema(): array
    {
        return [
            ['key' => 'text', 'kind' => 'text', 'label' => 'Überschrift', 'required' => true, 'maxLength' => 200],
            ['key' => 'level', 'kind' => 'select', 'label' => 'Grösse', 'options' => ['h1' => 'Gross', 'h2' => 'Mittel', 'h3' => 'Klein'], 'default' => 'h2'],
        ];
    }

    public function render(array $data, MailRenderContext $context): string
    {
        $tag = self::str($data, 'level');
        $tag = isset(self::SIZES[$tag]) ? $tag : 'h2';   // the tag from a fixed set, never from data

        return '<' . $tag . ' style="margin:0;' . self::FONT . 'font-size:' . self::SIZES[$tag] . 'px;line-height:1.3;font-weight:bold;color:'
            . $context->brand('text') . ';">' . self::e(self::str($data, 'text')) . '</' . $tag . '>';
    }

    public function renderText(array $data, MailRenderContext $context): ?string
    {
        return self::str($data, 'text');
    }
}
