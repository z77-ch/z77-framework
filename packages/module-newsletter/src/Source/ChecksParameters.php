<?php

namespace Z77\Module\Newsletter\Source;

/**
 * An OPTIONAL second interface of a {@see RecipientSource} (ADR-062 addendum 2026-12-04, point 2 —
 * additive to contract v1): the source checks its own parameter values beyond the schema.
 *
 * ```php
 * final class DeliverySource implements RecipientSource, ChecksParameters
 * {
 *     public function problems(array $parameters, ?int $newsletterId): array
 *     {
 *         return $parameters['round'] === '' ? ['Bitte eine Lieferrunde wählen.'] : [];
 *     }
 * }
 * ```
 *
 * Called with the parameters NORMALIZED exactly as `recipients()` receives them (addendum 4: the
 * schema's types, a missing key its default) — after the framework checked them against
 * `parameters()` (select / multiselect against `options`, date). The problems are German sentences
 * for the operator; the draft's recipient card and the send dialog show them as BLOCKING errors,
 * and a scheduled send does not start while there are any. A source without this interface keeps
 * working; a throw from `problems()` or from `recipients()` is shown the same way
 * («Empfängerliste konnte nicht berechnet werden: …»).
 *
 * `$newsletterId` names the newsletter whose parameters are checked — e.g. for a rule that looks at
 * the source's earlier sends without counting this one. null when there is no newsletter row (yet):
 * a check before the draft exists. Contract change 2026-12-05 (finding F-15 of the consuming
 * project, its only implementer; was `problems(array $parameters)`).
 *
 * Same rules as the source: no session, no request, no current user (a backend request AND the
 * cron process call it).
 */
interface ChecksParameters
{
    /**
     * @param int|null $newsletterId the newsletter checked; null = none yet
     * @return list<string> German sentences, empty when the parameters are fine
     */
    public function problems(array $parameters, ?int $newsletterId): array;
}
