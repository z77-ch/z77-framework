<?php
/**
 * Newsletter › Abonnenten — tab «Abonnenten» (board `NewsletterAbonnenten`, owner 2026-12-04). A
 * STANDARD LIST (listing.md): head and search form are the kernel's partials over
 * {@see \Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing}, the rows are this template's; no
 * CSS and no JavaScript of its own:
 *
 *   - every row starts with its state icon (check = aktiv, × = unzustellbar), which opens the
 *     subscriber WINDOW (ADR-047, `data-window-open`; the href stays for a ctrl-click), then the ⋮
 *     that opens the row's CONTEXT MENU (`data-menu-open`, MENU-001);
 *   - every searchable cell is a `<label for>` of its column's search field;
 *   - the status in words; the consent (source · time) in every row — the record, if someone asks;
 *   - no section title: the active tab names the list (LIST-TAB-TITLE-001); the card is a region;
 *   - the whole list is a FETCH REGION: sort, page, search and a window's save reload only it;
 *   - «Spalten» (`partials/listColumns`, table rule 7, list-columns-bauplan C4) at the header's
 *     left: `$definition` is the user's chosen one (`ColumnChoice::apply()`), every cell of a
 *     choosable column is wrapped in `$definition->shows('…')`; «E-Mail» is fixed.
 *
 * @var list<array{id: int, email: string, name: string, language: string, letterSalutation: string, consentSource: string, consentAt: ?\DateTimeImmutable, suppression: string}> $rows
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Repositories\SubscriberSearch;
use Z77\Module\Newsletter\Ui\Subscribers\ImportPreview;
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$region     = $definition->region();
$badges     = [
    SubscriberSearch::STATUS_ACTIVE        => 'badge--success',
    SubscriberSearch::STATUS_UNDELIVERABLE => 'badge--danger',
    SubscriberSearch::STATUS_UNSUBSCRIBED  => 'badge--muted',
];
?>
<div class="be-list" data-fetch-region="<?= e($region) ?>">
    <div class="be-list__section" role="region" aria-label="Abonnenten">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <span class="be-list__section-badge" title="Abonnenten"><?= e(ImportPreview::number($paging->total)) ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?php
                $id     = (string) $row['id'];
                $edit   = $actionBase . '/edit?id=' . $id;
                $status = $row['suppression'] === '' ? SubscriberSearch::STATUS_ACTIVE : $row['suppression'];
                $label  = SubscriberListing::STATUS_LABELS[$status] ?? $status;
                $who    = $row['name'] !== '' ? $row['name'] : $row['email'];
                $ok     = $status === SubscriberSearch::STATUS_ACTIVE;
                ?>
                <div class="be-list__item" data-entity="newsletterSubscriber:<?= e($id) ?>">
                    <div class="be-list__row">
                        <a class="be-list__cell be-list__state be-list__state--<?= $ok ? 'editable' : 'closed' ?>" href="<?= e($edit) ?>" data-window-open="<?= e($edit) ?>" data-origin="region:<?= e($region) ?>" aria-label="<?= e($who) ?> öffnen" title="<?= e(ucfirst($label)) ?> — öffnen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#<?= $ok ? 'icon-check' : 'icon-x' ?>"/></svg></a>
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen <?= e($who) ?>" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase) ?>/actions?id=<?= e($id) ?>">⋮</button></span>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_email')) ?>" data-field="email"><?= e($row['email']) ?></label>
                        <?php if ($definition->shows('f_name')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_name')) ?>" data-field="name"><?= e($row['name']) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('letter')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="letter"><?= e($row['letterSalutation']) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('language')): ?>
                        <span class="be-list__cell" data-priority="2" data-field="language"><?= e($row['language']) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_status')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_status')) ?>" data-field="status"><span class="badge <?= $badges[$status] ?? 'badge--muted' ?>"><?= e($label) ?></span></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_consent')): ?>
                        <label class="be-list__cell be-list__cell--muted" for="<?= e($definition->inputId('f_consent')) ?>" data-priority="3" data-field="consent"><?= e($row['consentSource'] . ($row['consentAt'] !== null ? ' · ' . $row['consentAt']->format('d.m.Y H:i') : '')) ?></label>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() ? 'Kein Abonnent gefunden.' : 'Noch keine Abonnenten — «+ Abonnent» legt einen an, «▾ › Adressen einfügen / CSV importieren …» viele.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Abonnenten',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
