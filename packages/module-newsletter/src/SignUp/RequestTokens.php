<?php

namespace Z77\Module\Newsletter\SignUp;

/**
 * The token of ONE sign-up request (ADR-064 decision 4; build plan stage 3): DERIVED, never stored —
 * `HMAC-SHA256(request secret, 'signup|' . requestId)` with the random secret of the request's row
 * (64 hex, `signup_request.secret`).
 *
 * A token is `{requestId}.{signature}`: the row's id in decimal and the 32-byte MAC in base64url without
 * padding (43 characters) — at least 45 characters, so the kernel's capability guard
 * (`CapabilityPostGuard::MIN_TOKEN_LENGTH`, 32) accepts it. The id is readable on purpose: it tells the
 * resolver which row's secret to check against; the MAC alone carries the authority. Comparison is
 * constant-time (`hash_equals`).
 *
 * Its own class beside the newsletter's `Tokens\RecipientTokens`, with its own purpose word in the MAC:
 * a recipient token opens no request, and a request token no recipient page — even where the two had
 * the same secret, the signed text differs.
 */
final class RequestTokens
{
    /** The purpose signed into every request token. */
    public const PURPOSE = 'signup';

    /** `signup_request.secret` holds 32 random bytes as hex. */
    public const SECRET_LENGTH = 64;

    /** The shortest token: a one-digit id, the dot, 43 characters. */
    public const MIN_LENGTH = 45;

    private const TOKEN_PATTERN = '~^([1-9][0-9]{0,9})\.([A-Za-z0-9_-]{43})$~D';

    /** @throws \InvalidArgumentException a secret that is not 64 hex characters */
    public function __construct(#[\SensitiveParameter] private string $secret)
    {
        if (preg_match('/^[0-9a-f]{64}$/D', $secret) !== 1) {
            throw new \InvalidArgumentException('A sign-up request secret is 64 lower-case hex characters.');
        }
    }

    /** A fresh secret for a new request row. */
    public static function newSecret(): string
    {
        return bin2hex(random_bytes(intdiv(self::SECRET_LENGTH, 2)));
    }

    /** @throws \InvalidArgumentException a request id below 1 */
    public function token(int $requestId): string
    {
        if ($requestId < 1 || $requestId > 9_999_999_999) {
            throw new \InvalidArgumentException("Not a sign-up request id: {$requestId}.");
        }

        return $requestId . '.' . $this->signature($requestId);
    }

    /** Whether $token was derived from this secret — constant-time; a malformed token is false. */
    public function matches(string $token): bool
    {
        $requestId = self::requestId($token);
        if ($requestId === null) {
            return false;
        }

        return hash_equals($this->signature($requestId), substr($token, strpos($token, '.') + 1));
    }

    /** The request row a well-formed token names — says nothing about its validity. null = malformed. */
    public static function requestId(string $token): ?int
    {
        return preg_match(self::TOKEN_PATTERN, $token, $m) === 1 ? (int) $m[1] : null;
    }

    private function signature(int $requestId): string
    {
        $mac = hash_hmac('sha256', self::PURPOSE . '|' . $requestId, $this->secret, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
