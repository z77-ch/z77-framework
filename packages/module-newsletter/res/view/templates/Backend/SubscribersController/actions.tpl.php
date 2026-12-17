<?php
/**
 * A marketing record's ⋮ context menu (core.js «context menu», MENU-001; board `MarketingDatensaetze`)
 * — what its answer allows (owner 2026-12-17):
 *
 *   - ja: Öffnen · Abmelden … · Löschen …
 *   - nie gefragt: Öffnen · Einwilligung erfassen … · Abmelden … — nothing to delete: the record exists
 *     because a contact has the address; an undeliverable address takes no yes
 *   - nein: Öffnen · Löschen …
 *
 * Each opens a window; the server checks the answer again. Only the items: no header, no close.
 *
 * @var array{id: int, email: string, answer: string, undeliverable: bool} $record  a row of `NewsletterSubscriberRepository::record()`
 * @var string $region  the list region the windows answer to
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Repositories\SubscriberSearch;

$item   = static function (string $path, string $icon, string $label, bool $danger = false) use ($record, $region, $actionBase): string {
    $url = $actionBase . '/' . $path . '?id=' . $record['id'];

    return '<a class="be-menu__item' . ($danger ? ' be-menu__item--danger' : '') . '" role="menuitem" href="' . e($url) . '" data-window-open="' . e($url) . '" data-origin="region:' . e($region) . '">'
        . '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $icon . '"/></svg> ' . e($label) . '</a>';
};
$answer = $record['answer'];
?>
<div class="be-menu" role="menu" aria-label="Aktionen — «<?= e($record['email']) ?>»">
    <?= raw($item('edit', 'icon-edit', 'Öffnen')) ?>

    <?php if ($answer === SubscriberSearch::NEVER_ASKED && !$record['undeliverable']): ?>
    <?= raw($item('consent', 'icon-check', 'Einwilligung erfassen …')) ?>

    <?php endif; ?>
    <?php if ($answer !== SubscriberSearch::NO): ?>
    <?= raw($item('confirm-unsubscribe', 'icon-x', 'Abmelden …', true)) ?>

    <?php endif; ?>
    <?php if ($answer !== SubscriberSearch::NEVER_ASKED): ?>
    <?= raw($item('confirm-delete', 'icon-trash', 'Löschen …', true)) ?>

    <?php endif; ?>
</div>
