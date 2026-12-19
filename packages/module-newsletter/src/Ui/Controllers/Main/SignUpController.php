<?php

namespace Z77\Module\Newsletter\Ui\Controllers\Main;

use Z77\Core\Controller\AbstractBaseController;
use Z77\Core\DI;
use Z77\Core\Exception\NotFoundException;
use Z77\Core\Http\Response\HtmlResponse;
use Z77\Core\Http\Response\JsonResponse;
use Z77\Core\Http\Response\RedirectResponse;
use Z77\Module\Newsletter\Marketing\NewsletterSignUp;
use Z77\Module\Newsletter\Marketing\NewsletterSignUpForm;
use Z77\Module\Newsletter\SignUp\SignUpRequests;
use Z77\Module\Newsletter\SignUp\SignUpTexts;
use Z77\Shared\Controller\PublicFormCheckTrait;
use Z77\Shared\Entities\Navigation;
use Z77\Shared\Forms\PublicFormHandler;

/**
 * The default sign-up form (ADR-064 decision 21; build plan `newsletter-sign-up-bauplan.md` stage 6): an
 * ordinary action in the website's layout (`Ui/Config/Main/signUpControllerConfig.inc.php`). Nothing is
 * reserved and nothing is seeded — a project shows it with a navigation entry `newsletter` / `main` / `sign-up` /
 * `subscribe` and an alias of its choice (Webseiten › Navigation). GUEST (newsletterConfig).
 *
 * Every valid submit is answered the same way: the redirect to the thank-you page, whatever the address, the
 * bot traps or the limits said (decision 9). What became of it stands on the request only. A request that
 * could not be STORED (the database fails) is the one exception: the form again with its ordinary error.
 *
 * Every action answers 404 without the website. `html()` would do so too (LAYOUT-MODULE-001), but only after a
 * submit was stored — and the blur check never reaches it.
 */
final class SignUpController extends AbstractBaseController
{
    use PublicFormCheckTrait;

    /** The module whose layout, form partial and script the pages borrow — a suggestion, no requirement (plan S12). */
    private const WEBSITE           = 'frontend';
    private const WEBSITE_NAMESPACE = 'Z77\\Module\\Frontend';

    /** The thank-you page's own address, unless the project gave it an entry (plan S10). */
    private const THANKS_PATH = '/newsletter/main/sign-up/thanks';

    /** The action name of the website's privacy page (board answer 6). */
    private const PRIVACY_ACTION = 'privacy';

    /** The form: GET shows it, POST takes the submit. */
    protected function subscribeAction(): HtmlResponse|RedirectResponse
    {
        $this->requireWebsite();
        $this->layoutManager->addJs('public-form', self::WEBSITE_NAMESPACE, 'footer', true);

        // Silent: the visitor is told nothing of the limit either (decision 13).
        $form = PublicFormHandler::create(new NewsletterSignUpForm())->withRateLimit(3, silent: true);
        $sent = $form->process(static function ($valid): bool {
            try {
                SignUpRequests::create()->request(
                    NewsletterSignUp::KEY,
                    (string) $valid->get(NewsletterSignUpForm::EMAIL),
                    DI::getRequest()->getLanguage(),
                    []
                );
            } catch (\Throwable $e) {
                // Never a 500 on a public form (PublicFormHandler): the form again, with its ordinary error.
                error_log('SignUpController: a sign-up could not be stored — ' . $e::class . ': ' . $e->getMessage());

                return false;
            }

            return true;
        });
        if ($sent) {
            return $this->redirect($this->thanksUrl(), 303);
        }

        $texts = $this->texts();

        return $this->html([
            'pageTitle'  => $texts->text('formHeading'),
            'heading'    => $texts->text('formHeading'),
            'lead'       => $texts->text('formLead'),
            'privacyUrl' => $this->privacyUrl(),
        ] + $form->viewContext());
    }

    /** The PRG target: one text for every submit. Reachable directly — it states nothing about anyone. */
    protected function thanksAction(): HtmlResponse
    {
        $this->requireWebsite();
        $texts = $this->texts();

        return $this->html([
            'pageTitle' => $texts->text('thanksHeading'),
            'heading'   => $texts->text('thanksHeading'),
            'text'      => $texts->text('thanksText'),
        ]);
    }

    /** The blur check: the submit's validator on the one field. It never looks the address up. */
    protected function checkAction(): JsonResponse
    {
        $this->requireWebsite();

        return $this->blurCheck(new NewsletterSignUpForm());
    }

    /** @throws NotFoundException the website is not installed — there is no public form then */
    private function requireWebsite(): void
    {
        // getModuleKeys(), not hasModule(): that one throws for a missing configured default module.
        if (!in_array(self::WEBSITE, DI::getModuleManager()->getModuleKeys(), true)) {
            throw new NotFoundException('The sign-up form needs the website (module-frontend).');
        }
    }

    /** The public URL of the project's entry for the thank-you page, else the page's convention path. */
    private function thanksUrl(): string
    {
        $navigation = DI::getNavigationService();
        $entry      = $navigation->findByPath(self::THANKS_PATH);

        return localizedUrl($entry !== null && $entry->isActive() ? $navigation->urlFor($entry) : self::THANKS_PATH);
    }

    /** The website's privacy page: its first active navigation entry with the action `privacy`; '' = the website has none. */
    private function privacyUrl(): string
    {
        $navigation = DI::getNavigationService();
        foreach (array_keys(DI::getModuleManager()->getNavSlots(self::WEBSITE)) as $slot) {
            foreach ($navigation->getBySlot($slot) as $root) {
                $entry = $this->privacyEntry($root);
                if ($entry !== null) {
                    return localizedUrl($navigation->urlFor($entry));
                }
            }
        }

        return '';
    }

    /** $root itself or its first active descendant that IS the page — a reference to it is skipped. */
    private function privacyEntry(Navigation $root): ?Navigation
    {
        $isPage = static fn(Navigation $entry): bool => $entry->getRef() === null && $entry->getAction() === self::PRIVACY_ACTION;
        if ($isPage($root)) {
            return $root;
        }
        foreach (DI::getNavigationService()->iterateTree($root) as $node) {
            if ($isPage($node['entry'])) {
                return $node['entry'];
            }
        }

        return null;
    }

    private function texts(): SignUpTexts
    {
        return SignUpTexts::fromModules(DI::getModuleManager());
    }
}
