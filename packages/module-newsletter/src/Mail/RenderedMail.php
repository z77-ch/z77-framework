<?php

namespace Z77\Module\Newsletter\Mail;

/**
 * One recipient's newsletter mail as the render pipeline produced it — what the job queues
 * (`OutboxDraft::html(to, subject, html)->withText(text)->withListUnsubscribe(…)`, stage 3), what
 * the test mail sends and what the preview shows.
 *
 * `listUnsubscribe`: the one-click POST address of a MARKETING mail (the `List-Unsubscribe`
 * header, decision 10 / 13); '' for a service mail.
 *
 * @internal
 */
final class RenderedMail
{
    public function __construct(
        public readonly string $subject,
        public readonly string $html,
        public readonly string $text,
        public readonly string $listUnsubscribe,
    ) {
    }
}
