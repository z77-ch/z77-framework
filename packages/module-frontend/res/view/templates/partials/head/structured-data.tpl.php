<?php
/** @var \Z77\Shared\Entities\MetaData|null $metaData */
// JSON_HEX_TAG / JSON_HEX_AMP: the editor-entered LD must not close the <script> block
// (`</script>` with JSON_UNESCAPED_SLASHES) or open a comment in it (`<!--`).
$ld = $metaData?->getApplicationLd() ?? [];
?>
<?php if (!empty($ld)): ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
