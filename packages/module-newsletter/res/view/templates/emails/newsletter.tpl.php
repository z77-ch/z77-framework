<?php
/**
 * THE newsletter layout (ADR-062 decision 2) — one layout for every newsletter, rendered by
 * `Mail\NewsletterRenderer` for the queued mail, the test mail and the preview alike.
 * Override per project: override/z77/module/newsletter/res/view/templates/emails/newsletter.tpl.php
 *
 * Mail-safe on purpose: a 600 px table layout, inline styles only, no `<style>`, no web font, no
 * script. The parts:
 *
 *   - the PREHEADER (the line a client shows after the subject), hidden — not in the text half;
 *   - the LOGO slot `data-z77-inline="logo"` — filled at SEND time by the kernel's `InlineImages`
 *     (module-mandator answers its e-mail logo), in the preview as a `data:` URI; never a path
 *     here. An override MUST keep it (mail.md: the logo stays the inline slot);
 *   - one ROW per block, in order (the block's HTML is trusted: every block escapes its data);
 *   - the FOOT: a divider, the COMPANY (`MailCompany` — name, address line, contact line; none
 *     registered → no company) and the fixed line of the kind: a MARKETING newsletter (both
 *     advertising Arten, «Werbung mit Einwilligung» and «Werbung an Kunden») offers the refusal and
 *     links the unsubscribe page (decision 10/13; one sentence true for both, owner 2026-12-06), a
 *     SERVICE mail says it belongs to a service and has no unsubscribe link. The texts are neutral
 *     (no «Sie», no «du» — the e-mail standard of 2026-11-13).
 *
 * The text half is this layout read by `HtmlToText` with one marker row in place of the blocks:
 * keep the foot's link a plain `<a href>` (it must appear in both halves, `URI_COUNT_ODD`).
 * Placeholders (`{name}`, the source's names) are filled AFTER this template, in one pass.
 *
 * @var list<string>                          $blocks         the rendered blocks
 * @var string                                $subject
 * @var string                                $preheader      '' = none
 * @var string                                $kind           marketing | service
 * @var string                                $unsubscribeUrl the unsubscribe page ('' for service)
 * @var array{primary: string, text: string, background: string} $brand hex colours (validated)
 * @var \Z77\Shared\Mail\MailCompany|null     $mailCompany
 * @var string                                $mailLanguage
 */
$font = 'font-family:Arial,Helvetica,sans-serif;';
?>
<!DOCTYPE html>
<html lang="<?= e($mailLanguage) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($subject) ?></title>
</head>
<body style="margin:0;padding:0;background-color:<?= e($brand['background']) ?>;">
<?php if (trim($preheader) !== ''): ?>
<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;color:<?= e($brand['background']) ?>;"><?= e($preheader) ?></div>
<?php endif; ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:<?= e($brand['background']) ?>;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:#ffffff;border:1px solid #e0e0e0;">
                <tr>
                    <td style="padding:32px 32px 0;<?= $font ?>">
                        <p data-z77-inline="logo" style="margin:0 0 24px;"></p>
                    </td>
                </tr>
                <?php foreach ($blocks as $blockHtml): ?>
                <tr>
                    <td style="padding:0 32px 20px;<?= $font ?>font-size:15px;line-height:1.55;color:<?= e($brand['text']) ?>;"><?= raw($blockHtml) ?></td>
                </tr>
                <?php endforeach; ?>
                <tr>
                    <td style="padding:12px 32px 32px;<?= $font ?>">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;">
                            <tr>
                                <td style="border-top:1px solid #e0e0e0;font-size:0;line-height:0;">&nbsp;</td>
                            </tr>
                        </table>
                        <?php if ($mailCompany !== null): ?>
                        <p style="margin:0 0 12px;font-size:11.5px;line-height:1.55;color:#6b6b6b;"><?php
                            $footLines = array_values(array_filter([$mailCompany->addressLine, $mailCompany->contactLine], static fn(string $l): bool => trim($l) !== ''));
                            ?><?php if (trim($mailCompany->name) !== ''): ?><strong style="color:#444444;"><?= e($mailCompany->name) ?></strong><?= $footLines !== [] ? '<br>' : '' ?><?php endif; ?><?= implode('<br>', array_map(static fn(string $l): string => e($l), $footLines)) ?></p>
                        <?php endif; ?>
                        <?php if ($kind === 'marketing'): ?>
                        <p style="margin:0;font-size:11.5px;line-height:1.55;color:#6b6b6b;">Keine weiteren Nachrichten dieser Art erhalten: <a href="<?= e($unsubscribeUrl) ?>" style="color:#6b6b6b;text-decoration:underline;">Abmelden</a></p>
                        <?php else: ?>
                        <p style="margin:0;font-size:11.5px;line-height:1.55;color:#6b6b6b;">Diese Nachricht gehört zu einem bezogenen Dienst und wird darum ohne Abmeldelink versandt.</p>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
