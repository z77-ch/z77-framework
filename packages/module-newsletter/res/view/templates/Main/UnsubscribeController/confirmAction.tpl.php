<?php
/** UnsubscribeController::confirmAction — the shared page (_page). */
?>
<?= $this->partial('Main/UnsubscribeController/_page', [
    'state'    => $state,
    'email'    => $email,
    'justDone' => $justDone,
    'postUrl'  => $postUrl,
], 'Z77\Module\Newsletter') ?>
