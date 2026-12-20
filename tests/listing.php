<?php

/**
 * Standard list harness (CLI) — `Z77\Shared\Listing` (listing.md): the
 * column definition, the state read from the address, the strict parsers,
 * and the two kernel partials `partials/listHead` / `partials/listFind`
 * rendered through the real TemplateRenderer and FileFinder.
 *
 * What is load-bearing here:
 *
 *   - a definition refuses what would break the address: a reserved extra,
 *     a field not shaped `f_…`, a sort declared twice, a default sort no
 *     column offers;
 *   - the tracks per drop stage come from the columns — no hand-kept triple;
 *   - the state is read strictly: unknown sort / dir / view fall back, a
 *     value is cut to 80 characters and parsed by its column, an unreadable
 *     one is INVALID and does not narrow the search;
 *   - every link keeps the rest of the state, defaults are left out, a
 *     change but the page starts on page 1, the sort link flips;
 *   - the head carries one cell per column in order (slot, find, plain),
 *     the inputs belong to the form, the sorted column says its direction;
 *   - the find form carries the non-default state and the page's `keep`;
 *   - the column chooser «Spalten» (table rule 7, list-columns-bauplan C1): column ids
 *     (a search column's key, a plain column's own, unique), `fixed`; `withHidden()` — the
 *     columns, tracks, search keys and sorts follow, the default sort survives its hidden
 *     column, an unknown or fixed id is ignored, a hidden column's search and sort are not
 *     read; `UserPreferences` keeps `list_columns` through `toArray()` within its caps;
 *     `ColumnChoice::merge()` keeps another view's ids, `returnPath()` stays below
 *     /backend/ and drops a newly hidden column's search and sort; `apply()` without a
 *     user service is a no-op; the partial (nothing below three choosable columns, a POST
 *     form with CSRF, no script; a titled leading cell — the «Aktiv» switch — neither listed
 *     nor counted); the SOURCE SCAN — every list that renders the chooser
 *     builds its definition through `ColumnChoice::apply()` in its controller trait (also
 *     where a single row is rendered alone) and wraps its cells in `shows()` — the stage C1,
 *     C2 and C3 lists by name;
 *   - a column OFF BY DEFAULT (F, owner 2026-12-09 — the contact list's «Gruppen», the
 *     contributed «Kd-Nr.»): choosable only, left out of the default set, shown by a choice
 *     only when its `list_columns_shown` names it (hidden wins), never stored as hidden by the
 *     endpoint's merge, offered as `optional[]` and unticked by the partial, which counts it;
 *   - the CARD LIST (G, owner 2026-12-10, board «Inhalte-Karten» K17 — LIST-DRAGSORT-001 for a
 *     list grouped into cards): `ManualOrder` (entries without a position first in the fallback
 *     order, then by position; a move by neighbour; the neighbours; dense 1…n; the end),
 *     `CardList` (the card key shape, the fold address, the card's DOM address, the grip's track
 *     before the two wider stages only, no folds without a user service), `UserPreferences`
 *     `card_folds` (deviation-only, a round trip, within the caps, read leniently), the grip
 *     partial (hidden, a button, Alt+arrow named);
 *   - the SELECTION WINDOW (H, owner 2026-12-19): `ListPicker` (one search object from the columns
 *     and the quick search, the page clamped, what its links carry) and `partials/listPicker` —
 *     every cell of a searching column searches, ONLY the leading icon takes the entry;
 *   - the two lists of 2026-12-20 (I): «Verbuchte Journale» (`PostedJournalSearch` — one set of
 *     columns for three journals) and «Buchungen ohne Bewegung» of the Abgleich
 *     (`ReconcileEntriesListing` — searched, sorted and paged in memory);
 *   - the Drive's PAPIERKORB (J, owner 2026-12-20): `TrashListing` filters and sorts rows of a file
 *     store with the contract of a database list; its target-folder dialogs use the tree picker.
 *
 * Run: php tests/listing.php
 */

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';

use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\TemplateRenderer;
use Z77\Module\Dms\Ui\TrashListing;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ColumnChoice;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListPicker;
use Z77\Shared\Listing\Parsers;
use Z77\Shared\ValueObjects\UserPreferences;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ok   {$label}\n";
    } else {
        $fail++;
        echo "  FAIL {$label}\n";
    }
}
function throws(callable $fn, string $class): bool
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class; }
    return false;
}

// ── a throwaway application root so the FileFinder resolves the kernel's partials ──
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-listing-' . getmypid();
define('ABS_BASE_PATH', $base);
define('DEBUG', false);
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
register_shutdown_function(static fn() => $rm($base));
$kernel = str_replace('\\', '/', dirname(__DIR__)) . '/packages/kernel';
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n"
    . "'Z77\\\\Shared\\\\' => ['sourcePaths' => ['{$kernel}/shared']],\n]];");
$write('var/cache/.keep', '');
DI::getInstance(true)
    ->set('CacheManager', CacheManager::class, true)
    ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true);
DI::getCacheManager()->setCacheDir($base . '/var/cache');

$columns = static fn() => [
    Column::slot('Status'),
    Column::search('f_nr', 'Nr.', '5rem', 'number', Parsers::integer(9), numeric: true, descendingFirst: true),
    Column::search('f_date', 'Datum', '6.5rem', 'date', Parsers::dateRange(), priority: '3', descendingFirst: true),
    Column::search('f_name', 'Name', 'minmax(10rem, 2fr)', 'name', Parsers::text()),
    Column::plain('Fällig', '6.5rem', priority: '2'),
    Column::search('f_amount', 'Betrag', '8rem', 'amount', Parsers::amount('CHF'), numeric: true, descendingFirst: true, inputMode: 'decimal'),
];
$definition = new ListDefinition('doc-find', $columns(), 'number', 50, ['view' => ['invoicing', 'final', 'credit'], 'all' => ['', '1']]);

echo "A. The definition: what it refuses, what it derives\n";
check('A1 a search field is f_<name>, a drop priority is 2 or 3, a column needs a track',
    throws(fn() => Column::search('nr', 'Nr.', '5rem'), \InvalidArgumentException::class)
    && throws(fn() => Column::plain('x', '5rem', priority: '1'), \InvalidArgumentException::class)
    && throws(fn() => Column::plain('x', ' '), \InvalidArgumentException::class));
check('A2 a reserved or f_-shaped extra, a field or sort declared twice, a default sort no column offers, a page of 0 — refused',
    throws(fn() => new ListDefinition('x', $columns(), 'number', 50, ['sort' => ['a']]), \InvalidArgumentException::class)
    && throws(fn() => new ListDefinition('x', $columns(), 'number', 50, ['f_x' => ['a']]), \InvalidArgumentException::class)
    && throws(fn() => new ListDefinition('x', array_merge($columns(), [Column::search('f_nr', 'Nr.', '5rem')]), 'number', 50), \InvalidArgumentException::class)
    && throws(fn() => new ListDefinition('x', array_merge($columns(), [Column::plain('Y', '5rem', 'name')]), 'number', 50), \InvalidArgumentException::class)
    && throws(fn() => new ListDefinition('x', $columns(), 'open', 50), \InvalidArgumentException::class)
    && throws(fn() => new ListDefinition('x', $columns(), 'number', 0), \InvalidArgumentException::class)
    && throws(fn() => new ListDefinition('Doc_Find', $columns(), 'number', 50), \InvalidArgumentException::class));
check('A3 the tracks per drop stage come from the columns: all · without 3 · without 3 and 2; the style carries the three',
    $definition->tracks() === ['2rem 5rem 6.5rem minmax(10rem, 2fr) 6.5rem 8rem', '2rem 5rem minmax(10rem, 2fr) 6.5rem 8rem', '2rem 5rem minmax(10rem, 2fr) 8rem']
    && str_starts_with($definition->style(), '--be-list-cols: 2rem 5rem') && str_contains($definition->style(), '--be-list-cols-xs: 2rem 5rem minmax(10rem, 2fr) 8rem'));
check('A4 the names: inputs `{id}-{key}`, the region `{id}-list`, the query keys are the fields, the extras and sort/dir/page',
    $definition->inputId('f_nr') === 'doc-find-f_nr' && $definition->region() === 'doc-find-list'
    && $definition->queryKeys() === ['f_nr', 'f_date', 'f_name', 'f_amount', 'view', 'all', 'sort', 'dir', 'page']
    && $definition->sorts() === ['number', 'date', 'name', 'amount'] && $definition->descendingFirst('number') && !$definition->descendingFirst('name'));

echo "B. The state out of the address\n";
$s = $definition->read([]);
check('B1 nothing given: the default sort in its first direction, page 1, the extras at their default, nothing active',
    $s->sort === 'number' && $s->descending && $s->page === 1 && $s->extra('view') === 'invoicing' && !$s->flag('all') && !$s->isActive() && $s->query() === '');
$s = $definition->read(['sort' => 'bogus', 'dir' => 'sideways', 'page' => '-3', 'view' => 'paid', 'all' => 'yes']);
check('B2 unknown sort / dir / page / extra fall back — never a 500, never a guess', $s->sort === 'number' && $s->descending && $s->page === 1 && $s->extra('view') === 'invoicing' && !$s->flag('all'));
$s = $definition->read(['sort' => 'name', 'view' => 'final', 'all' => '1', 'page' => '3']);
check('B3 a known sort starts in ITS first direction (names A–Z), the extras are kept', $s->sort === 'name' && !$s->descending && $s->extra('view') === 'final' && $s->flag('all') && $s->page === 3);
$s = $definition->read(['f_nr' => ' 17 ', 'f_date' => '11.2032', 'f_name' => str_repeat('x', 100), 'f_amount' => "1'250,5"]);
check('B4 values are trimmed, cut to 80, parsed by the column: 17, the month range, the text, the decimal',
    $s->parsed('f_nr') === 17 && $s->parsed('f_date') === ['2032-11-01', '2032-11-30'] && $s->parsed('f_name') === str_repeat('x', 80) && $s->value('f_name') === str_repeat('x', 80)
    && $s->parsed('f_amount') === '1250.50' && $s->isActive() && !$s->isInvalid('f_nr'));
$s = $definition->read(['f_nr' => '17a', 'f_date' => '31.02.2032', 'f_amount' => '99999999999999999999']);
check('B5 an unreadable value is INVALID — kept for the field, not searched; a 20-digit amount is invalid, not an overflow',
    $s->isInvalid('f_nr') && $s->isInvalid('f_date') && $s->isInvalid('f_amount') && $s->parsed('f_nr') === null && $s->value('f_nr') === '17a' && $s->isActive());
check('B6 the parsers alone: a day, an ISO day, a year; a bad month, a bad day, a word → null; integer digits only; amount shapes',
    Parsers::dateRange()('15.11.2032') === ['2032-11-15', '2032-11-15'] && Parsers::dateRange()('2032-11-15') === ['2032-11-15', '2032-11-15'] && Parsers::dateRange()('2032') === ['2032-01-01', '2032-12-31']
    && Parsers::dateRange()('13.2032') === null && Parsers::dateRange()('2032-02-30') === null && Parsers::dateRange()('heute') === null
    && Parsers::integer(3)('1234') === null && Parsers::integer(3)('123') === 123 && Parsers::integer()('1.5') === null
    && Parsers::amount('CHF')('-30') === '-30.00' && Parsers::amount('CHF')('1 234.5') === '1234.50' && Parsers::amount('CHF')('1.234') === null && Parsers::amount('CHF')('abc') === null);

echo "C. The links: the state travels, defaults stay out, a change starts on page 1\n";
$s = $definition->read(['f_name' => 'Müller', 'view' => 'final', 'sort' => 'date', 'dir' => 'asc', 'page' => '2']);
check('C1 query() reproduces the state without defaults; page is kept only when it is the change',
    $s->query(['page' => 3]) === 'f_name=M%C3%BCller&view=final&sort=date&dir=asc&page=3'
    && $s->query() === 'f_name=M%C3%BCller&view=final&sort=date&dir=asc'
    && $s->query(['view' => 'credit']) === 'f_name=M%C3%BCller&view=credit&sort=date&dir=asc');
check('C2 null / false / \'\' remove a key, true is 1; a default extra or sort or direction is left out',
    $s->query(['f_name' => null, 'all' => true]) === 'view=final&all=1&sort=date&dir=asc'
    && $s->query(['view' => 'invoicing', 'sort' => 'number', 'dir' => 'desc']) === 'f_name=M%C3%BCller'
    && $s->query(['sort' => 'name', 'dir' => 'asc']) === 'f_name=M%C3%BCller&view=final&sort=name');
check('C3 the sort link: the current column flips, another starts in its first direction; «Zurücksetzen» drops every field AND the sort, keeps the extras (owner 2026-10-16)',
    $s->sortQuery('date') === 'f_name=M%C3%BCller&view=final&sort=date' && $s->sortQuery('amount') === 'f_name=M%C3%BCller&view=final&sort=amount'
    && $s->sortQuery('name') === 'f_name=M%C3%BCller&view=final&sort=name' && $s->defaultQuery() === 'view=final'
    && $s->isChanged() && !$definition->read([])->isChanged() && !$definition->read(['view' => 'final'])->isChanged()
    && $definition->read(['sort' => 'name'])->isChanged() && $definition->read(['f_name' => 'x'])->isChanged()
    && $s->sortDirection('date') === 'asc' && $s->sortDirection('name') === null);
check('C4 the hidden state of the search form: the non-default extras, sort and direction — never a field, never the page',
    $s->hiddenState() === ['view' => 'final', 'sort' => 'date', 'dir' => 'asc'] && $definition->read([])->hiddenState() === []
    && $definition->read(['sort' => 'name', 'dir' => 'desc'])->hiddenState() === ['sort' => 'name', 'dir' => 'desc']);
check('C5 paging() clamps the page into the count and offsets by the page size', $s->paging(120)->page === 2 && $s->paging(120)->offset() === 50 && $s->paging(10)->page === 1 && $s->paging(10)->isBeyondLast());
$req = new class { public function getGetParameter(string $k): mixed { return ['f_nr' => '5', 'sort' => 'amount', 'all' => '1'][$k] ?? null; } };
check('C6 readRequest() reads every query key through getGetParameter() (Rule 4); isFetch() without getMode() is false',
    ($r = $definition->readRequest($req))->parsed('f_nr') === 5 && $r->sort === 'amount' && $r->flag('all') && !ListDefinition::isFetch($req));
$batchList = new ListDefinition('mail-find', $columns(), 'number', 50, ['view' => ['queued', 'all'], 'batch' => '/^[0-9a-f]{32}$/']);
$batch     = str_repeat('ab', 16);
$bs        = $batchList->read(['batch' => $batch, 'view' => 'all']);
check('C7 a PATTERN extra (owner 2026-10-23, the outbox batch): a matching value narrows and travels in every link and the hidden state, its default is \'\' (left out); a value off the pattern falls back to \'\'; a pattern matching \'\' or an invalid regex is refused',
    $bs->extra('batch') === $batch && $bs->query() === 'view=all&batch=' . $batch && $bs->hiddenState() === ['view' => 'all', 'batch' => $batch]
    && $bs->query(['batch' => null]) === 'view=all' && $bs->defaultQuery() === 'view=all&batch=' . $batch
    && $batchList->read(['batch' => 'x' . $batch])->extra('batch') === '' && $batchList->read(['batch' => ['a']])->extra('batch') === '' && $batchList->read([])->query() === ''
    && $batchList->extraDefault('batch') === '' && $batchList->acceptsExtra('batch', $batch) && !$batchList->acceptsExtra('batch', 'zz')
    && throws(fn() => new ListDefinition('x', $columns(), 'number', 50, ['batch' => '/^.*$/']), \InvalidArgumentException::class)
    && throws(fn() => new ListDefinition('x', $columns(), 'number', 50, ['batch' => '/[/']), \InvalidArgumentException::class));

echo "D. The partials: one head cell per column, the inputs of the form, the find form\n";
$renderer = new TemplateRenderer('Z77\\Shared');
$s    = $definition->read(['f_name' => 'Müller', 'f_nr' => 'x', 'sort' => 'date', 'view' => 'final']);
$head = $renderer->partial('partials/listHead', ['definition' => $definition, 'state' => $s, 'action' => '/backend/x/list', 'keep' => ['mode' => 'sammel']]);
check('D1 the head: the slot with its aria-label, four find cells each with a pop-up (button = the input id, the labelled field and «Suchen» of the form), the plain column with no input, in column order',
    substr_count($head, 'class="be-list__col') === 6 && str_contains($head, 'aria-label="Status"') && substr_count($head, 'be-list__find-input"') === 4
    && substr_count($head, 'form="doc-find"') === 8 && substr_count($head, ' popover>') === 4
    && str_contains($head, 'id="doc-find-f_nr" popovertarget="doc-find-f_nr-pop"') && str_contains($head, 'id="doc-find-f_nr-pop" popover')
    && str_contains($head, 'for="doc-find-f_nr-value">Nr. suchen</label>') && str_contains($head, 'id="doc-find-f_nr-value"') && str_contains($head, '>Fällig<') && !str_contains($head, 'name="f_due"')
    && strpos($head, 'Nr.') < strpos($head, 'Datum') && strpos($head, 'Datum') < strpos($head, 'Name') && strpos($head, 'Fällig') < strpos($head, 'Betrag'));
check('D2 the sort links carry the state and the keep, the sorted column says its direction, the others offer theirs; the find marks active and invalid; priorities and inputmode are on',
    str_contains($head, 'href="/backend/x/list?mode=sammel&amp;f_nr=x&amp;f_name=M%C3%BCller&amp;view=final&amp;sort=date&amp;dir=asc"') && str_contains($head, 'data-sort="desc">Datum</a>')
    && str_contains($head, 'data-sort>Nr.</a>') && str_contains($head, 'be-list__find--active') && str_contains($head, 'be-list__find--invalid') && str_contains($head, 'aria-invalid="true"') && str_contains($head, 'value="Müller"')
    && str_contains($head, '<label for="doc-find-f_name" class="be-list__find-value" title="Name: Müller">Müller</label>')
    && str_contains($head, 'data-priority="3"') && str_contains($head, 'data-priority="2"') && str_contains($head, 'inputmode="decimal"') && str_contains($head, 'data-fetch-region-link'));
$find = $renderer->partial('partials/listFind', ['definition' => $definition, 'state' => $s, 'action' => '/backend/x/list', 'keep' => ['mode' => 'sammel']]);
check('D3 the find form: GET to the list, the id the inputs name, the keep and the non-default state hidden (a sort in its first direction carries no dir), no field, the region form marker',
    str_contains($find, '<form id="doc-find" method="get" action="/backend/x/list" role="search" data-fetch-region-form>')
    && str_contains($find, 'name="mode" value="sammel"') && str_contains($find, 'name="view" value="final"') && str_contains($find, 'name="sort" value="date"') && !str_contains($find, 'name="dir"')
    && !str_contains($find, 'name="f_name"') && !str_contains($find, 'name="page"') && str_contains($find, 'be-list__find-submit'));
check('D4 no script, no inline handler in either partial (Rule 7)', !preg_match('/<script|\son[a-z]+\s*=/i', $head . $find));
$reset = $renderer->partial('partials/listReset', ['state' => $s, 'action' => '/backend/x/list', 'keep' => ['mode' => 'sammel']]);
check('D5 «Zurücksetzen»: one region link to the list with the keep and the extras, no field, no sort; nothing at the default state (owner 2026-10-16)',
    str_contains($reset, 'href="/backend/x/list?mode=sammel&amp;view=final"') && str_contains($reset, 'data-fetch-region-link') && str_contains($reset, '>Zurücksetzen</a>')
    && trim($renderer->partial('partials/listReset', ['state' => $definition->read([]), 'action' => '/backend/x/list'])) === ''
    && !preg_match('/<script|\son[a-z]+\s*=/i', $reset));
$selDef  = new ListDefinition('sel-find', [Column::checkAll('sel-form'), ...$columns()], 'number', 50);
$selHead = $renderer->partial('partials/listHead', ['definition' => $selDef, 'state' => $selDef->read([]), 'action' => '/backend/x/list']);
check('D6 a selection column (owner 2026-11-16): its head is «alle» for the rows of its form — a checkbox `data-check-all`, its label rendered hidden (core.js reveals it), no name (never sent), first in the head; a form id that is no kebab-case is refused',
    str_contains($selHead, '<label class="be-choice" title="Alle auswählen" hidden><input type="checkbox" class="be-choice__input" data-check-all="sel-form" aria-label="Alle auswählen"></label>')
    && strpos($selHead, 'data-check-all') < strpos($selHead, 'aria-label="Status"') && substr_count($selHead, 'class="be-list__col') === 7
    && !preg_match('/data-check-all="[^"]*"[^>]*\sname=/', $selHead)
    && throws(fn() => Column::checkAll('Sel Form'), \InvalidArgumentException::class) && Column::checkAll('sel-form')->isSlot());
$saveHead = $renderer->partial('partials/listHead', ['definition' => $selDef, 'state' => $selDef->read([]), 'action' => '/backend/x/list', 'checkAll' => ['post' => '/backend/x/all?id=1&f_name=a', 'more' => [3, 2], 'title' => 'Alle (alle Seiten)']]);
$waitHead = $renderer->partial('partials/listHead', ['definition' => $selDef, 'state' => $selDef->read([]), 'action' => '/backend/x/list', 'checkAll' => ['disabled' => true, 'title' => 'Erst nach «Speichern»']]);
check('D7 a SAVING selection head (opt-in `checkAll`, owner 2026-12-09 — the newsletter\'s recipients): `data-check-all-post` (the url, escaped), `data-check-all-more` «on off» of the other pages, its own title; waiting: disabled with the reason, no post url; still no name',
    str_contains($saveHead, '<label class="be-choice" title="Alle (alle Seiten)" hidden><input type="checkbox" class="be-choice__input" data-check-all="sel-form" data-check-all-post="/backend/x/all?id=1&amp;f_name=a" data-check-all-more="3 2" aria-label="Alle auswählen"></label>')
    && str_contains($waitHead, '<label class="be-choice" title="Erst nach «Speichern»" hidden><input type="checkbox" class="be-choice__input" data-check-all="sel-form" aria-label="Alle auswählen" disabled></label>')
    && !preg_match('/data-check-all="[^"]*"[^>]*\sname=/', $saveHead . $waitHead));

echo "E. The column chooser «Spalten» (table rule 7, list-columns-bauplan C1)\n";
$choiceCols = static fn() => [
    Column::slot('Aktionen'),
    Column::plain('Status', '6rem', id: 'status'),
    Column::search('f_nr', 'Nr.', '5rem', 'number', Parsers::integer(9), numeric: true, descendingFirst: true, fixed: true),
    Column::search('f_date', 'Datum', '6.5rem', 'date', Parsers::dateRange(), priority: '3', descendingFirst: true),
    Column::search('f_name', 'Name', 'minmax(10rem, 2fr)', 'name', Parsers::text(), fixed: true),
    Column::plain('Bezahlt', '7rem', numeric: true, priority: '2', id: 'settled'),
    Column::search('f_due', 'Fällig', '6.5rem', 'due', Parsers::dateRange()),
    Column::search('f_amount', 'Betrag', '8rem', 'amount', Parsers::amount('CHF'), numeric: true, descendingFirst: true),
];
$cd = new ListDefinition('op-find', $choiceCols(), 'due', 50, ['view' => ['open', 'all']]);
$cc = $cd->declared();
check('E1 a column\'s id: a search column\'s is its key, a plain column\'s its own (never `f_…`), a slot has none; ids are unique and shaped [a-z][a-z0-9_]{0,39}; choosable = an id, no slot, not fixed',
    $cc[3]->id === 'f_date' && $cc[1]->id === 'status' && $cc[0]->id === null && Column::plain('X', '5rem')->id === null
    && $cc[3]->isChoosable() && $cc[1]->isChoosable() && !$cc[0]->isChoosable() && !$cc[2]->isChoosable() && $cc[2]->fixed && !Column::plain('X', '5rem')->isChoosable()
    && throws(fn() => Column::plain('X', '5rem', id: 'f_x'), \InvalidArgumentException::class)
    && throws(fn() => Column::plain('X', '5rem', id: 'Bad-Id'), \InvalidArgumentException::class)
    && throws(fn() => Column::plain('X', '5rem', id: str_repeat('a', 41)), \InvalidArgumentException::class)
    && throws(fn() => new ListDefinition('x', [...$choiceCols(), Column::plain('Y', '5rem', id: 'status')], 'due', 50), \InvalidArgumentException::class)
    && !$cd->isChosen() && $cd->shows('f_date') && $cd->columns() === $cc);
check('E1b a column id is never an extra\'s key or a reserved one (list-columns-bauplan C2): hiding the column drops its id from the address (`returnPath()`), so an id `view` / `group` / `page` would drop the list\'s filter or page — refused when the list is declared',
    throws(fn() => new ListDefinition('x', [...$choiceCols(), Column::plain('Y', '5rem', id: 'view')], 'due', 50, ['view' => ['open', 'all']]), \InvalidArgumentException::class)
    && throws(fn() => new ListDefinition('x', [...$choiceCols(), Column::plain('Y', '5rem', id: 'page')], 'due', 50), \InvalidArgumentException::class)
    && (new ListDefinition('x', [...$choiceCols(), Column::plain('Y', '5rem', id: 'group_path')], 'due', 50, ['group' => ['', '1']]))->shows('group_path'));
$ch = $cd->withHidden(['f_date', 'settled', 'f_due', 'f_nr', 'nope']);
check('E2 withHidden(): a copy without the hidden CHOOSABLE columns — columns, tracks, search keys and sorts follow; the DEFAULT sort survives its hidden column; an unknown id and a fixed id are ignored; shows() is false only for a hidden one (an undeclared id answers true); the original is untouched',
    array_map(fn($c) => $c->id, $ch->columns()) === [null, 'status', 'f_nr', 'f_name', 'f_amount']
    && $ch->tracks() === ['2rem 6rem 5rem minmax(10rem, 2fr) 8rem', '2rem 6rem 5rem minmax(10rem, 2fr) 8rem', '2rem 6rem 5rem minmax(10rem, 2fr) 8rem']
    && $ch->searchKeys() === ['f_nr', 'f_name', 'f_amount'] && in_array('due', $ch->sorts(), true) && !in_array('date', $ch->sorts(), true) && !$ch->descendingFirst('due')
    && !$ch->shows('f_date') && !$ch->shows('settled') && $ch->shows('f_nr') && $ch->shows('nope') && $ch->shows('status')
    && $ch->isChosen() && count($ch->declared()) === 8 && count($cd->columns()) === 8 && $cd->searchKeys() === ['f_nr', 'f_date', 'f_name', 'f_due', 'f_amount']
    && ($all = $cd->withHidden([]))->isChosen() && $all->columns() === $cc && $all->tracks() === $cd->tracks()
    && $ch->withHidden([])->columns() === $cc);
$cs = $ch->read(['f_date' => '2026', 'f_name' => 'Hof', 'sort' => 'date', 'dir' => 'asc', 'view' => 'all']);
$cdue = $ch->read(['sort' => 'due', 'dir' => 'desc']);
check('E3 read() of the chosen copy: a hidden column\'s search is not read (not active, not in the links) and its sort falls back to the default; the default sort of a hidden column still sorts',
    $cs->value('f_date') === '' && $cs->parsed('f_date') === null && $cs->parsed('f_name') === 'Hof' && $cs->sort === 'due' && !$cs->descending
    && $cs->query() === 'f_name=Hof&view=all' && $cdue->sort === 'due' && $cdue->descending);
$prefs = new UserPreferences(['palette' => 'salbei', 'list_columns' => ['op-find' => ['f_date', 'settled'], 'other' => []]]);
$prefs->setPalette('schwarzweiss');
$prefs->setFontScale(1.1);
$round = new UserPreferences($prefs->toArray());
$capped = new UserPreferences();
for ($i = 0; $i < UserPreferences::LIST_COLUMNS_MAX_LISTS; $i++) { $capped->setHiddenListColumns('list-' . $i, []); }
$lenient = new UserPreferences(['list_columns' => ['Bad_List' => ['a'], 'ok' => ['f_x', 'BAD', 7, 'f_x', 'y'], 'notalist' => 'f_x']]);
check('E4 UserPreferences `list_columns`: no key = no choice (null), `[]` = a choice showing all; an appearance save keeps it (toArray() round trip); null removes it, an empty map is not written; refused: a bad list id, a bad column id, 41 ids, a 101st list (an existing one may still change); read leniently',
    $prefs->hiddenListColumns('op-find') === ['f_date', 'settled'] && $prefs->hiddenListColumns('other') === [] && $prefs->hiddenListColumns('none') === null
    && $round->hiddenListColumns('op-find') === ['f_date', 'settled'] && $round->hiddenListColumns('other') === [] && $round->getPalette() === 'schwarzweiss'
    && (function () use ($round): bool { $round->setHiddenListColumns('op-find', null); $round->setHiddenListColumns('other', null); return $round->hiddenListColumns('op-find') === null && !array_key_exists('list_columns', $round->toArray()); })()
    && throws(fn() => (new UserPreferences())->setHiddenListColumns('Op_Find', []), \InvalidArgumentException::class)
    && throws(fn() => (new UserPreferences())->setHiddenListColumns('op-find', ['f_x', 'Bad']), \InvalidArgumentException::class)
    && throws(fn() => (new UserPreferences())->setHiddenListColumns('op-find', array_map(fn($i) => 'c' . $i, range(1, 41))), \InvalidArgumentException::class)
    && throws(fn() => $capped->setHiddenListColumns('list-new', []), \InvalidArgumentException::class)
    && (function () use ($capped): bool { $capped->setHiddenListColumns('list-0', ['f_x']); return $capped->hiddenListColumns('list-0') === ['f_x']; })()
    && $lenient->hiddenListColumns('Bad_List') === null && $lenient->hiddenListColumns('ok') === ['f_x', 'y'] && $lenient->hiddenListColumns('notalist') === null);
check('E5 ColumnChoice::merge() = (stored − offered) ∪ (offered − show): another view\'s hidden ids stay, a ticked one is shown again, no stored choice starts empty; returnPath(): only below /backend/ (else /backend/), a newly hidden column loses its search, and its sort when the list was sorted by it',
    ColumnChoice::merge(['f_paid', 'f_date'], ['f_date', 'settled', 'f_due'], ['f_date']) === ['f_paid', 'settled', 'f_due']
    && ColumnChoice::merge(null, ['a', 'b'], ['a', 'b']) === [] && ColumnChoice::merge(['a'], ['a', 'b'], ['a', 'b', 'zz']) === []
    && ColumnChoice::returnPath('https://evil.example/backend/') === '/backend/' && ColumnChoice::returnPath('//evil.example/backend/') === '/backend/'
    && ColumnChoice::returnPath('/backend\\..\\x') === '/backend/' && ColumnChoice::returnPath("/backend/x\r\nSet-Cookie: a") === '/backend/' && ColumnChoice::returnPath(['/backend/']) === '/backend/'
    && ColumnChoice::returnPath('/member/x') === '/backend/' && ColumnChoice::returnPath('/backend/finance/debtor/list') === '/backend/finance/debtor/list'
    && ColumnChoice::returnPath('/backend/x/list?f_date=2026&f_name=Hof&sort=date&dir=asc&view=all', ['f_date'], 'f_date') === '/backend/x/list?f_name=Hof&view=all'
    && ColumnChoice::returnPath('/backend/x/list?f_date=2026&sort=name', ['f_date'], 'f_name') === '/backend/x/list?sort=name'
    && ColumnChoice::returnPath('/backend/x/list?f_date=2026', ['f_date']) === '/backend/x/list');
$noUser = ColumnChoice::apply($cd);
$stubPrefs = new UserPreferences(['list_columns' => ['op-find' => ['f_date']]]);
DI::getInstance()->set('CurrentUserService', fn() => new class($stubPrefs) {
    public function __construct(private UserPreferences $p) {}
    public function getPreferences(): UserPreferences { return $this->p; }
}, true);
DI::getInstance()->set('CsrfService', fn() => new class { public function getToken(): string { return 'tok-list'; } }, true);
$withUser = ColumnChoice::apply($cd);
$otherList = ColumnChoice::apply(new ListDefinition('else-find', $choiceCols(), 'due', 50));
check('E6 ColumnChoice::apply(): without a user service the definition comes back unchanged (a harness, a stateless route); with the user\'s stored choice the chosen copy; a list he chose nothing for stays as declared',
    $noUser === $cd && $withUser->isChosen() && !$withUser->shows('f_date') && $withUser->shows('f_due') && !$otherList->isChosen() && $otherList->shows('f_date'));
$cr  = $cd->read(['f_name' => 'Hof', 'view' => 'all', 'page' => '2']);
$pop = $renderer->partial('partials/listColumns', ['definition' => $cd, 'state' => $cr, 'action' => '/backend/x/list', 'keep' => ['mode' => 'sammel']]);
$crC = $withUser->read(['view' => 'all']);
$popC = $renderer->partial('partials/listColumns', ['definition' => $withUser, 'state' => $crC, 'action' => '/backend/x/list']);
$few = new ListDefinition('few-find', [Column::slot('A'), Column::search('f_nr', 'Nr.', '5rem', 'number', fixed: true), Column::plain('Status', '5rem', id: 'status'), Column::search('f_name', 'Name', '9rem', 'name')], 'number', 50);
check('E7 the partial: the button (popovertarget) and its pop-up (popover) holding a POST form to the shared endpoint with the session\'s CSRF token, the list id, the return path (the list in its state, the page kept, the keep), `sorted`, `offered[]` = every choosable id, one ticked `show[]` per shown choosable column, the fixed ones ticked and disabled (never sent), the slots not listed; «Übernehmen», no «Standard wiederherstellen» and the muted line while no choice is stored; nothing below three choosable columns; no script, no inline handler',
    str_contains($pop, 'popovertarget="op-find-columns"') && str_contains($pop, 'id="op-find-columns" popover')
    && str_contains($pop, '<form method="post" action="/backend/system/system/save-list-columns">') && str_contains($pop, 'name="csrf_token" value="tok-list"')
    && str_contains($pop, 'name="list" value="op-find"') && str_contains($pop, 'name="return" value="/backend/x/list?mode=sammel&amp;f_name=Hof&amp;view=all&amp;page=2"')
    && str_contains($pop, 'name="sorted" value="f_due"')
    && substr_count($pop, 'name="offered[]"') === 5 && substr_count($pop, 'name="show[]"') === 5 && substr_count($pop, ' checked disabled>') === 2
    && !str_contains($pop, 'value="f_nr"') && !str_contains($pop, 'Aktionen') && str_contains($pop, '>Übernehmen</button>') && !str_contains($pop, 'name="reset"')
    && str_contains($pop, 'be-list__columns-note') && preg_match('/>Spalten <span aria-hidden="true">▾<\/span><\/button>/', $pop) === 1
    && strpos($pop, '>Status<') < strpos($pop, '>Nr.<') && strpos($pop, '>Nr.<') < strpos($pop, '>Datum<') && strpos($pop, '>Fällig<') < strpos($pop, '>Betrag<')
    && trim($renderer->partial('partials/listColumns', ['definition' => $few, 'state' => $few->read([]), 'action' => '/backend/x/list'])) === ''
    && !preg_match('/<script|\son[a-z]+\s*=/i', $pop . $popC));
check('E8 with a stored choice: the button counts «Spalten (6 von 7)», the hidden column\'s checkbox is not ticked, «Standard wiederherstellen» is a submit named `reset`, the muted line is gone',
    str_contains($popC, '>Spalten (6 von 7) <span') && preg_match('/name="show\[\]" value="f_date">/', $popC) === 1 && preg_match('/name="show\[\]" value="f_due" checked>/', $popC) === 1
    && str_contains($popC, 'name="reset" value="1">Standard wiederherstellen</button>') && !str_contains($popC, 'be-list__columns-note'));
$leadCols = [Column::plain('Aktiv', '3.5rem'), Column::slot('Bearbeiten'), Column::search('f_nr', 'Nr.', '5rem', 'number', fixed: true), Column::plain('Status', '5rem', id: 'status'), Column::search('f_name', 'Name', '9rem', 'name'), Column::plain('Ort', '6rem', id: 'place')];
$leadDef  = new ListDefinition('lead-find', $leadCols, 'number', 50);
$leadPop  = $renderer->partial('partials/listColumns', ['definition' => $leadDef, 'state' => $leadDef->read([]), 'action' => '/backend/x/list']);
$leadHid  = $leadDef->withHidden(['place']);
$leadPopC = $renderer->partial('partials/listColumns', ['definition' => $leadHid, 'state' => $leadHid->read([]), 'action' => '/backend/x/list']);
check('E8b a titled LEADING cell — the «Aktiv» switch first in the row (table rule 5b, owner 2026-12-08: a plain column with neither an id nor `fixed`) — is no column of the chooser: not listed, not counted («Spalten (3 von 4)»), never hidden; the data columns are listed as before',
    !str_contains($leadPop . $leadPopC, '>Aktiv<') && substr_count($leadPop, ' checked disabled>') === 1 && substr_count($leadPop, 'name="show[]"') === 3
    && strpos($leadPop, '>Nr.<') < strpos($leadPop, '>Status<') && strpos($leadPop, '>Name<') < strpos($leadPop, '>Ort<')
    && str_contains($leadPopC, '>Spalten (3 von 4) <span') && $leadHid->columns()[0]->label === 'Aktiv' && count($leadHid->columns()) === 5);
// The source scan (list-columns-bauplan §5): `{X}Listing::definition()` stays pure, so every place
// that RENDERS a list which offers the chooser must wrap it in `ColumnChoice::apply()` — in the
// list action AND where a single row is rendered alone (a window save's replaceRow / insertRow,
// ADR-047). A forgotten one gives a row with more cells than the head. `->region()` / `::ID` name
// the list only and are allowed bare. A list with a second definition (the Faktura-Journal's
// `postedDefinition()`, C2) is held to the same rule; the list and row TEMPLATES must not build a
// definition of their own either (they render the one handed to them). Stage C3: a list may live
// in a partial or a second template of its controller (`_journal`, `_list`, `closesAndVat`, `journal`,
// `entries`) — every template that renders the chooser is scanned with `listAction` / `_row`; and the
// receipt master data build theirs with `MasterDataListing::templates()` / `::paymentMethods()`.
// The code is read without its comments: a docblock may name `{@see …Listing::definition()}`.
// Stage C4: a controller trait may live one folder deeper (`src/Ui/Subscribers/SubscribersControllerTrait.php`).
// ADR-064 stage 5: the sign-up's own namespace holds its screen (`src/SignUp/Ui/SignUpsControllerTrait.php`, plan S2).
$codeOf   = static fn(string $src): string => implode('', array_map(static fn($t): string => is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t, token_get_all($src)));
$pkgDir   = dirname(__DIR__) . '/packages';
$adopters = [];
// The one named exception: «Buchungen ohne Bewegung» stands inside the Abgleich window and offers no
// «Spalten» (backend-screen.md table rule 7), so its definition is built bare beside the chooser lists
// of the same trait — and its template must not render the chooser.
$windowLists = [
    'ReconcileEntriesListing::definition' => '/module-financial/res/view/templates/Backend/BankMovementController/reconcile.tpl.php',
];
// 2026-12-09: a screen of module-backend itself keeps its templates under `{Group}/{X}Controller/` and
// its logic in the controller `src/Ui/Controllers/{Group}/{X}Controller.php` (backend-screen.md §0) —
// first user the content list «Webseiten › Inhalte».
$ownScreens = glob($pkgDir . '/module-backend/res/view/templates/*/*Controller/*.tpl.php') ?: [];
foreach (array_unique(array_merge(glob($pkgDir . '/*/res/view/templates/Backend/*Controller/*.tpl.php') ?: [], $ownScreens)) as $tpl) {
    if (str_contains((string) file_get_contents($tpl), "partials/listColumns")) {
        $adopters[dirname($tpl)][] = $tpl;
    }
}
$scan    = [];
$paren   = '\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)';
$defCall = '\w+Listing::(?:\w*[dD]efinition|templates|paymentMethods)';
foreach ($adopters as $dir => $listTpls) {
    $controller = basename($dir);
    $package    = dirname($dir, 5);
    $trait      = glob($package . '/src/{Ui/,Ui/*/,SignUp/Ui/}' . $controller . 'Trait.php', GLOB_BRACE)[0]
        ?? glob($package . '/src/Ui/Controllers/*/' . $controller . '.php')[0] ?? null;
    $src        = $trait !== null ? $codeOf((string) file_get_contents($trait)) : '';
    $strip      = ['/ColumnChoice::apply\(\s*' . $defCall . $paren . '\s*\)/', '/' . $defCall . $paren . '\s*->\s*region\(\)/',
        '/\b(?:' . implode('|', array_keys($windowLists)) . ')' . $paren . '/'];
    $bare       = preg_replace($strip, '', $src);
    $rows       = implode('', array_map(static fn(string $f): string => $codeOf((string) file_get_contents($f)), array_unique([...$listTpls, ...(glob($dir . '/{listAction,_row}.tpl.php', GLOB_BRACE) ?: [])])));
    $scan[$controller] = $trait !== null && str_contains($src, 'ColumnChoice::apply(') && !preg_match('/' . $defCall . '\(/', (string) $bare)
        && str_contains($rows, '->shows(') && !preg_match('/' . $defCall . '\(/', (string) preg_replace($strip, '', $rows));
}
check('E9 the source scan: every list that renders `partials/listColumns` builds its definition through `ColumnChoice::apply()` in its controller trait — no bare `{X}Listing::definition(` / `::postedDefinition(` / `::intakeDefinition(` / `MasterDataListing::templates(` / `::paymentMethods(` left (also not where a single row is rendered alone, nor in its list / row templates), `->region()` excepted — and wraps its cells in `shows()`; among them the debtor open items (stage C1), the documents, the Faktura-Journal, the orders, the order statuses and the articles (stage C2), the creditors, the creditor journal, the bank accounts and movements, the camt.054 messages with their payments, the change log with its closes and VAT, the journal report, the VAT return entries, the receipt journal, the receipt templates and the payment methods (stage C3), the contacts, the outbox, the newsletters, the subscribers with their Sperrliste and the app users (stage C4), the debtor master data, the form log and the member accounts (2026-12-20) — the contents (Webseiten › Inhalte) left the chooser on 2026-12-10: their cards offer no «Spalten» (K9); the one exception by name, the Abgleich (a list inside a window), is built bare and renders no chooser',
    array_diff(['DebtorController', 'InvoiceController', 'InvoiceJournalController', 'OrderController', 'OrderStatusController', 'ArticleController',
        'CreditorProfileController', 'CreditorJournalController', 'BankAccountController', 'BankMovementController', 'ChangeLogController', 'ReportController',
        'BankImportController', 'VatReturnController', 'ReceiptJournalController', 'ReceiptTemplateController', 'PaymentMethodController',
        'ContactController', 'OutboxController', 'NewsletterController', 'SubscribersController', 'SignUpsController', 'ApiAppUserController', 'DebtorProfileController', 'FormLogController', 'AccountsController'], array_keys($scan)) === []
    && !in_array(false, $scan, true) && !isset($scan['ContentController'])
    && array_filter($windowLists, static fn(string $tpl): bool => str_contains((string) file_get_contents($pkgDir . $tpl), 'partials/listColumns')) === []);
echo "  (lists with the chooser: " . implode(', ', array_keys($scan)) . ")\n";

// ── F. a column OFF BY DEFAULT (owner 2026-12-09: the contact list's «Gruppen», the contributed «Kd-Nr.») ──
echo "F. A column off by default (Column::offByDefault, list_columns_shown)\n";
$optCols = static fn(): array => [
    Column::slot('Status'),
    Column::search('f_nr', 'Nr.', '5rem', 'number', Parsers::integer(9), numeric: true, descendingFirst: true, fixed: true),
    Column::search('f_date', 'Datum', '6.5rem', 'date', Parsers::dateRange()),
    Column::search('f_name', 'Name', '9rem', 'name', Parsers::text()),
    Column::search('f_extra', 'Extra', '6rem', 'extra', Parsers::integer(9), numeric: true, descendingFirst: true, offByDefault: true),
    Column::plain('Gruppen', '7rem', id: 'groups', offByDefault: true),
];
$od = new ListDefinition('opt-find', $optCols(), 'number', 50);
check('F1 off by default: only a choosable column (an id, not fixed — else refused); the definition as declared leaves it out — columns(), search keys, sorts and tracks without it, shows() false, declared() with it, not chosen; its search and sort are not read',
    throws(fn() => Column::search('f_x', 'X', '5rem', fixed: true, offByDefault: true), \InvalidArgumentException::class)
    && throws(fn() => Column::plain('X', '5rem', offByDefault: true), \InvalidArgumentException::class)
    && array_map(fn($c) => $c->id, $od->columns()) === [null, 'f_nr', 'f_date', 'f_name'] && count($od->declared()) === 6
    && $od->searchKeys() === ['f_nr', 'f_date', 'f_name'] && $od->sorts() === ['number', 'date', 'name'] && $od->tracks()[0] === '2rem 5rem 6.5rem 9rem'
    && !$od->shows('f_extra') && !$od->shows('groups') && $od->shows('f_date') && !$od->isChosen()
    && $od->read(['f_extra' => '7', 'sort' => 'extra'])->parsed('f_extra') === null && $od->read(['sort' => 'extra'])->sort === 'number');
$oShown = $od->withHidden(['f_date'], ['f_extra', 'f_name']);
$oBoth  = $od->withHidden(['f_extra'], ['f_extra']);
check('F2 withHidden($ids, $shown): a choice shows an optional column only when $shown names it — then its search and sort are read; hidden wins over shown; $shown naming a column of the default set changes nothing; a choice without $shown keeps it hidden',
    array_map(fn($c) => $c->id, $oShown->columns()) === [null, 'f_nr', 'f_name', 'f_extra'] && $oShown->shows('f_extra') && !$oShown->shows('groups') && !$oShown->shows('f_date')
    && $oShown->read(['f_extra' => '7', 'sort' => 'extra'])->parsed('f_extra') === 7 && $oShown->read(['sort' => 'extra'])->sort === 'extra' && $oShown->descendingFirst('extra')
    && !$oBoth->shows('f_extra') && $oBoth->isChosen() && $od->withHidden([])->shows('f_name') && !$od->withHidden([])->shows('f_extra') && $od->withHidden([])->isChosen());
$oPrefs = new UserPreferences(['list_columns' => ['opt-find' => ['f_date']], 'list_columns_shown' => ['opt-find' => ['f_extra', 'BAD', 'f_extra'], 'orphan' => ['f_extra']]]);
$oRound = new UserPreferences($oPrefs->toArray());
check('F3 UserPreferences `list_columns_shown`: read leniently and only beside a choice (an orphan list is dropped); setHiddenListColumns($id, $hidden, $shown) stores both, `[]` shown is not written, null removes both; toArray() round trip keeps it; a bad shown id is refused',
    $oPrefs->shownListColumns('opt-find') === ['f_extra'] && $oPrefs->shownListColumns('orphan') === [] && $oPrefs->shownListColumns('none') === []
    && $oRound->shownListColumns('opt-find') === ['f_extra'] && $oRound->hiddenListColumns('opt-find') === ['f_date'] && !isset($oRound->toArray()['list_columns_shown']['orphan'])
    && (function (): bool {
        $p = new UserPreferences();
        $p->setHiddenListColumns('opt-find', [], ['groups']);
        $stored = $p->toArray();
        $p->setHiddenListColumns('opt-find', ['f_date']);
        $none = !array_key_exists('list_columns_shown', $p->toArray());
        $p->setHiddenListColumns('opt-find', [], ['groups']);
        $p->setHiddenListColumns('opt-find', null);
        return ($stored['list_columns_shown'] ?? null) === ['opt-find' => ['groups']] && ($stored['list_columns'] ?? null) === ['opt-find' => []]
            && $none && $p->hiddenListColumns('opt-find') === null && $p->shownListColumns('opt-find') === [] && $p->toArray() === (new UserPreferences())->toArray();
    })()
    && throws(fn() => (new UserPreferences())->setHiddenListColumns('opt-find', [], ['Bad']), \InvalidArgumentException::class));
check('F4 the endpoint\'s rules with `optional[]`: merge() never stores an optional column as hidden (unticked it is simply not shown), mergeShown() = (stored − offered) ∪ (optional ∩ show) — another view\'s shown ids stay, an unticked one goes',
    ColumnChoice::merge(null, ['f_date', 'f_extra', 'groups'], ['f_date'], ['f_extra', 'groups']) === []
    && ColumnChoice::merge(['f_paid'], ['f_date', 'f_extra'], ['f_extra'], ['f_extra']) === ['f_paid', 'f_date']
    && ColumnChoice::mergeShown([], ['f_date', 'f_extra', 'groups'], ['f_date', 'f_extra'], ['f_extra', 'groups']) === ['f_extra']
    && ColumnChoice::mergeShown(['other', 'f_extra'], ['f_date', 'f_extra'], ['f_date'], ['f_extra']) === ['other']
    && ColumnChoice::mergeShown([], ['f_date'], ['f_date', 'f_extra'], ['f_extra']) === []);
$oPop   = $renderer->partial('partials/listColumns', ['definition' => $od, 'state' => $od->read([]), 'action' => '/backend/x/list']);
$stubPrefs->setHiddenListColumns('opt-find', [], ['groups']);
$oApply = ColumnChoice::apply($od);
$oPopC  = $renderer->partial('partials/listColumns', ['definition' => $oApply, 'state' => $oApply->read([]), 'action' => '/backend/x/list']);
$oSys   = (string) file_get_contents(dirname(__DIR__) . '/packages/module-backend/src/Ui/Controllers/System/SystemController.php');
check('F5 ColumnChoice::apply() hands the stored shown set (Gruppen shown, Extra still off); the partial offers an optional column as `optional[]` beside `offered[]`, unticked while not shown, and counts it hidden also WITHOUT a choice («Spalten (3 von 5)»); the endpoint reads `optional[]` and stores both sets',
    $oApply->isChosen() && $oApply->shows('groups') && !$oApply->shows('f_extra')
    && substr_count($oPop, 'name="optional[]"') === 2 && str_contains($oPop, 'name="optional[]" value="f_extra"') && str_contains($oPop, 'name="optional[]" value="groups"')
    && preg_match('/name="show\[\]" value="f_extra">/', $oPop) === 1 && preg_match('/name="show\[\]" value="f_date" checked>/', $oPop) === 1
    && str_contains($oPop, '>Spalten (3 von 5) <span') && !str_contains($oPop, 'name="reset"')
    && preg_match('/name="show\[\]" value="groups" checked>/', $oPopC) === 1 && str_contains($oPopC, '>Spalten (4 von 5) <span')
    && str_contains($oSys, "getPostParameter('optional')") && str_contains($oSys, 'ColumnChoice::mergeShown(') && str_contains($oSys, '$prefs->setHiddenListColumns($listId, $merged, $shown);'));

echo "G. The card list (CardList, ManualOrder — owner 2026-12-10, board «Inhalte-Karten»)\n";
$O = \Z77\Shared\Listing\ManualOrder::class;
$C = \Z77\Shared\Listing\CardList::class;
$byKey = static fn(string $k): string => $k;
check('G1 ManualOrder::sort(): entries without a position (0 or none) first, in the order handed in (the fallback, e.g. by title); then by position; ties keep the handed order',
    $O::sort(['c', 'a', 'b', 'd'], $byKey, ['a' => 2, 'b' => 1]) === ['c', 'd', 'b', 'a']
    && $O::sort(['x', 'y'], $byKey, []) === ['x', 'y'] && $O::sort(['x', 'y', 'z'], $byKey, ['x' => 3, 'y' => 3, 'z' => -4]) === ['z', 'x', 'y']);
check('G2 ManualOrder::move() by neighbour: before / after the target; null for an unknown key or target, the same entry, another place word',
    $O::move(['a', 'b', 'c'], 'c', 'a', 'before') === ['c', 'a', 'b'] && $O::move(['a', 'b', 'c'], 'a', 'c', 'after') === ['b', 'c', 'a']
    && $O::move(['a', 'b', 'c'], 'a', 'b', 'after') === ['b', 'a', 'c'] && $O::move(['a', 'b', 'c'], 'c', 'b', 'before') === ['a', 'c', 'b']
    && $O::move(['a', 'b'], 'x', 'a', 'before') === null && $O::move(['a', 'b'], 'a', 'x', 'before') === null
    && $O::move(['a', 'b'], 'a', 'a', 'before') === null && $O::move(['a', 'b'], 'a', 'b', 'top') === null);
check('G3 ManualOrder::neighbours() (the ⋮ «Nach oben» / «Nach unten»): none above the first, none below the last, none for a key not shown; dense() writes 1…n once per key; end() is after the highest (1 in an empty group)',
    $O::neighbours(['a', 'b', 'c'], 'a') === [null, 'b'] && $O::neighbours(['a', 'b', 'c'], 'c') === ['b', null]
    && $O::neighbours(['a', 'b', 'c'], 'b') === ['a', 'c'] && $O::neighbours(['a'], 'x') === [null, null]
    && $O::dense(['b', 'a', 'b']) === ['b' => 1, 'a' => 2] && $O::end([]) === 1 && $O::end([0, 4, 2]) === 5);
$cardDef = new ListDefinition('cards-find', [
    Column::plain('Aktiv', '3.5rem'), Column::slot('Aktionen', '1.6rem'),
    Column::search('f_title', 'Titel', 'minmax(9rem, 2fr)', 'order', Parsers::text(), fixed: true),
    Column::plain('Geändert', '8.5rem', priority: '2', id: 'changed'),
], 'order', 10000);
check('G4 CardList: a card key is a group key or «~» (the cards without a group); the fold address carries list and card in the query; a card\'s DOM address; the grip\'s track leads the full and the middle track list, never the phone\'s; no folded card without a user service',
    preg_match($C::CARD_KEY, $C::NO_GROUP) === 1 && preg_match($C::CARD_KEY, 'pages') === 1 && preg_match($C::CARD_KEY, 'a b') === 0 && preg_match($C::CARD_KEY, '') === 0
    && $C::foldUrl('cards-find', 'pages') === '/backend/system/system/fold-card?list=cards-find&card=pages'
    && $C::target('cards-find', '~') === '[data-card="cards-find:~"]'
    && $C::style($cardDef, true) === '--be-list-cols: 1.5rem 3.5rem 1.6rem minmax(9rem, 2fr) 8.5rem; --be-list-cols-sm: 1.5rem 3.5rem 1.6rem minmax(9rem, 2fr) 8.5rem; --be-list-cols-xs: 3.5rem 1.6rem minmax(9rem, 2fr)'
    && $C::style($cardDef, false) === $cardDef->style()
    && $C::folded('cards-find') === []);
$fp = new UserPreferences(['card_folds' => ['content-cards' => ['mails', 'BAD KEY', 7, 'mails', '~'], 'Bad_List' => ['a'], 'x' => 'notalist']]);
$fp->setCardFolded('content-cards', 'legal', true);
$fp->setCardFolded('content-cards', 'mails', false);
$fp->setCardFolded('other-cards', 'a', true);
$fp->setCardFolded('other-cards', 'a', false);
$fRound = new UserPreferences($fp->toArray());
$fRefused = static function (string $list, string $card): bool {
    try { (new UserPreferences())->setCardFolded($list, $card, true); } catch (\InvalidArgumentException) { return true; }
    return false;
};
check('G5 UserPreferences `card_folds` (K11): list id → the FOLDED card keys only; read leniently (bad keys, a bad list id, a non-list dropped, each key once); opening the last folded card removes the list; a round trip through toArray(); refused: a list id not kebab-case, a card key off the shape; nothing written without a fold',
    $fp->foldedCards('content-cards') === ['~', 'legal'] && $fp->foldedCards('other-cards') === [] && $fp->foldedCards('Bad_List') === []
    && $fp->toArray()['card_folds'] === ['content-cards' => ['~', 'legal']] && $fRound->foldedCards('content-cards') === ['~', 'legal']
    && $fRefused('Bad_List', 'a') && $fRefused('ok-list', 'a b') && $fRefused('ok-list', '')
    && !array_key_exists('card_folds', (new UserPreferences())->toArray()));
$grip = $renderer->partial('partials/cardGrip', ['id' => 'content-cards-grip-home', 'label' => 'Start <seite>']);
check('G6 the grip partial (K5): the first leading cell, a button rendered hidden (core.js reveals it), data-row-grip, its id for the focus after a redraw, the name escaped, Alt+arrow named',
    str_contains($grip, '<span class="be-list__cell be-cards__grip-cell"><button type="button" class="be-rows__grip be-cards__grip" id="content-cards-grip-home" data-row-grip hidden')
    && str_contains($grip, 'aria-label="«Start &lt;seite&gt;» verschieben (ziehen oder Alt+Pfeil auf / ab)"') && str_contains($grip, '>⠿</button>'));

// ── H. the selection window (`ListPicker`, partials/listPicker — owner 2026-12-19) ──

echo "H. The selection window (ListPicker, partials/listPicker — owner 2026-12-19)\n";
$pkDef = new ListDefinition('thing-pick', [
    Column::slot('Übernehmen'),
    Column::search('f_name', 'Name', '9rem', 'name', Parsers::text()),
    Column::search('f_city', 'Ort', '7rem', 'city', Parsers::text(), priority: '2'),
    Column::plain('Preis', '6rem', numeric: true),
], 'name', 2, ['group' => ['', '3']]);
$pkAsk  = static fn(array $query): object => new class($query) {
    public function __construct(private array $query) {}
    public function getGetParameter(string $key): mixed { return $this->query[$key] ?? null; }
};
$pkSeen = [];
$pkRead = static function (array $query, int $total, bool $quick = false) use ($pkDef, $pkAsk, &$pkSeen): ListPicker {
    $pkSeen = [];
    return ListPicker::read($pkDef, $pkAsk($query),
        static function ($state, string $text) use (&$pkSeen): object { $pkSeen['search'] = [$state->parsed('f_name'), $state->sort, $text]; return (object) ['text' => $text]; },
        static function (object $search) use ($total, &$pkSeen): int { $pkSeen['count'] = $search; return $total; },
        static function (object $search, int $offset, int $limit) use (&$pkSeen): array { $pkSeen['rows'] = [$search, $offset, $limit]; return [['id' => 5, 'name' => 'A & B'], ['id' => 6, 'name' => 'C']]; },
        quick: $quick);
};
$pk = $pkRead(['f_name' => 'a', 'sort' => 'city', 'page' => '9', 'q' => '  x y '], 5, true);
check('H1 ListPicker::read(): the state and the quick search build ONE search object; count and rows get that object; the page is clamped into the count; no match asks for no rows; without a quick field `q` is ignored and null',
    $pkSeen['search'] === ['a', 'city', 'x y'] && $pkSeen['count'] === $pkSeen['rows'][0] && array_slice($pkSeen['rows'], 1) === [4, 2] && $pk->paging->page === 3 && $pk->quick === 'x y' && count($pk->rows) === 2
    && $pkRead(['f_name' => 'zzz'], 0)->rows === [] && !isset($pkSeen['rows'])
    && $pkRead(['q' => 'x'], 5)->quick === null && $pkSeen['search'][2] === '' && ListPicker::quickText(['x']) === '' && mb_strlen(ListPicker::quickText(str_repeat('ü', 300))) === ListPicker::QUICK_LENGTH);
check('H2 searched / changed: a column search or the quick search; changed also by another sort, never by a filter or the page; keep() and url() carry the quick search beside the state, in front the window\'s own keys',
    $pk->isSearched() && $pkRead(['q' => 'x'], 5, true)->isSearched() && $pkRead(['q' => 'x'], 5, true)->isChanged() && !$pkRead(['sort' => 'city'], 5, true)->isSearched() && $pkRead(['sort' => 'city'], 5, true)->isChanged()
    && !$pkRead(['group' => '3', 'page' => '2'], 5, true)->isChanged()
    && $pk->keep(['_origin' => 'window:2']) === ['_origin' => 'window:2', 'q' => 'x y'] && $pkRead([], 5, true)->keep(['a' => 'b']) === ['a' => 'b']
    && $pk->url('/p/pick', ['_origin' => 'window:2'], ['page' => 2]) === '/p/pick?_origin=window%3A2&q=x+y&f_name=a&sort=city&page=2' && $pkRead([], 5)->url('/p/pick', []) === '/p/pick');
$pkView = static fn(ListPicker $picker, array $more = []): string => $renderer->partial('partials/listPicker', $more + [
    'picker' => $picker, 'definition' => $pkDef, 'action' => '/p/pick', 'keep' => ['_origin' => 'window:2'], 'window' => ['mask' => 'thing-pick', 'title' => 'Ding wählen', 'width' => '50rem'],
    'title' => 'Dinge', 'unit' => 'Dinge', 'empty' => 'Nichts gefunden.', 'field' => 'thing',
    'row' => static fn(array $row): array => ['value' => (string) $row['id'], 'label' => $row['name'], 'cells' => [[e($row['name']), 'be-list__cell--name'], ['Bern'], ['1.00']]],
]);
$pkHtml = $pkView($pkRead(['f_name' => 'a'], 5));
check('H3 THE RULE (owner 2026-12-19): a click into the list searches, only the icon takes — every cell of a searching column is a `<label for>` of it, the name included, a plain one a span; ONE submit per row, the leading icon, with the value and a spoken name; no magnifier, no link, no other button in a row',
    str_contains($pkHtml, '<button type="submit" form="thing-pick-choose" name="thing" value="5" class="be-icon-btn" title="Übernehmen" aria-label="«A &amp; B» übernehmen"><svg')
    && substr_count($pkHtml, 'name="thing"') === 2 && str_contains($pkHtml, '<label class="be-list__cell be-list__cell--name" for="' . $pkDef->inputId('f_name') . '">A &amp; B</label>')
    && substr_count($pkHtml, '<label class="be-list__cell" for="' . $pkDef->inputId('f_city') . '" data-priority="2">Bern</label>') === 2 && substr_count($pkHtml, '<span class="be-list__cell be-list__cell--num">1.00</span>') === 2
    && preg_match_all('#<div class="be-list__row">(.*?)</div>#s', $pkHtml, $pkRows) === 2 && substr_count($pkRows[1][0], '<button') === 1 && !str_contains($pkRows[1][0], '<a ')
    && !str_contains($pkHtml, 'find--shown') && !str_contains($pkHtml, 'be-pick__item'));
check('H4 the window: mask, title, width; ONE fetch region named by the list; head, search, «Zurücksetzen» and pager stay in it with the keep; the choice is a POST form with the token and the keep; no toolbar — no pick list, no marks of one; a click outside closes only when asked for; no script, no inline handler',
    str_contains($pkHtml, '<div class="be-list" data-window="thing-pick" data-window-title="Ding wählen" data-window-width="50rem">') && substr_count($pkHtml, 'data-fetch-region="thing-pick-list"') === 1
    && str_contains($pkHtml, '<form method="post" action="/p/pick" id="thing-pick-choose">') && str_contains($pkHtml, 'name="csrf_token" value="tok-list"') && substr_count($pkHtml, '<input type="hidden" name="_origin" value="window:2">') === 2
    && preg_match_all('#<a data-fetch-region-link [^>]*href="/p/pick\?_origin=window%3A2&amp;f_name=a&amp;page=\d"#', $pkHtml) >= 2 && str_contains($pkHtml, 'href="/p/pick?_origin=window%3A2"')
    && !str_contains($pkHtml, 'data-pick') && !str_contains($pkHtml, 'be-pick') && !str_contains($pkHtml, 'data-window-dismiss')
    && str_contains($pkView($pkRead([], 5), ['window' => ['mask' => 'm', 'title' => 't', 'width' => '1rem', 'dismiss' => true]]), ' data-window-dismiss>') && !preg_match('/<script|\son[a-z]+\s*=/i', $pkHtml));
$pkQuick = $pkView($pkRead(['q' => 'x', 'f_name' => 'a'], 5, true), ['quick' => ['label' => 'Ding suchen', 'placeholder' => 'Nr. oder Name …'], 'toolbar' => '<nav id="bar"></nav>', 'new' => ['label' => '+ Neu', 'href' => '/p/new']]);
check('H5 with a quick search: the pick list of core.js, its field a field of the LIST\'S form (so it and the column searches travel together) with the focus and its length; the first row active; the sort links and «Zurücksetzen» know it; «+ Neu» loads into this window',
    str_contains($pkQuick, ' data-pick-list>') && str_contains($pkQuick, '<nav id="bar"></nav>')
    && preg_match('#<input [^>]*type="search" id="thing-pick-q" name="q" form="thing-pick" value="x" maxlength="100"[^>]*autofocus data-pick-search>#s', $pkQuick) === 1
    && substr_count($pkQuick, 'data-pick-item') === 2 && substr_count($pkQuick, 'data-pick-active') === 1 && preg_match('#value="5"[^>]* data-pick-item data-pick-active>#', $pkQuick) === 1
    && str_contains($pkQuick, 'href="/p/pick?_origin=window%3A2&amp;q=x&amp;f_name=a&amp;sort=city"') && str_contains($pkView($pkRead(['q' => 'x'], 5, true), ['quick' => ['label' => 'l', 'placeholder' => 'p']]), '>Zurücksetzen</a>')
    && str_contains($pkQuick, '<a class="be-btn be-btn--ghost" href="/p/new" data-window-link>+ Neu</a>'));
$pkPage = $pkView($pkRead([], 0), ['window' => null, 'back' => '/p/edit']);
$pkBad  = new ListDefinition('bad-pick', [Column::search('f_name', 'Name', '9rem', 'name', Parsers::text())], 'name', 2);
check('H6 without the script a page: no window attribute, «Zurück», the empty line; a wrong use is refused — a first column that is no slot, a row without one cell per data column',
    !str_contains($pkPage, 'data-window=') && str_contains($pkPage, 'href="/p/edit"') && str_contains($pkPage, '<p class="be-list__empty">Nichts gefunden.</p>')
    && throws(fn() => $pkView($pkRead([], 5), ['definition' => $pkBad]), \InvalidArgumentException::class)
    && throws(fn() => $pkView($pkRead([], 5), ['row' => static fn(array $row): array => ['value' => '1', 'label' => 'x', 'cells' => [['a']]]]), \InvalidArgumentException::class));
$pkLink = $pkView($pkRead([], 5), ['field' => null, 'row' => $pkLinkRow = static fn(array $row): array => ['href' => '/p/new?from=' . $row['id'] . '&fresh=1', 'label' => $row['name'], 'cells' => [[e($row['name'])], ['Bern'], ['1.00']]]]);
check('H6a without a `field` the choice is a LINK (a window that only opens the next step, owner 2026-12-19): the SAME icon, title and spoken name, loaded into this window — as a page a plain link; no POST form, no button in a row, the cells search as ever; a row without its `href` / its `value` is refused; the empty line stands under the table, not in its first column',
    str_contains($pkLink, '<a href="/p/new?from=5&amp;fresh=1" data-window-link class="be-icon-btn" title="Übernehmen" aria-label="«A &amp; B» übernehmen"><svg') && substr_count($pkLink, 'title="Übernehmen"') === 2 && substr_count($pkLink, '</svg></a></span>') === 2
    && !str_contains($pkLink, 'method="post"') && !str_contains($pkLink, 'thing-pick-choose') && str_contains($pkLink, '<label class="be-list__cell" for="' . $pkDef->inputId('f_name') . '">A &amp; B</label>')
    && str_contains($pkView($pkRead([], 5), ['field' => null, 'row' => $pkLinkRow, 'window' => null]), '<a href="/p/new?from=5&amp;fresh=1" class="be-icon-btn"')
    && throws(fn() => $pkView($pkRead([], 5), ['field' => null]), \InvalidArgumentException::class) && throws(fn() => $pkView($pkRead([], 5), ['row' => $pkLinkRow]), \InvalidArgumentException::class)
    && preg_match('#</div>\s*</div>\s*<p class="be-list__empty">#', $pkPage) === 1);
$pkShared = dirname((new \ReflectionClass(ListPicker::class))->getFileName(), 3);
check('H7 the magnifier is gone for good: `shownFinds` and `be-list__find--shown` in no partial and no stylesheet of the backend',
    array_filter(array_merge(glob($pkShared . '/res/view/templates/partials/*.tpl.php'), glob(dirname($pkShared, 2) . '/module-backend/res/scss/components/*.scss'), [dirname($pkShared, 2) . '/module-backend/res/assets/css/base.css']),
        static fn(string $file): bool => preg_match('/shownFinds|find--shown|find:not\(/', (string) file_get_contents($file)) === 1) === []);

// ── I. «Verbuchte Journale» and «Buchungen ohne Bewegung» (owner 2026-12-20) ──
echo "I. The posted journals and the postings without a movement\n";
$pjDef = new ListDefinition('posted', \Z77\Shared\Listing\PostedJournalSearch::columns('CHF', 'Dokumente', '6rem', numbers: true), 'posted', 50, ['view' => ['posted']]);
$pjNo  = new ListDefinition('posted', \Z77\Shared\Listing\PostedJournalSearch::columns('CHF', 'Belege', '6rem'), 'posted', 50, ['view' => ['posted']]);
$pjOf  = static fn(array $query): array => get_object_vars(\Z77\Shared\Listing\PostedJournalSearch::from($pjDef->read($query)));
check('I1 PostedJournalSearch::columns(): Verbucht (fixed) · Von · the count under the journal\'s own word · Nummern only where asked · Total — every one searches and sorts, newest first at rest',
    array_map(static fn($c) => $c->label, $pjDef->columns()) === ['Verbucht', 'Von', 'Dokumente', 'Nummern', 'Total'] && array_map(static fn($c) => $c->label, $pjNo->columns()) === ['Verbucht', 'Von', 'Belege', 'Total']
    && $pjDef->sorts() === \Z77\Shared\Listing\PostedJournalSearch::SORTS && array_values(array_map(static fn($c) => $c->id, array_filter($pjDef->columns(), static fn($c) => $c->isChoosable()))) === ['f_by', 'f_count', 'f_numbers', 'f_total']
    && $pjDef->columns()[0]->fixed && $pjDef->queryKeys() === ['f_posted', 'f_by', 'f_count', 'f_numbers', 'f_total', 'view', 'sort', 'dir', 'page']);
check('I2 PostedJournalSearch::from(): a month becomes its first and last day, the amount a decimal, an unreadable value no criterion; an unknown sort is refused',
    $pjOf([]) === ['from' => null, 'to' => null, 'by' => null, 'count' => null, 'number' => null, 'total' => null, 'sort' => 'posted', 'descending' => true]
    && $pjOf(['f_posted' => '11.2026', 'f_by' => 'pet', 'f_count' => '4', 'f_numbers' => '1017', 'f_total' => "1'120,5", 'sort' => 'by'])
        === ['from' => '2026-11-01', 'to' => '2026-11-30', 'by' => 'pet', 'count' => 4, 'number' => 1017, 'total' => '1120.50', 'sort' => 'by', 'descending' => false]
    && $pjOf(['f_count' => 'x', 'f_posted' => '31.02.2026'])['count'] === null && $pjOf(['f_posted' => '31.02.2026'])['from'] === null
    && throws(static fn() => new \Z77\Shared\Listing\PostedJournalSearch(sort: 'id'), \InvalidArgumentException::class));
$reDef  = \Z77\Module\Financial\Ui\ReconcileEntriesListing::definition('CHF', 7);
$reAll  = array_map(static fn(int $n): array => ['ref' => '2026/' . $n, 'number' => $n, 'date' => sprintf('2026-%02d-%02d', 1 + intdiv($n - 1, 28), 1 + ($n - 1) % 28), 'text' => ($n % 2 ? 'Miete ' : 'Büro ') . $n, 'amount' => ($n % 3 ? '' : '-') . $n . '.50', 'note' => $n === 5 ? 'Bewegung am 02.02.2026' : ''], range(1, 130));
$reRows = static fn(array $query): array => array_column(\Z77\Module\Financial\Ui\ReconcileEntriesListing::rows($reDef->read($query), $reAll), 'number');
$rePage = $reDef->read(['page' => '3'])->paging(count($reAll));
check('I3 «Buchungen ohne Bewegung»: one region per bank account, the eye first, every other column searches, the hint does not sort; all 130 are reachable — the third page of 50 holds the last 30',
    $reDef->region() === 'bank-reconcile-7-list' && $reDef->columns()[0]->isSlot() && array_map(static fn($c) => $c->label, array_slice($reDef->columns(), 1)) === ['Nr.', 'Datum', 'Text', 'Betrag', 'Hinweis']
    && $reDef->sorts() === ['number', 'date', 'text', 'amount'] && $reRows([]) === range(1, 130)
    && $rePage->offset() === 100 && array_slice($reRows(['page' => '3']), $rePage->offset(), $rePage->pageSize) === range(101, 130));
check('I4 … searched: the number exact, a month, a part of the text (case and umlaut), the amount without its sign, a part of the hint, all AND-ed; an unreadable value narrows nothing; sorted both ways, the amount by its SIGNED value',
    $reRows(['f_nr' => '12']) === [12] && $reRows(['f_date' => '02.2026']) === range(29, 56) && $reRows(['f_text' => 'BÜRO', 'f_date' => '01.01.2026']) === [] && count($reRows(['f_text' => 'BÜRO'])) === 65
    && $reRows(['f_amount' => '3.50']) === [3] && $reRows(['f_note' => 'bewegung']) === [5] && count($reRows(['f_nr' => 'x'])) === 130
    && array_slice($reRows(['sort' => 'number', 'dir' => 'desc']), 0, 2) === [130, 129] && array_slice($reRows(['sort' => 'amount', 'dir' => 'asc']), 0, 2) === [129, 126] && $reRows(['sort' => 'amount'])[0] === 130);

// ── J. the Drive's Papierkorb (owner 2026-12-20): a list over a FILE store, filtered and sorted in PHP ──
echo "J. The Papierkorb (TrashListing)\n";
$binDay  = static fn(string $at): \DateTimeImmutable => new \DateTimeImmutable($at, new \DateTimeZone('Europe/Zurich'));
$binRows = [
    ['id' => 1, 'name' => 'Übersicht.pdf', 'folder' => 'Webseite › Projekte', 'deletedAt' => $binDay('2026-12-01 10:00'), 'bytes' => 300],
    ['id' => 2, 'name' => 'alt.png', 'folder' => TrashListing::NO_FOLDER, 'deletedAt' => $binDay('2026-12-01 11:00'), 'bytes' => 20],
    ['id' => 3, 'name' => 'Bild.png', 'folder' => 'Ablage', 'deletedAt' => $binDay('2026-11-30 23:59'), 'bytes' => 1000],
    ['id' => 4, 'name' => 'bild.png', 'folder' => 'Ablage', 'deletedAt' => null, 'bytes' => 0],
];
$bin = static fn(array $query): array => array_column(TrashListing::apply($binRows, TrashListing::definition()->read($query)), 'id');
check('J1 newest deletion first by the full time, one without a date last; name and folder without case, ties by id, the size as a number; an unknown sort is the default',
    $bin([]) === [2, 1, 3, 4] && $bin(['sort' => 'name']) === [2, 3, 4, 1] && $bin(['sort' => 'name', 'dir' => 'desc']) === [1, 4, 3, 2] && $bin(['sort' => 'folder']) === [3, 4, 1, 2]
    && $bin(['sort' => 'size']) === [3, 1, 2, 4] && $bin(['sort' => 'id; DROP']) === [2, 1, 3, 4]);
check('J2 the searches: a part of the name without case (umlauts too), a part of the folder path, a day / a month / a year; an unreadable date does not narrow; two searches narrow together',
    $bin(['f_name' => 'übers']) === [1] && $bin(['f_name' => 'BILD']) === [3, 4] && $bin(['f_folder' => 'projekte']) === [1] && $bin(['f_deleted' => '1.12.2026']) === [2, 1] && $bin(['f_deleted' => '11.2026']) === [3]
    && $bin(['f_deleted' => '2026']) === [2, 1, 3] && $bin(['f_deleted' => 'gestern']) === [2, 1, 3, 4] && $bin(['f_name' => 'bild', 'f_deleted' => '2026']) === [3] && $bin(['f_name' => 'nix']) === []);
$binTpl = dirname((new \ReflectionClass(TrashListing::class))->getFileName(), 3) . '/res/view/templates/';
check('J3 the Drive\'s target folders are the shared tree picker, no flat select left in its dialogs (upload, move, bulk move, folder move)',
    array_filter(['Documents/DriveController/_upload', 'Documents/DriveController/_bulkMove', 'Documents/DriveController/_folderMove', 'Documents/DocumentController/move'], static function (string $tpl) use ($binTpl): bool {
        $src = (string) file_get_contents($binTpl . $tpl . '.tpl.php');

        return !str_contains($src, "partial('partials/folderField'") || str_contains($src, '<select');
    }) === [] && str_contains((string) file_get_contents($binTpl . 'partials/folderField.tpl.php'), "partial('partials/treePicker'"));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
