<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Module\Newsletter\SignUp\AbstractSignUpHandOver;
use Z77\Module\Newsletter\SignUp\HandOverResult;
use Z77\Module\Newsletter\SignUp\SignUpRequest;
use Z77\Module\Newsletter\SignUp\SignUpTexts;

/**
 * The default hand-over of the public sign-up (ADR-064 decisions 10 and 12, build plan stage 2), registered
 * as `newsletter`: a confirmed request becomes the yes of the address's marketing record.
 *
 *   - The PERSON clicked → {@see MarketingRecords::consentByPerson()} with origin `signup:<request id>` and
 *     the time of the click: no record → a new `active` one in the request's language; `never_asked` →
 *     `active`, name, first name, language and Briefanrede stay (owner Q11 a); `unsubscribed` (or a «no» on
 *     the suppression list alone) → `active`, the «no» lifted; `active` → nothing changes, the same answer as
 *     a new yes; `undeliverable` → refused with `blockedText`, nothing written. A «no» given AFTER the click
 *     ({@see MarketingRecords::refusedSince()} — the hand-over failed and is repeated days later) is the newer
 *     answer: refused with `withdrawnText`, nothing written.
 *   - The OPERATOR released (owner Q6 b: this hand-over allows it) → behind ONE {@see MarketingRecords::exclusively()}:
 *     {@see MarketingRecords::operatorRefusal()} — undeliverable or a «no» → refused with its sentence, the
 *     suppression list untouched; an `active` record → done, nothing written; else
 *     {@see MarketingRecords::recordConsent()} with the release's origin and time, the request's language
 *     only for an address without a record.
 *
 * Safe to call again for the same request (decision 17): a second call finds the yes and writes nothing.
 * The default form asks the address only (owner Q8), so the payload is empty and there are no summary lines.
 */
final class NewsletterSignUp extends AbstractSignUpHandOver
{
    /** The registry key (`newsletterConfig` → `signUpHandOvers`). */
    public const KEY = 'newsletter';

    public function title(): string
    {
        return 'Newsletter';
    }

    public function allowsRelease(): bool
    {
        return true;
    }

    public function handOver(SignUpRequest $request, MarketingRecords $records): HandOverResult
    {
        return $request->byPerson() ? $this->byPerson($request, $records) : $this->byOperator($request, $records);
    }

    private function byPerson(SignUpRequest $request, MarketingRecords $records): HandOverResult
    {
        return $records->exclusively(function () use ($request, $records): HandOverResult {
            if (!$this->suppressions()->isUndeliverable($request->email) && $records->refusedSince($request->email, $request->confirmedAt)) {
                return $this->refused('withdrawnText');
            }
            // The language counts for a new record only — consentByPerson() leaves a known one as it is.
            $answer = $records->consentByPerson($request->email, $request->origin, '', $request->language, $request->confirmedAt);
            if ($answer === MarketingRecords::BLOCKED) {
                return $this->refused('blockedText');
            }

            return HandOverResult::done(self::reference($this->recordId($request->email)));   // DONE and ALREADY alike (decision 10)
        });
    }

    private function byOperator(SignUpRequest $request, MarketingRecords $records): HandOverResult
    {
        return $records->exclusively(function () use ($request, $records): HandOverResult {
            $email   = $request->email;
            $refusal = $records->operatorRefusal($email);
            $record  = $this->subscribers()->ofEmail($email);
            if ($refusal !== null) {
                if ($record === null || $records->answer($email) !== MarketingRecords::YES || $this->suppressions()->isUndeliverable($email)) {
                    return HandOverResult::refused($refusal);
                }
                // The yes stands. When it is this release's own (a repeat), the reference is the first one's.
                $own = $record->getConsentSource() === mb_substr(trim($request->origin), 0, NewsletterSubscriber::CONSENT_LENGTH)
                    && $record->getConsentAt()?->format('Y-m-d H:i:s') === $request->confirmedAt->format('Y-m-d H:i:s');

                return HandOverResult::done(self::reference((int) $record->getId()) . ($own ? '' : ' (hatte schon ja gesagt)'));
            }
            $language = $record === null ? $request->language : '';   // a known record keeps its language (owner Q11 a)
            if (!$records->recordConsent($email, '', $language, $request->origin, $request->confirmedAt, $request->actor, new \DateTimeImmutable())) {
                return HandOverResult::refused($records->operatorRefusal($email) ?? 'Hat schon geantwortet.');
            }

            return HandOverResult::done(self::reference($this->recordId($email)));
        });
    }

    private function refused(string $textKey): HandOverResult
    {
        return HandOverResult::refused(SignUpTexts::fromModules(DI::getModuleManager())->text($textKey, [SignUpTexts::TITLE => $this->title()]));
    }

    private static function reference(int $recordId): string
    {
        return "Marketing-Datensatz #{$recordId}";
    }

    private function recordId(string $email): int
    {
        return (int) ($this->subscribers()->ofEmail($email)?->getId() ?? throw new \LogicException("No marketing record of {$email} after its yes was recorded."));
    }

    private function subscribers(): NewsletterSubscriberRepository
    {
        return DI::getUnifiedEntityManager()->getRepository(NewsletterSubscriber::class);
    }

    private function suppressions(): NewsletterSuppressionRepository
    {
        return DI::getUnifiedEntityManager()->getRepository(NewsletterSuppression::class);
    }
}
