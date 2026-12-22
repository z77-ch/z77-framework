<?php
/**
 * The window of ONE stocktake (P7b stage 5, board «Lager · 3» 4c).
 *
 * OPEN = the count window: per article Soll (the stock at the count time), the field Gezählt, the
 * difference, cost price and value. An empty field = not counted: difference «–», the value muted
 * with the stock at the count time. The action row (ADR-049): Speichern (as often as needed) ·
 * «Drucken ▾» · the green opener «Inventur abschliessen …» · «Verwerfen …». CLOSED or discarded = the
 * same list read only, from its frozen lines; a replaced one says by which.
 *
 * Long lists are PAGED ({@see \Z77\Module\Article\Ui\StocktakeListing::sheet()} — PHP's
 * `max_input_vars`): the form posts the fields of the shown page, the service leaves every other
 * article alone; «Gezählt» and the total are always those of ALL articles. The list is a fetch
 * region of its own (search and pager reload it, with the form inside — its fields are the page's).
 * Whatever would replace typed, unsaved quantities waits while the form is dirty (core.js
 * `data-dirty-locks`): search, pager, prints, closing, discarding.
 *
 * @var \Z77\Module\Article\Stock\Entities\Stocktake $stocktake
 * @var \Z77\Module\Article\Stock\StocktakeSheet $sheet     ALL articles
 * @var list<\Z77\Module\Article\Stock\StocktakeRow> $rows  the shown page
 * @var \Z77\Shared\Paging\Paging $paging
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var array<int, string> $typed   variant id → what was typed (a refused save)
 * @var array<int, string> $errors  variant id → message
 * @var string $error
 * @var int    $version    what the form was rendered from
 * @var string $dirtyBase  the posted `_dirty_base` (core.js «dirty forms»), '' on a GET
 * @var list<\Z77\Module\Article\Stock\Entities\Stocktake> $corrects  while open: the closed ones it corrects
 * @var list<\Z77\Persistence\Doctrine\OpenWork\Finding> $findings
 * @var string $entityCsrf
 * @var string $csrfToken
 * @var bool   $window
 * @var string $actionBase
 */
use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Shared\Money\AmountFormat;

$actionBase = $actionBase ?? \Z77\Module\Article\Ui\StockLayout::STOCKTAKE_BASE;
$window     = !empty($window);
$id         = (int) $stocktake->getId();
$open       = $stocktake->isOpen();
$title      = 'Inventur ' . $id . ' · ' . ($stocktake->coversAll() ? $stocktake->scopeText() : $stocktake->getScopeLabel());
$editUrl    = $actionBase . '/edit';
$keep       = ['id' => (string) $id];
$link       = static fn(array $changes): string => $editUrl . '?' . rtrim(http_build_query($keep) . '&' . $state->query($changes), '&');
$formId     = 'stocktake-form';
$waits      = static fn(string $why): string => $open ? ' data-dirty-locks="' . $formId . '" data-dirty-locks-title="' . e($why) . '"' : '';
$pageWaits  = $waits('Erst speichern. Die eingegebenen Mengen dieser Seite gingen sonst verloren');
$printWaits = $waits('Erst speichern. Gedruckt wird der gespeicherte Stand');
$winAttr    = $window ? ' data-window="stocktake-edit" data-window-entity="stocktake:' . $id . '" data-window-title="' . e($title) . '" data-window-width="58rem"' : '';
$muted      = static fn(string $text): string => '<span class="be-list__cell--muted">' . e($text) . '</span>';
$num        = static fn(bool $negative): string => 'be-list__cell be-list__cell--num' . ($negative ? ' be-list__cell--negative' : '');

$print = static fn(string $doc, string $label): string => '<a class="be-shell-add__item" href="' . e($actionBase . '/pdf?id=' . $id . '&doc=' . $doc) . '" target="_blank" rel="noopener" title="' . e($label) . ' als PDF (neuer Tab)"' . $printWaits . '>' . e($label) . '</a>';
$extra = '<details class="be-shell-add be-shell-add--select"><summary class="be-btn be-btn--ghost"' . $printWaits . '>Drucken <span class="be-caret" aria-hidden="true"></span></summary>'
    . '<div class="be-shell-add__panel" role="menu" aria-label="Drucken">' . ($open ? $print('count', 'Zählliste') : '') . $print('valued', 'Inventurliste (bewertet)') . '</div></details>';
if ($open) {
    $extra .= '<a class="be-btn be-btn--confirm-open" href="' . e($actionBase . '/confirm-close?id=' . $id) . '" data-window-link' . $waits('Erst speichern. Abgeschlossen wird der gespeicherte Stand') . '>Inventur abschliessen …</a>'
        . '<a class="be-btn be-btn--danger" href="' . e($actionBase . '/confirm-discard?id=' . $id) . '" data-window-link' . $waits('Erst speichern oder schliessen. Die Frage ersetzt das Fenster, die Eingaben gingen verloren') . '>Verwerfen …</a>';
}
$invalidIds = array_map(static fn(int $v): string => 'stocktake-counted-' . $v, array_keys($errors));
$replacedBy = $stocktake->getReplacedById();
?>
<div class="be-list"<?= $winAttr ?>>
    <div data-fetch-region="<?= e($definition->region()) ?>" data-fetch-region-src="<?= e($link(['page' => $paging->page])) ?>">
        <div<?= $pageWaits ?>><?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $editUrl, 'keep' => $keep], 'Z77\\Shared') ?></div>
        <?php if ($open): ?>
        <form method="post" action="<?= e($link(['page' => $paging->page])) ?>" class="be-list__section" id="<?= $formId ?>" autocomplete="off" novalidate data-dirty="clean">
            <input type="hidden" name="_dirty_base" value="<?= e($dirtyBase) ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
            <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
            <input type="hidden" name="version" value="<?= (int) $version ?>">
        <?php else: ?>
        <div class="be-list__section">
        <?php endif; ?>
            <?= $this->partial('partials/modalActions', [
                'submit'      => $open ? 'Speichern' : '',
                'submitAttrs' => ['data-dirty-submit' => ''],
                'extra'       => $extra,
                'cancel'      => $window ? '' : 'Zur Liste',
                'cancelHref'  => $window ? '' : $actionBase . '/list',
                'errors'      => ['count' => count($invalidIds), 'target' => $invalidIds[0] ?? ''],
            ], 'Z77\\Shared') ?>
            <?php if (!$window): ?>
            <h2 class="be-list__section-title"><?= e($title) ?></h2>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
            <div class="be-modal__alert be-modal__alert--error"><?= e($error) ?></div>
            <?php endif; ?>
            <?php if ($stocktake->isDiscarded()): ?>
            <div class="be-modal__alert" role="status">Verworfen. Der Bestand ist unverändert.</div>
            <?php elseif ($replacedBy !== null): ?>
            <div class="be-modal__alert" role="status"><strong>Ersetzt durch <a href="<?= e($editUrl . '?id=' . (int) $replacedBy) ?>" data-window-link>Inventur <?= (int) $replacedBy ?></a></strong>. Diese Liste gilt nicht mehr.</div>
            <?php endif; ?>

            <div class="be-list__facts">
                <div><span class="be-list__cell--muted">Umfang:</span> <?= e($stocktake->scopeText()) ?></div>
                <div><span class="be-list__cell--muted">Zählzeitpunkt:</span> <?= e($stocktake->getCountTime()->format('d.m.Y H:i')) ?></div>
                <div><span class="be-list__cell--muted">Gezählt:</span> <?= $sheet->counted ?> von <?= $sheet->total() ?></div>
                <?php if (($corrects ?? []) !== []): ?>
                <div><span class="be-list__cell--muted">Korrektur von:</span> <?= e(\Z77\Module\Article\Stock\StocktakeService::named($corrects)) ?></div>
                <?php endif; ?>
                <?php if (!$open): ?>
                <div><span class="be-list__cell--muted"><?= $stocktake->isDiscarded() ? 'Verworfen' : 'Abgeschlossen' ?>:</span> <?= e($stocktake->getSettledAt()?->format('d.m.Y H:i') . ' · ' . $stocktake->getSettledBy()) ?></div>
                <?php endif; ?>
            </div>

            <?php if ($findings !== []): ?>
            <?php
            $orders = [];
            foreach (array_slice($findings, 0, 20) as $finding) {
                $number   = $finding->facts['number'] ?? '';
                $href     = $finding->facts['href'] ?? '';
                $orders[] = $number === '' ? e($finding->message) : ($href !== ''
                    ? '<a href="' . e($href) . '" data-window-open="' . e($href) . '" title="' . e('Auftrag ' . $number . ' öffnen: ' . ($finding->facts['articles'] ?? '')) . '">' . e($number) . '</a>'
                    : e($number));
            }
            ?>
            <div class="be-modal__alert" role="status"><strong><?= count($findings) ?> <?= count($findings) === 1 ? 'Auftrag' : 'Aufträge' ?> in Termin:</strong> <?= implode(' · ', $orders) ?><?= count($findings) > 20 ? ' … und ' . (count($findings) - 20) . ' weitere' : '' ?></div>
            <?php endif; ?>

            <div<?= $pageWaits ?>><?= $this->partial('partials/listReset', ['state' => $state, 'action' => $editUrl, 'keep' => $keep], 'Z77\Shared') ?></div>
            <div class="be-list__frame">
                <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>" data-entity-list="stocktake-line">
                    <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $editUrl, 'keep' => $keep, 'sortable' => false], 'Z77\\Shared') ?>
                    <?php foreach ($rows as $row): ?>
                    <?php
                    $vid     = $row->variantId;
                    $inputId = 'stocktake-counted-' . $vid;
                    $diff    = $row->difference();
                    $value   = $row->value();
                    $problem = $errors[$vid] ?? null;
                    ?>
                    <div class="be-list__item" data-entity="stocktake-line:<?= $vid ?>">
                        <div class="be-list__row">
                            <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_number')) ?>"<?= $pageWaits ?>><?= e($row->number) ?></label>
                            <label class="be-list__cell" for="<?= e($definition->inputId('f_name')) ?>" title="<?= e($row->name) ?>"<?= $pageWaits ?>><?= e($row->name) ?></label>
                            <span class="be-list__cell" data-priority="3"><?= e($row->unit) ?></span>
                            <span class="<?= $num($row->expected < 0) ?>"><?= e(QuantityFormat::of($row->expected)) ?></span>
                            <?php if ($open): ?>
                            <span class="be-list__cell be-list__cell--num"><input class="be-input be-input--sm" style="width: 100%; text-align: right" type="text" inputmode="decimal" maxlength="20" id="<?= $inputId ?>" name="counted[<?= $vid ?>]" value="<?= e($typed[$vid] ?? ($row->counted !== null ? QuantityFormat::of($row->counted) : '')) ?>" aria-label="<?= e('Gezählt: ' . $row->number . ' ' . $row->name) ?>"<?= $problem !== null ? ' aria-invalid="true" aria-describedby="' . $inputId . '-error"' : '' ?>></span>
                            <?php else: ?>
                            <?php if ($row->counted !== null): ?>
                            <span class="be-list__cell be-list__cell--num"><?= e(QuantityFormat::of($row->counted)) ?></span>
                            <?php else: ?>
                            <span class="be-list__cell be-list__cell--muted" style="text-align: right" title="Der Wert rechnet mit dem Soll">nicht gezählt</span>
                            <?php endif; ?>
                            <?php endif; ?>
                            <span class="be-list__cell be-list__cell--num"><?= $diff !== null ? e(QuantityFormat::signed($diff)) : $muted('–') ?></span>
                            <span class="be-list__cell be-list__cell--num" data-priority="2"><?= $row->costPrice !== null ? e(AmountFormat::of($row->costPrice)) : '<span class="be-list__cell--muted" title="Kein Einstandswert erfasst">–</span>' ?></span>
                            <span class="<?= $num($value?->isNegative() ?? false) ?>"><?= $value === null ? '<span class="be-list__cell--muted" title="Kein Einstandswert erfasst">–</span>' : ($row->isCounted() || $value->isNegative() ? e(AmountFormat::of($value)) : $muted(AmountFormat::of($value))) ?></span>
                            <?php if ($problem !== null): ?>
                            <small class="be-list__cell--span be-form__field-error" id="<?= $inputId ?>-error" data-z77-field-error><?= e($problem) ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php // The sum spans the last two tracks: wide enough for a whole store, also when columns drop. ?>
                    <div class="be-list__item"><div class="be-list__row be-list__row--total">
                        <span class="be-list__cell" style="grid-column: 1 / -3">Total Warenwert<?= $paging->pageCount > 1 || $state->isActive() ? ' (alle ' . $sheet->total() . ' Artikel)' : '' ?></span>
                        <span class="<?= $num($sheet->value->isNegative()) ?>" style="grid-column: -3 / -1"><?= e(AmountFormat::of($sheet->value)) ?></span>
                    </div></div>
                </div>
            </div>
            <?php if ($rows === []): ?>
            <p class="be-list__empty"><?= $state->isActive() ? 'Kein Artikel gefunden.' : 'Kein Artikel führt hier Bestand.' ?></p>
            <?php endif; ?>
            <?php if ($sheet->withoutCostPrice > 0): ?>
            <p class="be-list__cell--muted" style="margin: .4rem 0 0"><?= $sheet->withoutCostPrice ?> Artikel ohne Einstandswert</p>
            <?php endif; ?>
            <div<?= $pageWaits ?>><?= $this->partial('partials/pager', [
                'paging'      => $paging,
                'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
                'unit'        => 'Artikel',
                'regionLinks' => true,
            ], 'Z77\\Shared') ?></div>
        <?= $open ? '</form>' : '</div>' ?>

    </div>
</div>
