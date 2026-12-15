<?php
/**
 * «Kunde wählen» (`Ui\CustomerPickerTrait::customerPickAction()`, owner 2026-10-15) — fetched, a
 * WINDOW over the editor (ADR-047, mask `customer-pick`, 72rem — the window caps it to the
 * viewport, full width on a phone); without the script the same markup is a page. Action row
 * first (ADR-049): «+ Neuer Kontakt» (the host's new-contact form, loaded into THIS window — its
 * save fills the editor and closes it); no «Schliessen» — the window's × closes (ADR-049
 * addendum 2026-12-08). As a page «Zurück» leads back to the editor.
 *
 * Below: a STANDARD LIST (listing.md, `Ui\CustomerPicker::definition()`) — the titles sort, the
 * columns search in the database, the list is a fetch region inside the window. Every link
 * and the search form carry `_origin` and `back` (`$keep`). The rows belong to ONE POST form:
 * the row action (table rule 5c — ONE action, its icon in the leading cell, named «Übernehmen»)
 * and the NAME are both submits that send `contact=<id>` (owner 2026-12-08); the answer replaces
 * the editor's customer field and closes this window — or, for a contact without a debtor
 * profile, shows «Debitor anlegen» first. The name is therefore the one cell that is no
 * `<label for>` of its column's search (a picker's exception to table rule 2, debtor.md); the
 * other cells are. Its head therefore SHOWS the magnifier (`shownFinds`, owner 2026-12-15: no other
 * head does).
 *
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var list<array{contact: \Z77\Module\Contact\Entities\Contact, profile: ?\Z77\Module\Debtor\Entities\DebtorProfile}> $rows
 * @var array<int, string> $cities  contact id → «PLZ Ort»
 * @var array<string, string> $keep  `_origin`, `back`
 * @var string $pickUrl
 * @var string $newContactUrl
 * @var string $origin
 * @var string $back
 * @var bool   $window
 * @var string $csrfToken provided by html()
 */
$window   = !empty($window);
$winAttr  = $window ? ' data-window="customer-pick" data-window-title="Kunde wählen" data-window-width="72rem"' : '';
$listLink = static fn(string $query): string => $pickUrl . '?' . ltrim(http_build_query($keep) . '&' . $query, '&');
$extra    = '<a class="be-btn be-btn--ghost" href="' . e($newContactUrl . ($window ? '' : '?' . http_build_query(['back' => $back]))) . '"' . ($window ? ' data-window-link' : '') . '>+ Neuer Kontakt</a>';
?>
<div class="be-list"<?= $winAttr ?>>
    <div class="be-list__section">
        <?= $this->partial('partials/modalActions', [
            'submit'     => '',
            'extra'      => $extra,
            'cancel'     => $window ? '' : 'Zurück',
            'cancelHref' => $window ? '' : $back,
        ], 'Z77\\Shared') ?>
    </div>
    <div class="be-list__section" data-fetch-region="<?= e($definition->region()) ?>">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $pickUrl, 'keep' => $keep], 'Z77\Shared') ?>
            <h2 class="be-list__section-title">Kunden <small class="be-list__cell--muted">· Debitoren und Kontakte ohne Debitor</small></h2>
            <span class="be-list__section-badge" title="Kunden"><?= $paging->total ?></span>
        </div>
        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $pickUrl, 'keep' => $keep], 'Z77\\Shared') ?>
        <form method="post" action="<?= e($pickUrl) ?>" id="customer-pick-choose">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
            <input type="hidden" name="_origin" value="<?= e($origin) ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">
        </form>
        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $pickUrl, 'keep' => $keep, 'shownFinds' => ['f_name']], 'Z77\\Shared') ?>
                <?php if ($rows === []): ?>
                <p class="be-list__empty"><?= $state->isActive() ? 'Kein Kunde gefunden — mit «+ Neuer Kontakt» erfassen.' : 'Noch kein Kontakt — mit «+ Neuer Kontakt» erfassen.' ?></p>
                <?php endif; ?>
                <?php foreach ($rows as $row): $contact = $row['contact']; $profile = $row['profile']; $id = (int) $contact->getId(); $take = '«' . $contact->displayName() . '» übernehmen'; ?>
                <div class="be-list__item" data-entity="contact:<?= $id ?>">
                    <div class="be-list__row">
                        <span class="be-list__cell"><button type="submit" form="customer-pick-choose" name="contact" value="<?= $id ?>" class="be-icon-btn" title="Übernehmen" aria-label="<?= e($take) ?>"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-check"/></svg></button></span>
                        <span class="be-list__cell be-list__cell--wrap be-list__cell--name"><button type="submit" form="customer-pick-choose" name="contact" value="<?= $id ?>" class="be-form__card-action" title="Übernehmen"><?= e($contact->displayName()) ?></button></span>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_city')) ?>" data-priority="2"><?= e($cities[$id] ?? '') ?></label>
                        <label class="be-list__cell be-list__cell--num be-list__cell--mono" for="<?= e($definition->inputId('f_number')) ?>"><?= $profile !== null ? $profile->getCustomerNumber() : '<span class="badge badge--muted" title="Noch kein Debitor — «Übernehmen» legt ihn als Debitor an">neu</span>' ?></label>
                        <label class="be-list__cell be-list__cell--wrap" for="<?= e($definition->inputId('f_email')) ?>" data-priority="3"><?= e($contact->getEmail()) ?></label>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?= $this->partial('partials/pager', [
            'paging'   => $paging,
            'unit'     => 'Kunden',
            'pageLink' => fn(int $p) => $listLink($state->query(['page' => $p])),
        ], 'Z77\\Shared') ?>
    </div>
</div>
