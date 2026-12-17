<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterExclusion;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Repositories\NewsletterExclusionRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * THE GATE: who of a source's list gets the newsletter (ADR-063 decisions 10–12; ADR-062 decisions 4
 * and 13) — for EVERY source, the project's own included, by the candidate's ADDRESS:
 *
 *   | the address                        | advertising                 | notice («Mitteilung»)     |
 *   |------------------------------------|-----------------------------|---------------------------|
 *   | has no marketing record            | «kein Marketing-Datensatz»  | «kein Marketing-Datensatz»|
 *   | was never asked                    | «Werbung nicht eingeschaltet» | gets it                 |
 *   | said no (record or suppression list) | «abgemeldet»              | gets it                   |
 *   | is undeliverable (suppression list) | «unzustellbar»             | «unzustellbar»            |
 *   | said yes                           | gets it                     | gets it                   |
 *
 * Advertising = the newsletter's derived `kind` is `marketing` — also a stored «Werbung an Kunden»
 * (`customer`). What the source claims (`RecipientCandidate::$basis`) is not read.
 *
 * One reason per candidate, in this order: the source's own (final) → a manual exclusion of the draft
 * (`newsletter_exclusion`, by e-mail + reference) → the suppression list → the record. The candidate stays
 * in the list with its reason — the operator sees why, it does not vanish.
 *
 * {@see refusals()} is asked again for every recipient when the job renders it, and before a mail is sent
 * again: an answer given after the freeze counts.
 *
 * @internal
 */
final class Exclusions
{
    public const MANUAL        = 'manuell ausgeschlossen';
    public const UNSUBSCRIBED  = 'abgemeldet';
    public const UNDELIVERABLE = 'unzustellbar';
    public const NO_RECORD     = 'kein Marketing-Datensatz';
    public const NOT_ASKED     = 'Werbung nicht eingeschaltet';

    public function __construct(private UnifiedEntityManager $em)
    {
    }

    /**
     * The candidates with the exclusions applied, in the same order.
     *
     * @param list<RecipientCandidate> $candidates
     * @return list<RecipientCandidate>
     */
    public function apply(Newsletter $newsletter, array $candidates): array
    {
        if ($candidates === []) {
            return [];
        }
        /** @var NewsletterExclusionRepository $exclusions */
        $exclusions = $this->em->getRepository(NewsletterExclusion::class);
        $manual     = $newsletter->getId() !== null ? $exclusions->keysOf((int) $newsletter->getId()) : [];
        $refused    = $this->refusals(array_map(static fn(RecipientCandidate $c): string => $c->email, $candidates), $newsletter->getKind());

        $out = [];
        foreach ($candidates as $candidate) {
            $reason = $candidate->excludedReason
                ?? (isset($manual[$candidate->dedupeKey()]) ? self::MANUAL : null)
                ?? ($refused[self::key($candidate->email)] ?? null);
            $out[] = $reason === $candidate->excludedReason ? $candidate : new RecipientCandidate(
                email: $candidate->email,
                name: $candidate->name,
                language: $candidate->language,
                reference: $candidate->reference,
                values: $candidate->values,
                excludedReason: $reason,
                basis: $candidate->basis,
            );
        }

        return $out;
    }

    /**
     * The addresses that do NOT get a newsletter of $kind, each with the reason the operator reads: the
     * suppression list, then the address's marketing record. An address missing in the answer gets it.
     *
     * The addresses are compared as PHP writes them in lower case. Where the database holds two spellings for
     * one address (an accent) this finds no record — such a candidate gets nothing.
     *
     * @param list<string> $emails
     * @param string       $kind `marketing` | `service`
     * @return array<string, string> lower-cased e-mail => reason
     */
    public function refusals(array $emails, string $kind): array
    {
        /** @var NewsletterSuppressionRepository $suppressions */
        $suppressions = $this->em->getRepository(NewsletterSuppression::class);
        /** @var NewsletterSubscriberRepository $records */
        $records      = $this->em->getRepository(NewsletterSubscriber::class);
        $listed       = $suppressions->reasonsFor($emails);
        $states       = $records->statesOf($emails);
        $advertising  = $kind !== RecipientSource::SERVICE;   // in doubt advertising (ADR-062 decision 13)

        $out = [];
        foreach ($emails as $email) {
            $key   = self::key($email);
            $on    = $listed[$key] ?? null;
            $state = $states[$key] ?? null;
            $reason = match (true) {
                $on === NewsletterSuppression::REASON_UNDELIVERABLE   => self::UNDELIVERABLE,
                $on !== null && $advertising                          => self::UNSUBSCRIBED,
                $state === null                                       => self::NO_RECORD,
                !$advertising,
                $state === NewsletterSubscriber::STATE_ACTIVE         => null,
                $state === NewsletterSubscriber::STATE_UNSUBSCRIBED   => self::UNSUBSCRIBED,
                default                                               => self::NOT_ASKED,
            };
            if ($reason !== null) {
                $out[$key] = $reason;
            }
        }

        return $out;
    }

    private static function key(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
