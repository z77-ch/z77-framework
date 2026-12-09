<?php
/**
 * The cells of the columns OTHER modules contribute to a list of contacts (owner 2026-12-09 —
 * «Kundennr.» from module-debtor; `Columns\ContactColumns`, Rule 9): one `<label for>` of the
 * column's search per SHOWN contributed column, in registration order. The shared partial of every
 * row that carries them — the contact list's `_row`, module-order's order row — so the cell looks
 * the same everywhere. Renders nothing without a contributing module, or while the user's choice
 * shows none of them (they are off by default).
 *
 * @var \Z77\Shared\Listing\ListDefinition $definition  the chosen one the list renders with
 * @var array<string, \Z77\Module\Contact\Columns\ContactColumnInterface> $columns  column id → column — the shown ones (`ContactColumns::shown()`)
 * @var array<string, string> $values  column id → this row's text ('' = none)
 */
use Z77\Module\Contact\Columns\ContactColumns;

foreach ($columns as $id => $column):
    $key = ContactColumns::key((string) $id);
    if (!$definition->shows($key)) {
        continue;
    }
?>
                        <label class="be-list__cell<?= $column->numeric() ? ' be-list__cell--num be-list__cell--mono' : '' ?>" for="<?= e($definition->inputId($key)) ?>" data-field="<?= e((string) $id) ?>"><?= e($values[$id] ?? '') ?></label>
<?php endforeach; ?>
