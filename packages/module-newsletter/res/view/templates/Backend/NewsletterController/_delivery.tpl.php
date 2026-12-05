<?php
/**
 * The RECIPIENTS OF A SEND (tab «Versand», board «Newsletter · 2» section 1) — a standard list in
 * the window, its own fetch region (`newsletter-sent-list`, from `delivery?id=`). The failed first;
 * over the list, only when there are any, the open step: green «n fehlgeschlagene erneut senden».
 * ⋮ only on a failed row: «Erneut senden», «An andere Adresse senden …», «Adresse sperren». A closed
 * newsletter offers none of it. States in words: Wartet · Gesendet · Fehlgeschlagen (+ reason) ·
 * Ausgeschlossen (+ reason).
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var list<\Z77\Module\Newsletter\Sending\RecipientStatus> $rows
 * @var int  $failed   failed recipients «erneut senden» takes
 * @var bool $closed
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Ui\NewsletterListing;

$id      = (int) $newsletter->getId();
$listUrl = $actionBase . '/delivery';
$keep    = ['id' => (string) $id];
$link    = static fn(array $changes = []): string => $listUrl . '?' . ltrim(http_build_query($keep) . '&' . $state->query($changes), '&');
$badges  = ['Fehlgeschlagen' => 'badge--danger', 'Wartet' => 'badge--info', 'Gesendet' => 'badge--success', 'Ausgeschlossen' => 'badge--muted'];
?>
<div class="be-list__section" data-fetch-region="<?= e($definition->region()) ?>">
    <?php if ($failed > 0 && !$closed): ?>
    <div class="be-list__bar" role="status">
        <span><?= $failed ?> fehlgeschlagen</span>
        <form data-fetch-post="<?= e($actionBase) ?>/resend">
            <input type="hidden" name="id" value="<?= $id ?>">
            <input type="hidden" name="r" value="failed">
            <button type="submit" class="be-btn be-btn--confirm be-btn--sm"><?= $failed ?> fehlgeschlagene erneut senden</button>
        </form>
    </div>
    <?php endif; ?>
    <div class="be-list__section-header">
        <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl, 'keep' => $keep], 'Z77\\Shared') ?>
        <span class="be-list__section-badge" title="Empfänger"><?= $paging->total ?></span>
    </div>

    <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'keep' => $keep], 'Z77\\Shared') ?>

    <div class="be-list__frame">
        <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
            <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'keep' => $keep], 'Z77\\Shared') ?>
            <?php foreach ($rows as $row): $r = $row->recipient; $word = NewsletterListing::stateWord($row); ?>
            <div class="be-list__item" data-nl-recipient="<?= (int) $r->id ?>">
                <div class="be-list__row">
                    <span class="be-list__cell"><?php if ($row->canResend() && !$closed): ?><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen — <?= e($r->email) ?>" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase) ?>/recipient-actions?id=<?= $id ?>&amp;r=<?= (int) $r->id ?>">⋮</button><?php endif; ?></span>
                    <label class="be-list__cell" for="<?= e($definition->inputId('f_name')) ?>"><?= e($r->name) ?></label>
                    <label class="be-list__cell be-list__cell--wrap" for="<?= e($definition->inputId('f_email')) ?>"><?= e($r->email) ?></label>
                    <label class="be-list__cell" for="<?= e($definition->inputId('f_state')) ?>"><span class="badge <?= $badges[$word] ?? 'badge--muted' ?>"><?= e($word) ?></span></label>
                    <span class="be-list__cell be-list__cell--muted" data-priority="2"><?= e(match ($word) {
                        'Gesendet'       => $row->sentAt?->format('d.m. H:i') ?? '',
                        'Fehlgeschlagen' => $row->reason !== '' ? $row->reason : 'Zustellung fehlgeschlagen',
                        'Ausgeschlossen' => (string) $r->excludedReason,
                        default          => '',
                    }) ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if ($rows === []): ?>
    <p class="be-list__empty"><?= $state->isActive() ? 'Kein Empfänger gefunden.' : 'Noch keine Empfänger — die Liste entsteht beim Versand.' ?></p>
    <?php endif; ?>
    <?= $this->partial('partials/pager', [
        'paging'      => $paging,
        'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
        'unit'        => 'Empfänger',
        'regionLinks' => true,
    ], 'Z77\\Shared') ?>
</div>
