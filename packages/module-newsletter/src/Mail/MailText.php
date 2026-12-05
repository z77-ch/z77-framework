<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Shared\Mail\Placeholders;

/**
 * The inline text of a newsletter block, mail-safe — {@see \Z77\Module\Newsletter\Block\MailRenderContext::text()}.
 * Both halves of one text come from here, so they agree on every link (`URI_COUNT_ODD`, mail.md):
 *
 *   - {@see html()}: the text escaped FIRST, then only our own tags — `**bold**` → `<strong>`,
 *     `*italic*` → `<em>`, `[label](target)` → `<a href style>`, a line break → `<br>`; there is no
 *     path for HTML the author typed;
 *   - {@see text()}: the same text for the plain-text half — markers dropped, a link as
 *     «label (address)» (just the address when the label spells it out), exactly as `HtmlToText`
 *     reads the HTML half.
 *
 * A link target in a mail must work in a mail client: `https://` / `http://` and `mailto:` as
 * typed, a site path `/…` made absolute on `CANONICAL_BASE_URL`; anything else (`#…`, `//…`,
 * `javascript:`, a path without a base URL) stays literal text, in both halves. A target holding a
 * placeholder is REFUSED (ADR-062: no placeholder in a URL) — the caller's block fails for the
 * recipient, and {@see ContentCheck} reports it before the send.
 *
 * @internal built by the render pipeline
 */
final class MailText
{
    /** `[label](target)` on one line; label and target as the author typed them. */
    private const LINK = '/\[([^\]\r\n]+)\]\(([^)\s]+)\)/';

    public function __construct(
        private string $baseUrl,
        private string $linkColor,
    ) {
    }

    /** Mail-safe inline HTML of one text value. @throws \InvalidArgumentException a link target with a placeholder */
    public function html(string $markdown): string
    {
        $links = [];
        $text  = (string) preg_replace_callback(self::LINK, function (array $m) use (&$links): string {
            $url = $this->target($m[2]);
            if ($url === null) {
                return $m[0];
            }
            $links[] = '<a href="' . self::escape($url) . '" style="color:' . $this->linkColor . ';text-decoration:underline;">'
                . self::format(self::escape($m[1])) . '</a>';

            return "\x00" . (count($links) - 1) . "\x00";
        }, $markdown);

        $html = self::format(self::escape($text));
        $html = (string) preg_replace('/\r\n|\r|\n/', '<br>', $html);

        // The links last: their href is never seen by the bold / italic pass.
        return (string) preg_replace_callback("/\x00(\\d+)\x00/", static fn(array $m): string => $links[(int) $m[1]], $html);
    }

    /** The plain-text half of the same value. @throws \InvalidArgumentException a link target with a placeholder */
    public function text(string $markdown): string
    {
        $text = (string) preg_replace_callback(self::LINK, function (array $m): string {
            $url = $this->target($m[2]);
            if ($url === null) {
                return $m[0];
            }
            $label = self::unformat($m[1]);

            return rtrim($label, '/') === rtrim($url, '/') ? $url : $label . ' (' . $url . ')';
        }, $markdown);

        return (string) preg_replace('/\r\n|\r/', "\n", self::unformat($text));
    }

    /**
     * The absolute address a typed target stands for in a mail, or null (left literal).
     *
     * @throws \InvalidArgumentException the target holds a placeholder
     */
    public function target(string $typed): ?string
    {
        $url = trim($typed);
        if (Placeholders::names($url) !== []) {
            throw new \InvalidArgumentException("Eine Adresse darf keinen Platzhalter enthalten: «{$url}».");
        }
        if ($url === '' || str_starts_with($url, '//')) {
            return null;
        }
        $lower = strtolower($url);
        if (str_starts_with($lower, 'https://') || str_starts_with($lower, 'http://') || str_starts_with($lower, 'mailto:')) {
            return preg_match('/[\s"<>\\\\]/', $url) === 1 ? null : $url;
        }
        if ($url[0] === '/' && $this->baseUrl !== '' && preg_match('/[\s"<>\\\\]/', $url) !== 1) {
            return rtrim($this->baseUrl, '/') . $url;
        }

        return null;
    }

    private static function escape(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** bold, then italic (a single star not part of a pair) — on escaped text. */
    private static function format(string $html): string
    {
        $html = (string) preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $html);

        return (string) preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $html);
    }

    /** The markers of {@see format()} dropped, the words kept. */
    private static function unformat(string $text): string
    {
        $text = (string) preg_replace('/\*\*([^*]+)\*\*/', '$1', $text);

        return (string) preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '$1', $text);
    }
}
