<?php
/**
 * The WINDOW of a sign-up (ADR-047; board `AnmeldungListe` 3) — read only: the visitor typed it, nobody
 * changes it, so there is no save. The action row (ADR-049) carries what the request allows, the same as its ⋮;
 * without one there is no row. Then the red line of a «Fehler», the facts, «Eingabe» (emptied once it is done,
 * ADR-064 decision 19) and «Verlauf» from the stored times.
 *
 * @var \Z77\Module\Newsletter\SignUp\Entities\SignUpRequest $signUp
 * @var string $title   what was signed up for
 * @var string $status  `SignUpStatus`
 * @var list<string> $actions
 * @var list<array{at: string, what: string, by: string}> $history
 * @var bool   $window
 * @var string $actionBase
 */
use Z77\Module\Newsletter\SignUp\SignUpStatus;
use Z77\Module\Newsletter\SignUp\Ui\SignUpWords;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\SignUp\Ui\SignUpsLayout::BASE;
$window     = !empty($window);
$heading    = 'Anmeldung «' . $signUp->getEmail() . '»';
$fact       = static fn(string $label, string $value): string
    => $value === '' ? '' : '<div><span class="be-list__cell--muted">' . e($label) . ':</span> ' . e($value) . '</div>';
$open       = static fn(string $path, string $label, string $class): string
    => '<a class="be-btn ' . $class . '" href="' . e($actionBase . '/' . $path . '?id=' . $signUp->getId()) . '" data-window-open="' . e($actionBase . '/' . $path . '?id=' . $signUp->getId()) . '">' . e($label) . '</a>';
$extra      = implode('', array_map(static fn(string $action): string => match ($action) {
    'release' => $open('release', 'Freigeben …', 'be-btn--ghost'),
    'resend'  => $open('resend', 'Mail erneut senden …', 'be-btn--ghost'),
    'repeat'  => $open('repeat', 'Nochmals versuchen …', 'be-btn--ghost'),
    'discard' => $open('discard', 'Verwerfen …', 'be-btn--danger'),
}, $actions));
$done       = $status === SignUpStatus::DONE;
$winAttr    = $window ? ' data-window="newsletter-sign-up" data-window-entity="signUpRequest:' . $signUp->getId() . '" data-window-title="' . e($heading) . '" data-window-width="36rem"' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <div class="be-list__section">
        <?= $this->partial('partials/modalActions', [
            'submit'     => '',
            'extra'      => $extra,
            'cancelHref' => $window ? '' : $actionBase . ($done ? '/done' : '/list'),
        ], 'Z77\\Shared') ?>

        <?php if (!$window): ?>
        <div class="be-list__section-header"><h2 class="be-list__section-title"><?= e($heading) ?></h2></div>
        <?php endif; ?>

        <?php if ($status === SignUpStatus::ERROR): ?>
        <div class="be-modal__alert be-modal__alert--error" role="status"><strong>Fehler:</strong> <?= e(SignUpWords::error($signUp, $title)) ?></div>
        <?php endif; ?>

        <div class="be-list__facts">
            <?= raw($fact('E-Mail', $signUp->getEmail())) ?>

            <?= raw($fact('Anmeldung für', $title)) ?>

            <?= raw($fact('Sprache', $signUp->getLanguage())) ?>

            <div><span class="be-list__cell--muted">Status:</span> <span class="<?= e(trim('badge ' . SignUpWords::badge($status, $signUp))) ?>"><?= e(SignUpWords::STATUS[$status]) ?></span></div>
            <?php if ($signUp->getConfirmedAt() === null): ?>
            <?= raw($fact($status === SignUpStatus::WAITING ? 'Link gültig bis' : 'Link war gültig bis', $signUp->getExpiresAt()->format('d.m.Y H:i'))) ?>

            <?php elseif ($done): ?>
            <?= raw($fact('Ergebnis', SignUpWords::result($signUp, $status))) ?>

            <?php endif; ?>
        </div>

        <div class="be-form__section">Eingabe</div>
        <div class="be-list__facts">
            <?php if ($done): ?>
            <div><?= SignUpWords::refused($signUp) ? 'Nach der Ablehnung geleert.' : 'Nach dem Anlegen geleert.' ?></div>
            <?php else: ?>
            <?php foreach (SignUpWords::input($signUp) as $label => $value): ?>
            <?= raw($fact((string) $label, $value)) ?>

            <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="be-form__section">Verlauf</div>
        <div class="be-list__frame">
            <div class="be-list__table" style="--be-list-cols: 9.5rem minmax(0, 1fr) 7rem">
                <div class="be-list__head">
                    <span class="be-list__col">Zeitpunkt</span>
                    <span class="be-list__col">Was</span>
                    <span class="be-list__col">Von</span>
                </div>
                <?php foreach ($history as $line): ?>
                <div class="be-list__item">
                    <div class="be-list__row">
                        <span class="be-list__cell"><?= e($line['at']) ?></span>
                        <span class="be-list__cell" title="<?= e($line['what']) ?>"><?= e($line['what']) ?></span>
                        <span class="be-list__cell" title="<?= e($line['by']) ?>"><?= e($line['by']) ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
