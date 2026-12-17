<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

/**
 * What an import WOULD do (S5, board `NewsletterAbonnenten` dialog 2): every line read is in exactly
 * one bucket — new, never asked so far (its record becomes a yes), a yes already, on the suppression
 * list (stays blocked), invalid, or a repetition of an earlier line. Only the first two are written by
 * «Übernehmen»; the button names their number, and {@see fingerprint()} binds the click to exactly this result.
 */
final class ImportPreview
{
    /**
     * @param int $read        data lines read (empty lines and a header line not counted)
     * @param list<array{line: int, email: string, name: string, language: string, letter?: string, first?: string}> $new  what «Übernehmen» writes, in line order
     * @param int $subscribed  said yes already — left as it is
     * @param int $blocked     on the suppression list (or a «no») — NOT switched on again
     * @param int $invalid     no valid e-mail address
     * @param int $duplicate   the same address as an earlier line
     * @param list<string> $notes  one German sentence per line that is not taken, and per note (an unknown language), in line order
     * @param int $unanswered  of $new: the address has a record that was never asked
     */
    public function __construct(
        public readonly int $read,
        public readonly array $new,
        public readonly int $subscribed,
        public readonly int $blocked,
        public readonly int $invalid,
        public readonly int $duplicate,
        public readonly array $notes,
        public readonly int $unanswered = 0,
    ) {
    }

    public function newCount(): int
    {
        return count($this->new);
    }

    /** Binds «Übernehmen» to this result: the new rows as they would be written. */
    public function fingerprint(): string
    {
        return hash('sha256', (string) json_encode(array_map(
            static fn(array $r): array => [$r['email'], $r['name'], $r['language'], $r['letter'] ?? '', $r['first'] ?? ''],
            $this->new
        )));
    }

    /** «400 neu · 9 bisher nie gefragt · 2 schon ja · 3 auf der Sperrliste (bleiben gesperrt) · 1 ungültig» — a bucket of 0 is left out, «neu» never. */
    public function countLine(): string
    {
        $parts = [self::number($this->newCount() - $this->unanswered) . ' neu'];
        if ($this->unanswered > 0) {
            $parts[] = self::number($this->unanswered) . ' bisher nie gefragt';
        }
        if ($this->subscribed > 0) {
            $parts[] = self::number($this->subscribed) . ' schon ja';
        }
        if ($this->blocked > 0) {
            $parts[] = self::number($this->blocked) . ' auf der Sperrliste (' . ($this->blocked === 1 ? 'bleibt' : 'bleiben') . ' gesperrt)';
        }
        if ($this->invalid > 0) {
            $parts[] = self::number($this->invalid) . ' ungültig';
        }
        if ($this->duplicate > 0) {
            $parts[] = self::number($this->duplicate) . ' doppelt';
        }

        return implode(' · ', $parts);
    }

    /** «415 Zeilen gelesen» */
    public function readLine(): string
    {
        return $this->read === 1 ? '1 Zeile gelesen' : self::number($this->read) . ' Zeilen gelesen';
    }

    /** The submit's label — the number that is really written: «409 Adressen übernehmen». */
    public function submitLabel(): string
    {
        return $this->newCount() === 1 ? '1 Adresse übernehmen' : self::number($this->newCount()) . ' Adressen übernehmen';
    }

    /** Swiss grouping: 1'284. */
    public static function number(int $n): string
    {
        return number_format($n, 0, '.', "'");
    }
}
