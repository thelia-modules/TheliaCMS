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

namespace TheliaCMS\Tests\Integration\Seo;

use OpenStudio\CmsBundle\Page\Head\PageHead;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use SEOne\Event\AlternateHreflangEvent;
use SEOne\Event\SEOneUrlEvent;
use SEOne\Event\SEOneUrlEvents;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\LangQuery;
use TheliaCMS\Model\CmsPage;
use TheliaCMS\Page\CmsPageViewListener;
use TheliaCMS\Seo\CmsPageSeoElement;
use TheliaCMS\Tests\Integration\CmsIntegrationTestCase;
use TheliaCMS\TheliaCMS;
use TheliaCMS\Vitrine\NotFoundPageListener;

/**
 * What hands the head of a page over on Thelia: the view listener computes it once and puts it on the
 * request, the 404 page puts a stand-in head, and SEOne reads it (canonical, hreflang, the element) and
 * computes it only when the request has none.
 */
final class PageHeadHandOverTest extends CmsIntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists(SEOneUrlEvent::class)) {
            self::markTestSkipped('SEOne is not installed on this shop.');
        }

        $this->useAnInstalledFrontTheme();
    }

    public function testTheViewListenerPutsTheHeadOnTheRequestAndSendsItsRobotsHeader(): void
    {
        $page = $this->createPage('Nos tarifs');
        $this->localized($page)->setNoindex(1)->setNofollow(1)->setMetaTitle('Tarifs pour Google')->save();

        $request = $this->requestFor($page);
        $this->getService(CmsPageViewListener::class)->onKernelView($this->viewEvent($request));

        $head = $request->attributes->get(TheliaCMS::PAGE_HEAD_ATTRIBUTE);
        self::assertInstanceOf(PageHead::class, $head);
        self::assertSame((int) $page->getId(), $head->pageId);
        self::assertSame('Tarifs pour Google', $head->title);
        self::assertFalse($head->standIn);
        self::assertSame('noindex, nofollow', $head->robotsHeader);
        self::assertSame($head->robotsHeader, $this->responseOf($request)->headers->get('X-Robots-Tag'));
    }

    public function testAPageThatOnlyAsksForNofollowSendsNoRobotsHeader(): void
    {
        $page = $this->createPage('Nos engagements');
        $this->localized($page)->setNofollow(1)->save();

        $request = $this->requestFor($page);
        $this->getService(CmsPageViewListener::class)->onKernelView($this->viewEvent($request));

        self::assertFalse($this->responseOf($request)->headers->has('X-Robots-Tag'), 'No header at all, not an empty one.');
        self::assertSame('index, nofollow', $request->attributes->get(TheliaCMS::PAGE_HEAD_ATTRIBUTE)->metaRobots);
    }

    public function testTheCanonicalListenerHandsWhatTheHeadOfTheRequestSaysAndNothingForADefault(): void
    {
        $typed = $this->createPage('Nos tarifs');
        $this->localized($typed)->setCanonical('https://www.example.com/tarifs')->save();
        $plain = $this->createPage('Nos horaires');

        $withTyped = $this->requestWithHead($typed, standIn: false);
        $withStandIn = $this->requestWithHead($typed, standIn: true);
        $withPlain = $this->requestWithHead($plain, standIn: false);

        self::assertSame('https://www.example.com/tarifs', $this->canonicalFor($withTyped), 'Read from the head, the request names no page.');
        self::assertStringEndsWith('/nos-tarifs', $this->canonicalFor($withStandIn), 'A stand-in names its own address before what was typed.');
        self::assertSame('http://localhost/nothing', $this->canonicalFor($withPlain), 'Nothing typed and not a stand-in: SEOne builds its own, from the path of the request.');
    }

    public function testTheNotFoundListenerPutsAStandInHeadOfThePageItServes(): void
    {
        $notFoundPage = $this->createPage('Page introuvable');
        $previous = TheliaCMS::getConfigValue('404_page_id');
        TheliaCMS::setConfigValue('404_page_id', (string) $notFoundPage->getId());

        try {
            $request = Request::create('/une-adresse-qui-nexiste-pas');
            $event = new ExceptionEvent($this->getService(KernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, new NotFoundHttpException());
            $this->getService(NotFoundPageListener::class)->onKernelException($event);
        } finally {
            TheliaCMS::setConfigValue('404_page_id', $previous);
        }

        $head = $request->attributes->get(TheliaCMS::PAGE_HEAD_ATTRIBUTE);
        self::assertInstanceOf(PageHead::class, $head);
        self::assertTrue($head->standIn);
        self::assertSame((int) $notFoundPage->getId(), $head->pageId);
        self::assertSame('noindex', $event->getResponse()?->headers->get('X-Robots-Tag'), 'The 404 keeps its own header.');
    }

    public function testTheHreflangListenerReadsTheAlternatesOfTheHeadOfTheRequest(): void
    {
        $page = $this->createPage('Nos tarifs');
        $request = $this->requestWithHead($page, standIn: false);
        $other = LangQuery::create()->filterByLocale($this->locale(), \Propel\Runtime\ActiveQuery\Criteria::NOT_EQUAL)->filterByActive(true)->findOne();
        self::assertNotNull($other);

        $own = $this->hreflangEvent($request, $this->locale());
        $elsewhere = $this->hreflangEvent($request, $other->getLocale());

        self::assertStringEndsWith('/nos-tarifs', $own->getUrl());
        self::assertSame('', $elsewhere->getUrl(), 'Not advertised there: an empty address, the language is skipped.');
    }

    public function testTheElementReadsTheHeadOfTheRequestAndComputesOneWhenThereIsNone(): void
    {
        $page = $this->createPage('Nos services');
        $this->localized($page)->setMetaTitle('Services pour Google')->save();
        $element = $this->getService(CmsPageSeoElement::class);

        // The request of the test carries no head: computed.
        self::assertSame('Services pour Google', $element->getSeoPageTitle((int) $page->getId()));
        self::assertSame([['url' => $this->addressOf($page), 'title' => 'Nos services']], $element->getSeoBreadcrumb((int) $page->getId()));

        // A head on the request is the one read: a title that no page holds proves it.
        $request = $this->requestWithHead($page, standIn: false);
        $served = $request->attributes->get(TheliaCMS::PAGE_HEAD_ATTRIBUTE);
        $request->attributes->set(TheliaCMS::PAGE_HEAD_ATTRIBUTE, new PageHead(...[...get_object_vars($served), 'title' => 'Only on the request']));

        self::assertSame('Only on the request', $this->inRequest($request, static fn (): string => $element->getSeoPageTitle((int) $page->getId())));
    }

    private function addressOf(CmsPage $page): string
    {
        $head = $this->getService(PageHeads::class)->of($this->published($page));

        return $head->breadcrumb[0]->url;
    }

    private function localized(CmsPage $page): CmsPage
    {
        return $page->setLocale($this->locale());
    }

    private function published(CmsPage $page): \OpenStudio\CmsBundle\Page\PublishedPage
    {
        $published = $this->getService(PublishedPageRepository::class)->find((int) $page->getId(), $this->locale());
        self::assertNotNull($published);

        return $published;
    }

    private function requestFor(CmsPage $page): Request
    {
        $request = Request::create('/p?'.TheliaCMS::PAGE_VIEW.'_id='.$page->getId());
        $request->attributes->set('_view', TheliaCMS::PAGE_VIEW);

        return $request;
    }

    private function requestWithHead(CmsPage $page, bool $standIn): Request
    {
        $request = Request::create('/nothing');
        $request->attributes->set(TheliaCMS::PAGE_HEAD_ATTRIBUTE, $this->getService(PageHeads::class)->of($this->published($page), $standIn));

        return $request;
    }

    private function viewEvent(Request $request): ViewEvent
    {
        return new ViewEvent($this->getService(KernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, null);
    }

    private function responseOf(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $event = $this->viewEvent($request);
        $this->getService(CmsPageViewListener::class)->onKernelView($event);
        $response = $event->getResponse();
        self::assertNotNull($response);

        return $response;
    }

    private function canonicalFor(Request $request): string
    {
        return $this->inRequest($request, function (): string {
            $event = new SEOneUrlEvent();
            $this->getService(EventDispatcherInterface::class)->dispatch($event, SEOneUrlEvents::GENERATE_CANONICAL);

            return (string) $event->getUrl();
        });
    }

    private function hreflangEvent(Request $request, string $locale): AlternateHreflangEvent
    {
        return $this->inRequest($request, function () use ($request, $locale): AlternateHreflangEvent {
            $lang = LangQuery::create()->filterByLocale($locale)->findOne();
            self::assertNotNull($lang);
            $event = new AlternateHreflangEvent($lang, $request);
            $this->getService(EventDispatcherInterface::class)->dispatch($event, AlternateHreflangEvent::BASE_EVENT_NAME);

            return $event;
        });
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function inRequest(Request $request, callable $work): mixed
    {
        $stack = $this->getService(RequestStack::class);
        $pushedByTheTestCase = $stack->pop();

        if ($pushedByTheTestCase?->hasSession()) {
            $request->setSession($pushedByTheTestCase->getSession());
        }

        $stack->push($request);

        try {
            return $work();
        } finally {
            $stack->pop();

            if (null !== $pushedByTheTestCase) {
                $stack->push($pushedByTheTestCase);
            }
        }
    }
}
