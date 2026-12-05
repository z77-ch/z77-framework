<?php

namespace Z77\Module\Newsletter\Block\Builtin;

use Z77\Module\Newsletter\Block\MailRenderContext;
use Z77\Module\Newsletter\NewsletterView;

/**
 * «Button» — a call to action in the brand colour, the target a recipient link (select of the
 * declared `newsletterLinks` — the recipient's own page) or an address for everyone. A table cell
 * with a padded link («bulletproof»): clickable as a whole in every client, no image. The text half:
 * «Label: address».
 */
final class ButtonBlock extends BuiltinBlock
{
    public function type(): string { return 'button'; }

    public function label(): string { return 'Button'; }

    public function schema(): array
    {
        return [
            ['key' => 'label', 'kind' => 'text', 'label' => 'Beschriftung', 'required' => true, 'maxLength' => 80],
            self::linkField(),
            self::urlField(),
            ['key' => 'align', 'kind' => 'select', 'label' => 'Ausrichtung', 'options' => ['left' => 'links', 'center' => 'Mitte'], 'default' => 'left'],
        ];
    }

    public function render(array $data, MailRenderContext $context): string
    {
        $target = $this->target($data, $context) ?? throw new \InvalidArgumentException('Der Button hat kein Ziel.');
        $align  = self::str($data, 'align') === 'center' ? 'center' : 'left';
        $colour = $context->brand('primary');

        return '<table role="presentation" cellpadding="0" cellspacing="0" align="' . $align . '" style="margin:4px ' . ($align === 'center' ? 'auto' : '0') . ';">'
            . '<tr><td style="border-radius:4px;background-color:' . $colour . ';">'
            . '<a href="' . self::e($target) . '" style="display:inline-block;padding:12px 24px;' . self::FONT . 'font-size:15px;font-weight:bold;line-height:1.2;color:#ffffff;text-decoration:none;border-radius:4px;border:1px solid ' . $colour . ';">'
            . self::e(self::str($data, 'label')) . '</a></td></tr></table>';
    }

    public function renderText(array $data, MailRenderContext $context): ?string
    {
        $target = $this->target($data, $context) ?? throw new \InvalidArgumentException('Der Button hat kein Ziel.');

        return self::str($data, 'label') . ': ' . $target;
    }

    public function problems(array $data, NewsletterView $newsletter): array
    {
        return self::targetProblems($data, true);
    }
}
