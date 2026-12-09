<?php
/**
 * The journal list — the lower half of the journal page (FIN-JOURNAL-CAPTURE-001,
 * owner 2026-09-28; the capture form above it is `oneLine` / `form`). Newest
 * first, paged by server links, searchable per column in the database:
 *
 *   - every header cell of a searchable column is a `.be-list__find`: the title
 *     sorts (a link, `?sort=` / `?dir=`), the magnifier beside it opens the
 *     column's search pop-up (the kernel's `partials/listFindPop`, the HTML
 *     popover — no JavaScript). All fields belong to the GET form `#journal-find`;
 *     Enter searches, over one fiscal year or — «Alle Jahre», the last entry
 *     of the year dropdown at the top of the rail (owner 2026-10-08; was a
 *     toggle here) — all;
 *   - a state icon starts every row: editable · generated · closed · VAT
 *     settled (`$states`). Deleted numbers are NOT shown here (owner
 *     2026-10-08: «gelöschte zeigen macht keinen Sinn») — every change and
 *     deletion is in the change log, Finanzen › Änderungsprotokoll;
 *   - the whole list is a FETCH REGION (`data-fetch-region="journal-list"`,
 *     core.js): sort / page links and the search form reload only
 *     this part, the capture form above keeps what is typed (owner
 *     2026-09-28). Without the script they are plain page loads;
 *   - the state icon is the ONLY way into an entry (owner 2026-09-29): it
 *     opens a window (ADR-047, `data-window-open`) — an editable entry its
 *     edit form, any other its detail; the journal stays, the href remains
 *     for a ctrl-click and for a browser without the script;
 *   - every other cell of an entry is a `<label for>` of its column's search
 *     field: a click opens that search (owner 2026-09-29) — no JavaScript;
 *   - the second cell, right after the state icon, opens the DOCUMENT behind a
 *     generated entry (receipt photo, supplier PDF, issued invoice — owner
 *     2026-11-20) in a new tab: an icon link only when the module that posted the
 *     entry answers one the session may open (`$entryDocuments`, financial's
 *     `entryDocuments` registry), else an empty slot so the rows stay aligned.
 *     Row icons stand at the START of the row, never as a trailing column
 *     (owner 2026-11-20, backend-screen.md §4);
 *   - a correction entry carries the badge «Korrektur zu 3. Quartal 2026» after
 *     its text (board S3-1 part 2), as a reversal carries «Storno von …».
 *
 * Styling: the shared backend list v2 classes plus `.be-list__find`,
 * `.be-list__state` (module-backend `_list.scss`) — no CSS
 * and no JavaScript of its own.
 *
 * @var \Z77\Module\Financial\Entities\FiscalYear|null $year  the SELECTED year (FiscalYearSelection, owner 2026-09-29) — null without any year
 * @var list<array{entry: \Z77\Module\Financial\Entities\JournalEntry, state: string, number: int}> $rows
 * @var array<int, \Z77\Module\Financial\Ledger\EntryDocument> $entryDocuments  entry id → its document (only what the session may open)
 * @var \Z77\Module\Financial\Ui\JournalFilter $filter
 * @var \Z77\Shared\Paging\Paging $paging
 * @var array<string, string> $keep    the capture state (`mode`, `date`) every link carries
 * @var array<string, string> $states  state key → German title
 * @var callable $fmt  Money → «1'234.50»
 * @var string|null $configNotice
 * @var string $actionBase
 */
use Z77\Module\Financial\Ui\JournalFilter;

$actionBase = $actionBase ?? '/backend/finance/journal';
$ns         = 'Z77\\Module\\Financial';
$link       = static fn(array $changes = []): string => rtrim($actionBase . '/list?'
    . trim(http_build_query($keep) . '&' . $filter->query($changes), '&'), '?');
$icons      = ['editable' => 'edit', 'generated' => 'zap', 'closed' => 'lock', 'vat-settled' => 'lock'];
/** The account numbers on one side of an entry — «div.» beyond two. */
$side = static function (\Z77\Module\Financial\Entities\JournalEntry $e, bool $debit): string {
    $numbers = [];
    foreach ($e->getLines() as $line) {
        if (($debit ? $line->getDebit() : $line->getCredit())->isPositive()) {
            $numbers[$line->getAccount()->getNumber()] = true;
        }
    }
    return count($numbers) > 2 ? 'div.' : implode(', ', array_keys($numbers));
};
/** The sort link of a column: the current column flips its direction; a new one starts newest / largest first, the text A–Z. */
$sortLink = static function (string $sort) use ($filter, $link): string {
    $descending = $filter->sort === $sort ? !$filter->descending : $sort !== 'text';

    return $link(['sort' => $sort, 'dir' => $descending ? 'desc' : 'asc']);
};
$entryDocuments = $entryDocuments ?? [];
// state · document · Nr · Datum · Text · Soll · Haben · Betrag — the two icon cells lead (owner 2026-11-20)
$cols    = '2rem 2rem 4.5rem 6.5rem minmax(10rem, 2fr) 6rem 6rem 8rem';
$colsSm  = '2rem 2rem 4rem minmax(7rem, 2fr) 5rem 5rem 6rem';   // fits ~470px — checked at phone width, 2026-09-28 (+ the document cell, 2026-11-20)
$colsXs  = '2rem 2rem 4rem minmax(8rem, 2fr) 7rem';
$priority = ['f_date' => '3', 'f_debit' => '2', 'f_credit' => '2'];
?>
<div class="be-list" data-fetch-region="journal-list">
    <?php if ($year === null): ?>
    <?php if (!empty($configNotice)): ?>
    <div class="be-modal__alert be-modal__alert--error"><?= e($configNotice) ?></div>
    <?php endif; ?>
    <div class="be-list__section">
        <div class="be-list__section-header">
            <h2 class="be-list__section-title">Journal</h2>
            <span class="be-list__section-badge">0</span>
        </div>
        <p class="be-list__empty">Noch kein Geschäftsjahr eröffnet — ohne Geschäftsjahr kann nichts gebucht werden.
           <a href="/backend/finance/fiscal-year/list">Geschäftsjahre</a></p>
    </div>
    <?php else: ?>
    <div class="be-list__section" data-fiscal-year-id="<?= e((string) $year->getId()) ?>">
        <div class="be-list__section-header">
            <?php // «Zurücksetzen» before the title, search AND sort — the markup of the kernel's `partials/listReset`, which takes a ListState; this list still has its own JournalFilter (listing.md pending). ?>
            <?php if ($filter->isActive() || $filter->sort !== 'number' || !$filter->descending): ?>
            <nav class="be-list__toggles" aria-label="Suche und Sortierung">
                <a data-fetch-region-link href="<?= e($link(array_fill_keys(array_keys(JournalFilter::FIELDS), null) + ['sort' => null, 'dir' => null])) ?>" title="Suche und Sortierung zurücksetzen">Zurücksetzen</a>
            </nav>
            <?php endif; ?>
            <h2 class="be-list__section-title">
                Buchungen
                <small class="be-list__cell--muted">· <?= $filter->allYears ? 'alle Geschäftsjahre' : 'Geschäftsjahr ' . e($year->getCode()) ?></small>
            </h2>
            <span class="be-list__section-badge" title="Buchungen"><?= $paging->total ?></span>
        </div>

        <form id="journal-find" method="get" action="<?= e($actionBase) ?>/list" role="search" data-fetch-region-form>
            <?php foreach ($keep + $filter->hiddenState() as $name => $value): ?>
            <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
            <?php endforeach; ?>
            <button type="submit" class="be-list__find-submit" tabindex="-1">Suchen</button>
        </form>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="--be-list-cols: <?= $cols ?>; --be-list-cols-sm: <?= $colsSm ?>; --be-list-cols-xs: <?= $colsXs ?>">
                <div class="be-list__head">
                    <span class="be-list__col" aria-label="Status"></span>
                    <span class="be-list__col" aria-label="Beleg"></span>
                    <?php foreach (JournalFilter::FIELDS as $key => $label): ?>
                    <?php
                    $sort    = JournalFilter::SORT_OF[$key] ?? null;
                    $numeric = in_array($key, ['f_nr', 'f_amount'], true);
                    $class   = 'be-list__col be-list__find' . ($numeric ? ' be-list__col--num' : '') . ($filter->value($key) !== '' ? ' be-list__find--active' : '') . ($filter->isInvalid($key) ? ' be-list__find--invalid' : '');
                    ?>
                    <span class="<?= $class ?>"<?= isset($priority[$key]) ? ' data-priority="' . $priority[$key] . '"' : '' ?>>
                        <?php if ($sort !== null): ?>
                        <a class="be-list__sort" data-fetch-region-link href="<?= e($sortLink($sort)) ?>"<?= $filter->sort === $sort ? ' data-sort="' . ($filter->descending ? 'desc' : 'asc') . '"' : ' data-sort' ?>><?= e($label) ?></a>
                        <?php else: ?>
                        <span class="be-list__find-label"><?= e($label) ?></span>
                        <?php endif; ?>
                        <?= $this->partial('partials/listFindPop', ['id' => 'journal-find-' . $key, 'key' => $key, 'label' => $label, 'form' => 'journal-find', 'value' => $filter->value($key), 'invalid' => $filter->isInvalid($key), 'inputMode' => $key === 'f_debit' || $key === 'f_credit' ? 'numeric' : null], 'Z77\Shared') ?>
                    </span>
                    <?php endforeach; ?>
                </div>
                <?php foreach ($rows as $row): ?>
                <?php $entry = $row['entry']; ?>
                <div class="be-list__item" data-entry-id="<?= e((string) $entry->getId()) ?>">
                    <div class="be-list__row">
                        <?php /* Every state icon opens the entry; an editable one offers «Bearbeiten» there (owner 2026-12-09). */ ?>
                        <?php $stateUrl = $actionBase . '/detail?id=' . $entry->getId(); ?>
                        <a class="be-list__cell be-list__state be-list__state--<?= e($row['state']) ?>" href="<?= e($stateUrl) ?>" data-window-open="<?= e($stateUrl) ?>" aria-label="<?= e($states[$row['state']]) ?>" title="<?= e($states[$row['state']]) ?>"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-<?= e($icons[$row['state']]) ?>"/></svg></a>
                        <?php $document = $entryDocuments[(int) $entry->getId()] ?? null; ?>
                        <?php if ($document !== null): ?>
                        <span class="be-list__cell"><a class="be-icon-btn" href="<?= e($document->url) ?>" target="_blank" rel="noopener" title="<?= e($document->label) ?> öffnen" aria-label="<?= e($document->label) ?> von Buchung <?= e((string) $entry->getNumber()) ?> öffnen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-file-text"/></svg></a></span>
                        <?php else: ?>
                        <span class="be-list__cell"></span>
                        <?php endif; ?>
                        <label class="be-list__cell be-list__cell--num be-list__cell--mono" for="journal-find-f_nr"><?= $filter->allYears ? e($entry->getFiscalYear()->getCode()) . '/' : '' ?><?= $entry->getNumber() ?></label>
                        <label class="be-list__cell" for="journal-find-f_date" data-priority="3"><?= e($entry->getDate()->format('d.m.Y')) ?></label>
                        <label class="be-list__cell" for="journal-find-f_text"><?= e($entry->getText()) ?><?= $entry->isReversal() ? ' <span class="badge badge--warning">Storno von ' . e($entry->getReversalOf()->getFiscalYear()->getCode() . '/' . $entry->getReversalOf()->getNumber()) . '</span>' : '' ?><?= $entry->isCorrection() ? ' <span class="badge badge--warning" data-journal-correction>' . e('Korrektur zu ' . $entry->correctedVatPeriod()->label()) . '</span>' : '' ?></label>
                        <label class="be-list__cell be-list__cell--mono" for="journal-find-f_debit" data-priority="2"><?= e($side($entry, true)) ?></label>
                        <label class="be-list__cell be-list__cell--mono" for="journal-find-f_credit" data-priority="2"><?= e($side($entry, false)) ?></label>
                        <label class="be-list__cell be-list__cell--num" for="journal-find-f_amount"><?= e($fmt($entry->total())) ?></label>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $filter->isActive() ? 'Keine Buchung gefunden.' : ($filter->allYears ? 'Noch keine Buchung.' : 'Noch keine Buchung in diesem Geschäftsjahr.') ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'   => $paging,
            'pageLink' => static fn(int $p): string => $link(['page' => $p]),
            'unit'     => 'Buchungen',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
    <?php endif; ?>
</div>
