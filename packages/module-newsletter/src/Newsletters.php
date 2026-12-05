<?php

namespace Z77\Module\Newsletter;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Mail\LiveList;
use Z77\Module\Newsletter\Repositories\NewsletterRepository;
use Z77\Module\Newsletter\Sending\NewsletterSending;
use Z77\Module\Newsletter\Source\RecipientSources;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The service a project calls (ADR-062, contract v1): resolve a recipient link, read a
 * newsletter and its frozen recipients, close it — and, since stage 3 (addendum 5, additive),
 * create a draft from project code. Works without a session, request or current user — in a
 * capability page, a listener, a project job or the cron process.
 *
 * Built in the stages of `docs/03-development/newsletter-bauplan.md`: `close()` and `draft()` with
 * **stage 3** (sending and the job); `resolveToken()`, `find()`, `recipients()` with **stage 4**
 * (public pages and the token API) — until then they throw a `LogicException`.
 */
final class Newsletters
{
    private ?NewsletterSending $sending = null;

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

    /**
     * Idempotent; cancels the newsletter's waiting mails (owner 2026-12-04), fires `closed` once.
     * The recipient links end (`isOpen` false); recipients not queued yet are not sent. A
     * scheduled newsletter closed before its time is never sent.
     *
     * @throws \OutOfBoundsException no such newsletter
     * @throws \LogicException       a draft — nothing was sent that could be closed
     */
    public function close(int $newsletterId, string $actor): void
    {
        $this->sending()->close($newsletterId, $actor);
    }

    /**
     * A new DRAFT from project code (ADR-062 addendum 5) — e.g. a project job preparing the weekly
     * mailing. The operator still checks and sends it: nothing is sent automatically.
     *
     * The content (subject, preheader, blocks, «Senden als») is COPIED from `$copyOf` — the id of a
     * template or of any newsletter —, or, when null, from the newest newsletter of the same source
     * («wie letzter Newsletter»); with none there, the draft starts empty. The recipients come
     * from `$sourceKey` with `$parameters`, CHECKED against the source's `parameters()` schema
     * (select / multiselect against `options`, date, required …) and stored normalized — the same
     * check the recipient card saves through. The source's own `ChecksParameters` problems are not
     * refused here: the draft shows them and they block the send.
     *
     * @param array<string, mixed> $parameters the source's parameter values
     * @param string               $actor      who creates it (stored as created_by — no current user here)
     * @param string               $title      the operator's name for it; '' = «<source label> <date>»
     * @throws \InvalidArgumentException an unknown source, or parameters its schema refuses (the German errors in the message)
     * @throws \OutOfBoundsException     `$copyOf` names no newsletter
     */
    public function draft(string $sourceKey, array $parameters, string $actor, ?int $copyOf = null, string $title = ''): NewsletterView
    {
        $sources = RecipientSources::fromModules(DI::getModuleManager());
        if (!$sources->has($sourceKey)) {
            throw new \InvalidArgumentException("Die Empfängerquelle «{$sourceKey}» gibt es nicht.");
        }
        $source = $sources->get($sourceKey);

        /** @var NewsletterRepository $newsletters */
        $newsletters = $this->em->getRepository(Newsletter::class);
        $copyOf    ??= $newsletters->lastIdOfSource($sourceKey);
        $original    = null;
        if ($copyOf !== null) {
            $original = $newsletters->find($copyOf);
            if (!$original instanceof Newsletter) {
                throw new \OutOfBoundsException("No newsletter {$copyOf} to copy.");
            }
        }

        $now   = new \DateTimeImmutable();
        $title = trim($title) !== '' ? $title : $source->label() . ' ' . $now->format('d.m.Y');
        $draft = new Newsletter($title, $sourceKey, $source->kind(), $actor, $now);
        if (($errors = LiveList::saveParameters($draft, $source, $parameters, $actor, $now)) !== []) {
            throw new \InvalidArgumentException(implode(' ', $errors));   // nothing persisted
        }
        if ($original !== null) {
            $draft->setContent($original->getSubject(), $original->getPreheader(), $original->getBlocks(), $actor, $now);
            $draft->setSender($original->getSenderUserId(), $original->getSenderName(), $original->getSenderEmail(), $actor, $now);
        }
        $this->em->persist($draft);
        $this->em->flush();

        return $draft->view();
    }

    private function sending(): NewsletterSending
    {
        return $this->sending ??= NewsletterSending::create();
    }
}
