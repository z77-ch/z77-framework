<?php
/**
 * An open sign-up's ⋮ context menu (core.js «context menu», MENU-001; board `AnmeldungListe`): «Öffnen», then
 * what the request allows and the user's role reaches — the trait's `signUpActions()`. Each opens a window; the
 * server checks again. Only the items: no header, no close.
 *
 * @var \Z77\Module\Newsletter\SignUp\Entities\SignUpRequest $signUp
 * @var list<string> $actions  `release` | `resend` | `repeat` | `discard`
 * @var string $region  the list region the windows answer to
 * @var string $actionBase
 */
$item = static function (string $path, string $icon, string $label, bool $danger = false) use ($signUp, $region, $actionBase): string {
    $url = $actionBase . '/' . $path . '?id=' . $signUp->getId();

    return '<a class="be-menu__item' . ($danger ? ' be-menu__item--danger' : '') . '" role="menuitem" href="' . e($url) . '" data-window-open="' . e($url) . '" data-origin="region:' . e($region) . '">'
        . '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $icon . '"/></svg> ' . e($label) . '</a>';
};
?>
<div class="be-menu" role="menu" aria-label="Aktionen — «<?= e($signUp->getEmail()) ?>»">
    <?= raw($item('detail', 'icon-eye', 'Öffnen')) ?>

    <?php foreach ($actions as $action): ?>
    <?= raw(match ($action) {
        'release' => $item('release', 'icon-check', 'Freigeben …'),
        'resend'  => $item('resend', 'icon-mail', 'Mail erneut senden …'),
        'repeat'  => $item('repeat', 'icon-play', 'Nochmals versuchen …'),
        'discard' => $item('discard', 'icon-trash', 'Verwerfen …', true),
    }) ?>

    <?php endforeach; ?>
</div>
