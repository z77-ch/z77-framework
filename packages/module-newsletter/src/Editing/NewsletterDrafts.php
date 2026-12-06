<?php

namespace Z77\Module\Newsletter\Editing;

use Z77\Core\DI;
use Z77\Module\Newsletter\Block\MailBlocks;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterExclusion;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\Mail\LiveList;
use Z77\Module\Newsletter\Mail\NewsletterRenderer;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\Repositories\NewsletterExclusionRepository;
use Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository;
use Z77\Module\Newsletter\Repositories\NewsletterRepository;
use Z77\Module\Newsletter\Source\RecipientSources;
use Z77\Module\Newsletter\Source\SubscriberSource;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Content\BlockSchemaValidator;
use Z77\Shared\Content\DocumentReferences;

/**
 * What the newsletter screens WRITE before a send (bauplan stage 5): new drafts (empty, «wie letzter
 * Newsletter», a copy of a newsletter or a template), the content and the recipients of a draft, a
 * manual exclusion, «Als Vorlage speichern», deleting a draft or a template. The send's own
 * operations are {@see \Z77\Module\Newsletter\Sending\NewsletterSending}'s.
 *
 * COPY is the one reuse mechanism (ADR-062 decision 3): the content (subject, preheader, blocks,
 * «Senden als»), the source, its parameters and the Art (`basis`) are copied as stored — the parameters unchecked (a
 * parameter the source no longer accepts — last week's delivery run — shows on the recipient tab and
 * blocks the send, it does not stop the copy); the manual exclusions and the test rows are NOT
 * copied (they belong to that send). A new newsletter's title is «<source label> <date>», a copy of
 * one row «<title> (Kopie)», a template keeps the title.
 *
 * Every write is the draft's alone: a scheduled or sent newsletter is refused by the entity
 * (`\LogicException`, the content is frozen from `scheduled` on).
 *
 * @internal the screens' service, not part of the project contract
 */
final class NewsletterDrafts
{
    public function __construct(
        private UnifiedEntityManager $em,
        private RecipientSources $sources,
        private MailBlocks $blocks,
        private ?DocumentReferences $documents = null,
    ) {
    }

    public static function create(?DocumentReferences $documents = null): self
    {
        $modules = DI::getModuleManager();

        return new self(DI::getUnifiedEntityManager(), RecipientSources::fromModules($modules), MailBlocks::fromModules($modules), $documents);
    }

    public function sources(): RecipientSources
    {
        return $this->sources;
    }

    public function blocks(): MailBlocks
    {
        return $this->blocks;
    }

    // ── new drafts ───────────────────────────────────────────────────────

    /** An empty draft of the built-in source «Abonnenten» (else the first source a module provides). */
    public function blank(string $actor, ?\DateTimeImmutable $now = null): Newsletter
    {
        $now    = $now ?? new \DateTimeImmutable();
        $key    = $this->sources->has(SubscriberSource::KEY) ? SubscriberSource::KEY : ($this->sources->keys()[0] ?? throw new \LogicException('No module provides a newsletter recipient source.'));
        $source = $this->sources->get($key);
        $draft  = new Newsletter($this->newTitle($key, $now), $key, NewsletterView::basisOfKind($source->kind()), $actor, $now);
        $this->em->persist($draft);
        $this->em->flush();

        return $draft;
    }

    /**
     * «Wie letzter Newsletter»: a copy of the newest newsletter whose send has STARTED (any source;
     * `NewsletterRepository::lastId()` — drafts and templates never, F-24), or an empty one.
     */
    public function likeLast(string $actor, ?\DateTimeImmutable $now = null): Newsletter
    {
        $last = $this->newsletters()->lastId();

        return $last === null ? $this->blank($actor, $now) : $this->copy($last, $actor, freshTitle: true, now: $now);
    }

    /**
     * A new DRAFT copied from $fromId (a newsletter in any state, or a template).
     *
     * @param bool $freshTitle «<source label> <date>» (a new newsletter from the last one or a template);
     *                         false = «<title> (Kopie)»
     * @throws \OutOfBoundsException no such newsletter
     */
    public function copy(int $fromId, string $actor, bool $freshTitle = false, ?\DateTimeImmutable $now = null): Newsletter
    {
        $now      = $now ?? new \DateTimeImmutable();
        $original = $this->find($fromId) ?? throw new \OutOfBoundsException("No newsletter {$fromId} to copy.");
        $title    = $freshTitle ? $this->newTitle($original->getSourceKey(), $now) : $original->getTitle() . ' (Kopie)';
        $draft    = $this->copyOf($original, $title, $actor, $now);
        $this->em->persist($draft);
        $this->em->flush();

        return $draft;
    }

    /**
     * «Als Vorlage speichern» (decision 3): a TEMPLATE copied from $fromId — the newsletter itself
     * stays as it is (a sent one stays sent, a draft stays a draft).
     *
     * @throws \OutOfBoundsException no such newsletter
     */
    public function saveAsTemplate(int $fromId, string $actor, ?\DateTimeImmutable $now = null): Newsletter
    {
        $now      = $now ?? new \DateTimeImmutable();
        $original = $this->find($fromId) ?? throw new \OutOfBoundsException("No newsletter {$fromId}.");
        $template = $this->copyOf($original, $original->getTitle(), $actor, $now);
        $template->markAsTemplate($actor, $now);
        $this->em->persist($template);
        $this->em->flush();

        return $template;
    }

    // ── a draft's content and recipients ─────────────────────────────────

    /**
     * The content of a draft as the window posts it: title, subject, preheader and the blocks (the
     * block editor's JSON). Each block is checked against its type's schema (`BlockSchemaValidator`
     * — required fields, select options, addresses, the picked photo); nothing is stored when one
     * is refused. Placeholders are NOT refused here — an unknown one blocks the SEND (ContentCheck),
     * the operator may save half-written text.
     *
     * @param mixed $blocks the decoded JSON (a list of `{type, key?, …fields}`)
     * @return list<string> German errors naming the block; [] = stored
     * @throws \LogicException the newsletter is no draft
     */
    public function saveContent(Newsletter $newsletter, string $title, string $subject, string $preheader, mixed $blocks, string $actor, ?\DateTimeImmutable $now = null): array
    {
        if ($newsletter->getState() !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException('Der Inhalt ist ab «geplant» eingefroren.');
        }
        if (!is_array($blocks) || !array_is_list($blocks)) {
            return ['Die Blöcke konnten nicht gelesen werden — bitte neu laden.'];
        }
        $errors    = [];
        $validator = new BlockSchemaValidator($this->documents, BlockSchemaValidator::documentIds($newsletter->getBlocks(), $this->schemas()));
        foreach ($blocks as $index => $block) {
            [$type, $data] = NewsletterRenderer::split($block);
            if (!$this->blocks->has($type)) {
                $errors[] = 'Block ' . ($index + 1) . ": unbekannter Blocktyp «{$type}».";
                continue;
            }
            $mailBlock = $this->blocks->get($type);
            array_push($errors, ...$validator->errors($data, $mailBlock->schema(), 'Block ' . ($index + 1) . ' (' . $mailBlock->label() . ')'));
        }
        if (trim($title) === '') {
            $errors[] = 'Der Titel fehlt.';
        }
        if ($errors !== []) {
            return $errors;
        }
        $now = $now ?? new \DateTimeImmutable();
        $newsletter->setTitle($title, $actor, $now);
        $newsletter->setContent($subject, $preheader, $blocks, $actor, $now);
        $this->em->persist($newsletter);
        $this->em->flush();

        return [];
    }

    /**
     * The recipients of a draft: the source, its parameters and the Art (`basis`), checked and the
     * parameters stored through {@see LiveList::saveParameters()} — the one place they are saved.
     *
     * `$parametersOf` names the source the parameter FIELDS were rendered for (the window's hidden
     * `_psource`, F-22 — the fields follow the source select before a save); null = the stored
     * source (a caller without the window). Fields of another source mean nothing to the chosen
     * one: another source then starts with its defaults (saved even when the defaults are refused —
     * its fields appear, as before F-22), the same source keeps its stored values. Parameters
     * rendered FOR a new source are checked before anything changes: refused → nothing stored.
     *
     * The Art follows the same rule ({@see basisFor()}): the posted `$basis` counts when the fields
     * were rendered for the chosen source; a source change without fitting fields sets the new
     * source's default (the mapping of its `kind()`); null = keep (or the default on a change). A
     * string that is none of the three is refused before anything changes.
     *
     * @param array<string, mixed> $parameters
     * @param string|null          $basis opt_in | customer | service as posted; null = not posted
     * @return list<string> German errors; [] = stored
     * @throws \LogicException the newsletter is no draft
     */
    public function saveRecipients(Newsletter $newsletter, string $sourceKey, array $parameters, string $actor, ?\DateTimeImmutable $now = null, ?string $parametersOf = null, ?string $basis = null): array
    {
        if ($newsletter->getState() !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException('Die Empfänger sind ab «geplant» eingefroren.');
        }
        if (!$this->sources->has($sourceKey)) {
            return ["Die Empfängerquelle «{$sourceKey}» gibt es nicht."];
        }
        if ($basis !== null && !in_array($basis, NewsletterView::BASES, true)) {
            return [self::unknownBasis($basis)];
        }
        $now     = $now ?? new \DateTimeImmutable();
        $source  = $this->sources->get($sourceKey);
        $changed = $sourceKey !== $newsletter->getSourceKey();
        $fitting = ($parametersOf ?? $newsletter->getSourceKey()) === $sourceKey;
        if (!$fitting && !$changed) {
            $parameters = $newsletter->getSourceParameters();   // the fields were another source's: the stored values stay
        }
        if ($changed && $fitting) {
            // The fields were the new source's: checked first, nothing changes when they are refused.
            $errors = (new BlockSchemaValidator())->errors($parameters, $source->parameters(), 'Empfänger');
            if ($errors !== []) {
                return $errors;
            }
        }
        $basis = self::basisFor($newsletter, $sourceKey, $source->kind(), $fitting, $basis);
        if ($changed) {
            $newsletter->changeSource($sourceKey, $basis, $actor, $now);
            if (!$fitting) {
                $parameters = [];   // a new source starts with its defaults
            }
        }
        $errors = LiveList::saveParameters($newsletter, $source, $parameters, $actor, $now);
        if ($errors === [] && !$changed) {
            $newsletter->setBasis($basis, $actor, $now);
        }
        if ($errors === [] || $changed) {
            $this->em->persist($newsletter);
            $this->em->flush();
        }

        return $errors;
    }

    /**
     * The «Senden» checkbox of a live-list row (decision 4): a manual exclusion kept by e-mail +
     * reference, applied by the live list and the freeze. Idempotent both ways.
     *
     * @throws \LogicException the newsletter is no draft
     */
    public function setExcluded(Newsletter $newsletter, string $email, string $reference, bool $excluded, string $actor, ?\DateTimeImmutable $now = null): void
    {
        if ($newsletter->getState() !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException('Die Empfänger sind ab «geplant» eingefroren.');
        }
        $id  = (int) $newsletter->getId();
        $row = $this->exclusions()->ofKey($id, $email, $reference);
        if ($excluded && $row === null) {
            $this->em->persist(new NewsletterExclusion($id, $email, $reference, $actor, $now ?? new \DateTimeImmutable()));
            $this->em->flush();
        } elseif (!$excluded && $row !== null) {
            $this->em->remove($row);
            $this->em->flush();
        }
    }

    /**
     * Deletes a DRAFT or a TEMPLATE with its manual exclusions and its test rows. A scheduled or sent
     * newsletter is never deleted (its recipients and their links stay — «Abschliessen» ends them).
     *
     * @throws \LogicException not a draft / template
     */
    public function delete(Newsletter $newsletter): void
    {
        if ($newsletter->getState() !== NewsletterView::STATE_DRAFT || $newsletter->getSendStartedAt() !== null) {
            throw new \LogicException('Nur ein Entwurf oder eine Vorlage kann gelöscht werden.');
        }
        $id = (int) $newsletter->getId();
        $this->exclusions()->removeOf($id);
        /** @var NewsletterRecipientRepository $recipients */
        $recipients = $this->em->getRepository(NewsletterRecipient::class);
        $recipients->removeTestRowsOf($id);
        $this->em->remove($newsletter);
        $this->em->flush();
    }

    // ── reads ────────────────────────────────────────────────────────────

    public function find(int $id): ?Newsletter
    {
        return $id > 0 ? $this->newsletters()->fresh($id) : null;
    }

    /** @return array<string, list<array<string, mixed>>> type => the block's schema, in declaration order */
    public function schemas(): array
    {
        $schemas = [];
        foreach ($this->blocks->types() as $type) {
            $schemas[$type] = $this->blocks->get($type)->schema();
        }

        return $schemas;
    }

    /** @return array<string, string> type => label, in declaration order (the editor's «+ Block» choice) */
    public function blockLabels(): array
    {
        $labels = [];
        foreach ($this->blocks->types() as $type) {
            $labels[$type] = $this->blocks->get($type)->label();
        }

        return $labels;
    }

    /** @return array<string, string> source key => label (the recipient tab's select) */
    public function sourceLabels(): array
    {
        $labels = [];
        foreach ($this->sources->keys() as $key) {
            $labels[$key] = $this->sources->get($key)->label();
        }

        return $labels;
    }

    /**
     * The Art a draft gets for the chosen source (the save and the tab's preview, F-22): the posted
     * `$posted` when the fields were rendered for that source (`$fitting`), else — or when nothing
     * was posted — the stored Art for the stored source, the default of a new one (the mapping of
     * its `kind()`: «in doubt advertising», decision 13). `$posted` must be one of the three.
     */
    public static function basisFor(Newsletter $newsletter, string $sourceKey, string $sourceKind, bool $fitting, ?string $posted): string
    {
        $kept = $sourceKey === $newsletter->getSourceKey() ? $newsletter->getBasis() : NewsletterView::basisOfKind($sourceKind);

        return $fitting && $posted !== null ? $posted : $kept;
    }

    /** «Die Art «x» gibt es nicht.» — a posted Art that is none of the three. */
    public static function unknownBasis(string $basis): string
    {
        return "Die Art «{$basis}» gibt es nicht.";
    }

    // ── internals ────────────────────────────────────────────────────────

    private function copyOf(Newsletter $original, string $title, string $actor, \DateTimeImmutable $now): Newsletter
    {
        $key  = $original->getSourceKey();
        $copy = new Newsletter($title, $key, $original->getBasis(), $actor, $now);   // the Art is the original's (a copy is the same mail)
        $copy->setContent($original->getSubject(), $original->getPreheader(), $original->getBlocks(), $actor, $now);
        $copy->setSender($original->getSenderUserId(), $original->getSenderName(), $original->getSenderEmail(), $actor, $now);
        $copy->setSourceParameters($original->getSourceParameters(), $actor, $now);

        return $copy;
    }

    private function newTitle(string $sourceKey, \DateTimeImmutable $now): string
    {
        $label = $this->sources->has($sourceKey) ? $this->sources->get($sourceKey)->label() : 'Newsletter';

        return $label . ' ' . $now->format('d.m.Y');
    }

    private function newsletters(): NewsletterRepository
    {
        return $this->em->getRepository(Newsletter::class);
    }

    private function exclusions(): NewsletterExclusionRepository
    {
        return $this->em->getRepository(NewsletterExclusion::class);
    }
}
