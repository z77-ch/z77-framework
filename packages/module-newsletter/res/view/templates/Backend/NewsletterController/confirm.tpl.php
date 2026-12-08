<?php
/**
 * The RED CONFIRMATIONS (board «Newsletter · 2», section 3) — pure questions without a field, so the
 * buttons stand at the end (ADR-049 allows that for exactly this shape): «Versand abbrechen?»
 * (`op=abort`), «Newsletter abschliessen?» (`op=close`), «… löschen?» (`op=delete`, a draft or a
 * template, from the list's ⋮). A window over the newsletter window or the list (mask
 * `newsletter-confirm`).
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var string $op     abort | close | delete
 * @var string $error
 * @var array<string, int> $counts  recipient state => rows
 * @var string $linkLabel
 * @var bool   $window
 * @var string $origin
 * @var string $csrfToken
 * @var string $actionBase
 */
$window   = !empty($window);
$id       = (int) $newsletter->getId();
$total    = array_sum($counts) - ($counts['excluded'] ?? 0);
$sent     = $counts['sent'] ?? 0;
$what     = $newsletter->isTemplate() ? 'Vorlage' : 'Entwurf';
[$title, $question, $button] = match ($op) {
    'abort' => ['Versand abbrechen?',
        $sent . ' von ' . $total . ' sind versendet. Die ' . max(0, $total - $sent - ($counts['failed'] ?? 0)) . ' übrigen gehen nicht hinaus — «Versand fortsetzen» schickt sie später mit demselben Inhalt.',
        'Versand abbrechen'],
    'close' => ['Newsletter abschliessen?',
        'Die Links in den ' . $sent . ' Mails führen danach nicht mehr' . ($linkLabel !== '' ? ' zur ' . $linkLabel : '') . '. Mails, die noch warten, gehen nicht mehr hinaus. Nicht rückgängig zu machen.',
        'Abschliessen'],
    default => [$what . ' löschen?',
        $what . ' «' . $newsletter->getTitle() . '» wird gelöscht. Nicht rückgängig zu machen.',
        $what . ' löschen'],
};
$winAttr = $window ? ' data-window="newsletter-confirm" data-window-entity="newsletter-' . e($op) . ':' . $id . '" data-window-title="' . e($title) . '" data-window-width="34rem"' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/confirm?id=' . $id) ?>" class="be-list__section">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <input type="hidden" name="op" value="<?= e($op) ?>">
        <?php if (!$window): ?><h2 class="be-list__section-title"><?= e($title) ?></h2><?php endif; ?>
        <?php if ($error !== ''): ?>
        <div class="be-modal__alert be-modal__alert--error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>
        <p data-nl-confirm="<?= e($op) ?>"><?= e($question) ?></p>
        <?php // The row AFTER the text: `order: 1` moves an `--end` row down only inside a dialog
              // (`.be-modal`), not in a window's card — placed first it covered the question. ?>
        <?= $this->partial('partials/modalActions', [
            'submit'     => $error === '' ? $button : '',
            'kind'       => 'danger',
            'cancel'     => $window ? 'Nein' : 'Zurück',
            'cancelHref' => $window ? '' : $actionBase . '/edit?id=' . $id,
            'end'        => true,
        ], 'Z77\\Shared') ?>
    </form>
</div>
