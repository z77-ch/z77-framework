<?php

namespace Z77\Module\Newsletter\Tokens;

/**
 * The recipient tokens of ONE newsletter (ADR-062 decision 10): DERIVED, never stored —
 * `HMAC-SHA256(newsletter secret, purpose | recipientId)`, purposes `link` (a declared recipient
 * link), `unsubscribe` (the unsubscribe page and the one-click POST), `advertising` (the page that
 * switches advertising on and off, ADR-063 decision 17) and `test` (the links of a test mail, which
 * resolve with `isTest`).
 *
 * A token is `{recipientId}.{signature}`: the recipient row's id in decimal and the 32-byte MAC in
 * base64url without padding (43 characters, 256 bits) — URL-safe, the shape of the statistics
 * report token. The id is readable on purpose: it is no secret, it tells the resolver which row
 * (and so which newsletter's secret) to check against, and the MAC alone carries the authority.
 * The purpose is NOT in the token: the caller says which purpose it accepts, so an unsubscribe
 * token opens no recipient link and a link token unsubscribes nobody — and neither of the two, which
 * travel in a mail header and in a project's URLs, can switch advertising on.
 *
 * Why derived: the rendered body with its links sits in the outbox in clear text anyway, so a
 * stored hash would protect nothing; a derived token keeps the preview byte-identical to the
 * queued body and a re-send carries the same link. Comparison is constant-time
 * (`hash_equals`). Rotating the newsletter's secret invalidates every token of it.
 *
 * @internal opaque to projects — they hand a token to `Newsletters::resolveToken()`
 */
final class RecipientTokens
{
    public const PURPOSE_LINK        = 'link';
    public const PURPOSE_UNSUBSCRIBE = 'unsubscribe';
    public const PURPOSE_ADVERTISING = 'advertising';
    public const PURPOSE_TEST        = 'test';

    public const PURPOSES = [self::PURPOSE_LINK, self::PURPOSE_UNSUBSCRIBE, self::PURPOSE_ADVERTISING, self::PURPOSE_TEST];

    /**
     * What a link carries in the PREVIEW of a draft (ADR-062 addendum 8): the transient recipient
     * has id 0 and no row, so there is nothing to derive from. Malformed on purpose — it resolves to
     * nothing (`recipientId()` is null), so a click in the preview opens the «unknown link» page and
     * changes nothing. A preview for a FROZEN row carries that row's real tokens.
     */
    public const PREVIEW_TOKEN = 'vorschau';

    /** `newsletter.secret` holds 32 random bytes as hex. */
    public const SECRET_LENGTH = 64;

    /** A shorter secret is a bug, not a weaker mode. */
    public const MIN_SECRET_LENGTH = 32;

    private const TOKEN_PATTERN = '~^([1-9][0-9]{0,9})\.([A-Za-z0-9_-]{43})$~';

    /** @throws \InvalidArgumentException a secret shorter than {@see MIN_SECRET_LENGTH} */
    public function __construct(#[\SensitiveParameter] private string $secret)
    {
        if (strlen($secret) < self::MIN_SECRET_LENGTH) {
            throw new \InvalidArgumentException('A newsletter secret has at least ' . self::MIN_SECRET_LENGTH . ' characters.');
        }
    }

    /** A fresh secret for a new newsletter (and for its copies — a copy never shares a secret). */
    public static function newSecret(): string
    {
        return bin2hex(random_bytes(intdiv(self::SECRET_LENGTH, 2)));
    }

    /** @throws \InvalidArgumentException an unknown purpose or a recipient id below 1 */
    public function token(int $recipientId, string $purpose): string
    {
        if ($recipientId < 1 || $recipientId > 9_999_999_999) {
            throw new \InvalidArgumentException("Not a recipient id: {$recipientId}.");
        }

        return $recipientId . '.' . $this->signature($recipientId, $purpose);
    }

    /** Whether $token was derived from this secret for $purpose — constant-time; a malformed token is false. */
    public function matches(string $token, string $purpose): bool
    {
        $recipientId = self::recipientId($token);
        if ($recipientId === null) {
            return false;
        }

        return hash_equals($this->signature($recipientId, $purpose), substr($token, strpos($token, '.') + 1));
    }

    /** The recipient row a well-formed token names — says nothing about its validity. null = malformed. */
    public static function recipientId(string $token): ?int
    {
        return preg_match(self::TOKEN_PATTERN, $token, $m) === 1 ? (int) $m[1] : null;
    }

    private function signature(int $recipientId, string $purpose): string
    {
        if (!in_array($purpose, self::PURPOSES, true)) {
            throw new \InvalidArgumentException("Unknown token purpose '{$purpose}' (" . implode('|', self::PURPOSES) . ').');
        }
        $mac = hash_hmac('sha256', $purpose . '|' . $recipientId, $this->secret, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
