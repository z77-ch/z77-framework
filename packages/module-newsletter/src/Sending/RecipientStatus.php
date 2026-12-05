<?php

namespace Z77\Module\Newsletter\Sending;

use Z77\Module\Newsletter\RecipientView;

/**
 * One recipient of a send with its delivery as the outbox has it NOW (bauplan stage 3,
 * «per-recipient status from `deliveriesOf()`») — what the «Versand» tab lists (stage 5).
 *
 *   - `recipient` the frozen row (its `state` the newsletter's own: excluded, pending, queued,
 *     sent, failed — the job settles it from the outbox every pass);
 *   - `reason` why it was refused or failed («nicht versendbar: …», «Versand abgebrochen», the
 *     outbox's last error);
 *   - `delivery` the state of its CURRENT outbox row (`queued`, `sending`, `sent`, `failed`,
 *     `cancelled`), null when nothing was queued; `sentAt` when it went out; `outboxId` the row.
 *
 * {@see label()} is the plain German line the operator reads — no outbox vocabulary.
 *
 * @internal
 */
final class RecipientStatus
{
    public function __construct(
        public readonly RecipientView $recipient,
        public readonly string $reason,
        public readonly ?string $delivery,
        public readonly ?\DateTimeImmutable $sentAt,
        public readonly ?int $outboxId,
    ) {
    }

    /** «gesendet 05.12. 09:14», «wartet», «fehlgeschlagen: …», «ausgeschlossen: abgemeldet». */
    public function label(): string
    {
        return match (true) {
            $this->recipient->state === RecipientView::STATE_EXCLUDED => 'ausgeschlossen: ' . (string) $this->recipient->excludedReason,
            $this->delivery === 'sent'                                 => 'gesendet' . ($this->sentAt !== null ? ' ' . $this->sentAt->format('d.m. H:i') : ''),
            $this->recipient->state === RecipientView::STATE_FAILED    => 'fehlgeschlagen' . ($this->reason !== '' ? ': ' . $this->reason : ''),
            $this->delivery === 'failed'                               => 'fehlgeschlagen',
            $this->delivery === 'cancelled'                            => 'nicht gesendet (abgebrochen)',
            $this->delivery === 'sending'                              => 'wird gesendet',
            default                                                    => 'wartet',
        };
    }

    /** Whether «Erneut senden» applies (a failed recipient, the newsletter not closed — the caller checks that). */
    public function canResend(): bool
    {
        return $this->recipient->state === RecipientView::STATE_FAILED;
    }
}
