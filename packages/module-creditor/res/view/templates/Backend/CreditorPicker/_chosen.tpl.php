<?php
/**
 * The chosen creditor as TEXT beside the form's own input (`Ui\CreditorPicker::chosenHtml()`, owner
 * 2026-12-20) — the look of the customer in the order and the invoice window (`.be-customer`): the
 * name, a note below, «Kreditor wechseln» on the right; `{id}-name` is the target of an error link.
 * The whole element is `#{id}-chosen`: a choice in «Kreditor wählen» replaces it (`replace-html`) and
 * then writes the input `#{id}` (`set-value`), the rest of the half-filled form stays. Without the
 * script the link leads to the window's page, which returns to $back.
 *
 * In the invoice window «entfernen» clears the creditor (the empty option of the former select): a
 * submit of the form with `op=no-creditor` — answered with the same two commands, nothing is saved.
 * `creditor_before` rides along with `creditor-fill`: the creditor whose defaults a new choice may replace.
 *
 * @var string $for       `invoice` | `adopt`
 * @var string $id        the id of the form's input
 * @var string $name      '' = nothing chosen
 * @var string $note      «noch kein Kreditor» · «inaktiv» · ''
 * @var string $before    the creditor profile chosen before this one ('' = none)
 * @var string $current   the creditor profile the next choice comes after ('' = none)
 * @var string $pickUrl
 * @var string $back
 * @var bool   $missing   the invoice still lacks its creditor
 * @var bool   $invalid
 * @var bool   $editable
 */
$what  = $for === 'adopt' ? 'Kontakt' : 'Kreditor';
$query = array_filter(['for' => $for, 'current' => $current], static fn(string $v): bool => $v !== '');
$url   = $pickUrl . '?' . http_build_query($query);
$href  = $pickUrl . '?' . http_build_query($query + ['back' => $back]);
?>
<span id="<?= e($id) ?>-chosen" class="be-customer">
    <?php if ($for === 'invoice' && $editable): ?><input type="hidden" name="creditor_before" value="<?= e($before) ?>"><?php endif; ?>
    <span class="be-customer__who">
        <?php if ($name !== ''): ?>
        <strong class="be-customer__name" id="<?= e($id) ?>-name" tabindex="-1" aria-invalid="<?= $invalid ? 'true' : 'false' ?>"><?= e($name) ?></strong>
        <?php if ($note !== ''): ?><span class="be-customer__note"><?= e($note) ?></span><?php endif; ?>
        <?php else: ?>
        <span class="<?= $missing ? 'be-form__missing' : 'be-customer__none' ?>" id="<?= e($id) ?>-name" tabindex="-1" aria-invalid="<?= $invalid ? 'true' : 'false' ?>">– noch kein <?= e($what) ?> gewählt –</span>
        <?php endif; ?>
    </span>
    <?php if ($editable): ?>
    <span>
        <?php if ($for === 'invoice' && $name !== ''): ?><button type="submit" class="be-form__card-action" name="op" value="no-creditor" formnovalidate title="Keinen Kreditor — die Rechnung bleibt dann unvollständig">entfernen</button> · <?php endif; ?>
        <a class="be-customer__change" href="<?= e($href) ?>" data-window-open="<?= e($url) ?>"><?= e($what) ?> <?= $name !== '' ? 'wechseln' : 'wählen …' ?></a>
    </span>
    <?php endif; ?>
</span>
