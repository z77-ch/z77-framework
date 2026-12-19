<?php
/** ConfirmationController::confirmAction — the shared page (_page). */
?>
<?= $this->partial('Main/ConfirmationController/_page', [
    'state'       => $state,
    'heading'     => $heading,
    'maskedEmail' => $maskedEmail,
    'summary'     => $summary,
    'reason'      => $reason,
    'postUrl'     => $postUrl,
    'texts'       => $texts,
], 'Z77\Module\Newsletter') ?>
