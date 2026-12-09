<?php
/**
 * The count in the tab «Empfänger n» — the SAME number as the count line of the list (`_count`):
 * who gets the mail as the tab's region shows it, saved or not. `null` = no number (the region
 * shows a refusal instead of a list, or a draft without a list): the span stays, `hidden`, so that
 * the next answer can replace it. Rendered by the window and, as `replace-html` of
 * `[data-nl-tabcount]`, by every load of the region (`recipientsAction`), every «Senden» checkbox
 * (`excludeAction`) and «Alle auswählen» (`excludeAllAction`) — owner 2026-12-08: «Empfänger0» while the list said 57.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var string   $key   the window's DOM key (the id, or `new-<hex>` for a new window — «Weg 1»)
 * @var int|null $count
 */
?>
<span class="be-viewtabs__count" data-nl-tabcount="<?= e((string) ($key ?? (int) $newsletter->getId())) ?>"<?= $count === null ? ' hidden' : '' ?>><?= $count === null ? '' : (int) $count ?></span>
