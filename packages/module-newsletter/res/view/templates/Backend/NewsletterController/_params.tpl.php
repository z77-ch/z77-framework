<?php
/**
 * The PARAMETER FIELDS of a recipient source (ADR-062 addendum 4: block schema format, ADR-011) on
 * the tab «Empfänger» — `p[<key>]`, joined to the window's save form through `form=`. The kinds a
 * source parameter uses: text, textarea, url, date, select, multiselect (checkboxes), bool; any
 * other kind is a text field. Rendered from the STORED, normalized values (or what was typed into
 * a refused save); the save checks them again (`LiveList::saveParameters()`, Rule 7). A select's
 * stored value that is no option any more (a deleted contact group, ui-patterns K8) stays selected
 * as «— nicht mehr vorhanden —»: the browser would otherwise post the first option and a save would
 * silently widen the list; so the save refuses it until another value is chosen. A select whose field
 * also carries `nodes` — its options as a tree (the shape of `Z77\Shared` `partials/treePicker`, each id an
 * option's key; the field's default is the entry beside the tree, «Alle») — is the shared tree picker
 * (the contact group, 2026-12-20): the same posted value, a `change` on its select like any select's, so the
 * region follows it. A locked tab and an empty tree show the plain select. Every control
 * carries `data-help-key="p-<key>"` — its name `p[<key>]` would give the help key `p` — so F1 reaches
 * the parameter's help section (`edit.help`, e.g. `p-role`).
 *
 * @var list<array<string, mixed>> $fields
 * @var array<string, mixed> $values
 * @var string $formId
 * @var string $prefix   the ids' prefix
 * @var bool   $disabled
 */
$disabled = !empty($disabled) ? ' disabled' : '';
$attrs    = static fn(string $key): string => ' form="' . e($formId) . '"' . $disabled . ' data-help-key="p-' . e($key) . '"';
?>
<?php foreach ($fields as $field): ?>
<?php
$key      = (string) ($field['key'] ?? '');
if ($key === '') {
    continue;
}
$kind     = (string) ($field['kind'] ?? 'text');
$label    = (string) ($field['label'] ?? $key);
$value    = $values[$key] ?? ($field['default'] ?? '');
$options  = is_array($field['options'] ?? null) ? $field['options'] : [];
$required = !empty($field['required']) ? ' required' : '';
$fid      = $prefix . $key;
$name     = 'p[' . $key . ']';
?>
<?php if ($kind === 'multiselect'): ?>
<fieldset class="be-form__field" data-z77-field-wrapper data-help-key="p-<?= e($key) ?>">
    <legend class="be-form__label"><?= e($label) ?></legend>
    <input type="hidden" name="<?= e($name) ?>[]" value=""<?= $attrs($key) ?>>
    <?php foreach ($options as $optionValue => $optionLabel): ?>
    <label class="be-choice"><input type="checkbox" class="be-choice__input" name="<?= e($name) ?>[]" value="<?= e((string) $optionValue) ?>"<?= in_array((string) $optionValue, array_map('strval', (array) $value), true) ? ' checked' : '' ?><?= $attrs($key) ?>> <?= e((string) $optionLabel) ?></label>
    <?php endforeach; ?>
</fieldset>
<?php elseif ($kind === 'bool'): ?>
<div class="be-form__field" data-z77-field-wrapper data-help-key="p-<?= e($key) ?>">
    <input type="hidden" name="<?= e($name) ?>" value="0"<?= $attrs($key) ?>>
    <label class="be-choice" for="<?= e($fid) ?>"><input type="checkbox" class="be-choice__input" id="<?= e($fid) ?>" name="<?= e($name) ?>" value="1"<?= !empty($value) ? ' checked' : '' ?><?= $attrs($key) ?>> <?= e($label) ?></label>
</div>
<?php else: ?>
<div class="be-form__field" data-z77-field-wrapper data-help-key="p-<?= e($key) ?>">
    <label for="<?= e($fid) ?>"><?= e($label) ?></label>
    <?php if ($kind === 'select' && $disabled === '' && !empty($field['nodes'])): ?>
    <?php
    $none   = (string) ($field['default'] ?? '');
    $stored = is_scalar($value) ? (string) $value : '';
    // A stored value that is no option any more: kept and shown as below — a save then refuses it.
    $gone   = $stored !== '' && !array_key_exists($stored, $options) ? [['id' => $stored, 'parent' => null, 'name' => '— nicht mehr vorhanden —']] : [];
    ?>
    <?= $this->partial('partials/treePicker', [
        'id'          => $fid . '-picker',
        'name'        => $name,
        'selectId'    => $fid,
        'label'       => $label,
        'allLabel'    => (string) ($options[$none] ?? '—'),
        'emptyValue'  => $none,
        'nodes'       => array_merge($gone, $field['nodes']),
        'value'       => $stored !== $none ? $stored : null,
        'selectAttrs' => ['form' => $formId, 'data-help-key' => 'p-' . $key],
        'labels'      => ['clear' => (string) ($options[$none] ?? '—')],
    ], 'Z77\\Shared') ?>
    <?php elseif ($kind === 'select'): ?>
    <select id="<?= e($fid) ?>" name="<?= e($name) ?>"<?= $required ?><?= $attrs($key) ?>>
        <?php if ($required === ''): ?><option value="">—</option><?php endif; ?>
        <?php if (is_scalar($value) && (string) $value !== '' && !array_key_exists((string) $value, $options)): ?>
        <?php // A stored value that is no option any more (a deleted contact group): kept and shown, never silently the first option — a save then refuses it. ?>
        <option value="<?= e((string) $value) ?>" selected>— nicht mehr vorhanden —</option>
        <?php endif; ?>
        <?php foreach ($options as $optionValue => $optionLabel): ?>
        <option value="<?= e((string) $optionValue) ?>"<?= (string) $optionValue === (is_scalar($value) ? (string) $value : '') ? ' selected' : '' ?>><?= e((string) $optionLabel) ?></option>
        <?php endforeach; ?>
    </select>
    <?php elseif ($kind === 'textarea'): ?>
    <textarea id="<?= e($fid) ?>" name="<?= e($name) ?>" rows="3"<?= $required ?><?= $attrs($key) ?>><?= e(is_scalar($value) ? (string) $value : '') ?></textarea>
    <?php else: ?>
    <input type="<?= $kind === 'date' ? 'date' : ($kind === 'url' ? 'url' : 'text') ?>" id="<?= e($fid) ?>" name="<?= e($name) ?>" value="<?= e(is_scalar($value) ? (string) $value : (is_array($value) ? implode(', ', array_map('strval', $value)) : '')) ?>"<?= $required ?><?= $attrs($key) ?>>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php endforeach; ?>
