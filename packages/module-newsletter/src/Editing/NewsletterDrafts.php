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
 * Newsletter», a copy of a newsletter or a template — built in memory, written by the first
 * «Speichern» through {@see createFrom()}), the content and the recipients of a draft, a manual
 * exclusion, «Als Vorlage speichern», deleting a draft or a template. The send's own operations are
 * {@see \Z77\Module\Newsletter\Sending\NewsletterSending}'s.
 *
 * COPY is the one reuse mechanism (ADR-062 decision 3): the content (subject, preheader, blocks),
 * the source, its parameters and the Art (`basis`) are copied as stored — the parameters unchecked (a
 * parameter the source no longer accepts — last week's delivery run — shows on the recipient tab and
 * blocks the send, it does not stop the copy); the manual exclusions and the test rows are NOT
 * copied (they belong to that send), and neither is «Senden als» — whoever sends the copy signs it,
 * chosen in the send dialog (NEWSLETTER-SENDER-001, owner 2026-12-07). «Werbung an Kunden» becomes «Werbung
 * mit Einwilligung» in every copy, and a copy of a newsletter of a removed source takes the marketing
 * records ({@see copyOf()}). A new newsletter's title is «<source label> <date>», a copy of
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
    //
    // A new newsletter is written only on its first «Speichern» (owner 2026-12-08, «Weg 1»): the
    // window opens on a TRANSIENT draft built here (never persisted — the entity manager does not
    // know it) and the POST hands the same build to {@see createFrom()}, which checks the content
    // AND the recipients first and then writes ONCE. `Newsletters::draft()` (project code) is not
    // this path — it creates at once on purpose.

    /** An empty draft of the built-in source «Marketing-Datensätze» (else the first source a module provides) — not written. */
    public function buildBlank(string $actor, ?\DateTimeImmutable $now = null): Newsletter
    {
        $now    = $now ?? new \DateTimeImmutable();
        $key    = $this->sources->has(SubscriberSource::KEY) ? SubscriberSource::KEY : ($this->sources->keys()[0] ?? throw new \LogicException('No module provides a newsletter recipient source.'));
        $source = $this->sources->get($key);

        return new Newsletter($this->newTitle($key, $now), $key, NewsletterView::basisOfKind($source->kind()), $actor, $now);
    }

    /**
     * «Wie letzter Newsletter»: the newest newsletter whose send has STARTED (any source;
     * `NewsletterRepository::lastId()` — drafts and templates never, F-24), null = none (the
     * window then starts empty). The window copies it with {@see buildCopy()} and a fresh title.
     */
    public function lastId(): ?int
    {
        return $this->newsletters()->lastId();
    }

    /**
     * A new DRAFT copied from $fromId (a newsletter in any state, or a template) — not written.
     *
     * @param bool $freshTitle «<source label> <date>» (a new newsletter from the last one or a template);
     *                         false = «<title> (Kopie)»
     * @throws \OutOfBoundsException no such newsletter
     */
    public function buildCopy(int $fromId, string $actor, bool $freshTitle = false, ?\DateTimeImmutable $now = null): Newsletter
    {
        $now      = $now ?? new \DateTimeImmutable();
        $original = $this->find($fromId) ?? throw new \OutOfBoundsException("No newsletter {$fromId} to copy.");
        $title    = $freshTitle ? $this->newTitle($this->sourceOfCopy($original), $now) : $original->getTitle() . ' (Kopie)';

        return $this->copyOf($original, $title, $actor, $now);
    }

    /**
     * The first «Speichern» of a new newsletter: $draft is the transient build the window was opened
     * from ({@see buildBlank()} / {@see buildCopy()}, built again for the POST — its blocks name the
     * documents already referenced, so a copied photo is not checked again). The content is checked
     * as {@see saveContent()} does, the recipients as {@see saveRecipients()} does — BOTH before
     * anything is written; then ONE persist + flush. A refusal writes nothing (the draft may have
     * been changed in memory: build it again to show the window).
     *
     * One exception, the same as a stored draft's save: the source changed while the parameter
     * fields were the OLD source's (no script) — the new source starts with its defaults and the
     * newsletter is written even when those defaults are refused (its fields appear on the tab).
     *
     * @param mixed                $blocks     the decoded JSON of the block editor
     * @param array<string, mixed> $parameters the parameter fields as posted
     * @return list<string> German errors; [] = written ($draft has its id now)
     * @throws \LogicException $draft is already stored
     */
    public function createFrom(Newsletter $draft, string $title, string $subject, string $preheader, mixed $blocks, string $sourceKey, array $parameters, string $actor, ?\DateTimeImmutable $now = null, ?string $parametersOf = null, ?string $basis = null): array
    {
        if ($draft->getId() !== null) {
            throw new \LogicException('createFrom() takes a newsletter that is not stored yet.');
        }
        $errors = $this->contentErrors($draft, $title, $blocks);
        if ($errors !== []) {
            return $errors;
        }
        $now       = $now ?? new \DateTimeImmutable();
        $toDefault = $sourceKey !== $draft->getSourceKey() && ($parametersOf ?? $draft->getSourceKey()) !== $sourceKey;
        [$errors, $applied] = $this->applyRecipients($draft, $sourceKey, $parameters, $actor, $now, $parametersOf, $basis);
        if ($errors !== [] && !($toDefault && $applied)) {
            return $errors;
        }
        $draft->setTitle($title, $actor, $now);
        $draft->setContent($subject, $preheader, $blocks, $actor, $now);
        $this->em->persist($draft);
        $this->em->flush();

        return [];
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
        $errors = $this->contentErrors($newsletter, $title, $blocks);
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
     * string that is no Art is refused before anything changes.
     *
     * @param array<string, mixed> $parameters
     * @param string|null          $basis opt_in | service as posted; null = not posted
     * @return list<string> German errors; [] = stored
     * @throws \LogicException the newsletter is no draft
     */
    public function saveRecipients(Newsletter $newsletter, string $sourceKey, array $parameters, string $actor, ?\DateTimeImmutable $now = null, ?string $parametersOf = null, ?string $basis = null): array
    {
        if ($newsletter->getState() !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException('Die Empfänger sind ab «geplant» eingefroren.');
        }
        [$errors, $applied] = $this->applyRecipients($newsletter, $sourceKey, $parameters, $actor, $now ?? new \DateTimeImmutable(), $parametersOf, $basis);
        if ($applied) {
            $this->em->persist($newsletter);
            $this->em->flush();
        }

        return $errors;
    }

    /**
     * The «Senden» checkbox of a live-list row (decision 4; the shared selection checkbox since
     * 2026-12-09, a switch before): a manual exclusion kept by e-mail + reference, applied by the
     * live list and the freeze. Idempotent both ways.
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
     * «Alle auswählen» of the live list (owner 2026-12-09): {@see setExcluded()} for many candidates
     * in ONE write — the candidates the CALLER computed on the server (the stored newsletter's live
     * list narrowed by the list's search; never a list of addresses from the client). The caller
     * leaves the locked ones out (a source's own reason, the Sperrliste, the Art — only a candidate
     * that is included or excluded by hand can change). Idempotent: a candidate already in the wanted
     * state is not touched.
     *
     * @param list<\Z77\Module\Newsletter\Source\RecipientCandidate> $candidates
     * @return int how many changed
     * @throws \LogicException the newsletter is no draft
     */
    public function setExcludedAll(Newsletter $newsletter, array $candidates, bool $excluded, string $actor, ?\DateTimeImmutable $now = null): int
    {
        if ($newsletter->getState() !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException('Die Empfänger sind ab «geplant» eingefroren.');
        }
        $id   = (int) $newsletter->getId();
        $rows = [];
        foreach ($this->exclusions()->findBy(['newsletterId' => $id]) as $row) {
            if ($row instanceof NewsletterExclusion) {
                $rows[$row->getEmail() . "\n" . $row->getReference()] = $row;
            }
        }
        $now   ??= new \DateTimeImmutable();
        $changed = 0;
        foreach ($candidates as $candidate) {
            $key = $candidate->dedupeKey();
            if ($excluded && !isset($rows[$key])) {
                $rows[$key] = new NewsletterExclusion($id, $candidate->email, $candidate->reference, $actor, $now);
                $this->em->persist($rows[$key]);
                $changed++;
            } elseif (!$excluded && isset($rows[$key])) {
                $this->em->remove($rows[$key]);
                unset($rows[$key]);
                $changed++;
            }
        }
        if ($changed > 0) {
            $this->em->flush();
        }

        return $changed;
    }

    /**
     * Deletes a DRAFT or a TEMPLATE with its test rows and its manual exclusions — the ONE delete rule,
     * of the screens and of {@see \Z77\Module\Newsletter\Newsletters::deleteDraft()}. A scheduled or sent
     * newsletter is never deleted (its recipients and their links stay — «Abschliessen» ends them).
     * One that is already gone is no error.
     *
     * One unit of work (inside an open one it joins), judged on the row as it is NOW, under its lock: a
     * send or a schedule of another window either waits and finds no draft any more, or came first and
     * the deletion is refused. LOCK ORDER: the newsletter's row first, as the freeze takes it; then the
     * recipient rows before the exclusions, as the deletion of a contact does (`NewsletterContactUsage`).
     *
     * @param bool $templates false = a template is refused too
     * @throws \LogicException not a draft / template — nothing deleted, an open unit of work rolls back as a whole
     */
    public function delete(int $id, bool $templates = true): void
    {
        $this->em->getTransaction(Newsletter::class)->run(function () use ($id, $templates): void {
            $newsletter = $this->newsletters()->locked($id);
            if ($newsletter === null) {
                return;
            }
            if ($newsletter->getState() !== NewsletterView::STATE_DRAFT || $newsletter->getSendStartedAt() !== null || (!$templates && $newsletter->isTemplate())) {
                throw new \LogicException($templates ? 'Nur ein Entwurf oder eine Vorlage kann gelöscht werden.' : 'Nur ein Entwurf kann gelöscht werden.');
            }
            /** @var NewsletterRecipientRepository $recipients */
            $recipients = $this->em->getRepository(NewsletterRecipient::class);
            $recipients->removeTestRowsOf($id);
            $this->exclusions()->removeOf($id);
            $this->em->remove($newsletter);
            $this->em->flush();
        });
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

    /** @return array<string, string> type => the block's one sentence, only the types that have one ({@see \Z77\Module\Newsletter\Block\DescribesBlock}) */
    public function blockDescriptions(): array
    {
        $descriptions = [];
        foreach ($this->blocks->types() as $type) {
            $descriptions[$type] = $this->blocks->description($type);
        }

        return array_filter($descriptions, static fn(string $text): bool => $text !== '');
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
     * The labels of {@see sourceLabels()} and of the sources the framework had once — to NAME the source of a
     * newsletter that is there already, never to offer it.
     *
     * @return array<string, string>
     */
    public function historyLabels(): array
    {
        return $this->sourceLabels() + RecipientSources::REMOVED;
    }

    /**
     * The Art a draft gets for the chosen source (the save and the tab's preview, F-22): the posted
     * `$posted` when the fields were rendered for that source (`$fitting`), else — or when nothing
     * was posted — the stored Art for the stored source, the default of a new one (the mapping of
     * its `kind()`: «in doubt advertising», decision 13). «Werbung an Kunden», stored or posted by a window
     * opened before ADR-063, becomes «Werbung mit Einwilligung». `$posted` must be a known Art.
     */
    public static function basisFor(Newsletter $newsletter, string $sourceKey, string $sourceKind, bool $fitting, ?string $posted): string
    {
        $kept = $sourceKey === $newsletter->getSourceKey() ? $newsletter->getBasis() : NewsletterView::basisOfKind($sourceKind);

        return NewsletterView::writableBasis($fitting && $posted !== null ? $posted : $kept);
    }

    /** «Die Art «x» gibt es nicht.» — a posted Art that is none. */
    public static function unknownBasis(string $basis): string
    {
        return "Die Art «{$basis}» gibt es nicht.";
    }

    /**
     * What a save refuses in $blocks, with its place: block index ⇒ its faults, as the block editor
     * shows them at the field (`partials/blockEditor` `faults`). The documents $newsletter already
     * references are not checked again. The texts of {@see saveContent()} are made from it.
     *
     * @param list<mixed> $blocks
     * @return array<int, list<array{field?: string, row?: int, sub?: string, message: string, text: string}>>
     */
    public function blockFaults(Newsletter $newsletter, array $blocks): array
    {
        $found     = [];
        $validator = new BlockSchemaValidator($this->documents, BlockSchemaValidator::documentIds($newsletter->getBlocks(), $this->schemas()));
        foreach ($blocks as $index => $block) {
            [$type, $data] = NewsletterRenderer::split($block);
            $faults = $this->blocks->has($type)
                ? $validator->faults($data, $this->blocks->get($type)->schema())
                : [['message' => 'Unbekannter Blocktyp.', 'text' => "unbekannter Blocktyp «{$type}»."]];
            if ($faults !== []) {
                $found[$index] = $faults;
            }
        }

        return $found;
    }

    // ── internals ────────────────────────────────────────────────────────

    /**
     * The content check of {@see saveContent()} and {@see createFrom()}: each block against its
     * type's schema ({@see blockFaults()}), the title.
     *
     * @return list<string>
     */
    private function contentErrors(Newsletter $newsletter, string $title, mixed $blocks): array
    {
        if (!is_array($blocks) || !array_is_list($blocks)) {
            return ['Die Blöcke konnten nicht gelesen werden — bitte neu laden.'];
        }
        $errors = [];
        foreach ($this->blockFaults($newsletter, $blocks) as $index => $faults) {
            [$type] = NewsletterRenderer::split($blocks[$index]);
            $where  = 'Block ' . ($index + 1) . ($this->blocks->has($type) ? ' (' . $this->blocks->get($type)->label() . ')' : '');
            foreach ($faults as $fault) {
                $errors[] = $where . ': ' . $fault['text'];
            }
        }
        if (trim($title) === '') {
            $errors[] = 'Der Titel fehlt.';
        }

        return $errors;
    }

    /**
     * The recipient rule of {@see saveRecipients()} and {@see createFrom()}, applied to $newsletter
     * IN MEMORY — the caller writes. `applied` = the newsletter holds what is to be written: no
     * error, or a source change whose new source starts with (refused) defaults.
     *
     * @param array<string, mixed> $parameters
     * @return array{0: list<string>, 1: bool} errors, applied
     */
    private function applyRecipients(Newsletter $newsletter, string $sourceKey, array $parameters, string $actor, \DateTimeImmutable $now, ?string $parametersOf, ?string $basis): array
    {
        if (!$this->sources->has($sourceKey)) {
            return [[RecipientSources::unknown($sourceKey)], false];
        }
        if ($basis !== null && !in_array($basis, NewsletterView::BASES, true)) {
            return [[self::unknownBasis($basis)], false];
        }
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
                return [$errors, false];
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

        return [$errors, $errors === [] || $changed];
    }

    /**
     * The Art is the original's (a copy is the same mail). A removed source becomes the marketing records
     * (ADR-063 decision 13): «Kontakte» with its Rolle and Gruppe — the same people —, «Members» without a filter
     * and as ADVERTISING whatever it was: a notice to the members must not become one to everybody.
     */
    private function copyOf(Newsletter $original, string $title, string $actor, \DateTimeImmutable $now): Newsletter
    {
        $key     = $this->sourceOfCopy($original);
        $members = $key !== $original->getSourceKey() && $original->getSourceKey() === 'members';
        $copy    = new Newsletter($title, $key, $members ? NewsletterView::BASIS_OPT_IN : $original->getBasis(), $actor, $now);
        $copy->setContent($original->getSubject(), $original->getPreheader(), $original->getBlocks(), $actor, $now);
        $copy->setSourceParameters($members ? [] : $original->getSourceParameters(), $actor, $now);

        return $copy;
    }

    /** The source a copy starts with: the original's, or the marketing records for one the framework has removed. */
    private function sourceOfCopy(Newsletter $original): string
    {
        $key = $original->getSourceKey();

        return !$this->sources->has($key) && isset(RecipientSources::REMOVED[$key]) && $this->sources->has(SubscriberSource::KEY) ? SubscriberSource::KEY : $key;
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
