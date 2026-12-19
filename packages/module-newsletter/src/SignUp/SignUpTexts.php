<?php

namespace Z77\Module\Newsletter\SignUp;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Registry\ModuleDeclarations;

/**
 * The sentences of the public sign-up (ADR-064 decision 16, build plan §4) — the pattern of
 * `Marketing\AdvertisingTexts`. {@see DEFAULTS} is the one place they are written; a project writes ONLY
 * the ones it words differently, whole sentences, plain text, in the extension file
 * `App/Config/signUpTextsConfig.inc.php` of any module:
 *
 * ```php
 * // a project: override/z77/module/<its module>/src/App/Config/signUpTextsConfig.inc.php
 * return ['blockedText' => 'An diese Adresse senden wir zurzeit nichts. «{titel}» bleibt darum aus.'];
 * ```
 *
 * The list grows with the stages that show a text: the confirmation mail (stage 3, the keys `mail…`), the
 * confirmation page (stage 4, the keys `page…`), the default form and its thank-you page (stage 6). Stage 2 shipped the sentence
 * of its default hand-over.
 *
 * Plain text, escaped on output. A placeholder is accepted only in the texts {@see PLACEHOLDERS} names for
 * it: {@see TITLE} the hand-over's title, {@see ADDRESS} the masked address (on the page only), {@see UNTIL}
 * the end of the link's validity, {@see DATE} the day of the confirmation, {@see DURATION} how long the link was
 * valid. A declaration REPLACES the default. Wrong entries fail here, naming their
 * origin: an unknown key (a typo would silently keep the default), an empty text, a placeholder the text
 * does not fill, two modules that word the same text differently.
 */
final class SignUpTexts
{
    public const CONFIG_KEY = 'signUpTexts';

    /** The hand-over's title («Newsletter»). */
    public const TITLE = '{titel}';

    /** The masked address («k…@example.ch») — on the confirmation page only, never in a stored text. */
    public const ADDRESS = '{adresse}';

    /** The end of the link's validity. */
    public const UNTIL = '{bis}';

    /** The day the request was confirmed («18.12.2026») — on the page of a link opened again. */
    public const DATE = '{datum}';

    /** How long the link was valid («7 Tage») — on the page of an expired link. */
    public const DURATION = '{dauer}';

    /** key => text. */
    public const DEFAULTS = [
        // The default hand-over's refusal for an undeliverable address (decision 10): stored as the
        // request's result and shown to the person on the confirmation page — so no address in it.
        'blockedText' => 'An diese Adresse können wir zurzeit keine E-Mails senden. Die Anmeldung für «{titel}» lässt sich darum nicht abschliessen.',

        // Its refusal when the person said no AFTER the click and the failed run is repeated: stored and shown on
        // the operator's list; the page has 'pageWithdrawnText'.
        'withdrawnText' => 'Hat nach der Bestätigung nein gesagt — das ändert nur die Person selbst.',

        // The confirmation mail (stage 3, decision 5): fixed text and the link only — never a value the visitor
        // typed. {titel} is the hand-over's title, {bis} the end of the link's validity («25.12.2026, 17:43 Uhr»).
        'mailSubject'  => 'Bitte bestätigen Sie Ihre Anmeldung: {titel}',
        'mailGreeting' => 'Guten Tag',
        'mailLead'     => 'Für diese E-Mail-Adresse ist eine Anmeldung für «{titel}» eingegangen. Bitte bestätigen Sie die Anmeldung über den folgenden Link — erst dann ist sie gültig.',
        'mailButton'   => 'Anmeldung bestätigen',
        'mailFallback' => 'Falls die Schaltfläche nicht funktioniert, öffnen Sie diese Adresse in Ihrem Browser:',
        'mailValidity' => 'Der Link ist gültig bis {bis}.',
        'mailIgnore'   => 'Haben Sie sich nicht selbst angemeldet? Dann löschen Sie diese E-Mail einfach. Ohne Ihre Bestätigung geschieht nichts.',

        // The confirmation page (stage 4, the approved board of 2026-12-18). Before the click:
        'pageHeading'        => 'Anmeldung bestätigen',
        'pageText'           => 'Bitte bestätigen Sie die Anmeldung «{titel}» für {adresse}.',
        'pageButton'         => 'Anmeldung bestätigen',
        // Right after it — the same for an address that had said yes before; and the same link opened again later.
        'pageDoneHeading'    => 'Anmeldung bestätigt',
        'pageDoneText'       => 'Danke. Die Anmeldung «{titel}» für {adresse} ist bestätigt.',
        'pageEarlierText'    => 'Diese Anmeldung wurde am {datum} bestätigt. Der Link ändert nichts mehr.',
        // The click is stored, the hand-over failed (decision 18).
        'pageFailedHeading'  => 'Bestätigt — wir melden uns',
        'pageFailedText'     => 'Ihre Bestätigung ist gespeichert. Den Rest erledigen wir und melden uns bei Ihnen.',
        // The hand-over refused: under this heading its own reason — or, for the undeliverable address of the
        // default hand-over (its stored reason is 'blockedText'), the sentence with the masked address.
        'pageRefusedHeading' => 'Anmeldung nicht möglich',
        'pageBlockedText'    => 'An {adresse} können wir zurzeit keine E-Mails senden. Die Anmeldung lässt sich darum nicht bestätigen.',
        // The same for a «no» that came after the click (its stored reason is 'withdrawnText').
        'pageWithdrawnText'  => 'Nach dieser Anmeldung wurde für {adresse} ein Nein zu Werbung per E-Mail erfasst. Dieses Nein gilt. Möchten Sie «{titel}» doch, melden Sie sich bitte nochmals an.',
        // The OPERATOR released the request (stage 5) and the person opens the link afterwards: she confirmed
        // nothing, and a refusal's reason is written for the operator — the page says neither.
        'pageReleasedFailedHeading' => 'Wir melden uns',
        'pageReleasedFailedText'    => 'Ihre Anmeldung «{titel}» ist bei uns in Bearbeitung. Wir melden uns bei Ihnen.',
        'pageReleasedRefusedText'   => 'Diese Anmeldung konnten wir nicht abschliessen. Bitte melden Sie sich nochmals an.',
        // An expired link tells neither the address nor what it was for; a wrong one nothing at all.
        'pageExpiredHeading' => 'Link abgelaufen',
        'pageExpiredText'    => 'Dieser Link war {dauer} gültig. Bitte melden Sie sich nochmals an.',
        'pageInvalidHeading' => 'Link ungültig',
        'pageInvalidText'    => 'Dieser Link ist ungültig. Bitte prüfen Sie, ob er vollständig aus der E-Mail übernommen wurde.',

        // The default form and its thank-you page (stage 6, board S3). The lead says what the person says yes to
        // (R4); the thank-you text is the same for every submit — it must not hint at what became of it (decision 9).
        'formHeading'   => 'Newsletter',
        'formLead'      => 'Neuigkeiten per E-Mail. Sie können den Newsletter jederzeit wieder abbestellen.',
        'thanksHeading' => 'Fast geschafft',
        'thanksText'    => 'Sie erhalten in Kürze eine E-Mail mit einem Link. Erst mit dem Klick darauf ist die Anmeldung bestätigt. Keine E-Mail? Bitte den Spam-Ordner prüfen. Eine weitere E-Mail senden wir frühestens 24 Stunden nach der letzten.',
    ];

    /** key => the placeholders the text may hold; every key of {@see DEFAULTS}. */
    public const PLACEHOLDERS = [
        'blockedText'  => [self::TITLE],
        'withdrawnText' => [self::TITLE],
        // The mail never names the address it goes to — {adresse} is the page's.
        'mailSubject'  => [self::TITLE, self::UNTIL],
        'mailGreeting' => [self::TITLE, self::UNTIL],
        'mailLead'     => [self::TITLE, self::UNTIL],
        'mailButton'   => [self::TITLE, self::UNTIL],
        'mailFallback' => [self::TITLE, self::UNTIL],
        'mailValidity' => [self::TITLE, self::UNTIL],
        'mailIgnore'   => [self::TITLE, self::UNTIL],
        // A heading is the browser tab too, so no address in it.
        'pageHeading'        => [self::TITLE],
        'pageText'           => [self::TITLE, self::ADDRESS],
        'pageButton'         => [self::TITLE],
        'pageDoneHeading'    => [self::TITLE],
        'pageDoneText'       => [self::TITLE, self::ADDRESS],
        'pageEarlierText'    => [self::TITLE, self::ADDRESS, self::DATE],
        'pageFailedHeading'  => [self::TITLE],
        'pageFailedText'     => [self::TITLE, self::ADDRESS],
        'pageRefusedHeading' => [self::TITLE],
        'pageBlockedText'    => [self::TITLE, self::ADDRESS],
        'pageWithdrawnText'  => [self::TITLE, self::ADDRESS],
        'pageReleasedFailedHeading' => [self::TITLE],
        'pageReleasedFailedText'    => [self::TITLE, self::ADDRESS],
        'pageReleasedRefusedText'   => [self::TITLE, self::ADDRESS],
        'pageExpiredHeading' => [],
        'pageExpiredText'    => [self::DURATION],
        'pageInvalidHeading' => [],
        'pageInvalidText'    => [],
        // The form's page names its subject itself.
        'formHeading'   => [],
        'formLead'      => [],
        'thanksHeading' => [],
        'thanksText'    => [],
    ];

    /** @var array<string, string> key => text, every key of {@see DEFAULTS} */
    private array $texts = self::DEFAULTS;

    /** @param array<string, mixed> $declarations origin => [key => text], as {@see ModuleDeclarations::collect()} returns them */
    public function __construct(array $declarations = [])
    {
        $origins = [];
        foreach ($declarations as $origin => $texts) {
            if (!is_array($texts)) {
                throw new \RuntimeException("❌ {$origin} must be an array of key => 'text'.");
            }
            foreach ($texts as $key => $text) {
                $text = self::checked($key, $text, (string) $origin);
                if (isset($origins[$key]) && $this->texts[$key] !== $text) {
                    throw new \RuntimeException("❌ {$origin}: '{$key}' is already declared with another text ({$origins[$key]}).");
                }
                $this->texts[$key] = $text;
                $origins[$key] ??= $origin;
            }
        }
    }

    /** The defaults, each replaced by what a module's config or extension file declares. */
    public static function fromModules(ModuleManager $modules): self
    {
        return new self(ModuleDeclarations::collect($modules, self::CONFIG_KEY));
    }

    /** @return array<string, string> key => plain text, every key of {@see DEFAULTS}; NOT escaped, placeholders unfilled */
    public function all(): array
    {
        return $this->texts;
    }

    /**
     * One text with its placeholders filled.
     *
     * @param array<string, string> $values placeholder => value, e.g. [SignUpTexts::TITLE => 'Newsletter']
     * @return string plain text, NOT escaped
     * @throws \OutOfBoundsException an unknown key
     */
    public function text(string $key, array $values = []): string
    {
        if (!isset($this->texts[$key])) {
            throw new \OutOfBoundsException("There is no sign-up text '{$key}'.");
        }

        return strtr($this->texts[$key], array_intersect_key($values, array_flip(self::PLACEHOLDERS[$key])));
    }

    /** @throws \RuntimeException naming the origin */
    private static function checked(int|string $key, mixed $text, string $origin): string
    {
        if (!array_key_exists($key, self::DEFAULTS)) {
            throw new \RuntimeException("❌ {$origin}: unknown sign-up text '{$key}' (" . implode('|', array_keys(self::DEFAULTS)) . ').');
        }
        if (!is_string($text) || trim($text) === '' || !mb_check_encoding($text, 'UTF-8')) {
            throw new \RuntimeException("❌ {$origin}: '{$key}' needs a non-empty text (UTF-8).");
        }
        $rest = str_replace(self::PLACEHOLDERS[$key], '', $text);
        if (preg_match('/\{[^{}]*\}/', $rest, $found) === 1) {
            $allowed = self::PLACEHOLDERS[$key] === [] ? 'none' : 'only ' . implode(', ', self::PLACEHOLDERS[$key]);
            throw new \RuntimeException("❌ {$origin}: '{$key}' holds {$found[0]}, which this text does not fill — {$allowed}.");
        }

        return trim($text);
    }
}
