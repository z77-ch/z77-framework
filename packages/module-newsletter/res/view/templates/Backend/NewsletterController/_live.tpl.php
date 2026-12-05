<?php
/**
 * The LIVE LIST of a draft (tab «Empfänger», board «Newsletter · 1» section 3) — a standard list in
 * the window, its own fetch region (`newsletter-live-list`; search, sort, page and «Aktualisieren»
 * reload only it, from `recipients?id=`). Computed when the window opens: the source asked now, the
 * Sperrliste and the manual exclusions applied — no «Empfänger berechnen»; the send computes again
 * and freezes.
 *
 *   - the COUNT LINE first (`_count`): who gets the mail, who does not and why, «Stand 10:42 ·
 *     Aktualisieren»; the source's problems (blocking) above it;
 *   - «Senden» per row: a switch (`data-fetch-toggle`) that excludes or takes back — kept by e-mail
 *     + reference, so it stays after every refresh; an unsubscribed or blocked address cannot be
 *     ticked (the reason in «Hinweis»);
 *   - one column per placeholder the source provides; an empty one is a quiet hint here (the
 *     warning comes in the send dialog);
 *   - the excluded stand at the end.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var list<\Z77\Module\Newsletter\Source\RecipientCandidate> $candidates
 * @var list<string> $problems
 * @var int $included
 * @var array<string, int> $reasons
 * @var list<string> $placeholders
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var list<array{index: int, candidate: \Z77\Module\Newsletter\Source\RecipientCandidate}> $rows
 * @var string $manual
 * @var \DateTimeImmutable $at
 * @var string $actionBase
 */
$id      = (int) $newsletter->getId();
$listUrl = $actionBase . '/recipients';
$keep    = ['id' => (string) $id];
$link    = static fn(array $changes = []): string => $listUrl . '?' . ltrim(http_build_query($keep) . '&' . $state->query($changes), '&');
?>
<div class="be-list__section" data-fetch-region="<?= e($definition->region()) ?>">
    <?php if ($problems !== []): ?>
    <div class="be-modal__alert be-modal__alert--error" role="status" data-nl-list-problems>
        <?php foreach ($problems as $problem): ?><div><?= e($problem) ?></div><?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="be-list__section-header">
        <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl, 'keep' => $keep], 'Z77\\Shared') ?>
        <?= $this->partial(\Z77\Module\Newsletter\Ui\NewsletterLayout::TPL . '/_count', [
            'newsletter' => $newsletter,
            'included'   => $included,
            'reasons'    => $reasons,
        ], \Z77\Module\Newsletter\Ui\NewsletterLayout::NS) ?>
        <small class="be-list__cell--muted">Stand <?= e($at->format('H:i')) ?> · <a data-fetch-region-link href="<?= e($link()) ?>">Aktualisieren</a></small>
    </div>

    <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'keep' => $keep], 'Z77\\Shared') ?>

    <div class="be-list__frame">
        <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
            <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'keep' => $keep], 'Z77\\Shared') ?>
            <?php foreach ($rows as $row): $c = $row['candidate']; ?>
            <?php
            $locked = $c->excludedReason !== null && $c->excludedReason !== $manual;
            $toggle = $actionBase . '/exclude?' . http_build_query(['id' => $id, 'e' => $c->email, 'r' => $c->reference]);
            ?>
            <div class="be-list__item" data-nl-candidate="<?= (int) $row['index'] ?>">
                <div class="be-list__row">
                    <span class="be-list__cell"><label class="be-switch" title="<?= $locked ? e((string) $c->excludedReason) : 'Bekommt die Mail — ausschalten schliesst aus' ?>"><input type="checkbox" class="be-switch__input" data-help-key="live" aria-label="Senden an <?= e($c->email) ?>"<?= $c->excludedReason === null ? ' checked' : '' ?><?= $locked ? ' disabled' : ' data-fetch-toggle="' . e($toggle) . '"' ?>><span class="be-switch__track" aria-hidden="true"><span class="be-switch__thumb"></span></span></label></span>
                    <label class="be-list__cell" for="<?= e($definition->inputId('f_name')) ?>"><?= e($c->name) ?></label>
                    <label class="be-list__cell be-list__cell--wrap" for="<?= e($definition->inputId('f_email')) ?>"><?= e($c->email) ?></label>
                    <span class="be-list__cell" data-priority="3"><?= e($c->language) ?></span>
                    <?php foreach ($placeholders as $name): ?>
                    <span class="be-list__cell" data-priority="3"><?= e((string) ($c->values[$name] ?? '')) ?></span>
                    <?php endforeach; ?>
                    <span class="be-list__cell be-list__cell--muted" data-priority="2"><?php
                        $empty = array_values(array_filter($placeholders, static fn(string $n): bool => trim((string) ($c->values[$n] ?? '')) === ''));
                        echo e($c->excludedReason ?? ($empty !== [] ? '{' . implode('}, {', $empty) . '} leer' : ''));
                    ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if ($rows === [] && $problems === []): ?>
    <p class="be-list__empty"><?= $state->isActive() ? 'Kein Empfänger gefunden.' : 'Die Quelle liefert keine Empfänger.' ?></p>
    <?php endif; ?>
    <?= $this->partial('partials/pager', [
        'paging'      => $paging,
        'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
        'unit'        => 'Empfänger',
        'regionLinks' => true,
    ], 'Z77\\Shared') ?>
</div>
