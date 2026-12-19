<?php
/**
 * The orders in Termin that hold goods of a stocktake's scope, as the window «Inventur eröffnen» lists
 * them (board «Lager · 3» 4a): the sentence, then number · customer · service day · articles with their
 * quantity. The rows are the facts of the findings other modules report for the open-work scope
 * `stocktake` ({@see \Z77\Module\Article\Stock\StocktakeOpenWork}); article names no module. The first
 * {@see $limit} stand in the table, the rest is counted.
 *
 * @var list<\Z77\Persistence\Doctrine\OpenWork\Finding> $findings  not empty
 */
$limit = 20;
$count = count($findings);
?>
<div class="be-modal__alert" role="status"><strong><?= $count ?> <?= $count === 1 ? 'Auftrag' : 'Aufträge' ?> in Termin</strong> <?= $count === 1 ? 'hält' : 'halten' ?> Artikel dieser Inventur.</div>
<div class="be-list__frame">
    <div class="be-list__table" style="--be-list-cols: 4rem minmax(8rem, 1fr) 6.5rem minmax(8rem, 1fr)">
        <div class="be-list__head"><span class="be-list__col be-list__col--num">Nr.</span><span class="be-list__col">Kunde</span><span class="be-list__col">Leistung</span><span class="be-list__col">Lagerartikel</span></div>
        <?php foreach (array_slice($findings, 0, $limit) as $finding): $facts = $finding->facts; ?>
        <div class="be-list__item"><div class="be-list__row">
            <?php if (($facts['number'] ?? '') === ''): ?>
            <span class="be-list__cell be-list__cell--span be-list__cell--wrap"><?= e($finding->message) ?></span>
            <?php else: ?>
            <span class="be-list__cell be-list__cell--num"><?php if (($facts['href'] ?? '') !== ''): ?><a href="<?= e($facts['href']) ?>" data-window-open="<?= e($facts['href']) ?>" title="Auftrag <?= e($facts['number']) ?> öffnen"><?= e($facts['number']) ?></a><?php else: ?><?= e($facts['number']) ?><?php endif; ?></span>
            <span class="be-list__cell" title="<?= e($facts['party'] ?? '') ?>"><?= e($facts['party'] ?? '') ?></span>
            <span class="be-list__cell" title="<?= e($facts['date'] ?? '') ?>"><?= e($facts['date'] ?? '') ?></span>
            <span class="be-list__cell" title="<?= e($facts['articles'] ?? '') ?>"><?= e($facts['articles'] ?? '') ?></span>
            <?php endif; ?>
        </div></div>
        <?php endforeach; ?>
    </div>
</div>
<?php if ($count > $limit): ?>
<p class="be-list__cell--muted">… und <?= $count - $limit ?> weitere</p>
<?php endif; ?>
