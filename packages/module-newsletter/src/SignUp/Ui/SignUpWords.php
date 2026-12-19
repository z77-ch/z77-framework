<?php

namespace Z77\Module\Newsletter\SignUp\Ui;

use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\SignUpRequests;
use Z77\Module\Newsletter\SignUp\SignUpStatus;

/**
 * What the operator reads about a sign-up request (Newsletter › Anmeldungen) — PRESENTATION ONLY, plain
 * text, not escaped. The owner's rule (2026-12-18): the list is looked at every few weeks, so a word must say by
 * itself whether there is something to do, and what.
 */
final class SignUpWords
{
    public const STATUS = [
        SignUpStatus::WAITING     => 'wartet',
        SignUpStatus::UNCONFIRMED => 'nicht bestätigt',
        SignUpStatus::ERROR       => 'Fehler',
        SignUpStatus::DONE        => 'erledigt',
    ];

    /** Why no confirmation mail went out — {@see SignUpRequest::getMailNote()}. */
    public const MAIL_NOTES = [
        SignUpRequest::MAIL_NOTE_UNDELIVERABLE => 'unzustellbar',
        SignUpRequest::MAIL_NOTE_CAP           => 'Obergrenze',
        SignUpRequest::MAIL_NOTE_DOOR          => 'Testbetrieb',
        SignUpRequest::MAIL_NOTE_OUTBOX        => 'Postausgang',
    ];

    private const AT = 'd.m.Y H:i';

    /** The badge class of a status; a refused request is «erledigt» with the sign of something called off. */
    public static function badge(string $status, SignUpRequest $request): string
    {
        return match ($status) {
            SignUpStatus::ERROR => 'badge--danger',
            SignUpStatus::DONE  => self::refused($request) ? 'badge--cancelled' : 'badge--success',
            default             => '',
        };
    }

    /** «gesendet», «2× gesendet», «keine · unzustellbar»; '' when nothing is known. */
    public static function mail(SignUpRequest $request, int $mails): string
    {
        return match (true) {
            $mails > 1                    => "{$mails}× gesendet",
            $mails === 1                  => 'gesendet',
            $request->getMailNote() !== '' => 'keine · ' . (self::MAIL_NOTES[$request->getMailNote()] ?? $request->getMailNote()),
            default                       => '',
        };
    }

    /** Who confirmed: «Person», or the operator with the origin he typed; '' while nobody did. */
    public static function by(SignUpRequest $request): string
    {
        return match ($request->getConfirmedBy()) {
            SignUpRequest::CONFIRMED_BY_PERSON   => 'Person',
            SignUpRequest::CONFIRMED_BY_OPERATOR => $request->getActor() . ' · ' . $request->getReleaseOrigin(),
            default                              => '',
        };
    }

    /** The column «Ergebnis»: what was created, why it was refused, or what to do now. */
    public static function result(SignUpRequest $request, string $status): string
    {
        return match (true) {
            $status === SignUpStatus::DONE                               => self::refused($request) ? 'Abgelehnt: ' . $request->getResultText() : $request->getResultText(),
            $status === SignUpStatus::ERROR                              => 'Nicht angelegt. Nochmals versuchen.',
            $request->getState() === SignUpRequest::STATE_CONFIRMED      => 'Wird gerade angelegt.',
            default                                                      => '',
        };
    }

    /** The red line of the window: who confirmed, that it did not work, why, and how often it was tried. */
    public static function error(SignUpRequest $request, string $title): string
    {
        $reason = $request->getState() === SignUpRequest::STATE_FAILED && $request->getError() !== '' ? $request->getError() : 'Der Vorgang wurde unterbrochen.';

        return ($request->getConfirmedBy() === SignUpRequest::CONFIRMED_BY_OPERATOR
            ? "Die Anmeldung für «{$title}» ist freigegeben, konnte aber nicht angelegt werden."
            : "Die Person hat bestätigt, die Anmeldung für «{$title}» konnte aber nicht angelegt werden.")
            . ' Grund: ' . rtrim($reason, '. ') . " (Versuch {$request->getAttempts()}).";
    }

    /**
     * What the visitor typed, label => value: the form's fields under the names the project's form gave them,
     * or the address where the form had nothing else (the newsletter; board 3a / 3b).
     *
     * @return array<string, string>
     */
    public static function input(SignUpRequest $request): array
    {
        $out = [];
        foreach ($request->getPayload() as $name => $value) {
            $text = self::value($value);
            if ($text !== '' && $name !== 'email') {
                $out[mb_ucfirst(str_replace(['_', '-'], ' ', (string) $name))] = $text;
            }
        }

        return $out !== [] ? $out : ['E-Mail' => $request->getEmail()];
    }

    /**
     * «Verlauf» — from the times that are stored, oldest first; there is no log of its own (board 3).
     *
     * @param list<array{at: \DateTimeImmutable, by: string}> $mails each confirmation mail and who queued it ('' = the outbox no longer knows)
     * @return list<array{at: string, what: string, by: string}>
     */
    public static function history(SignUpRequest $request, array $mails, string $status): array
    {
        $lines = [self::line($request->getCreatedAt(), 'Eingang über das Formular', 'Besucher')];
        foreach ($mails as $i => $mail) {
            $lines[] = match (true) {
                $mail['by'] === SignUpRequests::ACTOR && $mail['at'] > $request->getCreatedAt() => self::line($mail['at'], $i === 0 ? 'Nochmals angemeldet, Mail gesendet' : 'Nochmals angemeldet, Mail erneut gesendet', 'Besucher'),
                $mail['by'] === SignUpRequests::ACTOR, $mail['by'] === '' && $i === 0          => self::line($mail['at'], 'Mail in den Postausgang', 'System'),
                default                                                                          => self::line($mail['at'], 'Mail erneut gesendet', $mail['by'] !== '' ? $mail['by'] : '—'),
            };
        }
        if ($mails === [] && $request->getMailNote() !== '') {
            $lines[] = self::line($request->getCreatedAt(), 'Keine Mail · ' . (self::MAIL_NOTES[$request->getMailNote()] ?? $request->getMailNote()), 'System');
        }
        if ($request->getConfirmedAt() !== null) {
            $lines[] = $request->getConfirmedBy() === SignUpRequest::CONFIRMED_BY_OPERATOR
                ? self::line($request->getConfirmedAt(), 'Freigegeben · ' . $request->getReleaseOrigin(), $request->getActor())
                : self::line($request->getConfirmedAt(), 'Bestätigt (Klick im Mail)', 'Person');
        }
        if ($status === SignUpStatus::DONE) {
            $lines[] = self::line($request->getUpdatedAt(), self::refused($request) ? 'Abgelehnt' : 'Angemeldet', 'System');
        } elseif ($status === SignUpStatus::ERROR) {
            $lines[] = self::line($request->getUpdatedAt(), 'Fehler: nicht angelegt', 'System');
        }

        return $lines;
    }

    public static function refused(SignUpRequest $request): bool
    {
        return $request->getResult() === SignUpRequest::RESULT_REFUSED;
    }

    /** @return array{at: string, what: string, by: string} */
    private static function line(\DateTimeImmutable $at, string $what, string $by): array
    {
        return ['at' => $at->format(self::AT), 'what' => $what, 'by' => $by];
    }

    private static function value(mixed $value): string
    {
        if (is_array($value)) {
            return implode(', ', array_filter(array_map(self::value(...), $value), static fn(string $v): bool => $v !== ''));
        }

        return match (true) {
            is_bool($value) => $value ? 'ja' : 'nein',
            default         => trim((string) $value),
        };
    }
}
