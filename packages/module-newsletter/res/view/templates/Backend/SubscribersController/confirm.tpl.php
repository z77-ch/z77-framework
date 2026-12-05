<?php
/**
 * The confirmations of Newsletter › Abonnenten as WINDOWS (ADR-047), opened from a row's ⋮:
 * «Abmelden …», «Löschen …» (a subscriber) and «Von der Sperrliste nehmen …» (an undeliverable
 * address). A question and its answer, no input field — the one shape whose action row may stand at
 * the BOTTOM (ADR-049, `end`). POST `#[Csrf]` + the entity token to the same URL. The sentence names
 * only what cannot be undone; the rest is in the help.
 *
 * @var array{kind: string, mask: string, entity: string, title: string, email: string, submit: string, danger: bool, action: string, entityCsrf: string} $confirm
 * @var string $csrfToken
 * @var bool   $window
 * @var string $origin
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$window     = !empty($window);
$email      = $confirm['email'];
$question   = match ($confirm['kind']) {
    'unsubscribe' => '«' . $email . '» abmelden? Die Adresse bekommt keinen Newsletter mehr und steht auf der Sperrliste — zurücknehmen kann das nur der Empfänger selbst, mit einer neuen Anmeldung.',
    'delete'      => '«' . $email . '» mit der Einwilligung löschen? Das lässt sich nicht rückgängig machen.',
    default       => '«' . $email . '» von der Sperrliste nehmen? Die Adresse bekommt danach wieder Newsletter.',
};
$winAttr    = $window ? ' data-window="' . e($confirm['mask']) . '" data-window-entity="' . e($confirm['entity']) . '" data-window-title="' . e($confirm['title']) . '" data-window-width="34rem"' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($confirm['action']) ?>" class="be-list__section" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <input type="hidden" name="entity_csrf" value="<?= e($confirm['entityCsrf']) ?>">
        <?php if (!$window): ?>
        <div class="be-list__section-header"><h2 class="be-list__section-title"><?= e($confirm['title']) ?></h2></div>
        <?php endif; ?>
        <p><?= e($question) ?></p>
        <?= $this->partial('partials/modalActions', [
            'submit'     => $confirm['submit'],
            'kind'       => $confirm['danger'] ? 'danger' : 'primary',
            'cancelHref' => $window ? '' : $actionBase . ($confirm['kind'] === 'release' ? '/blocked' : '/list'),
            'end'        => true,
        ], 'Z77\\Shared') ?>
    </form>
</div>
