<?php

namespace Z77\Module\Newsletter\Ui\Controllers\Main;

use Z77\Core\Controller\AbstractBaseController;
use Z77\Core\DI;
use Z77\Core\Http\Response\HtmlResponse;
use Z77\Core\Http\Response\ResponseInterface;
use Z77\Module\Newsletter\Mail\NewsletterRenderer;
use Z77\Module\Newsletter\Marketing\AdvertisingAnswers;
use Z77\Module\Newsletter\Marketing\AdvertisingTexts;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Shared\Attributes\CapabilityPost;
use Z77\Shared\Attributes\Stateless;

/**
 * The page where a person switches advertising on or off (ADR-063 decision 17) — the pair of
 * {@see UnsubscribeController}, reached from a button or an image of a newsletter:
 *
 *   GET  /mail-einstellungen/<token>               {@see pageAction()} — `#[Stateless]` (guest, no
 *        session, no cookie): the masked address, the answer and two buttons; changes nothing, so a link
 *        scanner that follows it starts nothing.
 *   POST /mail-einstellungen/bestaetigen/<token>   {@see confirmAction()} — `#[CapabilityPost]` (guest, no
 *        session, the kernel drops every cookie): resolves the token again and writes the answer of the
 *        pressed button.
 *
 * Both are reserved routes of this module (newsletterConfig `reservedRoutes`), the paths the mail
 * carries: {@see NewsletterRenderer::ADVERTISING_PAGE} / {@see NewsletterRenderer::ADVERTISING_POST}. They
 * are never in a `List-Unsubscribe` header: a mail client posts there unasked.
 *
 * Answers (no session, no flash):
 *
 *   GET  page       200 the answer and the buttons · a link that takes no yes any more (the no stays) · a
 *                   blocked address · a test link's notice; 404 «Link ungültig» — one page for every link
 *                   that is not valid, whatever is wrong with it
 *   POST confirm    only with the body field `answer` = `yes` | `no`: 303 → the page (`?erledigt=1`,
 *                   display only — the page reads the answer from the database). 409 the page again, nothing
 *                   changed: a yes on an expired link or a blocked address, a test link. 404 unknown.
 *                   Another body, also the RFC 8058 one: 400 and the page again, nothing written.
 *                   A no on an expired link: 200 and its result at once — the page of such a link tells
 *                   no answer, so there is nothing to redirect to
 *   GET  confirm    303 → the page (a GET never answers)
 *   kernel          405, 404 (no / a second / a short token segment), 415 — `CapabilityPostGuard`
 *
 * Every text of the page is {@see AdvertisingTexts}; a project replaces single ones there.
 *
 * The token sits in the URL: every answer carries `Referrer-Policy: no-referrer` as a header. The page
 * gets the address masked only, so a project's template cannot show more.
 */
class AdvertisingController extends AbstractBaseController
{
    /** The display-only flag of the page after a successful POST — it authorises nothing. */
    public const DONE_FLAG = 'erledigt';

    /** The body field of the two buttons. */
    public const ANSWER_FIELD = 'answer';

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
        $token   = $this->token();
        $request = DI::getRequest();
        if (!$request->isPost()) {
            return $this->redirect(self::pageUrl($token), 303);
        }
        $answer = $request->getPostParameter(self::ANSWER_FIELD);
        if ($answer !== MarketingRecords::YES && $answer !== MarketingRecords::NO) {
            return $this->current($token, 400);   // no answer in the body — nothing written
        }

        $answers = AdvertisingAnswers::create();
        $result  = $token === '' ? AdvertisingAnswers::INVALID : $answers->answer($token, $answer);
        if ($result !== MarketingRecords::DONE && $result !== MarketingRecords::ALREADY) {
            return $this->current($token, 409);   // 404 when the link is not valid
        }
        $access = $answers->resolve($token);
        if ($answer === MarketingRecords::NO && $access !== null && !$answers->mayConsent($access)) {
            return $this->page(200, MarketingRecords::NO, MarketingRecords::NO, $token, '', true);
        }

        return $this->redirect(self::pageUrl($token) . '?' . self::DONE_FLAG . '=1', 303);
    }

    /** The page as the database has it now (read only) — $okStatus when the token resolves, else 404. */
    private function current(string $token, int $okStatus): HtmlResponse
    {
        $answers = AdvertisingAnswers::create();
        $access  = $token === '' ? null : $answers->resolve($token);
        if ($access === null) {
            return $this->page(404, AdvertisingAnswers::INVALID, '', $token, '', false);
        }
        if ($access->isTest) {
            return $this->page($okStatus, AdvertisingAnswers::TEST, '', $token, '', false);
        }
        if (!$answers->mayConsent($access)) {
            return $this->page($okStatus, AdvertisingAnswers::EXPIRED, '', $token, '', false);
        }
        $email  = $access->recipient->email;
        $answer = $answers->current($email);
        $done   = $answer !== MarketingRecords::NEVER_ASKED && DI::getRequest()->getGetParameter(self::DONE_FLAG) === '1';

        return $this->page($okStatus, $answers->isBlocked($email) ? MarketingRecords::BLOCKED : $answer, $answer, $token, AdvertisingAnswers::masked($email), $done);
    }

    private static function noReferrer(): void
    {
        header('Referrer-Policy: no-referrer');
    }

    /**
     * The page of both actions (`Main/AdvertisingController/_page`), in the module's public skeleton.
     *
     * @param string $answer the answer the page may tell, '' = none
     */
    private function page(int $status, string $state, string $answer, string $token, string $maskedEmail, bool $justDone): HtmlResponse
    {
        $texts = AdvertisingTexts::fromModules(DI::getModuleManager())->all();
        header('X-Robots-Tag: noindex, nofollow');
        http_response_code($status);

        return $this->html([
            'pageTitle' => match ($state) {
                AdvertisingAnswers::INVALID => $texts['invalidHeading'],
                AdvertisingAnswers::TEST    => $texts['testHeading'],
                AdvertisingAnswers::EXPIRED => $texts['expiredHeading'],
                default                     => $texts['title'],
            },
            'state'       => $state,
            'answer'      => $answer,
            'maskedEmail' => $maskedEmail,
            'justDone'    => $justDone,
            'postUrl'     => self::postUrl($token),
            'texts'       => $texts,
        ]);
    }

    /** Exactly one segment: `/mail-einstellungen/<token>/anything` is no link. '' = none. */
    private function token(): string
    {
        $slugs = DI::getRequest()->getSlugs();

        return count($slugs) === 1 ? (string) $slugs[0] : '';
    }

    private static function pageUrl(string $token): string
    {
        return str_replace('{token}', rawurlencode($token), NewsletterRenderer::ADVERTISING_PAGE);
    }

    private static function postUrl(string $token): string
    {
        return str_replace('{token}', rawurlencode($token), NewsletterRenderer::ADVERTISING_POST);
    }
}
