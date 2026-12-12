<?php
/**
 * Notice to the account owner after a change of the second factor (security.md
 * MEM-TOTP-NOTIFY-001, owner 2026-12-12): switched on, removed, or reset by the operator.
 * Deliberately WITHOUT a link — the counterpart of the backend's «2FA wurde eingerichtet».
 * Sent by TotpSetup; every live session of the account has ended (on/off: all but the one
 * that made the change).
 *
 * Texts: `member.mail.totp.*` in the module dictionary (res/i18n), rendered in the account's
 * language (EmailMessage::language(), ADR-056).
 *
 * @var \Z77\Module\Member\Entities\MemberAccount $account
 * @var string $change 'on' | 'off' | 'reset'
 */
$name   = trim(($account->getFirstName() ?? '') . ' ' . ($account->getLastName() ?? ''));
$change = in_array($change ?? '', ['on', 'off', 'reset'], true) ? $change : 'on';
?>
<p><?= e($name !== '' ? t('member.mail.greetingName', ['name' => $name]) : t('member.mail.greeting')) ?></p>

<p>
    <?= e(t('member.mail.totp.' . $change . '.lead')) ?>
</p>

<p>
    <?= e(t('member.mail.totp.notYou')) ?>
</p>
