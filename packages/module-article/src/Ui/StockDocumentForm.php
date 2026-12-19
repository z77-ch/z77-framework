<?php
namespace Z77\Module\Article\Ui;

use Z77\Module\Article\Entities\Variant;
use Z77\Module\Article\Stock\Entities\StockDocument;
use Z77\Module\Article\Stock\InvalidStockDocumentException;
use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Module\Article\Stock\StockDocumentDraft;
use Z77\Module\Article\Stock\StockDocumentLine;
use Z77\Module\Article\Stock\StockKind;
use Z77\Module\Article\Stock\Thousandths;

/**
 * What was typed in the window «Lagerbewegung» ({@see StockDocumentControllerTrait}) — note and
 * rows as TEXT, so a refusal shows them again — and its way into a {@see StockDocumentDraft}.
 *
 * The quantity is typed WITHOUT a sign for every kind but the correction (board «Lager · 3»): goods
 * receipt and opening balance add, shrinkage and breakage subtract; the draft carries the signed
 * change. A row without article and quantity is no line. Pure — the articles are handed in.
 */
final class StockDocumentForm
{
    private const EMPTY_ROW = ['article' => '', 'quantity' => ''];

    private string $note = '';

    /** @var list<array{article: string, quantity: string}> */
    private array $rows = [];

    /** @var array<string, string> */
    private array $errors = [];

    /** @var array<int, array<string, string>> row → field → text */
    private array $rowErrors = [];

    /** @var list<int> draft line → row */
    private array $lineRows = [];

    public function __construct(public readonly string $kind)
    {
        if (!StockKind::isManual($kind)) {
            throw new \InvalidArgumentException("'{$kind}' is no kind of a manual stock document");
        }
    }

    /** An empty window: one row, with the article it was opened for (the ⋮ of a Bestand row). */
    public function startBlank(string $article = ''): self
    {
        $this->rows = [['article' => $article] + self::EMPTY_ROW];

        return $this;
    }

    /** @param array<string, mixed> $post */
    public function fromPost(array $post): self
    {
        $text       = static fn(mixed $v): string => is_string($v) ? trim($v) : '';
        $this->note = $text($post['note'] ?? null);
        $this->rows = [];
        foreach (is_array($post['rows'] ?? null) ? $post['rows'] : [] as $row) {
            if (is_array($row)) {
                $this->rows[] = ['article' => $text($row['article'] ?? null), 'quantity' => $text($row['quantity'] ?? null)];
            }
        }

        return $this;
    }

    /** «+ Artikel» and × without the script; false = no such operation. */
    public function applyOp(string $op): bool
    {
        if ($op === 'add-article') {
            $this->rows[] = self::EMPTY_ROW;

            return true;
        }
        if (preg_match('/^remove:(\d+)$/', $op, $m)) {
            unset($this->rows[(int) $m[1]]);
            $this->rows = array_values($this->rows);

            return true;
        }

        return false;
    }

    /** @return list<string> the article numbers typed */
    public function numbers(): array
    {
        return array_values(array_unique(array_filter(array_column($this->rows, 'article'), static fn(string $n): bool => $n !== '')));
    }

    /**
     * The draft, or null with the errors at their fields.
     *
     * @param array<string, Variant> $articles number → article, only those that exist
     */
    public function toDraft(array $articles, string $actor): ?StockDocumentDraft
    {
        $this->errors = $this->rowErrors = $this->lineRows = [];
        if ($this->note === '') {
            $this->errors['note'] = $this->kind === StockKind::RECEIPT ? 'Bitte angeben, woher die Ware kommt.' : 'Bitte einen Grund angeben.';
        } elseif (mb_strlen($this->note) > StockDocument::NOTE_LENGTH) {
            $this->errors['note'] = 'Höchstens ' . StockDocument::NOTE_LENGTH . ' Zeichen.';
        }
        $lines = [];
        foreach ($this->rows as $i => $row) {
            if ($row === self::EMPTY_ROW) {
                continue;
            }
            $variant = $articles[$row['article']] ?? null;
            if ($row['article'] === '') {
                $this->rowErrors[$i]['article'] = 'Artikel fehlt.';
            } elseif ($variant === null) {
                $this->rowErrors[$i]['article'] = 'Artikel ' . $row['article'] . ' gibt es nicht.';
            } elseif (!$variant->getProduct()->isStockRelevant()) {
                $this->rowErrors[$i]['article'] = 'Artikel ' . $row['article'] . ' führt keinen Bestand.';
            }
            $quantity = $this->quantity($row['quantity'], $i);
            if ($variant !== null && $quantity !== null) {
                $lines[]          = new StockDocumentLine((int) $variant->getId(), $quantity);
                $this->lineRows[] = $i;
            }
        }
        if ($this->rows === [] || array_filter($this->rows, static fn(array $r): bool => $r !== self::EMPTY_ROW) === []) {
            $this->rows = $this->rows === [] ? [self::EMPTY_ROW] : $this->rows;
            $this->rowErrors[0]['article'] = 'Mindestens einen Artikel erfassen.';
        }
        if ($this->errors !== [] || $this->rowErrors !== []) {
            return null;
        }

        return new StockDocumentDraft($this->kind, $this->note, $actor, $lines);
    }

    /** What the service refused, at the row it came from. */
    public function applyErrors(InvalidStockDocumentException $refusal): void
    {
        foreach ($refusal->errors as $key => $text) {
            if ($key === 'note') {
                $this->errors['note'] = $text;
            } else {
                $this->rowErrors[0]['article'] = $text;
            }
        }
        foreach ($refusal->lineErrors as $line => $text) {
            $this->rowErrors[$this->lineRows[$line] ?? 0]['quantity'] = $text;
        }
    }

    public function note(): string { return $this->note; }

    /** @return list<array{article: string, quantity: string}> */
    public function rows(): array { return $this->rows; }

    public function error(string $field): string { return $this->errors[$field] ?? ''; }

    public function rowError(int $row, string $field): string { return $this->rowErrors[$row][$field] ?? ''; }

    /** @return list<string> the DOM ids of the refused fields, in document order */
    public function invalidIds(): array
    {
        $ids = isset($this->errors['note']) ? ['stock-note'] : [];
        foreach ($this->rows as $i => $row) {
            foreach (array_keys(self::EMPTY_ROW) as $field) {
                if ($this->rowError($i, $field) !== '') {
                    $ids[] = "stock-row-{$i}-{$field}";
                }
            }
        }

        return $ids;
    }

    /** The sign a typed quantity gets: −1 subtracts (shrinkage, breakage), else 1. */
    public function direction(): int
    {
        return StockKind::sign($this->kind) === -1 ? -1 : 1;
    }

    /** The stock after $row, as text; '' while its quantity is no number. */
    public function after(array $row, int $onHand): string
    {
        $typed = self::parse($row['quantity']);

        return $typed === null ? '' : QuantityFormat::of($onHand + $this->direction() * $typed);
    }

    /** The signed change of a typed quantity, or null with the error at the field. */
    private function quantity(string $typed, int $row): ?int
    {
        $value = self::parse($typed);
        $error = match (true) {
            $typed === ''                                        => 'Menge fehlt.',
            $value === null                                      => 'Menge als Zahl mit höchstens drei Dezimalen, z. B. 2 oder 0.25.',
            $value === 0                                         => 'Menge darf nicht 0 sein.',
            !Thousandths::fits($value)                           => 'Diese Menge ist zu gross.',
            $value < 0 && $this->kind !== StockKind::CORRECTION  => 'Menge ohne Minuszeichen eingeben.',
            default                                              => null,
        };
        if ($error !== null) {
            $this->rowErrors[$row]['quantity'] = $error;

            return null;
        }

        return $this->direction() * $value;
    }

    /** «1'200», «0,75», «−1», «+3» → thousandths; null = no number of at most three places. */
    private static function parse(string $typed): ?int
    {
        $value = str_replace(["'", '’', ' ', "\u{00A0}", '−', ','], ['', '', '', '', '-', '.'], $typed);
        if (!preg_match('/^([+-]?)(\d{1,15}(?:\.\d{0,3})?|\.\d{1,3})$/', $value, $m)) {
            return null;
        }
        $abs = Thousandths::of(rtrim(str_starts_with($m[2], '.') ? '0' . $m[2] : $m[2], '.'));

        return $m[1] === '-' ? -$abs : $abs;
    }
}
