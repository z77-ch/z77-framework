<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Core\DI;
use Z77\Module\Newsletter\Block\MailBlock;
use Z77\Module\Newsletter\Block\MailRenderContext;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Shared\Mail\HtmlToText;
use Z77\Shared\Mail\MailCompany;
use Z77\Shared\Mail\Placeholders;

/**
 * THE render pipeline of a newsletter mail (ADR-062, bauplan stage 2) — one path for the queued
 * mail (stage 3), the test mail and the preview, so the preview body is byte-identical to the
 * queued one (acceptance criterion 3; only the preview then fills the logo slot, {@see DraftMails}).
 *
 * ```text
 * blocks → each block's render() / renderText() with the recipient's MailRenderContext
 *        → the layout `emails/newsletter` (override-first, Z77\Module\Newsletter): 600 px table,
 *          inline styles, the inline `logo` slot, the block rows, the foot = MailCompany + the
 *          unsubscribe line (marketing) / the fixed service line (service)
 *        → placeholders (kernel `Placeholders`, ONE pass, known names only: `{name}` + the
 *          source's declared names; HTML-escaped in the HTML half, the subject flattened)
 *        → RenderedMail {subject, html, text, listUnsubscribe}
 * ```
 *
 * The TEXT half: every block's `renderText()` (null = derived from its HTML by `HtmlToText`),
 * joined by blank lines, inside the text of the same layout (the layout rendered once more with
 * one marker row in place of the blocks and read by `HtmlToText`) — so the foot and its
 * unsubscribe link are in both halves, and both carry the same links (`URI_COUNT_ODD`).
 *
 * A throw anywhere in a block (its render, `linkUrl()` of an undeclared name, an address with a
 * placeholder, a missing `CANONICAL_BASE_URL`) fails THAT recipient: {@see RecipientNotSendable}
 * «nicht versendbar: Block 2 (Button): …» — never the newsletter.
 *
 * No session, no request, no current user: the cron process renders with the same pipeline.
 *
 * @internal
 */
final class NewsletterRenderer
{
    public const TEMPLATE  = 'emails/newsletter';
    public const NAMESPACE = 'Z77\\Module\\Newsletter';

    /** The unsubscribe page and its one-click POST (decision 10; the routes are stage 4's). */
    public const UNSUBSCRIBE_PAGE = '/abmelden/{token}';
    public const UNSUBSCRIBE_POST = '/abmelden/bestaetigen/{token}';

    /**
     * The page where the person switches advertising on or off, and its POST (ADR-063 decision 17) —
     * in a mail only as the target of a block ({@see MailRenderContext::advertisingUrl()}), NEVER in the
     * `List-Unsubscribe` header: a mail client posts to that one unasked.
     */
    public const ADVERTISING_PAGE = '/mail-einstellungen/{token}';
    public const ADVERTISING_POST = '/mail-einstellungen/bestaetigen/{token}';

    /** The framework's own placeholder: the recipient's display name. */
    public const NAME_PLACEHOLDER = 'name';

    /** Stands for the blocks while the layout is read for the text half. */
    private const TEXT_MARKER = 'Z77NEWSLETTERBLOCKS7f3c';

    private ?string $layout = null;

    private bool $companyResolved = false;

    private ?MailCompany $company = null;

    public function __construct(private MailEnvironment $environment)
    {
    }

    public static function create(?MailEnvironment $environment = null): self
    {
        return new self($environment ?? MailEnvironment::fromModules(DI::getModuleManager()));
    }

    public function environment(): MailEnvironment
    {
        return $this->environment;
    }

    /**
     * One recipient's mail. `$purpose` {@see MailRenderContext::PURPOSE_TEST} for a test mail (every
     * token a `test` token, the subject NOT prefixed — the test mail does that).
     *
     * @throws RecipientNotSendable this recipient's mail cannot be rendered (the reason in the message)
     */
    public function render(Newsletter $newsletter, RecipientView $recipient, string $purpose = MailRenderContext::PURPOSE_SEND): RenderedMail
    {
        $view    = $newsletter->view();
        $context = new MailRenderContext($recipient, $view, $this->environment, $newsletter->tokens(), $purpose);

        $html = [];
        $text = [];
        foreach ($newsletter->getBlocks() as $index => $block) {
            [$type, $data] = self::split($block);
            $where = 'Block ' . ($index + 1);
            try {
                $renderer = $this->environment->blocks->get($type);
                $where   .= ' (' . $renderer->label() . ')';
                $html[]   = $renderer->render($data, $context);
                $plain    = $renderer->renderText($data, $context);
                $text[]   = trim($plain ?? (new HtmlToText())->convert($html[array_key_last($html)]));
            } catch (\Throwable $e) {
                throw RecipientNotSendable::because($where, $e);
            }
        }

        $unsubscribe = '';
        $oneClick    = '';
        if ($view->kind === RecipientSource::MARKETING) {
            try {
                $unsubscribe = $context->unsubscribeUrl(self::UNSUBSCRIBE_PAGE);
                $oneClick    = $context->unsubscribeUrl(self::UNSUBSCRIBE_POST);
            } catch (\Throwable $e) {
                throw RecipientNotSendable::because('Abmeldelink', $e);
            }
        }

        $placeholders = new Placeholders($this->values($newsletter, $recipient));
        $layoutHtml   = $this->layout($html, $newsletter->getSubject(), $newsletter->getPreheader(), $view->kind, $unsubscribe);
        $layoutText   = (new HtmlToText())->convert(
            $this->layout(['<p>' . self::TEXT_MARKER . '</p>'], $newsletter->getSubject(), '', $view->kind, $unsubscribe)
        );
        $bodyText = implode("\n\n", array_values(array_filter($text, static fn(string $t): bool => $t !== '')));

        return new RenderedMail(
            subject: $placeholders->subject($newsletter->getSubject()),
            html: $placeholders->html($layoutHtml),
            text: $placeholders->text(str_replace(self::TEXT_MARKER, $bodyText, $layoutText)),
            listUnsubscribe: $oneClick,
        );
    }

    /**
     * The placeholder names a newsletter knows: `{name}` and the names its source declares.
     *
     * @return list<string>
     */
    public function knownNames(Newsletter $newsletter): array
    {
        $names = [self::NAME_PLACEHOLDER];
        if ($this->environment->sources->has($newsletter->getSourceKey())) {
            foreach (array_keys($this->environment->sources->get($newsletter->getSourceKey())->placeholders()) as $name) {
                $names[] = (string) $name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * A stored block as type + the fields a block receives (`type` and the editor's `key` taken out).
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public static function split(mixed $block): array
    {
        $block = is_array($block) ? $block : [];
        $type  = (string) ($block['type'] ?? '');
        unset($block['type'], $block['key']);

        return [$type, $block];
    }

    /** @return array<string, string> every known name ⇒ the recipient's value ('' when the source gave none) */
    private function values(Newsletter $newsletter, RecipientView $recipient): array
    {
        $values = [];
        foreach ($this->knownNames($newsletter) as $name) {
            $values[$name] = $name === self::NAME_PLACEHOLDER ? $recipient->name : (string) ($recipient->values[$name] ?? '');
        }

        return $values;
    }

    /** @param list<string> $blocks the rendered blocks (trusted — every block escapes its data) */
    private function layout(array $blocks, string $subject, string $preheader, string $kind, string $unsubscribeUrl): string
    {
        $this->layout ??= (string) DI::getFileFinder()->getFirstTplMatch(self::TEMPLATE . '.tpl.php', self::NAMESPACE);

        return (static function (string $z77TplPath, array $z77TplContext): string {
            extract($z77TplContext, EXTR_SKIP);
            ob_start();
            include $z77TplPath;

            return (string) ob_get_clean();
        })($this->layout, [
            'blocks'         => $blocks,
            'subject'        => $subject,
            'preheader'      => $preheader,
            'kind'           => $kind,
            'unsubscribeUrl' => $unsubscribeUrl,
            'brand'          => $this->environment->brand,
            'mailCompany'    => $this->company(),
            'mailLanguage'   => 'de',
        ]);
    }

    /** The company of the foot (`MailCompany`), asked once; null where no module registers one. */
    private function company(): ?MailCompany
    {
        if (!$this->companyResolved) {
            $this->companyResolved = true;
            try {
                $this->company = MailCompany::current(DI::getModuleManager());
            } catch (\LogicException $e) {
                throw $e;   // two sources, a bad declaration — a programmer error, loud
            } catch (\Throwable) {
                $this->company = null;
            }
        }

        return $this->company;
    }
}
