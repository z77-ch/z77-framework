<?php

namespace Z77\Module\Newsletter\Ui\Controllers\Main;

use Z77\Core\Controller\AbstractBaseController;
use Z77\Core\DI;
use Z77\Core\Http\Response\HtmlResponse;
use Z77\Core\Http\Response\ResponseInterface;
use Z77\Module\Newsletter\Marketing\AdvertisingAnswers;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\SignUpHandOver;
use Z77\Module\Newsletter\SignUp\SignUpRequests;
use Z77\Module\Newsletter\SignUp\SignUpTexts;
use Z77\Shared\Attributes\CapabilityPost;
use Z77\Shared\Attributes\Stateless;

/**
 * The page where a person confirms a public sign-up (ADR-064 decision 7, build plan stage 4) — the pair of
 * {@see AdvertisingController}, reached from the confirmation mail, for every hand-over:
 *
 *   GET  /bestaetigung/<token>               {@see pageAction()} — `#[Stateless]` (guest, no session, no
 *        cookie): what is being confirmed, the masked address, ONE button; changes nothing, so a mail
 *        scanner that follows the link confirms nothing.
 *   POST /bestaetigung/bestaetigen/<token>   {@see confirmAction()} — `#[CapabilityPost]` (guest, no
 *        session, the kernel drops every cookie): {@see SignUpRequests::confirm()} resolves the token again,
 *        records the click and runs the hand-over.
 *
 * Both are reserved routes of this module (newsletterConfig `reservedRoutes`), the paths
 * {@see SignUpRequests::PAGE} / {@see SignUpRequests::POST}.
 *
 * Answers (no session, no flash):
 *
 *   GET  page       200 the page of the request's state ({@see stateOf()}); 404 «Link ungültig» — one page for
 *                   every link that is not valid, whatever is wrong with it
 *   POST confirm    303 → the page: with `?erledigt=1` when this POST confirmed (display only — the page reads
 *                   the result from the database), without it when the request was confirmed before. 409 the
 *                   page «Link abgelaufen», nothing written. 404 unknown. Needs no body field: the button is
 *                   the only thing the form can say
 *   GET  confirm    303 → the page (a GET never confirms)
 *   kernel          405, 404 (no / a second / a short token segment), 415 — `CapabilityPostGuard`
 *
 * Every text is {@see SignUpTexts}; a refusal shows the hand-over's own reason. The token sits in the URL:
 * every answer carries `Referrer-Policy: no-referrer`. The page gets the address masked only, so a project's
 * template cannot show more; an expired link tells neither the address nor what was typed.
 */
class ConfirmationController extends AbstractBaseController
{
    /** The display-only flag of the page after a successful POST — it authorises nothing. */
    public const DONE_FLAG = 'erledigt';

    public const INVALID = 'invalid';   // no such link
    public const EXPIRED = 'expired';   // still open, its validity over
    public const PENDING = 'pending';   // waits for the click
    public const DONE    = 'done';      // confirmed and handed over, seen right after the click
    public const EARLIER = 'earlier';   // the same, the link opened again
    public const FAILED  = 'failed';    // the click is stored, the hand-over did not end
    public const BLOCKED = 'blocked';   // refused by the default hand-over: the address is undeliverable
    public const WITHDRAWN = 'withdrawn';   // refused by the default hand-over: a «no» came after the click
    public const REFUSED = 'refused';   // refused with the hand-over's own reason
    public const RELEASED_FAILED  = 'released-failed';    // the operator released it, the hand-over did not end
    public const RELEASED_REFUSED = 'released-refused';   // the operator released it, the hand-over refused

    #[Stateless]
    protected function pageAction(): HtmlResponse
    {
        self::noReferrer();

        return $this->current($this->token(), 200);
    }

    /** No `#[HttpMethod]` (the mark defines GET, HEAD, POST): a GET is answered with 303 to the page. */
    #[CapabilityPost]
    protected function confirmAction(): ResponseInterface
    {
        self::noReferrer();
        $token = $this->token();
        if (!DI::getRequest()->isPost()) {
            return $this->redirect(self::url(SignUpRequests::PAGE, $token), 303);
        }
        try {
            $result = SignUpRequests::create()->confirm($token);
        } catch (\Throwable $e) {
            // The click could not be stored (a failing hand-over does not throw). An exception of this action would
            // be answered as JSON (security.md): back to the page, which shows the request as it is — still open.
            error_log('ConfirmationController: a sign-up confirmation could not be stored — ' . $e::class . ': ' . $e->getMessage());

            return $this->redirect(self::url(SignUpRequests::PAGE, $token), 303);
        }

        return match ($result) {
            SignUpRequests::CONFIRMED => $this->redirect(self::url(SignUpRequests::PAGE, $token) . '?' . self::DONE_FLAG . '=1', 303),
            SignUpRequests::ALREADY   => $this->redirect(self::url(SignUpRequests::PAGE, $token), 303),
            default                   => $this->current($token, 409),   // expired; 404 when the link is not valid
        };
    }

    /** The page as the database has it now (read only) — $okStatus when the token resolves, else 404. */
    private function current(string $token, int $okStatus): HtmlResponse
    {
        $service  = SignUpRequests::create();
        $request  = $service->resolve($token);
        $texts    = SignUpTexts::fromModules(DI::getModuleManager());
        $handOver = $request === null ? null : $service->handOverOf($request);
        $title    = $handOver?->title() ?? $request?->getHandOverKey() ?? '';
        $state    = self::stateOf($request, [
            $texts->text('blockedText', [SignUpTexts::TITLE => $title])   => self::BLOCKED,
            $texts->text('withdrawnText', [SignUpTexts::TITLE => $title]) => self::WITHDRAWN,
        ]);

        $said = [];   // the page's texts with their values; {adresse} stays for the template, which marks it up
        foreach (array_keys(SignUpTexts::DEFAULTS) as $key) {
            if (str_starts_with($key, 'page')) {
                $said[$key] = $texts->text($key, [
                    SignUpTexts::TITLE    => $title,
                    SignUpTexts::DATE     => $request?->getConfirmedAt()?->format('d.m.Y') ?? '',
                    SignUpTexts::DURATION => $request === null ? '' : self::duration($request, $handOver?->linkHours()),
                ]);
            }
        }
        $heading = $said[match ($state) {
            self::INVALID                => 'pageInvalidHeading',
            self::EXPIRED                => 'pageExpiredHeading',
            self::PENDING                => 'pageHeading',
            self::DONE, self::EARLIER    => 'pageDoneHeading',
            self::FAILED                 => 'pageFailedHeading',
            self::BLOCKED, self::WITHDRAWN, self::REFUSED, self::RELEASED_REFUSED => 'pageRefusedHeading',
            self::RELEASED_FAILED        => 'pageReleasedFailedHeading',
        }];
        header('X-Robots-Tag: noindex, nofollow');
        http_response_code($state === self::INVALID ? 404 : $okStatus);

        return $this->html([
            'pageTitle'   => $heading,
            'state'       => $state,
            'heading'     => $heading,
            'maskedEmail' => $request === null || $state === self::EXPIRED ? '' : AdvertisingAnswers::masked($request->getEmail()),
            'summary'     => $state === self::PENDING && $handOver !== null ? self::summary($handOver, $request) : [],
            'reason'      => $state === self::REFUSED ? $request->getResultText() : '',
            'postUrl'     => $state === self::PENDING ? self::url(SignUpRequests::POST, $token) : '',
            'texts'       => $said,
        ]);
    }

    /**
     * What the page says about the request. `confirmed` without a result (the hand-over still runs, or its process
     * died) reads as a failed one: the confirmation is stored, the rest is not the person's to repeat.
     *
     * After the OPERATOR's release that did not lead to a sign-up the page has words of its own (stage 5): the
     * person confirmed nothing, and the stored reason («Hat am … nein gesagt …») is a sentence for the operator.
     *
     * @param array<string, string> $ownWords stored reason => state: the refusals of the default hand-over the page
     *                                        has a sentence of its own for, with the masked address
     */
    private static function stateOf(?SignUpRequest $request, array $ownWords): string
    {
        $released = $request?->getConfirmedBy() === SignUpRequest::CONFIRMED_BY_OPERATOR;

        return match (true) {
            $request === null                                         => self::INVALID,
            $request->getState() === SignUpRequest::STATE_PENDING     => $request->getExpiresAt() > new \DateTimeImmutable() ? self::PENDING : self::EXPIRED,
            $request->getState() !== SignUpRequest::STATE_HANDED_OVER => $released ? self::RELEASED_FAILED : self::FAILED,
            $released && $request->getResult() === SignUpRequest::RESULT_REFUSED => self::RELEASED_REFUSED,
            $request->getResult() === SignUpRequest::RESULT_REFUSED   => $ownWords[$request->getResultText()] ?? self::REFUSED,
            default                                                   => DI::getRequest()->getGetParameter(self::DONE_FLAG) === '1' ? self::DONE : self::EARLIER,
        };
    }

    /**
     * The hand-over's lines about the payload. One that throws (the payload may be days old) costs the lines, not
     * the page: the click must stay possible, the hand-over checks the payload again.
     *
     * @return list<string> plain text
     */
    private static function summary(SignUpHandOver $handOver, SignUpRequest $request): array
    {
        try {
            return array_values(array_filter($handOver->summary($request->getPayload()), static fn(mixed $line): bool => is_string($line) && trim($line) !== ''));
        } catch (\Throwable $e) {
            error_log("ConfirmationController: summary() of the hand-over '{$request->getHandOverKey()}' failed for sign-up request {$request->getId()} — " . $e::class . ': ' . $e->getMessage());

            return [];
        }
    }

    /**
     * The validity the link HAD, from the request itself (a hand-over may have changed its hours since): «7 Tage»,
     * «1 Stunde». A link renewed by the same sign-up sent again ended the hand-over's hours after that mail — the
     * time since the first submit («199 Stunden») would fit no mail the person has.
     */
    private static function duration(SignUpRequest $request, ?int $linkHours): string
    {
        $hours = max(1, (int) round(($request->getExpiresAt()->getTimestamp() - $request->getCreatedAt()->getTimestamp()) / 3600));
        $hours = $linkHours === null ? $hours : min($hours, $linkHours);
        if ($hours % 24 !== 0) {
            return $hours === 1 ? '1 Stunde' : "{$hours} Stunden";
        }
        $days = intdiv($hours, 24);

        return $days === 1 ? '1 Tag' : "{$days} Tage";
    }

    private static function noReferrer(): void
    {
        header('Referrer-Policy: no-referrer');
    }

    /** Exactly one segment: `/bestaetigung/<token>/anything` is no link. '' = none. */
    private function token(): string
    {
        $slugs = DI::getRequest()->getSlugs();

        return count($slugs) === 1 ? (string) $slugs[0] : '';
    }

    private static function url(string $path, string $token): string
    {
        return str_replace('{token}', rawurlencode($token), $path);
    }
}
