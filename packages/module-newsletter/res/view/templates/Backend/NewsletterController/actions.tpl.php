<?php
/**
 * A list row's ⋮ (core.js «context menu», MENU-001; board «Newsletter · 1»):
 *
 *   - a draft:       Öffnen · Kopieren · Als Vorlage speichern · Löschen …
 *   - a template:    Öffnen · Neuer Newsletter aus Vorlage · Löschen …
 *   - scheduled / sent / closed: Öffnen · Kopieren · Als Vorlage speichern — no «Löschen …»: its
 *     recipients and their links stay («Abschliessen …» in the window ends the links).
 *
 * A newsletter being sent has no ⋮ (the list renders none). «Kopieren» / «Neuer Newsletter aus
 * Vorlage» open the copy UNSAVED in the newsletter window (`add?from=copy`, owner 2026-12-08 «Weg 1»
 * — nothing is written before its «Speichern»); «Als Vorlage speichern» is a small data-fetch-post
 * form (the session CSRF rides in the header); «Löschen …» asks in a window first.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var string $actionBase
 */
$ic       = fn(string $name) => '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $name . '"/></svg>';
$id       = (int) $newsletter->getId();
$open     = $actionBase . '/edit?id=' . $id;
$draft    = $newsletter->getState() === 'draft';
$template = $newsletter->isTemplate();
$delete   = $actionBase . '/confirm?op=delete&id=' . $id;
// The copy opens UNSAVED in the newsletter window — its first «Speichern» writes it («Weg 1»).
$copy     = $actionBase . '/add?from=copy&copy=' . $id;
$fresh    = $copy . '&fresh=1';
?>
<div class="be-menu" role="menu" aria-label="Aktionen — «<?= e($newsletter->getTitle()) ?>»">
    <a class="be-menu__item" role="menuitem" href="<?= e($open) ?>" data-window-open="<?= e($open) ?>"><?= raw($ic('icon-eye')) ?> Öffnen</a>
    <?php if ($template): ?>
    <a class="be-menu__item" role="menuitem" href="<?= e($fresh) ?>" data-window-open="<?= e($fresh) ?>"><?= raw($ic('icon-plus')) ?> Neuer Newsletter aus Vorlage</a>
    <?php else: ?>
    <a class="be-menu__item" role="menuitem" href="<?= e($copy) ?>" data-window-open="<?= e($copy) ?>"><?= raw($ic('icon-copy')) ?> Kopieren</a>
    <form class="be-menu__form" role="none" data-fetch-post="<?= e($actionBase) ?>/template">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" class="be-menu__item" role="menuitem"><?= raw($ic('icon-file-text')) ?> Als Vorlage speichern</button>
    </form>
    <?php endif; ?>
    <?php if ($draft && $newsletter->getSendStartedAt() === null): ?>
    <a class="be-menu__item be-menu__item--danger" role="menuitem" href="<?= e($delete) ?>" data-window-open="<?= e($delete) ?>"><?= raw($ic('icon-trash')) ?> Löschen …</a>
    <?php endif; ?>
</div>
