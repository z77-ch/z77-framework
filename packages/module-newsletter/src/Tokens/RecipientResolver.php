<?php

namespace Z77\Module\Newsletter\Tokens;

use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\RecipientAccess;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository;
use Z77\Module\Newsletter\Repositories\NewsletterRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * Resolves a recipient token to what it opens (ADR-062 decision 10, stage 4) — the one place
 * behind `Newsletters::resolveToken()` (a project's recipient link), the unsubscribe page and the
 * advertising page.
 *
 * The caller names the ONE purpose its route accepts — `link` (a declared recipient link),
 * `unsubscribe` (the unsubscribe page and its POST) or `advertising` (`/mail-einstellungen/<token>` and its
 * POST); a `test` token is accepted beside each, because a test mail carries `test` tokens in ALL its
 * links. So an unsubscribe token opens no recipient link, a link token unsubscribes nobody, and
 * neither switches advertising on (`RecipientTokens`).
 *
 * null — nothing to tell a stranger: a malformed token, the preview's inert
 * {@see RecipientTokens::PREVIEW_TOKEN}, an unknown or anonymised row, a signature that is not
 * the newsletter's for an accepted purpose (constant-time, `RecipientTokens::matches()`).
 *
 * `isTest`: a `test` token, a test row (a test mail), or a send under a redirect (decision 12).
 * `isOpen`: the newsletter is not closed and its `links_until` has not passed — read from the
 * database NOW (`fresh()`), so a close by another process counts at once. The unsubscribe page
 * ignores `isOpen` («the unsubscribe link as long as the recipient row exists»), the advertising page
 * asks it for a yes only.
 *
 * @internal
 */
final class RecipientResolver
{
    public function __construct(private UnifiedEntityManager $em)
    {
    }

    /** What a route may accept; `test` is no route of its own. */
    private const ROUTES = [RecipientTokens::PURPOSE_LINK, RecipientTokens::PURPOSE_UNSUBSCRIBE, RecipientTokens::PURPOSE_ADVERTISING];

    /**
     * @param string $purpose {@see RecipientTokens::PURPOSE_LINK} | {@see RecipientTokens::PURPOSE_UNSUBSCRIBE} |
     *                        {@see RecipientTokens::PURPOSE_ADVERTISING}
     * @throws \InvalidArgumentException another purpose
     */
    public function resolve(string $token, string $purpose, ?\DateTimeImmutable $now = null): ?RecipientAccess
    {
        if (!in_array($purpose, self::ROUTES, true)) {
            throw new \InvalidArgumentException('A route accepts the purpose ' . implode(' or ', self::ROUTES) . " (a test token always), not '{$purpose}'.");
        }
        $recipientId = RecipientTokens::recipientId($token);
        if ($recipientId === null) {
            return null;   // malformed — the preview token among them
        }
        /** @var NewsletterRecipientRepository $recipients */
        $recipients = $this->em->getRepository(NewsletterRecipient::class);
        $recipient  = $recipients->tokenRow($recipientId);
        if ($recipient === null) {
            return null;
        }
        /** @var NewsletterRepository $newsletters */
        $newsletters = $this->em->getRepository(Newsletter::class);
        $newsletter  = $newsletters->fresh($recipient->newsletterId);
        if ($newsletter === null) {
            return null;
        }

        $tokens      = $newsletter->tokens();
        $isTestToken = $tokens->matches($token, RecipientTokens::PURPOSE_TEST);
        $isOwnToken  = $tokens->matches($token, $purpose);
        if (!$isTestToken && !$isOwnToken) {
            return null;
        }

        $view   = $newsletter->view();
        $now  ??= new \DateTimeImmutable();
        $isOpen = $view->closedAt === null && ($view->linksUntil === null || $now < $view->linksUntil);
        $isTest = $isTestToken || $recipient->state === RecipientView::STATE_TEST || $view->isTestSend;

        return new RecipientAccess($recipient, $view, $isOpen, $isTest);
    }
}
