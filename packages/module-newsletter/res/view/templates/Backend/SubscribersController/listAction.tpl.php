<?php
/**
 * Newsletter › Marketing-Datensätze — tab «Marketing-Datensätze» (board `MarketingDatensaetze`, owner
 * 2026-12-17). A STANDARD LIST (listing.md): head and search form are the kernel's partials over
 * {@see \Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing}, the rows are this template's; no
 * CSS and no JavaScript of its own:
 *
 *   - every row starts with the ⋮ that opens the row's CONTEXT MENU (`data-menu-open`, MENU-001);
 *     several actions, so no icon beside it (table rule 5);
 *   - every searchable cell is a `<label for>` of its column's search field;
 *   - «Werbung» is the person's answer; «unzustellbar» stands BESIDE it: she said yes, the address does
 *     not work. «Herkunft» and «Zeitpunkt» belong to the answer and are empty for a record never asked;
 *   - no section title: the active tab names the list (LIST-TAB-TITLE-001); the card is a region;
 *   - the whole list is a FETCH REGION: sort, page, search and a window's save reload only it;
 *   - «Spalten» (`partials/listColumns`, table rule 7) at the header's left: `$definition` is the
 *     user's chosen one (`ColumnChoice::apply()`), every cell of a choosable column is wrapped in
 *     `$definition->shows('…')`; «E-Mail» is fixed.
 *
 * @var list<array{id: int, email: string, name: string, language: string, letterSalutation: string, periodicity: string, answer: string, origin: string, at: ?\DateTimeImmutable, undeliverable: bool}> $rows
 * @var array<int, list<string>> $interests  record id => interest keys, when the column is shown
 * @var \Z77\Module\Newsletter\Marketing\MarketingLists $lists  the project's lists — without one its column does not exist
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Ui\Subscribers\ImportPreview;
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$region     = $definition->region();
?>
<div class="be-list" data-fetch-region="<?= e($region) ?>">
    <div class="be-list__section" role="region" aria-label="Marketing-Datensätze">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <span class="be-list__section-badge" title="Marketing-Datensätze"><?= e(ImportPreview::number($paging->total)) ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?php
                $id  = (string) $row['id'];
                $who = $row['name'] !== '' ? $row['name'] : $row['email'];
                ?>
                <div class="be-list__item" data-entity="newsletterSubscriber:<?= e($id) ?>">
                    <div class="be-list__row">
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen: «<?= e($who) ?>»" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase) ?>/actions?id=<?= e($id) ?>">⋮</button></span>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_email')) ?>" data-field="email"><?= e($row['email']) ?></label>
                        <?php if ($definition->shows('f_name')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_name')) ?>" data-priority="2" data-field="name"><?= e($row['name']) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('letter')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="letter"><?= e($row['letterSalutation']) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('language')): ?>
                        <span class="be-list__cell" data-priority="2" data-field="language"><?= e($row['language']) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('advertising')): ?>
                        <span class="be-list__cell" data-field="advertising"><span class="badge <?= SubscriberListing::ANSWER_BADGES[$row['answer']] ?>"><?= e(SubscriberListing::ANSWER_LABELS[$row['answer']]) ?></span><?php if ($row['undeliverable']): ?>&nbsp; <span class="badge badge--danger">unzustellbar</span><?php endif; ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_origin')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_origin')) ?>" data-priority="3" data-field="origin"><?= e($row['origin']) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('at')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="at"><?= e((string) $row['at']?->format('d.m.Y H:i')) ?></span>
                        <?php endif; ?>
                        <?php if ($lists->periodicities() !== [] && $definition->shows('periodicity')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="periodicity"><?= $row['periodicity'] === '' ? '' : e(SubscriberListing::labels([$row['periodicity']], $lists->periodicities())) ?></span>
                        <?php endif; ?>
                        <?php if ($lists->interests() !== [] && $definition->shows('interests')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="interests"><?= e(SubscriberListing::labels($interests[$row['id']] ?? [], $lists->interests())) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() || $state->extra('answer') !== '' ? 'Kein Marketing-Datensatz gefunden.' : 'Noch keine Marketing-Datensätze.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Marketing-Datensätze',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
