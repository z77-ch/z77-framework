<?php

namespace Z77\Module\Newsletter;

/**
 * What a recipient link opens (ADR-062 decision 10, contract v1): ONE recipient of ONE
 * newsletter, returned by {@see Newsletters::resolveToken()}. A capability, not a login — no
 * session, no role, no device key comes from it.
 *
 * A capability page writes only when {@see mayChange()}: in its SEPARATE POST action, after
 * resolving the token again.
 */
final class RecipientAccess
{
    /**
     * @param bool $isOpen not closed, linksUntil not passed
     * @param bool $isTest test mail, or a send under a redirect
     * @throws \InvalidArgumentException the recipient does not belong to the newsletter
     */
    public function __construct(
        public readonly RecipientView  $recipient,
        public readonly NewsletterView $newsletter,
        public readonly bool $isOpen,                    // not closed, linksUntil not passed
        public readonly bool $isTest,                    // test mail, or a send under a redirect
    ) {
        if ($recipient->newsletterId !== $newsletter->id) {
            throw new \InvalidArgumentException("Recipient {$recipient->id} belongs to newsletter {$recipient->newsletterId}, not to {$newsletter->id}.");
        }
    }

    /** isOpen && !isTest — a test link shows the page and changes nothing. */
    public function mayChange(): bool
    {
        return $this->isOpen && !$this->isTest;
    }
}
