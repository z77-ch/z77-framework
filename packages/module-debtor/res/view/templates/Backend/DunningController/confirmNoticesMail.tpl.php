<?php
/**
 * «Per E-Mail senden …» for the notices ticked in «Gemahnt» (owner 2026-12-09, F3) — the
 * confirmation PAGE, after the booking print's «Alle per E-Mail senden …»
 * (`InvoiceController/confirmMail`): how many notices get a mail (to the billing e-mail ON the
 * invoice, the subject of the kind `dunning` in the invoice's language), which are SKIPPED (no
 * address — a skip, not a failure), which a mail covers already (waits or went out — sent again
 * only through the row's «Erneut senden …»), and how many ticked ids are no longer the latest
 * notice of an open invoice. «Senden als»; one button posts the ids (`#[Csrf]`) to `notices-mail`,
 * which judges every one again (Rule 7). Action row first (ADR-049). Without JavaScript a plain form.
 *
 * @var list<array{notice: \Z77\Module\Debtor\Entities\DunningNotice, name: string, mail: array{to: string, subject: string, language: string}}> $send
 * @var list<string> $skip   «<Stufe> zu Rechnung n — keine E-Mail-Adresse»
 * @var list<string> $done   covered — a mail waits or went out
 * @var int    $stale        ticked ids no longer in «Gemahnt» (or unknown)
 * @var string $ids          the notice ids to send, comma-separated
 * @var string $back         the query of «Gemahnt» to return to
 * @var bool   $mailable
 * @var bool   $mailReady
 * @var array{identities: array<int, string>, selected: int, missing: string, editUrl: string, field: string} $senders
 * @var string $csrfToken
 * @var string $actionBase
 */
$actionBase = $actionBase ?? '/backend/finance/dunning';
$n          = count($send);
$senders    = $senders ?? ['identities' => []];
$canSend    = $n > 0 && !empty($mailable) && $senders['identities'] !== [];
?>
<div class="be-list">
    <form method="post" action="<?= e($actionBase) ?>/notices-mail" class="be-list__section">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="ids" value="<?= e($ids) ?>">
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <?= $this->partial('partials/modalActions', [
            'submit'     => $canSend ? ($n === 1 ? '1 E-Mail senden' : $n . ' E-Mails senden') : '',
            'cancel'     => 'Zurück zur Liste',
            'cancelHref' => $actionBase . '/list?' . $back,
        ], 'Z77\\Shared') ?>
        <div class="be-list__section-header">
            <h2 class="be-list__section-title">Mahnungen per E-Mail senden <small class="be-list__cell--muted">· <?= $n ?> von <?= $n + count($skip) + count($done) + $stale ?></small></h2>
        </div>
        <?php if (empty($mailable)): ?>
        <div class="be-modal__alert be-modal__alert--error">Das Modul «Mailing» (Postausgang) ist nicht installiert — Mahnungen können nicht per E-Mail gesendet werden.</div>
        <?php elseif (empty($mailReady)): ?>
        <div class="be-modal__alert">Der E-Mail-Versand ist nicht eingerichtet (Service › E-Mail, Absender und Versandart) — die E-Mails warten im Postausgang, bis er es ist.</div>
        <?php endif; ?>
        <?php if ($send !== []): ?>
        <?= $this->partial('partials/senderIdentityField', $senders, 'Z77\\Shared') ?>
        <div class="be-list__table" style="--be-list-cols: minmax(12rem, 1.4fr) minmax(9rem, 1.2fr) minmax(12rem, 2fr) 3rem">
            <?php foreach ($send as $item): ?>
            <div class="be-list__item" data-mail-to="<?= e($item['mail']['to']) ?>" data-dunning-notice="<?= (int) $item['notice']->getId() ?>">
                <div class="be-list__row">
                    <span class="be-list__cell"><?= e($item['name']) ?></span>
                    <span class="be-list__cell be-list__cell--wrap"><?= e($item['mail']['to']) ?></span>
                    <span class="be-list__cell be-list__cell--wrap">«<?= e($item['mail']['subject']) ?>»</span>
                    <span class="be-list__cell be-list__cell--muted"><?= e($item['mail']['language']) ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ($done !== []): ?>
        <div class="be-modal__alert" data-mail-done>Bereits versendet oder im Postausgang — nicht nochmals: <?= e(implode(', ', $done)) ?>. Eine Mahnung nochmals senden: «Erneut senden …» im ⋮ ihrer Zeile.</div>
        <?php endif; ?>
        <?php if ($skip !== []): ?>
        <div class="be-modal__alert" data-mail-skipped>Übersprungen: <?= e(implode(', ', $skip)) ?>.</div>
        <?php endif; ?>
        <?php if ($stale > 0): ?>
        <div class="be-modal__alert be-modal__alert--error" data-mail-stale><?= $stale === 1 ? '1 angekreuzte Mahnung ist' : $stale . ' angekreuzte Mahnungen sind' ?> nicht mehr offen gemahnt (bezahlt, weiter gemahnt oder unbekannt) — ausgelassen. Liste neu laden.</div>
        <?php endif; ?>
    </form>
</div>
