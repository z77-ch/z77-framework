<?php

namespace Z77\Module\Newsletter\SignUp;

use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest as SignUpRequestRow;

/**
 * How a hand-over ended (build plan §4, S4): {@see done()} with a reference for the operator's list, or
 * {@see refused()} with a reason the person reads on the confirmation page (and the operator on the
 * list). A refusal — the blocked address, a release over a «no» — is not a failure (decision 18): the
 * request ends with it. A failure is an exception.
 *
 * Plain text, at most {@see SignUpRequestRow::RESULT_TEXT_LENGTH} characters (the column); never a value
 * of the payload the person did not type himself.
 */
final readonly class HandOverResult
{
    private function __construct(
        public string $result,
        public string $text,
    ) {
        if (trim($text) === '' || mb_strlen($text) > SignUpRequestRow::RESULT_TEXT_LENGTH || !mb_check_encoding($text, 'UTF-8')) {
            throw new \InvalidArgumentException("A hand-over's {$result} needs a text of 1 to " . SignUpRequestRow::RESULT_TEXT_LENGTH . ' characters (UTF-8).');
        }
    }

    /** @param string $reference what the hand-over created or found («Marketing-Datensatz #12», «Abo 2026-0042») */
    public static function done(string $reference): self
    {
        return new self(SignUpRequestRow::RESULT_DONE, trim($reference));
    }

    /** @param string $reason a sentence a person can read */
    public static function refused(string $reason): self
    {
        return new self(SignUpRequestRow::RESULT_REFUSED, trim($reason));
    }

    public function isDone(): bool
    {
        return $this->result === SignUpRequestRow::RESULT_DONE;
    }

    public function isRefused(): bool
    {
        return $this->result === SignUpRequestRow::RESULT_REFUSED;
    }
}
