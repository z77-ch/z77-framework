<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterExclusion;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Repositories\NewsletterExclusionRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * What the FRAMEWORK excludes from a source's list (ADR-062 decisions 4 and 13) — the one rule the
 * live list of a draft, its counts and warnings, and the freeze apply alike (stage 3):
 *
 *   - a MANUAL exclusion of the draft (`newsletter_exclusion`, by e-mail + reference) →
 *     «manuell ausgeschlossen»;
 *   - the SUPPRESSION list: `undeliverable` for every kind → «Adresse gesperrt (unzustellbar)»,
 *     `unsubscribed` for `marketing` only → «abgemeldet».
 *
 * A candidate the source already excluded keeps the source's reason (addendum 6: it is final).
 * The candidate stays in the list with its reason — the operator sees why, it does not vanish.
 * The suppression is re-checked per recipient when the job renders it ({@see suppressionReasons()}).
 *
 * @internal
 */
final class Exclusions
{
    public const MANUAL        = 'manuell ausgeschlossen';
    public const UNSUBSCRIBED  = 'abgemeldet';
    public const UNDELIVERABLE = 'Adresse gesperrt (unzustellbar)';

    public function __construct(private UnifiedEntityManager $em)
    {
    }

    /**
     * The candidates with the framework's exclusions applied, in the same order.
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
        $suppressed = $this->suppressionReasons(array_map(static fn(RecipientCandidate $c): string => $c->email, $candidates), $newsletter->getKind());

        $out = [];
        foreach ($candidates as $candidate) {
            $reason = $candidate->excludedReason
                ?? (isset($manual[$candidate->dedupeKey()]) ? self::MANUAL : null)
                ?? ($suppressed[mb_strtolower(trim($candidate->email))] ?? null);
            $out[] = $reason === $candidate->excludedReason ? $candidate : new RecipientCandidate(
                email: $candidate->email,
                name: $candidate->name,
                language: $candidate->language,
                reference: $candidate->reference,
                values: $candidate->values,
                excludedReason: $reason,
            );
        }

        return $out;
    }

    /**
     * The addresses the suppression list keeps away from a newsletter of $kind, with the reason
     * the operator reads.
     *
     * @param list<string> $emails
     * @return array<string, string> lower-cased e-mail => «abgemeldet» | «Adresse gesperrt (unzustellbar)»
     */
    public function suppressionReasons(array $emails, string $kind): array
    {
        /** @var NewsletterSuppressionRepository $suppressions */
        $suppressions = $this->em->getRepository(NewsletterSuppression::class);
        $out = [];
        foreach ($suppressions->reasonsFor($emails) as $email => $reason) {
            if ($reason === NewsletterSuppression::REASON_UNDELIVERABLE) {
                $out[$email] = self::UNDELIVERABLE;
            } elseif ($kind === RecipientSource::MARKETING) {
                $out[$email] = self::UNSUBSCRIBED;   // decision 13: unsubscribed keeps marketing away only
            }
        }

        return $out;
    }
}
