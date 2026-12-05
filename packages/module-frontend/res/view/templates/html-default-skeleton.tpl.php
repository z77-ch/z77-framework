<!DOCTYPE html>
<html lang="<?= e($language ?? 'de') ?>" class="fe">
<head>
    <?= $head ?? '' ?>
    <?= $css ?? '' ?>
    <?= $jsHead ?? '' ?>
</head>
<body>
    <?php /* The body slots print a string only: a section (or a layout variable) of that name fills them. A
       controller's view variable of the same name that is not a string (e.g. an array `$messages`) is not
       printed — the names are reserved (view-layer.md, VIEW-SKELETON-NAMES-001). */ ?>
    <?= is_string($header ?? null) ? $header : '' ?>
    <main>
        <?= is_string($main ?? null) ? $main : '' ?>
    </main>
    <?= is_string($footer ?? null) ? $footer : '' ?>
    <?= is_string($flash ?? null) ? $flash : '' ?>
    <?= is_string($messages ?? null) ? $messages : '' ?>
    <?php /* Content preview notice (ADR-044 addendum) — a project maps a partial to body level 'preview'. */ ?>
    <?= is_string($preview ?? null) ? $preview : '' ?>
    <?= is_string($adminOverlay ?? null) ? $adminOverlay : '' ?>
    <?= $jsFooter ?? '' ?>
</body>
</html>
