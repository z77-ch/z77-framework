<?php
/**
 * The tab «Empfänger» of the newsletter window — ONE fetch region (`newsletter-live-list`, from
 * `recipients?id=`): the source, the Art (`basis`, below «Quelle» on every newsletter —
 * newsletter-sources-bauplan stage 1; the explanation is the help's, not the screen's), the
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
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var \Z77\Module\Newsletter\Source\RecipientSource|null $source
 * @var string $sourceKey
 * @var string $basis    the Art shown (opt_in | customer | service — as typed, or the stored one)
 * @var array<string, mixed> $values   the fields' values (as typed, or the stored ones)
 * @var bool   $changed  the fields differ from the stored recipients
 * @var array<string, mixed>|null $live the live list's context (a draft), null otherwise
 * @var string $formId
 * @var bool   $editable
 * @var array<string, string> $sourceLabels
 * @var array<string, string> $basisLabels  basis => label (NewsletterListing::BASIS_LABELS)
 * @var string $region
 * @var string $actionBase
 */
$id   = (int) $newsletter->getId();
$part = fn(string $name, array $context): string => $this->partial(\Z77\Module\Newsletter\Ui\NewsletterLayout::TPL . '/' . $name, $context, \Z77\Module\Newsletter\Ui\NewsletterLayout::NS);
?>
<div data-fetch-region="<?= e($region) ?>" data-fetch-region-src="<?= e($actionBase . '/recipients?id=' . $id) ?>"<?= $editable ? ' data-fetch-region-follow' : '' ?>>
    <div class="be-form__grid">
        <div class="be-form__field" data-z77-field-wrapper>
            <label for="nl-<?= $id ?>-source">Quelle</label>
            <select id="nl-<?= $id ?>-source" name="source" form="<?= e($formId) ?>"<?= $editable ? '' : ' disabled' ?>>
                <?php foreach ($sourceLabels as $key => $label): ?>
                <option value="<?= e($key) ?>"<?= $key === $sourceKey ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
                <?php if (!isset($sourceLabels[$sourceKey])): ?>
                <option value="<?= e($sourceKey) ?>" selected>«<?= e($sourceKey) ?>» (unbekannt)</option>
                <?php endif; ?>
            </select>
            <?php if ($editable): ?><input type="hidden" name="_psource" value="<?= e($sourceKey) ?>" form="<?= e($formId) ?>"><?php endif; ?>
        </div>
        <div class="be-form__field" data-z77-field-wrapper>
            <label for="nl-<?= $id ?>-basis">Art</label>
            <select id="nl-<?= $id ?>-basis" name="basis" form="<?= e($formId) ?>"<?= $editable ? '' : ' disabled' ?>>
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
            'prefix'   => 'nl-' . $id . '-p-',
            'disabled' => !$editable,
        ]) ?>
        <?php endif; ?>
    </div>
    <?php if ($editable && $changed): ?>
    <p class="be-form__hint" data-nl-unsaved>Nicht gespeichert — «Speichern» übernimmt Quelle, Art und Parameter.</p>
    <?php endif; ?>
    <?php if ($live !== null): ?>
    <?= $part('_live', $live) ?>
    <?php elseif ($newsletter->isTemplate()): ?>
    <p class="be-form__hint">Eine Vorlage hat keine Empfängerliste — Quelle und Parameter gehen in jeden Newsletter aus der Vorlage mit.</p>
    <?php else: ?>
    <p class="be-form__hint">Die Empfänger sind seit dem Versand eingefroren — wer was bekam, steht unter «Versand».</p>
    <?php endif; ?>
</div>
