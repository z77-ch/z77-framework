<?php
/**
 * «Lager in Betrieb nehmen …» — the last look as a WINDOW (P7b stage 4, board «Lager · 1»; the shared
 * block `Z77\Shared` `partials/postConfirm`, without the script a page): per group what happens — «Wird
 * reserviert» 14 Aufträge in Termin, «Wird abgebucht» 3 Aufträge in Geliefert — and the green button.
 * Nothing missing any more (somebody else was faster): the sentence, no button. The result of a run
 * that did not take everything is `goLiveResult`.
 *
 * @var list<\Z77\Module\Article\Stock\StockPendingGroup> $groups
 * @var bool   $window
 * @var string $origin
 * @var string $csrfToken
 * @var string $actionBase
 */
?>
<?= $this->partial('partials/postConfirm', [
    'window'    => !empty($window),
    'origin'    => $origin ?? 'page',
    'mask'      => 'stock-go-live',
    'entity'    => 'stock:go-live',
    'title'     => 'Lager in Betrieb nehmen',
    'action'    => $actionBase . '/go-live',
    'csrfToken' => $csrfToken ?? '',
    'empty'     => $groups === [] ? 'Das Lager ist in Betrieb — es ist nichts mehr zu übernehmen.' : '',
    'facts'     => array_map(static fn($group): array => [$group->reserves ? 'Wird reserviert' : 'Wird abgebucht', $group->text()], $groups),
    'hint'      => 'Der Bestand kann danach negativ sein, bis die Anfangsinventur abgeschlossen ist.',
    'submit'    => 'Lager in Betrieb nehmen',
    'back'      => $actionBase . '/list',
    'backLabel' => 'Zum Bestand',
], 'Z77\\Shared') ?>
