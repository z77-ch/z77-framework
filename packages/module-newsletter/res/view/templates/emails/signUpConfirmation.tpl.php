<?php
/**
 * The confirmation mail of the public sign-up — BODY (ADR-064 decision 5; build plan stage 3). Rendered by
 * the outbox at queue time inside the shared `emails/layout`; the plain-text half is derived from it by
 * `HtmlToText` when it is sent (block tags → line breaks, the button as «label (address)»), so both halves
 * carry the same link.
 *
 * Fixed text and the link ONLY: every sentence comes from `SignUp\SignUpTexts` (a project rewords them in
 * `signUpTextsConfig`, not here), filled with the hand-over's title and the link's end — never a value the
 * visitor typed and never the address. Plain text, escaped here.
 *
 * Override per project: override/z77/module/newsletter/res/view/templates/emails/signUpConfirmation.tpl.php
 * — it MUST keep the link and MUST NOT print anything of the request but what it is given.
 *
 * @var string $title the hand-over's title («Newsletter»)
 * @var string $url   the confirmation page `/bestaetigung/<token>`, absolute
 * @var string $until the end of the link's validity («25.12.2026, 17:43 Uhr»)
 * @var array{greeting: string, lead: string, button: string, fallback: string, validity: string, ignore: string} $texts
 *      the sentences, placeholders filled, NOT escaped
 */
?>
<p><?= e($texts['greeting']) ?></p>

<p><?= e($texts['lead']) ?></p>

<p>
    <a href="<?= e($url) ?>"
       style="display:inline-block;padding:10px 20px;background-color:#222222;color:#ffffff;text-decoration:none;">
        <?= e($texts['button']) ?>
    </a>
</p>

<p>
    <?= e($texts['fallback']) ?><br>
    <a href="<?= e($url) ?>"><?= e($url) ?></a>
</p>

<p><?= e($texts['validity']) ?></p>

<p><?= e($texts['ignore']) ?></p>
