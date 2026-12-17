<?php
/**
 * The confirmations of Newsletter › Marketing-Datensätze as WINDOWS (ADR-047; board
 * `MarketingDatensaetze` 3a–3c), opened from a row's ⋮ or the record window: «Abmelden …», «Löschen …» and «Von der Sperrliste nehmen …» (an undeliverable
 * address). A question and its answer, no input field — the one shape whose action row may stand at
 * the BOTTOM (ADR-049, `end`). POST `#[Csrf]` + the entity token to the same URL. The sentence names
 * only what cannot be undone, and that a contact brings the record back; the rest is in the help.
 *
 * @var array{kind: string, mask: string, entity: string, title: string, email: string, answer?: string, after?: string|null, submit: string, danger: bool, action: string, entityCsrf: string} $confirm
 * @var string $csrfToken
 * @var bool   $window
 * @var string $origin
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Repositories\SubscriberSearch;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$window     = !empty($window);
$email      = $confirm['email'];
// A deleted record of an address a contact has comes back with the next list, its answer from the suppression list.
$after      = match ($confirm['after'] ?? null) {
    SubscriberSearch::NO          => 'Ein Kontakt hat die Adresse: sie kommt als «nein» zurück.',
    SubscriberSearch::YES         => 'Ein Kontakt hat die Adresse und eine Einwilligung: sie kommt als «ja» zurück.',
    SubscriberSearch::NEVER_ASKED => 'Ein Kontakt hat die Adresse: sie kommt als «nie gefragt» zurück.',
    default                       => 'Das lässt sich nicht rückgängig machen.',
};
$question   = match ($confirm['kind']) {
    'unsubscribe' => '«' . $email . '» von Werbung abmelden? Zurücknehmen kann das nur die Person selbst.',
    'delete'      => '«' . $email . '» ' . (($confirm['answer'] ?? '') === SubscriberSearch::YES ? 'mit der Einwilligung ' : '') . 'löschen? ' . $after,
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
