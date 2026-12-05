<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Module\Newsletter\Source\RecipientSources;
use Z77\Shared\Content\BlockSchemaValidator;

/**
 * The LIVE recipient list of a draft (ADR-062 decision 4): the newsletter's source asked now, with
 * its parameters NORMALIZED as the parameter schema stores them (addendum 4 — `text` / `url` /
 * `select` / `date` a string, `bool` a bool, `document` an int or null, `list` / `multiselect` a
 * list, a missing key its default): a source never parses form input.
 *
 * Exactly what the source yields, in its order — candidates with an `excludedReason` included.
 * Manual exclusions and the suppression list are applied at the freeze (stage 3), not here.
 * Used by the preview («Vorschau als …», the first included candidate by default), the test mail,
 * the placeholder warnings; the freeze reads the source the same way.
 *
 * @internal
 */
final class LiveList
{
    public function __construct(private RecipientSources $sources)
    {
    }

    /**
     * @return list<RecipientCandidate>
     * @throws \OutOfBoundsException no module provides the newsletter's source
     * @throws \Throwable            whatever the source throws («Empfängerliste konnte nicht berechnet werden: …»)
     */
    public function candidates(Newsletter $newsletter): array
    {
        $source = $this->sources->get($newsletter->getSourceKey());
        $out    = [];
        foreach ($source->recipients(self::parameters($source, $newsletter)) as $candidate) {
            if (!$candidate instanceof RecipientCandidate) {
                throw new \UnexpectedValueException('The source ' . $source::class . ' yielded ' . get_debug_type($candidate) . ', not a ' . RecipientCandidate::class . '.');
            }
            $out[] = $candidate;
        }

        return $out;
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

    /** The stored parameter values as the source receives them (ADR-062 addendum 4). */
    public static function parameters(RecipientSource $source, Newsletter $newsletter): array
    {
        return BlockSchemaValidator::normalize($source->parameters(), $newsletter->getSourceParameters());
    }
}
