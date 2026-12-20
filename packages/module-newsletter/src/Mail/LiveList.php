<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\Source\ChecksParameters;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Module\Newsletter\Source\RecipientSources;
use Z77\Shared\Content\BlockSchemaValidator;

/**
 * The recipient list of a newsletter as the SEND would take it (ADR-062 decision 4) — the ONE
 * computation behind the live list of a draft, its counts and empty-placeholder warnings, the
 * preview's «Vorschau als …», the test mail AND the freeze (stage 3):
 *
 * ```text
 * the marketing records reconciled with the addresses that have one (ADR-063 decision 6)
 *   → the source asked now, with its parameters NORMALIZED (addendum 4)
 *   → deduplicated by lower-cased e-mail + reference (the first one wins — one row per key)
 *   → THE GATE ({@see Exclusions}: manual exclusions of the draft, the suppression list, the marketing
 *     record of the address — no record, no mail; advertising only with its yes) — when an Exclusions is given
 * ```
 *
 * The reconciliation ({@see MarketingRecords::reconcile()}) is HERE because there is no other way to a
 * recipient list: an address that came in a second ago has its record. It writes only what changed —
 * also in a GET —, and when it fails the list fails; a shorter list is never sent.
 *
 * Candidates keep their order; an excluded one stays in the list with its reason. Without an
 * {@see Exclusions} and {@see MarketingRecords} (a harness without a database) only the source and the dedupe apply.
 *
 * {@see problems()} is the source's own check of its parameters (`ChecksParameters`, addendum 2) —
 * blocking for the send dialog and for a scheduled send at its due time.
 *
 * @internal
 */
final class LiveList
{
    public function __construct(
        private RecipientSources $sources,
        private ?Exclusions $exclusions = null,
        private ?MarketingRecords $records = null,
    ) {
    }

    /**
     * @return list<RecipientCandidate>
     * @throws \OutOfBoundsException no module provides the newsletter's source
     * @throws \Throwable            whatever the source or an address provider throws («Empfängerliste konnte nicht berechnet werden: …»)
     */
    public function candidates(Newsletter $newsletter): array
    {
        $source = $this->sources->get($newsletter->getSourceKey());
        $this->records?->reconcile();
        $out    = [];
        $seen   = [];
        foreach ($source->recipients(self::parameters($source, $newsletter)) as $candidate) {
            if (!$candidate instanceof RecipientCandidate) {
                throw new \UnexpectedValueException('The source ' . $source::class . ' yielded ' . get_debug_type($candidate) . ', not a ' . RecipientCandidate::class . '.');
            }
            if (isset($seen[$candidate->dedupeKey()])) {
                continue;   // one address with the same reference twice: one recipient
            }
            $seen[$candidate->dedupeKey()] = true;
            $out[] = $candidate;
        }

        return $this->exclusions?->apply($newsletter, $out) ?? $out;
    }

    /**
     * The source's own problems with the newsletter's parameters (`ChecksParameters`, ADR-062
     * addendum 2), called with the NORMALIZED parameters and the newsletter's id (null for a newsletter
     * that is no row yet); [] for a source without the interface.
     * A throw is reported like a throw of `recipients()`.
     *
     * @return list<string> German, blocking
     * @throws \OutOfBoundsException no module provides the newsletter's source
     */
    public function problems(Newsletter $newsletter): array
    {
        $source = $this->sources->get($newsletter->getSourceKey());
        if (!$source instanceof ChecksParameters) {
            return [];
        }
        try {
            return array_values(array_map('strval', $source->problems(self::parameters($source, $newsletter), $newsletter->getId())));
        } catch (\Throwable $e) {
            return [self::failure($e)];
        }
    }

    /** «Empfängerliste konnte nicht berechnet werden: …» — the reading of a source that throws. */
    public static function failure(\Throwable $e): string
    {
        return 'Empfängerliste konnte nicht berechnet werden: ' . $e->getMessage();
    }

    /** The first candidate the send would include (no excluded reason), else the first one, else null. */
    public static function first(array $candidates): ?RecipientCandidate
    {
        foreach ($candidates as $candidate) {
            if ($candidate->excludedReason === null) {
                return $candidate;
            }
        }

        return $candidates[0] ?? null;
    }

    /**
     * The name of a candidate that stays the same when the list is computed again: a hash of its dedupe
     * key (e-mail + reference), so no address stands in a URL. Its place in the list is no name — an
     * address more or less, and the same place is somebody else.
     */
    public static function keyOf(RecipientCandidate $candidate): string
    {
        return substr(hash('sha256', $candidate->dedupeKey()), 0, 24);
    }

    /** The candidate {@see keyOf()} names, null = it is not in this list. @param list<RecipientCandidate> $candidates */
    public static function byKey(array $candidates, string $key): ?RecipientCandidate
    {
        foreach ($candidates as $candidate) {
            if (self::keyOf($candidate) === $key) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param list<RecipientCandidate> $candidates @return int how many the send would include */
    public static function included(array $candidates): int
    {
        return count(array_filter($candidates, static fn(RecipientCandidate $c): bool => $c->excludedReason === null));
    }

    /** The stored parameter values as the source receives them (ADR-062 addendum 4). */
    public static function parameters(RecipientSource $source, Newsletter $newsletter): array
    {
        return BlockSchemaValidator::normalize($source->parameters(), $newsletter->getSourceParameters());
    }

    /**
     * THE place source parameters are SAVED on a draft (bauplan stage 3, from the consuming
     * project's feedback) — `Newsletters::draft()` and the recipient card (stage 5) both call it:
     * checked against the source's `parameters()` schema with the kernel `BlockSchemaValidator`
     * (required, select / multiselect against `options`, date, …), stored NORMALIZED (unknown keys
     * dropped, a missing key its default); nothing is stored when the schema refuses. Persisting is
     * the caller's (the entity is changed, not flushed).
     *
     * @return list<string> German errors; [] = stored
     * @throws \LogicException the newsletter is no draft
     */
    public static function saveParameters(Newsletter $newsletter, RecipientSource $source, array $values, string $actor, \DateTimeImmutable $now): array
    {
        $schema = $source->parameters();
        $errors = (new BlockSchemaValidator())->errors($values, $schema, 'Empfänger');
        if ($errors === []) {
            $newsletter->setSourceParameters(BlockSchemaValidator::normalize($schema, $values), $actor, $now);
        }

        return $errors;
    }
}
