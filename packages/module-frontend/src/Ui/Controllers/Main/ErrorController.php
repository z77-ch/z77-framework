<?php
namespace Z77\Module\Frontend\Ui\Controllers\Main;

use Z77\Module\Frontend\Ui\Controllers\AbstractFrontendController,
    Z77\Core\Http\Response\HtmlResponse
;

/**
 * The website's 404 page in the website's layout (routing.md «error pages»). Called by the kernel
 * (Z77\Core\Exception\ErrorPage), which also sets the status 404: the method deliberately does not
 * end in `Action`, so no URL reaches it and it can never answer 200 or enter the page cache.
 *
 * Runs like a #[Stateless] read: no session, nobody signed in, no flash messages — and it must not
 * depend on more than the layout does. Whatever throws here leaves the visitor with the plain page.
 */
class ErrorController extends AbstractFrontendController
{
    protected function notFound(): HtmlResponse
    {
        $response = $this->html();

        // A page that does not exist has no canonical, no hreflang, no link preview: one partial
        // with the title and `noindex` instead of the three that print them.
        foreach (['seo', 'social', 'structured-data'] as $section) {
            $this->layoutManager->removeSection($section, 'head');
        }
        $this->layoutManager->addPartials('notFound', 'partials/head', self::NAMESPACE, 'seo', 'head');

        return $response;
    }
}
