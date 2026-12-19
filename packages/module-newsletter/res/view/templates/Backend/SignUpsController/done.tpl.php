<?php
/**
 * Newsletter › Anmeldungen — tab «Erledigt» (board `AnmeldungListe` 2): signed up, or refused on purpose. A
 * STANDARD LIST over {@see \Z77\Module\Newsletter\SignUp\Ui\SignUpListing::doneDefinition()}, newest confirmation
 * first; there is nothing left to do, so each row starts with the LOCK — its one action, the read-only window
 * (table rule 5). «Von» is the proof of the confirmation: the person, or the operator with the origin he typed.
 * No title: the active tab names the list (LIST-TAB-TITLE-001). A fetch region, with its own choice of columns.
 *
 * @var list<array{request: \Z77\Module\Newsletter\SignUp\Entities\SignUpRequest, mails: int, status: string}> $rows
 * @var array<string, string> $titles  hand-over key => title
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 */
use Z77\Module\Newsletter\SignUp\Ui\SignUpWords;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\SignUp\Ui\SignUpsLayout::BASE;
$listUrl    = $actionBase . '/done';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section" role="region" aria-label="Erledigte Anmeldungen">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <span class="be-list__section-badge" title="Erledigte Anmeldungen"><?= e(number_format($paging->total, 0, '.', "'")) ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?php
                $signUp = $row['request'];
                $id     = (string) $signUp->getId();
                $open   = $actionBase . '/detail?id=' . $id;
                $by     = SignUpWords::by($signUp);
                $result = SignUpWords::result($signUp, $row['status']);
                $subject = $titles[$signUp->getHandOverKey()] ?? $signUp->getHandOverKey();
                ?>
                <div class="be-list__item" data-entity="signUpRequest:<?= e($id) ?>">
                    <div class="be-list__row">
                        <a class="be-list__cell be-list__state be-list__state--closed" href="<?= e($open) ?>" data-window-open="<?= e($open) ?>" aria-label="Anmeldung von <?= e($signUp->getEmail()) ?> öffnen — nur lesen" title="Anmeldung öffnen — nur lesen"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-lock"/></svg></a>
                        <?php if ($definition->shows('created')): ?>
                        <span class="be-list__cell" data-field="created"><?= e($signUp->getCreatedAt()->format('d.m.Y H:i')) ?></span>
                        <?php endif; ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_email')) ?>" data-field="email" title="<?= e($signUp->getEmail()) ?>"><?= e($signUp->getEmail()) ?></label>
                        <?php if (count($titles) > 1 && $definition->shows('subject')): ?>
                        <span class="be-list__cell" data-field="subject" title="<?= e($subject) ?>"><?= e($subject) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('status_word')): ?>
                        <span class="be-list__cell" data-field="status"><span class="<?= e(trim('badge ' . SignUpWords::badge($row['status'], $signUp))) ?>"><?= e(SignUpWords::STATUS[$row['status']]) ?></span></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('confirmed')): ?>
                        <span class="be-list__cell" data-field="confirmed"><?= e((string) $signUp->getConfirmedAt()?->format('d.m.Y H:i')) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('by')): ?>
                        <span class="be-list__cell" data-priority="2" data-field="by" title="<?= e($by) ?>"><?= e($by) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('result')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="result" title="<?= e($result) ?>"><?= e($result) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() || array_filter($state->extras(), static fn(string $v): bool => $v !== '') !== [] ? 'Keine Anmeldung gefunden.' : 'Noch keine erledigten Anmeldungen.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Anmeldungen',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
