<?php
/**
 * The thank-you page of the default sign-up form (ADR-064 decision 9, board S3) — the same for every submit,
 * built like the website's own thank-you page: its section «hero».
 *
 * @var string $heading
 * @var string $text
 */
?>
<?= $this->partial('partials/sections/hero', [
    'section' => ['eyebrow' => '', 'title' => $heading, 'subline' => $text, 'edit' => ''],
], 'Z77\\Module\\Frontend') ?>
