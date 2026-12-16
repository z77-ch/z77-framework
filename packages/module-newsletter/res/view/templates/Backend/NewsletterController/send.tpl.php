<?php
/**
 * «Senden …» — THE confirmation (board «Newsletter · 2», section 4), a window over the newsletter
 * window (mask `newsletter-send`). At opening the list is computed again and everything is checked
 * (`SendCheck`); the click checks AGAIN on the server.
 *
 *   - the button names the count and is green (here is written): «448 E-Mails senden»;
 *   - ONE time, one green button (owner 2026-12-16): it sends at the time in «Senden am» (POST
 *     `when=at`) — a time in the field is never ignored. An empty or half-filled field is refused,
 *     never read as «now» (the browser posts both as '');
 *   - «Sofort senden» is its own, secondary button (`when=now`) under the field. The green one is the
 *     form's FIRST submit button, so Enter in a field never sends at once;
 *   - «Testbetrieb: alle Mails gehen an …» on a non-production door — the newsletter is a
 *     «Testversand» then;
 *   - «Senden nicht möglich (n)» — the blocking errors; no button then;
 *   - «Warnungen (n)» — shown only, the button sends anyway (owner, board question 3);
 *   - «An n Empfänger senden · Dauer etwa N Minuten», Betreff, Empfänger (source + parameters),
 *     Art (the fact line of newsletter-sources-bauplan Q8 — shown, not ticked off);
 *   - «Senden als» (NEWSLETTER-SENDER-001 — the shared `partials/senderIdentityField`, as the debtor
 *     documents): the user's identities, the first preselected; none → the hint and NO button
 *     (neither the green one nor «Sofort senden»), the POST refuses as well;
 *   - «Senden am»: date and time, now + 5 minutes is filled in — the recipients are computed again
 *     at that time, the ones excluded by hand stay out.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var \Z77\Module\Newsletter\Mail\CheckResult $check
 * @var list<string> $errors   the click's refusal (the server's check again, a bad date)
 * @var string $at
 * @var int    $minutes
 * @var string $sourceLabel
 * @var string $parameters
 * @var string $basisLabel «Werbung mit Einwilligung» | «Werbung an Kunden» | «Mitteilung (keine Werbung)»
 * @var array{identities: array<int, string>, selected: int, missing: string, editUrl: string, field: string} $senders
 *      «Senden als» (`SenderIdentities::viewModel()`)
 * @var bool   $window
 * @var string $origin
 * @var string $csrfToken
 * @var string $actionBase
 */
$window   = !empty($window);
$id       = (int) $newsletter->getId();
$title    = $newsletter->getTitle() . ' senden';
$winAttr  = $window ? ' data-window="newsletter-send" data-window-entity="newsletter-send:' . $id . '" data-window-title="' . e($title) . '" data-window-width="40rem"' : '';
$problems = array_values(array_unique([...$errors, ...$check->problems]));
$blocked  = $check->problems !== [];
$senders  = $senders ?? ['identities' => []];
$canSend  = !$blocked && $senders['identities'] !== [];
$n        = $check->recipients;
$mails    = $n === 1 ? '1 E-Mail' : $n . ' E-Mails';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/send?id=' . $id) ?>" class="be-list__section" autocomplete="off" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?= $this->partial('partials/modalActions', [
            'submit'      => $canSend ? $mails . ' senden' : '',
            'kind'        => 'confirm',
            'submitAttrs' => ['name' => 'when', 'value' => 'at'],
            'cancel'      => $window ? '' : 'Zurück',
            'cancelHref'  => $window ? '' : $actionBase . '/edit?id=' . $id,
        ], 'Z77\\Shared') ?>
        <?php if (!$window): ?><h2 class="be-list__section-title"><?= e($title) ?></h2><?php endif; ?>

        <?php if ($check->redirectTo !== ''): ?>
        <div class="be-modal__alert" role="status" data-nl-test-door>Testbetrieb: alle Mails gehen an <?= e($check->redirectTo) ?></div>
        <?php endif; ?>
        <?php if ($problems !== []): ?>
        <div class="be-modal__alert be-modal__alert--error" role="alert" data-nl-send-problems>
            <strong>Senden nicht möglich (<?= count($problems) ?>)</strong>
            <?php foreach ($problems as $problem): ?><div><?= e($problem) ?></div><?php endforeach; ?>
        </div>
        <?php endif; ?>
        <?php if ($check->warnings !== []): ?>
        <div class="be-modal__alert" role="status" data-nl-send-warnings>
            <strong>Warnungen (<?= count($check->warnings) ?>)</strong>
            <?php foreach ($check->warnings as $warning): ?><div><?= e($warning) ?></div><?php endforeach; ?>
        </div>
        <?php endif; ?>

        <p><strong>An <?= $n ?> Empfänger senden</strong><?= $minutes > 0 ? ' · Dauer etwa ' . $minutes . ($minutes === 1 ? ' Minute' : ' Minuten') : '' ?><?= $check->excluded > 0 ? ' · ' . $check->excluded . ' ausgeschlossen' : '' ?></p>
        <div class="be-list__facts">
            <div><span class="be-list__cell--muted">Betreff:</span> <?= e($newsletter->getSubject()) ?></div>
            <div><span class="be-list__cell--muted">Empfänger:</span> <?= e($sourceLabel . ($parameters !== '' ? ' · ' . $parameters : '')) ?></div>
            <div data-nl-basis><span class="be-list__cell--muted">Art:</span> <?= e($basisLabel) ?></div>
            <?php if ($check->rate !== ''): ?><div><span class="be-list__cell--muted">Tempo:</span> <?= e($check->rate) ?></div><?php endif; ?>
        </div>
        <?= $this->partial('partials/senderIdentityField', $senders, 'Z77\\Shared') ?>

        <?php if ($canSend): ?>
        <div class="be-form__section">Wann senden</div>
        <div class="be-form__field" data-z77-field-wrapper data-help-key="at">
            <label for="nl-send-<?= $id ?>-at">Senden am</label>
            <input type="datetime-local" id="nl-send-<?= $id ?>-at" name="at" value="<?= e($at) ?>">
        </div>
        <div style="margin-top:var(--space-4)"><button type="submit" class="be-btn be-btn--ghost" name="when" value="now" title="Ohne die Zeit im Feld — der Versand beginnt gleich">Sofort senden</button></div>
        <?php endif; ?>
    </form>
</div>
