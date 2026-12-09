<?php
/**
 * Auftragswesen › Mahnungen (P4 part 3; rebuilt on three TABS 2026-12-09 — the owner's decisions
 * F1–F11, debtor.md; the board «Mahnungen»): the list of the active tab (`$view`), each a STANDARD
 * LIST of its own (`Ui\DunningListing`) in its own fetch region — `_due` («Fällig»), `_dunned`
 * («Gemahnt»), `_settled` («Erledigt»). The tabs, the Stichtag and the filters stand in the toolbar
 * (`toolbar`); the action cell stays empty. No CSS and no JavaScript of its own.
 *
 * @var string $view
 * @var array<string, string> $views
 * @var \Z77\Shared\Listing\ListDefinition $definition  the tab's, with the user's column choice
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging|null $paging          «Gemahnt» / «Erledigt»
 * @var list<array<string, mixed>> $due                 «Fällig»: the sorted due list
 * @var \DateTimeImmutable $asOf
 * @var string|null $notice                             «Fällig»: why there is no due list
 * @var list<\Z77\Module\Debtor\Repositories\DunnedInvoice> $rows
 * @var array<int, list<array<string, mixed>>> $deliveries  notice id → outbox rows
 * @var array<int, string> $outlook                     invoice id → «nächste Stufe»
 * @var array<string, string> $levels                   level code → label
 * @var bool $mailable
 * @var string $region                                  the «Gemahnt» region (a window's origin)
 * @var callable $fmt
 * @var string $actionBase
 * @var string $invoiceBase
 * @var string $csrfToken  provided by html()
 */
use Z77\Module\Debtor\Ui\DunningListing;

$view = $view ?? DunningListing::VIEW_DUE;
$part = match ($view) {
    DunningListing::VIEW_DUNNED  => '_dunned',
    DunningListing::VIEW_SETTLED => '_settled',
    default                      => '_due',
};
?>
<?= $this->partial('Backend/DunningController/' . $part, [
    'view'        => $view,
    'views'       => $views ?? DunningListing::VIEWS,
    'definition'  => $definition,
    'state'       => $state,
    'paging'      => $paging ?? null,
    'due'         => $due ?? [],
    'asOf'        => $asOf ?? new \DateTimeImmutable('today'),
    'notice'      => $notice ?? null,
    'rows'        => $rows ?? [],
    'deliveries'  => $deliveries ?? [],
    'outlook'     => $outlook ?? [],
    'levels'      => $levels ?? [],
    'mailable'    => $mailable ?? false,
    'region'      => $region ?? '',
    'fmt'         => $fmt,
    'actionBase'  => $actionBase ?? '/backend/finance/dunning',
    'invoiceBase' => $invoiceBase ?? '/backend/finance/invoice',
    'csrfToken'   => $csrfToken ?? '',
], 'Z77\\Module\\Debtor') ?>
