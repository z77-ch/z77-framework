<?php

namespace Z77\Module\Newsletter\Block\Builtin;

use Z77\Module\Newsletter\Block\MailRenderContext;

/** «Trennlinie» — one thin line across the column; nothing to fill in. In the text half a short dash line. */
final class DividerBlock extends BuiltinBlock
{
    public function type(): string { return 'divider'; }

    public function label(): string { return 'Trennlinie'; }

    public function schema(): array
    {
        return [];
    }

    public function render(array $data, MailRenderContext $context): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
            . '<td style="border-top:1px solid #e0e0e0;font-size:0;line-height:0;">&nbsp;</td></tr></table>';
    }

    public function renderText(array $data, MailRenderContext $context): ?string
    {
        return '----------';
    }
}
