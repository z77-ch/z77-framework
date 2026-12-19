<!DOCTYPE html>
<?php
/** Public skeleton of module-newsletter (Ui/Config/layoutConfig) — the unsubscribe page, the advertising
 *  page, the sign-up's confirmation page and, if a project wants it, its own capability pages. A plain document: the brand mark, the page, no
 *  script, no csrf meta (the pages run without a session). Its few styles are inline, so the
 *  module ships no asset. A project overrides the layoutConfig (its skeleton and CSS) or this file.
 *
 *  `noindex` and `no-referrer` as meta on purpose: the token sits in the URL, and the brand mark
 *  links to the site root — the Referer must not carry it there. */
/** @var string $pageTitle */
?>
<html lang="<?= e($language ?? 'de') ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <?= $head ?? '' ?>
    <title><?= e($pageTitle ?? 'Newsletter') ?></title>
    <style>
        body { margin: 0; background: #f4f4f4; color: #222; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; }
        .nl-page { max-width: 34rem; margin: 3rem auto; padding: 2rem; background: #fff; border-radius: .5rem; }
        @media (max-width: 40rem) { .nl-page { margin: 1rem; padding: 1.5rem; } }
        .nl-brand { display: inline-block; margin-bottom: 1.5rem; color: inherit; font-weight: 600; text-decoration: none; }
        .nl-brand img { max-height: 3rem; width: auto; }
        .nl-page h1 { margin: 0 0 1rem; font-size: 1.5rem; text-wrap: balance; }
        .nl-page button { padding: .6rem 1.4rem; border: 0; border-radius: .3rem; background: #222; color: #fff; font: inherit; cursor: pointer; }
        .nl-page button:disabled { background: #e4e4e4; color: #595959; cursor: default; }
        .nl-address { display: inline-block; max-width: 100%; overflow-wrap: anywhere; }
        .nl-answers { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.5rem; }
        .nl-note { padding: .75rem 1rem; background: #fff6d6; border-radius: .3rem; }
    </style>
    <?= $css ?? '' ?>
    <?= $jsHead ?? '' ?>
</head>
<body>
    <div class="nl-page">
        <?= $this->partial('partials/brandMark', ['class' => 'nl-brand'], 'Z77\\Shared') ?>
        <main>
            <?= $main ?? '' ?>
        </main>
    </div>
    <?= $jsFooter ?? '' ?>
</body>
</html>
