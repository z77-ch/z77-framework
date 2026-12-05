<?php

namespace Z77\Module\Newsletter\Ui\Controllers\Main;

use Z77\Core\Controller\AbstractBaseController;
use Z77\Core\DI;
use Z77\Core\Http\Response\HtmlResponse;
use Z77\Core\Http\Response\ResponseInterface;
use Z77\Module\Newsletter\Mail\NewsletterRenderer;
use Z77\Module\Newsletter\Unsubscribe\Unsubscriptions;
use Z77\Shared\Attributes\CapabilityPost;
use Z77\Shared\Attributes\Stateless;

/**
 * The unsubscribe link (ADR-062 decision 10, stage 4) — a capability page of TWO actions, the
 * reference shape of every recipient link (security.md, exception «capability POST»):
 *
 *   GET  /abmelden/<token>               {@see pageAction()} — `#[Stateless]` (guest, no session,
 *                                        no cookie): shows the state and the button, changes
 *                                        nothing. A link scanner that follows it starts nothing.
 *   POST /abmelden/bestaetigen/<token>   {@see confirmAction()} — `#[CapabilityPost]` (guest, no
 *                                        session, the kernel drops every cookie): the button AND the
 *                                        RFC 8058 one-click body of a mail client (`List-Unsubscribe`
 *                                        carries this URL): resolves the token again and unsubscribes.
 *
 * Both are reserved routes of this module (newsletterConfig `reservedRoutes`, the token is the
 * one content slug), GUEST by the module's `controllers` entry. The paths are the ones the mail
 * carries: {@see NewsletterRenderer::UNSUBSCRIBE_PAGE} / {@see NewsletterRenderer::UNSUBSCRIBE_POST}.
 *
 * Answers (ADR-062 addendum 7 — no session, no flash):
 *
 *   GET  page        200 the button · «bereits abgemeldet» · a test link's notice; 404 «Link ungültig»
 *                    (a POST here: 405 by `StatelessGuard` — the mark WITHOUT `#[HttpMethod]`)
 *   POST confirm     only with the RFC 8058 body field `List-Unsubscribe=One-Click` (the page's form
 *                    sends it as a hidden field): 303 → the page (`?erledigt=1`, display only — the
 *                    page reads the state from the database); 409 a test link (re-rendered, nothing
 *                    changed); 404 unknown. Without the field: 400 and the page again (the button),
 *                    nothing written — a POST that is neither the form nor a one-click is no consent.
 *   GET  confirm     303 → the page (a GET never unsubscribes)
 *   kernel           405 (`Allow: GET, HEAD, POST`), 404 (no / a second / a short token segment), 415
 *                    (a body that is no form) — `CapabilityPostGuard`, JSON, before the action
 *
 * No `#[Csrf]` on the POST: its only authority is the unguessable token in its own path. It reads
 * no cookie and no session (the branch has neither), grants no role. Every answer of both actions
 * carries `Referrer-Policy: no-referrer` as a HEADER (the skeleton's meta tag alone is lost with a
 * project's own skeleton): the token sits in the URL.
 */
class UnsubscribeController extends AbstractBaseController
{
    /** The display-only flag of the page after a successful POST — it authorises nothing. */
    public const DONE_FLAG = 'erledigt';

    /** RFC 8058: the body field (and value) of a one-click POST — the page's form sends it too. */
    public const ONE_CLICK_FIELD = 'List-Unsubscribe';
    public const ONE_CLICK_VALUE = 'One-Click';

    #[Stateless]
    protected function pageAction(): HtmlResponse
    {
        self::noReferrer();

        return $this->current($this->token(), 200);
    }

    /**
     * No `#[HttpMethod]` (the mark defines GET, HEAD, POST): a GET is answered here with 303 to the
     * page, not with a 404.
     */
    #[CapabilityPost]
    protected function confirmAction(): ResponseInterface
    {
        self::noReferrer();
        $token   = $this->token();
        $request = DI::getRequest();
        if (!$request->isPost()) {
            return $this->redirect(self::pageUrl($token), 303);
        }
        if ($request->getPostParameter(self::ONE_CLICK_FIELD) !== self::ONE_CLICK_VALUE) {
            return $this->current($token, 400);   // no consent in the body — nothing written
        }

        $result = $token === '' ? Unsubscriptions::INVALID : Unsubscriptions::create()->unsubscribe($token);

        return match ($result) {
            Unsubscriptions::INVALID => $this->page(404, Unsubscriptions::INVALID, $token, '', false),
            Unsubscriptions::TEST    => $this->page(409, Unsubscriptions::TEST, $token, '', false),
            default                  => $this->redirect(self::pageUrl($token) . '?' . self::DONE_FLAG . '=1', 303),
        };
    }

    /**
     * The page as the database has it now (read only) — $okStatus when the token resolves, 404 when
     * it does not.
     */
    private function current(string $token, int $okStatus): HtmlResponse
    {
        $unsubs = Unsubscriptions::create();
        $access = $token === '' ? null : $unsubs->resolve($token);

        $state = match (true) {
            $access === null                                    => Unsubscriptions::INVALID,
            $access->isTest                                     => Unsubscriptions::TEST,
            $unsubs->isUnsubscribed($access->recipient->email)  => Unsubscriptions::ALREADY,
            default                                             => 'confirm',
        };
        $justDone = $state === Unsubscriptions::ALREADY && DI::getRequest()->getGetParameter(self::DONE_FLAG) === '1';

        return $this->page($state === Unsubscriptions::INVALID ? 404 : $okStatus, $state, $token, $access?->recipient->email ?? '', $justDone);
    }

    /**
     * The token never leaves in a Referer header — as a response header on every answer of both
     * actions (a redirect too); SecurityHeaders keeps a header the action set.
     */
    private static function noReferrer(): void
    {
        header('Referrer-Policy: no-referrer');
    }

    /** The page of both actions (`Main/UnsubscribeController/_page`), in the module's public skeleton. */
    private function page(int $status, string $state, string $token, string $email, bool $justDone): HtmlResponse
    {
        // Never indexed. The Referrer-Policy header is set by the action (noReferrer()); the
        // skeleton's <meta name="referrer"> stays as a second line.
        header('X-Robots-Tag: noindex, nofollow');
        http_response_code($status);

        return $this->html([
            'pageTitle' => match ($state) {
                Unsubscriptions::INVALID => 'Link ungültig',
                Unsubscriptions::TEST    => 'Testlink',
                Unsubscriptions::ALREADY => 'Abgemeldet',
                default                  => 'Newsletter abbestellen',
            },
            'state'     => $state,
            'email'     => $email,
            'justDone'  => $justDone,
            'postUrl'   => self::postUrl($token),
        ]);
    }

    /** Exactly one segment: `/abmelden/<token>/anything` is no link. '' = none. */
    private function token(): string
    {
        $slugs = DI::getRequest()->getSlugs();

        return count($slugs) === 1 ? (string) $slugs[0] : '';
    }

    private static function pageUrl(string $token): string
    {
        return str_replace('{token}', rawurlencode($token), NewsletterRenderer::UNSUBSCRIBE_PAGE);
    }

    private static function postUrl(string $token): string
    {
        return str_replace('{token}', rawurlencode($token), NewsletterRenderer::UNSUBSCRIBE_POST);
    }
}
