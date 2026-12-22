<?php

/**
 * module-order harness (CLI) — P7 slim steps 3, 5 and 6 (`docs/03-development/p7-order-plan.md`
 * §4.2, §4.3, §5, §6, §8, §11): the order status as data, the sales order's one write path, the
 * status change, the stock call.
 *
 * What is load-bearing here:
 *
 *   - (S, offline) the status invariants of the validator (within a row and across the rows), the
 *     SEED passes them, exactly one active `invoiceBooked` and one `deliveryNoteTarget` in the seed;
 *   - (N, offline) N1: no code path SELECTS a status by its code (`byCode('…')`, `findByCode('…')`,
 *     a comparison of a status code with a literal) — selection is by flag; N2: module-debtor and
 *     module-article never name `Z77\Module\Order`; no superglobal in the package; the navigation
 *     seed parses and its parent is module-debtor's group;
 *   - (T, offline) the rules of `OrderStatuses` over the seed: initial = lowest active level,
 *     startable, delivery-note target and booked by FLAG; transitions forward / lateral / backward,
 *     backward barred with an invoice, the booked status never a target, an inactive one neither;
 *     the stock TARGETS per line — reserved / consumed from the flags, negative kept, lump-sum
 *     article = one unit, free and text lines skipped, children included;
 *   - (D, offline) `OrderInvoiceDraft::of()`: kind, contact, dates (service date falls back to the
 *     invoice date), price mode, payment target, subject «Auftrag {nr} · {Betreff}», lines 1:1
 *     with types, children beneath their parent, origins;
 *   - (M, database) migrations + `diff` clean; the range `order`; create draws 1, 2; a bad draft
 *     refused per field with nothing drawn; update keeps line identity; a stale version refused;
 *     the log rows; the stock SPY receives the FULL state on create, status change, line add /
 *     edit / delete; a REFUSING ledger → the reason flow (refused without, the reason logged with
 *     the confirmation); D7 (final → read-only; with an invoice: backward barred, edit refused,
 *     forward allowed); the delivery-note status forward only, a reprint writes nothing;
 *     M50–M59 `adoptClosed()` / `raiseOrderNumbers()` — a closed legacy order adopted (number kept, range raised, idempotent,
 *     closed status only, a posted invoice of the customer, the lines as billed, never a stock call);
 *     M63–M72 the REAL stock ledger (P7b stage 1 — no ledger injected, `StockLedgers::default()`):
 *     the journal after create, Termin, a quantity edit, the delivery note (and its reprint), a
 *     quantity raised / lowered in Geliefert (refused without a reason, nothing saved), a return
 *     line, «Erledigt», back to Termin with a reason, «Löschen …»; an exempt order books nothing.
 *     T601–T604, F601, M601–M603 the hint «verfügbar» (P7b stage 6): the rule, the window, real orders;
 *     M73–M81 the GO-LIVE (P7b stage 4): orders that stood in Termin / Geliefert while the journal was
 *     empty are brought in by `OrderService::resyncStock()` — what counts as missing, one order
 *     locked by somebody else, the repeat, a reversal that needs a reason, the time limit, the window's
 *     actions, and the duration per order (`Z77_TEST_RESYNC_ORDERS=<n>` for a larger run); M76a–M76c
 *     while the step is pending the window «Lagerbewegung» takes a goods receipt only; M76d, M77b no
 *     stocktake is opened or closed until it is done.
 *
 * Run: php tests/module-order.php
 * S, N, T and D need the monorepo's vendor/ (Doctrine Collections for the entities in memory) —
 * `composer install` in the root. M needs what tests/module-debtor.php needs — a reachable
 * MariaDB and the `z77test` credentials in `%USERPROFILE%\.z77\mariadb.txt` or Z77_TEST_DB_*;
 * without them M is reported SKIPPED and the exit code reflects the offline sections only.
 */

$root     = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$autoload = $root . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "module-order: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(1);
}
require $autoload;

use Z77\Module\Article\Entities\Product;
use Z77\Module\Article\Entities\Variant;
use Z77\Module\Article\Stock\StockConfirmation;
use Z77\Module\Article\Stock\StockLedger;
use Z77\Module\Article\Stock\StockReasonRequiredException;
use Z77\Module\Article\Stock\StockRequest;
use Z77\Module\Article\Stock\StockResult;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Debtor\Entities\InvoiceKind;
use Z77\Module\Debtor\Entities\LineType;
use Z77\Module\Order\Entities\OrderPhase;
use Z77\Module\Order\Entities\OrderStatus;
use Z77\Module\Order\Entities\SalesOrder;
use Z77\Module\Order\Entities\SalesOrderLine;
use Z77\Module\Order\Close\InvoiceableOrdersCheck;
use Z77\Module\Order\Invoicing\OrderInvoiceDraft;
use Z77\Module\Order\Pdf\OrderPdf;
use Z77\Module\Order\Services\OrderStatuses;
use Z77\Module\Order\Stock\OrderStockTargets;
use Z77\Module\Order\Ui\BookingSelection;
use Z77\Module\Order\Ui\OrderForm;
use Z77\Module\Order\Ui\OrderListing;
use Z77\Module\Order\Validators\OrderStatusValidator;
use Z77\Module\Vat\Calculation\PriceMode;
use Z77\Shared\Money\Money;

$pass = 0;
$fail = 0;

/** $detail (what was seen) is printed under a FAIL only — a check passes it to make a failure readable. */
function check(string $label, bool $ok, mixed $detail = null): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}\n" . (is_string($detail) && $detail !== '' ? "       got: {$detail}\n" : ''); }
}

/** Sets a server-controlled id (the database's job) on an entity built in memory. */
function withId(object $entity, int $id): object
{
    $ref = new \ReflectionProperty($entity, 'id');
    $ref->setValue($entity, $id);

    return $entity;
}

/** A status row of $phase. */
function status(string $code, OrderPhase $phase, bool $default = false, bool $active = true, ?int $id = null, int $position = 10): OrderStatus
{
    $row = new OrderStatus(['code' => $code, 'label' => ucfirst($code), 'phase' => $phase->value, 'position' => $position, 'phase_default' => $default, 'active' => $active]);

    return $id === null ? $row : withId($row, $id);
}

$seedFile = $root . '/packages/module-order/data/framework/order/order_statuses.default.json';
$seedRaw  = (string) file_get_contents($seedFile);
$seed     = array_map(static fn(array $r) => withId(new OrderStatus($r), (int) $r['id']), json_decode($seedRaw, true, flags: JSON_THROW_ON_ERROR));
$byCode   = [];
foreach ($seed as $row) {
    $byCode[$row->getCode()] = $row;
}

// ── S. the status master data (offline) ──────────────────────────────────

echo "S. Order status master data (offline)\n";
check('S1 the seed is UTF-8 without BOM and holds the eight statuses along the ladder, each in its phase — «Fakturiert» and «Gebucht» both closed (owner 2026-10-24)',
    !str_starts_with($seedRaw, "\xEF\xBB\xBF") && array_keys($byCode) === ['opened', 'scheduled', 'delivered', 'to-invoice', 'invoiced', 'booked', 'done', 'cancelled']
    && array_map(static fn($s) => $s->getPhase()->value, $seed) === ['new', 'confirmed', 'delivered', 'delivered', 'closed', 'closed', 'closed', 'cancelled']
    && $byCode['invoiced']->getLabel() === 'Fakturiert' && $byCode['booked']->getLabel() === 'Gebucht');
check('S2 every seed row passes the field run, and no seed row takes a switch from another (one start, one action default per phase)',
    array_filter($seed, static fn($s) => !(new OrderStatusValidator($s))->isValid() || OrderStatuses::takeovers($s, $seed) !== ['start' => [], 'default' => [], 'posting' => []]) === []);
check('S3 ONE start status for all — «opened» —, one action default per phase an action moves into: scheduled, delivered, invoiced; none for «new» and «cancelled» (owner 2026-10-16); ONE posting status — booked (owner 2026-10-24)',
    array_values(array_map(static fn($s) => $s->getCode(), array_filter($seed, static fn($s) => $s->isStart()))) === ['opened']
    && array_values(array_map(static fn($s) => $s->getCode(), array_filter($seed, static fn($s) => $s->isPhaseDefault()))) === ['scheduled', 'delivered', 'invoiced']
    && array_values(array_map(static fn($s) => $s->getCode(), array_filter($seed, static fn($s) => $s->isSetOnPosting()))) === ['booked']);
$startIn = static function (string $code, OrderPhase $phase, bool $active = true, ?int $id = null): OrderStatus {
    $row = new OrderStatus(['code' => $code, 'label' => ucfirst($code), 'phase' => $phase->value, 'position' => 10, 'start' => true, 'phase_default' => false, 'active' => $active]);
    return $id === null ? $row : withId($row, $id);
};
$taken = static fn(array $t, string $flag): array => array_map(static fn($s) => $s->getCode(), $t[$flag]);
check('S4 setting a switch TAKES it (owner 2026-10-16): a start status in «Termin» takes it from «opened»; a second action default takes it within its phase only; inactive, own stored copy and a switch the phase does not know take nothing',
    $taken(OrderStatuses::takeovers($startIn('ordered', OrderPhase::Confirmed), $seed), 'start') === ['opened']
    && $taken(OrderStatuses::takeovers(status('ordered', OrderPhase::Confirmed, true), $seed), 'default') === ['scheduled']
    && OrderStatuses::takeovers(status('ordered', OrderPhase::Confirmed, true, false), $seed) === ['start' => [], 'default' => [], 'posting' => []]
    && OrderStatuses::takeovers($byCode['scheduled'], $seed) === ['start' => [], 'default' => [], 'posting' => []]
    && OrderStatuses::takeovers($startIn('ready', OrderPhase::Delivered), $seed)['start'] === []
    && !$startIn('ready', OrderPhase::Delivered)->isStart() && !status('enquiry', OrderPhase::Cancelled, true)->isPhaseDefault());
check('S4b a status file of 2026-10-15 (no `start`) reads its «new» default as THE start status; with `start` the key decides',
    (new OrderStatus(['code' => 'opened', 'label' => 'Offerte', 'phase' => 'new', 'phase_default' => true]))->isStart()
    && !(new OrderStatus(['code' => 'opened', 'label' => 'Offerte', 'phase' => 'new', 'start' => false, 'phase_default' => true]))->isStart()
    && !(new OrderStatus(['code' => 'scheduled', 'label' => 'Termin', 'phase' => 'confirmed', 'phase_default' => true]))->isStart());
$postingIn = static fn(string $code, OrderPhase $phase, bool $default = false): OrderStatus => new OrderStatus(['code' => $code, 'label' => ucfirst($code), 'phase' => $phase->value, 'position' => 30, 'phase_default' => $default, 'set_on_posting' => true, 'active' => true]);
$s5Both = new OrderStatusValidator($postingIn('posted', OrderPhase::Closed, true));
check('S4c «Wird gesetzt beim Verbuchen» (owner 2026-10-24): only in «closed» (elsewhere it reads as off); setting it TAKES it from «booked»; on the same row as «Wird gesetzt beim Fakturieren» refused (`set_on_posting`); without an active posting status postingTarget() is null',
    $postingIn('posted', OrderPhase::Closed)->isSetOnPosting() && !$postingIn('ready', OrderPhase::Delivered)->isSetOnPosting()
    && $taken(OrderStatuses::takeovers($postingIn('posted', OrderPhase::Closed), $seed), 'posting') === ['booked']
    && OrderStatuses::takeovers($postingIn('ready', OrderPhase::Delivered), $seed)['posting'] === []
    && !$s5Both->isValid() && $s5Both->hasFieldError('set_on_posting') && (new OrderStatusValidator($byCode['booked']))->isValid()
    && (new OrderStatuses(array_values(array_filter($seed, static fn($s) => !$s->isSetOnPosting()))))->postingTarget() === null);
$bad = new OrderStatus(['code' => 'pickup', 'label' => 'Abholbereit', 'phase' => 'ready', 'position' => -1]);
$v   = new OrderStatusValidator($bad);
check('S5 the field run: an unknown phase, a position out of 0–999, a bad code are field errors; a good row passes',
    !$v->isValid() && $v->hasFieldError('phase') && $v->hasFieldError('position')
    && !(new OrderStatusValidator(status('Bad Code', OrderPhase::New)))->isValid() && (new OrderStatusValidator(status('pickup', OrderPhase::Delivered)))->isValid());
check('S6 a stored phase the validator would refuse (a hand-edited file) reads as «new» — no stock, no booking print: the safe side',
    $bad->getPhase() === OrderPhase::New && $bad->getPhaseValue() === 'ready');

// ── N. one way only (offline) ────────────────────────────────────────────

echo "N. Selection by flag, module direction (offline)\n";
/** The code of every PHP file under $dir without its comments. */
$codeOf = static function (string $dir): array {
    $out = [];
    $it  = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!str_ends_with($file->getFilename(), '.php')) {
            continue;
        }
        $code = '';
        foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }
        $out[str_replace('\\', '/', $file->getPathname())] = $code;
    }

    return $out;
};
$orderCode = $codeOf($root . '/packages/module-order');
$codePattern = '/(?:byCode|findByCode)\(\s*[\'"]|(?:getCode|getStatusCode|getToCode|getFromCode)\(\)\s*[!=]==?\s*[\'"]|[\'"]\s*[!=]==?\s*\$\w+->(?:getCode|getStatusCode)\(\)/';
check('N1 no code path in module-order selects a status by a literal code (selection by flag, ADR-043)',
    array_filter($orderCode, static fn(string $c) => preg_match($codePattern, $c) === 1) === [] && count($orderCode) > 20);
$named = static fn(array $code, string $needle): array => array_keys(array_filter($code, static fn(string $c) => str_contains($c, $needle)));
check('N2 module-debtor and module-article never name Z77\\Module\\Order or OrderStatus (one way only, plan §3)',
    $named($codeOf($root . '/packages/module-debtor'), 'Module\\Order') === [] && $named($codeOf($root . '/packages/module-article'), 'Module\\Order') === []
    && $named($codeOf($root . '/packages/module-article'), 'OrderStatus') === []);
check('N3 no superglobal in module-order (HTTP input only through Request, Rule 4)', array_filter($orderCode, static fn(string $c) => preg_match('/\$_(GET|POST|SERVER|REQUEST|COOKIE)\b/', $c) === 1) === []);
check('N4 the stock seam is called in ONE place — OrderService::syncStock() (plan §8.3)',
    $named($orderCode, '->bringTo(') === [$root . '/packages/module-order/src/Services/OrderService.php'] && substr_count($orderCode[$root . '/packages/module-order/src/Services/OrderService.php'], '->bringTo(') === 1);
$navSeed   = json_decode((string) file_get_contents($root . '/packages/module-order/data/framework/routing/navigation.d/module-order.json'), true);
$debtorNav = array_column(json_decode((string) file_get_contents($root . '/packages/module-debtor/data/framework/routing/navigation.d/module-debtor.json'), true), null, 'key');
$navByKey  = is_array($navSeed) ? array_column($navSeed, null, 'key') : [];
$route     = static fn(array $e): array => [$e['module'], $e['group'], $e['controller'], $e['action']];
check('N5 the navigation seed parses: «Auftragsstatus» sort 10 under debtor\'s «stammdaten-auftraege», route backend/order/order-status/list',
    count($navByKey) === 2 && ($navByKey['auftragsstatus']['sort_key'] ?? null) === 10
    && $navByKey['auftragsstatus']['parent_key'] === 'stammdaten-auftraege' && isset($debtorNav['stammdaten-auftraege'])
    && $route($navByKey['auftragsstatus']) === ['backend', 'order', 'order-status', 'list']);
check('N6 «Aufträge» (auftraege-liste) is the FIRST entry of debtor\'s area «auftraege» (sort 0; debtor\'s entries 1–5: Rechnungen, Faktura-Journal, Debitoren, Zahlungseingänge, Mahnungen — ADR-054), route backend/order/order/list',
    ($navByKey['auftraege-liste']['parent_key'] ?? null) === 'auftraege' && $navByKey['auftraege-liste']['sort_key'] === 0 && isset($debtorNav['auftraege'])
    && $route($navByKey['auftraege-liste']) === ['backend', 'order', 'order', 'list']
    && [$debtorNav['rechnungen']['sort_key'], $debtorNav['faktura-journal']['sort_key'], $debtorNav['debitoren']['sort_key'], $debtorNav['zahlungseingaenge']['sort_key'], $debtorNav['mahnungen']['sort_key']] === [1, 2, 3, 4, 5]);

// ── T. transitions and stock targets (offline) ───────────────────────────

echo "T. Phases, transitions and stock targets (offline)\n";
$rules = new OrderStatuses($seed);
check('T1 the phases carry the behaviour: reserve only in «confirmed», consume in «delivered» and «closed», book in «confirmed» / «delivered», locked «closed» / «cancelled», a quote only «new», the delivery note from «confirmed»',
    array_map(static fn(OrderPhase $p) => [$p->reservesStock(), $p->consumesStock(), $p->isBookable(), $p->isLocked(), $p->isQuote(), $p->allowsDeliveryNote()], OrderPhase::cases()) === [
        [false, false, false, false, true, false], [true, false, true, false, false, true], [false, true, true, false, false, true],
        [false, true, false, true, false, false], [false, false, false, true, false, false],
    ]
    && array_map(static fn(OrderPhase $p) => $p->rank(), OrderPhase::cases()) === [1, 2, 3, 4, 5]);
check('T2 initial = THE start status (also one in «Termin», owner 2026-10-16); without an active one, the first ACTIVE of «new» by position; none active → null',
    $rules->initial()?->getCode() === 'opened'
    && (new OrderStatuses(array_merge(array_map(static fn($s) => $s->getCode() === 'opened' ? status('opened', OrderPhase::New, true, false, 1) : $s, $seed), [status('enquiry', OrderPhase::New, position: 30), status('lead', OrderPhase::New, position: 20)])))->initial()?->getCode() === 'lead'
    && (new OrderStatuses([status('x', OrderPhase::New, true, false)]))->initial() === null
    && (new OrderStatuses(array_merge(array_map(static fn($s) => $s->getCode() === 'opened' ? status('opened', OrderPhase::New, false, true, 1) : $s, $seed), [$startIn('direct', OrderPhase::Confirmed, true, 99)])))->initial()?->getCode() === 'direct');
check('T3 the default per phase — what an action sets; startable = every active status of «new», «confirmed», «delivered»',
    array_map(static fn(OrderPhase $p) => $rules->defaultOf($p)?->getCode(), OrderPhase::cases()) === ['opened', 'scheduled', 'delivered', 'invoiced', 'cancelled']
    && $rules->postingTarget()?->getCode() === 'booked'
    && array_map(static fn($s) => $s->getCode(), $rules->startable()) === ['opened', 'scheduled', 'delivered', 'to-invoice']);
check('T4 an action moves only FORWARD into its phase: a quote → «scheduled» / «delivered»; an order in or past the phase → null (a reprint)',
    $rules->actionTarget($byCode['opened'], OrderPhase::Confirmed)?->getCode() === 'scheduled' && $rules->actionTarget($byCode['opened'], OrderPhase::Delivered)?->getCode() === 'delivered'
    && $rules->actionTarget($byCode['scheduled'], OrderPhase::Confirmed) === null && $rules->actionTarget($byCode['to-invoice'], OrderPhase::Delivered) === null
    && $rules->actionTarget($byCode['booked'], OrderPhase::Delivered) === null);
$refused = static fn(string $from, string $to, bool $invoice): ?string => $rules->refusal($byCode[$from], $byCode[$to], $invoice)[0] ?? null;
check('T5 forward and lateral are free without an invoice (opened → scheduled → delivered → to-invoice → done); with one nothing — not even booked → done (owner 2026-10-20)', $refused('opened', 'scheduled', false) === null && $refused('scheduled', 'delivered', false) === null
    && $refused('delivered', 'to-invoice', false) === null && $refused('to-invoice', 'delivered', false) === null && $refused('to-invoice', 'done', false) === null && $refused('booked', 'done', true) === OrderStatuses::INVOICED);
check('T6 backward is allowed WITHOUT an invoice, refused WITH one', $refused('delivered', 'opened', false) === null && $refused('cancelled', 'scheduled', false) === null
    && $refused('done', 'scheduled', true) === OrderStatuses::INVOICED);
check('T7 the default of «closed» («Fakturiert») is reached by «Fakturieren» only, the posting status («Gebucht») by «Journal verbuchen» only — never a target by hand (owner 2026-10-24)', $refused('to-invoice', 'invoiced', false) === OrderStatuses::BOOKED_TARGET && $refused('done', 'invoiced', true) === OrderStatuses::BOOKED_TARGET
    && $refused('to-invoice', 'booked', false) === OrderStatuses::POSTED_TARGET && $refused('invoiced', 'booked', true) === OrderStatuses::POSTED_TARGET
    && array_values(array_filter(array_map(static fn($s) => $s->getCode(), $rules->targets($byCode['to-invoice'], false)), static fn($c) => in_array($c, ['invoiced', 'booked'], true))) === []);
check('T8 «cancelled» only without an invoice; a cancelled order may be reopened', $refused('scheduled', 'cancelled', false) === null && $refused('done', 'cancelled', true) === OrderStatuses::INVOICED
    && $refused('cancelled', 'opened', false) === null);
check('T9 the same status and an inactive target are refused; an order may SIT in an inactive one',
    $refused('opened', 'opened', false) === OrderStatuses::SAME
    && $rules->refusal($byCode['opened'], status('gone', OrderPhase::Confirmed, active: false), false)[0] === OrderStatuses::INACTIVE_TARGET
    && $rules->refusal(status('gone', OrderPhase::Confirmed, active: false), $byCode['delivered'], false) === null);
check('T10 the targets offered from «done» with an invoice: lateral only, never booked, never cancelled; from «to-invoice» without one: every other but booked',
    array_map(static fn($s) => $s->getCode(), $rules->targets($byCode['done'], true)) === []
    && array_map(static fn($s) => $s->getCode(), $rules->targets($byCode['to-invoice'], false)) === ['opened', 'scheduled', 'delivered', 'done', 'cancelled']);

// The quiet hint «verfügbar 18 Fl.» (P7b stage 6, owner Q10 / board answer 11) — the rule, pure.
$hOf   = static fn(array $lines, array $available): array => \Z77\Module\Order\Stock\AvailabilityHints::of(array_map(static fn(array $l) => ['variant' => $l[0], 'unit' => $l[2] ?? 'Fl.', 'quantity' => $l[1]], $lines), $available);
$hShow = static fn(?OrderPhase $phase, bool $exempt = false): bool => \Z77\Module\Order\Stock\AvailabilityHints::applyTo($phase, $exempt);
check('T601 the hint stands only where the quantity is GREATER than what is available (equal says nothing), with the article\'s unit; 0 and negative stock are told; the quantity is read as typed («1\'000», «2,5»)',
    $hOf([[11, '19'], [12, '18']], [11 => 18000, 12 => 18000]) === ['verfügbar 18 Fl.', ''] && $hOf([[11, '1', 'Stk'], [12, '0.5', '']], [11 => 0, 12 => -3000]) === ['verfügbar 0 Stk', 'verfügbar −3']
    && $hOf([[11, "1'000"], [12, '2,5', 'kg']], [11 => 999500, 12 => 2250]) === ['verfügbar 999.5 Fl.', 'verfügbar 2.25 kg']);
check('T602 two rows of the same article share it: what the rows above ask for is gone for the next, whatever stands between them',
    $hOf([[11, '10'], [12, '1'], [11, '10'], [11, '1']], [11 => 15000, 12 => 5000]) === ['', '', 'verfügbar 5 Fl.', 'verfügbar −5 Fl.']);
check('T603 nothing is said — and nothing taken — by a row without an article, an article that keeps no stock, a return, an empty or unreadable quantity; one text per row',
    $hOf([[null, '99'], [13, '99'], [11, '-5'], [11, ''], [11, 'zwei'], [11, '0'], [11, '3']], [11 => 3000]) === ['', '', '', '', '', '', ''] && $hOf([], [11 => 1]) === []);
check('T604 shown while the goods are still to be taken: a new order, Eröffnet, Termin — not Geliefert, closed, cancelled, nor an exempt order',
    $hShow(null) && array_map(static fn(OrderPhase $p) => $hShow($p), OrderPhase::cases()) === [true, true, false, false, false] && !$hShow(OrderPhase::Confirmed, true));

// An order in memory: an article line (2), a child article line (1) beneath it, a negative article line (-1),
// a lump-sum article line, a free line, a text line.
$contact = withId(new Contact(['kind' => 'organisation', 'company' => 'Muster AG']), 7);
$product = new Product('harness', new \DateTimeImmutable('2026-10-14'));
$variantA = withId(new Variant($product), 11);
$variantB = withId(new Variant($product), 12);
$order   = withId(new SalesOrder(42, $contact, 'scheduled', SalesOrder::SOURCE_BACKEND, null, 'harness', new \DateTimeImmutable('2026-10-14 10:00')), 5);
$order->describe($contact, 'Wein für das Fest', new \DateTimeImmutable('2026-10-14'), null, null, PriceMode::Net, 'CHF', 'lukb', null, null);
$chf     = static fn(string $d) => Money::fromDecimal($d, 'CHF');
$mk      = static function (int $id, int $pos, ?SalesOrderLine $parent, LineType $type, ?Variant $variant, string $text, ?string $qty, ?string $price, ?string $tax = 'UN', ?string $acc = '3400') use ($order, $chf): SalesOrderLine {
    $line = withId(new SalesOrderLine($order), $id);
    $line->write($pos, $parent, $type, $variant, $variant?->getNumber() ?? null, $text, $qty, $qty === null ? null : 'Fl.', $price === null ? null : $chf($price), 0, $tax, $acc);
    $order->addLine($line);

    return $line;
};
$l1 = $mk(101, 1, null, LineType::Service, $variantA, 'Pinot Noir 2022', '2', '24.50');
$l2 = $mk(102, 2, $l1, LineType::Service, $variantB, 'Geschenkkarton', '1', '0.00');
$l3 = $mk(103, 3, null, LineType::Service, $variantA, 'Rücknahme', '-1', '24.50');
$l4 = $mk(104, 4, null, LineType::LumpSum, $variantB, 'Versandpauschale', null, '12.00');
$l5 = $mk(105, 5, null, LineType::Service, null, 'Degustation', '1.5', '80.00');
$l6 = $mk(106, 6, null, LineType::Text, null, 'Danke!', null, null, null, null);
$shape  = static fn(array $targets): array => array_map(static fn($t) => [$t->lineRef, $t->variantId, $t->reserved, $t->consumed], $targets);
$expect = static fn(string $r1, string $c1, string $r2, string $c2, string $r3, string $c3, string $r4, string $c4): array => [['101', 11, $r1, $c1], ['102', 12, $r2, $c2], ['103', 11, $r3, $c3], ['104', 12, $r4, $c4]];
check('T11 phase «new»: every ARTICLE line (children included), all zero — free and text lines not sent',
    $shape(OrderStockTargets::of($order->getLines(), OrderPhase::New)) === $expect('0.000', '0.000', '0.000', '0.000', '0.000', '0.000', '0.000', '0.000'));
check('T12 «confirmed» reserves the quantity; a negative quantity stays negative (an inflow); a lump-sum article = one unit',
    $shape(OrderStockTargets::of($order->getLines(), OrderPhase::Confirmed)) === $expect('2.000', '0.000', '1.000', '0.000', '-1.000', '0.000', '1.000', '0.000'));
check('T13 «delivered» and «closed» consume the quantity, the reservation goes to zero',
    $shape(OrderStockTargets::of($order->getLines(), OrderPhase::Delivered)) === $expect('0.000', '2.000', '0.000', '1.000', '0.000', '-1.000', '0.000', '1.000')
    && $shape(OrderStockTargets::of($order->getLines(), OrderPhase::Closed)) === $shape(OrderStockTargets::of($order->getLines(), OrderPhase::Delivered)));
check('T14 «cancelled»: everything back to zero (the ledger demands the reason — not the order)',
    $shape(OrderStockTargets::of($order->getLines(), OrderPhase::Cancelled)) === $expect('0.000', '0.000', '0.000', '0.000', '0.000', '0.000', '0.000', '0.000'));
$unsaved = new SalesOrderLine($order);
$unsaved->write(7, null, LineType::Service, $variantA, '1', 'x', '1', null, $chf('1.00'), 0, 'UN', '3400');
check('T15 an article line without its id (not flushed) is refused — the line id IS the stock reference',
    (static function () use ($unsaved) { try { OrderStockTargets::of([$unsaved], OrderPhase::Confirmed); } catch (\LogicException) { return true; } return false; })());
$order->removeLine($unsaved);
check('T16 the line guards its shape: a child beneath a text line, a nested child, a rounding line, a text line with an article are refused',
    (static function () use ($order, $l6, $l2, $variantA, $chf) {
        $count = 0;
        foreach ([
            fn() => (new SalesOrderLine($order))->write(9, $l6, LineType::Service, null, null, 'x', '1', null, $chf('1.00'), 0, 'UN', '3400'),
            fn() => (new SalesOrderLine($order))->write(9, $l2, LineType::Service, null, null, 'x', '1', null, $chf('1.00'), 0, 'UN', '3400'),
            fn() => (new SalesOrderLine($order))->write(9, null, LineType::Rounding, null, null, 'x', null, null, $chf('0.05'), 0, null, '3400'),
            fn() => (new SalesOrderLine($order))->write(9, null, LineType::Text, $variantA, '1', 'x', null, null, null, 0, null, null),
        ] as $fn) {
            try { $fn(); } catch (\LogicException) { $count++; }
        }
        return $count === 4;
    })());

// ── D. the invoice drafted from the order (offline) ──────────────────────

echo "D. OrderInvoiceDraft mapping (offline)\n";
$draft = OrderInvoiceDraft::of($order, new \DateTimeImmutable('2026-10-31 15:30'));
check('D1 kind invoice, the contact, the invoice date (a day), the service date falls back to it, no address (debtor snapshots the invoice address), no terms (the profile\'s)',
    $draft->kind === InvoiceKind::Invoice && $draft->contactId === 7 && $draft->invoiceDate->format('Y-m-d H:i') === '2026-10-31 00:00'
    && $draft->serviceFrom?->format('Y-m-d') === '2026-10-31' && $draft->serviceTo === null && $draft->address === null && $draft->paymentTermsCode === null);
check('D2 price mode, currency, payment target and the subject «Auftrag 42 · Wein für das Fest» (D10); origin order / 42',
    $draft->priceMode === PriceMode::Net && $draft->currency === 'CHF' && $draft->paymentTargetCode === 'lukb'
    && $draft->subject === 'Auftrag 42 · Wein für das Fest' && $draft->sourceType === 'order' && $draft->sourceRef === '42');
check('D3 the top-level lines 1:1 in document order, the child BENEATH its parent',
    array_map(static fn($l) => $l->text, $draft->lines) === ['Pinot Noir 2022', 'Rücknahme', 'Versandpauschale', 'Degustation', 'Danke!']
    && count($draft->lines[0]->children) === 1 && $draft->lines[0]->children[0]->text === 'Geschenkkarton');
$first = $draft->lines[0];
check('D4 a line carries type, quantity, unit, price, discount, tax code, account and its origin order-line / id',
    $first->type === LineType::Service && $first->quantity === '2' && $first->unit === 'Fl.' && $first->unitPrice?->toDecimal() === '24.50'
    && $first->discountPercent === 0 && $first->taxCode === 'UN' && $first->revenueAccount === '3400' && $first->sourceType === 'order-line' && $first->sourceRef === '101');
check('D5 a lump sum without quantity, a negative quantity kept, a text line without price / tax / account',
    $draft->lines[2]->type === LineType::LumpSum && $draft->lines[2]->quantity === null && $draft->lines[1]->quantity === '-1'
    && $draft->lines[4]->type === LineType::Text && $draft->lines[4]->unitPrice === null && $draft->lines[4]->taxCode === null && $draft->lines[4]->revenueAccount === null);
$billTo = new \Z77\Module\Debtor\Entities\AddressSnapshot('', '', '', 'Muster AG Buchhaltung', '', 'Postfach', '220', '8712', 'Stäfa', 'CH');
$order->describe($contact, 'Wein für das Fest', new \DateTimeImmutable('2026-10-14'), null, null, PriceMode::Net, 'CHF', 'lukb', null, null, $billTo);
check('D5b a billing snapshot on the order (bill_*, 2026-10-17) is the booked invoice address; none → null (debtor takes the customer address)',
    $order->billingAddress() === $billTo && OrderInvoiceDraft::of($order, new \DateTimeImmutable('2026-10-31'))->address === $billTo);
$billMail = new \Z77\Module\Debtor\Entities\AddressSnapshot('', '', '', 'Muster AG', '', 'Postfach', '220', '8712', 'Stäfa', 'CH', ' rechnung@muster.ch ', ' 044 000 00 00 ');
$order->describe($contact, 'Wein für das Fest', new \DateTimeImmutable('2026-10-14'), null, null, PriceMode::Net, 'CHF', 'lukb', null, null, $billMail);
check('D5b2 the billing snapshot carries the address\'s e-mail and phone (2026-10-22, trimmed) into the invoice draft — where the document is e-mailed; not part of the printed lines; contactLine() «e-mail · phone»',
    OrderInvoiceDraft::of($order, new \DateTimeImmutable('2026-10-31'))->address?->getEmail() === 'rechnung@muster.ch'
    && OrderInvoiceDraft::of($order, new \DateTimeImmutable('2026-10-31'))->address?->getPhone() === '044 000 00 00'
    && $billMail->lines() === ['Muster AG', 'Postfach 220', '8712 Stäfa'] && $billMail->contactLine() === 'rechnung@muster.ch · 044 000 00 00' && $billTo->contactLine() === ''
    && $billTo->getEmail() === '' && $billTo->getPhone() === '');
$order->describe($contact, 'Wein für das Fest', new \DateTimeImmutable('2026-10-14'), null, null, PriceMode::Net, 'CHF', 'lukb', null, null, null, 'disc-2-10');
check('D5c the order\'s payment terms (2026-10-18) are the booked invoice\'s; none (D1) → null = the debtor profile\'s',
    $order->getPaymentTermsCode() === 'disc-2-10' && OrderInvoiceDraft::of($order, new \DateTimeImmutable('2026-10-31'))->paymentTermsCode === 'disc-2-10'
    && $order->getPaymentTargetCode() === 'lukb');
$order->describe($contact, '  ', new \DateTimeImmutable('2026-10-14'), new \DateTimeImmutable('2026-10-01'), new \DateTimeImmutable('2026-10-10'), PriceMode::Gross, 'CHF', null, null, null);
$draft2 = OrderInvoiceDraft::of($order, new \DateTimeImmutable('2026-10-31'));
check('D6 without a Betreff the subject is «Auftrag 42»; the head\'s service period wins; gross; no payment target',
    $draft2->subject === 'Auftrag 42' && $draft2->serviceFrom?->format('Y-m-d') === '2026-10-01' && $draft2->serviceTo?->format('Y-m-d') === '2026-10-10'
    && $draft2->priceMode === PriceMode::Gross && $draft2->paymentTargetCode === null);
// The «Betreffname» (owner 2026-10-21): stored normalised on the order, travels with the subject.
$order->describe($contact, 'Wein für das Fest', new \DateTimeImmutable('2026-10-14'), null, null, PriceMode::Net, 'CHF', 'lukb', null, null, subjectLabel: ' Projekt: ');
$draft3 = OrderInvoiceDraft::of($order, new \DateTimeImmutable('2026-10-31'));
check('D7 the «Betreffname» (owner 2026-10-21): stored trimmed without the trailing colon, the order prints «Projekt: Wein für das Fest»; the invoice draft carries it beside «Auftrag 42 · …» (it prints «Projekt: Auftrag 42 · Wein für das Fest»); without a label (D2) null',
    $order->getSubjectLabel() === 'Projekt' && $order->subjectLine() === 'Projekt: Wein für das Fest'
    && $draft3->subjectLabel === 'Projekt' && $draft3->subject === 'Auftrag 42 · Wein für das Fest'
    && \Z77\Module\Debtor\Invoicing\SubjectLabel::line($draft3->subjectLabel, $draft3->subject) === 'Projekt: Auftrag 42 · Wein für das Fest'
    && $draft->subjectLabel === null && $draft2->subjectLabel === null);
$order->describe($contact, '  ', new \DateTimeImmutable('2026-10-14'), new \DateTimeImmutable('2026-10-01'), new \DateTimeImmutable('2026-10-10'), PriceMode::Gross, 'CHF', null, null, null);

// The line code (owner 2026-10-22): stored on the order line, carried into the invoice draft; no field, a hidden input.
$ocOrder = withId(new SalesOrder(43, $contact, 'scheduled', SalesOrder::SOURCE_BACKEND, null, 'harness', new \DateTimeImmutable('2026-10-14 10:00')), 6);
$ocOrder->describe($contact, 'Code', new \DateTimeImmutable('2026-10-14'), null, null, PriceMode::Net, 'CHF', 'lukb', null, null);
$ocLine = withId(new SalesOrderLine($ocOrder), 301);
$ocLine->write(1, null, LineType::Service, $variantA, '1', 'Pinot', '1', 'Fl.', $chf('24.50'), 0, 'UN', '3400', 'W-01');
$ocOrder->addLine($ocLine);
$ocText = withId(new SalesOrderLine($ocOrder), 302);
$ocText->write(2, null, LineType::Text, null, null, 'Danke', null, null, null, 0, null, null);
$ocOrder->addLine($ocText);
$ocDraft = OrderInvoiceDraft::of($ocOrder, new \DateTimeImmutable('2026-10-31'));
$ocThrows = static function (callable $fn, string $class): bool {
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class; }
    return false;
};
check('D8 the line code: write() stores it (getCode()), none = null; an untrimmed, an empty or a 17-character code is refused by the entity; OrderInvoiceDraft carries it into the invoice line draft (LineDraft::$code); SalesOrderLine::CODE_LENGTH is debtor\'s',
    $ocLine->getCode() === 'W-01' && $ocText->getCode() === null && $ocDraft->lines[0]->code === 'W-01' && $ocDraft->lines[1]->code === null
    && SalesOrderLine::CODE_LENGTH === \Z77\Module\Debtor\Entities\InvoiceLine::CODE_LENGTH && SalesOrderLine::CODE_LENGTH === 16
    && $ocThrows(fn() => (new SalesOrderLine($ocOrder))->write(9, null, LineType::Text, null, null, 'x', null, null, null, 0, null, null, ' W '), \LogicException::class)
    && $ocThrows(fn() => (new SalesOrderLine($ocOrder))->write(9, null, LineType::Text, null, null, 'x', null, null, null, 0, null, null, ''), \LogicException::class)
    && $ocThrows(fn() => (new SalesOrderLine($ocOrder))->write(9, null, LineType::Text, null, null, 'x', null, null, null, 0, null, null, str_repeat('x', 17)), \LogicException::class));
$ocL = \Z77\Module\Order\Services\OrderLineDraft::class;
$ocForm = (new OrderForm())->startFrom($ocOrder);
$ocPost = (new OrderForm())->fromPost(['contact' => '7', 'order_date' => '2026-10-14', 'rows' => [
    ['type' => 'service', 'article' => '1001', 'quantity' => '1', 'code' => ' W-02 '],
    ['type' => 'text', 'text' => 'Danke'],
]])->toDraft(['1001' => 11], ['' => null]);
$ocEdit = (string) file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderController/edit.tpl.php');
check('D9 OrderLineDraft: `code` is the last named parameter (default null) — article(code:), text(code:) and beneath() keep it; the window: startFrom() rows carry it, a posted row\'s `code` reaches the draft (trimmed like every row field), a row without one sends \'\'; the window shows it as the eyebrow field above the text (owner 2026-11-12) through the kernel partial `partials/rowText` (F21), empty for a new row',
    $ocL::article(11, '1', code: 'A')->code === 'A' && $ocL::text('x', code: 'T')->code === 'T' && $ocL::article(11, '1', code: 'P')->beneath($ocL::text('c'))->code === 'P'
    && (new $ocL())->code === null
    && array_column($ocForm->rows(), 'code') === ['W-01', ''] && $ocPost !== null && $ocPost->lines[0]->code === 'W-02' && $ocPost->lines[1]->code === ''
    && str_contains($ocEdit, "\$this->partial('partials/rowText', [") && str_contains($ocEdit, "'code' => \$row['code'] ?? '', 'codeLength' => SalesOrderLine::CODE_LENGTH,")
    && !str_contains($ocEdit, '[code]"') && str_contains($ocEdit, "'tax_code' => '', 'code' => ''];"));

// The group head (owner 2026-12-22, ADR-043 addendum 2026-12-22): a top-level title, article and text lines beneath it.
$gOrder = withId(new SalesOrder(45, $contact, 'scheduled', SalesOrder::SOURCE_BACKEND, null, 'harness', new \DateTimeImmutable('2026-12-22 10:00')), 8);
$gOrder->describe($contact, 'Gruppen', new \DateTimeImmutable('2026-12-22'), null, null, PriceMode::Net, 'CHF', 'lukb', null, null);
$gMk = static function (int $id, int $pos, ?SalesOrderLine $parent, LineType $type, ?Variant $variant, string $text, ?string $qty = null, ?string $price = null, ?string $code = null) use ($gOrder, $chf): SalesOrderLine {
    $line = withId(new SalesOrderLine($gOrder), $id);
    $line->write($pos, $parent, $type, $variant, $variant?->getNumber(), $text, $qty, $qty === null ? null : 'Fl.', $price === null ? null : $chf($price), 0, $variant === null ? null : 'UN', $variant === null ? null : '3400', $code);
    $gOrder->addLine($line);

    return $line;
};
$gHead  = $gMk(401, 1, null, LineType::Group, null, "Montage\nim Erdgeschoss", code: 'G-1');
$gArt   = $gMk(402, 2, $gHead, LineType::Service, $variantA, 'Pinot', '2', '30.00');
$gTxt   = $gMk(403, 3, $gHead, LineType::Text, null, 'inkl. Material');
$gEmpty = $gMk(404, 4, null, LineType::Group, null, 'Hinweise');
$gTop   = $gMk(405, 5, null, LineType::Service, $variantB, 'Karton', '1', '5.00');
$gInv   = OrderInvoiceDraft::of($gOrder, new \DateTimeImmutable('2026-12-31'));
check('DG1 OrderInvoiceDraft carries the group head 1:1 (type, title, code, its lines BENEATH it like a priced parent\'s children); an empty group stays a top-level line of its own; no price, tax or account on the head',
    array_map(static fn($l) => $l->type, $gInv->lines) === [LineType::Group, LineType::Group, LineType::Service]
    && $gInv->lines[0]->text === "Montage\nim Erdgeschoss" && $gInv->lines[0]->code === 'G-1' && $gInv->lines[0]->unitPrice === null && $gInv->lines[0]->taxCode === null && $gInv->lines[0]->revenueAccount === null
    && array_map(static fn($l) => [$l->type, $l->sourceRef], $gInv->lines[0]->children) === [[LineType::Service, '402'], [LineType::Text, '403']]
    && $gInv->lines[1]->children === [] && $gInv->lines[0]->sourceRef === '401');
check('DG2 the stock ignores the group head: only the ARTICLE lines are sent (the one beneath the group too), whatever the phase',
    $shape(OrderStockTargets::of($gOrder->getLines(), OrderPhase::Confirmed)) === [['402', 11, '2.000', '0.000'], ['405', 12, '1.000', '0.000']]
    && !$gHead->isArticleLine() && !$gEmpty->isArticleLine());
check('DG3 the line guards the group head: never beneath another line (an article, a group), no article, quantity, price, tax or account; a child beneath a text line still refused; one beneath a group accepted',
    $ocThrows(fn() => (new SalesOrderLine($gOrder))->write(9, $gTop, LineType::Group, null, null, 'g', null, null, null, 0, null, null), \LogicException::class)
    && $ocThrows(fn() => (new SalesOrderLine($gOrder))->write(9, $gEmpty, LineType::Group, null, null, 'g', null, null, null, 0, null, null), \LogicException::class)
    && $ocThrows(fn() => (new SalesOrderLine($gOrder))->write(9, null, LineType::Group, $variantA, '1', 'g', null, null, null, 0, null, null), \LogicException::class)
    && $ocThrows(fn() => (new SalesOrderLine($gOrder))->write(9, null, LineType::Group, null, null, 'g', '1', null, null, 0, null, null), \LogicException::class)
    && $ocThrows(fn() => (new SalesOrderLine($gOrder))->write(9, null, LineType::Group, null, null, 'g', null, null, $chf('1.00'), 0, null, null), \LogicException::class)
    && $ocThrows(fn() => (new SalesOrderLine($gOrder))->write(9, $gTxt, LineType::Text, null, null, 't', null, null, null, 0, null, null), \LogicException::class)
    && !$ocThrows(fn() => (new SalesOrderLine($gOrder))->write(9, $gEmpty, LineType::Text, null, null, 't', null, null, null, 0, null, null), \LogicException::class));
$gWin    = (new OrderForm())->startFrom($gOrder);
$gBack   = (new OrderForm())->fromPost(['contact' => '7', 'order_date' => '2026-12-22', 'rows' => $gWin->rows()])->toDraft(array_fill_keys(array_filter(array_column($gWin->rows(), 'article')), 11), ['' => null]);
$gFirst  = (new OrderForm())->fromPost(['contact' => '7', 'order_date' => '2026-12-22', 'rows' => [['type' => 'group', 'child' => '1', 'text' => 'eingerückt']]]);
$gIndent = (new OrderForm())->fromPost(['contact' => '7', 'order_date' => '2026-12-22', 'rows' => [['type' => 'text', 'text' => 'oben'], ['type' => 'group', 'child' => '1', 'text' => 'eingerückt']]])->toDraft([], ['' => null]);
$gOps    = (new OrderForm())->fromPost(['contact' => '7', 'rows' => [['type' => 'service', 'article' => '1001']]]);
$gOpsOk  = $gOps->applyOp('add-group');
check('DG4 the window\'s form: «Gruppe» in OrderForm::TYPES; startFrom() reads the head and its indented lines as rows (type `group`, the lines `child`), they post back as the group with its two lines; an indented group is sent as such (the SERVICE refuses it, M84) — as the first row the form refuses it like any indented first row; «+ Gruppe» without the script (op=add-group) appends an empty group row',
    OrderForm::TYPES['group'] === 'Gruppe'
    && array_map(static fn($r) => $r['type'] . ':' . $r['child'] . ':' . $r['id'], $gWin->rows()) === ['group::401', 'service:1:402', 'text:1:403', 'group::404', 'service::405']
    && $gWin->rows()[0]['code'] === 'G-1' && $gWin->rows()[0]['price'] === '' && $gWin->rows()[0]['quantity'] === ''
    && $gBack !== null && $gBack->lines[0]->type === 'group' && $gBack->lines[0]->id === 401 && count($gBack->lines[0]->children) === 2 && $gBack->lines[1]->type === 'group' && $gBack->lines[1]->children === []
    && $gFirst->toDraft([], ['' => null]) === null && $gFirst->rowError(0, 'child') !== ''
    && $gIndent !== null && $gIndent->lines[0]->children[0]->type === 'group'
    && $gOpsOk && array_column($gOps->rows(), 'type') === ['service', 'group']);

// ── L. the subject label, pure (offline) ─────────────────────────────────

echo "L. SubjectLabel — normalise, print, default, suggestions (offline)\n";
$SL = \Z77\Module\Debtor\Invoicing\SubjectLabel::class;
check('L1 normalize(): trimmed, one line, the trailing colon(s) stripped (the print adds «: »); empty → null',
    $SL::normalize('  Projekt:  ') === 'Projekt' && $SL::normalize("Ihre\n Bestellnummer ::") === 'Ihre Bestellnummer' && $SL::normalize('Ref.: 12') === 'Ref.: 12'
    && $SL::normalize(' : ') === null && $SL::normalize('') === null && $SL::normalize(null) === null);
check('L2 at most 80 characters after normalising (refused, never cut) — the columns are VARCHAR(80); the mandator repeats the length',
    $SL::LENGTH === 80 && !$SL::isTooLong(str_repeat('x', 80)) && $SL::isTooLong(str_repeat('x', 81)) && !$SL::isTooLong($SL::normalize(str_repeat('x', 80) . ':'))
    && \Z77\Module\Mandator\Entities\Mandator::SUBJECT_LABEL_LENGTH === $SL::LENGTH && \Z77\Module\Debtor\Entities\Invoice::SUBJECT_LABEL_LENGTH === $SL::LENGTH);
check('L3 line(): «Projekt: Text»; no label → the subject alone (unchanged output); a label without a subject prints nothing',
    $SL::line('Projekt', 'Text') === 'Projekt: Text' && $SL::line('Projekt:', ' Text ') === 'Projekt: Text' && $SL::line(null, 'Text') === 'Text' && $SL::line('', 'Text') === 'Text'
    && $SL::line('Projekt', '') === null && $SL::line('Projekt', '  ') === null && $SL::line(null, null) === null);
check('L4 resolve(): the debtor\'s own, else the global, else none',
    $SL::resolve('Referenz', 'Projekt') === 'Referenz' && $SL::resolve(null, 'Projekt:') === 'Projekt' && $SL::resolve(' ', 'Projekt') === 'Projekt' && $SL::resolve(null, '') === null);
check('L5 suggestions(): merged, normalised, without duplicates (case ignored), sorted, the over-long left out',
    $SL::suggestions(['Projekt', null, 'referenz:'], ['projekt', 'Betrifft', str_repeat('y', 81)], []) === ['Betrifft', 'Projekt', 'referenz']);

// ── V. the list's view tabs (offline) ────────────────────────────────────

echo "V. List tabs are the phases (offline)\n";
$viewOfSeed = array_combine(array_keys($byCode), array_map(static fn($s) => OrderListing::viewOf($s), array_values($byCode)));
check('V1 each seed status falls into the tab of its PHASE: opened → Eröffnet; scheduled → Termin; delivered, to-invoice → Geliefert; cancelled → Abgelegt (the phase `cancelled`, owner 2026-11-13) — the closed phase by who sets it (owner 2026-11-13): invoiced → Fakturiert, booked → Gebucht, done → Erledigt',
    $viewOfSeed === ['opened' => 'new', 'scheduled' => 'confirmed', 'delivered' => 'delivered', 'to-invoice' => 'delivered', 'invoiced' => 'invoiced', 'booked' => 'booked', 'done' => 'done', 'cancelled' => 'cancelled']);
check('V1b a NEW closed status set by hand lands in «Erledigt», one flagged «Journal verbuchen» in «Gebucht» — by the flags, not the code',
    OrderListing::viewOf(status('paid', OrderPhase::Closed)) === 'done' && OrderListing::viewOf($postingIn('posted', OrderPhase::Closed)) === 'booked'
    && OrderListing::codesOf('done', array_merge($seed, [status('paid', OrderPhase::Closed)])) === ['done', 'paid']);
check('V2 a NEW status lands in its tab without code (by phase), inactive ones still count; «Alle» filters nothing',
    OrderListing::viewOf(status('pickup', OrderPhase::Delivered)) === 'delivered'
    && OrderListing::codesOf('confirmed', array_merge($seed, [status('waiting', OrderPhase::Confirmed, active: false)])) === ['scheduled', 'waiting']
    && OrderListing::codesOf('all', $seed) === null && OrderListing::codesOf('invoiced', $seed) === ['invoiced'] && OrderListing::codesOf('booked', $seed) === ['booked'] && OrderListing::codesOf('done', $seed) === ['done']
    && OrderListing::codesOf('closed', $seed) === []);
check('V3 «Status» searches the labels (case-insensitive) within the tab — «Alle» too; no match = nothing',
    OrderListing::codesOf('all', $seed, 'FAKT') === ['to-invoice', 'invoiced'] && OrderListing::codesOf('booked', $seed, 'gebucht') === ['booked'] && OrderListing::codesOf('delivered', $seed, 'geliefert') === ['delivered']
    && OrderListing::codesOf('booked', $seed, 'termin') === []);
$cols = static fn(string $view): array => array_map(static fn($c) => $c->label !== '' ? $c->label : '[' . $c->ariaLabel . ']', OrderListing::definition('CHF', $view)->columns());
check('V5 the columns: the selection checkbox in the bookable tabs («Termin», «Geliefert»), «Zahlung» only in «Fakturiert» and «Gebucht», «Status» searchable; the default tab is «Termin», the second — «Eröffnet» stays first',
    $cols('confirmed')[0] === '[Auswahl]' && $cols('delivered')[0] === '[Auswahl]' && !in_array('[Auswahl]', $cols('new'), true) && !in_array('[Auswahl]', $cols('invoiced'), true)
    && in_array('Zahlung', $cols('invoiced'), true) && in_array('Zahlung', $cols('booked'), true) && !in_array('Zahlung', $cols('done'), true) && !in_array('Zahlung', $cols('all'), true)
    && OrderListing::definition('CHF')->column('f_status')->isSearchable()
    && OrderListing::definition('CHF')->extraDefault('view') === 'confirmed' && OrderListing::definition('CHF')->read([])->extra('view') === 'confirmed'
    && OrderListing::definition('CHF')->read(['view' => 'nonsense'])->extra('view') === 'confirmed'
    && array_keys(OrderListing::VIEWS) === ['new', 'confirmed', 'delivered', 'invoiced', 'booked', 'done', 'cancelled', 'all', 'deleted']);
$v5bLabels = array_values(array_filter($cols('booked'), static fn(string $l) => !str_starts_with($l, '[')));
$v5bSearch = OrderListing::search(OrderListing::definition('CHF', 'all')->read(['view' => 'all', 'f_invoice' => '2610001', 'sort' => 'invoice']), $seed);
check('V5b «Re-Nr.» is its own column between Status and Betrag in every tab (owner 2026-10-22), searched by number and sortable; «Zahlung» no longer carries the number',
    array_slice($v5bLabels, array_search('Status', $v5bLabels, true), 3) === ['Status', 'Re-Nr.', 'Betrag'] && in_array('Re-Nr.', $cols('confirmed'), true)
    && OrderListing::definition('CHF')->column('f_invoice')->isSearchable() && $v5bSearch->invoiceNumber === 2610001 && $v5bSearch->sort === 'invoice'
    && !str_contains((string) file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderController/_row.tpl.php'), '<small class="be-list__cell--muted"><?= e((string) $order->getInvoice()->getNumber())'));
$svc = OrderListing::search(OrderListing::definition('CHF', 'confirmed')->read(['view' => 'confirmed', 'f_service' => '11.2026', 'sort' => 'service']), $seed);
check('V6 «Leistung» (= «Leistung von», the delivery date of goods, owner 2026-10-16): searchable and sortable; a month searches the order day or period overlapping it, in the tab\'s codes',
    OrderListing::definition('CHF')->column('f_service')->isSearchable() && OrderListing::definition('CHF')->column('f_service')->sort === 'service'
    && $svc->serviceFrom === '2026-11-01' && $svc->serviceTo === '2026-11-30' && $svc->sort === 'service' && $svc->statusCodes === ['scheduled']);

// ── I. the booking print's selection and its idempotency (offline) ───────

echo "I. Booking selection and the repeated submit (offline)\n";
check('I1 pairs: `{id}:{version}` read, unique by id (the last wins), anything else dropped, at most 200',
    BookingSelection::pairs(['7:5', 'x', '8:1', '7:6', ['9:1'], '10:-1']) === [['id' => 7, 'version' => 6], ['id' => 8, 'version' => 1]]
    && BookingSelection::pairs('7:5') === [] && count(BookingSelection::pairs(array_map(static fn($i) => $i . ':1', range(1, 250)))) === 200);
$finalInvoice = withId(new \Z77\Module\Debtor\Entities\Invoice(InvoiceKind::Invoice, $contact, null, 'harness', new \DateTimeImmutable('2026-10-14')), 80);
(new \ReflectionProperty($finalInvoice, 'state'))->setValue($finalInvoice, \Z77\Module\Debtor\Entities\InvoiceState::Final->value);
$draftInvoice = withId(new \Z77\Module\Debtor\Entities\Invoice(InvoiceKind::Invoice, $contact, null, 'harness', new \DateTimeImmutable('2026-10-14')), 81);
$bookedOrder = withId(new SalesOrder(1, $contact, 'booked', SalesOrder::SOURCE_BACKEND, null, 'harness', new \DateTimeImmutable('2026-10-14')), 7);
$bookedOrder->linkInvoice($finalInvoice);
(new \ReflectionProperty($bookedOrder, 'version'))->setValue($bookedOrder, 6);
$openOrder = withId(new SalesOrder(2, $contact, 'to-invoice', SalesOrder::SOURCE_BACKEND, null, 'harness', new \DateTimeImmutable('2026-10-14')), 8);
(new \ReflectionProperty($openOrder, 'version'))->setValue($openOrder, 6);
$finder = static fn(array $orders): \Closure => static fn(int $id): ?SalesOrder => $orders[$id] ?? null;
check('I2 a repeat: every order linked to a FINAL invoice at the version it showed + 1 → the invoices to reprint, nothing booked',
    BookingSelection::bookedBy([['id' => 7, 'version' => 5]], $finder([7 => $bookedOrder])) === [80]);
check('I3 not a repeat: another version (edited since, booked by another print), an order without invoice, a gone order, an empty selection',
    BookingSelection::bookedBy([['id' => 7, 'version' => 4]], $finder([7 => $bookedOrder])) === null
    && BookingSelection::bookedBy([['id' => 7, 'version' => 5], ['id' => 8, 'version' => 5]], $finder([7 => $bookedOrder, 8 => $openOrder])) === null
    && BookingSelection::bookedBy([['id' => 9, 'version' => 1]], $finder([])) === null && BookingSelection::bookedBy([], $finder([])) === null);
$bookedOrder->linkInvoice($draftInvoice);
check('I4 an invoice that is not final is no repeat either', BookingSelection::bookedBy([['id' => 7, 'version' => 5]], $finder([7 => $bookedOrder])) === null);

// The booking print's answer since 2026-10-22 (step 3 of the mail plan): debtor's result list, not a PDF tab.
$orderTraitSrc = (string) file_get_contents($root . '/packages/module-order/src/Ui/OrderControllerTrait.php');
$confirmBookTpl = (string) file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderController/confirmBook.tpl.php');
$bookBody = substr($orderTraitSrc, (int) strpos($orderTraitSrc, 'protected function bookAction()'), 3200);
check('I5 the booking print posts in the SAME tab (no blank target, no data-submit-navigate) and answers — a booking and its repeat alike — with a 303 to debtor\'s RESULT LIST of the booked invoices (`/booking-result?ids=…`, «Zurück» = «Fakturiert»); the combined PDF is no longer the answer',
    str_contains($confirmBookTpl, '<form method="post" action="<?= e($actionBase) ?>/book" class="be-list__section">') && preg_match('/<form[^>]*target=/', $confirmBookTpl) === 0
    && substr_count($bookBody, '$this->redirect($this->orderBookingResult(') === 2 && !str_contains($orderTraitSrc, 'orderBookingPdf')
    && str_contains($orderTraitSrc, "\$this->orderInvoiceBase() . '/booking-result?'") && str_contains($orderTraitSrc, "'back' => \$this->orderListBase() . '/list?view=' . OrderListing::VIEW_INVOICED"));
check('I5b the booking print\'s confirm page offers the invoice preview per order (eye icon, new tab) before booking (owner 2026-10-22)',
    str_contains($confirmBookTpl, "/invoice-preview?id=' . \$order->getId()") && str_contains($confirmBookTpl, '#icon-eye'));
$orderKinds = new \Z77\Shared\Mail\DocumentMailKinds((require $root . '/packages/module-order/src/App/Config/orderConfig.inc.php')['documentMails']);
check('I6 the order declares its document mail kinds in the shape of debtor\'s (sent since 2026-11-13, M40–M47): quote, order-confirmation, delivery-note — each in de + en, subjects not ending in a number',
    array_keys($orderKinds->all()) === ['quote', 'order-confirmation', 'delivery-note']
    && array_filter(array_keys($orderKinds->all()), fn($k) => $orderKinds->languages($k) !== ['de', 'en'] || preg_match('/\d\s*$/', $orderKinds->get($k)['subject']['de']) === 1) === []);

// ── F. the window's form ↔ the draft (offline) ───────────────────────────

echo "F. OrderForm ↔ OrderDraft (offline)\n";
$form = (new OrderForm())->fromPost([
    'contact' => '6', 'subject' => ' Einführung ', 'order_date' => '2026-10-14', 'price_mode' => 'net', 'target' => 'lukb', 'ship' => 'a3', 'status' => 'opened',
    'rows' => [
        ['type' => 'service', 'article' => '1001', 'quantity' => '2', 'id' => '15'],
        ['type' => 'service', 'child' => '1', 'text' => 'Unterlagen', 'quantity' => '1', 'price' => '0', 'tax_code' => 'UN', 'account' => '3400'],
        ['type' => 'bogus', 'text' => '', 'price' => '', 'quantity' => '', 'article' => ''],
        ['type' => 'text', 'text' => 'Danke', 'id' => 'x1'],
        ['type' => 'service', 'article' => '1001', 'text' => 'mit Code', 'quantity' => '1', 'tax_code' => 'UR', 'account' => '3000'],
    ],
]);
$ship = new \Z77\Module\Debtor\Entities\AddressSnapshot('', '', 'Anna', 'Muster', '', 'Weg', '1', '4051', 'Basel', 'CH');
$fdPosted = $form->toDraft(['1001' => 11], ['' => null, 'a3' => $ship], 'harness');
$fd   = $form->withTarget('lukb')->toDraft(['1001' => 11], ['' => null, 'a3' => $ship], 'harness');
check('F1 the head: contact id, subject (the service trims), dates, the target the SERVER sets (a posted `target` is ignored since 2026-10-18), the chosen delivery address as snapshot, the start status',
    $fdPosted !== null && $fdPosted->paymentTargetCode === null && $fd !== null && $fd->contactId === 6 && $fd->orderDate === '2026-10-14' && $fd->paymentTargetCode === 'lukb' && $fd->deliveryAddress === $ship && $fd->statusCode === 'opened' && $fd->sourceRef === 'harness');
$fb = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'bill' => 'a3', 'rows' => []])->toDraft([], ['' => null], 'harness', ['' => null, 'a3' => $ship]);
$fbBad = new OrderForm();
$fbBad->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'bill' => 'a9', 'rows' => []]);
check('F1b the billing address (2026-10-17): the chosen one as snapshot; one the customer does not have is refused on its field',
    $fb !== null && $fb->billingAddress === $ship && $fb->deliveryAddress === null
    && $fbBad->toDraft([], ['' => null], null, ['' => null]) === null && $fbBad->error('bill') !== '' && in_array('order-bill', $fbBad->invalidIds(), true));
$fa = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'rows' => []])->adjust('ship', $ship);
$faPost = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'ship' => 'custom', 'ship_addr_name' => ' Lager Ost ', 'ship_addr_zip' => '8001', 'ship_addr_city' => 'Zürich', 'ship_addr_country' => 'ch', 'bill_addr_name' => 'ignored', 'rows' => []]);
$faDraft = $faPost->toDraft([], ['' => null], null, ['' => null]);
check('F1c «anpassen» (2026-10-18): the card switches to «custom», filled with the shown address; posted fields become THIS order\'s snapshot (trimmed); a card not on «custom» ignores its fields',
    $fa->header('ship') === OrderForm::ADDRESS_CUSTOM && $fa->customAddress('ship')->lines() === $ship->lines()
    && (new OrderForm())->adjust('bill', null)->customAddress('bill')->getCountry() === 'CH'
    && $faDraft !== null && $faDraft->deliveryAddress?->getName() === 'Lager Ost' && $faDraft->deliveryAddress->getCity() === 'Zürich'
    && $faDraft->deliveryAddress->getCountry() === 'CH' && $faDraft->billingAddress === null);
$shipMail = new \Z77\Module\Debtor\Entities\AddressSnapshot('', '', 'Anna', 'Muster', '', 'Weg', '1', '4051', 'Basel', 'CH', 'anna@muster.ch', '061 000 00 00');
$fm = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'rows' => []])->adjust('bill', $shipMail);
$fmPost = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'bill' => 'custom', 'bill_addr_name' => 'Muster AG', 'bill_addr_zip' => '8001', 'bill_addr_city' => 'Zürich', 'bill_addr_country' => 'CH', 'bill_addr_email' => ' buha@muster.ch ', 'bill_addr_phone' => ' 044 1 ', 'rows' => []]);
check('F1c2 «anpassen» carries the e-mail and phone (2026-10-22): the card starts with the shown address\'s, the posted `bill_addr_email` / `bill_addr_phone` become the order\'s snapshot (trimmed)',
    $fm->customAddress('bill')->getEmail() === 'anna@muster.ch' && $fm->customAddress('bill')->getPhone() === '061 000 00 00'
    && $fmPost->toDraft([], ['' => null], null, ['' => null])?->billingAddress?->getEmail() === 'buha@muster.ch'
    && $fmPost->toDraft([], ['' => null], null, ['' => null])?->billingAddress?->getPhone() === '044 1');
$casesTpl = file_get_contents(__DIR__ . '/../packages/module-order/res/view/templates/Backend/OrderController/_addressCases.tpl.php');
$traitSrc = file_get_contents(__DIR__ . '/../packages/module-order/src/Ui/OrderControllerTrait.php');
check('F1c3 the order window\'s address cards show the e-mail · phone small under the address (`be-form__hint`, the cases are snapshots); «angepasst» compares them too; the PDFs print no e-mail',
    str_contains($casesTpl, '$contactLine = $address?->contactLine()') && str_contains($casesTpl, '<div class="be-form__hint"><?= e($contactLine) ?></div>')
    && str_contains($traitSrc, '$now->contactLine() === $kept->contactLine()')
    && !str_contains(file_get_contents(__DIR__ . '/../packages/module-order/res/view/templates/pdf/order.tpl.php'), 'getEmail()')
    && !str_contains(file_get_contents(__DIR__ . '/../packages/module-order/res/view/templates/pdf/deliveryNote.tpl.php'), 'getEmail()'));
$ft = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'terms' => ' disc-2-10 ', 'rows' => []])->withTarget('lukb')->toDraft([], ['' => null]);
$ftEmpty = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'terms' => '', 'rows' => []])->toDraft([], ['' => null]);
$ftBlank = (new OrderForm())->startBlank(new \DateTimeImmutable('2026-10-18'), 6, 'lukb', 'opened', 'net-30');
check('F1d «Zahlungskonditionen» (2026-10-18): the posted code (trimmed) → paymentTermsCode beside the target; «wie beim Kunden» \'\' → null; startBlank() holds the preselected terms; FD and F1 carry none',
    $ft !== null && $ft->paymentTermsCode === 'disc-2-10' && $ft->paymentTargetCode === 'lukb' && $ftEmpty !== null && $ftEmpty->paymentTermsCode === null
    && $ftBlank->header('terms') === 'net-30' && $ftBlank->target() === 'lukb'
    && (new OrderForm())->startBlank(new \DateTimeImmutable('2026-10-18'), null, '', 'opened')->header('terms') === '' && $fd->paymentTermsCode === null);
check('F2 the lines: the article number → its variant id, the existing line keeps its id, a «unter» row beneath its parent, the empty row left out, a bogus id dropped',
    count($fd->lines) === 3 && $fd->lines[0]->variantId === 11 && $fd->lines[0]->id === 15 && count($fd->lines[0]->children) === 1
    && $fd->lines[0]->children[0]->text === 'Unterlagen' && $fd->lines[1]->type === 'text' && $fd->lines[1]->id === null);
$lump = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'rows' => [['type' => 'lump-sum', 'article' => '1001', 'quantity' => '1']]])->toDraft(['1001' => 11], ['' => null]);
check('F3 the order knows «Leistung» and «Text» (and since 2026-12-22 «Gruppe», DG4) — no «Pauschale» (owner 2026-10-18): a posted «lump-sum» reads as service; a row carries no tax code or account to the draft — the article (or a kept free line) decides (D3; `OrderLineDraft::$taxCode` / `$revenueAccount` belong to the import alone since 2026-12-04, the live service refuses them — M57)',
    OrderForm::TYPES === ['service' => 'Leistung', 'text' => 'Text', 'group' => 'Gruppe'] && $lump !== null && $lump->lines[0]->type === 'service'
    && $lump->lines[0]->taxCode === null && $lump->lines[0]->revenueAccount === null);
$form->applyErrors(['contact_id' => 'Kunde wählen.', 'lines.0.0.unit_price' => 'Preis fehlt.', 'lines.2.variant' => 'inaktiv', 'payment_target_code' => 'weg', 'payment_terms_code' => 'unbekannt', 'lines.9.text' => 'verirrt']);
check('F4 the service\'s field errors land on the form: the head by name (the terms on `terms` / #order-terms; the target — no field since 2026-10-18 — a general message), `lines.{path}.{field}` on the row the line came from',
    $form->error('contact') === 'Kunde wählen.' && $form->rowError(1, 'price') === 'Preis fehlt.' && $form->rowError(4, 'article') === 'inaktiv'
    && $form->error('target') === '' && $form->error('terms') === 'unbekannt' && $form->generalErrors() === ['weg', 'verirrt'] && $form->invalidIds()[0] === 'invoice-contact-name'   // the customer field's text (debtor's CustomerPicker, 2026-10-15)
    && $form->invalidIds()[1] === 'order-terms' && !in_array('order-target', $form->invalidIds(), true));
$bad = (new OrderForm())->fromPost(['contact' => '6', 'ship' => 'a99', 'rows' => [['article' => '9999', 'quantity' => '1'], ['child' => '1', 'text' => 'x', 'quantity' => '1', 'price' => '1']]]);
check('F5 what the form cannot read: an unknown article, a delivery address that is not the customer\'s, a «unter» row without a parent above',
    $bad->toDraft(['1001' => 11], ['' => null]) === null && $bad->rowError(0, 'article') !== '' && $bad->error('ship') !== '');
$bad2 = (new OrderForm())->fromPost(['contact' => '6', 'rows' => [['child' => '1', 'text' => 'x', 'quantity' => '1', 'price' => '1']]]);
check('F6 … a child as the first row is refused on its row', $bad2->toDraft([], ['' => null]) === null && $bad2->rowError(0, 'child') !== '');
$fresh = (new OrderForm())->startFrom($order);
check('F7 startFrom(): one row per line in position order with its id, the indent flag on the child, no empty row (the adders add); an article line shows no tax code, a kept free line its own (display only); a stored LUMP SUM shows as «Leistung» × 1',
    count($fresh->rows()) === 6 && $fresh->rows()[0]['id'] === '101' && $fresh->rows()[1]['child'] === '1' && $fresh->rows()[0]['tax_code'] === ''
    && $fresh->rows()[4]['tax_code'] === 'UN' && $fresh->rows()[0]['quantity'] === '2'
    && $fresh->rows()[3]['type'] === 'service' && $fresh->rows()[3]['quantity'] === '1' && $fresh->rows()[3]['id'] === '104'
    && !array_key_exists('account', $fresh->rows()[0]));
$termsOrder = withId(new SalesOrder(43, $contact, 'opened', SalesOrder::SOURCE_BACKEND, null, 'harness', new \DateTimeImmutable('2026-10-18 10:00')), 6);
$termsOrder->describe($contact, '', new \DateTimeImmutable('2026-10-18'), null, null, PriceMode::Net, 'CHF', null, null, null, null, 'disc-2-10');
check('F7b startFrom() reads the order\'s payment terms; an order without (existing rows: NULL) shows «wie beim Kunden» \'\'',
    (new OrderForm())->startFrom($termsOrder)->header('terms') === 'disc-2-10' && $fresh->header('terms') === '');
$keptTarget = (new OrderForm())->startFrom($order);
check('F7c an existing order keeps its stored payment target (no field in the window); startFrom() reads it, toDraft() sends it',
    (new OrderForm())->startFrom($termsOrder)->target() === '' && $keptTarget->withTarget('lukb')->toDraft(['W-1' => 11, 'W-2' => 12], ['' => null, OrderForm::SHIP_KEEP => null])?->paymentTargetCode === 'lukb');
// The rows as a sort order (owner 2026-10-18): the posted order is the order; the row submits without script.
$sorted = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'rows' => [
    3 => ['type' => 'text', 'text' => 'zuerst'],
    0 => ['type' => 'service', 'article' => '1001', 'quantity' => '1', 'id' => '15'],
    7 => ['type' => 'text', 'text' => 'darunter', 'child' => '1'],
]]);
$sortedDraft = $sorted->toDraft(['1001' => 11], ['' => null]);
check('F8 rows come back in POSTED order (core.js «rows» renumbers the names; the keys do not decide); an indented row hangs beneath the nearest row above that is not',
    $sortedDraft !== null && count($sortedDraft->lines) === 2 && $sortedDraft->lines[0]->text === 'zuerst' && $sortedDraft->lines[1]->id === 15
    && $sortedDraft->lines[1]->children[0]->text === 'darunter');
$ops = (new OrderForm())->fromPost(['contact' => '6', 'rows' => [['type' => 'service', 'article' => '1001'], ['type' => 'text', 'text' => 'weg'], ['type' => 'text', 'text' => 'bleibt']]]);
$opsOk = $ops->applyOp('add-article') && $ops->applyOp('add-text') && $ops->applyOp('remove:1') && !$ops->applyOp('save') && !$ops->applyOp('remove:x');
check('F9 the row submits without script: «+ Artikel» / «+ Textzeile» append an empty row of that kind, «remove:{i}» drops the posted row i (the rest closes up); any other op is no row op',
    $opsOk && array_column($ops->rows(), 'type') === ['service', 'text', 'service', 'text'] && $ops->rows()[1]['text'] === 'bleibt'
    && $ops->rows()[2]['article'] === '' && count($blankRows = (new OrderForm())->startBlank(new \DateTimeImmutable('2026-10-18'), null, '', 'opened')->rows()) === 1
    && $blankRows[0]['type'] === 'service' && $blankRows[0]['article'] === '');
// The price mode (owner 2026-10-18): the debtor's starts a new order; `prices_mode` = the mode the prices are in.
$grossStart = (new OrderForm())->startBlank(new \DateTimeImmutable('2026-10-18'), 6, '', 'opened', '', 'gross');
$switched   = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-18', 'price_mode' => 'gross', 'prices_mode' => 'net', 'rows' => [['article' => '1001', 'quantity' => '1', 'price' => '15.40']]]);
$switchedDraft = $switched->toDraft(['1001' => 11], ['' => null]);
$noShown    = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-18', 'price_mode' => 'gross', 'rows' => []])->toDraft([], ['' => null]);
check('F10 price mode: startBlank() takes the debtor\'s (gross → price_mode and prices_mode gross, anything else net); startFrom() renders prices_mode = the order\'s mode; a posted prices_mode travels as OrderDraft::$pricesMode and is ECHOED on a re-render (never set to the new mode by the server); none posted → \'\' (the service reads it as price_mode)',
    $grossStart->header('price_mode') === 'gross' && $grossStart->header('prices_mode') === 'gross'
    && (new OrderForm())->startBlank(new \DateTimeImmutable('2026-10-18'), null, '', 'opened', '', 'brutto')->header('price_mode') === 'net'
    && (new OrderForm())->startFrom($termsOrder)->header('prices_mode') === 'net'
    && $switchedDraft !== null && $switchedDraft->priceMode === 'gross' && $switchedDraft->pricesMode === 'net' && $switched->header('prices_mode') === 'net'
    && $noShown !== null && $noShown->pricesMode === '');
$orderTpl   = file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderController/edit.tpl.php');
$orderTrait = file_get_contents($root . '/packages/module-order/src/Ui/OrderControllerTrait.php');
$pickTrait  = file_get_contents($root . '/packages/module-debtor/src/Ui/CustomerPickerTrait.php');
$coreJs     = file_get_contents($root . '/packages/kernel/shared/res/assets/js/core.js');
check('F11 the window wires core.js «price mode»: the positions block is the scope, «Preise» its select, the hidden `prices_mode` its shown mode, each row\'s price and rate; the article answer carries `prices` (asked with prices=1); a customer choice sets `price_mode` from the debtor (`set-value`, debtor\'s shared answer); core.js has both',
    str_contains($orderTpl, 'data-sum data-price-mode>') && str_contains($orderTpl, 'data-price-mode-select') && str_contains($orderTpl, 'name="prices_mode" value="<?= e($form->header(\'prices_mode\')) ?>" data-price-mode-shown')
    && str_contains($orderTpl, 'data-price-mode-price') && str_contains($orderTpl, 'data-price-mode-rate')
    && str_contains($orderTrait, "getGetParameter('prices') === '1'") && str_contains($orderTrait, "['prices' => \$defaults['prices']]")
    && str_contains($pickTrait, "'set-value', ['target' => 'select[name=\"price_mode\"]'")
    && str_contains($coreJs, "registerCommand('set-value'") && str_contains($coreJs, '_Z77.core.priceMode.bind()') && str_contains($coreJs, "ask(source, { prices: '1' })"));
$orderSvcSrc = file_get_contents($root . '/packages/module-order/src/Services/OrderService.php');
check('F12 no document for a contact without a debtor profile (owner 2026-10-18; in the SERVICE since 2026-10-19 — M27): OrderService refuses a NEW customer without a profile on `contact_id` with debtor\'s sentence (DebtorProfileService::notDebtor), the window keeps no check of its own (no double message); «+ Kontakt» answers «Debitor anlegen» (customerDebtorPage), the picker asks it for a contact without a profile',
    str_contains($orderSvcSrc, "\$errors['contact_id'] = DebtorProfileService::notDebtor(\$contact);")
    && !str_contains($orderTrait, 'debtorRefusal(') && !str_contains($orderTrait, 'orderNotDebtor(') && str_contains($orderTrait, 'return $this->customerDebtorPage($contact')
    && !str_contains($orderTrait, 'Debitor wird er mit dem Buchungsdruck')
    && str_contains($pickTrait, 'if ($profile === null) {' . "\n" . '                return $this->customerDebtorPage(') && str_contains($pickTrait, '->open($contact, $terms, $mode)'));
check('F13 «Artikel wählen …» (owner 2026-10-19): the order mounts article\'s picker (the price from OrderService::articlePriceAt(), the context = the fill\'s fields); a row\'s magnifier opens it for THAT row (target = the row\'s article id, a new tab without the script), «+ Artikel» opens it for a new row and stays the no-script submit; the answer: set-value on the row + focus on its quantity, else add-row from the article template filled through the article field',
    str_contains($orderTrait, 'use ArticlePickerTrait;') && str_contains($orderTrait, "return ['order_date', 'service_from', 'price_mode'];")
    && str_contains($orderTrait, '$service->articlePriceAt($variant,')
    && str_contains($orderTpl, "\\Z77\\Module\\Article\\Ui\\ArticlePicker::url(\$pickUrl, ['target' => \$rid . 'article'] + \$pickState)")
    && str_contains($orderTpl, 'target="_blank" rel="noopener" data-window-open="<?= e($pick) ?>" data-window-with="<?= e($pickWith) ?>"')
    && str_contains($orderTpl, "\$pickWith  = 'order_date service_from price_mode';")
    && str_contains($orderTpl, '<span class="be-list__cell be-rows__article"><input class="be-input be-input--sm" type="text" id="<?= $rid ?>article" name="<?= $p ?>[article]"')
    && str_contains($orderTpl, 'name="op" value="add-article" formnovalidate data-window-open=') && !str_contains($orderTpl, 'data-row-add="article"')
    && str_contains($orderTpl, 'data-row-template="article"') && str_contains($orderTpl, 'data-fill-url="<?= e($actionBase . \'/article-defaults\') ?>"')
    && preg_match("#'set-value', \['target' => '\#' \. \\\$target#", $orderTrait) === 1 && str_contains($orderTrait, "'focus', ['target' => '#order-row-' . \$m[1] . '-quantity'")
    && str_contains($orderTrait, "'add-row', [") && str_contains($orderTrait, "'values' => ['[data-fill-url]' => \$variant->getNumber()]")
    && str_contains($coreJs, "registerCommand('add-row'") && str_contains($coreJs, "registerCommand('focus'") && str_contains($coreJs, "'data-window-with'"));
check('F14 the positions\' sticky top (owner 2026-10-20): the bar — title, «+ Artikel» / «+ Textzeile», «Preise» — and the column head in ONE `.be-rows__top` inside the rows grid, in a frame without a scrollport; no adders below the table',
    preg_match('#<div class="be-list__frame be-list__frame--stick">\s*<div class="be-list__table be-rows"[^
]*data-rows="rows" data-rows-enter="article"[^
]*>\s*<div class="be-rows__top">\s*<div class="be-form__block-head be-rows__bar">\s*<h3 class="be-list__section-title">Positionen</h3>#', $orderTpl) === 1
    && strpos($orderTpl, 'value="add-text"') < strpos($orderTpl, 'id="order-price_mode"')
    && strpos($orderTpl, 'id="order-price_mode"') < strpos($orderTpl, '<span class="be-list__col">Pos.</span>')
    && substr_count($orderTpl, 'class="be-rows__adders"') === 1);
check('F14b Enter in the positions (owner 2026-11-12): the rows carry `data-rows-enter="article"` — core.js «rows» moves on, asks the article\'s fill first, adds an article row after the last field and never saves (tests/core-js.mjs E)',
    substr_count($orderTpl, 'data-rows="rows" data-rows-enter="article"') === 1 && str_contains($orderTpl, '<template data-row-template="article">'));
check('F16 the status field of an existing order (owner 2026-10-20): editable → a select `status` (the current status + OrderStatuses::targets()), moved by «Speichern» (update(moveTo:)); locked → the link «Status ändern …» stays',
    str_contains($orderTpl, '} elseif ($statusChoices !== []) {') && str_contains($orderTpl, 'foreach ($statusChoices as $row) {')
    && str_contains($orderTpl, 'href="\' . e($actionBase . \'/status?id=\' . $id) . \'" data-window-link title="Status ändern …"')
    && str_contains($orderTrait, "'statusChoices'   => \$order !== null && \$refusal === null && \$status !== null && \$order->getInvoice() === null ? array_merge([\$status], \$statuses->targets(\$status, false)) : [],")
    && str_contains($orderTrait, '$service->update((int) $order->getId(), $version, $draft, $confirmation, $moveTo);'));
check('F17 a 0 total on the screens (owner 2026-10-20): the confirmation names it and leaves it out («Total 0 — keine Rechnung, ausgelassen …»), the window shows a hint UNDER the action row instead of «Buchungsdruck …» (owner 2026-10-21); an invoiced order\'s status is shown only',
    str_contains($orderTrait, "if (\$order->getTotalGross()?->isZero() ?? false) {") && str_contains($orderTrait, "'zero'   => \$zero,")
    && str_contains((string) file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderController/confirmBook.tpl.php'), 'Total 0, darum keine Rechnung. Ausgelassen:')
    && str_contains($orderTpl, 'if ($canBook && empty($zeroTotal)) {') && str_contains($orderTpl, '<?php if ($canBook && !empty($zeroTotal)): ?>') && str_contains($orderTpl, '} elseif ($invoice !== null) {')
    && str_contains($orderTpl, 'title="Rechnung fakturiert, der Status bleibt"'));
// ORDER-DIRTY-ACTIONS-001 (owner 2026-12-11): «Fakturieren …» left the window with the typed changes unsaved —
// lost, and the invoice drawn from the stored order. Every action on the SAVED order waits while the form is dirty.
$f17cShell = (string) file_get_contents($root . '/packages/module-backend/res/scss/components/_shell.scss');
check('F17c the window\'s actions on the SAVED order wait while the order form holds unsaved changes (ORDER-DIRTY-ACTIONS-001, backend-screen.md §4 — core.js `data-dirty-locks` on the form `order-form-<key>`, each with its «Erst speichern …» title): «Fakturieren …», «Neu fakturieren …», «Löschen …», «Drucken ▾» (summary + every item) and «Senden ▾» (summary + every item); core.js swallows the click in the capture phase; a waiting menu item is dimmed',
    str_contains($orderTpl, "\$formId = 'order-form-' . \$key;") && str_contains($orderTpl, 'id="order-form-<?= e($key) ?>"')
    && str_contains($orderTpl, "\$waits  = static fn(string \$why): string => ' data-dirty-locks=\"' . e(\$formId) . '\" data-dirty-locks-title=\"' . e(\$why) . '\"';")
    && str_contains($orderTpl, ". \$waits('Erst speichern. Fakturiert wird der gespeicherte Stand') . '>Fakturieren …</a>'")
    && str_contains($orderTpl, ". \$waits('Erst speichern. Neu fakturiert wird der gespeicherte Stand') . '>Neu fakturieren …</a>'")
    && str_contains($orderTpl, ". \$waits('Erst speichern oder schliessen. Die Frage ersetzt das Fenster, die Änderungen gingen verloren') . '>Löschen …</a>'")
    && str_contains($orderTpl, "\$printWaits = \$waits('Erst speichern. Gedruckt wird der gespeicherte Stand');")
    && str_contains($orderTpl, "\$sendWaits  = \$waits('Erst speichern. Gesendet wird der gespeicherte Stand');")
    && substr_count($orderTpl, "' . \$printWaits . '>") === 5 && substr_count($orderTpl, "' . \$sendWaits . '>") === 2
    && str_contains($orderTpl, "<summary class=\"be-btn be-btn--ghost\"' . \$printWaits . '>Drucken <span class=\"be-caret\" aria-hidden=\"true\"></span></summary>")
    && str_contains($orderTpl, "<summary class=\"be-btn be-btn--ghost\"' . \$sendWaits . '>Senden <span class=\"be-caret\" aria-hidden=\"true\"></span></summary>")
    && str_contains($coreJs, "var ctl = e.target && e.target.closest ? e.target.closest('[data-dirty-locks]') : null;") && str_contains($coreJs, '}, true);')
    && str_contains($f17cShell, '.be-shell-add__item[data-dirty-locks][aria-disabled="true"] { opacity: .45; cursor: default; }')
    && str_contains($f17cShell, '.be-shell-add__item:where(:not(:disabled, [aria-disabled="true"])) { @include link.hover($radius: null); }'));
$f20Help = (string) file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderController/edit.help.tpl.php');
check('F20 without VAT (owner 2026-10-21): the window hides «Preise» (the mode still posted), the help gets `liableToVat` and drops the price-mode section and the MWST wording; the article help names the magnifier, no list',
    str_contains($orderTpl, "<div class=\"be-form__field\" data-z77-field-wrapper<?= \$liableToVat ? '' : ' hidden' ?>>")
    && str_contains($orderTrait, "['isNew' => \$order === null, 'liableToVat' => \$service->chargesVat()], 'Hilfe: Auftrag'")
    && str_contains($f20Help, "\$vat = \$liableToVat ?? true;") && str_contains($f20Help, "<?php if (\$vat): ?>\n<section data-help-field=\"price_mode\">")
    && str_contains($f20Help, 'mit der Lupe suchen und wählen') && !str_contains($f20Help, 'die Liste schlägt die aktiven Artikel vor'));
check('F15 no article <datalist> (owner 2026-10-20: the picker searches; the browser filtered the list to the typed value) — the number is typed or picked, «fill» completes the row',
    !str_contains($orderTpl, '<datalist') && !str_contains($orderTpl, 'list="order-articles-') && str_contains($orderTpl, 'data-fill-url="<?= e($actionBase . \'/article-defaults\') ?>"'));
$flForm  = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'subject_label' => ' Projekt: ', 'subject' => 'Umbau', 'rows' => []]);
$flDraft = $flForm->toDraft([], ['' => null]);
$flBlank = (new OrderForm())->startBlank(new \DateTimeImmutable('2026-10-21'), 6, 'lukb', 'opened', '', 'net', 'Referenz');
$flNone  = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'rows' => []])->toDraft([], ['' => null]);
$flErr   = (new OrderForm())->fromPost(['contact' => '6', 'order_date' => '2026-10-14', 'rows' => []]);
$flErr->applyErrors(['subject_label' => 'Betreffname: höchstens 80 Zeichen.']);
require_once $root . '/packages/kernel/core/src/autoload/prod/php/Functions.php';   // the template helpers e() / raw()
require_once $root . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
$labelPartial = $root . '/packages/module-debtor/res/view/templates/partials/subjectLabelField.tpl.php';
$renderLabel  = static function (array $vars) use ($labelPartial): string { extract($vars); ob_start(); include $labelPartial; return (string) ob_get_clean(); };
$flHtmlNew = $renderLabel(['id' => 'order-subject_label', 'value' => 'Projekt', 'suggestions' => ['Projekt', 'Referenz'], 'prefill' => true, 'error' => '']);
$flHtmlOld = $renderLabel(['id' => 'order-subject_label', 'value' => 'Projekt', 'suggestions' => [], 'prefill' => false, 'error' => 'zu lang']);
check('F18 «Betreffname» (owner 2026-10-21): the posted `subject_label` reaches the draft as typed (the service normalises), \'\' → null; startBlank() holds the pre-fill; a field error lands on it (`order-subject_label`); the window renders debtor\'s shared field right BEFORE «Betreff» with the suggestions and the pre-fill',
    $flDraft !== null && $flDraft->subjectLabel === 'Projekt:' && $flNone !== null && $flNone->subjectLabel === null && $flBlank->header('subject_label') === 'Referenz'
    && $flErr->error('subject_label') !== '' && in_array('order-subject_label', $flErr->invalidIds(), true)
    && strpos($orderTpl, "partial('partials/subjectLabelField'") < strpos($orderTpl, '<label for="order-subject">Betreff</label>') && str_contains($orderTpl, "'id'          => 'order-subject_label'")
    && str_contains($orderTrait, "'subjectLabels'       => (new SubjectLabelDefaults(\$this->em()))->suggestions(\$this->orders()->subjectLabelsInUse(SubjectLabel::SUGGESTIONS)),")
    && str_contains($orderTrait, "'subjectLabelPrefill' => \$order === null,") && str_contains($orderTrait, '(new SubjectLabelDefaults($this->em()))->defaultFor($contactId))'));
check('F19 the shared field: `subject_label`, maxlength 80, a <datalist> of the suggestions, `data-prefill` on a NEW document only (an existing one never follows a customer change), the error under it; the customer choice re-fills it through set-value `untouched`',
    str_contains($flHtmlNew, '<label for="order-subject_label">Betreffname</label>') && str_contains($flHtmlNew, 'name="subject_label" value="Projekt" maxlength="80"')
    && str_contains($flHtmlNew, 'list="order-subject_label-list"') && str_contains($flHtmlNew, ' data-prefill="Projekt"') && str_contains($flHtmlNew, '<option value="Referenz"></option>')
    && !str_contains($flHtmlOld, 'data-prefill') && !str_contains($flHtmlOld, '<datalist') && str_contains($flHtmlOld, 'aria-invalid="true"') && str_contains($flHtmlOld, '>zu lang</small>')
    && str_contains($pickTrait, "'target'    => 'input[name=\"subject_label\"][data-prefill]',") && str_contains($pickTrait, "'untouched' => true,")
    && str_contains($coreJs, "if (!el.hasAttribute('data-prefill') || el.value !== el.getAttribute('data-prefill')) return;"));
$f601Act = (string) (preg_match('/function stockHintsAction\(.*?\n    \}/s', $orderTrait, $f601M) === 1 ? $f601M[0] : '');
check('F601 the stock hint in the window (P7b stage 6): article and quantity are the watched fields; the QUANTITY is marked (`data-warn`) with the text as hover title and for screen readers, escaped — no second line under the row (owner 2026-12-19); the rows container names the address only when this order shows hints; `stock-hints` is a POST by the script (CSRF) that reads only — it never saves, never refuses; the help explains it at «Menge»',
    str_contains($orderTpl, 'data-row-hint-key="article"') && str_contains($orderTpl, 'data-row-hint-key="quantity"')
    && str_contains($orderTpl, "' data-row-hint' . (\$hint !== '' ? ' data-warn title=\"' . e(\$hint) . '\" aria-description=\"' . e(\$hint) . '\"' : '')")
    && preg_match('/name="<\?= \$p \?>\[quantity\]"[^\n]*<\?= \$hintAttr \?>>/', $orderTpl) === 1 && !str_contains($orderTpl, 'data-row-hint-text')
    && preg_match('/:is\(\[data-warn\], \[data-missing\]\):not\(\[aria-invalid="true"\]\) \{/', (string) file_get_contents($root . '/packages/module-backend/res/scss/components/_forms.scss')) === 1
    && str_contains($orderTpl, "<?= \$stockHints !== null ? ' data-row-hints=\"' . e(\$actionBase . '/stock-hints'")
    && preg_match("/#\[Fetch, HttpMethod\('POST'\)\]\s+protected function stockHintsAction\(\): JsonResponse/", $orderTrait) === 1
    && $f601Act !== '' && !str_contains($f601Act, 'orderService()->') && !str_contains($f601Act, 'run(')
    && str_contains($coreJs, '_Z77.core.rowHints.bind();') && str_contains($f20Help, '<strong>verfügbar 18 Fl.</strong>'));
// The shared row parts (owner 2026-11-12: the invoice editor looks like the order window — Rule 9): kernel's
// `partials/rowHandle` / `partials/rowText`, debtor's `partials/documentTotals`; both templates render them.
$rowPartial = static function (string $file, array $vars) use ($root): string {
    extract($vars);
    ob_start();
    include $root . '/packages/kernel/shared/res/view/templates/partials/' . $file . '.tpl.php';
    return (string) ob_get_clean();
};
$rpHandle   = $rowPartial('rowHandle', ['name' => 'rows[2]', 'id' => 'order-row-2-', 'child' => true, 'invalid' => true]);
$rpFixed    = $rowPartial('rowHandle', ['name' => 'rows[2]', 'id' => 'order-row-2-', 'child' => false, 'movable' => false]);
$rpText     = $rowPartial('rowText', ['name' => 'rows[2]', 'id' => 'order-row-2-', 'text' => "Beratung\nvor Ort", 'code' => '12.11.2026', 'codeLength' => 16, 'codeInvalid' => true, 'textAttrs' => ['data-fill-key' => 'text']]);
$rpTextRow  = $rowPartial('rowText', ['name' => 'rows[__i__]', 'id' => 'order-row-__i__-', 'text' => '', 'code' => '', 'codeLength' => 16, 'title' => false, 'wide' => true]);
$rpInvoice  = (string) file_get_contents($root . '/packages/module-debtor/res/view/templates/Backend/InvoiceController/form.tpl.php');
check('F21 the shared row parts: rowHandle = the handle cell (⋮⋮ grip rendered hidden only when movable, ⇥ indent checkbox `{name}[child]` checked, help key `child`, aria-invalid); rowText = the eyebrow `{name}[code]` (maxlength, help key `code`, aria-invalid) above the textarea in `.be-rows__body` (rows = its lines, `data-autosize="title"` unless a text row, `--wide` spans, extra attributes); the order window AND the invoice editor render both and debtor\'s `partials/documentTotals`',
    str_contains($rpHandle, '<span class="be-list__cell be-rows__handle">') && str_contains($rpHandle, 'class="be-rows__grip" data-row-grip hidden')
    && str_contains($rpHandle, 'id="order-row-2-child" name="rows[2][child]" value="1" checked data-row-indent data-help-key="child"') && str_contains($rpHandle, 'aria-invalid="true"')
    && !str_contains($rpFixed, 'data-row-grip') && !str_contains($rpFixed, ' checked')
    && str_contains($rpText, '<span class="be-list__cell be-rows__text"><input class="be-input be-input--sm be-rows__eyebrow" type="text" id="order-row-2-code" name="rows[2][code]" value="12.11.2026" maxlength="16" spellcheck="false" placeholder="Code" data-help-key="code" aria-label="Code" aria-invalid="true"><span class="be-rows__body"><textarea')
    && str_contains($rpText, 'name="rows[2][text]" rows="2" data-autosize="title" data-help-key="text"') && str_contains($rpText, 'data-fill-key="text">Beratung' . "\n" . 'vor Ort</textarea></span></span>')
    && str_contains($rpTextRow, 'be-rows__text be-rows__wide') && str_contains($rpTextRow, 'name="rows[__i__][text]" rows="1" data-autosize data-help-key="text"')
    && str_contains($orderTpl, "\$this->partial('partials/rowHandle', [") && str_contains($rpInvoice, "\$this->partial('partials/rowHandle', [")
    && str_contains($rpInvoice, "\$this->partial('partials/rowText', [")
    && str_contains($orderTpl, "\$this->partial('partials/documentTotals', [") && str_contains($rpInvoice, "\$this->partial('partials/documentTotals', [")
    && !str_contains($orderTpl, 'data-sum-net') && !str_contains($rpInvoice, 'data-sum-net') && !str_contains($rpInvoice, 'be-switch'));
// The group head on the screens (owner 2026-12-22): «+ Gruppe», the row like a text row, the closing row
// «Total {Titel}» (kernel `partials/rowTotal`) as rendered and as core.js «line sums» keeps it.
$rpTotal = $rowPartial('rowTotal', ['title' => 'Montage & Co', 'amount' => "1'234.50", 'lead' => 4]);
$rowsScss = (string) file_get_contents($root . '/packages/module-backend/res/scss/components/_rows.scss');
check('F21b the group head in the window (owner 2026-12-22): «+ Gruppe» after «+ Textzeile» (op=add-group, the no-script submit, template `group`); the head renders like a text row (the title spanning, no number cells) with the type «Gruppe», marked for «line sums» (`data-sum-group` on its type, `data-sum-title` on its text); after the group\'s last line the closing row from `LineGroups::ofRows` and its template for core.js; rowTotal = no field, no number, four empty cells, «Total» + the title escaped from the Text column to the one before the amount, the sum in the amount column; SCSS sets the head and the closing row off and hides the closing rows during a drag',
    strpos($orderTpl, 'value="add-text"') < strpos($orderTpl, 'name="op" value="add-group" formnovalidate data-row-add="group"><span aria-hidden="true">+</span> Gruppe</button>')
    && str_contains($orderTpl, "<template data-row-template=\"group\"><?= raw(\$positionRow('__i__', ['type' => 'group'] + \$blank, '')) ?></template>")
    && str_contains($orderTpl, '$text = $group || $row[\'type\'] === LineType::Text->value;') && str_contains($orderTpl, 'value="<?= $kind ?>"<?= $group ? \' data-sum-group\' : \'\' ?>>')
    && str_contains($orderTpl, "\$textCell(true, \$group ? ['data-sum-title' => true] : [])") && str_contains($orderTpl, 'OrderForm::TYPES[$kind]')
    && str_contains($orderTpl, 'LineGroups::ofRows($form->rows(),') && str_contains($orderTpl, "if (isset(\$groupTotals[\$i])):")
    && str_contains($orderTpl, "<template data-sum-group-template><?= \$this->partial('partials/rowTotal', ['title' => '', 'amount' => '', 'lead' => 4], 'Z77\\\\Shared') ?></template>")
    && str_contains($rpTotal, '<div class="be-list__item" data-sum-group-total>') && !str_contains($rpTotal, 'data-row') && !str_contains($rpTotal, '<input')
    && substr_count($rpTotal, '<span class="be-list__cell"></span>') === 5
    && str_contains($rpTotal, 'style="grid-column: 5 / -3">Total <span data-sum-group-title>Montage &amp; Co</span></span>')
    && str_contains($rpTotal, 'be-list__cell--amount" data-sum-group-amount>1&apos;234.50</span>')
    && str_contains($rowsScss, '.be-rows__row--group .be-rows__text textarea { font-style: normal; font-weight: 600;')
    && str_contains($rowsScss, '.be-rows:has([data-row-dragging]) > [data-sum-group-total] { display: none; }')
    && str_contains($coreJs, "template[data-sum-group-template]") && str_contains($coreJs, "mark.tagName !== 'OPTION' || mark.selected"));

// ── P. the order's PDFs (offline where possible) ─────────────────────────

echo "P. Order PDFs (offline)\n";
check('P1 the title by PHASE: «Offerte» for a status of phase «new», else «Auftragsbestätigung» (also without a status row)',
    OrderPdf::orderTitle($byCode['opened']) === 'Offerte' && OrderPdf::orderTitle(status('enquiry', OrderPhase::New)) === 'Offerte'
    && OrderPdf::orderTitle($byCode['scheduled']) === 'Auftragsbestätigung' && OrderPdf::orderTitle(null) === 'Auftragsbestätigung');
check('P2 the file names are kebab-case lower (Rule 6)', OrderPdf::fileName('Auftragsbestätigung 12') === 'auftragsbestaetigung-12.pdf' && OrderPdf::fileName('Lieferschein 3') === 'lieferschein-3.pdf');
$pdfBase = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-order-pdf-' . getmypid();
@mkdir($pdfBase . '/config/vendor', 0777, true);
@mkdir($pdfBase . '/var/cache', 0777, true);
$pkg = $root . '/packages';
file_put_contents($pdfBase . '/config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n"
    . "'Z77\\\\Shared\\\\' => ['sourcePaths' => ['{$pkg}/kernel/shared']],\n'Z77\\\\Module\\\\Mandator\\\\' => ['sourcePaths' => ['{$pkg}/module-mandator']],\n'Z77\\\\Module\\\\Order\\\\' => ['sourcePaths' => ['{$pkg}/module-order']],\n]];");
if (!defined('ABS_BASE_PATH')) {
    define('ABS_BASE_PATH', $pdfBase);
}
if (!defined('DEBUG')) {
    define('DEBUG', false);
}
\Z77\Core\DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true);
\Z77\Core\DI::getCacheManager()->setCacheDir($pdfBase . '/var/cache');
$note = new SalesOrder(42, $contact, 'scheduled', SalesOrder::SOURCE_BACKEND, null, 'harness', new \DateTimeImmutable('2026-10-14'));
$note->describe($contact, 'Wein fuer das Fest', new \DateTimeImmutable('2026-10-14'), null, null, PriceMode::Net, 'CHF', null, null, null);
$variantA->identify('PN22', 'Fl.');
$nl = withId(new SalesOrderLine($note), 201);
$nl->write(1, null, LineType::Service, $variantA, 'PN22', 'Pinot Noir 2022', '6', 'Fl.', $chf('24.50'), 0, 'UN', '3400');
$note->addLine($nl);
$nt = withId(new SalesOrderLine($note), 202);
$nt->write(2, null, LineType::Text, null, null, 'Bitte kuehl lagern', null, null, null, 0, null, null);
$note->addLine($nt);
try {
    $bytes = \Z77\Shared\Pdf\PdfDocument::create('Lieferschein 42')->withoutCompression()->partial('pdf/deliveryNote', [
        'order' => $note, 'title' => 'Lieferschein 42', 'address' => $ship, 'mandator' => null, 'customerNumber' => 1000, 'today' => new \DateTimeImmutable('2026-10-20'),
    ], 'Z77\\Module\\Order')->output();
} catch (\Throwable $e) {
    $bytes = 'ERROR ' . $e->getMessage();
}
check('P3 pdf/deliveryNote draws offline: title, the delivery address in the window, article number, quantity and unit, the text line, the signature line',
    str_starts_with($bytes, '%PDF-') && str_contains($bytes, '(Lieferschein 42)') && str_contains($bytes, '(Anna Muster)')
    && str_contains($bytes, '(PN22)') && str_contains($bytes, '(Pinot Noir 2022)') && str_contains($bytes, '(Bitte kuehl lagern)') && str_contains($bytes, 'Ware erhalten'));
check('P4 … and NO price: neither the unit price nor a total appears on the delivery note', !str_contains($bytes, '24.50') && !str_contains($bytes, '147.00'));
$note->describe($contact, 'Wein fuer das Fest', new \DateTimeImmutable('2026-10-14'), null, null, PriceMode::Net, 'CHF', null, null, null, subjectLabel: 'Projekt:');
try {
    $labelBytes = \Z77\Shared\Pdf\PdfDocument::create('Lieferschein 42')->withoutCompression()->partial('pdf/deliveryNote', [
        'order' => $note, 'title' => 'Lieferschein 42', 'address' => $ship, 'mandator' => null, 'customerNumber' => 1000, 'today' => new \DateTimeImmutable('2026-10-20'),
    ], 'Z77\\Module\\Order')->output();
} catch (\Throwable $e) {
    $labelBytes = 'ERROR ' . $e->getMessage();
}
$orderPdfTpl = (string) file_get_contents($root . '/packages/module-order/res/view/templates/pdf/order.tpl.php');
check('P5 the «Betreffname» (owner 2026-10-21): the delivery note prints «Projekt: Wein fuer das Fest» on the subject line; without a label (P3) the subject alone, unchanged; pdf/order prints the same line (subjectLine())',
    str_contains($labelBytes, '(Projekt: Wein fuer das Fest)') && str_contains($bytes, '(Wein fuer das Fest)') && !str_contains($bytes, 'Projekt')
    && str_contains($orderPdfTpl, '$order->subjectLine(), 4.6)') && !str_contains($orderPdfTpl, '$order->getSubject(), 4.6)'));

// The line code is printed as an eyebrow above the line's text (owner 2026-11-12; until then only offered).
$ocNote = new SalesOrder(44, $contact, 'scheduled', SalesOrder::SOURCE_BACKEND, null, 'harness', new \DateTimeImmutable('2026-10-14'));
$ocNote->describe($contact, 'Wein fuer das Fest', new \DateTimeImmutable('2026-10-14'), null, null, PriceMode::Net, 'CHF', null, null, null);
$ocNl = withId(new SalesOrderLine($ocNote), 211);
$ocNl->write(1, null, LineType::Service, $variantA, 'PN22', 'Pinot Noir 2022', '6', 'Fl.', $chf('24.50'), 0, 'UN', '3400', 'OCX-0001');
$ocNote->addLine($ocNl);
try {
    $ocBytes = \Z77\Shared\Pdf\PdfDocument::create('Lieferschein 44')->withoutCompression()->partial('pdf/deliveryNote', [
        'order' => $ocNote, 'title' => 'Lieferschein 44', 'address' => $ship, 'mandator' => null, 'customerNumber' => 1000, 'today' => new \DateTimeImmutable('2026-10-20'),
    ], 'Z77\\Module\\Order')->output();
} catch (\Throwable $e) {
    $ocBytes = 'ERROR ' . $e->getMessage();
}
$ocNoteTpl = (string) file_get_contents($root . '/packages/module-order/res/view/templates/pdf/deliveryNote.tpl.php');
check('P6 the line code: pdf/order and pdf/deliveryNote hand every row its code as `eyebrow` (pdf/table prints it small above the text, owner 2026-11-12) — the delivery note with a coded line prints it',
    str_contains($orderPdfTpl, "'eyebrow' => \$line->getCode(),") && str_contains($ocNoteTpl, "'eyebrow' => \$line->getCode(),")
    && str_starts_with($ocBytes, '%PDF-') && str_contains($ocBytes, '(Pinot Noir 2022)') && str_contains($ocBytes, '(OCX-0001)'));

// The group head on paper (owner 2026-12-22): the delivery note prints it as a heading only; pdf/order like pdf/invoice.
try {
    $gNoteBytes = \Z77\Shared\Pdf\PdfDocument::create('Lieferschein 45')->withoutCompression()->partial('pdf/deliveryNote', [
        'order' => $gOrder, 'title' => 'Lieferschein 45', 'address' => $ship, 'mandator' => null, 'customerNumber' => 1000, 'today' => new \DateTimeImmutable('2026-12-22'),
    ], 'Z77\\Module\\Order')->output();
} catch (\Throwable $e) {
    $gNoteBytes = 'ERROR ' . $e->getMessage();
}
$gNoteAt = static fn(string $t): int|false => strpos($gNoteBytes, '(' . $t . ')');
check('P6g the group on the delivery note: the head as a heading (its code eyebrow, every line of its title), its lines beneath it, the empty group a heading too, NO «Total» row and no price; pdf/order prints the head bold without an amount and after the group\'s last line the closing row from debtor\'s LineGroups::ofLines() (debtor P3D6b renders the same in pdf/invoice)',
    str_starts_with($gNoteBytes, '%PDF-') && $gNoteAt('G-1') !== false && $gNoteAt('G-1') < $gNoteAt('Montage') && $gNoteAt('Montage') < $gNoteAt('im Erdgeschoss')
    && $gNoteAt('im Erdgeschoss') < $gNoteAt('Pinot') && $gNoteAt('Pinot') < $gNoteAt('inkl. Material') && $gNoteAt('inkl. Material') < $gNoteAt('Hinweise') && $gNoteAt('Hinweise') < $gNoteAt('Karton')
    && !str_contains($gNoteBytes, 'Total') && !str_contains($gNoteBytes, '30.00')
    && str_contains($ocNoteTpl, "\$isText   = !\$line->type()->isPriced();") && str_contains($ocNoteTpl, "'bold'   => \$isGroup,") && !str_contains($ocNoteTpl, 'LineGroups')
    && str_contains($orderPdfTpl, '$groups = \\Z77\\Module\\Debtor\\Invoicing\\LineGroups::ofLines($preview->getLines());')
    && str_contains($orderPdfTpl, "\$rows[] = ['cells' => [\$total['label'], '', '', '', '', '', \$fmt(\$total['amount'])], 'bold' => true];")
    && str_contains($orderPdfTpl, "\$line->type()->isPriced() ? \$fmt(\$line->getAmount()) : '',") && str_contains($orderPdfTpl, "'lead'   => !\$isGroup,"),
    substr($gNoteBytes, 0, 120));

// ORDER-DELETE-001: «Löschen …» on a bool — `$deleteRefusal ?? 'x'` hid it on every order.
$delEdit = (string) file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderController/edit.tpl.php');
$delCtl  = (string) file_get_contents($root . '/packages/module-order/src/Ui/OrderControllerTrait.php');
check('P7 «Auftrag löschen …» (ORDER-DELETE-001): the window offers it on the bool `canDelete` the controller computes (no posted invoice), never on a `?? \'x\'` default that swallows the allowed null',
    str_contains($delEdit, 'if (!empty($canDelete)) {') && !str_contains($delEdit, "\$deleteRefusal ?? 'x'")
    && str_contains($delCtl, "'canDelete'       => \$order !== null && \$service->deleteRefusal(\$order) === null,"));

// ── C. the year-close warning (offline) ──────────────────────────────────

echo "C. InvoiceableOrdersCheck (offline)\n";
$msg = InvoiceableOrdersCheck::message(['id' => 7, 'number' => 1, 'order_date' => '2026-10-14', 'status_code' => 'to-invoice', 'kind' => 'organisation', 'company' => 'Test-Firma xy', 'first_name' => 'A', 'last_name' => 'B'], ['to-invoice' => 'Zu fakturieren']);
check('C1 the warning names the order, its date, the customer and the status label', str_contains($msg, 'Auftrag 1 vom 14.10.2026 an Test-Firma xy steht in «Zu fakturieren»'));
check('C2 registered under the open-work scope period-close in orderConfig, as a class name',
    (require $root . '/packages/module-order/src/App/Config/orderConfig.inc.php')['openWorkChecks']['period-close'] === [InvoiceableOrdersCheck::class]);

$resCfg = (require $root . '/packages/module-order/src/App/Config/orderConfig.inc.php')['openWorkChecks'];
$resOne = \Z77\Module\Order\Stock\ReservingOrdersCheck::finding(['id' => 15, 'number' => 1040, 'party' => 'Weinhandel Beispiel AG', 'service_from' => '2026-12-17', 'service_to' => '2026-12-19',
    'articles' => [['name' => 'Chasselas', 'quantity' => '12.000'], ['name' => 'Bergkäse', 'quantity' => '1.250']]]);
$resNo  = \Z77\Module\Order\Stock\ReservingOrdersCheck::finding(['id' => 16, 'number' => 1041, 'party' => '', 'service_from' => null, 'service_to' => null, 'articles' => [['name' => 'Barolo', 'quantity' => '6.000']]]);
check('C3 the stocktake\'s warning (P7b stage 5): registered under the scope `stocktake` article owns; a WARNING, never a blocker; number, customer, service day(s), articles with their quantity and the order\'s window as facts; without a day or a name nothing is invented',
    $resCfg[\Z77\Module\Article\Stock\StocktakeOpenWork::SCOPE] === [\Z77\Module\Order\Stock\ReservingOrdersCheck::class] && $resOne->severity === \Z77\Persistence\Doctrine\OpenWork\Severity::Warning
    && $resOne->message === 'Auftrag 1040 an Weinhandel Beispiel AG ist noch nicht geliefert: Chasselas · 12, Bergkäse · 1.25.' && $resOne->facts['date'] === '17.12.2026 – 19.12.2026'
    && $resOne->facts['number'] === '1040' && $resOne->facts['articles'] === 'Chasselas · 12, Bergkäse · 1.25' && str_ends_with($resOne->facts['href'], '/edit?id=15')
    && $resNo->facts['date'] === '' && $resNo->message === 'Auftrag 1041 ist noch nicht geliefert: Barolo · 6.', json_encode([$resOne->message, $resOne->facts]));

// What the database answers, through DBAL's own driver exception and converter (no server needed).
$lcError = static function (int $code): \Throwable {
    $pdo = new \PDOException('SQLSTATE[HY000]: General error: ' . $code);
    $pdo->errorInfo = ['HY000', $code, 'harness'];

    return (new \Doctrine\DBAL\Driver\API\MySQL\ExceptionConverter())->convert(\Doctrine\DBAL\Driver\PDO\Exception::new($pdo), null);
};
$lcIs = \Z77\Module\Debtor\Services\LockConflict::is(...);
check('C4 debtor\'s LockConflict: deadlock (1213), lock wait timeout (1205, also MariaDB\'s answer to NOWAIT) and MySQL 8\'s own error for NOWAIT (3572), bare or down the chain; a duplicate key (1062) and a number on an exception that is not the driver\'s are none',
    $lcIs($lcError(1213)) && $lcIs($lcError(1205)) && $lcIs($lcError(3572)) && $lcIs(new \RuntimeException('SAVEPOINT DOCTRINE_2 does not exist', 0, $lcError(3572)))
    && !$lcIs($lcError(1062)) && !$lcIs(new \RuntimeException('x', 3572)));
check('C5 … so the go-live step names an order somebody else is saving on MySQL 8 too, instead of «unerwarteter Fehler»',
    (new \ReflectionMethod(\Z77\Module\Order\Services\OrderService::class, 'resyncFailure'))->invoke(null, $lcError(3572), 7) === 'wird gerade von jemand anderem bearbeitet; nochmals versuchen.');

// ── H. the list's help (offline) ─────────────────────────────────────────

echo "H. The order list's help in the toolbar (offline, HELP-003)\n";
$orderTrait = (string) file_get_contents($root . '/packages/module-order/src/Ui/OrderControllerTrait.php');
$listSrc    = preg_match('/protected function listAction\(\): HtmlResponse\s*\{(.*?)\n    \}\n/s', $orderTrait, $mL) === 1 ? $mL[1] : '';
check('H1 the list attaches its help with `toolbar: true` («Hilfe» at the right end of the toolbar, none in the top bar) — BEFORE html() (which renders it), and only for the page: a FETCH of the region carries none',
    preg_match('/if \(!\$this->orderIsFetch\(\)\) \{\s*\$this->help->attach\(\'Backend\/OrderController\/list\.help\', self::ORDER_NS, \[\], \'Hilfe: Aufträge\', toolbar: true\);/', $listSrc) === 1
    && strpos($listSrc, "->help->attach(") < strpos($listSrc, '$this->html('));
$listHelpFile = $root . '/packages/module-order/res/view/templates/Backend/OrderController/list.help.tpl.php';
$listHelp     = is_file($listHelpFile) ? (static function (string $f): string { ob_start(); require $f; return (string) ob_get_clean(); })($listHelpFile) : '';
check('H2 the list help is short and says what the code does: every tab by its label (OrderListing::VIEWS), «+ Neuer Auftrag», «Fakturieren …» (owner 2026-10-23, formerly «Buchungsdruck …») only in «Termin» and «Geliefert», the search; no field sections (the list has no form field worth one)',
    $listHelp !== '' && array_filter(OrderListing::VIEWS, static fn(string $l) => !str_contains($listHelp, '<strong>' . $l . '</strong>')) === []
    && str_contains($listHelp, '+ Neuer Auftrag') && str_contains($listHelp, 'Fakturieren …') && !str_contains($listHelp, 'Buchungsdruck') && str_contains($listHelp, 'nur in <strong>Termin</strong> und <strong>Geliefert</strong>')
    && !str_contains($listHelp, 'data-help-field') && strlen(strip_tags($listHelp)) < 3000
    && OrderListing::isSelectable('confirmed') && OrderListing::isSelectable('delivered') && !OrderListing::isSelectable('new'));

// ── W. the column chooser «Spalten» (offline, list-columns-bauplan C2) ───

echo "W. The column chooser «Spalten» on the orders and the order statuses (offline, list-columns C2)\n";
// Renders a template the way TemplateRenderer::partial() does (prefixed locals, EXTR_SKIP), with
// `Z77\Shared` resolved to the kernel's templates, `Z77\Module\Contact` to module-contact's (the shared
// cells of the contributed customer columns, partials/contactColumnCells) and everything else to module-order's.
$wRenderer = new class($root) {
    public function __construct(private string $root) {}
    public function partial(string $path, array $context = [], ?string $ns = null): string
    {
        $dir = match ($ns) {
            'Z77\\Shared'         => $this->root . '/packages/kernel/shared/res/view/templates/',
            'Z77\\Module\\Contact' => $this->root . '/packages/module-contact/res/view/templates/',
            default               => $this->root . '/packages/module-order/res/view/templates/',
        };
        return (function (string $z77TplPath, array $z77TplContext) { extract($z77TplContext, EXTR_SKIP); ob_start(); require $z77TplPath; return ob_get_clean(); })->call($this, $dir . $path . '.tpl.php', $context);
    }
};
// The signed-in user's stored choices: `$GLOBALS['z77WColumns']` (list id → hidden ids) — DI::set() never replaces, so the double reads it per call.
\Z77\Core\DI::getInstance()->set('CsrfService', fn() => new class { public function getToken(): string { return 'tok-w'; } }, true);
\Z77\Core\DI::getInstance()->set('CurrentUserService', fn() => new class {
    public function getPreferences(): \Z77\Shared\ValueObjects\UserPreferences { return new \Z77\Shared\ValueObjects\UserPreferences(['list_columns' => $GLOBALS['z77WColumns'] ?? []]); }
}, true);
$wApply = static function (\Z77\Shared\Listing\ListDefinition $d, ?array $hidden): \Z77\Shared\Listing\ListDefinition {
    $GLOBALS['z77WColumns'] = $hidden === null ? [] : [$d->id => $hidden];
    return \Z77\Shared\Listing\ColumnChoice::apply($d);
};
$wIds = static fn(\Z77\Shared\Listing\ListDefinition $d, bool $choosable): array => array_values(array_map(
    static fn($c) => $choosable ? $c->id : $c->label,
    array_filter($d->declared(), static fn($c) => !$c->isSlot() && $c->isChoosable() === $choosable)
));
$wStatusDef = \Z77\Module\Order\Ui\OrderStatusListing::definition();
check('W1 the ids: the orders — «Nr.» and «Kunde» fixed, the other data columns choosable («Zahlung» = `payment`, only in «Fakturiert» / «Gebucht»); the order statuses — «Bezeichnung» fixed, the switch «Aktiv» the FIRST cell (table rule 5b, owner 2026-12-08) and no column of the chooser (no id, not fixed), Code · Phase · Reihenfolge · Wird gesetzt durch choosable',
    $wIds(OrderListing::definition('CHF', 'invoiced'), true) === ['f_date', 'f_service', 'f_subject', 'f_status', 'f_invoice', 'f_amount', 'payment']
    && $wIds(OrderListing::definition('CHF', 'invoiced'), false) === ['Nr.', 'Kunde']
    && $wIds(OrderListing::definition('CHF', 'confirmed'), true) === ['f_date', 'f_service', 'f_subject', 'f_status', 'f_invoice', 'f_amount']
    && $wIds($wStatusDef, true) === ['code', 'phase', 'position', 'set_by'] && $wIds($wStatusDef, false) === ['Aktiv', 'Bezeichnung']
    && $wStatusDef->declared()[0]->label === 'Aktiv' && $wStatusDef->declared()[0]->id === null && !$wStatusDef->declared()[0]->fixed && $wStatusDef->declared()[1]->isSlot());
$wOrder = withId(new SalesOrder(77, $contact, 'invoiced', SalesOrder::SOURCE_BACKEND, null, 'harness', new \DateTimeImmutable('2026-11-02 09:00')), 77);
$wOrder->describe($contact, 'Apéro', new \DateTimeImmutable('2026-11-02'), new \DateTimeImmutable('2026-11-20'), null, PriceMode::Net, 'CHF', null, null, null);
/** The order list of $view with the stored choice $hidden (null = none): [definition, state, html, heads, cells]. */
$wList = function (string $view, array $get, ?array $hidden) use ($wApply, $wRenderer, $wOrder, $byCode): array {
    $def   = $wApply(OrderListing::definition('CHF', $view), $hidden);
    $state = $def->read(['view' => $view] + $get);
    $html  = $wRenderer->partial('Backend/OrderController/listAction', [
        'orders' => [$wOrder], 'payments' => [], 'journalStep' => null, 'statuses' => ['invoiced' => $byCode['invoiced']],
        'definition' => $def, 'state' => $state, 'paging' => $state->paging(1), 'view' => $view, 'views' => OrderListing::VIEWS, 'actionBase' => '/backend/order/order',
    ]);
    return [$def, $state, $html, preg_match_all('/class="be-list__col[ "]/', $html), preg_match_all('/class="be-list__cell[ "]/', $html)];
};
$wHidden = ['f_service', 'f_subject', 'payment', 'f_nr', 'gone'];
[$wDef, $wState, $wHtml, $wHeads, $wCells] = $wList('invoiced', ['f_subject' => 'Ap', 'sort' => 'service'], $wHidden);
check('W2 «Fakturiert» with a hidden set (Leistung, Betreff, Zahlung; a fixed «Nr.» and an unknown id ignored): head and row carry the same seven cells (state icon · Nr. · Datum · Kunde · Status · Re-Nr. · Betrag); the search of the hidden «Betreff» and the sort by «Leistung» end; «Spalten (6 von 9)» before «Zurücksetzen» with «Nr.» and «Kunde» ticked and disabled, a POST to the shared endpoint',
    $wDef->isChosen() && !$wDef->shows('payment') && $wDef->shows('f_nr') && count($wDef->columns()) === 7 && $wHeads === 7 && $wCells === 7
    && $wState->value('f_subject') === '' && $wState->sort === 'number' && !str_contains($wHtml, 'id="order-find-f_service"') && !str_contains($wHtml, 'class="badge')
    && str_contains($wHtml, '>Spalten (6 von 9) <span') && substr_count($wHtml, ' checked disabled>') === 2 && str_contains($wHtml, 'name="list" value="order-find"')
    && str_contains($wHtml, '<form method="post" action="/backend/system/system/save-list-columns">') && str_contains($wHtml, 'name="csrf_token" value="tok-w"')
    && strpos($wHtml, 'popovertarget="order-find-columns"') < strpos($wHtml, 'be-list__section-badge'));
[$wTDef, , $wTHtml, $wTHeads, $wTCells] = $wList('confirmed', [], $wHidden);
[, , $wNone, $wNoneHeads, $wNoneCells] = $wList('confirmed', [], null);
check('W3 ONE choice for every tab (Q4): «Termin» hides the same Leistung and Betreff (eight heads and cells: selection · state · Nr. · Datum · Kunde · Status · Re-Nr. · Betrag) and offers its own six choosable columns; without a choice all ten, the plain «Spalten» and the muted line on the drop stages',
    $wTHeads === 8 && $wTCells === 8 && substr_count($wTHtml, 'name="offered[]"') === 6 && str_contains($wTHtml, '>Spalten (6 von 8) <span')
    && $wNoneHeads === 10 && $wNoneCells === 10 && preg_match('/>Spalten <span class="be-caret" aria-hidden="true">/', $wNone) === 1 && str_contains($wNone, 'be-list__columns-note') && !str_contains($wNone, 'name="reset"'));
$wsDef  = $wApply($wStatusDef, ['code', 'set_by']);
$wsHtml = $wRenderer->partial('Backend/OrderStatusController/listAction', ['rows' => [$byCode['scheduled'], $byCode['invoiced']], 'definition' => $wsDef, 'state' => $wsDef->read([]), 'actionBase' => '/backend/order/order-status']);
$wsRow  = $wRenderer->partial('Backend/OrderStatusController/_row', ['row' => $byCode['scheduled'], 'definition' => $wsDef, 'actionBase' => '/backend/order/order-status']);
$wsNone = $wRenderer->partial('Backend/OrderStatusController/listAction', ['rows' => [$byCode['scheduled']], 'definition' => $wApply($wStatusDef, null), 'state' => $wStatusDef->read([]), 'actionBase' => '/backend/order/order-status']);
$wStatusTrait = (string) file_get_contents($root . '/packages/module-order/src/Ui/OrderStatusControllerTrait.php');
check('W4 the order statuses without Code and «Wird gesetzt durch»: five heads, five cells per row — the row the switch answers with alone (`_row`, FETCH-ROW-001) too, its origin the list region, the switch in the leading cell LEFT of the state icon (table rule 5b); the trait hands that row the chosen definition (`ColumnChoice::apply()`); «Spalten (3 von 5)» before the title — the switch is not counted; without a choice seven heads',
    preg_match_all('/class="be-list__col[ "]/', $wsHtml) === 5 && preg_match_all('/class="be-list__cell[ "]/', $wsHtml) === 10 && preg_match_all('/class="be-list__cell[ "]/', $wsRow) === 5
    && !str_contains($wsHtml, 'be-list__cell--mono">' . $byCode['scheduled']->getCode() . '</span>') && !str_contains($wsHtml, 'be-list__cell--mono">' . $byCode['invoiced']->getCode() . '</span>')
    && substr_count($wsHtml, 'be-list__cell be-list__cell--mono" data-priority="2">') === 2 && str_contains($wsRow, 'data-origin="region:order-status-list"')
    && preg_match('/<div class="be-list__row[^"]*">\s*<span class="be-list__cell be-list__cell--switch">/', $wsRow) === 1 && strpos($wsRow, 'data-fetch-toggle=') < strpos($wsRow, 'be-list__state') && !str_contains($wsRow, 'be-list__cell--actions')
    && str_contains($wsHtml, '>Spalten (3 von 5) <span') && !str_contains($wsHtml, '>Aktiv</span></label>') && strpos($wsHtml, 'be-list__columns') < strpos($wsHtml, 'be-list__section-title')
    && preg_match_all('/class="be-list__col[ "]/', $wsNone) === 7
    && str_contains($wStatusTrait, "'definition' => ColumnChoice::apply(OrderStatusListing::definition()),") && str_contains($wStatusTrait, '$definition = ColumnChoice::apply(OrderStatusListing::definition());'));
$wOrderTrait = (string) file_get_contents($root . '/packages/module-order/src/Ui/OrderControllerTrait.php');
$wHelp       = (string) file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderController/list.help.tpl.php') . (string) file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderStatusController/list.help.tpl.php');
check('W5 the order row is rendered by the list alone (no row answer of its own), the list builds its definition through `ColumnChoice::apply()`; both helps name «Spalten» and what stays fixed — the orders\' choice holds for every tab',
    !str_contains($wOrderTrait, 'OrderController/_row') && str_contains($wOrderTrait, '$definition = ColumnChoice::apply(OrderListing::definition(DebtorCurrency::base(), $view, $columns));')
    && substr_count($wHelp, '<strong>Spalten</strong>') === 2 && str_contains($wHelp, 'gilt für alle Reiter') && str_contains($wHelp, '<strong>Bezeichnung</strong> bleibt immer, ebenso Schalter und Stift am Zeilenanfang'));
// «Kd-Nr.» (owner 2026-12-09): module-debtor contributes the customer number through module-contact's
// ContactColumns — declared after «Kunde», off by default, the cell through the shared partial.
$wKnCols  = new \Z77\Module\Contact\Columns\ContactColumns(['customer_number' => \Z77\Module\Debtor\Columns\DebtorCustomerNumberColumn::class]);
$wKnDecl  = OrderListing::definition('CHF', 'invoiced', $wKnCols);
$wKnShown = $wKnDecl->withHidden([], ['f_customer_number']);
$wKnList  = static fn(\Z77\Shared\Listing\ListDefinition $def): string => $wRenderer->partial('Backend/OrderController/listAction', [
    'orders' => [$wOrder], 'payments' => [], 'journalStep' => null, 'statuses' => ['invoiced' => $byCode['invoiced']],
    'definition' => $def, 'state' => $def->read(['view' => 'invoiced']), 'paging' => $def->read(['view' => 'invoiced'])->paging(1), 'view' => 'invoiced', 'views' => OrderListing::VIEWS, 'actionBase' => '/backend/order/order',
    'contactColumns' => $wKnCols->shown($def), 'customerValues' => [7 => ['customer_number' => '1042']],
]);
$wKnHtml  = $wKnList($wKnShown);
$wKnNone  = $wKnList($wKnDecl);
check('W6 «Kd-Nr.» on the orders (owner 2026-12-09): with module-debtor\'s column the list declares f_customer_number right after «Kunde» — left-aligned (a naming number, LIST-ALIGN-001 2026-12-22), sorted by customer_number, OFF by default («Spalten (9 von 10)», posted as optional[]); chosen, head and row carry it (eleven), the cell left-aligned mono from customerValues; without the registry (W1–W3) the column does not exist',
    array_values(array_map(static fn($c) => $c->id, array_filter($wKnDecl->declared(), static fn($c) => !$c->isSlot() && $c->id !== null)))
        === ['f_nr', 'f_date', 'f_service', 'f_name', 'f_customer_number', 'f_subject', 'f_status', 'f_invoice', 'f_amount', 'payment']
    && !$wKnDecl->shows('f_customer_number') && $wKnShown->shows('f_customer_number') && $wKnShown->column('f_customer_number')->offByDefault
    && !$wKnShown->column('f_customer_number')->numeric && in_array('customer_number', $wKnShown->sorts(), true)
    && !in_array('f_customer_number', array_map(static fn($c) => $c->id, OrderListing::definition('CHF', 'invoiced')->declared()), true)
    && preg_match_all('/class="be-list__col[ "]/', $wKnHtml) === 11 && preg_match_all('/class="be-list__cell[ "]/', $wKnHtml) === 11
    && str_contains($wKnHtml, '<label class="be-list__cell be-list__cell--mono" for="order-find-f_customer_number" data-field="customer_number">1042</label>')
    && strpos($wKnHtml, 'for="order-find-f_name"') < strpos($wKnHtml, 'data-field="customer_number"') && strpos($wKnHtml, 'data-field="customer_number"') < strpos($wKnHtml, 'for="order-find-f_subject"')
    && preg_match_all('/class="be-list__cell[ "]/', $wKnNone) === 10 && !str_contains($wKnNone, 'data-field="customer_number"')
    && str_contains($wKnNone, '>Spalten (9 von 10) <span') && str_contains($wKnNone, 'name="optional[]" value="f_customer_number"'),
    mb_substr(strip_tags($wKnNone), 0, 200));
unset($GLOBALS['z77WColumns']);

// ── M. database ──────────────────────────────────────────────────────────

$credentials = [
    'host'     => getenv('Z77_TEST_DB_HOST') ?: 'localhost',
    'user'     => getenv('Z77_TEST_DB_USER') ?: 'z77test',
    'password' => getenv('Z77_TEST_DB_PASSWORD') ?: '',
];
if ($credentials['password'] === '') {
    $file = rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME')), '/\\') . '/.z77/mariadb.txt';
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $credLine) {
        if (str_starts_with($credLine, $credentials['user'] . '=')) {
            $credentials['password'] = substr($credLine, strlen($credentials['user']) + 1);
        }
    }
}
if ($credentials['password'] === '' || !class_exists(\Doctrine\DBAL\DriverManager::class)) {
    echo "M. Database — SKIPPED (no z77test password: %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD)\n";
    echo "\n{$pass} passed, {$fail} failed (M skipped)\n";
    exit($fail === 0 ? 0 : 1);
}

echo "M. Database (throwaway schema)\n";

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = \Doctrine\DBAL\DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// Section P already fixed the constant (a constant is set once per process): M works in THAT
// directory and writes its own config over P's; P's cache goes first (it holds P's FileFinder map).
if (!defined('ABS_BASE_PATH')) {
    define('ABS_BASE_PATH', str_replace('\\', '/', sys_get_temp_dir()) . '/z77-module-order-' . getmypid());
}
if (!defined('DEBUG')) {
    define('DEBUG', false);
}
$base = ABS_BASE_PATH;

$write = function (string $rel, string $content) use ($base): void {
    $path = $base . '/' . $rel;
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $content);
};
$rm = function (string $dir) use (&$rm): void {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (basename($f) === '.' || basename($f) === '..') { continue; }
        is_dir($f) ? $rm($f) : @unlink($f);
    }
    @rmdir($dir);
};
$rm($base . '/var/cache');
register_shutdown_function(static function () use ($admin, $dbName, $rm, $base): void {
    try { $admin->executeStatement("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable) {}
    $rm($base);
});

// The REAL packages. module-financial is NOT registered: the account check is soft, and the
// preview (D11) posts nothing — the booking print (step 9) is where financial is needed.
$packages = [
    'Vat'      => $root . '/packages/module-vat',
    'Contact'  => $root . '/packages/module-contact',
    'Mandator' => $root . '/packages/module-mandator',
    'Debtor'   => $root . '/packages/module-debtor',
    'Article'  => $root . '/packages/module-article',
    'Order'    => $root . '/packages/module-order',
];
// The kernel's templates too: the order PDF (M34) draws the shared `pdf/table` / `pdf/addressWindow`.
$namespaces = "'Z77\\\\Shared\\\\' => ['sourcePaths' => ['{$root}/packages/kernel/shared']],\n";
foreach ($packages as $name => $path) {
    $namespaces .= "'Z77\\\\Module\\\\{$name}\\\\' => ['sourcePaths' => ['{$path}']],\n";
}
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n{$namespaces}]];");
$write('config/vendor/moduleManager.inc.php', "<?php return ['modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'order', 'modules' => ['vat' => [], 'contact' => [], 'mandator' => [], 'debtor' => [], 'article' => [], 'order' => []]];");
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de']];");
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
// Seed the way the installer does: `*.default.json` → `data/…` with the marker stripped.
foreach (['Vat' => 'vat', 'Contact' => 'contact', 'Debtor' => 'debtor', 'Order' => 'order'] as $name => $dir) {
    @mkdir($base . '/data/framework/' . $dir, 0777, true);
    foreach (glob($packages[$name] . '/data/framework/' . $dir . '/*.default.json') as $seedPath) {
        copy($seedPath, $base . '/data/framework/' . $dir . '/' . str_replace('.default.json', '.json', basename($seedPath)));
    }
}

\Z77\Core\DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('DataSourceResolver', fn() => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
    ->set('UnifiedEntityManager', fn($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true);
\Z77\Core\DI::getCacheManager()->setCacheDir($base . '/var/cache');
$em = \Z77\Core\DI::getUnifiedEntityManager();

$db = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$count = fn(string $table) => (int) $db->fetchOne("SELECT COUNT(*) FROM {$table}");

$run = static function (array $input): array {
    $app = \Z77\Persistence\Doctrine\Console\MigrationsApplication::create(
        \Z77\Persistence\Doctrine\Bootstrap::buildEntityManager(),
        \Z77\Persistence\Doctrine\Console\MigrationDirectories::collect(\Z77\Core\DI::getModuleManager(), \Z77\Core\DI::getFileFinder()),
        \Z77\Core\DI::getCacheManager()->generatedPhp(),
        \Z77\Persistence\Doctrine\Console\MigrationDirectories::missing(\Z77\Core\DI::getModuleManager(), \Z77\Core\DI::getFileFinder())
    );
    $app->setAutoExit(false);
    $out  = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $app->run(new \Symfony\Component\Console\Input\ArrayInput($input + ['--no-interaction' => true]), $out);

    return [$code, $out->fetch()];
};

[$code, $out] = $run(['command' => 'migrate']);
check('M1 migrate exits 0 (every module, timestamp order: article before order)' . ($code !== 0 ? " — got {$code}: " . trim($out) : ''), $code === 0);
$migrations = glob($packages['Order'] . '/res/migrations/Version*.php');
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Order\\Migrations']);
check('M2 diff after migrate reports NO change — mapping and migrations agree', $code !== 0 && str_contains($out, 'No changes detected') && glob($packages['Order'] . '/res/migrations/Version*.php') === $migrations);
check('M3 the range `order` exists at 0 (a separate data migration)', $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'") !== false
    && (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'") === 0);

// Master data: a contact, an article with a price.
$db->insert('contact', ['kind' => 'organisation', 'company' => 'Muster AG', 'first_name' => '', 'last_name' => '', 'language' => 'de', 'email' => '', 'phone' => '', 'active' => 1]);
$contactId = (int) $db->lastInsertId();
// No order for a contact without a debtor profile (owner 2026-10-19, M27): the customer is made a
// debtor first — through THE one creation path, as an importer would.
(new \Z77\Module\Debtor\Services\DebtorProfileService($em))->open($em->getRepository(\Z77\Module\Contact\Entities\Contact::class)->find($contactId), 'net-30');
// Debtor refuses a document without an invoice address (newer than this section) — the contact gets one.
$db->insert('address', ['salutation' => '', 'title' => '', 'first_name' => '', 'name' => 'Muster AG', 'address_row' => '', 'street' => 'Musterweg', 'house_no' => '1', 'zip' => '6000', 'city' => 'Luzern', 'country' => 'CH', 'email' => 'debitor@muster.ch', 'phone' => '041 000 00 02']);
$db->insert('contact_address', ['contact_id' => $contactId, 'address_id' => (int) $db->lastInsertId(), 'type_code' => 'invoice', 'title' => '']);
$article = (new \Z77\Module\Article\Services\ArticleService($em, 'harness'))->create(new \Z77\Module\Article\Services\ArticleDraft(
    number: 'W-22', name: 'Pinot Noir', unit: 'Fl.', price: '24.50', priceMode: 'net', validFrom: '2026-01-01', taxCode: 'UN', revenueAccount: '3200', stockRelevant: true,
    productGroup: (int) (new \Z77\Module\Article\Services\ProductGroupService($em))->create(new \Z77\Module\Article\Services\ProductGroupDraft('Wein'))->getId(),   // every article hangs in one group (A1, 2026-10-14)
));
$variantId = (int) $em->getRepository(Variant::class)->defaultOf($article)->getId();
// A service article — every priced line is an article since 2026-10-18 (the former free «Degustation» line).
$degArticle = (new \Z77\Module\Article\Services\ArticleService($em, 'harness'))->create(new \Z77\Module\Article\Services\ArticleDraft(
    number: 'D-80', name: 'Degustation', unit: 'Pers.', price: '80.00', priceMode: 'net', validFrom: '2026-01-01', taxCode: 'UN', revenueAccount: '3400',
    productGroup: (int) $article->getProductGroup()->getId(),
));
$degId = (int) $em->getRepository(Variant::class)->defaultOf($degArticle)->getId();

/** The stock spy — every request it got; refuses a consumed-stock reversal without a confirmation when told to. */
$spy = new class implements StockLedger {
    public array $calls = [];
    public bool $refuse = false;
    private array $held = [];
    public function bringTo(StockRequest $request): StockResult
    {
        $back = array_values(array_map(static fn($l) => $l->lineRef, array_filter($request->lines, fn($l) => (float) $l->consumed < (float) ($this->held[$l->lineRef] ?? 0))));
        if ($this->refuse && $back !== [] && $request->confirmation === null) {
            throw new StockReasonRequiredException($back);
        }
        $this->calls[] = $request;
        foreach ($request->lines as $l) {
            $this->held[$l->lineRef] = $l->consumed;
        }
        return StockResult::none();
    }
    public function shape(): array
    {
        return array_map(static fn($l) => [$l->lineRef, $l->variantId, $l->reserved, $l->consumed], end($this->calls)->lines);
    }
};
$svc = new \Z77\Module\Order\Services\OrderService($em, 'harness', $spy);
$D   = \Z77\Module\Order\Services\OrderDraft::class;
$L   = \Z77\Module\Order\Services\OrderLineDraft::class;
$refusedBy = static function (callable $fn): ?string {
    try { $fn(); } catch (\Z77\Module\Order\Services\OrderRefusedException $e) { return $e->reason; } catch (\Throwable $e) { return get_class($e); }
    return null;
};

$o1 = $svc->create(new $D($contactId, '2026-10-14', 'Fest', lines: [$L::article($variantId, '2'), $L::article($degId, '1'), $L::text('Danke')]));
$o2 = $svc->create(new $D($contactId, '2026-10-14', lines: [$L::article($variantId, '1')]));
check('M4 create draws 1, 2 from `order`; the initial status = the default of phase «new»', $o1->getNumber() === 1 && $o2->getNumber() === 2 && $o1->getStatusCode() === 'opened'
    && (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'") === 2);
$line1 = $o1->getLines()[0];
check('M5 the article line takes text, unit and the price at the order date; tax code and account FROM the article (D3)',
    $line1->getText() === 'Pinot Noir' && $line1->getUnit() === 'Fl.' && $line1->getUnitPrice()?->toDecimal() === '24.50' && $line1->getRevenueAccount() === '3200' && $line1->getArticleNumber() === 'W-22');
$line2 = $o1->getLines()[1];
check('M6 the log row `create`; the spy got the FULL state (both article lines, opened = zero; the text line not sent)', $count('sales_order_status_change') === 2 && count($spy->calls) === 2
    && $spy->calls[0]->trigger === 'create' && $spy->calls[0]->sourceRef === (string) $o1->getId()
    && array_map(static fn($l) => [$l->lineRef, $l->variantId, $l->reserved, $l->consumed], $spy->calls[0]->lines) === [[(string) $line1->getId(), $variantId, '0.000', '0.000'], [(string) $line2->getId(), $degId, '0.000', '0.000']]);
check('M7 the totals come from debtor\'s preview (D11): 49.00 + 80.00 net', $o1->getTotalNet()?->toDecimal() === '129.00' && $o1->getTotalGross() !== null);
$bad = null;
try { $svc->create(new $D(0, 'kein Datum', lines: [new $L('service', null, '', 'x'), new $L('service', $variantId, '', 'x')])); } catch (\Z77\Module\Order\Services\InvalidOrderException $e) { $bad = $e->errors; }
check('M8 a bad draft is refused per field, nothing drawn; a priced line without article is refused on `variant` (every priced line an article, 2026-10-18)', $bad !== null && isset($bad['contact_id'], $bad['order_date'], $bad['lines.0.variant'], $bad['lines.1.quantity'])
    && (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'") === 2);

$o1 = $svc->changeStatus((int) $o1->getId(), $o1->getVersion(), 'scheduled');
check('M9 status change opened → scheduled: log row, the spy reserves', $o1->getStatusCode() === 'scheduled' && $spy->shape() === [[(string) $line1->getId(), $variantId, '2.000', '0.000'], [(string) $line2->getId(), $degId, '1.000', '0.000']]
    && end($spy->calls)->trigger === 'status:opened>scheduled');
check('M10 a stale version is refused', $refusedBy(fn() => $svc->changeStatus((int) $o1->getId(), $o1->getVersion() - 1, 'delivered')) === \Z77\Module\Order\Services\OrderConflictException::class);
$o1 = $svc->update((int) $o1->getId(), $o1->getVersion(), new $D($contactId, '2026-10-14', 'Fest', lines: [
    $L::article($variantId, '3', id: (int) $line1->getId()),   // edit
    $L::article($variantId, '-1', 'Rücknahme'),                  // add
]));                                                              // the second article and the text line deleted
$lines = $o1->getLines();
check('M11 update: the edited line keeps its id, the deleted ones are gone, the new one added; the spy got the FULL state',
    count($lines) === 2 && $lines[0]->getId() === $line1->getId() && $count('sales_order_line') === 3
    && $spy->shape() === [[(string) $line1->getId(), $variantId, '3.000', '0.000'], [(string) $lines[1]->getId(), $variantId, '-1.000', '0.000']] && end($spy->calls)->trigger === 'lines');
$o1 = $svc->printDeliveryNote((int) $o1->getId(), $o1->getVersion());
$calls = count($spy->calls);
$again = $svc->printDeliveryNote((int) $o1->getId(), $o1->getVersion() - 1);
check('M12 the delivery note moves scheduled → the default of «delivered»; a reprint writes nothing', $o1->getStatusCode() === 'delivered' && $again->getVersion() === $o1->getVersion() && count($spy->calls) === $calls);
$spy->refuse = true;
check('M13 delivered → cancelled would bring consumed stock back: refused without a reason, nothing written',
    $refusedBy(fn() => $svc->changeStatus((int) $o1->getId(), $o1->getVersion(), 'cancelled')) === StockReasonRequiredException::class
    && $db->fetchOne('SELECT status_code FROM sales_order WHERE id = ?', [$o1->getId()]) === 'delivered');
$o1 = $em->getRepository(SalesOrder::class)->find((int) $o1->getId());
$o1 = $svc->changeStatus((int) $o1->getId(), (int) $db->fetchOne('SELECT version FROM sales_order WHERE id = ?', [$o1->getId()]), 'cancelled', new StockConfirmation('Storno durch Kunde'));
check('M14 with the confirmation: moved, the reason in the log row', $o1->getStatusCode() === 'cancelled'
    && $db->fetchOne('SELECT reason FROM sales_order_status_change WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$o1->getId()]) === 'Storno durch Kunde');
$spy->refuse = false;
check('M15 a locked phase (cancelled) → read-only (D7); the default of «closed» and the posting status are never a target by hand', $refusedBy(fn() => $svc->update((int) $o1->getId(), $o1->getVersion(), new $D($contactId, '2026-10-14'))) === 'not-editable'
    && $refusedBy(fn() => $svc->changeStatus((int) $o1->getId(), $o1->getVersion(), 'invoiced')) === 'booked-by-print-only'
    && $refusedBy(fn() => $svc->changeStatus((int) $o1->getId(), $o1->getVersion(), 'booked')) === 'set-by-posting-only');
// An invoice linked (the booking print's part in step 9 — here by hand): backward barred, forward allowed.
$o1 = $svc->changeStatus((int) $o1->getId(), $o1->getVersion(), 'to-invoice');
$db->executeStatement("INSERT INTO invoice (kind, state, contact_id, language, invoice_date, service_from, currency, price_mode, payment_terms_code, due_date, discount_tiers, net_total, tax_total, rounding, gross_total, created_by, created_at, version, addr_salutation, addr_title, addr_first_name, addr_name, addr_address_row, addr_street, addr_house_no, addr_zip, addr_city, addr_country, pay_target_code, pay_account, pay_reference_type, pay_reference, pay_message, pay_creditor_name, pay_creditor_street, pay_creditor_house_no, pay_creditor_zip, pay_creditor_city, pay_creditor_country)
    SELECT 'invoice', 'final', ?, 'de', '2026-10-14', '2026-10-14', 'CHF', 'net', 'net-30', '2026-11-13', '[]', 0, 0, 0, 0, 'harness', NOW(), 1, '', '', '', 'Muster AG', '', '', '', '8000', 'Zürich', 'CH', '', '', '', '', '', '', '', '', '', '', ''", [$contactId]);
$db->executeStatement('UPDATE sales_order SET invoice_id = ? WHERE id = ?', [(int) $db->lastInsertId(), $o1->getId()]);
$o1 = $em->getRepository(SalesOrder::class)->withLines((int) $o1->getId());
check('M16 with an invoice: no status change by hand at all — backward, cancelling, forward to «erledigt» all `invoiced` (owner 2026-10-20); edit refused',
    $refusedBy(fn() => $svc->changeStatus((int) $o1->getId(), $o1->getVersion(), 'scheduled')) === 'invoiced'
    && $refusedBy(fn() => $svc->changeStatus((int) $o1->getId(), $o1->getVersion(), 'cancelled')) === 'invoiced'
    && $refusedBy(fn() => $svc->changeStatus((int) $o1->getId(), $o1->getVersion(), 'done')) === 'invoiced'
    && $refusedBy(fn() => $svc->update((int) $o1->getId(), $o1->getVersion(), new $D($contactId, '2026-10-14'))) === 'not-editable');
// ADR-054 (step 3): the lock names the invoice's state — posted: a credit note; issued (in the Faktura-Journal): it stays as
// invoiced (editing while in the journal comes with step 5, «Neu fakturieren»). The state flipped in memory only, then restored.
$m16Order  = $em->getRepository(SalesOrder::class)->withLines((int) $o1->getId());
$m16State  = new \ReflectionProperty(\Z77\Module\Debtor\Entities\Invoice::class, 'state');
$m16Posted = (string) $svc->editRefusal($m16Order);
$m16State->setValue($m16Order->getInvoice(), 'issued');
$m16Issued = (string) $svc->editRefusal($m16Order);
$m16State->setValue($m16Order->getInvoice(), 'final');
check('M16b the lock follows the invoice (ADR-054): posted → «verbucht … Gutschrift»; issued (in the Faktura-Journal) → EDITABLE since step 5 (its save flags the invoice, «Neu fakturieren» — debtor harness FJ60–FJ69)',
    str_contains($m16Posted, 'verbucht') && str_contains($m16Posted, 'Gutschrift') && $m16Issued === '',
    json_encode([$m16Posted, $m16Issued], JSON_UNESCAPED_UNICODE));
check('M17 the log of order 1: create, status ×3, delivery-note — from → to in order',
    $db->fetchFirstColumn('SELECT CONCAT(COALESCE(from_code, \'-\'), \'>\', to_code, \':\', change_trigger) FROM sales_order_status_change WHERE order_id = ? ORDER BY id', [$o1->getId()]) === [
        '->opened:create', 'opened>scheduled:status', 'scheduled>delivered:delivery-note', 'delivered>cancelled:status', 'cancelled>to-invoice:status',
    ]);
$o2 = $svc->printConfirmation((int) $o2->getId(), $o2->getVersion());
$calls = count($spy->calls);
$o2again = $svc->printConfirmation((int) $o2->getId(), $o2->getVersion() - 1);
check('M18 the order confirmation moves a quote into the DEFAULT of «confirmed» (scheduled), log row `confirmation`, the spy reserves; a reprint writes nothing; a delivery note for a quote is refused',
    $o2->getStatusCode() === 'scheduled' && end($spy->calls)->trigger === 'status:opened>scheduled' && $spy->shape()[0][2] === '1.000'
    && $o2again->getVersion() === $o2->getVersion() && count($spy->calls) === $calls
    && $db->fetchOne('SELECT change_trigger FROM sales_order_status_change WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$o2->getId()]) === 'confirmation'
    && ($o3 = $svc->create(new $D($contactId, '2026-10-14', lines: [$L::article($variantId, '1')]))) !== null
    && $refusedBy(fn() => $svc->printDeliveryNote((int) $o3->getId(), $o3->getVersion())) === 'not-printable');

// The order's payment terms (owner 2026-10-18): by code, validated like the payment target, the preview applies them.
$badTerms = null;
try { $svc->create(new $D($contactId, '2026-10-18', lines: [$L::article($variantId, '1')], paymentTermsCode: 'gibts-nicht')); } catch (\Z77\Module\Order\Services\InvalidOrderException $e) { $badTerms = $e->errors; }
// The lines of M7 (a total without a rounding difference — the harness has no mandator for the rounding account).
$o4 = $svc->create(new $D($contactId, '2026-10-18', lines: [$L::article($variantId, '2'), $L::article($degId, '1')], paymentTermsCode: ' DISC-2-10 '));
$o4Terms = $svc->preview($o4)->getPaymentTermsCode();
$o4Stored = $db->fetchOne('SELECT payment_terms_code FROM sales_order WHERE id = ?', [$o4->getId()]);
$o4 = $svc->update((int) $o4->getId(), $o4->getVersion(), new $D($contactId, '2026-10-18', lines: [$L::article($variantId, '2', id: (int) $o4->getLines()[0]->getId()), $L::article($degId, '1', id: (int) $o4->getLines()[1]->getId())]));
check('M19 payment terms: an unknown code refused on `payment_terms_code`; a known one stored normalised and applied by the preview (= the booking print); cleared → NULL = the customer\'s (the profile\'s net-30)',
    $badTerms !== null && isset($badTerms['payment_terms_code']) && count($badTerms) === 1
    && $o4Stored === 'disc-2-10' && $o4Terms === 'disc-2-10'
    && $db->fetchOne('SELECT payment_terms_code FROM sales_order WHERE id = ?', [$o4->getId()]) === null
    && $svc->preview($o4)->getPaymentTermsCode() === 'net-30');

// The article description on an order line (owner 2026-10-18): the fill and the save build the
// SAME text — `Variant::lineText()`: the name on the first line, the description below it.
$described = (new \Z77\Module\Article\Services\ArticleService($em, 'harness'))->create(new \Z77\Module\Article\Services\ArticleDraft(
    number: 'W-23', name: 'Chasselas', unit: 'Fl.', price: '18.00', priceMode: 'net', validFrom: '2026-01-01', taxCode: 'UN', revenueAccount: '3200',
    productGroup: (int) $article->getProductGroup()->getId(), description: "Lavaux AOC\n75 cl",
));
$describedId = (int) $em->getRepository(Variant::class)->defaultOf($described)->getId();
$fillText    = $svc->articleDefaults('W-23', '2026-10-18', '', 'net')['text'] ?? null;
$o5 = $svc->create(new $D($contactId, '2026-10-18', lines: [$L::article($describedId, '1'), $L::article($describedId, '1', 'Chasselas Spezial')]));
check('M20 an article with a description: the fill and an EMPTY line text at save give «name\\ndescription»; a typed text wins; an article without one stays the name',
    $fillText === "Chasselas\nLavaux AOC\n75 cl" && $o5->getLines()[0]->getText() === "Chasselas\nLavaux AOC\n75 cl"
    && $o5->getLines()[1]->getText() === 'Chasselas Spezial' && ($svc->articleDefaults('W-22', '2026-10-18', '', 'net')['text'] ?? null) === 'Pinot Noir');

// Every priced line an article (owner 2026-10-16 / -18, ADR-043 addendum 2026-10-18): a FREE line an order
// already holds (made before) stays while unchanged; a new one, a changed one and a lump sum are refused.
$o6 = $svc->create(new $D($contactId, '2026-10-18', lines: [$L::article($degId, '1'), $L::article($variantId, '1')]));
[$freeId, $lumpId] = [(int) $o6->getLines()[0]->getId(), (int) $o6->getLines()[1]->getId()];
$db->executeStatement("UPDATE sales_order_line SET variant_id = NULL, article_number = NULL, tax_code = 'UN', revenue_account = '3400' WHERE id IN (?, ?)", [$freeId, $lumpId]);
$db->executeStatement("UPDATE sales_order_line SET type = 'lump-sum', quantity = NULL, text = 'Versand', unit = NULL, unit_price = '12.00' WHERE id = ?", [$lumpId]);
$em->getRepository(SalesOrder::class)->withLines((int) $o6->getId());   // the lines re-read (HINT_REFRESH) after the SQL above
$o6v = (int) $db->fetchOne('SELECT version FROM sales_order WHERE id = ?', [$o6->getId()]);
$kept = static fn(string $qty = '1', ?int $id = null) => [new $L('service', null, 'Degustation', $qty, 'Pers.', '80.00', '', id: $id ?? $freeId), new $L('service', null, 'Versand', '1', '', '12.00', '', id: $lumpId)];
$refusal = static function (callable $fn): array {
    try { $fn(); } catch (\Z77\Module\Order\Services\InvalidOrderException $e) { return $e->errors; }
    return [];
};
$changed  = $refusal(fn() => $svc->update((int) $o6->getId(), $o6v, new $D($contactId, '2026-10-18', lines: $kept('2'))));
$newFree  = $refusal(fn() => $svc->update((int) $o6->getId(), $o6v, new $D($contactId, '2026-10-18', lines: [...$kept(), new $L('service', null, 'Neu', '1', '', '5.00')])));
$lumpType = $refusal(fn() => $svc->update((int) $o6->getId(), $o6v, new $D($contactId, '2026-10-18', lines: [new $L('lump-sum', $degId, '', '', '', '', '')])));
$o6 = $svc->update((int) $o6->getId(), $o6v, new $D($contactId, '2026-10-18', lines: $kept()));
$o6Lines = $db->fetchAllAssociative('SELECT id, type, variant_id, quantity, tax_code, revenue_account FROM sales_order_line WHERE order_id = ? ORDER BY position', [$o6->getId()]);
check('M21 a stored free line saves UNCHANGED (its tax code and account kept); a stored lump sum re-posted as «Leistung» × 1 counts as unchanged and is written as service 1; a changed free line, a new free line and the type «lump-sum» are refused',
    isset($changed['lines.0.variant']) && isset($newFree['lines.2.variant']) && isset($lumpType['lines.0.type'])
    && array_map(static fn($r) => [(int) $r['id'], $r['type'], $r['variant_id'], $r['quantity'], $r['tax_code'], $r['revenue_account']], $o6Lines)
        === [[$freeId, 'service', null, '1.000', 'UN', '3400'], [$lumpId, 'service', null, '1.000', 'UN', '3400']]);

// The price-mode switch (bug report 2026-10-18, owner decision C): article 16.65 GROSS, UN 8.1 %. The
// window converts on the switch and says so in `prices_mode`; the SERVICE converts whenever the posted
// prices are still in the other mode — never stores 15.40 as a gross price.
$grossArticle = (new \Z77\Module\Article\Services\ArticleService($em, 'harness'))->create(new \Z77\Module\Article\Services\ArticleDraft(
    number: '02.100.02', name: 'Grossist', unit: 'Stk.', price: '16.65', priceMode: 'gross', validFrom: '2026-01-01', taxCode: 'UN', revenueAccount: '3200',
    productGroup: (int) $article->getProductGroup()->getId(),
));
$grossId = (int) $em->getRepository(Variant::class)->defaultOf($grossArticle)->getId();
$grossDefaults = $svc->articleDefaults('02.100.02', '2026-10-18', '', 'net');
check('M22 the fill names the article\'s price in BOTH modes (core.js «price mode» re-converts from them): net 15.40 (16.65 ÷ 1.081), gross 16.65 — the fill\'s own price in the asked mode',
    ($grossDefaults['price'] ?? null) === '15.40' && ($grossDefaults['prices'] ?? null) === ['net' => '15.40', 'gross' => '16.65']);
$priceOf = static fn(SalesOrder $o, int $i = 0) => $o->getLines()[$i]->getUnitPrice()?->toDecimal();
$m23a = $svc->create(new $D($contactId, '2026-10-18', priceMode: 'gross', pricesMode: 'net', lines: [$L::article($grossId, '1', unitPrice: '15.40')]));
$m23b = $svc->create(new $D($contactId, '2026-10-18', priceMode: 'gross', pricesMode: 'gross', lines: [$L::article($grossId, '1', unitPrice: '16.65')]));
$m23c = $svc->create(new $D($contactId, '2026-10-18', priceMode: 'net', lines: [$L::article($grossId, '1', unitPrice: '15.40')]));
$m23d = $svc->create(new $D($contactId, '2026-10-18', priceMode: 'net', pricesMode: 'gross', lines: [$L::article($grossId, '1', unitPrice: '16.65')]));
check('M23 THE BUG: «Preise» brutto with the row still filled net (15.40, prices_mode net — no script) → stored 16.65, the exact article price; the same in mode (gross/gross 16.65, net 15.40 without prices_mode) is kept; net with a gross 16.65 posted → 15.40',
    $priceOf($m23a) === '16.65' && $m23a->priceMode()->value === 'gross' && $priceOf($m23b) === '16.65' && $priceOf($m23c) === '15.40' && $priceOf($m23d) === '15.40');
$m24a = $svc->create(new $D($contactId, '2026-10-18', priceMode: 'gross', pricesMode: 'net', lines: [$L::article($grossId, '1', unitPrice: '20.00')]));
$m24b = $svc->create(new $D($contactId, '2026-10-18', priceMode: 'net', pricesMode: 'gross', lines: [$L::article($grossId, '1', unitPrice: '21.62')]));
$m24c = $svc->create(new $D($contactId, '2026-10-18', priceMode: 'gross', pricesMode: 'net', lines: [$L::article($grossId, '1', unitPrice: '0.05')]));
check('M24 a price typed by hand (not the article\'s) converts with the line\'s rate, cents half away from zero: 20.00 net → 21.62 gross, 21.62 gross → 20.00 net, 0.05 net → 0.05 gross (5.405 cents)',
    $priceOf($m24a) === '21.62' && $priceOf($m24b) === '20.00' && $priceOf($m24c) === '0.05');
$o6 = $em->getRepository(SalesOrder::class)->withLines((int) $o6->getId());
$keptIn = static fn(string $free, string $lump) => [new $L('service', null, 'Degustation', '1', 'Pers.', $free, '', id: $freeId), new $L('service', null, 'Versand', '1', '', $lump, '', id: $lumpId)];
$o6 = $svc->update((int) $o6->getId(), $o6->getVersion(), new $D($contactId, '2026-10-18', priceMode: 'gross', pricesMode: 'gross', lines: $keptIn('86.48', '12.97')));
$m25gross = [$priceOf($o6, 0), $priceOf($o6, 1), $o6->priceMode()->value];
$o6 = $svc->update((int) $o6->getId(), $o6->getVersion(), new $D($contactId, '2026-10-18', priceMode: 'net', pricesMode: 'gross', lines: $keptIn('86.48', '12.97')));
check('M25 a kept free line follows the switch and still counts as unchanged: converted in the window (gross/gross 86.48, 12.97 = 80.00 / 12.00 × 1.081) accepted; switched back without the script (net, prices_mode gross) the server converts → 80.00, 12.00',
    $m25gross === ['86.48', '12.97', 'gross'] && [$priceOf($o6, 0), $priceOf($o6, 1), $o6->priceMode()->value] === ['80.00', '12.00', 'net']);
$m26 = $refusal(fn() => $svc->create(new $D($contactId, '2026-10-18', priceMode: 'gross', pricesMode: 'brutto', lines: [$L::article($grossId, '1', unitPrice: '15.40')])));
check('M26 a prices_mode that names no mode is refused on `price_mode` — the prices cannot be read', isset($m26['price_mode']));

// No document for a contact without a debtor profile — in the SERVICE (owner 2026-10-19): a new
// order and a customer change refuse it on `contact_id`; an order keeps the customer it holds.
$db->insert('contact', ['kind' => 'organisation', 'company' => 'Interessent AG', 'first_name' => '', 'last_name' => '', 'language' => 'de', 'email' => '', 'phone' => '', 'active' => 1]);
$prospectId = (int) $db->lastInsertId();
$m27Number  = (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'");
$m27New     = $refusal(fn() => $svc->create(new $D($prospectId, '2026-10-19', lines: [$L::article($variantId, '1')])));
$m27o       = $svc->create(new $D($contactId, '2026-10-19', lines: [$L::article($variantId, '1')]));
$m27Lines   = static fn(SalesOrder $o) => [$L::article($variantId, '1', id: (int) $o->getLines()[0]->getId())];
$m27Change  = $refusal(fn() => $svc->update((int) $m27o->getId(), $m27o->getVersion(), new $D($prospectId, '2026-10-19', lines: $m27Lines($m27o))));
// An OLDER order whose customer has no profile (made before the rule): it keeps that customer.
$db->executeStatement('UPDATE sales_order SET contact_id = ? WHERE id = ?', [$prospectId, $m27o->getId()]);
$m27o    = $em->getRepository(SalesOrder::class)->withLines((int) $m27o->getId());
$m27Kept = $svc->update((int) $m27o->getId(), (int) $db->fetchOne('SELECT version FROM sales_order WHERE id = ?', [$m27o->getId()]), new $D($prospectId, '2026-10-19', 'behalten', lines: $m27Lines($m27o)));
check('M27 a NEW order for a contact without a debtor profile is refused on `contact_id` («… ist noch kein Debitor — zuerst als Debitor anlegen.»), no number drawn; a customer CHANGE to one is refused too; an order that already holds such a customer saves (its booking print opens the profile, plan D9)',
    ($m27New['contact_id'] ?? '') === '«Interessent AG» ist noch kein Debitor. Zuerst als Debitor anlegen.' && count($m27New) === 1
    && (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'") === $m27Number + 1
    && ($m27Change['contact_id'] ?? '') === $m27New['contact_id']
    && $m27Kept->getSubject() === 'behalten' && $m27Kept->getContact()->getId() === $prospectId);

// The article picker's «Preis» column (owner 2026-10-19): the same price the fill takes.
$grossVariant = $em->getRepository(Variant::class)->find($grossId);
$m28 = [
    $svc->articlePriceAt($grossVariant, '2026-10-18', '', 'net')?->toDecimal(),
    $svc->articlePriceAt($grossVariant, '2026-10-18', '', 'gross')?->toDecimal(),
    $svc->articleDefaults('02.100.02', '2026-10-18', '', 'net')['price'],
    $svc->articlePriceAt($grossVariant, '2025-12-31', '', 'net'),
    $svc->articlePriceAt($grossVariant, '18.10.2026', '', 'net'),
    $svc->articlePriceAt($grossVariant, '2026-10-18', '', 'brutto'),
];
check('M28 the picker\'s price = the fill\'s: 15.40 net / 16.65 gross at the order date; none before the price starts, none for a date or mode that is no valid input',
    $m28[0] === '15.40' && $m28[1] === '16.65' && $m28[2] === '15.40' && $m28[3] === null && $m28[4] === null && $m28[5] === null);

// The status field of the order window (owner 2026-10-20): update() moves the status with the save,
// in ONE unit of work — order 2 stands in «scheduled» (M18).
$o2      = $em->getRepository(SalesOrder::class)->withLines((int) $o2->getId());
$m29Line = (int) $o2->getLines()[0]->getId();
$m29Ver  = static fn() => (int) $db->fetchOne('SELECT version FROM sales_order WHERE id = ?', [$o2->getId()]);
$m29Qty  = static fn() => (string) $db->fetchOne('SELECT quantity FROM sales_order_line WHERE id = ?', [$m29Line]);
$m29Refused = $refusedBy(fn() => $svc->update((int) $o2->getId(), $m29Ver(), new $D($contactId, '2026-10-14', lines: [$L::article($variantId, '5', id: $m29Line)]), moveTo: 'invoiced'));
$m29Before  = [$m29Qty(), $db->fetchOne('SELECT status_code FROM sales_order WHERE id = ?', [$o2->getId()])];
$o2 = $svc->update((int) $o2->getId(), $m29Ver(), new $D($contactId, '2026-10-14', lines: [$L::article($variantId, '4', id: $m29Line)]), moveTo: 'delivered');
$m29Moved = [$o2->getStatusCode(), $m29Qty(), end($spy->calls)->trigger, $spy->shape(),
    $db->fetchOne('SELECT CONCAT(from_code, \'>\', to_code, \':\', change_trigger) FROM sales_order_status_change WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$o2->getId()])];
$o2 = $svc->update((int) $o2->getId(), $m29Ver(), new $D($contactId, '2026-10-14', lines: [$L::article($variantId, '4', id: $m29Line)]), moveTo: 'delivered');
check('M29 update(moveTo): a refused target saves NOTHING (the edit is rolled back, the status stays); an allowed one moves with the save — the edited line, the log row `status`, the stock brought to the NEW phase in one call; the current code = no move',
    $m29Refused === 'booked-by-print-only' && $m29Before === ['1.000', 'scheduled']
    && $m29Moved[0] === 'delivered' && $m29Moved[1] === '4.000' && $m29Moved[2] === 'status:scheduled>delivered'
    && $m29Moved[3] === [[(string) $m29Line, $variantId, '0.000', '4.000']] && $m29Moved[4] === 'scheduled>delivered:status'
    && $o2->getStatusCode() === 'delivered' && end($spy->calls)->trigger === 'lines');

// A total of 0 is no invoice (owner 2026-10-20): the booking print refuses it with its own reason
// (before the payment part), nothing written; the order is closed by «Erledigt» instead.
$o30 = $svc->create(new $D($contactId, '2026-10-14', 'gratis', lines: [$L::article($variantId, '1', discount: '100')]));
$o30 = $svc->changeStatus((int) $o30->getId(), $o30->getVersion(), 'scheduled');
$m30Count = $count('invoice');
$m30Msg   = null;
try { $svc->book([['id' => (int) $o30->getId(), 'version' => $o30->getVersion()]], new \DateTimeImmutable('2026-10-20')); } catch (\Z77\Module\Order\Services\OrderRefusedException $e) { $m30Msg = [$e->reason, $e->getMessage()]; }
$o30Done = $svc->changeStatus((int) $o30->getId(), (int) $db->fetchOne('SELECT version FROM sales_order WHERE id = ?', [$o30->getId()]), 'done');
check('M30 a 0 total: the stored total is 0.00, the booking print refuses `zero-total` («… Total 0 — keine Rechnung. Den Auftrag auf «Erledigt» setzen.»), no invoice written, the status stays; «Erledigt» by hand closes it',
    $o30->getTotalGross()?->isZero() === true && ($m30Msg[0] ?? null) === 'zero-total'
    && ($m30Msg[1] ?? '') === 'Auftrag ' . $o30->documentNumber() . ': ' . \Z77\Module\Order\Services\OrderService::ZERO_TOTAL_HINT
    && $count('invoice') === $m30Count && $o30Done->getStatusCode() === 'done' && $o30Done->getInvoice() === null);

// The «Betreffname» (owner 2026-10-21): sales_order.subject_label VARCHAR(80) NULL; stored normalised; refused over 80.
$m31Col = $db->fetchAssociative('SELECT IS_NULLABLE, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$dbName, 'sales_order', 'subject_label']);
$o31 = $svc->create(new $D($contactId, '2026-10-21', 'Umbau', lines: [$L::article($variantId, '1')], subjectLabel: ' Projekt: '));
$m31Stored = [$db->fetchOne('SELECT subject_label FROM sales_order WHERE id = ?', [$o31->getId()]), $em->getRepository(SalesOrder::class)->subjectLabelsInUse(50)];
$m31Errors = null;
try { $svc->create(new $D($contactId, '2026-10-21', 'Umbau', lines: [$L::article($variantId, '1')], subjectLabel: str_repeat('x', 81))); } catch (\Z77\Module\Order\Services\InvalidOrderException $e) { $m31Errors = $e->errors; }
$o31b = $svc->update((int) $o31->getId(), $o31->getVersion(), new $D($contactId, '2026-10-21', 'Umbau', lines: [$L::article($variantId, '1', id: (int) $o31->getLines()[0]->getId())]));
check('M31 the «Betreffname»: the column subject_label VARCHAR(80) NULL (Version20261021100000); create() stores it trimmed without the colon; 81 characters refused on `subject_label`; a draft without one clears it (the window always sends the field)',
    $m31Col !== false && $m31Col['IS_NULLABLE'] === 'YES' && (int) $m31Col['CHARACTER_MAXIMUM_LENGTH'] === 80
    && $m31Stored === ['Projekt', ['Projekt']]
    && isset($m31Errors['subject_label']) && $o31b->getSubjectLabel() === null
    && $db->fetchOne('SELECT subject_label FROM sales_order WHERE id = ?', [$o31->getId()]) === null);
$m31Profile = $em->getRepository(\Z77\Module\Debtor\Entities\DebtorProfile::class)->findByContact($contactId);
(new \Z77\Module\Debtor\Services\DebtorProfileService($em))->update($m31Profile, ['default_subject_label' => ' Bestellung: ']);
$m31Defaults = new \Z77\Module\Debtor\Services\SubjectLabelDefaults($em);
check('M32 the default of a new order: the debtor\'s own label (normalised on the profile); the suggestions merge the orders\' labels with the debtors\' defaults',
    $m31Defaults->defaultFor($contactId) === 'Bestellung' && $m31Defaults->suggestions(['Projekt']) === ['Bestellung', 'Projekt']);

// The mandator's «mehrwertsteuerpflichtig» is binding for documents (owner 2026-10-21): not liable → the
// order is computed WITHOUT VAT through debtor's preview (D11); liable / no mandator → as before.
$m33Liable = $svc->chargesVat();
(new \Z77\Module\Mandator\Services\MandatorService($em))->save(new \Z77\Module\Mandator\Entities\Mandator(['name' => 'Harness GmbH', 'country' => 'CH', 'liable_to_vat' => false]));
$m33Defaults = $svc->articleDefaults('02.100.02', '2026-10-18', '', 'net');
$o33 = $svc->create(new $D($contactId, '2026-10-21', 'Kleinbetrieb', lines: [$L::article($grossId, '2')]));   // 33.30 — no rounding line (the mandator here has no rounding account)
$m33Preview = $svc->preview($o33);
check('M33 NOT liable: chargesVat() false (no mandator before: true); the article price is NOT converted (16.65 gross is 16.65 net); the preview has no tax rows, tax 0.00, net = total; the order line keeps its article\'s code (UN), the document line none; the stored tax total 0.00',
    $m33Liable === true && !$svc->chargesVat() && ($m33Defaults['prices'] ?? null) === ['net' => '16.65', 'gross' => '16.65'] && $priceOf($o33) === '16.65'
    && $m33Preview->getTaxes() === [] && $m33Preview->getTaxTotal()->isZero() && $m33Preview->getNetTotal()->toDecimal() === '33.30' && $m33Preview->getGrossTotal()->toDecimal() === '33.30'
    && $o33->getLines()[0]->getTaxCode() === 'UN' && $m33Preview->getLines()[0]->getTaxCode() === null && !$m33Preview->carriesVat()
    && $o33->getTotalTax()?->isZero() === true);
try {
    $m34Pdf = OrderPdf::order($o33, null, $m33Preview, $em)->withoutCompression()->output();
} catch (\Throwable $e) {
    $m34Pdf = 'ERROR ' . $e->getMessage();
}
$m34Tpl   = (string) file_get_contents($root . '/packages/module-order/res/view/templates/pdf/order.tpl.php');
$m34Class = (string) file_get_contents($root . '/packages/module-order/src/Pdf/OrderPdf.php');
$m34Edit  = (string) file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderController/edit.tpl.php');
$m34Trait = (string) file_get_contents($root . '/packages/module-order/src/Ui/OrderControllerTrait.php');
check('M34 the confirmation WITHOUT VAT: no MWST column, rows or «zzgl. MWST», Netto and Total stay — ONE layout (pdf/order, `liableToVat` = the preview\'s carriesVat(), debtor\'s pdf/documentSummary); the window drops the MWST column, the rate schedule and the VAT rows by `liableToVat` (OrderService::chargesVat())',
    str_starts_with($m34Pdf, '%PDF-') && !str_contains($m34Pdf, 'MWST') && str_contains($m34Pdf, '(Netto)') && str_contains($m34Pdf, '(Total CHF)')
    && str_contains($m34Class, "'liableToVat'    => \$preview->carriesVat(),") && str_contains($m34Tpl, 'DocumentColumns::table($preview->getCurrency(), $rows, $liableToVat, ')
    && str_contains($m34Tpl, "partial('pdf/documentSummary'") && !is_file($root . '/packages/module-order/res/view/templates/pdf/orderNoVat.tpl.php')
    && str_contains($m34Edit, "<?php if (\$liableToVat): ?><span class=\"be-list__col\">MWST</span><?php endif; ?>") && str_contains($m34Edit, "--be-rows-span: <?= \$span ?>")
    && str_contains($m34Trait, "'liableToVat'     => \$this->orderService()->chargesVat(),"));
// The note a document without VAT prints (owner 2026-10-22): the quote / confirmation is a transient preview, so
// pdf/order prints the mandator's CURRENT «Hinweis ohne MWST» (OrderPdf → Mandator::documentVatNote()) under the
// total through debtor's shared pdf/documentSummary — the text avoids «MWST» so M34's check stays meaningful.
$m34NoteText = 'Keine Mehrwertsteuer - der Rechnungssteller ist nicht mehrwertsteuerpflichtig.';
(new \Z77\Module\Mandator\Services\MandatorService($em))->update((new \Z77\Module\Mandator\Services\CurrentMandator($em))->find(), ['vat_exempt_note' => $m34NoteText]);
try {
    $m34NotePdf = OrderPdf::order($o33, null, $m33Preview, $em)->withoutCompression()->output();
} catch (\Throwable $e) {
    $m34NotePdf = 'ERROR ' . $e->getMessage();
}
check('M34b NOT liable with a text: the confirmation prints the note under «Total CHF» (8 pt, the shared summary\'s `note`); OrderPdf hands the mandator\'s current documentVatNote() only without VAT; the delivery note layout prints no totals and no note',
    str_starts_with($m34NotePdf, '%PDF-') && str_contains($m34NotePdf, 'Rechnungssteller ist nicht mehrwertsteuerpflichtig') && strpos($m34NotePdf, 'Rechnungssteller') > strpos($m34NotePdf, '(Total CHF)')
    && !str_contains($m34Pdf, 'Rechnungssteller')
    && str_contains($m34Class, "'vatNote'        => \$preview->carriesVat() ? null : \$mandator?->documentVatNote(),") && str_contains($m34Tpl, "'note' => \$vatNote,")
    && !str_contains((string) file_get_contents($root . '/packages/module-order/res/view/templates/pdf/deliveryNote.tpl.php'), 'documentSummary'));
(new \Z77\Module\Mandator\Services\MandatorService($em))->update((new \Z77\Module\Mandator\Services\CurrentMandator($em))->find(), ['liable_to_vat' => true, 'uid' => 'CHE-116.281.710']);   // a liable mandator needs its UID (2026-11-24)
$m35Preview = $svc->preview($em->getRepository(SalesOrder::class)->withLines((int) $o33->getId()));
try {
    $m35Pdf = OrderPdf::order($o33, null, $m35Preview, $em)->withoutCompression()->output();
} catch (\Throwable $e) {
    $m35Pdf = 'ERROR ' . $e->getMessage();
}
check('M35 liable again: the same order is computed WITH VAT as before (tax rows, a tax total); the text is still stored but the confirmation prints no note (documentVatNote() null while liable)',
    $svc->chargesVat() && $m35Preview->getTaxes() !== [] && $m35Preview->getTaxTotal()->isPositive() && $m35Preview->carriesVat()
    && str_starts_with($m35Pdf, '%PDF-') && str_contains($m35Pdf, '(MWST)') && !str_contains($m35Pdf, 'Rechnungssteller'));

// The payment terms on the quote / confirmation (owner 2026-12-01: «auf der Auftragsbestätigung fehlen die
// Konditionen»): the label as the fact «Konditionen» always, the terms' document text under the totals only
// when one is set — the seeded terms carry none (debtor B4), so the text is set here and taken back after.
$m35bCode  = $m35Preview->getPaymentTermsCode();
$m35bTerms = $em->getRepository(\Z77\Module\Debtor\Entities\PaymentTerms::class)->findByCode($m35bCode);
$m35bLabel = $m35bTerms?->getLabel() ?? '';
$m35bText  = 'Zahlbar innert 30 Tagen ohne Abzug.';
$m35bTerms?->setDocumentText(['de' => $m35bText]);
if ($m35bTerms !== null) {
    (new \Z77\Module\Debtor\Services\DebtorMasterData($em))->saveTerms($m35bTerms);
}
$m35bPreview = $svc->preview($em->getRepository(SalesOrder::class)->withLines((int) $o33->getId()));
try {
    $m35bPdf = OrderPdf::order($o33, null, $m35bPreview, $em)->withoutCompression()->output();
} catch (\Throwable $e) {
    $m35bPdf = 'ERROR ' . $e->getMessage();
}
$m35bTerms?->setDocumentText([]);
if ($m35bTerms !== null) {
    (new \Z77\Module\Debtor\Services\DebtorMasterData($em))->saveTerms($m35bTerms);
}
check('M35b the confirmation names its payment terms: the fact «Konditionen» with the label (also without a text), the terms\' document text under «Total CHF» only when one is set (as debtor\'s pdf/invoice)',
    $m35bLabel !== '' && str_starts_with($m35Pdf, '%PDF-') && str_contains($m35Pdf, '(Konditionen)') && str_contains($m35Pdf, '(' . $m35bLabel . ')')
    && !str_contains($m35Pdf, 'Zahlbar innert')
    && str_starts_with($m35bPdf, '%PDF-') && $m35bPreview->getTermsText() === $m35bText && str_contains($m35bPdf, $m35bText)
    && strpos($m35bPdf, $m35bText) > strpos($m35bPdf, '(Total CHF)'));

// The line code (owner 2026-10-22): stored through create / update, '' → null, 17 characters refused on its field,
// carried into debtor's preview (the order PDFs' rows) — the confirmation prints it above the text (owner 2026-11-12).
// Gross 16.65 × 2 = 33.30: no rounding line (the mandator here has no rounding account, M33).
$m36 = $svc->create(new $D($contactId, '2026-10-21', 'Code', priceMode: 'gross', lines: [$L::article($grossId, '2', code: ' AB-1 '), $L::text('Danke', code: '')]));
$m36Row = $db->fetchFirstColumn('SELECT code FROM sales_order_line WHERE order_id = ? ORDER BY position', [(int) $m36->getId()]);
$m36Err = null;
try { $svc->create(new $D($contactId, '2026-10-21', lines: [$L::article($variantId, '1', code: str_repeat('x', 17))])); } catch (\Z77\Module\Order\Services\InvalidOrderException $e) { $m36Err = $e->errors; }
$m36Up = $svc->update((int) $m36->getId(), $m36->getVersion(), new $D($contactId, '2026-10-21', 'Code', priceMode: 'gross', lines: [
    $L::article($grossId, '2', id: (int) $m36->getLines()[0]->getId(), code: 'AB-2'), $L::text('Danke', id: (int) $m36->getLines()[1]->getId(), code: 'T-1'),
]));
$m36Preview = $svc->preview($m36Up);
try {
    $m36Pdf = OrderPdf::order($m36Up, null, $m36Preview, $em)->withoutCompression()->output();
} catch (\Throwable $e) {
    $m36Pdf = 'ERROR ' . $e->getMessage();
}
check('M36 the line code: create stores it trimmed (sales_order_line.code «AB-1»), \'\' → NULL; 17 characters refused on `lines.0.code` («Code: höchstens 16 Zeichen.»); update rewrites it in place (same line id); debtor\'s preview carries it on its lines; the confirmation prints it',
    $m36Row === ['AB-1', null] && ($m36Err['lines.0.code'] ?? null) === 'Code: höchstens 16 Zeichen.'
    && array_map(static fn($l) => $l->getCode(), $m36Up->getLines()) === ['AB-2', 'T-1'] && $m36Up->getLines()[0]->getId() === $m36->getLines()[0]->getId()
    && array_map(static fn($l) => $l->getCode(), array_values(array_filter($m36Preview->getLines(), static fn($l) => $l->type() !== LineType::Rounding))) === ['AB-2', 'T-1']
    && str_starts_with($m36Pdf, '%PDF-') && str_contains($m36Pdf, '(AB-2)') && str_contains($m36Pdf, '(T-1)'));

// E-mail and phone of the addresses (owner 2026-10-22, step 1 of the mail plan): the columns, the snapshots stored
// on the order, the refusal of a bad e-mail, and the booked invoice's address (debtor's preview = the booking print).
$m37Cols = $db->fetchAllKeyValue("SELECT COLUMN_NAME, CONCAT(COLUMN_TYPE, ' ', IS_NULLABLE) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sales_order' AND COLUMN_NAME IN ('bill_email', 'bill_phone', 'ship_email', 'ship_phone') ORDER BY COLUMN_NAME");
$m37Up = (static fn(string $s) => substr($s, strpos($s, 'function up'), strpos($s, 'function down') - strpos($s, 'function up')))(file_get_contents($packages['Order'] . '/res/migrations/Version20261022160000.php'));
$m37Bill = new \Z77\Module\Debtor\Entities\AddressSnapshot('', '', '', 'Muster AG', 'Buchhaltung', 'Postfach', '9', '6000', 'Luzern', 'CH', 'rechnung@muster.ch', '041 000 00 01');
$m37Ship = new \Z77\Module\Debtor\Entities\AddressSnapshot('', '', 'Anna', 'Muster', '', 'Weg', '1', '4051', 'Basel', 'CH', 'lager@muster.ch', '');
$m37 = $svc->create(new $D($contactId, '2026-10-22', 'Mail', priceMode: 'gross', deliveryAddress: $m37Ship, lines: [$L::article($grossId, '2')], billingAddress: $m37Bill));
$m37Row = $db->fetchAssociative('SELECT bill_email, bill_phone, ship_email, ship_phone FROM sales_order WHERE id = ?', [(int) $m37->getId()]);
$m37Err = null;
try { $svc->create(new $D($contactId, '2026-10-22', lines: [$L::article($variantId, '1')], billingAddress: new \Z77\Module\Debtor\Entities\AddressSnapshot('', '', '', 'Muster AG', '', 'Weg', '1', '6000', 'Luzern', 'CH', 'kein-at'))); } catch (\Z77\Module\Order\Services\InvalidOrderException $e) { $m37Err = $e->errors; }
$m37Preview = $svc->preview($em->getRepository(SalesOrder::class)->withLines((int) $m37->getId()));
// Without a billing snapshot the booking print takes the customer's invoice address (its e-mail and phone set at the master data above).
$m37b = $svc->create(new $D($contactId, '2026-10-22', 'Mail', priceMode: 'gross', lines: [$L::article($grossId, '2')]));
$m37bPreview = $svc->preview($em->getRepository(SalesOrder::class)->withLines((int) $m37b->getId()));
check('M37 e-mail and phone (2026-10-22, Version20261022160000, schema only): bill_/ship_ email VARCHAR(190) / phone VARCHAR(40) NOT NULL; the order stores both snapshots\' e-mail and phone; a bad billing e-mail is refused on `bill`; the booked invoice\'s address carries the billing snapshot\'s e-mail, else the customer invoice address\'s',
    $m37Cols === ['bill_email' => 'varchar(190) NO', 'bill_phone' => 'varchar(40) NO', 'ship_email' => 'varchar(190) NO', 'ship_phone' => 'varchar(40) NO']
    && !str_contains($m37Up, 'UPDATE') && !str_contains($m37Up, 'DROP')
    && $m37Row === ['bill_email' => 'rechnung@muster.ch', 'bill_phone' => '041 000 00 01', 'ship_email' => 'lager@muster.ch', 'ship_phone' => '']
    && is_string($m37Err['bill'] ?? null) && str_contains($m37Err['bill'], 'E-Mail')
    && $m37Preview->getAddress()->getEmail() === 'rechnung@muster.ch' && $m37Preview->getAddress()->getPhone() === '041 000 00 01'
    && $m37bPreview->getAddress()->getEmail() === 'debitor@muster.ch' && $m37bPreview->getAddress()->getPhone() === '041 000 00 02'
    && $db->fetchOne('SELECT bill_email FROM sales_order WHERE id = ?', [(int) $m37b->getId()]) === '');
// The invoice number as a list column (owner 2026-10-22): the search joins the booked invoice; sorted by it, orders without one come last.
// The fixture's booked invoice may still be a draft without a number — give it one, the way only a harness may.
$m38Pick = $db->fetchAssociative('SELECT o.id AS id, o.invoice_id AS invoice_id FROM sales_order o WHERE o.invoice_id IS NOT NULL ORDER BY o.id LIMIT 1');
if ($m38Pick) { $db->executeStatement('UPDATE invoice SET number = COALESCE(number, 2699999) WHERE id = ?', [(int) $m38Pick['invoice_id']]); }
$m38Inv = $db->fetchAssociative('SELECT o.id, i.number FROM sales_order o JOIN invoice i ON i.id = o.invoice_id WHERE i.number IS NOT NULL ORDER BY o.id LIMIT 1');
$m38Repo = $em->getRepository(SalesOrder::class);
$m38Hit  = $m38Inv ? $m38Repo->search(new \Z77\Module\Order\Repositories\OrderSearch(invoiceNumber: (int) $m38Inv['number']), 0, 10) : [];
$m38Sort = $m38Repo->search(new \Z77\Module\Order\Repositories\OrderSearch(sort: 'invoice', descending: true), 0, 500);
$m38Num  = $db->fetchAllKeyValue('SELECT o.id, i.number FROM sales_order o LEFT JOIN invoice i ON i.id = o.invoice_id');   // from SQL: the identity map may hold the invoice as it was
$m38Has  = array_map(static fn($o) => ($m38Num[$o->getId()] ?? null) !== null, $m38Sort);
check('M38 the order list searches the invoice number (one match, its order) and sorts by it (orders with an invoice first, either direction); countSearch agrees',
    $m38Inv !== false && count($m38Hit) >= 1 && (int) $m38Hit[0]->getId() === (int) $m38Inv['id']
    && $m38Repo->countSearch(new \Z77\Module\Order\Repositories\OrderSearch(invoiceNumber: (int) $m38Inv['number'])) === count($m38Hit)
    && $m38Has === array_values(array_merge(array_filter($m38Has), array_filter($m38Has, static fn($h) => !$h))), json_encode($m38Inv));
// The data upgrade of the seed-once status file (owner 2026-10-24): a file of before (`booked` = the default of
// `closed`, no `invoiced`, the owner's label) gains «Fakturiert» as the default, `booked` becomes the posting status.
$m39File = $base . '/data/framework/order/order_statuses.json';
$m39Keep = (string) file_get_contents($m39File);
$m39Old  = array_values(array_filter(json_decode($m39Keep, true), static fn(array $r) => $r['code'] !== 'invoiced'));
foreach ($m39Old as &$m39Row) {
    unset($m39Row['set_on_posting']);
    if ($m39Row['code'] === 'booked') { $m39Row['phase_default'] = true; $m39Row['label'] = 'Verbucht'; }
}
unset($m39Row);
file_put_contents($m39File, json_encode($m39Old, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$m39Em    = new \Z77\Persistence\Resolver\UnifiedEntityManager(new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']));
$m39First = \Z77\Module\Order\Services\OrderStatusUpgrade::apply($m39Em);
$m39Again = \Z77\Module\Order\Services\OrderStatusUpgrade::apply(new \Z77\Persistence\Resolver\UnifiedEntityManager(new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine'])));
$m39Raw   = (string) file_get_contents($m39File);
$m39Rows  = array_column(json_decode($m39Raw, true) ?? [], null, 'code');
$m39Rules = new OrderStatuses(array_map(static fn(array $r) => new OrderStatus($r), array_values($m39Rows)));
check('M39 the status-file upgrade (OrderStatusUpgrade): an old file gains `invoiced` «Fakturiert» (closed, the default of «closed», sorted before), `booked` keeps its label and becomes the posting status; UTF-8 without BOM; a second run writes nothing',
    $m39First === true && $m39Again === false && !str_starts_with($m39Raw, "\xEF\xBB\xBF")
    && ($m39Rows['invoiced']['label'] ?? null) === 'Fakturiert' && $m39Rules->defaultOf(OrderPhase::Closed)?->getCode() === 'invoiced'
    && $m39Rules->postingTarget()?->getCode() === 'booked' && $m39Rows['booked']['label'] === 'Verbucht' && count($m39Rows) === 8
    && (int) $m39Rows['invoiced']['position'] < (int) $m39Rows['booked']['position']);
file_put_contents($m39File, $m39Keep);

// ── M40–M48: the order's documents by e-mail (owner 2026-11-13, «the way invoices are sent») ──
// module-mailing joins the installation here (the sections above run without it — optional for order).
echo "M. … the order's documents by e-mail through the outbox (owner 2026-11-13)\n";
$packages['Mailing'] = $root . '/packages/module-mailing';
$namespaces = "'Z77\\\\Shared\\\\' => ['sourcePaths' => ['{$root}/packages/kernel/shared']],\n";
foreach ($packages as $name => $path) {
    $namespaces .= "'Z77\\\\Module\\\\{$name}\\\\' => ['sourcePaths' => ['{$path}']],\n";
}
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n{$namespaces}]];");
$write('config/vendor/moduleManager.inc.php', "<?php return ['modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'order', 'modules' => ['vat' => [], 'contact' => [], 'mandator' => [], 'debtor' => [], 'article' => [], 'order' => [], 'mailing' => []]];");
$rm($base . '/var/cache');
\Z77\Core\DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('Translator', fn() => new \Z77\Core\Services\Translator(), true)
    ->set('DataSourceResolver', fn() => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
    ->set('UnifiedEntityManager', fn($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
    // The outbox renders the body at queue time.
    ->set('EmailService', fn() => new \Z77\Shared\Mail\EmailService(), true);
\Z77\Core\DI::getCacheManager()->setCacheDir($base . '/var/cache');
$em = \Z77\Core\DI::getUnifiedEntityManager();
[$code, $out] = $run(['command' => 'migrate']);
$mlTables = $db->fetchFirstColumn('SHOW TABLES');
$mlSvc    = new \Z77\Module\Order\Services\OrderService($em, 'harness', $spy);
$mlMails  = new \Z77\Module\Order\Mail\OrderMails($em, $mlSvc);
$mlCompany = (string) $db->fetchOne('SELECT name FROM mandator ORDER BY id LIMIT 1');
$mlSender  = new \Z77\Shared\Mail\SenderIdentity('Sabine Sachbearbeiter', 'sabine@example.ch');
$OM = \Z77\Module\Order\Mail\OrderMails::class;
$mlQuote = $mlSvc->create(new $D($contactId, '2026-11-13', 'Mailtest', priceMode: 'gross', lines: [$L::article($grossId, '2')], billingAddress: $m37Bill));
$mlQuote = $em->getRepository(SalesOrder::class)->withLines((int) $mlQuote->getId());
check('M40 module-mailing joins (migrate 0, mail_outbox); WHICH documents an order mails (`OrderMails::documentsOf()`, a mail never moves the order): a quote its «Offerte», confirmed the «Auftragsbestätigung», delivered and closed also the «Lieferschein»; cancelled, a deleted order, an unknown phase nothing' . ($code !== 0 ? ' — ' . trim($out) : ''),
    $code === 0 && in_array('mail_outbox', $mlTables, true) && $mlMails->mailer()->available()
    && $OM::documentsOf($mlQuote, OrderPhase::New) === ['quote'] && $OM::documentsOf($mlQuote, OrderPhase::Confirmed) === ['order-confirmation']
    && $OM::documentsOf($mlQuote, OrderPhase::Delivered) === ['order-confirmation', 'delivery-note'] && $OM::documentsOf($mlQuote, OrderPhase::Closed) === ['order-confirmation', 'delivery-note']
    && $OM::documentsOf($mlQuote, OrderPhase::Cancelled) === [] && $OM::documentsOf($mlQuote, null) === []);

$mlComposed = $mlMails->compose($mlQuote, 'quote', $mlSender);
$mlNr       = $mlQuote->documentNumber();
check('M41 the quote\'s mail from `EmailService::documentMail()` (the E-Mail-Standard, owner 2026-11-13): to the BILLING e-mail of the order (rechnung@muster.ch), kind `quote`, subject «Offerte <nr> — <mandator>», the fact line «Offerte <nr> · CHF …», the text opens with {briefanrede} — the billing address names no person: «Guten Tag» — and carries no signature, language de',
    $mlComposed['to'] === 'rechnung@muster.ch' && $mlComposed['kind'] === 'quote' && $mlComposed['language'] === 'de'
    && $mlComposed['subject'] === 'Offerte ' . $mlNr . ' · ' . $mlCompany
    && preg_match('/^Offerte ' . preg_quote($mlNr, '/') . ' · CHF \S+$/u', $mlComposed['facts']) === 1
    && $mlComposed['body'] === "Guten Tag\n\nDie Offerte " . $mlNr . ' liegt als PDF bei.',
    json_encode($mlComposed, JSON_UNESCAPED_UNICODE));

// The Briefanrede of the billing snapshot (owner 2026-11-13) and the fact line's «Termin» segment:
// a person greets «Guten Tag Frau Dr. Muster», a Briefanrede wins; no date of service → no «Termin».
$mlPerson = new \Z77\Module\Debtor\Entities\AddressSnapshot('Frau', 'Dr.', 'Eva', 'Muster', '', 'Weg', '1', '6000', 'Luzern', 'CH', 'eva@muster.ch', '');
$mlLulu   = new \Z77\Module\Debtor\Entities\AddressSnapshot('', '', 'Lulu', 'Muster', '', 'Weg', '1', '6000', 'Luzern', 'CH', 'lulu@muster.ch', '', 'Liebe Lulu');
$mlEva    = $mlSvc->create(new $D($contactId, '2026-11-13', 'Mail Eva', priceMode: 'gross', lines: [$L::article($grossId, '1')], billingAddress: $mlPerson));
$mlLu     = $mlSvc->create(new $D($contactId, '2026-11-13', 'Mail Lulu', priceMode: 'gross', lines: [$L::article($grossId, '1')], billingAddress: $mlLulu));
$mlEvaMail = $mlMails->compose($em->getRepository(SalesOrder::class)->withLines((int) $mlEva->getId()), 'order-confirmation', $mlSender);
$mlLuMail  = $mlMails->compose($em->getRepository(SalesOrder::class)->withLines((int) $mlLu->getId()), 'quote', $mlSender);
$mlLuRow   = $db->fetchAssociative('SELECT bill_letter_salutation, ship_letter_salutation FROM sales_order WHERE id = ?', [$mlLu->getId()]);
check('M41b {briefanrede} from the billing snapshot (stored in `bill_letter_salutation`, Version20261113150000): empty → «Guten Tag Frau Dr. Muster»; «Liebe Lulu» wins; the order confirmation\'s «· Termin {termin}» is left out without a date of service',
    str_starts_with($mlEvaMail['body'], "Guten Tag Frau Dr. Muster\n\n") && str_starts_with($mlLuMail['body'], "Liebe Lulu\n\n")
    && ($mlLuRow['bill_letter_salutation'] ?? null) === 'Liebe Lulu' && ($mlLuRow['ship_letter_salutation'] ?? null) === ''
    && !str_contains($mlEvaMail['facts'], 'Termin') && str_starts_with($mlEvaMail['facts'], 'Auftragsbestätigung ' . $mlEva->documentNumber() . ' · CHF '),
    json_encode([$mlEvaMail['body'], $mlEvaMail['facts'], $mlLuMail['body'], $mlLuRow], JSON_UNESCAPED_UNICODE));

$mlBatch = $mlMails->queue($mlQuote, 'quote', 'harness', $mlSender, 42);
$mlRows  = $db->fetchAllAssociative('SELECT * FROM mail_outbox WHERE source = ? ORDER BY id', ['quote:' . $mlQuote->getId()]);
$mlQuoteVersion = (int) $db->fetchOne('SELECT version FROM sales_order WHERE id = ?', [$mlQuote->getId()]);
check('M42 queued: ONE outbox row in its own batch — source quote:<id>, the attachment ONLY as the reference order-pdf:<id>@quote~v<version> (no bytes, no path; the version since ORDER-MAIL-002), the identity as sender (user 42), the body `emails/documentMail` with the text; the job is queued',
    count($mlRows) === 1 && $mlRows[0]['batch_id'] === $mlBatch && strlen($mlBatch) === 32
    && json_decode($mlRows[0]['attachments'], true) === ['order-pdf:' . $mlQuote->getId() . '@quote~v' . $mlQuoteVersion] && $mlRows[0]['recipient_email'] === 'rechnung@muster.ch'
    && $mlRows[0]['subject'] === 'Offerte ' . $mlNr . ' · ' . $mlCompany && $mlRows[0]['template'] === 'Z77\\Shared:emails/documentMail'
    && $mlRows[0]['sender_name'] === 'Sabine Sachbearbeiter' && (int) $mlRows[0]['sender_user_id'] === 42 && $mlRows[0]['state'] === 'queued'
    && str_contains($mlRows[0]['html_body'], 'Die Offerte ' . $mlNr . ' liegt als PDF bei.') && !str_contains($mlRows[0]['attachments'], '.pdf')
    && str_contains($mlRows[0]['html_body'], 'font-weight:bold;">Offerte ' . $mlNr . ' · CHF ')
    && str_contains($mlRows[0]['html_body'], 'Diese Nachricht wurde maschinell erstellt. Fragen beantwortet gerne:<br><strong style="color:#222222;">Sabine Sachbearbeiter</strong><br>sabine@example.ch</p>')
    && (new \Z77\Shared\Jobs\JobQueue($em))->hasOpenEntry('mail-outbox'),
    json_encode(array_map(fn($r) => [$r['source'], $r['attachments'], $r['subject']], $mlRows), JSON_UNESCAPED_UNICODE));

// ORDER-MAIL-002 (ADR-053 decision 7 addendum 2026-12-12): the order changes after queueing (another billing
// e-mail) and the queued reference no longer resolves. The version is read BEFORE the update: `$mlChg` is the
// managed entity that update() writes, so its getVersion() moves along.
$mlChg     = $mlSvc->create(new $D($contactId, '2026-11-13', 'Mailwechsel', priceMode: 'gross', lines: [$L::article($grossId, '1')], billingAddress: $m37Bill));
$mlChg     = $em->getRepository(SalesOrder::class)->withLines((int) $mlChg->getId());
$mlMails->queue($mlChg, 'quote', 'harness', $mlSender, 42);
$mlChgV1   = $mlChg->getVersion();
$mlChgRef  = (string) (json_decode((string) $db->fetchOne('SELECT attachments FROM mail_outbox WHERE source = ? ORDER BY id DESC LIMIT 1', ['quote:' . $mlChg->getId()]), true)[0] ?? '');
$mlChgProv = \Z77\Module\Mailing\Attachments\AttachmentProviders::fromModules(\Z77\Core\DI::getModuleManager());
$mlChgFresh = $mlChgProv->resolve($mlChgRef);
$mlNewBill = new \Z77\Module\Debtor\Entities\AddressSnapshot('', '', '', 'Muster AG', 'Buchhaltung', 'Postfach', '9', '6000', 'Luzern', 'CH', 'andere@muster.ch', '041 000 00 01');
$mlChg2    = $mlSvc->update((int) $mlChg->getId(), $mlChgV1, new $D($contactId, '2026-11-13', 'Mailwechsel', priceMode: 'gross',
    lines: [$L::article($grossId, '1', id: (int) $mlChg->getLines()[0]->getId())], billingAddress: $mlNewBill));
$mlChgErr  = null;
try { $mlChgProv->resolve($mlChgRef); } catch (\RuntimeException $e) { $mlChgErr = $e->getMessage(); }
check('M42b ORDER-MAIL-002: the queued reference carries the version (`~v<n>`) and resolves while the order is unchanged; after the billing e-mail changed (the version moved) resolve() REFUSES «Order changed after queuing — send again» (in the outbox: last_error, retries, then failed)',
    preg_match('/^order-pdf:' . $mlChg->getId() . '@quote~v(\d+)$/', $mlChgRef, $mlChgM) === 1 && (int) $mlChgM[1] === $mlChgV1
    && str_starts_with($mlChgFresh->bytes, '%PDF-') && $mlChg2->getVersion() !== (int) $mlChgM[1]
    && $mlChgErr !== null && str_contains($mlChgErr, 'Order changed after queuing — send again'),
    json_encode([$mlChgRef, $mlChg2->getVersion(), $mlChgErr], JSON_UNESCAPED_UNICODE));

// The provider builds the PDF at SEND time from the order as it then stands; the KIND names it (not the phase).
// (A reference WITHOUT a version — queued before ORDER-MAIL-002 — resolves as before, live; the three below are such.)
$mlProviders = \Z77\Module\Mailing\Attachments\AttachmentProviders::fromModules(\Z77\Core\DI::getModuleManager());
$mlConfirmed = $mlSvc->printConfirmation((int) $mlQuote->getId(), $mlQuote->getVersion());   // the quote moves on after queueing
$mlQuotePdf  = $mlProviders->resolve('order-pdf:' . $mlQuote->getId() . '@quote');
$mlConfPdf   = $mlProviders->resolve('order-pdf:' . $mlQuote->getId() . '@order-confirmation');
$mlNotePdf   = $mlProviders->resolve('order-pdf:' . $mlQuote->getId() . '@delivery-note');
check('M43 the provider `order-pdf` (registered by module-order): accepts an existing order with one of the three kinds (junk, an unknown order, another kind refused at queue time); resolves at SEND time — the quote mailed before the order was confirmed still attaches «offerte-<nr>.pdf», the confirmation «auftragsbestaetigung-<nr>.pdf», the delivery note «lieferschein-<nr>.pdf», each a PDF',
    $mlConfirmed->getStatusCode() === 'scheduled' && $mlProviders->has('order-pdf')
    && $mlProviders->refusal('order-pdf:' . $mlQuote->getId() . '@quote') === null && $mlProviders->refusal('order-pdf:' . $mlQuote->getId() . '@invoice') !== null
    && $mlProviders->refusal('order-pdf:999999@quote') !== null && $mlProviders->refusal('order-pdf:abc') !== null
    && $mlQuotePdf->filename === 'offerte-' . $mlNr . '.pdf' && $mlConfPdf->filename === 'auftragsbestaetigung-' . $mlNr . '.pdf' && $mlNotePdf->filename === 'lieferschein-' . $mlNr . '.pdf'
    && str_starts_with($mlQuotePdf->bytes, '%PDF-') && str_starts_with($mlConfPdf->bytes, '%PDF-') && str_starts_with($mlNotePdf->bytes, '%PDF-') && $mlQuotePdf->mimeType === 'application/pdf');

// No address → said plainly, refused; no billing snapshot → the customer's invoice address (its e-mail).
$mlNoMail = $mlSvc->create(new $D($contactId, '2026-11-13', 'Ohne Mail', priceMode: 'gross', lines: [$L::article($grossId, '1')],
    billingAddress: new \Z77\Module\Debtor\Entities\AddressSnapshot('', '', '', 'Muster AG', '', 'Weg', '1', '6000', 'Luzern', 'CH', '', '')));
$mlFallback = $mlSvc->create(new $D($contactId, '2026-11-13', 'Fallback', priceMode: 'gross', lines: [$L::article($grossId, '1')]));
$mlRowsBefore = (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox');
$mlNoMailQueue = null;
try { $mlMails->queue($mlNoMail, 'quote', 'harness', $mlSender); } catch (\LogicException $e) { $mlNoMailQueue = $e->getMessage(); }
check('M44 an order whose billing address has NO e-mail: skipReason «keine E-Mail-Adresse», queueing refused (LogicException), nothing written; an order without a billing snapshot mails to the customer\'s invoice address (debitor@muster.ch)',
    $mlMails->skipReason($mlNoMail) === 'keine E-Mail-Adresse' && $mlNoMailQueue !== null && str_contains($mlNoMailQueue, 'keine E-Mail-Adresse')
    && (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox') === $mlRowsBefore
    && $mlMails->skipReason($mlFallback) === null && $mlMails->compose($mlFallback, 'quote')['to'] === 'debitor@muster.ch');

// The window's confirmation and its POST (a host double over the trait, the shared debtor template).
require_once $root . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
$mlRenderer = new class($root . '/packages') {
    public function __construct(private string $pkg) {}
    public function partial(string $path, array $context = [], ?string $ns = null): string
    {
        $dir = match ($ns) {
            'Z77\\Shared'        => $this->pkg . '/kernel/shared/res/view/templates/',
            'Z77\\Module\\Debtor' => $this->pkg . '/module-debtor/res/view/templates/',
            default              => $this->pkg . '/module-order/res/view/templates/',
        };
        return (function (string $z77TplPath, array $z77TplContext) { extract($z77TplContext, EXTR_SKIP); ob_start(); require $z77TplPath; return ob_get_clean(); })->call($this, $dir . $path . '.tpl.php', $context);
    }
};
$mlUseRequest = function (array $get, ?array $post = null, bool $fetch = true): void {
    $_GET = $get; $_POST = $post ?? [];
    $GLOBALS['z77MlPost'] = $post !== null; $GLOBALS['z77MlFetch'] = $fetch;
    \Z77\Core\DI::getInstance()->set('Request', fn() => new class {
        public function getGetParameter(string $p): mixed { return $_GET[$p] ?? null; }
        public function isPost(): bool { return $GLOBALS['z77MlPost']; }
        public function getPostParameters(): array { return $_POST; }
        public function getJsonBody(): array { return $GLOBALS['z77MlJson'] ?? []; }
        public function getMode(): \Z77\Core\Http\RequestMode { return $GLOBALS['z77MlFetch'] ? \Z77\Core\Http\RequestMode::Fetch : \Z77\Core\Http\RequestMode::Page; }
    }, true);
};
$mlHost = function () use ($mlSvc) {
    return new class($mlSvc) {
        use \Z77\Module\Order\Ui\OrderControllerTrait { confirmMailAction as public; mailAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public ?string $redirectedTo = null;
        public ?string $fetchErrorText = null;
        public ?\Z77\Shared\Entities\BackendUser $mailUser;
        public function __construct(private \Z77\Module\Order\Services\OrderService $svc)
        {
            $this->mailUser = new \Z77\Shared\Entities\BackendUser(['username' => 'sachbearbeiter', 'sender_identities' => [
                ['name' => 'Sabine Sachbearbeiter', 'email' => 'sabine@example.ch'],
                ['name' => 'Verkauf', 'email' => 'verkauf@example.ch'],
            ]]);
            (new \ReflectionProperty(\Z77\Shared\Entities\BackendUser::class, 'id'))->setValue($this->mailUser, 42);
            $this->help = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class {
                public array $sections = [];
                public function removeSection(string $s): void { unset($this->sections[$s]); }
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = [$path . '/' . $name, $ns]; }
            };
            $this->messageService = new class {
                public array $flashes = [];
                public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
                public function pushFlash(string $type, string $message): void { $this->flashes[] = [$type, $message, 'in-place']; }
            };
        }
        protected function em() { return \Z77\Core\DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->fetchErrorText = $text; return (new \Z77\Core\Http\Response\FetchResponse())->setStatus('error'); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        protected function bytes(string $content, string $filename, string $mimeType, bool $inline = true): \Z77\Core\Http\Response\BytesResponse { return new \Z77\Core\Http\Response\BytesResponse($content, $filename, $mimeType, $inline); }
        private function orderService(): \Z77\Module\Order\Services\OrderService { return $this->svc; }
        private function orderMailSenders(): \Z77\Shared\Mail\SenderIdentities { return new \Z77\Shared\Mail\SenderIdentities($this->mailUser); }
        private function orderMailActor(): string { return 'sachbearbeiter'; }
    };
};
$mlRender = fn($host) => implode('', array_map(fn($p) => $mlRenderer->partial($p[0], $host->context, $p[1]), $host->layoutManager->sections['main'] ?? []));
$mlCommands = fn(\Z77\Core\Http\Response\FetchResponse $r): array => (new \ReflectionProperty($r, 'commands'))->getValue($r);

$mlId = (int) $mlConfirmed->getId();
$mlUseRequest(['id' => (string) $mlId, 'doc' => 'order-confirmation', '_origin' => 'region:order-find-list']);
$host = $mlHost();
$host->confirmMailAction();
$mlConfirm = $mlRender($host);
check('M45 «Senden ▾» → «Auftragsbestätigung …» opens debtor\'s shared confirmation IN the order window (mask order-mail, record sales-order:<id>): the billing e-mail, the subject «Auftragsbestätigung <nr> — …», «Senden als» with both identities (the first preselected), the button «E-Mail senden», the form posting `doc` to /mail?id=',
    $host->layoutManager->sections['main'] === [['Backend/DocumentMail/confirm', 'Z77\\Module\\Debtor']]
    && str_contains($mlConfirm, 'data-window="order-mail" data-window-entity="sales-order:' . $mlId . '"') && str_contains($mlConfirm, 'action="/backend/order/order/mail?id=' . $mlId . '"')
    && str_contains($mlConfirm, 'name="doc" value="order-confirmation"') && str_contains($mlConfirm, 'rechnung@muster.ch') && str_contains($mlConfirm, '«Auftragsbestätigung ' . $mlNr . ' · ' . e($mlCompany) . '»')
    && str_contains($mlConfirm, '<select id="sender-identity" name="sender">') && str_contains($mlConfirm, 'E-Mail senden') && !str_contains($mlConfirm, 'Erneut senden'),
    strip_tags($mlConfirm));

$mlUseRequest(['id' => (string) $mlId], ['doc' => 'order-confirmation', 'sender' => '1', '_origin' => 'region:order-find-list']);
$host = $mlHost();
$mlAnswer = $host->mailAction();
$mlConfRows = $db->fetchAllAssociative('SELECT * FROM mail_outbox WHERE source = ? ORDER BY id', ['order-confirmation:' . $mlId]);
$mlCmds = $mlAnswer instanceof \Z77\Core\Http\Response\FetchResponse ? $mlCommands($mlAnswer) : [];
check('M46 the POST queues ONE mail as the CHOSEN identity (index 1 «Verkauf») — source order-confirmation:<id>, attachment order-pdf:<id>@order-confirmation~v<version> —, answers the order back into the window (open-window, replace) with «Auftragsbestätigung <nr>: E-Mail im Postausgang — Versand 10 pro Minute.»',
    count($mlConfRows) === 1 && $mlConfRows[0]['sender_name'] === 'Verkauf'
    && json_decode($mlConfRows[0]['attachments'], true) === ['order-pdf:' . $mlId . '@order-confirmation~v' . (int) $db->fetchOne('SELECT version FROM sales_order WHERE id = ?', [$mlId])]
    && $mlConfRows[0]['created_by'] === 'sachbearbeiter'
    && ($mlCmds[0]['action'] ?? '') === 'open-window' && ($mlCmds[0]['url'] ?? '') === '/backend/order/order/edit?id=' . $mlId
    && ($host->messageService->flashes[0] ?? []) === ['success', 'Auftragsbestätigung ' . $mlNr . ': E-Mail im Postausgang, Versand 10 pro Minute.', 'in-place'],
    json_encode([$mlCmds, $host->messageService->flashes, count($mlConfRows)], JSON_UNESCAPED_UNICODE));

// Resend: the confirmation says what went out, the button reads «Erneut senden», the POST queues a second mail.
$mlUseRequest(['id' => (string) $mlId, 'doc' => 'order-confirmation']);
$host = $mlHost();
$host->confirmMailAction();
$mlAgain = $mlRender($host);
$mlUseRequest(['id' => (string) $mlId], ['doc' => 'order-confirmation', 'sender' => '0']);
$host = $mlHost();
$host->mailAction();
check('M47 resend allowed: the confirmation shows «Bereits: E-Mail an rechnung@muster.ch im Postausgang seit … · als Verkauf» and «Erneut senden»; the POST queues a SECOND mail for the same document, the flash says «(erneut)»',
    str_contains($mlAgain, 'Bereits: E-Mail an rechnung@muster.ch im Postausgang seit') && str_contains($mlAgain, '· als Verkauf') && str_contains($mlAgain, 'Erneut senden')
    && (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox WHERE source = ?', ['order-confirmation:' . $mlId]) === 2
    && str_contains($host->messageService->flashes[0][1] ?? '', 'E-Mail im Postausgang (erneut)'),
    strip_tags($mlAgain));

// Refusals (Rule 7 — the server judges again): a document the order does not have today (the delivery
// note of a confirmed order: its print moves the order), no address, no identity / a foreign index.
$mlBefore = (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox');
$mlUseRequest(['id' => (string) $mlId], ['doc' => 'delivery-note', 'sender' => '0']);
$host = $mlHost();
$host->mailAction();
$mlNotOffered = $host->fetchErrorText;
$mlUseRequest(['id' => (string) $mlNoMail->getId(), 'doc' => 'quote']);
$host = $mlHost();
$host->confirmMailAction();
$mlNoMailPage = $mlRender($host);
$mlUseRequest(['id' => (string) $mlNoMail->getId()], ['doc' => 'quote', 'sender' => '0']);
$host = $mlHost();
$host->mailAction();
$mlNoMailPost = $host->fetchErrorText;
$mlUseRequest(['id' => (string) $mlId], ['doc' => 'order-confirmation', 'sender' => '5']);
$host = $mlHost();
$host->mailAction();
$mlForeign = $host->fetchErrorText;
$mlUseRequest(['id' => (string) $mlId], ['doc' => 'order-confirmation', 'sender' => '0']);
$host = $mlHost();
$host->mailUser = new \Z77\Shared\Entities\BackendUser(['username' => 'neu']);
$host->mailAction();
$mlNone = $host->fetchErrorText;
check('M48 refused, nothing queued: the delivery note of a confirmed order («… gibt es so nicht per E-Mail …»); an order without e-mail — the confirmation says «keine E-Mail-Adresse» without a send button, the POST refuses; a foreign identity index; a user without identity («Erfasse zuerst …»)',
    (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox') === $mlBefore
    && str_contains((string) $mlNotOffered, 'Lieferschein ' . $mlNr . ' gibt es so nicht per E-Mail')
    && str_contains($mlNoMailPage, 'keine E-Mail-Adresse. Keine E-Mail möglich') && !str_contains($mlNoMailPage, 'type="submit"') && !str_contains($mlNoMailPage, 'name="sender"')
    && str_contains((string) $mlNoMailPost, 'keine E-Mail-Adresse. Keine E-Mail eingereiht')
    && str_contains((string) $mlForeign, 'gehört nicht zu deinem User') && str_contains((string) $mlNone, 'Erfasse zuerst eine E-Mail an deinem User.'),
    json_encode([$mlNotOffered, $mlNoMailPost, $mlForeign, $mlNone], JSON_UNESCAPED_UNICODE));

// The window's «Senden ▾»: the documents of the phase, each a window link to the confirmation.
$mlEdit = (string) file_get_contents($root . '/packages/module-order/res/view/templates/Backend/OrderController/edit.tpl.php');
$mlTrait = (string) file_get_contents($root . '/packages/module-order/src/Ui/OrderControllerTrait.php');
check('M49 the order window offers «Senden ▾» (the «Drucken ▾» anatomy) only for `mailDocuments` = `OrderMails::documentsOf()` of the phase and only with module-mailing; each item a `data-window-link` to confirm-mail?id=&doc=',
    str_contains($mlEdit, '<summary class="be-btn be-btn--ghost"\' . $sendWaits . \'>Senden <span class="be-caret" aria-hidden="true"></span></summary>') && str_contains($mlEdit, "'/confirm-mail?id=' . \$id . '&doc=' . \$kind) . '\" data-window-link")
    && str_contains($mlTrait, "'mailDocuments'   => \$order !== null && \$this->orderMails()->mailer()->available() ? OrderMails::documentsOf(\$order, \$status?->getPhase()) : [],"));

// ── M50–M58: adopting CLOSED legacy orders (ADR-043 addendum 2026-12-04, owner 2026-12-04) ──
// `OrderService::adoptClosed()`: the legacy number kept (the range raised), a closed status, an optional
// POSTED invoice linked, the legacy lines as billed, never a stock call (`stock_exempt`), idempotent.
echo "M50–M58 adoptClosed() — closed legacy orders\n";
$adLast   = (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'");
$adNr     = $adLast + 1000;
$adOrders = $count('sales_order');
$adSpy    = count($spy->calls);
$adInvoice = static function (string $state, int $contact) use ($db): int {
    $db->executeStatement("INSERT INTO invoice (kind, state, contact_id, language, invoice_date, service_from, currency, price_mode, payment_terms_code, due_date, discount_tiers, net_total, tax_total, rounding, gross_total, created_by, created_at, version, addr_salutation, addr_title, addr_first_name, addr_name, addr_address_row, addr_street, addr_house_no, addr_zip, addr_city, addr_country, pay_target_code, pay_account, pay_reference_type, pay_reference, pay_message, pay_creditor_name, pay_creditor_street, pay_creditor_house_no, pay_creditor_zip, pay_creditor_city, pay_creditor_country)
        SELECT 'invoice', ?, ?, 'de', '2026-06-30', '2026-06-30', 'CHF', 'net', 'net-30', '2026-07-30', '[]', 0, 0, 0, 0, 'harness', NOW(), 1, '', '', '', 'Muster AG', '', '', '', '8000', 'Zürich', 'CH', '', '', '', '', '', '', '', '', '', '', ''", [$state, $contact]);

    return (int) $db->lastInsertId();
};
$adInvoiceOf = static fn(int $id) => $em->getRepository(\Z77\Module\Debtor\Entities\Invoice::class)->find($id);
// The legacy lines as billed: a FREE priced line, a LUMP SUM, an article line with its own text, price, tax code and account.
$adLines = static fn() => [
    new $L('service', null, 'Montage (Altsystem)', '2', 'Std.', '50.00', taxCode: 'UN', revenueAccount: '3400'),
    new $L('lump-sum', null, 'Pauschale Anfahrt', '', '', '30.00', taxCode: 'UN', revenueAccount: '3400'),
    new $L('service', $variantId, 'Alt-Wein', '1', 'Fl.', '99.00', taxCode: 'UN', revenueAccount: '3999'),
];
$adDraft = new $D($contactId, '2026-06-30', 'Altauftrag', lines: $adLines());
$ad1     = $svc->adoptClosed($adDraft, $adNr, 'done');
$adL     = $ad1->getLines();
$adNext  = $svc->create(new $D($contactId, '2026-10-14', lines: [$L::article($variantId, '1')]));
$adSpyAfterNext = count($spy->calls);
check('M50 adopted: the legacy number kept, origin `import` / the number as reference, «Erledigt», `stock_exempt` stored; the range raised to it — the next create() draws number + 1',
    $ad1->getNumber() === $adNr && $ad1->getStatusCode() === 'done' && $ad1->getSourceType() === 'import' && $ad1->getSourceRef() === (string) $adNr
    && $ad1->isStockExempt() && (int) $db->fetchOne('SELECT stock_exempt FROM sales_order WHERE id = ?', [$ad1->getId()]) === 1
    && $adNext->getNumber() === $adNr + 1 && (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'") === $adNr + 1,
    json_encode([$ad1->getNumber(), $ad1->getSourceRef(), $adNext->getNumber(), $adNr]));
check('M51 the lines as billed — nothing from the article: the free line and the lump sum (no quantity) kept, the article line with the draft\'s text / price / tax code / account and the article number snapshot; the totals from the preview (D11)',
    count($adL) === 3
    && $adL[0]->getVariant() === null && $adL[0]->type() === LineType::Service && $adL[0]->getUnitPrice()?->toDecimal() === '50.00' && $adL[0]->getTaxCode() === 'UN' && $adL[0]->getRevenueAccount() === '3400'
    && $adL[1]->type() === LineType::LumpSum && $adL[1]->getQuantity() === null && $adL[1]->getUnitPrice()?->toDecimal() === '30.00'
    && $adL[2]->getVariant()?->getId() === $variantId && $adL[2]->getArticleNumber() === 'W-22' && $adL[2]->getText() === 'Alt-Wein'
    && $adL[2]->getUnitPrice()?->toDecimal() === '99.00' && $adL[2]->getRevenueAccount() === '3999'
    && $ad1->getTotalNet()?->toDecimal() === '229.00',
    json_encode([$ad1->getTotalNet()?->toDecimal(), array_map(static fn($l) => [$l->type()->value, $l->getText(), $l->getQuantity(), $l->getUnitPrice()?->toDecimal(), $l->getTaxCode(), $l->getRevenueAccount()], $adL)], JSON_UNESCAPED_UNICODE));
check('M52 NO stock call for the adoption (the spy got only the create() after it); ONE log row, trigger `import`, from = to = the status',
    $adSpyAfterNext === $adSpy + 1 && end($spy->calls)->sourceRef === (string) $adNext->getId()
    && $db->fetchFirstColumn('SELECT CONCAT(COALESCE(from_code, \'-\'), \'>\', to_code, \':\', change_trigger) FROM sales_order_status_change WHERE order_id = ? ORDER BY id', [$ad1->getId()]) === ['done>done:import']);

$adRows  = [$count('sales_order'), $count('sales_order_line'), $count('sales_order_status_change')];
$adAgain = $svc->adoptClosed($adDraft, $adNr, 'done');
check('M53 idempotent: the same import record again → the same order back, nothing written (rows, version)',
    $adAgain->getId() === $ad1->getId() && $adAgain->getVersion() === $ad1->getVersion()
    && [$count('sales_order'), $count('sales_order_line'), $count('sales_order_status_change')] === $adRows);

$adRange = (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'");
check('M54 refused, nothing written: a number held by a live order (`number-taken`), the adopted number with another reference (`number-taken`), 0 / negative / beyond INT (`number-out-of-range`); the range unchanged',
    $refusedBy(fn() => $svc->adoptClosed($adDraft, $o1->getNumber(), 'done')) === 'number-taken'
    && $refusedBy(fn() => $svc->adoptClosed(new $D($contactId, '2026-06-30', lines: $adLines(), sourceRef: 'wdv:anders'), $adNr, 'done')) === 'number-taken'
    && $refusedBy(fn() => $svc->adoptClosed($adDraft, 0, 'done')) === 'number-out-of-range'
    && $refusedBy(fn() => $svc->adoptClosed($adDraft, -5, 'done')) === 'number-out-of-range'
    && $refusedBy(fn() => $svc->adoptClosed($adDraft, \Z77\Module\Order\Services\OrderService::MAX_NUMBER + 1, 'done')) === 'number-out-of-range'
    && [$count('sales_order'), $count('sales_order_line'), $count('sales_order_status_change')] === $adRows
    && (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'") === $adRange);
check('M55 only an ACTIVE status of phase `closed`: «Terminauftrag» and «Offerte» `not-closed-status`, an unknown code `status-unknown`; nothing written',
    $refusedBy(fn() => $svc->adoptClosed($adDraft, $adNr + 10, 'scheduled')) === 'not-closed-status'
    && $refusedBy(fn() => $svc->adoptClosed($adDraft, $adNr + 10, 'opened')) === 'not-closed-status'
    && $refusedBy(fn() => $svc->adoptClosed($adDraft, $adNr + 10, 'gibts-nicht')) === 'status-unknown'
    && [$count('sales_order'), $count('sales_order_line'), $count('sales_order_status_change')] === $adRows
    && (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'") === $adRange);

// The invoice: posted and the customer's → linked; «Gebucht» and «Fakturiert» (print-only on the live path) both accepted.
$adPosted  = $adInvoice('final', $contactId);
$adPosted2 = $adInvoice('final', $contactId);
$adIssued  = $adInvoice('issued', $contactId);
$db->insert('contact', ['kind' => 'organisation', 'company' => 'Fremd AG', 'first_name' => '', 'last_name' => '', 'language' => 'de', 'email' => '', 'phone' => '', 'active' => 1]);
$adForeign = $adInvoice('final', (int) $db->lastInsertId());
$ad2 = $svc->adoptClosed(new $D($contactId, '2026-06-30', 'Altauftrag gebucht', lines: $adLines(), sourceRef: 'wdv:' . ($adNr + 2)), $adNr + 2, 'booked', $adInvoiceOf($adPosted));
$ad3 = $svc->adoptClosed(new $D($contactId, '2026-06-30', 'Altauftrag fakturiert', lines: $adLines()), $adNr + 3, 'invoiced', $adInvoiceOf($adPosted2));
$adRows = [$count('sales_order'), $count('sales_order_line'), $count('sales_order_status_change')];
check('M56 a POSTED invoice of the customer is linked («Gebucht», reference from the draft; «Fakturiert» too); an issued one `invoice-not-posted`, another customer\'s `invoice-other-customer` — nothing written; the linked order is not editable (posted invoice) and moves by hand nowhere (`invoiced`)',
    $ad2->getInvoice()?->getId() === $adPosted && $ad2->getStatusCode() === 'booked' && $ad2->getSourceRef() === 'wdv:' . ($adNr + 2)
    && (int) $db->fetchOne('SELECT invoice_id FROM sales_order WHERE id = ?', [$ad3->getId()]) === $adPosted2 && $ad3->getStatusCode() === 'invoiced'
    && $refusedBy(fn() => $svc->adoptClosed($adDraft, $adNr + 20, 'booked', $adInvoiceOf($adIssued))) === 'invoice-not-posted'
    && $refusedBy(fn() => $svc->adoptClosed($adDraft, $adNr + 21, 'booked', $adInvoiceOf($adForeign))) === 'invoice-other-customer'
    && [$count('sales_order'), $count('sales_order_line'), $count('sales_order_status_change')] === $adRows
    && $refusedBy(fn() => $svc->update((int) $ad2->getId(), $ad2->getVersion(), new $D($contactId, '2026-06-30'))) === 'not-editable'
    && $refusedBy(fn() => $svc->changeStatus((int) $ad2->getId(), $ad2->getVersion(), 'scheduled')) === 'invoiced');

// The import mode is the import's only: the live path still refuses free priced lines, lump sums and own tax codes.
$adLive = static function (array $lines) use ($svc, $D, $contactId): array|string {
    try { $svc->create(new $D($contactId, '2026-10-14', lines: $lines)); } catch (\Z77\Module\Order\Services\InvalidOrderException $e) { return $e->errors; } catch (\Throwable $e) { return get_class($e); }
    return 'created';
};
$adFree   = $adLive([new $L('service', null, 'frei', '1', '', '10.00')]);
$adLump   = $adLive([new $L('lump-sum', null, 'Pauschale', '', '', '10.00')]);
$adOwnTax = $adLive([new $L('service', $variantId, '', '1', taxCode: 'UN', revenueAccount: '3400')]);
$adBare = null;
try { $svc->adoptClosed(new $D($contactId, '2026-06-30', lines: [new $L('service', null, 'ohne', '1'), new $L('lump-sum', null, 'P', '1', '', '5.00', taxCode: 'UN', revenueAccount: '3400')]), $adNr + 30, 'done'); } catch (\Z77\Module\Order\Services\InvalidOrderException $e) { $adBare = $e->errors; }
check('M57 free priced lines and lump sums only on this path: create() refuses them (`lines.0.variant`, `lines.0.type`) and a line with its own tax code (LogicException — D3); an import line needs price, tax code and account, a lump sum no quantity',
    is_array($adFree) && isset($adFree['lines.0.variant']) && is_array($adLump) && isset($adLump['lines.0.type']) && $adOwnTax === \LogicException::class
    && is_array($adBare) && isset($adBare['lines.0.unit_price'], $adBare['lines.0.tax_code'], $adBare['lines.0.account'], $adBare['lines.1.quantity']),
    json_encode([$adFree, $adLump, $adOwnTax, $adBare], JSON_UNESCAPED_UNICODE));

// Stock never effective: the «Erledigt» order (no invoice) moved back to «Termin» by hand and edited — the ledger hears nothing.
$adSpy = count($spy->calls);
$ad1   = $svc->changeStatus((int) $ad1->getId(), $ad1->getVersion(), 'scheduled');
$ad1   = $svc->update((int) $ad1->getId(), $ad1->getVersion(), new $D($contactId, '2026-06-30', 'Altauftrag', lines: [$L::article($variantId, '4')]));
$ad1   = $svc->changeStatus((int) $ad1->getId(), $ad1->getVersion(), 'delivered');
check('M58 an exempt order sends NOTHING on a later write: back to «Termin» by hand, a line edit, on to «Geliefert» — the status moved and logged, the spy got no call; the window\'s «Verlauf» reads `import` as «Importiert»',
    $ad1->getStatusCode() === 'delivered' && count($spy->calls) === $adSpy && $ad1->isStockExempt()
    && $db->fetchFirstColumn('SELECT change_trigger FROM sales_order_status_change WHERE order_id = ? ORDER BY id', [$ad1->getId()]) === ['import', 'status', 'status']
    && str_contains((string) file_get_contents($root . '/packages/module-order/src/Ui/OrderControllerTrait.php'), "SalesOrderStatusChange::TRIGGER_IMPORT        => 'Importiert',"));

// M59: the range raised to the legacy counter at the end of an import (owner 2026-12-04).
$rnBefore = (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'");
$rnUp     = $svc->raiseOrderNumbers($rnBefore + 50);
$rnLower  = $svc->raiseOrderNumbers(1);
$rnNext   = $svc->create(new $D($contactId, '2026-10-14', lines: [$L::article($variantId, '1')]));
check('M59 raiseOrderNumbers(): raises the range to the legacy counter, never lowers (answers the counter), 0 / beyond INT `number-out-of-range`; the next create() draws counter + 1',
    $rnUp === $rnBefore + 50 && $rnLower === $rnBefore + 50
    && $refusedBy(fn() => $svc->raiseOrderNumbers(0)) === 'number-out-of-range'
    && $refusedBy(fn() => $svc->raiseOrderNumbers(\Z77\Module\Order\Services\OrderService::MAX_NUMBER + 1)) === 'number-out-of-range'
    && $rnNext->getNumber() === $rnBefore + 51,
    json_encode([$rnBefore, $rnUp, $rnLower, $rnNext->getNumber()]));

// M60: «Kd-Nr.» on the order list in the database (owner 2026-12-09) — module-debtor's column over the
// customer, contributed through module-contact's ContactColumns: searched exactly, sorted, the page's values in one query.
$db->insert('contact', ['kind' => 'organisation', 'company' => 'Kundennr AG', 'first_name' => '', 'last_name' => '', 'language' => 'de', 'email' => '', 'phone' => '', 'active' => 1]);
$knContactId = (int) $db->lastInsertId();
(new \Z77\Module\Debtor\Services\DebtorProfileService($em))->open($em->getRepository(Contact::class)->find($knContactId), 'net-30');
$db->insert('address', ['salutation' => '', 'title' => '', 'first_name' => '', 'name' => 'Kundennr AG', 'address_row' => '', 'street' => 'Weg', 'house_no' => '2', 'zip' => '6000', 'city' => 'Luzern', 'country' => 'CH', 'email' => '', 'phone' => '']);
$db->insert('contact_address', ['contact_id' => $knContactId, 'address_id' => (int) $db->lastInsertId(), 'type_code' => 'invoice', 'title' => '']);
$knOrder  = $svc->create(new $D($knContactId, '2026-10-15', lines: [$L::article($variantId, '1')]));
$knNr     = static fn(int $contact): int => (int) $db->fetchOne('SELECT customer_number FROM debtor_profile WHERE contact_id = ?', [$contact]);
$knCols   = new \Z77\Module\Contact\Columns\ContactColumns(['customer_number' => \Z77\Module\Debtor\Columns\DebtorCustomerNumberColumn::class]);
$knDef    = OrderListing::definition('CHF', OrderListing::VIEW_ALL, $knCols)->withHidden([], ['f_customer_number']);
$knRepo   = $em->getRepository(SalesOrder::class);
$knSearch = static fn(array $query): \Z77\Module\Order\Repositories\OrderSearch => OrderListing::search($knDef->read(['view' => OrderListing::VIEW_ALL] + $query), $svc->statuses()->all(), $knCols);
$knNrsOf  = static fn(array $orders): array => array_map(static fn(SalesOrder $o): int => $knNr((int) $o->getContact()->getId()), $orders);
$knHit    = $knRepo->search($knSearch(['f_customer_number' => (string) $knNr($knContactId)]), 0, 50);
$knAsc    = $knNrsOf($knRepo->search($knSearch(['sort' => 'customer_number', 'dir' => 'asc']), 0, 500));
$knDesc   = $knNrsOf($knRepo->search($knSearch(['sort' => 'customer_number', 'dir' => 'desc']), 0, 500));
// A customer without a debtor profile has no number ($knNr → 0): its orders come LAST either way (order.md).
$knSorted = static function (array $nrs, bool $up): bool {
    $valued = array_values(array_filter($nrs, static fn(int $n): bool => $n > 0));
    $s = $valued;
    $up ? sort($s) : rsort($s);
    return $s === $valued && array_slice($nrs, 0, count($valued)) === $valued;
};
check('M60 «Kd-Nr.» on the order list (module-debtor\'s column through ContactColumns): the exact customer number finds the orders of that customer alone (count agrees); sorted by it ascending and descending, the orders of a customer without one LAST either way; the page\'s values in ONE query (columnValues(): contact id → the number)',
    $knNr($knContactId) > 0 && $knNr($knContactId) !== $knNr($contactId)
    && array_map(static fn(SalesOrder $o): int => (int) $o->getId(), $knHit) === [(int) $knOrder->getId()]
    && $knRepo->countSearch($knSearch(['f_customer_number' => (string) $knNr($knContactId)])) === 1
    && count($knAsc) >= 2 && $knSorted($knAsc, true) && $knSorted($knDesc, false) && count($knAsc) === count($knDesc)
    && $em->getRepository(Contact::class)->columnValues($knCols->shown($knDef), [$knContactId, $contactId])   // == : the keys in any order
        == [$knContactId => ['customer_number' => (string) $knNr($knContactId)], $contactId => ['customer_number' => (string) $knNr($contactId)]],
    json_encode([$knNr($knContactId), $knNr($contactId), $knAsc, $knDesc]));

// M61–M62: order's answer when a contact is DELETED (module-contact's `contactUsage`, owner 2026-12-09) — an
// order of any phase blocks («Hat Aufträge»), order releases nothing. «Kundennr AG» of M60 has ONE open order.
$cuUsages  = \Z77\Module\Contact\Usage\ContactUsages::fromModules(\Z77\Core\DI::getModuleManager());
$cuOrders  = $em->getRepository(SalesOrder::class);
$cuRefusal = null;
try {
    (new \Z77\Module\Contact\Services\ContactService($em))->delete($em->getRepository(Contact::class)->find($knContactId), $cuUsages);
} catch (\Z77\Module\Contact\Services\ContactInUseException $e) {
    $cuRefusal = $e;
}
check('M61 orderConfig registers contactUsage → OrderContactUsage; SalesOrderRepository::countForContact() counts the customer\'s orders (an open one too); deleting «Kundennr AG» is REFUSED «Hat Aufträge» — the contact, its order and its debtor profile stay',
    (\Z77\Core\DI::getModuleManager()->getModuleConfig('order')?->get('contactUsage') ?? []) === [\Z77\Module\Order\Usage\OrderContactUsage::class]
    && $cuOrders->countForContact($knContactId) === 1
    && $cuUsages->blockers($em, $knContactId) === [\Z77\Module\Order\Usage\OrderContactUsage::REASON]
    && $cuRefusal !== null && $cuRefusal->reasons === ['Hat Aufträge'] && str_contains($cuRefusal->sentence(), 'Hat Aufträge')
    && (int) $db->fetchOne('SELECT COUNT(*) FROM contact WHERE id = ?', [$knContactId]) === 1
    && (int) $db->fetchOne('SELECT COUNT(*) FROM sales_order WHERE contact_id = ?', [$knContactId]) === 1
    && (int) $db->fetchOne('SELECT COUNT(*) FROM debtor_profile WHERE contact_id = ?', [$knContactId]) === 1,
    json_encode([$cuUsages->blockers($em, $knContactId), $cuRefusal?->reasons]));

// A debtor without an order or a document: deleted, the profile with it (debtor's provider), order has nothing to release.
$db->insert('contact', ['kind' => 'organisation', 'company' => 'Ohne Auftrag AG', 'first_name' => '', 'last_name' => '', 'language' => 'de', 'email' => '', 'phone' => '', 'active' => 1]);
$cuFreeId = (int) $db->lastInsertId();
(new \Z77\Module\Debtor\Services\DebtorProfileService($em))->open($em->getRepository(Contact::class)->find($cuFreeId), 'net-30');
$cuOrdersBefore = $count('sales_order');
(new \Z77\Module\Contact\Services\ContactService($em))->delete($em->getRepository(Contact::class)->find($cuFreeId), $cuUsages);
check('M62 a debtor without an order or a document: no blocker, deleted — its debtor profile with it, no order touched',
    $cuOrders->countForContact($cuFreeId) === 0
    && (int) $db->fetchOne('SELECT COUNT(*) FROM contact WHERE id = ?', [$cuFreeId]) === 0
    && (int) $db->fetchOne('SELECT COUNT(*) FROM debtor_profile WHERE contact_id = ?', [$cuFreeId]) === 0
    && $count('sales_order') === $cuOrdersBefore,
    json_encode([$cuFreeId, $cuOrdersBefore, $count('sales_order')]));

// ── M63–M71: the REAL stock ledger behind OrderService (P7b stage 1) ────────
// No ledger injected → `StockLedgers::default()` → the journal (`stock_movement`). What the order's
// writes leave in the journal, per (line, variant): the sums equal the targets of the PHASE.
// «Fakturieren» (`book()`) is not driven here (no payment set-up in this installation) — module-debtor O
// books through the real default ledger.
echo "M. … the REAL stock ledger behind OrderService (P7b stage 1 — the journal)\n";
$real  = new \Z77\Module\Order\Services\OrderService($em, 'harness');
$sHeld = static fn(int $orderId): array => array_map(
    static fn(array $r): array => [(int) $r['line_ref'], (int) $r['variant_id'], $r['r'], $r['c']],
    $db->fetchAllAssociative("SELECT line_ref, variant_id, SUM(reserved_delta) AS r, 0 - SUM(quantity_delta) AS c FROM stock_movement WHERE source_type = 'order' AND source_ref = ?
        GROUP BY line_ref, variant_id HAVING r <> 0 OR c <> 0 ORDER BY CAST(line_ref AS UNSIGNED), variant_id", [(string) $orderId]));
$sRows    = static fn(int $orderId): int => (int) $db->fetchOne("SELECT COUNT(*) FROM stock_movement WHERE source_type = 'order' AND source_ref = ?", [(string) $orderId]);
$sOnHand  = static fn(int $variant): string => number_format((float) $db->fetchOne('SELECT COALESCE(SUM(quantity_delta), 0) FROM stock_movement WHERE variant_id = ?', [$variant]), 3, '.', '');
$sLast    = static fn(int $orderId): array => $db->fetchAssociative("SELECT trigger_text, reason, actor, kind, place_code FROM stock_movement WHERE source_type = 'order' AND source_ref = ? ORDER BY id DESC LIMIT 1", [(string) $orderId]) ?: [];
$sVersion = static fn(int $orderId): int => (int) $db->fetchOne('SELECT version FROM sales_order WHERE id = ?', [$orderId]);
$sOnHandBefore = $sOnHand($variantId);

$s1 = $real->create(new $D($contactId, '2026-12-18', 'Lager', lines: [$L::article($variantId, '2'), $L::article($degId, '1'), $L::text('Hinweis')]));
[$s1a, $s1b] = [(int) $s1->getLines()[0]->getId(), (int) $s1->getLines()[1]->getId()];
check('M63 the journal exists on the order installation (article\'s migration); a new order in Eröffnet books NOTHING',
    $db->createSchemaManager()->tablesExist(['stock_movement']) && $sRows((int) $s1->getId()) === 0);
$s1 = $real->changeStatus((int) $s1->getId(), $s1->getVersion(), 'scheduled');
check('M64 → Termin: reserved per ARTICLE line — the service «Degustation» too (journalled, never shown — Q3), the text line not; the row: trigger `status:opened>scheduled`, kind `source`, place `main`, the actor',
    $sHeld((int) $s1->getId()) === [[$s1a, $variantId, '2.000', '0.000'], [$s1b, $degId, '1.000', '0.000']]
    && $sLast((int) $s1->getId()) === ['trigger_text' => 'status:opened>scheduled', 'reason' => null, 'actor' => 'harness', 'kind' => 'source', 'place_code' => 'main'],
    json_encode([$sHeld((int) $s1->getId()), $sLast((int) $s1->getId())]));
$s1 = $real->update((int) $s1->getId(), $s1->getVersion(), new $D($contactId, '2026-12-18', 'Lager', lines: [$L::article($variantId, '3', id: $s1a), $L::article($degId, '1', id: $s1b)]));
check('M65 a quantity edit in Termin: ONE movement (+1 reserved, trigger `lines`); the unchanged line books nothing',
    $sHeld((int) $s1->getId()) === [[$s1a, $variantId, '3.000', '0.000'], [$s1b, $degId, '1.000', '0.000']] && $sRows((int) $s1->getId()) === 3 && $sLast((int) $s1->getId())['trigger_text'] === 'lines');
$s1 = $real->printDeliveryNote((int) $s1->getId(), $s1->getVersion());
$sAfterNote = $sRows((int) $s1->getId());
$real->printDeliveryNote((int) $s1->getId(), $s1->getVersion());
check('M66 the delivery note → Geliefert: the reservation released AND the stock taken (one row per line); the stock on hand −3 — negative is booked (Q2); a reprint books nothing',
    $sHeld((int) $s1->getId()) === [[$s1a, $variantId, '0.000', '3.000'], [$s1b, $degId, '0.000', '1.000']] && $sAfterNote === 5 && $sRows((int) $s1->getId()) === 5
    && number_format((float) $sOnHandBefore - 3, 3, '.', '') === $sOnHand($variantId), json_encode([$sHeld((int) $s1->getId()), $sOnHandBefore, $sOnHand($variantId)]));
$s1 = $real->update((int) $s1->getId(), $s1->getVersion(), new $D($contactId, '2026-12-18', 'Lager', lines: [$L::article($variantId, '4', id: $s1a), $L::article($degId, '1', id: $s1b)]));
// The refused save rolls back; the entity object it touched is detached and still carries the rolled-back version —
// the next write takes the version from the database (as the screen's reload does).
$sV       = $s1->getVersion();
$sRefused = $refusedBy(fn() => $real->update((int) $s1->getId(), $sV, new $D($contactId, '2026-12-18', 'Lager', lines: [$L::article($variantId, '2', id: $s1a), $L::article($degId, '1', id: $s1b)])));
check('M67 Geliefert: a quantity RAISED books −1 without a question; LOWERED without a reason → `StockReasonRequiredException` (the screens ask «Grund der Rückbuchung»), NOTHING saved — the line, the version and the journal unchanged',
    $sRefused === StockReasonRequiredException::class && $sHeld((int) $s1->getId())[0] === [$s1a, $variantId, '0.000', '4.000']
    && (string) $db->fetchOne('SELECT quantity FROM sales_order_line WHERE id = ?', [$s1a]) === '4.000' && $sVersion((int) $s1->getId()) === $sV);
$s1 = $real->update((int) $s1->getId(), $sV, new $D($contactId, '2026-12-18', 'Lager', lines: [$L::article($variantId, '2', id: $s1a), $L::article($degId, '1', id: $s1b), $L::article($variantId, '-1', 'Rücknahme')]), new StockConfirmation('Zwei Flaschen zurück ins Regal'));
$s1c = (int) $s1->getLines()[2]->getId();
check('M68 … with the reason: saved — the stock back (+2) with the reason on that row; a NEW return line (−1) is an inflow (+1) without a reason',
    $sHeld((int) $s1->getId()) === [[$s1a, $variantId, '0.000', '2.000'], [$s1b, $degId, '0.000', '1.000'], [$s1c, $variantId, '0.000', '-1.000']]
    && $db->fetchAllKeyValue("SELECT line_ref, COALESCE(reason, '-') FROM stock_movement WHERE source_ref = ? ORDER BY id DESC LIMIT 2", [(string) $s1->getId()]) == [(string) $s1a => 'Zwei Flaschen zurück ins Regal', (string) $s1c => '-'],
    json_encode($sHeld((int) $s1->getId())));
$sRowsBefore = $sRows((int) $s1->getId());
$s1 = $real->changeStatus((int) $s1->getId(), $s1->getVersion(), 'done');
check('M69 Geliefert → «Erledigt» (closed by hand): the same consumption — nothing booked', $s1->getStatusCode() === 'done' && $sRows((int) $s1->getId()) === $sRowsBefore);
$sBack = $refusedBy(fn() => $real->changeStatus((int) $s1->getId(), $s1->getVersion(), 'scheduled'));
$s1x   = $db->fetchOne('SELECT status_code FROM sales_order WHERE id = ?', [$s1->getId()]);
$s1    = $real->changeStatus((int) $s1->getId(), $sVersion((int) $s1->getId()), 'scheduled', new StockConfirmation('Doch nicht geliefert'));
check('M70 BACK «Erledigt» → Termin (no invoice): refused without a reason (status unchanged); with it — the consumption back, the reservation set again (the return line reserves nothing, Q4), the reason in the log row and on the journal rows',
    $sBack === StockReasonRequiredException::class && $s1x === 'done' && $s1->getStatusCode() === 'scheduled'
    && $sHeld((int) $s1->getId()) === [[$s1a, $variantId, '2.000', '0.000'], [$s1b, $degId, '1.000', '0.000']]
    && $db->fetchOne('SELECT reason FROM sales_order_status_change WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$s1->getId()]) === 'Doch nicht geliefert'
    && $sLast((int) $s1->getId())['trigger_text'] === 'status:done>scheduled'
    && (int) $db->fetchOne("SELECT COUNT(*) FROM stock_movement WHERE source_ref = ? AND trigger_text = 'status:done>scheduled' AND reason = 'Doch nicht geliefert'", [(string) $s1->getId()]) === 2,
    json_encode([$sBack, $s1x, $s1->getStatusCode(), $sHeld((int) $s1->getId()), $db->fetchOne('SELECT reason FROM sales_order_status_change WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$s1->getId()]),
        $sLast((int) $s1->getId()), $db->fetchAllAssociative('SELECT line_ref, trigger_text, reason FROM stock_movement WHERE source_ref = ? ORDER BY id DESC LIMIT 3', [(string) $s1->getId()])], JSON_UNESCAPED_UNICODE));
$s1 = $real->printDeliveryNote((int) $s1->getId(), $s1->getVersion());
$s1 = $real->delete((int) $s1->getId(), $s1->getVersion(), 'Doppelt erfasst');
check('M71 «Löschen …» from Geliefert: every key of the order to ZERO, the deletion\'s reason on the rows that bring consumed stock back (not on the return line\'s); the stock on hand as before the order',
    $sHeld((int) $s1->getId()) === [] && $sOnHand($variantId) === $sOnHandBefore
    && $db->fetchAllKeyValue("SELECT line_ref, COALESCE(reason, '-') FROM stock_movement WHERE source_ref = ? AND trigger_text = 'delete'", [(string) $s1->getId()])
        == [(string) $s1a => 'Auftrag ' . $s1->documentNumber() . ' gelöscht: Doppelt erfasst', (string) $s1b => 'Auftrag ' . $s1->documentNumber() . ' gelöscht: Doppelt erfasst', (string) $s1c => '-'],
    json_encode([$sHeld((int) $s1->getId()), $sOnHand($variantId), $sOnHandBefore]));
// An adopted legacy order (`stock_exempt`) through the REAL ledger: nothing, on any write.
$sAdNr = (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'") + 500;
$sAd   = $real->adoptClosed(new $D($contactId, '2026-06-30', 'Altauftrag Lager', lines: [new $L('service', $variantId, 'Alt-Wein', '1', 'Fl.', '99.00', taxCode: 'UN', revenueAccount: '3999')]), $sAdNr, 'done');
$sAd   = $real->changeStatus((int) $sAd->getId(), $sAd->getVersion(), 'scheduled');
$sAd   = $real->update((int) $sAd->getId(), $sAd->getVersion(), new $D($contactId, '2026-06-30', 'Altauftrag Lager', lines: [$L::article($variantId, '4')]));
$sAd   = $real->changeStatus((int) $sAd->getId(), $sAd->getVersion(), 'delivered');
check('M72 an exempt order (`adoptClosed()`) books NOTHING in the journal — adopted, back to Termin, edited, on to Geliefert',
    $sAd->isStockExempt() && $sAd->getStatusCode() === 'delivered' && $sRows((int) $sAd->getId()) === 0 && $sOnHand($variantId) === $sOnHandBefore);

// The stocktake's warning over the database (P7b stage 5): through the registry, as the stocktake asks.
$sAsk = static function (array $variantIds): array {
    $open = \Z77\Persistence\Doctrine\OpenWork\OpenWorkChecks::fromModules(\Z77\Core\DI::getModuleManager())
        ->ask(\Z77\Module\Article\Stock\StocktakeOpenWork::SCOPE, ['countTime' => new \DateTimeImmutable(), 'variantIds' => $variantIds]);
    return array_column(array_map(static fn($f): array => [$f->facts['number'], $f], $open->warnings()), 1, 0);
};
$sBeforeAsk = array_keys($sAsk([$variantId, $degId]));
$sW1 = $real->create(new $D($contactId, '2026-12-18', 'Inventur-Hinweis', lines: [$L::article($variantId, '2'), $L::article($variantId, '3'), $L::article($degId, '1'), $L::article($degId, '-4', 'Rücknahme'), $L::text('Hinweis')]));
$sNew = array_keys($sAsk([$variantId, $degId]));
$sW1 = $real->changeStatus((int) $sW1->getId(), $sW1->getVersion(), 'scheduled');
$sW2 = $real->create(new $D($contactId, '2026-12-18', 'Nur Degustation', lines: [$L::article($degId, '1')]));
$sW2 = $real->changeStatus((int) $sW2->getId(), $sW2->getVersion(), 'scheduled');
$sHit  = $sAsk([$variantId, $degId]);
$sOne  = $sAsk([$variantId]);
$sNo1  = (string) $sW1->getNumber();
$sNo2  = (string) $sW2->getNumber();
$sPieces = static fn(array $facts): array => preg_match_all('/ · ([−0-9.\']+)/u', $facts['articles'] ?? '', $m) ? $m[1] : [];
$sW1 = $real->printDeliveryNote((int) $sW1->getId(), $sW1->getVersion());
$sW2 = $real->delete((int) $sW2->getId(), $sW2->getVersion(), 'Harness');
check('M82 the stocktake\'s warning: an order counts from Termin on (Eröffnet: nothing), one finding per order with the pieces per article summed (2 + 3), a return line left out; only the articles asked for; delivered or deleted it is gone; nothing asked, nothing answered',
    $sNew === $sBeforeAsk && isset($sHit[$sNo1], $sHit[$sNo2], $sOne[$sNo1]) && !isset($sOne[$sNo2]) && $sPieces($sHit[$sNo1]->facts) === ['5', '1'] && $sPieces($sOne[$sNo1]->facts) === ['5']
    && str_ends_with($sHit[$sNo1]->facts['href'], '/edit?id=' . $sW1->getId()) && array_keys($sAsk([$variantId, $degId])) === $sBeforeAsk && $sAsk([]) === [],
    json_encode([$sBeforeAsk, $sNew, array_map(static fn($f) => $f->facts, $sHit)], JSON_UNESCAPED_UNICODE));

// ── M6xx: the hint's figures over real orders (P7b stage 6) ─────────────────
$h6Silent = (new \Z77\Module\Article\Stock\StockFigures($em))->availableFor([$variantId], 'order', null);   // before: only orders have moved it
// The stock is 10 for this block (a movement of its own), two orders in Termin hold 4 and 3.
$db->insert('stock_movement', ['variant_id' => $variantId, 'place_code' => 'main', 'kind' => 'correction', 'quantity_delta' => number_format(10 - (float) $sOnHand($variantId), 3, '.', ''), 'reserved_delta' => '0.000',
    'source_type' => '', 'source_ref' => '', 'line_ref' => '', 'trigger_text' => 'harness', 'reason' => 'harness', 'effective_at' => '2026-12-18 08:00:00', 'booked_at' => '2026-12-18 08:00:00', 'actor' => 'harness']);
$h6Base  = (new \Z77\Module\Article\Stock\StockFigures($em))->ofVariant($variantId)->reserved;   // what earlier orders of this run still hold
$h6Order = static function (string $quantity) use ($real, $D, $L, $contactId, $variantId) {
    $o = $real->create(new $D($contactId, '2026-12-19', 'Hinweis', lines: [$L::article($variantId, $quantity)]));

    return $real->changeStatus((int) $o->getId(), $o->getVersion(), 'scheduled');
};
$h6a   = $h6Order('4');
$h6b   = $h6Order('3');
$h6For = static fn(?SalesOrder $o): int => (new \Z77\Module\Article\Stock\StockFigures($em))->availableFor([$variantId], \Z77\Module\Order\Stock\OrderStockSourceLink::SOURCE_TYPE, $o === null ? null : (string) $o->getId())[$variantId] + $h6Base;
$h6Say = static fn(?SalesOrder $o, string $quantity): string => \Z77\Module\Order\Stock\AvailabilityHints::of([['variant' => $variantId, 'unit' => 'Fl.', 'quantity' => $quantity]], [$variantId => $h6For($o)])[0];
check('M601 an order in Termin does not count its OWN reservation against itself: with 10 on hand, 4 reserved by A and 3 by B, A finds 7, B finds 6, a new order 3 — A says nothing at 4 and 7, «verfügbar 7 Fl.» at 8; before the stock was ever recorded the article is not answered at all (owner 2026-12-19)',
    $h6Silent === [] && [$h6For($h6a), $h6For($h6b), $h6For(null)] === [7000, 6000, 3000] && $h6Say($h6a, '4') === '' && $h6Say($h6a, '7') === '' && $h6Say($h6a, '8') === 'verfügbar 7 Fl.' && $h6Say(null, '4') === 'verfügbar 3 Fl.',
    json_encode([$h6For($h6a), $h6For($h6b), $h6For(null), $h6Base]));
$h6a = $real->update((int) $h6a->getId(), $h6a->getVersion(), new $D($contactId, '2026-12-19', 'Hinweis', lines: [$L::article($variantId, '99', id: (int) $h6a->getLines()[0]->getId())]));
$h6a = $real->printDeliveryNote((int) $h6a->getId(), $h6a->getVersion());
check('M602 a hint, never a refusal (Q2, Q10): 99 of 10 are saved, reserved and delivered; delivered, the order shows no hint any more',
    $h6a->getStatusCode() === 'delivered' && $sOnHand($variantId) === '-89.000' && !\Z77\Module\Order\Stock\AvailabilityHints::applyTo(OrderPhase::Delivered));

// The action core.js asks, over the stored orders: what the browser posts → one text per row.
$h6Host = new class($em) {
    use \Z77\Module\Order\Ui\OrderControllerTrait { stockHintsAction as public; }
    public array $answer = [];
    public function __construct(private \Z77\Persistence\Resolver\UnifiedEntityManager $uem) {}
    protected function em(): \Z77\Persistence\Resolver\UnifiedEntityManager { return $this->uem; }
    protected function json(array $data): \Z77\Core\Http\Response\JsonResponse { $this->answer = $data; return new \Z77\Core\Http\Response\JsonResponse($data); }
};
// The logged-in user of M603 and of the go-live below — registered once: `DI::set()` keeps the FIRST registration of a name.
\Z77\Core\DI::getInstance()->set('AuthService', fn() => new class { public function getCurrentUser(): object { return new class { public function getUserName(): string { return 'lagerchef'; } }; } }, true);
$h6Ask = static function (?int $orderId, mixed $rows) use ($h6Host, $mlUseRequest): array {
    $mlUseRequest($orderId === null ? [] : ['id' => (string) $orderId], []);
    $GLOBALS['z77MlJson'] = ['rows' => $rows];
    $h6Host->stockHintsAction();

    return $h6Host->answer['hints'];
};
$db->insert('stock_movement', ['variant_id' => $variantId, 'place_code' => 'main', 'kind' => 'correction', 'quantity_delta' => number_format(10 + $h6Base / 1000 - (float) $sOnHand($variantId), 3, '.', ''), 'reserved_delta' => '0.000',
    'source_type' => '', 'source_ref' => '', 'line_ref' => '', 'trigger_text' => 'harness', 'reason' => 'harness', 'effective_at' => '2026-12-19 08:00:00', 'booked_at' => '2026-12-19 08:00:00', 'actor' => 'harness']);
$h6Rows = [['article' => ' w-22 ', 'quantity' => '8'], [], ['article' => 'D-80', 'quantity' => '99'], ['article' => 'W-22', 'quantity' => '3'], ['article' => 'GIBTS-NICHT', 'quantity' => '1'], ['article' => ['x'], 'quantity' => '1'], 'x'];
check('M603 stock-hints: 10 on hand, B holds 3 — a new order finds 7, B itself 10; the article by its number in any case, the service «Degustation» silent (no «führt Bestand»), a second row gets the rest; a delivered order and a broken body say nothing, one text per row',
    $h6Ask(null, $h6Rows) === ['verfügbar 7 Fl.', '', '', 'verfügbar −1 Fl.', '', '', ''] && $h6Ask((int) $h6b->getId(), $h6Rows) === ['', '', '', 'verfügbar 2 Fl.', '', '', '']
    && $h6Ask((int) $h6a->getId(), $h6Rows) === array_fill(0, 7, '') && $h6Ask(null, 'x') === [] && $h6Ask(null, []) === [],
    json_encode([$h6Ask(null, $h6Rows), $h6Ask((int) $h6b->getId(), $h6Rows), $h6Ask((int) $h6a->getId(), $h6Rows)], JSON_UNESCAPED_UNICODE));

// ── M73–M81: go-live — «Lager in Betrieb nehmen» (P7b stage 4) ──────────────
echo "M. … go-live: the orders from before the journal (P7b stage 4)\n";
// Two fresh orders with a return line / in Geliefert, then the journal EMPTIED: every order this
// harness wrote now stands as on an installation that has just updated.
$gA = $real->create(new $D($contactId, '2026-12-19', 'Altbestand Termin', lines: [$L::article($variantId, '6'), $L::article($degId, '1'), $L::article($variantId, '-1', 'Rücknahme')]));
$gA = $real->changeStatus((int) $gA->getId(), $gA->getVersion(), 'scheduled');
$gB = $real->create(new $D($contactId, '2026-12-19', 'Altbestand Geliefert', lines: [$L::article($variantId, '3')]));
$gB = $real->changeStatus((int) $gB->getId(), $gB->getVersion(), 'scheduled');
$gB = $real->printDeliveryNote((int) $gB->getId(), $gB->getVersion());
$gC = $real->create(new $D($contactId, '2026-12-19', 'Altbestand erledigt', lines: [$L::article($variantId, '9')]));
$gC = $real->changeStatus((int) $gC->getId(), $gC->getVersion(), 'done');
$gD = $real->create(new $D($contactId, '2026-12-19', 'Altbestand gelöscht', lines: [$L::article($variantId, '9')]));
$gD = $real->changeStatus((int) $gD->getId(), $gD->getVersion(), 'scheduled');
$gD = $real->delete((int) $gD->getId(), $gD->getVersion(), 'Harness');
[$gAId, $gBId, $gCId, $gDId] = array_map(static fn($o): int => (int) $o->getId(), [$gA, $gB, $gC, $gD]);
$db->executeStatement('DELETE FROM stock_movement');
$gPhase = [];   // status code → phase, from the master data
foreach ($real->statuses()->all() as $gStatus) { $gPhase[$gStatus->getCode()] = $gStatus->getPhase(); }
// The expectation from plain SQL: open orders that move stock, with a line whose target is not zero (a return in Termin reserves nothing).
$gExpected = static function () use ($db, $gPhase): array {
    $ids = [];
    foreach ($db->fetchAllAssociative('SELECT o.id, o.status_code, l.type, l.quantity FROM sales_order o JOIN sales_order_line l ON l.order_id = o.id WHERE l.variant_id IS NOT NULL AND o.deleted_at IS NULL AND o.stock_exempt = 0 ORDER BY o.id') as $r) {
        $q = $r['type'] === 'lump-sum' ? 1.0 : (float) $r['quantity'];
        if (($gPhase[$r['status_code']] === OrderPhase::Confirmed && $q > 0) || ($gPhase[$r['status_code']] === OrderPhase::Delivered && $q != 0.0)) {
            $ids[(int) $r['id']] = $gPhase[$r['status_code']]->label();
        }
    }

    return $ids;
};
$gOpen    = $gExpected();
$gSources = \Z77\Module\Article\Stock\StockSources::fromModules(\Z77\Core\DI::getModuleManager());
$gLive    = new \Z77\Module\Article\Stock\StockGoLive($em, $gSources);
$gGroups  = $gLive->pending();
$gCounts  = array_count_values($gOpen);
check('M73 module-order is registered under `stockSources`; with an EMPTY journal the step counts exactly the orders in Termin and Geliefert that hold stock — not the closed, deleted or exempt one —, in words «n Aufträge in Termin, m in Geliefert»',
    array_keys($gSources) === ['order'] && isset($gOpen[$gAId], $gOpen[$gBId]) && !isset($gOpen[$gCId]) && !isset($gOpen[$gDId]) && !isset($gOpen[(int) $sAd->getId()])
    && array_map(static fn($g) => [$g->group, $g->count, $g->reserves], $gGroups) === [['Termin', $gCounts['Termin'], true], ['Geliefert', $gCounts['Geliefert'], false]]
    && \Z77\Module\Article\Stock\StockPendingGroup::line($gGroups) === $gCounts['Termin'] . ' Aufträge in Termin, ' . $gCounts['Geliefert'] . ' in Geliefert',
    json_encode([$gCounts, array_map(static fn($g) => $g->text(), $gGroups)], JSON_UNESCAPED_UNICODE));

// The host double of the stock screen (the trait's two actions); the run books as the logged-in user («lagerchef», M603).
$gHost = static fn() => new class {
    use \Z77\Module\Article\Ui\StockControllerTrait { confirmGoLiveAction as public; goLiveAction as public; }
    public array $context = [];
    public object $layoutManager;
    public object $messageService;
    public object $help;
    public ?string $redirectedTo = null;
    public function __construct()
    {
        $this->help = new \Z77\Core\Services\HelpService();
        $this->layoutManager = new class {
            public array $main = [];
            public function removeSection(string $s): void { $this->main = []; }
            public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->main[] = $path . '/' . $name; }
        };
        $this->messageService = new class {
            public array $flashes = [];
            public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
            public function pushFlash(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
        };
    }
    protected function em() { return \Z77\Core\DI::getUnifiedEntityManager(); }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
    protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { return (new \Z77\Core\Http\Response\FetchResponse())->setStatus('error'); }
    protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
};
$gTpl = new class($root . '/packages') {
    public function __construct(private string $pkg) {}
    public function partial(string $path, array $context = [], ?string $ns = null): string
    {
        $dir = $this->pkg . ($ns === 'Z77\\Shared' ? '/kernel/shared' : '/module-article') . '/res/view/templates/';
        return (function (string $z77TplPath, array $z77TplContext) { extract($z77TplContext, EXTR_SKIP); ob_start(); require $z77TplPath; return ob_get_clean(); })->call($this, $dir . $path . '.tpl.php', $context);
    }
};
$gCommands = static fn(object $r): array => (new \ReflectionProperty($r, 'commands'))->getValue($r);
$gHeldAll  = static fn(): int => (int) $db->fetchOne("SELECT COUNT(DISTINCT source_ref) FROM stock_movement WHERE source_type = 'order'");

$mlUseRequest(['_origin' => 'region:stock-list']);
$host = $gHost();
$host->confirmGoLiveAction();
$gConfirm = $gTpl->partial($host->layoutManager->main[0], $host->context);
check('M74 the confirmation is the shared window (partials/postConfirm): what is reserved, what is taken, the green button «Lager in Betrieb nehmen», the POST to /go-live with the origin; looking books nothing',
    $host->layoutManager->main === ['Backend/StockController/confirmGoLive'] && str_contains($gConfirm, 'data-window="stock-go-live"') && str_contains($gConfirm, 'action="/backend/order/stock/go-live"')
    && str_contains($gConfirm, 'Wird reserviert') && str_contains($gConfirm, $gCounts['Termin'] . ' Aufträge in Termin') && str_contains($gConfirm, 'Wird abgebucht') && str_contains($gConfirm, $gCounts['Geliefert'] . ' Auftr')
    && preg_match('#be-btn--confirm"[^>]*>Lager in Betrieb nehmen</button>#', $gConfirm) === 1 && str_contains($gConfirm, 'name="_origin" value="region:stock-list"') && $gHeldAll() === 0, strip_tags($gConfirm));

// Somebody else holds ONE order (a second connection); the run passes it by at once and names it.
$gVersions = $db->fetchAllKeyValue('SELECT id, version FROM sales_order');
$gLog      = $count('sales_order_status_change');
$gOther    = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName, 'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password']]);
$gOther->beginTransaction();
$gOther->fetchOne('SELECT version FROM sales_order WHERE id = ? FOR UPDATE', [$gAId]);
$mlUseRequest([], ['_origin' => 'region:stock-list']);
$host   = $gHost();
$gStart = microtime(true);
$gAnswer = $host->goLiveAction();
$gTook   = microtime(true) - $gStart;
$gOther->rollBack();
$gResult = $gTpl->partial($host->layoutManager->main[0] ?? 'Backend/StockController/goLiveResult', $host->context);
check('M75 ONE order held by somebody else does not stop the run and is not waited for: every other order is in the journal; the window shows how many, the order with its number as a link to its window and why, and «Nochmals versuchen»; the list behind reloads',
    $gAnswer instanceof \Z77\Core\Http\Response\HtmlResponse && $host->layoutManager->main === ['Backend/StockController/goLiveResult'] && $gTook < 15.0
    && $host->context['result']['taken'] === count($gOpen) - 1 && $host->context['result']['left'] === 0 && $gHeldAll() === count($gOpen) - 1 && $sRows($gAId) === 0
    && str_contains($gResult, (count($gOpen) - 1) . ' Aufträge übernommen.') && str_contains($gResult, 'data-window-open="/backend/order/order/edit?id=' . $gAId . '">Auftrag ' . $gA->documentNumber() . '</a>: wird gerade von jemand anderem bearbeitet')
    && str_contains($gResult, '>Nochmals versuchen</button>') && $gCommands($gAnswer) === [['action' => 'refresh-region', 'name' => 'stock-list']],
    json_encode([$host->context['result'] ?? null, $gTook, $gHeldAll(), $gCommands($gAnswer)], JSON_UNESCAPED_UNICODE));
check('M76 what a run books: the targets of the phase (Geliefert: consumed 3), trigger `resync`, the logged-in user, no reason; the ORDERS are untouched — every version and the status log as before; closed, deleted and exempt orders hold nothing; the step still counts the one left',
    $sHeld($gBId) === [[(int) $gB->getLines()[0]->getId(), $variantId, '0.000', '3.000']] && $sLast($gBId) === ['trigger_text' => 'resync', 'reason' => null, 'actor' => 'lagerchef', 'kind' => 'source', 'place_code' => 'main']
    && $db->fetchAllKeyValue('SELECT id, version FROM sales_order') === $gVersions && $count('sales_order_status_change') === $gLog
    && $sRows($gCId) === 0 && $sRows($gDId) === 0 && $sRows((int) $sAd->getId()) === 0
    && \Z77\Module\Article\Stock\StockPendingGroup::line((new \Z77\Module\Article\Stock\StockGoLive($em, $gSources))->pending()) === '1 Auftrag in Termin',
    json_encode([$sHeld($gBId), $sLast($gBId)]));

// The window «Lagerbewegung» while the step is pending (owner 2026-12-19) — the REAL source: one order is still missing.
$GLOBALS['z77MSession'] = [];
\Z77\Core\DI::getInstance()
    ->set('SessionManager', fn() => new class {
        public function get(string $k, mixed $default = null): mixed { return $GLOBALS['z77MSession'][$k] ?? $default; }
        public function set(string $k, mixed $v): void { $GLOBALS['z77MSession'][$k] = $v; }
    }, true)
    ->set('CsrfService', fn() => new class {
        public function getToken(): string { return 'tok'; }
        public function generateEntityToken(string $context, int|string $id): string { return $context . '-' . $id; }
        public function validateEntityToken(string $token, string $context, int|string $id): bool { return $token === $context . '-' . $id; }
    }, true);
$gDocHost = static fn() => new class {
    use \Z77\Module\Article\Ui\StockDocumentControllerTrait { addAction as public; reverseAction as public; }
    public array $context = [];
    public array $templates = [];
    public array $flashes = [];
    public object $layoutManager;
    public object $messageService;
    public object $help;
    public ?string $redirectedTo = null;
    public function __construct()
    {
        $host = $this;
        $this->help = new \Z77\Core\Services\HelpService();
        $this->layoutManager = new class($host) {
            public function __construct(private object $host) {}
            public function removeSection(string $s): void {}
            public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->host->templates[] = $name; }
        };
        $this->messageService = new class($host) {
            public function __construct(private object $host) {}
            public function pushFlashAfterRedirect(string $type, string $message): void { $this->host->flashes[] = [$type, $message]; }
            public function pushFlash(string $type, string $message): void { $this->host->flashes[] = [$type, $message]; }
        };
    }
    protected function em() { return \Z77\Core\DI::getUnifiedEntityManager(); }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
    protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->flashes[] = ['error', $text]; return $this->fetch()->setStatus('error'); }
    protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
};
/** One request to the window: GET (no $post) or the POST of a filled form with a key of its own. */
$gDoc = static function (string $action, array $get, ?array $post = null, bool $fetch = true) use ($gDocHost, $mlUseRequest): object {
    $mlUseRequest($get, $post, $fetch);
    $host = $gDocHost();
    $host->{$action . 'Action'}();

    return $host;
};
$gFilled   = static fn(string $quantity): array => ['op' => 'save', 'note' => 'Harness', 'form_key' => bin2hex(random_bytes(8)), '_origin' => 'region:stock-list', 'rows' => [['article' => 'W-22', 'quantity' => $quantity]]];
$gSentence = static fn(string $word): string => $word . ' ist gesperrt, bis unter Lager › Bestand der Schritt «Lager in Betrieb nehmen» erledigt ist.';
$gLocked   = ['correction' => 'Korrektur', 'shrinkage' => 'Schwund', 'breakage' => 'Bruch', 'opening' => 'Anfangsbestand'];
$gMoves    = $count('stock_movement');
$gRefused  = [];
foreach ($gLocked as $gKind => $gWord) {
    $gGet  = $gDoc('add', ['kind' => $gKind, 'article' => 'W-22']);
    $gPost = $gDoc('add', ['kind' => $gKind], $gFilled('2'));
    $gPage = $gDoc('add', ['kind' => $gKind], $gFilled('2'), false);
    $gRow  = $gDoc('add', ['kind' => $gKind], ['op' => 'add-article'] + $gFilled('2'));
    if ($gGet->templates === ['blocked'] && ($gGet->context['sentence'] ?? '') === $gSentence($gWord) && $gPost->templates === [] && $gPost->flashes === [['error', $gSentence($gWord)]]
        && $gPage->flashes === $gPost->flashes && $gPage->redirectedTo === '/backend/order/stock-movement/list' && $gRow->flashes === $gPost->flashes) {
        $gRefused[] = $gKind;
    }
}
check('M76a while ONE order is missing the window «Lagerbewegung» refuses Korrektur, Schwund, Bruch and Anfangsbestand: opened, the sentence that names the step and where it is; sent (window, page, «+ Artikel»), the same sentence as a message — nothing is booked',
    $gRefused === array_keys($gLocked) && $count('stock_document') === 0 && $count('stock_movement') === $gMoves, json_encode([$gRefused, $gGet->flashes, $gPost->flashes], JSON_UNESCAPED_UNICODE));
$gOpenWin = $gDoc('add', ['kind' => 'receipt']);
$gIn      = $gDoc('add', ['kind' => 'receipt'], $gFilled('24'));
$gInId    = (int) $db->fetchOne('SELECT MAX(id) FROM stock_document');
$gBook    = new \Z77\Module\Article\Stock\StockBook($em);
$gImport  = $gBook->record(new \Z77\Module\Article\Stock\StockDocumentDraft('opening', 'Import', 'harness', [new \Z77\Module\Article\Stock\StockDocumentLine($variantId, 5000)]));
check('M76b … a goods receipt opens and books as ever, and so does `StockBook::record()` for a project\'s import (an Anfangsbestand)',
    $gOpenWin->templates === ['edit'] && $gIn->flashes === [['success', "Lagerbeleg {$gInId} gebucht: Wareneingang"]] && $gImport->getId() > $gInId && $count('stock_document') === 2 && $count('stock_movement') === $gMoves + 2, json_encode($gIn->flashes, JSON_UNESCAPED_UNICODE));
$gStorno = static function (int $id) use ($gDoc, $db): array {
    $ask  = $gDoc('reverse', ['id' => (string) $id]);
    $done = $gDoc('reverse', ['id' => (string) $id], ['reason' => 'Harness', 'entity_csrf' => $ask->context['entityCsrf'] ?? '', '_origin' => 'region:stock-movement-list']);

    return [$ask->templates, $done->flashes[0][0] ?? '', (int) $db->fetchOne('SELECT id FROM stock_document WHERE reverses_id = ?', [$id])];
};
$gBackIn  = $gStorno($gInId);
$gBackImp = $gStorno((int) $gImport->getId());
$gTwice   = $gStorno($gBackImp[2]);
$gOutAll  = $gStorno($gTwice[2]);
check('M76c … «Stornieren …» stays open for EVERY document — the goods receipt, the import\'s Anfangsbestand, also the counter document of that: it repeats booked figures, takes none from a count; all reversed, the stock is where it was and the same order is still missing',
    [$gBackIn[0], $gBackIn[1], $gBackImp[0], $gBackImp[1], $gTwice[1], $gOutAll[1]] === [['reverse'], 'success', ['reverse'], 'success', 'success', 'success']
    && (float) $db->fetchOne("SELECT SUM(quantity_delta) FROM stock_movement WHERE source_type = 'stock-document'") === 0.0
    && \Z77\Module\Article\Stock\StockPendingGroup::line($gLive->pending()) === '1 Auftrag in Termin', json_encode([$gBackIn, $gBackImp, $gTwice, $gOutAll]));

// The stocktake while the step is pending (owner 2026-12-19): nothing is opened, nothing is closed.
$gTakeHost = static fn() => new class {
    use \Z77\Module\Article\Ui\StocktakeControllerTrait { addAction as public; confirmCloseAction as public; confirmDiscardAction as public; }
    public array $context = [];
    public array $templates = [];
    public array $flashes = [];
    public object $layoutManager;
    public object $messageService;
    public object $help;
    public function __construct()
    {
        $host = $this;
        $this->help = new \Z77\Core\Services\HelpService();
        $this->layoutManager = new class($host) {
            public function __construct(private object $host) {}
            public function removeSection(string $s): void {}
            public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->host->templates[] = $name; }
        };
        $this->messageService = new class($host) {
            public function __construct(private object $host) {}
            public function pushFlashAfterRedirect(string $type, string $message): void { $this->host->flashes[] = [$type, $message]; }
            public function pushFlash(string $type, string $message): void { $this->host->flashes[] = [$type, $message]; }
        };
    }
    protected function em() { return \Z77\Core\DI::getUnifiedEntityManager(); }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
    protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->flashes[] = ['error', $text]; return $this->fetch()->setStatus('error'); }
    protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
};
$gTake = static function (string $action, array $get = [], ?array $post = null) use ($gTakeHost, $mlUseRequest): object {
    $mlUseRequest($get, $post);
    $host = $gTakeHost();
    $host->{$action . 'Action'}();

    return $host;
};
$gTakeSvc  = new \Z77\Module\Article\Stock\StocktakeService($em, 'harness');
$gTakePost = static fn(int $id): array => ['entity_csrf' => 'stocktake-' . $id, 'version' => (string) $db->fetchOne('SELECT version FROM stocktake WHERE id = ?', [$id])];
$gAhead    = ['count_time' => (new \DateTimeImmutable('+1 day'))->format('Y-m-d\TH:i'), 'group' => '0'];
$gNoOpen   = [$gTake('add'), $gTake('add', [], $gAhead)];
$gNoOpened = $count('stocktake');
$gTakeId   = (int) $gTakeSvc->open(new \DateTimeImmutable())->getId();   // opened before an order went missing: still open when the step returns
$gIsOpen   = $gTake('add')->context['blocked'];
$gTakeMoves = $count('stock_movement');
$gNoClose  = [$gTake('confirmClose', ['id' => (string) $gTakeId]), $gTake('confirmClose', ['id' => (string) $gTakeId], $gTakePost($gTakeId))];
check('M76d … «Inventur eröffnen» shows only the sentence that names the step (opened and sent) and opens none; an open one is not closed either — the question and its POST say so, without a button; counting goes on, discarding stays open; while one is open the opening window says THAT',
    array_map(static fn(object $h): array => [$h->templates, $h->context['blocked'], $h->context['errors']], $gNoOpen) === array_fill(0, 2, [['add'], $gSentence('Inventur'), []]) && $gNoOpened === 0
    && $gIsOpen === "Inventur {$gTakeId} ist noch offen. Erst abschliessen oder verwerfen."
    && array_map(static fn(object $h): array => [$h->templates, $h->context['error'], $h->context['blocked'], $h->flashes], $gNoClose) === array_fill(0, 2, [['confirmClose'], $gSentence('Abschliessen'), true, []])
    && $gTake('confirmDiscard', ['id' => (string) $gTakeId])->context['blocked'] === false
    && $gTakeSvc->enter($gTakeId, (int) $gTakePost($gTakeId)['version'], [$variantId => ''])->isOpen() && $count('stock_movement') === $gTakeMoves,
    json_encode([array_map(static fn(object $h): array => [$h->templates, $h->context['blocked'] ?? null], $gNoOpen), $gIsOpen, array_map(static fn(object $h): array => [$h->context['error'] ?? null, $h->flashes], $gNoClose)], JSON_UNESCAPED_UNICODE));

$mlUseRequest([], ['_origin' => 'region:stock-list']);
$host    = $gHost();
$gAnswer = $host->goLiveAction();
$gRowsA  = $count('stock_movement');
check('M77 the repeat takes only what was missing (the return line in Termin reserves nothing — Q4): flash «Lager in Betrieb genommen — 1 Auftrag übernommen.», the window closes, the list reloads, NOTHING is pending any more; `resyncStock()` over every order again books nothing',
    $sHeld($gAId) === [[(int) $gA->getLines()[0]->getId(), $variantId, '6.000', '0.000'], [(int) $gA->getLines()[1]->getId(), $degId, '1.000', '0.000']]
    && $host->messageService->flashes === [['success', 'Lager in Betrieb genommen: 1 Auftrag übernommen.']] && $gCommands($gAnswer) === [['action' => 'close-window'], ['action' => 'refresh-region', 'name' => 'stock-list']]
    && $gLive->pending() === [] && ($gAgain = (new \Z77\Module\Order\Services\OrderService($em, 'harness'))->resyncStock())->movements === 0 && $gAgain->isComplete() && $gAgain->taken >= count($gOpen) && $count('stock_movement') === $gRowsA,
    json_encode([$sHeld($gAId), $host->messageService->flashes, $gCommands($gAnswer)], JSON_UNESCAPED_UNICODE));
check('M77a … and the window «Lagerbewegung» takes every kind again',
    array_unique(array_map(static fn(string $kind): string => implode(',', $gDoc('add', ['kind' => $kind])->templates), \Z77\Module\Article\Stock\StockKind::MANUAL)) === ['edit']
    && ($gDoc('add', ['kind' => 'correction'], $gFilled('-1'))->flashes[0][0] ?? '') === 'success');
$gAskClose = $gTake('confirmClose', ['id' => (string) $gTakeId]);
$gClosed   = $gTake('confirmClose', ['id' => (string) $gTakeId], $gTakePost($gTakeId));
$gAnew     = $gTake('add', [], $gAhead);
$gAnewId   = (int) $db->fetchOne('SELECT MAX(id) FROM stocktake');
check('M77b … and the stocktake closes and opens again',
    $gAskClose->context['blocked'] === false && $gAskClose->context['error'] === '' && $gClosed->flashes === [['success', "Inventur {$gTakeId} abgeschlossen"]]
    && $gAnewId > $gTakeId && $gAnew->flashes === [['success', "Inventur {$gAnewId} eröffnet"]] && $gTakeSvc->discard($gAnewId, (int) $gTakePost($gAnewId)['version'])->isDiscarded(),
    json_encode([$gAskClose->context['error'] ?? null, $gClosed->flashes, $gAnew->flashes, $gAnew->context['errors'] ?? null], JSON_UNESCAPED_UNICODE));
$gStep = static fn(array $groups): string => $gTpl->partial('Backend/StockController/_goLiveStep', ['groups' => $groups, 'region' => 'stock-list', 'actionBase' => '/backend/order/stock']);
check('M78 the bar above the list: «Lager noch nicht in Betrieb · 1 Auftrag in Termin» with the green «Lager in Betrieb nehmen …» opening the window — and nothing at all once nothing is missing',
    str_contains($gStep([new \Z77\Module\Article\Stock\StockPendingGroup('order', 'Termin', 'Auftrag', 1, true)]), '<strong>Lager noch nicht in Betrieb</strong> · 1 Auftrag in Termin</span>')
    && str_contains($gStep([new \Z77\Module\Article\Stock\StockPendingGroup('order', 'Termin', 'Auftrag', 1, true)]), 'data-window-open="/backend/order/stock/confirm-go-live" data-origin="region:stock-list">Lager in Betrieb nehmen …</a>')
    && trim($gStep($gLive->pending())) === '');

// Consumed stock would come back: the order stands in Termin again without a write of its own (its STATUS
// was moved to another phase in the master data — here by SQL). The run does not decide that.
$db->executeStatement("UPDATE sales_order SET status_code = 'scheduled' WHERE id = ?", [$gBId]);
$gBack = $gLive->run('lagerchef')['order'] ?? null;
$gBo   = $em->getRepository(SalesOrder::class)->withLines($gBId);
$real->update($gBId, $sVersion($gBId), new $D($contactId, '2026-12-19', 'Altbestand Geliefert', lines: [$L::article($variantId, '3', id: (int) $gBo->getLines()[0]->getId())]), new StockConfirmation('Nie ausgeliefert'));
check('M79 an order whose consumed goods would come back is NOT booked by the run (a reason is the user\'s): named with what to do; opened and saved with the reason it is in step, and nothing is pending',
    $gBack !== null && $gBack->taken === 0 && $gBack->failures === [['ref' => (string) $gBId, 'message' => 'bereits abgebuchte Ware käme ins Lager zurück; den Auftrag öffnen, speichern und den Grund angeben.']]
    && $sHeld($gBId) === [[(int) $gBo->getLines()[0]->getId(), $variantId, '3.000', '0.000']] && $gLive->pending() === [],
    json_encode([$gBack, $sHeld($gBId)], JSON_UNESCAPED_UNICODE));
check('M80 not inside another unit of work — each order is its own (\LogicException)',
    $refusedBy(fn() => $em->getTransaction(SalesOrder::class)->run(fn() => $real->resyncStock([$gAId]))) === \LogicException::class);

// The duration: copies of order A (three article lines) written by SQL, unknown to the journal.
$gMany  = max(60, (int) (getenv('Z77_TEST_RESYNC_ORDERS') ?: 300));
$gCols  = static fn(string $table): array => $db->fetchFirstColumn('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME <> ? ORDER BY ORDINAL_POSITION', [$dbName, $table, 'id']);
$gDigit = '(SELECT 0 AS d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9)';
$gOc    = $gCols('sales_order');
$db->executeStatement('INSERT INTO sales_order (`' . implode('`, `', $gOc) . '`) SELECT ' . implode(', ', array_map(static fn(string $c): string => match ($c) { 'number' => '900000 + n.k', 'subject' => "'Messauftrag'", default => "o.`{$c}`" }, $gOc))
    . " FROM sales_order o JOIN (SELECT a.d + 10 * b.d + 100 * c.d + 1000 * e.d AS k FROM {$gDigit} a, {$gDigit} b, {$gDigit} c, {$gDigit} e) n WHERE o.id = ? AND n.k < {$gMany}", [$gAId]);
$gLc = $gCols('sales_order_line');
$db->executeStatement('INSERT INTO sales_order_line (`' . implode('`, `', $gLc) . '`) SELECT ' . implode(', ', array_map(static fn(string $c): string => $c === 'order_id' ? 'o.id' : "l.`{$c}`", $gLc))
    . " FROM sales_order_line l JOIN sales_order o ON o.subject = 'Messauftrag' WHERE l.order_id = ?", [$gAId]);
$gT     = hrtime(true);
$gPend  = $gLive->pending();
$gPendMs = (hrtime(true) - $gT) / 1e6;
$gPart  = (new \Z77\Module\Order\Services\OrderService($em, 'harness'))->resyncStock($em->getRepository(SalesOrder::class)->stockIds(['scheduled']), (static function () { $n = 0; return static function () use (&$n): bool { return $n++ < 50; }; })());
$gLeft  = \Z77\Module\Article\Stock\StockPendingGroup::line($gLive->pending());
$gT     = hrtime(true);
$gPeak  = memory_get_usage();
$gFull  = $gLive->run('lagerchef', 3600.0)['order'];
$gRunMs = (hrtime(true) - $gT) / 1e6;
$gT     = hrtime(true);
$gNone  = $gLive->pending();
$gNoneMs = (hrtime(true) - $gT) / 1e6;
printf("  …  %d orders missing: counting %.0f ms · run %.1f s for %d orders = %.1f ms per order, +%.1f MB · counting when done %.0f ms\n", $gMany, $gPendMs, $gRunMs / 1000, $gFull->taken, $gRunMs / max(1, $gFull->taken), (memory_get_usage() - $gPeak) / 1048576, $gNoneMs);
check('M81 a run stops when its time is up and the next one goes on with the rest — nothing lost, nothing twice (2 movements per order); an order takes below 100 ms',
    $gPend[0]->count === $gMany && $gPart->left > 0 && !$gPart->isComplete() && $gPart->taken === 50 && str_contains($gLeft, 'in Termin') && $gFull->isComplete() && $gNone === []
    && (int) $db->fetchOne("SELECT COUNT(*) FROM stock_movement m JOIN sales_order o ON m.source_ref = CAST(o.id AS CHAR) WHERE o.subject = 'Messauftrag'") === 2 * $gMany
    && $gRunMs / max(1, $gFull->taken) < 100, json_encode([$gPend, $gPart, $gLeft, $gFull]));

// ── M83–M86: the group head through the one write path (owner 2026-12-22, ADR-043 addendum 2026-12-22) ──
// At the end on purpose: the orders written here change no count or number an earlier check reads.
echo "M83–M86. The group head: stored, invoiced, its sum at render, the rules on the server (owner 2026-12-22)\n";
$hSvc   = new \Z77\Module\Order\Services\OrderService($em, 'harness', $spy);   // the entity manager of this part of the run
$hRange = static fn(): int => (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'order'");
// 117.00 net with VAT is not on the 0.05 step: the preview adds a rounding line, which needs the mandator's
// rounding account — at create() already, whose totals come from that preview (M7 / M33 avoid a rounding
// difference; here the sums are the point, so the account is set instead).
(new \Z77\Module\Mandator\Services\MandatorService($em))->update((new \Z77\Module\Mandator\Services\CurrentMandator($em))->find(), ['account_rounding' => '3809']);
$hGroup = $hSvc->create(new $D($contactId, '2026-12-22', 'Gruppen', lines: [
    $L::group('Montage', code: 'G-1')->beneath($L::article($variantId, '2', unitPrice: '30.00'), $L::text('inkl. Material'), $L::article($variantId, '1', unitPrice: '30.00', discount: '10')),
    $L::group('Hinweise'),
    $L::article($variantId, '1', unitPrice: '30.00'),
]));
$hGroup = $em->getRepository(SalesOrder::class)->withLines((int) $hGroup->getId());
$hl     = $hGroup->getLines();
$hRows  = $db->fetchAllAssociative('SELECT id, position, type, parent_line_id, variant_id, quantity, unit_price, tax_code, revenue_account, code FROM sales_order_line WHERE order_id = ? ORDER BY position', [$hGroup->getId()]);
check('M83 create() stores the group head as type `group` (VARCHAR(12), no migration) on the top level with its code and NO article, quantity, price, tax code or account; its lines beneath it (parent_line_id); the empty group and the line after it on the top level; the stock call got the ARTICLE lines only',
    array_column($hRows, 'type') === ['group', 'service', 'text', 'service', 'group', 'service']
    && array_map(static fn($r) => $r['parent_line_id'] === null ? null : (int) $r['parent_line_id'], $hRows) === [null, (int) $hRows[0]['id'], (int) $hRows[0]['id'], (int) $hRows[0]['id'], null, null]
    && $hRows[0]['code'] === 'G-1' && $hRows[0]['variant_id'] === null && $hRows[0]['quantity'] === null && $hRows[0]['unit_price'] === null && $hRows[0]['tax_code'] === null && $hRows[0]['revenue_account'] === null
    && array_map(static fn($r) => $r[0], $spy->shape()) === [(string) $hl[1]->getId(), (string) $hl[3]->getId(), (string) $hl[5]->getId()],
    json_encode([$hRows, $spy->shape()]));
$hPreview = $hSvc->preview($hGroup);
$hTotals  = array_map(static fn(array $t) => [$t['label'], $t['amount']->toDecimal()], \Z77\Module\Debtor\Invoicing\LineGroups::ofLines($hPreview->getLines()));
check('M84 the preview (= what «Fakturieren» issues) carries the group with its lines beneath it; its sum at render = 2 × 30.00 + 30.00 − 10 % = 87.00 after the line\'s last position, «Total Montage»; the empty group has none; the order\'s net total is the lines\' (117.00) — the group adds nothing',
    array_map(static fn($l) => $l->type()->value, array_values(array_filter($hPreview->getLines(), static fn($l) => $l->type() !== LineType::Rounding))) === ['group', 'service', 'text', 'service', 'group', 'service']
    && $hPreview->getLines()[1]->getParentLine() === $hPreview->getLines()[0] && $hTotals === [4 => ['Total Montage', '87.00']]
    && $hGroup->getTotalNet()?->toDecimal() === '117.00', json_encode([$hTotals, $hGroup->getTotalNet()?->toDecimal()]));
$hRangeBefore = $hRange();
$hErr = static function (array $lines) use ($hSvc, $D, $contactId): array {
    try { $hSvc->create(new $D($contactId, '2026-12-22', 'falsch', lines: $lines)); } catch (\Z77\Module\Order\Services\InvalidOrderException $e) { return $e->errors; }
    return [];
};
$hE = [
    $hErr([$L::article($variantId, '1', unitPrice: '1.00')->beneath($L::group('g'))]),
    $hErr([$L::group('g')->beneath($L::article($variantId, '1', unitPrice: '1.00')->beneath($L::text('c')))]),
    $hErr([new $L('group', text: 'g', unitPrice: '5.00')]),
    $hErr([new $L('group', text: 'g', quantity: '1')]),
    $hErr([new $L('group', $variantId, 'g')]),
    $hErr([$L::group('  ')]),
    $hErr([$L::text('t')->beneath($L::text('c'))]),
];
check('M85 the rules on the SERVER (Rule 7 — the window is only convenience), refused per field, nothing drawn: a group beneath an article («nicht eingerückt»), a package beneath a group (one level), a group with a price / a quantity / an article, a group without a title; beneath a text line still nothing',
    str_contains($hE[0]['lines.0.0.children'] ?? '', 'Gruppe wird nicht eingerückt') && str_contains($hE[1]['lines.0.0.children'] ?? '', 'Nur eine Ebene')
    && isset($hE[2]['lines.0.unit_price'], $hE[3]['lines.0.unit_price'], $hE[4]['lines.0.variant']) && ($hE[5]['lines.0.text'] ?? '') === 'Titel der Gruppe fehlt.'
    && str_contains($hE[6]['lines.0.children'] ?? '', 'nur unter einer Position mit Preis oder einer Gruppe') && $hRange() === $hRangeBefore,
    json_encode($hE, JSON_UNESCAPED_UNICODE));
$hUpd = $hSvc->update((int) $hGroup->getId(), $hGroup->getVersion(), new $D($contactId, '2026-12-22', 'Gruppen', lines: [
    $L::group('Montage neu', id: (int) $hl[0]->getId(), code: 'G-1')->beneath(
        $L::article($variantId, '2', unitPrice: '30.00', id: (int) $hl[1]->getId()),
        $L::article($variantId, '1', unitPrice: '30.00', discount: '10', id: (int) $hl[3]->getId()),
    ),
    $L::group('Hinweise', id: (int) $hl[4]->getId())->beneath($L::article($variantId, '1', unitPrice: '30.00', id: (int) $hl[5]->getId())),
]));
$hUpd  = $em->getRepository(SalesOrder::class)->withLines((int) $hUpd->getId());
$hul   = $hUpd->getLines();
$hSums = array_map(static fn(array $t) => [$t['label'], $t['amount']->toDecimal()], \Z77\Module\Debtor\Invoicing\LineGroups::ofLines($hSvc->preview($hUpd)->getLines()));
check('M86 update(): the group heads keep their ids (rewritten in place, renamed), the text line left out is gone, the top article indented beneath the empty group keeps its id (the stock reference) and now counts there: «Total Montage neu» 87.00, «Total Hinweise» 30.00; the stock call still names the same three article lines',
    array_map(static fn($l) => (int) $l->getId(), $hul) === [(int) $hl[0]->getId(), (int) $hl[1]->getId(), (int) $hl[3]->getId(), (int) $hl[4]->getId(), (int) $hl[5]->getId()]
    && $hul[0]->getText() === 'Montage neu' && $hul[4]->getParentLine() === $hul[3] && $hul[3]->type() === LineType::Group
    && $hSums === [3 => ['Total Montage neu', '87.00'], 5 => ['Total Hinweise', '30.00']]
    && array_map(static fn($r) => $r[0], $spy->shape()) === [(string) $hl[1]->getId(), (string) $hl[3]->getId(), (string) $hl[5]->getId()],
    json_encode([$hSums, array_map(static fn($l) => [$l->getId(), $l->type()->value, $l->getParentLine()?->getId()], $hul)]));

$db->executeStatement('DELETE FROM mandator');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
