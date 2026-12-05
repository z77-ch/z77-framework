<?php
/**
 * The STATUS CARD on top of the tab «Versand» (board «Newsletter · 2», section 2) — one sentence, a
 * bar while sending, the lines under it ({@see \Z77\Module\Newsletter\Ui\SendStatus}). While a send
 * runs it keeps itself current: `data-fetch-live` asks `status?id=&stamp=` every 10 seconds — 204
 * while nothing changed, the card again while it runs, the whole window when the state moved on.
 *
 * Why nothing moves (the automatic sending, mail not configured, an overdue planned send) stands
 * in the card in words. The ways to Service › Jobs and Postausgang only for whoever may open them
 * (`$adminLinks`, an admin) — the editor never sees them.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var \Z77\Module\Newsletter\Ui\SendStatus $status
 * @var array<string, string> $adminLinks  label => URL
 * @var string $actionBase
 */
$id    = (int) $newsletter->getId();
$alert = match ($status->tone) {
    'danger' => ' be-modal__alert--error',
    default  => '',
};
$live  = $status->live ? ' data-fetch-live="' . e($actionBase . '/status?id=' . $id . '&stamp=' . $status->stamp()) . '" data-fetch-live-every="10"' : '';
?>
<div class="be-modal__alert<?= $alert ?>" role="status" data-nl-status="<?= $id ?>" data-nl-state="<?= e($status->state) ?>"<?= $live ?>>
    <strong><?= e($status->sentence) ?></strong>
    <?php if ($status->progress !== null): ?>
    <progress max="<?= (int) $status->progress['max'] ?>" value="<?= (int) $status->progress['value'] ?>" style="display:block;width:100%;margin-block:var(--space-2)"><?= (int) $status->progress['value'] ?> / <?= (int) $status->progress['max'] ?></progress>
    <?php endif; ?>
    <?php foreach ($status->lines as $line): ?>
    <div><?= e($line) ?></div>
    <?php endforeach; ?>
    <?php foreach ($status->problems as $problem): ?>
    <div class="be-form__hint--warn"><?= e($problem) ?></div>
    <?php endforeach; ?>
    <?php if ($status->problems !== [] && $adminLinks !== []): ?>
    <div><small>Nur Admin: <?= implode(' · ', array_map(static fn(string $label, string $url): string => '<a href="' . e($url) . '">' . e($label) . '</a>', array_keys($adminLinks), $adminLinks)) ?></small></div>
    <?php endif; ?>
</div>
