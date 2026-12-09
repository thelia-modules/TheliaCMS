<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TheliaCMS\Vitrine;

use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\ServedPage;
use OpenStudio\CmsBundle\Page\StandInPage;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use TheliaCMS\TheliaCMS;

/**
 * Serves a CMS page when an address does not exist, so the 404 of a site is
 * written by the person who writes the site.
 *
 * Runs *above* the core listener that renders the theme's 404, because
 * `ExceptionEvent::setResponse()` stops propagation: whichever listener answers
 * first is the only one that answers at all. Falling back is therefore done by
 * returning early rather than by letting a later listener win.
 *
 * The page is served with the 404 status: a soft 404 answering 200 is worse than
 * no custom page at all.
 */
final readonly class NotFoundPageListener
{
    /** Where the rewriting router leaves the id of the page an address points at. */
    private const string PAGE_ID_PARAMETER = TheliaCMS::PAGE_VIEW.'_id';

    public function __construct(
        private StandInPage $standIn,
        private Languages $languages,
    ) {
    }

    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 132)]
    public function onKernelException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest() || !$event->getThrowable() instanceof NotFoundHttpException) {
            return;
        }

        $request = $event->getRequest();
        $page = $this->standIn->find($request, $this->languages->visitor()->locale);

        if (null === $page) {
            return;
        }

        $requestedView = $this->currentView($request);
        $this->serveAs($request, $page->id);

        $response = $this->standIn->respond($request, $page);

        if (null === $response) {
            $this->restoreView($request, $requestedView);

            return;
        }

        $event->setResponse($response);
    }

    /**
     * Says which page is being served, so that what describes it agrees with
     * it.
     *
     * The breadcrumb, its BreadcrumbList and the title are resolved from the
     * request rather than from what was rendered. An address that used to hold
     * a page still carries its id, so without this the page a visitor is shown
     * is the 404 page while everything around it announces the page they asked
     * for. Request attributes win over the query string, which is where the
     * rewriting router leaves the id.
     *
     * The id is written to the query string as well, because the services that
     * answer "which page is this" read that one explicitly rather than through
     * `Request::get()` — the canonical URL, the hreflang tags and the language
     * switcher all come from there.
     *
     * The marker is what tells them the response is a stand-in: on any other
     * CMS page the address asked for and the page served are the same, and
     * nothing should second-guess SEOne.
     */
    private function serveAs(Request $request, int $pageId): void
    {
        $request->attributes->set('_view', TheliaCMS::PAGE_VIEW);
        $request->attributes->set(self::PAGE_ID_PARAMETER, $pageId);
        $request->attributes->set(ServedPage::STAND_IN, $pageId);
        $request->attributes->set(ServedPage::PAGE, $pageId);
        $request->query->set(self::PAGE_ID_PARAMETER, (string) $pageId);
    }

    /** @return array{view: string|null, id: mixed, queryId: mixed} */
    private function currentView(Request $request): array
    {
        return [
            'view' => $request->attributes->get('_view'),
            'id' => $request->attributes->get(self::PAGE_ID_PARAMETER),
            'queryId' => $request->query->get(self::PAGE_ID_PARAMETER),
        ];
    }

    /**
     * @param array{view: string|null, id: mixed, queryId: mixed} $previous
     */
    private function restoreView(Request $request, array $previous): void
    {
        // The theme is about to render its own page: naming one that was never
        // rendered would only move the lie somewhere else.
        foreach (['_view' => $previous['view'], self::PAGE_ID_PARAMETER => $previous['id']] as $key => $value) {
            null === $value ? $request->attributes->remove($key) : $request->attributes->set($key, $value);
        }

        $request->attributes->remove(ServedPage::STAND_IN);
        $request->attributes->remove(ServedPage::PAGE);
        $request->attributes->remove(ServedPage::HEAD);

        null === $previous['queryId']
            ? $request->query->remove(self::PAGE_ID_PARAMETER)
            : $request->query->set(self::PAGE_ID_PARAMETER, $previous['queryId']);
    }
}
