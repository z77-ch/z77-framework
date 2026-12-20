<?php
/**
 * The website's 404 page, in the website's layout (routing.md «error pages»). A project writes its
 * own at `override/z77/module/frontend/res/view/templates/Main/ErrorController/notFound.tpl.php`,
 * or only other words: the keys `errorPage.notFound.*` in `override/z77/shared/res/i18n/<lang>.json`.
 * The requested address is not available here on purpose.
 */
?>
<section class="fe-hero">
    <div class="fe-container">
        <div class="fe-hero__eyebrow"><?= e(t('errorPage.notFound.label')) ?></div>
        <h1 class="fe-hero__title"><?= e(t('errorPage.notFound.title')) ?></h1>
        <p class="fe-hero__subline"><?= e(t('errorPage.notFound.text')) ?></p>
    </div>
</section>
<section class="fe-section">
    <div class="fe-container">
        <a class="fe-button" href="<?= e(localizedUrl('/')) ?>"><?= e(t('errorPage.notFound.home')) ?></a>
    </div>
</section>
