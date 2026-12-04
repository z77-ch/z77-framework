<?php

namespace Z77\Module\Newsletter;

use Z77\Core\DI;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The service a project calls (ADR-062, contract v1): resolve a recipient link, read a
 * newsletter and its frozen recipients, close it. Works without a session, request or current
 * user — in a capability page, a listener or the cron process.
 *
 * Stage 1 ships the signatures; the bodies come with the stages of
 * `docs/03-development/newsletter-bauplan.md`: `close()` with **stage 3** (sending and the job),
 * `resolveToken()`, `find()`, `recipients()` with **stage 4** (public pages and the token API).
 * Until then they throw a `LogicException`.
 */
final class Newsletters
{
    private function __construct(private UnifiedEntityManager $em)
    {
    }

    public static function create(): self
    {
        return new self(DI::getUnifiedEntityManager());
    }

    /** null = unknown (malformed, tampered, or no such recipient). Stage 4. */
    public function resolveToken(string $token): ?RecipientAccess
    {
        throw new \LogicException('not built yet: stage 4 (Newsletters::resolveToken)');
    }

    /** Stage 4. */
    public function find(int $newsletterId): ?NewsletterView
    {
        throw new \LogicException('not built yet: stage 4 (Newsletters::find)');
    }

    /** @return iterable<RecipientView> Stage 4. */
    public function recipients(int $newsletterId): iterable
    {
        throw new \LogicException('not built yet: stage 4 (Newsletters::recipients)');
    }

    /** Idempotent; cancels the newsletter's waiting mails (owner 2026-12-04), fires `closed` once. Stage 3. */
    public function close(int $newsletterId, string $actor): void
    {
        throw new \LogicException('not built yet: stage 3 (Newsletters::close)');
    }
}
