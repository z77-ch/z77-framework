<?php
/**
 * A list row's ⋮ (core.js «context menu», MENU-001; board «Newsletter · 1»):
 *
 *   - a draft:       Öffnen · Kopieren · Als Vorlage speichern · Löschen …
 *   - a template:    Öffnen · Neuer Newsletter aus Vorlage · Löschen …
 *   - scheduled / sent / closed: Öffnen · Kopieren · Als Vorlage speichern — no «Löschen …»: its
 *     recipients and their links stay («Abschliessen …» in the window ends the links).
 *
 * A newsletter being sent has no ⋮ (the list renders none). The POSTs are small data-fetch-post
 * forms (the session CSRF rides in the header); «Löschen …» asks in a window first.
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
?>
<div class="be-menu" role="menu" aria-label="Aktionen — «<?= e($newsletter->getTitle()) ?>»">
    <a class="be-menu__item" role="menuitem" href="<?= e($open) ?>" data-window-open="<?= e($open) ?>"><?= raw($ic('icon-eye')) ?> Öffnen</a>
    <?php if ($template): ?>
    <form class="be-menu__form" role="none" data-fetch-post="<?= e($actionBase) ?>/copy">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="fresh" value="1">
        <button type="submit" class="be-menu__item" role="menuitem"><?= raw($ic('icon-plus')) ?> Neuer Newsletter aus Vorlage</button>
    </form>
    <?php else: ?>
    <form class="be-menu__form" role="none" data-fetch-post="<?= e($actionBase) ?>/copy">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" class="be-menu__item" role="menuitem"><?= raw($ic('icon-copy')) ?> Kopieren</button>
    </form>
    <form class="be-menu__form" role="none" data-fetch-post="<?= e($actionBase) ?>/template">
        <input type="hidden" name="id" value="<?= $id ?>">
        <button type="submit" class="be-menu__item" role="menuitem"><?= raw($ic('icon-file-text')) ?> Als Vorlage speichern</button>
    </form>
    <?php endif; ?>
    <?php if ($draft && $newsletter->getSendStartedAt() === null): ?>
    <a class="be-menu__item be-menu__item--danger" role="menuitem" href="<?= e($delete) ?>" data-window-open="<?= e($delete) ?>"><?= raw($ic('icon-trash')) ?> Löschen …</a>
    <?php endif; ?>
</div>
