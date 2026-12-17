<?php

namespace Z77\Module\Newsletter\Block\Builtin;

use Z77\Core\DI;
use Z77\Module\Newsletter\Block\AbstractMailBlock;
use Z77\Module\Newsletter\Block\MailImage;
use Z77\Module\Newsletter\Block\MailRenderContext;
use Z77\Module\Newsletter\Marketing\AdvertisingTexts;
use Z77\Module\Newsletter\NewsletterLinks;
use Z77\Shared\Content\BlockSchemaValidator;

/**
 * What the seven built-in blocks share (ADR-062 decision 2): the TARGET of a button or an image and
 * the picked photo.
 *
 * A target is EITHER a recipient link — a select of the declared `newsletterLinks` names (the
 * recipient's own page, its token added by {@see MailRenderContext::linkUrl()}; never typed text) and
 * the framework's «Werbung ein- / ausschalten» ({@see MailRenderContext::advertisingUrl()}) —
 * OR a typed address for everyone (`https://…`, `mailto:…`, a site path `/…` made absolute on
 * `CANONICAL_BASE_URL`). A placeholder in the address is refused (ADR-062): the render throws, the
 * send dialog reports it first ({@see \Z77\Module\Newsletter\Mail\ContentCheck}).
 *
 * @internal the built-in blocks' base, not a seam
 */
abstract class BuiltinBlock extends AbstractMailBlock
{
    /** The content column of the 600 px layout (600 − 2 × 32 px padding). */
    protected const COLUMN = 536;

    protected const FONT = 'font-family:Arial,Helvetica,sans-serif;';

    /** The `link` field: the declared recipient links and the framework's advertising page, '' = none. */
    protected static function linkField(): array
    {
        $options = ['' => '— kein Empfänger-Link —'];
        $links   = NewsletterLinks::fromModules(DI::getModuleManager());
        foreach ($links->names() as $name) {
            $options[$name] = $links->label($name);
        }
        $options[NewsletterLinks::ADVERTISING] = 'Werbung ein- / ausschalten';

        return ['key' => 'link', 'kind' => 'select', 'label' => 'Empfänger-Link', 'options' => $options, 'default' => ''];
    }

    /** The `url` field: an address for everyone. */
    protected static function urlField(string $label = 'oder Adresse'): array
    {
        return ['key' => 'url', 'kind' => 'url', 'label' => $label, 'maxLength' => 2000];
    }

    /** The `document` + `alt` fields of a picked photo (alt required — mail.md, the newsletter image exception). */
    protected static function imageFields(): array
    {
        return [
            ['key' => 'document', 'kind' => 'document', 'label' => 'Bild', 'accept' => 'image', 'required' => true],
            ['key' => 'alt', 'kind' => 'text', 'label' => 'Bildbeschreibung (Alternativtext)', 'required' => true, 'maxLength' => 200],
        ];
    }

    protected static function str(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    protected static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * The absolute target of a button / image, null = none chosen.
     *
     * @throws \OutOfBoundsException     an undeclared recipient link
     * @throws \InvalidArgumentException an address with a placeholder, or one a mail cannot open
     */
    protected function target(array $data, MailRenderContext $context): ?string
    {
        $link = self::str($data, 'link');
        if ($link === NewsletterLinks::ADVERTISING) {
            return $context->advertisingUrl();
        }
        if ($link !== '') {
            return $context->linkUrl($link);
        }
        $typed = self::str($data, 'url');
        if ($typed === '') {
            return null;
        }

        return $context->url($typed) ?? throw new \InvalidArgumentException("Die Adresse «{$typed}» lässt sich in einem Mail nicht öffnen (https://…, mailto:… oder /pfad).");
    }

    /** @return list<string> what is wrong with the target fields, before any render */
    protected static function targetProblems(array $data, bool $required): array
    {
        $link  = self::str($data, 'link');
        $typed = self::str($data, 'url');
        if ($link !== '' && $typed !== '') {
            return ['Entweder ein Empfänger-Link oder eine Adresse — nicht beides.'];
        }
        if ($link === NewsletterLinks::ADVERTISING) {
            // A wrong text of the project would answer every recipient with an error page: say it before the send.
            try {
                AdvertisingTexts::fromModules(DI::getModuleManager());
            } catch (\RuntimeException $e) {
                return ['Die Texte der Seite «Werbung ein- / ausschalten» sind fehlerhaft: ' . $e->getMessage()];
            }
        } elseif ($link !== '' && !NewsletterLinks::fromModules(DI::getModuleManager())->has($link)) {
            return ["Der Empfänger-Link «{$link}» ist nicht (mehr) deklariert."];
        }
        if ($typed !== '' && preg_match('~^(https?://|mailto:|/(?!/))~i', $typed) !== 1) {
            return ["Die Adresse «{$typed}» lässt sich in einem Mail nicht öffnen (https://…, mailto:… oder /pfad)."];
        }
        if ($required && $link === '' && $typed === '') {
            return ['Ein Ziel fehlt: ein Empfänger-Link oder eine Adresse.'];
        }

        return [];
    }

    /**
     * The picked photo, sized for a column of $maxWidth px: the derived file's URL with the DISPLAY
     * width / height (Outlook draws the attributes, not CSS).
     *
     * @return array{0: MailImage, 1: int, 2: int}
     * @throws \RuntimeException the document is no mail image
     */
    protected function photo(array $data, MailRenderContext $context, int $maxWidth): array
    {
        $id    = BlockSchemaValidator::documentId($data['document'] ?? null);
        $image = $id !== null ? $context->image($id) : null;
        if ($image === null) {
            throw new \RuntimeException('Bild Nr. ' . ($id ?? '?') . ' lässt sich nicht als Mailbild zeigen.');
        }
        $width  = min($maxWidth, $image->width);
        $height = max(1, (int) round($image->height * $width / $image->width));

        return [$image, $width, $height];
    }

    /** The `<img>` of a photo (alt, width and height required — mail.md). */
    protected static function img(MailImage $image, int $width, int $height, string $alt): string
    {
        return '<img src="' . self::e($image->url) . '" width="' . $width . '" height="' . $height . '" alt="' . self::e($alt) . '"'
            . ' style="display:block;width:100%;max-width:' . $width . 'px;height:auto;border:0;outline:none;text-decoration:none;">';
    }
}
