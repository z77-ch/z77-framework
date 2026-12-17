<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Mail\Message;

/**
 * «Adressen einfügen / CSV importieren …» (ADR-062 S5, board `NewsletterAbonnenten` dialog 2): many
 * addresses at once, each with its yes to advertising: the same consent source and the time of the
 * click. Two readers, one result:
 *
 *   - {@see readPaste()} — one address per line, the name after a comma, a semicolon or a tab
 *     («anna@example.ch, Anna Muster»; a third field that is a language of the installation is its
 *     language), or the mail-client form «Anna Muster <anna@example.ch>»; a first line «E-Mail, Name»
 *     is a header and not counted;
 *   - {@see readCsv()} — a CSV file whose HEADER names the columns (E-Mail, Name — or Vorname and
 *     Nachname —, Sprache, Briefanrede, in any order and case); `;`, `,` or a tab, UTF-8 or Windows-1252 (an Excel
 *     export), a BOM ignored.
 *
 * Both give the same rows `{line, email, name, language, langNote, letter, first}` (`letter` = the
 * Briefanrede, `first` = the first name, both from the CSV only; `name` is the full name, also when «Name»
 * holds the surname beside a column «Vorname»). {@see check()} sorts every row into one bucket of {@see ImportPreview}: new · never asked so far · a yes already · on the suppression list ·
 * invalid · repeated. {@see apply()} writes the NEW rows only, in one unit of work, after the check
 * was run AGAIN and gave the same result as the preview the operator saw (its fingerprint) —
 * otherwise nothing is written and the new preview is shown ({@see ImportChanged}).
 *
 * An address with a marketing record that was never asked (a contact's) is taken too, counted on its own: the
 * import records the yes on that record; what a line leaves empty the record keeps ({@see MarketingRecords::recordConsent()}).
 *
 * Idempotent: a second run of the same list finds every address «schon ja».
 *
 * An address on the suppression list is NOT subscribed again (owner decision 6 «no re-include» is
 * made for the sources; for the import the same rule holds — a «no» is taken back only by
 * the person itself, an undeliverable address only by «Von der Sperrliste nehmen …»). An
 * address whose subscriber row is `unsubscribed` counts the same.
 *
 * @internal the screen's service ({@see SubscribersControllerTrait})
 */
final class SubscriberImport
{
    /** Rows one import takes at most — far above the lists this is made for (200–450). */
    public const MAX_ROWS = 10000;

    /** The CSV file's size cap. */
    public const MAX_BYTES = 2 * 1024 * 1024;

    private const EMAIL_HEADERS    = ['email', 'mail', 'emailadresse', 'mailadresse', 'emailaddress', 'courriel'];
    private const NAME_HEADERS     = ['name', 'vollername', 'fullname', 'nom'];
    private const FIRST_HEADERS    = ['vorname', 'firstname', 'prenom'];
    private const LAST_HEADERS     = ['nachname', 'familienname', 'lastname', 'surname'];
    private const LANGUAGE_HEADERS = ['sprache', 'language', 'lang', 'langue'];
    /** Not «Anrede»: an address list means «Herr» / «Frau» by it, and no mail greets with that alone. */
    private const LETTER_HEADERS   = ['briefanrede', 'lettersalutation'];

    public function __construct(private UnifiedEntityManager $em, private MarketingRecords $records)
    {
    }

    public static function create(): self
    {
        return new self(DI::getUnifiedEntityManager(), MarketingRecords::create());
    }

    // ── reading ──────────────────────────────────────────────────────────

    /**
     * The pasted text → rows. `$language` is the language of a line that names none.
     *
     * @param list<string> $languages the installation's languages
     * @return list<array{line: int, email: string, name: string, language: string, langNote: string, letter: string, first: string}>
     * @throws SubscriberRefused more than {@see MAX_ROWS} lines
     */
    public static function readPaste(string $text, string $language, array $languages): array
    {
        $language = in_array($language, $languages, true) ? $language : '';
        $rows     = [];
        $first    = true;
        foreach (preg_split('/\R/u', $text) ?: [] as $i => $raw) {
            $line = trim((string) $raw);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(.*?)<\s*([^<>\s]*)\s*>\s*$/u', $line, $m) === 1) {
                [$email, $name, $own] = [$m[2], $m[1], ''];
            } else {
                $sep   = str_contains($line, "\t") ? "\t" : (str_contains($line, ';') ? ';' : ',');
                $parts = array_map('trim', explode($sep, $line));
                $email = (string) array_shift($parts);
                $own   = '';
                if (count($parts) >= 2 && in_array(mb_strtolower((string) end($parts)), $languages, true)) {
                    $own = mb_strtolower((string) array_pop($parts));
                }
                $name = implode($sep === "\t" ? ' ' : $sep . ' ', $parts);
            }
            if ($first && in_array(self::headerKey($email), self::EMAIL_HEADERS, true)) {
                $first = false;   // «E-Mail, Name» — a header, not an address
                continue;
            }
            $first = false;
            if (count($rows) >= self::MAX_ROWS) {
                throw new SubscriberRefused('Mehr als ' . ImportPreview::number(self::MAX_ROWS) . ' Zeilen — bitte die Liste aufteilen.', 'text');
            }
            $rows[] = self::row($i + 1, $email, $name, $own !== '' ? $own : $language, '');
        }

        return $rows;
    }

    /**
     * A CSV file → rows. The header decides which column is what; a row's language that the
     * installation does not know is left empty (the installation's default) with a note.
     *
     * @param list<string> $languages the installation's languages
     * @return list<array{line: int, email: string, name: string, language: string, langNote: string, letter: string, first: string}>
     * @throws SubscriberRefused no header with an e-mail column, no address, too many rows
     */
    public static function readCsv(string $bytes, array $languages): array
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }
        if (!mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = (string) mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');   // an Excel export
        }
        $firstLine = (string) strtok($bytes, "\r\n");
        $counts    = [';' => substr_count($firstLine, ';'), ',' => substr_count($firstLine, ','), "\t" => substr_count($firstLine, "\t")];
        arsort($counts);
        $delimiter = (string) array_key_first($counts);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);
        $header = fgetcsv($stream, null, $delimiter, '"', '');
        $map    = [];
        foreach (is_array($header) ? $header : [] as $index => $cell) {
            $key = self::headerKey((string) $cell);
            foreach (['email' => self::EMAIL_HEADERS, 'name' => self::NAME_HEADERS, 'first' => self::FIRST_HEADERS,
                      'last' => self::LAST_HEADERS, 'language' => self::LANGUAGE_HEADERS, 'letter' => self::LETTER_HEADERS] as $field => $names) {
                if (!isset($map[$field]) && in_array($key, $names, true)) {
                    $map[$field] = $index;
                }
            }
        }
        if (!isset($map['email'])) {
            fclose($stream);
            throw new SubscriberRefused('In der Kopfzeile der Datei fehlt die Spalte «E-Mail» — die erste Zeile muss die Spalten benennen (E-Mail, Vorname, Name, Sprache, Briefanrede).', 'file');
        }
        $cell = static fn(array $cells, string $field): string => isset($map[$field]) ? trim((string) ($cells[$map[$field]] ?? '')) : '';
        $rows   = [];
        $record = 1;
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $record++;
            if (array_filter($cells, static fn($c): bool => trim((string) $c) !== '') === []) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                fclose($stream);
                throw new SubscriberRefused('Mehr als ' . ImportPreview::number(self::MAX_ROWS) . ' Zeilen — bitte die Datei aufteilen.', 'file');
            }
            $first    = $cell($cells, 'first');
            $name     = NewsletterSubscriber::fullName($first, $cell($cells, 'name') !== '' ? $cell($cells, 'name') : $cell($cells, 'last'));
            $language = mb_strtolower($cell($cells, 'language'));
            $note     = '';
            if ($language !== '' && !in_array($language, $languages, true)) {
                [$note, $language] = [$language, ''];
            }
            $rows[] = self::row($record, $cell($cells, 'email'), $name, $language, $note, $cell($cells, 'letter'), $first);
        }
        fclose($stream);
        if ($rows === []) {
            throw new SubscriberRefused('Die Datei enthält keine Adressen.', 'file');
        }

        return $rows;
    }

    /** The rows of a read CSV, carried by the dialog until «Übernehmen» (the file is not sent twice). */
    public static function encodeRows(array $rows): string
    {
        return base64_encode((string) json_encode(array_map(
            static fn(array $r): array => [$r['line'], $r['email'], $r['name'], $r['language'], $r['langNote'], $r['letter'], $r['first']],
            $rows
        ), JSON_UNESCAPED_UNICODE));
    }

    /**
     * The carried rows back — posted by the browser, so read as untrusted: shape checked, values cut
     * and the language checked again; the e-mail is validated by {@see check()} anyway.
     *
     * @param list<string> $languages
     * @return list<array{line: int, email: string, name: string, language: string, langNote: string, letter: string, first: string}>
     * @throws SubscriberRefused not what {@see encodeRows()} wrote
     */
    public static function decodeRows(string $data, array $languages): array
    {
        $list = json_decode((string) base64_decode($data, true), true);
        if (!is_array($list) || !array_is_list($list) || count($list) > self::MAX_ROWS) {
            throw new SubscriberRefused('Die gelesene Datei ist nicht mehr lesbar — bitte die Datei nochmals wählen.', 'file');
        }
        $rows = [];
        foreach ($list as $item) {
            if (!is_array($item) || count($item) !== 7 || !is_int($item[0]) || array_filter(array_slice($item, 1), static fn($v): bool => !is_string($v)) !== []) {
                throw new SubscriberRefused('Die gelesene Datei ist nicht mehr lesbar — bitte die Datei nochmals wählen.', 'file');
            }
            $language = in_array($item[3], $languages, true) ? $item[3] : '';
            $rows[]   = self::row($item[0], $item[1], $item[2], $language, mb_substr($item[4], 0, 16), $item[5], $item[6]);
        }

        return $rows;
    }

    // ── checking and writing ─────────────────────────────────────────────

    /** @param list<array{line: int, email: string, name: string, language: string, langNote: string, letter: string, first: string}> $rows */
    public function check(array $rows): ImportPreview
    {
        $valid = [];
        foreach ($rows as $row) {
            if (self::isEmail($row['email'])) {
                $valid[] = $row['email'];
            }
        }
        $reasons = $this->suppressions()->reasonsFor($valid);
        $states  = $this->subscribers()->statesOf($valid);

        $new    = [];
        $notes  = [];
        $seen   = [];
        $counts = ['unanswered' => 0, 'subscribed' => 0, 'blocked' => 0, 'invalid' => 0, 'duplicate' => 0];
        foreach ($rows as $row) {
            $at    = 'Zeile ' . $row['line'] . ': ';
            $email = $row['email'];
            if (!self::isEmail($email)) {
                $counts['invalid']++;
                $notes[] = $at . ($email === '' ? 'keine E-Mail-Adresse' : '«' . $email . '» ist keine E-Mail-Adresse');
                continue;
            }
            if (isset($seen[$email])) {
                $counts['duplicate']++;
                $notes[] = $at . $email . ' steht schon in Zeile ' . $seen[$email];
                continue;
            }
            $seen[$email] = $row['line'];
            if (isset($reasons[$email]) || ($states[$email] ?? '') === NewsletterSubscriber::STATE_UNSUBSCRIBED) {
                $counts['blocked']++;
                $why     = ($reasons[$email] ?? '') === NewsletterSuppression::REASON_UNDELIVERABLE ? 'unzustellbar' : 'abgemeldet';
                $notes[] = $at . $email . ' steht auf der Sperrliste (' . $why . ') — bleibt gesperrt';
                continue;
            }
            if (($states[$email] ?? '') === NewsletterSubscriber::STATE_ACTIVE) {
                $counts['subscribed']++;
                continue;
            }
            if ($row['langNote'] !== '') {
                $notes[] = $at . 'Sprache «' . $row['langNote'] . '» gibt es hier nicht — die Standardsprache gilt';
            }
            if (isset($states[$email])) {
                $counts['unanswered']++;   // the one state left: never asked
            }
            $new[] = ['line' => $row['line'], 'email' => $email, 'name' => $row['name'], 'language' => $row['language'], 'letter' => $row['letter'], 'first' => $row['first']];
        }

        return new ImportPreview(count($rows), $new, $counts['subscribed'], $counts['blocked'], $counts['invalid'], $counts['duplicate'], $notes, $counts['unanswered']);
    }

    /**
     * «Übernehmen»: the check again; when it gives the preview the operator saw (`$fingerprint`),
     * its NEW rows become a yes — consent source as given, consent time = `$now` (the click).
     *
     * @param list<array{line: int, email: string, name: string, language: string, langNote: string, letter: string, first: string}> $rows
     * @return int addresses written
     * @throws SubscriberRefused the consent source is missing
     * @throws ImportChanged     the result is not the previewed one — nothing written
     */
    public function apply(array $rows, string $consentSource, string $fingerprint, string $actor, \DateTimeImmutable $now): int
    {
        $consentSource = trim($consentSource);
        if ($consentSource === '') {
            throw new SubscriberRefused('Bitte angeben, woher die Einwilligung kommt.', 'consent_source');
        }
        $preview = $this->check($rows);
        if (!hash_equals($preview->fingerprint(), $fingerprint)) {
            throw new ImportChanged($preview);
        }
        if ($preview->new === []) {
            return 0;
        }
        try {
            $this->records->exclusively(fn() => $this->em->getTransaction(NewsletterSubscriber::class)->run(function () use ($preview, $consentSource, $actor, $now): void {
                foreach ($preview->new as $row) {
                    if (!$this->records->recordConsent($row['email'], $row['name'], $row['language'], $consentSource, $now, $actor, $now, $row['letter'], $row['first'])) {
                        throw new ImportChanged($preview);
                    }
                }
            }));
        } catch (ImportChanged) {
            // Someone answered for one of the addresses in the same moment — the unit of work is rolled back.
            throw new ImportChanged($this->check($rows));
        }

        return $preview->newCount();
    }

    // ── helpers ──────────────────────────────────────────────────────────

    /** Whether the outbox would take the address (the rule «Adresse sperren» and the mail use). */
    public static function isEmail(string $email): bool
    {
        if ($email === '' || mb_strlen($email) > NewsletterSubscriber::EMAIL_LENGTH) {
            return false;
        }
        try {
            (new Message())->to($email);

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /** @return array{line: int, email: string, name: string, language: string, langNote: string, letter: string, first: string} */
    private static function row(int $line, string $email, string $name, string $language, string $langNote, string $letter = '', string $first = ''): array
    {
        $email = trim($email, " \t\"'");
        if (stripos($email, 'mailto:') === 0) {
            $email = substr($email, 7);
        }

        return [
            'line'     => $line,
            'email'    => mb_strtolower(trim($email)),
            'name'     => mb_substr(trim($name, " \t\"'"), 0, NewsletterSubscriber::NAME_LENGTH),
            'language' => $language,
            'langNote' => $langNote,
            'letter'   => mb_substr(trim($letter, " \t\"'"), 0, NewsletterSubscriber::LETTER_LENGTH),
            'first'    => mb_substr(trim($first, " \t\"'"), 0, NewsletterSubscriber::NAME_LENGTH),
        ];
    }

    /** «E-Mail-Adresse » → `emailadresse` — the header cell without case, BOM, spaces and punctuation. */
    private static function headerKey(string $cell): string
    {
        return (string) preg_replace('/[^a-z]/', '', strtr(mb_strtolower(trim($cell, " \t\"'\xEF\xBB\xBF")), ['é' => 'e', 'è' => 'e', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue']));
    }

    private function suppressions(): NewsletterSuppressionRepository
    {
        return $this->em->getRepository(NewsletterSuppression::class);
    }

    private function subscribers(): NewsletterSubscriberRepository
    {
        return $this->em->getRepository(NewsletterSubscriber::class);
    }
}
