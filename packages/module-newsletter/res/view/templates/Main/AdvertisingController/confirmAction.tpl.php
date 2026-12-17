<?php
/** AdvertisingController::confirmAction — the shared page (_page). */
?>
<?= $this->partial('Main/AdvertisingController/_page', [
    'state'       => $state,
    'answer'      => $answer,
    'maskedEmail' => $maskedEmail,
    'justDone'    => $justDone,
    'postUrl'     => $postUrl,
    'texts'       => $texts,
], 'Z77\Module\Newsletter') ?>
