<?php
/**
 * Webseiten › Inhalte — ONE CARD PER GROUP (owner 2026-12-10, board «Inhalte-Karten», K1–K19): the
 * shared card list (`Z77\Shared` `partials/cardList`, {@see \Z77\Shared\Listing\CardList}) over
 * {@see \Z77\Module\Backend\Ui\Content\ContentCards}. A named exception to the table rule
 * (backend-screen.md §4, content.md): the screen reads the website's order and is ordered by hand.
 * The cards follow the config order of the groups, «Ohne Gruppe» last; inside a card the contents'
 * own order (the grip ⠿, ⋮ «Nach oben» / «Nach unten»). The rows are `_row` — the same partial the
 * switch, a save and «Variante anlegen» answer with in place (FETCH-ROW-001, K16). The whole card
 * list is a FETCH REGION (`content-cards-list`): a search reloads only this part; a new content, a
 * group change or a delete refreshes it.
 *
 * The toolbar (`list.hc2`) holds the language tabs and the filter «Status». No CSS and no
 * JavaScript of its own.
 *
 * @var list<array{key: string, label: string, rows: list<\Z77\Module\Backend\Ui\Content\ContentEntry>, new: array<string, string>|null}> $cards
 * @var int $total  the rows shown over all cards
 * @var array{partial: string, namespace: string, as: string, vars: array<string, mixed>} $row
 * @var string $moveUrl
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 */
use Z77\Module\Backend\Ui\Content\ContentCards;

$filter = $state->extra('active');
$empty  = match (true) {
    $state->isActive()     => 'Kein Inhalt gefunden.',
    $filter === 'inactive' => 'Kein inaktiver Inhalt.',
    $filter === 'active'   => 'Kein aktiver Inhalt in dieser Sprache.',
    default                => 'Noch keine Inhalte in dieser Sprache.',
};
?>
<?= $this->partial('partials/cardList', [
    'definition' => $definition,
    'state'      => $state,
    'action'     => ContentCards::LIST_URL,
    'title'      => 'Inhalte',
    'total'      => $total,
    'cards'      => $cards,
    'row'        => $row,
    'moveUrl'    => $moveUrl,
    'empty'      => $empty,
], 'Z77\\Shared') ?>
