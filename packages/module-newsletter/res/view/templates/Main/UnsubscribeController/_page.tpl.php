<?php
/**
 * The unsubscribe page (UnsubscribeController) — shared by the GET page and the POST's re-render.
 * German texts, override-first (a project replaces this file under its override path).
 *
 * @var string $state    confirm | already | test | invalid (Unsubscriptions)
 * @var string $email    the recipient's address (confirm, already)
 * @var bool   $justDone the POST just unsubscribed (display flag `?erledigt=1`, authorises nothing)
 * @var string $postUrl  /abmelden/bestaetigen/<token>
 *
 * The hidden field `List-Unsubscribe=One-Click` is REQUIRED in an override too: the POST unsubscribes
 * only with the RFC 8058 body (UnsubscribeController::ONE_CLICK_FIELD), else it answers 400.
 */
?>
<?php if ($state === 'invalid'): ?>
    <h1>Link ungültig</h1>
    <p>Dieser Abmeldelink ist ungültig. Bitte prüfen Sie, ob er vollständig aus der E-Mail übernommen wurde.</p>
<?php elseif ($state === 'already'): ?>
    <h1>Abgemeldet</h1>
    <?php if ($justDone): ?>
    <p>Sie wurden abgemeldet. An <strong><?= e($email) ?></strong> senden wir keinen Newsletter mehr.</p>
    <?php else: ?>
    <p>Die Adresse <strong><?= e($email) ?></strong> ist bereits abgemeldet.</p>
    <?php endif; ?>
<?php elseif ($state === 'test'): ?>
    <h1>Testlink</h1>
    <p class="nl-note">Dieser Link stammt aus einer Testmail — hier wird nichts geändert.</p>
    <form method="post" action="<?= e($postUrl) ?>">
        <input type="hidden" name="List-Unsubscribe" value="One-Click">
        <button type="submit">Abmelden</button>
    </form>
<?php else: ?>
    <h1>Newsletter abbestellen</h1>
    <p>Möchten Sie <strong><?= e($email) ?></strong> vom Newsletter abmelden? Sie erhalten danach keinen Newsletter mehr an diese Adresse.</p>
    <form method="post" action="<?= e($postUrl) ?>">
        <input type="hidden" name="List-Unsubscribe" value="One-Click">
        <button type="submit">Abmelden</button>
    </form>
<?php endif; ?>
