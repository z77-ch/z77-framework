<?php

namespace Z77\Module\Newsletter;

use Z77\Core\DI;
use Z77\Module\Newsletter\Editing\NewsletterDrafts;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\Mail\LiveList;
use Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository;
use Z77\Module\Newsletter\Repositories\NewsletterRepository;
use Z77\Module\Newsletter\Sending\NewsletterSending;
use Z77\Module\Newsletter\Source\RecipientSources;
use Z77\Module\Newsletter\Tokens\RecipientResolver;
use Z77\Module\Newsletter\Tokens\RecipientTokens;
use Z77\Module\Newsletter\Ui\NewsletterLayout;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The service a project calls (ADR-062, contract v1.2): resolve a recipient link, read a
 * newsletter and its frozen recipients, close it — and, since stage 3 (addendum 5, additive),
 * create a draft from project code. Works without a session, request or current user — in a
 * capability page, a listener, a project job or the cron process.
 *
 * Built in the stages of `docs/03-development/newsletter-bauplan.md`: `close()` and `draft()` with
 * **stage 3** (sending and the job); `resolveToken()`, `find()`, `recipients()` with **stage 4**
 * (public pages and the token API); `windowUrl()`, `findBySource()` (F-17), `templates()` and
 * `lastOfSource()` (F-24) with **stage 5**; `deleteDraft()` on 2026-12-20 — each additive.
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

    /**
     * What a RECIPIENT LINK opens (ADR-062 decision 10) — for a project's capability page. Accepts
     * the `link` token of a declared `newsletterLinks` entry and the `test` token of a test mail;
     * an unsubscribe token opens no recipient link.
     *
     * null = unknown: malformed, tampered, another purpose, no such (or an anonymised) recipient,
     * the inert preview token. `isTest` for a test mail and a send under a redirect; `isOpen` until
     * `close()` / `links_until`, read from the database now. A capability page writes only when
     * {@see RecipientAccess::mayChange()} — in its separate POST, after resolving the token AGAIN.
     */
    public function resolveToken(string $token): ?RecipientAccess
    {
        return (new RecipientResolver($this->em))->resolve($token, RecipientTokens::PURPOSE_LINK);
    }

    /** A newsletter as the database has it now; null = no such newsletter. */
    public function find(int $newsletterId): ?NewsletterView
    {
        /** @var NewsletterRepository $newsletters */
        $newsletters = $this->em->getRepository(Newsletter::class);

        return $newsletters->fresh($newsletterId)?->view();
    }

    /**
     * The FROZEN recipients of a newsletter, in id order — included and excluded alike, with their
     * state; never a test mail's row. Empty before the freeze and for an unknown id. A row of a send
     * that ended more than 12 months ago may be ANONYMISED (decision 15, the job
     * `newsletter-retention`): its state stays, the e-mail is `anonymized-<id>@invalid`, name,
     * reference and values are empty.
     *
     * @return iterable<RecipientView>
     */
    public function recipients(int $newsletterId): iterable
    {
        /** @var NewsletterRecipientRepository $recipients */
        $recipients = $this->em->getRepository(NewsletterRecipient::class);

        return array_column($recipients->rowsIn($newsletterId, [
            RecipientView::STATE_EXCLUDED, RecipientView::STATE_PENDING, RecipientView::STATE_QUEUED,
            RecipientView::STATE_SENT, RecipientView::STATE_FAILED,
        ]), 'view');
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
     * mailing. The operator still checks and sends it: nothing is sent automatically. It is WRITTEN
     * at once, on purpose — the operator finds it in the list. The screens' own «+ Neuer Newsletter»
     * writes only on «Speichern» (ADR-062 addendum 2026-12-08 (2)); that does not apply here.
     *
     * The content (subject, preheader, blocks) is COPIED from `$copyOf` — the id of a
     * template or of any newsletter ({@see templates()} finds a template) —, or, when null, from
     * {@see lastOfSource()}: the newest newsletter of the same source whose send has STARTED
     * («wie letzter Newsletter»; drafts and templates never, F-24); with none there, the draft
     * starts empty. «Senden als» is NOT copied (since 2026-12-07, NEWSLETTER-SENDER-001): the operator
     * who sends the draft signs it, chosen in the send dialog. The recipients come
     * from `$sourceKey` with `$parameters`, CHECKED against the source's `parameters()` schema
     * (select / multiselect against `options`, date, required …) and stored normalized — the same
     * check the recipient card saves through. The source's own `ChecksParameters` problems are not
     * refused here: the draft shows them and they block the send.
     *
     * The Art (`$basis`, contract v1.1 — the LAST argument, 2026-12-06): an explicit value beats the
     * copied newsletter's Art, which beats the source's default (the mapping of its `kind()`:
     * `marketing` → `opt_in`, `service` → `service`). `customer` — given, or the copied newsletter's — is
     * stored as `opt_in` (contract v1.2, ADR-063 decision 11).
     *
     * @param array<string, mixed> $parameters the source's parameter values
     * @param string               $actor      who creates it (stored as created_by — no current user here)
     * @param string               $title      the operator's name for it; '' = «<source label> <date>»
     * @param string|null          $basis      opt_in | service (customer is read as opt_in); null = the copy's Art, else the source's default
     * @throws \InvalidArgumentException an unknown source, parameters its schema refuses (the German errors in the message), an unknown basis
     * @throws \OutOfBoundsException     `$copyOf` names no newsletter
     */
    public function draft(string $sourceKey, array $parameters, string $actor, ?int $copyOf = null, string $title = '', ?string $basis = null): NewsletterView
    {
        $sources = RecipientSources::fromModules(DI::getModuleManager());
        if (!$sources->has($sourceKey)) {
            throw new \InvalidArgumentException(RecipientSources::unknown($sourceKey));
        }
        if ($basis !== null && !in_array($basis, NewsletterView::BASES, true)) {
            throw new \InvalidArgumentException(NewsletterDrafts::unknownBasis($basis));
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
        $draft = new Newsletter($title, $sourceKey, $basis ?? $original?->getBasis() ?? NewsletterView::basisOfKind($source->kind()), $actor, $now);
        if (($errors = LiveList::saveParameters($draft, $source, $parameters, $actor, $now)) !== []) {
            throw new \InvalidArgumentException(implode(' ', $errors));   // nothing persisted
        }
        if ($original !== null) {
            $draft->setContent($original->getSubject(), $original->getPreheader(), $original->getBlocks(), $actor, $now);
        }
        $this->em->persist($draft);
        $this->em->flush();

        return $draft->view();
    }

    /**
     * Deletes a DRAFT with its manual exclusions and its test rows (2026-12-20, additive) — for a project
     * that deletes its own record and the newsletter it prepared for it in one click. The rule is the
     * screens' «Löschen …», except that a template is refused here. An id that no longer exists is no
     * error: there is nothing left to delete (also when another window was faster).
     *
     * JOINS an open unit of work, so both go or neither — call it FIRST, before the project's own deletion:
     *
     * ```php
     * $em->getTransaction(Job::class)->run(function () use ($em, $job): void {
     *     Newsletters::create()->deleteDraft($job->getNewsletterId());
     *     $em->remove($job);
     * });
     * ```
     *
     * A refusal inside it dooms the whole unit of work, caught or not — catch it OUTSIDE `run()`; entities
     * loaded before are detached then. A record the File driver stores cannot join (ARCH-A007,
     * `getTransaction()` refuses it): call `deleteDraft()` first, on its own, then delete the record — after
     * a failure in between, the same click again finishes the job.
     *
     * Judged on the row as it is at that moment, under its lock: a send or a schedule begun in another
     * window is either refused there («kein Entwurf mehr») or came first and is refused here. The lock
     * holds until the outermost unit of work ends — keep it short.
     *
     * @throws \LogicException scheduled, sending, sent or closed, or a template — nothing deleted; the message is a German sentence for the operator
     */
    public function deleteDraft(int $newsletterId): void
    {
        NewsletterDrafts::create()->delete($newsletterId, templates: false);
    }

    /**
     * Every TEMPLATE («Als Vorlage speichern» in the backend), the newest first (F-24, additive to
     * contract v1) — a project finds the one it copies by its `title` and hands its `id` to
     * {@see draft()} as `$copyOf`. [] when there is none.
     *
     * @return list<NewsletterView>
     */
    public function templates(): array
    {
        /** @var NewsletterRepository $newsletters */
        $newsletters = $this->em->getRepository(Newsletter::class);
        $found       = [];
        foreach ($newsletters->templateIds() as $id) {
            $template = $newsletters->find($id);
            if ($template instanceof Newsletter) {
                $found[] = $template->view();
            }
        }

        return $found;
    }

    /**
     * What {@see draft()} copies for `$sourceKey` when `$copyOf` is null (F-24, additive): the newest
     * newsletter (by creation) of the source whose send has STARTED — the freeze claimed
     * (`sendStartedAt` set: sending, sent, aborted or closed after a send). A draft (also one taken
     * back from «geplant») and a template never count. null = none: `draft()` starts empty.
     */
    public function lastOfSource(string $sourceKey): ?NewsletterView
    {
        /** @var NewsletterRepository $newsletters */
        $newsletters = $this->em->getRepository(Newsletter::class);
        $id          = $newsletters->lastIdOfSource($sourceKey);
        $newsletter  = $id === null ? null : $newsletters->find($id);

        return $newsletter instanceof Newsletter ? $newsletter->view() : null;
    }

    /**
     * The address of a newsletter's WINDOW in the backend (F-17, stage 5 — additive to contract v1):
     * a project's page links its draft with it instead of a hard-coded path. Fetched (`data-window-open`
     * on a backend page) it opens the window over that page; followed as a plain link it is the same
     * window as a page. The backend screen checks the user's role (EDITOR) — the URL grants nothing.
     * Not checked whether the newsletter exists: an unknown id answers «nicht gefunden».
     */
    public static function windowUrl(int $newsletterId): string
    {
        return NewsletterLayout::BASE . '/edit?id=' . $newsletterId;
    }

    /**
     * The newsletters (not templates) of a source whose stored parameter `$parameter` holds `$value`
     * (F-17, stage 5 — additive): a project's job page shows «Entwurf vorhanden» and links it. The
     * stored value is the NORMALIZED one (addendum 4): a scalar parameter matches when it equals
     * `$value` as a string, a list parameter (`multiselect`, `list`) when it contains it. Every state,
     * the newest first; [] for an unknown source or nothing found.
     *
     * @return list<NewsletterView>
     */
    public function findBySource(string $sourceKey, string $parameter, string $value): array
    {
        /** @var NewsletterRepository $newsletters */
        $newsletters = $this->em->getRepository(Newsletter::class);
        $found       = [];
        foreach ($newsletters->idsOfSource($sourceKey) as $id) {
            $newsletter = $newsletters->find($id);
            if (!$newsletter instanceof Newsletter) {
                continue;
            }
            $stored = $newsletter->getSourceParameters()[$parameter] ?? null;
            $match  = is_array($stored)
                ? in_array($value, array_map(static fn($v): string => is_scalar($v) ? (string) $v : '', $stored), true)
                : (is_scalar($stored) && (is_bool($stored) ? ($stored ? '1' : '0') : (string) $stored) === $value);
            if ($match) {
                $found[] = $newsletter->view();
            }
        }

        return $found;
    }

    private function sending(): NewsletterSending
    {
        return $this->sending ??= NewsletterSending::create();
    }
}
