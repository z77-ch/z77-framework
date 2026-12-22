<?php
/**
 * The bar «n zugeordnet · noch nicht verbucht» with «Verbuchen» — the step the office
 * missed in the live test (2026-10-08): matching is not booking. It stands at the TOP and
 * stays there while the transactions scroll (`.z77-form-actions` is sticky); «Verbuchen»
 * WRITES payments and journal entries → the green confirm, a page POST (every row changes).
 *
 * Always rendered as its slot `[data-bank-unbooked-slot]` (empty without a matched
 * transaction): a row action answers it with `replace-html`, so the bar appears, counts or
 * goes with the row that changed (ADR-047 addendum 2026-10-10). Its form is a plain page
 * form — nothing in it needs core.js wiring after the swap.
 *
 * «Verbuchen» takes EVERY matched transaction of the message, whatever the list below shows. While
 * the list may leave some out (a search, the status filter, more than one page — `$partial`), the
 * button says so: «Alle n verbuchen». When matched ones are really out of sight (`$hidden` > 0), one
 * warning line beside the button names their number: «Verbucht auch 3 ausgeblendete Zahlungen.»
 * (owner 2026-12-22, backend-screen.md §5: a warning stays on the screen). That only booking makes
 * the payments is the help's «Verbuchen und Überzahlung» (`detail.help`; hint sweep 2026-12-22, D7).
 *
 * @var int $matched   of the whole message
 * @var bool $partial  the list may not show every transaction
 * @var int $hidden    matched transactions the list does not show now (0 = none, no line)
 * @var int $messageId
 * @var string $csrfToken
 * @var string $actionBase
 */
?>
<div data-bank-unbooked-slot>
    <?php if ($matched > 0): ?>
    <div class="z77-form-actions" data-bank-unbooked="<?= (int) $matched ?>">
        <strong><?= (int) $matched ?> zugeordnet · noch nicht verbucht</strong>
        <form method="post" action="<?= e($actionBase) ?>/book?id=<?= (int) $messageId ?>">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
            <button type="submit" class="be-btn be-btn--confirm be-btn--sm">
                <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-check"/></svg>
                <span class="be-btn__label"><?= $partial && $matched > 1 ? 'Alle ' . (int) $matched . ' verbuchen' : 'Verbuchen' ?></span>
            </button>
        </form>
        <?php if (($hidden ?? 0) > 0): ?>
        <small class="be-list__cell--muted" data-bank-unbooked-hidden="<?= (int) $hidden ?>">Verbucht auch <?= (int) $hidden ?> <?= (int) $hidden === 1 ? 'ausgeblendete Zahlung' : 'ausgeblendete Zahlungen' ?>.</small>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
