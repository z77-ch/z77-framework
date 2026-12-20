<?php
/**
 * Toolbar slot of «Formular-Protokoll»: the filter «Formular» over the list's extra `form`
 * (backend-screen.md §4 table rule 6) — it narrows the counts and the list. One form alone needs no
 * filter. Loaded by convention (BackendAbstractController::loadHeaderSlots()), page request only.
 *
 * @var \Z77\Shared\Listing\ListState $state
 * @var list<string> $forms
 * @var string $actionBase
 */
?>
<?php if (count($forms) > 1): ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'form', 'label' => 'Formular', 'options' => ['' => 'Alle'] + array_combine($forms, $forms), 'action' => $actionBase . '/list'], 'Z77\\Shared') ?>
<?php endif; ?>
