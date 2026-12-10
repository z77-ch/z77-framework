<?php
/**
 * Content-header middle slot (hc2) for `content/content/list`, loaded as a partial into the
 * shell's `contentHead` body section (shell rebuild Phase 2 — the aligned header band is
 * filled per controller/action). The `.be-shell-band__slot` wrapper (flex row) is provided by
 * the skeleton; this partial supplies its inner content. Rendered with the action context
 * (same `$this->context` as `main`), so `$editLanguage` / `$editLanguages` are available.
 *
 * Layout: first the editing-language switcher — tabs, the underline look of `.be-viewtabs`; then
 * the filter «Status: Aktive ▾» (backend-screen.md §4 table rule 6 — contents can be switched off,
 * so the active-state filter is there and starts on «Aktive»; owner 2026-12-09, board «Inhalte» F4;
 * it filters every card, 2026-12-10):
 * the shared `Z77\Shared` `partials/listFilter` over the list's extra `active`, no form, no script of
 * its own. The list's help closes the row on its own (HELP-003). The add action is the action
 * cell's (`list.act.tpl.php`, ADR-033 rev. 2026-10-08). A fetch of the list region takes `main` only.
 *
 * @var string            $editLanguage
 * @var array<int,string> $editLanguages
 * @var \Z77\Shared\Listing\ListState|null $state
 */
use Z77\Module\Backend\Ui\Content\ContentCards;
?>
<?php if (count($editLanguages) > 1): ?>
<div class="be-lang-switch" role="group" aria-label="Bearbeitungssprache">
    <span class="be-lang-switch__label">Bearbeitungssprache:
        <span class="be-lang-switch__current"><?= e(strtoupper($editLanguage)) ?></span>
    </span>
    <div class="be-lang-switch__options">
        <?php foreach ($editLanguages as $lang): ?>
        <a class="be-lang-switch__option<?= $lang === $editLanguage ? ' be-lang-switch__option--active' : '' ?>"
           href="/backend/content/content/list?language=<?= e(rawurlencode($lang)) ?>"
           <?= $lang === $editLanguage ? 'aria-current="true"' : '' ?>><?= e(strtoupper($lang)) ?></a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
<?php if (isset($state)): ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'active', 'label' => 'Status', 'options' => ContentCards::ACTIVE_FILTER, 'action' => ContentCards::LIST_URL], 'Z77\\Shared') ?>
<?php endif; ?>
