<?php

namespace Z77\Module\Newsletter\Block;

use Z77\Module\Newsletter\NewsletterView;

/**
 * The base of most blocks (ADR-062, contract v1): the text half derived from the HTML, no
 * blocking problems. A block overrides what it knows better.
 */
abstract class AbstractMailBlock implements MailBlock
{
    public function renderText(array $data, MailRenderContext $context): ?string { return null; }

    public function problems(array $data, NewsletterView $newsletter): array { return []; }
}
