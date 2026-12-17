<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Registry\ModuleDeclarations;

/**
 * Every text of the page where a person switches advertising on or off (ADR-063 decision 17) — its
 * headings, sentences, buttons and browser-tab titles. {@see DEFAULTS} is the one place they are written;
 * a project that calls its advertising something else («Produktinformationen») writes ONLY the texts that
 * differ, in the extension file `App/Config/advertisingTextsConfig.inc.php` of any module:
 *
 * ```php
 * // a project: override/z77/module/<its module>/src/App/Config/advertisingTextsConfig.inc.php
 * return ['yesHeading' => 'Produktinformationen sind eingeschaltet'];
 * ```
 *
 * Whole sentences, no replaceable word: «Werbung ist», but «Produktinformationen sind».
 *
 * Plain text, escaped on output. {@see ADDRESS} stands for the masked address and is accepted only in the
 * texts of {@see WITH_ADDRESS}: the page of an expired, a test or an invalid link must not tell it.
 *
 * Unlike the seams of this module a declaration REPLACES the default. Wrong entries fail here, naming
 * their origin: an unknown key (a typo would silently keep the default), an empty text, a placeholder the
 * page does not fill there, two modules that word the same text differently.
 */
final class AdvertisingTexts
{
    public const CONFIG_KEY = 'advertisingTexts';

    /** The masked address («k…@example.ch»). */
    public const ADDRESS = '{adresse}';

    /** key => text. A heading of a link that opens nothing is the title of its browser tab too. */
    public const DEFAULTS = [
        'title'            => 'Werbung per E-Mail',   // the browser tab, and the heading until there is an answer
        'question'         => 'Dürfen wir Ihnen Werbung an {adresse} senden? Sie können sie jederzeit wieder ausschalten.',
        'yesButton'        => 'Ja, Werbung einschalten',
        'noButton'         => 'Nein, keine Werbung',
        'saved'            => 'Gespeichert.',         // before yesText, noText and expiredNoText, right after the answer
        'yesHeading'       => 'Werbung ist eingeschaltet',
        'yesText'          => 'Wir senden Ihnen Werbung an {adresse}. Sie können sie jederzeit wieder ausschalten.',
        'noHeading'        => 'Werbung ist ausgeschaltet',
        'noText'           => 'Wir senden keine Werbung an {adresse}. Mitteilungen ohne Werbung können Sie weiterhin erhalten.',
        'blockedText'      => 'An {adresse} können wir zurzeit keine E-Mails senden. Werbung lässt sich darum nicht einschalten.',
        'blockedNoText'    => 'Gespeichert: Werbung ist ausgeschaltet.',   // before blockedText, right after a no
        'expiredHeading'   => 'Link abgelaufen',
        'expiredText'      => 'Mit diesem Link können Sie Werbung nicht mehr einschalten. Ausschalten können Sie sie weiterhin.',
        'expiredNoText'    => 'Wir senden keine Werbung an Ihre Adresse. Mitteilungen ohne Werbung können Sie weiterhin erhalten.',
        'testHeading'      => 'Testlink',
        'testText'         => 'Dieser Link stammt aus einer Testmail — hier wird nichts geändert.',
        'invalidHeading'   => 'Link ungültig',
        'invalidText'      => 'Dieser Link ist ungültig. Bitte prüfen Sie, ob er vollständig aus der E-Mail übernommen wurde.',
    ];

    /** The texts that may name the address. */
    public const WITH_ADDRESS = ['question', 'yesText', 'noText', 'blockedText'];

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

    /** @return array<string, string> key => plain text, every key of {@see DEFAULTS}; NOT escaped */
    public function all(): array
    {
        return $this->texts;
    }

    /** @throws \RuntimeException naming the origin */
    private static function checked(int|string $key, mixed $text, string $origin): string
    {
        if (!array_key_exists($key, self::DEFAULTS)) {
            throw new \RuntimeException("❌ {$origin}: unknown text '{$key}' (" . implode('|', array_keys(self::DEFAULTS)) . ').');
        }
        if (!is_string($text) || trim($text) === '' || !mb_check_encoding($text, 'UTF-8')) {
            throw new \RuntimeException("❌ {$origin}: '{$key}' needs a non-empty text (UTF-8).");
        }
        $rest = in_array($key, self::WITH_ADDRESS, true) ? str_replace(self::ADDRESS, '', $text) : $text;
        if (preg_match('/\{[^{}]*\}/', $rest, $found) === 1) {
            throw new \RuntimeException("❌ {$origin}: '{$key}' holds {$found[0]}, which the page does not fill there — only " . self::ADDRESS . ' in ' . implode(', ', self::WITH_ADDRESS) . '.');
        }

        return trim($text);
    }
}
