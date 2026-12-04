<?php

namespace Z77\Module\Newsletter;

/**
 * What a {@see NewsletterListener} is told (ADR-062, contract v1). Built by the framework.
 *
 * The constructor checks the contract's shape: `newsletter` is null only for an unsubscribe
 * without a newsletter; `recipient` and `email` belong to UNSUBSCRIBED (`email` is '' otherwise,
 * and required there); a recipient belongs to the event's newsletter.
 */
final class NewsletterEvent
{
    public const RECIPIENTS_FROZEN = 'recipients-frozen';   // send click / due time
    public const QUEUED            = 'queued';              // every included recipient queued or refused
    public const SENT              = 'sent';                // every outbox row terminal; fires once
    public const CLOSED            = 'closed';
    public const UNSUBSCRIBED      = 'unsubscribed';

    private const NAMES = [self::RECIPIENTS_FROZEN, self::QUEUED, self::SENT, self::CLOSED, self::UNSUBSCRIBED];

    /** @throws \InvalidArgumentException an unknown name, or a shape the contract does not allow */
    public function __construct(
        public readonly string          $name,
        public readonly ?NewsletterView $newsletter,   // null only for an unsubscribe without a newsletter
        public readonly ?RecipientView  $recipient = null,    // UNSUBSCRIBED
        public readonly string          $email = '',          // UNSUBSCRIBED, else ''
    ) {
        if (!in_array($name, self::NAMES, true)) {
            throw new \InvalidArgumentException("Unknown newsletter event '{$name}'.");
        }
        if ($name === self::UNSUBSCRIBED) {
            if (trim($email) === '') {
                throw new \InvalidArgumentException('An unsubscribed event names the e-mail address.');
            }
        } else {
            if ($newsletter === null) {
                throw new \InvalidArgumentException("The event '{$name}' needs its newsletter.");
            }
            if ($recipient !== null || $email !== '') {
                throw new \InvalidArgumentException("The event '{$name}' carries no recipient and no e-mail address.");
            }
        }
        if ($recipient !== null && ($newsletter === null || $recipient->newsletterId !== $newsletter->id)) {
            throw new \InvalidArgumentException('The recipient of an event belongs to the event\'s newsletter.');
        }
    }
}
