<?php
/**
 * A product group as a FORM FIELD — the shared tree picker with `name` (`Z77\Shared`
 * `partials/treePicker`, the field of the navigation's «Verweis»): the field with the chosen
 * group's path, a search over all levels, one level at a time; without JavaScript the partial's
 * `<select>` with every choosable group named by its path. Shared (Rule 9) by the article
 * window's «Warengruppe» and the group window's «Übergeordnete Gruppe» (owner 2026-12-18: «beide
 * bekommen dasselbe Suchfeld»; it replaced the indented `<select>` of `productGroupOptions`).
 *
 * WHICH groups can be chosen is the caller's `ProductGroupTree::selectableNodes()` — the same set
 * `selectable()` offered before (active, the kept one, a group's own subtree left out); a group
 * above them that is not choosable only groups (`pick: false`). The value posts as before: the
 * group id, `0` for «none»; the server validates it as before (Rule 7).
 *
 * Rendered with `$this->partial('partials/productGroupField', […], 'Z77\\Module\\Article')`
 * inside the form's `.be-form__field`, after its `<label for="$selectId">`.
 *
 * @var string $id         DOM id of the picker
 * @var string $name       the posted field («product_group», «parent_id»)
 * @var string $selectId   the select's id — the `<label for>` and «n Fehler» point at it
 * @var string $label      the field's name for a screen reader («Warengruppe»)
 * @var list<array<string, mixed>> $nodes  `ProductGroupTree::selectableNodes()`
 * @var int $selected      the chosen group id, 0 = none
 * @var string $noneLabel  what «none» reads («– wählen –», «– keine (oberste Ebene) –»); left out = «Alle
 *                         Warengruppen», the one wording of every filter (owner 2026-12-19)
 * @var bool $required     «none» is refused by the server — not offered as a choice
 * @var bool $invalid      the field carries an error
 * @var array<string, string> $labels  the popover's texts that differ per field (`allIn`, `clear`); left out = as in the
 *                         filters: «Alle in «…»» and the wording of «none»
 */
$selected  = (int) ($selected ?? 0);
$noneLabel = $noneLabel ?? 'Alle Warengruppen';
?>
<?= $this->partial('partials/treePicker', [
    'id'         => $id,
    'name'       => $name,
    'selectId'   => $selectId,
    'label'      => $label,
    'allLabel'   => $noneLabel,
    'emptyValue' => '0',
    'required'   => !empty($required),
    'invalid'    => !empty($invalid),
    'nodes'      => $nodes,
    'value'      => $selected > 0 ? $selected : null,
    'labels'     => array_merge([
        'search' => 'Gruppe suchen …',
        'clear'  => $noneLabel,
        'top'    => 'Alle Warengruppen',
        'open'   => 'Untergruppen öffnen',
        'none'   => 'Keine Gruppe gefunden.',
        'level'  => '%d Gruppen',
    ], $labels ?? []),
], 'Z77\\Shared') ?>
