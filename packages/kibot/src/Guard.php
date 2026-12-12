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
 *   5. slot       — PUBLIC questions only: at most `limits.publicMaxConcurrent` at the same
 *                  time (flock'ed slot files), held until {@see release()} — a question occupies
 *                  a worker across its upstream calls (KIBOT-CONCURRENCY-001)
 *   6. daily cap  — counted last so a refused request never uses it up; fails closed too. The
 *                  PUBLIC bot counts against `limits.globalMaxPerDay`; the backend assistant
 *                  against its own `limits.assistantMaxPerDay` (KIBOT-STAFF-CAP-001) — public
 *                  traffic can no longer use up the staff's day, nor the staff the public's
 *
 * check() throws a GuardException naming the message key; nothing is echoed here.
 */
final class Guard
{
    public const TOKEN_KEY = 'kibotCsrfToken';
    public const RATE_KEY  = 'kibotRateLimit';

    /**
     * The global day counter in the rate directory. Not a sha256 name, so it never collides
     * with an address file; the address files' clean-up may drop it once it is two days old —
     * by then its day is over anyway.
     */
    public const GLOBAL_FILE = 'global.json';

    /** The backend assistant's day counter (KIBOT-STAFF-CAP-001), beside the public one. */
    public const ASSISTANT_FILE = 'assistant.json';

    /** Who asks: the public website bot (the default, also the standalone endpoint) or the backend assistant. */
    public const AUDIENCE_PUBLIC    = 'public';
    public const AUDIENCE_ASSISTANT = 'assistant';

    /** The concurrency slot files: `slot-<n>.lock` in the rate directory — never `*.json`, so the address clean-up leaves them. */
    private const SLOT_PREFIX = 'slot-';

    /** @var resource|null the slot this question holds (public only) */
    private $slot = null;

    public function __construct(
        private readonly Config $config,
        private readonly SessionStore $session,
        private readonly string $rateDir = '',
        private readonly ?\Closure $clock = null,
        private readonly string $audience = self::AUDIENCE_PUBLIC,
    ) {
    }

    public function __destruct()
    {
        $this->release();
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
        $messages = $this->messages($body['messages'] ?? null);
        if ($this->audience === self::AUDIENCE_ASSISTANT) {
            $this->dailyCap('limits.assistantMaxPerDay', self::ASSISTANT_FILE, 'assistant');
        } else {
            $this->occupySlot();
            try {
                $this->dailyCap('limits.globalMaxPerDay', self::GLOBAL_FILE, 'global');
            } catch (GuardException $e) {
                $this->release();
                throw $e;
            }
        }

        return $messages;
    }

    /**
     * Frees the concurrency slot of this question — call it when the answer is done. Idempotent;
     * the destructor calls it too, and the operating system drops the lock when the process ends.
     */
    public function release(): void
    {
        if (is_resource($this->slot)) {
            flock($this->slot, LOCK_UN);
            fclose($this->slot);
        }
        $this->slot = null;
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
        $this->ensureRateDir();
        $now    = $this->now();
        $window = (int) $this->config->get('limits.ipWindowSeconds');
        $today  = gmdate('Y-m-d', $now);
        $file   = $this->rateDir . '/' . hash('sha256', self::normalizeIp($ip) ?? $ip) . '.json';
        $data   = $this->countUnderLock($file, static function (array $data) use ($now, $window, $today): array {
            if (($now - (int) ($data['start'] ?? 0)) > $window) {
                $data['count'] = 0;
                $data['start'] = $now;
            }
            if (($data['day'] ?? '') !== $today) {
                $data['day']      = $today;
                $data['dayCount'] = 0;
            }
            $data['count']    = (int) ($data['count'] ?? 0) + 1;
            $data['dayCount'] = (int) $data['dayCount'] + 1;
            return $data;
        });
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

    /**
     * The concurrency bound of the PUBLIC bot (KIBOT-CONCURRENCY-001): at most
     * `limits.publicMaxConcurrent` questions at the same time. A question holds one of that many
     * slot files under a non-blocking exclusive lock until {@see release()}; when every slot is
     * taken the question is refused with `unavailable` at once — it never waits. 0 = off.
     * FAILS CLOSED like the counters: a slot file that cannot be opened refuses with `genericError`.
     *
     * @throws GuardException
     */
    private function occupySlot(): void
    {
        $max = (int) $this->config->get('limits.publicMaxConcurrent');
        if ($max <= 0 || is_resource($this->slot)) {
            return;   // off — or this Guard already holds one (one question per instance)
        }
        $this->ensureRateDir();
        for ($n = 1; $n <= $max; $n++) {
            $file = $this->rateDir . '/' . self::SLOT_PREFIX . $n . '.lock';
            $fh   = @fopen($file, 'c');
            if ($fh === false) {
                $this->storeFailed('cannot open ' . $file);
            }
            if (flock($fh, LOCK_EX | LOCK_NB)) {
                $this->slot = $fh;
                return;
            }
            fclose($fh);
        }
        throw new GuardException('unavailable');
    }

    /**
     * A daily cap: at most `$limitKey` questions per UTC day in the counter `$file`. 0 = off.
     *
     *   - `limits.globalMaxPerDay` (KIBOT-GLOBAL-001) — the PUBLIC bot across ALL addresses; it
     *     bounds the AI provider bill when many addresses each stay under their own limit;
     *   - `limits.assistantMaxPerDay` (KIBOT-STAFF-CAP-001) — the backend assistant on its own,
     *     so public traffic can never use up the staff's questions (and the reverse).
     *
     * Runs after every other check, so a request refused by the session or address limit or
     * with no valid message never uses up the day. Once the cap is passed the bot answers the
     * `unavailable` text («not available right now») until the next UTC day; the first refusal of
     * the day writes one `error_log` line. FAILS CLOSED like the address limit.
     *
     * @throws GuardException
     */
    private function dailyCap(string $limitKey, string $file, string $label): void
    {
        $max = (int) $this->config->get($limitKey);
        if ($max <= 0) {
            return;
        }
        $this->ensureRateDir();
        $today = gmdate('Y-m-d', $this->now());
        $data  = $this->countUnderLock($this->rateDir . '/' . $file, static function (array $data) use ($today): array {
            if (($data['day'] ?? '') !== $today) {
                $data = ['day' => $today, 'count' => 0];
            }
            $data['count'] = (int) $data['count'] + 1;
            return $data;
        });
        if ($data['count'] > $max) {
            if ($data['count'] === $max + 1) {
                error_log('[kibot] ' . $label . ' daily cap of ' . $max . ' questions reached for UTC day ' . $today
                    . '; the bot answers «not available» until the next UTC day');
            }
            throw new GuardException('unavailable');
        }
    }

    /** @throws GuardException when the rate directory is missing and cannot be created */
    private function ensureRateDir(): void
    {
        if ($this->rateDir === ''
            || (!is_dir($this->rateDir) && !@mkdir($this->rateDir, 0775, true) && !is_dir($this->rateDir))) {
            $this->storeFailed('no counter directory (' . ($this->rateDir === '' ? 'none configured' : $this->rateDir) . ')');
        }
    }

    /**
     * Reads the JSON counter in $file, applies $update and writes it back — all under an
     * exclusive lock, so parallel requests never lose a count.
     *
     * @param \Closure(array): array $update
     * @return array the counter as written
     * @throws GuardException when the file cannot be opened, locked or written
     */
    private function countUnderLock(string $file, \Closure $update): array
    {
        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            $this->storeFailed('cannot open ' . $file);
        }
        try {
            if (!flock($fh, LOCK_EX)) {
                $this->storeFailed('cannot lock ' . $file);
            }
            $data = json_decode((string) stream_get_contents($fh), true);
            $data = $update(is_array($data) ? $data : []);
            $json = (string) json_encode($data);
            if (!ftruncate($fh, 0) || !rewind($fh) || fwrite($fh, $json) !== strlen($json) || !fflush($fh)) {
                $this->storeFailed('cannot write ' . $file);
            }
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
        return $data;
    }

    /** @throws GuardException always: a limit is on and cannot count — refuse. */
    private function storeFailed(string $why): never
    {
        error_log('[kibot] rate limit cannot count, question refused: ' . $why);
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
