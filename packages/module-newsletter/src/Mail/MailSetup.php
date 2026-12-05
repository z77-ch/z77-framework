<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Core\DI;

/**
 * Whether this installation can send mail at all — two of the send dialog's blocking errors
 * (ADR-062 decision 5: «mail not configured», «empty fromAddress») and the test mail's check before
 * it writes its test row (bauplan stage 3). Read from the shared `config/client/mail.inc.php` the way
 * `Mailer::create()` and module-backend's `MailSenderCheck` read it: `enabled`, `fromAddress`.
 *
 * Without `fromAddress` every outbox mail would fail with «Message has no From address.» after its
 * attempts (mailing.md, owner decision open) — so the newsletter refuses to start instead.
 *
 * @internal
 */
final class MailSetup
{
    public const NOT_CONFIGURED = 'Der E-Mail-Versand ist nicht eingerichtet (config/client/mail.inc.php: enabled).';
    public const NO_FROM        = 'Der E-Mail-Absender fehlt (config/client/mail.inc.php: fromAddress).';

    public function __construct(public readonly bool $enabled, public readonly string $fromAddress)
    {
    }

    public static function fromConfig(): self
    {
        $config = DI::getConfigManager()->getBaseConfig('config/mail', throwError: false);

        return new self((bool) $config->get('enabled', false), trim((string) $config->get('fromAddress', '')));
    }

    /** @return list<string> German, blocking; empty when mail can go out */
    public function problems(): array
    {
        if (!$this->enabled) {
            return [self::NOT_CONFIGURED];
        }

        return $this->fromAddress === '' ? [self::NO_FROM] : [];
    }
}
