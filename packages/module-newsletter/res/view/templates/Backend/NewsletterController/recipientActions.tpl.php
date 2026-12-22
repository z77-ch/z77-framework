<?php
/**
 * The ⋮ of a FAILED recipient on the tab «Versand» (board «Newsletter · 2»): «Erneut senden» (a new
 * outbox row, the same link), «An andere Adresse senden …» (a window: the field «an»), «Adresse
 * sperren» (onto the Sperrliste as unzustellbar). The POSTs answer by reloading the window.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var \Z77\Module\Newsletter\RecipientView $recipient
 * @var string $actionBase
 */
$ic = fn(string $name) => '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $name . '"/></svg>';
$id = (int) $newsletter->getId();
$to = $actionBase . '/resend-to?id=' . $id . '&r=' . $recipient->id;
?>
<div class="be-menu" role="menu" aria-label="Aktionen: «<?= e($recipient->email) ?>»">
    <form class="be-menu__form" role="none" data-fetch-post="<?= e($actionBase) ?>/resend">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="r" value="<?= (int) $recipient->id ?>">
        <button type="submit" class="be-menu__item" role="menuitem"><?= raw($ic('icon-play')) ?> Erneut senden</button>
    </form>
    <a class="be-menu__item" role="menuitem" href="<?= e($to) ?>" data-window-open="<?= e($to) ?>"><?= raw($ic('icon-mail')) ?> An andere Adresse senden …</a>
    <form class="be-menu__form" role="none" data-fetch-post="<?= e($actionBase) ?>/block">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="r" value="<?= (int) $recipient->id ?>">
        <button type="submit" class="be-menu__item be-menu__item--danger" role="menuitem"><?= raw($ic('icon-lock')) ?> Adresse sperren</button>
    </form>
</div>
