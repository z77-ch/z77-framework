<?php

namespace Z77\Module\Newsletter\Block;

use Z77\Module\Newsletter\NewsletterView;

/**
 * One block type of the newsletter layout — seam 2 of ADR-062 (contract v1). A module or a
 * project registers its classes under the module config key `newsletterBlocks` (a list), or in
 * its extension file `App/Config/newsletterBlocksConfig.inc.php`; {@see MailBlocks} merges them
 * over all modules and refuses a `type()` declared twice.
 *
 * Rules: stateless, no-arg constructor; no session, no request, no current user (cron process and
 * preview request); `''` is a valid render for a recipient; a throw fails THAT recipient
 * («nicht versendbar: …»), not the newsletter. Placeholders are replaced by the framework after
 * render, in one pass, HTML-escaped in the HTML half: a block writes `{vorname}` literally and
 * MUST NOT put a placeholder into a URL — recipient links go through
 * {@see MailRenderContext::linkUrl()}.
 *
 * A block whose label does not say what it does adds one sentence: {@see DescribesBlock}.
 */
interface MailBlock
{
    /** kebab, unique over all modules */
    public function type(): string;

    public function label(): string;

    /** block schema format (ADR-011) — validated by the kernel's `BlockSchemaValidator` */
    public function schema(): array;

    /** mail-safe HTML, everything escaped */
    public function render(array $data, MailRenderContext $context): string;

    /** null = derived from the HTML */
    public function renderText(array $data, MailRenderContext $context): ?string;

    /** @return list<string> blocking problems, shown in the send dialog */
    public function problems(array $data, NewsletterView $newsletter): array;
}
