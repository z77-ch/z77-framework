<?php
/**
 * The page where a person switches advertising on or off (AdvertisingController) — shared by the GET page
 * and the POST's re-render. Override-first, for another LOOK only: every text comes from
 * Marketing\AdvertisingTexts, where a project replaces the ones it words differently.
 *
 * @var string $state       never_asked | yes | no | blocked | expired | test | invalid
 * @var string $answer      never_asked | yes | no; '' = the page must not tell it (expired, test, invalid)
 * @var string $maskedEmail «k…@example.ch»; '' = the page must not tell it
 * @var bool   $justDone    the POST just stored the answer (display flag `?erledigt=1`, authorises nothing)
 * @var string $postUrl     /mail-einstellungen/bestaetigen/<token>
 * @var array<string, string> $texts key => plain text, NOT escaped (AdvertisingTexts::DEFAULTS lists the keys)
 *
 * An override needs the two buttons `name="answer"` with `value="yes"` and `value="no"`: the POST takes
 * nothing else (400). A disabled button is for the eye only, the server decides again.
 */
$noYes = in_array($state, ['expired', 'blocked'], true) || $answer === 'yes';
$noNo  = $answer === 'no';
// Escaped first, then the address is put in, escaped too.
$address = '<strong class="nl-address">' . e($maskedEmail) . '</strong>';
$say     = static fn(string $key): string => str_replace(\Z77\Module\Newsletter\Marketing\AdvertisingTexts::ADDRESS, $address, e($texts[$key]));
$saved   = $justDone ? $say('saved') . ' ' : '';
?>
<?php if ($state === 'invalid'): ?>
    <h1><?= $say('invalidHeading') ?></h1>
    <p><?= $say('invalidText') ?></p>
<?php else: ?>
    <?php if ($state === 'test'): ?>
    <h1><?= $say('testHeading') ?></h1>
    <p class="nl-note"><?= $say('testText') ?></p>
    <?php elseif ($state === 'expired'): ?>
    <h1><?= $say('expiredHeading') ?></h1>
    <p><?= $say('expiredText') ?></p>
    <?php elseif ($state === 'blocked'): ?>
    <h1><?= $say('title') ?></h1>
    <?php if ($justDone && $answer === 'no'): ?>
    <p><?= $say('blockedNoText') ?></p>
    <?php endif; ?>
    <p><?= $say('blockedText') ?></p>
    <?php elseif ($state === 'yes'): ?>
    <h1><?= $say('yesHeading') ?></h1>
    <p><?= $saved . $say('yesText') ?></p>
    <?php elseif ($state === 'no'): ?>
    <h1><?= $say('noHeading') ?></h1>
    <p><?= $saved . $say($maskedEmail !== '' ? 'noText' : 'expiredNoText') ?></p>
    <?php else: ?>
    <h1><?= $say('title') ?></h1>
    <p><?= $say('question') ?></p>
    <?php endif; ?>
    <?php if ($maskedEmail !== '' || $state !== 'no'): ?>
    <form method="post" action="<?= e($postUrl) ?>" class="nl-answers">
        <button type="submit" name="answer" value="yes"<?= $noYes ? ' disabled' : '' ?>><?= $say('yesButton') ?></button>
        <button type="submit" name="answer" value="no"<?= $noNo ? ' disabled' : '' ?>><?= $say('noButton') ?></button>
    </form>
    <?php endif; ?>
<?php endif; ?>
