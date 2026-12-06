<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterExclusion;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\Repositories\NewsletterExclusionRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * What the FRAMEWORK excludes from a source's list (ADR-062 decisions 4 and 13, addendum
 * 2026-12-06 (2)) — the one rule the live list of a draft, its counts and warnings, and the freeze
 * apply alike (stage 3):
 *
 *   - a MANUAL exclusion of the draft (`newsletter_exclusion`, by e-mail + reference) →
 *     «manuell ausgeschlossen»;
 *   - the SUPPRESSION list: `undeliverable` for every kind → «Adresse gesperrt (unzustellbar)»,
 *     `unsubscribed` for `marketing` only → «abgemeldet» (`marketing` = both advertising Arten,
 *     `opt_in` and `customer` — the derived kind);
 *   - the BASIS (the accept rule, D2): a candidate ranks `none` 0 < `customer` 1 < `opt_in` 2, the
 *     newsletter's Art needs 2 (`opt_in`), 1 (`customer`) or 0 (`service`); a candidate below it →
 *     «keine Einwilligung» (an `opt_in` newsletter) or «keine Kundenbeziehung» (`customer`) — so one
 *     newsletter shows at most one of the two.
 *
 * One reason per candidate, in this precedence (R2): the source's own reason (addendum 6: it is
 * final) → manual → suppression → basis. The candidate stays in the list with its reason — the
 * operator sees why, it does not vanish. The suppression is re-checked per recipient when the job
 * renders it ({@see suppressionReasons()}); the basis is not (it is part of the frozen list).
 *
 * @internal
 */
final class Exclusions
{
    public const MANUAL        = 'manuell ausgeschlossen';
    public const UNSUBSCRIBED  = 'abgemeldet';
    public const UNDELIVERABLE = 'Adresse gesperrt (unzustellbar)';
    public const NO_CONSENT    = 'keine Einwilligung';
    public const NO_CUSTOMER   = 'keine Kundenbeziehung';

    /** What a candidate's basis is worth, and what a newsletter's Art needs (D2 as one rank). */
    private const RANK  = [RecipientCandidate::BASIS_NONE => 0, RecipientCandidate::BASIS_CUSTOMER => 1, RecipientCandidate::BASIS_OPT_IN => 2];
    private const NEEDS = [NewsletterView::BASIS_SERVICE => 0, NewsletterView::BASIS_CUSTOMER => 1, NewsletterView::BASIS_OPT_IN => 2];

    public function __construct(private UnifiedEntityManager $em)
    {
    }

    /**
     * The candidates with the framework's exclusions applied, in the same order.
     *
     * @param list<RecipientCandidate> $candidates
     * @param string                   $sourceKind the source's kind() — the basis of a candidate that states none
     * @return list<RecipientCandidate>
     */
    public function apply(Newsletter $newsletter, array $candidates, string $sourceKind): array
    {
        if ($candidates === []) {
            return [];
        }
        /** @var NewsletterExclusionRepository $exclusions */
        $exclusions = $this->em->getRepository(NewsletterExclusion::class);
        $manual     = $newsletter->getId() !== null ? $exclusions->keysOf((int) $newsletter->getId()) : [];
        $suppressed = $this->suppressionReasons(array_map(static fn(RecipientCandidate $c): string => $c->email, $candidates), $newsletter->getKind());
        $needs      = self::NEEDS[$newsletter->getBasis()];
        $refusal    = $newsletter->getBasis() === NewsletterView::BASIS_CUSTOMER ? self::NO_CUSTOMER : self::NO_CONSENT;
        $byKind     = RecipientCandidate::basisOfKind($sourceKind);   // a candidate that states no basis (contract v1)

        $out = [];
        foreach ($candidates as $candidate) {
            $reason = $candidate->excludedReason
                ?? (isset($manual[$candidate->dedupeKey()]) ? self::MANUAL : null)
                ?? ($suppressed[mb_strtolower(trim($candidate->email))] ?? null)
                ?? (self::RANK[$candidate->basis ?? $byKind] < $needs ? $refusal : null);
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
