<?php

namespace Z77\Module\Newsletter\Block\Builtin;

use Z77\Module\Newsletter\Block\MailRenderContext;

/**
 * «Text» — paragraphs (a blank line between them) with **bold**, *italic*, [links](https://…) and
 * line breaks, through {@see MailRenderContext::text()}; the text half through `plainText()`, so
 * both halves carry the same links.
 */
final class TextBlock extends BuiltinBlock
{
    public function type(): string { return 'text'; }

    public function label(): string { return 'Text'; }

    public function schema(): array
    {
        return [
            ['key' => 'text', 'kind' => 'textarea', 'label' => 'Text', 'required' => true, 'maxLength' => 5000,
             'inline' => ['bold', 'italic', 'link', 'break']],
        ];
    }

    public function render(array $data, MailRenderContext $context): string
    {
        $paragraphs = self::paragraphs(self::str($data, 'text'));
        $html = [];
        foreach ($paragraphs as $i => $paragraph) {
            $margin = $i === array_key_last($paragraphs) ? '0' : '0 0 12px';
            $html[] = '<p style="margin:' . $margin . ';">' . $context->text($paragraph) . '</p>';
        }

        return implode('', $html);
    }

    public function renderText(array $data, MailRenderContext $context): ?string
    {
        return implode("\n\n", array_map(static fn(string $p): string => $context->plainText($p), self::paragraphs(self::str($data, 'text'))));
    }

    /** @return list<string> the paragraphs — a blank line separates two */
    private static function paragraphs(string $text): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/(?:\r\n|\r|\n)[ \t]*(?:\r\n|\r|\n)\s*/', $text) ?: []),
            static fn(string $p): bool => $p !== '',
        ));
    }
}
