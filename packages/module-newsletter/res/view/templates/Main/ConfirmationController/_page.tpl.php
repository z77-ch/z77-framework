<?php
/**
 * The page where a person confirms a public sign-up (ConfirmationController) — shared by the GET page and the
 * POST's re-render. Override-first, for another LOOK only: every text comes from SignUp\SignUpTexts, where a
 * project replaces the ones it words differently.
 *
 * @var string $state       pending | done | earlier | failed | blocked | withdrawn | refused | released-failed |
 *                         released-refused | expired | invalid
 * @var string $heading     the heading of the state, plain text (the browser tab too)
 * @var string $maskedEmail «k…@example.ch»; '' = the page must not tell it (expired, invalid)
 * @var list<string> $summary the hand-over's lines about what is being confirmed, plain text — `pending` only
 * @var string $reason      why the hand-over refused, plain text — `refused` only
 * @var string $postUrl     /bestaetigung/bestaetigen/<token> — `pending` only
 * @var array<string, string> $texts the keys `page…` of SignUpTexts, plain text, NOT escaped; {adresse} unfilled
 */
// Escaped first, then the address is put in, escaped too.
$address = '<strong class="nl-address">' . e($maskedEmail) . '</strong>';
$say     = static fn(string $key): string => str_replace(\Z77\Module\Newsletter\SignUp\SignUpTexts::ADDRESS, $address, e($texts[$key]));
?>
    <h1><?= e($heading) ?></h1>
<?php if ($state === 'pending'): ?>
    <p><?= $say('pageText') ?></p>
    <?php if ($summary !== []): ?>
    <p><?= implode('<br>', array_map(static fn(string $line): string => e($line), $summary)) ?></p>
    <?php endif; ?>
    <form method="post" action="<?= e($postUrl) ?>" class="nl-answers">
        <button type="submit"><?= $say('pageButton') ?></button>
    </form>
<?php elseif ($state === 'refused'): ?>
    <p><?= e($reason) ?></p>
<?php else: ?>
    <p><?= $say(match ($state) {
        'done'    => 'pageDoneText',
        'earlier' => 'pageEarlierText',
        'failed'  => 'pageFailedText',
        'blocked' => 'pageBlockedText',
        'withdrawn' => 'pageWithdrawnText',
        'released-failed'  => 'pageReleasedFailedText',
        'released-refused' => 'pageReleasedRefusedText',
        'expired' => 'pageExpiredText',
        default   => 'pageInvalidText',
    }) ?></p>
<?php endif; ?>
