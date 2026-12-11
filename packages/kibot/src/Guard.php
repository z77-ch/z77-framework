<?php

declare(strict_types=1);

namespace Z77\KiBot;

/**
 * The security chain in front of every question (from a client project's ChatController):
 *   1. honeypot  — the hidden field "website" must stay empty
 *   2. CSRF      — token issued with the widget config, compared with hash_equals
 *   3. rate limit — per session, plus per address in files (a new session does not reset it):
 *                  a window and a daily cap, IPv6 per /64, failing closed when it cannot count
 *   4. messages  — only user/assistant with string content, at most maxMsgCount,
 *                  each cut to maxMsgLength, the last one from the user
 *
 * check() throws a GuardException naming the message key; nothing is echoed here.
 */
final class Guard
{
    public const TOKEN_KEY = 'kibotCsrfToken';
    public const RATE_KEY  = 'kibotRateLimit';

    public function __construct(
        private readonly Config $config,
        private readonly SessionStore $session,
        private readonly string $rateDir = '',
        private readonly ?\Closure $clock = null,
    ) {
    }

    public function issueToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->session->set(self::TOKEN_KEY, $token);
        return $token;
    }

    /**
     * @param array  $body decoded POST body: {messages: [...], token: "...", website: ""}
     * @return list<array{role: string, content: string}> the cleaned history
     * @throws GuardException
     */
    public function check(array $body, string $ip = ''): array
    {
        if (($body['website'] ?? '') !== '') {
            throw new GuardException('invalidRequest');
        }

        $token        = $body['token'] ?? '';
        $sessionToken = $this->session->get(self::TOKEN_KEY);
        if (!is_string($token) || $token === '' || !is_string($sessionToken) || $sessionToken === ''
            || !hash_equals($sessionToken, $token)) {
            throw new GuardException('sessionExpired');
        }

        $this->rateLimitSession();
        if ($ip !== '') {
            $this->rateLimitIp($ip);
        }

        return $this->messages($body['messages'] ?? null);
    }

    /** @return list<array{role: string, content: string}> */
    public function messages(mixed $messages): array
    {
        $maxLen   = (int) $this->config->get('limits.maxMsgLength');
        $maxCount = (int) $this->config->get('limits.maxMsgCount');

        $clean = [];
        foreach (is_array($messages) ? $messages : [] as $m) {
            if (!is_array($m) || !is_string($m['content'] ?? null)
                || !in_array($m['role'] ?? null, ['user', 'assistant'], true)) {
                continue;
            }
            $content = trim(Text::cut($m['content'], $maxLen));
            if ($content !== '') {
                $clean[] = ['role' => $m['role'], 'content' => $content];
            }
        }
        $clean = array_slice($clean, -$maxCount);
        while ($clean !== [] && $clean[0]['role'] !== 'user') {
            array_shift($clean); // the conversation starts with the user
        }
        if ($clean === [] || $clean[count($clean) - 1]['role'] !== 'user') {
            throw new GuardException('noMessages');
        }
        return $clean;
    }

    private function now(): int
    {
        return $this->clock !== null ? (int) ($this->clock)() : time();
    }

    private function rateLimitSession(): void
    {
        $now    = $this->now();
        $window = (int) $this->config->get('limits.windowSeconds');
        $data   = $this->session->get(self::RATE_KEY);
        if (!is_array($data) || ($now - (int) ($data['start'] ?? 0)) > $window) {
            $data = ['count' => 0, 'start' => $now];
        }
        $data['count']++;
        $this->session->set(self::RATE_KEY, $data);
        if ($data['count'] > (int) $this->config->get('limits.maxRequests')) {
            throw new GuardException('rateLimited');
        }
    }

    /**
     * The per-address limit, in a file per address (a new session does not reset it): a
     * window (`ipMaxRequests` per `ipWindowSeconds`) and a daily cap (`ipMaxPerDay` per UTC
     * day). Either set to 0 is off; both 0 = no address limit at all (an explicit choice).
     *
     * The address is normalised first: IPv6 counts per /64 ({@see normalizeIp()}), or one
     * ordinary home prefix would hand a client 2^64 fresh counters — no limit at all.
     *
     * FAILS CLOSED: an address limit that is on but cannot count (no counter directory, a file
     * that cannot be opened, locked or written) refuses the question with `genericError` and
     * logs why — every question costs an API call, and an unthrottled bot is a bill.
     *
     * @throws GuardException
     */
    private function rateLimitIp(string $ip): void
    {
        $max    = (int) $this->config->get('limits.ipMaxRequests');
        $perDay = (int) $this->config->get('limits.ipMaxPerDay');
        if ($max <= 0 && $perDay <= 0) {
            return;
        }
        if ($this->rateDir === ''
            || (!is_dir($this->rateDir) && !@mkdir($this->rateDir, 0775, true) && !is_dir($this->rateDir))) {
            $this->storeFailed('no counter directory (' . ($this->rateDir === '' ? 'none configured' : $this->rateDir) . ')');
        }
        $file = $this->rateDir . '/' . hash('sha256', self::normalizeIp($ip) ?? $ip) . '.json';
        $fh   = @fopen($file, 'c+');
        if ($fh === false) {
            $this->storeFailed('cannot open ' . $file);
        }
        $now    = $this->now();
        $window = (int) $this->config->get('limits.ipWindowSeconds');
        try {
            if (!flock($fh, LOCK_EX)) {
                $this->storeFailed('cannot lock ' . $file);
            }
            $data = json_decode((string) stream_get_contents($fh), true);
            $data = is_array($data) ? $data : [];
            if (($now - (int) ($data['start'] ?? 0)) > $window) {
                $data['count'] = 0;
                $data['start'] = $now;
            }
            $today = gmdate('Y-m-d', $now);
            if (($data['day'] ?? '') !== $today) {
                $data['day']      = $today;
                $data['dayCount'] = 0;
            }
            $data['count']    = (int) ($data['count'] ?? 0) + 1;
            $data['dayCount'] = (int) $data['dayCount'] + 1;
            $json = (string) json_encode($data);
            if (!ftruncate($fh, 0) || !rewind($fh) || fwrite($fh, $json) !== strlen($json) || !fflush($fh)) {
                $this->storeFailed('cannot write ' . $file);
            }
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
        // One file per address: now and then drop the ones whose windows have long expired.
        if (random_int(1, 100) === 1) {
            $cutoff = $now - 2 * max($window, 86400);
            foreach (glob($this->rateDir . '/*.json') ?: [] as $old) {
                if (@filemtime($old) < $cutoff) {
                    @unlink($old);
                }
            }
        }
        if (($max > 0 && $data['count'] > $max) || ($perDay > 0 && $data['dayCount'] > $perDay)) {
            throw new GuardException('rateLimited');
        }
    }

    /** @throws GuardException always: the address limit is on and cannot count — refuse. */
    private function storeFailed(string $why): never
    {
        error_log('[kibot] address limit cannot count, question refused: ' . $why);
        throw new GuardException('genericError');
    }

    /**
     * IPv6 → its /64 prefix, IPv4 → itself, anything unparseable → null (then the raw string
     * is the key). The same rule as the framework's `FileThrottle::normalizeIp()`; KiBot keeps
     * its own copy because the package runs without the framework.
     */
    public static function normalizeIp(string $ip): ?string
    {
        $packed = @inet_pton(trim($ip));
        if ($packed === false) {
            return null;
        }
        if (strlen($packed) === 16) {
            $packed = substr($packed, 0, 8) . str_repeat("\0", 8);
        }
        $back = @inet_ntop($packed);

        return $back === false ? null : $back;
    }
}
