<?php
/**
 * The tab «Empfänger» of the newsletter window — ONE fetch region (`newsletter-live-list`, from
 * `recipients?id=`): the source, the Art (`basis`, below «Quelle» on every newsletter —
 * newsletter-sources-bauplan stage 1; the explanation is the help's, not the screen's — under the
 * fields only the state lines, backend-screen.md §5), the
 * source's parameter fields (`_params`) and the live list (`_live`).
 *
 * The region FOLLOWS ITS FIELDS (F-22, owner 2026-12-05; core.js `data-fetch-region-follow`): a
 * change of the source, the Art or a parameter (typing after a short pause) reloads it with the fields'
 * current values — the fields of the chosen source, the count and the list for THOSE values, the
 * source's refusal in place of the list. Nothing is saved by it: the fields belong to the window's
 * save form (`form=`) and «Speichern» checks them again. The hidden `_psource` names the source the
 * fields were rendered for — the save knows whether the posted parameters are the chosen source's.
 * Without the script the fields change on «Speichern» (a new source starts with its defaults).
 *
 * A NEW newsletter (not written yet, «Weg 1») has no id: the region's address names its window key
 * and its build instead (`recipients?new=<key>&from=…`, `$regionSrc`) — the same transient draft,
 * nothing written; every id here is keyed on `$key`.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var \Z77\Module\Newsletter\Source\RecipientSource|null $source
 * @var string $sourceKey
 * @var string $basis    the Art shown (opt_in | service — as typed, or the stored one; customer in history)
 * @var array<string, mixed> $values   the fields' values (as typed, or the stored ones)
 * @var bool   $changed  the fields differ from the stored recipients
 * @var array<string, mixed>|null $live the live list's context (a draft), null otherwise
 * @var string $key       the window's DOM key: the id, or `new-<hex>` for a new window
 * @var string $regionSrc the region's own address (`recipients?id=` or a new window's key and build)
 * @var string $formId
 * @var bool   $editable
 * @var array<string, string> $sourceLabels
 * @var array<string, string> $basisLabels  basis => label (NewsletterListing::basisLabels())
 * @var string $region
 * @var string $actionBase
 */
$key  = (string) ($key ?? (int) $newsletter->getId());
$part = fn(string $name, array $context): string => $this->partial(\Z77\Module\Newsletter\Ui\NewsletterLayout::TPL . '/' . $name, $context, \Z77\Module\Newsletter\Ui\NewsletterLayout::NS);
?>
<div data-fetch-region="<?= e($region) ?>" data-fetch-region-src="<?= e($regionSrc ?? $actionBase . '/recipients?id=' . (int) $newsletter->getId()) ?>"<?= $editable ? ' data-fetch-region-follow' : '' ?>>
    <div class="be-form__grid">
        <div class="be-form__field" data-z77-field-wrapper>
            <label for="nl-<?= e($key) ?>-source">Quelle</label>
            <select id="nl-<?= e($key) ?>-source" name="source" form="<?= e($formId) ?>"<?= $editable ? '' : ' disabled' ?>>
                <?php foreach ($sourceLabels as $optionKey => $label): ?>
                <option value="<?= e($optionKey) ?>"<?= $optionKey === $sourceKey ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
                <?php if (!isset($sourceLabels[$sourceKey])): ?>
                <option value="<?= e($sourceKey) ?>" selected>«<?= e($sourceKey) ?>» (unbekannt)</option>
                <?php endif; ?>
            </select>
            <?php if ($editable): ?><input type="hidden" name="_psource" value="<?= e($sourceKey) ?>" form="<?= e($formId) ?>"><?php endif; ?>
        </div>
        <div class="be-form__field" data-z77-field-wrapper>
            <label for="nl-<?= e($key) ?>-basis">Art</label>
            <select id="nl-<?= e($key) ?>-basis" name="basis" form="<?= e($formId) ?>"<?= $editable ? '' : ' disabled' ?>>
                <?php foreach ($basisLabels as $value => $label): ?>
                <option value="<?= e($value) ?>"<?= $value === $basis ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($source !== null): ?>
        <?= $part('_params', [
            'fields'   => $source->parameters(),
            'values'   => $values,
            'formId'   => $formId,
            'prefix'   => 'nl-' . $key . '-p-',
            'disabled' => !$editable,
        ]) ?>
        <?php endif; ?>
    </div>
    <?php if ($editable && $changed): ?>
    <p class="be-form__hint" data-nl-unsaved>Nicht gespeichert.</p>
    <?php endif; ?>
    <?php if ($live !== null): ?>
    <?= $part('_live', $live) ?>
    <?php elseif ($newsletter->isTemplate()): ?>
    <p class="be-form__hint">Eine Vorlage hat keine Empfängerliste.</p>
    <?php else: ?>
    <?php $toSend = '<label for="nl-' . e($key) . '-tab-3" style="cursor:pointer;text-decoration:underline">Versand</label>'; ?>
    <?php if ($newsletter->getState() === \Z77\Module\Newsletter\NewsletterView::STATE_SCHEDULED): ?>
    <p class="be-form__hint" data-nl-recipients-at>Die Liste wird zur geplanten Zeit neu gerechnet; danach steht jeder Empfänger unter <?= raw($toSend) ?>.</p>
    <?php else: ?>
    <p class="be-form__hint" data-nl-recipients-at>Die Empfänger stehen seit dem Versand fest — wer die Mail bekam, steht unter <?= raw($toSend) ?>.</p>
    <?php endif; ?>
    <?php endif; ?>
</div>
