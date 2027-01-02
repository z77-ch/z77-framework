<?php
/**
 * Link previews (Open Graph + Twitter card). Everything comes from the page or
 * the module config — no placeholder is printed (the starter used to ship
 * "Portfolio von Max Mustermann" / example.com on every page):
 *   - title / description: the page's SEO metadata (per language); the title
 *     falls back to `site.name`, a missing description leaves its tags out
 *   - url: the page's canonical, so a shared link previews the indexed address
 *   - site_name, locale: module config `site` (see Z77\Core\Libraries\Seo\SiteIdentity);
 *     a missing entry leaves its tag out
 *   - image (+ size, alt): `$pagePreview->image()` — the page's own, its metadata's, the
 *     start page's, the module config's, in that order; none leaves the tags out
 *
 * @var \Z77\Shared\Entities\MetaData|null $metaData
 * @var \Z77\Core\Libraries\Seo\SiteIdentity $site
 * @var \Z77\Core\Libraries\Seo\PagePreview $pagePreview
 * @var \Z77\Core\Libraries\Seo\SeoLinks $seo  canonical/hreflang, built on first read (reads as an array)
 */
$ogTitle       = $metaData?->getTitle() ?: $site->name;
$ogDescription = $metaData?->getDescription() ?: '';
$ogImage       = $pagePreview->image();
?>
<!-- Open Graph -->
<meta property="og:type" content="website">
<?php if ($site->name !== ''): ?>
<meta property="og:site_name" content="<?= e($site->name) ?>">
<?php endif; ?>
<?php if ($site->locale !== ''): ?>
<meta property="og:locale" content="<?= e($site->locale) ?>">
<?php endif; ?>
<?php if ($ogTitle !== ''): ?>
<meta property="og:title" content="<?= e($ogTitle) ?>">
<?php endif; ?>
<?php if ($ogDescription !== ''): ?>
<meta property="og:description" content="<?= e($ogDescription) ?>">
<?php endif; ?>
<meta property="og:url" content="<?= e($seo['canonical']) ?>">
<?php if ($ogImage !== null): ?>
<meta property="og:image" content="<?= e($ogImage->url) ?>">
<?php if ($ogImage->width > 0 && $ogImage->height > 0): ?>
<meta property="og:image:width" content="<?= $ogImage->width ?>">
<meta property="og:image:height" content="<?= $ogImage->height ?>">
<?php endif; ?>
<?php if ($ogImage->alt !== ''): ?>
<meta property="og:image:alt" content="<?= e($ogImage->alt) ?>">
<?php endif; ?>
<?php endif; ?>

<!-- Twitter Cards -->
<meta name="twitter:card" content="<?= $ogImage !== null ? 'summary_large_image' : 'summary' ?>">
<?php if ($ogTitle !== ''): ?>
<meta name="twitter:title" content="<?= e($ogTitle) ?>">
<?php endif; ?>
<?php if ($ogDescription !== ''): ?>
<meta name="twitter:description" content="<?= e($ogDescription) ?>">
<?php endif; ?>
<?php if ($ogImage !== null): ?>
<meta name="twitter:image" content="<?= e($ogImage->url) ?>">
<?php endif; ?>
