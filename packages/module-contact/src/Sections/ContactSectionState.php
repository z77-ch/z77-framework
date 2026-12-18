<?php

namespace Z77\Module\Contact\Sections;

/**
 * What a {@see ContactSection} shows about one contact — text only, the dialog escapes it and adds the
 * look of the address cards.
 *
 *   - `title`       the head of the card, e.g. the address the facts belong to; '' = no card, the
 *                   rows stand in the block as plain sentences («Keine E-Mail-Adresse.»);
 *   - `badges`      the status line under the title: text => one of {@see BADGES} (the status signs of
 *                   css-backend.md); shown only in a card;
 *   - `rows`        one line of text each;
 *   - `windowUrl`   a window of the contributing module (ADR-047), opened ABOVE the dialog by
 *                   «Bearbeiten», so what is typed in the contact stays; '' = no link. The section
 *                   offers it only to a user who may open it; the server of that window decides. A
 *                   save there answers with {@see ContactSections::refresh()}. Shown only in a card;
 *   - `windowLabel` what «Bearbeiten» edits, for a screen reader: «Marketing-Datensatz «…» bearbeiten».
 */
final readonly class ContactSectionState
{
    public const BADGES = ['success', 'warning', 'danger', 'cancelled', 'muted'];

    /**
     * @param list<string>          $rows
     * @param array<string, string> $badges
     */
    public function __construct(
        public array $rows = [],
        public string $title = '',
        public array $badges = [],
        public string $windowUrl = '',
        public string $windowLabel = '',
    ) {
        if (array_filter($rows, is_string(...)) !== $rows) {
            throw new \InvalidArgumentException('The rows of a contact section are strings.');
        }
        if (($unknown = array_diff($badges, self::BADGES)) !== []) {
            throw new \InvalidArgumentException("Unknown badge '" . implode("', '", $unknown) . "' of a contact section.");
        }
    }
}
