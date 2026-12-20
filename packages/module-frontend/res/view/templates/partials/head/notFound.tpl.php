<?php
/**
 * Head of the 404 page, in place of `seo`, `social` and `structured-data` (Main\ErrorController).
 *
 * @var \Z77\Core\Libraries\Seo\SiteIdentity $site
 */
?>
<title><?= e(t('errorPage.notFound.title') . ($site->name !== '' ? ' – ' . $site->name : '')) ?></title>
<meta name="robots" content="noindex">
