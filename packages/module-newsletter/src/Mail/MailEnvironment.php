<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Block\MailBlocks;
use Z77\Module\Newsletter\NewsletterLinks;
use Z77\Module\Newsletter\Source\RecipientSources;

/**
 * What the render pipeline reads ONCE per process and hands to every recipient's render: the
 * registries (blocks, links, sources), the link origin (`CANONICAL_BASE_URL`), the content photos
 * and the brand values. No session, no request, no current user — the cron process and a backend
 * request build the same one.
 *
 * BRAND (ADR-062 decision 2: «two or three brand values per installation by config»): the module
 * config key `brand` holds only the DEVIATION from {@see BRAND_DEFAULTS} (Rule 2) —
 * `'brand' => ['primary' => '#0b5394']` in a project's `newsletterConfig` override. A value is a
 * hex colour (`#abc` / `#aabbcc`); anything else, or an unknown key, fails loud here: the values
 * go into style attributes of every mail.
 *
 * @internal built by the render pipeline
 */
final class MailEnvironment
{
    /** primary = buttons, links, headings' accent; text = body text; background = around the 600 px card. */
    public const BRAND_DEFAULTS = ['primary' => '#1a5fb4', 'text' => '#222222', 'background' => '#f4f4f4'];

    private const COLOUR = '/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/';

    public readonly MailText $text;

    /** @var array{primary: string, text: string, background: string} */
    public readonly array $brand;

    /** @param array<string, mixed> $brand the deviation from BRAND_DEFAULTS @throws \InvalidArgumentException a bad brand value */
    public function __construct(
        public readonly MailBlocks $blocks,
        public readonly NewsletterLinks $links,
        public readonly RecipientSources $sources,
        public readonly ImageSource $images,
        public readonly string $baseUrl,
        array $brand = [],
    ) {
        foreach ($brand as $key => $value) {
            if (!array_key_exists((string) $key, self::BRAND_DEFAULTS)) {
                throw new \InvalidArgumentException("❌ newsletterConfig 'brand': unknown key '{$key}' (" . implode('|', array_keys(self::BRAND_DEFAULTS)) . ').');
            }
            if (!is_string($value) || preg_match(self::COLOUR, $value) !== 1) {
                throw new \InvalidArgumentException("❌ newsletterConfig 'brand.{$key}' must be a hex colour (#abc or #aabbcc), got " . var_export($value, true) . '.');
            }
        }
        $this->brand = $brand + self::BRAND_DEFAULTS;
        $this->text  = new MailText($baseUrl, $this->brand['primary']);
    }

    /**
     * The installation's environment: every module's registries, `CANONICAL_BASE_URL` (or the
     * given base URL), the DMS photos, the brand of module config `newsletter`.
     */
    public static function fromModules(ModuleManager $modules, ?string $baseUrl = null, ?ImageSource $images = null): self
    {
        $baseUrl ??= defined('CANONICAL_BASE_URL') ? (string) CANONICAL_BASE_URL : '';
        $brand = $modules->getModuleConfig('newsletter')?->get('brand', []) ?? [];

        return new self(
            MailBlocks::fromModules($modules),
            NewsletterLinks::fromModules($modules),
            RecipientSources::fromModules($modules),
            $images ?? new DmsImages($baseUrl),
            rtrim($baseUrl, '/'),
            is_array($brand) ? $brand : ['brand' => $brand],
        );
    }
}
