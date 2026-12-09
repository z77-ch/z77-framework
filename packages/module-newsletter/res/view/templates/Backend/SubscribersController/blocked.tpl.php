<?php
/**
 * Newsletter › Abonnenten — tab «Sperrliste» (board `NewsletterAbonnenten`): who gets no newsletter
 * (ADR-062 decision 13 — «unzustellbar» keeps every kind away, «abgemeldet» the marketing ones). A
 * STANDARD LIST over {@see \Z77\Module\Newsletter\Ui\Subscribers\SuppressionListing}; the leading ⋮
 * only on an «unzustellbar» row («Von der Sperrliste nehmen …») — an «abgemeldet» one keeps the cell
 * EMPTY: only the recipient takes an unsubscribe back. «Herkunft» in words (the controller's
 * `originLines()`). No title: the active tab names the list (LIST-TAB-TITLE-001). A fetch region.
 * «Spalten» (`partials/listColumns`, table rule 7, list-columns-bauplan C4) at the header's left —
 * its own choice; `$definition` is the user's chosen one, every cell of a choosable column is
 * wrapped in `$definition->shows('…')`; «E-Mail» is fixed.
 *
 * @var list<array{id: int, email: string, reason: string, origin: string, createdAt: \DateTimeImmutable}> $rows
 * @var list<string> $origins  «Herkunft» per row, same order
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Ui\Subscribers\ImportPreview;
use Z77\Module\Newsletter\Ui\Subscribers\SuppressionListing;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$listUrl    = $actionBase . '/blocked';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section" role="region" aria-label="Sperrliste">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <span class="be-list__section-badge" title="Gesperrte Adressen"><?= e(ImportPreview::number($paging->total)) ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $i => $row): ?>
                <?php
                $id            = (string) $row['id'];
                $undeliverable = $row['reason'] === NewsletterSuppression::REASON_UNDELIVERABLE;
                ?>
                <div class="be-list__item" data-entity="newsletterSuppression:<?= e($id) ?>">
                    <div class="be-list__row">
                        <?php if ($undeliverable): ?>
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen <?= e($row['email']) ?>" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase) ?>/blocked-actions?id=<?= e($id) ?>">⋮</button></span>
                        <?php else: ?>
                        <span class="be-list__cell"></span>
                        <?php endif; ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_email')) ?>" data-field="email"><?= e($row['email']) ?></label>
                        <?php if ($definition->shows('f_reason')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_reason')) ?>" data-field="reason"><span class="badge <?= $undeliverable ? 'badge--danger' : 'badge--muted' ?>"><?= e(SuppressionListing::REASON_LABELS[$row['reason']] ?? $row['reason']) ?></span></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('since')): ?>
                        <span class="be-list__cell be-list__cell--mono be-list__cell--muted" data-field="since"><?= e($row['createdAt']->format('d.m.Y H:i')) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('origin')): ?>
                        <span class="be-list__cell be-list__cell--muted" data-priority="2" data-field="origin"><?= e($origins[$i] ?? $row['origin']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() ? 'Keine Adresse gefunden.' : 'Die Sperrliste ist leer.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Adressen',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
